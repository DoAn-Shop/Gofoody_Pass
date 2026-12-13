import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/application/auth_redirect.dart';
import '../../catalog/application/catalog_providers.dart';
import '../application/product_reviews_controller.dart';
import '../data/reviews_repository.dart';
import '../reviews_strings.dart';
import 'report_review_dialog.dart';

/// Mục "Đánh giá của khách" trong chi tiết SP. Chỉ hiển thị; ★ trung bình/số lượt vẫn lấy từ chi tiết SP.
class ProductReviewsSection extends ConsumerWidget {
  const ProductReviewsSection({super.key, required this.productId});

  final int productId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final provider = productReviewsProvider(productId);
    final async = ref.watch(provider);
    final error = async.error;
    // SP vừa bị ẩn/xóa → màn chi tiết tự báo không tìm thấy; mục này im lặng.
    if (async.value == null && error is ApiException && error.statusCode == 404) return const SizedBox.shrink();
    final text = Theme.of(context).textTheme;
    final s = async.value;
    return Padding(
      padding: const EdgeInsets.fromLTRB(AppSpacing.screen, 0, AppSpacing.screen, AppSpacing.md),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: AppSpacing.sm,
        children: [
          Text(ReviewStrings.section.of(context), style: text.titleMedium),
          if (s == null && error != null)
            _Retry(message: ReviewStrings.loadFailed.of(context), onRetry: () => ref.invalidate(provider))
          else if (s == null)
            Padding(
              padding: EdgeInsets.all(AppSpacing.md),
              child: Center(child: CircularProgressIndicator(semanticsLabel: ReviewStrings.section.of(context))),
            )
          else if (s.items.isEmpty)
            Text(ReviewStrings.empty.of(context), style: text.bodyMedium?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant))
          else ...[
            for (final r in s.items) _ReviewTile(review: r, productId: productId),
            if (s.loadingMore)
              Center(child: CircularProgressIndicator(semanticsLabel: ReviewStrings.seeMore.of(context)))
            else if (s.loadMoreError != null)
              _Retry(message: ReviewStrings.loadMoreFailed.of(context), onRetry: () => ref.read(provider.notifier).loadMore())
            else if (s.hasMore)
              OutlinedButton(
                style: OutlinedButton.styleFrom(minimumSize: const Size(64, 48)),
                onPressed: () => ref.read(provider.notifier).loadMore(),
                child: Text(ReviewStrings.seeMore.of(context)),
              ),
          ],
        ],
      ),
    );
  }
}

class _Retry extends StatelessWidget {
  const _Retry({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Wrap(
    crossAxisAlignment: WrapCrossAlignment.center,
    spacing: AppSpacing.sm,
    children: [
      Text(message, style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant)),
      TextButton(
        style: TextButton.styleFrom(minimumSize: const Size(48, 48)),
        onPressed: onRetry,
        child: Text(ReviewStrings.retry.of(context)),
      ),
    ],
  );
}

class _ReviewTile extends ConsumerWidget {
  const _ReviewTile({required this.review, required this.productId});

  final ProductReview review;
  final int productId;

  Future<void> _report(BuildContext context, WidgetRef ref) async {
    if (ref.read(viewerIdProvider) == null) {
      final from = GoRouterState.of(context).uri.toString();
      context.push(Uri(path: AuthRoutes.login, queryParameters: {'from': from}).toString());
      return;
    }
    final messenger = ScaffoldMessenger.of(context);
    final result = await showReportReviewDialog(context, reviewId: review.id);
    if (result == null) return;
    // Đã rời màn trong lúc hộp thoại mở → ref không còn dùng được; danh sách autoDispose tự tải lại khi mở lại.
    if (result.gone && context.mounted) ref.invalidate(productReviewsProvider(productId));
    messenger.showAppSnackBar(SnackBar(content: Text(result.message)));
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final r = review;
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final star = StatusColors.of(context).star;
    final name = r.userName?.trim().isNotEmpty ?? false ? r.userName!.trim() : ReviewStrings.anonymous.of(context);
    final when = DateFormat('dd/MM/yyyy').format(r.createdAt.toLocal());
    return DecoratedBox(
      decoration: BoxDecoration(
        border: Border(top: BorderSide(color: scheme.outlineVariant)),
      ),
      child: Padding(
        padding: const EdgeInsets.only(top: AppSpacing.sm),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: AppSpacing.xs,
          children: [
            Text(name, style: text.titleSmall),
            Wrap(
              spacing: AppSpacing.sm,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Semantics(
                  label: ReviewStrings.stars(r.rating).of(context),
                  excludeSemantics: true,
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      for (var n = 1; n <= 5; n++)
                        Icon(n <= r.rating ? Icons.star : Icons.star_border, size: 16, color: star),
                    ],
                  ),
                ),
                Text(
                  r.edited ? '$when ${ReviewStrings.edited.of(context)}' : when,
                  style: text.bodySmall?.copyWith(color: scheme.onSurfaceVariant),
                ),
              ],
            ),
            if (r.comment?.trim().isNotEmpty ?? false) Text(r.comment!.trim(), style: text.bodyMedium),
            if (!r.isMine)
              Align(
                alignment: AlignmentDirectional.centerEnd,
                child: TextButton(
                  style: TextButton.styleFrom(minimumSize: const Size(48, 48)),
                  onPressed: () => _report(context, ref),
                  // Nhãn đầy đủ trên con của nút: nút vẫn giữ hành động chạm cho TalkBack.
                  child: Semantics(
                    label: ReviewStrings.reportHint(name).of(context),
                    excludeSemantics: true,
                    child: Text(ReviewStrings.report.of(context)),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
