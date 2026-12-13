import 'package:flutter/material.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../orders/presentation/widgets/cancel_order_dialog.dart' show cancelRed;
import '../../reviews/presentation/report_review_dialog.dart' show dialogTitleStyle;
import '../data/shipper_repository.dart';
import '../shipper_strings.dart';

// Khớp FailDeliveryRequest `max:255`: Laravel đếm theo ký tự (code point), không theo grapheme.
const _maxNote = 255;

/// Hộp thoại báo giao thất bại. Trả kết quả khi backend nhận, null khi hủy.
/// 422/429 hiện ngay trong hộp thoại và giữ dữ liệu đang nhập; lỗi khác (409, mạng, 5xx…) ném ra để màn chi tiết
/// GET lại xác minh. Không gửi lại POST.
Future<ShipperActionResult?> showShipperFailDialog(
  BuildContext context, {
  required String code,
  required Future<ShipperActionResult> Function(String reason, String? note) submit,
}) async {
  final outcome = await showDialog<({ShipperActionResult? result, Object? error})>(
    context: context,
    builder: (_) => _FailDialog(code: code, submit: submit),
  );
  if (outcome?.error case final e?) throw e;
  return outcome?.result;
}

class _FailDialog extends StatefulWidget {
  const _FailDialog({required this.code, required this.submit});

  final String code;
  final Future<ShipperActionResult> Function(String reason, String? note) submit;

  @override
  State<_FailDialog> createState() => _FailDialogState();
}

class _FailDialogState extends State<_FailDialog> {
  final _note = TextEditingController();
  String? _reason;
  String? _error;
  bool _sending = false;

  String get _noteText => _note.text.trim();
  int get _noteLength => _noteText.runes.length;
  bool get _noteRequired => _reason == ShipperStrings.failReasonOther;
  bool get _valid => _reason != null && _noteLength <= _maxNote && (!_noteRequired || _noteLength > 0);

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_sending || !_valid) return; // chạm nhanh lần 2 trước khi nút kịp khóa
    setState(() {
      _sending = true;
      _error = null;
    });
    final navigator = Navigator.of(context);
    try {
      final r = await widget.submit(_reason!, _noteText.isEmpty ? null : _noteText);
      navigator.pop((result: r, error: null));
    } on ApiException catch (e) {
      final inline = switch (e.statusCode) {
        422 => e.fieldError('note') ?? e.fieldError('reason') ?? e.messageIn('vi'),
        429 => ShipperStrings.otpThrottled,
        _ => null,
      };
      if (inline == null) {
        navigator.pop((result: null, error: e));
      } else if (mounted) {
        setState(() {
          _sending = false;
          _error = inline;
        });
      }
    } catch (e) {
      navigator.pop((result: null, error: e));
    }
  }

  @override
  Widget build(BuildContext context) {
    final tooLong = _noteLength > _maxNote;
    final theme = Theme.of(context);
    return PopScope(
      canPop: !_sending, // chặn Back và chạm nền khi đang gửi: kết quả phải về màn chi tiết
      child: AlertDialog(
        scrollable: true, // chữ lớn hoặc có bàn phím thì cuộn, không tràn
        titleTextStyle: dialogTitleStyle(theme), // cùng cỡ tiêu đề dialog form của Customer
        title: Text(ShipperStrings.failTitle(widget.code)),
        content: RadioGroup<String>(
          groupValue: _reason,
          onChanged: (v) {
            if (_sending) return;
            setState(() {
              _reason = v;
              _error = null;
            });
          },
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                ShipperStrings.failExplain,
                style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
              ),
              const SizedBox(height: AppSpacing.sm),
              for (final r in ShipperStrings.failReasons.entries)
                RadioListTile<String>(
                  value: r.key,
                  title: Text(r.value),
                  enabled: !_sending,
                  contentPadding: EdgeInsets.zero,
                ),
              // Node riêng: không thì ô nhập nuốt cả dòng giải thích và các radio vào nhãn của nó.
              Semantics(
                container: true,
                child: TextField(
                  controller: _note,
                  enabled: !_sending,
                  minLines: 1,
                  maxLines: 4,
                  textCapitalization: TextCapitalization.sentences,
                  decoration: InputDecoration(
                    labelText: _noteRequired ? ShipperStrings.failNoteRequired : ShipperStrings.failNoteOptional,
                    errorText: tooLong ? ShipperStrings.failNoteTooLong(_noteLength) : _error,
                    errorMaxLines: 3,
                  ),
                  onChanged: (_) => setState(() => _error = null),
                ),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: _sending ? null : () => Navigator.of(context).pop(),
            child: const Text(ShipperStrings.failCancel),
          ),
          FilledButton(
            // Cặp cố định đỏ đậm + chữ trắng (≈ 6,5:1) ở cả hai chế độ, giống nút hủy đơn của khách.
            style: FilledButton.styleFrom(
              backgroundColor: cancelRed,
              foregroundColor: Colors.white,
              minimumSize: const Size(64, 48),
            ),
            onPressed: _valid && !_sending ? _submit : null,
            child: _sending
                ? const SizedBox.square(
                    dimension: 20,
                    child: CircularProgressIndicator(strokeWidth: 2, semanticsLabel: ShipperStrings.processing),
                  )
                : const Text(ShipperStrings.failSubmit),
          ),
        ],
      ),
    );
  }
}
