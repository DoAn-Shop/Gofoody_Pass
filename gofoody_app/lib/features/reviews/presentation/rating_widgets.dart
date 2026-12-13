import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../reviews_strings.dart';

/// Số nửa sao (0–10) làm tròn tới 0,5 gần nhất; 4.5 → 9 (4 đầy + 1 nửa), 4.2 → 8, 4.3 → 9, 4.8 → 10.
int ratingHalfSteps(double avg) => (avg.clamp(0, 5) * 2).round();

/// 5 icon sao (đầy / nửa / rỗng) theo điểm trung bình; trình đọc màn hình đọc một nhãn duy nhất.
class RatingStars extends StatelessWidget {
  const RatingStars({super.key, required this.average, this.size = 18});

  final double average;
  final double size;

  @override
  Widget build(BuildContext context) {
    final steps = ratingHalfSteps(average);
    final color = StatusColors.of(context).star;
    return Semantics(
      label: ReviewStrings.starsLabel(average.toStringAsFixed(1)).of(context),
      excludeSemantics: true,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          for (var i = 1; i <= 5; i++)
            Icon(
              steps >= i * 2 ? Icons.star : (steps == i * 2 - 1 ? Icons.star_half : Icons.star_border),
              size: size,
              color: color,
            ),
        ],
      ),
    );
  }
}

/// Phân bố 5→1 sao: nhãn mức, thanh tỷ lệ, số lượng. [counts] đã được kiểm tổng = [total] > 0 ở tầng parse.
class RatingBreakdown extends StatelessWidget {
  const RatingBreakdown({super.key, required this.counts, required this.total});

  final Map<int, int> counts;
  final int total;

  @override
  Widget build(BuildContext context) {
    final digits = Theme.of(context).textTheme.bodyMedium;
    final scheme = Theme.of(context).colorScheme;
    final star = StatusColors.of(context).star;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: AppSpacing.xs,
      children: [
        for (var level = 5; level >= 1; level--)
          Semantics(
            label: ReviewStrings.breakdownRow(level, counts[level] ?? 0).of(context),
            excludeSemantics: true,
            child: Row(
              spacing: AppSpacing.sm,
              children: [
                // Ô tối thiểu: font không có chữ số đều độ rộng, "1" hẹp làm lệch cột thanh.
                ConstrainedBox(
                  constraints: const BoxConstraints(minWidth: 12),
                  child: Text('$level', style: digits, textAlign: TextAlign.center),
                ),
                Icon(Icons.star, size: 14, color: star),
                Expanded(
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(4),
                    child: LinearProgressIndicator(
                      value: total > 0 ? (counts[level] ?? 0) / total : 0,
                      minHeight: 8,
                      color: star,
                      backgroundColor: scheme.surfaceContainerHighest,
                    ),
                  ),
                ),
                ConstrainedBox(
                  constraints: const BoxConstraints(minWidth: 28),
                  child: Text('${counts[level] ?? 0}', style: digits, textAlign: TextAlign.end),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
