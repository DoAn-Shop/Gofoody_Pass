import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/presentation/auth_form.dart';
import '../../auth/presentation/auth_validators.dart';
import '../../me/data/me_repository.dart';
import '../../me/presentation/avatar_button.dart';
import '../../me/presentation/birth_date_field.dart';
import '../shipper_strings.dart';
import 'shipper_account_menu.dart';

/// `/shipper/profile`: tải lại `GET /me` mỗi lần mở; lỗi → ErrorView + Thử lại.
class ShipperProfileScreen extends ConsumerStatefulWidget {
  const ShipperProfileScreen({super.key});

  @override
  ConsumerState<ShipperProfileScreen> createState() => _ShipperProfileScreenState();
}

class _ShipperProfileScreenState extends ConsumerState<ShipperProfileScreen> {
  late Future<void> _load = _refresh();

  Future<void> _refresh() => ref.read(authControllerProvider.notifier).refreshMe();

  void _retry() {
    final next = _refresh();
    setState(() {
      _load = next;
    }); // `=> _load = next` trả Future → setState assert
  }

  @override
  Widget build(BuildContext context) {
    final user = ref.watch(authControllerProvider).value;
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    return Scaffold(
      appBar: AppBar(title: const Text(ShipperAccountStrings.profile)),
      body: FutureBuilder<void>(
        future: _load,
        builder: (context, snap) {
          if (snap.connectionState != ConnectionState.done) return const LoadingView();
          if (snap.hasError || user == null) {
            return ErrorView(error: snap.error ?? ApiException.parse(), onRetry: _retry);
          }
          return RefreshIndicator(
            onRefresh: () {
              final next = _refresh();
              setState(() {
                _load = next;
              });
              return next.catchError((_) {});
            },
            child: ListView(
              padding: const EdgeInsets.all(AppSpacing.screen),
              children: [
                Center(
                  child: ShipperAvatar(name: user.name, url: user.avatarUrl, radius: 44),
                ),
                const SizedBox(height: AppSpacing.md),
                Text(user.name, style: text.titleLarge, textAlign: TextAlign.center),
                const SizedBox(height: AppSpacing.xs),
                Center(
                  child: Chip(
                    avatar: Icon(Icons.local_shipping_outlined, size: 18, color: scheme.onPrimaryContainer),
                    label: const Text(ShipperAccountStrings.role),
                    // Nhãn vai trò không bấm được → badge 2dp, không viền (như OrderStatusChip).
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.badge)),
                    side: BorderSide.none,
                    backgroundColor: scheme.primaryContainer,
                    labelStyle: text.labelLarge?.copyWith(color: scheme.onPrimaryContainer),
                  ),
                ),
                const SizedBox(height: AppSpacing.md),
                Card(
                  child: Column(
                    children: [
                      ListTile(
                        leading: const Icon(Icons.mail_outline),
                        title: const Text(ShipperAccountStrings.email),
                        subtitle: Text(user.email),
                      ),
                      const Divider(height: 1),
                      ListTile(
                        leading: const Icon(Icons.phone_outlined),
                        title: const Text(ShipperAccountStrings.phone),
                        subtitle: Text(user.phone ?? ShipperAccountStrings.noPhone),
                      ),
                      const Divider(height: 1),
                      ListTile(
                        key: const Key('shipper-profile-birth-date'),
                        leading: const Icon(Icons.cake_outlined),
                        title: const Text(ShipperAccountStrings.birthDate),
                        subtitle: Text(
                          user.birthDate == null
                              ? ShipperAccountStrings.notUpdated
                              : DateFormat('dd/MM/yyyy').format(user.birthDate!),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: AppSpacing.lg),
                FilledButton.icon(
                  onPressed: () => context.push(ShipperRoutes.profileEdit),
                  icon: const Icon(Icons.edit_outlined),
                  label: const Text(ShipperAccountStrings.editProfile),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

/// `/shipper/profile/edit`: name/phone/ngày sinh qua `PUT /me`; email chỉ đọc; avatar qua `POST /me/avatar`.
class ShipperProfileEditScreen extends ConsumerStatefulWidget {
  const ShipperProfileEditScreen({super.key});

  @override
  ConsumerState<ShipperProfileEditScreen> createState() => _ShipperProfileEditScreenState();
}

class _ShipperProfileEditScreenState extends ConsumerState<ShipperProfileEditScreen> with AuthFormMixin {
  late final _user = ref.read(authControllerProvider).value;
  late final _name = TextEditingController(text: _user?.name);
  late final _phone = TextEditingController(text: _user?.phone);
  late DateTime? _birthDate = _user?.birthDate;

  /// Hồ sơ điền sẵn thuộc phiên mở màn → lưu bằng vé phiên đó (như ProfileEditScreen).
  late final Future<SessionTicket> _origin;

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
  }

  @override
  void dispose() {
    _name.dispose();
    _phone.dispose();
    super.dispose();
  }

  Future<void> _submit() => submit(() async {
    final session = ref.read(sessionCoordinatorProvider);
    final origin = await _origin;
    await ref.read(meRepositoryProvider).updateProfile(
          name: _name.text.trim(),
          phone: _phone.text.trim(),
          birthDate: _birthDate, // không gửi personal_address: backend từ chối với Shipper
          ticket: origin,
        );
    if (!mounted || !session.isCurrent(origin)) return;
    final auth = ref.read(authControllerProvider.notifier);
    final messenger = ScaffoldMessenger.of(context);
    // Pop trước rồi mới đổi state đăng nhập: refreshMe kích hoạt refreshListenable của go_router, nếu chạy
    // trước khi router ghi nhận lần pop thì nó dựng lại location cũ và màn sửa hiện lại.
    context.pop();
    await WidgetsBinding.instance.endOfFrame;
    var message = ShipperAccountStrings.saved;
    try {
      await auth.refreshMe();
    } on ApiException {
      message = ShipperAccountStrings.reloadFailed; // đã lưu; chỉ hồ sơ hiển thị còn cũ
    }
    if (!session.isCurrent(origin)) return;
    messenger.showSnackBar(SnackBar(content: Text(message)));
  }, onApiError: (e) => e.code == ApiException.sessionChanged);

  @override
  Widget build(BuildContext context) {
    // Avatar đổi xong thì authController cập nhật → watch để ảnh mới hiện ngay.
    final user = ref.watch(authControllerProvider).value;
    const gap = SizedBox(height: AppSpacing.md);
    return Scaffold(
      appBar: AppBar(title: const Text(ShipperAccountStrings.editProfile)),
      body: user == null
          ? const LoadingView()
          : SafeArea(
              child: Form(
                key: formKey,
                child: ListView(
                  padding: const EdgeInsets.all(AppSpacing.screen),
                  children: [
                    Center(child: AvatarButton(user: user, size: 88)),
                    const SizedBox(height: AppSpacing.sm),
                    Text(
                      ShipperAccountStrings.avatarHint,
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    if (banner != null) ...[FormBanner(banner!), gap],
                    TextFormField(
                      controller: _name,
                      decoration: const InputDecoration(labelText: ShipperAccountStrings.name),
                      textInputAction: TextInputAction.next,
                      textCapitalization: TextCapitalization.words,
                      autofillHints: const [AutofillHints.name],
                      validator: withServer('name', AuthValidators.name),
                    ),
                    gap,
                    TextFormField(
                      controller: _phone,
                      decoration: const InputDecoration(labelText: ShipperAccountStrings.phone),
                      keyboardType: TextInputType.phone,
                      textInputAction: TextInputAction.done,
                      autofillHints: const [AutofillHints.telephoneNumber],
                      onFieldSubmitted: (_) => _submit(),
                      validator: withServer('phone', AuthValidators.phone),
                    ),
                    gap,
                    BirthDateField(
                      key: const Key('shipper-birth-date'),
                      initialValue: _birthDate,
                      label: ShipperAccountStrings.birthDate,
                      emptyText: ShipperAccountStrings.notUpdated,
                      clearLabel: ShipperAccountStrings.clearBirthDate,
                      onChanged: (d) => _birthDate = d,
                      validator: (_) => withServer('birth_date', (_) => null)(null),
                    ),
                    gap,
                    TextFormField(
                      initialValue: user.email,
                      readOnly: true,
                      enabled: false,
                      decoration: const InputDecoration(labelText: ShipperAccountStrings.email),
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    SubmitButton(label: ShipperAccountStrings.save, loading: submitting, onPressed: _submit),
                  ],
                ),
              ),
            ),
    );
  }
}
