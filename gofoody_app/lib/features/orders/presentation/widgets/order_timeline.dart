import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../../core/theme/app_theme.dart';
import '../../data/order_detail.dart';

final _time = DateFormat('dd/MM/yyyy HH:mm');

/// Dòng thời gian đơn, mới nhất ở trên; mốc đầu là trạng thái hiện tại.
/// Backend trả cũ → mới nên chỉ đảo khi hiển thị, không tự sắp theo giờ (giờ có thể trùng).
class OrderTimeline extends StatelessWidget {
  const OrderTimeline({super.key, required this.entries});

  final List<OrderTimelineEntry> entries;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // reversed là view chỉ đọc, không đổi list gốc của model.
        for (final (i, e) in entries.reversed.indexed)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.sm),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Icon(Icons.circle,
                      size: 10, color: i == 0 ? scheme.primary : scheme.outlineVariant),
                ),
                const SizedBox(width: AppSpacing.sm),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(e.label, style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
                      Text(_time.format(e.at.toLocal()), style: text.bodySmall),
                      if (e.note != null) Text(e.note!, style: text.bodySmall),
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
