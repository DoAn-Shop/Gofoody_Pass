import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/order_summary.dart';
import '../data/orders_repository.dart';

class OrderListState {
  const OrderListState({
    required this.items,
    required this.page,
    required this.lastPage,
    required this.total,
    this.loadingMore = false,
    this.loadMoreError,
  });

  static const empty = OrderListState(items: [], page: 1, lastPage: 1, total: 0);

  final List<OrderSummary> items;
  final int page;
  final int lastPage;
  final int total;
  final bool loadingMore;

  /// Lỗi khi tải trang tiếp: giữ danh sách cũ, cuối danh sách có nút "Thử lại".
  final Object? loadMoreError;

  bool get hasMore => page < lastPage;
}

/// Danh sách đơn một tab, phân trang như [ProductListController]; mỗi tab một provider riêng.
class OrderListController extends AsyncNotifier<OrderListState> {
  OrderListController(this.tab);

  final OrderTab tab;

  /// Phiên mà danh sách đang hiện thuộc về.
  SessionTicket? _ticket;

  @override
  Future<OrderListState> build() async {
    // Đổi tài khoản/đăng xuất/cùng tài khoản đăng nhập lại → build lại, không giữ đơn của phiên trước.
    final viewer = ref.watch(viewerIdProvider);
    final repo = ref.watch(ordersRepositoryProvider);
    _ticket = null;
    final t = _ticket = await ref.sessionTicket();
    if (viewer == null) return OrderListState.empty;
    final p = await repo.list(tab, ticket: t);
    return OrderListState(items: p.items, page: p.page, lastPage: p.lastPage, total: p.total);
  }

  Future<void> loadMore() async {
    final s = state.value;
    final t = _ticket;
    if (s == null || state.isLoading || !s.hasMore || s.loadingMore || !ref.isLive(t)) return;
    final pending = OrderListState(
        items: s.items, page: s.page, lastPage: s.lastPage, total: s.total, loadingMore: true);
    state = AsyncData(pending);
    // Đang làm mới/đổi phiên/đã hủy trong lúc chờ → bỏ trang cũ, tránh nối lẫn hai lần tải hoặc hai phiên.
    bool stale() => !ref.isLive(t) || state.isLoading || !identical(state.value, pending);
    try {
      final p = await ref.read(ordersRepositoryProvider).list(tab, page: s.page + 1, ticket: t);
      if (stale()) return;
      // Có đơn mới chen vào đầu danh sách giữa hai lần tải → trang sau lặp lại đơn đã có.
      final seen = {for (final o in s.items) o.id};
      state = AsyncData(OrderListState(
          items: [...s.items, ...p.items.where((o) => seen.add(o.id))],
          page: p.page,
          lastPage: p.lastPage,
          total: p.total));
    } catch (e) {
      if (stale()) return;
      state = AsyncData(OrderListState(
          items: s.items, page: s.page, lastPage: s.lastPage, total: s.total, loadMoreError: e));
    }
  }
}

final orderListProvider =
    AsyncNotifierProvider.autoDispose.family<OrderListController, OrderListState, OrderTab>(OrderListController.new,
        retry: networkReadRetry);
