<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Thông tin eSIM</title>
</head>

<body>
    <h2>🔐 Thông tin eSIM cho đơn hàng <strong>{{ $order->order_code }}</strong></h2>
    <p>Cảm ơn bạn đã đặt hàng. Dưới đây là chi tiết eSIM bạn đã mua:</p>

    <ul>
        @foreach ($esimInfo as $item)
        <li style="margin-bottom: 30px;">
            <strong>📦 Gói cước:</strong> {{ $item['productName'] }}<br>
            <strong>🆔 ICCID:</strong> {{ $item['iccid'] }}<br>
            <strong>🔑 Mã nạp:</strong> {{ $item['redemptionCode'] }}<br>
            <strong>📱 Mã QR: </strong><a href="{{ $item['qrCodeUrl'] }}" target="_blank">Nhấn vào đây để xem mã QR</a><br>
        </li>
        @endforeach
    </ul>

    <hr>

    <h3>📝 Hướng dẫn cài đặt eSIM:</h3>
    <ol>
        <li>Vào <strong>Cài đặt > Di động > Thêm eSIM</strong> trên điện thoại.</li>
        <li>Chọn "Sử dụng mã QR" và quét mã ở trên.</li>
        <li>Xác nhận và chờ kích hoạt (thường trong 5-10 phút).</li>
    </ol>

    <p>📞 Mọi thắc mắc, vui lòng liên hệ bộ phận hỗ trợ của chúng tôi.</p>
</body>

</html>