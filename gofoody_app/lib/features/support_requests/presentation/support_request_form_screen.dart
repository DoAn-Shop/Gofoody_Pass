import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../orders/application/order_detail_controller.dart';
import '../application/support_request_providers.dart';
import '../data/support_requests_repository.dart';
import '../support_requests_strings.dart';

// Khớp StoreSupportRequestRequest `max:1000`: Laravel đếm theo ký tự (code point).
const _maxContent = 1000;

/// Form gửi yêu cầu cho một đơn. Lỗi nào cũng giữ nội dung đang nhập.
class SupportRequestFormScreen extends ConsumerStatefulWidget {
  const SupportRequestFormScreen({super.key, required this.orderId, this.orderCode});

  final int orderId;
  final String? orderCode;

  @override
  ConsumerState<SupportRequestFormScreen> createState() => _SupportRequestFormScreenState();
}

class _SupportRequestFormScreenState extends ConsumerState<SupportRequestFormScreen> {
  final _content = TextEditingController();
  String? _type;
  String? _error;
  bool _sending = false;

  int get _length => _content.text.trim().runes.length;
  bool get _valid => _type != null && _length >= 1 && _length <= _maxContent;

  /// Màn mở cho đơn của phiên này; gửi bằng đúng vé đó (phiên đã đổi → chặn trước khi gửi).
  /// `currentTicket()` (chờ khởi động xong): màn dựng trước khi phiên nạp xong không giữ vé thế hệ 0.
  late final Future<SessionTicket> _origin;

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
  }

  @override
  void dispose() {
    _content.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final lang = AppLanguage.of(context); // lấy trước await
    if (_sending || !_valid) return; // chạm nhanh lần 2 trước khi nút kịp khóa
    setState(() {
      _sending = true;
      _error = null;
    });
    // Lấy trước khi await: màn có thể bị gỡ khỏi cây khi phiên hết hạn.
    final messenger = ScaffoldMessenger.of(context);
    final container = ProviderScope.containerOf(context, listen: false);
    final router = GoRouter.of(context);
    void refresh() {
      container.invalidate(supportRequestListProvider);
      container.invalidate(orderDetailProvider(widget.orderId));
    }

    void openDetail(int id, String message) {
      messenger
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(message)));
      router.pushReplacement(SupportRequestRoutes.detail(id));
    }

    // Phiên đã đổi (đăng xuất/đăng nhập khác) → kết quả thuộc phiên của màn: không làm mới/điều hướng ở phiên mới.
    final origin = await _origin;
    bool live() => container.read(sessionCoordinatorProvider).isCurrent(origin);
    void unlock() {
      if (mounted) setState(() => _sending = false); // không để PopScope/nút khóa mãi
    }

    try {
      final created = await container
          .read(supportRequestsRepositoryProvider)
          .create(widget.orderId, _type!, _content.text.trim(), ticket: origin);
      if (!live()) return unlock();
      refresh();
      if (mounted) openDetail(created.id, SupportRequestStrings.sent.of(context));
      return;
    } on ApiException catch (e) {
      // Không báo lỗi chung/không làm mới của phiên trước
      if (e.code == ApiException.sessionChanged || !live()) return unlock();
      if (e.statusCode != 422) refresh(); // 409/lỗi mạng: nút trên chi tiết đơn lấy lại theo backend
      final existing = e.errors?['support_request_id'];
      if (e.code == 'SUPPORT_REQUEST_EXISTS' && existing is int) {
        if (mounted) openDetail(existing, e.messageOf(context));
        return;
      }
      _error = switch (e.code) {
        ApiException.networkError || ApiException.timeout || ApiException.parseError => SupportRequestStrings.sendUnknown.ofLanguage(lang),
        _ => e.fieldError('content') ?? e.fieldError('type') ?? e.messageIn(lang),
      };
    } catch (_) {
      _error = SupportRequestStrings.sendUnknown.ofLanguage(lang);
    }
    if (mounted) setState(() => _sending = false);
  }

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final tooLong = _length > _maxContent;
    return PopScope(
      canPop: !_sending,
      child: Scaffold(
        appBar: AppBar(title: Text(SupportRequestStrings.formTitle.of(context))),
        body: ListView(
          padding: const EdgeInsets.all(AppSpacing.screen),
          children: [
            if (widget.orderCode != null) Text(SupportRequestStrings.formOrder(widget.orderCode!).of(context), style: text.titleSmall),
            const SizedBox(height: AppSpacing.md),
            Semantics(header: true, child: Text(SupportRequestStrings.formType.of(context), style: text.titleSmall)),
            RadioGroup<String>(
              groupValue: _type,
              onChanged: (v) {
                if (!_sending) setState(() => _type = v);
              },
              child: Column(
                children: [
                  for (final t in SupportRequestStrings.types.entries)
                    RadioListTile<String>(
                      value: t.key,
                      title: Text(t.value.of(context)),
                      enabled: !_sending,
                      contentPadding: EdgeInsets.zero,
                    ),
                ],
              ),
            ),
            if (_type == 'cancel') Text(SupportRequestStrings.formCancelNote.of(context), style: text.bodySmall),
            const SizedBox(height: AppSpacing.md),
            TextField(
              controller: _content,
              enabled: !_sending,
              minLines: 4,
              maxLines: 8,
              textCapitalization: TextCapitalization.sentences,
              decoration: InputDecoration(
                labelText: SupportRequestStrings.formContent.of(context),
                alignLabelWithHint: true,
                errorText: tooLong ? SupportRequestStrings.tooLong(_length).of(context) : null,
                errorMaxLines: 3,
              ),
              onChanged: (_) => setState(() => _error = null),
            ),
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.sm),
                child: Semantics(
                  liveRegion: true,
                  child: Text(_error!, style: text.bodySmall?.copyWith(color: Theme.of(context).colorScheme.error)),
                ),
              ),
            const SizedBox(height: AppSpacing.md),
            FilledButton(
              style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
              onPressed: _valid && !_sending ? _submit : null,
              child: _sending
                  ? SizedBox.square(
                      dimension: 20,
                      child: CircularProgressIndicator(strokeWidth: 2, semanticsLabel: SupportRequestStrings.sending.of(context)),
                    )
                  : Text(SupportRequestStrings.send.of(context)),
            ),
          ],
        ),
      ),
    );
  }
}
