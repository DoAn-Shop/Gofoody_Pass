import 'dart:math';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../application/catalog_providers.dart';
import '../catalog_routes.dart';
import '../catalog_strings.dart';
import '../data/product.dart';
import '../data/product_query.dart';
import 'widgets/product_image.dart';

/// Tab Danh mục: 2 cột (3 khi rộng ≥ 600), ảnh ngang 16:10, tên căn trái,
/// số SP phụ, chevron; chạm → `/search?category_id=`.
class CategoriesScreen extends ConsumerWidget {
  const CategoriesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final categories = ref.watch(categoriesProvider);
    return Scaffold(
      appBar: AppBar(title: Text(CatalogStrings.categories.of(context))),
      body: AsyncValueView(
        value: categories,
        onRetry: () => ref.invalidate(categoriesProvider),
        data: (list) => RefreshIndicator(
          onRefresh: () => ref.refresh(categoriesProvider.future),
          child: LayoutBuilder(builder: (context, c) {
            if (list.isEmpty) {
              // Cuộn được để vẫn kéo làm mới khi rỗng.
              return ListView(children: [
                SizedBox(
                  height: c.maxHeight,
                  child: EmptyView(title: CatalogStrings.categoriesEmpty.of(context), icon: Icons.category_outlined),
                ),
              ]);
            }
            final columns = c.maxWidth >= 600 ? 3 : 2;
            final width = (c.maxWidth - AppSpacing.screen * 2 - AppSpacing.md * (columns - 1)) / columns;
            // Đo phần chữ thật (tên + số lượng ≤2 dòng) theo cỡ chữ hệ thống; mọi ô cao bằng ô dài nhất.
            final labels = list.map((cat) =>
                _CategoryTile.textHeight(context, cat.name, width) +
                _CategoryTile.textHeight(context, CatalogStrings.productCount(cat.productCount).of(context), width, count: true));
            return GridView.builder(
              padding: const EdgeInsets.all(AppSpacing.screen),
              gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: columns,
                crossAxisSpacing: AppSpacing.md,
                mainAxisSpacing: AppSpacing.md,
                mainAxisExtent: width / _CategoryTile.imageRatio +
                    max(_CategoryTile.chevron, AppSpacing.sm * 2 + _CategoryTile.gap + labels.reduce(max)),
              ),
              itemCount: list.length,
              itemBuilder: (_, i) => _CategoryTile(category: list[i]),
            );
          }),
        ),
      ),
    );
  }
}

class _CategoryTile extends StatelessWidget {
  const _CategoryTile({required this.category});

  final Category category;

  /// Ảnh ngang 16:10 (cover, căn giữa) – ảnh danh mục là ảnh món/nhóm hàng nên cắt trên-dưới không mất nội dung chính.
  static const imageRatio = 16 / 10;
  static const chevron = 18.0;
  static const gap = 2.0;

  /// Bề rộng phần chữ: trừ đệm trái `sm`, đệm phải `xs` và chevron.
  static double _textWidth(double width) => width - AppSpacing.sm - AppSpacing.xs - chevron - AppSpacing.xs;

  static TextStyle? _style(BuildContext context, {bool count = false}) {
    final text = Theme.of(context).textTheme;
    return count ? text.bodySmall : text.labelLarge;
  }

  /// Tên: 2 dòng như cũ ở chữ 100%; chữ phóng to được 3 dòng để không mất chữ. Số lượng: 2 dòng.
  static int _maxLines(BuildContext context, {bool count = false}) {
    final size = _style(context)?.fontSize ?? 14;
    return !count && MediaQuery.textScalerOf(context).scale(size) > size ? 3 : 2;
  }

  /// Chiều cao [s] khi hiển thị trong ô rộng [width] – cùng style/maxLines/căn trái như [build].
  static double textHeight(BuildContext context, String s, double width, {bool count = false}) {
    // Lấy thuộc tính giống hệt Text/RichText dựng cho [build] (Text không đặt strutStyle → không truyền).
    final defaults = DefaultTextStyle.of(context);
    var style = defaults.style.merge(_style(context, count: count));
    if (MediaQuery.boldTextOf(context)) style = style.merge(const TextStyle(fontWeight: FontWeight.bold));
    final painter = TextPainter(
      text: TextSpan(text: s, style: style),
      textDirection: Directionality.of(context),
      textScaler: MediaQuery.textScalerOf(context),
      maxLines: _maxLines(context, count: count),
      ellipsis: '…',
      locale: Localizations.maybeLocaleOf(context),
      textWidthBasis: defaults.textWidthBasis,
      textHeightBehavior: defaults.textHeightBehavior ?? DefaultTextHeightBehavior.maybeOf(context),
    )..layout(maxWidth: _textWidth(width));
    final h = painter.height;
    painter.dispose();
    return h;
  }

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => context.push(CatalogRoutes.searchWith(ProductQuery(categoryId: category.id))),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AspectRatio(
              aspectRatio: imageRatio,
              child: ProductImage(url: category.imageUrl, icon: Icons.category_outlined),
            ),
            // Phần chữ chiếm hết chiều cao còn lại (mọi ô cao bằng nhau); tên ở trên, "x sản phẩm" ghim đáy.
            Expanded(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(AppSpacing.sm, AppSpacing.sm, AppSpacing.xs, AppSpacing.sm),
                child: Row(
                  spacing: AppSpacing.xs,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Text(category.name,
                              maxLines: _maxLines(context), overflow: TextOverflow.ellipsis, style: _style(context)),
                          // Số lượng được xuống 2 dòng ở ô hẹp/chữ to thay vì bị cắt; chiều cao ô đã tính cho 2 dòng.
                          Padding(
                            padding: const EdgeInsets.only(top: gap),
                            child: Text(CatalogStrings.productCount(category.productCount).of(context),
                                maxLines: _maxLines(context, count: true),
                                overflow: TextOverflow.ellipsis,
                                style: _style(context, count: true)
                                    ?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant)),
                          ),
                        ],
                      ),
                    ),
                    ExcludeSemantics(
                      child: Icon(Icons.chevron_right, size: chevron, color: Theme.of(context).colorScheme.onSurfaceVariant),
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
