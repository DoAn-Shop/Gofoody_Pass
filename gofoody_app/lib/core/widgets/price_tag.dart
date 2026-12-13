import 'package:flutter/material.dart';

import '../l10n/app_strings.dart';
import '../theme/app_theme.dart';
import '../utils/money.dart';

/// Giá bán dạng chữ đậm; có giá gốc gạch ngang khi đang khuyến mãi.
class PriceTag extends StatelessWidget {
  const PriceTag({super.key, required this.amount, this.originalAmount, this.large = false});

  final int amount;
  final int? originalAmount;
  final bool large;

  /// Cỡ chữ giá bán; ProductCard.extentFor đo theo cùng giá trị.
  static double sizeFor({bool large = false}) => large ? 22 : 14;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final onSale = originalAmount != null && originalAmount! > amount;
    return Wrap(
      crossAxisAlignment: WrapCrossAlignment.center,
      spacing: AppSpacing.sm,
      children: [
        // secondary: herb ở Light, xanh nhạt ở Dark → đọc được trên surface cả hai chế độ.
        Text(formatVnd(amount), style: AppTextStyles.price(size: sizeFor(large: large), color: scheme.secondary)),
        if (onSale)
          // Trình đọc màn hình không đọc gạch ngang → nói rõ "Giá gốc".
          Semantics(
            label: '${AppStrings.originalPrice.of(context)} ${formatVnd(originalAmount!)}',
            excludeSemantics: true,
            child: Text(
              formatVnd(originalAmount!),
              style: AppTextStyles.price(size: large ? 14 : 11, color: scheme.onSurfaceVariant).copyWith(
                fontWeight: FontWeight.w400,
                decoration: TextDecoration.lineThrough,
              ),
            ),
          ),
      ],
    );
  }
}
