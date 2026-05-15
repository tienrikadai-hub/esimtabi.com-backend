<?php

namespace App\Http\Controllers;

use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VoucherController extends Controller
{
    /**
     * Hiển thị danh sách voucher
     */
    public function index(Request $request)
    {
        $limit = $request->input('limit', 10);
        $page = $request->input('page', 1);
        $search = $request->input('search');
        $status = $request->input('status');

        $query = Voucher::query();

        // Tìm kiếm theo mã voucher
        if (!empty($search)) {
                $query->where('code', 'like', '%' . $search . '%')
                  ->orWhere('description', 'like', '%' . $search . '%');
        }

        // Lọc theo trạng thái
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $vouchers = $query->paginate($limit, ['*'], 'page', $page);

        return response()->json($vouchers);
    }

    /**
     * Lưu voucher mới
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|unique:vouchers,code',
            'description' => 'nullable|string',
            'type' => 'required|in:percentage,fixed',
            'value' => 'required|numeric|min:0',
            'min_order_amount' => 'nullable|numeric|min:0', 
            'max_uses' => 'nullable|integer|min:0',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_active' => 'nullable|boolean',
            'applicable_packages' => 'nullable|array',
            'applicable_packages.*' => 'string',
        ], [
            'code.required' => 'Mã voucher là bắt buộc',
            'code.string' => 'Mã voucher phải là chuỗi',
            'code.unique' => 'Mã voucher đã tồn tại',
            'type.required' => 'Loại voucher là bắt buộc',
            'type.in' => 'Loại voucher không hợp lệ',
            'value.required' => 'Giá trị voucher là bắt buộc',
            'value.numeric' => 'Giá trị voucher phải là số',
            'value.min' => 'Giá trị voucher phải lớn hơn hoặc bằng 0',
            'min_order_amount.numeric' => 'Giá trị đơn hàng tối thiểu phải là số',
            'min_order_amount.min' => 'Giá trị đơn hàng tối thiểu phải lớn hơn hoặc bằng 0',
            'max_uses.integer' => 'Số lần sử dụng tối đa phải là số nguyên',
            'max_uses.min' => 'Số lần sử dụng tối đa phải lớn hơn hoặc bằng 0',
            'start_date.date' => 'Ngày bắt đầu không hợp lệ',
            'end_date.date' => 'Ngày kết thúc không hợp lệ',
            'end_date.after_or_equal' => 'Ngày kết thúc phải sau hoặc bằng ngày bắt đầu',
            'is_active.boolean' => 'Trạng thái không hợp lệ',
            'applicable_packages.array' => 'Danh sách gói áp dụng phải là mảng',
            'applicable_packages.*.string' => 'Mã gói áp dụng phải là chuỗi'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Xử lý giá trị phần trăm và số tiền cố định
        if ($request->type === 'percentage') {
            $request->merge(['value_percent' => $request->value]);
        } else {
            $request->merge(['value_fixed' => $request->value]);
        }

        // Kiểm tra giá trị phần trăm không vượt quá 100%
        if ($request->type === 'percentage' && $request->value_percent > 100) {
            return response()->json([
                'message' => 'Giá trị phần trăm không được vượt quá 100%'
            ], 422);
        }

        $voucher = Voucher::create($request->all());

        return response()->json([
            'message' => 'Tạo voucher thành công',
            'voucher' => $voucher
        ], 201);
    }

    /**
     * Hiển thị thông tin voucher
     */
    public function show($id)
    {
        $voucher = Voucher::findOrFail($id);
        return response()->json($voucher);
    }

    /**
     * Cập nhật thông tin voucher
     */
    public function update(Request $request, $id)
    {
        $voucher = Voucher::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'code' => 'sometimes|required|string|unique:vouchers,code,' . $id,
            'description' => 'nullable|string',
            'type' => 'sometimes|required|in:percentage,fixed',
            'value' => 'sometimes|required|numeric|min:0',
            'min_order_amount' => 'nullable|numeric|min:0',
            'max_uses' => 'nullable|integer|min:0',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_active' => 'nullable|boolean',
            'applicable_packages' => 'nullable|array',
            'applicable_packages.*' => 'string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Xử lý giá trị phần trăm và số tiền cố định
        if ($request->has('type') && $request->type === 'percentage') {
            $request->merge(['value_percent' => $request->value]);
        } else {
            $request->merge(['value_fixed' => $request->value]);
        }

        // Kiểm tra giá trị phần trăm không vượt quá 100%
        if ($request->has('type') && $request->type === 'percentage' && $request->has('value_percent') && $request->value_percent > 100) {
            return response()->json([
                'message' => 'Giá trị phần trăm không được vượt quá 100%'
            ], 422);
        }

        $voucher->update($request->all());

        return response()->json([
            'message' => 'Cập nhật voucher thành công',
            'voucher' => $voucher
        ]);
    }

    /**
     * Xóa voucher
     */
    public function destroy($id)
    {
        $voucher = Voucher::findOrFail($id);
        $voucher->delete();

        return response()->json([
            'message' => 'Xóa voucher thành công'
        ]);
    }

    /**
     * Kiểm tra voucher có hợp lệ không
     */
    public function checkVoucher(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|exists:vouchers,code',
            'order_amount' => 'required|numeric|min:0',
            'product_list' => 'required|array',
        ]);

        $voucher = Voucher::where('code', $request->code)->first();
        if (!$voucher) {
            return response()->json([
                'success' => false,
                'message' => 'Voucher không tồn tại'
            ], 400);
        }

          // Lấy package code từ product_list của đơn hàng
        $packageCode = [];
        if (!empty($request->product_list)) {
            $productList = $request->product_list;
            if (!empty($productList)) {
                foreach ($productList as $product) {
                    if (isset($product['id'])) {
                        $packageCode[] = $product['id'];
                    }
                }
            }
        }

        if (!$voucher->isValid($request->order_amount, $packageCode)) {
            return response()->json([
                'success' => false,
                'message' => 'Voucher không hợp lệ, đã hết hạn hoặc không áp dụng cho gói này'
            ], 400);
        }
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        if (!$voucher->isValid($request->order_amount, $request->package_code)) {
            return response()->json([
                'valid' => false,
                'message' => 'Voucher không hợp lệ, đã hết hạn hoặc không áp dụng cho gói này'
            ]);
        }

        $discount = $voucher->calculateDiscount($request->order_amount, $request->package_code);

        return response()->json([
            'valid' => true,
            'voucher' => $voucher,
            'discount' => $discount,
            'final_amount' => $request->order_amount - $discount
        ]);
    }

    /**
     * Áp dụng voucher vào đơn hàng
     */
    public function apply(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|exists:vouchers,code',
            'order_id' => 'required|exists:orders,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $voucher = Voucher::where('code', $request->code)->first();
        $order = \App\Models\Order::findOrFail($request->order_id);

        // Lấy package code từ product_list của đơn hàng
        $packageCode = null;
        if (!empty($order->product_list)) {
            $productList = is_array($order->product_list) ? $order->product_list : json_decode($order->product_list, true);
            if (!empty($productList) && isset($productList[0]['wmproduct_id'])) {
                $packageCode = $productList[0]['wmproduct_id'];
            }
        }

        if (!$voucher->isValid($order->total_price, $packageCode)) {
            return response()->json([
                'success' => false,
                'message' => 'Voucher không hợp lệ, đã hết hạn hoặc không áp dụng cho gói này'
            ], 400);
        }

        $discount = $voucher->calculateDiscount($order->total_price, $packageCode);
        
        // Cập nhật thông tin đơn hàng với voucher
        $order->update([
            'total_price' => $order->total_price - $discount,
            'payment_info' => json_encode([
                'original_price' => $order->total_price,
                'discount' => $discount,
                'voucher_code' => $voucher->code
            ])
        ]);

        // Tăng số lần sử dụng voucher
        $voucher->incrementUsage();

        return response()->json([
            'success' => true,
            'message' => 'Áp dụng voucher thành công',
            'order' => $order,
            'discount' => $discount
        ]);
    }
}
