<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BillionConnectTestController extends Controller
{
    /**
     * Test BillionConnect API với custom credentials
     */
    public function test(Request $request)
    {
        $appSecret = $request->input('app_secret', env('BILLION_APP_SECRET'));
        $channelId = $request->input('channel_id', env('BILLION_CHANNEL_ID'));
        $apiUrl = $request->input('api_url', env('BILLION_API_URL'));
        $tradeType = $request->input('trade_type', 'F046');
        $iccid = $request->input('iccid', '89862102535400031694');

        try {
            // Build request body
            $body = [
                'tradeType' => $tradeType,
                'tradeTime' => $this->getUTC8Time(),
                'tradeData' => $tradeType === 'F046' ? ['iccid' => $iccid] : []
            ];

            // Generate signature
            $bodyString = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $signatureString = $appSecret . $bodyString;
            $signature = md5($signatureString);

            // Make request
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'x-channel-id' => $channelId,
                'x-sign-value' => $signature,
                'x-sign-method' => 'md5',
            ])->post($apiUrl, $body);

            $result = $response->json();

            return response()->json([
                'success' => true,
                'request' => [
                    'url' => $apiUrl,
                    'headers' => [
                        'x-channel-id' => $channelId,
                        'x-sign-value' => $signature,
                        'x-sign-method' => 'md5',
                    ],
                    'body' => $body,
                    'body_string' => $bodyString,
                    'signature_string' => $signatureString,
                ],
                'response' => [
                    'status' => $response->status(),
                    'body' => $result,
                    'raw' => $response->body(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], 500);
        }
    }

    private function getUTC8Time()
    {
        $now = new \DateTime('now', new \DateTimeZone('Asia/Shanghai'));
        return $now->format('Y-m-d H:i:s');
    }
}
