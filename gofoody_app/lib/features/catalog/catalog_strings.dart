import 'data/product_query.dart';
import '../../core/l10n/tr.dart';

/// Chuỗi feature catalog.
abstract final class CatalogStrings {
  // Thẻ SP
  static const soldOut = Tr('Hết hàng', 'Sold out');
  static const unavailable = Tr('Ngừng bán', 'Discontinued');
  static String discount(int percent) => '-$percent%';
  static Tr addToCartLabel(String name) => Tr('Thêm $name vào giỏ', 'Add $name to cart');
  static const favorite = Tr('Thêm vào yêu thích', 'Add to favorites');
  static const unfavorite = Tr('Bỏ yêu thích', 'Remove from favorites');

  // Chi tiết SP
  static const productNotFound = Tr('Sản phẩm không còn bán', 'Product no longer available');
  static const productNotFoundHint = Tr('Sản phẩm đã bị ẩn hoặc xóa.', 'This product has been hidden or removed.');
  static const backHome = Tr('Về trang chủ', 'Back to home');
  static const description = Tr('Mô tả', 'Description');
  static const related = Tr('Sản phẩm liên quan', 'Related products');
  static const noReviews = Tr('Chưa có đánh giá', 'No reviews yet');
  static Tr saleUntil(String date) => Tr('KM đến $date', 'Sale until $date');
  static Tr stockLeft(int n, String? unit) => Tr('Còn $n ${unit ?? 'sản phẩm'}', '$n ${unit ?? (n == 1 ? 'item' : 'items')} left');
  static Tr expiry(String date) => Tr('HSD gần nhất: $date', 'Nearest expiry: $date');
  // Icon sao do RatingStars vẽ, chuỗi chỉ còn điểm + số lượng.
  static Tr rating(String avg, int count) => Tr('$avg ($count đánh giá)', '$avg ($count ${count == 1 ? 'review' : 'reviews'})');
  static String imageIndex(int i, int n) => '$i/$n';

  // Yêu thích
  static const favoritesTitle = Tr('Yêu thích', 'Favorites');
  static const favoritesEmpty = Tr('Chưa có sản phẩm yêu thích', 'No favorite products yet');
  static const favoritesEmptyHint = Tr('Bấm biểu tượng trái tim trên sản phẩm để lưu lại.', 'Tap the heart on a product to save it.');

  // Trang chủ
  static const searchHint = Tr('Tìm kiếm món...', 'Search for products...');

  // Lịch sử tìm kiếm
  static const recentSearches = Tr('Tìm kiếm gần đây', 'Recent searches');
  static const noRecentSearches = Tr('Chưa có lịch sử tìm kiếm', 'No recent searches');
  static const clearAllHistory = Tr('Xóa tất cả', 'Clear all');
  static const clearHistoryTitle = Tr('Xóa lịch sử tìm kiếm?', 'Clear search history?');
  static const clearHistoryMessage = Tr(
    'Lịch sử tìm kiếm của bạn trên thiết bị này sẽ bị xóa.',
    'Your search history on this device will be cleared.',
  );
  static const cancel = Tr('Hủy', 'Cancel');
  static const removeSearchTerm = Tr('Xóa từ khóa {term}', 'Remove search term: {term}'); // nhãn riêng từng dòng
  static const historyDeleteFailed = Tr(
    'Chưa xóa được lịch sử trên thiết bị. Vui lòng thử lại.',
    'Could not clear history on this device. Please try again.',
  );
  static const categories = Tr('Danh mục', 'Categories');
  static const seeAllCategories = Tr('Tất cả', 'All');
  static const seeMore = Tr('Xem thêm', 'See more');
  static const forYou = Tr('Gợi ý cho bạn', 'Recommended for you');
  static const onSale = Tr('Đang giảm giá', 'On sale');
  static const bestSellers = Tr('Bán chạy', 'Best sellers');
  static const newArrivals = Tr('Hàng mới về', 'New arrivals');
  static const homeEmpty = Tr('Cửa hàng chưa có sản phẩm', 'The store has no products yet');
  static const homeEmptyHint = Tr('Quay lại sau nhé, hàng mới đang được cập nhật.', 'Please check back later, new items are on the way.');

  // Danh mục
  static const categoriesEmpty = Tr('Chưa có danh mục', 'No categories yet');
  static Tr productCount(int n) => Tr('$n sản phẩm', n == 1 ? '1 product' : '$n products');

  // Tìm kiếm & lọc
  static const searchTitle = Tr('Tìm kiếm', 'Search');
  static const clearSearch = Tr('Xóa từ khóa', 'Clear search');
  static const chipInStock = Tr('Còn hàng', 'In stock');
  static const chipOnSale = Tr('Đang giảm', 'On sale');
  static const chipUnder50k = Tr('Dưới 50k', 'Under 50k');
  static const chipCategory = Tr('Danh mục', 'Category'); // chip chỉ chọn danh mục
  static const clearFilters = Tr('Xóa bộ lọc', 'Clear filters');
  static const allCategories = Tr('Tất cả danh mục', 'All categories');
  static const searchAllCategories = Tr('Tìm trong tất cả danh mục', 'Search all categories');
  static Tr removeCategory(String name) => Tr('Bỏ lọc $name', 'Remove filter $name');
  static const sortLabel = Tr('Sắp xếp', 'Sort');
  static Tr resultCount(int n, String q) => Tr(q.isEmpty ? '$n sản phẩm' : '$n kết quả cho “$q”', q.isEmpty ? (n == 1 ? '1 product' : '$n products') : (n == 1 ? '1 result for “$q”' : '$n results for “$q”'));
  static const searchEmpty = Tr('Không tìm thấy sản phẩm', 'No products found');
  static const searchEmptyHint = Tr('Thử từ khóa khác hoặc bỏ bớt bộ lọc.', 'Try another keyword or remove some filters.');
  static const loadMoreFailed = Tr('Không tải thêm được.', 'Could not load more.');

  static const sortNames = {
    ProductSort.relevance: Tr('Liên quan', 'Relevance'),
    ProductSort.newest: Tr('Mới nhất', 'Newest'),
    ProductSort.bestSelling: Tr('Bán chạy', 'Best selling'),
    ProductSort.priceAsc: Tr('Giá thấp → cao', 'Price: low → high'),
    ProductSort.priceDesc: Tr('Giá cao → thấp', 'Price: high → low'),
    ProductSort.rating: Tr('Đánh giá cao', 'Top rated'),
  };
}
