{{-- Layout web quản trị: CSS dùng token màu riêng, không dùng Bootstrap/Vite. Đã đăng nhập → sidebar + vùng thông báo; trang đăng nhập dùng khung trơn. --}}
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Script chặn, đặt trước CSS: gắn data-theme trước lần vẽ đầu tiên để không nháy sai giao diện. --}}
    <script src="{{ asset('js/admin-theme.js') }}"></script>
    @auth('web')
    {{-- Cũng chặn và đặt trước CSS để trạng thái sidebar thu gọn có trước lần vẽ đầu. --}}
    <script src="{{ asset('js/admin-shell.js') }}"></script>
    @endauth
    <title>@yield('title') – GoFoody quản trị</title>
    <style>
        :root {
            /* Bảng màu thương hiệu: chỉ dùng để định nghĩa token vai trò bên dưới, không dùng trực tiếp trong rule. */
            --leaf: #1F7A4D; --herb: #0F3D2E; --mint: #EEF5EF; --paper: #FFFFFF; --tomato: #E5432F; --tomato-text: #C7351F; --tag: #FFD84D; --ink: #1B2620; --muted: #5E6B63; --line: #DCE5DE;
            /* Token theo vai trò: mọi rule chỉ dùng nhóm này. Khối [data-theme="dark"] bên dưới ghi đè cho Dark. */
            color-scheme: light;
            --bg: var(--mint);
            --surface: var(--paper);
            --surface-subtle: #F8FBF9; /* ô số liệu, empty state, hover hàng bảng */
            --surface-hover: var(--mint); /* hover/đang chọn trên bề mặt */
            --table-head-bg: #F4F8F5;
            --image-placeholder: var(--mint);
            --bubble-bg: var(--mint);
            --text: var(--ink);
            --text-muted: var(--muted);
            --text-strong: var(--herb); /* tiêu đề, số liệu, chữ nút viền */
            --link: var(--leaf);
            --accent: var(--leaf); /* nền nút chính, bong bóng của mình, viền nhấn */
            --accent-hover: #18663F;
            --on-accent: #FFFFFF;
            --chart-bar: var(--leaf);
            --border: var(--line);
            --border-subtle: #C9D6CC; /* viền nét đứt empty state */
            --border-hover: #4E6157; /* hover ô nhập: đậm hơn viền điều khiển */
            --border-control: #748A7D; /* viền ô nhập, select, nút/link viền: ≥ 3:1 trên nền trang và bề mặt */
            --border-active: var(--herb); /* hover nút/link viền */
            --focus: var(--leaf);
            --focus-link: var(--tag);
            --danger: var(--tomato); /* viền ô lỗi, khung flash lỗi */
            --danger-text: var(--tomato-text);
            --danger-border-soft: #E7B1A8;
            --danger-hover-bg: #FDF0EE;
            --success-border: var(--leaf);
            --warn-border: var(--tag);
            --success-bg: #E3F1E7; --success-fg: #17603C;
            --danger-bg: #FCE6E2; --danger-fg: #A12B19;
            --warn-bg: #FFF0D6; --warn-fg: #6B3A00;
            --star: #B26A00; --star-off: #C9D3CC; /* cùng StatusColors.star của app */
            --neutral-bg: #EDF0EE; --neutral-fg: #3F4A44;
            --badge-bg: var(--tomato-text); --on-badge: #FFFFFF;
            --sidebar-bg: var(--herb);
            --sidebar-text: #FFFFFF;
            --sidebar-hover: rgba(255, 255, 255, .08);
            --sidebar-active: rgba(255, 255, 255, .12);
            --sidebar-divider: rgba(255, 255, 255, .15);
            --sidebar-indicator: var(--tag);
        }
        /* Dark: chỉ ghi đè token vai trò; token không có ở đây giữ giá trị Light (tag vàng, badge, rgba sidebar). admin-theme.js đặt data-theme. */
        :root[data-theme="dark"] {
            color-scheme: dark;
            --bg: #0E1612;
            --surface: #121A16;
            --surface-subtle: #17211C;
            --surface-hover: #1B2620;
            --table-head-bg: #1B2620;
            --image-placeholder: #1B2620;
            --bubble-bg: #1B2620;
            --text: #E6EEE8;
            --text-muted: #A3B1A8;
            --text-strong: #A8D5B9;
            --link: #6CC79A;
            --accent: #6CC79A;
            --accent-hover: #86D4AD;
            --on-accent: var(--herb);
            --chart-bar: #6CC79A;
            --border: #3A4A40;
            --border-subtle: #4A5C51;
            --border-hover: #A3B1A8;
            --border-control: #7F9488;
            --border-active: #A8D5B9;
            --focus: #6CC79A;
            --danger: #FF6B57;
            --danger-text: #FF8A7A;
            --danger-border-soft: #7A3A31;
            --danger-hover-bg: #2A1512;
            --success-border: #6CC79A;
            --success-bg: #13301F; --success-fg: #8FD6AE;
            --danger-bg: #3B1612; --danger-fg: #FF9C8E;
            --warn-bg: #3A2A0A; --warn-fg: #FFC870;
            --star: #FFC870; --star-off: #4A5A50;
            --neutral-bg: #26302B; --neutral-fg: #C9D3CD;
            --sidebar-bg: #0A120E;
            --sidebar-text: #E6EEE8;
        }
        /* Tự host Be Vietnam Pro (OFL, public/fonts/OFL.txt), cùng bộ TTF với app Flutter; không CDN. */
        @font-face { font-family: "Be Vietnam Pro"; src: url("{{ asset('fonts/BeVietnamPro-Regular.ttf') }}") format("truetype"); font-weight: 400; font-style: normal; font-display: swap; }
        @font-face { font-family: "Be Vietnam Pro"; src: url("{{ asset('fonts/BeVietnamPro-SemiBold.ttf') }}") format("truetype"); font-weight: 600; font-style: normal; font-display: swap; }
        @font-face { font-family: "Be Vietnam Pro"; src: url("{{ asset('fonts/BeVietnamPro-Bold.ttf') }}") format("truetype"); font-weight: 700; font-style: normal; font-display: swap; }
        @font-face { font-family: "Be Vietnam Pro"; src: url("{{ asset('fonts/BeVietnamPro-ExtraBold.ttf') }}") format("truetype"); font-weight: 800; font-style: normal; font-display: swap; }
        * { box-sizing: border-box; }
        /* Ở Dark nền sidebar gần trùng nền trang, thêm đường phân cách. */
        :root[data-theme="dark"] .sidebar { box-shadow: inset -1px 0 0 var(--border); }
        body { margin: 0; font-family: "Be Vietnam Pro", system-ui, "Segoe UI", Arial, sans-serif; color: var(--text); background: var(--bg); }
        a { color: var(--link); }
        .card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 24px; }
        h1 { color: var(--text-strong); margin: 0 0 16px; font-size: 22px; line-height: 1.3; }
        .content h2 { color: var(--text-strong); font-size: 18px; margin: 0 0 12px; }
        .content h3 { color: var(--text-strong); font-size: 16px; margin: 0 0 8px; }
        label { display: block; font-weight: 600; margin: 14px 0 6px; }
        input[type=text], input[type=password], input[type=number], input[type=date], input[type=time], input[type=search], input[type=email], input[type=tel] { width: 100%; min-height: 44px; padding: 9px 12px; border: 1px solid var(--border-control); border-radius: 8px; font: inherit; background: var(--surface); color: var(--text); }
        input[aria-invalid=true] { border-color: var(--danger); }
        select { min-height: 44px; padding: 9px 12px; border: 1px solid var(--border-control); border-radius: 8px; font: inherit; background: var(--surface); color: var(--text); max-width: 100%; }
        input:hover, select:hover, textarea:hover { border-color: var(--border-hover); }
        a:focus-visible, button:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible { outline: 3px solid var(--focus); outline-offset: 2px; }
        ::placeholder { color: var(--text-muted); opacity: 1; }
        input:disabled, select:disabled, textarea:disabled { background: var(--surface-subtle); color: var(--text-muted); cursor: not-allowed; }
        /* Ô chọn theo màu thương hiệu (mặc định trình duyệt là xanh dương); nhãn .check: ô 20px + chữ cùng hàng, vùng bấm ≥ 44px. */
        input[type=checkbox], input[type=radio] { accent-color: var(--accent); }
        label.check { display: flex; align-items: center; gap: 10px; min-height: 44px; cursor: pointer; }
        label.check input { width: 20px; height: 20px; margin: 0; flex: none; }
        button { min-height: 44px; background: var(--accent); color: var(--on-accent); border: 0; border-radius: 8px; padding: 9px 18px; font: inherit; font-weight: 600; cursor: pointer; }
        /* :where giữ độ ưu tiên thấp để .chat-room… vẫn tự quyết định màu nền khi hover. */
        :where(button):hover { background: var(--accent-hover); }
        button:disabled { opacity: .55; cursor: not-allowed; }
        button.outline { background: var(--surface); color: var(--text-strong); border: 1px solid var(--border-control); }
        button.outline:hover { background: var(--surface-hover); border-color: var(--border-active); }
        /* Thao tác nguy hiểm (xóa, hủy đơn): chữ đỏ, nền trắng; vẫn giữ confirm() của từng form. */
        button.danger { color: var(--danger-text); border-color: var(--danger-border-soft); }
        button.danger:hover { background: var(--danger-hover-bg); border-color: var(--danger-text); }
        /* Link hành động chính dạng nút (+ Thêm…), link quay lại. */
        a.btn { display: inline-flex; align-items: center; min-height: 44px; padding: 9px 18px; border-radius: 8px; background: var(--accent); color: var(--on-accent); font-weight: 600; text-decoration: none; }
        a.btn:hover { background: var(--accent-hover); }
        /* Hành động phụ dạng link (Sửa…): nút viền; link điều hướng trong card (Xem lô…): đậm, gạch chân khi hover. */
        a.btn-outline { display: inline-flex; align-items: center; min-height: 44px; padding: 9px 18px; border: 1px solid var(--border-control); border-radius: 8px; background: var(--surface); color: var(--text-strong); font-weight: 600; text-decoration: none; }
        a.btn-outline:hover { background: var(--surface-hover); border-color: var(--border-active); }
        a.link { font-weight: 600; text-decoration: none; }
        a.link:hover { text-decoration: underline; }
        .back { margin: 0 0 12px; }
        .back a { display: inline-flex; align-items: center; min-height: 36px; padding: 6px 14px; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); color: var(--text-strong); font-size: 14px; font-weight: 600; text-decoration: none; }
        .back a:hover { background: var(--surface-hover); border-color: var(--border-control); }
        /* Quay lại bên trái – hành động phụ bên phải; màn hẹp xuống hàng theo thứ tự DOM. */
        .back-split { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; }
        td a.btn-outline { min-height: 38px; padding: 6px 14px; font-size: 14px; }
        td a.btn-outline:hover { text-decoration: none; }
        .error { color: var(--danger-text); font-weight: 700; font-size: 14px; margin: 12px 0 0; }
        .muted { color: var(--text-muted); }
        /* Focus bàn phím: xanh lá trên nền sáng (≥ 3:1), vàng trên sidebar tối; dùng chung cho link, nút, ô nhập. */
        .sidebar :focus-visible { outline-color: var(--focus-link); }
        .skip { position: absolute; left: -999px; top: 8px; background: var(--surface); color: var(--text-strong); padding: 8px 12px; border-radius: 8px; z-index: 10; }
        .skip:focus { left: 8px; }
        /* Khung sau đăng nhập: sidebar herb nhóm cha/con, mục đang chọn viền trái tag.
           ≥1024px: cố định, thu gọn thành cột icon 80px (data-sidebar=collapsed); ≤1023px: drawer (html.nav-open). */
        .shell { display: grid; grid-template-columns: 248px minmax(0, 1fr); min-height: 100vh; }
        .sidebar { position: sticky; top: 0; height: 100vh; overflow-y: auto; scrollbar-width: thin; scrollbar-color: var(--sidebar-divider) transparent; background: var(--sidebar-bg); color: var(--sidebar-text); display: flex; flex-direction: column; }
        .sidebar-head { display: flex; align-items: center; gap: 4px; min-height: 64px; padding: 10px 10px 10px 20px; }
        .brand { flex: 1; min-width: 0; font-weight: 800; font-size: 20px; white-space: nowrap; }
        .brand-short { display: none; }
        .icon-btn { display: inline-flex; align-items: center; justify-content: center; flex: none; width: 44px; height: 44px; padding: 0; background: transparent; color: inherit; border: 0; border-radius: 8px; }
        .icon-btn svg { width: 20px; height: 20px; }
        .sidebar .icon-btn:hover { background: var(--sidebar-hover); }
        .sidebar-close, .menu-btn, .backdrop { display: none; }
        .nav, .nav-sub { list-style: none; margin: 0; padding: 0; }
        .nav { padding: 0 0 16px; }
        .nav a, .nav summary { display: flex; align-items: center; gap: 12px; min-height: 44px; padding: 10px 16px; color: var(--sidebar-text); text-decoration: none; border-left: 4px solid transparent; cursor: pointer; }
        .nav summary { list-style: none; font-weight: 600; }
        .nav summary::-webkit-details-marker { display: none; }
        .nav a:hover, .nav summary:hover { background: var(--sidebar-hover); }
        .nav-icon { width: 20px; height: 20px; flex: none; }
        .nav-label { flex: 1; min-width: 0; }
        .nav-chevron { width: 16px; height: 16px; flex: none; transition: transform 150ms ease-out; }
        .nav details[open] > summary .nav-chevron { transform: rotate(180deg); }
        .nav-sub a { padding-left: 48px; font-size: 15px; }
        .nav-sub-title { display: none; }
        /* Nhóm đang đóng mà chứa trang hiện tại: chỉ báo nằm ở dòng nhóm để vẫn biết mình đang ở đâu. */
        .nav a[aria-current=page], .nav details:not([open]) > summary.has-current { border-left-color: var(--sidebar-indicator); background: var(--sidebar-active); font-weight: 700; }
        .main-col { display: flex; flex-direction: column; min-width: 0; }
        .topbar { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 8px; min-height: 56px; padding: 6px 28px; background: var(--surface); border-bottom: 1px solid var(--border); }
        .menu-btn { color: var(--text-strong); }
        .menu-btn:hover { background: var(--surface-hover); }
        .crumbs { min-width: 0; }
        .crumbs ol { display: flex; flex-wrap: wrap; align-items: center; gap: 2px 8px; list-style: none; margin: 0; padding: 0; font-size: 14px; color: var(--text-muted); }
        .crumbs li { overflow-wrap: anywhere; }
        .crumbs li + li::before { content: "›"; margin-right: 8px; }
        .crumbs a { font-weight: 600; text-decoration: none; }
        .crumbs a:hover { text-decoration: underline; }
        .crumbs [aria-current] { color: var(--text-strong); font-weight: 600; }
        .content { flex: 1; padding: 28px; min-width: 0; }
        @media (min-width: 1024px) {
            [data-sidebar=collapsed] .shell { grid-template-columns: 80px minmax(0, 1fr); }
            /* overflow visible để tooltip/flyout tràn sang phải; 7 mục icon vừa chiều cao màn hình thường. */
            [data-sidebar=collapsed] .sidebar { overflow: visible; z-index: 20; }
            [data-sidebar=collapsed] .sidebar-head { flex-direction: column; padding: 10px 0; }
            [data-sidebar=collapsed] .brand { flex: none; }
            [data-sidebar=collapsed] .brand-full { display: none; }
            [data-sidebar=collapsed] .brand-short { display: inline; }
            [data-sidebar=collapsed] .nav-chevron { display: none; }
            [data-sidebar=collapsed] .nav-group, [data-sidebar=collapsed] .nav > li > a, [data-sidebar=collapsed] .nav summary { position: relative; }
            [data-sidebar=collapsed] .nav > li > a, [data-sidebar=collapsed] .nav summary { justify-content: center; padding: 10px 0; gap: 0; }
            /* Nhãn mục cấp 1 ẩn trực quan nhưng vẫn là tên truy cập; hiện thành tooltip khi hover/focus. */
            [data-sidebar=collapsed] .nav > li > a > .nav-label, [data-sidebar=collapsed] .nav summary > .nav-label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
            [data-sidebar=collapsed] .nav > li > a:is(:hover, :focus-visible) > .nav-label, [data-sidebar=collapsed] .nav details:not([open]) > summary:is(:hover, :focus-visible) > .nav-label { left: calc(100% + 8px); top: 50%; transform: translateY(-50%); width: auto; height: auto; overflow: visible; clip-path: none; z-index: 30; padding: 6px 10px; border: 1px solid var(--sidebar-divider); border-radius: 8px; background: var(--sidebar-bg); font-size: 14px; font-weight: 600; pointer-events: none; }
            [data-sidebar=collapsed] .nav-sub { position: absolute; left: 100%; top: 0; z-index: 30; min-width: 220px; padding: 6px 0; border: 1px solid var(--sidebar-divider); border-radius: 8px; background: var(--sidebar-bg); }
            [data-sidebar=collapsed] .nav-sub-title { display: block; padding: 8px 16px 4px 20px; font-size: 13px; font-weight: 700; opacity: .8; }
            [data-sidebar=collapsed] .nav-sub a { padding-left: 16px; }
            [data-sidebar=collapsed] .collapse-btn svg { transform: scaleX(-1); }
        }
        @media (max-width: 1023px) {
            .shell { grid-template-columns: minmax(0, 1fr); }
            html:not(.has-shell) .sidebar { position: static; height: auto; } /* không JS: sidebar tĩnh phía trên nội dung */
            .has-shell .sidebar { position: fixed; top: 0; bottom: 0; left: 0; z-index: 40; width: min(300px, 86vw); height: auto; transform: translateX(-100%); visibility: hidden; transition: transform 250ms ease-out, visibility 0s 250ms; }
            .nav-open .sidebar { transform: none; visibility: visible; transition: transform 250ms ease-out; }
            .nav-open .backdrop { display: block; position: fixed; inset: 0; z-index: 30; background: var(--sidebar-bg); opacity: .55; }
            html.nav-open { overflow: hidden; }
            .has-shell .menu-btn, .sidebar-close { display: inline-flex; }
            .collapse-btn { display: none; }
            .topbar { padding: 6px 16px 6px 8px; }
            .content { padding: 20px; }
        }
        .flash { border-radius: 8px; padding: 12px 16px; margin: 0 0 20px; border: 1px solid; overflow-wrap: anywhere; }
        .flash p { margin: 0; }
        .flash ul { margin: 8px 0 0; padding-left: 20px; }
        .flash-ok { background: var(--surface); border-color: var(--success-border); color: var(--text-strong); }
        .flash-error { background: var(--surface); border-color: var(--danger); color: var(--danger-text); font-weight: 600; }
        /* Danh sách đơn (8.2): chỉ vùng bảng cuộn ngang ở màn hẹp, trang không tràn. */
        .filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px 16px; margin: 0 0 20px; }
        .filter label { margin-top: 0; }
        .filter > div { min-width: 0; max-width: 100%; } /* Option dài (tên sản phẩm) không kéo select tràn ngang trên mobile */
        .filter a { display: inline-flex; align-items: center; min-height: 44px; padding: 9px 16px; border: 1px solid var(--border-control); border-radius: 8px; color: var(--text-strong); font-weight: 600; text-decoration: none; background: var(--surface); }
        .filter a:hover { background: var(--surface-hover); border-color: var(--border-active); }
        .table-wrap { overflow-x: auto; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px 14px; text-align: left; border-bottom: 1px solid var(--border); white-space: nowrap; vertical-align: middle; }
        th { background: var(--table-head-bg); color: var(--text-strong); font-weight: 700; font-size: 14px; }
        tbody tr:last-child td { border-bottom: 0; }
        tbody tr:hover { background: var(--surface-subtle); }
        /* Link trong bảng: đậm, không gạch chân, hover/focus mới gạch chân; không thành nút. */
        td a { font-weight: 600; text-decoration: none; }
        td a:hover, td a:focus-visible { text-decoration: underline; }
        td button { min-height: 38px; padding: 6px 14px; font-size: 14px; }
        td .actions { align-items: center; }
        .num { text-align: right; }
        .empty { padding: 24px 0 4px; color: var(--text-muted); }
        .empty p { margin: 0 0 8px; }
        .pager { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px 16px; margin: 20px 0 0; }
        .pager a, .pager span { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 14px; border-radius: 8px; }
        .pager a { border: 1px solid var(--link); text-decoration: none; font-weight: 600; }
        .pager a:hover { background: var(--surface-hover); }
        /* Hộp xác nhận <dialog> (Lưu trữ lô): nền mờ đủ đậm để tách khỏi trang (mặc định trình duyệt gần như trong suốt), co theo màn hẹp. */
        dialog { width: min(520px, calc(100vw - 32px)); max-width: none; padding: 20px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); color: var(--text); }
        dialog::backdrop { background: color-mix(in srgb, var(--sidebar-bg) 55%, transparent); } /* cùng lớp phủ với .backdrop menu mobile */
        dialog h3:first-of-type { margin-top: 0; }
        dialog .actions { justify-content: flex-end; }
        .pager span[aria-disabled] { color: var(--text-muted); border: 1px solid var(--border); }
        .pager span[aria-current] { font-weight: 700; color: var(--text-strong); }
        /* Lô hàng: đỏ hết hạn, cam sắp hết hạn, xám khóa/bán hết; luôn kèm chữ, không chỉ dựa vào màu. */
        .pill { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 13px; font-weight: 600; line-height: 1.6; background: var(--success-bg); color: var(--success-fg); white-space: nowrap; }
        .pill-danger { background: var(--danger-bg); color: var(--danger-fg); }
        .pill-warn { background: var(--warn-bg); color: var(--warn-fg); }
        .pill-muted { background: var(--neutral-bg); color: var(--neutral-fg); }
        /* Lịch sử trạng thái (đơn, yêu cầu hỗ trợ): pill cũ › pill mới. */
        .status-change svg { vertical-align: middle; margin: 0 4px; color: var(--text-muted); }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0 16px; }
        .form-grid select { width: 100%; }
        /* Gợi ý dưới ô nhập: sát ô, chữ nhỏ hơn nhãn. */
        .form-grid .muted { margin: 6px 0 0; font-size: 14px; }
        /* Trang thêm/sửa: giới hạn chiều rộng để form không trải quá rộng trên màn lớn. */
        .form-card { max-width: 960px; }
        /* Nhóm trường của form dài (Cấu hình): bỏ khung mặc định của fieldset, ngăn nhóm bằng đường kẻ.
           legend float để không đè lên đường kẻ; phần tử ngay sau legend clear. */
        .form-section { border: 0; margin: 0; padding: 20px 0 4px; min-width: 0; }
        .form-section + .form-section { border-top: 1px solid var(--border); margin-top: 20px; }
        .form-section > legend { float: left; width: 100%; padding: 0; }
        .form-section > legend h2 { margin: 0; }
        .form-section > legend + * { clear: both; }
        .form-section-note { margin: 4px 0 0; font-size: 14px; }
        /* Số liệu ngắn trong trang chi tiết (tồn kho sản phẩm). */
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin: 0 0 16px; }
        .stats div { border: 1px solid var(--border); border-radius: 8px; padding: 12px 14px; background: var(--surface-subtle); }
        .stats dt { color: var(--text-muted); font-size: 14px; }
        .stats dd { margin: 4px 0 0; font-size: 20px; font-weight: 700; color: var(--text-strong); }
        /* Empty state trong section của trang chi tiết/sửa: khung nhạt, gọn. */
        section.card > p.empty { padding: 16px; margin: 12px 0 0; border: 1px dashed var(--border-subtle); border-radius: 8px; background: var(--surface-subtle); text-align: center; }
        .actions { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 12px; margin: 16px 0 0; }
        /* Sản phẩm. */
        input[type=datetime-local], input[type=file], textarea { width: 100%; min-height: 44px; padding: 9px 12px; border: 1px solid var(--border-control); border-radius: 8px; font: inherit; background: var(--surface); color: var(--text); }
        textarea { min-height: 96px; resize: vertical; }
        textarea[aria-invalid=true], select[aria-invalid=true] { border-color: var(--danger); }
        .field-wide { grid-column: 1 / -1; }
        /* Sao đánh giá: 5 sao xám, lớp vàng phủ theo nửa sao (rộng = bước × 10%). */
        .stars { position: relative; display: inline-block; font-size: 16px; line-height: 1; letter-spacing: 0; color: var(--star-off); white-space: nowrap; }
        .stars-on { position: absolute; inset: 0 auto 0 0; overflow: hidden; color: var(--star); }
        .rating-cell { white-space: nowrap; }
        .rating-cell small { display: block; margin-top: 2px; font-size: 13px; color: var(--text-muted); }
        .thumb { width: 48px; height: 48px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border); background: var(--image-placeholder); display: block; }
        .image-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 16px; list-style: none; margin: 16px 0 0; padding: 0; }
        .image-grid li { border: 1px solid var(--border); border-radius: 8px; padding: 12px; }
        .image-grid img { width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 8px; display: block; margin-bottom: 8px; background: var(--image-placeholder); }
        .image-grid button { width: 100%; margin-top: 8px; }
        /* Header góc phải: nút giao diện + menu tài khoản dạng <details>, panel thả xuống neo phải. */
        .topbar-actions { display: flex; align-items: center; gap: 4px; margin-left: auto; flex: none; }
        .pop { position: relative; }
        .pop > summary { list-style: none; cursor: pointer; }
        .pop > summary::-webkit-details-marker { display: none; }
        .pop-btn { color: var(--text-strong); border-radius: 8px; }
        .pop-btn:hover, .pop[open] > .pop-btn { background: var(--surface-hover); }
        summary:focus-visible { outline: 3px solid var(--focus); outline-offset: 2px; }
        /* Nút giao diện 1 chạm: icon là chế độ đang dùng; admin-theme.js cập nhật aria-pressed/aria-label. */
        .theme-toggle { color: var(--text-strong); }
        .theme-toggle:hover { background: var(--surface-hover); }
        .when-light, .when-dark { display: inline-flex; }
        [data-theme=dark] .when-light, :root:not([data-theme=dark]) .when-dark { display: none; }
        .theme-anim .theme-toggle svg { animation: theme-icon-in 200ms ease-out; }
        @keyframes theme-icon-in { from { opacity: 0; transform: rotate(-45deg) scale(.8); } }
        html:not([data-theme]) .theme-toggle { display: none; } /* không JS: không đổi được giao diện → ẩn nút */
        /* Chỉ bật trong ~250ms khi bấm đổi giao diện để màu chuyển mượt. */
        .theme-anim, .theme-anim *, .theme-anim *::before, .theme-anim *::after { transition: background-color 200ms ease-out, border-color 200ms ease-out, color 200ms ease-out !important; }
        .account-btn { display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 4px 8px 4px 4px; }
        .avatar { display: inline-flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: 50%; background: var(--accent); color: var(--on-accent); font-size: 14px; font-weight: 700; flex: none; }
        .account-meta { display: flex; flex-direction: column; min-width: 0; max-width: 180px; line-height: 1.25; }
        .account-name { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .account-role { font-size: 13px; color: var(--text-muted); }
        .pop-chevron { width: 16px; height: 16px; }
        .pop-panel { position: absolute; right: 0; top: calc(100% + 6px); z-index: 25; min-width: 240px; max-width: calc(100vw - 32px); padding: 14px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; }
        .pop-who { margin: 0 0 12px; overflow-wrap: anywhere; }
        .pop-panel form button { width: 100%; }
        .avatar img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
        .pop-link { display: flex; align-items: center; min-height: 44px; margin: 0 0 8px; padding: 0 12px; border-radius: 8px; color: var(--text); text-decoration: none; }
        .pop-link:hover, .pop-link:focus-visible, .pop-link[aria-current] { background: var(--surface-hover); }
        /* Chi tiết nhật ký Minigame: danh sách khóa/giá trị đã lọc, mở khi bấm "Xem chi tiết". */
        .log-details { margin-top: 6px; }
        .log-details summary { cursor: pointer; font-weight: 600; color: var(--link); }
        .log-details dl { display: grid; grid-template-columns: max-content 1fr; gap: 4px 12px; margin: 8px 0 0; font-size: 14px; }
        .log-details dt { color: var(--text-muted); }
        .log-details dd { margin: 0; overflow-wrap: anywhere; }
        @media (max-width: 600px) {
            .content { padding: 16px; }
            .account-meta, .pop-chevron { display: none; } /* màn hẹp: chỉ còn avatar; tên + vai trò vẫn có trong panel và aria-label */
        }
        @media (prefers-reduced-motion: reduce) {
            .sidebar, .nav-chevron, .theme-anim, .theme-anim * { transition: none !important; }
            .theme-anim .theme-toggle svg { animation: none; }
        }
    </style>
    @auth('web')
    {{-- no-store không chặn được bfcache: che trang trước khi vào bộ đệm, Back thì tải lại để máy chủ xác minh phiên rồi mới hiện dữ liệu. --}}
    <script>
        addEventListener('pagehide', (event) => { if (event.persisted) document.documentElement.style.visibility = 'hidden'; });
        addEventListener('pageshow', (event) => { if (event.persisted) location.reload(); });
    </script>
    @endauth
    @stack('head')
</head>
<body>
@auth('web')
@php
    // Dựng menu từ config/admin_nav.php: lọc mục chỉ Admin (Gate admin, như @can cũ), đánh dấu mục hiện tại, tìm breadcrumb.
    $isAdmin = auth()->user()->can('admin');
    $nav = [];
    $crumb = null; // [nhãn nhóm|null, mục]
    foreach (config('admin_nav') as $entry) {
        $children = isset($entry['items']) ? $entry['items'] : [$entry];
        $children = array_values(array_filter($children, fn ($i) => empty($i['admin']) || $isAdmin));
        if (! $children) continue;
        foreach ($children as &$item) {
            $item['current'] = request()->routeIs($item['active']);
            if ($item['current']) $crumb = [isset($entry['items']) ? $entry['label'] : null, $item];
        }
        unset($item);
        if (isset($entry['items'])) {
            $entry['items'] = $children;
            $entry['open'] = collect($children)->contains('current', true);
            $nav[] = $entry;
        } else {
            $nav[] = $children[0];
        }
    }
    $pageTitle = trim(html_entity_decode($__env->yieldContent('title'), ENT_QUOTES));
    $me = auth()->user();
    $nameParts = preg_split('/\s+/u', trim($me->name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
    $initials = mb_strtoupper(mb_substr($nameParts[0], 0, 1).(count($nameParts) > 1 ? mb_substr(end($nameParts), 0, 1) : ''));
@endphp
<a class="skip" href="#noi-dung">Bỏ qua điều hướng</a>
<div class="shell">
    <aside class="sidebar" id="admin-sidebar">
        <div class="sidebar-head">
            <div class="brand"><span class="brand-full">GoFoody</span><span class="brand-short" aria-hidden="true">G</span></div>
            <button type="button" class="icon-btn collapse-btn" data-shell="collapse" aria-pressed="false" aria-label="Thu gọn menu">@include('admin._icon', ['name' => 'panel', 'class' => ''])</button>
            <button type="button" class="icon-btn sidebar-close" data-shell="close" aria-label="Đóng menu">@include('admin._icon', ['name' => 'close', 'class' => ''])</button>
        </div>
        @include('admin._nav')
    </aside>
    <div class="backdrop" data-shell="backdrop"></div>
    <div class="main-col" data-shell="main">
    <header class="topbar">
        <button type="button" class="icon-btn menu-btn" data-shell="open" aria-controls="admin-sidebar" aria-expanded="false" aria-label="Mở menu">@include('admin._icon', ['name' => 'menu', 'class' => ''])</button>
        {{-- Breadcrumb: nhóm › mục (link khi đang ở trang con) › tiêu đề trang. Không khớp mục menu nào thì chỉ hiện tiêu đề. --}}
        <nav class="crumbs" aria-label="Vị trí trang" data-testid="breadcrumb">
            <ol>
                @if ($crumb)
                    @if ($crumb[0])<li>{{ $crumb[0] }}</li>@endif
                    @if (request()->routeIs($crumb[1]['route']))
                        <li><span aria-current="page">{{ $crumb[1]['label'] }}</span></li>
                    @else
                        <li><a href="{{ route($crumb[1]['route']) }}">{{ $crumb[1]['label'] }}</a></li>
                        @if ($pageTitle !== '' && $pageTitle !== $crumb[1]['label'])<li><span aria-current="page">{{ $pageTitle }}</span></li>@endif
                    @endif
                @elseif ($pageTitle !== '')
                    <li><span aria-current="page">{{ $pageTitle }}</span></li>
                @endif
            </ol>
        </nav>
        {{-- Giao diện + tài khoản ở góc phải header (bỏ khối cuối sidebar). <details> mở/đóng không cần JS; admin-shell.js đóng khi bấm ra ngoài/Esc. --}}
        <div class="topbar-actions">
            <button type="button" class="icon-btn theme-toggle" data-theme-toggle data-testid="theme-toggle" aria-pressed="false" aria-label="Chuyển sang giao diện tối" title="Chuyển sang giao diện tối">
                <span class="when-light">@include('admin._icon', ['name' => 'sun', 'class' => ''])</span><span class="when-dark">@include('admin._icon', ['name' => 'moon', 'class' => ''])</span>
            </button>
            <details class="pop account-pop" data-pop data-testid="account-menu">
                <summary class="pop-btn account-btn" aria-label="Tài khoản: {{ $me->name }}, {{ $me->role->label() }}">
                    <span class="avatar" aria-hidden="true">@if ($me->avatar_url)<img src="{{ $me->avatar_url }}" alt="" data-testid="header-avatar-img">@else{{ $initials }}@endif</span>
                    <span class="account-meta" aria-hidden="true"><span class="account-name">{{ $me->name }}</span><span class="account-role">{{ $me->role->label() }}</span></span>
                    @include('admin._icon', ['name' => 'chevron', 'class' => 'pop-chevron'])
                </summary>
                <div class="pop-panel">
                    <p class="pop-who"><strong>{{ $me->name }}</strong><br><span class="muted">{{ $me->role->label() }}</span></p>
                    <a class="pop-link" href="{{ route('admin.profile.show') }}" data-testid="profile-link" @if (request()->routeIs('admin.profile.*')) aria-current="page" @endif>Thông tin cá nhân</a>
                    <form method="POST" action="{{ route('admin.logout') }}" data-testid="logout-form">
                        @csrf
                        <button type="submit">Đăng xuất</button>
                    </form>
                </div>
            </details>
        </div>
    </header>
    <main id="noi-dung" class="content" tabindex="-1">
        @if (session('status'))
            <div class="flash flash-ok" role="status" data-testid="flash-status"><p>{{ session('status') }}</p></div>
        @endif
        @error('order')
            {{-- Lỗi nghiệp vụ từ Admin\OrderController; BATCH_EXPIRED kèm danh sách lô hết hạn (error_details.items). --}}
            <div class="flash flash-error" role="alert" data-testid="flash-error">
                <p>{{ $message }}</p>
                @if (is_array(session('error_details.items')))
                    <ul>
                        @foreach (session('error_details.items') as $item)
                            <li>{{ $item['name'] ?? '' }} – lô {{ $item['batch_code'] ?? '' }}, HSD {{ $item['exp_date'] ?? '' }}, SL {{ $item['quantity'] ?? '' }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @enderror
        @error('batch')
            <div class="flash flash-error" role="alert" data-testid="flash-error"><p>{{ $message }}</p></div>
        @enderror
        @error('product')
            <div class="flash flash-error" role="alert" data-testid="flash-error"><p>{{ $message }}</p></div>
        @enderror
        @error('category')
            <div class="flash flash-error" role="alert" data-testid="flash-error"><p>{{ $message }}</p></div>
        @enderror
        @error('coupon')
            <div class="flash flash-error" role="alert" data-testid="flash-error"><p>{{ $message }}</p></div>
        @enderror
        @error('review')
            <div class="flash flash-error" role="alert" data-testid="flash-error"><p>{{ $message }}</p></div>
        @enderror
        @error('user')
            <div class="flash flash-error" role="alert" data-testid="flash-error"><p>{{ $message }}</p></div>
        @enderror
        @error('settings')
            <div class="flash flash-error" role="alert" data-testid="flash-error"><p>{{ $message }}</p></div>
        @enderror
        @yield('content')
    </main>
    </div>
</div>
@else
@yield('content')
@endauth
</body>
</html>
