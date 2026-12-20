import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/router/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/price_tag.dart';
import '../../cart/application/cart_controller.dart';
import '../../cart/cart_strings.dart';
import '../../cart/presentation/add_to_cart.dart';
import '../../catalog/catalog_routes.dart';
import '../../catalog/presentation/widgets/product_image.dart';
import '../ai_strings.dart';
import '../data/ai_models.dart';

/// Bong bóng câu hỏi của khách (bên phải, nền leaf).
class UserBubble extends StatelessWidget {
  const UserBubble({super.key, required this.text});

  final String text;

  @override
  Widget build(BuildContext context) => Align(
        alignment: Alignment.centerRight,
        child: Semantics(
          label: '${AiStrings.you.of(context)}: $text',
          excludeSemantics: true,
          child: Container(
            constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.8),
            padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.sm),
            decoration: BoxDecoration(
              color: Theme.of(context).colorScheme.primary,
              borderRadius: BorderRadius.circular(AppRadius.card),
            ),
            child: Text(text, style: TextStyle(color: Theme.of(context).colorScheme.onPrimary)),
          ),
        ),
      );
}

/// "Bếp đang nghĩ…" trong lúc chờ backend (có thể tới ~45 giây).
class ThinkingBubble extends StatelessWidget {
  const ThinkingBubble({super.key});

  @override
  Widget build(BuildContext context) => Align(
        alignment: Alignment.centerLeft,
        child: Semantics(
          liveRegion: true,
          child: _BotBox(
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2)),
                SizedBox(width: AppSpacing.sm),
                Text(AiStrings.thinking.of(context)),
              ],
            ),
          ),
        ),
      );
}

class _BotBox extends StatelessWidget {
  const _BotBox({required this.child});

  final Widget child;

  @override
  // Material (không phải Container) để ExpansionTile của công thức vẽ được ink.
  Widget build(BuildContext context) => Material(
        color: Theme.of(context).colorScheme.surfaceContainerLow,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: Padding(padding: const EdgeInsets.all(AppSpacing.md), child: child),
      );
}

/// Câu trả lời của bếp AI: lời nhắn, thẻ SP (giá/tồn/số lượng gợi ý từ backend), công thức, nguyên liệu còn thiếu.
class AssistantMessageView extends ConsumerStatefulWidget {
  const AssistantMessageView({super.key, required this.message});

  final AiMessage message;

  @override
  ConsumerState<AssistantMessageView> createState() => _AssistantMessageViewState();
}

class _AssistantMessageViewState extends ConsumerState<AssistantMessageView> {
  bool _adding = false; // chạm hai lần chỉ gửi một request

  Future<void> _addAll() async {
    final lang = AppLanguage.of(context); // lấy trước await
    if (_adding) return;
    setState(() => _adding = true);
    final router = GoRouter.of(context);
    final viewCart = SnackBarAction(label: CartStrings.viewCart.ofLanguage(lang), onPressed: () => router.go(AppRoutes.cart));
    String message;
    SnackBarAction? action;
    try {
      final r = await ref.read(cartControllerProvider.notifier).addMany(widget.message.addable);
      final added = r.addedIds.length;
      message = added == 0
          ? AiStrings.addedNone.ofLanguage(lang)
          : r.skipped.isEmpty
              ? AiStrings.addedAll(added).ofLanguage(lang)
              : AiStrings.addedSome(added, r.skipped.length).ofLanguage(lang);
      if (added > 0) action = viewCart;
    } on ApiException catch (e) {
      if (e.code == 'UNAUTHENTICATED') {
        if (mounted) setState(() => _adding = false);
        return;
      }
      // Như ReorderButton: không rõ server đã thêm chưa → tải lại giỏ, không tự gửi lại.
      final unknown = e.code == ApiException.timeout ||
          e.code == ApiException.networkError ||
          e.code == ApiException.parseError ||
          (e.statusCode ?? 0) >= 500;
      if (unknown) {
        ref.invalidate(cartControllerProvider);
        message = AiStrings.addUnsure.ofLanguage(lang);
        action = viewCart;
      } else {
        message = cartErrorMessage(e, lang);
      }
    } catch (_) {
      message = AppStrings.unknownError.ofLanguage(lang);
    }
    if (!mounted) return;
    setState(() => _adding = false);
    showCartSnack(context, message, action: action);
  }

  @override
  Widget build(BuildContext context) {
    final m = widget.message;
    final text = Theme.of(context).textTheme;
    return Align(
      alignment: Alignment.centerLeft,
      child: _BotBox(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (m.isFallback) ...[
              Text(AiStrings.fallback.of(context), style: text.labelMedium?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant)),
              const SizedBox(height: AppSpacing.xs),
            ],
            Text(m.content),
            if (m.actions.contains('search'))
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.sm),
                child: OutlinedButton.icon(
                  onPressed: () => context.push(CatalogRoutes.search),
                  icon: const Icon(Icons.search),
                  label: Text(AiStrings.searchProducts.of(context)),
                ),
              ),
            for (final p in m.products) ...[
              const SizedBox(height: AppSpacing.sm),
              _ProductCard(product: p),
            ],
            if (m.estimatedTotal != null) ...[
              const SizedBox(height: AppSpacing.sm),
              Text(AiStrings.estimatedTotal(m.estimatedTotal!).of(context), style: text.titleSmall),
              Text(AiStrings.priceNote.of(context), style: text.bodySmall),
            ],
            if (m.addable.length > 1 && m.actions.contains('add_all_to_cart'))
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.sm),
                child: FilledButton.icon(
                  onPressed: _adding ? null : _addAll,
                  icon: _adding
                      ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2))
                      : const Icon(Icons.add_shopping_cart),
                  label: Text(AiStrings.addAll.of(context)),
                ),
              ),
            if (m.recipe != null) _RecipeView(recipe: m.recipe!),
            for (final (label, items) in [(AiStrings.missing, m.missingIngredients), (AiStrings.unchecked, m.uncheckedIngredients)])
              if (items.isNotEmpty) ...[
                const SizedBox(height: AppSpacing.sm),
                Text(label.of(context), style: text.labelMedium),
                const SizedBox(height: AppSpacing.xs),
                Wrap(
                  spacing: AppSpacing.xs,
                  runSpacing: AppSpacing.xs,
                  children: [for (final s in items) Chip(label: Text(s), visualDensity: VisualDensity.compact)],
                ),
              ],
          ],
        ),
      ),
    );
  }
}

class _ProductCard extends ConsumerWidget {
  const _ProductCard({required this.product});

  final AiProduct product;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final p = product;
    final text = Theme.of(context).textTheme;
    return Container(
      padding: const EdgeInsets.all(AppSpacing.sm),
      decoration: BoxDecoration(
        color: Theme.of(context).colorScheme.surface,
        border: Border.all(color: Theme.of(context).colorScheme.outlineVariant),
        borderRadius: BorderRadius.circular(AppRadius.card), // cùng vỏ thẻ 6dp với ProductCard
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(AppRadius.field),
                child: SizedBox.square(dimension: 64, child: ProductImage(url: p.imageUrl)),
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(p.name, style: text.titleSmall, maxLines: 2, overflow: TextOverflow.ellipsis),
                    const SizedBox(height: AppSpacing.xs),
                    PriceTag(amount: p.currentPrice),
                    const SizedBox(height: AppSpacing.xs),
                    Text(
                      p.suggestedQuantity > 0 ? AiStrings.suggestedQty(p.suggestedQuantity, p.unit).of(context) : AiStrings.soldOut.of(context),
                      style: text.bodySmall,
                    ),
                  ],
                ),
              ),
            ],
          ),
          Wrap(
            spacing: AppSpacing.sm,
            children: [
              TextButton(
                onPressed: () => context.push(CatalogRoutes.product(p.id)),
                child: Semantics(
                  label: '${AiStrings.viewProduct.of(context)} ${p.name}',
                  excludeSemantics: true,
                  child: Text(AiStrings.viewProduct.of(context)),
                ),
              ),
              TextButton(
                onPressed: p.suggestedQuantity > 0
                    ? () => addToCartById(context, ref, p.id, quantity: p.suggestedQuantity)
                    : null,
                child: Semantics(
                  label: '${AiStrings.addToCart.of(context)} ${p.name}',
                  excludeSemantics: true,
                  child: Text(p.suggestedQuantity > 0 ? AiStrings.addToCart.of(context) : AiStrings.soldOut.of(context)),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _RecipeView extends StatelessWidget {
  const _RecipeView({required this.recipe});

  final AiRecipe recipe;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return ExpansionTile(
      tilePadding: EdgeInsets.zero,
      childrenPadding: const EdgeInsets.only(bottom: AppSpacing.sm),
      expandedCrossAxisAlignment: CrossAxisAlignment.start,
      title: Text(AiStrings.recipe(recipe.name, recipe.servings).of(context), style: text.titleSmall),
      children: [
        if (recipe.ingredients.isNotEmpty) ...[
          Text(AiStrings.ingredients.of(context), style: text.labelMedium),
          for (final i in recipe.ingredients) Text('• $i'),
          const SizedBox(height: AppSpacing.sm),
        ],
        if (recipe.steps.isNotEmpty) ...[
          Text(AiStrings.steps.of(context), style: text.labelMedium),
          for (final (n, s) in recipe.steps.indexed) Text('${n + 1}. $s'),
        ],
      ],
    );
  }
}
