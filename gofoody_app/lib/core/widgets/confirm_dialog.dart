import 'package:flutter/material.dart';

/// Hộp xác nhận dùng chung Customer + Shipper: không icon, [title] tùy chọn,
/// một hàng hành động: "Hủy" sát mép trái – xác nhận sát mép phải, cả hai là TextButton;
/// [destructive] chỉ tô chữ xác nhận màu error (không nút khối đỏ).
/// Trả về true chỉ khi người dùng bấm xác nhận; bấm đúp chỉ đóng hộp một lần.
Future<bool> showConfirmDialog(
  BuildContext context, {
  String? title,
  required String message,
  required String cancelLabel,
  required String confirmLabel,
  bool destructive = false,
  Key? confirmKey,
}) async {
  var closed = false; // ngoài builder: rebuild không reset; chặn pop lần 2 làm đóng nhầm route bên dưới
  final ok = await showDialog<bool>(
    context: context,
    builder: (ctx) {
      final theme = Theme.of(ctx);
      final scheme = theme.colorScheme;
      void close(bool value) {
        if (closed) return;
        closed = true;
        Navigator.pop(ctx, value);
      }

      return AlertDialog(
        scrollable: true, // chữ lớn / màn ngang: cuộn thay vì tràn
        title: title == null ? null : Text(title),
        // Không tiêu đề: câu hỏi là nội dung chính nên dùng cỡ chữ và màu chữ chính.
        content: Text(message, style: title == null ? theme.textTheme.bodyLarge?.copyWith(color: scheme.onSurface) : null),
        actionsPadding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
        // Row thay vì OverflowBar mặc định: chữ lớn vẫn giữ một hàng (Flexible cho nhãn xuống dòng) thay vì xếp dọc.
        actions: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Flexible(child: TextButton(onPressed: () => close(false), child: Text(cancelLabel))),
              const SizedBox(width: 8),
              Flexible(
                child: TextButton(
                  key: confirmKey,
                  style: destructive ? TextButton.styleFrom(foregroundColor: scheme.error) : null,
                  onPressed: () => close(true),
                  child: Text(confirmLabel, textAlign: TextAlign.end),
                ),
              ),
            ],
          ),
        ],
      );
    },
  );
  return ok == true;
}
