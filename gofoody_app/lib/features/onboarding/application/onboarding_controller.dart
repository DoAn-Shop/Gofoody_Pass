import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/storage/token_storage.dart';
import '../../auth/application/auth_controller.dart';

/// Cờ "đã xem ba trang giới thiệu", lưu theo máy (không theo tài khoản), cùng kho với token nhưng
/// khác key: đăng xuất/hết phiên (`TokenStorage.clear`) chỉ xóa `auth_token`, không đụng key này.
class OnboardingStorage {
  OnboardingStorage([FlutterSecureStorage? storage])
      : _storage = storage ?? const FlutterSecureStorage();

  static const key = 'onboarding_completed_v1';
  static const readTimeout = Duration(seconds: 2);
  final FlutterSecureStorage _storage;

  /// `true` = đã xem. Không bao giờ ném lỗi: kho hỏng hoặc chậm quá [readTimeout] cũng trả `true`
  /// để giữ hành vi cũ (vào thẳng app) thay vì kẹt/lặp màn giới thiệu.
  Future<bool> read() async {
    try {
      return await _storage.read(key: key).timeout(readTimeout) != null;
    } catch (_) {
      return true;
    }
  }

  /// Ném lỗi khi ghi thất bại để [OnboardingController.complete] trả `false`.
  Future<void> write() => _storage.write(key: key, value: '1');
}

/// Đọc trong `main()` trước `runApp`. Máy chưa có cờ nhưng đang giữ token (bản cài cũ đã đăng nhập,
/// hoặc token hết hạn chờ /me trả 401) coi như đã xem và ghi cờ, để đăng xuất sau này không bật
/// giới thiệu lần đầu và hết phiên vẫn đi đúng luồng đăng nhập.
Future<bool> readOnboardingDone(OnboardingStorage storage, TokenStorage tokens) async {
  if (await storage.read()) return true;
  bool saved;
  try {
    // Hỏi "có phiên/tài khoản đã lưu" (registry hoặc auth_token chưa migrate), không đọc token.
    saved = await tokens.hasSavedSession().timeout(OnboardingStorage.readTimeout);
  } catch (_) {
    saved = false;
  }
  if (!saved) return false;
  unawaited(storage.write().then((_) {}, onError: (_) {}));
  return true;
}

final onboardingStorageProvider = Provider<OnboardingStorage>((ref) => OnboardingStorage());

/// Giá trị đọc sẵn trong `main()`; mặc định `true` (test và luồng cũ không thấy màn giới thiệu).
final initialOnboardingDoneProvider = Provider<bool>((ref) => true);

/// `true` = không còn hiện giới thiệu. Đổi sang `true` ngay khi bấm Bỏ qua/Bắt đầu (router chuyển Login),
/// rồi mới ghi kho; ghi lỗi chỉ ảnh hưởng lần mở sau (có thể thấy lại giới thiệu), không chặn phiên này.
class OnboardingController extends Notifier<bool> {
  @override
  bool build() {
    // Đăng nhập thành công (kể cả từ QR, chưa qua giới thiệu) → coi như đã xem.
    ref.listen(authControllerProvider, (_, next) {
      if (next.value != null) complete();
    });
    return ref.read(initialOnboardingDoneProvider);
  }

  /// `false` khi lần ghi này thất bại. Đã hoàn thành trước đó (bấm nhanh lần hai) thì trả `true`, không ghi lại.
  Future<bool> complete() async {
    if (state) return true;
    state = true;
    try {
      await ref.read(onboardingStorageProvider).write();
      return true;
    } catch (_) {
      return false;
    }
  }
}

final onboardingControllerProvider =
    NotifierProvider<OnboardingController, bool>(OnboardingController.new);
