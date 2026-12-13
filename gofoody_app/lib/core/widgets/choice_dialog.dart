import 'package:flutter/material.dart';

import '../l10n/app_strings.dart';
import '../theme/app_theme.dart';

/// Một lựa chọn trong [showChoiceDialog]; [icon] null → dòng chỉ có chữ (vd. tên ngôn ngữ).
typedef ChoiceOption<T> = ({T value, String label, IconData? icon});

/// Hộp chọn một giá trị dùng chung cho Ngôn ngữ / Giao diện:
/// chỉ có danh sách lựa chọn + nút Đóng – không icon trang trí, không tiêu đề hiển thị;
/// [title] vẫn là nhãn của hộp thoại cho trình đọc màn hình. Các dòng phẳng, ngăn bằng đường kẻ mảnh;
/// dòng đang chọn = nút radio + chữ đậm màu chính (không chỉ dựa vào màu). Chọn là đóng ngay (giữ hành vi cũ).
/// Giữ RadioGroup + RadioListTile để bàn phím/trình đọc màn hình như cũ.
Future<T?> showChoiceDialog<T>({
  required BuildContext context,
  required String title,
  required T current,
  required List<ChoiceOption<T>> options,
}) =>
    showDialog<T>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        scrollable: true, // chữ ×2 / màn ngang: cuộn thay vì tràn
        semanticLabel: title,
        contentPadding: const EdgeInsets.only(top: AppSpacing.sm),
        content: RadioGroup<T>(
          groupValue: current,
          onChanged: (v) => Navigator.of(dialogContext).pop(v),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (final (i, o) in options.indexed) ...[
                if (i > 0) const Divider(height: 1),
                RadioListTile<T>(
                  value: o.value,
                  selected: o.value == current,
                  contentPadding: const EdgeInsetsDirectional.only(start: AppSpacing.sm, end: AppSpacing.lg),
                  secondary: o.icon == null ? null : Icon(o.icon, size: 20),
                  title: Text(
                    o.label,
                    style: o.value == current ? const TextStyle(fontWeight: FontWeight.w700) : null,
                  ),
                ),
              ],
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(dialogContext).pop(), child: Text(AppStrings.close.of(dialogContext))),
        ],
      ),
    );
