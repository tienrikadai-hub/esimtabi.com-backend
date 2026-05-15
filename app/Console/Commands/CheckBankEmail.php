<?php

namespace App\Console\Commands;

use App\Jobs\UpdateEsimInfoJob;
use App\Mail\OrderThankYouMail;
use App\Models\Esim;
use Illuminate\Console\Command;
use Webklex\IMAP\Facades\Client as ImapClient;
use App\Models\Order;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class CheckBankEmail extends Command
{
    protected $signature = 'email:check-bank';
    protected $description = 'Quét email để xác nhận đơn hàng ngân hàng đã thanh toán';

    public function handle()
    {
        $this->info("🔁 Đang kết nối đến email...");

        try {
            $client = ImapClient::account('default');
            $client->connect();
        } catch (\Exception $e) {
            $this->error("❌ Kết nối IMAP thất bại: " . $e->getMessage());
            return;
        }

        $this->info("📥 Đã kết nối, bắt đầu quét hộp thư...");

        $folder = $client->getFolder('INBOX');
        $messages = $folder->query()->since(now()->subDay())->limit(50)->from('mailalert@acb.com.vn')
            ->get();

        $count = 0;

        foreach ($messages as $message) {
            $body = null;

            // Thử lấy plain text
            if ($message->hasTextBody()) {
                $body = $message->getTextBody();
            }

            // Nếu không có thì lấy HTML body
            if (!$body && $message->hasHTMLBody()) {
                $body = strip_tags($message->getHTMLBody());
            }

            // Nếu vẫn không có thì lấy raw body cuối cùng
            if (!$body) {
                $body = $message->getBodyContent();
            }

            // Nếu vẫn không tìm được
            if (!$body) {
                $this->warn("⚠️ Không thể lấy nội dung từ email.");
                continue;
            }


            if (!$body) {
                $this->warn("⚠️ Email không có nội dung.");
                continue;
            }

            // ✅ Lấy mã đơn hàng
            if (preg_match('/ESIM\d{8,}/', $body, $orderMatches)) {
                $orderCode = $orderMatches[0];
                $this->info("🔍 Tìm thấy mã đơn hàng: $orderCode");

                // ✅ Tìm đơn hàng khớp
                $order = Order::where('order_code', $orderCode)
                    ->where('status', 'pending')
                    ->first();

                if ($order) {
                    $order_p_l =  json_decode($order->product_list, true);

                    $prodList = [];
                    if ($order_p_l) {
                        foreach ($order_p_l as $item) {
                            $prodList[] = [
                                "wmproductId" => $item['id'],
                                "qty"         => $item['quantity'],
                            ];
                        }
                    }


                    $merchantId = env('MERCHANT_ID');
                    $deptID = env('DEPT_ID');
                    $email = $order->customer_email;
                    $pr_l = collect($order_p_l)->map(function ($item) {
                        return $item['id'] . $item['quantity'];
                    })->implode('');
                    $secretKey = env('TOKEN');

                    // Thay thế dòng này
                    $encStr = generate_enc_str($merchantId, $deptID, $email, $pr_l, $secretKey);

                    $payload = [
                        "merchantId" => $merchantId,
                        "deptId"     => $deptID,
                        "email"      => $email,
                        "prodList"   => $prodList,
                        "encStr" => $encStr,
                        "systemMail" => false
                    ];

                    $response = Http::withoutVerifying()->post(env('API_MY_BUY_ESIM', 'https://fmshippingsys.fastmove.com.tw/Api/SOrder/mybuyesim'), $payload);
                    if ($response->successful() && $response['code'] === 0) {
                        // tạo tài khoản từ email người dùng nhập vào với mật khẩu là số điện thoại
                        // kiểm tra tài khoản đã tồn tại chưa 
                        $email = $order->customer_email;
                        $password = $order->customer_phone;
                        $isNew = false;

                        $user = User::where('email', $email)->first();
                        if (!$user) {
                            $user = User::create([
                                'name' => $order->customer_name,
                                'email' => $email,
                                'password' => Hash::make($password),
                            ]);
                            $user->assignRole('user');
                            $isNew = true;
                        }

                        $partnerOrderId = $response['orderId'];
                        $order->partner_order_code = $partnerOrderId;
                        $order->status = 'activated';
                        $order->partner_payload = json_encode($payload);
                        $order->created_by = $user->id;

                        // tìm voucher đã dùng và tăng số lần dùng lên 
                        if ($order->voucher_code) {
                            $voucher = Voucher::where('code', $order->voucher_code)->first();
                            if ($voucher) {
                                $voucher->increment('used_count');
                            }
                        }

                        // update count_buy
                        $order_p_l =  json_decode($order->product_list, true);
                        if ($order_p_l) {
                            foreach ($order_p_l as $item) {
                                $esim = Esim::find($item['id']);
                                if ($esim) {
                                    $esim->increment('count_buy');
                                }
                            }
                        }

                        $order->save();
                        UpdateEsimInfoJob::dispatch($orderCode)->delay(now()->addMinutes(2));

                        try {
                            Mail::to($email)->send(new OrderThankYouMail($order, $isNew, $password));
                            $this->info("✅ Đã gửi mail: $orderCode");
                        } catch (\Throwable $th) {
                            throw $th;
                        }
                    }
                }

                $this->info("✅ Đã xác nhận và kích hoạt đơn hàng: $orderCode");
                $count++;
            } else {
                $this->warn("❌ Không tìm thấy mã đơn hàng ESIM trong email.");
            }
        }

        $this->info("🎉 Đã xử lý xong $count đơn hàng.");
    }
}
