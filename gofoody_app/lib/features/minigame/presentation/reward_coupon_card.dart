import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/theme/app_theme.dart';
import '../data/minigame_models.dart';
import '../minigame_strings.dart';

/// Thẻ voucher đã trúng (dùng ở kết quả vòng quay, quiz và danh sách voucher).
class RewardCouponCard extends StatelessWidget {
  const RewardCouponCard({super.key, required this.coupon, this.subtitle});

  final RewardCoupon coupon;
  final String? subtitle;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    return Card(
      key: Key('reward-coupon-${coupon.code}'),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(child: Text(coupon.name, style: text.titleSmall)),
                Chip(
                  label: Text(MinigameStrings.couponStatus(coupon.status).of(context)),
                  visualDensity: VisualDensity.compact,
                  // Nhãn trạng thái (không bấm được) → hình badge 2dp, không viền, như OrderStatusChip.
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.badge)),
                  side: BorderSide.none,
                  backgroundColor: coupon.usable ? scheme.primaryContainer : scheme.surfaceContainerHighest,
                  labelStyle: text.labelSmall?.copyWith(
                    color: coupon.usable ? scheme.onPrimaryContainer : scheme.onSurfaceVariant,
                  ),
                ),
              ],
            ),
            if (subtitle != null) Text(subtitle!, style: text.bodySmall),
            const SizedBox(height: AppSpacing.xs),
            Text(MinigameStrings.couponValue(coupon).of(context), style: text.bodyMedium),
            Text(MinigameStrings.minOrder(coupon.minOrderAmount).of(context), style: text.bodySmall),
            Text(MinigameStrings.endsAt(coupon.endsAt).of(context), style: text.bodySmall),
            const SizedBox(height: AppSpacing.sm),
            CopyCodeButton(code: coupon.code, enabled: coupon.usable),
          ],
        ),
      ),
    );
  }
}

/// Mã voucher + nút sao chép (Clipboard của Flutter, không thêm package).
class CopyCodeButton extends StatelessWidget {
  const CopyCodeButton({super.key, required this.code, this.enabled = true});

  final String code;
  final bool enabled;

  Future<void> _copy(BuildContext context) async {
    await Clipboard.setData(ClipboardData(text: code));
    if (!context.mounted) return;
    ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(MinigameStrings.copied(code).of(context))));
  }

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: SelectableText(
            code,
            key: Key('coupon-code-$code'),
            style: Theme.of(context).textTheme.titleMedium?.copyWith(fontFamily: 'monospace', letterSpacing: 1.5),
          ),
        ),
        OutlinedButton.icon(
          key: Key('copy-$code'),
          onPressed: enabled ? () => _copy(context) : null,
          icon: const Icon(Icons.copy, size: 18),
          label: Text(MinigameStrings.copy.of(context)),
        ),
      ],
    );
  }
}

/// Khung kết quả lượt chơi (vòng quay, quiz): icon + dòng chính + dòng phụ, nền nhạt theo thắng/thua.
/// Chỉ hiển thị kết quả backend trả về, không tự quyết thắng/thua.
class MinigameResultBanner extends StatelessWidget {
  const MinigameResultBanner({super.key, required this.won, required this.title, this.subtitle, this.titleKey});

  final bool won;
  final String title;
  final String? subtitle;
  final Key? titleKey;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final fg = won ? scheme.onPrimaryContainer : scheme.onSurface;
    return Container(
      padding: const EdgeInsets.all(AppSpacing.screen),
      decoration: BoxDecoration(
        color: won ? scheme.primaryContainer : scheme.surfaceContainerHigh,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Row(
        spacing: AppSpacing.md,
        children: [
          Icon(won ? Icons.celebration_outlined : Icons.sentiment_neutral_outlined, size: 32, color: won ? scheme.primary : scheme.onSurfaceVariant),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 2,
              children: [
                Text(title, key: titleKey, style: text.titleMedium?.copyWith(fontWeight: FontWeight.w700, color: fg)),
                if (subtitle != null) Text(subtitle!, style: text.bodyMedium?.copyWith(color: fg)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
