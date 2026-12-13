import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../widgets/app_snack_bar.dart';
import '../widgets/choice_dialog.dart';
import 'app_strings.dart';
import 'locale_controller.dart';

/// Bộ chọn Tiếng Việt/English cho Customer và khách – cùng kiểu hộp thoại với bộ chọn giao diện.
/// Gắn ở Tôi (`LanguageTile`) và AppBar Đăng nhập (`LanguageButton`, cho khách); không gắn cho Shipper.
/// Không cần đăng nhập hay mạng: lưu trên máy, áp ngay; đồng bộ server do `localeSyncProvider` lo ở nền.
Future<void> showLanguageDialog(BuildContext context, WidgetRef ref) async {
  final current = ref.read(customerLanguageProvider);
  // Lấy trước `await`: widget gọi có thể bị gỡ khi hộp thoại đang mở.
  final controller = ref.read(localeControllerProvider.notifier);
  final messenger = ScaffoldMessenger.maybeOf(context);
  final picked = await showChoiceDialog<String>(
    context: context,
    title: AppStrings.languageTitle.of(context),
    current: current,
    options: [
      for (final lang in supportedLanguages) (value: lang, label: AppStrings.languageNames[lang]!, icon: null),
    ],
  );
  if (picked == null) return;
  if (!await controller.set(picked) && messenger != null && messenger.mounted) {
    messenger.showAppSnackBar(SnackBar(content: Text(AppStrings.languageSaveFailed.of(messenger.context))));
  }
}

/// Dòng trong danh sách cài đặt (màn Tôi).
class LanguageTile extends ConsumerWidget {
  const LanguageTile({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => ListTile(
        leading: const Icon(Icons.translate),
        title: Text(AppStrings.languageTitle.of(context)),
        subtitle: Text(AppStrings.languageNames[ref.watch(customerLanguageProvider)]!),
        onTap: () => showLanguageDialog(context, ref),
      );
}

/// Nút trên AppBar Đăng nhập: khách đổi ngôn ngữ không cần đăng nhập.
class LanguageButton extends ConsumerWidget {
  const LanguageButton({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => IconButton(
        tooltip: AppStrings.languageTitle.of(context),
        icon: const Icon(Icons.translate),
        onPressed: () => showLanguageDialog(context, ref),
      );
}
