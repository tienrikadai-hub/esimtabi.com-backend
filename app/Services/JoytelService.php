<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class JoytelService
{
    private string $customerCode;
    private string $customerAuth;
    private string $baseUrl;
    private string $orderTidPrefix;

    public function __construct()
    {
        $this->customerCode = env('JOYTEL_CUSTOMERCODE', '');
        $this->customerAuth = env('JOYTEL_CUSTOMERAUTH', '');
        $this->baseUrl = rtrim(env('JOYTEL_BASEURL', ''), '/');
        $this->orderTidPrefix = env('JOYTEL_ORDER_TID_PREFIX', 'ESIMTABI');
    }

    /**
     * Generate query auth signature: sha1(customerCode + customerAuth + timestamp + iccid)
     */
    private function generateQuerySignature(string $timestamp, string $iccid): string
    {
        return sha1($this->customerCode . $this->customerAuth . $timestamp . $iccid);
    }

    /**
     * Generate order auth signature for rechargeOrder
     * sha1(customerCode + customerAuth + timestamp + itemList_json + orderTid)
     */
    private function generateOrderSignature(string $timestamp, array $itemList, string $orderTid): string
    {
        // Match the existing helper function pattern
        $itemStr = '';
        foreach ($itemList as $item) {
            $itemStr .= ($item['productCode'] ?? '') . ($item['days'] ?? '');
            if (isset($item['snCode'])) {
                $itemStr .= $item['snCode'];
            }
        }
        return sha1($this->customerCode . $this->customerAuth . $timestamp . $itemStr . $orderTid);
    }

    /**
     * Purchase eSIM via Joytel API
     * POST {baseUrl}/joyRechargeApi/rechargeOrder
     * Key difference from physical SIM: NO snCode field
     */
    public function purchaseEsim(string $productCode, int $days, int $qty = 1, ?string $orderTid = null): array
    {
        if (!$this->baseUrl || !$this->customerCode) {
            return ['success' => false, 'message' => 'Joytel chưa cấu hình (JOYTEL_BASEURL / JOYTEL_CUSTOMERCODE)'];
        }

        $timestamp = (string) time();
        $orderTid = $orderTid ?? ($this->customerCode . $this->orderTidPrefix . $timestamp);

        $itemList = [];
        for ($i = 0; $i < $qty; $i++) {
            $itemList[] = [
                'productCode' => $productCode,
                'days' => $days,
                // NO snCode — this is what makes it eSIM (not physical SIM)
            ];
        }

        $autoGraph = $this->generateOrderSignature($timestamp, $itemList, $orderTid);

        $payload = [
            'customerCode' => $this->customerCode,
            'orderTid' => $orderTid,
            'timestamp' => $timestamp,
            'autoGraph' => $autoGraph,
            'itemList' => $itemList,
        ];

        try {
            Log::info('Joytel eSIM Purchase Request', [
                'url' => "{$this->baseUrl}/joyRechargeApi/rechargeOrder",
                'payload' => $payload,
            ]);

            $response = Http::withoutVerifying()
                ->timeout(30)
                ->post("{$this->baseUrl}/joyRechargeApi/rechargeOrder", $payload);

            $data = $response->json();

            Log::info('Joytel eSIM Purchase Response', [
                'status' => $response->status(),
                'body' => $data,
            ]);

            if (!$response->successful() || ($data['code'] ?? -1) !== 0) {
                return [
                    'success' => false,
                    'message' => $data['msg'] ?? 'Joytel purchase failed',
                    'code' => $data['code'] ?? null,
                ];
            }

            return [
                'success' => true,
                'orderTid' => $data['data']['orderTid'] ?? $orderTid,
                'data' => $data['data'] ?? [],
                'raw' => $data,
            ];
        } catch (\Exception $e) {
            Log::error('Joytel eSIM Purchase Error', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => 'Joytel error: ' . $e->getMessage()];
        }
    }

    /**
     * Check ICCID via Joytel queryResource API
     * POST {baseUrl}/joyRechargeApi/queryResource
     */
    public function checkIccid(string $iccid): array
    {
        if (!$this->baseUrl || !$this->customerCode) {
            return ['success' => false, 'message' => 'Joytel chưa cấu hình'];
        }

        $timestamp = (string) time();
        $autoGraph = $this->generateQuerySignature($timestamp, $iccid);

        try {
            $response = Http::withoutVerifying()
                ->timeout(15)
                ->post("{$this->baseUrl}/joyRechargeApi/queryResource", [
                    'customerCode' => $this->customerCode,
                    'timestamp' => $timestamp,
                    'autoGraph' => $autoGraph,
                    'snCode' => $iccid,
                ]);

            $data = $response->json();

            if (($data['code'] ?? -1) !== 0) {
                return [
                    'success' => false,
                    'message' => $data['msg'] ?? 'Joytel: không tìm thấy ICCID',
                ];
            }

            $jData = $data['data'] ?? [];
            return [
                'success' => true,
                'data' => $this->formatData($jData, $iccid),
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'Joytel API error: ' . $e->getMessage()];
        }
    }

    /**
     * Format Joytel data into unified response
     */
    public function formatData(array $jData, string $iccid): array
    {
        $statusMap = [
            '0' => 'Sẵn sàng',
            '1' => 'Đang hoạt động',
            '2' => 'Đã hết hạn',
            '3' => 'Đã dùng hết data',
        ];

        $status = $jData['status'] ?? null;
        $statusLabel = $statusMap[(string) $status] ?? 'Không xác định';

        return [
            'iccid' => $iccid,
            'product_name' => $jData['productName'] ?? 'Joytel SIM',
            'status' => $statusLabel,
            'status_raw' => $status,
            'activation_date' => $jData['activeTime'] ?? null,
            'expiry_date' => $jData['expireTime'] ?? null,
            'data_usage' => [
                'total' => (float) ($jData['totalFlow'] ?? 0),
                'used' => (float) ($jData['usedFlow'] ?? 0),
                'remaining' => (float) ($jData['remainFlow'] ?? 0),
                'unit' => 'MB',
            ],
            'days_usage' => [
                'total' => (int) ($jData['totalDay'] ?? 0),
                'used' => (int) ($jData['usedDay'] ?? 0),
                'remaining' => (int) ($jData['remainDay'] ?? 0),
            ],
            'region' => $jData['regionName'] ?? null,
            'carrier' => $jData['operatorName'] ?? null,
            'carrier_source' => 'Joytel',
            'daily_usage' => [],
            'last_updated' => now()->toDateTimeString(),
        ];
    }
}
