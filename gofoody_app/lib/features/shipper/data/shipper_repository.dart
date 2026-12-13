import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/session/session_coordinator.dart' show SessionTicket;
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import 'shipper_order.dart';

/// Kết quả POST chuyển trạng thái: chi tiết mới + message backend (`api.delivery.*`).
typedef ShipperActionResult = ({ShipperOrderDetail order, String message});

/// API shipper (`role:shipper`). Đơn không phân công cho mình → 404; sai trạng thái → 409 INVALID_TRANSITION.
/// Không tự gửi lại POST khi lỗi mạng: màn chi tiết GET lại để xác minh (backend có thể đã xử lý).
class ShipperRepository {
  ShipperRepository(this._api);

  final ApiClient _api;

  /// `GET /shipper/orders?tab=active|history&page=`.
  // [ticket] = vé phiên của màn/danh sách; phiên đã đổi → chặn trước khi gửi.
  Future<ShipperOrderPage> list(ShipperTab tab, {int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/shipper/orders', query: {'tab': tab.query, 'page': page}, ticket: ticket);
    return parseOrThrow(() => ShipperOrderPage.fromResponse(res));
  }

  Future<ShipperOrderDetail> detail(int id, {SessionTicket? ticket}) async {
    final res = await _api.get('/shipper/orders/$id', ticket: ticket);
    return parseOrThrow(() => ShipperOrderDetail.fromJson(res.dataMap));
  }

  Future<ShipperActionResult> pickUp(int id, {SessionTicket? ticket}) =>
      _action('/shipper/orders/$id/pick-up', null, ticket);

  Future<ShipperActionResult> startDelivery(int id, {SessionTicket? ticket}) =>
      _action('/shipper/orders/$id/start-delivery', null, ticket);

  /// `POST /shipper/orders/{id}/verify-otp {otp}`. Lỗi: 422 OTP_INVALID (`remaining_attempts`),
  /// 410 OTP_EXPIRED, 423 OTP_LOCKED (`locked_until`), 429 throttle. Mã chỉ đi trong body, không log.
  Future<ShipperActionResult> verifyOtp(int id, String otp, {SessionTicket? ticket}) =>
      _action('/shipper/orders/$id/verify-otp', {'otp': otp}, ticket);

  /// `POST /shipper/orders/{id}/fail {reason, note}`. Lỗi: 422 VALIDATION_ERROR, 409 INVALID_TRANSITION.
  Future<ShipperActionResult> fail(int id, String reason, String? note, {SessionTicket? ticket}) =>
      _action('/shipper/orders/$id/fail', {'reason': reason, 'note': ?note}, ticket);

  Future<ShipperActionResult> _action(String path, [Map<String, dynamic>? data, SessionTicket? ticket]) async {
    final res = await _api.post(path, data: data, ticket: ticket);
    return parseOrThrow(() => (order: ShipperOrderDetail.fromJson(res.dataMap), message: res.message));
  }
}

final shipperRepositoryProvider =
    Provider<ShipperRepository>((ref) => ShipperRepository(ref.watch(apiClientProvider)));
