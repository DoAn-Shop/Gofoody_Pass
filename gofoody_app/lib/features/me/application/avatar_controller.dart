import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../auth/application/auth_controller.dart';
import '../data/me_repository.dart';
import '../me_strings.dart';

/// Kết quả đổi avatar. [unconfirmed]: không biết server đã lưu hay chưa.
enum AvatarOutcome { updated, unconfirmed }

/// Mở thư viện/máy ảnh và nén ảnh (cạnh dài ≤ 1024px, quality 85). Test override để khỏi gọi plugin.
final avatarPickerProvider = Provider<Future<XFile?> Function(ImageSource)>(
  (ref) => (source) => ImagePicker().pickImage(source: source, maxWidth: 1024, maxHeight: 1024, imageQuality: 85),
);

/// `true` khi đang upload: mỗi lúc chỉ một request.
class AvatarController extends Notifier<bool> {
  static const maxBytes = 2 * 1024 * 1024; // khớp `max:2048` KB của UpdateAvatarRequest
  static const _extensions = ['.jpg', '.jpeg', '.png', '.webp'];

  /// Cờ bận thuộc phiên (đổi phiên, kể cả cùng tài khoản đăng nhập lại → về `false`).
  @override
  bool build() {
    ref.watch(sessionContextProvider.select((s) => s.generation));
    return false;
  }

  static ApiException get _changed =>
      ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);

  /// null = đang có upload khác. Lỗi đã rõ (422, 429, ảnh sai) ném [ApiException].
  /// Ảnh thuộc phiên lúc bấm (vé chụp trước mọi await); phiên đổi trong lúc chờ → bị chặn trước khi gửi hoặc
  /// bỏ kết quả, không `refreshMe` trên phiên mới → `SESSION_CHANGED`.
  Future<AvatarOutcome?> upload(XFile file) async {
    if (state) return null;
    final t = ref.read(sessionCoordinatorProvider).captureTicket();
    state = true;
    final auth = ref.read(authControllerProvider.notifier);
    final before = ref.read(authControllerProvider).value?.avatarUrl;
    try {
      final name = file.name.toLowerCase();
      if (!_extensions.any(name.endsWith)) throw _invalid(MeStrings.avatarBadFormat);
      if (await file.length() > maxBytes) throw _invalid(MeStrings.avatarTooLarge);

      try {
        await ref.read(meRepositoryProvider).uploadAvatar(file, ticket: t);
      } on ApiException catch (e) {
        if (e.code == ApiException.sessionChanged || !ref.isLive(t)) throw _changed;
        if (!_uncertain(e)) rethrow;
        // Không tự POST lại: hỏi lại hồ sơ, avatar đã đổi thì coi như thành công.
        try {
          await auth.refreshMe();
        } on ApiException {
          return AvatarOutcome.unconfirmed;
        }
        if (!ref.isLive(t)) throw _changed;
        final after = ref.read(authControllerProvider).value?.avatarUrl;
        return after != null && after != before ? AvatarOutcome.updated : AvatarOutcome.unconfirmed;
      }
      if (!ref.isLive(t)) throw _changed;
      try {
        await auth.refreshMe();
      } on ApiException {
        // Ảnh đã lưu; tải lại hồ sơ lỗi thì kéo làm mới sau sẽ thấy.
      }
      return AvatarOutcome.updated;
    } finally {
      if (ref.isLive(t)) state = false; // phiên mới đã có cờ riêng (build), không hạ cờ hộ
    }
  }

  static ApiException _invalid(Tr text) => ApiException.app(code: 'VALIDATION_ERROR', text: text);

  /// Timeout, mất mạng, 5xx: request có thể đã tới server.
  static bool _uncertain(ApiException e) =>
      e.code == ApiException.timeout || e.code == ApiException.networkError || (e.statusCode ?? 0) >= 500;
}

final avatarControllerProvider = NotifierProvider<AvatarController, bool>(AvatarController.new);
