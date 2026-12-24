import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/session/session_coordinator.dart' show SessionTicket;
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import '../checkout_strings.dart';
import 'order_models.dart';
import 'voucher.dart';

class CheckoutRepository {
  CheckoutRepository(this._api);

  final ApiClient _api;

  // [ticket] ở mọi hàm = vé phiên của màn đặt hàng/thanh toán (địa chỉ, giỏ, voucher, đơn là của người
  // dùng). Phiên đã đổi → chặn trước khi gửi.
  Future<OrderPreview> preview(
      {required int addressId,
      required String paymentMethod,
      String? couponCode,
      String? shippingCouponCode,
      SessionTicket? ticket}) async {
    final res = await _api.post(
      '/orders/preview',
      data: {'address_id': addressId, 'payment_method': paymentMethod, 'coupon_code': couponCode, 'shipping_coupon_code': shippingCouponCode},
      ticket: ticket,
    );
    return parseOrThrow(() => OrderPreview.fromJson(res.dataMap));
  }

  Future<PlacedOrder> place(PlaceOrderRequest req, {SessionTicket? ticket}) async {
    final res = await _api.post('/orders', data: req.toJson(), ticket: ticket);
    return parseOrThrow(() => PlacedOrder.fromJson(res.dataMap));
  }

  /// Mỗi lần gọi = một lượt thanh toán mới (`{code}P{n}`, tối đa 5 lượt/đơn).
  Future<VnpayPayment> createVnpay(int orderId, {SessionTicket? ticket}) async {
    final res = await _api.post('/payments/vnpay/create', data: {'order_id': orderId}, ticket: ticket);
    return parseOrThrow(() => VnpayPayment.fromJson(res.dataMap));
  }

  Future<SepayPayment> createSepay(PlacedOrder order, {required SessionTicket ticket}) async {
    final res = await _api.post('/payments/sepay/create', data: {'order_id': order.id}, ticket: ticket);
    return parseOrThrow(() => SepayPayment.fromJson(res.dataMap, order));
  }

  Future<PaymentState> paymentStatus(int orderId, {SessionTicket? ticket}) async {
    final res = await _api.get('/orders/$orderId/payment-status', ticket: ticket);
    return parseOrThrow(() => PaymentState.fromJson(res.dataMap));
  }

  Future<void> cancelVnpay(int orderId, {SessionTicket? ticket}) =>
      _api.post('/orders/$orderId/cancel', data: {'reason': CheckoutStrings.cancelReason}, ticket: ticket);

  /// Kho mã công khai: 20 mã/trang do server cố định; không gửi tạm tính.
  /// Danh sách mã có thể kèm điều kiện theo người dùng → vẫn gửi bằng vé phiên của màn.
  Future<VoucherPage> listCoupons({int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/coupons', query: {'page': page}, ticket: ticket);
    return parseOrThrow(() => VoucherPage.fromResponse(res));
  }
}

final checkoutRepositoryProvider =
    Provider<CheckoutRepository>((ref) => CheckoutRepository(ref.watch(apiClientProvider)));
