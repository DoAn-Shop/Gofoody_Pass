import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../orders/orders_strings.dart';
import '../application/support_request_providers.dart';
import '../data/support_request.dart';
import '../support_requests_strings.dart';

final _time = DateFormat('dd/MM/yyyy HH:mm');

/// Danh sách yêu cầu hỗ trợ của khách, mở từ tab Tôi (không thêm tab đơn hàng).
class SupportRequestsScreen extends ConsumerWidget {
  const SupportRequestsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    Widget fill(Widget child) => CustomScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          slivers: [SliverFillRemaining(hasScrollBody: false, child: child)],
        );
    return Scaffold(
      appBar: AppBar(title: Text(SupportRequestStrings.title.of(context))),
      body: RefreshIndicator(
        // Lỗi đã hiện qua state; không để Future ném ra ngoài.
        onRefresh: () => ref.refresh(supportRequestListProvider.future).then<void>((_) {}, onError: (_) {}),
        child: ref.watch(supportRequestListProvider).when(
              loading: () => fill(const LoadingView()),
              error: (e, _) => fill(ErrorView(error: e, onRetry: () => ref.invalidate(supportRequestListProvider))),
              data: (s) => s.items.isEmpty
                  ? fill(EmptyView(
                      title: SupportRequestStrings.emptyTitle.of(context),
                      message: SupportRequestStrings.emptyHint.of(context),
                      icon: Icons.support_agent_outlined,
                      actionLabel: SupportRequestStrings.viewOrders.of(context),
                      onAction: () => context.push(OrderRoutes.list),
                    ))
                  : ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsets.all(AppSpacing.screen),
                      children: [
                        for (final r in s.items) _Row(request: r),
                        if (s.hasMore) _LoadMore(state: s),
                      ],
                    ),
            ),
      ),
    );
  }
}

class _Row extends ConsumerWidget {
  const _Row({required this.request});

  final SupportRequest request;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final r = request;
    final text = Theme.of(context).textTheme;
    return Card(
      margin: const EdgeInsets.only(bottom: AppSpacing.md),
      child: ListTile(
        title: Text(() {
          // Nhãn theo ngôn ngữ đang chọn; loại lạ (backend thêm mới) dùng type_label của server.
          final label = SupportRequestStrings.types[r.type]?.of(context) ?? r.typeLabel;
          return r.orderCode == null ? label : '$label · ${r.orderCode}';
        }()),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(r.statusLabel, style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
            Text(r.content, maxLines: 2, overflow: TextOverflow.ellipsis),
            Text(_time.format(r.createdAt.toLocal()), style: text.bodySmall),
          ],
        ),
        trailing: const Icon(Icons.chevron_right),
        onTap: () async {
          await context.push(SupportRequestRoutes.detail(r.id));
          // Nhân viên có thể đã xử lý trong lúc xem chi tiết.
          if (context.mounted) ref.invalidate(supportRequestListProvider);
        },
      ),
    );
  }
}

class _LoadMore extends ConsumerWidget {
  const _LoadMore({required this.state});

  final SupportRequestListState state;

  @override
  Widget build(BuildContext context, WidgetRef ref) => Column(
        children: [
          if (state.loadMoreError != null)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.sm),
              child: Text(SupportRequestStrings.loadMoreFailed.of(context), style: Theme.of(context).textTheme.bodySmall),
            ),
          OutlinedButton(
            onPressed: state.loadingMore ? null : () => ref.read(supportRequestListProvider.notifier).loadMore(),
            child: Text(state.loadMoreError != null ? AppStrings.retry.of(context) : SupportRequestStrings.loadMore.of(context)),
          ),
        ],
      );
}
