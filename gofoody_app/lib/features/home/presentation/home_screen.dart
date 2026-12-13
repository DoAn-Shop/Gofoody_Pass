import 'dart:ui' show ImageFilter;

import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../address/address_strings.dart';
import '../../address/application/address_controller.dart';
import '../../catalog/application/catalog_providers.dart';
import '../../catalog/catalog_routes.dart';
import '../../catalog/catalog_strings.dart';
import '../../catalog/data/product.dart';
import '../../catalog/data/product_query.dart';
import '../../catalog/presentation/widgets/product_grid.dart';
import '../../catalog/presentation/widgets/product_image.dart';
import '../../checkout/checkout_strings.dart';
import '../../community/community_strings.dart';
import '../../notifications/presentation/notification_bell.dart';
import '../home_strings.dart';

/// Trang chủ `GET /home`: tìm kiếm, banner, danh mục, các khối SP (gợi ý cá nhân + 3 khối); khối rỗng thì ẩn.
class HomeScreen extends ConsumerWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final home = ref.watch(homeProvider);
    return Scaffold(
      appBar: AppBar(title: const Text(HomeStrings.title), actions: const [NotificationBell()]),
      // Như AsyncValueView, riêng nhánh lỗi giữ ô tìm kiếm phía trên để vẫn tìm được khi /home lỗi.
      body: home.when(
        loading: () => const LoadingView(),
        error: (e, _) => Column(
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.screen, AppSpacing.screen, 0),
              child: _SearchBox(),
            ),
            // when() mặc định skipLoadingOnRefresh: Thử lại vẫn vào nhánh lỗi với isLoading → hiện vòng tải thay cho lỗi cũ.
            Expanded(
              child: home.isLoading
                  ? const LoadingView()
                  : ErrorView(error: e, onRetry: () => ref.invalidate(homeProvider)),
            ),
          ],
        ),
        data: (h) => RefreshIndicator(
          onRefresh: () => ref.refresh(homeProvider.future),
          child: ListView(
            padding: const EdgeInsets.symmetric(vertical: AppSpacing.screen),
            children: [
              const _DeliverTo(),
              const Padding(
                padding: EdgeInsets.symmetric(horizontal: AppSpacing.screen),
                child: _SearchBox(),
              ),
              if (h.banners.isNotEmpty) _BannerCarousel(banners: h.banners),
              if (h.categories.isNotEmpty) ...[
                _SectionHeader(
                  title: CatalogStrings.categories.of(context),
                  actionLabel: CatalogStrings.seeAllCategories.of(context),
                  onAction: () => context.go(CatalogRoutes.categories),
                ),
                _CategoryRow(categories: h.categories),
              ],
              if (!h.hasProducts)
                EmptyView(
                  title: CatalogStrings.homeEmpty.of(context),
                  message: CatalogStrings.homeEmptyHint.of(context),
                  icon: Icons.storefront_outlined,
                )
              else ...[
                _ProductSection(CatalogStrings.forYou.of(context), h.forYou, null), // chưa có màn danh sách gợi ý → không "Xem thêm"
                _ProductSection(CatalogStrings.onSale.of(context), h.onSale, const ProductQuery(onSale: true)),
                _ProductSection(
                    CatalogStrings.bestSellers.of(context), h.bestSellers, const ProductQuery(sort: ProductSort.bestSelling)),
                _ProductSection(CatalogStrings.newArrivals.of(context), h.newArrivals, const ProductQuery()),
              ],
              // Lối vào Cộng đồng công thức (không thêm tab dưới); cuối trang để không đẩy khối bán hàng.
              Padding(
                padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.md, AppSpacing.screen, 0),
                child: Card(
                  key: const Key('home-community'),
                  child: ListTile(
                    leading: const Icon(Icons.restaurant_menu),
                    title: Text(CommunityStrings.title.of(context)),
                    subtitle: Text(CommunityStrings.homeEntryHint.of(context)),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => context.push(CommunityRoutes.feed),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// "Giao đến…": địa chỉ mặc định; chưa đăng nhập / chưa có địa chỉ thì ẩn.
class _DeliverTo extends ConsumerWidget {
  const _DeliverTo();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final address = ref.watch(addressControllerProvider).value?.where((a) => a.isDefault).firstOrNull;
    if (address == null) return const SizedBox.shrink();
    return InkWell(
      onTap: () => context.push(AddressRoutes.list),
      child: Container(
        constraints: const BoxConstraints(minHeight: kMinInteractiveDimension), // vùng chạm ≥ 48dp
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.screen),
        child: Row(
          spacing: AppSpacing.xs,
          children: [
            const Icon(Icons.location_on, size: 18, color: AppColors.tomato), // icon ≥ 3:1 cả hai nền
            Expanded(
              child: Text(
                CheckoutStrings.deliverTo(address.formattedAddress).of(context),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Ô tìm kiếm giả: chạm là mở `/search` (màn đó mới gõ thật).
class _SearchBox extends StatelessWidget {
  const _SearchBox();

  @override
  Widget build(BuildContext context) => TextField(
        readOnly: true,
        onTap: () => context.push(CatalogRoutes.search),
        decoration: InputDecoration(
          hintText: CatalogStrings.searchHint.of(context),
          prefixIcon: Icon(Icons.search),
        ),
      );
}

class _SectionHeader extends StatelessWidget {
  const _SectionHeader({required this.title, this.actionLabel, this.onAction});

  final String title;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.screen, AppSpacing.sm, AppSpacing.xs),
        child: Row(
          children: [
            Expanded(child: Text(title, style: Theme.of(context).textTheme.titleMedium)),
            if (actionLabel != null)
              TextButton(onPressed: onAction, child: Text(actionLabel!))
            else
              const SizedBox(height: kMinInteractiveDimension), // giữ chiều cao tiêu đề như các khối có nút
          ],
        ),
      );
}

class _ProductSection extends StatelessWidget {
  const _ProductSection(this.title, this.products, this.query);

  final String title;
  final List<Product> products;

  /// null → không có nút "Xem thêm".
  final ProductQuery? query;

  @override
  Widget build(BuildContext context) {
    if (products.isEmpty) return const SizedBox.shrink();
    final q = query;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _SectionHeader(
          title: title,
          actionLabel: q == null ? null : CatalogStrings.seeMore.of(context),
          onAction: q == null ? null : () => context.push(CatalogRoutes.searchWith(q), extra: CatalogRoutes.browseExtra),
        ),
        ProductStrip(products: products),
      ],
    );
  }
}

class _BannerCarousel extends StatefulWidget {
  const _BannerCarousel({required this.banners});

  final List<HomeBanner> banners;

  @override
  State<_BannerCarousel> createState() => _BannerCarouselState();
}

class _BannerCarouselState extends State<_BannerCarousel> {
  final _controller = PageController(viewportFraction: 0.92);
  int _page = 0;

  /// Khung cao cố định (PageView cần chiều cao); chữ dùng Flexible nên không tràn khi chữ ×1.3 ở 320px.
  static const _height = 148.0;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  /// Đích của banner; `none` hoặc dữ liệu sai → không bấm được, không có nút.
  static String? routeFor(HomeBanner b) => switch ((b.targetType, b.targetId)) {
        ('category', final int id) => CatalogRoutes.searchWith(ProductQuery(categoryId: id)),
        ('product', final int id) => CatalogRoutes.product(id),
        ('on_sale', _) => CatalogRoutes.searchWith(const ProductQuery(onSale: true)),
        _ => null,
      };

  /// Biểu tượng khi banner không có ảnh hoặc ảnh lỗi.
  static IconData iconFor(HomeBanner b) => switch (b.targetType) {
        'category' => Icons.category_outlined,
        'product' => Icons.shopping_basket_outlined,
        'on_sale' => Icons.local_offer_outlined,
        _ => Icons.eco_outlined,
      };

  static Tr? ctaFor(HomeBanner b) => switch (b.targetType) {
        'category' => HomeStrings.bannerCategory,
        'product' => HomeStrings.bannerProduct,
        'on_sale' => HomeStrings.bannerOnSale,
        _ => null,
      };

  @override
  void didUpdateWidget(_BannerCarousel old) {
    super.didUpdateWidget(old);
    // Làm mới (đổi ngôn ngữ, admin bớt banner) có thể làm danh sách ngắn lại.
    if (_page >= widget.banners.length) _page = widget.banners.length - 1;
  }

  @override
  Widget build(BuildContext context) {
    final count = widget.banners.length;
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.screen),
      child: Column(
        children: [
          SizedBox(
            height: _height,
            child: PageView.builder(
              controller: _controller,
              itemCount: count,
              onPageChanged: (i) => setState(() => _page = i),
              itemBuilder: (context, i) => Padding(
                padding: const EdgeInsets.symmetric(horizontal: AppSpacing.xs),
                child: Semantics(
                  label: HomeStrings.bannerPage.of(context, {'i': i + 1, 'n': count}),
                  child: _BannerCard(banner: widget.banners[i]),
                ),
              ),
            ),
          ),
          if (count > 1) _PageDots(count: count, current: _page),
        ],
      ),
    );
  }
}

/// Thẻ banner: chữ bên trái (luôn đọc được), toàn ảnh bên phải (không cắt); không gradient, màu theo theme sáng/tối.
class _BannerCard extends StatelessWidget {
  const _BannerCard({required this.banner});

  final HomeBanner banner;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final text = theme.textTheme;
    final b = banner;
    final route = _BannerCarouselState.routeFor(b);
    final cta = route == null ? null : _BannerCarouselState.ctaFor(b);
    return Card(
      key: const Key('home-banner'),
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: route == null ? null : () => context.push(route),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(
              flex: 13,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(AppSpacing.md, AppSpacing.sm, AppSpacing.sm, AppSpacing.sm),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    // Tiêu đề không Flexible: luôn được đủ 2 dòng; phụ đề co lại trước.
                    Text(b.title,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: text.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                    if (b.subtitle != null)
                      Flexible(
                        child: Padding(
                          padding: const EdgeInsets.only(top: AppSpacing.xs),
                          child: Text(b.subtitle!,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: text.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
                        ),
                      ),
                    if (cta != null)
                      Padding(
                        padding: const EdgeInsets.only(top: AppSpacing.sm),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Flexible(
                              child: Text(cta.of(context),
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: text.labelLarge?.copyWith(color: theme.colorScheme.primary)),
                            ),
                            Icon(Icons.chevron_right, size: 18, color: theme.colorScheme.primary),
                          ],
                        ),
                      ),
                  ],
                ),
              ),
            ),
            Expanded(
              // Có ảnh: nửa thẻ để ảnh ngang hiện đủ mà không quá nhỏ; không ảnh: ~35% cho biểu tượng, chữ rộng hơn.
              flex: b.imageUrl == null ? 7 : 13,
              // Ảnh trang trí: tiêu đề đã làm nhãn; không có ảnh/ảnh lỗi → nền trung tính + biểu tượng theo đích.
              child: ExcludeSemantics(
                child: b.imageUrl == null
                    ? ProductImage(url: null, icon: _BannerCarouselState.iconFor(b))
                    : _BannerImage(url: b.imageUrl!, icon: _BannerCarouselState.iconFor(b)),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Ảnh banner: lớp chính là toàn ảnh (contain) – không cắt, không méo. Tỷ lệ ảnh khác khung thì khoảng trống
/// được lấp bằng nền phụ: chính ảnh đó (cover) làm mờ + phủ màu surface. Ảnh lỗi → nền trung tính + biểu tượng.
class _BannerImage extends StatelessWidget {
  const _BannerImage({required this.url, required this.icon});

  final String url;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return Stack(
      fit: StackFit.expand,
      children: [
        ImageFiltered(
          imageFilter: ImageFilter.blur(sigmaX: 6, sigmaY: 6),
          child: CachedNetworkImage(
            imageUrl: url,
            fit: BoxFit.cover,
            errorWidget: (_, _, _) => const SizedBox.shrink(),
          ),
        ),
        ColoredBox(color: Theme.of(context).colorScheme.surface.withValues(alpha: 0.6)),
        CachedNetworkImage(
          imageUrl: url,
          fit: BoxFit.contain,
          errorWidget: (_, _, _) => ProductImage(url: null, icon: icon),
        ),
      ],
    );
  }
}

/// Chấm chỉ trang gọn; chỉ để nhìn (mỗi thẻ đã có nhãn "Banner i trên n").
class _PageDots extends StatelessWidget {
  const _PageDots({required this.count, required this.current});

  final int count;
  final int current;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return ExcludeSemantics(
      child: Padding(
        padding: const EdgeInsets.only(top: AppSpacing.sm),
        child: Row(
          key: const Key('home-banner-dots'),
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            for (var i = 0; i < count; i++)
              AnimatedContainer(
                duration: const Duration(milliseconds: 200),
                margin: const EdgeInsets.symmetric(horizontal: 3),
                width: i == current ? 16 : 6,
                height: 6,
                decoration: BoxDecoration(
                  color: i == current ? scheme.primary : scheme.outlineVariant,
                  borderRadius: BorderRadius.circular(AppRadius.chip),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _CategoryRow extends StatelessWidget {
  const _CategoryRow({required this.categories});

  final List<Category> categories;

  static const _itemWidth = 76.0;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return SizedBox(
      height: _itemWidth + MediaQuery.textScalerOf(context).scale(40),
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.screen),
        itemCount: categories.length,
        separatorBuilder: (_, _) => const SizedBox(width: AppSpacing.sm),
        itemBuilder: (context, i) {
          final c = categories[i];
          return SizedBox(
            width: _itemWidth,
            child: InkWell(
              borderRadius: BorderRadius.circular(AppRadius.card),
              onTap: () => context.push(CatalogRoutes.searchWith(ProductQuery(categoryId: c.id))),
              child: Column(
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(AppRadius.card),
                    child: SizedBox.square(
                      dimension: _itemWidth - AppSpacing.sm,
                      child: ProductImage(url: c.imageUrl, icon: Icons.category_outlined),
                    ),
                  ),
                  const SizedBox(height: AppSpacing.xs),
                  Text(c.name,
                      maxLines: 2,
                      textAlign: TextAlign.center,
                      overflow: TextOverflow.ellipsis,
                      style: text.labelMedium),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
