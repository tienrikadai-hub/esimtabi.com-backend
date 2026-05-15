<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Esim;
use App\Models\ExcelsEsimData;
use App\Services\BillionConnectService;
use App\Services\SimplifyTripService;
use App\Services\JoytelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ApiPurchaseController extends Controller
{
    private BillionConnectService $bcService;
    private SimplifyTripService $stService;
    private JoytelService $joytelService;

    public function __construct()
    {
        $this->bcService = new BillionConnectService();
        $this->stService = new SimplifyTripService();
        $this->joytelService = new JoytelService();
    }

    /**
     * POST /api/admin/api-purchase/purchase
     * Admin mua eSIM qua API
     */
    public function purchase(Request $request)
    {
        $request->validate([
            'esim_id' => 'required|integer',
            'quantity' => 'required|integer|min:1|max:100',
        ]);

        $esim = Esim::find($request->esim_id);
        if (!$esim) {
            return response()->json(['success' => false, 'message' => 'Gói eSIM không tồn tại'], 404);
        }

        $supplier = $esim->supplier;
        if (!in_array($supplier, ['billionconnect', 'simplifytrip', 'joytel_esim'])) {
            return response()->json([
                'success' => false,
                'message' => "Supplier '{$supplier}' không hỗ trợ mua qua API",
            ], 400);
        }

        $qty = min(max(1, (int) $request->quantity), 100);
        $orderCode = 'AP_' . strtoupper(Str::random(4)) . '_' . time();

        try {
            $sims = match ($supplier) {
                'billionconnect' => $this->purchaseBC($esim, $orderCode, $qty),
                'simplifytrip' => $this->purchaseST($esim, $orderCode, $qty),
                'joytel_esim' => $this->purchaseJoytel($esim, $orderCode, $qty),
            };

            // Save each SIM to api_purchases
            $savedIds = [];
            foreach ($sims as $sim) {
                $id = DB::table('api_purchases')->insertGetId([
                    'esim_id' => $esim->id,
                    'order_code' => $orderCode,
                    'iccid' => $sim['iccid'] ?? null,
                    'qr_code' => $sim['qr_code'] ?? null,
                    'lpa_code' => $sim['lpa_code'] ?? null,
                    'smdp_address' => $sim['smdp_address'] ?? null,
                    'activation_code' => $sim['activation_code'] ?? null,
                    'apple_install_link' => $sim['apple_install_link'] ?? null,
                    'supplier' => $supplier,
                    'api_order_id' => $sim['api_order_id'] ?? null,
                    'api_response' => json_encode($sim['raw'] ?? null),
                    'status' => ($sim['iccid'] ?? null) ? 'purchased' : 'pending',
                    'purchased_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $savedIds[] = $id;
            }

            return response()->json([
                'success' => true,
                'message' => "Mua thành công {$qty} SIM (đơn {$orderCode})",
                'order_code' => $orderCode,
                'total_sims' => count($savedIds),
                'purchase_ids' => $savedIds,
                'sims' => $sims,
            ]);
        } catch (\Exception $e) {
            Log::error('ApiPurchase error', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * BillionConnect purchase: F040 → wait → F041 Resend Email → check N009 callback
     */
    private function purchaseBC(Esim $esim, string $orderCode, int $quantity): array
    {
        $f040Resp = $this->bcService->createOrder($orderCode, [
            [
                'skuCode' => $esim->wmproduct_id,
                'days' => $esim->days ?? '1',
                'quantity' => $quantity,
            ]
        ]);

        if (($f040Resp['tradeCode'] ?? '') !== '1000') {
            throw new \Exception('BC F040: ' . ($f040Resp['tradeMsg'] ?? 'Unknown error'));
        }

        // Save BC orderId from F040 response
        $bcOrderId = $f040Resp['tradeData']['orderId'] ?? null;
        
        Log::info('BC F040 success (admin)', [
            'channelOrderId' => $orderCode,
            'bcOrderId' => $bcOrderId,
            'f040Response' => $f040Resp['tradeData'] ?? [],
        ]);

        // Wait for BC to process, then use F041 to trigger N009
        sleep(5);
        $sims = [];

        if ($bcOrderId) {
            try {
                $f041Resp = $this->bcService->resendEsimEmail($bcOrderId, 'esim@esimtabi.com');
                Log::info('BC F041 Resend Email result (admin)', [
                    'bcOrderId' => $bcOrderId,
                    'response' => $f041Resp,
                ]);
            } catch (\Exception $e) {
                Log::warning('BC F041 failed (non-critical)', ['error' => $e->getMessage()]);
            }
        }

        // Poll for N009 callback data (up to 3 attempts, 3s apart)
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $callbackData = \Illuminate\Support\Facades\DB::table('bc_esim_callbacks')
                ->where('channel_order_id', $orderCode)
                ->where('callback_type', 'N009')
                ->orderBy('created_at', 'desc')
                ->first();

            if ($callbackData && $callbackData->raw_data) {
                $rawData = json_decode($callbackData->raw_data, true);
                $subOrders = $rawData['tradeData']['subOrderList'] ?? [];

                foreach ((array) $subOrders as $sub) {
                    $qrCode = $sub['qrCodeContent'] ?? $sub['lpaCode'] ?? $sub['qrCode'] ?? null;
                    $iccid = $sub['iccid'] ?? null;

                    $smdp = null;
                    $actCode = null;
                    if ($qrCode && str_contains($qrCode, '$')) {
                        $clean = str_replace(['LPA:', 'LPA:1'], '', $qrCode);
                        $parts = explode('$', $clean);
                        $smdp = collect($parts)->first(fn($p) => str_contains($p, '.')) ?? ($parts[1] ?? null);
                        $actCode = end($parts) ?: null;
                    }

                    $appleLink = null;
                    if ($smdp && $actCode) {
                        $appleLink = "https://esimsetup.apple.com/esim_qrcode_provisioning?carddata=LPA:1\${$smdp}\${$actCode}";
                    }

                    $sims[] = [
                        'iccid' => $iccid,
                        'qr_code' => $qrCode,
                        'lpa_code' => $qrCode,
                        'smdp_address' => $smdp,
                        'activation_code' => $actCode,
                        'apple_install_link' => $appleLink,
                        'api_order_id' => $orderCode,
                        'bc_order_id' => $bcOrderId,
                        'raw' => $sub,
                    ];
                }

                if (count($sims) > 0) break;
            }
            sleep(3);
        }

        // Placeholders if N009 hasn't arrived yet (will be updated when callback arrives)
        if (empty($sims)) {
            for ($i = 0; $i < $quantity; $i++) {
                $sims[] = [
                    'iccid' => null, 'qr_code' => null, 'lpa_code' => null,
                    'smdp_address' => null, 'activation_code' => null,
                    'apple_install_link' => null, 'api_order_id' => $orderCode,
                    'bc_order_id' => $bcOrderId, 'raw' => null,
                    'note' => 'Waiting for N009 callback from BillionConnect',
                ];
            }
        }

        return $sims;
    }


    /**
     * SimplifyTrip purchase: via 4gmami proxy hub
     * esimtabi không có credentials SIMPLI — 4gmami là hub tập trung
     */
    private function purchaseST(Esim $esim, string $orderCode, int $quantity): array
    {
        $proxyService = new \App\Services\MamiProxyService();
        $result = $proxyService->purchaseEsim($orderCode, [
            ['sku' => $esim->wmproduct_id, 'quantity' => $quantity],
        ], 'simplifytrip');

        if (!($result['success'] ?? false)) {
            throw new \Exception($result['message'] ?? 'SimplifyTrip purchase failed (via 4gmami proxy)');
        }

        $sims = [];
        $trackId = $result['trackId'] ?? $orderCode;

        // 4gmami proxy already polls SIMPLI internally — check esim_data from response
        $esimData = $result['esim_data'] ?? [];

        if (!empty($esimData)) {
            foreach ($esimData as $item) {
                $qrCode = $item['lpa_code'] ?? $item['qr_code'] ?? $item['lpaCode'] ?? $item['qrCode'] ?? null;
                $iccid = $item['iccid'] ?? null;

                $smdp = $item['smdp_address'] ?? null;
                $actCode = $item['activation_code'] ?? null;

                if (!$smdp && $qrCode && str_contains($qrCode, '$')) {
                    $clean = str_replace(['LPA:', 'LPA:1'], '', $qrCode);
                    $parts = explode('$', $clean);
                    $smdp = collect($parts)->first(fn($p) => str_contains($p, '.')) ?? ($parts[1] ?? null);
                    $actCode = end($parts) ?: null;
                }

                $appleLink = $item['apple_install_link'] ?? null;
                if (!$appleLink && $smdp && $actCode) {
                    $appleLink = "https://esimsetup.apple.com/esim_qrcode_provisioning?carddata=LPA:1\${$smdp}\${$actCode}";
                }

                $sims[] = [
                    'iccid' => $iccid,
                    'qr_code' => $qrCode,
                    'lpa_code' => $qrCode,
                    'smdp_address' => $smdp,
                    'activation_code' => $actCode,
                    'apple_install_link' => $appleLink,
                    'api_order_id' => $trackId,
                    'raw' => $item,
                ];
            }
        }

        // Fallback: if proxy didn't return eSIM data, try querying
        if (empty($sims)) {
            sleep(3);
            $queryResult = $proxyService->queryOrder($trackId);
            if ($queryResult['success'] ?? false) {
                $data = $queryResult['data'] ?? [];
                $items = $data['items'] ?? $data['lineItems'] ?? [];

                foreach ($items as $item) {
                    // SIMPLI returns eSims array inside each order line item
                    $esimList = $item['eSims'] ?? $item['esims'] ?? [];
                    
                    if (!empty($esimList)) {
                        // Process individual eSIMs from the order
                        foreach ($esimList as $e) {
                            $qrCode = $e['lpaCode'] ?? $e['qrCode'] ?? null;
                            $iccid = $e['iccid'] ?? null;

                            $smdp = null;
                            $actCode = null;
                            if ($qrCode && str_contains($qrCode, '$')) {
                                $clean = str_replace(['LPA:', 'LPA:1'], '', $qrCode);
                                $parts = explode('$', $clean);
                                $smdp = collect($parts)->first(fn($p) => str_contains($p, '.')) ?? ($parts[1] ?? null);
                                $actCode = end($parts) ?: null;
                            }

                            $appleLink = null;
                            if ($smdp && $actCode) {
                                $appleLink = "https://esimsetup.apple.com/esim_qrcode_provisioning?carddata=LPA:1\${$smdp}\${$actCode}";
                            }

                            $sims[] = [
                                'iccid' => $iccid,
                                'qr_code' => $qrCode,
                                'lpa_code' => $qrCode,
                                'smdp_address' => $smdp,
                                'activation_code' => $actCode,
                                'apple_install_link' => $appleLink,
                                'api_order_id' => $trackId,
                                'raw' => $e,
                            ];
                        }
                    }
                    // If item has no eSims array, it's just an order-level record
                    // (e.g. {status: WAITING_VENDOR, quantity: 50, eSims: []})
                    // → Skip and fall through to placeholder loop below
                }
            }
        }

        // Placeholders: always ensure exactly $quantity records
        // SIMPLI delivers eSIM data async via webhook, so we create placeholders
        // for any remaining unfilled slots
        while (count($sims) < $quantity) {
            $sims[] = [
                'iccid' => null, 'qr_code' => null, 'lpa_code' => null,
                'smdp_address' => null, 'activation_code' => null,
                'apple_install_link' => null, 'api_order_id' => $trackId, 'raw' => null,
            ];
        }

        return $sims;
    }

    /**
     * Joytel eSIM purchase
     */
    private function purchaseJoytel(Esim $esim, string $orderCode, int $quantity): array
    {
        $result = $this->joytelService->purchaseEsim(
            $esim->wmproduct_id,
            $esim->days ?? 7,
            $quantity,
            $orderCode
        );

        if (!($result['success'] ?? false)) {
            throw new \Exception($result['message'] ?? 'Joytel purchase failed');
        }

        $orderTid = $result['orderTid'] ?? $orderCode;
        $sims = [];

        // Joytel may return eSIM data in the response
        $data = $result['data'] ?? [];
        $items = $data['items'] ?? $data['itemList'] ?? [];

        if (!empty($items)) {
            foreach ($items as $item) {
                $iccid = $item['iccid'] ?? $item['snCode'] ?? null;
                $qrCode = $item['lpaCode'] ?? $item['qrCode'] ?? null;

                $smdp = null;
                $actCode = null;
                if ($qrCode && str_contains($qrCode, '$')) {
                    $clean = str_replace(['LPA:', 'LPA:1'], '', $qrCode);
                    $parts = explode('$', $clean);
                    $smdp = collect($parts)->first(fn($p) => str_contains($p, '.')) ?? ($parts[1] ?? null);
                    $actCode = end($parts) ?: null;
                }

                $appleLink = null;
                if ($smdp && $actCode) {
                    $appleLink = "https://esimsetup.apple.com/esim_qrcode_provisioning?carddata=LPA:1\${$smdp}\${$actCode}";
                }

                $sims[] = [
                    'iccid' => $iccid,
                    'qr_code' => $qrCode,
                    'lpa_code' => $qrCode,
                    'smdp_address' => $smdp,
                    'activation_code' => $actCode,
                    'apple_install_link' => $appleLink,
                    'api_order_id' => $orderTid,
                    'raw' => $item,
                ];
            }
        }

        if (empty($sims)) {
            for ($i = 0; $i < $quantity; $i++) {
                $sims[] = [
                    'iccid' => null, 'qr_code' => null, 'lpa_code' => null,
                    'smdp_address' => null, 'activation_code' => null,
                    'apple_install_link' => null, 'api_order_id' => $orderTid, 'raw' => null,
                ];
            }
        }

        return $sims;
    }

    /**
     * GET /api/admin/api-purchase/list
     * Danh sách SIM đã mua qua API
     */
    public function list(Request $request)
    {
        $query = DB::table('api_purchases')
            ->join('esims', 'api_purchases.esim_id', '=', 'esims.id')
            ->select(
                'api_purchases.*',
                'esims.product_name_vi as package_name',
                'esims.wmproduct_id as sku_code',
                'esims.supplier',
                'esims.product_price',
                'esims.days'
            )
            ->orderBy('api_purchases.created_at', 'desc');

        // Filter by supplier
        if ($request->has('supplier') && $request->supplier) {
            $query->where('api_purchases.supplier', $request->supplier);
        }

        // Filter by status
        if ($request->has('status') && $request->status) {
            $query->where('api_purchases.status', $request->status);
        }

        $purchases = $query->paginate($request->get('per_page', 20));

        return response()->json([
            'success' => true,
            'purchases' => $purchases,
        ]);
    }

    /**
     * POST /api/admin/api-purchase/import-to-fixed
     * Nhập SIM đã mua API vào kho eSIM cố định
     */
    public function importToFixed(Request $request)
    {
        $request->validate([
            'purchase_ids' => 'required|array|min:1',
            'purchase_ids.*' => 'integer',
            'target_package_code' => 'required|string',
        ]);

        $purchases = DB::table('api_purchases')
            ->whereIn('id', $request->purchase_ids)
            ->where('status', 'purchased')
            ->get();

        if ($purchases->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy SIM nào có thể import',
            ], 404);
        }

        $importedCount = 0;

        foreach ($purchases as $purchase) {
            if (!$purchase->iccid || !$purchase->lpa_code) {
                continue;
            }

            // Generate Apple install link from LPA code
            $appleLink = $purchase->apple_install_link;
            if (!$appleLink && $purchase->lpa_code) {
                $lpa = $purchase->lpa_code;
                $clean = str_replace(['LPA:', 'LPA:1'], '', $lpa);
                $parts = explode('$', $clean);
                $smdp = collect($parts)->first(fn($p) => str_contains($p, '.')) ?? ($parts[1] ?? null);
                $actCode = end($parts) ?: null;
                if ($smdp && $actCode) {
                    $appleLink = "https://esimsetup.apple.com/esim_qrcode_provisioning?carddata=LPA:1\${$smdp}\${$actCode}";
                }
            }

            // Use Apple install link as QR (for customer display)
            $qrValue = $appleLink ?? $purchase->lpa_code;

            // Create entry in excels_esim_datas (fixed stock)
            ExcelsEsimData::create([
                'code' => $purchase->iccid,
                'qr' => $qrValue,
                'package_code' => $request->target_package_code,
                'is_buy' => false,
            ]);

            // Update api_purchase status
            DB::table('api_purchases')
                ->where('id', $purchase->id)
                ->update([
                    'status' => 'imported',
                    'imported_at' => now(),
                    'target_package_code' => $request->target_package_code,
                    'updated_at' => now(),
                ]);

            $importedCount++;
        }

        return response()->json([
            'success' => true,
            'message' => "Nhập {$importedCount} SIM vào gói {$request->target_package_code} thành công",
            'imported_count' => $importedCount,
        ]);
    }

    /**
     * GET /api/admin/api-purchase/stats
     * Thống kê mua hàng API
     */
    public function stats()
    {
        $stats = DB::table('api_purchases')
            ->selectRaw("
                supplier,
                COUNT(*) as total,
                SUM(CASE WHEN status = 'purchased' THEN 1 ELSE 0 END) as purchased,
                SUM(CASE WHEN status = 'imported' THEN 1 ELSE 0 END) as imported,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
            ")
            ->groupBy('supplier')
            ->get();

        $packages = DB::table('esims')
            ->whereIn('supplier', ['billionconnect', 'simplifytrip', 'joytel_esim'])
            ->select('id', 'product_name_vi as name', 'wmproduct_id as sku_code', 'supplier', 'days', 'product_price', 'ctv_price')
            ->where('is_active', true)
            ->get();

        return response()->json([
            'success' => true,
            'stats' => $stats,
            'packages' => $packages,
        ]);
    }

    /**
     * GET /api/admin/api-purchase/packages
     * Lightweight endpoint: returns ONLY API-supplier packages for the purchase page
     * No visibility filter — admin sees ALL packages regardless of CTV/customer settings
     */
    public function apiPackages()
    {
        $packages = Esim::whereIn('supplier', ['billionconnect', 'simplifytrip', 'joytel_esim'])
            ->where(function ($q) {
                $q->where('is_physical_sim', false)
                  ->orWhereNull('is_physical_sim');
            })
            ->orderBy('id', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $packages,
        ]);
    }
}
