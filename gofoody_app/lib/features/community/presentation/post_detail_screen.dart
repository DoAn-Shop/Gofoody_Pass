import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/l10n/app_strings.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/router/app_router.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../core/widgets/state_views.dart';
import '../../auth/application/auth_redirect.dart';
import '../../cart/application/cart_controller.dart';
import '../../cart/cart_strings.dart';
import '../../cart/data/cart.dart';
import '../../cart/presentation/add_to_cart.dart';
import '../../catalog/application/catalog_providers.dart';
import '../../catalog/catalog_routes.dart';
import '../../catalog/presentation/widgets/product_image.dart';
import '../../orders/orders_strings.dart';
import '../../reviews/presentation/report_review_dialog.dart';
import '../community_strings.dart';
import '../data/community_repository.dart';
import '../data/post_models.dart';
import 'post_comments.dart';
import 'post_widgets.dart';

/// Mở đăng nhập kèm `from` (cùng cách nút yêu thích/giỏ).
void pushLogin(BuildContext context) =>
    context.push(Uri(path: AuthRoutes.login, queryParameters: {'from': GoRouterState.of(context).uri.toString()}).toString());

/// Chi tiết bài công khai `GET /posts/{id}`: ảnh, nguyên liệu (SP liên kết), các bước, thích, bình luận, báo cáo, mua nguyên liệu.
class PostDetailScreen extends ConsumerWidget {
  const PostDetailScreen({super.key, required this.id});

  final int id;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final detail = ref.watch(postDetailProvider(id));
    final loggedIn = ref.watch(viewerIdProvider) != null;
    final post = detail.value;
    return Scaffold(
      appBar: AppBar(
        title: Text(CommunityStrings.title.of(context)),
        actions: [
          if (post != null && !post.card.isMine)
            IconButton(
              key: const Key('post-report'),
              tooltip: CommunityStrings.reportPostTitle.of(context),
              icon: const Icon(Icons.flag_outlined),
              onPressed: () => loggedIn ? _report(context, ref) : pushLogin(context),
            ),
        ],
      ),
      body: AsyncValueView(
        value: detail,
        onRetry: () => ref.invalidate(postDetailProvider(id)),
        data: (d) => RefreshIndicator(
          onRefresh: () => ref.refresh(postDetailProvider(id).future),
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.screen),
            children: [
              PostContent(
                detail: d,
                actions: [
                  LikeButton(key: ValueKey('like-${d.card.id}-${d.card.likeCount}'), post: d.card),
                  const SizedBox(height: AppSpacing.md),
                  BuyIngredientsButton(detail: d),
                ],
              ),
              const Divider(height: AppSpacing.lg * 2),
              PostComments(postId: d.card.id, onGone: () => ref.invalidate(postDetailProvider(id))),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _report(BuildContext context, WidgetRef ref) async {
    // Báo cáo thuộc phiên lúc bấm (chi tiết đang hiện là của phiên này); phiên đổi → chặn trước khi gửi.
    final session = ref.read(sessionCoordinatorProvider);
    final t = session.captureTicket();
    final r = await showReportContentDialog(
      context,
      title: CommunityStrings.reportPostTitle.of(context),
      explain: CommunityStrings.reportExplain.of(context),
      send: (ref, reason, detail) =>
          ref.read(communityRepositoryProvider).report(id, reason: reason, detail: detail, ticket: t),
    );
    if (r == null || !context.mounted || !session.isCurrent(t)) return;
    ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(r.message)));
    if (r.gone) ref.invalidate(postDetailProvider(id));
  }
}

/// Nội dung bài dùng chung cho chi tiết công khai và "Bài viết của tôi". [actions] chèn sau phần meta.
class PostContent extends StatelessWidget {
  const PostContent({super.key, required this.detail, this.actions = const [], this.likeCount});

  final PostDetail detail;
  final List<Widget> actions;
  final int? likeCount;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final c = detail.card;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (detail.images.isNotEmpty) _Gallery(images: detail.images),
        const SizedBox(height: AppSpacing.md),
        Text(c.title, style: text.titleLarge),
        const SizedBox(height: AppSpacing.xs),
        Text(
          [c.author.name, if (c.publishedAt != null) CommunityStrings.postedOn(c.publishedAt!).of(context)].join(' · '),
          style: text.bodySmall,
        ),
        const SizedBox(height: AppSpacing.sm),
        PostMeta(post: c, likeCount: likeCount),
        const SizedBox(height: AppSpacing.md),
        Text(c.description),
        const SizedBox(height: AppSpacing.md),
        ...actions,
        const SizedBox(height: AppSpacing.lg),
        Text(CommunityStrings.ingredients.of(context), style: text.titleMedium),
        for (final (n, i) in detail.ingredients.indexed) ...[
          if (n > 0) const Divider(height: 1),
          _IngredientRow(ingredient: i),
        ],
        const SizedBox(height: AppSpacing.lg),
        Text(CommunityStrings.steps.of(context), style: text.titleMedium),
        const SizedBox(height: AppSpacing.sm),
        for (var s = 0; s < detail.steps.length; s++)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.md),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(CommunityStrings.step(s + 1).of(context), style: text.labelLarge),
                const SizedBox(height: AppSpacing.xs),
                Text(detail.steps[s]),
              ],
            ),
          ),
      ],
    );
  }
}

class _Gallery extends StatelessWidget {
  const _Gallery({required this.images});

  final List<PostImageRef> images;

  @override
  Widget build(BuildContext context) => ClipRRect(
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: AspectRatio(
          aspectRatio: 4 / 3,
          child: PageView(
            children: [
              for (var i = 0; i < images.length; i++)
                Stack(
                  fit: StackFit.expand,
                  children: [
                    ProductImage(url: images[i].url, icon: Icons.restaurant_menu),
                    if (images.length > 1)
                      Positioned(
                        right: 8,
                        bottom: 8,
                        // Cùng kiểu chỉ số ảnh của chi tiết SP: cặp cố định nền tối mờ + chữ trắng, badge 2dp.
                        child: DecoratedBox(
                          decoration: BoxDecoration(
                            color: AppColors.ink.withValues(alpha: 0.6),
                            borderRadius: BorderRadius.circular(AppRadius.badge),
                          ),
                          child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm, vertical: 2),
                            child: Text('${i + 1}/${images.length}',
                                style: Theme.of(context).textTheme.labelMedium?.copyWith(color: AppColors.paper)),
                          ),
                        ),
                      ),
                  ],
                ),
            ],
          ),
        ),
      );
}

class _IngredientRow extends StatelessWidget {
  const _IngredientRow({required this.ingredient});

  final PostIngredient ingredient;

  @override
  Widget build(BuildContext context) {
    final p = ingredient.product;
    final text = Theme.of(context).textTheme;
    return ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text('${ingredient.name} – ${ingredient.amount}'),
      subtitle: p == null
          ? Text(CommunityStrings.selfBuy.of(context), style: text.bodySmall)
          : Text('${p.name} · ${formatVnd(p.currentPrice)}${p.canBuy ? '' : ' · ${CartStrings.soldOutNow.of(context)}'}'),
      leading: p == null
          ? const Icon(Icons.shopping_basket_outlined)
          : ClipRRect(
              borderRadius: BorderRadius.circular(AppRadius.field),
              child: SizedBox.square(dimension: 48, child: ProductImage(url: p.imageUrl)),
            ),
      trailing: p == null ? null : const Icon(Icons.chevron_right),
      onTap: p == null ? null : () => context.push(CatalogRoutes.product(p.id)),
    );
  }
}

/// Thích/bỏ thích: hiển thị theo số backend trả về, không tự cộng trừ.
class LikeButton extends ConsumerStatefulWidget {
  const LikeButton({super.key, required this.post});

  final PostCard post;

  @override
  ConsumerState<LikeButton> createState() => _LikeButtonState();
}

class _LikeButtonState extends ConsumerState<LikeButton> {
  late bool _liked = widget.post.isLiked;
  late int _count = widget.post.likeCount;
  bool _busy = false;

  /// `_liked` là của người xem lúc nút dựng (chi tiết của phiên đó) → thao tác gửi bằng vé phiên này.
  late final Future<SessionTicket> _origin;

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
  }

  Future<void> _toggle() async {
    if (ref.read(viewerIdProvider) == null) return pushLogin(context);
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final t = await _origin;
      final r = await ref.read(communityRepositoryProvider).setLiked(widget.post.id, !_liked, ticket: t);
      if (mounted && ref.read(sessionCoordinatorProvider).isCurrent(t)) {
        setState(() {
          _liked = r.isLiked;
          _count = r.likeCount;
        });
        ref.invalidate(postDetailProvider(widget.post.id)); // dòng meta "x thích" lấy lại số backend (E2E 23/11)
      }
    } on ApiException catch (e) {
      if (mounted && e.code != 'UNAUTHENTICATED' && e.code != ApiException.sessionChanged) {
        ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(e.messageOf(context))));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => OutlinedButton.icon(
        key: const Key('post-like'),
        style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
        onPressed: _busy ? null : _toggle,
        icon: Icon(_liked ? Icons.favorite : Icons.favorite_border, color: _liked ? AppColors.tomato : null),
        label: Text('${_liked ? CommunityStrings.unlike.of(context) : CommunityStrings.like.of(context)} · ${CommunityStrings.likes(_count).of(context)}'),
      );
}

/// "Thêm nguyên liệu vào giỏ": gửi `cart_items` của backend qua `POST /cart/items/bulk`, báo đúng phần đã thêm.
class BuyIngredientsButton extends ConsumerStatefulWidget {
  const BuyIngredientsButton({super.key, required this.detail});

  final PostDetail detail;

  @override
  ConsumerState<BuyIngredientsButton> createState() => _BuyIngredientsButtonState();
}

class _BuyIngredientsButtonState extends ConsumerState<BuyIngredientsButton> {
  bool _busy = false;

  static Tr _reason(BulkSkip s) => switch (s.reason) {
        'out_of_stock' when (s.available ?? 0) > 0 => OrderStrings.skipOnlyLeft(s.available!),
        'out_of_stock' => OrderStrings.skipSoldOut,
        'line_limit' => OrderStrings.skipLineLimit,
        _ => OrderStrings.skipUnavailable,
      };

  Future<void> _buy() async {
    final lang = AppLanguage.of(context); // lấy trước await
    final d = widget.detail;
    if (ref.read(viewerIdProvider) == null) return pushLogin(context);
    if (_busy || d.cartProductIds.isEmpty) return; // không bao giờ gửi danh sách rỗng
    setState(() => _busy = true);
    final router = GoRouter.of(context);
    final names = {for (final i in d.ingredients) if (i.product != null) i.product!.id: i.product!.name};
    String message;
    SnackBarAction? action;
    try {
      final r = await ref.read(cartControllerProvider.notifier).addMany({for (final id in d.cartProductIds) id: 1});
      final failed = [for (final s in r.skipped) '${names[s.productId] ?? '#${s.productId}'} (${_reason(s).ofLanguage(lang)})'].join(', ');
      message = r.addedIds.isEmpty
          ? CommunityStrings.cartNone(failed).ofLanguage(lang)
          : failed.isEmpty
              ? CommunityStrings.cartAdded(r.addedIds.length).ofLanguage(lang)
              : CommunityStrings.cartPartial(r.addedIds.length, failed).ofLanguage(lang);
      if (d.unlinkedCount > 0) message = '$message ${CommunityStrings.unlinkedNote(d.unlinkedCount).ofLanguage(lang)}';
      if (r.addedIds.isNotEmpty) {
        action = SnackBarAction(label: CartStrings.viewCart.ofLanguage(lang), onPressed: () => router.go(AppRoutes.cart));
      }
    } on ApiException catch (e) {
      if (e.code == 'UNAUTHENTICATED') {
        if (mounted) setState(() => _busy = false);
        return;
      }
      final unknown = e.code == ApiException.timeout ||
          e.code == ApiException.networkError ||
          e.code == ApiException.parseError ||
          (e.statusCode ?? 0) >= 500;
      if (unknown) {
        ref.invalidate(cartControllerProvider);
        message = CommunityStrings.cartUnknown.ofLanguage(lang);
        action = SnackBarAction(label: CartStrings.viewCart.ofLanguage(lang), onPressed: () => router.go(AppRoutes.cart));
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
  Widget build(BuildContext context) {
    final d = widget.detail;
    final none = d.cartProductIds.isEmpty;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FilledButton.icon(
          key: const Key('post-buy'),
          style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          onPressed: none || _busy ? null : _buy,
          icon: _busy
              ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2))
              : const Icon(Icons.add_shopping_cart),
          label: Text(CommunityStrings.buyIngredients.of(context)),
        ),
        const SizedBox(height: AppSpacing.xs),
        Text(
          none ? CommunityStrings.noBuyable.of(context) : CommunityStrings.buyHint(d.cartProductIds.length, d.ingredients.length).of(context),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }
}
