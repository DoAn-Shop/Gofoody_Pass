import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../data/delivery_otp.dart';
import '../data/orders_repository.dart';
import '../orders_strings.dart';
import 'order_detail_controller.dart';

/// Mã lỗi phía app: POST tạo lại không rõ kết quả (mạng, timeout, không đọc được, 5xx), backend có thể đã đổi mã.
const otpUnsure = 'OTP_UNSURE';

/// Backend đã trả lời rõ (4xx kèm envelope): kết quả chắc chắn, không phải lỗi đường truyền.
bool isDefiniteOtpError(Object e) => e is ApiException && (e.statusCode ?? 500) < 500;

/// OTP giao hàng của một đơn; null khi backend không cho xem (`actions.show_otp` = false).
/// Theo dõi [orderDetailProvider]: mỗi lần chi tiết tải lại (polling 15 giây, kéo làm mới) thì GET lại mã,
/// không có vòng polling riêng. autoDispose: rời màn là bỏ mã khỏi bộ nhớ.
class DeliveryOtpController extends AsyncNotifier<DeliveryOtp?> {
  DeliveryOtpController(this.id);

  final int id;

  Future<DeliveryOtp>? _regenerating;

  // Tăng sau mỗi POST tạo lại đã xong (thành công hoặc không rõ kết quả). Notifier được giữ qua các lần build.
  int _version = 0;
  DeliveryOtp? _regenerated;
  // POST gần nhất không rõ kết quả: giữ tới khi một GET bắt đầu sau POST đó được backend trả lời rõ.
  ApiException? _unsure;

  /// Vé phiên của lần build hiện tại; tạo lại mã gửi bằng vé này.
  SessionTicket? _ticket;

  static ApiException get _changed =>
      ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);

  @override
  Future<DeliveryOtp?> build() async {
    final repo = ref.watch(ordersRepositoryProvider);
    var version = _version;
    try {
      final order = await ref.watch(orderDetailProvider(id).future);
      if (!order.actions.showOtp) return null;
      final t = _ticket = await ref.sessionTicket();
      version = _version;
      final otp = await repo.deliveryOtp(id, ticket: t);
      if (version == _version) {
        _unsure = null;
        return otp;
      }
    } catch (e) {
      if (version == _version) {
        if (isDefiniteOtpError(e)) _unsure = null;
        // GET lại vẫn lỗi đường truyền → vẫn chưa xác định, không để lỗi mạng (kèm mã cũ) thay chỗ.
        throw _unsure ?? e;
      }
    }
    // GET bắt đầu trước một POST đã xong → có thể mang mã đã bị thu hồi: giữ mã của POST hoặc trạng thái chưa xác định.
    // _unsure có thể đã bị một GET mới hơn xóa; khi đó Riverpod đã bỏ kết quả build cũ này, vẫn ném lỗi an toàn thay vì null-check.
    return _regenerated ??
        (throw _unsure ?? ApiException.app(code: otpUnsure, text: OrderStrings.otpRegenerateUnknown));
  }

  /// Tạo lại mã; lỗi ném ra cho UI. Lỗi backend rõ ràng (409 OTP_REGENERATE_LIMIT…) giữ nguyên mã đang hiện;
  /// lỗi không rõ kết quả → state lỗi [otpUnsure], mã cũ không còn được coi là hợp lệ. Không tự gửi lại.
  /// Bấm lặp khi POST chưa xong → dùng chung một request, không tiêu thêm lượt.
  Future<DeliveryOtp> regenerate() => _regenerating ??= _post().whenComplete(() => _regenerating = null);

  /// POST mang vé của lần build đang hiện mã; phiên đã đổi → SESSION_CHANGED, không ghi trạng thái/không đổi
  /// sổ sách _version/_unsure của phiên mới.
  Future<DeliveryOtp> _post() async {
    // Kiểm bằng coordinator (không dùng ref.mounted): GET lại cùng phiên trong lúc POST vẫn nhận kết quả POST.
    final session = ref.read(sessionCoordinatorProvider);
    final t = _ticket;
    if (t == null || !session.isCurrent(t)) throw _changed;
    final DeliveryOtp otp;
    try {
      otp = await ref.read(ordersRepositoryProvider).regenerateOtp(id, ticket: t);
    } catch (e, st) {
      if ((e is ApiException && e.code == ApiException.sessionChanged) || !session.isCurrent(t)) throw _changed;
      if (isDefiniteOtpError(e)) rethrow;
      _version++;
      _regenerated = null;
      _unsure = ApiException.app(
        code: otpUnsure,
        text: e is ApiException && e.code == ApiException.parseError
            ? OrderStrings.otpRegenerateUnreadable
            : OrderStrings.otpRegenerateUnknown,
      );
      if (ref.mounted) state = AsyncError(_unsure!, st);
      rethrow;
    }
    if (!session.isCurrent(t)) throw _changed;
    _version++;
    _regenerated = otp;
    _unsure = null;
    if (ref.mounted) state = AsyncData(otp);
    return otp;
  }
}

final deliveryOtpProvider = AsyncNotifierProvider.autoDispose.family<DeliveryOtpController, DeliveryOtp?, int>(
  DeliveryOtpController.new,
  // Không tự thử lại: 409/410 lặp lại vô ích; lần tải chi tiết kế tiếp sẽ GET lại.
  retry: (_, _) => null,
);
