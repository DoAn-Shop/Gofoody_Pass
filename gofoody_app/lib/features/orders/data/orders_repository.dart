import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import 'delivery_otp.dart';
import 'order_detail.dart';
import 'order_summary.dart';

class OrdersRepository {
  OrdersRepository(this._api);

  final ApiClient _api;

  /// `GET /orders?status=<tab>&page=` – chỉ đơn của người đang đăng nhập (backend lọc theo token).
  /// [ticket]: vé của phiên mà danh sách thuộc về; trang sau sau khi đổi phiên bị chặn.
  Future<OrderPage> list(OrderTab tab, {int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/orders', query: {'status': tab.query, 'page': page}, ticket: ticket);
    return parseOrThrow(() => OrderPage.fromResponse(res));
  }

  /// `GET /orders/{id}`; đơn người khác → 404 NOT_FOUND.
  Future<OrderDetail> detail(int id, {SessionTicket? ticket}) async {
    final res = await _api.get('/orders/$id', ticket: ticket);
    return parseOrThrow(() => OrderDetail.fromJson(res.dataMap));
  }

  /// `POST /orders/{id}/cancel`; backend trả chi tiết sau hủy. Hết quyền hủy → 409 CANCEL_NOT_ALLOWED.
  /// [ticket] ở cancel/confirmReceived/deliveryOtp/regenerateOtp = vé phiên của màn/dialog (chặn trước khi gửi).
  Future<OrderDetail> cancel(int id, String reason, {SessionTicket? ticket}) async {
    final res = await _api.post('/orders/$id/cancel', data: {'reason': reason}, ticket: ticket);
    return parseOrThrow(() => OrderDetail.fromJson(res.dataMap));
  }

  /// `POST /orders/{id}/confirm-received`; backend trả chi tiết sau xác nhận. Đơn không còn `delivered` → 409 INVALID_TRANSITION.
  Future<OrderDetail> confirmReceived(int id, {SessionTicket? ticket}) async {
    final res = await _api.post('/orders/$id/confirm-received', ticket: ticket);
    return parseOrThrow(() => OrderDetail.fromJson(res.dataMap));
  }

  /// `GET /orders/{id}/delivery-otp`; đơn không đang giao → 409 INVALID_TRANSITION, mã đã thu hồi → 410 OTP_EXPIRED.
  Future<DeliveryOtp> deliveryOtp(int id, {SessionTicket? ticket}) async {
    final res = await _api.get('/orders/$id/delivery-otp', ticket: ticket);
    return parseOrThrow(() => DeliveryOtp.fromJson(res.dataMap));
  }

  /// `POST /orders/{id}/delivery-otp/regenerate`, trả mã mới cùng dạng GET. Hết lượt → 409 OTP_REGENERATE_LIMIT.
  /// Không tự gửi lại khi lỗi mạng: mỗi POST thành công tiêu một lượt.
  Future<DeliveryOtp> regenerateOtp(int id, {SessionTicket? ticket}) async {
    final res = await _api.post('/orders/$id/delivery-otp/regenerate', ticket: ticket);
    return parseOrThrow(() => DeliveryOtp.fromJson(res.dataMap));
  }
}

final ordersRepositoryProvider =
    Provider<OrdersRepository>((ref) => OrdersRepository(ref.watch(apiClientProvider)));
