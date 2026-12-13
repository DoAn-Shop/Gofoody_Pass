import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'app.dart';
import 'core/config/env.dart';
import 'core/l10n/locale_controller.dart';
import 'core/storage/token_storage.dart';
import 'core/theme/theme_mode_controller.dart';
import 'features/onboarding/application/onboarding_controller.dart';

Future<void> main() async {
  if (Env.apiBaseUrl.isEmpty) {
    throw StateError('Thiếu API_BASE_URL: chạy `flutter run --dart-define-from-file=env/dev.json`.');
  }
  WidgetsFlutterBinding.ensureInitialized();
  // Đọc chế độ giao diện trước khung hình đầu để không nháy sáng → tối; lỗi/chậm → Sáng.
  // Dùng chung instance để controller nhận được kết quả đọc muộn (lateRead) khi quá hạn chờ.
  final themeStorage = ThemeModeStorage();
  final themeMode = await themeStorage.read();
  // Đọc lựa chọn ngôn ngữ trước khung hình đầu (không nháy vi → en); lỗi/chậm → chưa chọn = vi.
  final localeStorage = LocaleStorage();
  final localeChoice = await localeStorage.read();
  // Cờ đã xem giới thiệu (máy đang giữ token coi như đã xem); lỗi/chậm → đã xem.
  final tokens = TokenStorage();
  final onboardingStorage = OnboardingStorage();
  final onboardingDone = await readOnboardingDone(onboardingStorage, tokens);
  runApp(ProviderScope(
    overrides: [
      tokenStorageProvider.overrideWithValue(tokens),
      onboardingStorageProvider.overrideWithValue(onboardingStorage),
      initialOnboardingDoneProvider.overrideWithValue(onboardingDone),
      localeStorageProvider.overrideWithValue(localeStorage),
      initialLocaleChoiceProvider.overrideWithValue(localeChoice),
      themeModeStorageProvider.overrideWithValue(themeStorage),
      initialThemeModeProvider.overrideWithValue(themeMode),
    ],
    child: const GoFoodyApp(),
  ));
}
