import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/reviews_repository.dart';

class ProductReviewsState {
  const ProductReviewsState({
    required this.items,
    required this.page,
    required this.lastPage,
    this.loadingMore = false,
    this.loadMoreError,
  });

  final List<ProductReview> items;
  final int page;
  final int lastPage;
  final bool loadingMore;

  /// Lỗi trang tiếp: giữ danh sách cũ, hiện nút "Thử lại" thay cho "Xem thêm".
  final Object? loadMoreError;

  bool get hasMore => page < lastPage;

  ProductReviewsState copyWith({bool loadingMore = false, Object? loadMoreError}) => ProductReviewsState(
    items: items,
    page: page,
    lastPage: lastPage,
    loadingMore: loadingMore,
    loadMoreError: loadMoreError,
  );
}

/// Đánh giá của một SP, 10/trang. Theo dõi người xem để `is_mine` đúng sau đăng nhập/đăng xuất.
/// Cùng cách chống nối lẫn trang như `ProductListController`.
class ProductReviewsController extends AsyncNotifier<ProductReviewsState> {
  ProductReviewsController(this.productId);

  final int productId;

  /// Phiên mà danh sách (`is_mine`) thuộc về.
  SessionTicket? _ticket;

  @override
  Future<ProductReviewsState> build() async {
    ref.watch(viewerIdProvider);
    final repo = ref.watch(reviewsRepositoryProvider);
    _ticket = null;
    final t = _ticket = await ref.sessionTicket();
    final p = await repo.productReviews(productId, ticket: t);
    return ProductReviewsState(items: p.items, page: p.page, lastPage: p.lastPage);
  }

  Future<void> loadMore() async {
    final s = state.value;
    final t = _ticket;
    if (s == null || state.isLoading || !s.hasMore || s.loadingMore || !ref.isLive(t)) return;
    final pending = s.copyWith(loadingMore: true);
    state = AsyncData(pending);
    bool stale() => !ref.isLive(t) || !identical(state.value, pending);
    try {
      final p = await ref.read(reviewsRepositoryProvider).productReviews(productId, page: s.page + 1, ticket: t);
      if (stale()) return;
      state = AsyncData(ProductReviewsState(items: [...s.items, ...p.items], page: p.page, lastPage: p.lastPage));
    } catch (e) {
      if (stale()) return;
      state = AsyncData(s.copyWith(loadMoreError: e));
    }
  }
}

final productReviewsProvider = AsyncNotifierProvider.autoDispose
    .family<ProductReviewsController, ProductReviewsState, int>(ProductReviewsController.new,
        retry: networkReadRetry);
