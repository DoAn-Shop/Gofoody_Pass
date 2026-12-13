import '../../core/l10n/tr.dart';

abstract final class HomeStrings {
  static const title = 'GoFoody';

  // Nút trên banner, chỉ hiện khi banner có đích hợp lệ.
  static const bannerCategory = Tr('Xem danh mục', 'Browse');
  static const bannerProduct = Tr('Xem sản phẩm', 'View product');
  static const bannerOnSale = Tr('Xem ưu đãi', 'See deals');
  static const bannerPage = Tr('Banner {i} trên {n}', 'Banner {i} of {n}');
}
