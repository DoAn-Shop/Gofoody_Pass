/// `OrderDetailResource`: `GET /orders/{id}` và kết quả hủy đơn.
/// Tiền là số nguyên VND, quyền hành động là cờ `actions` – đều do backend tính, app chỉ hiển thị.
class OrderDetail {
  const OrderDetail({
    required this.id,
    required this.code,
    this.qrToken,
    this.qrUrl,
    required this.status,
    required this.statusLabel,
    required this.paymentMethod,
    required this.paymentStatus,
    required this.refundPending,
    required this.items,
    required this.subtotal,
    required this.shippingFee,
    required this.discountAmount,
    this.discountAppliesTo,
    this.subtotalDiscountAmount,
    this.shippingDiscountAmount,
    this.productCouponCode,
    this.shippingCouponCode,
    required this.total,
    required this.note,
    required this.shipping,
    required this.shipper,
    required this.timeline,
    required this.actions,
    required this.cancelReason,
    required this.cancelledAt,
    required this.reservedUntil,
    required this.createdAt,
  });

  final int id;
  final String code;

  /// Token QR mở đơn; null với đơn cũ chưa cấp → app hiện "QR chưa sẵn sàng".
  final String? qrToken;

  /// Nội dung QR do backend tạo (`https://<host>/o/<token>`); null khi đơn chưa có token.
  final String? qrUrl;
  final String status;
  final String statusLabel;
  final String paymentMethod;
  final String paymentStatus;

  /// Tiền VNPay về sau khi đơn đã hủy/hết hạn, cửa hàng sẽ hoàn thủ công.
  final bool refundPending;
  final List<OrderDetailItem> items;
  final int subtotal;
  final int shippingFee;
  final int discountAmount;
  final String? discountAppliesTo; // subtotal | shipping | both; null khi đơn không giảm
  // Hai khoản giảm tách riêng; null = backend cũ không trả → màn hình suy từ discountAmount + discountAppliesTo.
  final int? subtotalDiscountAmount;
  final int? shippingDiscountAmount;
  final String? productCouponCode;
  final String? shippingCouponCode;
  final int total;
  final String? note;
  final OrderShipping shipping;

  /// null khi chưa phân công hoặc lần giao trước thất bại, chưa phân công lại.
  final OrderShipper? shipper;

  /// Cũ → mới theo thứ tự backend trả.
  final List<OrderTimelineEntry> timeline;
  final OrderActions actions;
  final String? cancelReason;
  final DateTime? cancelledAt;
  final DateTime? reservedUntil;
  final DateTime createdAt;

  factory OrderDetail.fromJson(Map<String, dynamic> j) => OrderDetail(
        id: j['id'] as int,
        code: j['code'] as String,
        qrToken: j['qr_token'] as String?,
        qrUrl: j['qr_url'] as String?,
        status: j['status'] as String,
        statusLabel: j['status_label'] as String,
        paymentMethod: j['payment_method'] as String,
        paymentStatus: j['payment_status'] as String,
        refundPending: j['refund_pending'] as bool,
        items: [for (final e in j['items'] as List) OrderDetailItem.fromJson(e as Map<String, dynamic>)],
        subtotal: j['subtotal'] as int,
        shippingFee: j['shipping_fee'] as int,
        discountAmount: j['discount_amount'] as int,
        discountAppliesTo: j['discount_applies_to'] as String?,
        subtotalDiscountAmount: j['subtotal_discount_amount'] as int?,
        shippingDiscountAmount: j['shipping_discount_amount'] as int?,
        productCouponCode: j['product_coupon_code'] as String?,
        shippingCouponCode: j['shipping_coupon_code'] as String?,
        total: j['total'] as int,
        note: j['note'] as String?,
        shipping: OrderShipping.fromJson(j['shipping'] as Map<String, dynamic>),
        shipper: j['shipper'] == null ? null : OrderShipper.fromJson(j['shipper'] as Map<String, dynamic>),
        timeline: [for (final e in j['timeline'] as List) OrderTimelineEntry.fromJson(e as Map<String, dynamic>)],
        actions: OrderActions.fromJson(j['actions'] as Map<String, dynamic>),
        cancelReason: j['cancel_reason'] as String?,
        cancelledAt: _date(j['cancelled_at']),
        reservedUntil: _date(j['reserved_until']),
        createdAt: DateTime.parse(j['created_at'] as String),
      );
}

DateTime? _date(Object? v) => v == null ? null : DateTime.parse(v as String);

/// Snapshot sản phẩm lúc đặt; `product_id` null khi sản phẩm đã bị xóa.
class OrderDetailItem {
  const OrderDetailItem({
    required this.id,
    required this.productId,
    required this.name,
    required this.image,
    required this.unit,
    required this.unitPrice,
    required this.quantity,
    required this.lineTotal,
    required this.canReview,
    required this.reviewId,
    required this.myRating,
    required this.myComment,
    required this.myReviewHidden,
  });

  /// `order_items.id` – gửi lên `POST /reviews` làm `order_item_id` (không dùng product_id).
  final int id;
  final int? productId;
  final String name;
  final String? image;
  final String? unit;
  final int unitPrice;
  final int quantity;
  final int lineTotal;

  /// Backend tính: đơn đã giao/hoàn thành và dòng này chưa có đánh giá.
  final bool canReview;

  /// Đánh giá đã có của chính khách; null khi chưa đánh giá.
  final int? reviewId;
  final int? myRating;
  final String? myComment;

  /// Admin đã ẩn → không mở form sửa.
  final bool myReviewHidden;

  factory OrderDetailItem.fromJson(Map<String, dynamic> j) => OrderDetailItem(
        id: j['id'] as int,
        productId: j['product_id'] as int?,
        name: j['name'] as String,
        image: j['image'] as String?,
        unit: j['unit'] as String?,
        unitPrice: j['unit_price'] as int,
        quantity: j['quantity'] as int,
        lineTotal: j['line_total'] as int,
        canReview: j['can_review'] as bool,
        reviewId: j['review_id'] as int?,
        myRating: j['my_rating'] as int?,
        myComment: j['my_comment'] as String?,
        myReviewHidden: j['my_review_hidden'] as bool,
      );
}

class OrderShipping {
  const OrderShipping({
    required this.receiverName,
    required this.receiverPhone,
    required this.address,
    required this.addressNote,
    required this.lat,
    required this.lng,
    required this.distanceKm,
  });

  final String receiverName;
  final String receiverPhone;
  final String address;
  final String? addressNote;
  final double? lat;
  final double? lng;
  final double? distanceKm;

  // PHP float nguyên (vd 3.0) có thể ra `3` trong JSON → đọc qua num.
  factory OrderShipping.fromJson(Map<String, dynamic> j) => OrderShipping(
        receiverName: j['receiver_name'] as String,
        receiverPhone: j['receiver_phone'] as String,
        address: j['address'] as String,
        addressNote: j['address_note'] as String?,
        lat: (j['lat'] as num?)?.toDouble(),
        lng: (j['lng'] as num?)?.toDouble(),
        distanceKm: (j['distance_km'] as num?)?.toDouble(),
      );
}

class OrderShipper {
  const OrderShipper({required this.name, required this.phone});

  final String name;

  /// `users.phone` có thể null → ẩn nút Gọi.
  final String? phone;

  factory OrderShipper.fromJson(Map<String, dynamic> j) =>
      OrderShipper(name: j['name'] as String, phone: j['phone'] as String?);
}

class OrderTimelineEntry {
  const OrderTimelineEntry({required this.status, required this.label, required this.at, required this.note});

  final String status;
  final String label;
  final DateTime at;
  final String? note;

  factory OrderTimelineEntry.fromJson(Map<String, dynamic> j) => OrderTimelineEntry(
        status: j['status'] as String,
        label: j['label'] as String,
        at: DateTime.parse(j['at'] as String),
        note: j['note'] as String?,
      );
}

/// Cờ hành động backend tính; app không tự suy từ trạng thái.
class OrderActions {
  const OrderActions({
    required this.canCancel,
    required this.canConfirmReceived,
    required this.canRequestSupport,
    required this.canPay,
    required this.showOtp,
  });

  final bool canCancel;
  final bool canConfirmReceived;
  final bool canRequestSupport;

  /// Không bảo đảm còn lượt: tạo URL vẫn có thể bị 409 `attempts_exceeded`.
  final bool canPay;
  final bool showOtp;

  factory OrderActions.fromJson(Map<String, dynamic> j) => OrderActions(
        canCancel: j['can_cancel'] as bool,
        canConfirmReceived: j['can_confirm_received'] as bool,
        canRequestSupport: j['can_request_support'] as bool,
        canPay: j['can_pay'] as bool,
        showOtp: j['show_otp'] as bool,
      );
}
