<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OrderThankYouMail extends Mailable
{
    use Queueable, SerializesModels;

    public $order;
    public $isNew;
    public $password;

    public function __construct(Order $order,  $isNew = false, $password = null)
    {
        $this->order = $order;
        $this->isNew = $isNew;
        $this->password = $password;
    }

    public function build()
    {
        return $this->subject('Cảm ơn bạn đã đặt hàng!')
            ->view('emails.order_thank_you')
            ->with([
                'order' => $this->order,
                'isNew' => $this->isNew,
                'password' => $this->password,
            ]);
    }
}
