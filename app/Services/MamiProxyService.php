<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * MamiProxyService — Gọi 4gmami proxy API thay vì SIMPLI trực tiếp
 * 
 * Flow: esimdulich → 4gmami API → SIMPLI/BC
 * Auth: X-Api-Key header
 */
class MamiProxyService
{
    private string $baseUrl;
    private string $apiKey;

    public function __construct()
    {
        $this->baseUrl = rtrim(env('MAMI_PROXY_URL', 'https://api.4gmami.com'), '/');
        $this->apiKey = env('MAMI_PROXY_API_KEY', '');
    }

    /**
     * Purchase eSIM via 4gmami proxy
     * POST /api/proxy/purchase
     */
    public function purchaseEsim(string $orderCode, array $items, string $supplier = 'simplifytrip'): array
    {
        if (!$this->apiKey) {
            return ['success' => false, 'message' => 'MAMI_PROXY_API_KEY chưa cấu hình'];
        }

        // Use first item's SKU and total quantity
        $firstItem = $items[0] ?? [];
        $sku = $firstItem['sku'] ?? $firstItem['sku_code'] ?? null;
        $quantity = $firstItem['quantity'] ?? 1;

        if (!$sku) {
            return ['success' => false, 'message' => 'Missing SKU in items'];
        }

        $payload = [
            'source' => 'esimdulich',
            'source_order_code' => $orderCode,
            'supplier' => $supplier,
            'sku_code' => $sku,
            'quantity' => (int) $quantity,
        ];

        try {
            Log::info('MamiProxy Purchase Request', [
                'url' => "{$this->baseUrl}/api/proxy/purchase",
                'payload' => $payload,
            ]);

            $response = Http::withHeaders($this->authHeaders())
                ->timeout(60)  // Longer timeout — 4gmami polls SIMPLI internally
                ->post("{$this->baseUrl}/api/proxy/purchase", $payload);

            $data = $response->json();

            Log::info('MamiProxy Purchase Response', [
                'status' => $response->status(),
                'body' => $data,
            ]);

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => $data['message'] ?? 'Proxy purchase failed (HTTP ' . $response->status() . ')',
                ];
            }

            // Map response to match SimplifyTripService format
            return [
                'success' => true,
                'trackId' => $data['track_id'] ?? $orderCode,
                'status' => $data['status'] ?? 'PENDING',
                'esim_data' => $data['esim_data'] ?? [],
                'proxy_order_id' => $data['proxy_order_id'] ?? null,
                'raw' => $data,
            ];
        } catch (\Exception $e) {
            Log::error('MamiProxy Purchase Error', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => 'Proxy error: ' . $e->getMessage()];
        }
    }

    /**
     * Query order status via 4gmami proxy
     * GET /api/proxy/query-order/{trackId}
     */
    public function queryOrder(string $trackId): array
    {
        try {
            $response = Http::withHeaders($this->authHeaders())
                ->timeout(15)
                ->get("{$this->baseUrl}/api/proxy/query-order/{$trackId}");

            $data = $response->json();

            if (!$response->successful()) {
                return ['success' => false, 'message' => $data['message'] ?? 'Query failed'];
            }

            return ['success' => true, 'data' => $data['data'] ?? $data];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'Proxy query error: ' . $e->getMessage()];
        }
    }

    /**
     * Check ICCID usage via 4gmami proxy
     * GET /api/proxy/check-iccid/{iccid}
     */
    public function checkIccid(string $iccid, string $supplier = 'simplifytrip'): array
    {
        try {
            $response = Http::withHeaders($this->authHeaders())
                ->timeout(20)
                ->get("{$this->baseUrl}/api/proxy/check-iccid/{$iccid}", [
                    'supplier' => $supplier,
                ]);

            $data = $response->json();

            if (!$response->successful()) {
                return ['success' => false, 'message' => $data['message'] ?? 'Check failed'];
            }

            return $data;
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'Proxy check error: ' . $e->getMessage()];
        }
    }

    /**
     * Auth headers with API key
     */
    private function authHeaders(): array
    {
        return [
            'X-Api-Key' => $this->apiKey,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }
}
