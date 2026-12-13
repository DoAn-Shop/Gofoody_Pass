import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/session/firebase_identity.dart';
import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/auth_strings.dart';
import '../../auth/presentation/auth_form.dart';
import '../../auth/presentation/auth_validators.dart';
import '../data/me_repository.dart';
import '../me_strings.dart';

/// `/me/password`: dùng `PUT /me/password` có sẵn; backend giữ token máy này, thu hồi máy khác.
class ChangePasswordScreen extends ConsumerStatefulWidget {
  const ChangePasswordScreen({super.key});

  @override
  ConsumerState<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends ConsumerState<ChangePasswordScreen> with AuthFormMixin {
  final _current = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();

  @override
  void dispose() {
    _current.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  // Khớp `different:current_password` của backend để báo lỗi sớm.
  Tr? _validateNew(String? v) =>
      AuthValidators.password(v) ?? (v == _current.text ? MeStrings.passwordSameAsCurrent : null);

  Future<void> _submit() => submit(() async {
        await ref.read(meRepositoryProvider).changePassword(
              current: _current.text,
              password: _password.text,
              confirmation: _confirm.text,
            );
        // Backend đã thu hồi phiên Firebase cũ → bỏ danh tính đang gắn, lần mở chat sau xin token mới.
        ref.read(firebaseIdentityProvider).invalidate().ignore();
        if (!mounted) return;
        ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(MeStrings.passwordChanged.of(context))));
        context.pop();
      });

  @override
  Widget build(BuildContext context) {
    const gap = SizedBox(height: AppSpacing.md);
    return Scaffold(
      appBar: AppBar(title: Text(MeStrings.changePasswordTitle.of(context))),
      body: SafeArea(
        child: Form(
          key: formKey,
          child: AutofillGroup(
            child: ListView(
              padding: const EdgeInsets.all(AppSpacing.screen),
              children: [
                if (banner != null) ...[FormBanner(banner!), gap],
                PasswordField(
                  key: const Key('password-current'),
                  controller: _current,
                  label: MeStrings.currentPassword.of(context),
                  validator: withServer('current_password', AuthValidators.required),
                ),
                gap,
                PasswordField(
                  key: const Key('password-new'),
                  controller: _password,
                  label: AuthStrings.newPassword.of(context),
                  autofillHints: const [AutofillHints.newPassword],
                  validator: withServer('password', _validateNew),
                ),
                gap,
                PasswordField(
                  key: const Key('password-confirm'),
                  controller: _confirm,
                  label: AuthStrings.passwordConfirm.of(context),
                  autofillHints: const [AutofillHints.newPassword],
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                  validator: withServer('password_confirmation', AuthValidators.confirm(() => _password.text)),
                ),
                const SizedBox(height: AppSpacing.sm),
                Text(MeStrings.passwordHint.of(context), style: Theme.of(context).textTheme.bodySmall),
                const SizedBox(height: AppSpacing.lg),
                SubmitButton(label: MeStrings.changePasswordTitle.of(context), loading: submitting, onPressed: _submit),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
