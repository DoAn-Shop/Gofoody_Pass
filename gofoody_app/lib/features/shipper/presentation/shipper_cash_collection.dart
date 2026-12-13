import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../data/shipper_order.dart';
import '../shipper_strings.dart';

final _time = DateFormat('HH:mm dd/MM/yyyy');

/// Khối trạng thái tiền mặt dùng chung cho thẻ danh sách và màn chi tiết: icon + câu chính + dòng phụ.
/// Chỉ hiển thị đúng `cash_collection` backend trả; câu chữ tự đủ nghĩa, màu chỉ để nhấn.
class ShipperCashCollectionView extends StatelessWidget {
  const ShipperCashCollectionView({
    super.key,
    required this.cash,
    this.large = false,
  });

  final CashCollection cash;

  /// Màn chi tiết: chữ và icon lớn hơn thẻ danh sách.
  final bool large;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final at = cash.collectedAt;
    final (icon, color, title, hint) = switch (cash.state) {
      CashCollectionState.toCollect => (
        Icons.payments_outlined,
        scheme.error,
        ShipperStrings.cashToCollect(formatVnd(cash.amount)),
        null,
      ),
      CashCollectionState.collected => (
        Icons.check_circle_outline,
        scheme.primary,
        ShipperStrings.cashCollected(formatVnd(cash.amount)),
        // Không có giờ thì không hiện giờ, không tự tạo.
        at == null
            ? null
            : ShipperStrings.cashCollectedAt(_time.format(at.toLocal())),
      ),
      CashCollectionState.notCollected => (
        Icons.money_off_outlined,
        scheme.onSurfaceVariant,
        ShipperStrings.cashNotCollected,
        ShipperStrings.cashNotCollectedHint,
      ),
      CashCollectionState.prepaid => (
        Icons.verified_outlined,
        scheme.primary,
        ShipperStrings.cashPrepaid,
        ShipperStrings.cashPrepaidHint,
      ),
      CashCollectionState.unknown => (
        Icons.warning_amber_outlined,
        scheme.error,
        ShipperStrings.cashUnknown,
        ShipperStrings.cashUnknownHint,
      ),
    };
    final base = (large ? text.titleSmall : text.bodyMedium)?.copyWith(
      fontWeight: FontWeight.w700,
    );
    return MergeSemantics(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: AppSpacing.sm,
        children: [
          Icon(icon, size: large ? 22 : 18, color: color),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 2,
              children: [
                Text(
                  title,
                  // Tiền cần thu nổi bật bằng kiểu giá (chữ số đều, đậm); secondary = herb ở bản sáng, sáng hơn ở bản tối.
                  style: cash.state == CashCollectionState.toCollect
                      ? AppTextStyles.price(size: large ? 17 : 15, color: scheme.secondary)
                      : base,
                ),
                if (hint != null) Text(hint, style: text.bodySmall),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
