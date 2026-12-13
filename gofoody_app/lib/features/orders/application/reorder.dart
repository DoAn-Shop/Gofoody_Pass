import '../data/order_detail.dart';

/// Trạng thái kết thúc mới được mua lại (khớp enum OrderStatus backend).
const reorderStatuses = {'delivered', 'completed', 'cancelled', 'payment_failed'};

/// Giới hạn của BulkAddCartItemsRequest (số dòng một request, quantity một dòng).
const reorderMaxLines = 20;
const reorderMaxQuantity = 99;

/// Các dòng của đơn cũ đã gộp theo product_id (giữ thứ tự trong đơn), sẵn để gửi bulk.
class ReorderPlan {
  ReorderPlan._(this.quantities, this.names, this.missing);

  factory ReorderPlan.of(List<OrderDetailItem> items) {
    final quantities = <int, int>{};
    final names = <int, String>{};
    final missing = <String>[];
    for (final i in items) {
      final id = i.productId;
      if (id == null) {
        missing.add(i.name); // sản phẩm đã bị xóa
        continue;
      }
      quantities[id] = (quantities[id] ?? 0) + i.quantity;
      names.putIfAbsent(id, () => i.name);
    }
    return ReorderPlan._(quantities, names, missing);
  }

  final Map<int, int> quantities;
  final Map<int, String> names;
  final List<String> missing;

  bool get isEmpty => quantities.isEmpty;
  bool get tooManyLines => quantities.length > reorderMaxLines;

  /// Tên dòng đầu tiên có tổng quantity vượt 99, null nếu không có.
  String? get overLimitName {
    for (final e in quantities.entries) {
      if (e.value > reorderMaxQuantity) return names[e.key];
    }
    return null;
  }
}
