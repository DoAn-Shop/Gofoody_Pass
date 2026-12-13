import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/l10n/language_picker.dart';
import '../../../core/theme/theme_mode_picker.dart';
import '../../../core/session/session_coordinator.dart';
import '../account_strings.dart';
import '../application/account_switch.dart';
import '../application/auth_controller.dart';
import '../application/auth_redirect.dart';
import '../auth_strings.dart';
import 'auth_form.dart';
import 'auth_validators.dart';
import 'google_sign_in_button.dart';

/// Đăng nhập. Thành công thì router tự đưa về `from` hoặc trang chủ.
class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key, this.from, this.adding = false, this.expectUserId});

  final String? from;

  /// `/accounts/add`: thêm tài khoản (có thể đang đăng nhập tài khoản khác) hoặc đăng nhập lại đúng
  /// [expectUserId]. Thất bại/hủy không đổi phiên đang dùng; rời màn → ý định bị hủy (phản hồi đến sau bị bỏ).
  final bool adding;
  final int? expectUserId;

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> with AuthFormMixin {
  final _login = TextEditingController();
  final _password = TextEditingController();
  SignInIntent? _intent;
  late final AuthController _auth = ref.read(authControllerProvider.notifier);

  /// Mỗi lần gửi một ý định mới (lần gửi trước đến muộn không kích hoạt được). Chế độ thường: `null` = như cũ.
  SignInIntent? _newIntent() =>
      widget.adding ? _intent = _auth.beginSignIn(expectUserId: widget.expectUserId) : null;

  @override
  void dispose() {
    final intent = _intent;
    if (intent != null) _auth.cancelSignIn(intent); // rời màn = hủy; ý định đã xong thì vô hại
    _login.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() => submit(
    () async {
      await _auth.login(_login.text.trim(), _password.text, intent: _newIntent());
      await _leaveIfPushed();
    },
    onApiError: (e) {
      if (e.code != 'INVALID_CREDENTIALS') return false;
      showFieldErrors({'password': e.messageOf(context)});
      return true;
    },
  );

  /// Dùng chung cho đăng nhập mật khẩu và Google.
  Future<void> _leaveIfPushed() async {
    final router = GoRouter.maybeOf(context);
    if (widget.adding) {
      // Tài khoản khác tiếp quản → router mới đã thay màn này; còn sống (cùng chủ điều hướng) thì về trang chủ.
      if (mounted) router?.go(AuthRoutes.home);
      return;
    }
    // Màn này được push (khách bấm ♡): redirect của go_router chỉ xét URL gốc bên dưới,
    // không thấy /login nên không tự rời đi → tự quay lại đúng màn đã mở nó.
    // Chờ refresh (do đăng nhập) parse xong, không thì nó đặt lại stack cũ có /login.
    await WidgetsBinding.instance.endOfFrame;
    final top = router?.routerDelegate.currentConfiguration.lastOrNull;
    if (top?.matchedLocation == AuthRoutes.login && router!.canPop()) router.pop();
  }

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final from = safeFrom(widget.from);
    final adding = widget.adding;
    final saved = ref.watch(savedAccountsProvider);
    final reauth = saved.where((a) => a.userId == widget.expectUserId).firstOrNull;
    final recovery = ref.watch(sessionContextProvider).phase == SessionPhase.recovery;
    return Scaffold(
      // AppBar chỉ chứa bộ chọn giao diện (người chưa đăng nhập vẫn chọn được – H2); không thêm nút quay lại.
      // Chế độ thêm: có nút quay lại + tiêu đề; quay lại = hủy, phiên đang dùng giữ nguyên.
      appBar: adding
          ? AppBar(title: Text((widget.expectUserId == null ? AccountStrings.add : AccountStrings.reauthTitle).of(context)))
          : AppBar(automaticallyImplyLeading: false, actions: const [LanguageButton(), ThemeModeButton()]),
      body: SafeArea(
        child: Form(
          key: formKey,
          child: AutofillGroup(
            child: ListView(
              padding: const EdgeInsets.all(AppSpacing.lg),
              children: [
                const SizedBox(height: AppSpacing.lg),
                Text(
                  AppStrings.appName,
                  style: text.displaySmall?.copyWith(color: Theme.of(context).colorScheme.primary),
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: AppSpacing.sm),
                Text(
                  AuthStrings.tagline.of(context),
                  style: text.bodyMedium,
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: AppSpacing.lg),
                if (reauth != null) ...[
                  Text(AccountStrings.reauthHint.of(context, {'name': reauth.name}), textAlign: TextAlign.center),
                  if (reauth.maskedId.isNotEmpty) Text(reauth.maskedId, style: text.bodySmall, textAlign: TextAlign.center),
                  const SizedBox(height: AppSpacing.md),
                ],
                if (banner != null) ...[
                  FormBanner(banner!),
                  const SizedBox(height: AppSpacing.screen),
                ],
                TextFormField(
                  controller: _login,
                  decoration: InputDecoration(
                    labelText: AuthStrings.loginField.of(context),
                  ),
                  keyboardType: TextInputType.emailAddress,
                  textInputAction: TextInputAction.next,
                  autofillHints: const [AutofillHints.username],
                  validator: withServer('login', AuthValidators.required),
                ),
                const SizedBox(height: AppSpacing.md),
                PasswordField(
                  controller: _password,
                  label: AuthStrings.password.of(context),
                  validator: withServer('password', AuthValidators.required),
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                ),
                Align(
                  alignment: Alignment.centerRight,
                  child: TextButton(
                    onPressed: () => context.push(AuthRoutes.forgotPassword),
                    child: Text(AuthStrings.forgotPassword.of(context)),
                  ),
                ),
                SubmitButton(
                  label: AuthStrings.login.of(context),
                  loading: submitting,
                  onPressed: _submit,
                ),
                const OrDivider(),
                GoogleSignInButton(onSignedIn: _leaveIfPushed, newIntent: adding ? () => _newIntent()! : null),
                const SizedBox(height: AppSpacing.md),
                if (!adding && (saved.isNotEmpty || recovery))
                  OutlinedButton.icon(
                    key: const Key('login-saved-accounts'),
                    onPressed: () => context.push(AuthRoutes.accounts),
                    icon: const Icon(Icons.switch_account_outlined),
                    label: Text(AccountStrings.useSaved.of(context)),
                  ),
                if (!adding) ...[
                Wrap(
                  alignment: WrapAlignment.center,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Text(AuthStrings.noAccount.of(context)),
                    TextButton(
                      onPressed: () => context.go(
                        Uri(
                          path: AuthRoutes.register,
                          queryParameters: from == null ? null : {'from': from},
                        ).toString(),
                      ),
                      child: Text(AuthStrings.register.of(context)),
                    ),
                  ],
                ),
                TextButton(
                  onPressed: () => context.go(AuthRoutes.home),
                  child: Text(AuthStrings.browseAsGuest.of(context)),
                ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}
