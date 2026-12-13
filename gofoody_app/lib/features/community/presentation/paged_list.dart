import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/widgets/state_views.dart';
import '../community_strings.dart';
import '../data/post_models.dart';

/// Danh sách phân trang "Xem thêm" (cùng cách MinigameRewardsScreen): loading/empty/error + kéo để tải lại.
/// Gọi [PagedListState.reload] qua GlobalKey khi dữ liệu đổi (xóa/sửa bài).
/// Danh sách thuộc một phiên – mỗi lượt tải (lại) chụp vé của phiên (truyền cho [load]); thế hệ phiên đổi
/// → xóa danh sách cũ và tải lại (bài của tôi, `is_liked` là của người xem), trang sau của phiên cũ bị bỏ.
class PagedList<T> extends ConsumerStatefulWidget {
  const PagedList({
    super.key,
    required this.load,
    required this.itemBuilder,
    required this.empty,
    this.padding = EdgeInsets.zero,
    this.header,
  });

  final Future<Paged<T>> Function(int page, SessionTicket ticket) load;
  final Widget Function(BuildContext context, T item) itemBuilder;
  final Widget empty;
  final EdgeInsets padding;
  final Widget? header;

  @override
  ConsumerState<PagedList<T>> createState() => PagedListState<T>();
}

class PagedListState<T> extends ConsumerState<PagedList<T>> {
  final _items = <T>[];
  int _page = 0;
  int _lastPage = 1;
  bool _loading = false;
  Object? _error;
  int _generation = 0; // bỏ kết quả của lần tải cũ khi đã reload

  /// Phiên mà danh sách đang hiện thuộc về (chờ phiên khởi động xong rồi chụp).
  late Future<SessionTicket> _origin;

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
    _loadMore();
  }

  Future<void> reload() async {
    _generation++;
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
    setState(() {
      _items.clear();
      _page = 0;
      _lastPage = 1;
      _loading = false;
      _error = null;
    });
    await _loadMore();
  }

  Future<void> _loadMore() async {
    if (_loading) return;
    final gen = _generation;
    final origin = _origin;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final p = await widget.load(_page + 1, await origin);
      if (!mounted || gen != _generation) return;
      setState(() {
        _items.addAll(p.items);
        _page = p.page;
        _lastPage = p.lastPage;
      });
    } catch (e) {
      if (mounted && gen == _generation) setState(() => _error = e);
    } finally {
      if (mounted && gen == _generation) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    // Đổi phiên (kể cả cùng tài khoản đăng nhập lại) → không giữ danh sách/trang dở của phiên trước.
    // Thế hệ 0 = phiên chưa khởi động xong (vé nguồn gốc đã chờ khởi động) → 0→1 không phải đổi phiên.
    ref.listen(sessionContextProvider.select((s) => s.generation), (prev, _) {
      if (prev != 0) reload();
    });
    if (_items.isEmpty) {
      if (_error != null) return ErrorView(error: _error!, onRetry: _loadMore);
      if (_loading) return const LoadingView();
      return RefreshIndicator(
        onRefresh: reload,
        child: ListView(padding: widget.padding, children: [?widget.header, widget.empty]),
      );
    }
    return RefreshIndicator(
      onRefresh: reload,
      child: ListView(
        padding: widget.padding,
        children: [
          ?widget.header,
          for (final item in _items) widget.itemBuilder(context, item),
          if (_error != null)
            Text(
              _error is ApiException ? (_error! as ApiException).messageOf(context) : AppStrings.unknownError.of(context),
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
          if (_page < _lastPage)
            Center(
              child: TextButton(
                key: const Key('paged-load-more'),
                onPressed: _loading ? null : _loadMore,
                child: _loading
                    ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2))
                    : Text(_error != null ? AppStrings.retry.of(context) : CommunityStrings.loadMore.of(context)),
              ),
            ),
        ],
      ),
    );
  }
}
