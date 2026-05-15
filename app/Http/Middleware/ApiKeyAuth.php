<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ApiKeyAuth
{
    /**
     * Handle an incoming request — validate X-Api-Key header
     */
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-Api-Key');
        
        if (!$apiKey) {
            return response()->json([
                'success' => false,
                'message' => 'Missing API key. Set X-Api-Key header.',
            ], 401);
        }

        // Check cache first (5 min TTL)
        $cacheKey = 'api_key_' . md5($apiKey);
        $keyRecord = Cache::remember($cacheKey, 300, function () use ($apiKey) {
            return DB::table('api_keys')
                ->where('api_key', $apiKey)
                ->where('is_active', true)
                ->first();
        });

        if (!$keyRecord) {
            Cache::forget($cacheKey);
            return response()->json([
                'success' => false,
                'message' => 'Invalid or inactive API key.',
            ], 401);
        }

        // Rate limiting (per minute)
        $rateKey = 'api_rate_' . $keyRecord->id . '_' . floor(time() / 60);
        $currentCount = (int) Cache::get($rateKey, 0);
        
        if ($currentCount >= $keyRecord->rate_limit_per_min) {
            return response()->json([
                'success' => false,
                'message' => 'Rate limit exceeded. Max ' . $keyRecord->rate_limit_per_min . ' requests/min.',
            ], 429);
        }
        
        Cache::put($rateKey, $currentCount + 1, 120); // 2 min TTL

        // Update last_used_at (async — don't block request)
        DB::table('api_keys')
            ->where('id', $keyRecord->id)
            ->update(['last_used_at' => now()]);

        // Attach project info to request
        $request->merge(['_api_project' => $keyRecord->project_name]);

        return $next($request);
    }
}
