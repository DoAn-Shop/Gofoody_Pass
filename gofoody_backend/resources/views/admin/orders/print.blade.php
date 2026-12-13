{{-- Phiếu xác nhận đơn để in / lưu PDF bằng hộp thoại in của trình duyệt. Trang độc lập, không kế thừa admin.layout
     (không sidebar, không theme picker) nên luôn Sáng. Chỉ render trường được phép: không OTP, tọa độ, lô/HSD, lịch sử,
     shipper, mã giao dịch, raw_response, email/id khách. Tiền và sản phẩm lấy từ snapshot đã lưu, không tính lại. --}}
@php
    $money = \App\Support\Money::vnd(...);
    $cancelled = $order->status === \App\Enums\OrderStatus::Cancelled;
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiếu xác nhận đơn {{ $order->code }} – GoFoody</title>
    <style>
        @page { size: A4 portrait; margin: 15mm; }
        * { box-sizing: border-box; }
        html { color-scheme: light; }
        body { margin: 0; background: #fff; color: #111; font: 14px/1.5 Arial, "Segoe UI", Roboto, "Helvetica Neue", sans-serif; }
        .sheet { max-width: 190mm; margin: 0 auto; padding: 16px; }
        .toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; align-items: center; margin-bottom: 16px; }
        .toolbar a, .toolbar button { display: inline-flex; align-items: center; min-height: 40px; font: inherit; font-weight: 600; padding: 8px 16px; border: 1px solid #111; border-radius: 6px; cursor: pointer; text-decoration: none; }
        .toolbar a { background: #fff; color: #111; }
        .toolbar button { background: #111; color: #fff; }
        .toolbar a:hover { background: #f2f2f2; }
        .toolbar a:focus-visible, .toolbar button:focus-visible { outline: 3px solid #0b57d0; outline-offset: 2px; }
        header { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid #111; padding-bottom: 8px; }
        .store strong { font-size: 18px; }
        .store p, header p { margin: 0; }
        /* QR và chú thích cùng một trục giữa; chú thích gói trong bề rộng gần bằng QR. */
        .qr { margin: 0; display: flex; flex-direction: column; align-items: center; gap: 6px; max-width: 42mm; text-align: center; font-size: 11px; line-height: 1.35; break-inside: avoid; }
        .qr svg { display: block; width: 32mm; height: 32mm; }
        h1 { font-size: 20px; margin: 16px 0 0; text-align: center; letter-spacing: .5px; }
        .not-vat { text-align: center; font-weight: bold; margin: 4px 0 12px; }
        .cancelled { border: 2px solid #111; text-align: center; font-weight: bold; font-size: 18px; padding: 6px; margin: 0 0 12px; }
        dl { display: grid; grid-template-columns: 38mm 1fr; gap: 2px 8px; margin: 0 0 12px; }
        dt { font-weight: bold; }
        dd { margin: 0; overflow-wrap: anywhere; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th, td { border: 1px solid #555; padding: 4px 6px; text-align: left; vertical-align: top; }
        td { overflow-wrap: anywhere; }
        th { background: #eee; }
        .num { text-align: right; white-space: nowrap; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        .totals { margin-left: auto; width: 90mm; }
        .totals td { border: 0; padding: 2px 6px; }
        .totals tr.grand td { border-top: 2px solid #111; font-weight: bold; font-size: 16px; }
        footer { margin-top: 16px; font-size: 12px; color: #333; }
        @media print {
            .no-print { display: none !important; }
            .sheet { max-width: none; padding: 0; }
            body { background: #fff; color: #000; }
            th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
    {{-- Giống admin.layout: no-store không chặn bfcache → che trang khi vào bộ đệm, Back thì tải lại để máy chủ xác minh phiên. --}}
    <script>
        addEventListener('pagehide', (event) => { if (event.persisted) document.documentElement.style.visibility = 'hidden'; });
        addEventListener('pageshow', (event) => { if (event.persisted) location.reload(); });
    </script>
</head>
<body>
<main class="sheet">
    <div class="toolbar no-print" data-testid="print-toolbar">
        <a href="{{ route('admin.orders.show', $order->id) }}">Quay lại đơn hàng</a>
        <button type="button" onclick="window.print()" data-testid="print-button">In / Lưu PDF</button>
    </div>

    <header>
        <div class="store" data-testid="print-store">
            <strong>{{ filled($store->get('store_name')) ? $store->get('store_name') : '—' }}</strong>
            <p>{{ filled($store->get('store_address')) ? $store->get('store_address') : '—' }}</p>
        </div>
        <div>
            <p><strong>Mã đơn:</strong> {{ $order->code }}</p>
            <p><strong>Ngày đặt:</strong> {{ $order->created_at->format('d/m/Y H:i') }}</p>
        </div>
        {{-- QR là https://<host>/o/<token>, chỉ chứa token ngẫu nhiên; quét bằng camera chỉ mở chi tiết đơn sau khi kiểm quyền, không xác nhận giao, không thay OTP. --}}
        <figure class="qr" data-testid="print-qr">
            @if (filled($order->qr_token))
                <span role="img" aria-label="Mã QR mở đơn {{ $order->code }} trong app GoFoody">{!! \App\Support\OrderQr::svg($order->qr_token) !!}</span>
                <figcaption>Quét bằng camera điện thoại để mở đơn trong app GoFoody</figcaption>
            @else
                <figcaption data-testid="print-qr-missing">QR chưa sẵn sàng</figcaption>
            @endif
        </figure>
    </header>

    <h1>PHIẾU XÁC NHẬN ĐƠN HÀNG</h1>
    <p class="not-vat" data-testid="print-not-vat">KHÔNG PHẢI HÓA ĐƠN GTGT</p>

    @if ($cancelled)
        <p class="cancelled" role="alert" data-testid="print-cancelled">ĐƠN ĐÃ HỦY – phiếu chỉ để đối chiếu, không còn hiệu lực giao nhận</p>
    @endif

    <dl data-testid="print-receiver">
        <dt>Trạng thái đơn</dt><dd>{{ $order->status->label() }}</dd>
        <dt>Người nhận</dt><dd>{{ $order->receiver_name }}</dd>
        <dt>Số điện thoại</dt><dd>{{ $order->receiver_phone }}</dd>
        <dt>Địa chỉ giao</dt><dd>{{ $order->shipping_address }}</dd>
        @if (filled($order->address_note))<dt>Ghi chú địa chỉ</dt><dd>{{ $order->address_note }}</dd>@endif
        @if (filled($order->note))<dt>Ghi chú đơn</dt><dd>{{ $order->note }}</dd>@endif
    </dl>

    <table data-testid="print-items">
        <thead>
            <tr>
                <th scope="col">#</th>
                <th scope="col">Sản phẩm</th>
                <th scope="col">Đơn vị</th>
                <th scope="col" class="num">Đơn giá</th>
                <th scope="col" class="num">SL</th>
                <th scope="col" class="num">Thành tiền</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $item->product_name }}</td>
                    <td>{{ $item->unit_name }}</td>
                    <td class="num">{{ $money($item->unit_price) }}</td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td class="num">{{ $money($item->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals" data-testid="print-totals">
        <tbody>
            <tr><td>Tạm tính</td><td class="num">{{ $money($order->subtotal) }}</td></tr>
            <tr><td>Phí giao hàng</td><td class="num">{{ $money($order->shipping_fee) }}</td></tr>
            @if ($order->subtotalDiscount() > 0)
                <tr><td>Giảm giá{{ $order->productCouponCode() ? ' ('.$order->productCouponCode().')' : '' }}</td><td class="num">−{{ $money($order->subtotalDiscount()) }}</td></tr>
            @endif
            @if ($order->shippingDiscount() > 0)
                <tr><td>Giảm phí giao{{ $order->shippingCouponCode() ? ' ('.$order->shippingCouponCode().')' : '' }}</td><td class="num">−{{ $money($order->shippingDiscount()) }}</td></tr>
            @endif
            <tr class="grand"><td>Tổng thanh toán</td><td class="num">{{ $money($order->total) }}</td></tr>
        </tbody>
    </table>

    <dl data-testid="print-payment">
        <dt>Phương thức</dt><dd>{{ $order->payment_method->label() }}</dd>
        <dt>Trạng thái thanh toán</dt><dd>{{ $order->payment_status->label() }}</dd>
    </dl>

    <footer data-testid="print-footer">
        In lúc {{ $printedAt->format('d/m/Y H:i') }} bởi {{ $printedBy->name }} ({{ $printedBy->role->label() }}).
        Phiếu xác nhận nội dung đơn hàng, không có giá trị thay hóa đơn GTGT.
    </footer>
</main>
</body>
</html>
