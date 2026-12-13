import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../data/reviews_repository.dart';
import '../reviews_strings.dart';
import 'report_review_dialog.dart' show dialogTitleStyle;

// Khớp Store/UpdateReviewRequest `max:1000`: Laravel đếm code point (runes), không theo grapheme.
const reviewMaxComment = 1000;

/// Dialog tạo/sửa đánh giá một dòng đơn. [reviewId] null → `POST /reviews` với `order_item_id`;
/// có → `PUT /reviews/{id}`, điền sẵn rating/comment cũ. Trả thông báo khi đã gửi (thành công hoặc lỗi kết thúc);
/// `null` = khách đóng, không gửi gì. 422/429 giữ dialog mở để khách tự sửa/thử lại, không tự gửi lại.
Future<Tr?> showReviewFormDialog(
  BuildContext context, {
  required int orderItemId,
  required String productName,
  int? reviewId,
  int? rating,
  String? comment,
}) {
  // Vé chụp đồng bộ lúc mở (lúc bấm): đánh giá thuộc phiên đó, không lấy vé phiên mới lúc gửi.
  final origin = ProviderScope.containerOf(context, listen: false).read(sessionCoordinatorProvider).captureTicket();
  return showDialog<Tr>(
    context: context,
    builder: (_) => _ReviewFormDialog(
      orderItemId: orderItemId,
      productName: productName,
      reviewId: reviewId,
      initialRating: rating,
      initialComment: comment,
      origin: origin,
    ),
  );
}

class _ReviewFormDialog extends ConsumerStatefulWidget {
  const _ReviewFormDialog({
    required this.orderItemId,
    required this.productName,
    required this.reviewId,
    required this.initialRating,
    required this.initialComment,
    required this.origin,
  });

  final SessionTicket origin;
  final int orderItemId;
  final String productName;
  final int? reviewId;
  final int? initialRating;
  final String? initialComment;

  @override
  ConsumerState<_ReviewFormDialog> createState() => _ReviewFormDialogState();
}

class _ReviewFormDialogState extends ConsumerState<_ReviewFormDialog> {
  late final _text = TextEditingController(text: widget.initialComment ?? '');
  late int? _rating = widget.initialRating;
  String? _serverError;
  bool _sending = false;

  bool get _isEdit => widget.reviewId != null;
  String get _comment => _text.text.trim(); // backend TrimStrings + rỗng → null
  int get _length => _comment.runes.length;
  bool get _valid => _rating != null && _rating! >= 1 && _rating! <= 5 && _length <= reviewMaxComment;

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final lang = AppLanguage.of(context); // lấy trước await
    if (_sending || !_valid) return; // chạm nhanh lần 2 trước khi nút kịp khóa
    setState(() {
      _sending = true;
      _serverError = null;
    });
    final repo = ref.read(reviewsRepositoryProvider);
    final comment = _comment.isEmpty ? null : _comment;
    Tr message;
    try {
      if (_isEdit) {
        await repo.update(widget.reviewId!, rating: _rating!, comment: comment, ticket: widget.origin);
        message = ReviewStrings.updated;
      } else {
        await repo.create(orderItemId: widget.orderItemId, rating: _rating!, comment: comment, ticket: widget.origin);
        message = ReviewStrings.created;
      }
    } on ApiException catch (e) {
      // Phiên mở dialog đã đổi: request bị chặn trước khi gửi → đóng, không báo kết quả vào phiên mới.
      if (e.code == ApiException.sessionChanged) {
        if (mounted) Navigator.of(context).pop();
        return;
      }
      if (e.statusCode == 422 || e.statusCode == 429) {
        if (mounted) {
          setState(() {
            _sending = false;
            _serverError = e.fieldError('rating') ?? e.fieldError('comment') ?? e.messageIn(lang);
          });
        }
        return;
      }
      message = switch (e.code) {
        // Request có thể đã tới server: không đoán kết quả, không gửi lại; màn gọi tải lại đơn.
        ApiException.networkError || ApiException.timeout => ReviewStrings.unknown,
        ApiException.parseError => ReviewStrings.unreadable,
        _ => e.text, // 403 REVIEW_NOT_ALLOWED (vd vừa bị ẩn), 409 ALREADY_REVIEWED, 404…
      };
    } catch (_) {
      message = ReviewStrings.unknown;
    }
    if (mounted) Navigator.of(context).pop(message);
  }

  @override
  Widget build(BuildContext context) {
    final tooLong = _length > reviewMaxComment;
    final error = Theme.of(context).colorScheme.error;
    return PopScope(
      canPop: !_sending, // chặn Back và chạm nền khi đang gửi
      child: AlertDialog(
        scrollable: true,
        insetPadding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.lg),
        // Tiêu đề vừa phải; tên SP đủ (không cắt) làm dòng nhấn; dialog 8dp, ô/nút 4dp theo theme.
        titleTextStyle: dialogTitleStyle(Theme.of(context)),
        title: Text(_isEdit ? ReviewStrings.formTitleEdit.of(context) : ReviewStrings.formTitleNew.of(context)),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(widget.productName, style: Theme.of(context).textTheme.titleSmall),
            const SizedBox(height: AppSpacing.md),
            Text(ReviewStrings.pickStars.of(context),
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant)),
            // Wrap: màn quá hẹp thì sao xuống dòng, không tràn.
            Wrap(
              alignment: WrapAlignment.center,
              children: [
                for (var n = 1; n <= 5; n++)
                  IconButton(
                    tooltip: ReviewStrings.star(n).of(context),
                    isSelected: _rating != null && n <= _rating!,
                    onPressed: _sending ? null : () => setState(() => _rating = n),
                    icon: const Icon(Icons.star_border, size: 32),
                    selectedIcon: Icon(Icons.star, size: 32, color: StatusColors.of(context).star),
                  ),
              ],
            ),
            const SizedBox(height: AppSpacing.sm),
            TextField(
              controller: _text,
              enabled: !_sending,
              minLines: 2,
              maxLines: 5,
              textCapitalization: TextCapitalization.sentences,
              decoration: InputDecoration(
                labelText: ReviewStrings.commentLabel.of(context),
                helperText: ReviewStrings.commentCount(_length, reviewMaxComment),
                errorText: tooLong ? ReviewStrings.tooLong(_length, reviewMaxComment).of(context) : null,
                errorMaxLines: 3,
              ),
              onChanged: (_) => setState(() => _serverError = null),
            ),
            if (_serverError != null) ...[
              const SizedBox(height: AppSpacing.sm),
              Text(_serverError!, style: Theme.of(context).textTheme.bodySmall?.copyWith(color: error)),
            ],
          ],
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
                : Text(ReviewStrings.submit.of(context)),
          ),
        ],
      ),
    );
  }
}
