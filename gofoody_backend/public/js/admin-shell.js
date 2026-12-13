// Khung web quản trị: sidebar thu gọn thành cột icon (≥1024px, nhớ trong localStorage),
// drawer (≤1023px: đóng khi bấm link, bấm ra ngoài, Escape), nhóm con hiện dạng flyout khi thu gọn.
// Nạp chặn trong <head> để gắn data-sidebar trước lần vẽ đầu (không nháy). Không JS: CSS hiện sidebar dạng tĩnh.
(function () {
    'use strict';
    var KEY = 'gofoody.admin.sidebar';
    var root = document.documentElement;
    root.classList.add('has-shell');
    try { if (localStorage.getItem(KEY) === 'collapsed') root.setAttribute('data-sidebar', 'collapsed'); } catch (e) { /* bị chặn storage: mặc định mở rộng */ }

    // Form dùng chung. data-once: khóa nút gửi sau lần submit đầu (sự kiện submit chỉ chạy khi form
    // đã qua kiểm HTML; confirm() bị hủy thì defaultPrevented), data-busy-label đổi nhãn nút; server vẫn chặn gửi trùng.
    // Nút bị khóa không được gửi name/value: đừng dùng data-once cho form cần biết nút nào được bấm.
    // data-reset-on-show: Back/Forward làm trình duyệt khôi phục ô lọc lệch với danh sách → đưa form về giá trị server render.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.hasAttribute('data-once') || e.defaultPrevented) return;
        var button = form.querySelector('button[type=submit]');
        if (!button) return;
        button.disabled = true;
        if (form.dataset.busyLabel) button.textContent = form.dataset.busyLabel;
    });
    window.addEventListener('pageshow', function () {
        Array.prototype.forEach.call(document.querySelectorAll('form[data-reset-on-show]'), function (f) { f.reset(); });
    });

    var wide = window.matchMedia('(min-width: 1024px)');
    var collapsed = function () { return root.getAttribute('data-sidebar') === 'collapsed'; };
    var rail = function () { return wide.matches && collapsed(); };

    document.addEventListener('DOMContentLoaded', function () {
        var sidebar = document.getElementById('admin-sidebar');
        if (!sidebar) return;
        var groups = Array.prototype.slice.call(sidebar.querySelectorAll('details[data-nav-group]'));
        var collapseBtn = sidebar.querySelector('[data-shell="collapse"]');
        var closeBtn = sidebar.querySelector('[data-shell="close"]');
        var openBtn = document.querySelector('[data-shell="open"]');
        var backdrop = document.querySelector('[data-shell="backdrop"]');
        var main = document.querySelector('[data-shell="main"]');

        var closeGroups = function (except) { groups.forEach(function (g) { if (g !== except) g.open = false; }); };
        // Cột icon: mọi nhóm đóng (flyout chỉ mở khi người dùng chọn); mở rộng: chỉ nhóm chứa trang hiện tại mở.
        var syncGroups = function () {
            collapseBtn.setAttribute('aria-pressed', String(collapsed()));
            groups.forEach(function (g) { g.open = !rail() && g.hasAttribute('data-has-current'); });
        };

        collapseBtn.addEventListener('click', function () {
            var next = !collapsed();
            if (next) root.setAttribute('data-sidebar', 'collapsed'); else root.removeAttribute('data-sidebar');
            try { localStorage.setItem(KEY, next ? 'collapsed' : 'expanded'); } catch (e) { /* chỉ mất phần ghi nhớ */ }
            syncGroups();
        });

        groups.forEach(function (g) {
            g.addEventListener('toggle', function () { if (g.open && rail()) closeGroups(g); });
            // Tab ra khỏi flyout thì đóng, tránh flyout che mục kế tiếp.
            g.addEventListener('focusout', function (e) { if (rail() && !g.contains(e.relatedTarget)) g.open = false; });
        });
        document.addEventListener('click', function (e) { if (rail() && !sidebar.contains(e.target)) closeGroups(); });

        var drawerOpen = function () { return root.classList.contains('nav-open'); };
        var openDrawer = function () {
            root.classList.add('nav-open');
            openBtn.setAttribute('aria-expanded', 'true');
            if (main) main.inert = true;
            closeBtn.focus();
        };
        var closeDrawer = function (restoreFocus) {
            root.classList.remove('nav-open');
            openBtn.setAttribute('aria-expanded', 'false');
            if (main) main.inert = false;
            if (restoreFocus) openBtn.focus();
        };
        openBtn.addEventListener('click', openDrawer);
        closeBtn.addEventListener('click', function () { closeDrawer(true); });
        backdrop.addEventListener('click', function () { closeDrawer(true); });
        sidebar.addEventListener('click', function (e) { if (drawerOpen() && e.target.closest('a')) closeDrawer(false); });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            if (drawerOpen()) { closeDrawer(true); return; }
            if (!rail()) return;
            groups.forEach(function (g) {
                if (!g.open) return;
                g.open = false;
                g.querySelector('summary').focus();
            });
        });

        // Header: menu Giao diện/Tài khoản là <details>; mở cái này đóng cái kia, bấm ra ngoài hoặc Esc thì đóng.
        var pops = Array.prototype.slice.call(document.querySelectorAll('details[data-pop]'));
        pops.forEach(function (p) {
            p.addEventListener('toggle', function () { if (p.open) pops.forEach(function (o) { if (o !== p) o.open = false; }); });
        });
        document.addEventListener('click', function (e) { pops.forEach(function (p) { if (p.open && !p.contains(e.target)) p.open = false; }); });
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            pops.forEach(function (p) { if (p.open) { p.open = false; p.querySelector('summary').focus(); } });
        });

        wide.addEventListener('change', function () {
            if (wide.matches && drawerOpen()) closeDrawer(false);
            syncGroups();
        });
        syncGroups();
    });
})();
