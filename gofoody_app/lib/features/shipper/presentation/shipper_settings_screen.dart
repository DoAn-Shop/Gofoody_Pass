import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/theme/theme_mode_picker.dart';
import '../../auth/auth_strings.dart';
import '../../auth/presentation/auth_form.dart';
import '../../auth/presentation/auth_validators.dart';
import '../../me/data/me_repository.dart';
import '../../me/me_strings.dart';
import '../../settings/data/settings_repository.dart';
import '../shipper_strings.dart';

/// `/shipper/settings`: giao diện Sáng/Tối/Theo hệ thống + đổi mật khẩu; không thêm API mới.
class ShipperSettingsScreen extends StatelessWidget {
  const ShipperSettingsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    Widget header(String label) => Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.lg, AppSpacing.screen, AppSpacing.xs),
          child: Text(label, style: text.titleSmall?.copyWith(color: Theme.of(context).colorScheme.primary)),
        );
    return Scaffold(
      appBar: AppBar(title: const Text(ShipperAccountStrings.settings)),
      body: ListView(
        children: [
          header(ShipperAccountStrings.appearance),
          const ThemeModeTile(),
          header(ShipperAccountStrings.security),
          ListTile(
            leading: const Icon(Icons.lock_outline),
            title: const Text(ShipperAccountStrings.changePassword),
            subtitle: const Text(ShipperAccountStrings.changePasswordHint),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => context.push(ShipperRoutes.password),
          ),
        ],
      ),
    );
  }
}

/// `/shipper/settings/password`: `PUT /me/password`; lỗi 422 hiện dưới từng ô (current_password, password).
class ShipperPasswordScreen extends ConsumerStatefulWidget {
  const ShipperPasswordScreen({super.key});

  @override
  ConsumerState<ShipperPasswordScreen> createState() => _ShipperPasswordScreenState();
}

class _ShipperPasswordScreenState extends ConsumerState<ShipperPasswordScreen> with AuthFormMixin {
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

  Future<void> _submit() => submit(() async {
        await ref.read(meRepositoryProvider).changePassword(
              current: _current.text,
              password: _password.text,
              confirmation: _confirm.text,
            );
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text(ShipperAccountStrings.passwordChanged)));
        context.pop();
      });

  @override
  Widget build(BuildContext context) {
    const gap = SizedBox(height: AppSpacing.md);
    return Scaffold(
      appBar: AppBar(title: const Text(ShipperAccountStrings.changePassword)),
      body: SafeArea(
        child: Form(
          key: formKey,
          child: AutofillGroup(
            child: ListView(
              padding: const EdgeInsets.all(AppSpacing.screen),
              children: [
                if (banner != null) ...[FormBanner(banner!), gap],
                PasswordField(
                  controller: _current,
                  label: ShipperAccountStrings.currentPassword,
                  validator: withServer('current_password', AuthValidators.required),
                ),
                gap,
                PasswordField(
                  controller: _password,
                  label: AuthStrings.newPassword.of(context),
                  autofillHints: const [AutofillHints.newPassword],
                  // Khớp `different:current_password` của backend để báo lỗi sớm (như màn đổi mật khẩu của khách).
                  validator: withServer('password',
                      (v) => AuthValidators.password(v) ?? (v == _current.text ? MeStrings.passwordSameAsCurrent : null)),
                ),
                gap,
                PasswordField(
                  controller: _confirm,
                  label: AuthStrings.passwordConfirm.of(context),
                  autofillHints: const [AutofillHints.newPassword],
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                  validator: withServer('password_confirmation', AuthValidators.confirm(() => _password.text)),
                ),
                const SizedBox(height: AppSpacing.sm),
                Text(ShipperAccountStrings.changePasswordHint, style: Theme.of(context).textTheme.bodySmall),
                const SizedBox(height: AppSpacing.lg),
                SubmitButton(label: ShipperAccountStrings.changePassword, loading: submitting, onPressed: _submit),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// `/shipper/help`: hướng dẫn tĩnh; thông tin cửa hàng chỉ hiện khi `GET /settings/public` có dữ liệu thật.
class ShipperHelpScreen extends ConsumerWidget {
  const ShipperHelpScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final text = Theme.of(context).textTheme;
    final store = ref.watch(publicSettingsProvider).value; // lỗi/đang tải → ẩn khối cửa hàng, không bịa dữ liệu
    return Scaffold(
      appBar: AppBar(title: const Text(ShipperAccountStrings.helpTitle)),
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.screen),
        children: [
          if (store != null && store.storeName.trim().isNotEmpty) ...[
            Card(
              child: ListTile(
                leading: const Icon(Icons.storefront_outlined),
                title: Text(store.storeName),
                subtitle: Text([
                  if (store.storeAddress.trim().isNotEmpty) store.storeAddress,
                  if (store.openTime.isNotEmpty && store.closeTime.isNotEmpty)
                    ShipperAccountStrings.storeHours(store.openTime, store.closeTime),
                ].join('\n')),
                isThreeLine: store.storeAddress.trim().isNotEmpty,
              ),
            ),
            const SizedBox(height: AppSpacing.md),
          ],
          Text(ShipperAccountStrings.guideTitle, style: text.titleMedium),
          const SizedBox(height: AppSpacing.sm),
          for (final (title, body) in ShipperAccountStrings.guide)
            Card(
              margin: const EdgeInsets.only(bottom: AppSpacing.sm),
              child: ExpansionTile(
                // Bỏ viền mặc định của ExpansionTile: khi mở nó vẽ thêm hai đường kẻ tràn khỏi Card.
                shape: const Border(),
                collapsedShape: const Border(),
                title: Text(title),
                childrenPadding: const EdgeInsets.fromLTRB(AppSpacing.screen, 0, AppSpacing.screen, AppSpacing.screen),
                expandedAlignment: Alignment.centerLeft,
                children: [Text(body, style: text.bodyMedium)],
              ),
            ),
        ],
      ),
    );
  }
}
