import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/theme/app_theme.dart';
import '../account_strings.dart';
import '../application/auth_controller.dart';
import '../auth_strings.dart';

/// Hỏi xác nhận rồi đăng xuất (nút tab Tôi, menu shipper). Dọn phiên chỉ ở [AuthController.logout].
/// Dọn trên máy chưa xong → báo, không im lặng như thành công. Server chưa xác nhận thu hồi (mất
/// mạng/quá hạn) → báo riêng khi có kết quả; xác nhận được thì không báo gì thêm.
Future<void> confirmLogout(BuildContext context, WidgetRef ref) async {
  final messenger = ScaffoldMessenger.maybeOf(context); // gốc app: còn sống sau khi điều hướng về khách
  final incomplete = AuthStrings.logoutIncomplete.of(context);
  final language = AppLanguage.of(context);
  if (!await showLogoutSheet(context)) return;
  final result = await ref.read(authControllerProvider.notifier).logout();
  if (!result.localComplete) messenger?.showSnackBar(SnackBar(content: Text(incomplete)));
  reportServerRevocation([result.server], messenger, language);
}

/// Chỉ báo khi CÓ phiên chưa được server xác nhận thu hồi (không chặn đăng xuất, không báo thành công giả).
void reportServerRevocation(
  Iterable<Future<ServerRevocation>> servers,
  ScaffoldMessengerState? messenger,
  String language,
) {
  Future.wait(servers).then((all) {
    if (!all.contains(ServerRevocation.unconfirmed)) return;
    messenger?.showSnackBar(SnackBar(content: Text(AccountStrings.serverUnconfirmed.ofLanguage(language))));
  });
}

/// Sheet xác nhận đăng xuất dùng chung Customer + Shipper:
/// câu hỏi ở trên, đường kẻ mảnh, dòng "Đăng xuất" chữ đỏ, khoảng ngăn nhẹ, dòng "Hủy" dưới cùng.
/// Không icon cảnh báo, không nút viên thuốc, không "Chuyển tài khoản" (không có đa tài khoản).
/// Trả true chỉ khi bấm Đăng xuất; Hủy / vuốt xuống / Back → false. Bấm đúp chỉ đóng sheet một lần.
Future<bool> showLogoutSheet(BuildContext context) async {
  var closed = false; // ngoài builder: rebuild không reset; chặn pop lần 2 làm đóng nhầm route bên dưới
  final ok = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true, // chữ lớn / màn thấp: cao theo nội dung, thiếu chỗ thì cuộn
    builder: (sheet) {
      final theme = Theme.of(sheet);
      final scheme = theme.colorScheme;
      void close(bool value) {
        if (closed) return;
        closed = true;
        Navigator.pop(sheet, value);
      }

      Widget action(String label, Color color, bool value, Key key, {FontWeight weight = FontWeight.w600}) => TextButton(
            key: key,
            onPressed: () => close(value),
            style: TextButton.styleFrom(
              foregroundColor: color,
              minimumSize: const Size.fromHeight(52),
              shape: const RoundedRectangleBorder(), // dòng phẳng sát mép, không bo
              textStyle: TextStyle(fontFamily: 'BeVietnamPro', fontSize: 15, fontWeight: weight),
            ),
            child: Text(label, textAlign: TextAlign.center),
          );

      return SafeArea(
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(AppSpacing.lg, AppSpacing.lg, AppSpacing.lg, AppSpacing.screen),
                child: Text(
                  AuthStrings.logoutConfirm.of(sheet),
                  textAlign: TextAlign.center,
                  style: theme.textTheme.bodyLarge?.copyWith(color: scheme.onSurface),
                ),
              ),
              const Divider(height: 1),
              action(AuthStrings.logout.of(sheet), scheme.error, true, const Key('logout-sheet-confirm'),
                  weight: FontWeight.w700),
              ColoredBox(color: scheme.surfaceContainerLow, child: const SizedBox(height: AppSpacing.sm)),
              action(AuthStrings.cancel.of(sheet), scheme.onSurface, false, const Key('logout-sheet-cancel')),
            ],
          ),
        ),
      );
    },
  );
  return ok == true;
}

/// Nút đăng xuất dùng chung (tab Tôi): hỏi xác nhận trước khi đăng xuất.
class LogoutButton extends ConsumerWidget {
  const LogoutButton({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => OutlinedButton.icon(
    onPressed: () => confirmLogout(context, ref),
    icon: const Icon(Icons.logout),
    label: Text(AuthStrings.logout.of(context)),
  );
}
