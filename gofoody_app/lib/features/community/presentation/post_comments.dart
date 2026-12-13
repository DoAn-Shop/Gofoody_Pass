import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../catalog/application/catalog_providers.dart';
import '../../reviews/presentation/report_review_dialog.dart';
import '../community_strings.dart';
import '../data/community_repository.dart';
import '../data/post_models.dart';
import 'post_detail_screen.dart' show pushLogin;

// Khớp StorePostCommentRequest `content max:500` (đếm code point như Laravel).
const _maxComment = 500;
final _time = DateFormat('HH:mm dd/MM/yyyy');

/// Bình luận một cấp: mới nhất trước, "Xem thêm", xóa của mình, báo cáo của người khác.
/// [onGone] khi backend báo 404 (bài vừa bị ẩn) → màn chi tiết tải lại.
class PostComments extends ConsumerStatefulWidget {
  const PostComments({super.key, required this.postId, required this.onGone});

  final int postId;
  final VoidCallback onGone;

  @override
  ConsumerState<PostComments> createState() => _PostCommentsState();
}

class _PostCommentsState extends ConsumerState<PostComments> {
  final _text = TextEditingController();
  final _items = <PostComment>[];
  int _page = 0;
  int _lastPage = 1;
  bool _loading = false;
  bool _sending = false;
  Object? _error;

  CommunityRepository get _repo => ref.read(communityRepositoryProvider);
  int get _length => _text.text.trim().runes.length;

  /// Khối bình luận dựng trong chi tiết bài của một phiên (đổi phiên → chi tiết tải lại, khối dựng mới).
  /// Mọi request của khối gửi bằng vé này; kết quả về sau khi phiên đổi bị bỏ.
  late final Future<SessionTicket> _origin;
  bool _live(SessionTicket t) => mounted && ref.read(sessionCoordinatorProvider).isCurrent(t);

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
    _loadMore();
  }

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _loadMore() async {
    if (_loading) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final t = await _origin;
      final p = await _repo.comments(widget.postId, page: _page + 1, ticket: t);
      if (!_live(t)) return;
      final seen = {for (final c in _items) c.id}; // bình luận mới chen đầu → trang sau lặp
      setState(() {
        _items.addAll(p.items.where((c) => seen.add(c.id)));
        _page = p.page;
        _lastPage = p.lastPage;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _snack(String m) => ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(m)));

  void _fail(Object e) {
    if (e is ApiException && (e.code == 'UNAUTHENTICATED' || e.code == ApiException.sessionChanged)) return;
    if (e is ApiException && e.statusCode == 404) widget.onGone();
    _snack(e is ApiException ? (e.fieldError('content') ?? e.messageOf(context)) : AppStrings.unknownError.of(context));
  }

  Future<void> _send() async {
    final content = _text.text.trim();
    if (_sending || content.isEmpty || _length > _maxComment) return;
    setState(() => _sending = true);
    try {
      final t = await _origin;
      final c = await _repo.addComment(widget.postId, content, ticket: t);
      if (!_live(t)) return;
      _text.clear();
      setState(() => _items.insert(0, c));
      ref.invalidate(postDetailProvider(widget.postId)); // cập nhật "x bình luận" ở phần meta
    } catch (e) {
      if (mounted) _fail(e);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _delete(PostComment c) async {
    try {
      final t = await _origin;
      await _repo.deleteComment(widget.postId, c.id, ticket: t);
      if (!mounted || !_live(t)) return;
      setState(() => _items.removeWhere((x) => x.id == c.id));
      ref.invalidate(postDetailProvider(widget.postId));
      _snack(CommunityStrings.commentDeleted.of(context));
    } catch (e) {
      if (mounted) _fail(e);
    }
  }

  Future<void> _report(PostComment c) async {
    final r = await showReportContentDialog(
      context,
      title: CommunityStrings.reportCommentTitle.of(context),
      explain: CommunityStrings.reportExplain.of(context),
      send: (ref, reason, detail) async => ref
          .read(communityRepositoryProvider)
          .report(widget.postId, commentId: c.id, reason: reason, detail: detail, ticket: await _origin),
    );
    if (r == null || !mounted || !_live(await _origin)) return;
    _snack(r.message);
    if (r.gone) setState(() => _items.removeWhere((x) => x.id == c.id));
  }

  @override
  Widget build(BuildContext context) {
    final loggedIn = ref.watch(viewerIdProvider) != null;
    final text = Theme.of(context).textTheme;
    final tooLong = _length > _maxComment;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(CommunityStrings.commentsTitle.of(context), style: text.titleMedium),
        const SizedBox(height: AppSpacing.sm),
        if (loggedIn)
          TextField(
            key: const Key('comment-input'),
            controller: _text,
            enabled: !_sending,
            minLines: 1,
            maxLines: 4,
            textCapitalization: TextCapitalization.sentences,
            onChanged: (_) => setState(() {}),
            decoration: InputDecoration(
              hintText: CommunityStrings.commentHint.of(context),
              errorText: tooLong ? CommunityStrings.commentTooLong(_length, _maxComment).of(context) : null,
              suffixIcon: IconButton(
                key: const Key('comment-send'),
                tooltip: CommunityStrings.send.of(context),
                icon: _sending
                    ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2))
                    : const Icon(Icons.send),
                onPressed: _sending || _length == 0 || tooLong ? null : _send,
              ),
            ),
          )
        else
          OutlinedButton(
            key: const Key('comment-login'),
            onPressed: () => pushLogin(context),
            child: Text(CommunityStrings.loginToInteract.of(context)),
          ),
        const SizedBox(height: AppSpacing.sm),
        if (_items.isEmpty && _loading)
          const Center(child: Padding(padding: EdgeInsets.all(AppSpacing.md), child: CircularProgressIndicator()))
        else if (_items.isEmpty && _error == null)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: AppSpacing.md),
            child: Text(CommunityStrings.commentsEmpty.of(context), style: text.bodySmall),
          ),
        for (final c in _items)
          ListTile(
            key: Key('comment-${c.id}'),
            contentPadding: EdgeInsets.zero,
            title: Text(c.author.name, style: text.labelLarge),
            subtitle: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [Text(c.content), Text(_time.format(c.createdAt.toLocal()), style: text.bodySmall)],
            ),
            trailing: !loggedIn
                ? null
                : c.isMine
                    ? IconButton(
                        key: Key('comment-delete-${c.id}'),
                        tooltip: CommunityStrings.deleteComment.of(context),
                        icon: const Icon(Icons.delete_outline),
                        onPressed: () => _delete(c),
                      )
                    : IconButton(
                        key: Key('comment-report-${c.id}'),
                        tooltip: CommunityStrings.reportCommentTitle.of(context),
                        icon: const Icon(Icons.flag_outlined),
                        onPressed: () => _report(c),
                      ),
          ),
        if (_error != null)
          Text(_error is ApiException ? (_error! as ApiException).messageOf(context) : AppStrings.unknownError.of(context),
              style: TextStyle(color: Theme.of(context).colorScheme.error)),
        if (_page < _lastPage || _error != null)
          Center(
            child: TextButton(
              key: const Key('comments-load-more'),
              onPressed: _loading ? null : _loadMore,
              child: Text(_error != null ? AppStrings.retry.of(context) : CommunityStrings.loadMore.of(context)),
            ),
          ),
      ],
    );
  }
}
