<?php

namespace App\Http\Controllers;

use App\Events\TransactionPaid;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

use App\Jobs\UpdateEsimInfoJob;
use App\Mail\OrderThankYouMail;
use App\Models\Esim;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class SePayWebhookController extends Controller
{
    public function handle(Request $request)
    {
        // Lấy dữ liệu giao dịch
        $data = $request->all();
        Log::info("Nhận biến động số dư từ SePay", $data);

        $orderCode = $data["code"];

        // Push socket notification
        try {
            Http::post(env("SOCKET_SEND"), [
                "order_id" => $orderCode,
                "status" => "00",
            ]);
        } catch (\Throwable $e) {
            Log::error("Socket notification failed: " . $e->getMessage());
        }

        $order = Order::where("order_code", $orderCode)->first();
        if (!$order) {
            return response()->json(["error" => "Không tìm thấy đơn hàng"], 404);
        }

        // ====== IDEMPOTENCY CHECK - Ngăn xử lý trùng lặp ======
        if ($order->status !== "pending") {
            Log::info("SePay webhook: Order {$orderCode} already processed (status: {$order->status}). Skipping.");
            return response()->json(["message" => "Order already processed", "status" => $order->status], 200);
        }

        // Tăng voucher used_count (chỉ 1 lần vì có idempotency check)
        if ($order->voucher_code) {
            $voucher = Voucher::where("code", $order->voucher_code)->first();
            if ($voucher) {
                $voucher->increment("used_count");
            }
        }

        $order_p_l = json_decode($order->product_list, true);

        $prodList = [];
        if ($order_p_l) {
            foreach ($order_p_l as $item) {
                $prodList[] = [
                    "wmproductId" => $item["id"],
                    "qty" => $item["quantity"],
                ];
            }
        }

        $merchantId = env("MERCHANT_ID");
        $deptID = env("DEPT_ID");
        $email = $order->customer_email;
        $pr_l = collect($order_p_l)->map(function ($item) {
            return $item["id"] . $item["quantity"];
        })->implode("");
        $secretKey = env("TOKEN");

        $encStr = generate_enc_str($merchantId, $deptID, $email, $pr_l, $secretKey);

        $payload = [
            "merchantId" => $merchantId,
            "deptId" => $deptID,
            "email" => $email,
            "prodList" => $prodList,
            "encStr" => $encStr,
            "systemMail" => false,
        ];

        // Tạo tài khoản user nếu chưa có
        $password = $order->customer_phone;
        $isNew = false;

        $user = User::where("email", $email)->first();
        if (!$user && $email) {
            $user = User::create([
                "name" => $order->customer_name,
                "email" => $email,
                "password" => Hash::make($password),
                "avatar" => "https://png.pngtree.com/png-vector/20220709/ourmid/pngtree-businessman-user-avatar-wearing-suit-with-red-tie-png-image_5809521.png",
            ]);
            $user->assignRole("user");
            $isNew = true;
        }

        // Nếu đã có partner_order_code (đơn hàng đã mua eSIM từ trước)
        if ($order->partner_order_code) {
            $order->status = "activated";
            $order->save();

            UpdateEsimInfoJob::dispatch($order->order_code)->delay(now()->addMinutes(2));

            // Gửi email CẢM ƠN (chỉ 1 lần)
            if ($email) {
                Mail::to($email)->send(new OrderThankYouMail($order, $isNew, $password));
            }

            return response()->json(["message" => "Gửi thông tin đơn hàng thành công"], 200);
        }

        // eSIM QR Code - mua sang đối tác
        if ($order->product_type == "QR_CORE") {
            $response = Http::withoutVerifying()->post(env("API_MY_BUY_ESIM"), $payload);
            if ($response->successful() && $response["code"] === 0) {
                $partnerOrderId = $response["orderId"];
                $order->partner_order_code = $partnerOrderId;
                $order->status = "activated";
                $order->partner_payload = json_encode($payload);
                $order->created_by = $user ? $user->id : null;

                // Update count_buy
                if ($order_p_l) {
                    foreach ($order_p_l as $item) {
                        $esim = Esim::where("wmproduct_id", $item["id"])->first();
                        if ($esim) {
                            $esim->increment("count_buy");
                        }
                    }
                }

                $order->save();
                UpdateEsimInfoJob::dispatch($order->order_code)->delay(now()->addMinutes(2));

                // Gửi email CẢM ƠN (chỉ 1 lần)
                if ($email) {
                    Mail::to($email)->send(new OrderThankYouMail($order, $isNew, $password));
                }

                return response()->json(["message" => "Gửi thông tin đơn hàng thành công"], 200);
            }
        } else {
            // Sim vật lý
            $order->status = "activated";
            $order->created_by = $user ? $user->id : null;
            $order->save();

            if ($order_p_l) {
                foreach ($order_p_l as $item) {
                    $esim = Esim::where("wmproduct_id", $item["id"])->first();
                    if ($esim) {
                        $esim->increment("count_buy");
                    }
                }
            }

            // Gửi email CẢM ƠN cho sim vật lý (chỉ 1 lần)
            if ($email) {
                Mail::to($email)->send(new OrderThankYouMail($order, $isNew, $password));
            }

            return response()->json(["message" => "Gửi thông tin đơn hàng thành công"], 200);
        }
    }
}
