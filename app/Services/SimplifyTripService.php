<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SimplifyTripService
{
    private string $publicKey;
    private string $secretKey;
    private string $checksumKey;
    private string $baseUrl;

    public function __construct()
    {
        $this->publicKey = env('SIMPLIFYTRIP_PUBLIC_KEY', '');
        $this->secretKey = env('SIMPLIFYTRIP_SECRET_KEY', '');
        $this->checksumKey = env('SIMPLIFYTRIP_CHECKSUM_KEY', '');
        $this->baseUrl = rtrim(env('SIMPLIFYTRIP_BASE_URL', 'https://merchant.simplifytrip.com'), '/');
    }

    /**
     * Auth headers for SimplifyTrip API
     */
    private function authHeaders(array $extra = []): array
    {
        return array_merge([
            'X-Api-Key' => $this->publicKey,
            'Authorization' => 'Bearer ' . $this->secretKey,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ], $extra);
    }

    /**
     * Generate HMAC-SHA256 signature
     */
    private function generateSignature(array $payload): string
    {
        $flat = $this->flattenArray($payload);
        $keys = array_keys($flat);
        sort($keys);
        $str = implode('&', array_map(fn($k) => "{$k}={$flat[$k]}", $keys));
        return hash_hmac('sha256', $str, $this->checksumKey);
    }

    /**
     * Flatten nested array into dot_underscore notation
     */
    private function flattenArray(array $data, string $prefix = ''): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            $fullKey = $prefix ? "{$prefix}_{$key}" : (string) $key;
            if (is_array($value) && !array_is_list($value)) {
                $result = array_merge($result, $this->flattenArray($value, $fullKey));
            } elseif (is_array($value)) {
                foreach ($value as $i => $item) {
                    if (is_array($item)) {
                        $result = array_merge($result, $this->flattenArray($item, "{$fullKey}_{$i}"));
                    } else {
                        $result["{$fullKey}_{$i}"] = (string) $item;
                    }
                }
            } else {
                $result[$fullKey] = (string) $value;
            }
        }
        return $result;
    }

    /**
     * Purchase eSIM via SimplifyTrip API
     * POST {baseUrl}/api/v1/orders
     */
    public function purchaseEsim(string $orderCode, array $items): array
    {
        $payload = [
            'trackId' => $orderCode,
            'items' => array_map(fn($item, $i) => [
                'sku' => $item['sku'],
                'quantity' => $item['quantity'] ?? 1,
                'subTrackId' => "{$orderCode}_{$i}",
            ], $items, array_keys($items)),
        ];

        $signature = $this->generateSignature($payload);

        try {
            Log::info('SimplifyTrip Purchase Request', [
                'url' => "{$this->baseUrl}/api/v1/orders",
                'payload' => $payload,
            ]);

            $response = Http::withHeaders($this->authHeaders(['x-signature' => $signature]))
                ->timeout(30)
                ->post("{$this->baseUrl}/api/v1/orders", $payload);

            $data = $response->json();

            Log::info('SimplifyTrip Purchase Response', [
                'status' => $response->status(),
                'body' => $data,
            ]);

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => $data['message'] ?? 'SimplifyTrip purchase failed (HTTP ' . $response->status() . ')',
                ];
            }

            return [
                'success' => true,
                'orderId' => $data['orderId'] ?? null,
                'trackId' => $data['trackId'] ?? $orderCode,
                'status' => $data['status'] ?? 'PENDING',
                'raw' => $data,
            ];
        } catch (\Exception $e) {
            Log::error('SimplifyTrip Purchase Error', [
                'error' => $e->getMessage(),
            ]);
            return ['success' => false, 'message' => 'SimplifyTrip error: ' . $e->getMessage()];
        }
    }

    /**
     * Query order status and eSIM data
     * GET {baseUrl}/api/v1/orders/{trackId}
     */
    public function queryOrder(string $trackId): array
    {
        try {
            $response = Http::withHeaders($this->authHeaders())
                ->timeout(15)
                ->get("{$this->baseUrl}/api/v1/orders/{$trackId}");

            $data = $response->json();

            if (!$response->successful()) {
                return ['success' => false, 'message' => $data['message'] ?? 'Query failed'];
            }

            return ['success' => true, 'data' => $data];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'SimplifyTrip query error: ' . $e->getMessage()];
        }
    }

    /**
     * Check ICCID via SimplifyTrip API
     * GET {baseUrl}/api/v1/products/esim/{iccid}
     */
    public function checkIccid(string $iccid): array
    {
        if (!$this->publicKey || !$this->secretKey) {
            return ['success' => false, 'message' => 'SimplifyTrip chưa cấu hình'];
        }

        try {
            $response = Http::withHeaders($this->authHeaders())
                ->timeout(20)
                ->get("{$this->baseUrl}/api/v1/products/esim/{$iccid}");

            if (!$response->successful()) {
                return ['success' => false, 'message' => 'SimplifyTrip: không tìm thấy ICCID'];
            }

            $data = $response->json();
            return [
                'success' => true,
                'data' => $this->formatIccidData($data, $iccid),
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'SimplifyTrip: ' . $e->getMessage()];
        }
    }

    /**
     * Verify webhook signature
     */
    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        $expected = hash_hmac('sha256', $rawBody, $this->checksumKey);
        return $expected === $signature;
    }

    /**
     * Format SimplifyTrip data into unified response
     */
    public function formatIccidData(array $data, string $iccid): array
    {
        $statusMap = [
            0 => 'Chưa kích hoạt',
            1 => 'Đang hoạt động',
            2 => 'Đã hết hạn',
            3 => 'Tạm ngưng',
        ];

        $eSimStatus = $data['eSimStatus'] ?? [];
        $productInfo = $data['productInfo'] ?? [];
        $orderInfo = $data['orderInfo'] ?? [];
        $activityLogs = $data['activityLogs'] ?? [];
        $usageList = $data['usageInfoList'] ?? [];

        $planStatus = $eSimStatus['planStatus'] ?? null;
        $statusLabel = $statusMap[$planStatus] ?? 'Không xác định';

        // Product name
        $nameObj = $productInfo['name'] ?? null;
        $productName = is_array($nameObj) ? ($nameObj['vi'] ?? $nameObj['en'] ?? null) : $nameObj;
        if (!$productName && isset($productInfo['sku'])) {
            $productName = $productInfo['sku'];
        }

        // Data usage
        $usedBytes = (float) ($eSimStatus['usedTraffic'] ?? 0);
        $usedMb = round($usedBytes / 1024 / 1024, 2);

        // Total data
        $dataStr = $productInfo['data'] ?? '0';
        $totalGb = 0;
        if (preg_match('/([0-9.]+)\s*GB/i', $dataStr, $m)) {
            $totalGb = (float) $m[1];
        } elseif (preg_match('/([0-9.]+)\s*MB/i', $dataStr, $m)) {
            $totalGb = (float) $m[1] / 1024;
        }
        $totalMb = round($totalGb * 1024, 2);

        // Days
        $totalDays = (int) ($productInfo['days'] ?? $eSimStatus['remainingDays'] ?? 0);
        $remainDays = (int) ($eSimStatus['remainingDays'] ?? 0);
        $usedDays = 0;
        if (!empty($eSimStatus['planStartTime'])) {
            $startTs = strtotime($eSimStatus['planStartTime']);
            $usedDays = max(0, floor((time() - $startTs) / 86400));
        }

        // Daily usage
        $dailyUsage = array_map(fn($u) => [
            'date' => $u['usedDate'] ?? null,
            'usage' => (float) ($u['usageAmt'] ?? 0),
            'usage_mb' => round((float) ($u['usageAmt'] ?? 0) / 1024 / 1024, 2),
        ], $usageList);

        return [
            'iccid' => $iccid,
            'product_name' => $productName,
            'status' => $statusLabel,
            'status_raw' => $planStatus,
            'activation_date' => $eSimStatus['planStartTime'] ?? null,
            'expiry_date' => $eSimStatus['planEndTime'] ?? null,
            'data_usage' => [
                'total' => $totalMb,
                'used' => $usedMb,
                'remaining' => max(0, $totalMb - $usedMb),
                'unit' => 'MB',
            ],
            'days_usage' => ['total' => $totalDays, 'used' => $usedDays, 'remaining' => $remainDays],
            'region' => null,
            'carrier' => null,
            'carrier_source' => 'SimplifyTrip',
            'daily_usage' => $dailyUsage,
            'order_id' => $orderInfo['orderId'] ?? null,
            'track_id' => $orderInfo['trackId'] ?? null,
            'last_updated' => now()->toDateTimeString(),
        ];
    }
}
