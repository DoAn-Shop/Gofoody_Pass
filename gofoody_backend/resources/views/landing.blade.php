<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>GoFoody – Chợ nhỏ cạnh trường</title>
    <meta name="description" content="GoFoody giúp sinh viên mua thực phẩm, tìm món nấu và theo dõi đơn trên điện thoại.">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        @font-face { font-family: "Be Vietnam Pro"; src: url("{{ asset('fonts/BeVietnamPro-Regular.ttf') }}") format("truetype"); font-weight: 400; font-display: swap; }
        @font-face { font-family: "Be Vietnam Pro"; src: url("{{ asset('fonts/BeVietnamPro-SemiBold.ttf') }}") format("truetype"); font-weight: 600; font-display: swap; }
        @font-face { font-family: "Be Vietnam Pro"; src: url("{{ asset('fonts/BeVietnamPro-Bold.ttf') }}") format("truetype"); font-weight: 700; font-display: swap; }
        @font-face { font-family: "Be Vietnam Pro"; src: url("{{ asset('fonts/BeVietnamPro-ExtraBold.ttf') }}") format("truetype"); font-weight: 800; font-display: swap; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #FFFFFF; color: #1B2620; font: 16px/1.6 "Be Vietnam Pro", system-ui, sans-serif; }
        h1, h2, h3, p { margin: 0; }
        h2 { font-size: 34px; line-height: 44px; font-weight: 800; color: #0F3D2E; }
        img { display: block; width: 100%; height: auto; }
        a:focus-visible { outline: 3px solid #1F7A4D; outline-offset: 3px; }
        .dark a:focus-visible { outline-color: #FFC93C; }
        .dark { background: #0F3D2E; color: #CFE3D6; }
        .wrap { width: 100%; max-width: 1168px; margin: 0 auto; padding: 0 24px; }
        .row { display: flex; flex-wrap: wrap; }
        .section { padding-top: 88px; padding-bottom: 88px; }
        .brand { display: flex; align-items: center; gap: 10px; font-size: 22px; font-weight: 800; color: #FFFFFF; }
        .brand svg { flex: none; width: 34px; height: 34px; }
        .btn { display: inline-flex; align-items: center; gap: 10px; min-height: 48px; padding: 0 24px; border: 1px solid #1F7A4D; border-radius: 4px; background: #1F7A4D; color: #FFFFFF; font-weight: 700; text-decoration: none; }
        .btn:hover { background: #0F3D2E; }
        .dark .btn { border-color: #CFE3D6; background: transparent; }
        .dark .btn:hover { background: #1B5240; }
        .dark .btn-light { border-color: #FFFFFF; background: #FFFFFF; color: #0F3D2E; }
        .dark .btn-light:hover { background: #E4F0E8; }
        .btn svg { flex: none; width: 20px; height: 20px; }

        header.wrap { align-items: center; justify-content: space-between; gap: 12px; min-height: 72px; }
        header .btn { min-height: 44px; padding: 0 18px; font-weight: 600; }
        .hero { align-items: flex-end; gap: 48px; }
        .hero-text { flex: 1 1 400px; align-self: center; min-width: 0; padding: 48px 0; }
        h1 { font-size: clamp(40px, 14vw, 56px); line-height: 1.143; font-weight: 800; letter-spacing: -.5px; color: #FFFFFF; text-wrap: balance; }
        .hero-text p { margin-top: 20px; max-width: 440px; font-size: 20px; line-height: 32px; }
        .hero-text .row { gap: 12px; margin-top: 32px; }
        .phones { flex: 1 1 460px; display: flex; justify-content: center; align-items: flex-end; gap: 24px; min-width: 0; }
        .phone { flex: 1 1 0; min-width: 0; max-width: 280px; border: 6px solid #0A2A1F; border-bottom: 0; border-radius: 8px 8px 0 0; object-fit: cover; object-position: top; }

        .features { gap: 32px; margin-top: 40px; }
        .features > div { flex: 1 1 240px; padding-top: 16px; border-top: 2px solid #1F7A4D; }
        h3 { margin-bottom: 8px; font-size: 18px; line-height: 26px; font-weight: 700; color: #0F3D2E; }
        .features p { line-height: 26px; color: #3F4A44; }
        .lead { max-width: 620px; margin-top: 12px; font-size: 18px; line-height: 30px; color: #3F4A44; }

        .ai { background: #EEF5EF; }
        .ai .wrap { align-items: flex-end; gap: 0 64px; }
        .ai-image { flex: 1 1 320px; display: flex; justify-content: center; min-width: 0; padding-top: 64px; }
        .ai-image .phone { max-width: 320px; aspect-ratio: 320 / 470; }
        .ai-text { flex: 1 1 420px; align-self: center; min-width: 0; padding: 64px 0; }
        .ai-text .lead { max-width: 520px; margin-top: 16px; }

        .admin-head { align-items: flex-end; justify-content: space-between; gap: 24px; margin-bottom: 32px; }
        .admin-head > div { flex: 1 1 480px; min-width: 0; }
        .shot { border: 1px solid #DCE5DE; border-radius: 6px; }
        .caption { margin-top: 12px; font-size: 14px; line-height: 22px; color: #5E6B63; }

        footer .wrap { justify-content: space-between; gap: 24px; padding-top: 40px; padding-bottom: 40px; font-size: 15px; line-height: 26px; }
        footer .brand { font-size: 20px; }
        footer .brand svg { width: 30px; height: 30px; }
        footer strong { color: #FFFFFF; }
    </style>
</head>
<body>
<div class="dark">
    <header class="wrap row">
        <div class="brand">@include('admin._logo')GoFoody</div>
        <a class="btn" href="{{ route('admin.login') }}">Trang quản trị</a>
    </header>
    <section class="wrap row hero">
        <div class="hero-text">
            <h1>Chợ nhỏ cạnh trường</h1>
            <p>Đặt trước giờ học, nhận khi tan lớp. GoFoody giúp sinh viên mua thực phẩm, tìm món nấu và theo dõi đơn trên điện thoại.</p>
            <div class="row">
                @if ($apkUrl)
                    <a class="btn btn-light" href="{{ $apkUrl }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7 11l5 5 5-5M5 20h14"/></svg>Tải app Android</a>
                @endif
                <a class="btn" href="#ung-dung">Xem tính năng</a>
            </div>
        </div>
        <div class="phones">
            <img class="phone" style="aspect-ratio: 280 / 440" src="{{ asset('images/landing/san-pham.webp') }}" width="600" height="980" alt="Màn chi tiết sản phẩm: giá, số lượng còn và hạn sử dụng gần nhất">
            <img class="phone" style="aspect-ratio: 280 / 405" src="{{ asset('images/landing/trang-chu.webp') }}" width="600" height="872" alt="Màn chính của ứng dụng: tìm kiếm, danh mục và gợi ý">
        </div>
    </section>
</div>
<main>
    <section id="ung-dung" class="wrap section">
        <h2>Từ lúc chọn món đến lúc nhận hàng</h2>
        <div class="row features">
            <div><h3>Biết rõ hạn dùng</h3><p>Trang sản phẩm ghi số lượng còn lại và hạn sử dụng gần nhất. Kho luôn xuất lô gần hết hạn trước.</p></div>
            <div><h3>Trả tiền theo cách bạn quen</h3><p>Tiền mặt khi nhận hàng, VNPay, hoặc quét mã VietQR bằng app của mọi ngân hàng.</p></div>
            <div><h3>Nhận đúng người</h3><p>Shipper chỉ hoàn tất đơn khi nhập đúng mã OTP của khách. Bạn theo dõi từng bước giao ngay trong app.</p></div>
            <div><h3>Chia sẻ món đã nấu</h3><p>Đăng công thức lên cộng đồng. Người xem thêm được nguyên liệu vào giỏ chỉ với một lần bấm.</p></div>
        </div>
    </section>
    <section class="ai">
        <div class="wrap row">
            <div class="ai-image"><img class="phone" src="{{ asset('images/landing/bep-ai.webp') }}" width="600" height="920" loading="lazy" alt="Bếp AI gợi ý nguyên liệu nấu canh chua cho 4 người, mỗi món có nút thêm vào giỏ"></div>
            <div class="ai-text">
                <h2>Hỏi Bếp AI hôm nay nấu gì</h2>
                <p class="lead">Nói món muốn nấu và số người ăn. Bếp AI đưa công thức, tìm nguyên liệu đang có ở cửa hàng và nói rõ món nào cần mua thêm bên ngoài.</p>
                <p class="lead">Giá và số lượng luôn lấy từ kho thật, không phải do AI tự nghĩ ra.</p>
            </div>
        </div>
    </section>
    <section id="quan-tri" class="wrap section">
        <div class="row admin-head">
            <div>
                <h2>Cửa hàng quản lý mọi thứ ở một nơi</h2>
                <p class="lead">Đơn hàng, lô hàng, đối soát thanh toán, khuyến mãi và doanh thu, dành cho nhân viên và quản trị viên.</p>
            </div>
            <a class="btn" href="{{ route('admin.login') }}">Đăng nhập quản trị</a>
        </div>
        <img class="shot" src="{{ asset('images/landing/quan-tri.webp') }}" width="1440" height="890" loading="lazy" alt="Trang tổng quan của web quản trị, có biểu đồ doanh thu và biểu đồ danh mục bán chạy">
        <p class="caption">Số liệu trong ảnh là dữ liệu minh họa.</p>
    </section>
</main>
<footer class="dark">
    <div class="wrap row">
        <div class="brand">@include('admin._logo')GoFoody</div>
        <p>Sinh viên thực hiện: <strong>Nguyễn Văn Dự</strong><br>Giảng viên hướng dẫn: <strong>ThS. Lê Thanh Phong</strong></p>
        <p>Đồ án tốt nghiệp ngành Kỹ thuật phần mềm<br>Trường Đại học Thủ Dầu Một, 2026</p>
    </div>
</footer>
</body>
</html>
