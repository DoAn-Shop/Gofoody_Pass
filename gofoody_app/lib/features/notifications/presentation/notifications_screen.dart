import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../community/community_strings.dart';
import '../../orders/orders_strings.dart';
import '../application/notification_providers.dart';
import '../data/app_notification.dart';
import '../notifications_strings.dart';

final _time = DateFormat('dd/MM/yyyy HH:mm');

/// Danh sách thông báo trong app. Chạm: đánh dấu đã đọc rồi mở chi tiết đơn.
class NotificationsScreen extends ConsumerWidget {
  const NotificationsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final list = ref.watch(notificationListProvider);
    Widget fill(Widget child) => CustomScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          slivers: [SliverFillRemaining(hasScrollBody: false, child: child)],
        );
    return Scaffold(
      appBar: AppBar(
        title: Text(NotificationStrings.title.of(context)),
        actions: [
          if (list.ownedValue?.hasUnread ?? false) // không theo danh sách của phiên trước
            TextButton(
              onPressed: () async {
                final messenger = ScaffoldMessenger.of(context);
                final lang = AppLanguage.of(context); // lấy trước await
                try {
                  await ref.read(notificationListProvider.notifier).markAllRead();
                } on ApiException catch (e) {
                  if (e.code == ApiException.sessionChanged) return; // thao tác của phiên trước: không báo lỗi chung
                  messenger
                    ..hideCurrentSnackBar()
                    ..showSnackBar(SnackBar(content: Text(NotificationStrings.readAllFailed.ofLanguage(lang))));
                } catch (_) {
                  messenger
                    ..hideCurrentSnackBar()
                    ..showSnackBar(SnackBar(content: Text(NotificationStrings.readAllFailed.ofLanguage(lang))));
                }
              },
              child: Text(NotificationStrings.readAll.of(context)),
            ),
        ],
      ),
      body: RefreshIndicator(
        // Lỗi đã hiện qua state; không để Future ném ra ngoài.
        onRefresh: () {
          ref.invalidate(unreadCountProvider);
          return ref.refresh(notificationListProvider.future).then<void>((_) {}, onError: (_) {});
        },
        child: list.when(
          loading: () => fill(const LoadingView()),
          error: (e, _) => fill(ErrorView(error: e, onRetry: () => ref.invalidate(notificationListProvider))),
          data: (s) => s.items.isEmpty
              ? fill(EmptyView(
                  title: NotificationStrings.emptyTitle.of(context),
                  message: NotificationStrings.emptyHint.of(context),
                  icon: Icons.notifications_none_outlined,
                ))
              : ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.all(AppSpacing.screen),
                  children: [
                    for (final n in s.items) _Row(notification: n),
                    if (s.hasMore) _LoadMore(state: s),
                  ],
                ),
        ),
      ),
    );
  }
}

class _Row extends ConsumerWidget {
  const _Row({required this.notification});

  final AppNotification notification;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final n = notification;
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    return Card(
      margin: const EdgeInsets.only(bottom: AppSpacing.md),
      color: n.isRead ? null : scheme.primaryContainer.withValues(alpha: 0.35),
      child: Semantics(
        // Trình đọc màn hình nghe được trạng thái chưa đọc (màu nền không đủ).
        label: n.isRead ? null : NotificationStrings.unread.of(context),
        child: ListTile(
          leading: Icon(n.isRead ? Icons.notifications_none_outlined : Icons.notifications_active, color: scheme.primary),
          title: Text(n.title, style: n.isRead ? null : const TextStyle(fontWeight: FontWeight.w700)),
          subtitle: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(n.body),
              Text(_time.format(n.createdAt.toLocal()), style: text.bodySmall),
            ],
          ),
          onTap: () async {
            // Dòng của phiên trước/phiên đổi trong lúc chờ → không mở đơn/bài theo thông báo cũ.
            if (!await ref.read(notificationListProvider.notifier).markRead(n) || !context.mounted) return;
            if (n.orderId != null) {
              // go, không push: màn này ở cấp gốc, chi tiết đơn nằm trong shell → push làm trùng key trang shell
              // (màn đỏ `!keyReservation.contains(key)`). Như chạm push FCM: Back từ chi tiết về danh sách đơn.
              context.go(OrderRoutes.detail(n.orderId!));
            } else if (n.postId != null) {
              // Đã đăng → bài công khai; bị từ chối/ẩn → "Bài viết của tôi" để xem lý do.
              context.push(n.postStatus == 'published' ? CommunityRoutes.post(n.postId!) : CommunityRoutes.minePost(n.postId!));
            }
          },
        ),
      ),
    );
  }
}

class _LoadMore extends ConsumerWidget {
  const _LoadMore({required this.state});

  final NotificationListState state;

  @override
  Widget build(BuildContext context, WidgetRef ref) => Column(
        children: [
          if (state.loadMoreError != null)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.sm),
              child: Text(NotificationStrings.loadMoreFailed.of(context), style: Theme.of(context).textTheme.bodySmall),
            ),
          OutlinedButton(
            onPressed: state.loadingMore ? null : () => ref.read(notificationListProvider.notifier).loadMore(),
            child: Text(state.loadMoreError != null ? AppStrings.retry.of(context) : NotificationStrings.loadMore.of(context)),
          ),
        ],
      );
}
