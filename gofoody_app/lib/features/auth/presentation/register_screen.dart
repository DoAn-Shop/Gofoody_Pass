import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/theme/app_theme.dart';
import '../application/auth_controller.dart';
import '../application/auth_redirect.dart';
import '../auth_strings.dart';
import 'auth_form.dart';
import 'auth_validators.dart';
import 'google_sign_in_button.dart';

/// Đăng ký khách hàng. Thành công = đăng nhập luôn, router đưa về `from`.
class RegisterScreen extends ConsumerStatefulWidget {
  const RegisterScreen({super.key, this.from});

  final String? from;

  @override
  ConsumerState<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends ConsumerState<RegisterScreen>
    with AuthFormMixin {
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _phone = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  String _customerType = 'student';

  @override
  void dispose() {
    for (final c in [_name, _email, _phone, _password, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() => submit(
    () => ref
        .read(authControllerProvider.notifier)
        .register(
          name: _name.text.trim(),
          email: _email.text.trim(),
          phone: _phone.text.trim(),
          password: _password.text,
          passwordConfirmation: _confirm.text,
          customerType: _customerType,
        ),
  );

  void _toLogin() {
    final from = safeFrom(widget.from);
    context.go(
      Uri(
        path: AuthRoutes.login,
        queryParameters: from == null ? null : {'from': from},
      ).toString(),
    );
  }

  @override
  Widget build(BuildContext context) {
    const gap = SizedBox(height: AppSpacing.md);
    return Scaffold(
      appBar: AppBar(
        title: Text(AuthStrings.registerTitle.of(context)),
        leading: BackButton(onPressed: _toLogin),
      ),
      body: SafeArea(
        child: Form(
          key: formKey,
          child: AutofillGroup(
            child: ListView(
              padding: const EdgeInsets.all(AppSpacing.screen),
              children: [
                if (banner != null) ...[FormBanner(banner!), gap],
                TextFormField(
                  controller: _name,
                  decoration: InputDecoration(
                    labelText: AuthStrings.name.of(context),
                  ),
                  textCapitalization: TextCapitalization.words,
                  textInputAction: TextInputAction.next,
                  autofillHints: const [AutofillHints.name],
                  validator: withServer('name', AuthValidators.name),
                ),
                gap,
                TextFormField(
                  controller: _email,
                  decoration: InputDecoration(
                    labelText: AuthStrings.email.of(context),
                  ),
                  keyboardType: TextInputType.emailAddress,
                  textInputAction: TextInputAction.next,
                  autofillHints: const [AutofillHints.email],
                  validator: withServer('email', AuthValidators.email),
                ),
                gap,
                TextFormField(
                  controller: _phone,
                  decoration: InputDecoration(
                    labelText: AuthStrings.phone.of(context),
                  ),
                  keyboardType: TextInputType.phone,
                  textInputAction: TextInputAction.next,
                  autofillHints: const [AutofillHints.telephoneNumber],
                  validator: withServer('phone', AuthValidators.phone),
                ),
                gap,
                DropdownButtonFormField<String>(
                  initialValue: _customerType,
                  isExpanded: true, // 320px + chữ ×1.3: nhãn mục chọn tràn 3,5px nếu không giãn theo ô
                  decoration: InputDecoration(
                    labelText: AuthStrings.customerType.of(context),
                  ),
                  // Menu bo góc như ô nhập, nền surface, mũi tên gọn; mục đang chọn có dấu ✓ + chữ đậm.
                  // Mặc định là titleMedium (to, đậm) → lệch cỡ với các ô nhập dùng bodyLarge.
                  style: Theme.of(context).textTheme.bodyLarge,
                  icon: const Icon(Icons.keyboard_arrow_down_rounded),
                  borderRadius: BorderRadius.circular(AppRadius.field),
                  dropdownColor: Theme.of(context).colorScheme.surfaceContainerLow,
                  menuMaxHeight: 320,
                  // Ô đã chọn chỉ hiện chữ (không kèm ✓ của menu).
                  selectedItemBuilder: (context) => [
                    for (final e in AuthStrings.customerTypes.entries)
                      Align(alignment: AlignmentDirectional.centerStart, child: Text(e.value.of(context), overflow: TextOverflow.ellipsis)),
                  ],
                  items: [
                    for (final e in AuthStrings.customerTypes.entries)
                      DropdownMenuItem(
                        value: e.key,
                        child: Row(
                          spacing: AppSpacing.sm,
                          children: [
                            Expanded(
                              child: Text(
                                e.value.of(context),
                                overflow: TextOverflow.ellipsis,
                                style: e.key == _customerType ? const TextStyle(fontWeight: FontWeight.w700) : null,
                              ),
                            ),
                            if (e.key == _customerType) Icon(Icons.check, size: 20, color: Theme.of(context).colorScheme.primary),
                          ],
                        ),
                      ),
                  ],
                  onChanged: (v) => setState(() => _customerType = v ?? _customerType),
                  validator: withServer('customer_type', (_) => null),
                ),
                gap,
                PasswordField(
                  controller: _password,
                  label: AuthStrings.password.of(context),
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
                  label: AuthStrings.register.of(context),
                  loading: submitting,
                  onPressed: _submit,
                ),
                const OrDivider(),
                const GoogleSignInButton(),
                // Wrap: màn 320 + chữ lớn thì xuống dòng thay vì tràn.
                Wrap(
                  alignment: WrapAlignment.center,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Text(AuthStrings.haveAccount.of(context)),
                    TextButton(
                      onPressed: _toLogin,
                      child: Text(AuthStrings.login.of(context)),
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
