import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/app_user.dart';

abstract final class AuthRoutes {
  static const splash = '/splash';
  static const login = '/login';
  static const register = '/register';
  static const forgotPassword = '/forgot-password';
  static const resetPassword = '/reset-password';
  static const shipper = '/shipper';
  static const home = '/home';
  static const me = '/me';

  /// Deep link QR đơn cũ `gofoody://app/qr/<token>`; cả khách và shipper mở được.
  static const qr = '/qr';

  /// App Link QR đơn `https://<host>/o/<token>`; xử lý y như [qr].
  static const qrLink = '/o';

  /// Ba trang giới thiệu lần đầu; chỉ khách chưa xem mới vào được.
  static const onboarding = '/onboarding';

  /// Tài khoản đã lưu trên máy (khách, khách hàng và shipper đều mở được; không phải route riêng của ai).
  static const accounts = '/accounts';

  /// Thêm tài khoản / đăng nhập lại (`?user=<id>`): màn đăng nhập ở chế độ thêm, không phải [guestOnly].
  static const accountsAdd = '/accounts/add';

  /// Màn chỉ dành cho khách (đã đăng nhập thì rời đi).
  static const guestOnly = [login, register, forgotPassword, resetPassword, onboarding];

  /// Cần đăng nhập. '/ai': chatbot chỉ cho customer.
  static const protected = ['/cart', '/me', '/ai', shipper, qr, qrLink];
}

/// Chỉ path + query: deep link mang scheme/host (`gofoody://app/...`) mà safeFrom không nhận.
String _local(Uri u) => Uri(path: u.path, query: u.hasQuery ? u.query : null).toString();

bool _under(String path, String prefix) =>
    path == prefix || path.startsWith('$prefix/');

bool _isQr(String path) => _under(path, AuthRoutes.qr) || _under(path, AuthRoutes.qrLink);

/// `from` chỉ nhận đường dẫn nội bộ, không phải màn auth/splash (tránh lặp vòng).
String? safeFrom(String? from) {
  if (from == null || !from.startsWith('/') || from.startsWith('//')) {
    return null;
  }
  final path = Uri.tryParse(from)?.path ?? '';
  final isAuthPage = path == AuthRoutes.splash ||
      AuthRoutes.guestOnly.any((p) => _under(path, p));
  return isAuthPage ? null : from;
}

/// Quyết định chuyển hướng của go_router; hàm thuần để test bảng.
/// [onboardingDone]: false = máy chưa xem giới thiệu → khách mở app bình thường (splash không
/// mang `from`) vào /onboarding trước; QR/deep link và người đã đăng nhập không bao giờ bị chặn.
String? authRedirect(Uri location, AsyncValue<AppUser?> auth, {bool onboardingDone = true}) {
  final path = location.path;

  // Đang hỏi /me lúc mở app, hoặc /me lỗi mạng → ở splash.
  // Mở app nguội bằng QR: giữ đích qua splash để không rơi về trang chủ.
  if (auth.isLoading || auth.hasError) {
    if (path == AuthRoutes.splash) return null;
    return _isQr(path)
        ? Uri(path: AuthRoutes.splash, queryParameters: {'from': _local(location)}).toString()
        : AuthRoutes.splash;
  }

  final user = auth.value;
  final from = safeFrom(location.queryParameters['from']);
  final atEntry = path == AuthRoutes.splash || AuthRoutes.guestOnly.any((p) => _under(path, p));
  if (user != null && user.isShipper) {
    if (_under(path, AuthRoutes.shipper) || _isQr(path) || _under(path, AuthRoutes.accounts)) return null;
    if (atEntry && from != null && _isQr(Uri.parse(from).path)) return from;
    return AuthRoutes.shipper;
  }

  if (path == AuthRoutes.splash) {
    if (user == null && from == null && !onboardingDone) return AuthRoutes.onboarding;
    return from ?? AuthRoutes.home;
  }
  // Bỏ qua / Bắt đầu chỉ đổi cờ; router đưa sang Login (thay stack, Back không quay lại giới thiệu).
  if (user == null && onboardingDone && _under(path, AuthRoutes.onboarding)) return AuthRoutes.login;

  if (user != null) {
    if (_under(path, AuthRoutes.shipper)) return AuthRoutes.home;
    if (AuthRoutes.guestOnly.any((p) => _under(path, p))) {
      return from ?? AuthRoutes.home;
    }
    return null;
  }

  if (AuthRoutes.protected.any((p) => _under(path, p))) {
    // Gốc tab Tôi (khách bấm tab Tôi để đăng nhập, hoặc vừa đăng xuất tại tab Tôi)
    // không phải đích cần quay lại → không gắn from, đăng nhập xong về Trang chủ.
    if (path == AuthRoutes.me) return AuthRoutes.login;
    return Uri(
      path: AuthRoutes.login,
      queryParameters: {'from': _local(location)},
    ).toString();
  }
  return null;
}
