import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/auth_strings.dart';
import '../../auth/presentation/auth_form.dart';
import '../../auth/presentation/auth_validators.dart';
import '../data/me_repository.dart';
import '../me_strings.dart';
import 'avatar_button.dart';
import 'birth_date_field.dart';

/// `/me/profile`: khách sửa họ tên/SĐT/ngày sinh/địa chỉ cá nhân; email chỉ đọc. Dùng `PUT /me` có sẵn.
class ProfileEditScreen extends ConsumerStatefulWidget {
  const ProfileEditScreen({super.key});

  @override
  ConsumerState<ProfileEditScreen> createState() => _ProfileEditScreenState();
}

class _ProfileEditScreenState extends ConsumerState<ProfileEditScreen> with AuthFormMixin {
  late final _user = ref.read(authControllerProvider).value;
  late final _name = TextEditingController(text: _user?.name);
  late final _phone = TextEditingController(text: _user?.phone);
  late final _address = TextEditingController(text: _user?.personalAddress);
  late DateTime? _birthDate = _user?.birthDate;

  // Tài khoản cũ có thể chưa có SĐT (AppUser.phone nullable): để trống thì không bắt buộc, không gửi.
  bool get _phoneOptional => _user?.phone == null;

  /// Form điền sẵn hồ sơ của phiên mở màn → lưu bằng vé phiên đó (phiên đổi → chặn trước khi gửi,
  /// không đóng màn/báo theo kết quả ở phiên mới).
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
    _address.dispose();
    super.dispose();
  }

  Tr? _validatePhone(String? v) =>
      _phoneOptional && (v ?? '').trim().isEmpty ? null : AuthValidators.phone(v);

  Future<void> _submit() => submit(() async {
        final phone = _phone.text.trim();
        final session = ref.read(sessionCoordinatorProvider);
        final origin = await _origin;
        await ref.read(meRepositoryProvider).updateProfile(
              name: _name.text.trim(),
              phone: phone.isEmpty ? null : phone,
              birthDate: _birthDate,
              personalAddress: _address.text.trim(), // "" → backend lưu null (xóa)
              ticket: origin,
            );
        if (!mounted || !session.isCurrent(origin)) return;
        final auth = ref.read(authControllerProvider.notifier);
        final messenger = ScaffoldMessenger.of(context);
        final lang = AppLanguage.of(context);
        // Pop trước rồi mới refreshMe: refreshListenable của go_router dựng lại location cũ nếu chạy trước.
        context.pop();
        await WidgetsBinding.instance.endOfFrame;
        var message = MeStrings.profileSaved;
        try {
          await auth.refreshMe();
        } on ApiException {
          message = MeStrings.profileReloadFailed; // đã lưu; chỉ hồ sơ hiển thị còn cũ
        }
        if (!session.isCurrent(origin)) return;
        messenger.showAppSnackBar(SnackBar(content: Text(message.ofLanguage(lang))));
      }, onApiError: (e) => e.code == ApiException.sessionChanged);

  @override
  Widget build(BuildContext context) {
    // Đổi avatar xong authController cập nhật → watch để ảnh mới hiện ngay.
    final user = ref.watch(authControllerProvider).value;
    const gap = SizedBox(height: AppSpacing.md);
    return Scaffold(
      appBar: AppBar(title: Text(MeStrings.editProfileTitle.of(context))),
      body: user == null
          ? const LoadingView()
          : SafeArea(
              child: Form(
                key: formKey,
                child: ListView(
                  padding: const EdgeInsets.all(AppSpacing.screen),
                  children: [
                    Center(child: AvatarButton(user: user, size: 88)),
                    const SizedBox(height: AppSpacing.lg),
                    if (banner != null) ...[FormBanner(banner!), gap],
                    TextFormField(
                      key: const Key('profile-name'),
                      controller: _name,
                      decoration: InputDecoration(labelText: AuthStrings.name.of(context)),
                      textInputAction: TextInputAction.next,
                      textCapitalization: TextCapitalization.words,
                      autofillHints: const [AutofillHints.name],
                      validator: withServer('name', AuthValidators.name),
                    ),
                    gap,
                    TextFormField(
                      key: const Key('profile-phone'),
                      controller: _phone,
                      decoration: InputDecoration(labelText: AuthStrings.phone.of(context)),
                      keyboardType: TextInputType.phone,
                      textInputAction: TextInputAction.next,
                      autofillHints: const [AutofillHints.telephoneNumber],
                      validator: withServer('phone', _validatePhone),
                    ),
                    gap,
                    BirthDateField(
                      key: const Key('profile-birth-date'),
                      initialValue: _birthDate,
                      label: MeStrings.birthDate.of(context),
                      emptyText: MeStrings.notSet.of(context),
                      clearLabel: MeStrings.clearBirthDate.of(context),
                      onChanged: (d) => _birthDate = d,
                      validator: (_) => withServer('birth_date', (_) => null)(null),
                    ),
                    gap,
                    TextFormField(
                      key: const Key('profile-personal-address'),
                      controller: _address,
                      decoration: InputDecoration(
                        labelText: MeStrings.personalAddress.of(context),
                      ),
                      minLines: 2,
                      maxLines: 4,
                      maxLength: 255,
                      keyboardType: TextInputType.multiline,
                      textCapitalization: TextCapitalization.sentences,
                      autofillHints: const [AutofillHints.fullStreetAddress],
                      validator: withServer('personal_address', (_) => null),
                    ),
                    gap,
                    TextFormField(
                      initialValue: user.email,
                      readOnly: true,
                      enabled: false,
                      decoration: InputDecoration(
                        labelText: AuthStrings.email.of(context),
                      ),
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    SubmitButton(label: MeStrings.save.of(context), loading: submitting, onPressed: _submit),
                  ],
                ),
              ),
            ),
    );
  }
}
