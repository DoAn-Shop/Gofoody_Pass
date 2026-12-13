import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../data/catalog_repository.dart';
import '../data/product.dart';
import '../data/product_query.dart';
import 'catalog_providers.dart';

class ProductListState {
  const ProductListState({
    required this.items,
    required this.page,
    required this.lastPage,
    required this.total,
    this.loadingMore = false,
    this.loadMoreError,
  });

  final List<Product> items;
  final int page;
  final int lastPage;
  final int total;
  final bool loadingMore;

  /// Lỗi khi tải trang tiếp: giữ danh sách cũ, cuối danh sách có nút "Thử lại".
  final Object? loadMoreError;

  bool get hasMore => page < lastPage;
}

/// Danh sách SP có phân trang theo [ProductQuery]: trang 1 là state chính, cuộn gần cuối gọi [loadMore].
class ProductListController extends AsyncNotifier<ProductListState> {
  ProductListController(this.query);

  final ProductQuery query;

  /// Nguồn của một trang; [FavoriteListController] đổi sang `/favorites`.
  Future<ProductPage> fetch(CatalogRepository repo, int page, SessionTicket ticket) =>
      repo.products(query, page: page, ticket: ticket);

  /// Phiên mà danh sách đang hiện thuộc về (`is_favorite`, `/favorites` phụ thuộc người xem).
  SessionTicket? _ticket;

  @override
  Future<ProductListState> build() async {
    ref.watch(viewerIdProvider);
    final repo = ref.watch(catalogRepositoryProvider);
    _ticket = null;
    final t = _ticket = await ref.sessionTicket(); // dựng lại khi thế hệ đổi (kể cả cùng tài khoản đăng nhập lại)
    final p = await fetch(repo, 1, t);
    return ProductListState(items: p.items, page: p.page, lastPage: p.lastPage, total: p.total);
  }

  Future<void> loadMore() async {
    final s = state.value;
    final t = _ticket;
    if (s == null || state.isLoading || !s.hasMore || s.loadingMore || !ref.isLive(t)) return;
    final pending = ProductListState(
        items: s.items, page: s.page, lastPage: s.lastPage, total: s.total, loadingMore: true);
    state = AsyncData(pending);
    // Đã làm mới/hủy/đổi phiên trong lúc chờ → bỏ trang cũ, tránh nối lẫn hai lần tải hoặc hai phiên.
    bool stale() => !ref.isLive(t) || !identical(state.value, pending);
    try {
      final p = await fetch(ref.read(catalogRepositoryProvider), s.page + 1, t!);
      if (stale()) return;
      state = AsyncData(ProductListState(
          items: [...s.items, ...p.items], page: p.page, lastPage: p.lastPage, total: p.total));
    } catch (e) {
      if (stale()) return;
      state = AsyncData(ProductListState(
          items: s.items, page: s.page, lastPage: s.lastPage, total: s.total, loadMoreError: e));
    }
  }
}

final productListProvider = AsyncNotifierProvider.autoDispose
    .family<ProductListController, ProductListState, ProductQuery>(ProductListController.new,
        retry: networkReadRetry);

/// Màn Yêu thích: cùng logic phân trang, nguồn `GET /favorites`.
class FavoriteListController extends ProductListController {
  FavoriteListController() : super(const ProductQuery());

  @override
  Future<ProductPage> fetch(CatalogRepository repo, int page, SessionTicket ticket) =>
      repo.favorites(page: page, ticket: ticket);
}

final favoriteListProvider =
    AsyncNotifierProvider.autoDispose<FavoriteListController, ProductListState>(FavoriteListController.new,
        retry: networkReadRetry);
