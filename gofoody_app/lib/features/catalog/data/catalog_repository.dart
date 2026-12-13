import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/api_response.dart';
import '../../../core/session/session_coordinator.dart';
import 'product.dart';
import 'product_query.dart';

/// Một trang ProductCard kèm `meta {current_page, last_page, total}`.
class ProductPage {
  const ProductPage({required this.items, required this.page, required this.lastPage, required this.total});

  final List<Product> items;
  final int page;
  final int lastPage;
  final int total;

  bool get hasMore => page < lastPage;

  factory ProductPage.fromResponse(ApiResponse res) {
    final meta = res.meta ?? const {};
    return ProductPage(
      items: Product.listFrom(res.dataList),
      page: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
      total: meta['total'] as int? ?? 0,
    );
  }
}

/// JSON sai dạng → [ApiException.parse] (màn hình hiện ErrorView thay vì crash).
T parseOrThrow<T>(T Function() parse) {
  try {
    return parse();
  } on TypeError {
    throw ApiException.parse();
  } on FormatException {
    throw ApiException.parse(); // DateTime.parse ngày sai định dạng
  } on ArgumentError {
    throw ApiException.parse();
  }
}

class CatalogRepository {
  CatalogRepository(this._api);

  final ApiClient _api;

  static const perPage = 20;

  Future<HomeData> home({SessionTicket? ticket}) async {
    final res = await _api.get('/home', ticket: ticket);
    return parseOrThrow(() => HomeData.fromJson(res.dataMap));
  }

  Future<List<Category>> categories() async {
    final res = await _api.get('/categories');
    return parseOrThrow(() => Category.listFrom(res.dataList));
  }

  // [ticket]: `is_favorite` trong thẻ SP phụ thuộc người xem → trang sau/tim gửi bằng vé của phiên đã
  // tải trang đầu; phiên đổi → bị chặn.
  Future<ProductPage> products(ProductQuery query, {int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/products', query: query.toApiParams(page: page, perPage: perPage), ticket: ticket);
    return parseOrThrow(() => ProductPage.fromResponse(res));
  }

  Future<ProductDetail> product(int id, {SessionTicket? ticket}) async {
    final res = await _api.get('/products/$id', ticket: ticket);
    return parseOrThrow(() => ProductDetail.fromJson(res.dataMap));
  }

  /// `GET /favorites`: 20/trang, mới thêm trước.
  Future<ProductPage> favorites({int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/favorites', query: {'page': page}, ticket: ticket);
    return parseOrThrow(() => ProductPage.fromResponse(res));
  }

  /// POST thêm / DELETE bỏ; cả hai idempotent nên gửi lại không sao.
  Future<void> setFavorite(int productId, bool favorite, {SessionTicket? ticket}) => favorite
      ? _api.post('/favorites/$productId', ticket: ticket)
      : _api.delete('/favorites/$productId', ticket: ticket);
}

final catalogRepositoryProvider =
    Provider<CatalogRepository>((ref) => CatalogRepository(ref.watch(apiClientProvider)));
