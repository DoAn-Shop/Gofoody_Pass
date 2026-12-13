<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>GoFoody – Thanh toán VNPay</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f5f7f5; color: #1f2a1f; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 420px; margin: 16px; padding: 24px; background: #fff; border-radius: 12px; text-align: center; box-shadow: 0 1px 4px rgba(0, 0, 0, .08); }
        h1 { font-size: 1.25rem; margin: 0 0 8px; }
        p { margin: 0; line-height: 1.5; color: #4a554a; }
    </style>
</head>
<body>
<main role="status">
    {{-- Chỉ hiển thị; trạng thái đơn do IPN cập nhật, app hỏi lại qua payment-status. --}}
    @if (! $valid)
        <h1>Không xác thực được kết quả</h1>
        <p>Vui lòng quay lại ứng dụng GoFoody để xem trạng thái đơn hàng.</p>
    @elseif ($success)
        <h1>Đang xử lý thanh toán…</h1>
        <p>Vui lòng quay lại ứng dụng GoFoody, đơn hàng sẽ được cập nhật trong giây lát.</p>
    @else
        <h1>Thanh toán chưa thành công</h1>
        <p>Vui lòng quay lại ứng dụng GoFoody để thử thanh toán lại hoặc xem đơn hàng.</p>
    @endif
</main>
</body>
</html>
