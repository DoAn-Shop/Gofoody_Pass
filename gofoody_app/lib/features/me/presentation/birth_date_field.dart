import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_theme.dart';

/// Ô ngày sinh dùng chung cho hồ sơ khách và Shipper. Chọn bằng date picker (1900 → hôm nay), nút xóa để
/// bỏ ngày. Giá trị là ngày địa phương 00:00 (không qua UTC) nên gửi `yyyy-MM-dd` không bị lệch ngày.
/// Là FormField để lỗi server (`birth_date`) hiện ngay dưới ô như các ô nhập khác.
class BirthDateField extends FormField<DateTime> {
  BirthDateField({
    super.key,
    super.initialValue,
    super.validator,
    required ValueChanged<DateTime?> onChanged,
    required String label,
    required String emptyText,
    required String clearLabel,
  }) : super(
          builder: (field) {
            final value = field.value;
            Future<void> pick() async {
              final today = DateUtils.dateOnly(DateTime.now());
              final initial = value ?? DateTime(2000);
              final picked = await showDatePicker(
                context: field.context,
                initialDate: initial.isAfter(today) ? today : initial,
                firstDate: DateTime(1900),
                lastDate: today,
                helpText: label,
              );
              if (picked == null || !field.mounted) return; // màn đã đóng khi picker đang mở
              final date = DateUtils.dateOnly(picked);
              field.didChange(date);
              onChanged(date);
            }

            return InkWell(
              onTap: pick,
              borderRadius: BorderRadius.circular(AppRadius.field), // ripple khớp viền ô nhập 4dp
              child: InputDecorator(
                decoration: InputDecoration(
                  labelText: label,
                  errorText: field.errorText,
                  suffixIcon: value == null
                      ? const Icon(Icons.calendar_today_outlined)
                      : IconButton(
                          key: const Key('birth-date-clear'),
                          tooltip: clearLabel,
                          icon: const Icon(Icons.close),
                          onPressed: () {
                            field.didChange(null);
                            onChanged(null);
                          },
                        ),
                ),
                child: Text(value == null ? emptyText : DateFormat('dd/MM/yyyy').format(value)),
              ),
            );
          },
        );
}
