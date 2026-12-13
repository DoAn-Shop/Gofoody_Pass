import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../application/favorite_controller.dart';
import '../application/product_list_controller.dart';
import '../catalog_strings.dart';
import 'widgets/product_grid.dart';

/// `/me/favorites`: lưới SP đã thích; bỏ tim → ẩn ngay, danh sách tải lại sau khi server xác nhận.
class FavoritesScreen extends ConsumerWidget {
  const FavoritesScreen({super.key});

  static const _loadMoreThreshold = 600.0;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final list = ref.watch(favoriteListProvider);
    ref.watch(favoriteControllerProvider);
    final fav = ref.read(favoriteControllerProvider.notifier);
    return Scaffold(
      appBar: AppBar(title: Text(CatalogStrings.favoritesTitle.of(context))),
      body: AsyncValueView(
        value: list,
        onRetry: () => ref.invalidate(favoriteListProvider),
        data: (s) {
          final items = s.items.where(fav.isFavorite).toList();
          // Bỏ tim hết các mục đang hiện mà server còn trang sau → tự tải tiếp thay vì báo rỗng.
          if (items.isEmpty && s.hasMore && s.loadMoreError == null) {
            WidgetsBinding.instance.addPostFrameCallback((_) => ref.read(favoriteListProvider.notifier).loadMore());
          }
          return NotificationListener<ScrollNotification>(
            onNotification: (n) {
              if (n.metrics.extentAfter < _loadMoreThreshold && s.loadMoreError == null) {
                ref.read(favoriteListProvider.notifier).loadMore();
              }
              return false;
            },
            child: RefreshIndicator(
              onRefresh: () => ref.refresh(favoriteListProvider.future),
              child: CustomScrollView(
                slivers: [
                  if (items.isEmpty && !s.hasMore)
                    SliverFillRemaining(
                      hasScrollBody: false,
                      child: EmptyView(
                        title: CatalogStrings.favoritesEmpty.of(context),
                        message: CatalogStrings.favoritesEmptyHint.of(context),
                        icon: Icons.favorite_border,
                      ),
                    )
                  else ...[
                    SliverPadding(
                      padding: const EdgeInsets.all(AppSpacing.screen),
                      sliver: ProductSliverGrid(products: items),
                    ),
                    SliverToBoxAdapter(
                      child: ProductListFooter(
                        state: s,
                        onRetry: () => ref.read(favoriteListProvider.notifier).loadMore(),
                      ),
                    ),
                  ],
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
