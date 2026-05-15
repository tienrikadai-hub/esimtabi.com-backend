<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Cảm ơn đã đặt hàng</title>
</head>

<body>
    <h2>🎉 Cảm ơn bạn đã đặt eSIM tại {{ config('app.name') }}!</h2>
    <p>Chúng tôi đã nhận được thanh toán cho đơn hàng <strong>{{ $order->order_code }}</strong>.</p>
    <p>eSIM của bạn sẽ được gửi trong vòng <strong>5-10 phút</strong>. Nếu cần hỗ trợ, vui lòng liên hệ với chúng tôi.</p>
    <br>
    @if ($isNew)
    <hr>
    <h3>🧾 Thông tin tài khoản của bạn:</h3>
    <ul>
        <li><strong>Email:</strong> {{ $order->customer_email }}</li>
        <li><strong>Mật khẩu:</strong> {{ $password }}</li>
    </ul>
    <p>🔐 Bạn có thể đăng nhập và theo dõi đơn hàng tại <a href="{{ url('/login') }}">trang đăng nhập</a>.</p>
    @endif
    <p>Trân trọng,<br>Đội ngũ {{ config('app.name') }}</p>
</body>

</html>