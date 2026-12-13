// Giao diện Admin Sáng/Tối (nút bật/tắt 1 chạm). Script thường, chặn trong <head> trước CSS:
// đặt <html data-theme="light|dark"> trước lần vẽ đầu tiên nên không nháy. Mặc định Sáng.
// Chỉ lưu giá trị chế độ trong localStorage của trình duyệt; không đụng phiên, cookie hay CSDL.
// Giá trị cũ "system" vẫn được đọc (theo hệ điều hành) cho tới lần bấm đầu tiên.
(function () {
    'use strict';
    var KEY = 'gofoody.admin.theme';
    var MODES = ['light', 'dark', 'system'];
    var root = document.documentElement;
    var media = typeof window.matchMedia === 'function' ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function normalize(value) { return MODES.indexOf(value) >= 0 ? value : 'light'; }
    function resolveTheme(mode, prefersDark) {
        mode = normalize(mode);
        return mode === 'system' ? (prefersDark ? 'dark' : 'light') : mode;
    }
    function read() {
        try { return normalize(window.localStorage.getItem(KEY)); } catch (e) { return 'light'; }
    }
    function write(value) {
        try { window.localStorage.setItem(KEY, value); return window.localStorage.getItem(KEY) === value; } catch (e) { return false; }
    }

    var mode = read();
    function current() { return resolveTheme(mode, !!(media && media.matches)); }
    function sync() {
        var dark = current() === 'dark';
        Array.prototype.forEach.call(document.querySelectorAll('[data-theme-toggle]'), function (btn) {
            btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
            btn.setAttribute('aria-label', dark ? 'Chuyển sang giao diện sáng' : 'Chuyển sang giao diện tối');
            btn.title = btn.getAttribute('aria-label');
        });
    }
    function apply() { root.setAttribute('data-theme', current()); sync(); }
    apply();

    if (media) {
        var onSystemChange = function () { if (mode === 'system') apply(); };
        if (typeof media.addEventListener === 'function') media.addEventListener('change', onSystemChange);
        else if (typeof media.addListener === 'function') media.addListener(onSystemChange);
    }

    // Đổi màu mượt trong ~200ms rồi gỡ class, để transition không ảnh hưởng hover/tải trang.
    var animTimer;
    function choose(next) {
        next = normalize(next);
        var saved = write(next); // không lưu được (bộ nhớ bị chặn) vẫn đổi cho trang hiện tại
        mode = next;
        root.classList.add('theme-anim');
        clearTimeout(animTimer);
        animTimer = setTimeout(function () { root.classList.remove('theme-anim'); }, 250);
        apply();
        return saved;
    }
    function toggle() { return choose(current() === 'dark' ? 'light' : 'dark'); }

    document.addEventListener('DOMContentLoaded', sync);
    document.addEventListener('click', function (event) {
        var btn = event.target && event.target.closest ? event.target.closest('[data-theme-toggle]') : null;
        if (btn) toggle();
    });

    window.GoFoodyAdminTheme = { resolveTheme: resolveTheme, choose: choose, toggle: toggle, mode: function () { return mode; } };
})();
