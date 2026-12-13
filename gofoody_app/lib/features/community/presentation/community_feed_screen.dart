import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../auth/application/auth_redirect.dart';
import '../../catalog/application/catalog_providers.dart';
import '../community_strings.dart';
import '../data/community_repository.dart';
import '../data/post_models.dart';
import 'paged_list.dart';
import 'post_widgets.dart';

/// Bảng tin công khai `GET /posts`: bài đã duyệt, mới nhất trước, "Xem thêm" theo trang.
class CommunityFeedScreen extends ConsumerStatefulWidget {
  const CommunityFeedScreen({super.key});

  @override
  ConsumerState<CommunityFeedScreen> createState() => _CommunityFeedScreenState();
}

class _CommunityFeedScreenState extends ConsumerState<CommunityFeedScreen> {
  final _list = GlobalKey<PagedListState<PostCard>>();

  /// Quay lại từ chi tiết → tải lại để số thích/bình luận khớp backend (E2E 23/11).
  Future<void> _open(int id) async {
    await context.push(CommunityRoutes.post(id));
    if (mounted) await _list.currentState?.reload();
  }

  @override
  Widget build(BuildContext context) {
    final loggedIn = ref.watch(viewerIdProvider) != null;
    return Scaffold(
      appBar: AppBar(title: Text(CommunityStrings.title.of(context))),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('community-create'),
        icon: const Icon(Icons.add),
        label: Text(CommunityStrings.create.of(context)),
        onPressed: () => loggedIn
            ? context.push(CommunityRoutes.create)
            : context.push(Uri(path: AuthRoutes.login, queryParameters: {'from': CommunityRoutes.feed}).toString()),
      ),
      body: PagedList<PostCard>(
        key: _list,
        load: (page, t) => ref.read(communityRepositoryProvider).feed(page: page, ticket: t),
        empty: EmptyView(
          key: Key('community-empty'),
          icon: Icons.menu_book_outlined,
          title: CommunityStrings.feedEmpty.of(context),
          message: CommunityStrings.feedEmptyHint.of(context),
        ),
        padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.screen, AppSpacing.screen, 96),
        itemBuilder: (_, p) => PostCardTile(post: p, onTap: () => _open(p.id)),
      ),
    );
  }
}
