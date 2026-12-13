import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/app_notification.dart';
import '../data/notifications_repository.dart';

/// Số chưa đọc cho chuông ở Trang chủ. Không realtime/polling: tải khi mở app/đổi tài khoản và sau khi đọc.
// shortcut: lấy meta.unread_count của trang 1 (backend chưa có API đếm riêng), thêm API đếm nếu danh sách nặng.
final unreadCountProvider = FutureProvider.autoDispose<int>((ref) async {
  final viewer = ref.watch(viewerIdProvider);
  final repo = ref.watch(notificationsRepositoryProvider);
  final t = await ref.sessionTicket(); // số của đúng phiên; dựng lại khi thế hệ đổi
  if (viewer == null) return 0;
  return (await repo.list(ticket: t)).unreadCount;
}, retry: networkReadRetry);

class NotificationListState {
  const NotificationListState({
    required this.items,
    required this.page,
    required this.lastPage,
    this.loadingMore = false,
    this.loadMoreError,
  });

  final List<AppNotification> items;
  final int page;
  final int lastPage;
  final bool loadingMore;
  final Object? loadMoreError;

  bool get hasMore => page < lastPage;
  bool get hasUnread => items.any((n) => !n.isRead);

  NotificationListState copyWith({List<AppNotification>? items}) =>
      NotificationListState(items: items ?? this.items, page: page, lastPage: lastPage);
}

/// Danh sách thông báo, phân trang như [SupportRequestListController].
/// Danh sách thuộc phiên của [_ticket]; trang sau/đánh dấu đọc gửi bằng đúng vé đó, kết quả về sau khi
/// phiên đã đổi bị bỏ (không ghi danh sách, không làm mới số chưa đọc của phiên mới).
class NotificationListController extends AsyncNotifier<NotificationListState> {
  SessionTicket? _ticket;

  static ApiException get _changed =>
      ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);

  @override
  Future<NotificationListState> build() async {
    final viewer = ref.watch(viewerIdProvider);
    final repo = ref.watch(notificationsRepositoryProvider);
    _ticket = null;
    final t = _ticket = await ref.sessionTicket();
    if (viewer == null) return const NotificationListState(items: [], page: 1, lastPage: 1);
    final p = await repo.list(ticket: t);
    return NotificationListState(items: p.items, page: p.page, lastPage: p.lastPage);
  }

  Future<void> loadMore() async {
    final s = state.value;
    final t = _ticket;
    if (s == null || state.isLoading || !s.hasMore || s.loadingMore || !ref.isLive(t)) return;
    final pending = NotificationListState(items: s.items, page: s.page, lastPage: s.lastPage, loadingMore: true);
    state = AsyncData(pending);
    bool stale() => !ref.isLive(t) || state.isLoading || !identical(state.value, pending);
    try {
      final p = await ref.read(notificationsRepositoryProvider).list(page: s.page + 1, ticket: t);
      if (stale()) return;
      // Thông báo mới chen vào đầu giữa hai lần tải → trang sau lặp dòng đã có.
      final seen = {for (final n in s.items) n.id};
      state = AsyncData(NotificationListState(
          items: [...s.items, ...p.items.where((n) => seen.add(n.id))], page: p.page, lastPage: p.lastPage));
    } catch (e) {
      if (stale()) return;
      state = AsyncData(NotificationListState(items: s.items, page: s.page, lastPage: s.lastPage, loadMoreError: e));
    }
  }

  /// Đánh dấu đã đọc trước khi mở đơn. Lỗi mạng không chặn việc mở đơn; lần tải sau sẽ hiện lại trạng thái thật.
  /// `false` = [n] không thuộc danh sách của phiên đang dùng (dòng cũ của phiên trước, hoặc phiên đổi trong
  /// lúc chờ) → không gửi bằng vé phiên khác, màn không điều hướng theo thông báo đó.
  Future<bool> markRead(AppNotification n) async {
    final t = _ticket;
    final s = state.ownedValue; // đang dựng lại cho phiên mới → dòng đang thấy là của phiên trước
    if (!ref.isLive(t) || s == null || !s.items.any((x) => identical(x, n))) return false;
    if (n.isRead) return true;
    _replace((items) => [for (final x in items) x.id == n.id ? x.markedRead(DateTime.now()) : x]);
    try {
      await ref.read(notificationsRepositoryProvider).markRead(n.id, ticket: t);
    } catch (_) {
      // Bỏ qua: chỉ là cờ đã đọc.
    }
    if (!ref.isLive(t)) return false;
    ref.invalidate(unreadCountProvider);
    return true;
  }

  /// Ném lỗi để màn hình báo; chỉ cập nhật danh sách khi backend đã nhận. Phiên đổi → `SESSION_CHANGED`.
  Future<void> markAllRead() async {
    final t = _ticket;
    if (!ref.isLive(t) || state.ownedValue == null) throw _changed;
    try {
      await ref.read(notificationsRepositoryProvider).markAllRead(ticket: t);
    } catch (_) {
      if (!ref.isLive(t)) throw _changed;
      rethrow;
    }
    if (!ref.isLive(t)) throw _changed;
    final now = DateTime.now();
    _replace((items) => [for (final x in items) x.markedRead(now)]);
    ref.invalidate(unreadCountProvider);
  }

  void _replace(List<AppNotification> Function(List<AppNotification>) f) {
    final s = state.value;
    if (s != null) state = AsyncData(s.copyWith(items: f(s.items)));
  }
}

final notificationListProvider =
    AsyncNotifierProvider.autoDispose<NotificationListController, NotificationListState>(NotificationListController.new,
        retry: networkReadRetry);
