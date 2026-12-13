import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../catalog/presentation/widgets/product_image.dart';
import '../community_strings.dart';
import '../data/post_models.dart';

/// Thẻ bài trong bảng tin / "Bài viết của tôi" ([showStatus] = hiện trạng thái + lý do từ chối).
class PostCardTile extends StatelessWidget {
  const PostCardTile({super.key, required this.post, required this.onTap, this.showStatus = false});

  final PostCard post;
  final VoidCallback onTap;
  final bool showStatus;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Card(
      key: Key('post-${post.id}'),
      clipBehavior: Clip.antiAlias,
      margin: const EdgeInsets.only(bottom: AppSpacing.md),
      child: InkWell(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AspectRatio(
              aspectRatio: 16 / 9,
              child: ProductImage(url: post.coverImageUrl, icon: Icons.restaurant_menu),
            ),
            Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (showStatus && post.status != null) ...[
                    PostStatusChip(status: post.status!),
                    const SizedBox(height: AppSpacing.xs),
                  ],
                  Text(post.title, style: text.titleMedium, maxLines: 2, overflow: TextOverflow.ellipsis),
                  const SizedBox(height: AppSpacing.xs),
                  if (!showStatus) Text(post.author.name, style: text.bodySmall),
                  const SizedBox(height: AppSpacing.xs),
                  PostMeta(post: post),
                  if (showStatus && post.rejectReason != null) ...[
                    const SizedBox(height: AppSpacing.xs),
                    Text(CommunityStrings.rejectReason(post.rejectReason!).of(context),
                        style: text.bodySmall?.copyWith(color: Theme.of(context).colorScheme.error)),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Thời gian nấu · khẩu phần · thích · bình luận.
class PostMeta extends StatelessWidget {
  const PostMeta({super.key, required this.post, this.likeCount});

  final PostCard post;
  final int? likeCount;

  @override
  Widget build(BuildContext context) {
    final style = Theme.of(context).textTheme.bodySmall;
    return Wrap(
      spacing: AppSpacing.md,
      runSpacing: AppSpacing.xs,
      children: [
        _iconText(Icons.schedule, CommunityStrings.minutes(post.cookMinutes).of(context), style),
        _iconText(Icons.people_outline, CommunityStrings.servings(post.servings).of(context), style),
        _iconText(Icons.favorite_border, CommunityStrings.likes(likeCount ?? post.likeCount).of(context), style),
        _iconText(Icons.chat_bubble_outline, CommunityStrings.comments(post.commentCount).of(context), style),
      ],
    );
  }

  static Widget _iconText(IconData icon, String label, TextStyle? style) => Row(
        mainAxisSize: MainAxisSize.min,
        children: [Icon(icon, size: 16), const SizedBox(width: 4), Text(label, style: style)],
      );
}

/// Trạng thái bài (PostStatus backend) theo `status.*` như OrderStatusChip:
/// chờ duyệt = vàng, đã đăng = xanh, bị từ chối/bị ẩn = đỏ; trạng thái lạ → xám trung tính.
class PostStatusChip extends StatelessWidget {
  const PostStatusChip({super.key, required this.status});

  final String status;

  static (Color, Color) colorsOf(String status, [StatusColors c = StatusColors.light]) => switch (status) {
        'pending' => (c.warnBg, c.warnFg),
        'published' => (c.successBg, c.successFg),
        'rejected' || 'hidden' => (c.dangerBg, c.dangerFg),
        _ => (c.neutralBg, c.neutralFg),
      };

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = colorsOf(status, StatusColors.of(context));
    return DecoratedBox(
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(AppRadius.badge)),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm, vertical: 2),
        child: Text(CommunityStrings.statuses[status]?.of(context) ?? status,
            style: Theme.of(context).textTheme.labelMedium?.copyWith(color: fg)),
      ),
    );
  }
}
