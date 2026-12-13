/// Giá trị `sort` của `GET /products`.
enum ProductSort {
  relevance('relevance'),
  newest('newest'),
  priceAsc('price_asc'),
  priceDesc('price_desc'),
  bestSelling('best_selling'),
  rating('rating');

  const ProductSort(this.api);
  final String api;

  /// Không có/không hợp lệ → null (để server chọn mặc định).
  static ProductSort? tryParse(String? v) => values.where((s) => s.api == v).firstOrNull;
}

/// Bộ lọc màn tìm kiếm; dùng làm khóa family nên phải có ==.
/// Chip "Dưới 50k" = `max_price=50000` (chưa có ô nhập khoảng giá).
class ProductQuery {
  const ProductQuery({
    this.q = '',
    this.categoryId,
    this.onSale = false,
    this.inStock = true,
    this.under50k = false,
    this.sort,
  });

  static const under50kPrice = 50000;

  final String q;
  final int? categoryId;
  final bool onSale;
  final bool inStock;
  final bool under50k;

  /// null = người dùng chưa chọn → không gửi, server tự chọn.
  final ProductSort? sort;

  /// Thứ tự server thật sự dùng (giống `CatalogService`): mặc định relevance, không có từ khóa thì newest.
  ProductSort get effectiveSort {
    final s = sort ?? ProductSort.relevance;
    return s == ProductSort.relevance && q.trim().isEmpty ? ProductSort.newest : s;
  }

  ProductQuery copyWith({
    String? q,
    int? Function()? categoryId,
    bool? onSale,
    bool? inStock,
    bool? under50k,
    ProductSort? sort,
  }) =>
      ProductQuery(
        q: q ?? this.q,
        categoryId: categoryId != null ? categoryId() : this.categoryId,
        onSale: onSale ?? this.onSale,
        inStock: inStock ?? this.inStock,
        under50k: under50k ?? this.under50k,
        sort: sort ?? this.sort,
      );

  /// Tham số gửi API; bỏ khóa trống để URL gọn và đúng mặc định backend.
  Map<String, dynamic> toApiParams({required int page, required int perPage}) => {
        if (q.trim().isNotEmpty) 'q': q.trim(),
        'category_id': ?categoryId,
        if (onSale) 'on_sale': 1,
        if (!inStock) 'in_stock': 0,
        if (under50k) 'max_price': under50kPrice,
        'sort': ?sort?.api,
        'page': page,
        'per_page': perPage,
      };

  /// Query của route `/search` (banner, danh mục, "Xem thêm" mở sẵn bộ lọc).
  Map<String, String> toRouteParams() => {
        if (q.isNotEmpty) 'q': q,
        if (categoryId != null) 'category_id': '$categoryId',
        if (onSale) 'on_sale': '1',
        'sort': ?sort?.api,
      };

  factory ProductQuery.fromRouteParams(Map<String, String> p) => ProductQuery(
        q: p['q'] ?? '',
        categoryId: int.tryParse(p['category_id'] ?? ''),
        onSale: p['on_sale'] == '1',
        sort: ProductSort.tryParse(p['sort']),
      );

  (String, int?, bool, bool, bool, ProductSort?) get _key =>
      (q.trim(), categoryId, onSale, inStock, under50k, sort);

  @override
  bool operator ==(Object other) => other is ProductQuery && other._key == _key;

  @override
  int get hashCode => _key.hashCode;
}
