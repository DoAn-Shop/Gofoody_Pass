import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../data/minigame_models.dart';
import '../data/minigame_repository.dart';
import '../minigame_strings.dart';

/// Trung tâm Minigame: danh sách trò + trạng thái lượt hôm nay; lối vào "Voucher đã trúng".
class MinigameHubScreen extends ConsumerWidget {
  const MinigameHubScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return Scaffold(
      appBar: AppBar(
        title: Text(MinigameStrings.title.of(context)),
        actions: [
          IconButton(
            key: const Key('minigame-rewards-button'),
            tooltip: MinigameStrings.myRewards.of(context),
            icon: const Icon(Icons.confirmation_number_outlined),
            onPressed: () => context.push(MinigameRoutes.rewards),
          ),
        ],
      ),
      body: AsyncValueView(
        value: ref.watch(minigameHubProvider),
        onRetry: () => ref.invalidate(minigameHubProvider),
        data: (hub) {
          if (!hub.enabled) {
            return EmptyView(
              key: Key('minigame-disabled'),
              icon: Icons.videogame_asset_off_outlined,
              title: MinigameStrings.disabledTitle.of(context),
              message: MinigameStrings.disabledMessage.of(context),
            );
          }
          if (!hub.eligible) {
            return EmptyView(
              key: Key('minigame-ineligible'),
              icon: Icons.lock_outline,
              title: MinigameStrings.ineligibleTitle.of(context),
              message: MinigameStrings.ineligibleMessage.of(context),
            );
          }
          if (hub.games.isEmpty) return EmptyView(title: MinigameStrings.noGames.of(context));
          return RefreshIndicator(
            onRefresh: () => ref.refresh(minigameHubProvider.future),
            child: ListView(
              padding: const EdgeInsets.all(AppSpacing.screen),
              children: [
                Text(MinigameStrings.dailyCap(hub.dailyWinCap).of(context), style: Theme.of(context).textTheme.bodySmall),
                const SizedBox(height: AppSpacing.md),
                for (final g in hub.games) _GameCard(game: g),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _GameCard extends StatelessWidget {
  const _GameCard({required this.game});

  final MinigameGameInfo game;

  bool get _isSpin => game.slug == MinigameGameInfo.luckySpin;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    // Hướng dẫn ngắn luôn hiện; trạng thái chỉ hiện khi khác bình thường (tắt / đã chơi / hết thưởng).
    final guide = _isSpin
        ? MinigameStrings.spinGuide.of(context)
        : MinigameStrings.quizRule(game.questionCount, game.winThreshold, game.timeLimitMinutes).of(context);
    final String? status;
    if (!game.isEnabled && game.activeAttemptId == null) {
      status = MinigameStrings.gameOff.of(context);
    } else if (game.today != null && game.playedToday) {
      status = MinigameStrings.todayStatus(game.today!).of(context);
    } else if (game.activeAttemptId == null && game.outOfRewards) {
      status = MinigameStrings.outOfRewards.of(context);
    } else {
      status = null;
    }
    // Đã chơi xong hôm nay vẫn mở được màn để xem kết quả; trò tắt hoặc hết thưởng (chưa chơi) thì khóa nút,
    // trừ lượt quiz đang làm dở (backend cho làm tiếp trong hạn khi trò bị tắt thường).
    final canOpen = (game.isEnabled && game.playedToday) || game.canPlay;
    final label = game.playedToday
        ? MinigameStrings.viewResult.of(context)
        : game.activeAttemptId != null
            ? MinigameStrings.resume.of(context)
            : MinigameStrings.play.of(context);

    // Icon nền nhạt → tên (đậm) + "1 lượt/ngày" → hướng dẫn → trạng thái (nếu có) → nút rộng hết thẻ.
    return Card(
      key: Key('minigame-game-${game.slug}'),
      margin: const EdgeInsets.only(bottom: AppSpacing.md),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.screen),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              spacing: AppSpacing.md,
              children: [
                Container(
                  width: 48,
                  height: 48,
                  decoration: BoxDecoration(color: scheme.primaryContainer, borderRadius: BorderRadius.circular(AppRadius.field)),
                  child: Icon(_isSpin ? Icons.casino_outlined : Icons.restaurant_menu_outlined, color: scheme.onPrimaryContainer),
                ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 2,
                    children: [
                      Text(MinigameStrings.gameName(game.slug, game.name).of(context),
                          style: text.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                      Row(
                        spacing: AppSpacing.xs,
                        children: [
                          Icon(Icons.schedule, size: 14, color: scheme.onSurfaceVariant),
                          Flexible(child: Text(MinigameStrings.oncePerDay.of(context), style: text.labelSmall?.copyWith(color: scheme.onSurfaceVariant))),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.md),
            Text(guide, style: text.bodyMedium),
            if (status != null) ...[
              const SizedBox(height: AppSpacing.sm),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.sm),
                decoration: BoxDecoration(color: scheme.surfaceContainerHigh, borderRadius: BorderRadius.circular(AppRadius.field)),
                child: Row(
                  spacing: AppSpacing.sm,
                  children: [
                    Icon(Icons.info_outline, size: 18, color: scheme.onSurfaceVariant),
                    Expanded(child: Text(status, key: Key('minigame-status-${game.slug}'), style: text.bodySmall)),
                  ],
                ),
              ),
            ],
            const SizedBox(height: AppSpacing.md),
            FilledButton(
              key: Key('minigame-play-${game.slug}'),
              onPressed: canOpen ? () => context.push(_isSpin ? MinigameRoutes.spin : MinigameRoutes.quiz) : null,
              child: Text(label),
            ),
          ],
        ),
      ),
    );
  }
}
