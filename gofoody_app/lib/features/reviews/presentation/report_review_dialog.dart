import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../data/reviews_repository.dart';
import '../reviews_strings.dart';

// Khớp ReportReviewRequest `detail max:500` (đếm code point như Laravel).
const _maxDetail = 500;

/// Tiêu đề hộp thoại form (báo cáo, viết đánh giá): 18 đậm thay cỡ headline 24 mặc định của M3.
TextStyle? dialogTitleStyle(ThemeData theme) =>
    theme.textTheme.titleMedium?.copyWith(fontSize: 18, fontWeight: FontWeight.w700, color: theme.colorScheme.onSurface);

/// `gone` = backend báo 404 (đánh giá vừa bị ẩn/xóa) → màn gọi tải lại danh sách.
typedef ReportReviewResult = ({bool gone, String message});

/// Hộp thoại báo cáo đánh giá. Tự gọi `POST /reviews/{id}/report`; 422/429 giữ dialog mở,
/// lỗi mạng đóng và báo chưa rõ – không tự gửi lại. `null` = khách đóng, không gửi.
Future<ReportReviewResult?> showReportReviewDialog(BuildContext context, {required int reviewId}) {
  // Vé chụp đồng bộ lúc mở (lúc bấm), như báo cáo bài/bình luận cộng đồng.
  final t = ProviderScope.containerOf(context, listen: false).read(sessionCoordinatorProvider).captureTicket();
  return showDialog<ReportReviewResult>(
    context: context,
    builder: (_) => _ReportReviewDialog(
      title: ReviewStrings.reportTitle.of(context),
      send: (ref, reason, detail) =>
          ref.read(reviewsRepositoryProvider).report(reviewId, reason: reason, detail: detail, ticket: t),
    ),
  );
}

/// Cùng hộp thoại, lý do (enum ReviewReportReason) và cách xử lý lỗi cho nội dung khác (bài/bình luận cộng đồng).
Future<ReportReviewResult?> showReportContentDialog(
  BuildContext context, {
  required String title,
  required String explain,
  required Future<void> Function(WidgetRef ref, String reason, String? detail) send,
}) =>
    showDialog<ReportReviewResult>(context: context, builder: (_) => _ReportReviewDialog(title: title, explain: explain, send: send));

class _ReportReviewDialog extends ConsumerStatefulWidget {
  const _ReportReviewDialog({required this.title, this.explain, required this.send});

  final String title;
  final String? explain; // null → câu hỏi mặc định cho đánh giá
  final Future<void> Function(WidgetRef ref, String reason, String? detail) send;

  @override
  ConsumerState<_ReportReviewDialog> createState() => _ReportReviewDialogState();
}

class _ReportReviewDialogState extends ConsumerState<_ReportReviewDialog> {
  final _text = TextEditingController();
  String? _reason;
  String? _serverError;
  bool _sending = false;

  String get _detail => _text.text.trim();
  int get _length => _detail.runes.length;
  bool get _valid => _reason != null && _length <= _maxDetail;

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final lang = AppLanguage.of(context); // lấy trước await
    if (_sending || !_valid) return;
    setState(() {
      _sending = true;
      _serverError = null;
    });
    ReportReviewResult result;
    try {
      await widget.send(ref, _reason!, _detail.isEmpty ? null : _detail);
      result = (gone: false, message: ReviewStrings.reported.ofLanguage(lang));
    } on ApiException catch (e) {
      // Phiên mở dialog đã đổi → request bị chặn trước khi gửi; đóng, không báo vào phiên mới.
      if (e.code == ApiException.sessionChanged) {
        if (mounted) Navigator.of(context).pop();
        return;
      }
      if (e.statusCode == 422 || e.statusCode == 429) {
        if (mounted) {
          setState(() {
            _sending = false;
            _serverError = e.fieldError('reason') ?? e.fieldError('detail') ?? e.messageIn(lang);
          });
        }
        return;
      }
      result = (
        gone: e.statusCode == 404,
        message: switch (e.code) {
          ApiException.networkError || ApiException.timeout => ReviewStrings.reportUnknown.ofLanguage(lang),
          _ => e.messageIn(lang), // 403 (của chính mình), 404 (đã ẩn), 409 ALREADY_REPORTED
        },
      );
    } catch (_) {
      result = (gone: false, message: ReviewStrings.reportUnknown.ofLanguage(lang));
    }
    if (mounted) Navigator.of(context).pop(result);
  }

  @override
  Widget build(BuildContext context) {
    final tooLong = _length > _maxDetail;
    final theme = Theme.of(context);
    return PopScope(
      canPop: !_sending,
      child: AlertDialog(
        scrollable: true,
        // Tiêu đề vừa phải, không icon trang trí; dialog 8dp + ô nhập/nút 4dp theo theme.
        titleTextStyle: dialogTitleStyle(theme),
        title: Text(widget.title),
        content: RadioGroup<String>(
          groupValue: _reason,
          onChanged: (v) {
            if (_sending) return;
            setState(() {
              _reason = v;
              _serverError = null;
            });
          },
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(widget.explain ?? ReviewStrings.reportExplain.of(context),
                  style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
              const SizedBox(height: AppSpacing.xs),
              for (final e in ReviewStrings.reasons.entries)
                RadioListTile<String>(
                  value: e.key,
                  title: Text(e.value.of(context), style: theme.textTheme.bodyLarge),
                  enabled: !_sending,
                  contentPadding: EdgeInsets.zero,
                ),
              const SizedBox(height: AppSpacing.sm),
              // Node riêng: ô nhập không nuốt các radio vào nhãn của nó.
              Semantics(
                container: true,
                child: TextField(
                  controller: _text,
                  enabled: !_sending,
                  minLines: 1,
                  maxLines: 4,
                  textCapitalization: TextCapitalization.sentences,
                  decoration: InputDecoration(
                    labelText: ReviewStrings.detailLabel.of(context),
                    errorText: tooLong ? ReviewStrings.tooLong(_length, _maxDetail).of(context) : null,
                    errorMaxLines: 3,
                  ),
                  onChanged: (_) => setState(() => _serverError = null),
                ),
              ),
              if (_serverError != null) ...[
                const SizedBox(height: AppSpacing.sm),
                Text(
                  _serverError!,
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.error),
                ),
              ],
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: _sending ? null : () => Navigator.of(context).pop(),
            child: Text(ReviewStrings.cancel.of(context)),
          ),
          FilledButton(
            style: FilledButton.styleFrom(minimumSize: const Size(64, 48)),
            onPressed: _valid && !_sending ? _submit : null,
            child: _sending
                ? SizedBox.square(
                    dimension: 20,
                    child: CircularProgressIndicator(strokeWidth: 2, semanticsLabel: ReviewStrings.sending.of(context)),
                  )
                : Text(ReviewStrings.reportSubmit.of(context)),
          ),
        ],
      ),
    );
  }
}
