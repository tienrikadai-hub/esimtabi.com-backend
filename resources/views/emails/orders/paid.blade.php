<h2>🧾 Hóa đơn đã thanh toán</h2>

<p>Xin chào {{ $order->customer_name }},</p>

<p>Chúng tôi đã nhận được thanh toán cho đơn hàng <strong>#{{ $order->order_code }}</strong>.</p>

<p><strong>Tổng tiền:</strong> {{ number_format($order->total_price, 0, ',', '.') }} VND</p>

<p>Cảm ơn bạn đã sử dụng dịch vụ của chúng tôi.</p>

<p>Trân trọng,<br>{{ config('app.name') }}</p>
