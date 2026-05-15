<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BillionConnectService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BcProxyController extends Controller
{
    private BillionConnectService $bcService;

    public function __construct()
    {
        $this->bcService = new BillionConnectService();
    }

    /**
     * POST /api/bc/callback
     * Nhận N009 callback từ BillionConnect (no auth — BC server gọi trực tiếp)
     */
    public function callback(Request $request)
    {
        $data = $request->all();
        
        Log::info('BC N009 Callback received', ['data' => $data]);

        $tradeType = $data['tradeType'] ?? 'N009';
        $tradeData = $data['tradeData'] ?? [];

        // Lưu raw callback vào DB
        $channelOrderId = $tradeData['channelOrderId'] ?? null;
        $subOrders = $tradeData['subOrderList'] ?? [];

        if (!empty($subOrders)) {
            foreach ($subOrders as $sub) {
                // N009 spec: qrCodeContent chứa LPA code
                $qrCodeContent = $sub['qrCodeContent'] ?? $sub['lpaCode'] ?? $sub['qrCode'] ?? null;
                
                DB::table('bc_esim_callbacks')->insert([
                    'callback_type' => $tradeType,
                    'channel_order_id' => $channelOrderId,
                    'order_id' => $tradeData['orderId'] ?? null,
                    'iccid' => $sub['iccid'] ?? null,
                    'lpa_code' => $qrCodeContent,
                    'qr_code' => $qrCodeContent,
                    'raw_data' => json_encode($data),
                    'processed' => false,
                    'created_at' => now(),
                ]);
            }
        } else {
            DB::table('bc_esim_callbacks')->insert([
                'callback_type' => $tradeType,
                'channel_order_id' => $channelOrderId,
                'order_id' => $tradeData['orderId'] ?? null,
                'iccid' => null,
                'lpa_code' => null,
                'qr_code' => null,
                'raw_data' => json_encode($data),
                'processed' => false,
                'created_at' => now(),
            ]);
        }

        // Tự động match order → cập nhật esim_info
        if ($channelOrderId && !empty($subOrders)) {
            $order = \App\Models\Order::where('partner_order_code', $channelOrderId)->first();
            if ($order) {
                // Parse N009 data → formatted esim_info with apple install link
                $formattedSims = [];
                foreach ($subOrders as $sub) {
                    $qrCode = $sub['qrCodeContent'] ?? $sub['lpaCode'] ?? $sub['qrCode'] ?? null;
                    $iccid = $sub['iccid'] ?? null;

                    // Parse LPA code → smdp + activation code → apple link
                    $smdp = null;
                    $actCode = null;
                    $appleLink = null;
                    if ($qrCode && str_contains($qrCode, '$')) {
                        $clean = str_replace(['LPA:', 'LPA:1'], '', $qrCode);
                        $parts = explode('$', $clean);
                        $smdp = collect($parts)->first(fn($p) => str_contains($p, '.')) ?? ($parts[1] ?? null);
                        $actCode = end($parts) ?: null;
                        if ($smdp && $actCode) {
                            $appleLink = "https://esimsetup.apple.com/esim_qrcode_provisioning?carddata=LPA:1\${$smdp}\${$actCode}";
                        }
                    }

                    $formattedSims[] = [
                        'iccid' => $iccid,
                        'qr_code' => $qrCode,
                        'lpa_code' => $qrCode,
                        'smdp_address' => $smdp,
                        'activation_code' => $actCode,
                        'apple_install_link' => $appleLink,
                        'confirmation_code' => $sub['confirmationCode'] ?? null,
                        'apn' => $sub['apn'] ?? null,
                        'apn_username' => $sub['apnUsername'] ?? null,
                        'apn_password' => $sub['apnPassword'] ?? null,
                        'pin' => $sub['pin'] ?? null,
                        'puk' => $sub['puk'] ?? null,
                        'msisdn' => $sub['msisdn'] ?? null,
                        'valid_time' => $sub['validTime'] ?? null,
                        'rechargeable' => $sub['rechargeableESIM'] ?? '0',
                        'api_order_id' => $channelOrderId,
                        'source' => 'n009_callback',
                    ];
                }

                $order->esim_info = json_encode($formattedSims);
                $order->save();
                
                // Mark as processed
                DB::table('bc_esim_callbacks')
                    ->where('channel_order_id', $channelOrderId)
                    ->update(['processed' => true, 'processed_at' => now()]);
                    
                Log::info('BC N009 callback matched & updated order', [
                    'channel_order_id' => $channelOrderId,
                    'order_code' => $order->order_code,
                    'sims_count' => count($formattedSims),
                ]);
            }
        }

        // BC expects tradeCode + tradeMsg format
        return response()->json([
            'tradeCode' => '1000',
            'tradeMsg' => 'success',
        ]);
    }

    /**
     * GET /api/bc-proxy/esim-info?iccid=xxx
     * Proxy API — 4gmami/esimjp gọi để lấy BC eSIM info
     * Auth: X-Api-Key header (qua ApiKeyAuth middleware)
     */
    public function getEsimInfo(Request $request)
    {
        $iccid = $request->query('iccid');
        if (!$iccid) {
            return response()->json(['success' => false, 'message' => 'Missing iccid parameter'], 400);
        }

        // 1. DB lookup — bc_esim_callbacks
        $cached = DB::table('bc_esim_callbacks')
            ->where('iccid', $iccid)
            ->orderBy('created_at', 'desc')
            ->first();

        if ($cached) {
            return response()->json([
                'success' => true,
                'source' => 'callback_cache',
                'data' => [
                    'iccid' => $cached->iccid,
                    'lpa_code' => $cached->lpa_code,
                    'qr_code' => $cached->qr_code,
                    'channel_order_id' => $cached->channel_order_id,
                    'order_id' => $cached->order_id,
                    'callback_type' => $cached->callback_type,
                    'created_at' => $cached->created_at,
                ],
            ]);
        }

        // 2. Fallback — f042 → F046
        try {
            $result = $this->bcService->queryUsageByIccid($iccid);
            
            if (($result['tradeCode'] ?? '') === '1000') {
                return response()->json([
                    'success' => true,
                    'source' => 'bc_api',
                    'data' => $result['tradeData'] ?? $result,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'BC API: ' . ($result['tradeMsg'] ?? 'Not found'),
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'BC API error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/bc-proxy/check-iccid
     * Proxy check ICCID usage — formatted response
     * Auth: X-Api-Key header
     */
    public function checkIccid(Request $request)
    {
        $iccid = $request->input('iccid');
        if (!$iccid) {
            return response()->json(['success' => false, 'message' => 'Missing iccid'], 400);
        }

        try {
            $result = $this->bcService->queryUsageByIccid($iccid);
            
            if (($result['tradeCode'] ?? '') === '1000') {
                return response()->json([
                    'success' => true,
                    'source' => 'billionconnect',
                    'data' => $result['tradeData'] ?? $result,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => $result['tradeMsg'] ?? 'ICCID not found in BC',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/bc-proxy/callbacks
     * Liệt kê BC callbacks gần đây (admin debug)
     */
    public function listCallbacks(Request $request)
    {
        $callbacks = DB::table('bc_esim_callbacks')
            ->orderBy('created_at', 'desc')
            ->limit($request->get('limit', 50))
            ->get();

        return response()->json([
            'success' => true,
            'callbacks' => $callbacks,
        ]);
    }
}
