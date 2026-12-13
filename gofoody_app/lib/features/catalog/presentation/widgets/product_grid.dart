import 'package:flutter/material.dart';

import '../../../../core/l10n/app_strings.dart';
import '../../../../core/theme/app_theme.dart';
import '../../application/product_list_controller.dart';
import '../../catalog_strings.dart';
import '../../data/product.dart';
import 'product_card.dart';

/// Lưới 2 cột cho tìm kiếm / yêu thích; chiều cao thẻ tính theo bề rộng cột.
class ProductSliverGrid extends StatelessWidget {
  const ProductSliverGrid({super.key, required this.products, this.onOpenProduct});

  final List<Product> products;

  /// Xem [ProductCard.onOpen].
  final VoidCallback? onOpenProduct;

  static const _columns = 2;

  @override
  Widget build(BuildContext context) => SliverLayoutBuilder(
        builder: (context, c) {
          final width = (c.crossAxisExtent - AppSpacing.md * (_columns - 1)) / _columns;
          return SliverGrid.builder(
            gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
              crossAxisCount: _columns,
              crossAxisSpacing: AppSpacing.md,
              mainAxisSpacing: AppSpacing.md,
              mainAxisExtent: ProductCard.extentFor(width, MediaQuery.textScalerOf(context)),
            ),
            itemCount: products.length,
            itemBuilder: (_, i) => ProductCard(product: products[i], onOpen: onOpenProduct),
          );
        },
      );
}

/// Hàng SP cuộn ngang ở trang chủ / SP liên quan.
class ProductStrip extends StatelessWidget {
  const ProductStrip({super.key, required this.products});

  final List<Product> products;

  static const _itemWidth = 152.0;

  @override
  Widget build(BuildContext context) => SizedBox(
        height: ProductCard.extentFor(_itemWidth, MediaQuery.textScalerOf(context)),
        child: ListView.separated(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.screen),
          itemCount: products.length,
          separatorBuilder: (_, _) => const SizedBox(width: AppSpacing.md),
          itemBuilder: (_, i) => SizedBox(width: _itemWidth, child: ProductCard(product: products[i])),
        ),
      );
}

/// Cuối danh sách phân trang: spinner khi còn trang, "Thử lại" khi tải thêm lỗi.
class ProductListFooter extends StatelessWidget {
  const ProductListFooter({super.key, required this.state, required this.onRetry});

  final ProductListState state;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final Widget child;
    if (state.loadMoreError != null) {
      child = Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(CatalogStrings.loadMoreFailed.of(context)),
          TextButton(onPressed: onRetry, child: Text(AppStrings.retry.of(context))),
        ],
      );
    } else if (state.hasMore) {
      child = const Center(child: CircularProgressIndicator());
    } else {
      child = const SizedBox.shrink();
    }
    return Padding(padding: const EdgeInsets.all(AppSpacing.screen), child: child);
  }
}
