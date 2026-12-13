import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/theme/app_theme.dart';
import '../application/auth_redirect.dart';
import '../auth_strings.dart';
import '../data/auth_repository.dart';
import 'auth_form.dart';
import 'auth_validators.dart';

/// Bước 1 quên mật khẩu: gửi mã 6 số qua email.
class ForgotPasswordScreen extends ConsumerStatefulWidget {
  const ForgotPasswordScreen({super.key});

  @override
  ConsumerState<ForgotPasswordScreen> createState() =>
      _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends ConsumerState<ForgotPasswordScreen>
    with AuthFormMixin {
  final _email = TextEditingController();

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  Future<void> _submit() => submit(() async {
    final email = _email.text.trim();
    final message = await ref
        .read(authRepositoryProvider)
        .forgotPassword(email);
    if (!mounted) return;
    ScaffoldMessenger.of(context)
        .showAppSnackBar(SnackBar(content: Text(message)));
    context.push(
      Uri(
        path: AuthRoutes.resetPassword,
        queryParameters: {'email': email},
      ).toString(),
    );
  });

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(AuthStrings.forgotTitle.of(context))),
    body: SafeArea(
      child: Form(
        key: formKey,
        child: ListView(
          padding: const EdgeInsets.all(AppSpacing.screen),
          children: [
            Text(AuthStrings.forgotHint.of(context)),
            const SizedBox(height: AppSpacing.screen),
            if (banner != null) ...[
              FormBanner(banner!),
              const SizedBox(height: AppSpacing.md),
            ],
            TextFormField(
              controller: _email,
              decoration: InputDecoration(labelText: AuthStrings.email.of(context)),
              keyboardType: TextInputType.emailAddress,
              textInputAction: TextInputAction.done,
              autofillHints: const [AutofillHints.email],
              validator: withServer('email', AuthValidators.email),
              onFieldSubmitted: (_) => _submit(),
            ),
            const SizedBox(height: AppSpacing.lg),
            SubmitButton(
              label: AuthStrings.sendCode.of(context),
              loading: submitting,
              onPressed: _submit,
            ),
          ],
        ),
      ),
    ),
  );
}
