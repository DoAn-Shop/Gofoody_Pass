import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:intl/intl.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../data/shipper_repository.dart';
import '../shipper_strings.dart';

final _lockTime = DateFormat('HH:mm dd/MM');

/// Mở sheet nhập OTP giao hàng. Trả kết quả khi đúng mã, null khi hủy.
/// Sai mã / hết hạn / bị khóa / 429 hiện ngay trong sheet; lỗi khác (409, mạng, 5xx…) ném ra để màn chi tiết
/// GET lại xác minh. Không gửi lại POST, không giữ mã sau khi đóng.
Future<ShipperActionResult?> showShipperOtpSheet(
  BuildContext context, {
  required Future<ShipperActionResult> Function(String otp) verify,
}) async {
  final outcome = await showModalBottomSheet<({ShipperActionResult? result, Object? error})>(
    context: context,
    isScrollControlled: true,
    enableDrag: false,
    builder: (_) => _OtpSheet(verify: verify),
  );
  if (outcome?.error case final e?) throw e;
  return outcome?.result;
}

class _OtpSheet extends StatefulWidget {
  const _OtpSheet({required this.verify});

  final Future<ShipperActionResult> Function(String otp) verify;

  @override
  State<_OtpSheet> createState() => _OtpSheetState();
}

class _OtpSheetState extends State<_OtpSheet> {
  final _code = TextEditingController();
  bool _sending = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _code.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  bool get _complete => _code.text.length == 6;

  Future<void> _submit() async {
    if (_sending || !_complete) return;
    setState(() {
      _sending = true;
      _error = null;
    });
    final navigator = Navigator.of(context);
    try {
      final r = await widget.verify(_code.text);
      navigator.pop((result: r, error: null));
      return;
    } on ApiException catch (e) {
      final inline = _inlineMessage(e);
      if (inline == null) {
        navigator.pop((result: null, error: e));
        return;
      }
      if (e.code == 'OTP_INVALID') _code.clear(); // nhập lại từ đầu
      if (mounted) setState(() => _error = inline);
    } catch (e) {
      navigator.pop((result: null, error: e));
      return;
    }
    if (mounted) setState(() => _sending = false);
  }

  /// Lỗi chỉ liên quan đến mã → ở lại sheet để nhập lại; null → đóng sheet, màn chi tiết xử lý.
  static String? _inlineMessage(ApiException e) => switch ((e.statusCode, e.code)) {
        (422, 'OTP_INVALID') => ShipperStrings.otpInvalid(e.errors?['remaining_attempts'] as int?),
        (422, 'VALIDATION_ERROR') => e.fieldError('otp') ?? e.messageIn('vi'), // Shipper giữ tiếng Việt
        (410, _) => ShipperStrings.otpExpired,
        (423, _) => ShipperStrings.otpLocked(_lockedUntil(e.errors?['locked_until'])),
        (429, _) => ShipperStrings.otpThrottled,
        _ => null,
      };

  static String? _lockedUntil(Object? iso) {
    final t = iso is String ? DateTime.tryParse(iso) : null;
    return t == null ? null : _lockTime.format(t.toLocal());
  }

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return PopScope(
      canPop: !_sending, // đang gửi thì không đóng: kết quả phải về màn chi tiết
      child: Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        child: SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(AppSpacing.screen),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: AppSpacing.md,
              children: [
                Text(ShipperStrings.otpTitle, style: text.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                Text(ShipperStrings.otpHint, style: text.bodyMedium),
                TextField(
                  controller: _code,
                  autofocus: true,
                  enabled: !_sending,
                  keyboardType: TextInputType.number,
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(6)],
                  textAlign: TextAlign.center,
                  style: text.headlineSmall?.copyWith(letterSpacing: 8, fontWeight: FontWeight.w700),
                  // Không bật gợi ý/tự sửa để bàn phím không ghi nhớ mã.
                  autocorrect: false,
                  enableSuggestions: false,
                  decoration: InputDecoration(labelText: ShipperStrings.otpFieldLabel, errorText: _error, errorMaxLines: 3),
                  onSubmitted: (_) => _submit(),
                ),
                Row(
                  spacing: AppSpacing.sm,
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                        onPressed: _sending ? null : () => Navigator.pop(context),
                        child: const Text(ShipperStrings.otpCancel),
                      ),
                    ),
                    Expanded(
                      child: FilledButton(
                        style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                        onPressed: _sending || !_complete ? null : _submit,
                        child: _sending
                            ? const SizedBox.square(
                                dimension: 18,
                                child: CircularProgressIndicator(strokeWidth: 2, semanticsLabel: ShipperStrings.processing),
                              )
                            : const Text(ShipperStrings.otpSubmit),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
