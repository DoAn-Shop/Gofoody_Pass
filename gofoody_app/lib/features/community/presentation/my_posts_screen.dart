import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/confirm_dialog.dart';
import '../../../core/widgets/state_views.dart';
import '../community_strings.dart';
import '../data/community_repository.dart';
import '../data/post_models.dart';
import 'paged_list.dart';
import 'post_detail_screen.dart' show PostContent;
import 'post_widgets.dart';

/// "Bài viết của tôi" `GET /posts/mine`: mọi trạng thái, lý do từ chối.
class MyPostsScreen extends ConsumerStatefulWidget {
  const MyPostsScreen({super.key});

  @override
  ConsumerState<MyPostsScreen> createState() => _MyPostsScreenState();
}

class _MyPostsScreenState extends ConsumerState<MyPostsScreen> {
  final _list = GlobalKey<PagedListState<PostCard>>();

  // Quay lại từ form/chi tiết → tải lại (trạng thái có thể đã đổi, bài có thể đã xóa).
  Future<void> _open(String path) async {
    await context.push(path);
    if (mounted) await _list.currentState?.reload();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(CommunityStrings.mine.of(context))),
        floatingActionButton: FloatingActionButton.extended(
          key: const Key('my-posts-create'),
          icon: const Icon(Icons.add),
          label: Text(CommunityStrings.create.of(context)),
          onPressed: () => _open(CommunityRoutes.create),
        ),
        body: PagedList<PostCard>(
          key: _list,
          load: (page, t) => ref.read(communityRepositoryProvider).mine(page: page, ticket: t),
          empty: EmptyView(
            key: Key('my-posts-empty'),
            icon: Icons.edit_note,
            title: CommunityStrings.mineEmpty.of(context),
            message: CommunityStrings.mineEmptyHint.of(context),
          ),
          padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.screen, AppSpacing.screen, 96),
          itemBuilder: (_, p) => PostCardTile(post: p, showStatus: true, onTap: () => _open(CommunityRoutes.minePost(p.id))),
        ),
      );
}

/// Chi tiết bài của tôi `GET /posts/mine/{id}`: trạng thái + lý do, Sửa (trừ bài bị ẩn), Xóa có xác nhận.
class MyPostDetailScreen extends ConsumerStatefulWidget {
  const MyPostDetailScreen({super.key, required this.id});

  final int id;

  @override
  ConsumerState<MyPostDetailScreen> createState() => _MyPostDetailScreenState();
}

class _MyPostDetailScreenState extends ConsumerState<MyPostDetailScreen> {
  bool _deleting = false;

  Future<void> _delete() async {
    final lang = AppLanguage.of(context); // lấy trước await
    // Bài của tôi đang hiện thuộc phiên lúc bấm → xóa bằng vé đó; phiên đổi → không báo/đóng màn theo kết quả.
    final session = ref.read(sessionCoordinatorProvider);
    final t = session.captureTicket();
    final ok = await showConfirmDialog(
      context,
      title: CommunityStrings.deleteConfirmTitle.of(context),
      message: CommunityStrings.deleteConfirm.of(context),
      cancelLabel: CommunityStrings.cancel.of(context),
      confirmLabel: CommunityStrings.confirmDelete.of(context),
      destructive: true,
      confirmKey: const Key('my-post-delete-confirm'),
    );
    if (!ok || !mounted) return;
    setState(() => _deleting = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await ref.read(communityRepositoryProvider).delete(widget.id, ticket: t);
      if (!session.isCurrent(t)) {
        if (mounted) setState(() => _deleting = false);
        return;
      }
      messenger.showAppSnackBar(SnackBar(content: Text(CommunityStrings.deleted.ofLanguage(lang))));
      if (mounted) context.pop();
    } catch (e) {
      if (!mounted) return;
      setState(() => _deleting = false);
      if (e is ApiException && (e.code == 'UNAUTHENTICATED' || e.code == ApiException.sessionChanged)) return;
      messenger.showAppSnackBar(SnackBar(content: Text(e is ApiException ? e.messageOf(context) : AppStrings.unknownError.of(context))));
    }
  }

  Future<void> _edit() async {
    await context.push(CommunityRoutes.edit(widget.id));
    if (mounted) ref.invalidate(myPostDetailProvider(widget.id));
  }

  @override
  Widget build(BuildContext context) {
    final detail = ref.watch(myPostDetailProvider(widget.id));
    return Scaffold(
      appBar: AppBar(title: Text(CommunityStrings.mine.of(context))),
      body: AsyncValueView(
        value: detail,
        onRetry: () => ref.invalidate(myPostDetailProvider(widget.id)),
        data: (d) => ListView(
          padding: const EdgeInsets.all(AppSpacing.screen),
          children: [
            _StatusBanner(card: d.card),
            const SizedBox(height: AppSpacing.md),
            Row(
              children: [
                if (!d.card.isHidden) ...[
                  Expanded(
                    child: OutlinedButton.icon(
                      key: const Key('my-post-edit'),
                      style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                      onPressed: _deleting ? null : _edit,
                      icon: const Icon(Icons.edit_outlined),
                      label: Text(CommunityStrings.edit.of(context)),
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                ],
                Expanded(
                  child: OutlinedButton.icon(
                    key: const Key('my-post-delete'),
                    style: OutlinedButton.styleFrom(
                      minimumSize: const Size.fromHeight(48),
                      foregroundColor: Theme.of(context).colorScheme.error,
                    ),
                    onPressed: _deleting ? null : _delete,
                    icon: const Icon(Icons.delete_outline),
                    label: Text(CommunityStrings.delete.of(context)),
                  ),
                ),
              ],
            ),
            if (d.card.status == 'published')
              TextButton(
                key: const Key('my-post-public'),
                onPressed: () => context.push(CommunityRoutes.post(d.card.id)),
                child: Text(CommunityStrings.viewPublic.of(context)),
              ),
            const SizedBox(height: AppSpacing.md),
            PostContent(detail: d),
          ],
        ),
      ),
    );
  }
}

class _StatusBanner extends StatelessWidget {
  const _StatusBanner({required this.card});

  final PostCard card;

  @override
  Widget build(BuildContext context) {
    final note = switch (card.status) {
      'pending' => CommunityStrings.pendingNote.of(context),
      'rejected' when card.rejectReason != null => CommunityStrings.rejectReason(card.rejectReason!).of(context),
      'hidden' => CommunityStrings.hiddenNote.of(context),
      _ => null,
    };
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (card.status != null) PostStatusChip(status: card.status!),
        if (note != null) ...[
          const SizedBox(height: AppSpacing.xs),
          Text(note, key: const Key('my-post-note')),
        ],
      ],
    );
  }
}
