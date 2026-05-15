<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BillionConnectService
{
    private $appSecret;
    private $xChannelId;
    private $apiUrl;

    public function __construct()
    {
        $this->appSecret = env('BILLION_APP_SECRET', '45a7aad30d7e463b861b11e820b9ea12');
        $this->xChannelId = env('BILLION_CHANNEL_ID', 'MAMI GROUP');
        $this->apiUrl = env('BILLION_API_URL', 'https://apiint-flow.billionconnect.com/Flow/saler/2.0/invoke');
    }

    /**
     * Generate MD5 signature for BillionConnect API
     */
    private function generateSignature($body)
    {
        // IMPORTANT: Use default json_encode (same as Laravel Http::post sends)
        // Do NOT use JSON_UNESCAPED_SLASHES — Laravel escapes slashes in HTTP body,
        // so signature must match the escaped version
        $bodyString = json_encode($body);
        $signatureString = $this->appSecret . $bodyString;
        
        Log::debug('BillionConnect Signature Generation', [
            'appSecret' => $this->appSecret,
            'bodyString' => $bodyString,
            'signatureString' => $signatureString,
            'md5' => md5($signatureString)
        ]);
        
        return md5($signatureString);
    }

    /**
     * Get current time in UTC+8 format (YYYY-MM-DD HH:mm:ss)
     * Matches JavaScript implementation exactly
     */
    private function getUTC8Time()
    {
        // Always use gmdate (UTC) + 8 hours to avoid double-offset
        // when server is already in UTC+8 timezone
        return gmdate('Y-m-d H:i:s', time() + 8 * 3600);
    }

    /**
     * Invoke BillionConnect API
     * 
     * @param string $tradeType - The API trade type (e.g., F042, F045, F046)
     * @param array $tradeData - The specific data for the trade type
     * @return array
     */
    public function invokeApi($tradeType, $tradeData)
    {
        try {
            $body = [
                'tradeType' => $tradeType,
                'tradeTime' => $this->getUTC8Time(),
                'tradeData' => $tradeData
            ];

            $xSignValue = $this->generateSignature($body);

            Log::info('BillionConnect API Request', [
                'url' => $this->apiUrl,
                'headers' => [
                    'x-channel-id' => $this->xChannelId,
                    'x-sign-value' => $xSignValue,
                    'x-sign-method' => 'md5',
                ],
                'body' => $body,
                'tradeType' => $tradeType,
                'tradeData' => $tradeData,
            ]);

            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'x-channel-id' => $this->xChannelId,
                'x-sign-value' => $xSignValue,
                'x-sign-method' => 'md5',
            ])->timeout(30)->post($this->apiUrl, $body);

            $result = $response->json();

            Log::info('BillionConnect API Response', [
                'status' => $response->status(),
                'headers' => $response->headers(),
                'body' => $response->body(),
                'result' => $result
            ]);

            return $result;

        } catch (\Exception $e) {
            Log::error('BillionConnect API Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            throw $e;
        }
    }

    /**
     * Query eSIM usage by ICCID (F046)
     * Requires orderId, iccid, and language
     * 
     * @param string $iccid
     * @param string $orderId
     * @param string $language (1=Chinese, 2=English)
     * @return array
     */
    public function queryUsageByIccid($iccid, $orderId = null, $language = '2')
    {
        // If no orderId provided, try to get it from F042 first
        if (!$orderId) {
            $statusResult = $this->queryEsimStatus($iccid);
            
            Log::info('BillionConnect F042 Status Result', [
                'iccid' => $iccid,
                'result' => $statusResult
            ]);
            
            if (isset($statusResult['tradeCode']) && $statusResult['tradeCode'] === '1000') {
                $tradeData = $statusResult['tradeData'] ?? [];
                if (!empty($tradeData) && is_array($tradeData)) {
                    $orderId = $tradeData[0]['orderId'] ?? null;
                }
            }
            
            if (!$orderId) {
                // Return a structured error response instead of throwing exception
                return [
                    'tradeCode' => '1004',
                    'tradeMsg' => 'ICCID not found in BillionConnect system',
                    'tradeData' => null
                ];
            }
        }
        
        return $this->invokeApi('F046', [
            'orderId' => $orderId,
            'iccid' => $iccid,
            'language' => $language
        ]);
    }

    /**
     * Query eSIM status by ICCID (F042)
     * Returns status history and orderId
     * 
     * @param string $iccid
     * @return array
     */
    public function queryEsimStatus($iccid)
    {
        return $this->invokeApi('F042', [
            'iccid' => $iccid
        ]);
    }

    /**
     * Query order details (F042)
     * 
     * @param string $orderNo
     * @return array
     */
    public function queryOrderDetails($orderNo)
    {
        return $this->invokeApi('F042', [
            'orderNo' => $orderNo
        ]);
    }

    /**
     * Query package list (F045)
     * 
     * @return array
     */
    public function queryPackageList()
    {
        return $this->invokeApi('F045', []);
    }

    /**
     * Purchase eSIM (F002 - legacy)
     */
    public function purchaseEsim(string $skuCode, int $quantity, string $orderCode): array
    {
        return $this->invokeApi('F002', [
            'channelOrderId' => $orderCode,
            'deptId' => '',
            'email' => '',
            'prodList' => [
                [
                    'deviceSkuId' => $skuCode,
                    'deviceNum' => $quantity,
                ]
            ],
        ]);
    }

    /**
     * Create eSIM Order (F040)
     * Uses subOrderList with planSkuCopies (days)
     * N009 callback URL is configured at channel level in BC dashboard, NOT per-request
     * 
     * @param string $orderCode - channelOrderId
     * @param array $items - [{skuCode, days, quantity, subOrderId}]
     * @param string $email - customer email (optional)
     * @return array { tradeCode, tradeData: { orderId, channelOrderId, subOrderList } }
     */
    public function createOrder(string $orderCode, array $items, string $email = ''): array
    {
        $subOrderList = [];
        foreach ($items as $index => $item) {
            $subOrderList[] = [
                'channelSubOrderId' => $item['subOrderId'] ?? ($orderCode . '-' . ($index + 1)),
                'deviceSkuId' => $item['skuCode'],
                'planSkuCopies' => (string) ($item['days'] ?? '1'),
                'number' => (string) ($item['quantity'] ?? 1),
            ];
        }

        $tradeData = [
            'channelOrderId' => $orderCode,
            'email' => $email,
            'subOrderList' => $subOrderList,
        ];

        return $this->invokeApi('F040', $tradeData);
    }

    /**
     * Resend ESIM Email (F041)
     * Triggers BC to resend the eSIM email, which may also trigger N009 callback
     * Per API docs: F041 requires orderId (BC's internal ID) + email
     * 
     * @param string $bcOrderId - BC platform's orderId (from F040 response)
     * @param string $email - email to resend to
     * @return array
     */
    public function resendEsimEmail(string $bcOrderId, string $email): array
    {
        return $this->invokeApi('F041', [
            'orderId' => $bcOrderId,
            'email' => $email,
        ]);
    }
}
