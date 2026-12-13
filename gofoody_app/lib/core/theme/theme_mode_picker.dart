import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../l10n/tr.dart';
import '../widgets/app_snack_bar.dart';
import '../widgets/choice_dialog.dart';
import '../l10n/app_strings.dart';
import 'theme_mode_controller.dart';

/// Bộ chọn Sáng/Tối/Theo hệ thống dùng chung, gắn ở đúng 3 nơi:
/// Tôi (`ThemeModeTile`), AppBar Shipper và AppBar Đăng nhập (`ThemeModeButton`).
String themeModeLabel(BuildContext context, ThemeMode mode) => switch (mode) {
      ThemeMode.light => AppStrings.themeLight,
      ThemeMode.dark => AppStrings.themeDark,
      ThemeMode.system => AppStrings.themeSystem,
    }.of(context);

/// Mở hộp chọn; lưu lỗi → SnackBar báo lỗi, giao diện giữ chế độ cũ.
Future<void> showThemeModeDialog(BuildContext context, WidgetRef ref) async {
  final current = ref.read(themeModeControllerProvider);
  // Lấy trước `await`: widget gọi có thể bị gỡ khi hộp thoại đang mở.
  final controller = ref.read(themeModeControllerProvider.notifier);
  final messenger = ScaffoldMessenger.maybeOf(context);
  final lang = AppLanguage.of(context); // lấy trước await
  final picked = await showChoiceDialog<ThemeMode>(
    context: context,
    title: AppStrings.themeTitle.of(context),
    current: current,
    options: [
      (value: ThemeMode.light, label: themeModeLabel(context, ThemeMode.light), icon: Icons.light_mode_outlined),
      (value: ThemeMode.dark, label: themeModeLabel(context, ThemeMode.dark), icon: Icons.dark_mode_outlined),
      (value: ThemeMode.system, label: themeModeLabel(context, ThemeMode.system), icon: Icons.settings_suggest_outlined),
    ],
  );
  if (picked == null) return;
  final saved = await controller.set(picked);
  if (!saved && messenger != null) {
    messenger.showAppSnackBar(SnackBar(content: Text(AppStrings.themeSaveFailed.ofLanguage(lang))));
  }
}

/// Dòng trong danh sách cài đặt (màn Tôi).
class ThemeModeTile extends ConsumerWidget {
  const ThemeModeTile({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final mode = ref.watch(themeModeControllerProvider);
    return ListTile(
      leading: const Icon(Icons.brightness_6_outlined),
      title: Text(AppStrings.themeTitle.of(context)),
      subtitle: Text(themeModeLabel(context, mode)),
      onTap: () => showThemeModeDialog(context, ref),
    );
  }
}

/// Nút trên AppBar (Shipper, Đăng nhập).
class ThemeModeButton extends ConsumerWidget {
  const ThemeModeButton({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => IconButton(
        tooltip: AppStrings.themeTitle.of(context),
        icon: const Icon(Icons.brightness_6_outlined),
        onPressed: () => showThemeModeDialog(context, ref),
      );
}
