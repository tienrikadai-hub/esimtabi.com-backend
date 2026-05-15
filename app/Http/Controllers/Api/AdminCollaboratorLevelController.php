<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CollaboratorLevel;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCollaboratorLevelController extends Controller
{
    /**
     * Get list of all collaborator levels
     */
    public function index(Request $request)
    {
        $query = CollaboratorLevel::query();

        // Filter by active status
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // Search by name or code
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Sort by priority by default
        $sortBy = $request->get('sort_by', 'priority');
        $sortOrder = $request->get('sort_order', 'asc');
        $query->orderBy($sortBy, $sortOrder);

        // Add collaborator count for each level
        $query->withCount('collaborators');

        $levels = $query->paginate($request->get('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $levels
        ]);
    }

    /**
     * Get collaborator level details
     */
    public function show($id)
    {
        $level = CollaboratorLevel::with(['collaborators' => function ($query) {
            $query->select('id', 'name', 'email', 'code', 'level_id', 'status', 'wallet_balance')
                ->latest()
                ->take(10);
        }])->find($id);

        if (!$level) {
            return response()->json([
                'success' => false,
                'message' => 'Collaborator level not found'
            ], 404);
        }

        // Add statistics
        $level->statistics = [
            'total_collaborators' => $level->collaborators()->count(),
            'active_collaborators' => $level->collaborators()->where('status', 'active')->count(),
            'total_revenue' => $level->collaborators()
                ->join('orders', 'collaborators.id', '=', 'orders.collaborator_id')
                ->where('orders.status', 'completed')
                ->sum('orders.total_price'),
            'total_commission' => $level->collaborators()
                ->join('orders', 'collaborators.id', '=', 'orders.collaborator_id')
                ->where('orders.status', 'completed')
                ->sum('orders.commission_amount'),
            'avg_wallet_balance' => $level->collaborators()->avg('wallet_balance')
        ];

        return response()->json([
            'success' => true,
            'data' => $level
        ]);
    }

    /**
     * Create new collaborator level
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:collaborator_levels,code',
            'description' => 'nullable|string',
            'min_commission_rate' => 'required|numeric|min:0|max:100',
            'max_commission_rate' => 'required|numeric|min:0|max:100|gte:min_commission_rate',
            'min_discount_rate' => 'required|numeric|min:0|max:100',
            'max_discount_rate' => 'required|numeric|min:0|max:100|gte:min_discount_rate',
            'min_monthly_revenue' => 'required|numeric|min:0',
            'min_monthly_orders' => 'required|integer|min:0',
            'credit_limit' => 'required|numeric|min:0',
            'benefits' => 'nullable|array',
            'requirements' => 'nullable|array',
            'priority' => 'required|integer|min:0|unique:collaborator_levels,priority',
            'is_active' => 'boolean',
            'color' => 'nullable|string|max:7',
            'icon' => 'nullable|string|max:255'
        ]);



        $messages = [
            'name.required' => 'Tên cấp độ cộng tác viên không được để trống',
            'name.string' => 'Tên cấp độ cộng tác viên phải là chuỗi ký tự',
            'name.max' => 'Tên cấp độ cộng tác viên không được vượt quá 255 ký tự',
            'code.required' => 'Mã cấp độ không được để trống',
            'code.string' => 'Mã cấp độ phải là chuỗi ký tự',
            'code.max' => 'Mã cấp độ không được vượt quá 50 ký tự',
            'code.unique' => 'Mã cấp độ đã tồn tại trong hệ thống',
            'min_commission_rate.required' => 'Tỷ lệ hoa hồng tối thiểu không được để trống',
            'min_commission_rate.numeric' => 'Tỷ lệ hoa hồng tối thiểu phải là số',
            'min_commission_rate.min' => 'Tỷ lệ hoa hồng tối thiểu không được nhỏ hơn 0',
            'min_commission_rate.max' => 'Tỷ lệ hoa hồng tối thiểu không được lớn hơn 100',
            'max_commission_rate.required' => 'Tỷ lệ hoa hồng tối đa không được để trống',
            'max_commission_rate.numeric' => 'Tỷ lệ hoa hồng tối đa phải là số',
            'max_commission_rate.min' => 'Tỷ lệ hoa hồng tối đa không được nhỏ hơn 0',
            'max_commission_rate.max' => 'Tỷ lệ hoa hồng tối đa không được lớn hơn 100',
            'max_commission_rate.gte' => 'Tỷ lệ hoa hồng tối đa phải lớn hơn hoặc bằng tỷ lệ tối thiểu',
            'min_discount_rate.required' => 'Tỷ lệ chiết khấu tối thiểu không được để trống',
            'min_discount_rate.numeric' => 'Tỷ lệ chiết khấu tối thiểu phải là số',
            'min_discount_rate.min' => 'Tỷ lệ chiết khấu tối thiểu không được nhỏ hơn 0',
            'min_discount_rate.max' => 'Tỷ lệ chiết khấu tối thiểu không được lớn hơn 100',
            'max_discount_rate.required' => 'Tỷ lệ chiết khấu tối đa không được để trống',
            'max_discount_rate.numeric' => 'Tỷ lệ chiết khấu tối đa phải là số',
            'max_discount_rate.min' => 'Tỷ lệ chiết khấu tối đa không được nhỏ hơn 0',
            'max_discount_rate.max' => 'Tỷ lệ chiết khấu tối đa không được lớn hơn 100',
            'max_discount_rate.gte' => 'Tỷ lệ chiết khấu tối đa phải lớn hơn hoặc bằng tỷ lệ tối thiểu',
            'min_monthly_revenue.required' => 'Doanh thu tối thiểu hàng tháng không được để trống',
            'min_monthly_revenue.numeric' => 'Doanh thu tối thiểu hàng tháng phải là số',
            'min_monthly_revenue.min' => 'Doanh thu tối thiểu hàng tháng không được nhỏ hơn 0',
            'min_monthly_orders.required' => 'Số đơn hàng tối thiểu hàng tháng không được để trống',
            'min_monthly_orders.integer' => 'Số đơn hàng tối thiểu hàng tháng phải là số nguyên',
            'min_monthly_orders.min' => 'Số đơn hàng tối thiểu hàng tháng không được nhỏ hơn 0',
            'credit_limit.required' => 'Hạn mức tín dụng không được để trống',
            'credit_limit.numeric' => 'Hạn mức tín dụng phải là số',
            'credit_limit.min' => 'Hạn mức tín dụng không được nhỏ hơn 0',
            'priority.required' => 'Thứ tự ưu tiên không được để trống',
            'priority.integer' => 'Thứ tự ưu tiên phải là số nguyên',
            'priority.min' => 'Thứ tự ưu tiên không được nhỏ hơn 0',
            'priority.unique' => 'Thứ tự ưu tiên đã tồn tại trong hệ thống',
            'color.max' => 'Mã màu không được vượt quá 7 ký tự',
            'icon.max' => 'Icon không được vượt quá 255 ký tự'
        ];


        // Example error response format:
        /*
{
    "success": false,
    "message": "Validation failed", 
    "errors": {
        "name": [
            "Tên cấp độ cộng tác viên không được để trống"
        ],
        "code": [
            "Mã cấp độ đã tồn tại trong hệ thống"
        ],
        "min_commission_rate": [
            "Tỷ lệ hoa hồng tối thiểu không được để trống",
            "Tỷ lệ hoa hồng tối thiểu phải là số"
        ],
        "max_commission_rate": [
            "Tỷ lệ hoa hồng tối đa không được để trống",
            "Tỷ lệ hoa hồng tối đa phải là số",
            "Tỷ lệ hoa hồng tối đa phải lớn hơn hoặc bằng tỷ lệ tối thiểu"
        ],
        "min_discount_rate": [
            "Tỷ lệ chiết khấu tối thiểu không được để trống",
            "Tỷ lệ chiết khấu tối thiểu phải là số"
        ],
        "max_discount_rate": [
            "Tỷ lệ chiết khấu tối đa không được để trống",
            "Tỷ lệ chiết khấu tối đa phải lớn hơn hoặc bằng tỷ lệ tối thiểu"
        ],
        "min_monthly_revenue": [
            "Doanh thu tối thiểu hàng tháng không được để trống",
            "Doanh thu tối thiểu hàng tháng phải là số"
        ],
        "min_monthly_orders": [
            "Số đơn hàng tối thiểu hàng tháng không được để trống",
            "Số đơn hàng tối thiểu hàng tháng phải là số nguyên"
        ],
        "credit_limit": [
            "Hạn mức tín dụng không được để trống",
            "Hạn mức tín dụng phải là số"
        ],
        "priority": [
            "Thứ tự ưu tiên không được để trống",
            "Thứ tự ưu tiên đã tồn tại trong hệ thống"
        ]
    }
}
*/

        $request->validate($request->rules(), $messages);

        $level = CollaboratorLevel::create($request->all());

        return response()->json([
            'success' => true,
            'message' => 'Collaborator level created successfully',
            'data' => $level
        ], 201);
    }

    /**
     * Update collaborator level
     */
    public function update(Request $request, $id)
    {
        $level = CollaboratorLevel::find($id);

        if (!$level) {
            return response()->json([
                'success' => false,
                'message' => 'Collaborator level not found'
            ], 404);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'code' => ['required', 'string', 'max:50', Rule::unique('collaborator_levels')->ignore($id)],
            'description' => 'nullable|string',
            'min_commission_rate' => 'required|numeric|min:0|max:100',
            'max_commission_rate' => 'required|numeric|min:0|max:100|gte:min_commission_rate',
            'min_discount_rate' => 'required|numeric|min:0|max:100',
            'max_discount_rate' => 'required|numeric|min:0|max:100|gte:min_discount_rate',
            'min_monthly_revenue' => 'required|numeric|min:0',
            'min_monthly_orders' => 'required|integer|min:0',
            'credit_limit' => 'required|numeric|min:0',
            'benefits' => 'nullable|array',
            'requirements' => 'nullable|array',
            'priority' => ['required', 'integer', 'min:0', Rule::unique('collaborator_levels')->ignore($id)],
            'is_active' => 'boolean',
            'color' => 'nullable|string|max:7',
            'icon' => 'nullable|string|max:255'
        ]);

        $level->update($request->all());

        return response()->json([
            'success' => true,
            'message' => 'Collaborator level updated successfully',
            'data' => $level
        ]);
    }

    /**
     * Delete collaborator level
     */
    public function destroy($id)
    {
        $level = CollaboratorLevel::find($id);

        if (!$level) {
            return response()->json([
                'success' => false,
                'message' => 'Collaborator level not found'
            ], 404);
        }

        // Check if level has collaborators
        if ($level->collaborators()->count() > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete level that has collaborators assigned'
            ], 400);
        }

        $level->delete();

        return response()->json([
            'success' => true,
            'message' => 'Collaborator level deleted successfully'
        ]);
    }

    /**
     * Toggle level status
     */
    public function toggleStatus($id)
    {
        $level = CollaboratorLevel::find($id);

        if (!$level) {
            return response()->json([
                'success' => false,
                'message' => 'Collaborator level not found'
            ], 404);
        }

        $level->is_active = !$level->is_active;
        $level->save();

        return response()->json([
            'success' => true,
            'message' => 'Level status updated successfully',
            'data' => $level
        ]);
    }

    /**
     * Get level statistics
     */
    public function statistics()
    {
        $stats = [
            'total_levels' => CollaboratorLevel::count(),
            'active_levels' => CollaboratorLevel::where('is_active', true)->count(),
            'inactive_levels' => CollaboratorLevel::where('is_active', false)->count(),
            'levels_with_collaborators' => CollaboratorLevel::has('collaborators')->count(),
            'level_distribution' => CollaboratorLevel::withCount('collaborators')
                ->orderBy('priority')
                ->get(['id', 'name', 'code', 'color', 'collaborators_count'])
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    /**
     * Bulk update collaborator levels based on performance
     */
    public function bulkUpdateLevels()
    {
        $collaborators = \App\Models\Collaborator::with('level')->get();
        $updatedCount = 0;

        foreach ($collaborators as $collaborator) {
            // Calculate last 30 days performance
            $monthlyRevenue = $collaborator->orders()
                ->where('status', 'completed')
                ->where('created_at', '>=', now()->subDays(30))
                ->sum('total_price');

            $monthlyOrders = $collaborator->orders()
                ->where('status', 'completed')
                ->where('created_at', '>=', now()->subDays(30))
                ->count();

            if ($collaborator->upgradeLevel($monthlyRevenue, $monthlyOrders)) {
                $updatedCount++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Updated {$updatedCount} collaborator levels based on performance",
            'data' => ['updated_count' => $updatedCount]
        ]);
    }
}
