import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/l10n/app_strings.dart';
import '../../../../core/l10n/tr.dart';
import '../../../../core/network/api_exception.dart';
import '../../../../core/router/app_router.dart';
import '../../../../core/session/session_coordinator.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../cart/application/cart_controller.dart';
import '../../../cart/cart_strings.dart';
import '../../../cart/data/cart.dart';
import '../../../cart/presentation/add_to_cart.dart';
import '../../application/reorder.dart';
import '../../data/order_detail.dart';
import '../../orders_strings.dart';

/// Mua lại: cộng dồn các SP của đơn cũ vào giỏ bằng một request bulk, ở lại màn chi tiết.
class ReorderButton extends ConsumerStatefulWidget {
  const ReorderButton({super.key, required this.order});

  final OrderDetail order;

  @override
  ConsumerState<ReorderButton> createState() => _ReorderButtonState();
}

class _ReorderButtonState extends ConsumerState<ReorderButton> {
  bool _busy = false; // chạm hai lần chỉ gửi một request

  /// Nút thuộc chi tiết đơn của phiên đang mở → Mua lại gửi bằng vé phiên này (không dùng vé giỏ
  /// của phiên mới cho đơn của phiên cũ). Giỏ chưa dựng vẫn chạy được vì vé lấy từ coordinator, không từ giỏ.
  late final Future<SessionTicket> _origin;

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
  }

  static Tr _reason(BulkSkip s) => switch (s.reason) {
        'out_of_stock' when (s.available ?? 0) > 0 => OrderStrings.skipOnlyLeft(s.available!),
        'out_of_stock' => OrderStrings.skipSoldOut,
        'line_limit' => OrderStrings.skipLineLimit,
        _ => OrderStrings.skipUnavailable,
      };

  Future<void> _reorder() async {
    if (_busy) return;
    final lang = AppLanguage.of(context); // lấy trước await
    final plan = ReorderPlan.of(widget.order.items);
    // Chặn trước khi gửi: không POST, không tự chia request.
    final blocked = plan.isEmpty
        ? OrderStrings.reorderNothing.ofLanguage(lang)
        : plan.tooManyLines
            ? OrderStrings.reorderTooMany(plan.quantities.length).ofLanguage(lang)
            : switch (plan.overLimitName) {
                final name? => OrderStrings.reorderOverQuantity(name).ofLanguage(lang),
                null => null,
              };
    if (blocked != null) return showCartSnack(context, blocked);

    setState(() => _busy = true);
    final router = GoRouter.of(context);
    final viewCart = SnackBarAction(label: CartStrings.viewCart.ofLanguage(lang), onPressed: () => router.go(AppRoutes.cart));
    String message;
    SnackBarAction? action;
    try {
      final r = await ref.read(cartControllerProvider.notifier).addMany(plan.quantities, origin: await _origin);
      final total = plan.quantities.length + plan.missing.length;
      final failed = [
        for (final s in r.skipped) '${plan.names[s.productId] ?? '#${s.productId}'} (${_reason(s).ofLanguage(lang)})',
        for (final n in plan.missing) '$n (${OrderStrings.skipUnavailable.ofLanguage(lang)})',
      ].join(', ');
      if (r.addedIds.isEmpty) {
        message = OrderStrings.reorderNone(failed).ofLanguage(lang);
      } else {
        message = failed.isEmpty
            ? OrderStrings.reorderAdded(r.addedIds.length).ofLanguage(lang)
            : OrderStrings.reorderPartial(r.addedIds.length, total, failed).ofLanguage(lang);
        action = viewCart;
      }
    } on ApiException catch (e) {
      if (e.code == 'UNAUTHENTICATED' || e.code == ApiException.sessionChanged) {
        // SESSION_CHANGED: Mua lại của phiên trước → không làm mới giỏ/báo ở phiên mới.
        if (mounted) setState(() => _busy = false);
        return;
      }
      // Không biết server đã thêm hay chưa → tải lại giỏ, nhờ người dùng xem giỏ, không tự gửi lại.
      final unknown = e.code == ApiException.timeout ||
          e.code == ApiException.networkError ||
          e.code == ApiException.parseError ||
          (e.statusCode ?? 0) >= 500;
      if (unknown) {
        ref.invalidate(cartControllerProvider);
        message = OrderStrings.reorderUnknown.ofLanguage(lang);
        action = viewCart;
      } else {
        message = cartErrorMessage(e, lang);
      }
    } catch (_) {
      message = AppStrings.unknownError.ofLanguage(lang);
    }
    if (!mounted) return;
    setState(() => _busy = false);
    showCartSnack(context, message, action: action);
  }

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: AppSpacing.sm),
        child: OutlinedButton.icon(
          style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          onPressed: _busy ? null : _reorder,
          icon: _busy
              ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2))
              : const Icon(Icons.replay),
          label: Semantics(
            label: OrderStrings.reorderHint(widget.order.code).of(context),
            excludeSemantics: true,
            child: Text(OrderStrings.reorder.of(context)),
          ),
        ),
      );
}
