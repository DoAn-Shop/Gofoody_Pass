import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../data/minigame_models.dart';
import '../data/minigame_repository.dart';
import '../minigame_strings.dart';
import 'reward_coupon_card.dart';

/// Góc bánh xe (radian, 0–2π) để TÂM ô [index] nằm đúng dưới kim ở đỉnh.
/// Ô i được vẽ từ góc −π/2 + angle + i·sweep (xem [_WheelPainter]).
@visibleForTesting
double spinRestAngle(int index, int count) => (-(index + 0.5) * 2 * math.pi / count) % (2 * math.pi);

/// Ô đang nằm dưới kim khi bánh xe xoay [angle] (dùng để kiểm [spinRestAngle]).
@visibleForTesting
int slotUnderPointer(double angle, int count) {
  final sweep = 2 * math.pi / count;
  return ((-angle) % (2 * math.pi) / sweep).floor() % count;
}

/// Vòng quay: server quay + lưu kết quả TRƯỚC, app chỉ chạy hiệu ứng dừng ở ô server trả về.
class LuckySpinScreen extends ConsumerStatefulWidget {
  const LuckySpinScreen({super.key});

  @override
  ConsumerState<LuckySpinScreen> createState() => _LuckySpinScreenState();
}

class _LuckySpinScreenState extends ConsumerState<LuckySpinScreen> with SingleTickerProviderStateMixin {
  static const _turns = 5;
  static const _duration = Duration(milliseconds: 3200);

  late final AnimationController _controller = AnimationController(vsync: this);
  Animation<double> _angle = const AlwaysStoppedAnimation(0);
  List<SpinSlot>? _frozenSlots; // giữ nguyên bánh xe trong lúc quay dù hub tải lại
  bool _busy = false;
  SpinResult? _result;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _spin(List<SpinSlot> slots) async {
    // Bánh xe/lượt đang hiện là của phiên lúc bấm → quay bằng vé đó; kết quả về khi phiên đã đổi thì
    // không hiện/không báo lỗi ở phiên mới (hub phiên mới tự tải theo thế hệ).
    final session = ref.read(sessionCoordinatorProvider);
    final t = session.captureTicket();
    bool live() => mounted && session.isCurrent(t);
    setState(() {
      _busy = true;
      _frozenSlots = slots;
    });
    try {
      final r = await ref.read(minigameRepositoryProvider).spin(ticket: t);
      if (!live()) return;
      await _animateTo(slots, r.slotKey);
      if (!live()) return;
      setState(() => _result = r);
    } on ApiException catch (e) {
      if (!mounted) return;
      _frozenSlots = null;
      if (e.code == ApiException.sessionChanged || !live()) return;
      ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(e.messageOf(context))));
    } finally {
      if (mounted) {
        setState(() => _busy = false);
        if (live()) ref.invalidate(minigameHubProvider); // lượt/ngân sách đã đổi (hoặc hết thưởng) → tải lại
      }
    }
  }

  Future<void> _animateTo(List<SpinSlot> slots, String key) async {
    var index = slots.indexWhere((s) => s.key == key);
    if (index < 0) index = slots.indexWhere((s) => !s.isReward); // bánh xe vừa đổi: dừng ở ô may mắn
    if (index < 0) index = 0;
    final from = _angle.value % (2 * math.pi);
    final end = _turns * 2 * math.pi + spinRestAngle(index, slots.length);
    _angle = Tween(begin: from, end: end).animate(CurvedAnimation(parent: _controller, curve: Curves.easeOutCubic));
    final reduce = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    _controller.duration = reduce ? Duration.zero : _duration;
    await _controller.forward(from: 0);
  }

  @override
  Widget build(BuildContext context) {
    // Phần thưởng vừa trúng là của phiên trước → đổi phiên thì không giữ (0 = phiên chưa khởi động xong).
    ref.listen(sessionContextProvider.select((s) => s.generation), (prev, _) {
      if (prev != 0 && (_result != null || _frozenSlots != null)) {
        setState(() {
          _result = null;
          _frozenSlots = null;
        });
      }
    });
    return Scaffold(
      appBar: AppBar(title: Text(MinigameStrings.spinTitle.of(context))),
      body: AsyncValueView(
        value: ref.watch(minigameHubProvider),
        onRetry: () => ref.invalidate(minigameHubProvider),
        data: (hub) {
          final game = hub.game(MinigameGameInfo.luckySpin);
          if (!hub.enabled || !hub.eligible || game == null) {
            return EmptyView(
              title: hub.eligible ? MinigameStrings.disabledTitle.of(context) : MinigameStrings.ineligibleTitle.of(context),
              message: hub.eligible ? MinigameStrings.disabledMessage.of(context) : MinigameStrings.ineligibleMessage.of(context),
            );
          }
          final slots = _frozenSlots ?? game.slots;
          // Đã quay từ trước (không phải vừa quay trên màn này): bánh xe hiện tại có thể khác lúc quay → chỉ hiện kết quả đã lưu.
          final showWheel = slots.isNotEmpty && !(game.playedToday && _frozenSlots == null);
          return ListView(
            padding: const EdgeInsets.all(AppSpacing.screen),
            children: [
              if (showWheel)
                Center(
                  child: Semantics(
                    label: MinigameStrings.spinTitle.of(context),
                    child: SizedBox.square(
                      dimension: 280,
                      child: Stack(
                        alignment: Alignment.topCenter,
                        children: [
                          AnimatedBuilder(
                            animation: _controller,
                            builder: (_, _) => CustomPaint(
                              key: const Key('spin-wheel'),
                              size: const Size.square(280),
                              painter: _WheelPainter(
                                slots: slots,
                                angle: _angle.value,
                                scheme: Theme.of(context).colorScheme,
                                textStyle: Theme.of(context).textTheme.labelSmall!,
                              ),
                            ),
                          ),
                          Icon(Icons.arrow_drop_down, size: 48, color: Theme.of(context).colorScheme.error),
                        ],
                      ),
                    ),
                  ),
                ),
              const SizedBox(height: AppSpacing.md),
              _actionArea(game, slots),
              const SizedBox(height: AppSpacing.lg),
              _Rules(slots: game.slots, dailyWinCap: hub.dailyWinCap),
            ],
          );
        },
      ),
    );
  }

  Widget _actionArea(MinigameGameInfo game, List<SpinSlot> slots) {
    final r = _result;
    if (r != null) return _ResultView(result: r.result, coupon: r.coupon);
    if (_busy) {
      return Center(child: Text(MinigameStrings.spinning.of(context), key: Key('spin-busy')));
    }
    if (game.playedToday && game.today != null) {
      return Column(
        children: [
          Text(MinigameStrings.alreadySpun.of(context)),
          _ResultView(result: game.today!),
        ],
      );
    }
    if (!game.isEnabled) return Center(child: Text(MinigameStrings.gameOff.of(context)));
    if (game.outOfRewards) {
      return Center(child: Text(MinigameStrings.outOfRewards.of(context), key: Key('spin-out-of-rewards')));
    }
    return Center(
      child: FilledButton.icon(
        key: const Key('spin-button'),
        onPressed: slots.isEmpty ? null : () => _spin(slots),
        icon: const Icon(Icons.casino_outlined),
        label: Text(MinigameStrings.spinButton.of(context)),
      ),
    );
  }
}

/// Thể lệ: điều kiện, lượt/ngày, phần thưởng + tỉ lệ + điều kiện voucher đều lấy từ backend (không hardcode).
class _Rules extends StatelessWidget {
  const _Rules({required this.slots, required this.dailyWinCap});

  final List<SpinSlot> slots;
  final int dailyWinCap;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    Widget rule(String s) => Padding(
          padding: const EdgeInsets.only(bottom: AppSpacing.xs),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [const Text('•  '), Expanded(child: Text(s, style: text.bodyMedium))],
          ),
        );
    return Card(
      key: const Key('spin-rules'),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(MinigameStrings.rulesTitle.of(context), style: text.titleMedium),
            const SizedBox(height: AppSpacing.sm),
            rule(MinigameStrings.ruleEligible.of(context)),
            rule(MinigameStrings.ruleDaily(dailyWinCap).of(context)),
            rule(MinigameStrings.ruleServer.of(context)),
            rule(MinigameStrings.ruleVoucher.of(context)),
            rule(MinigameStrings.ruleRewards.of(context)),
            Text(MinigameStrings.currentOdds.of(context), key: const Key('spin-current-odds'), style: text.labelMedium),
            for (final s in slots)
              ListTile(
                key: Key('spin-prob-${s.key}'),
                dense: true,
                contentPadding: EdgeInsets.zero,
                leading: Icon(s.isReward ? Icons.card_giftcard : Icons.sentiment_neutral_outlined),
                title: Text(s.label),
                subtitle: s.isReward && MinigameStrings.slotCondition(s).of(context).isNotEmpty
                    ? Text(MinigameStrings.slotCondition(s).of(context), key: Key('spin-cond-${s.key}'))
                    : null,
                trailing: Text(MinigameStrings.percent(s.probability)),
              ),
            Text(MinigameStrings.probabilityNote.of(context), style: text.bodySmall),
          ],
        ),
      ),
    );
  }
}

class _ResultView extends StatelessWidget {
  const _ResultView({required this.result, this.coupon});

  final MinigameAttemptSummary result;
  final RewardCoupon? coupon;

  @override
  Widget build(BuildContext context) {
    return Column(
      key: const Key('spin-result'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        MinigameResultBanner(
          won: result.won,
          title: result.won ? MinigameStrings.youWon(result.prizeName ?? '').of(context) : MinigameStrings.noWin.of(context),
        ),
        if (coupon != null) ...[
          const SizedBox(height: AppSpacing.sm),
          RewardCouponCard(coupon: coupon!),
        ] else if (result.couponCode != null) ...[
          const SizedBox(height: AppSpacing.sm),
          CopyCodeButton(code: result.couponCode!),
        ],
      ],
    );
  }
}

/// Bánh xe chia đều theo số ô (xác suất thật hiển thị ở bảng bên dưới, không theo độ rộng ô).
class _WheelPainter extends CustomPainter {
  _WheelPainter({required this.slots, required this.angle, required this.scheme, required this.textStyle});

  final List<SpinSlot> slots;
  final double angle;
  final ColorScheme scheme;
  final TextStyle textStyle;

  @override
  void paint(Canvas canvas, Size size) {
    final center = size.center(Offset.zero);
    final radius = size.shortestSide / 2 - 8;
    final rect = Rect.fromCircle(center: center, radius: radius);
    final sweep = 2 * math.pi / slots.length;
    final fills = [scheme.primaryContainer, scheme.secondaryContainer, scheme.tertiaryContainer];
    final inks = [scheme.onPrimaryContainer, scheme.onSecondaryContainer, scheme.onTertiaryContainer];
    for (var i = 0; i < slots.length; i++) {
      final start = -math.pi / 2 + angle + i * sweep;
      final colorIndex = slots[i].isReward ? i % fills.length : 2;
      canvas.drawArc(rect, start, sweep, true, Paint()..color = fills[colorIndex]);
      canvas.drawArc(rect, start, sweep, true, Paint()
        ..color = scheme.outline
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.5);

      final tp = TextPainter(
        text: TextSpan(text: slots[i].label, style: textStyle.copyWith(color: inks[colorIndex])),
        textDirection: TextDirection.ltr,
        maxLines: 2,
        ellipsis: '…',
        textAlign: TextAlign.center,
      )..layout(maxWidth: radius * 0.6);
      final mid = start + sweep / 2;
      canvas.save();
      canvas.translate(center.dx, center.dy);
      canvas.rotate(mid);
      canvas.translate(radius * 0.6, 0);
      // Nửa trên: chân chữ hướng tâm; nửa dưới: lật 180° để chữ không bị ngược.
      canvas.rotate(math.sin(mid) <= 0 ? math.pi / 2 : -math.pi / 2);
      tp.paint(canvas, Offset(-tp.width / 2, -tp.height / 2));
      canvas.restore();
    }
    canvas.drawCircle(center, 18, Paint()..color = scheme.surface);
    canvas.drawCircle(center, 18, Paint()
      ..color = scheme.primary
      ..style = PaintingStyle.stroke
      ..strokeWidth = 3);
  }

  @override
  bool shouldRepaint(_WheelPainter old) =>
      old.angle != angle || old.slots != slots || old.scheme != scheme || old.textStyle != textStyle;
}
