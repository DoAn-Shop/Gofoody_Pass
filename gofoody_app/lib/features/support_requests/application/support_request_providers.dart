import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/support_request.dart';
import '../data/support_requests_repository.dart';

class SupportRequestListState {
  const SupportRequestListState({
    required this.items,
    required this.page,
    required this.lastPage,
    this.loadingMore = false,
    this.loadMoreError,
  });

  final List<SupportRequest> items;
  final int page;
  final int lastPage;
  final bool loadingMore;
  final Object? loadMoreError;

  bool get hasMore => page < lastPage;
}

/// Danh sách yêu cầu, phân trang như [OrderListController].
class SupportRequestListController extends AsyncNotifier<SupportRequestListState> {
  /// Phiên mà danh sách đang hiện thuộc về (trang sau gửi bằng đúng vé này).
  SessionTicket? _ticket;

  @override
  Future<SupportRequestListState> build() async {
    // Đổi tài khoản/đăng xuất/cùng tài khoản đăng nhập lại → build lại, không giữ yêu cầu của phiên trước.
    final viewer = ref.watch(viewerIdProvider);
    final repo = ref.watch(supportRequestsRepositoryProvider);
    _ticket = null;
    final t = _ticket = await ref.sessionTicket();
    if (viewer == null) return const SupportRequestListState(items: [], page: 1, lastPage: 1);
    final p = await repo.list(ticket: t);
    return SupportRequestListState(items: p.items, page: p.page, lastPage: p.lastPage);
  }

  Future<void> loadMore() async {
    final s = state.value;
    final t = _ticket;
    if (s == null || state.isLoading || !s.hasMore || s.loadingMore || !ref.isLive(t)) return;
    final pending = SupportRequestListState(items: s.items, page: s.page, lastPage: s.lastPage, loadingMore: true);
    state = AsyncData(pending);
    bool stale() => !ref.isLive(t) || state.isLoading || !identical(state.value, pending);
    try {
      final p = await ref.read(supportRequestsRepositoryProvider).list(page: s.page + 1, ticket: t);
      if (stale()) return;
      // Có yêu cầu mới chen vào đầu danh sách giữa hai lần tải → trang sau lặp lại dòng đã có.
      final seen = {for (final r in s.items) r.id};
      state = AsyncData(SupportRequestListState(
          items: [...s.items, ...p.items.where((r) => seen.add(r.id))], page: p.page, lastPage: p.lastPage));
    } catch (e) {
      if (stale()) return;
      state = AsyncData(
          SupportRequestListState(items: s.items, page: s.page, lastPage: s.lastPage, loadMoreError: e));
    }
  }
}

final supportRequestListProvider =
    AsyncNotifierProvider.autoDispose<SupportRequestListController, SupportRequestListState>(
        SupportRequestListController.new,
        retry: networkReadRetry);

final supportRequestDetailProvider = FutureProvider.autoDispose.family<SupportRequest, int>((ref, id) async {
  if (ref.watch(viewerIdProvider) == null) {
    throw ApiException.app(code: 'UNAUTHENTICATED', text: AppStrings.unknownError, statusCode: 401);
  }
  final repo = ref.watch(supportRequestsRepositoryProvider);
  return repo.detail(id, ticket: await ref.sessionTicket()); // vé + thế hệ như chi tiết đơn
}, retry: networkReadRetry);
