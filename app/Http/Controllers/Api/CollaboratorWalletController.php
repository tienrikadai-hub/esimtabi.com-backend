<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Collaborator;
use App\Models\WalletTransaction;
use App\Models\Order;
use App\Models\Esim;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Carbon\Carbon;

class CollaboratorWalletController extends Controller
{
    /**
     * Get dashboard statistics for collaborator
     */
    public function dashboard(Request $request)
    {
        $collaborator = $request->collaborator;
        
        // Get today's date range
        $today = Carbon::today();
        $startOfMonth = Carbon::now()->startOfMonth();
        
        
        // Total revenue (all time)
        $totalRevenue = Order::where('collaborator_id', $collaborator->id)
            ->whereIn('status', ['activated'])
            ->sum('total_price');
        
        // Orders today
        $ordersToday = Order::where('collaborator_id', $collaborator->id)
            ->whereDate('created_at', $today)
            ->count();
        
        // Monthly revenue chart data (last 6 months)
        $monthlyRevenue = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = Carbon::now()->subMonths($i);
            $revenue = Order::where('collaborator_id', $collaborator->id)
                ->whereIn('status', ['completed', 'processing'])
                ->whereYear('created_at', $month->year)
                ->whereMonth('created_at', $month->month)
                ->sum('total_price');
            
            $monthlyRevenue[] = [
                'month' => $month->format('M'),
                'revenue' => $revenue
            ];
        }
        
        // Recent orders
        $recentOrders = Order::where('collaborator_id', $collaborator->id)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function($order) {
                $productList = is_string($order->product_list) ? json_decode($order->product_list, true) : $order->product_list;
                $firstProduct = collect($productList)->first();
                
                return [
                    'id' => $order->id,
                    'order_code' => $order->order_code,
                    'customer_name' => $order->customer_name,
                    'product_name' => $firstProduct['product_name'] ?? 'N/A',
                    'total_price' => $order->total_price,
                    'status' => $order->status,
                    'created_at' => $order->created_at
                ];
            });
        
        return response()->json([
            'success' => true,
            'data' => [
                'overview' => [
                    'total_revenue' => $totalRevenue,
                    'orders_today' => $ordersToday
                ],
                'monthly_revenue_chart' => $monthlyRevenue,
                'recent_orders' => $recentOrders,
                'wallet_balance' => $collaborator->wallet_balance
            ]
        ]);
    }
    /**
     * Get status label in Vietnamese
     */
    private function getStatusLabel($status)
    {
        $labels = [
            'pending' => 'Đang xử lý',
            'processing' => 'Đang thực hiện',
            'completed' => 'Hoàn thành',
            'cancelled' => 'Đã hủy',
            'failed' => 'Thất bại'
        ];
        
        return $labels[$status] ?? $status;
    }

    /**
     * Get wallet balance and summary
     */
    public function balance(Request $request)
    {
        $collaborator = $request->collaborator;

        // Get recent transactions summary
        $recentTransactions = WalletTransaction::where('collaborator_id', $collaborator->id)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        // Get monthly statistics
        $monthlyStats = WalletTransaction::where('collaborator_id', $collaborator->id)
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->where('status', 'completed')
            ->selectRaw('
            SUM(CASE WHEN type = "deposit" OR type = "refund" OR type = "commission" THEN amount ELSE 0 END) as total_credits,
            SUM(CASE WHEN type = "withdraw" OR type = "purchase" THEN amount ELSE 0 END) as total_debits,
            COUNT(*) as total_transactions
        ')
            ->first();

        // Get all-time total statistics
        $totalStats = WalletTransaction::where('collaborator_id', $collaborator->id)
            ->where('status', 'completed')
            ->selectRaw('
            SUM(CASE WHEN type = "deposit" THEN amount ELSE 0 END) as total_deposits,
            SUM(CASE WHEN type = "withdraw" THEN amount ELSE 0 END) as total_withdrawals, 
            SUM(CASE WHEN type = "purchase" THEN amount ELSE 0 END) as total_purchases,
            SUM(CASE WHEN type = "refund" THEN amount ELSE 0 END) as total_refunds,
            SUM(CASE WHEN type = "commission" THEN amount ELSE 0 END) as total_commissions
        ')
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'current_balance' => $collaborator->wallet_balance,
                'credit_limit' => $collaborator->credit_limit,
                'available_balance' => $collaborator->wallet_balance + ($collaborator->credit_limit ?? 0),
                'recent_transactions' => $recentTransactions,
                'monthly_stats' => [
                    'total_credits' => $monthlyStats->total_credits ?? 0,
                    'total_debits' => $monthlyStats->total_debits ?? 0,
                    'total_transactions' => $monthlyStats->total_transactions ?? 0,
                    'net_amount' => ($monthlyStats->total_credits ?? 0) - ($monthlyStats->total_debits ?? 0)
                ],
                'total_stats' => [
                    'total_deposits' => $totalStats->total_deposits ?? 0,
                    'total_withdrawals' => $totalStats->total_withdrawals ?? 0,
                    'total_purchases' => $totalStats->total_purchases ?? 0,
                    'total_refunds' => $totalStats->total_refunds ?? 0,
                    'total_commissions' => $totalStats->total_commissions ?? 0,
                    'net_lifetime' => ($totalStats->total_deposits ?? 0) + ($totalStats->total_refunds ?? 0) +
                        ($totalStats->total_commissions ?? 0) - ($totalStats->total_withdrawals ?? 0) -
                        ($totalStats->total_purchases ?? 0)
                ]
            ]
        ]);
    }
    /**
     * Get transaction history
     */
    public function transactions(Request $request)
    {
        $collaborator = $request->collaborator;

        $query = WalletTransaction::where('collaborator_id', $collaborator->id)
            ->orderBy('created_at', 'desc');

    // Filter by date range
        if ($request->has('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }

        if ($request->has('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        // Filter by payment method
        if ($request->has('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }


        // Filter by transaction type
        if ($request->type) {
            $query->ofType($request->type);
        }

        // Filter by status
        if ($request->status) {
            $query->where('status', $request->status);
        }

    
        $transactions = $query->paginate($request->get('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $transactions
        ]);
    }

    /**
     * Request fund addition (top-up)
     */
      public function requestTopup(Request $request)
    {
        $collaborator = $request->collaborator;

        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:10000|max:10000000000',
            'payment_method' => 'required|in:bank_transfer,momo,zalopay,vnpay',
            'notes' => 'nullable|string|max:500'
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

            // Create pending transaction
            $transaction = WalletTransaction::create([
                'collaborator_id' => $collaborator->id,
                'type' => 'deposit',
                'amount' => $request->amount,
                'balance_before' => $collaborator->wallet_balance,
                'balance_after' => $collaborator->wallet_balance, // Will be updated when approved
                'payment_method' => $request->payment_method,
                'transaction_reference' => 'TOP' . strtoupper(Str::random(8)),
                'description' => ($request->notes ?? 'No notes') . ' - ' . $collaborator->name,
                'status' => 'pending',
                'metadata' => [
                    'request_ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'requested_at' => now()->toISOString()
                ]
            ]);
            DB::commit();
            return response()->json([
                    'message' => 'Order placed successfully',
                    'account_no' => env('VIETQR_ACCOUNT_NO'),
                    'account_name' => env('VIETQR_ACCOUNT_NAME'),
                    'bank_name' => env('VIETQR_BANK_NAME'),
                    'transaction' => $transaction,
                    'amount' => $request->amount,
                    'addInfo' =>  $transaction->transaction_reference,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to create top-up request: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get transaction details
     */
    public function transactionDetail(Request $request, $id)
    {
        $collaborator = $request->collaborator;

        $transaction = WalletTransaction::where('collaborator_id', $collaborator->id)
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $transaction
        ]);
    }

    /**
     * Get wallet statistics
     */
    public function statistics(Request $request)
    {
        $collaborator = $request->collaborator;

        $period = $request->get('period', 'month'); // day, week, month, year

        $startDate = $this->getStartDate($period);

        $stats = WalletTransaction::where('collaborator_id', $collaborator->id)
            ->where('created_at', '>=', $startDate)
            ->selectRaw('
                SUM(CASE WHEN type = "credit" AND status = "completed" THEN amount ELSE 0 END) as total_credits,
                SUM(CASE WHEN type = "debit" AND status = "completed" THEN amount ELSE 0 END) as total_debits,
                COUNT(CASE WHEN type = "credit" THEN 1 END) as credit_count,
                COUNT(CASE WHEN type = "debit" THEN 1 END) as debit_count,
                COUNT(CASE WHEN status = "pending" THEN 1 END) as pending_count
            ')
            ->first();

        // Get daily breakdown for charts
        $dailyStats = WalletTransaction::where('collaborator_id', $collaborator->id)
            ->where('created_at', '>=', $startDate)
            ->where('status', 'completed')
            ->selectRaw('
                DATE(created_at) as date,
                SUM(CASE WHEN type = "credit" THEN amount ELSE 0 END) as credits,
                SUM(CASE WHEN type = "debit" THEN amount ELSE 0 END) as debits
            ')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'period' => $period,
                'summary' => [
                    'total_credits' => $stats->total_credits ?? 0,
                    'total_debits' => $stats->total_debits ?? 0,
                    'net_amount' => ($stats->total_credits ?? 0) - ($stats->total_debits ?? 0),
                    'credit_transactions' => $stats->credit_count ?? 0,
                    'debit_transactions' => $stats->debit_count ?? 0,
                    'pending_transactions' => $stats->pending_count ?? 0
                ],
                'daily_breakdown' => $dailyStats
            ]
        ]);
    }

    /**
     * Get available payment methods
     */
    public function paymentMethods(Request $request)
    {
        $methods = [
            [
                'code' => 'bank_transfer',
                'name' => 'Bank Transfer',
                'name_vi' => 'Chuyển khoản ngân hàng',
                'min_amount' => 10000,
                'max_amount' => 50000000,
                'processing_time' => '1-2 hours',
                'fee' => 0
            ],
            [
                'code' => 'momo',
                'name' => 'MoMo',
                'name_vi' => 'Ví MoMo',
                'min_amount' => 10000,
                'max_amount' => 20000000,
                'processing_time' => '5-10 minutes',
                'fee' => 0
            ],
            [
                'code' => 'zalopay',
                'name' => 'ZaloPay',
                'name_vi' => 'Ví ZaloPay',
                'min_amount' => 10000,
                'max_amount' => 20000000,
                'processing_time' => '5-10 minutes',
                'fee' => 0
            ],
            [
                'code' => 'vnpay',
                'name' => 'VNPay',
                'name_vi' => 'VNPay',
                'min_amount' => 10000,
                'max_amount' => 50000000,
                'processing_time' => '5-15 minutes',
                'fee' => 0
            ]
        ];

        return response()->json([
            'success' => true,
            'data' => $methods
        ]);
    }


    /**
     * Get start date based on period
     */
    private function getStartDate($period)
    {
        switch ($period) {
            case 'day':
                return now()->startOfDay();
            case 'week':
                return now()->startOfWeek();
            case 'month':
                return now()->startOfMonth();
            case 'year':
                return now()->startOfYear();
            default:
                return now()->startOfMonth();
        }
    }




    // tạo mã qr để nạp tiền từ vietqr
    public function createVietQR(Request $request)
    {
        $collaborator = $request->user();


        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:10000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }

        // Generate QR code for payment
        $qrResponse = Http::post('https://api.vietqr.io/v2/generate', [
            'accountNo' => env('VIETQR_ACCOUNT_NO'),
            'accountName' => env('VIETQR_ACCOUNT_NAME'),
            'acqId' => env('VIETQR_ACQ_ID'),
            'amount' => $request->amount,
            'addInfo' =>  $collaborator->code,
            'format' => 'text',
            'template' => 'compact'
        ]);

        if ($qrResponse->successful()) {
            $qrData = $qrResponse->json();
            return response()->json([
                'message' => 'Order placed successfully',
                'qr_code' => $qrData['data']['qrDataURL'],
                'account_no' => env('VIETQR_ACCOUNT_NO'),
                'account_name' => env('VIETQR_ACCOUNT_NAME'),
                'bank_name' => env('VIETQR_BANK_NAME'),
            ]);
        }
    }

    public function acceptTransaction(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'transaction_reference' => 'required|string',
        ]);

        $transactionReference = $request->transaction_reference;

        // tìm đến transaction có transaction_reference = $transactionReference
        $transaction = WalletTransaction::where('transaction_reference', $transactionReference)->first();

        if (!$transaction) {
            return response()->json([
                'message' => 'Transaction not found',
            ], 404);
        }

        // kiểm tra transaction có status = pending không
        if ($transaction->status !== 'pending') {
            return response()->json([
                'success' => false,
            ], 400);
        }


        // kiểm tra có phải là giao dịch nạp tiền không 

        if ($transaction->type !== 'deposit') {
            return response()->json([
                'success' => false,
                'message' => 'Giao dịch không phải là giao dịch nạp tiền',
            ], 400);
        }

        // tìm đến collaborator có id = $transaction->collaborator_id
        $collaborator = Collaborator::where('id', $transaction->collaborator_id)->first();

        if (!$collaborator) {
            return response()->json([
                'success' => false,
            ], 404);
        }

        // tìm đến transaction có transaction_reference = $transactionReference
        $transaction = WalletTransaction::where('transaction_reference', $transactionReference)->first();

        // tìm đến collaborator có id = $transaction->collaborator_id
        $collaborator = Collaborator::where('id', $transaction->collaborator_id)->first();

        // cộng tiền vào collaborator
        $collaborator->wallet_balance += $transaction->amount;
        $collaborator->save();

        // cập nhật trạng thái transaction thành completed
        $transaction->status = 'completed';
        $transaction->save();


        return response()->json([
            'success' => true,
            'message' => 'Transaction accepted successfully',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }
    }
}
