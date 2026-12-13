import 'package:flutter/material.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../auth_strings.dart';

/// Xử lý chung cho form auth: chặn bấm hai lần, lỗi 422 theo field,
/// 403 hiện trong [banner], còn lại (429, mạng, 500) hiện SnackBar.
mixin AuthFormMixin<T extends StatefulWidget> on State<T> {
  final formKey = GlobalKey<FormState>();
  bool submitting = false;
  String? banner;
  Map<String, String> _serverErrors = const {};

  /// Validator ưu tiên lỗi từ server của [field], sau đó tới luật phía app (theo ngôn ngữ đang chọn).
  String? Function(String?) withServer(
    String field,
    Tr? Function(String?) base,
  ) =>
      (v) => _serverErrors[field] ?? base(v)?.of(context);

  void showFieldErrors(Map<String, String> errors) {
    _serverErrors = errors;
    _validate();
  }

  /// Validate rồi cuộn tới ô lỗi đầu tiên (form dài trên màn nhỏ: ô lỗi có thể đang khuất).
  bool _validate() {
    final invalid = formKey.currentState?.validateGranularly();
    if (invalid == null) return false;
    if (invalid.isNotEmpty) Scrollable.ensureVisible(invalid.first.context, alignment: 0.2);
    return invalid.isEmpty;
  }

  /// [onApiError] trả true nếu màn đã tự xử lý mã lỗi đó.
  Future<void> submit(
    Future<void> Function() action, {
    bool Function(ApiException e)? onApiError,
  }) async {
    if (submitting) return;
    _serverErrors = const {};
    setState(() => banner = null);
    if (!_validate()) return;
    FocusScope.of(context).unfocus();
    setState(() => submitting = true);
    try {
      await action();
    } on ApiException catch (e) {
      if (!mounted) return;
      if (onApiError?.call(e) ?? false) return;
      switch (e.code) {
        case 'VALIDATION_ERROR' when e.errors != null:
          showFieldErrors({
            for (final k in e.errors!.keys)
              if (e.fieldError(k) != null) k: e.fieldError(k)!,
          });
        case 'ACCOUNT_LOCKED' || 'FORBIDDEN':
          setState(() => banner = e.messageOf(context));
        default:
          ScaffoldMessenger.of(context)
            ..hideCurrentSnackBar()
            ..showSnackBar(SnackBar(content: Text(e.messageOf(context))));
      }
    } finally {
      if (mounted) setState(() => submitting = false);
    }
  }
}

/// Thông báo lỗi nổi bật trên form (403 ACCOUNT_LOCKED, 410…).
class FormBanner extends StatelessWidget {
  const FormBanner(this.message, {super.key, this.action});

  final String message;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    // Cặp nguy hiểm theo chế độ: chữ tomato trên nền nhạt chỉ ~3,8:1; dangerFg/dangerBg đạt ≥ 4,5 ở cả hai chế độ.
    final status = StatusColors.of(context);
    return Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.all(AppSpacing.md),
        decoration: BoxDecoration(
          color: status.dangerBg,
          border: Border.all(color: status.dangerFg),
          borderRadius: BorderRadius.circular(AppRadius.field),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(message, style: TextStyle(color: status.dangerFg)),
            ?action,
          ],
        ),
      ),
    );
  }
}

class PasswordField extends StatefulWidget {
  const PasswordField({
    super.key,
    required this.controller,
    required this.label,
    required this.validator,
    this.textInputAction = TextInputAction.next,
    this.onSubmitted,
    this.autofillHints = const [AutofillHints.password],
  });

  final TextEditingController controller;
  final String label;
  final String? Function(String?) validator;
  final TextInputAction textInputAction;
  final ValueChanged<String>? onSubmitted;
  final Iterable<String> autofillHints;

  @override
  State<PasswordField> createState() => _PasswordFieldState();
}

class _PasswordFieldState extends State<PasswordField> {
  bool _obscure = true;

  @override
  Widget build(BuildContext context) => TextFormField(
    controller: widget.controller,
    obscureText: _obscure,
    validator: widget.validator,
    textInputAction: widget.textInputAction,
    onFieldSubmitted: widget.onSubmitted,
    autofillHints: widget.autofillHints,
    decoration: InputDecoration(
      labelText: widget.label,
      suffixIcon: IconButton(
        tooltip: _obscure ? AuthStrings.showPassword.of(context) : AuthStrings.hidePassword.of(context),
        icon: Icon(
          _obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined,
        ),
        onPressed: () => setState(() => _obscure = !_obscure),
      ),
    ),
  );
}

/// Nút chính của form: khóa và hiện vòng quay khi đang gửi.
class SubmitButton extends StatelessWidget {
  const SubmitButton({
    super.key,
    required this.label,
    required this.loading,
    required this.onPressed,
  });

  final String label;
  final bool loading;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => FilledButton(
    onPressed: loading ? null : onPressed,
    child: loading
        ? const SizedBox.square(
            dimension: 20,
            child: CircularProgressIndicator(strokeWidth: 2),
          )
        : Text(label),
  );
}
