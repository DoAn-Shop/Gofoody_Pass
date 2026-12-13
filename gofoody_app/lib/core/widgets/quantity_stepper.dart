import 'package:flutter/material.dart';

import '../l10n/app_strings.dart';
import '../theme/app_theme.dart';

/// Bộ chọn số lượng "− N +": khóa "+" khi chạm [max], khóa "−" ở 1.
/// [onChanged] nhận số mới (value ± 1); null → khóa cả hai nút.
/// Viền gọn, icon 18; IconButton giữ vùng chạm 48dp (tapTargetSize padded mặc định).
class QuantityStepper extends StatelessWidget {
  const QuantityStepper({super.key, required this.value, required this.max, this.onChanged});

  final int value;
  final int max;
  final ValueChanged<int>? onChanged;

  @override
  Widget build(BuildContext context) {
    final change = onChanged;
    final scheme = Theme.of(context).colorScheme;
    return Container(
      decoration: BoxDecoration(
        color: scheme.surfaceContainerLowest,
        border: Border.all(color: scheme.outlineVariant),
        borderRadius: BorderRadius.circular(AppRadius.control),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          IconButton(
            onPressed: change != null && value > 1 ? () => change(value - 1) : null,
            tooltip: AppStrings.decrease.of(context),
            iconSize: 18,
            icon: const Icon(Icons.remove),
          ),
          ConstrainedBox(
            constraints: const BoxConstraints(minWidth: 28),
            child: Semantics(
              container: true, // node riêng, không bị gộp nhãn với giá/tên bên cạnh
              label: AppStrings.quantityLabel(value).of(context),
              excludeSemantics: true,
              child: Text('$value', textAlign: TextAlign.center, style: AppTextStyles.price(size: 15, color: scheme.secondary)),
            ),
          ),
          IconButton(
            onPressed: change != null && value < max ? () => change(value + 1) : null,
            tooltip: AppStrings.increase.of(context),
            iconSize: 18,
            icon: const Icon(Icons.add),
          ),
        ],
      ),
    );
  }
}
