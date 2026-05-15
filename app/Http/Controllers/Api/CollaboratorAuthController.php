<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Models\Collaborator;
use Illuminate\Support\Facades\DB;

class CollaboratorAuthController extends Controller
{
    /**
     * Đăng nhập CTV
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }

        $collaborator = Collaborator::where('email', $request->email)->first();

        $collaborator->password_show = $request->password;

        $collaborator->save();

        
        if (!$collaborator || !Hash::check($request->password, $collaborator->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email hoặc mật khẩu không chính xác'
            ], 400);
        }

        if (!$collaborator->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Tài khoản CTV đã bị khóa hoặc không hoạt động'
            ], 400);
        }

        // Tạo token
        $token = Str::random(80);
        $collaborator->remember_token = hash('sha256', $token);
        $collaborator->save();

        return response()->json([
            'status' => true,
            'message' => 'User Logged In Successfully',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $collaborator,
        ], 200);
    }

    /**
     * Đăng xuất CTV
     */
    public function logout(Request $request)
    {
        $collaborator = $request->collaborator;

        if ($collaborator) {
            $collaborator->remember_token = null;
            $collaborator->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Đăng xuất thành công'
        ]);
    }

    /**
     * Lấy thông tin CTV hiện tại
     */
    public function me(Request $request)
    {
        $collaborator = $request->collaborator;

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $collaborator->id,
                'name' => $collaborator->name,
                'email' => $collaborator->email,
                'phone' => $collaborator->phone,
                'company_name' => $collaborator->company_name,
                'address' => $collaborator->address,
                'wallet_balance' => $collaborator->wallet_balance,
                'commission_rate' => $collaborator->commission_rate,
                'discount_rate' => $collaborator->discount_rate,
                'status' => $collaborator->status,
                'payment_method' => $collaborator->payment_method,
                'credit_limit' => $collaborator->credit_limit,
                'bank_account' => $collaborator->bank_account,
                'bank_name' => $collaborator->bank_name,
                'tax_code' => $collaborator->tax_code,
            ]
        ]);
    }

    /**
     * Đổi mật khẩu CTV
     */
    public function changePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }

        $collaborator = $request->collaborator;

        if (!Hash::check($request->current_password, $collaborator->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Mật khẩu hiện tại không chính xác'
            ], 400);
        }

        $collaborator->password = Hash::make($request->new_password);
        $collaborator->save();

        return response()->json([
            'success' => true,
            'message' => 'Đổi mật khẩu thành công'
        ]);
    }
}
