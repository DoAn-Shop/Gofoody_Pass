import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/network/api_exception.dart';
import '../../../../core/session/session_coordinator.dart';
import '../../../../core/theme/app_theme.dart';
import '../../data/orders_repository.dart';
import '../../orders_strings.dart';

/// Đỏ đậm của nút hủy: chữ trắng đạt tương phản ≥ 4.5 (tomato chỉ ~4.1).
/// Cặp cố định nền đỏ + chữ trắng cho nút, dùng như nhau ở cả hai chế độ; chữ lỗi dùng `StatusColors.dangerFg`.
const cancelRed = Color(0xFFB3261E);

// Khớp CancelOrderRequest `max:255`: Laravel đếm theo ký tự (code point), không theo grapheme.
const _maxReason = 255;

/// Kết quả khi hộp thoại tự đóng sau POST; `null` = người dùng chọn "Không", không gửi gì.
typedef CancelOrderResult = ({bool cancelled, String message});

/// Hộp thoại hủy đơn. Tự gọi `POST /orders/{id}/cancel` để lỗi 422 giữ nguyên lý do đang nhập;
/// các kết quả khác đóng hộp thoại, màn gọi tải lại chi tiết.
/// [ticket] = vé phiên của màn mở hộp thoại; phiên đổi → POST bị chặn, hộp thoại đóng với null.
Future<CancelOrderResult?> showCancelOrderDialog(BuildContext context,
        {required int id, required String code, SessionTicket? ticket}) =>
    showDialog<CancelOrderResult>(
        context: context, builder: (_) => _CancelOrderDialog(id: id, code: code, ticket: ticket));

class _CancelOrderDialog extends ConsumerStatefulWidget {
  const _CancelOrderDialog({required this.id, required this.code, this.ticket});

  final int id;
  final String code;
  final SessionTicket? ticket;

  @override
  ConsumerState<_CancelOrderDialog> createState() => _CancelOrderDialogState();
}

class _CancelOrderDialogState extends ConsumerState<_CancelOrderDialog> {
  final _text = TextEditingController(); // giữ chữ khi đổi qua lại giữa "Khác" và lý do có sẵn
  Tr? _choice; // lý do có sẵn gửi bản tiếng Việt lên server (admin đọc tiếng Việt), hiển thị theo ngôn ngữ app
  String? _serverError;
  bool _sending = false;

  bool get _isOther => identical(_choice, OrderStrings.cancelOther);
  String get _reason => _isOther ? _text.text.trim() : (_choice?.vi ?? '');
  int get _length => _reason.runes.length;
  bool get _valid => _length >= 1 && _length <= _maxReason;

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_sending || !_valid) return; // chạm nhanh lần 2 trước khi nút kịp khóa
    final lang = AppLanguage.of(context); // lấy trước await
    setState(() {
      _sending = true;
      _serverError = null;
    });
    CancelOrderResult result;
    try {
      await ref.read(ordersRepositoryProvider).cancel(widget.id, _reason, ticket: widget.ticket);
      result = (cancelled: true, message: OrderStrings.cancelSuccess.ofLanguage(lang));
    } on ApiException catch (e) {
      if (e.code == ApiException.sessionChanged) {
        if (mounted) Navigator.of(context).pop(); // của phiên trước: không báo kết quả
        return;
      }
      if (e.statusCode == 422) {
        if (mounted) {
          setState(() {
            _sending = false;
            _serverError = e.fieldError('reason') ?? e.messageIn(lang);
          });
        }
        return;
      }
      result = (
        cancelled: false,
        message: switch (e.code) {
          // Request có thể đã tới server: không đoán kết quả, không gửi lại.
          ApiException.networkError || ApiException.timeout => OrderStrings.cancelUnknown.ofLanguage(lang),
          ApiException.parseError => OrderStrings.cancelUnreadable.ofLanguage(lang),
          _ => e.messageIn(lang),
        },
      );
    } catch (_) {
      result = (cancelled: false, message: OrderStrings.cancelUnknown.ofLanguage(lang));
    }
    if (mounted) Navigator.of(context).pop(result);
  }

  @override
  Widget build(BuildContext context) {
    final tooLong = _length > _maxReason;
    return PopScope(
      canPop: !_sending, // chặn Back và chạm nền khi đang gửi
      child: AlertDialog(
        scrollable: true, // chữ lớn hoặc có bàn phím thì cuộn, không tràn
        title: Text(OrderStrings.cancelTitle(widget.code).of(context)),
        content: RadioGroup<Tr>(
          groupValue: _choice,
          onChanged: (v) {
            if (_sending) return;
            setState(() {
              _choice = v;
              _serverError = null;
            });
          },
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(OrderStrings.cancelExplain.of(context)),
              const SizedBox(height: AppSpacing.sm),
              for (final r in [...OrderStrings.cancelReasons, OrderStrings.cancelOther])
                RadioListTile<Tr>(
                  value: r,
                  title: Text(r.of(context)),
                  enabled: !_sending,
                  contentPadding: EdgeInsets.zero,
                ),
              if (_isOther)
                // Node riêng: không thì ô nhập nuốt cả dòng giải thích và các radio vào nhãn của nó.
                Semantics(
                  container: true,
                  child: TextField(
                    controller: _text,
                    enabled: !_sending,
                    minLines: 1,
                    maxLines: 4,
                    textCapitalization: TextCapitalization.sentences,
                    decoration: InputDecoration(
                      labelText: OrderStrings.cancelOtherHint.of(context), // label (không phải hint) vẫn còn khi đã gõ → TalkBack đọc được
                      errorText: tooLong ? OrderStrings.cancelReasonTooLong(_length).of(context) : _serverError,
                      errorMaxLines: 3,
                    ),
                    onChanged: (_) => setState(() => _serverError = null),
                  ),
                )
              else if (_serverError != null)
                Text(
                  _serverError!,
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.error),
                ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: _sending ? null : () => Navigator.of(context).pop(),
            child: Text(OrderStrings.cancelKeep.of(context)),
          ),
          FilledButton(
            style: FilledButton.styleFrom(
              backgroundColor: cancelRed,
              foregroundColor: Colors.white,
              minimumSize: const Size(64, 48),
            ),
            onPressed: _valid && !_sending ? _submit : null,
            child: _sending
                ? SizedBox.square(
                    dimension: 20,
                    child: CircularProgressIndicator(strokeWidth: 2, semanticsLabel: OrderStrings.cancelSending.of(context)),
                  )
                : Text(OrderStrings.cancelConfirm.of(context)),
          ),
        ],
      ),
    );
  }
}
