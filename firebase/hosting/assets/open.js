// Trang dự phòng /o/<token>. Chỉ dựng nút mở app từ token hợp lệ; không gọi mạng, không hiện token.
(function (root) {
  'use strict';
  var TOKEN = /^[0-9a-f]{32}$/;
  var PACKAGE = 'vn.edu.tdmu.gofoody';

  // Thuần (không DOM) để test: trả null nếu đường dẫn/token sai dạng.
  // Android: intent:// mở bộ lọc gofoody://app/qr/<token> sẵn có; không mở được thì Chrome quay về trang này với ?app=0.
  function gofoodyOpenLink(pathname, userAgent, origin) {
    var m = /^\/o\/([^/?#]+)\/?$/.exec(String(pathname || ''));
    if (!m || !TOKEN.test(m[1])) return null;
    var token = m[1];
    if (!/Android/i.test(String(userAgent || ''))) return { android: false, href: null };
    var fallback = String(origin || '') + '/o/' + token + '?app=0';
    return {
      android: true,
      href: 'intent://app/qr/' + token + '#Intent;scheme=gofoody;package=' + PACKAGE +
        ';S.browser_fallback_url=' + encodeURIComponent(fallback) + ';end',
    };
  }
  root.gofoodyOpenLink = gofoodyOpenLink;

  var doc = root.document;
  if (!doc || !doc.getElementById('msg')) return;
  var loc = root.location;
  var link = gofoodyOpenLink(loc.pathname, root.navigator && root.navigator.userAgent, loc.origin);
  var msg = doc.getElementById('msg');
  if (!link) {
    msg.textContent = 'Mã QR không hợp lệ. Hãy quét lại mã trên phiếu đơn hoặc trong ứng dụng GoFoody.';
    return;
  }
  if (!link.android) {
    msg.textContent = 'Mã QR này mở trong ứng dụng GoFoody trên điện thoại Android. Hãy quét bằng camera của điện thoại đã cài GoFoody.';
    return;
  }
  var btn = doc.getElementById('open');
  btn.href = link.href;
  btn.hidden = false;
  doc.getElementById('note').hidden = false;
  msg.textContent = /(?:^|[?&])app=0(?:&|$)/.test(loc.search || '')
    ? 'Chưa mở được ứng dụng GoFoody trên máy này.'
    : 'Nhấn nút bên dưới để mở đơn trong ứng dụng GoFoody (cần đăng nhập đúng tài khoản).';
})(typeof window !== 'undefined' ? window : globalThis);
