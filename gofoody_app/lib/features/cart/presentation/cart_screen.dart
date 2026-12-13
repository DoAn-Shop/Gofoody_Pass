import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/router/app_router.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../core/widgets/price_tag.dart';
import '../../../core/widgets/quantity_stepper.dart';
import '../../../core/widgets/state_views.dart';
import '../../catalog/catalog_routes.dart';
import '../../catalog/presentation/widgets/product_image.dart';
import '../../checkout/checkout_strings.dart';
import '../../checkout/presentation/checkout_screen.dart' show placeOrderOperation;
import '../../settings/data/settings_repository.dart';
import '../application/cart_controller.dart';
import '../cart_strings.dart';
import '../data/cart.dart';
import 'add_to_cart.dart';

/// Giỏ hàng: dòng giỏ + cảnh báo vượt tồn, gợi ý miễn phí giao, thanh đặt hàng.
class CartScreen extends ConsumerWidget {
  const CartScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cart = ref.watch(cartControllerProvider);
    final c = cart.ownedValue; // không hiện tiêu đề/thanh thanh toán của giỏ phiên trước khi đang dựng lại
    return Scaffold(
      appBar: AppBar(title: Text(CartStrings.title(c?.items.length ?? 0).of(context))),
      body: AsyncValueView(
        value: cart,
        onRetry: () => ref.invalidate(cartControllerProvider),
        // Đặt hàng mất phản hồi SAU khi server đã tạo đơn → giỏ đã bị xóa, không còn đường vào màn đặt hàng để
        // đối soát ("Thử lại" cùng idempotency key) → đổi tài khoản bị chặn tới khi khởi động lại. Mở lại màn đặt hàng:
        // nó tự khôi phục đúng request + key của phiên này; người dùng vẫn tự bấm "Thử lại" (không tự gửi lại).
        data: (c) => c.items.isEmpty &&
                ref.read(sessionCoordinatorProvider).operations
                        .find(placeOrderOperation, ref.read(sessionCoordinatorProvider).captureTicket()) !=
                    null
            ? SingleChildScrollView( // câu giải thích dài + chữ lớn: không tràn màn nhỏ
                child: EmptyView(
                  title: CheckoutStrings.unknownTitle.of(context),
                  message: CheckoutStrings.unknownBody.of(context),
                  icon: Icons.help_outline,
                  actionLabel: CheckoutStrings.retry.of(context),
                  onAction: () => context.push(CheckoutRoutes.checkout),
                ),
              )
            : c.items.isEmpty
            ? EmptyView(
                title: CartStrings.empty.of(context),
                message: CartStrings.emptyHint.of(context),
                icon: Icons.shopping_basket_outlined,
                actionLabel: CartStrings.shopNow.of(context),
                onAction: () => context.go(AppRoutes.home),
              )
            : RefreshIndicator(
                onRefresh: () => ref.refresh(cartControllerProvider.future),
                child: ListView(
                  padding: const EdgeInsets.only(bottom: AppSpacing.lg),
                  children: [
                    _FreeShipHint(subtotal: c.subtotal),
                    for (final (i, line) in c.items.indexed) ...[
                      if (i > 0) const Divider(height: 1, indent: AppSpacing.screen, endIndent: AppSpacing.screen),
                      CartLineTile(key: ValueKey(line.id), line: line),
                    ],
                  ],
                ),
              ),
      ),
      bottomNavigationBar: c == null || c.items.isEmpty ? null : _CheckoutBar(cart: c),
    );
  }
}

class CartLineTile extends ConsumerStatefulWidget {
  const CartLineTile({super.key, required this.line});

  final CartLine line;

  @override
  ConsumerState<CartLineTile> createState() => _CartLineTileState();
}

class _CartLineTileState extends ConsumerState<CartLineTile> {
  bool _busy = false;

  Future<void> _run(Future<void> Function(CartController cart) op) async {
    final messenger = ScaffoldMessenger.of(context);
    final lang = AppLanguage.of(context); // lấy trước await
    setState(() => _busy = true);
    String? message;
    try {
      await op(ref.read(cartControllerProvider.notifier));
    } on ApiException catch (e) {
      // SESSION_CHANGED: dòng/giỏ của phiên trước → không báo lỗi chung.
      if (e.code != 'UNAUTHENTICATED' && e.code != ApiException.sessionChanged) message = cartErrorMessage(e, lang);
    } catch (_) {
      message = AppStrings.unknownError.ofLanguage(lang);
    }
    if (mounted) setState(() => _busy = false);
    if (message != null) {
      messenger
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final line = widget.line;
    final p = line.product;
    final text = Theme.of(context).textTheme;
    // Chỉ ảnh + tên mở chi tiết: nút bị khóa (đang gửi) không nhận chạm, nếu cả dòng là InkWell thì chạm rơi xuống nó.
    void openDetail() => context.push(CatalogRoutes.product(p.id));
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: AppSpacing.screen, vertical: AppSpacing.md),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: AppSpacing.md,
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(AppRadius.field),
            child: SizedBox.square(
              dimension: 72,
              child: InkWell(
                onTap: openDetail,
                excludeFromSemantics: true, // trình đọc màn hình dùng link ở tên
                child: Opacity(
                  opacity: line.isAvailable ? 1 : AppOpacity.soldOut,
                  child: ProductImage(url: p.imageUrl),
                ),
              ),
            ),
          ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: AppSpacing.xs,
              children: [
                // Tên + nút xóa cùng hàng đầu; giá trái – bộ đếm phải ở hàng dưới.
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: InkWell(
                        onTap: openDetail,
                        child: Container(
                          constraints: const BoxConstraints(minHeight: kMinInteractiveDimension), // vùng chạm ≥ 48dp
                          alignment: AlignmentDirectional.centerStart,
                          child: Text(p.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: text.titleSmall),
                        ),
                      ),
                    ),
                    IconButton(
                      onPressed: _busy ? null : () => _run((c) => c.remove(line)),
                      tooltip: CartStrings.remove(p.name).of(context),
                      color: Theme.of(context).colorScheme.onSurfaceVariant,
                      icon: const Icon(Icons.delete_outline),
                    ),
                  ],
                ),
                if (line.warning != null)
                  Text(line.warning!, style: text.bodySmall?.copyWith(color: Theme.of(context).colorScheme.error)),
                Row(
                  spacing: AppSpacing.sm,
                  children: [
                    Expanded(child: PriceTag(amount: p.currentPrice, originalAmount: p.isOnSale ? p.price : null)),
                    QuantityStepper(
                      value: line.quantity,
                      max: line.maxQuantity,
                      // Vượt tồn → "−" đặt thẳng về max; dòng ngừng bán/hết hàng chỉ còn nút xóa.
                      onChanged: _busy || line.maxQuantity == 0
                          ? null
                          : (v) => _run((c) => c.setQuantity(line, line.overStock ? line.maxQuantity : v)),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// "Mua thêm X để được miễn phí giao" theo `shipping_free_threshold`; settings lỗi/chưa tải → ẩn.
class _FreeShipHint extends ConsumerWidget {
  const _FreeShipHint({required this.subtotal});

  final int subtotal;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final threshold = ref.watch(publicSettingsProvider).value?.shippingFreeThreshold ?? 0;
    if (threshold <= 0) return const SizedBox.shrink();
    final reached = subtotal >= threshold;
    final scheme = Theme.of(context).colorScheme;
    return Container(
      margin: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.sm, AppSpacing.screen, AppSpacing.xs),
      padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.sm),
      decoration: BoxDecoration(color: scheme.surfaceContainerLow, borderRadius: BorderRadius.circular(AppRadius.control)),
      child: Row(
        spacing: AppSpacing.sm,
        children: [
          Icon(Icons.local_shipping_outlined, size: 20, color: scheme.secondary),
          Expanded(
            child: Text(
              reached ? CartStrings.freeShipReached.of(context) : CartStrings.freeShipMore(threshold - subtotal).of(context),
              style: Theme.of(context).textTheme.bodyMedium,
            ),
          ),
        ],
      ),
    );
  }
}

class _CheckoutBar extends StatelessWidget {
  const _CheckoutBar({required this.cart});

  final Cart cart;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    // Cùng ngôn ngữ thanh đặt hàng của Checkout – nền surface, viền trên mảnh, nút cao 52.
    return DecoratedBox(
      decoration: BoxDecoration(color: scheme.surface, border: Border(top: BorderSide(color: scheme.outlineVariant))),
      child: SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.sm, AppSpacing.screen, AppSpacing.sm),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: AppSpacing.xs,
          children: [
            Row(
              children: [
                Expanded(child: Text(CartStrings.subtotal.of(context), style: text.titleMedium)),
                Text(formatVnd(cart.subtotal), style: AppTextStyles.price(size: 18, color: scheme.secondary)),
              ],
            ),
            Text(
              cart.hasIssue ? CartStrings.fixIssues.of(context) : CartStrings.feeNote.of(context),
              style: text.bodySmall?.copyWith(color: cart.hasIssue ? scheme.error : scheme.onSurfaceVariant),
            ),
            FilledButton(
              style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52)),
              onPressed: cart.canCheckout ? () => context.push(CheckoutRoutes.checkout) : null,
              child: Text(CartStrings.checkout.of(context)),
            ),
          ],
        ),
      ),
      ),
    );
  }
}
