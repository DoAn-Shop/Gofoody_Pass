import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../features/auth/application/auth_controller.dart';
import '../../features/auth/data/app_user.dart';
import '../network/api_client.dart';
import '../network/api_exception.dart';
import '../session/session_coordinator.dart';

/// Ngôn ngữ app hỗ trợ (chỉ Customer/khách; Shipper luôn `vi`).
const supportedLanguages = ['vi', 'en'];

/// `vi`/`en` giữ nguyên; giá trị khác (hỏng, không hỗ trợ, null) → null.
String? parseLanguage(String? value) => supportedLanguages.contains(value) ? value : null;

/// Lưu lựa chọn ngôn ngữ trên thiết bị, cùng kho với token/giao diện nhưng khác key:
/// đăng xuất chỉ xóa `auth_token`, không đụng key này.
class LocaleStorage {
  LocaleStorage([FlutterSecureStorage? storage]) : _storage = storage ?? const FlutterSecureStorage();

  static const key = 'app_locale';
  static const readTimeout = Duration(seconds: 2);
  final FlutterSecureStorage _storage;

  /// null = chưa có lựa chọn tường minh. Không bao giờ ném lỗi: kho hỏng/chậm/giá trị lạ → null.
  // shortcut: quá hạn chờ thì phiên này coi như chưa chọn (lần mở sau đọc lại), không áp kết quả đọc muộn như ThemeModeStorage.
  Future<String?> read() async {
    try {
      return parseLanguage(await _storage.read(key: key).timeout(readTimeout));
    } catch (_) {
      return null;
    }
  }

  /// Ném lỗi khi ghi thất bại để controller giữ lựa chọn cũ.
  Future<void> write(String language) => _storage.write(key: key, value: language);
}

final localeStorageProvider = Provider<LocaleStorage>((ref) => LocaleStorage());

/// Lựa chọn đọc sẵn trong `main()` trước `runApp` (không nháy vi → en); test/mặc định = chưa chọn.
final initialLocaleChoiceProvider = Provider<String?>((ref) => null);

/// Lựa chọn tường minh của người dùng trên thiết bị; null = chưa chọn (không coi `vi` mặc định là đã chọn).
class LocaleController extends Notifier<String?> {
  Future<void> _lastWrite = Future.value();

  @override
  String? build() => ref.read(initialLocaleChoiceProvider);

  /// Ghi kho rồi mới đổi giao diện. Ghi lỗi → giữ lựa chọn cũ, trả `false` để UI báo.
  Future<bool> set(String language) async {
    if (parseLanguage(language) == null) return false;
    // Ghi tuần tự: lần sau chỉ bắt đầu khi lần trước xong → kho giữ lựa chọn sau cùng.
    final write = _lastWrite.then((_) => ref.read(localeStorageProvider).write(language));
    _lastWrite = write.then((_) {}, onError: (_) {});
    try {
      await write;
    } catch (_) {
      return false;
    }
    if (ref.mounted) state = language;
    return true;
  }
}

final localeControllerProvider = NotifierProvider<LocaleController, String?>(LocaleController.new);

/// Ngôn ngữ của Customer/khách: lựa chọn trên thiết bị > `users.locale` của customer đang đăng nhập > `vi`.
final customerLanguageProvider = Provider<String>((ref) {
  final choice = ref.watch(localeControllerProvider);
  if (choice != null) return choice;
  final user = ref.watch(authControllerProvider).value;
  return (user != null && !user.isShipper ? parseLanguage(user.locale) : null) ?? 'vi';
});

/// Ngôn ngữ đang hiệu lực cho MaterialApp và header `Accept-Language`: Shipper luôn `vi`,
/// không ghi đè lựa chọn của Customer nên quay lại Customer/khách thì lựa chọn cũ trở lại.
final effectiveLanguageProvider = Provider<String>((ref) {
  final user = ref.watch(authControllerProvider).value;
  return user != null && user.isShipper ? 'vi' : ref.watch(customerLanguageProvider);
});

/// Đồng bộ lựa chọn trên thiết bị lên `users.locale` qua `PUT /me {locale}` (chỉ trường locale).
/// Khách và Shipper không gọi. Cùng hồ sơ + cùng ngôn ngữ đang gửi/đã lỗi thì không gửi lại → không vòng thử lại;
/// thử lại khi có hồ sơ mới (mở lại app, đăng nhập lại, kéo làm mới tab Tôi).
/// Không ghi response vào state → response đến muộn không đè lựa chọn hay phiên mới.
final localeSyncProvider = Provider<void>((ref) {
  final serverLocale = Expando<String>(); // ngôn ngữ đã lưu thành công trên server cho đúng hồ sơ này
  final pending = Expando<Set<String>>(); // đang gửi hoặc đã lỗi cho hồ sơ này
  Future<void> chain = Future.value(); // gửi tuần tự: server giữ lựa chọn sau cùng

  void sync() {
    final choice = ref.read(localeControllerProvider);
    final user = ref.read(authControllerProvider).value;
    if (choice == null || user == null || user.isShipper) return;
    if ((serverLocale[user] ?? user.locale) == choice) return;
    final sent = pending[user] ??= <String>{};
    if (!sent.add(choice)) return;
    final api = ref.read(apiClientProvider);
    // Vé lấy lúc quyết định gửi; đổi/đăng xuất phiên trước khi tới lượt → PUT bị chặn, không ghi locale
    // của phiên trước vào tài khoản mới.
    final ticket = ref.read(sessionCoordinatorProvider).captureTicket();
    chain = chain.then((_) => api.put('/me', data: {'locale': choice}, ticket: ticket)).then(
      (_) {
        serverLocale[user] = choice;
        sent.remove(choice);
      },
      // Chỉ ghi mã lỗi/kiểu lỗi, không ghi nội dung phản hồi hay request.
      onError: (Object e) =>
          debugPrint('Đồng bộ ngôn ngữ lỗi, giữ lựa chọn trên máy: ${e is ApiException ? e.code : e.runtimeType}'),
    );
  }

  ref.listen<String?>(localeControllerProvider, (_, _) => sync());
  ref.listen<AsyncValue<AppUser?>>(authControllerProvider, (_, _) => sync(), fireImmediately: true);
});
