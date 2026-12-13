import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../application/order_list_controller.dart';
import '../data/order_summary.dart';
import '../orders_strings.dart';
import 'widgets/order_card.dart';

/// `/me/orders?tab=`: 5 tab theo nhóm trạng thái + tab lọc "Chờ đánh giá". Mỗi tab tải khi mở lần đầu và được giữ
/// (keep-alive) tới khi rời màn; rời màn thì provider autoDispose, mở lại tải mới.
class OrdersScreen extends StatelessWidget {
  const OrdersScreen({super.key, this.initial = OrderTab.pendingPayment});

  final OrderTab initial;

  // key: ?tab đổi khi màn đã dựng (Back sau khi chi tiết đổi tab) thì dựng lại để initialIndex có hiệu lực.
  @override
  Widget build(BuildContext context) => DefaultTabController(
        key: ValueKey(initial),
        length: OrderTab.values.length,
        initialIndex: initial.index,
        child: Scaffold(
          appBar: AppBar(
            title: Text(OrderStrings.title.of(context)),
            bottom: TabBar(
              isScrollable: true,
              tabAlignment: TabAlignment.start,
              tabs: [for (final t in OrderTab.values) Tab(text: t.label.of(context))],
            ),
          ),
          body: TabBarView(children: [for (final t in OrderTab.values) _OrderTabPage(tab: t)]),
        ),
      );
}

class _OrderTabPage extends ConsumerStatefulWidget {
  const _OrderTabPage({required this.tab});

  final OrderTab tab;

  @override
  ConsumerState<_OrderTabPage> createState() => _OrderTabPageState();
}

class _OrderTabPageState extends ConsumerState<_OrderTabPage> with AutomaticKeepAliveClientMixin {
  static const _loadMoreThreshold = 600.0;

  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);
    final provider = orderListProvider(widget.tab);
    // Danh sách ngắn/rỗng/lỗi vẫn kéo được để làm mới.
    Widget refreshable(List<Widget> slivers) => RefreshIndicator(
          // Lỗi đã hiện qua state (ErrorView/giữ danh sách); không để Future ném ra ngoài.
          onRefresh: () => ref.refresh(provider.future).then<void>((_) {}, onError: (_) {}),
          child: CustomScrollView(physics: const AlwaysScrollableScrollPhysics(), slivers: slivers),
        );
    // Như AsyncValueView nhưng ErrorView nằm trong vùng kéo làm mới.
    return ref.watch(provider).when(
      loading: () => const LoadingView(),
      error: (e, _) => refreshable([
        SliverFillRemaining(
          hasScrollBody: false,
          child: ErrorView(error: e, onRetry: () => ref.invalidate(provider)),
        ),
      ]),
      data: (s) => NotificationListener<ScrollNotification>(
        onNotification: (n) {
          if (n.metrics.extentAfter < _loadMoreThreshold && s.loadMoreError == null) {
            ref.read(provider.notifier).loadMore();
          }
          return false;
        },
        child: refreshable([
              if (s.items.isEmpty)
                SliverFillRemaining(
                  hasScrollBody: false,
                  child: widget.tab == OrderTab.toReview
                      ? EmptyView(
                          title: OrderStrings.emptyToReview.of(context),
                          message: OrderStrings.emptyToReviewHint.of(context),
                          icon: Icons.rate_review_outlined,
                        )
                      : EmptyView(
                          title: OrderStrings.empty.of(context),
                          message: OrderStrings.emptyHint.of(context),
                          icon: Icons.receipt_long_outlined,
                        ),
                )
              else ...[
                SliverPadding(
                  padding: const EdgeInsets.all(AppSpacing.screen),
                  sliver: SliverList.separated(
                    itemCount: s.items.length,
                    itemBuilder: (_, i) => OrderCard(order: s.items[i]),
                    separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                  ),
                ),
                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.all(AppSpacing.screen),
                    child: s.loadMoreError != null
                        ? Wrap(
                            alignment: WrapAlignment.center,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            children: [
                              Text(OrderStrings.loadMoreFailed.of(context)),
                              TextButton(
                                onPressed: () => ref.read(provider.notifier).loadMore(),
                                child: Text(AppStrings.retry.of(context)),
                              ),
                            ],
                          )
                        : s.hasMore
                            ? const Center(child: CircularProgressIndicator())
                            : const SizedBox.shrink(),
                  ),
                ),
              ],
            ]),
      ),
    );
  }
}
