<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EsimActivation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EsimActivationController extends Controller
{
    /**
     * Lấy danh sách activation của CTV
     */
    public function index(Request $request)
    {
        $collaborator = $request->collaborator;

        $query = EsimActivation::byCollaborator($collaborator->id)
            ->with(['order'])
            ->orderBy('created_at', 'desc');

        // Filter by status
        if ($request->has('status') && $request->status != '') {
            $query->withStatus($request->status);
        }

        // Filter by ICCID
        if ($request->has('iccid') && $request->iccid != '') {
            $query->where('iccid', 'like', '%' . $request->iccid . '%');
        }

        // Filter by date range
        if ($request->has('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }

        if ($request->has('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        $activations = $query->paginate($request->get('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $activations
        ]);
    }

    /**
     * Lấy chi tiết activation theo ICCID
     */
    public function show(Request $request, $iccid)
    {
        $collaborator = $request->collaborator;

        $activation = EsimActivation::byIccid($iccid)
            ->byCollaborator($collaborator->id)
            ->with(['order'])
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => $activation
        ]);
    }

    /**
     * Tìm kiếm activation theo ICCID hoặc redemption code
     */
    public function search(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:3',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $collaborator = $request->collaborator;
        $query = $request->input('query');

        $activations = EsimActivation::byCollaborator($collaborator->id)
            ->where(function ($q) use ($query) {
                $q->where('iccid', 'like', '%' . $query . '%')
                    ->orWhere('redemption_code', 'like', '%' . $query . '%')
                    ->orWhere('order_code', 'like', '%' . $query . '%');
            })
            ->with(['order'])
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $activations
        ]);
    }

    /**
     * Thống kê activation
     */
    public function statistics(Request $request)
    {
        $collaborator = $request->collaborator;

        $stats = [
            'total_activations' => EsimActivation::byCollaborator($collaborator->id)->count(),
            'activated' => EsimActivation::byCollaborator($collaborator->id)->withStatus('activated')->count(),
            'pending' => EsimActivation::byCollaborator($collaborator->id)->withStatus('pending')->count(),
            'expired' => EsimActivation::byCollaborator($collaborator->id)->withStatus('expired')->count(),
            'cancelled' => EsimActivation::byCollaborator($collaborator->id)->withStatus('cancelled')->count(),
            'today_activations' => EsimActivation::byCollaborator($collaborator->id)
                ->whereDate('activated_at', today())
                ->count(),
            'this_month_activations' => EsimActivation::byCollaborator($collaborator->id)
                ->whereMonth('activated_at', now()->month)
                ->whereYear('activated_at', now()->year)
                ->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    /**
     * Kiểm tra usage của ICCID từ bảng esim_activations
     * Gọi API partner để lấy thông tin real-time
     */
    public function checkUsageFromActivation(Request $request)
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

        $collaborator = $request->collaborator;
        $iccid = $request->input('iccid');

        try {
            // Tìm activation trong database
            $activation = EsimActivation::byIccid($iccid)
                ->byCollaborator($collaborator->id)
                ->with(['order'])
                ->first();

            if (!$activation) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không tìm thấy ICCID này trong hệ thống của bạn'
                ], 404);
            }

            // Gọi API partner để lấy thông tin real-time - dùng 3 endpoints
            $merchantId = env('MERCHANT_ID');
            $secretKey = env('TOKEN');
            $encStrIccid = sha1($merchantId . $iccid . $secretKey);

            Log::info('Check ICCID usage from activation', [
                'iccid' => $iccid,
                'activation_id' => $activation->id
            ]);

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

            $uData = $respUsage->successful() ? $respUsage->json() : [];
            $bData = $respBasic->successful() ? $respBasic->json() : [];
            $pData = $respProgress->successful() ? $respProgress->json() : [];

            // Kiểm tra nếu tất cả đều fail
            if (!$respUsage->successful() && !$respBasic->successful() && !$respProgress->successful()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không thể kết nối đến hệ thống kiểm tra ICCID',
                    'activation_info' => [
                        'iccid' => $activation->iccid,
                        'product_name' => $activation->product_name,
                        'order_code' => $activation->order_code,
                        'status' => $activation->status,
                        'activated_at' => $activation->activated_at,
                    ]
                ], 500);
            }

            // Parse và format dữ liệu trả về
            $usageData = $this->formatUsageDataFromAPIs($uData, $bData, $pData, $iccid);

            // Thêm thông tin từ activation
            $usageData['activation_info'] = [
                'order_code' => $activation->order_code,
                'order_id' => $activation->order_id,
                'redemption_code' => $activation->redemption_code,
                'customer_email' => $activation->customer_email,
                'customer_phone' => $activation->customer_phone,
                'activated_at' => $activation->activated_at,
            ];

            return response()->json([
                'success' => true,
                'message' => 'Lấy thông tin ICCID thành công',
                'data' => $usageData
            ]);

        } catch (\Exception $e) {
            Log::error('Check ICCID usage from activation error', [
                'iccid' => $iccid,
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
        // Extract basic info
        $productName = $bData['productName'] ?? null;
        $simStatus = $uData['simStatus'] ?? null;
        
        // Extract usage data from uData
        $usedBytes = isset($uData['totalUsage']) ? (float) $uData['totalUsage'] : 0;
        $usedMB = round($usedBytes / 1024 / 1024, 2);
        
        // Get total data from bData (in MB)
        $totalMB = isset($bData['totalData']) ? (float) $bData['totalData'] : 0;
        
        // Process Daily Usage
        $dailyUsage = [];
        if (!empty($uData['itemList']) && is_array($uData['itemList'])) {
            foreach ($uData['itemList'] as $dItem) {
                if (isset($dItem['usageDate']) || isset($dItem['date'])) {
                    $usageVal = $dItem['usage'] ?? $dItem['totalUsage'] ?? 0;
                    $dailyUsage[] = [
                        'date' => $dItem['usageDate'] ?? $dItem['date'],
                        'usage' => $usageVal,
                        'usage_mb' => round($usageVal / 1024 / 1024, 2)
                    ];
                }
            }
        }
        
        // Extract activation info from progress
        $activationDate = null;
        $installDate = null;
        $installStep = null;
        
        if (!empty($pData['itemList']) && is_array($pData['itemList'])) {
            foreach ($pData['itemList'] as $event) {
                $pId = $event['notificationPointid'] ?? null;
                $time = $event['createTime'] ?? null;
                
                if ($pId == 6) { // Enable event
                    $activationDate = $time;
                    $installStep = 6;
                }
                if ($pId == 4) { // Install event
                    $installDate = $time;
                    if (!$installStep) $installStep = 4;
                }
            }
        }
        
        // Parse timestamps
        $parseTimestamp = function ($ts) {
            if (!$ts) return null;
            if (is_numeric($ts) && strlen((string) $ts) >= 13)
                return date('c', $ts / 1000);
            return $ts;
        };
        
        if (!$activationDate && !empty($uData['useSDate']))
            $activationDate = $parseTimestamp($uData['useSDate']);
        $expirationDate = !empty($uData['useEDate']) ? $parseTimestamp($uData['useEDate']) : ($uData['expireDate'] ?? null);
        
        // Status Mapping
        $statusLabel = 'Không xác định';
        if ($simStatus == 6) {
            $statusLabel = 'Đã hết hạn';
        } elseif ($simStatus == 1 || $installStep == 6) {
            $statusLabel = 'Đang hoạt động';
        } elseif ($installStep == 4) {
            $statusLabel = 'Đã cài đặt (Installed)';
        } elseif ($simStatus === 0) {
            $statusLabel = 'Chưa kích hoạt (Ready)';
        }
        
        // Calculate days
        $totalDays = $bData['totalDays'] ?? 0;
        $usedDays = 0;
        $remainingDays = $totalDays;
        
        if ($activationDate) {
            $activationTime = strtotime($activationDate);
            $now = time();
            $usedDays = max(0, floor(($now - $activationTime) / 86400));
            $remainingDays = max(0, $totalDays - $usedDays);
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
            'region' => $bData['region'] ?? null,
            'carrier' => $bData['carrier'] ?? null,
            'daily_usage' => $dailyUsage,
            'last_updated' => now()->toDateTimeString()
        ];
    }

    /**
     * Dịch trạng thái sang tiếng Việt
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
}
