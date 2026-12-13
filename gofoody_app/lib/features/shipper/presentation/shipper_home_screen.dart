import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../core/widgets/state_views.dart';
import '../../orders/presentation/widgets/order_card.dart' show OrderStatusChip;
import '../application/shipper_orders_controller.dart';
import '../data/shipper_order.dart';
import '../shipper_strings.dart';
import 'shipper_account_menu.dart';
import 'shipper_cash_collection.dart';

final _time = DateFormat('dd/MM/yyyy HH:mm');

/// `/shipper?tab=`: 2 tab Đang giao / Lịch sử. Mỗi tab tải khi mở lần đầu và
/// được giữ (keep-alive) tới khi rời màn; màn chi tiết làm mới danh sách sau mỗi thao tác.
class ShipperHomeScreen extends StatelessWidget {
  const ShipperHomeScreen({super.key, this.initial = ShipperTab.active});

  final ShipperTab initial;

  @override
  Widget build(BuildContext context) => DefaultTabController(
        length: ShipperTab.values.length,
        initialIndex: initial.index,
        child: Scaffold(
          appBar: AppBar(
            // Avatar + tên bên trái, menu tài khoản bên phải; giao diện/đăng xuất nằm trong menu.
            title: const ShipperAccountTitle(),
            titleSpacing: AppSpacing.screen,
            actions: const [ShipperMenuButton(), SizedBox(width: AppSpacing.xs)],
            bottom: TabBar(tabs: [for (final t in ShipperTab.values) Tab(text: t.label)]),
          ),
          body: SafeArea(
            top: false,
            child: TabBarView(children: [for (final t in ShipperTab.values) _ShipperTabPage(tab: t)]),
          ),
        ),
      );
}

class _ShipperTabPage extends ConsumerStatefulWidget {
  const _ShipperTabPage({required this.tab});

  final ShipperTab tab;

  @override
  ConsumerState<_ShipperTabPage> createState() => _ShipperTabPageState();
}

class _ShipperTabPageState extends ConsumerState<_ShipperTabPage> with AutomaticKeepAliveClientMixin {
  static const _loadMoreThreshold = 600.0;

  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);
    final provider = shipperOrdersProvider(widget.tab);
    final active = widget.tab == ShipperTab.active;
    // Danh sách ngắn/rỗng/lỗi vẫn kéo được để làm mới.
    Widget refreshable(List<Widget> slivers) => RefreshIndicator(
          // Lỗi đã hiện qua state (ErrorView/giữ danh sách); không để Future ném ra ngoài.
          onRefresh: () => ref.refresh(provider.future).then<void>((_) {}, onError: (_) {}),
          child: CustomScrollView(physics: const AlwaysScrollableScrollPhysics(), slivers: slivers),
        );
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
                  child: EmptyView(
                    title: active ? ShipperStrings.emptyActive : ShipperStrings.emptyHistory,
                    message: active ? ShipperStrings.emptyActiveHint : ShipperStrings.emptyHistoryHint,
                    icon: Icons.delivery_dining_outlined,
                  ),
                )
              else ...[
                SliverPadding(
                  padding: const EdgeInsets.all(AppSpacing.screen),
                  sliver: SliverList.separated(
                    itemCount: s.items.length,
                    itemBuilder: (_, i) => _ShipperOrderCard(order: s.items[i]),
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
                              const Text(ShipperStrings.loadMoreFailed),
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

/// Thẻ một đơn cần giao: mã + trạng thái, người nhận, địa chỉ, số món · khoảng cách, tổng và trạng thái tiền mặt.
class _ShipperOrderCard extends StatelessWidget {
  const _ShipperOrderCard({required this.order});

  final ShipperOrderSummary order;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final km = order.distanceKm;
    return Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      // TalkBack đọc cả thẻ một lần như một nút.
      child: MergeSemantics(
        child: Semantics(
          button: true,
          child: InkWell(
            // push: giữ danh sách bên dưới → Back về đúng tab, không tải lại.
            onTap: () => context.push(ShipperRoutes.detail(order.id)),
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: AppSpacing.xs,
                children: [
                  Wrap(
                    spacing: AppSpacing.sm,
                    runSpacing: AppSpacing.xs,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(order.code, style: text.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                      OrderStatusChip(status: order.status, label: order.statusLabel),
                    ],
                  ),
                  // Icon dẫn hướng mắt; địa chỉ dài cắt 2 dòng (đầy đủ ở màn chi tiết).
                  _IconLine(
                    icon: Icons.person_outline,
                    child: Text(order.receiverName, style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
                  ),
                  _IconLine(
                    icon: Icons.place_outlined,
                    child: Text(order.address, style: text.bodyMedium, maxLines: 2, overflow: TextOverflow.ellipsis),
                  ),
                  Text(
                    [
                      ShipperStrings.itemCount(order.itemCount),
                      if (km != null) ShipperStrings.distance(km),
                    ].join(' · '),
                    style: text.bodySmall,
                  ),
                  if (order.assignedAt != null)
                    Text(ShipperStrings.assignedAt(_time.format(order.assignedAt!.toLocal())), style: text.bodySmall),
                  // Tách khối tiền bằng đường kẻ mảnh; "Tổng đơn" có nhãn để không lẫn với dòng "Cần thu".
                  const Divider(height: AppSpacing.md),
                  Row(
                    spacing: AppSpacing.sm,
                    children: [
                      Text(ShipperStrings.total, style: text.bodyMedium),
                      Expanded(
                        child: Text(
                          formatVnd(order.total),
                          textAlign: TextAlign.end,
                          style: AppTextStyles.price(size: 15, color: Theme.of(context).colorScheme.secondary),
                        ),
                      ),
                    ],
                  ),
                  ShipperCashCollectionView(cash: order.cash),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _IconLine extends StatelessWidget {
  const _IconLine({required this.icon, required this.child});

  final IconData icon;
  final Widget child;

  @override
  Widget build(BuildContext context) => Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ExcludeSemantics(
            child: Padding(
              padding: const EdgeInsets.only(top: 2, right: AppSpacing.xs),
              child: Icon(icon, size: 18, color: Theme.of(context).colorScheme.onSurfaceVariant),
            ),
          ),
          Expanded(child: child),
        ],
      );
}
