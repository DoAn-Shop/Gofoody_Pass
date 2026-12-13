import 'dart:math';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/theme/app_theme.dart';
import '../../../../core/utils/money.dart';
import '../../../../core/widgets/price_tag.dart';
import '../../../cart/presentation/add_to_cart.dart';
import '../../catalog_routes.dart';
import '../../catalog_strings.dart';
import '../../data/product.dart';
import 'favorite_button.dart';
import 'product_image.dart';

/// Thẻ SP: ảnh, badge −%, tên 2 dòng, đơn vị, thẻ giá, nút "+". Hết hàng/ngừng bán → ảnh mờ, badge, không có "+".
class ProductCard extends StatelessWidget {
  const ProductCard({super.key, required this.product, this.onOpen});

  final Product product;

  /// Gọi ngay trước khi mở chi tiết (chỉ chạm thẻ; nút +/yêu thích không gọi). Màn tìm kiếm dùng để
  /// ghi lịch sử; nơi khác để null.
  final VoidCallback? onOpen;

  /// Kiểu chữ như `Theme.of` trả cho thẻ: theme app + hình học chữ của Typography (letterSpacing…) như
  /// MaterialApp localize (tiếng Việt thuộc nhóm englishLike). Cỡ/độ đậm/font không phụ thuộc sáng-tối.
  static final _text = () {
    final theme = buildAppTheme();
    return ThemeData.localize(theme, theme.typography.geometryThemeFor(ScriptCategory.englishLike)).textTheme;
  }();

  /// Một giá đại diện cho mỗi độ dài 3–7 chữ số: chữ số đều (tabular) → giá cùng độ dài có cùng bề rộng và
  /// cùng chỗ ngắt dòng ("399.000" / "đ"), nên đo đủ các độ dài là phủ mọi giá < 10 triệu.
  /// shortcut: giá ≥ 10 triệu có thể cần thêm dòng → truyền danh sách SP vào khi cần hỗ trợ.
  static final _prices = [for (var n = 999; n < 10000000; n = n * 10 + 9) formatVnd(n)];

  /// Chiều cao thẻ = ảnh vuông + ngân sách từng phần chữ đo bằng font thật theo [scaler] (Android 14+ phóng
  /// phi tuyến, chữ nhỏ có thể to nhanh hơn chữ lớn): đệm, tên 2 dòng, đơn vị 1 dòng, hàng giá
  /// (thẻ giá + giá gốc xuống dòng khi hẹp, cao tối thiểu bằng nút "+"). Chữ 100% giữ tối thiểu như cũ (width + 124).
  static double extentFor(double width, TextScaler scaler) {
    Size measure(String s, TextStyle? style, double maxWidth) {
      final p = TextPainter(
        text: TextSpan(text: s, style: style),
        textDirection: TextDirection.ltr,
        textScaler: scaler,
      )..layout(maxWidth: maxWidth);
      final size = p.size;
      p.dispose();
      return size;
    }

    final inner = width - AppSpacing.sm * 2;
    final name = measure('A\nA', _text.labelLarge, inner).height;
    final unit = measure('A', _text.bodySmall, inner).height;
    // Như PriceTag(large: false) trong DefaultTextStyle bodyMedium; chừa chỗ nút "+" (trường hợp hẹp nhất).
    final avail = inner - kMinInteractiveDimension;
    final base = _text.bodyMedium;
    // PriceTag là chữ trơn (không còn nền/đệm) cỡ PriceTag.sizeFor().
    final tags = [for (final s in _prices) measure(s, base?.merge(AppTextStyles.price(size: PriceTag.sizeFor())), avail)];
    // Giá gốc đo ở độ đậm bold (≥ w400) để phủ cả chữ đậm hệ thống.
    final originalStyle = base?.merge(AppTextStyles.price(size: 11)).copyWith(fontWeight: FontWeight.bold);
    final originals = [for (final s in _prices) measure(s, originalStyle, avail)];
    var price = 0.0;
    for (var i = 0; i < tags.length; i++) {
      final tagHeight = tags[i].height;
      price = max(price, tagHeight);
      // Giá gốc > giá bán → không ít chữ số hơn.
      for (final original in originals.skip(i)) {
        final oneRun = tags[i].width + AppSpacing.sm + original.width <= avail;
        price = max(price, oneRun ? max(tagHeight, original.height) : tagHeight + original.height);
      }
    }
    final text = AppSpacing.sm * 2 + name + unit + max(kMinInteractiveDimension, price);
    return width + max(124, text);
  }

  @override
  Widget build(BuildContext context) {
    final p = product;
    final text = Theme.of(context).textTheme;
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () {
          onOpen?.call();
          context.push(CatalogRoutes.product(p.id));
        },
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AspectRatio(
              aspectRatio: 1,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  // Hết hàng: chỉ làm mờ ảnh (như dòng giỏ hàng); chữ và badge giữ nguyên độ tương phản.
                  if (p.canBuy)
                    ProductImage(url: p.imageUrl)
                  else
                    Opacity(opacity: AppOpacity.soldOut, child: ProductImage(url: p.imageUrl)),
                  if (p.discountPercent > 0)
                    Positioned(left: AppSpacing.sm, top: AppSpacing.sm, child: _Badge(CatalogStrings.discount(p.discountPercent))),
                  Positioned(right: AppSpacing.xs, top: AppSpacing.xs, child: FavoriteButton(product: p, onImage: true)),
                  if (!p.canBuy)
                    Positioned(
                      left: AppSpacing.sm,
                      bottom: AppSpacing.sm,
                      child: _Badge(p.isAvailable ? CatalogStrings.soldOut.of(context) : CatalogStrings.unavailable.of(context),
                          color: AppColors.ink),
                    ),
                ],
              ),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.all(AppSpacing.sm),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(p.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: text.labelLarge),
                    if (p.unit != null) Text(p.unit!, maxLines: 1, style: text.bodySmall),
                    const Spacer(),
                    Row(
                      children: [
                        Expanded(
                          child: PriceTag(amount: p.currentPrice, originalAmount: p.isOnSale ? p.price : null),
                        ),
                        if (p.canBuy)
                          Consumer(
                            builder: (context, ref, _) => IconButton.filled(
                              key: const Key('product-card-add'),
                              onPressed: () => addToCart(context, ref, p),
                              tooltip: CatalogStrings.addToCartLabel(p.name).of(context),
                              style: compactAddButtonStyle,
                              icon: const Icon(Icons.add),
                            ),
                          ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Nút "+" gọn: nền tròn 34dp màu primary, icon 20dp; `padded` giữ vùng chạm 48×48
/// (Material chuyển chạm ở vùng đệm vào nút) nên hàng giá vẫn cao 48 như `extentFor` đo.
/// Ngoại lệ hình dạng có chủ đích – chỉ cho nút thêm dạng icon gọn, không áp cho nút chữ/CTA.
final compactAddButtonStyle = IconButton.styleFrom(
  fixedSize: const Size.square(compactAddButtonSize),
  minimumSize: const Size.square(compactAddButtonSize),
  padding: EdgeInsets.zero,
  iconSize: 20,
  shape: const CircleBorder(),
  tapTargetSize: MaterialTapTargetSize.padded,
  visualDensity: VisualDensity.standard, // density compact (desktop) sẽ thu vùng chạm còn 40
);

const compactAddButtonSize = 34.0;

/// Nền badge giảm giá: tông tomato đậm nhẹ để chữ trắng 12sp đạt 4,58:1 (tomato chỉ 4,06:1 – H4).
@visibleForTesting
const discountBadgeColor = Color(0xFFD63E2B);

/// Nhãn nằm trên ảnh SP → cặp màu cố định (không theo chế độ) vì nền là ảnh, không phải surface.
class _Badge extends StatelessWidget {
  const _Badge(this.label, {this.color = discountBadgeColor});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm, vertical: 2),
        decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(AppRadius.badge)),
        child: Text(label, style: Theme.of(context).textTheme.labelMedium?.copyWith(color: AppColors.paper)),
      );
}
