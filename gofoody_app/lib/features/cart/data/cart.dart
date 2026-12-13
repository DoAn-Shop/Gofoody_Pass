import '../../catalog/data/product.dart';

/// Một dòng giỏ. Dòng ngừng bán: `lineTotal = 0`, `maxQuantity = 0`.
class CartLine {
  const CartLine({
    required this.id,
    required this.product,
    required this.quantity,
    required this.lineTotal,
    required this.isAvailable,
    required this.maxQuantity,
    required this.warning,
  });

  final int id;
  final Product product;
  final int quantity;
  final int lineTotal;
  final bool isAvailable;
  final int maxQuantity;
  final String? warning;

  /// Số lượng đang vượt tồn hiện tại (bấm "−" đặt thẳng về [maxQuantity]).
  bool get overStock => maxQuantity > 0 && quantity > maxQuantity;

  factory CartLine.fromJson(Map<String, dynamic> j) => CartLine(
        id: j['id'] as int,
        product: Product.fromJson(j['product'] as Map<String, dynamic>),
        quantity: j['quantity'] as int,
        lineTotal: j['line_total'] as int,
        isAvailable: j['is_available'] as bool,
        maxQuantity: j['max_quantity'] as int,
        warning: j['warning'] as String?,
      );
}

/// Một dòng `skipped` của `POST /cart/items/bulk`: `unavailable` | `line_limit` | `out_of_stock` (+ `available`).
class BulkSkip {
  const BulkSkip({required this.productId, required this.reason, this.available});

  final int productId;
  final String reason;
  final int? available;

  factory BulkSkip.fromJson(Map<String, dynamic> j) =>
      BulkSkip(productId: j['product_id'] as int, reason: j['reason'] as String, available: j['available'] as int?);
}

/// Kết quả bulk: backend thêm phần làm được, phần còn lại nằm trong [skipped], không tự giảm số lượng.
class BulkAddResult {
  const BulkAddResult({required this.addedIds, required this.skipped, required this.cart});

  final List<int> addedIds;
  final List<BulkSkip> skipped;
  final Cart cart;

  factory BulkAddResult.fromJson(Map<String, dynamic> j) => BulkAddResult(
        addedIds: [for (final e in j['added'] as List) (e as Map<String, dynamic>)['product_id'] as int],
        skipped: [for (final e in j['skipped'] as List) BulkSkip.fromJson(e as Map<String, dynamic>)],
        cart: Cart.fromJson(j['cart'] as Map<String, dynamic>),
      );
}

/// `GET /cart`: có `warning` ở bất kỳ dòng nào → `hasIssue`, app chặn đặt hàng.
class Cart {
  const Cart({required this.items, required this.subtotal, required this.itemCount, required this.hasIssue});

  final List<CartLine> items;
  final int subtotal;
  final int itemCount;
  final bool hasIssue;

  static const empty = Cart(items: [], subtotal: 0, itemCount: 0, hasIssue: false);

  bool get canCheckout => items.isNotEmpty && !hasIssue;

  factory Cart.fromJson(Map<String, dynamic> j) => Cart(
        items: [for (final e in j['items'] as List) CartLine.fromJson(e as Map<String, dynamic>)],
        subtotal: j['subtotal'] as int,
        itemCount: j['item_count'] as int,
        hasIssue: j['has_issue'] as bool,
      );
}
