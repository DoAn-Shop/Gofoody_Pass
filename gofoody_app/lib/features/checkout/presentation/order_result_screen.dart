import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../orders/data/order_summary.dart';
import '../../orders/orders_strings.dart';
import '../checkout_strings.dart';
import '../data/order_models.dart';

/// Kết quả đặt COD: hiện đúng những gì `POST /orders` trả; "Xem đơn hàng" mở chi tiết.
class OrderResultScreen extends StatelessWidget {
  const OrderResultScreen({super.key, required this.order});

  final PlacedOrder order;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    Widget row(String label, String value, {TextStyle? style}) => Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: AppSpacing.sm,
        children: [
          // Hai cột cố định tỉ lệ: mọi giá trị cùng canh mép phải (Flexible để giá trị ngắn trôi giữa).
          Expanded(flex: 2, child: Text(label, style: text.bodyMedium?.copyWith(color: scheme.onSurfaceVariant))),
          Expanded(flex: 3, child: Text(value, textAlign: TextAlign.end, style: style ?? text.bodyMedium)),
        ],
      ),
    );
    // Back hệ thống về trang chủ như nút "Về trang chủ", không lùi về giỏ vừa đặt xong.
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) context.go(AppRoutes.home);
      },
      child: Scaffold(
        appBar: AppBar(title: Text(CheckoutStrings.resultTitle.of(context)), automaticallyImplyLeading: false),
        body: ListView(
          padding: const EdgeInsets.all(AppSpacing.screen),
          children: [
            Icon(Icons.check_circle, size: 64, color: scheme.primary),
            const SizedBox(height: AppSpacing.md),
            Text(CheckoutStrings.resultTitle.of(context), style: text.titleMedium, textAlign: TextAlign.center),
            const SizedBox(height: AppSpacing.lg),
            Card(
              margin: EdgeInsets.zero,
              child: Padding(
                padding: const EdgeInsets.all(AppSpacing.screen),
                child: Column(
                  children: [
                    row(CheckoutStrings.orderCode.of(context), order.code, style: text.titleSmall),
                    row(CheckoutStrings.status.of(context), order.statusLabel),
                    row(CheckoutStrings.paymentMethod.of(context), CheckoutStrings.method(order.paymentMethod).of(context)),
                    row(CheckoutStrings.paymentStatus.of(context), CheckoutStrings.paymentStatusLabel(order.paymentStatus).of(context)),
                    row(CheckoutStrings.total.of(context), formatVnd(order.total), style: AppTextStyles.price(size: 18, color: scheme.secondary)),
                  ],
                ),
              ),
            ),
          ],
        ),
        bottomNavigationBar: SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.sm, AppSpacing.screen, AppSpacing.sm),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: AppSpacing.sm,
              children: [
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
        ),
      ),
    );
  }
}
