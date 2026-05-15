<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BillionConnectService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class CollaboratorIccidController extends Controller
{
    /**
     * Kiểm tra thông tin sử dụng của ICCID
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkUsage(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'iccid' => 'required|string|min:18|max:22',
        ], [
            'iccid.required' => 'Vui lòng nhập mã ICCID',
            'iccid.min' => 'Mã ICCID phải có ít nhất 18 ký tự',
            'iccid.max' => 'Mã ICCID không được vượt quá 22 ký tự',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $iccid = $request->input('iccid');
            
            // Gọi API kiểm tra ICCID từ đối tác
            $merchantId = env('MERCHANT_ID');
            $secretKey = env('TOKEN');
            
            // Tạo encStr để xác thực
            $encStr = sha1($merchantId . $iccid . $secretKey);

            $payload = [
                'merchantId' => $merchantId,
                'iccid' => $iccid,
                'encStr' => $encStr
            ];

            Log::info('Check ICCID usage request', [
                'iccid' => $iccid,
                'payload' => $payload
            ]);

            // Gọi API kiểm tra usage - dùng 3 endpoints như OrderController
            $encStrIccid = sha1($merchantId . $iccid . $secretKey);

            // API 1: Query Usage
            $respUsage = Http::withoutVerifying()
                ->timeout(30)
                ->post(env('API_QUERY_USAGE'), [
                    "merchantId" => $merchantId,
                    "iccid" => $iccid,
                    "encStr" => $encStrIccid
                ]);

            // API 2: Query Basic Info
            $respBasic = Http::withoutVerifying()
                ->timeout(30)
                ->post(env('API_QUERY_BASIC_INFO', 'https://fmshippingsys.fastmove.com.tw/Api/UseageDetail/queryBasicInfo'), [
                    "merchantId" => $merchantId,
                    "iccid" => $iccid,
                    "encStr" => $encStrIccid
                ]);

            // API 3: Query Progress
            $respProgress = Http::withoutVerifying()
                ->timeout(30)
                ->post(env('API_QUERY_PROGRESS', 'https://fmshippingsys.fastmove.com.tw/Api/UseageDetail/queryEsimProgresses'), [
                    "merchantId" => $merchantId,
                    "iccid" => $iccid,
                    "encStr" => $encStrIccid
                ]);

            Log::info('Check ICCID usage responses', [
                'usage_status' => $respUsage->status(),
                'basic_status' => $respBasic->status(),
                'progress_status' => $respProgress->status(),
            ]);

            $uData = $respUsage->successful() ? $respUsage->json() : [];
            $bData = $respBasic->successful() ? $respBasic->json() : [];
            $pData = $respProgress->successful() ? $respProgress->json() : [];

            Log::info('Check ICCID API Data', [
                'uData' => $uData,
                'bData' => $bData,
                'pData' => $pData
            ]);

            // Kiểm tra nếu tất cả đều fail
            if (!$respUsage->successful() && !$respBasic->successful() && !$respProgress->successful()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không thể kết nối đến hệ thống kiểm tra ICCID'
                ], 500);
            }

            // Parse và format dữ liệu trả về
            $usageData = $this->formatUsageDataFromAPIs($uData, $bData, $pData, $iccid);

            return response()->json([
                'success' => true,
                'message' => 'Lấy thông tin ICCID thành công',
                'data' => $usageData
            ]);

        } catch (\Exception $e) {
            Log::error('Check ICCID usage error', [
                'iccid' => $request->input('iccid'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi khi kiểm tra ICCID: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Format dữ liệu usage từ 3 APIs
     */
    private function formatUsageDataFromAPIs($uData, $bData, $pData, $iccid)
    {
        // Extract basic info from bData
        $firmName = $bData['firmName'] ?? null;
        $device = $bData['device'] ?? null;
        $simStatus = $uData['simStatus'] ?? $bData['status'] ?? null;
        
        // Extract usage data from uData
        $usedBytes = isset($uData['totalUsage']) ? (float) $uData['totalUsage'] : 0;
        $usedMB = round($usedBytes / 1024 / 1024, 2);
        
        // Get carrier and region from first item in itemList
        $carrier = null;
        $region = null;
        $totalMB = 0;
        
        if (!empty($uData['itemList']) && is_array($uData['itemList'])) {
            $firstItem = $uData['itemList'][0];
            $carrier = $firstItem['mnoname'] ?? null;
            $region = $firstItem['enus'] ?? $firstItem['zhtw'] ?? null;
        }
        
        // Try to get product name from firmName or construct from region
        $productName = $firmName;
        if (!$productName && $region) {
            $productName = $region . ' eSIM';
        }
        
        // Process Daily Usage
        $dailyUsage = [];
        if (!empty($uData['itemList']) && is_array($uData['itemList'])) {
            foreach ($uData['itemList'] as $dItem) {
                if (isset($dItem['usageDate']) || isset($dItem['date'])) {
                    $usageVal = $dItem['usage'] ?? $dItem['totalUsage'] ?? 0;
                    $dailyUsage[] = [
                        'date' => $dItem['usageDate'] ?? $dItem['date'],
                        'usage' => $usageVal,
                        'usage_mb' => round($usageVal / 1024 / 1024, 2),
                        'country' => $dItem['enus'] ?? null,
                        'carrier' => $dItem['mnoname'] ?? null
                    ];
                }
            }
        }
        
        // Parse timestamps
        // Note: WorldMove API returns UTC timestamps, we need to add 8 hours for display
        $parseTimestamp = function ($ts) {
            if (!$ts) return null;
            
            // If it's already a formatted string, return as is
            if (!is_numeric($ts)) {
                return $ts;
            }
            
            // If timestamp is in milliseconds, convert to seconds
            if (\strlen((string) $ts) >= 13) {
                $timestamp = $ts / 1000;
            } else {
                $timestamp = $ts;
            }
            
            // Add 8 hours (28800 seconds) to match WorldMove display (UTC+8)
            $timestamp += 28800;
            
            return gmdate('Y-m-d H:i:s', $timestamp);
        };
        
        // Use useSDate and useEDate directly from usage API (more accurate than progress events)
        $activationDate = null;
        $expirationDate = null;
        
        if (!empty($uData['useSDate'])) {
            $activationDate = $parseTimestamp($uData['useSDate']);
        }
        
        if (!empty($uData['useEDate'])) {
            $expirationDate = $parseTimestamp($uData['useEDate']);
        }
        
        // Check progress for install step status
        $installStep = null;
        if (!empty($pData['esimProgresses']) && \is_array($pData['esimProgresses'])) {
            foreach ($pData['esimProgresses'] as $event) {
                $pId = $event['notificationPointid'] ?? null;
                
                if ($pId == 6) { // Enable event
                    $installStep = 6;
                }
                if ($pId == 4 && !$installStep) { // Install event
                    $installStep = 4;
                }
            }
        }
        
        Log::info('Timestamp conversion debug', [
            'useSDate_raw' => $uData['useSDate'] ?? null,
            'useEDate_raw' => $uData['useEDate'] ?? null,
            'activation_date_converted' => $activationDate,
            'expiry_date_converted' => $expirationDate,
            'progressDate_raw' => $pData['esimProgresses'][0]['progressDate'] ?? null
        ]);
        
        // Status Mapping
        $statusLabel = 'Không xác định';
        if ($simStatus == 6 || $simStatus == 2) {
            $statusLabel = 'Đã hết hạn';
        } elseif ($simStatus == 1 || $installStep == 6) {
            $statusLabel = 'Đang hoạt động';
        } elseif ($installStep == 4) {
            $statusLabel = 'Đã cài đặt (Installed)';
        } elseif ($simStatus === 0) {
            $statusLabel = 'Chưa kích hoạt (Ready)';
        }
        
        // Calculate days
        $totalDays = 0;
        $usedDays = 0;
        $remainingDays = 0;
        
        if ($activationDate && $expirationDate) {
            $activationTime = strtotime($activationDate);
            $expirationTime = strtotime($expirationDate);
            $now = time();
            
            $totalDays = max(0, floor(($expirationTime - $activationTime) / 86400));
            $usedDays = max(0, floor(($now - $activationTime) / 86400));
            $remainingDays = max(0, floor(($expirationTime - $now) / 86400));
        }
        
        Log::info('Formatted usage data', [
            'product_name' => $productName,
            'carrier' => $carrier,
            'region' => $region,
            'device' => $device,
            'activation_date' => $activationDate,
            'expiry_date' => $expirationDate
        ]);
        
        // Parse activation events from esimProgresses
        $activationEvents = [];
        $eventLabels = [
            1 => 'Đã tải xuống (Downloaded)',
            2 => 'Đã cài đặt (Installed)',
            4 => 'Đã cài đặt (Install Confirmed)',
            5 => 'Đã tắt (Disabled)',
            6 => 'Đã kích hoạt (Enabled)',
            7 => 'Đã xoá (Deleted)',
        ];
        if (!empty($pData['esimProgresses']) && is_array($pData['esimProgresses'])) {
            foreach ($pData['esimProgresses'] as $event) {
                $pointId = $event['notificationPointid'] ?? null;
                $eventDate = null;
                if (!empty($event['progressDate'])) {
                    $eventDate = $parseTimestamp($event['progressDate']);
                }
                $activationEvents[] = [
                    'type' => $pointId,
                    'label' => $eventLabels[$pointId] ?? 'Sự kiện #' . $pointId,
                    'date' => $eventDate,
                ];
            }
            // Sort by date ascending
            usort($activationEvents, fn($a, $b) => strtotime($a['date'] ?? '0') - strtotime($b['date'] ?? '0'));
        }

        return [
            'iccid' => $iccid,
            'product_name' => $productName,
            'status' => $statusLabel,
            'status_raw' => $simStatus,
            'activation_date' => $activationDate,
            'expiry_date' => $expirationDate,
            'data_usage' => [
                'total' => $totalMB,
                'used' => $usedMB,
                'remaining' => max(0, $totalMB - $usedMB),
                'unit' => 'MB'
            ],
            'days_usage' => [
                'total' => $totalDays,
                'used' => $usedDays,
                'remaining' => $remainingDays
            ],
            'region' => $region,
            'carrier' => $carrier,
            'device' => $device,
            'daily_usage' => $dailyUsage,
            'activation_events' => $activationEvents,
            'last_updated' => now()->toDateTimeString()
        ];
    }

    /**
     * Format dữ liệu usage từ API (legacy - không dùng nữa)
     * 
     * @param array $data
     * @return array
     */
    private function formatUsageData($data)
    {
        return [
            'iccid' => $data['iccid'] ?? null,
            'product_name' => $data['productName'] ?? null,
            'status' => $this->translateStatus($data['status'] ?? null),
            'status_raw' => $data['status'] ?? null,
            'activation_date' => $data['activationDate'] ?? null,
            'expiry_date' => $data['expiryDate'] ?? null,
            'data_usage' => [
                'total' => $data['totalData'] ?? 0,
                'used' => $data['usedData'] ?? 0,
                'remaining' => $data['remainingData'] ?? 0,
                'unit' => $data['dataUnit'] ?? 'MB'
            ],
            'days_usage' => [
                'total' => $data['totalDays'] ?? 0,
                'used' => $data['usedDays'] ?? 0,
                'remaining' => $data['remainingDays'] ?? 0
            ],
            'region' => $data['region'] ?? null,
            'carrier' => $data['carrier'] ?? null,
            'last_updated' => now()->toDateTimeString()
        ];
    }

    /**
     * Dịch trạng thái sang tiếng Việt
     * 
     * @param string|null $status
     * @return string
     */
    private function translateStatus($status)
    {
        $statusMap = [
            'active' => 'Đang hoạt động',
            'inactive' => 'Chưa kích hoạt',
            'expired' => 'Đã hết hạn',
            'suspended' => 'Tạm ngưng',
            'cancelled' => 'Đã hủy',
        ];

        return $statusMap[strtolower($status ?? '')] ?? 'Không xác định';
    }

    /**
     * Dịch thông báo lỗi sang tiếng Việt
     * 
     * @param string $message
     * @return string
     */
    private function translateErrorMessage($message)
    {
        $errorMap = [
            'ICCID not found' => 'Không tìm thấy mã ICCID này',
            'Invalid ICCID' => 'Mã ICCID không hợp lệ',
            'ICCID not activated' => 'ICCID chưa được kích hoạt',
            'Service unavailable' => 'Dịch vụ tạm thời không khả dụng',
        ];

        foreach ($errorMap as $key => $value) {
            if (stripos($message, $key) !== false) {
                return $value;
            }
        }

        return $message;
    }

    /**
     * Kiểm tra thông tin eSIM từ BillionConnect API
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkBillionConnect(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'iccid' => 'required|string|min:18|max:22',
        ], [
            'iccid.required' => 'Vui lòng nhập mã ICCID',
            'iccid.min' => 'Mã ICCID phải có ít nhất 18 ký tự',
            'iccid.max' => 'Mã ICCID không được vượt quá 22 ký tự',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $iccid = $request->input('iccid');
            
            $billionService = new BillionConnectService();
            $result = $billionService->queryUsageByIccid($iccid);

            Log::info('BillionConnect check ICCID', [
                'iccid' => $iccid,
                'result' => $result
            ]);

            // Check if API call was successful
            // BillionConnect uses tradeCode instead of code
            $code = $result['code'] ?? $result['tradeCode'] ?? null;
            $message = $result['msg'] ?? $result['tradeMsg'] ?? 'Không thể lấy thông tin từ BillionConnect';
            
            if ($code !== '0000' && $code !== '200' && $code !== '1000') {
                Log::warning('BillionConnect API returned error', [
                    'code' => $code,
                    'message' => $message,
                    'result' => $result
                ]);
                
                // Translate common error messages
                $translatedMessage = $message;
                if ($code === '1003') {
                    $translatedMessage = 'Lỗi tham số API. Vui lòng kiểm tra lại cấu hình BillionConnect (App Secret, Channel ID)';
                } elseif ($code === '1004') {
                    $translatedMessage = 'ICCID này không có trong hệ thống BillionConnect. Vui lòng thử tab "Kiểm tra trực tiếp" hoặc "Từ đơn hàng"';
                }
                
                return response()->json([
                    'success' => false,
                    'message' => $translatedMessage,
                    'error_code' => $code,
                    'original_message' => $message
                ], 404);
            }

            $data = $result['data'] ?? $result['tradeData'] ?? [];
            
            // Check if data is empty
            if (empty($data)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không tìm thấy thông tin cho ICCID này trong hệ thống BillionConnect'
                ], 404);
            }

            // Format response data
            $formattedData = $this->formatBillionConnectData($data, $iccid);

            return response()->json([
                'success' => true,
                'message' => 'Lấy thông tin ICCID thành công',
                'data' => $formattedData
            ]);

        } catch (\Exception $e) {
            Log::error('BillionConnect check ICCID error', [
                'iccid' => $request->input('iccid'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi khi kiểm tra ICCID: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Format BillionConnect data to match our standard format
     */
    private function formatBillionConnectData($data, $iccid)
    {
        // Get first subOrder
        $subOrder = $data['subOrderList'][0] ?? [];
        
        // Parse status
        $planStatus = $subOrder['planStatus'] ?? 'unknown';
        $statusLabel = 'Không xác định';
        
        switch ($planStatus) {
            case '1':
            case 1:
                $statusLabel = 'Đang hoạt động';
                break;
            case '0':
            case 0:
                $statusLabel = 'Chưa kích hoạt';
                break;
            case '2':
            case 2:
                $statusLabel = 'Đã hết hạn';
                break;
            case '3':
            case 3:
                $statusLabel = 'Tạm ngưng';
                break;
        }

        // Calculate data usage from usageInfoList
        $usageInfoList = $subOrder['usageInfoList'] ?? [];
        $totalUsedBytes = 0;
        $dailyUsage = [];
        
        foreach ($usageInfoList as $usage) {
            $usedBytes = (float) ($usage['usageAmt'] ?? 0);
            $totalUsedBytes += $usedBytes;
            
            $dailyUsage[] = [
                'date' => $usage['usedDate'] ?? null,
                'usage' => $usedBytes,
                'usage_mb' => round($usedBytes / 1024 / 1024, 2)
            ];
        }
        
        $usedMB = round($totalUsedBytes / 1024 / 1024, 2);
        
        // Get total data (highFlowSize is in KB, -1 means unlimited)
        $highFlowSize = $subOrder['highFlowSize'] ?? 0;
        $totalMB = $highFlowSize > 0 ? round($highFlowSize / 1024, 2) : 0;
        
        // Calculate days
        $totalDays = (int) ($subOrder['totalDays'] ?? 0);
        $planStartTime = $subOrder['planStartTime'] ?? null;
        $planEndTime = $subOrder['planEndTime'] ?? null;
        
        $usedDays = 0;
        $remainingDays = $totalDays;
        
        if ($planStartTime) {
            $startTimestamp = strtotime($planStartTime);
            $now = time();
            $usedDays = max(0, floor(($now - $startTimestamp) / 86400));
            $remainingDays = max(0, $totalDays - $usedDays);
        }
        
        // Get country info
        $country = $subOrder['country'][0] ?? [];

        return [
            'iccid' => $iccid,
            'product_name' => $subOrder['skuName'] ?? null,
            'status' => $statusLabel,
            'status_raw' => $planStatus,
            'activation_date' => $planStartTime,
            'expiry_date' => $planEndTime,
            'data_usage' => [
                'total' => $totalMB,
                'used' => $usedMB,
                'remaining' => max(0, $totalMB - $usedMB),
                'unit' => 'MB',
                'unlimited' => $highFlowSize == -1
            ],
            'days_usage' => [
                'total' => $totalDays,
                'used' => $usedDays,
                'remaining' => $remainingDays
            ],
            'region' => $country['name'] ?? null,
            'carrier' => $country['operator'] ?? null,
            'order_no' => $data['orderId'] ?? null,
            'apn' => $country['apn'] ?? null,
            'daily_usage' => $dailyUsage,
            'last_updated' => now()->toDateTimeString()
        ];
    }

    /**
     * POST /api/ctv/check-iccid-auto
     * Phase 4: Smart Router — tự động nhận dạng provider, tra cứu ICCID
     */
    public function autoCheck(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'iccid' => 'required|string|min:10|max:30',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }

        $iccid = $request->input('iccid');
        
        // === Step 1: DB Lookup — identify provider ===
        $supplier = null;

        // Check api_purchases
        $apiPurchase = \Illuminate\Support\Facades\DB::table('api_purchases')
            ->where('iccid', $iccid)
            ->first();
        if ($apiPurchase) {
            $supplier = $apiPurchase->supplier;
        }

        // Check excels_esim_datas (fixed SIM)
        if (!$supplier) {
            $fixedSim = \App\Models\ExcelsEsimData::where('code', $iccid)->first();
            if ($fixedSim) {
                $supplier = 'fixed';
            }
        }

        // Check orders esim_info
        if (!$supplier) {
            $order = \App\Models\Order::where('esim_info', 'like', "%{$iccid}%")->first();
            if ($order) {
                // Detect supplier from product_list
                $productList = is_string($order->product_list) 
                    ? json_decode($order->product_list, true) 
                    : $order->product_list;
                if (!empty($productList[0]['id'])) {
                    $esim = \App\Models\Esim::where('wmproduct_id', $productList[0]['id'])->first();
                    if (!$esim) $esim = \App\Models\Esim::find($productList[0]['id']);
                    $supplier = $esim->supplier ?? null;
                }
            }
        }

        // === Step 2: If supplier known, query directly ===
        if ($supplier && $supplier !== 'fixed') {
            $result = $this->queryProviderDirect($iccid, $supplier);
            if ($result['success'] ?? false) {
                // Normalize proxy response for SimplifyTrip
                if ($supplier === 'simplifytrip') {
                    $result = $this->normalizeSimplifyTripProxyResponse($result);
                }
                return response()->json(array_merge($result, ['source' => $supplier]));
            }
        }

        // === Step 3: If unknown or direct failed, try all providers ===
        $results = [];

        // Try Worldmove (existing checkUsage logic)
        try {
            $wmResult = $this->tryWorldmoveFormatted($iccid);
            if ($wmResult['success'] ?? false) $results['worldmove'] = $wmResult;
        } catch (\Exception $e) { /* skip */ }

        // Try BillionConnect
        try {
            $bcMapped = $this->tryBillionConnect($iccid);
            if ($bcMapped['success'] ?? false) {
                $results['billionconnect'] = $bcMapped;
            }
        } catch (\Exception $e) { /* skip */ }

        // Try SimplifyTrip (via 4gmami proxy — esimtabi has no SIMPLI credentials)
        try {
            $stResult = (new \App\Services\MamiProxyService())->checkIccid($iccid, 'simplifytrip');
            if ($stResult['success'] ?? false) {
                $results['simplifytrip'] = $stResult;
            }
        } catch (\Exception $e) { /* skip */ }

        // Try Joytel
        try {
            $joytelService = new \App\Services\JoytelService();
            $joytelResult = $joytelService->checkIccid($iccid);
            if ($joytelResult['success'] ?? false) {
                $results['joytel'] = $joytelResult;
            }
        } catch (\Exception $e) { /* skip */ }

        // Return first successful result
        foreach (['worldmove', 'billionconnect', 'simplifytrip', 'joytel'] as $provider) {
            if (isset($results[$provider]) && ($results[$provider]['success'] ?? false)) {
                $resultData = $results[$provider];
                // Normalize proxy response for SimplifyTrip
                if ($provider === 'simplifytrip') {
                    $resultData = $this->normalizeSimplifyTripProxyResponse($resultData);
                }
                return response()->json(array_merge(
                    $resultData,
                    ['source' => $provider]
                ));
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'ICCID không tìm thấy trong bất kỳ nhà cung cấp nào',
            'tried' => array_keys($results),
        ], 404);
    }

    /**
     * Query a specific provider directly
     */
    private function queryProviderDirect(string $iccid, string $supplier): array
    {
        try {
            return match ($supplier) {
                'worldmove' => $this->tryWorldmoveFormatted($iccid),
                'billionconnect' => $this->tryBillionConnect($iccid),
                'simplifytrip' => (new \App\Services\MamiProxyService())->checkIccid($iccid, 'simplifytrip'),
                'joytel_esim', 'joytel' => (new \App\Services\JoytelService())->checkIccid($iccid),
                default => ['success' => false],
            };
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Try Worldmove — calls all 3 APIs and returns standardized IccidUsageData
     */
    private function tryWorldmoveFormatted(string $iccid): array
    {
        $merchantId = env('MERCHANT_ID');
        $secretKey = env('TOKEN');
        $encStr = sha1($merchantId . $iccid . $secretKey);

        $payload = [
            'merchantId' => $merchantId,
            'iccid' => $iccid,
            'encStr' => $encStr,
        ];

        // API 1: Query Usage
        $respUsage = Http::withoutVerifying()->timeout(10)
            ->post(env('API_QUERY_USAGE'), $payload);

        // API 2: Query Basic Info
        $respBasic = Http::withoutVerifying()->timeout(10)
            ->post(env('API_QUERY_BASIC_INFO', 'https://fmshippingsys.fastmove.com.tw/Api/UseageDetail/queryBasicInfo'), $payload);

        // API 3: Query Progress
        $respProgress = Http::withoutVerifying()->timeout(10)
            ->post(env('API_QUERY_PROGRESS', 'https://fmshippingsys.fastmove.com.tw/Api/UseageDetail/queryEsimProgresses'), $payload);

        // All must have at least one successful response
        if (!$respUsage->successful() && !$respBasic->successful() && !$respProgress->successful()) {
            return ['success' => false];
        }

        $uData = $respUsage->successful() ? $respUsage->json() : [];
        $bData = $respBasic->successful() ? $respBasic->json() : [];
        $pData = $respProgress->successful() ? $respProgress->json() : [];

        // Check if usage API returned an error code
        if (($uData['code'] ?? -1) !== 0 && empty($bData) && empty($pData)) {
            return ['success' => false];
        }

        $formattedData = $this->formatUsageDataFromAPIs($uData, $bData, $pData, $iccid);

        // Validate WM response has meaningful content
        // WM API returns code:0 for ANY ICCID even non-WM ones, with empty data
        $hasMeaningfulData = !empty($formattedData['carrier'])
            || !empty($formattedData['region'])
            || !empty($formattedData['activation_date'])
            || !empty($formattedData['device'])
            || ($formattedData['data_usage']['used'] ?? 0) > 0
            || !empty($uData['itemList']);

        if (!$hasMeaningfulData) {
            return ['success' => false, 'message' => 'WM returned empty data for this ICCID'];
        }

        return [
            'success' => true,
            'message' => 'Lấy thông tin ICCID thành công',
            'data' => $formattedData,
        ];
    }

    /**
     * Try BillionConnect — returns standardized IccidUsageData format
     */
    private function tryBillionConnect(string $iccid): array
    {
        $bcService = new BillionConnectService();
        $statusResult = $bcService->queryEsimStatus($iccid);
        
        if (($statusResult['tradeCode'] ?? '') !== '1000') {
            return ['success' => false];
        }

        // Parse activation events from F042 status history
        $bcEventLabels = [
            0 => 'Đã tạo đơn (Order Created)',
            1 => 'Đã tải xuống (Downloaded)',
            2 => 'Đã cài đặt (Installed)',
            3 => 'Đã kích hoạt (Activated)',
        ];
        $activationEvents = [];
        $statusHistory = $statusResult['tradeData'] ?? [];
        
        // F042 tradeData can be empty array for some ICCIDs
        if (!is_array($statusHistory) || empty($statusHistory)) {
            return ['success' => false, 'message' => 'ICCID không tìm thấy trong BillionConnect'];
        }

        // Sort and deduplicate events
        usort($statusHistory, fn($a, $b) => strtotime($a['recordTime'] ?? '0') - strtotime($b['recordTime'] ?? '0'));
        $seenStatuses = [];
        $orderId = null;
        foreach ($statusHistory as $record) {
            // Extract orderId from first record
            if (!$orderId && !empty($record['orderId'])) {
                $orderId = $record['orderId'];
            }
            $st = (string)($record['status'] ?? '');
            if (!isset($seenStatuses[$st])) {
                $seenStatuses[$st] = true;
                $activationEvents[] = [
                    'type' => (int)$st,
                    'label' => $bcEventLabels[(int)$st] ?? 'Sự kiện #' . $st,
                    'date' => $record['recordTime'] ?? null,
                ];
            }
        }

        // Call F046 for usage data — pass orderId from F042 (avoid second F042 call)
        $subOrder = null;
        if ($orderId) {
            $usageResult = $bcService->queryUsageByIccid($iccid, $orderId);
            $tradeData = $usageResult['tradeData'] ?? null;
            $subOrder = $tradeData['subOrderList'][0] ?? null;
        }

        // If F046 failed or no subOrder, return basic info from F042 events only
        if (!$subOrder) {
            return [
                'success' => true,
                'data' => [
                    'iccid' => $iccid,
                    'product_name' => 'eSIM',
                    'status' => !empty($activationEvents) 
                        ? ($bcEventLabels[end($activationEvents)['type'] ?? 0] ?? 'Không xác định')
                        : 'Không xác định',
                    'status_raw' => null,
                    'activation_date' => null,
                    'expiry_date' => null,
                    'data_usage' => ['total' => 0, 'used' => 0, 'remaining' => 0, 'unit' => 'MB'],
                    'days_usage' => ['total' => 0, 'used' => 0, 'remaining' => 0],
                    'region' => null,
                    'carrier' => null,
                    'activation_events' => $activationEvents,
                    'last_updated' => now()->toDateTimeString(),
                ],
            ];
        }
        
        // Calculate data usage from usageInfoList
        $totalUsedBytes = 0;
        if (!empty($subOrder['usageInfoList'])) {
            foreach ($subOrder['usageInfoList'] as $usage) {
                $totalUsedBytes += (int)($usage['usageAmt'] ?? 0);
            }
        }
        $totalUsedMB = round($totalUsedBytes / (1024 * 1024), 2);
        
        // Parse daily data cap (highFlowSize in KB, -1 = unlimited)
        $highFlowKB = (int)($subOrder['highFlowSize'] ?? 0);
        $dailyCapMB = $highFlowKB > 0 ? round($highFlowKB / 1024, 0) : 0;
        
        // Calculate total days and used days
        $totalDays = (int)($subOrder['totalDays'] ?? 0);
        $startTime = $subOrder['planStartTime'] ?? null;
        $endTime = $subOrder['planEndTime'] ?? null;
        $usedDays = 0;
        $remainingDays = $totalDays;
        
        if ($startTime) {
            $start = \Carbon\Carbon::parse($startTime);
            $usedDays = max(0, $start->diffInDays(now()));
            $remainingDays = max(0, $totalDays - $usedDays);
        }
        
        // Map planStatus to Vietnamese
        $statusMap = [
            '0' => 'Chưa kích hoạt',
            '1' => 'Đang hoạt động',
            '2' => 'Đã hết hạn',
            '3' => 'Đã huỷ',
        ];
        $planStatus = $subOrder['planStatus'] ?? '0';
        $statusText = $statusMap[$planStatus] ?? 'Không xác định';
        
        // Get carrier info
        $country = $subOrder['country'][0] ?? null;
        $carrier = $country['operator'] ?? null;
        $region = $country['name'] ?? null;

        return [
            'success' => true,
            'data' => [
                'iccid' => $iccid,
                'product_name' => $subOrder['skuName'] ?? 'BillionConnect eSIM',
                'status' => $statusText,
                'status_raw' => $planStatus,
                'activation_date' => $startTime,
                'expiry_date' => $endTime,
                'data_usage' => [
                    'total' => $dailyCapMB > 0 ? $dailyCapMB : 0,
                    'used' => $totalUsedMB,
                    'remaining' => $dailyCapMB > 0 ? max(0, $dailyCapMB - $totalUsedMB) : 0,
                    'unit' => 'MB',
                ],
                'days_usage' => [
                    'total' => $totalDays,
                    'used' => $usedDays,
                    'remaining' => $remainingDays,
                ],
                'region' => $region,
                'carrier' => $carrier,
                'activation_events' => $activationEvents,
                'last_updated' => now()->toDateTimeString(),
            ],
        ];
    }

    /**
     * Normalize SimplifyTrip proxy response to match CTV frontend IccidUsageData format
     * Proxy returns: events[{time, type(string), desc}]
     * Frontend expects: activation_events[{type(int), label, date}]
     */
    private function normalizeSimplifyTripProxyResponse(array $result): array
    {
        $data = $result['data'] ?? [];

        // Map events → activation_events
        if (isset($data['events']) && is_array($data['events'])) {
            $data['activation_events'] = array_map(function ($event) {
                return [
                    'type' => 0,
                    'label' => $event['type'] ?? $event['desc'] ?? 'Sự kiện',
                    'date' => $event['time'] ?? null,
                ];
            }, $data['events']);
            unset($data['events']);
        }

        // Fix days_usage.used: use total - remaining (more accurate than floor division)
        if (isset($data['days_usage'])) {
            $total = (int) ($data['days_usage']['total'] ?? 0);
            $remaining = (int) ($data['days_usage']['remaining'] ?? 0);
            $data['days_usage']['used'] = max(0, $total - $remaining);
        }

        $result['data'] = $data;
        return $result;
    }
}

