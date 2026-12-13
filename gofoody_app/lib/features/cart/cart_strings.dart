import '../../core/utils/money.dart';
import '../../core/l10n/tr.dart';

/// Chuỗi feature giỏ hàng.
abstract final class CartStrings {
  static Tr title(int lines) => Tr(lines == 0 ? 'Giỏ hàng' : 'Giỏ hàng ($lines)', lines == 0 ? 'Cart' : 'Cart ($lines)');
  static const empty = Tr('Giỏ hàng đang trống', 'Your cart is empty');
  static const emptyHint = Tr('Thêm vài món ngon để bắt đầu nhé.', 'Add a few tasty items to get started.');
  static const shopNow = Tr('Đi chợ ngay', 'Start shopping');

  // Thêm vào giỏ
  static const added = Tr('Đã thêm vào giỏ', 'Added to cart');
  static const viewCart = Tr('Xem giỏ', 'View cart');
  static Tr addWithPrice(int amount) => Tr('Thêm vào giỏ · ${formatVnd(amount)}', 'Add to cart · ${formatVnd(amount)}');
  static const soldOutNow = Tr('Sản phẩm đã hết hàng', 'This product is sold out');
  static Tr onlyLeft(int n) => Tr('Chỉ còn $n sản phẩm trong kho', n == 1 ? 'Only 1 item left in stock' : 'Only $n items left in stock');

  // Dòng giỏ
  static Tr remove(String name) => Tr('Xóa $name khỏi giỏ', 'Remove $name from cart');

  // Thanh đặt hàng
  static const subtotal = Tr('Tạm tính', 'Subtotal');
  static const feeNote = Tr('Phí giao và giảm giá tính ở bước tiếp theo.', 'Delivery fee and discounts are calculated in the next step.');
  static const fixIssues = Tr('Sửa các dòng có cảnh báo để đặt hàng.', 'Fix the items with warnings to place your order.');
  static const checkout = Tr('Tiến hành đặt hàng', 'Proceed to checkout');
  static Tr freeShipMore(int amount) => Tr('Mua thêm ${formatVnd(amount)} để được miễn phí giao hàng.', 'Buy ${formatVnd(amount)} more to get free delivery.');
  static const freeShipReached = Tr('Đơn của bạn đủ điều kiện miễn phí giao hàng.', 'Your order qualifies for free delivery.');
}
