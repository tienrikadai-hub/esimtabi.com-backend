<?php

namespace App\Mail;

// Xóa dòng import này
// use App\Helpers\EsimHelper;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EsimInfoMail extends Mailable
{
    use Queueable, SerializesModels;

    public $order;
    public $esimInfo; // Mảng gồm thông tin eSIM + mã QR SVG

    public function __construct($order)
    {
        $this->order = $order;
        $this->esimInfo = collect(json_decode($this->order->esim_info, true))
            ->map(function ($item) {
                $item['productName'] = translate_name($item['productName']);
                $item['qrCodeUrl'] = url(env('REDIRECT_LINL_GET_ESIM_INFO') . $item['redemptionCode']);
                return $item;
            })
            ->toArray();
    }

    public function build()
    {
        return $this->subject('📲 Thông tin eSIM cho đơn hàng ' . $this->order->order_code)
            ->view('emails.order_esim_info')
            ->with([
                'order' => $this->order,
                'esimInfo' => $this->esimInfo,
            ]);
    }
}
