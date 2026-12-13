import 'data/product_query.dart';

/// Đường dẫn catalog (giống `AuthRoutes`, để feature không phải import router).
abstract final class CatalogRoutes {
  static const search = '/search';
  static const categories = '/categories';
  static const productPattern = '/products/:id';
  static const favorites = '/me/favorites'; // dưới /me → cần đăng nhập (AuthRoutes.protected)

  /// `extra` của /search khi mở để xem danh sách (vd. "Xem thêm"), không bật bàn phím. Không có extra
  /// (ô tìm kiếm, AI, deep link) → giữ mặc định: chưa lọc gì thì bật bàn phím.
  static const browseExtra = 'browse';

  static String product(int id) => '/products/$id';

  static String searchWith(ProductQuery q) {
    final params = q.toRouteParams();
    return params.isEmpty ? search : Uri(path: search, queryParameters: params).toString();
  }
}
