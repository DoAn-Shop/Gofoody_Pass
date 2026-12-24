import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../orders/data/order_summary.dart';
import '../../orders/orders_strings.dart';
import '../../orders/presentation/widgets/order_card.dart' show OrderStatusChip;
import '../checkout_strings.dart';
import '../data/order_models.dart';
import 'order_success_view.dart';

class OrderResultScreen extends StatelessWidget {
  const OrderResultScreen({super.key, required this.order});

  final PlacedOrder order;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    // Back hệ thống về trang chủ như nút "Về trang chủ", không lùi về giỏ vừa đặt xong.
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) context.go(AppRoutes.home);
      },
      child: Scaffold(
        backgroundColor: herbPageColor(context),
        appBar: herbAppBar(context),
        body: OrderSuccessView(
          title: CheckoutStrings.resultTitle.of(context),
          rows: [
            (CheckoutStrings.orderCode.of(context), Text(order.code, style: text.titleSmall)),
            (
              CheckoutStrings.status.of(context),
              Align(alignment: Alignment.centerRight, child: OrderStatusChip(status: order.status, label: order.statusLabel)),
            ),
            (CheckoutStrings.paymentMethod.of(context), Text(CheckoutStrings.method(order.paymentMethod).of(context))),
            (CheckoutStrings.paymentStatus.of(context), Text(CheckoutStrings.paymentStatusLabel(order.paymentStatus).of(context))),
            (CheckoutStrings.total.of(context), Text(formatVnd(order.total), style: AppTextStyles.price(size: 18, color: scheme.secondary))),
          ],
          actions: [
                // go (không push): thay cả stack → Back từ chi tiết về danh sách đúng tab, không quay lại màn này/checkout.
            OutlinedButton(
              onPressed: () {
                final tab = OrderTab.ofStatus(order.status);
                final path = OrderRoutes.detail(order.id);
                context.go(tab == null ? path : '$path?tab=${tab.query}');
              },
              child: Text(OrderStrings.viewOrder.of(context)),
            ),
            FilledButton(onPressed: () => context.go(AppRoutes.home), child: Text(CheckoutStrings.backHome.of(context))),
          ],
        ),
      ),
    );
  }
}
