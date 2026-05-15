<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Collaborator;
use App\Models\CollaboratorLevel;
use App\Models\Order;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AdminCollaboratorController extends Controller
{
    /**
     * Get list of all collaborators with pagination and filtering
     */
    public function index(Request $request)
    {
        $query = Collaborator::with('level');

        // Search by name, email, or phone
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by date range
        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        // Sort
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);



        // 4. Phân trang
        /** @var \Illuminate\Pagination\LengthAwarePaginator $collaborators */
        $collaborators = $query->paginate($request->get('per_page', 15));

        // Add statistics for each collaborator
        $collaborators->getCollection()->transform(function ($collaborator) {
            $collaborator->total_orders = Order::where('collaborator_id', $collaborator->id)->count();
            $collaborator->total_revenue = Order::where('collaborator_id', $collaborator->id)
                ->where('status', 'completed')
                ->sum('total_price');
            $collaborator->total_commission = Order::where('collaborator_id', $collaborator->id)
                ->where('status', 'completed')
                ->sum('commission_amount');
            return $collaborator;
        });

        return response()->json([
            'success' => true,
            'data' => $collaborators
        ]);
    }

    /**
     * Create a new collaborator
     */
    public function store(Request $request)
    {
        $messages = [
            'name.required' => 'Tên không được để trống',
            'name.string' => 'Tên phải là chuỗi ký tự',
            'name.max' => 'Tên không được vượt quá 255 ký tự',
            'email.required' => 'Email không được để trống',
            'email.email' => 'Email không đúng định dạng',
            'email.unique' => 'Email đã được sử dụng',
            'phone.required' => 'Số điện thoại không được để trống',
            'phone.string' => 'Số điện thoại phải là chuỗi ký tự',
            'phone.max' => 'Số điện thoại không được vượt quá 20 ký tự',
            'phone.unique' => 'Số điện thoại đã được sử dụng',
            'password.required' => 'Mật khẩu không được để trống',
            'password.string' => 'Mật khẩu phải là chuỗi ký tự',
            'password.min' => 'Mật khẩu phải có ít nhất 6 ký tự',
            'commission_rate.numeric' => 'Tỷ lệ hoa hồng phải là số',
            'commission_rate.min' => 'Tỷ lệ hoa hồng không được nhỏ hơn 0',
            'commission_rate.max' => 'Tỷ lệ hoa hồng không được lớn hơn 100',
            'status.required' => 'Trạng thái không được để trống',
            'status.in' => 'Trạng thái không hợp lệ',
            'level_id.exists' => 'Cấp độ không tồn tại',
            'address.string' => 'Địa chỉ phải là chuỗi ký tự',
            'address.max' => 'Địa chỉ không được vượt quá 500 ký tự',
            'bank_info.array' => 'Thông tin ngân hàng phải là một mảng',
            'notes.string' => 'Ghi chú phải là chuỗi ký tự',
            'notes.max' => 'Ghi chú không được vượt quá 1000 ký tự'
        ];

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:collaborators,email',
            'password' => 'required|string|min:6',
            'commission_rate' => 'nullable|numeric|min:0|max:100',
            'status' => 'required|in:active,inactive,suspended',
            'level_id' => 'nullable|exists:collaborator_levels,id',
            'address' => 'nullable|string|max:500',
            'bank_info' => 'nullable|array',
            'notes' => 'nullable|string|max:1000'
        ], $messages);

        // ví dụ lỗi trả về 
// Example validation error response:
// Example validation error response:
// {
//     "success": false,
//     "message": "Validation failed", 
//     "errors": {
//         "name": ["Tên không được để trống"],
//         "email": ["Email không đúng định dạng"],
//         "phone": ["Số điện thoại đã được sử dụng"],
//         "password": ["Mật khẩu không được để trống"],
//         "commission_rate": ["Tỷ lệ hoa hồng phải là số"],
//         "status": ["Trạng thái không được để trống"],
//         "level_id": ["Cấp độ không tồn tại"],
//         "address": ["Địa chỉ phải là chuỗi ký tự"],
//         "bank_info": ["Thông tin ngân hàng phải là một mảng"],
//         "notes": ["Ghi chú phải là chuỗi ký tự"]
//     }
// }

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $collaborator = Collaborator::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'code' => $this->generateUniqueCode(),
            'commission_rate' => $request->commission_rate ?? 5.0,
            'status' => $request->status,
            'level_id' => $request->level_id,
            'address' => $request->address,
            'bank_info' => $request->bank_info,
            'notes' => $request->notes,
            'wallet_balance' => 0,
            'remember_token' => Str::random(60)
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Collaborator created successfully',
            'data' => $collaborator
        ], 201);
    }

    /**
     * Get collaborator details
     */
    public function show($id)
    {
        $collaborator = Collaborator::with('level')->find($id);

        if (!$collaborator) {
            return response()->json([
                'success' => false,
                'message' => 'Collaborator not found'
            ], 404);
        }

        // Add detailed statistics
        $collaborator->statistics = [
            'total_orders' => Order::where('collaborator_id', $id)->count(),
            'completed_orders' => Order::where('collaborator_id', $id)->where('status', 'completed')->count(),
            'pending_orders' => Order::where('collaborator_id', $id)->where('status', 'pending')->count(),
            'cancelled_orders' => Order::where('collaborator_id', $id)->where('status', 'cancelled')->count(),
            'total_revenue' => Order::where('collaborator_id', $id)->where('status', 'completed')->sum('total_price'),
            'total_commission' => Order::where('collaborator_id', $id)->where('status', 'completed')->sum('commission_amount'),
            'wallet_transactions' => WalletTransaction::where('collaborator_id', $id)->count(),
            'last_order_date' => Order::where('collaborator_id', $id)->latest()->value('created_at'),
            'registration_date' => $collaborator->created_at
        ];

        // Recent orders
        $collaborator->recent_orders = Order::where('collaborator_id', $id)
            ->with(['esim:id,name,country'])
            ->latest()
            ->take(5)
            ->get();

        // Recent transactions
        $collaborator->recent_transactions = WalletTransaction::where('collaborator_id', $id)
            ->latest()
            ->take(5)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $collaborator
        ]);
    }

    /**
     * Update collaborator information
     */
    public function update(Request $request, $id)
    {
        $collaborator = Collaborator::find($id);

        if (!$collaborator) {
            return response()->json([
                'success' => false,
                'message' => 'Collaborator not found'
            ], 404);
        }

        $messages = [
            'name.required' => 'Tên không được để trống',
            'name.string' => 'Tên phải là chuỗi ký tự',
            'name.max' => 'Tên không được vượt quá 255 ký tự',
            'email.required' => 'Email không được để trống', 
            'email.email' => 'Email không đúng định dạng',
            'email.unique' => 'Email đã được sử dụng',
            'phone.required' => 'Số điện thoại không được để trống',
            'phone.string' => 'Số điện thoại phải là chuỗi ký tự',
            'phone.max' => 'Số điện thoại không được vượt quá 20 ký tự',
            'phone.unique' => 'Số điện thoại đã được sử dụng',
            'commission_rate.numeric' => 'Tỷ lệ hoa hồng phải là số',
            'commission_rate.min' => 'Tỷ lệ hoa hồng không được nhỏ hơn 0',
            'commission_rate.max' => 'Tỷ lệ hoa hồng không được lớn hơn 100',
            'status.required' => 'Trạng thái không được để trống',
            'status.in' => 'Trạng thái không hợp lệ',
            'level_id.exists' => 'Cấp độ không tồn tại',
            'address.string' => 'Địa chỉ phải là chuỗi ký tự',
            'address.max' => 'Địa chỉ không được vượt quá 500 ký tự',
            'bank_info.array' => 'Thông tin ngân hàng phải là một mảng',
            'notes.string' => 'Ghi chú phải là chuỗi ký tự',
            'notes.max' => 'Ghi chú không được vượt quá 1000 ký tự',
            'password.string' => 'Mật khẩu phải là chuỗi ký tự',
            'password.min' => 'Mật khẩu phải có ít nhất 6 ký tự'
        ];

        $validationRules = [
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|email|unique:collaborators,email,' . $id,
            'commission_rate' => 'sometimes|numeric|min:0|max:100',
            'status' => 'sometimes|required|in:active,inactive,suspended',
            'level_id' => 'nullable|exists:collaborator_levels,id',
            'address' => 'nullable|string|max:500',
            'bank_info' => 'nullable|array',
            'notes' => 'nullable|string|max:1000',
            'password' => 'nullable|string|min:6'
        ];

        $validator = Validator::make($request->all(), $validationRules, $messages);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $updateData = $request->only([
            'name',
            'email',
            'phone',
            'commission_rate',
            'status',
            'level_id',
            'address',
            'bank_info',
            'notes'
        ]);

        // Update password if provided
        if ($request->filled('password')) {
            $updateData['password'] = Hash::make($request->password);
        }

        $collaborator->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'Collaborator updated successfully',
            'data' => $collaborator
        ]);
    }

    /**
     * Update collaborator password
     */
    public function updatePassword(Request $request, $id)
    {
        $collaborator = Collaborator::find($id);

        if (!$collaborator) {
            return response()->json([
                'success' => false,
                'message' => 'Collaborator not found'
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'password' => 'required|string|min:6|confirmed'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $collaborator->update([
            'password' => Hash::make($request->password),
            'remember_token' => Str::random(60) // Invalidate existing sessions
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully'
        ]);
    }

    /**
     * Update collaborator wallet balance
     */
    public function updateWalletBalance(Request $request, $id)
    {
        $collaborator = Collaborator::find($id);

        if (!$collaborator) {
            return response()->json([
                'success' => false,
                'message' => 'Collaborator not found'
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric',
            'type' => 'required|in:add,subtract,set',
            'description' => 'required|string|max:255'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $oldBalance = $collaborator->wallet_balance;
        $amount = $request->amount;
        $newBalance = $oldBalance;

        switch ($request->type) {
            case 'add':
                $newBalance = $oldBalance + $amount;
                break;
            case 'subtract':
                $newBalance = max(0, $oldBalance - $amount);
                break;
            case 'set':
                $newBalance = max(0, $amount);
                break;
        }

        $collaborator->update(['wallet_balance' => $newBalance]);

        // Create wallet transaction record
        WalletTransaction::create([
            'collaborator_id' => $collaborator->id,
            'type' => $request->type === 'add' ? 'deposit' : ($request->type === 'subtract' ? 'withdraw' : 'refund'),
            'amount' => abs($newBalance - $oldBalance),
            'balance_before' => $oldBalance,
            'balance_after' => $newBalance,
            'description' => $request->description,
            'transaction_reference' => 'TOP' . strtoupper(Str::random(8)),
            'status' => 'completed',
            'admin_id' => auth()->id(),
            'metadata' => [
                'admin_action' => true,
                'action_type' => $request->type,
                'original_amount' => $amount
            ]
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Wallet balance updated successfully',
            'data' => [
                'old_balance' => $oldBalance,
                'new_balance' => $newBalance,
                'change_amount' => $newBalance - $oldBalance
            ]
        ]);
    }

    /**
     * Delete collaborator (soft delete)
     */
    public function destroy($id)
    {
        $collaborator = Collaborator::find($id);

        if (!$collaborator) {
            return response()->json([
                'success' => false,
                'message' => 'Collaborator not found'
            ], 404);
        }

        // Check if collaborator has active orders
        $activeOrders = Order::where('collaborator_id', $id)
            ->whereIn('status', ['pending', 'processing'])
            ->count();

        if ($activeOrders > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete collaborator with active orders'
            ], 400);
        }

        $collaborator->delete();

        return response()->json([
            'success' => true,
            'message' => 'Collaborator deleted successfully'
        ]);
    }

    /**
     * Get collaborator statistics overview
     */
    public function statistics()
    {
        $stats = [
            'total_collaborators' => Collaborator::count(),
            'active_collaborators' => Collaborator::where('status', 'active')->count(),
            'inactive_collaborators' => Collaborator::where('status', 'inactive')->count(),
            'suspended_collaborators' => Collaborator::where('status', 'suspended')->count(),
            'total_orders' => Order::whereNotNull('collaborator_id')->count(),
            'total_revenue' => Order::whereNotNull('collaborator_id')->where('status', 'completed')->sum('total_price'),
            'total_commission' => Order::whereNotNull('collaborator_id')->where('status', 'completed')->sum('commission_amount'),
            'total_wallet_balance' => Collaborator::sum('wallet_balance'),
            'new_collaborators_this_month' => Collaborator::whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->count(),
            'top_performers' => Collaborator::withCount(['orders as completed_orders_count' => function ($query) {
                $query->where('status', 'completed');
            }])
                ->withSum(['orders as total_commission' => function ($query) {
                    $query->where('status', 'completed');
                }], 'commission_amount')
                ->orderBy('total_commission', 'desc')
                ->take(5)
                ->get()
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    /**
     * Get available collaborator levels
     */
    public function getLevels()
    {
        $levels = CollaboratorLevel::where('is_active', true)
            ->orderBy('priority', 'asc')
            ->get(['id', 'name', 'code', 'description', 'min_commission_rate', 'max_commission_rate', 'min_discount_rate', 'max_discount_rate', 'min_monthly_revenue', 'min_monthly_orders']);

        return response()->json($levels);
    }

    /**
     * Get all wallet transactions for admin
     */
    public function getAllWalletTransactions(Request $request)
    {
        $query = WalletTransaction::with('collaborator:id,name,email,code');

        // Filter by collaborator
        if ($request->filled('collaborator_id')) {
            $query->where('collaborator_id', $request->collaborator_id);
        }

        // Filter by transaction type
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by payment method
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        // Filter by amount range
        if ($request->filled('min_amount')) {
            $query->where('amount', '>=', $request->min_amount);
        }
        if ($request->filled('max_amount')) {
            $query->where('amount', '<=', $request->max_amount);
        }

        // Filter by date range
        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        // Search by transaction reference or description
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('transaction_reference', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Sort
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $transactions = $query->paginate($request->get('per_page', 20));

        // Add summary statistics
        $summary = [
            'total_transactions' => WalletTransaction::count(),
            'total_amount' => WalletTransaction::sum('amount'),
            'completed_transactions' => WalletTransaction::where('status', 'completed')->count(),
            'pending_transactions' => WalletTransaction::where('status', 'pending')->count(),
            'failed_transactions' => WalletTransaction::where('status', 'failed')->count(),
            'deposit_total' => WalletTransaction::where('type', 'deposit')->where('status', 'completed')->sum('amount'),
            'withdraw_total' => WalletTransaction::where('type', 'withdraw')->where('status', 'completed')->sum('amount'),
            'purchase_total' => WalletTransaction::where('type', 'purchase')->where('status', 'completed')->sum('amount'),
        ];

        return response()->json([
            'success' => true,
            'data' => $transactions,
            'summary' => $summary
        ]);
    }

    /**
     * Generate unique collaborator code
     */
    private function generateUniqueCode()
    {
        do {
            $code = 'CTV' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
        } while (Collaborator::where('code', $code)->exists());

        return $code;
    }
}
