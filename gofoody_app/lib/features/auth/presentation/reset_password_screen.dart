import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../application/auth_redirect.dart';
import '../auth_strings.dart';
import '../data/auth_repository.dart';
import 'auth_form.dart';
import 'auth_validators.dart';

/// Bước 2 quên mật khẩu: nhập mã + mật khẩu mới. 410 OTP_EXPIRED → nút "Gửi lại mã".
class ResetPasswordScreen extends ConsumerStatefulWidget {
  const ResetPasswordScreen({super.key, required this.email});

  final String email;

  @override
  ConsumerState<ResetPasswordScreen> createState() =>
      _ResetPasswordScreenState();
}

class _ResetPasswordScreenState extends ConsumerState<ResetPasswordScreen>
    with AuthFormMixin {
  final _code = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  bool _expired = false;
  bool _resending = false;

  @override
  void dispose() {
    for (final c in [_code, _password, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  void _snack(String message) => ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(message)));

  Future<void> _submit() => submit(
    () async {
      final message = await ref
          .read(authRepositoryProvider)
          .resetPassword(
            email: widget.email,
            code: _code.text.trim(),
            password: _password.text,
            passwordConfirmation: _confirm.text,
          );
      if (!mounted) return;
      _snack(message);
      context.go(AuthRoutes.login);
    },
    onApiError: (e) {
      switch (e.code) {
        case 'OTP_EXPIRED':
          setState(() => _expired = true);
        case 'OTP_INVALID':
          showFieldErrors({
            'code': AuthStrings.codeInvalid(
              e.errors?['remaining_attempts'] ?? 0,
            ).of(context),
          });
        default:
          return false;
      }
      return true;
    },
  );

  Future<void> _resend() async {
    setState(() => _resending = true);
    try {
      final message = await ref
          .read(authRepositoryProvider)
          .forgotPassword(widget.email);
      if (!mounted) return;
      _code.clear();
      setState(() => _expired = false);
      _snack(message);
    } on ApiException catch (e) {
      if (mounted) _snack(e.messageOf(context));
    } finally {
      if (mounted) setState(() => _resending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    const gap = SizedBox(height: AppSpacing.md);
    return Scaffold(
      appBar: AppBar(title: Text(AuthStrings.resetPassword.of(context))),
      body: SafeArea(
        child: Form(
          key: formKey,
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.screen),
            children: [
              Text(AuthStrings.resetHint(widget.email).of(context)),
              const SizedBox(height: AppSpacing.screen),
              if (_expired) ...[
                FormBanner(
                  AuthStrings.codeExpired.of(context),
                  action: Align(
                    alignment: Alignment.centerRight,
                    child: TextButton(
                      onPressed: _resending ? null : _resend,
                      child: Text(AuthStrings.resendCode.of(context)),
                    ),
                  ),
                ),
                gap,
              ],
              if (banner != null) ...[FormBanner(banner!), gap],
              TextFormField(
                controller: _code,
                decoration: InputDecoration(labelText: AuthStrings.code.of(context)),
                keyboardType: TextInputType.number,
                maxLength: 6,
                textInputAction: TextInputAction.next,
                autofillHints: const [AutofillHints.oneTimeCode],
                validator: withServer('code', AuthValidators.code),
              ),
              gap, // chừa chỗ cho bộ đếm 0/6 của maxLength
              PasswordField(
                controller: _password,
                label: AuthStrings.newPassword.of(context),
                validator: withServer('password', AuthValidators.password),
                autofillHints: const [AutofillHints.newPassword],
              ),
              gap,
              PasswordField(
                controller: _confirm,
                label: AuthStrings.passwordConfirm.of(context),
                validator: trValidator(context, AuthValidators.confirm(() => _password.text)),
                autofillHints: const [AutofillHints.newPassword],
                textInputAction: TextInputAction.done,
                onSubmitted: (_) => _submit(),
              ),
              const SizedBox(height: AppSpacing.lg),
              SubmitButton(
                label: AuthStrings.resetPassword.of(context),
                loading: submitting,
                onPressed: _submit,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
