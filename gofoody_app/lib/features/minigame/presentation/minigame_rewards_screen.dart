import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../data/minigame_models.dart';
import '../data/minigame_repository.dart';
import '../minigame_strings.dart';
import 'reward_coupon_card.dart';

/// Voucher đã trúng từ Minigame, phân trang "Xem thêm".
class MinigameRewardsScreen extends ConsumerStatefulWidget {
  const MinigameRewardsScreen({super.key});

  @override
  ConsumerState<MinigameRewardsScreen> createState() => _MinigameRewardsScreenState();
}

class _MinigameRewardsScreenState extends ConsumerState<MinigameRewardsScreen> {
  final _items = <RewardItem>[];
  int _page = 0;
  int _lastPage = 1;
  bool _loading = false;
  Object? _error;
  int _generation = 0; // bỏ kết quả của lần tải trước khi đã tải lại

  /// Voucher đã trúng là của người dùng → mỗi lượt tải gửi bằng vé phiên của danh sách; đổi phiên
  /// (kể cả cùng tài khoản) → xóa danh sách cũ, tải lại bằng vé mới.
  late Future<SessionTicket> _origin;

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
    _loadMore();
  }

  Future<void> _reload() async {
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
      final p = await ref.read(minigameRepositoryProvider).rewards(page: _page + 1, ticket: await origin);
      if (!mounted || gen != _generation) return;
      setState(() {
        _items.addAll(p.items);
        _page = p.page;
        _lastPage = p.lastPage;
      });
    } on ApiException catch (e) {
      if (mounted && gen == _generation) setState(() => _error = e);
    } finally {
      if (mounted && gen == _generation) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    ref.listen(sessionContextProvider.select((s) => s.generation), (prev, _) {
      if (prev != 0) _reload();
    });
    return Scaffold(
      appBar: AppBar(title: Text(MinigameStrings.myRewards.of(context))),
      body: _body(),
    );
  }

  Widget _body() {
    if (_items.isEmpty) {
      if (_error != null) return ErrorView(error: _error!, onRetry: _loadMore);
      if (_loading) return const LoadingView();
      return EmptyView(
        key: Key('rewards-empty'),
        icon: Icons.confirmation_number_outlined,
        title: MinigameStrings.rewardsEmpty.of(context),
        message: MinigameStrings.rewardsEmptyMessage.of(context),
      );
    }
    return RefreshIndicator(
      onRefresh: _reload,
      child: ListView(
        padding: const EdgeInsets.all(AppSpacing.screen),
        children: [
          Text(MinigameStrings.useHint.of(context), style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: AppSpacing.sm),
          for (final r in _items) RewardCouponCard(coupon: r.coupon, subtitle: MinigameStrings.gameName(r.game, r.gameName).of(context)),
          if (_error != null)
            Text((_error! as ApiException).messageOf(context), style: TextStyle(color: Theme.of(context).colorScheme.error)),
          if (_page < _lastPage)
            Center(
              child: TextButton(
                key: const Key('rewards-load-more'),
                onPressed: _loading ? null : _loadMore,
                child: _loading
                    ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2))
                    : Text(MinigameStrings.loadMore.of(context)),
              ),
            ),
        ],
      ),
    );
  }
}
