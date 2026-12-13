import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/shipper_order.dart';
import '../data/shipper_repository.dart';

class ShipperOrdersState {
  const ShipperOrdersState({
    required this.items,
    required this.page,
    required this.lastPage,
    this.loadingMore = false,
    this.loadMoreError,
  });

  static const empty = ShipperOrdersState(items: [], page: 1, lastPage: 1);

  final List<ShipperOrderSummary> items;
  final int page;
  final int lastPage;
  final bool loadingMore;

  /// Lỗi khi tải trang tiếp: giữ danh sách cũ, cuối danh sách có nút "Thử lại".
  final Object? loadMoreError;

  bool get hasMore => page < lastPage;
}

/// Danh sách đơn shipper một tab, phân trang như [OrderListController]; mỗi tab một provider riêng.
class ShipperOrdersController extends AsyncNotifier<ShipperOrdersState> {
  ShipperOrdersController(this.tab);

  final ShipperTab tab;

  /// Vé phiên của lần build hiện tại (đơn được phân công là của người dùng đó).
  SessionTicket? _ticket;

  @override
  Future<ShipperOrdersState> build() async {
    _ticket = null;
    // Đổi tài khoản/đăng xuất → build lại, không giữ đơn của người trước.
    if (ref.watch(viewerIdProvider) == null) return ShipperOrdersState.empty;
    final repo = ref.watch(shipperRepositoryProvider);
    final t = _ticket = await ref.sessionTicket(); // theo thế hệ: cùng tài khoản đăng nhập lại cũng tải lại
    final p = await repo.list(tab, ticket: t);
    return ShipperOrdersState(items: p.items, page: p.page, lastPage: p.lastPage);
  }

  Future<void> loadMore() async {
    final s = state.ownedValue;
    final t = _ticket;
    if (s == null || t == null || !ref.isLive(t) || !s.hasMore || s.loadingMore) return;
    final pending = ShipperOrdersState(items: s.items, page: s.page, lastPage: s.lastPage, loadingMore: true);
    state = AsyncData(pending);
    // Đang làm mới/đổi người xem/đã hủy trong lúc chờ → bỏ trang cũ, tránh nối lẫn hai lần tải.
    bool stale() => !ref.isLive(t) || state.isLoading || !identical(state.value, pending);
    try {
      final p = await ref.read(shipperRepositoryProvider).list(tab, page: s.page + 1, ticket: t);
      if (stale()) return;
      // Đơn đổi tab giữa hai lần tải làm lệch trang → bỏ đơn đã có.
      final seen = {for (final o in s.items) o.id};
      state = AsyncData(ShipperOrdersState(
          items: [...s.items, ...p.items.where((o) => seen.add(o.id))], page: p.page, lastPage: p.lastPage));
    } catch (e) {
      if (stale()) return;
      state = AsyncData(ShipperOrdersState(items: s.items, page: s.page, lastPage: s.lastPage, loadMoreError: e));
    }
  }
}

/// Chỉ mất kết nối mới tự thử lại 1 lần ([networkReadRetry]).
final shipperOrdersProvider = AsyncNotifierProvider.autoDispose
    .family<ShipperOrdersController, ShipperOrdersState, ShipperTab>(ShipperOrdersController.new,
        retry: networkReadRetry);

/// Chi tiết một đơn shipper. POST chuyển trạng thái trả về chi tiết mới → [apply], không GET thêm.
class ShipperOrderDetailController extends AsyncNotifier<ShipperOrderDetail> {
  ShipperOrderDetailController(this.id);

  final int id;

  @override
  Future<ShipperOrderDetail> build() async {
    // Chưa có người xem thì không gọi API; router tự đưa về đăng nhập.
    if (ref.watch(viewerIdProvider) == null) {
      throw ApiException.app(code: 'UNAUTHENTICATED', text: AppStrings.unknownError, statusCode: 401);
    }
    final repo = ref.watch(shipperRepositoryProvider);
    return repo.detail(id, ticket: await ref.sessionTicket()); // chi tiết theo thế hệ phiên
  }

  void apply(ShipperOrderDetail d) => state = AsyncData(d);
}

// Retry chỉ áp cho GET build; POST chuyển trạng thái không đi qua retry này.
final shipperOrderDetailProvider = AsyncNotifierProvider.autoDispose
    .family<ShipperOrderDetailController, ShipperOrderDetail, int>(ShipperOrderDetailController.new,
        retry: networkReadRetry);
