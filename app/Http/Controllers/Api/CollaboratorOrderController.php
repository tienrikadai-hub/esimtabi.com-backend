<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Esim;
use App\Models\ExcelsEsimData;
use App\Models\Order;
use App\Models\Voucher;
use App\Models\WalletTransaction;
use App\Models\EsimActivation;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class CollaboratorOrderController extends Controller
{
    /**
     * Get orders for the authenticated collaborator
     */
    public function index(Request $request)
    {
        $collaborator = $request->collaborator;

        $query = Order::forCollaborator($collaborator->id)
            ->orderBy('created_at', 'desc');

        // Filter by status if provided
        if ($request->has('status') && $request->status != '') {
            $query->withStatus($request->status);
        }

        // Filter by date range if provided
        if ($request->has('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }

        if ($request->has('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }
        $orders = $query->paginate($request->get('per_page', 15));

        // 5. Decode JSON trên từng item trong collection
        $orders->getCollection()->transform(function ($order) {
            if (!empty($order->product_list)) {
                $order->product_list = json_decode($order->product_list, true);
            }
            if (!empty($order->payment_info)) {
                $order->payment_info = json_decode($order->payment_info, true);
            }
            return $order;
        });

        return response()->json([
            'success' => true,
            'data' => $orders
        ]);
    }

    /**
     * Create a new order for the collaborator
     */
    public function store(Request $request)
    {
        $collaborator = $request->collaborator;
        $validated = $request->validate([
            'customer_name' => 'required|string',
            'customer_email' => 'nullable|email',
            'customer_phone' => 'nullable|string',
            'product_list' => 'required|array',
            'product_type' => 'required|in:QR_CORE,PHYSICS',
        ]);

        try {
            DB::beginTransaction();

            $collaborator->load('level');

            $totalPrice = 0;

            // tìm đến voucher
            $voucher = Voucher::where('code', $request->input('voucher_code'))->first();
            // tăng số lượng sử dụng voucher
            if ($voucher) {
                $voucher->increment('used_count');
            }
            foreach ($validated['product_list'] as $key => $product) {
                if (!isset($product['price'], $product['quantity'])) {
                    return response()->json([
                        'message' => 'Dữ liệu sản phẩm không hợp lệ',
                        'product' => $product
                    ], 422);
                }

                // Recalculate price based on collaborator level if product has ID
                if (isset($product['id'])) {
                    $esim = Esim::find($product['id']);
                    if ($esim) {
                        // Calculate effective price based on collaborator level
                        $basePrice = $esim->ctv_price;

                        // Get discount rate from collaborator level
                        $discountRate = 0;
                        if ($collaborator->level) {
                            $minDiscount = $collaborator->level->min_discount_rate;
                            $maxDiscount = $collaborator->level->max_discount_rate;
                            $discountRate = ($minDiscount + $maxDiscount) / 2;
                        }

                        $effectivePrice = $basePrice * (1 - $discountRate / 100);

                        // Update the price in the product list
                        $validated['product_list'][$key]['price'] = $effectivePrice;
                    }
                }

                $totalPrice += $validated['product_list'][$key]['price'] * $product['quantity'];
            }

            // Apply discount
            // Calculate final price based on voucher type and amount
            $discountAmount = 0;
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

            // Check if collaborator has sufficient balance
            if ($collaborator->wallet_balance < $finalPrice) {
                return response()->json([
                    'type' => 'wallet',
                    'message' => 'Số dư ví không đủ để thực hiện giao dịch',
                    'required_amount' => $finalPrice
                ], 422);
            }


            $order_p_l = $validated['product_list'];
            if ($validated['product_type'] == 'QR_CORE') {
                $prodList = [];
                if ($order_p_l) {
                    foreach ($order_p_l as $item) {
                        if (isset($item['id'])) {
                            $esim = Esim::where('wmproduct_id', $item['id'])->first();
                            if ($esim && $esim->wmproduct_id) {
                                $prodList[] = [
                                    "wmproductId" => $esim->wmproduct_id,
                                    "qty" => $item['quantity'],
                                ];
                            }
                        }
                    }
                }


                $merchantId = env('MERCHANT_ID');
                $deptID = env('DEPT_ID');
                $email = $validated['customer_email'];
                $pr_l = collect($order_p_l)->map(function ($item) {
                    if (isset($item['id'])) {
                        $esim = Esim::where('wmproduct_id', $item['id'])->first();
                        if ($esim && $esim->wmproduct_id) {
                            return $esim->wmproduct_id . $item['quantity'];
                        }
                    }
                    return '';
                })->filter()->implode('');

                // kiểu tra xem sim có phải là sim cố định không
                $esim = Esim::where('wmproduct_id', $order_p_l[0]['id'])->first();


                // kiểm tra xem sim có phải là sim cố định không
                if ($esim && $esim->is_fixed === true) {
                    // lọc sim trong bảng excels esims data
                    $esim_data = ExcelsEsimData::where('package_code', $esim->wmproduct_id)->where('is_buy', false)->first();

                    if (!$esim_data) {
                        return response()->json([
                            'type' => 'outstock',
                            'message' => 'Sim hiện tại đã được bán hết'
                        ], 400);
                    }


                    // count số lượng 
                    $totalEsim = ExcelsEsimData::where('package_code', $esim->wmproduct_id)->where('is_buy', false)->count();
                    $quantity = $validated['product_list'][0]['quantity'];
                    // kiểm tra số lượng mua có đủ không
                    if ($totalEsim < $quantity) {
                        return response()->json([
                            'type' => 'outstock',
                            'message' => 'Số trong kho hiện tại còn ' . $totalEsim . ', Số lượng bạn chọn quá mức cho phép'
                        ], 400);
                    }

                    // Tính giá cho MỖI đơn hàng (không phải tổng)
                    $pricePerItem = $esim->ctv_price;

                    // Tính discount cho đơn đầu tiên (nếu có voucher)
                    $firstOrderDiscount = 0;
                    if ($voucher && $discountAmount > 0) {
                        // Áp dụng discount cho đơn đầu tiên
                        if ($voucher->type === 'percentage') {
                            $firstOrderDiscount = $pricePerItem * ($voucher->value_percent / 100);
                        } elseif ($voucher->type === 'fixed') {
                            // Với fixed discount, chỉ áp dụng cho đơn đầu (không chia đều)
                            $firstOrderDiscount = min($voucher->value_fixed, $pricePerItem);
                        }
                    }

                    $firstOrderPrice = $pricePerItem - $firstOrderDiscount;

                    // tạo đơn hàng
                    // chạy vòng lặp mua sim 

                    for ($i = 0; $i < $quantity; $i++) {
                        // Generate unique order code
                        $orderCode = 'ESIM' . time() . strtoupper(Str::random(4));

                        // Ensure order code is unique
                        while (Order::where('order_code', $orderCode)->exists()) {
                            $orderCode = 'ESIM' . time() . strtoupper(Str::random(4));
                        }

                        // Chỉ áp dụng voucher cho đơn hàng đầu tiên
                        $isFirstOrder = ($i === 0);
                        $orderPrice = $isFirstOrder ? $firstOrderPrice : $pricePerItem;
                        $orderVoucherCode = $isFirstOrder ? $request->input('voucher_code') : null;
                        $orderDiscountAmount = $isFirstOrder ? $firstOrderDiscount : 0;

                        $order = Order::create([
                            'order_code' => $orderCode,
                            'customer_name' => $validated['customer_name'],
                            'customer_email' => $validated['customer_email'],
                            'customer_phone' => $validated['customer_phone'],
                            'total_price' => $orderPrice,
                            'status' => 'pending',
                            'product_list' => json_encode($validated['product_list']),
                            'voucher_code' => $orderVoucherCode,
                            'discount_amount' => $orderDiscountAmount,
                            'product_type' => $validated['product_type'],
                            'collaborator_id' => $collaborator->id,
                            'payment_method' => 'TRANSFER',
                            'ctv_price' => $esim->ctv_price,
                            'is_fixed' => $esim->is_fixed,
                            'fixed_data' => $esim_data->qr,
                            'esim_info' => json_encode([
                                'iccid' => $esim_data->code,
                                'productName' => $esim->code,
                                'redemptionCode' => $esim_data->code,
                            ])

                        ]);



                        $order->status = 'activated';
                        $order->is_fixed = $esim->is_fixed;
                        $esim_data->is_buy = true;

                        // Lưu thông tin activation vào bảng esim_activations
                        try {
                            EsimActivation::create([
                                'iccid' => $esim_data->code,
                                'redemption_code' => $esim_data->code,
                                'product_name' => $esim->product_name,
                                'partner_order_code' => null, // Fixed sim không có partner order
                                'order_id' => $order->id,
                                'order_code' => $order->order_code,
                                'collaborator_id' => $collaborator->id,
                                'customer_email' => $validated['customer_email'],
                                'customer_phone' => $validated['customer_phone'],
                                'status' => 'activated',
                                'activated_at' => now(),
                                'raw_data' => [
                                    'iccid' => $esim_data->code,
                                    'productName' => $esim->product_name,
                                    'redemptionCode' => $esim_data->code,
                                    'qr' => $esim_data->qr,
                                ],
                            ]);
                        } catch (\Exception $e) {
                            Log::error('Failed to save eSIM activation for fixed sim', [
                                'order_code' => $order->order_code,
                                'error' => $e->getMessage()
                            ]);
                        }

                        // only subtract wallet when by success partner
                        // Deduct amount from collaborator wallet
                        $balanceBefore = $collaborator->wallet_balance;
                        $collaborator->wallet_balance -= $orderPrice;
                        $collaborator->save();
                        // Create wallet transaction record
                        WalletTransaction::create([
                            'collaborator_id' => $collaborator->id,
                            'type' => 'purchase',
                            'amount' => $orderPrice,
                            'balance_before' => $balanceBefore,
                            'balance_after' => $collaborator->wallet_balance,
                            'payment_method' => 'wallet',
                            'transaction_reference' => 'TOP' . strtoupper(Str::random(8)),
                            'description' => "Thanh toán đơn hàng {$order->order_code}",
                            'status' => 'completed'
                        ]);
                        $esim_data->save();
                        $order->save();

                        // Lấy esim_data tiếp theo cho lần lặp sau (nếu không phải lần cuối)
                        if ($i < $quantity - 1) {
                            $esim_data = ExcelsEsimData::where('package_code', $esim->wmproduct_id)
                                ->where('is_buy', false)
                                ->first();
                        }

                        DB::commit();
                    }

                    return response()->json([
                        'message' => 'Đơn hàng đã được tạo thành công',
                        'order' => $order
                    ], 201);
                } else {
                    // === Check if API eSIM (BC/ST/Joytel) before Worldmove ===
                    $apiSupplier = $esim->supplier ?? null;
                    
                    if (in_array($apiSupplier, ['billionconnect', 'simplifytrip', 'joytel_esim'])) {
                        // ========== API eSIM Purchase Flow (BC/ST/Joytel) ==========
                        $orderCode = 'ESIM' . time() . strtoupper(Str::random(4));
                        while (Order::where('order_code', $orderCode)->exists()) {
                            $orderCode = 'ESIM' . time() . strtoupper(Str::random(4));
                        }
                        
                        $purchaseResult = null;
                        $partnerOrderCode = null;
                        $esimInfoData = null;
                        
                        try {
                            if ($apiSupplier === 'billionconnect') {
                                $bcService = new \App\Services\BillionConnectService();
                                $purchaseResult = $bcService->createOrder($orderCode, [
                                    [
                                        'skuCode' => $esim->wmproduct_id,
                                        'days' => $esim->days ?? '1',
                                        'quantity' => $order_p_l[0]['quantity'] ?? 1,
                                    ]
                                ], $validated['customer_email'] ?? '');
                                
                                if (($purchaseResult['tradeCode'] ?? '') !== '1000') {
                                    throw new Exception('BC F040: ' . ($purchaseResult['tradeMsg'] ?? 'Unknown error'));
                                }
                                
                                $partnerOrderCode = $orderCode;
                                
                                // Save BC orderId from F040 response for later use (F041 Resend Email, F042 query)
                                $bcOrderId = $purchaseResult['tradeData']['orderId'] ?? null;
                                $bcSubOrders = $purchaseResult['tradeData']['subOrderList'] ?? [];
                                
                                Log::info('BC F040 success', [
                                    'channelOrderId' => $orderCode,
                                    'bcOrderId' => $bcOrderId,
                                    'subOrders' => $bcSubOrders,
                                ]);
                                
                                // F041 = "Resend ESIM Email" — trigger BC to send N009 callback
                                // N009 callback will arrive async at /api/bc/callback with eSIM data
                                if ($bcOrderId) {
                                    sleep(5); // Wait for BC to process the order
                                    try {
                                        $f041Email = $validated['customer_email'] ?? 'esim@esimtabi.com';
                                        $f041Resp = $bcService->resendEsimEmail($bcOrderId, $f041Email);
                                        Log::info('BC F041 Resend Email result', [
                                            'bcOrderId' => $bcOrderId,
                                            'email' => $f041Email,
                                            'response' => $f041Resp,
                                        ]);
                                    } catch (\Exception $e) {
                                        Log::warning('BC F041 Resend Email failed (non-critical)', [
                                            'error' => $e->getMessage(),
                                        ]);
                                    }
                                    
                                    // Check if N009 callback has arrived (it may come during the sleep)
                                    $callbackData = \Illuminate\Support\Facades\DB::table('bc_esim_callbacks')
                                        ->where('channel_order_id', $orderCode)
                                        ->where('callback_type', 'N009')
                                        ->whereNotNull('lpa_code')
                                        ->orderBy('created_at', 'desc')
                                        ->first();
                                    
                                    if ($callbackData && $callbackData->lpa_code) {
                                        // N009 arrived — normalize to unified format
                                        $esimInfoData = [[
                                            'iccid' => $callbackData->iccid,
                                            'lpaCode' => $callbackData->lpa_code,
                                            'productName' => 'BillionConnect eSIM',
                                            'redemptionCode' => $orderCode,
                                        ]];
                                        Log::info('BC N009 data found from callback', [
                                            'channelOrderId' => $orderCode,
                                            'iccid' => $callbackData->iccid,
                                        ]);
                                    } else {
                                        // N009 not yet — try F042 query by channelOrderId
                                        try {
                                            $f042Result = $bcService->queryOrderDetails($orderCode);
                                            if (($f042Result['tradeCode'] ?? '') === '1000') {
                                                $f042Data = $f042Result['tradeData'] ?? [];
                                                if (!is_array($f042Data)) $f042Data = [$f042Data];
                                                $f042SubOrders = $f042Data[0]['subOrderList'] ?? $f042Data;
                                                if (!empty($f042SubOrders)) {
                                                    $esimInfoData = [];
                                                    foreach ((array) $f042SubOrders as $sub) {
                                                        $esimInfoData[] = [
                                                            'iccid' => $sub['iccid'] ?? null,
                                                            'lpaCode' => $sub['qrCodeContent'] ?? $sub['lpaCode'] ?? $sub['qrCode'] ?? null,
                                                            'productName' => $sub['productName'] ?? 'BillionConnect eSIM',
                                                            'redemptionCode' => $orderCode,
                                                        ];
                                                    }
                                                    Log::info('BC F042 data found as fallback', [
                                                        'channelOrderId' => $orderCode,
                                                        'simsCount' => count($esimInfoData),
                                                    ]);
                                                }
                                            }
                                        } catch (\Exception $e042) {
                                            Log::warning('BC F042 fallback failed (non-critical)', [
                                                'error' => $e042->getMessage(),
                                            ]);
                                        }
                                    }
                                }
                                
                                // Save BC response data for debugging
                                $purchaseResult['_bc_order_id'] = $bcOrderId;
                                
                            } elseif ($apiSupplier === 'simplifytrip') {
                                // ── Via 4gmami Proxy (centralized hub) ──
                                $proxyService = new \App\Services\MamiProxyService();
                                $purchaseResult = $proxyService->purchaseEsim($orderCode, [
                                    ['sku' => $esim->wmproduct_id, 'quantity' => $order_p_l[0]['quantity'] ?? 1],
                                ], 'simplifytrip');
                                
                                if (!($purchaseResult['success'] ?? false)) {
                                    throw new Exception($purchaseResult['message'] ?? 'SimplifyTrip purchase failed (via proxy)');
                                }
                                
                                $partnerOrderCode = $purchaseResult['trackId'] ?? $orderCode;
                                
                                // eSIM data comes from proxy response (4gmami already polls SIMPLI)
                                $esimInfoData = $purchaseResult['esim_data'] ?? [];
                                
                                // Fallback: query via proxy if no data yet
                                if (empty($esimInfoData)) {
                                    $queryResult = $proxyService->queryOrder($partnerOrderCode);
                                    if ($queryResult['success'] ?? false) {
                                        $items = $queryResult['data']['items'] ?? $queryResult['data']['lineItems'] ?? [];
                                        $esimInfoData = $items;
                                    }
                                }
                                
                            } elseif ($apiSupplier === 'joytel_esim') {
                                $joytelService = new \App\Services\JoytelService();
                                $purchaseResult = $joytelService->purchaseEsim(
                                    $esim->wmproduct_id,
                                    $esim->days ?? 7,
                                    $order_p_l[0]['quantity'] ?? 1,
                                    $orderCode
                                );
                                
                                if (!($purchaseResult['success'] ?? false)) {
                                    throw new Exception($purchaseResult['message'] ?? 'Joytel purchase failed');
                                }
                                
                                $partnerOrderCode = $purchaseResult['orderTid'] ?? $orderCode;
                                $esimInfoData = $purchaseResult['data']['items'] ?? $purchaseResult['data']['itemList'] ?? [];
                            }
                        } catch (Exception $e) {
                            DB::rollBack();
                            Log::error('API eSIM purchase failed', [
                                'supplier' => $apiSupplier,
                                'error' => $e->getMessage(),
                            ]);
                            return response()->json([
                                'message' => 'Mua eSIM thất bại: ' . $e->getMessage(),
                                'supplier' => $apiSupplier,
                            ], 400);
                        }
                        
                        // Create order
                        $order = Order::create([
                            'order_code' => $orderCode,
                            'customer_name' => $validated['customer_name'],
                            'customer_email' => $validated['customer_email'],
                            'customer_phone' => $validated['customer_phone'],
                            'total_price' => $finalPrice,
                            'status' => 'activated',
                            'product_list' => json_encode($validated['product_list']),
                            'voucher_code' => $request->input('voucher_code'),
                            'discount_amount' => $discountAmount,
                            'product_type' => $validated['product_type'],
                            'collaborator_id' => $collaborator->id,
                            'payment_method' => 'TRANSFER',
                            'ctv_price' => $esim->ctv_price,
                            'partner_order_code' => $partnerOrderCode,
                            'esim_info' => $esimInfoData ? json_encode($esimInfoData) : null,
                        ]);
                        
                        // Deduct wallet
                        $balanceBefore = $collaborator->wallet_balance;
                        $collaborator->wallet_balance -= $finalPrice;
                        $collaborator->save();
                        
                        WalletTransaction::create([
                            'collaborator_id' => $collaborator->id,
                            'type' => 'purchase',
                            'amount' => $finalPrice,
                            'balance_before' => $balanceBefore,
                            'balance_after' => $collaborator->wallet_balance,
                            'payment_method' => 'wallet',
                            'transaction_reference' => 'TOP' . strtoupper(Str::random(8)),
                            'description' => "Thanh toán đơn hàng {$order->order_code} ({$apiSupplier})",
                            'status' => 'completed'
                        ]);
                        
                        // Update count_buy
                        $esim->increment('count_buy', $order_p_l[0]['quantity'] ?? 1);
                        
                        // Dispatch job to update eSIM info (retry in 2 minutes)
                        \App\Jobs\UpdateEsimInfoJob::dispatch($order->order_code)
                            ->delay(now()->addMinutes(2));
                        
                        DB::commit();
                        
                        return response()->json([
                            'message' => 'Đơn hàng đã được tạo thành công',
                            'order' => $order,
                            'wallet_balance' => $collaborator->wallet_balance,
                            'supplier' => $apiSupplier,
                        ]);
                    }
                    
                    // ========== Worldmove Purchase Flow (GIỮ NGUYÊN) ==========
                    $secretKey = env('TOKEN');

                    // Thay thế dòng này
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
                    Log::info('Partner API response', [
                        'response' => $response->body()
                    ]);
                    if ($response->successful() && $response['code'] === 0 && $response['orderId'] !== null) {
                        // Create order
                        $order = Order::create([
                            'order_code' => 'ESIM' . time(),
                            'customer_name' => $validated['customer_name'],
                            'customer_email' => $validated['customer_email'],
                            'customer_phone' => $validated['customer_phone'],
                            'total_price' => $finalPrice,
                            'status' => 'pending',
                            'product_list' => json_encode($validated['product_list']),
                            'voucher_code' => $request->input('voucher_code'),
                            'discount_amount' => $discountAmount,
                            'product_type' => $validated['product_type'],
                            'collaborator_id' => $collaborator->id,
                            'payment_method' => 'TRANSFER',
                            'ctv_price' => $esim->ctv_price,
                        ]);

                        $partnerOrderId = $response['orderId'];
                        $order->partner_order_code = $partnerOrderId;
                        $order->status = 'activated';
                        $order->partner_payload = json_encode($payload);
                        $order->logs = $response->body();

                        // only subtract wallet when by success partner
                        // Deduct amount from collaborator wallet
                        $balanceBefore = $collaborator->wallet_balance;
                        $collaborator->wallet_balance -= $finalPrice;
                        $collaborator->save();
                        // Create wallet transaction record
                        WalletTransaction::create([
                            'collaborator_id' => $collaborator->id,
                            'type' => 'purchase',
                            'amount' => $finalPrice,
                            'balance_before' => $balanceBefore,
                            'balance_after' => $collaborator->wallet_balance,
                            'payment_method' => 'wallet',
                            'transaction_reference' => 'TOP' . strtoupper(Str::random(8)),
                            'description' => "Thanh toán đơn hàng {$order->order_code}",
                            'status' => 'completed'
                        ]);
                        // update count_buy
                        $order_p_l = json_decode($order->product_list, true);
                        if ($order_p_l) {
                            foreach ($order_p_l as $item) {
                                if (isset($item['id'])) {
                                    $esim = Esim::find($item['id']);
                                    if ($esim) {
                                        $esim->increment('count_buy', $item['quantity']);
                                    }
                                }
                            }
                        }
                        $order->save();
                        DB::commit();

                        return response()->json([
                            'message' => 'Đơn hàng đã được tạo thành công',
                            'order' => $order,
                            'wallet_balance' => $collaborator->wallet_balance
                        ]);
                    } else {
                        return response()->json([
                            'message' => 'Đơn hàng không được tạo thành công',
                        ], 400);
                    }
                }
            } else {
                // request sim number
                $simNum = $request->simNumber;
                if (!$simNum) {
                    return response()->json([
                        'message' => 'Vui lòng nhập sim number',
                    ], 422);
                }

                // Lấy thông tin từ của đối tác Joytel
                $joytelCustomerCode = env('JOYTEL_CUSTOMERCODE');
                $joytelCustomerAuth = env('JOYTEL_CUSTOMERAUTH');
                $timestamp = time();
                $orderTid = $joytelCustomerCode . env('JOYTEL_ORDER_TID_PREFIX') . $timestamp;


                $prodList = [];
                if ($order_p_l) {
                    foreach ($order_p_l as $item) {
                        if (isset($item['id'])) {
                            $esim = Esim::where('wmproduct_id', $item['id'])->first();
                            if ($esim && $esim->wmproduct_id) {
                                $prodList[] = [
                                    'productCode' => $esim->wmproduct_id,
                                    'days' => $esim->days,
                                    'snCode' => $simNum,
                                ];
                            }
                        }
                    }
                }

                $autoGraph = joytel_generate_enc_str_push_sim_number_to_physical_sim($joytelCustomerCode, $joytelCustomerAuth, $timestamp, $prodList, $orderTid);

                $payload = [
                    'customerCode' => $joytelCustomerCode,
                    'orderTid' => $orderTid,
                    'timestamp' => $timestamp,
                    'autoGraph' => $autoGraph,
                    'itemList' => $prodList,
                ];

                $response = Http::withoutVerifying()->post(env('JOYTEL_BASEURL') . '/joyRechargeApi/rechargeOrder', $payload);
                Log::info('Partner API response', [
                    'response' => $response->body()
                ]);
                if ($response->successful() && $response['code'] === 0 && $response['data']['orderTid'] !== null) {
                    // Create order
                    $order = Order::create([
                        'order_code' => 'ESIM' . time(),
                        'customer_name' => $validated['customer_name'],
                        'customer_email' => $validated['customer_email'],
                        'customer_phone' => $validated['customer_phone'],
                        'total_price' => $finalPrice,
                        'status' => 'pending',
                        'product_list' => json_encode($validated['product_list']),
                        'voucher_code' => $request->input('voucher_code'),
                        'discount_amount' => $discountAmount,
                        'product_type' => $validated['product_type'],
                        'collaborator_id' => $collaborator->id,
                        'payment_method' => 'TRANSFER',
                        'ctv_price' => $esim->ctv_price,

                    ]);
                    $partnerOrderId = $response['data']['orderTid'] ?? null;
                    $order->partner_order_code = $partnerOrderId;
                    $order->status = 'activated';
                    $order->partner_payload = json_encode($payload);
                    $order->sim_num_card = $simNum;
                    $order->logs = $response->body();

                    // only subtract wallet when by success partner
                    // Deduct amount from collaborator wallet
                    $balanceBefore = $collaborator->wallet_balance;
                    $collaborator->wallet_balance -= $finalPrice;
                    $collaborator->save();
                    // Create wallet transaction record
                    WalletTransaction::create([
                        'collaborator_id' => $collaborator->id,
                        'type' => 'purchase',
                        'amount' => $finalPrice,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $collaborator->wallet_balance,
                        'payment_method' => 'wallet',
                        'transaction_reference' => 'TOP' . strtoupper(Str::random(8)),
                        'description' => "Thanh toán đơn hàng {$order->order_code}",
                        'status' => 'completed'
                    ]);
                    // update count_buy
                    $order_p_l = json_decode($order->product_list, true);
                    if ($order_p_l) {
                        foreach ($order_p_l as $item) {
                            if (isset($item['id'])) {
                                $esim = Esim::find($item['id']);
                                if ($esim) {
                                    $esim->increment('count_buy', $item['quantity']);
                                }
                            }
                        }
                    }
                    $order->save();

                    DB::commit();

                    return response()->json([
                        'message' => 'Đơn hàng đã được tạo thành công',
                        'order' => $order,
                        'wallet_balance' => $collaborator->wallet_balance
                    ]);
                } else {
                    return response()->json([
                        'message' => 'Đơn hàng không được tạo thành công',
                    ], 400);
                }
            }
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Lỗi khi tạo đơn hàng',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get order details
     */
    public function show(Request $request, $id)
    {
        $collaborator = $request->collaborator;

        $order = Order::forCollaborator($collaborator->id)
            ->with(['country'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $order
        ]);
    }

    /**
     * Update order status (limited actions for collaborators)
     */
    public function updateStatus(Request $request, $id)
    {
        $collaborator = $request->collaborator;

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:cancelled'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $order = Order::forCollaborator($collaborator->id)
                ->where('status', 'pending')
                ->findOrFail($id);

            // Only allow cancellation of pending orders
            if ($request->status === 'cancelled') {
                $order->update(['status' => 'cancelled']);

                // Refund to collaborator wallet
                $collaborator->addBalance($order->total_price);

                // Create refund transaction
                WalletTransaction::create([
                    'collaborator_id' => $collaborator->id,
                    'type' => 'credit',
                    'amount' => $order->total_price,
                    'balance_before' => $collaborator->wallet_balance - $order->total_price,
                    'balance_after' => $collaborator->wallet_balance,
                    'payment_method' => 'wallet',
                    'transaction_reference' => $order->order_code,
                    'description' => "Refund for cancelled order {$order->order_code}",
                    'status' => 'completed'
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Order status updated successfully',
                'data' => $order->fresh()
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to update order status: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get order statistics for collaborator
     */
    public function statistics(Request $request)
    {
        $collaborator = $request->collaborator;

        $stats = [
            'total_orders' => Order::forCollaborator($collaborator->id)->count(),
            'pending_orders' => Order::forCollaborator($collaborator->id)->withStatus('pending')->count(),
            'completed_orders' => Order::forCollaborator($collaborator->id)->withStatus('completed')->count(),
            'cancelled_orders' => Order::forCollaborator($collaborator->id)->withStatus('cancelled')->count(),
            'total_revenue' => Order::forCollaborator($collaborator->id)
                ->whereIn('status', ['completed', 'processing'])
                ->sum('total_price'),
            'total_commission' => Order::forCollaborator($collaborator->id)
                ->whereIn('status', ['completed', 'processing'])
                ->sum('commission_amount')
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    // get list esim order by partner_code

    public function getListEsimOrderByPartnerCode(Request $request)
    {
        $order = Order::where('order_code', $request->orderCode)->first();
        
        if (!$order) {
            throw new Exception('Order not found');
        }

        // === Fixed eSIM ===
        if ($order->is_fixed) {
            $data = $order->esim_info ? json_decode($order->esim_info, true) : [];
            $iccid = $data['iccid'] ?? null;
            return response()->json([
                'success' => true,
                'data' => [[
                    "iccid" => $iccid,
                    "productName" => $order->order_code,
                    "redemptionCode" => $order->order_code,
                ]],
            ]);
        }

        // === Detect supplier from product_list ===
        $supplier = null;
        $productList = is_string($order->product_list)
            ? json_decode($order->product_list, true)
            : $order->product_list;
        // Handle double-encoded JSON (stored as "\"[{...}]\"" in DB)
        if (is_string($productList)) {
            $productList = json_decode($productList, true);
        }

        if (!empty($productList[0]['id'])) {
            $esim = \App\Models\Esim::where('wmproduct_id', $productList[0]['id'])->first();
            if (!$esim) {
                $esim = \App\Models\Esim::find($productList[0]['id']);
            }
            $supplier = $esim->supplier ?? null;
        }

        // === BillionConnect — query from N009 callback / esim_info / F042 ===
        if ($supplier === 'billionconnect') {
            // 1. Try esim_info (already saved from N009 callback or UpdateEsimInfoJob)
            if ($order->esim_info) {
                $info = is_string($order->esim_info) ? json_decode($order->esim_info, true) : $order->esim_info;
                if (!empty($info)) {
                    $data = is_array($info) && isset($info[0]) ? $info : [$info];
                    // Normalize keys for frontend
                    $normalized = array_map(function ($item) use ($order) {
                        return [
                            'iccid' => $item['iccid'] ?? '',
                            'productName' => $item['productName'] ?? 'BillionConnect eSIM',
                            'redemptionCode' => $item['redemptionCode'] ?? $order->order_code,
                            'qrcode' => $item['lpaCode'] ?? $item['lpa_code'] ?? $item['qrCodeContent'] ?? $item['qrCode'] ?? $item['qr_code'] ?? null,
                        ];
                    }, $data);
                    return response()->json(['success' => true, 'data' => $normalized]);
                }
            }

            // 2. Try N009 callback data from bc_esim_callbacks
            $callbackData = \Illuminate\Support\Facades\DB::table('bc_esim_callbacks')
                ->where('channel_order_id', $order->partner_order_code ?? $order->order_code)
                ->where('callback_type', 'N009')
                ->whereNotNull('lpa_code')
                ->orderBy('created_at', 'desc')
                ->get();

            if ($callbackData->isNotEmpty()) {
                $data = $callbackData->map(function ($cb) use ($order) {
                    return [
                        'iccid' => $cb->iccid ?? '',
                        'productName' => 'BillionConnect eSIM',
                        'redemptionCode' => $order->order_code,
                        'qrcode' => $cb->lpa_code,
                    ];
                })->toArray();

                // Also save to esim_info for future fast lookups
                $order->esim_info = json_encode($data);
                $order->save();

                return response()->json(['success' => true, 'data' => $data]);
            }

            // 3. Try F042 real-time query
            try {
                $bcService = new \App\Services\BillionConnectService();
                $result = $bcService->queryOrderDetails($order->partner_order_code ?? $order->order_code);

                if (($result['tradeCode'] ?? '') === '1000') {
                    $tradeData = $result['tradeData'] ?? [];
                    if (!is_array($tradeData)) $tradeData = [$tradeData];
                    $subOrders = $tradeData[0]['subOrderList'] ?? $tradeData;
                    $data = [];
                    foreach ((array) $subOrders as $sub) {
                        $data[] = [
                            'iccid' => $sub['iccid'] ?? '',
                            'productName' => $sub['productName'] ?? 'BillionConnect eSIM',
                            'redemptionCode' => $order->order_code,
                            'qrcode' => $sub['qrCodeContent'] ?? $sub['lpaCode'] ?? $sub['qrCode'] ?? null,
                        ];
                    }
                    if (!empty($data)) {
                        $order->esim_info = json_encode($data);
                        $order->save();
                        return response()->json(['success' => true, 'data' => $data]);
                    }
                }
            } catch (\Exception $e) {
                Log::warning('getListEsimOrderByPartnerCode BC F042 error', ['error' => $e->getMessage()]);
            }

            // 4. BC eSIM not ready yet
            return response()->json([
                'success' => false,
                'message' => 'BC eSIM đang được xử lý, vui lòng thử lại sau vài phút'
            ], 400);
        }

        // === SimplifyTrip / Joytel — return from esim_info ===
        if (in_array($supplier, ['simplifytrip', 'simpli', 'joytel_esim'])) {
            if ($order->esim_info) {
                $info = is_string($order->esim_info) ? json_decode($order->esim_info, true) : $order->esim_info;
                if (!empty($info)) {
                    $data = is_array($info) && isset($info[0]) ? $info : [$info];
                    return response()->json(['success' => true, 'data' => $data]);
                }
            }
            return response()->json([
                'success' => false,
                'message' => 'eSIM đang được xử lý, vui lòng thử lại sau vài phút'
            ], 400);
        }

        // === WorldMove (default) — query via partner API ===
        if (!$order->partner_order_code) {
            throw new Exception('Order not found or missing partner order code');
        }

        $merchantId = env('MERCHANT_ID');
        $encStr = sha1($merchantId . $order->partner_order_code . env('TOKEN'));

        $response = Http::withoutVerifying()->post(env('API_QUERY_BUY_ESIM', 'https://fmshippingsys.fastmove.com.tw/Api/SOrder/querybuyesim'), [
            "merchantId" => $merchantId,
            "orderId" => $order->partner_order_code,
            "encStr" => $encStr
        ]);

        if (!$response->successful()) {
            throw new Exception('Failed to get response from API');
        }

        if ($response['code'] !== 0) {
            return response()->json([
                'success' => false,
                'message' => 'Hệ thống đang tạo Esim - vui lòng kiểm tra lại sau vài phút'
            ], 400);
        }

        if (empty($response['itemList'])) {
            throw new Exception('No eSIM data received from API');
        }

        $order->esim_info = json_encode($response['itemList']);
        $order->save();

        return response()->json([
            'success' => true,
            'data' => $response['itemList'],
        ]);
    }


    // push sim number to phycial sim

    public function registerSimNumberToPhysicalSim(Request $request)
    {

        $order_code = $request->order_code;
        $order = Order::where('order_code', $order_code)->first();
        if (!$order) {
            throw new Exception('Order not found');
        }
        $pr_l = json_decode($order->product_list, true);

        $simNum = $request->simNumber;
        $day = 30;
        $wmproductId = $pr_l[0]['id'];
        $merchantId = env('MERCHANT_ID');
        $deptId = env('DEPT_ID');
        $token = env('TOKEN');
        $iccid = $request->iccid;

        $prodList = [
            [
                'wmproductId' => $wmproductId,
                'day' => $day,
                'simNum' => $simNum,
            ]
        ];


        $encStr = generate_enc_str_push_sim_number($merchantId, $deptId, $prodList, $token);

        $payload = [
            'merchantId' => $merchantId,
            'deptId' => $deptId,
            'prodList' => $prodList,
            'email' => $order->customer_email,
            'encStr' => $encStr,
        ];

        $response = Http::withoutVerifying()->post(env('API_MY_BUY_ESIM'), $payload);


        dd($response->body());

        if ($response->successful() && $response['code'] === 0) {
            $order = Order::where('order_code', $order_code)->first();

            if (!$order) {
                throw new Exception('Order not found');
            }

            $esim_info = json_decode($order->esim_info, true);


            $esim_info = array_map(function ($item) use ($simNum, $iccid, $wmproductId) {
                if ($item['iccid'] === $iccid) {
                    $item['simNum'] = $simNum;
                    $item['wmproductId'] = $wmproductId;
                }
                return $item;
            }, $esim_info);
            $order->esim_info = json_encode($esim_info);
            $order->save();
            return response()->json($order);
        }
    }
}