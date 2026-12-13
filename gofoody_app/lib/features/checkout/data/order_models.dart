/// `POST /orders/preview`: mọi con số do backend tính, app chỉ hiển thị.
class OrderPreview {
  OrderPreview({
    required this.items,
    required this.subtotal,
    required this.shippingFee,
    required this.distanceKm,
    required this.maxRadiusKm,
    required this.inRange,
    required this.discountAmount,
    required this.total,
    required this.canPlaceOrder,
    required this.issues,
    this.coupon,
    this.shippingCoupon,
    int? subtotalDiscountAmount,
    int? shippingDiscountAmount,
  })  : subtotalDiscountAmount = subtotalDiscountAmount ?? (coupon?.appliesTo == 'shipping' ? 0 : discountAmount),
        shippingDiscountAmount = shippingDiscountAmount ?? (coupon?.appliesTo == 'shipping' ? discountAmount : 0);

  final List<PreviewItem> items;
  final int subtotal;
  final int? shippingFee; // null khi ngoài vùng
  final num distanceKm;
  final num maxRadiusKm;
  final bool inRange;
  final int discountAmount;
  final int total;
  final bool canPlaceOrder;
  final List<PreviewIssue> issues;
  final PreviewCoupon? coupon; // slot giảm tiền món; null khi slot trống
  final PreviewCoupon? shippingCoupon; // slot giảm phí giao; null khi slot trống
  final int subtotalDiscountAmount; // backend cũ không có → suy từ discount_amount + coupon.applies_to
  final int shippingDiscountAmount;

  factory OrderPreview.fromJson(Map<String, dynamic> j) => OrderPreview(
        items: [for (final e in j['items'] as List) PreviewItem.fromJson(e as Map<String, dynamic>)],
        subtotal: j['subtotal'] as int,
        shippingFee: j['shipping_fee'] as int?,
        distanceKm: j['distance_km'] as num,
        maxRadiusKm: j['max_radius_km'] as num,
        inRange: j['in_range'] as bool,
        discountAmount: j['discount_amount'] as int,
        total: j['total'] as int,
        canPlaceOrder: j['can_place_order'] as bool,
        issues: [for (final e in j['issues'] as List) PreviewIssue.fromJson(e as Map<String, dynamic>)],
        coupon: j['coupon'] == null ? null : PreviewCoupon.fromJson(j['coupon'] as Map<String, dynamic>),
        shippingCoupon:
            j['shipping_coupon'] == null ? null : PreviewCoupon.fromJson(j['shipping_coupon'] as Map<String, dynamic>),
        subtotalDiscountAmount: j['subtotal_discount_amount'] as int?,
        shippingDiscountAmount: j['shipping_discount_amount'] as int?,
      );
}

/// Khối `coupon` của preview: backend chuẩn hóa mã và quyết định hợp lệ; app chỉ hiển thị.
class PreviewCoupon {
  const PreviewCoupon({required this.code, required this.valid, this.reason, this.message, this.appliesTo});

  final String code;
  final bool valid;
  final String? reason; // not_found | wrong_type | duplicate | shipping_free | ...
  final String? message; // lý do không hợp lệ, đã dịch sẵn
  final String? appliesTo; // subtotal | shipping; null khi mã không tồn tại

  factory PreviewCoupon.fromJson(Map<String, dynamic> j) => PreviewCoupon(
        code: j['code'] as String,
        valid: j['valid'] as bool,
        reason: j['reason'] as String?,
        message: j['message'] as String?,
        appliesTo: j['applies_to'] as String?,
      );
}

class PreviewItem {
  const PreviewItem({
    required this.productId,
    required this.name,
    required this.unitPrice,
    required this.quantity,
    required this.lineTotal,
  });

  final int productId;
  final String name;
  final int unitPrice;
  final int quantity;
  final int lineTotal;

  factory PreviewItem.fromJson(Map<String, dynamic> j) => PreviewItem(
        productId: j['product_id'] as int,
        name: j['name'] as String,
        unitPrice: j['unit_price'] as int,
        quantity: j['quantity'] as int,
        lineTotal: j['line_total'] as int,
      );
}

/// `PRODUCT_UNAVAILABLE`, `OUT_OF_STOCK`, `CART_EMPTY`, `OUT_OF_DELIVERY_RANGE`, `COUPON_INVALID`.
class PreviewIssue {
  const PreviewIssue({required this.code, required this.productId, required this.message});

  final String code;
  final int? productId;
  final String message;

  factory PreviewIssue.fromJson(Map<String, dynamic> j) => PreviewIssue(
        code: j['code'] as String,
        productId: j['product_id'] as int?,
        message: j['message'] as String,
      );
}

/// Body `POST /orders`. Một ý định đặt hàng = một [idempotencyKey]; gửi lại thì giữ nguyên cả object.
class PlaceOrderRequest {
  const PlaceOrderRequest({
    required this.addressId,
    required this.paymentMethod,
    required this.note,
    required this.expectedTotal,
    required this.idempotencyKey,
    this.couponCode,
    this.shippingCouponCode,
  });

  final int addressId;
  final String paymentMethod; // cod | vnpay
  final String? note;
  final int expectedTotal;
  final String idempotencyKey;
  final String? couponCode; // slot giảm tiền món; chỉ mã đã được preview xác nhận hợp lệ
  final String? shippingCouponCode; // slot giảm phí giao

  Map<String, dynamic> toJson() => {
        'address_id': addressId,
        'payment_method': paymentMethod,
        'note': ?note,
        // Luôn gửi cả hai key (null = slot trống); thiếu shipping_coupon_code thì backend coi là client cũ.
        'coupon_code': couponCode,
        'shipping_coupon_code': shippingCouponCode,
        'expected_total': expectedTotal,
        'idempotency_key': idempotencyKey,
      };
}

/// `OrderResource`: kết quả `POST /orders` (201 đơn mới, 200 cùng key → đơn cũ).
class PlacedOrder {
  const PlacedOrder({
    required this.id,
    required this.code,
    required this.status,
    required this.statusLabel,
    required this.paymentMethod,
    required this.paymentStatus,
    required this.total,
    required this.nextAction,
    this.reservedUntil,
  });

  final int id;
  final String code;
  final String status;
  final String statusLabel;
  final String paymentMethod;
  final String paymentStatus;
  final int total;
  final String nextAction; // view_order | pay_vnpay
  final DateTime? reservedUntil; // VNPay: hạn giữ hàng

  factory PlacedOrder.fromJson(Map<String, dynamic> j) => PlacedOrder(
        id: j['id'] as int,
        code: j['code'] as String,
        status: j['status'] as String,
        statusLabel: j['status_label'] as String,
        paymentMethod: j['payment_method'] as String,
        paymentStatus: j['payment_status'] as String,
        total: j['total'] as int,
        nextAction: j['next_action'] as String,
        reservedUntil: DateTime.tryParse(j['reserved_until'] as String? ?? ''),
      );
}

/// `POST /payments/vnpay/create`: một lượt thanh toán.
class VnpayPayment {
  const VnpayPayment({required this.paymentUrl, required this.expiresAt});

  static const _returnPath = '/payments/vnpay/return';
  // shortcut: chỉ cổng sandbox; lên production thì đổi sang host cổng thật.
  static const _gatewayHost = 'sandbox.vnpayment.vn';
  static const _gatewayPath = '/paymentv2/vpcpay.html';

  final Uri paymentUrl;
  final DateTime? expiresAt; // = reserved_until của đơn

  factory VnpayPayment.fromJson(Map<String, dynamic> j) => VnpayPayment(
        paymentUrl: Uri.parse(j['payment_url'] as String),
        expiresAt: DateTime.tryParse(j['expires_at'] as String? ?? ''),
      );

  /// `vnp_ReturnUrl` do backend ký trong [paymentUrl]; null = cấu hình sai → không mở WebView.
  /// [paymentUrl] phải đúng cổng VNPay sandbox (https, host, cổng 443, path); host giả dạng/URL khác bị từ chối.
  Uri? get returnUrl {
    if (paymentUrl.scheme != 'https' ||
        paymentUrl.host != _gatewayHost ||
        paymentUrl.port != 443 ||
        paymentUrl.path != _gatewayPath) {
      return null;
    }
    final r = Uri.tryParse(paymentUrl.queryParameters['vnp_ReturnUrl'] ?? '');
    if (r == null || r.scheme != 'https' || r.host.isEmpty || !r.path.endsWith(_returnPath)) return null;
    return r;
  }

  /// Trang WebView đang mở có phải Return URL không: khớp đúng https + host + port + path, bỏ qua query.
  /// Return chỉ là tín hiệu quay về; kết quả thật lấy từ `payment-status` (IPN).
  bool isReturn(Uri url) {
    final r = returnUrl;
    return r != null && url.scheme == 'https' && url.host == r.host && url.port == r.port && url.path == r.path;
  }

  /// URL cũ còn dùng được nếu còn ít nhất 2 phút giữ hàng (backend từ chối create khi < 2 phút).
  bool usableAt(DateTime now) => expiresAt != null && expiresAt!.difference(now) >= const Duration(minutes: 2);
}

/// `GET /orders/{id}/payment-status`. Backend là nguồn quyết định cuối.
class PaymentState {
  const PaymentState({
    required this.orderStatus,
    required this.paymentStatus,
    required this.refundPending,
  });

  final String orderStatus;
  final String paymentStatus;
  final bool refundPending; // tiền về sau khi đơn đã hủy/hết hạn → hoàn tay

  bool get awaitingPayment => orderStatus == 'pending_payment' && paymentStatus != 'paid' && !refundPending;

  factory PaymentState.fromJson(Map<String, dynamic> j) => PaymentState(
        orderStatus: j['order_status'] as String,
        paymentStatus: j['payment_status'] as String,
        refundPending: j['refund_pending'] as bool? ?? false,
      );
}
