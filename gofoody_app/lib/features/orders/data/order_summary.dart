import '../../../core/network/api_response.dart';
import '../../../core/l10n/tr.dart';
import '../orders_strings.dart';

/// 5 tab danh sách đơn; [query] là giá trị `status` gửi lên `GET /orders`. Không có tab "Tất cả".
enum OrderTab {
  pendingPayment('pending_payment', OrderStrings.tabPendingPayment),
  processing('processing', OrderStrings.tabProcessing),
  shipping('shipping', OrderStrings.tabShipping),
  completed('completed', OrderStrings.tabCompleted),
  // Bộ lọc chồng lên shipping/completed (đơn delivered/completed còn dòng chưa đánh giá), không phải
  // nhóm trạng thái → [ofStatus] không bao giờ trả tab này.
  toReview('to_review', OrderStrings.tabToReview),
  cancelled('cancelled', OrderStrings.tabCancelled);

  const OrderTab(this.query, this.label);

  final String query;
  final Tr label;

  /// `?tab=` lạ hoặc thiếu → tab đầu.
  static OrderTab fromQuery(String? q) => values.firstWhere((t) => t.query == q, orElse: () => pendingPayment);

  /// Tab chứa trạng thái đơn, khớp `OrderStatus::group()` ở backend; trạng thái lạ → null (không đoán).
  static OrderTab? ofStatus(String status) => switch (status) {
        'pending_payment' => pendingPayment,
        'pending_confirmation' || 'confirmed' || 'preparing' || 'ready_for_delivery' || 'assigned_to_shipper' =>
          processing,
        'shipper_received' || 'delivering' || 'delivered' || 'delivery_failed' || 'redelivery_requested' => shipping,
        'completed' => completed,
        'cancelled' || 'payment_failed' => cancelled,
        _ => null,
      };
}

/// Một dòng `OrderListResource`; tiền là số nguyên VND do backend tính.
class OrderSummary {
  const OrderSummary({
    required this.id,
    required this.code,
    required this.status,
    required this.statusLabel,
    required this.paymentMethod,
    required this.paymentStatus,
    required this.total,
    required this.itemCount,
    required this.firstItemImage,
    required this.reservedUntil,
    required this.createdAt,
  });

  final int id;
  final String code;
  final String status;
  final String statusLabel;
  final String paymentMethod;
  final String paymentStatus;
  final int total;
  final int itemCount;
  final String? firstItemImage;
  final DateTime? reservedUntil;
  final DateTime createdAt;

  /// Đơn VNPay còn giữ hàng chờ thanh toán → thẻ hiện đếm ngược.
  bool get showsCountdown => status == OrderTab.pendingPayment.query && reservedUntil != null;

  factory OrderSummary.fromJson(Map<String, dynamic> j) {
    final reserved = j['reserved_until'] as String?;
    return OrderSummary(
      id: j['id'] as int,
      code: j['code'] as String,
      status: j['status'] as String,
      statusLabel: j['status_label'] as String,
      paymentMethod: j['payment_method'] as String,
      paymentStatus: j['payment_status'] as String,
      total: j['total'] as int,
      itemCount: j['item_count'] as int,
      firstItemImage: j['first_item_image'] as String?,
      reservedUntil: reserved == null ? null : DateTime.parse(reserved),
      createdAt: DateTime.parse(j['created_at'] as String),
    );
  }

  static List<OrderSummary> listFrom(Object? v) =>
      [for (final e in v as List) OrderSummary.fromJson(e as Map<String, dynamic>)];
}

/// Một trang đơn kèm `meta {current_page, last_page, total}`.
class OrderPage {
  const OrderPage({required this.items, required this.page, required this.lastPage, required this.total});

  final List<OrderSummary> items;
  final int page;
  final int lastPage;
  final int total;

  factory OrderPage.fromResponse(ApiResponse res) {
    final meta = res.meta ?? const {};
    return OrderPage(
      items: OrderSummary.listFrom(res.dataList),
      page: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
      total: meta['total'] as int? ?? 0,
    );
  }
}
