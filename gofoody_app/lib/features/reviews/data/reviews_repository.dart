import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/api_response.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;

/// Một đánh giá công khai (`GET /products/{id}/reviews`, ReviewController::index). Backend đã bỏ review bị ẩn.
class ProductReview {
  const ProductReview({
    required this.id,
    required this.userName,
    required this.rating,
    required this.comment,
    required this.createdAt,
    required this.edited,
    required this.isMine,
  });

  final int id;
  final String? userName;
  final int rating;
  final String? comment;
  final DateTime createdAt;
  final bool edited;

  /// Có token và là đánh giá của chính mình → không hiện nút Báo cáo.
  final bool isMine;

  factory ProductReview.fromJson(Map<String, dynamic> j) => ProductReview(
    id: j['id'] as int,
    userName: j['user_name'] as String?,
    rating: j['rating'] as int,
    comment: j['comment'] as String?,
    createdAt: DateTime.parse(j['created_at'] as String),
    edited: j['edited'] as bool,
    isMine: j['is_mine'] as bool,
  );
}

/// Một trang 10 đánh giá kèm `meta {current_page, last_page}`.
class ReviewPage {
  const ReviewPage({required this.items, required this.page, required this.lastPage});

  final List<ProductReview> items;
  final int page;
  final int lastPage;

  factory ReviewPage.fromResponse(ApiResponse res) {
    final meta = res.meta ?? const {};
    return ReviewPage(
      items: [for (final j in res.dataList) ProductReview.fromJson(j)],
      page: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
    );
  }
}

/// Đánh giá sản phẩm. Chủ thể luôn là token; app chỉ gửi order_item_id/rating/comment, quyền do backend kiểm.
class ReviewsRepository {
  ReviewsRepository(this._api);

  final ApiClient _api;

  /// SP ẩn/xóa → 404 NOT_FOUND.
  /// [ticket]: `is_mine` phụ thuộc người xem → trang sau gửi bằng vé của phiên đã tải trang đầu.
  Future<ReviewPage> productReviews(int productId, {int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/products/$productId/reviews', query: {'page': page}, ticket: ticket);
    return parseOrThrow(() => ReviewPage.fromResponse(res));
  }

  /// 403 REVIEW_NOT_ALLOWED (không thuộc khách/đơn chưa giao), 409 ALREADY_REVIEWED, 429.
  /// [ticket] = phiên lúc mở dialog; phiên đổi trước khi gửi → bị chặn (không gửi bằng credential phiên mới).
  Future<void> create({required int orderItemId, required int rating, String? comment, SessionTicket? ticket}) =>
      _api.post('/reviews', data: {'order_item_id': orderItemId, 'rating': rating, 'comment': comment}, ticket: ticket);

  /// Ghi đè cả rating và comment. Admin đã ẩn → 403 REVIEW_NOT_ALLOWED; không phải của mình → 404.
  Future<void> update(int reviewId, {required int rating, String? comment, SessionTicket? ticket}) =>
      _api.put('/reviews/$reviewId', data: {'rating': rating, 'comment': comment}, ticket: ticket);

  /// 404 (đã ẩn/không có), 403 (của chính mình), 409 ALREADY_REPORTED, 429.
  Future<void> report(int reviewId, {required String reason, String? detail, SessionTicket? ticket}) =>
      _api.post('/reviews/$reviewId/report', data: {'reason': reason, 'detail': detail}, ticket: ticket);
}

final reviewsRepositoryProvider = Provider<ReviewsRepository>((ref) => ReviewsRepository(ref.watch(apiClientProvider)));
