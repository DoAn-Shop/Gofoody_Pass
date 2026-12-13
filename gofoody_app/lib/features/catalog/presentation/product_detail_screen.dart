import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/price_tag.dart';
import '../../../core/widgets/quantity_stepper.dart';
import '../../../core/widgets/state_views.dart';
import '../../auth/application/auth_redirect.dart';
import '../../cart/cart_strings.dart';
import '../../cart/presentation/add_to_cart.dart';
import '../../reviews/presentation/product_reviews_section.dart';
import '../../reviews/presentation/rating_widgets.dart';
import '../application/catalog_providers.dart';
import '../catalog_strings.dart';
import '../data/product.dart';
import 'widgets/favorite_button.dart';
import 'widgets/product_grid.dart';
import 'widgets/product_image.dart';

/// Chi tiết SP: ảnh, giá, tồn, HSD, ★, mô tả, SP liên quan, thanh "Thêm vào giỏ".
class ProductDetailScreen extends ConsumerWidget {
  const ProductDetailScreen({super.key, required this.id});

  final int id;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final provider = productDetailProvider(id);
    final detail = ref.watch(provider);
    final d = detail.ownedValue; // không hiện tim/nút mua từ dữ liệu phiên trước khi đang tải lại/lỗi
    final error = detail.error;
    final notFound = error is ApiException && error.statusCode == 404;
    return Scaffold(
      appBar: AppBar(
        title: Text(d?.categoryName ?? ''),
        actions: [if (d != null) FavoriteButton(product: d.card), const SizedBox(width: AppSpacing.sm)],
      ),
      body: notFound
          ? EmptyView(
              title: CatalogStrings.productNotFound.of(context),
              message: CatalogStrings.productNotFoundHint.of(context),
              icon: Icons.search_off,
              actionLabel: CatalogStrings.backHome.of(context),
              onAction: () => context.go(AuthRoutes.home),
            )
          : AsyncValueView(
              value: detail,
              onRetry: () => ref.invalidate(provider),
              data: (d) => RefreshIndicator(
                onRefresh: () => ref.refresh(provider.future),
                child: _Body(detail: d),
              ),
            ),
      bottomNavigationBar: d == null || notFound ? null : _BuyBar(product: d.card),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({required this.detail});

  final ProductDetail detail;

  @override
  Widget build(BuildContext context) {
    final d = detail;
    final p = d.card;
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final stock = p.canBuy
        ? CatalogStrings.stockLeft(p.stock, p.unit).of(context)
        : (p.isAvailable ? CatalogStrings.soldOut.of(context) : CatalogStrings.unavailable.of(context));
    return ListView(
      padding: const EdgeInsets.only(bottom: AppSpacing.lg),
      children: [
        // key theo danh sách ảnh: refresh đổi ảnh → PageView + chỉ số "1/n" về đầu.
        _Gallery(key: ValueKey(d.images.join('|')), urls: d.images.isEmpty ? [p.imageUrl] : d.images),
        Padding(
          padding: const EdgeInsets.all(AppSpacing.screen),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: AppSpacing.sm,
            children: [
              Text(p.name, style: text.titleLarge),
              if (p.unit != null) Text(p.unit!, style: text.bodyMedium?.copyWith(color: scheme.onSurfaceVariant)),
              Wrap(
                spacing: AppSpacing.sm,
                runSpacing: AppSpacing.xs,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  PriceTag(amount: p.currentPrice, originalAmount: p.isOnSale ? p.price : null, large: true),
                  if (p.discountPercent > 0)
                    Text(CatalogStrings.discount(p.discountPercent),
                        style: text.labelLarge?.copyWith(color: scheme.error)),
                ],
              ),
              if (p.isOnSale && d.saleEndAt != null)
                Text(CatalogStrings.saleUntil(DateFormat('dd/MM').format(d.saleEndAt!)).of(context),
                    style: text.bodyMedium?.copyWith(color: scheme.error)),
              _InfoLine(icon: Icons.inventory_2_outlined, text: stock),
              if (d.nearestExpDate != null)
                _InfoLine(
                  icon: Icons.event_outlined,
                  text: CatalogStrings.expiry(DateFormat('dd/MM/yyyy').format(d.nearestExpDate!)).of(context),
                ),
              if (d.reviewCount == 0)
                _InfoLine(icon: Icons.star_outline, text: CatalogStrings.noReviews.of(context))
              else ...[
                Wrap(
                  spacing: AppSpacing.sm,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    RatingStars(average: p.avgRating),
                    Text(CatalogStrings.rating(p.avgRating.toStringAsFixed(1), d.reviewCount).of(context), style: text.bodyMedium),
                  ],
                ),
                // Phân bố sai/thiếu (parse trả null) → chỉ hiện điểm + số lượng, không hiện số liệu chưa khớp.
                if (d.ratingBreakdown != null) RatingBreakdown(counts: d.ratingBreakdown!, total: d.reviewCount),
              ],
              if (d.description?.trim().isNotEmpty ?? false) ...[
                const SizedBox(height: AppSpacing.sm),
                Text(CatalogStrings.description.of(context), style: text.titleMedium),
                Text(d.description!.trim(), style: text.bodyMedium),
              ],
            ],
          ),
        ),
        ProductReviewsSection(productId: p.id),
        if (d.related.isNotEmpty) ...[
          Padding(
            padding: const EdgeInsets.fromLTRB(AppSpacing.screen, 0, AppSpacing.screen, AppSpacing.sm),
            child: Text(CatalogStrings.related.of(context), style: text.titleMedium),
          ),
          ProductStrip(products: d.related),
        ],
      ],
    );
  }
}

class _InfoLine extends StatelessWidget {
  const _InfoLine({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: AppSpacing.sm,
        children: [
          Icon(icon, size: 20, color: Theme.of(context).colorScheme.onSurfaceVariant),
          Expanded(child: Text(text, style: Theme.of(context).textTheme.bodyMedium)),
        ],
      );
}

/// Ảnh vuốt ngang + chỉ số "1/n"; chưa có ảnh → một ô placeholder.
class _Gallery extends StatefulWidget {
  const _Gallery({super.key, required this.urls});

  final List<String?> urls;

  @override
  State<_Gallery> createState() => _GalleryState();
}

class _GalleryState extends State<_Gallery> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final n = widget.urls.length;
    return AspectRatio(
      aspectRatio: 1,
      child: Stack(
        fit: StackFit.expand,
        children: [
          PageView.builder(
            itemCount: n,
            onPageChanged: (i) => setState(() => _index = i),
            itemBuilder: (_, i) => ProductImage(url: widget.urls[i]),
          ),
          if (n > 1)
            Positioned(
              right: AppSpacing.screen,
              bottom: AppSpacing.screen,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm, vertical: 2),
                // Chỉ số nằm trên ảnh → cặp cố định nền tối mờ + chữ trắng ở cả hai chế độ.
                decoration: BoxDecoration(
                  color: AppColors.ink.withValues(alpha: 0.6),
                  borderRadius: BorderRadius.circular(AppRadius.badge),
                ),
                child: Text(CatalogStrings.imageIndex(_index + 1, n),
                    style: Theme.of(context).textTheme.labelMedium?.copyWith(color: AppColors.paper)),
              ),
            ),
        ],
      ),
    );
  }
}

/// Thanh mua: "− N +" (tối đa min(tồn, 99)) + nút "Thêm vào giỏ · tổng tạm".
class _BuyBar extends ConsumerStatefulWidget {
  const _BuyBar({required this.product});

  final Product product;

  @override
  ConsumerState<_BuyBar> createState() => _BuyBarState();
}

class _BuyBarState extends ConsumerState<_BuyBar> {
  int _qty = 1;
  bool _busy = false;

  Future<void> _add(int qty) async {
    setState(() => _busy = true);
    final ok = await addToCart(context, ref, widget.product, quantity: qty);
    if (!mounted) return;
    setState(() {
      _busy = false;
      if (ok) _qty = 1;
    });
  }

  @override
  Widget build(BuildContext context) {
    final p = widget.product;
    final max = p.stock.clamp(1, 99);
    final qty = _qty.clamp(1, max); // refresh làm tồn giảm → không để số chọn vượt tồn mới
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.sm, AppSpacing.screen, AppSpacing.sm),
        child: Row(
          spacing: AppSpacing.sm,
          children: [
            if (p.canBuy)
              QuantityStepper(value: qty, max: max, onChanged: _busy ? null : (v) => setState(() => _qty = v)),
            Expanded(
              child: FilledButton(
                onPressed: p.canBuy && !_busy ? () => _add(qty) : null,
                // Màn hẹp/chữ to: cho xuống 2 dòng (nút cao theo minimumSize) thay vì cắt mất giá.
                style: FilledButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md)),
                child: Text(
                  p.canBuy
                      ? CartStrings.addWithPrice(p.currentPrice * qty).of(context)
                      : (p.isAvailable ? CatalogStrings.soldOut.of(context) : CatalogStrings.unavailable.of(context)),
                  maxLines: 2,
                  textAlign: TextAlign.center,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
