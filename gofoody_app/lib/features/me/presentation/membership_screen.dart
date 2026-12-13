import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../core/widgets/state_views.dart';
import '../data/me_repository.dart';
import '../data/membership.dart';
import '../me_strings.dart';

abstract final class MembershipRoutes {
  static const detail = '/me/membership';
}

/// Thẻ hạng VIP trên tab "Tôi": chỉ hiện với customer; lỗi/đang tải gọn trong một dòng.
class MembershipCard extends ConsumerWidget {
  const MembershipCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(membershipProvider);
    final m = value.value;
    final (subtitle, onTap) = switch (value) {
      AsyncData() => (_progressText(context, m!), () => context.push(MembershipRoutes.detail)),
      AsyncError() => (MeStrings.membershipError.of(context), () => ref.invalidate(membershipProvider)),
      _ => (MeStrings.membershipLoading.of(context), null),
    };
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final accent = m == null ? scheme.primary : _tierAccent(context, m.tier);
    final muted = text.bodySmall?.copyWith(color: scheme.onSurfaceVariant);
    // Tóm tắt hạng: icon hạng nhỏ + tên hạng nổi bật + "Xem chi tiết" → chi tiêu tích lũy →
    // thanh tiến độ mảnh + hạng hiện tại/kế tiếp → câu còn thiếu bao nhiêu. Số liệu nguyên văn từ backend.
    return Card(
      key: const Key('membership-card'),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap == null ? null : () => onTap(),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                spacing: AppSpacing.sm,
                children: [
                  _TierIcon(color: accent),
                  Expanded(
                    child: Text(
                      m == null ? MeStrings.membershipTitle.of(context) : MeStrings.tierName(m.tierLabel).of(context),
                      style: text.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                    ),
                  ),
                  if (m != null)
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(MeStrings.viewDetails.of(context), style: text.labelLarge?.copyWith(color: scheme.primary)),
                        Icon(Icons.chevron_right, size: 18, color: scheme.primary),
                      ],
                    ),
                ],
              ),
              if (m != null) ...[
                const SizedBox(height: AppSpacing.sm),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.baseline,
                  textBaseline: TextBaseline.alphabetic,
                  spacing: AppSpacing.sm,
                  children: [
                    Expanded(child: Text(MeStrings.spendLabel.of(context), style: muted)),
                    Text(formatVnd(m.spend), style: AppTextStyles.price(size: 15, color: scheme.onSurface)),
                  ],
                ),
                const SizedBox(height: AppSpacing.sm),
                _ProgressBar(value: m.progressPercent / 100, color: accent),
                // Hạng cao nhất: không có hạng kế tiếp → không hiện nhãn giả.
                if (!m.isTop) _TierEnds(current: m.tierLabel, next: m.nextTierLabel!),
              ],
              const SizedBox(height: AppSpacing.xs),
              Text(subtitle, style: muted),
            ],
          ),
        ),
      ),
    );
  }
}

String _progressText(BuildContext context, Membership m) =>
    m.isTop ? MeStrings.topTier.of(context) : MeStrings.toNext(formatVnd(m.remaining), m.nextTierLabel!).of(context);

/// Màu nhấn theo hạng (chỉ để trang trí icon/thanh; chữ vẫn dùng màu theme để đủ tương phản).
/// Mã hạng lạ (admin thêm sau) → màu primary của theme (đổi theo sáng/tối).
Color _tierAccent(BuildContext context, String code) => switch (code) {
      'dong' => const Color(0xFFB0673E),
      'bac' => const Color(0xFF7D8A93),
      'vang' => const Color(0xFFC9971C),
      'kim_cuong' => const Color(0xFF3B8FB5),
      _ => Theme.of(context).colorScheme.primary,
    };

/// Icon hạng nhỏ màu hạng, không nền tròn; trang trí – tên hạng bên cạnh mang thông tin.
class _TierIcon extends StatelessWidget {
  const _TierIcon({required this.color, this.size = 22, this.icon = Icons.workspace_premium});

  final Color color;
  final double size;
  final IconData icon;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(child: Icon(icon, color: color, size: size));
}

/// Thanh tiến độ mảnh (4dp, bo 2dp), màu theo hạng; giá trị lấy nguyên `progress_percent` của backend.
/// Tiến độ 0 vẫn thấy rãnh (nền `surfaceContainerHighest`).
class _ProgressBar extends StatelessWidget {
  const _ProgressBar({required this.value, required this.color});

  final double value;
  final Color color;

  @override
  Widget build(BuildContext context) => ClipRRect(
        borderRadius: BorderRadius.circular(AppRadius.badge),
        child: LinearProgressIndicator(
          value: value,
          minHeight: 4,
          color: color,
          backgroundColor: Theme.of(context).colorScheme.surfaceContainerHighest,
        ),
      );
}

/// Nhãn hai đầu thanh: hạng hiện tại (trái) – hạng kế tiếp (phải).
class _TierEnds extends StatelessWidget {
  const _TierEnds({required this.current, required this.next});

  final String current;
  final String next;

  @override
  Widget build(BuildContext context) {
    final style = Theme.of(context).textTheme.labelMedium?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant);
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.xs),
      child: Row(
        spacing: AppSpacing.sm,
        children: [
          Expanded(child: Text(current, style: style, maxLines: 1, overflow: TextOverflow.ellipsis)),
          Flexible(child: Text(next, style: style, maxLines: 1, overflow: TextOverflow.ellipsis, textAlign: TextAlign.end)),
        ],
      ),
    );
  }
}

/// Chi tiết hạng: chi tiêu, tiến độ, bảng ngưỡng (ngưỡng do admin cấu hình nên lấy từ API).
class MembershipScreen extends ConsumerWidget {
  const MembershipScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return Scaffold(
      appBar: AppBar(title: Text(MeStrings.membershipTitle.of(context))),
      body: AsyncValueView(
        value: ref.watch(membershipProvider),
        onRetry: () => ref.invalidate(membershipProvider),
        data: (m) => RefreshIndicator(
          onRefresh: () => ref.refresh(membershipProvider.future),
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.screen),
            children: [
              _HeroCard(m: m),
              const SizedBox(height: AppSpacing.lg),
              Text(MeStrings.tiersTitle.of(context), style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: AppSpacing.sm),
              for (final t in m.tiers) _TierRow(t: t, m: m),
              const SizedBox(height: AppSpacing.md),
              Text(MeStrings.membershipNote.of(context),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant)),
            ],
          ),
        ),
      ),
    );
  }
}

/// Khối đầu màn chi tiết: huy hiệu + tên hạng, chi tiêu tích lũy, tiến độ tới hạng kế.
class _HeroCard extends StatelessWidget {
  const _HeroCard({required this.m});

  final Membership m;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final accent = _tierAccent(context, m.tier);
    return Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.screen),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              spacing: AppSpacing.sm,
              children: [
                _TierIcon(color: accent, size: 26),
                Expanded(
                  child: Text(MeStrings.tierName(m.tierLabel).of(context),
                      key: const Key('membership-tier'), style: text.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.md),
            Text(MeStrings.spend(formatVnd(m.spend)).of(context), style: text.bodyLarge),
            const SizedBox(height: AppSpacing.md),
            Semantics(
              label: _progressText(context, m),
              child: _ProgressBar(value: m.progressPercent / 100, color: accent),
            ),
            if (!m.isTop) ExcludeSemantics(child: _TierEnds(current: m.tierLabel, next: m.nextTierLabel!)),
            const SizedBox(height: AppSpacing.sm),
            ExcludeSemantics(
              child: Text(_progressText(context, m), style: text.bodyMedium?.copyWith(color: scheme.onSurfaceVariant)),
            ),
          ],
        ),
      ),
    );
  }
}

/// Một dòng trong bảng hạng: hiện tại (viền + nền nhạt màu hạng), đã đạt (✓), chưa đạt (khóa, chữ nhạt).
/// "Đã đạt" suy từ thứ tự ngưỡng so với hạng backend trả về – không tự tính lại hạng hay tiến độ.
class _TierRow extends StatelessWidget {
  const _TierRow({required this.t, required this.m});

  final MembershipTier t;
  final Membership m;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final accent = _tierAccent(context, t.code);
    final current = t.code == m.tier;
    final currentMin = m.tiers.where((x) => x.code == m.tier).firstOrNull?.minSpend;
    final reached = current || (currentMin != null && t.minSpend < currentMin);
    final (status, statusColor) = current
        ? (MeStrings.currentTier, accent)
        : reached
            ? (MeStrings.tierReached, scheme.onSurfaceVariant)
            : (MeStrings.tierLocked, scheme.onSurfaceVariant);
    // Bảng hạng phẳng – các dòng ngăn bằng viền dưới mảnh; hạng hiện tại nền nhạt màu hạng (bo 4dp).
    return Container(
      key: Key('membership-tier-${t.code}'),
      padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm, vertical: AppSpacing.md),
      decoration: BoxDecoration(
        color: current ? accent.withValues(alpha: 0.10) : null,
        borderRadius: current ? BorderRadius.circular(AppRadius.control) : null,
        border: current ? null : Border(bottom: BorderSide(color: scheme.outlineVariant)),
      ),
      child: Row(
        spacing: AppSpacing.md,
        children: [
          Opacity(
            opacity: reached ? 1 : 0.5,
            child: _TierIcon(color: accent, icon: reached ? Icons.workspace_premium : Icons.lock_outline),
          ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(t.label,
                    style: text.titleSmall?.copyWith(
                      fontWeight: current ? FontWeight.w700 : null,
                      color: reached ? null : scheme.onSurfaceVariant,
                    )),
                Text(MeStrings.tierFrom(formatVnd(t.minSpend)).of(context),
                    style: text.bodySmall?.copyWith(color: scheme.onSurfaceVariant)),
              ],
            ),
          ),
          Row(
            mainAxisSize: MainAxisSize.min,
            spacing: AppSpacing.xs,
            children: [
              if (reached && !current) Icon(Icons.check, size: 16, color: statusColor),
              Text(status.of(context),
                  style: text.labelMedium?.copyWith(color: current ? scheme.onSurface : statusColor, fontWeight: current ? FontWeight.w700 : null)),
            ],
          ),
        ],
      ),
    );
  }
}
