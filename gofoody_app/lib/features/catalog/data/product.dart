/// ProductCard: `sale_price` null khi KM không hiệu lực, `image_url` null khi chưa có ảnh.
class Product {
  const Product({
    required this.id,
    required this.name,
    required this.unit,
    required this.price,
    required this.salePrice,
    required this.currentPrice,
    required this.isOnSale,
    required this.imageUrl,
    required this.stock,
    required this.inStock,
    required this.avgRating,
    required this.isFavorite,
    required this.isAvailable,
  });

  final int id;
  final String name;
  final String? unit;
  final int price;
  final int? salePrice;
  final int currentPrice;
  final bool isOnSale;
  final String? imageUrl;
  final int stock;
  final bool inStock;
  final double avgRating;
  final bool isFavorite;
  final bool isAvailable;

  /// Mua được: còn bán và còn hàng (thẻ không mờ, có nút "+").
  bool get canBuy => isAvailable && inStock;

  /// Phần trăm giảm làm tròn, 0 khi không KM.
  int get discountPercent =>
      isOnSale && price > 0 ? ((price - currentPrice) * 100 / price).round() : 0;

  factory Product.fromJson(Map<String, dynamic> j) => Product(
        id: j['id'] as int,
        name: j['name'] as String,
        unit: j['unit'] as String?,
        price: j['price'] as int,
        salePrice: j['sale_price'] as int?,
        currentPrice: j['current_price'] as int,
        isOnSale: j['is_on_sale'] as bool,
        imageUrl: j['image_url'] as String?,
        stock: j['stock'] as int,
        inStock: j['in_stock'] as bool,
        avgRating: (j['avg_rating'] as num? ?? 0).toDouble(),
        isFavorite: j['is_favorite'] as bool? ?? false,
        isAvailable: j['is_available'] as bool? ?? true,
      );

  static List<Product> listFrom(Object? v) =>
      [for (final e in v as List) Product.fromJson(e as Map<String, dynamic>)];
}

/// `GET /products/{id}`: ProductCard + mô tả, danh mục, ảnh, HSD gần nhất, SP liên quan.
class ProductDetail {
  const ProductDetail({
    required this.card,
    required this.description,
    required this.categoryId,
    required this.categoryName,
    required this.saleEndAt,
    required this.images,
    required this.nearestExpDate,
    required this.reviewCount,
    this.ratingBreakdown,
    required this.related,
  });

  final Product card;
  final String? description;
  final int categoryId;
  final String categoryName;
  final DateTime? saleEndAt;
  final List<String> images;
  final DateTime? nearestExpDate;
  final int reviewCount;

  /// `rating_breakdown` {5..1 → số lượng}; null khi thiếu, sai kiểu hoặc tổng ≠ [reviewCount] → app không hiện phân bố.
  final Map<int, int>? ratingBreakdown;
  final List<Product> related;

  static Map<int, int>? _parseBreakdown(Object? raw, int total) {
    if (raw is! Map || total <= 0) return null;
    final out = <int, int>{};
    for (var level = 5; level >= 1; level--) {
      final v = raw['$level'];
      if (v is! int || v < 0) return null;
      out[level] = v;
    }
    return out.values.fold<int>(0, (a, b) => a + b) == total ? out : null;
  }

  factory ProductDetail.fromJson(Map<String, dynamic> j) {
    final category = j['category'] as Map<String, dynamic>;
    final saleEnd = j['sale_end_at'] as String?;
    final exp = j['nearest_exp_date'] as String?;
    final reviewCount = j['review_count'] as int? ?? 0;
    return ProductDetail(
      card: Product.fromJson(j),
      description: j['description'] as String?,
      categoryId: category['id'] as int,
      categoryName: category['name'] as String,
      saleEndAt: saleEnd == null ? null : DateTime.parse(saleEnd).toLocal(),
      images: [
        for (final i in j['images'] as List) (i as Map<String, dynamic>)['url'] as String,
      ],
      // Ngày thuần `Y-m-d`, không đổi múi giờ.
      nearestExpDate: exp == null ? null : DateTime.parse(exp),
      reviewCount: reviewCount,
      ratingBreakdown: _parseBreakdown(j['rating_breakdown'], reviewCount),
      related: Product.listFrom(j['related'] ?? const []),
    );
  }
}

/// `GET /categories` và `categories` trong `/home`.
class Category {
  const Category({required this.id, required this.name, required this.imageUrl, required this.productCount});

  final int id;
  final String name;
  final String? imageUrl;
  final int productCount;

  factory Category.fromJson(Map<String, dynamic> j) => Category(
        id: j['id'] as int,
        name: j['name'] as String,
        imageUrl: j['image_url'] as String?,
        productCount: j['product_count'] as int? ?? 0,
      );

  static List<Category> listFrom(Object? v) =>
      [for (final e in v as List) Category.fromJson(e as Map<String, dynamic>)];
}

/// Banner trang chủ: `target.type` ∈ category · product · on_sale · none.
class HomeBanner {
  const HomeBanner({
    required this.title,
    required this.subtitle,
    required this.imageUrl,
    required this.targetType,
    required this.targetId,
  });

  final String title;
  final String? subtitle;
  final String? imageUrl;
  final String targetType;
  final int? targetId;

  factory HomeBanner.fromJson(Map<String, dynamic> j) {
    final target = j['target'] as Map<String, dynamic>? ?? const {};
    return HomeBanner(
      title: j['title'] as String,
      subtitle: j['subtitle'] as String?,
      imageUrl: j['image_url'] as String?,
      targetType: target['type'] as String? ?? 'none',
      targetId: target['id'] as int?,
    );
  }
}

class HomeData {
  const HomeData({
    required this.banners,
    required this.categories,
    required this.onSale,
    required this.bestSellers,
    required this.newArrivals,
    this.forYou = const [],
  });

  final List<HomeBanner> banners;
  final List<Category> categories;
  final List<Product> onSale;
  final List<Product> bestSellers;
  final List<Product> newArrivals;

  /// Gợi ý cá nhân hóa: chỉ có khi gửi token customer; thiếu/null → rỗng (guest, staff, shipper).
  final List<Product> forYou;

  bool get hasProducts =>
      forYou.isNotEmpty || onSale.isNotEmpty || bestSellers.isNotEmpty || newArrivals.isNotEmpty;

  factory HomeData.fromJson(Map<String, dynamic> j) => HomeData(
        banners: [
          for (final e in j['banners'] as List? ?? const []) HomeBanner.fromJson(e as Map<String, dynamic>),
        ],
        categories: Category.listFrom(j['categories'] ?? const []),
        onSale: Product.listFrom(j['on_sale'] ?? const []),
        bestSellers: Product.listFrom(j['best_sellers'] ?? const []),
        newArrivals: Product.listFrom(j['new_arrivals'] ?? const []),
        forYou: Product.listFrom(j['for_you'] ?? const []),
      );
}
