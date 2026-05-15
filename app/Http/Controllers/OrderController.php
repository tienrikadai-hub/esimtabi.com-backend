<?php

namespace App\Http\Controllers;

use App\Jobs\UpdateEsimInfoJob;
use App\Mail\EsimInfoMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use App\Mail\OrderPaidMail;
use App\Mail\OrderThankYouMail;
use App\Models\Country;
use App\Models\Esim;
use App\Models\News;
use App\Models\Order;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Services\BillionConnectService;
use App\Services\JoytelService;
use App\Services\MamiProxyService;
use App\Http\Controllers\Api\CollaboratorIccidController;

class OrderController extends Controller
{

    public function index(Request $request)
    {
        $limit = $request->input('limit', 10);
        $page = $request->input('page', 1);
        $search = $request->input('search'); // Tìm theo mã đơn hàng
        $status = $request->input('status'); // Tìm theo trạng thái

        $query = Order::query();

        // Tìm kiếm theo mã đơn hàng (order_code)
        if (!empty($search)) {
            $query->where('order_code', 'like', '%' . $search . '%');
        }

        // Lọc theo trạng thái
        if (!empty($status)) {
            $query->where('status', $status);
        }

        // Sort by latest orders first
        $query->orderBy('created_at', 'desc');

        // 4. Phân trang
        /** @var \Illuminate\Pagination\LengthAwarePaginator $orders */
        $orders = $query->paginate($limit, ['*'], 'page', $page);

        // 5. Decode JSON trên từng item trong collection
        $orders->getCollection()->transform(function ($order) {
            if (!empty($order->esim_info) && !is_array($order->esim_info)) {
                $order->esim_info = json_decode($order->esim_info, true);
            }
            if (!empty($order->product_list) && !is_array($order->product_list)) {
                $order->product_list = json_decode($order->product_list, true);
            }
            if (!empty($order->payment_info) && !is_array($order->payment_info)) {
                $order->payment_info = json_decode($order->payment_info, true);
            }
            return $order;
        });

        return response()->json($orders);
    }

    public function checkUsage(Request $request, $id)
    {
        $order = Order::find($id);

        if (!$order) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        // Allow ONLY the owner to check usage
        $user = Auth::user();
        if ($order->created_by != $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            $rcodeParam = $request->query('rcode');
            
            // Lấy thông tin eSIM hiện tại
            $currentEsimList = $order->esim_info ?? [];
            if (!is_array($currentEsimList)) {
                $currentEsimList = json_decode($currentEsimList, true) ?? [];
            }
            
            // Cần lấy supplier từ product_list để request bằng service tương ứng
            $productList = $order->product_list ?? [];
            if (!is_array($productList)) {
                $productList = json_decode($productList, true) ?? [];
            }
            
            $supplierMap = []; // Maps target id (wmproduct_id) to its supplier name
            foreach ($productList as $product) {
                if (!empty($product['id'])) {
                    $esimDb = Esim::where('wmproduct_id', $product['id'])->first();
                    if (!$esimDb) {
                        $esimDb = Esim::find($product['id']);
                    }
                    if ($esimDb && $esimDb->supplier) {
                        $supplierMap[$product['id']] = $esimDb->supplier;
                    }
                }
            }

            // Gọi logic của CollaboratorIccidController để chuẩn hóa format
            // Thay vì copy lại >200 lines, sử dụng trực tiếp controller kia thông qua instantiate
            $collabController = new CollaboratorIccidController();
            
            // Xử lý list ICCID
            $finalList = $currentEsimList;
            $updated = false;

            foreach ($finalList as $index => &$item) {
                // Lọc theo rcode nếu có truyền
                if ($rcodeParam && (empty($item['redemptionCode']) || $item['redemptionCode'] !== $rcodeParam)) {
                    continue;
                }
                
                $iccid = $item['iccid'] ?? null;
                if (!$iccid) {
                    continue; // Skip nếu chưa có iccid
                }
                
                // Xác định supplier dựa theo thứ tự tương ứng trong productList
                // Giả định esim_info items corresponding to product_list items
                $productTarget = $productList[$index] ?? null;
                $supplier = 'worldmove'; // default
                
                if ($productTarget && !empty($productTarget['id']) && isset($supplierMap[$productTarget['id']])) {
                    $supplier = strtolower($supplierMap[$productTarget['id']]);
                }
                
                // Gán Joytel theo cú pháp service
                if ($supplier == 'joytel_esim') {
                    $supplier = 'joytel';
                }

                $providerResult = ['success' => false];
                
                // Route query dựa theo supplier thực sự của thẻ này
                try {
                    switch ($supplier) {
                        case 'billionconnect':
                        case 'billion_connect':
                            $providerResult = $this->queryBC($iccid, $collabController);
                            break;
                            
                        case 'simplifytrip':
                        case 'simplify_trip':
                            $providerResult = $this->queryST($iccid, $collabController);
                            break;
                            
                        case 'joytel':
                        case 'joytel_esim':
                            $providerResult = $this->queryJoytel($iccid, $collabController);
                            break;
                            
                        default: // worldmove, fastmove, unknown
                            $providerResult = $this->queryWorldmove($iccid, $collabController);
                            break;
                    }
                    
                    // Thử fallback nếu nhà mạng detect sai hoặc auto check
                    if (!$providerResult['success']) {
                        $fallbackProviders = array_diff(['worldmove', 'billionconnect', 'simplifytrip', 'joytel'], [$supplier]);
                        foreach ($fallbackProviders as $fallbackStr) {
                            $fallbackRes = match ($fallbackStr) {
                                'worldmove' => $this->queryWorldmove($iccid, $collabController),
                                'billionconnect' => $this->queryBC($iccid, $collabController),
                                'simplifytrip' => $this->queryST($iccid, $collabController),
                                'joytel' => $this->queryJoytel($iccid, $collabController),
                            };
                            if ($fallbackRes['success'] ?? false) {
                                $providerResult = $fallbackRes;
                                break;
                            }
                        }
                    }
                    
                } catch (\Exception $e) {
                    Log::error("Failed fetching usage for iccid $iccid", ['error' => $e->getMessage()]);
                }
                
                // Nếu query thành công, update data format EsimUsageInfo giống frontend kì vọng
                if (isset($providerResult['success']) && $providerResult['success']) {
                    $data = $providerResult['data'] ?? [];
                    $totalLimit = $data['data_usage']['total'] ?? null;
                    $usedMB = $data['data_usage']['used'] ?? 0;
                    $usedGB = round($usedMB / 1024, 2);

                    $item = array_merge($item, [
                        'iccid' => $iccid,
                        'product_name' => $data['product_name'] ?? $item['product_name'] ?? 'eSIM Plan',
                        'expiration_date' => $data['expiry_date'] ?? $item['expiration_date'] ?? null,
                        'activation_date' => $data['activation_date'] ?? $item['activation_date'] ?? null,
                        'install_date' => $item['install_date'] ?? null, // Will use activation_events later
                        'history' => $data['activation_events'] ?? $item['history'] ?? [], // mapped history
                        'daily_usage' => $data['daily_usage'] ?? $item['daily_usage'] ?? [],
                        'status' => $data['status_raw'] == '1' ? 'ACTIVATED' : ($data['status_raw'] == '2' || $data['status_raw'] == '6' ? 'EXPIRED' : ($data['status_raw'] == '0' ? 'INACTIVE' : 'ACTIVATED')),
                        'status_label' => $data['status'] ?? $item['status_label'] ?? 'Không xác định',
                        'device' => $data['device'] ?? $item['device'] ?? 'Chưa ghi nhận',
                        'usage' => [
                            'used_bytes' => $usedMB * 1024 * 1024, // Legacy
                            'used_display' => $usedGB >= 1 ? $usedGB . ' GB' : $usedMB . ' MB',
                            'used_value' => $usedMB,
                            'used' => $usedMB, // Frontend Legacy
                            'total' => $totalLimit,
                            'unit' => 'MB',
                            'percentage' => ($totalLimit && $totalLimit > 0) ? round(($usedMB / $totalLimit) * 100, 1) : 0
                        ]
                    ]);
                    $updated = true;
                }
            }

            if ($updated) {
                $order->esim_info = $finalList;
                $order->save();
            }

            // Return THE EXACT list for React frontend `OrderCard.tsx` parsing
            return response()->json([
                'success' => true,
                'data' => $finalList,
                'resultcode' => '000', // Bổ sung cho frontend QRCode API cũ không bị failed (Backwards compatibility)
                'resultmsg' => 'Success',
                // Tích hợp cho QRCode frontend nếu có truyền rcode duy nhất
                'totalUsage' => $updated && count($finalList)>0 ? round(($finalList[0]['usage']['used'] ?? 0) * 1024 * 1024) : 0,
                'remainingUsage' => $updated && count($finalList)>0 ? round((($finalList[0]['usage']['total'] ?? 0) - ($finalList[0]['usage']['used'] ?? 0)) * 1024 * 1024) : 0,
                'useSDate' => $updated && count($finalList)>0 ? ($finalList[0]['activation_date'] ?? null) : null,
                'useEDate' => $updated && count($finalList)>0 ? ($finalList[0]['expiration_date'] ?? null) : null,
            ]);

        } catch (Exception $e) {
            Log::error('Check Usage Error Multi: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Lỗi kết nối Provider: ' . $e->getMessage()], 500);
        }
    }
    
    /**
     * Helper routes using reflection/calling private methods inside CollaboratorIccidController
     * We invoke directly with standard APIs
     */
    private function queryWorldmove($iccid, CollaboratorIccidController $collab) {
        $reflection = new \ReflectionMethod(get_class($collab), 'tryWorldmoveFormatted');
        $reflection->setAccessible(true);
        return $reflection->invoke($collab, $iccid);
    }
    
    private function queryBC($iccid, CollaboratorIccidController $collab) {
        $reflection = new \ReflectionMethod(get_class($collab), 'tryBillionConnect');
        $reflection->setAccessible(true);
        return $reflection->invoke($collab, $iccid);
    }
    
    private function queryST($iccid, CollaboratorIccidController $collab) {
        $res = (new MamiProxyService())->checkIccid($iccid, 'simplifytrip');
        if ($res['success'] ?? false) {
            $reflection = new \ReflectionMethod(get_class($collab), 'normalizeSimplifyTripProxyResponse');
            $reflection->setAccessible(true);
            return $reflection->invoke($collab, $res);
        }
        return $res;
    }
    
    private function queryJoytel($iccid, CollaboratorIccidController $collab) {
        return (new JoytelService())->checkIccid($iccid);
    }

    public function store(Request $request)
    {

        $validated = $request->validate([
            'customer_name' => 'required|string',
            'customer_email' => 'nullable|email',
            'customer_phone' => 'nullable|string',
            'product_list' => 'required|array',
        ]);

        try {
            $totalPrice = 0;

            foreach ($validated['product_list'] as $product) {
                if (!isset($product['price'], $product['quantity'])) {
                    return response()->json([
                        'message' => 'Dữ liệu sản phẩm không hợp lệ',
                        'product' => $product
                    ], 422);
                }

                $totalPrice += $product['price'] * $product['quantity'];
            }

            // Map product IDs to wmproduct_id if necessary
            $updatedProductList = [];
            foreach ($validated['product_list'] as $product) {
                // If ID is numeric, try to find the corresponding Esim and get wmproduct_id
                if (is_numeric($product['id'])) {
                    $esim = Esim::find($product['id']);
                    if ($esim && $esim->wmproduct_id) {
                        $product['id'] = $esim->wmproduct_id;
                    }
                }
                $updatedProductList[] = $product;
            }
            $validated['product_list'] = $updatedProductList;

            // Check if any product is a fixed eSIM
            $isFixedOrder = false;
            $productIds = array_column($validated['product_list'], 'id');
            if (!empty($productIds)) {
                $isFixedOrder = Esim::where(function ($query) use ($productIds) {
                    $query->whereIn('wmproduct_id', $productIds)
                        ->orWhereIn('product_id', $productIds)
                        ->orWhereIn('id', $productIds);
                })
                    ->where('is_fixed', true)
                    ->exists();
            }


            $discountAmount = $request->input('discount_amount', 0);
            $voucher = null;
            if ($request->input('voucher_code')) {
                $voucher = Voucher::where('code', $request->input('voucher_code'))->first();
            }

            if ($voucher) {
                if ($voucher->type === 'percentage') {
                    $discountAmount = $totalPrice * ($voucher->value_percent / 100);
                    $finalPrice = $totalPrice - $discountAmount;
                } elseif ($voucher->type === 'fixed') {
                    $discountAmount = $voucher->value_fixed;
                    $finalPrice = $totalPrice - $discountAmount;
                } else {
                    // Invalid discount type, use original price
                    $discountAmount = 0;
                    $finalPrice = $totalPrice;
                }

                // Check if order meets minimum amount requirement
                if ($voucher->min_order_amount && $totalPrice < $voucher->min_order_amount) {
                    $discountAmount = 0;
                    $finalPrice = $totalPrice;
                }
            } else {
                $finalPrice = $totalPrice - $discountAmount;
            }

            $totalPrice = $finalPrice;

            $order = Order::create([
                'order_code' => 'ESIM' . time(),
                'customer_name' => $validated['customer_name'],
                'customer_email' => $validated['customer_email'],
                'customer_phone' => $validated['customer_phone'],
                'total_price' => $totalPrice,
                'status' => 'pending',
                'product_list' => json_encode($validated['product_list']),
                'voucher_code' => $request->input('voucher_code'),
                'discount_amount' => $request->input('discount_amount'),
                'product_type' => $request->input('product_type') ?? 'QR_CORE',
                'address' => $request->input('address') ?? '',
                'payment_method' => $request->input('payment_method') ?? 'TRANSFER',
                'is_fixed' => $isFixedOrder,
            ]);



            if (env('SOCKET_PUSH_NOTIFICATION_ORDER')) {
                try {
                    Http::post(env('SOCKET_PUSH_NOTIFICATION_ORDER'), $order->toArray());
                } catch (\Throwable $e) {
                    Log::error('Socket notification failed: ' . $e->getMessage());
                }
            }

            return response()->json([
                'message' => 'Order placed successfully',
                'account_no' => env('VIETQR_ACCOUNT_NO'),
                'account_name' => env('VIETQR_ACCOUNT_NAME'),
                'bank_name' => env('VIETQR_BANK_NAME'),
                'order_code' => $order->order_code,
                'total_price' => $totalPrice,
                'order' => $order,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Lỗi khi tạo đơn hàng',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    function show($id)
    {
        $order = Order::where('id', $id)->first();
        if (!$order) {
            return response()->json(['message' => 'Không tìm thấy đơn hàng'], 404);
        }

        return response()->json($order);
    }


    public function sendBill(Request $request, Order $order)
    {
        if (!$order->customer_email) {
            return response()->json(['error' => 'Customer email not found.'], 400);
        }

        $order->status = 'paid';
        $order->save();

        Mail::to($order->customer_email)->send(new OrderPaidMail($order));

        return response()->json([
            'message' => 'Email xác nhận thanh toán đã được gửi.',
            'order_code' => $order->order_code,
        ]);
    }


    public function sendEmail(Request $request)
    {
        $order = Order::where('order_code', $request->input('order_id'))->first();
        if (!$order) {
            return response()->json(['error' => 'Không tìm thấy đơn hàng'], 404);
        }
        Mail::to($order->customer_email)->send(new EsimInfoMail($order));

        return response()->json([
            'message' => 'Email đã được gửi.',
            'order_code' => $order->order_code,
        ]);
    }


    public function myOrder()
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json(['error' => 'User not authenticated'], 401);
        }
        $orders = Order::where('created_by', $user->id)->get();
        $orders->transform(function ($order) {
            if (!empty($order->product_list) && !is_array($order->product_list)) {
                $order->product_list = json_decode($order->product_list, true);
            }
            if (!empty($order->esim_info) && !is_array($order->esim_info)) {
                $order->esim_info = json_decode($order->esim_info, true);
            }
            return $order;
        });
        return response()->json($orders);
    }


    // thay đổi trạng thái đơn hàng


    function updateStatus(Request $request, $id)
    {
        $status = $request->input('status');

        // Validate status value to prevent SQL truncation errors
        $allowedStatuses = ['pending', 'activated', 'failed'];
        if (!in_array($status, $allowedStatuses)) {
            return response()->json([
                'error' => 'Invalid status value. Allowed values are: ' . implode(', ', $allowedStatuses)
            ], 422);
        }

        $order = Order::where('id', $id)->first();
        if (!$order) {
            return response()->json(['error' => 'Không tìm thấy đơn hàng'], 404);
        }

        $order->status = $status;
        $order->save();

        return response()->json($order);
    }
    // xóa đơn hàng
    function destroy($id)
    {
        $order = Order::where('id', $id)->first();
        if (!$order) {
            return response()->json(['error' => 'Không tìm thấy đơn hàng'], 404);
        }
        $order->delete();
        return response()->json(['message' => 'Đơn hàng đã được xóa'], 200);
    }


    function statistics(Request $request)
    {
        // Lấy tham số filter từ request
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $month = $request->input('month'); // Format: YYYY-MM
        $year = $request->input('year'); // Format: YYYY

        // tổng số đơn hàng thành công (có filter thời gian)
        $totalSuccessOrdersQuery = Order::where('status', 'activated');
        if ($startDate && $endDate) {
            $totalSuccessOrdersQuery->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($month) {
            $totalSuccessOrdersQuery->whereYear('created_at', substr($month, 0, 4))
                ->whereMonth('created_at', substr($month, 5, 2));
        } elseif ($year) {
            $totalSuccessOrdersQuery->whereYear('created_at', $year);
        }
        $totalSuccessOrders = $totalSuccessOrdersQuery->count();

        // số tài khoản (có filter thời gian)
        $totalUsersQuery = User::query();
        if ($startDate && $endDate) {
            $totalUsersQuery->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($month) {
            $totalUsersQuery->whereYear('created_at', substr($month, 0, 4))
                ->whereMonth('created_at', substr($month, 5, 2));
        } elseif ($year) {
            $totalUsersQuery->whereYear('created_at', $year);
        }
        $totalUsers = $totalUsersQuery->count();

        // top quốc gia tìm kiếm nhiều (giữ nguyên - không filter theo thời gian)
        $topCountries = Country::select('name', 'count_search', 'flag_url')
            ->orderBy('count_search', 'desc')
            ->take(10)
            ->get();


        // tính doanh thu đơn hàng đã thành công (có filter thời gian)
        $totalRevenueQuery = Order::where('status', 'activated');
        if ($startDate && $endDate) {
            $totalRevenueQuery->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($month) {
            $totalRevenueQuery->whereYear('created_at', substr($month, 0, 4))
                ->whereMonth('created_at', substr($month, 5, 2));
        } elseif ($year) {
            $totalRevenueQuery->whereYear('created_at', $year);
        }
        $totalRevenue = $totalRevenueQuery->sum(\Illuminate\Support\Facades\DB::raw('total_price - COALESCE(discount_amount, 0)'));


        //tổng tiền mã giảm giá đã dùng tháng này

        $totalDiscountAmountQuery = Order::where('status', 'activated');
        if ($startDate && $endDate) {
            $totalDiscountAmountQuery->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($month) {
            $totalDiscountAmountQuery->whereYear('created_at', substr($month, 0, 4))
                ->whereMonth('created_at', substr($month, 5, 2));
        } elseif ($year) {
            $totalDiscountAmountQuery->whereYear('created_at', $year);
        }
        $totalDiscountAmount = $totalDiscountAmountQuery->sum('discount_amount');



        // tính tổng bài viết (có filter thời gian)
        $totalPostsQuery = News::query();
        if ($startDate && $endDate) {
            $totalPostsQuery->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($month) {
            $totalPostsQuery->whereYear('created_at', substr($month, 0, 4))
                ->whereMonth('created_at', substr($month, 5, 2));
        } elseif ($year) {
            $totalPostsQuery->whereYear('created_at', $year);
        }
        $totalPosts = $totalPostsQuery->count();

        // Top collaborators với filter theo ngày/tháng
        $topCollaboratorsQuery = Order::select('collaborator_id')
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw('SUM(total_price) as total_revenue')
            ->selectRaw('SUM(commission_amount) as total_commission')
            ->whereNotNull('collaborator_id')
            ->where('status', 'activated');

        // Áp dụng filter theo thời gian
        if ($startDate && $endDate) {
            $topCollaboratorsQuery->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($month) {
            $topCollaboratorsQuery->whereYear('created_at', substr($month, 0, 4))
                ->whereMonth('created_at', substr($month, 5, 2));
        } elseif ($year) {
            $topCollaboratorsQuery->whereYear('created_at', $year);
        }

        $topCollaborators = $topCollaboratorsQuery
            ->groupBy('collaborator_id')
            ->orderBy('total_revenue', 'desc')
            ->take(10)
            ->with(['collaborator:id,name,email,code,company_name'])
            ->get()
            ->map(function ($item) {
                return [
                    'collaborator' => $item->collaborator,
                    'total_orders' => $item->total_orders,
                    'total_revenue' => (int) $item->total_revenue,
                    'total_commission' => (int) $item->total_commission,
                ];
            });

        // Lịch sử giao dịch gần nhất (10 giao dịch) - có filter thời gian
        $recentTransactionsQuery = WalletTransaction::with(['collaborator:id,name,email,code,company_name'])
            ->orderBy('created_at', 'desc');
        if ($startDate && $endDate) {
            $recentTransactionsQuery->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($month) {
            $recentTransactionsQuery->whereYear('created_at', substr($month, 0, 4))
                ->whereMonth('created_at', substr($month, 5, 2));
        } elseif ($year) {
            $recentTransactionsQuery->whereYear('created_at', $year);
        }



        // lấy doanh thu của các gói nếu có tồn tại trong bảng orders

        // Tính doanh thu thực tế (đã trừ discount) theo gói
        $packageRevenue = Order::where('status', 'activated')
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(JSON_UNQUOTE(product_list), '$[0].id')) AS product_id")
            // Doanh thu = tổng tiền sau khi đã áp mã giảm giá
            ->selectRaw("SUM(total_price - COALESCE(discount_amount, 0)) AS revenue")
            // Tính tổng số lượng đã bán theo gói
            ->selectRaw("SUM(JSON_UNQUOTE(JSON_EXTRACT(JSON_UNQUOTE(product_list), '$[0].quantity'))) AS total_sold")
            // apply time filter before grouping
            ->when($startDate && $endDate, fn($q) => $q->whereBetween('created_at', [$startDate, $endDate]))
            ->when($month && !$startDate, fn($q) => $q->whereYear('created_at', substr($month, 0, 4))
                ->whereMonth('created_at', substr($month, 5, 2)))
            ->when($year && !$month && !$startDate, fn($q) => $q->whereYear('created_at', $year))
            ->groupBy('product_id')
            ->get()
            ->map(function ($item) {
                $esim = Esim::where('wmproduct_id', $item->product_id)->first();
                return [
                    'product_id' => $item->product_id,
                    'name' => $esim ? $esim->product_name_vi : 'Unknown',
                    'revenue' => (int) $item->revenue, // đã là tổng tiền sau giảm giá
                    'total_sold' => (int) $item->total_sold, // tổng số lượng đã bán
                ];
            })
            ->sortByDesc('revenue')
            ->values();



        // Doanh thu theo ngày cho biểu đồ (30 ngày gần nhất)
        $days = 30;
        $revenueChartQuery = Order::where('status', 'activated')
            ->selectRaw('DATE(created_at) as date, SUM(total_price) as revenue')
            ->groupBy('date')
            ->orderBy('date', 'asc');

        // Áp dụng filter thời gian cho biểu đồ
        if ($startDate && $endDate) {
            $revenueChartQuery->whereBetween('created_at', [$startDate, $endDate]);
            $chartStart = \Carbon\Carbon::parse($startDate);
            $chartEnd = \Carbon\Carbon::parse($endDate);
        } elseif ($month) {
            $revenueChartQuery->whereYear('created_at', substr($month, 0, 4))
                ->whereMonth('created_at', substr($month, 5, 2));
            $chartStart = \Carbon\Carbon::parse($month . '-01');
            $chartEnd = $chartStart->copy()->endOfMonth();
        } elseif ($year) {
            $revenueChartQuery->whereYear('created_at', $year);
            $chartStart = \Carbon\Carbon::parse($year . '-01-01');
            $chartEnd = \Carbon\Carbon::parse($year . '-12-31');
        } else {
            // Mặc định lấy 30 ngày gần nhất
            $revenueChartQuery->where('created_at', '>=', now()->subDays($days));
            $chartStart = now()->subDays($days);
            $chartEnd = now();
        }

        $revenueChartData = $revenueChartQuery->get();

        // Tạo mảng đầy đủ các ngày trong khoảng thời gian
        $revenueByDate = [];
        $current = $chartStart->copy();
        while ($current <= $chartEnd) {
            $dateStr = $current->format('Y-m-d');
            $revenueByDate[$dateStr] = 0; // Khởi tạo với giá trị 0
            $current->addDay();
        }

        // Điền dữ liệu thực tế vào mảng
        foreach ($revenueChartData as $item) {
            $revenueByDate[$item->date] = (float) $item->revenue;
        }

        // Tạo mảng kết quả cho biểu đồ
        $dailyRevenue = [];
        foreach ($revenueByDate as $date => $revenue) {
            $dailyRevenue[] = [
                'date' => $date,
                'revenue' => $revenue,
                'formatted_date' => \Carbon\Carbon::parse($date)->format('d/m/Y')
            ];
        }

        return response()->json([
            'totalSuccessOrders' => $totalSuccessOrders,
            'totalUsers' => $totalUsers,
            'top_countries' => $topCountries,
            'total_revenue' => (int) $totalRevenue,
            'total_posts' => $totalPosts,
            'top_collaborators' => $topCollaborators,
            'daily_revenue' => $dailyRevenue,
            'packageRevenue' => $packageRevenue,
            'totalDiscountAmount' => (int) $totalDiscountAmount,
        ]);
    }

    /**
     * Get top selling eSIM packages based on actual orders
     */
    public function getBestSellingPackages(Request $request)
    {
        $limit = $request->input('limit', 8);

        // Calculate top selling product IDs from successful orders (activated or paid)
        // Also ensure we only look at non-fixed orders
        $topProductIds = Order::whereIn('status', ['activated', 'paid'])
            ->where('is_fixed', false)
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(JSON_UNQUOTE(product_list), '$[0].id')) AS product_id")
            ->selectRaw("COUNT(*) as sales_count")
            ->groupBy('product_id')
            ->orderByDesc('sales_count')
            ->take(50) // Take more to allow for filtering in Esim table
            ->pluck('product_id');

        if ($topProductIds->isEmpty()) {
            // Fallback to count_buy if no orders yet
            $packages = Esim::with('region')
                ->where('product_price', '>', 0)
                ->where('le_sim', true)
                ->where('is_fixed', false)
                ->orderByDesc('count_buy')
                ->take($limit)
                ->get();
        } else {
            // Fetch full Esim models for these IDs, maintaining order
            // AND applying filters (is_fixed: false, price > 0)
            $packages = Esim::with('region')
                ->whereIn('wmproduct_id', $topProductIds)
                ->where('is_fixed', false)
                ->where('product_price', '>', 0)
                ->get()
                ->sortBy(function ($model) use ($topProductIds) {
                    return $topProductIds->search($model->wmproduct_id);
                })
                ->values()
                ->take($limit); // Now take the requested limit
        }

        // Enrich with flag_url from Country table if regional data is missing
        $packages->each(function ($pkg) {
            if ($pkg->region) {
                // Try to find a representative flag from countries table
                $country = \App\Models\Country::where('main_name', 'LIKE', '%' . $pkg->region->name . '%')
                    ->orWhere('name', 'LIKE', '%' . $pkg->region->name . '%')
                    ->first();

                if ($country) {
                    $pkg->region->flag_url = $country->flag_url;
                    $pkg->region->cca2 = $country->cca2;
                } else {
                    // Fallback for global/multi-region if needed
                    $pkg->region->flag_url = "https://flagcdn.com/w160/un.png"; // UN flag as fallback
                    $pkg->region->cca2 = "UN";
                }
            }
        });

        return response()->json($packages);
    }

    function testStatistics()
    {
        return response()->json([
            'message' => 'Test API works',
            'daily_revenue' => [
                ['date' => '2024-12-01', 'revenue' => 1000],
                ['date' => '2024-12-02', 'revenue' => 1500],
                ['date' => '2024-12-03', 'revenue' => 2000],
            ]
        ]);
    }

    function exchangeQrCode($id)
    {
        // Lấy thông tin đơn hàng theo order_code hoặc partner_order_code
        $order = Order::where('order_code', $id)
            ->orWhere('partner_order_code', $id)
            ->first();

        // === Fixed eSIM — trả carddata trực tiếp (GIỮ NGUYÊN) ===
        if ($order && $order->fixed_data) {
            $cardData = null;
            $parsed = parse_url($order->fixed_data);
            if (isset($parsed['query'])) {
                parse_str($parsed['query'], $queryParams);
                $cardData = $queryParams['carddata'] ?? null;
            }
            // Nếu fixed_data không có query string, dùng trực tiếp
            if (!$cardData) {
                $cardData = $order->fixed_data;
            }
            return response()->json([
                'data' => [
                    "qrcode" => $cardData,
                    "rcode" => '',
                    "qrcodeType" => 1,
                    "encStr" => "",
                    "resultcode" => "000",
                    "resultmsg" => "Success",
                    "iccid" => ""
                ],
                'order_id' => $order->id,
                'environment' => app()->environment(),
                'qr_code_type' => 0,
            ]);
        }

        // === Xác định supplier từ product_list ===
        $supplier = null;
        if ($order) {
            $productList = is_string($order->product_list) 
                ? json_decode($order->product_list, true) 
                : $order->product_list;
            // Handle double-encoded JSON (stored as "\"[{...}]\"" in DB)
            if (is_string($productList)) {
                $productList = json_decode($productList, true);
            }
            
            if (!empty($productList[0]['id'])) {
                $esim = Esim::where('wmproduct_id', $productList[0]['id'])->first();
                if (!$esim) {
                    $esim = Esim::find($productList[0]['id']);
                }
                $supplier = $esim->supplier ?? null;
            }
        }

        // === BillionConnect — F042 query order + N009 callback fallback ===
        if ($supplier === 'billionconnect' && $order && $order->partner_order_code) {
            try {
                $bcService = new \App\Services\BillionConnectService();
                
                // 1. Try F042 real-time query by channelOrderId
                $result = $bcService->queryOrderDetails($order->partner_order_code);
                
                if (($result['tradeCode'] ?? '') === '1000') {
                    $tradeData = $result['tradeData'] ?? [];
                    if (!is_array($tradeData)) $tradeData = [$tradeData];
                    $subOrders = $tradeData[0]['subOrderList'] ?? $tradeData;
                    $firstSub = is_array($subOrders) ? ($subOrders[0] ?? []) : [];
                    
                    $qrCode = $firstSub['qrCodeContent'] ?? $firstSub['lpaCode'] ?? $firstSub['qrCode'] ?? null;
                    $iccid = $firstSub['iccid'] ?? '';
                    
                    if ($qrCode) {
                        return response()->json([
                            'data' => [
                                "qrcode" => $qrCode,
                                "rcode" => '',
                                "qrcodeType" => 1,
                                "encStr" => "",
                                "resultcode" => "000",
                                "resultmsg" => "Success",
                                "iccid" => $iccid
                            ],
                            'order_id' => $order->id,
                            'environment' => app()->environment(),
                            'qr_code_type' => 0,
                            'supplier' => 'billionconnect',
                        ]);
                    }
                }
            } catch (\Exception $e) {
                Log::warning('exchangeQrCode BC F042 error (will try fallbacks)', ['error' => $e->getMessage()]);
            }
            
            // 2. Fallback: Check N009 callback data in bc_esim_callbacks table
            try {
                $callbackData = \Illuminate\Support\Facades\DB::table('bc_esim_callbacks')
                    ->where('channel_order_id', $order->partner_order_code)
                    ->where('callback_type', 'N009')
                    ->whereNotNull('lpa_code')
                    ->orderBy('created_at', 'desc')
                    ->first();
                
                if ($callbackData && $callbackData->lpa_code) {
                    return response()->json([
                        'data' => [
                            "qrcode" => $callbackData->lpa_code,
                            "rcode" => '',
                            "qrcodeType" => 1,
                            "encStr" => "",
                            "resultcode" => "000",
                            "resultmsg" => "Success",
                            "iccid" => $callbackData->iccid ?? ''
                        ],
                        'order_id' => $order->id,
                        'environment' => app()->environment(),
                        'qr_code_type' => 0,
                        'supplier' => 'billionconnect',
                    ]);
                }
            } catch (\Exception $e) {
                Log::warning('exchangeQrCode BC callback lookup error', ['error' => $e->getMessage()]);
            }
            
            // 3. Fallback: Use saved esim_info (from N009 callback or UpdateEsimInfoJob)
            if ($order->esim_info) {
                $info = is_string($order->esim_info) ? json_decode($order->esim_info, true) : $order->esim_info;
                $firstItem = is_array($info) ? ($info[0] ?? $info) : [];
                // Handle both key formats: F042 (lpaCode) and N009 callback (lpa_code/qr_code)
                $qrCode = $firstItem['lpaCode'] ?? $firstItem['lpa_code'] ?? $firstItem['qrCode'] ?? $firstItem['qr_code'] ?? null;
                if ($qrCode) {
                    return response()->json([
                        'data' => [
                            "qrcode" => $qrCode,
                            "rcode" => '',
                            "qrcodeType" => 1,
                            "encStr" => "",
                            "resultcode" => "000",
                            "resultmsg" => "Success",
                            "iccid" => $firstItem['iccid'] ?? ''
                        ],
                        'order_id' => $order->id,
                        'environment' => app()->environment(),
                        'qr_code_type' => 0,
                        'supplier' => 'billionconnect',
                    ]);
                }
            }
            
            // 4. No QR data available yet — return waiting message
            return response()->json([
                'data' => [
                    "qrcode" => null,
                    "rcode" => '',
                    "qrcodeType" => 1,
                    "encStr" => "",
                    "resultcode" => "001",
                    "resultmsg" => "eSIM đang được xử lý, vui lòng thử lại sau vài phút",
                    "iccid" => ''
                ],
                'order_id' => $order->id,
                'environment' => app()->environment(),
                'qr_code_type' => 0,
                'supplier' => 'billionconnect',
            ], 202);
        }

        // === SimplifyTrip — queryOrder ===
        if ($supplier === 'simplifytrip' && $order && $order->partner_order_code) {
            try {
                $stService = new \App\Services\SimplifyTripService();
                $result = $stService->queryOrder($order->partner_order_code);
                
                if ($result['success'] ?? false) {
                    $data = $result['data'] ?? [];
                    $items = $data['items'] ?? $data['lineItems'] ?? [];
                    $firstItem = $items[0] ?? [];
                    
                    $qrCode = $firstItem['lpaCode'] ?? $firstItem['qrCode'] ?? null;
                    $iccid = $firstItem['iccid'] ?? '';
                    
                    return response()->json([
                        'data' => [
                            "qrcode" => $qrCode,
                            "rcode" => '',
                            "qrcodeType" => 1,
                            "encStr" => "",
                            "resultcode" => "000",
                            "resultmsg" => "Success",
                            "iccid" => $iccid
                        ],
                        'order_id' => $order->id,
                        'environment' => app()->environment(),
                        'qr_code_type' => 0,
                        'supplier' => 'simplifytrip',
                    ]);
                }
                
                // Fallback to saved esim_info
                if ($order->esim_info) {
                    $info = is_string($order->esim_info) ? json_decode($order->esim_info, true) : $order->esim_info;
                    $firstItem = is_array($info) ? ($info[0] ?? $info) : [];
                    return response()->json([
                        'data' => [
                            "qrcode" => $firstItem['lpaCode'] ?? $firstItem['qrCode'] ?? null,
                            "rcode" => '',
                            "qrcodeType" => 1,
                            "encStr" => "",
                            "resultcode" => "000",
                            "resultmsg" => "Success",
                            "iccid" => $firstItem['iccid'] ?? ''
                        ],
                        'order_id' => $order->id,
                        'environment' => app()->environment(),
                        'qr_code_type' => 0,
                        'supplier' => 'simplifytrip',
                    ]);
                }
            } catch (\Exception $e) {
                Log::error('exchangeQrCode ST error', ['error' => $e->getMessage()]);
            }
        }

        // === Joytel eSIM — trả từ esim_info đã lưu ===
        if ($supplier === 'joytel_esim' && $order) {
            if ($order->esim_info) {
                $info = is_string($order->esim_info) ? json_decode($order->esim_info, true) : $order->esim_info;
                $firstItem = is_array($info) ? ($info[0] ?? $info) : [];
                return response()->json([
                    'data' => [
                        "qrcode" => $firstItem['lpaCode'] ?? $firstItem['qrCode'] ?? null,
                        "rcode" => '',
                        "qrcodeType" => 1,
                        "encStr" => "",
                        "resultcode" => "000",
                        "resultmsg" => "Success",
                        "iccid" => $firstItem['iccid'] ?? $firstItem['snCode'] ?? ''
                    ],
                    'order_id' => $order->id,
                    'environment' => app()->environment(),
                    'qr_code_type' => 0,
                    'supplier' => 'joytel_esim',
                ]);
            }
        }

        // === Worldmove — 3-step redemption flow (GIỮ NGUYÊN) ===
        $headers = [
            'Accept' => 'application/json, text/plain, */*',
            'Accept-Encoding' => 'gzip, deflate, br, zstd',
            'Accept-Language' => 'en-US,en;q=0.9',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'Host' => 'www.esimexchange.com',
            'Pragma' => 'no-cache',
            'Referer' => 'https://www.esimexchange.com/',
            'sec-ch-ua' => '"Not)A;Brand";v="8", "Chromium";v="138", "Brave";v="138"',
            'sec-ch-ua-mobile' => '?0',
            'sec-ch-ua-platform' => '"Windows"',
            'sec-fetch-dest' => 'empty',
            'sec-fetch-mode' => 'cors',
            'sec-fetch-site' => 'same-origin',
            'sec-gpc' => '1',
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/138.0.0.0 Safari/537.36'
        ];

        // Step 1: Initial API call
        $response = Http::withHeaders($headers)
            ->withoutVerifying()->get(env('API_STEP_1_REDEMPTION_TWO_EMITTER') . '?id=' . $id);

        if ($response->failed()) {
            return response()->json(['error' => 'Failed to fetch data from the API'], 500);
        }

        $data = $response->json();

        // Wait before next call
        sleep(3);

        // Step 2: Second API call with updated headers
        $headers['Content-Type'] = 'application/json;charset=UTF-8';
        $headers['Origin'] = 'https://www.esimexchange.com';

        if ($data['code'] === '000' && $data['mesg'] === 'success') {
            $step2Response = Http::withHeaders($headers)
                ->withoutVerifying()->post(env('API_STEP_2_REDEMPTION_TWO_EMITTER'), [
                        'rcode' => $id
                    ]);

            if ($step2Response->failed()) {
                return response()->json(['error' => 'Failed to execute step 2'], 500);
            }

            $step2Data = $step2Response->json();

            // Wait before final call
            sleep(3);

            // Step 3: Final API call
            if ($step2Data['code'] === 0) {
                $step3Response = Http::withHeaders($headers)
                    ->withoutVerifying()->post(env('API_STEP_3_REDEMPTION_TWO_EMITTER'), [
                            'rcode' => $id,
                            'qrcodeType' => 1
                        ]);

                if ($step3Response->failed()) {
                    return response()->json(['error' => 'Failed to execute step 3'], 500);
                }

                return response()->json([
                    'data' => $step3Response->json(),
                    'order_id' => $order?->id,
                    'environment' => app()->environment(),
                    'qr_code_type' => 0,
                ]);
            }
        }
    }


    // send order sim if job error 
    function sendInfoOrder($id)
    {
        $order = Order::find($id);
        if (!$order) {
            return response()->json(['error' => 'Không tìm thấy đơn hàng'], 404);
        }
        
        $email = $order->customer_email;
        if (!$email) {
            return response()->json(['error' => 'Khách hàng chưa có email'], 400);
        }

        // 1. Trạng thái đã có esim info -> Gửi thẳng Mail thông tin eSIM (Resend)
        if (!empty($order->esim_info) && $order->esim_info !== '[]' && $order->esim_info !== 'null') {
            Mail::to($email)->send(new EsimInfoMail($order));
            return response()->json(['message' => 'Đã gửi lại email thông tin eSIM cho khách hàng'], 200);
        }

        // 2. Trạng thái đã mua từ đối tác nhưng chưa có esim_info -> Yêu cầu lấy thẻ lại
        if ($order->partner_order_code) {
            UpdateEsimInfoJob::dispatch($order->order_code);
            return response()->json(['message' => 'Đã gửi yêu cầu lấy thẻ từ đối tác. Email sẽ tự động gửi sau ít phút.'], 200);
        }

        // 3. Trạng thái chưa mua từ đối tác (Job error/fallback) -> Thực hiện mua upstream
        $order_p_l = is_string($order->product_list) 
            ? json_decode($order->product_list, true) 
            : $order->product_list;

        $prodList = [];
        if ($order_p_l && is_array($order_p_l)) {
            foreach ($order_p_l as $item) {
                $prodList[] = [
                    "wmproductId" => $item['id'],
                    "qty" => $item['quantity'],
                ];
            }
        }

        $merchantId = env('MERCHANT_ID');
        $deptID = env('DEPT_ID');
        $pr_l = collect($order_p_l)->map(function ($item) {
            return $item['id'] . $item['quantity'];
        })->implode('');
        $secretKey = env('TOKEN');

        $encStr = generate_enc_str($merchantId, $deptID, $email, $pr_l, $secretKey);

        $payload = [
            "merchantId" => $merchantId,
            "deptId" => $deptID,
            "email" => $email,
            "prodList" => $prodList,
            "encStr" => $encStr,
            "systemMail" => false
        ];

        $response = Http::withoutVerifying()->post(env('API_MY_BUY_ESIM'), $payload);
        if ($response->successful() && $response['code'] === 0) {
            $partnerOrderId = $response['orderId'];
            $order->partner_order_code = $partnerOrderId;
            $order->status = 'activated';
            $order->partner_payload = json_encode($payload);
            $order->save();
            
            // Dispatch job to fetch QR & send mail
            UpdateEsimInfoJob::dispatch($order->order_code)->delay(now()->addMinutes(1));

            return response()->json(['message' => 'Đã móc nối mua thành công. Đang lấy thẻ và gửi email...'], 200);
        }

        return response()->json(['error' => 'Lỗi kết nối đối tác khi thực hiện mua lại'], 500);
    }


    public function sendStatusOrder(Request $request)
    {
        Http::post(env('SOCKET_SEND'), [
            'order_id' => $request->input('order_id'),
            'status' => $request->input('status'),
        ]);

        return response()->json(['message' => 'Cập nhật trạng thái đơn hàng thành công'], 200);
    }
}
