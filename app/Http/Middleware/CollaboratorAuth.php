<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Collaborator;
use Symfony\Component\HttpFoundation\Response;

class CollaboratorAuth
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Kiểm tra token từ header Authorization
        $token = $request->bearerToken();
        
        if (!$token) {
            return response()->json([
                'message' => 'Token không được cung cấp'
            ], 401);
        }

        // Find collaborator directly with the raw token first
        $collaborator = Collaborator::where('remember_token', $token)
            ->where('status', 'active')
            ->first();

        // If not found with raw token, try with hashed token
        if (!$collaborator) {
            $hashedToken = hash('sha256', $token);
            $collaborator = Collaborator::where('remember_token', $hashedToken)
                ->where('status', 'active')
                ->first();
        }

        if (!$collaborator) {
            return response()->json([
                'message' => 'Token không hợp lệ hoặc tài khoản CTV không hoạt động'
            ], 401);
        }

        // Đặt collaborator vào request để sử dụng trong controller
        $request->merge(['collaborator' => $collaborator]);
        
        // Đặt guard cho collaborator
        Auth::setUser($collaborator);

        return $next($request);
    }
}
