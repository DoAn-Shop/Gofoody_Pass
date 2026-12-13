import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'core/l10n/app_strings.dart';
import 'core/l10n/locale_controller.dart';
import 'core/l10n/tr.dart';
import 'core/router/app_router.dart';
import 'core/session/firebase_identity.dart';
import 'core/theme/app_theme.dart';
import 'core/theme/theme_mode_controller.dart';
import 'features/auth/application/account_switch.dart';
import 'features/auth/application/auth_controller.dart';
import 'features/auth/application/auth_redirect.dart' show AuthRoutes;
import 'features/auth/auth_strings.dart';
import 'features/notifications/application/notification_providers.dart';
import 'features/notifications/application/push_controller.dart';
import 'features/notifications/notifications_strings.dart';
import 'features/orders/orders_strings.dart';

final _messengerKey = GlobalKey<ScaffoldMessengerState>();

class GoFoodyApp extends ConsumerWidget {
  const GoFoodyApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    ref.watch(pushControllerProvider);
    // Tạo ngay khi app chạy (không đợi mở chat) để dọn danh tính Firebase còn lưu và theo dõi mọi lần đổi phiên.
    ref.watch(firebaseIdentityProvider);
    ref.watch(localeSyncProvider);
    // Cổng chuyển phiên thật chỉ được nối khi cờ đổi tài khoản bật.
    ref.watch(accountTransitionBindingProvider);
    // Chạm push: PushController chỉ đặt đơn chờ khi khách đang đăng nhập đúng là người nhận.
    void openPending() {
      final id = ref.read(pendingPushOrderProvider);
      final auth = ref.read(authControllerProvider);
      if (id == null || !auth.hasValue) return;
      ref.read(pendingPushOrderProvider.notifier).set(null);
      final user = auth.value;
      if (user == null || user.role != 'customer') return;
      WidgetsBinding.instance.addPostFrameCallback((_) => ref.read(routerProvider).go(OrderRoutes.detail(id)));
    }

    ref.listen(pendingPushOrderProvider, (_, _) => openPending());
    // Khách chạm push → màn đăng nhập KHÔNG kèm đường dẫn đơn (không phát lại route riêng cho người khác).
    ref.listen(pushLoginRequestProvider, (_, _) {
      if (ref.read(authControllerProvider).value != null) return;
      WidgetsBinding.instance.addPostFrameCallback((_) => ref.read(routerProvider).go(AuthRoutes.login));
    });
    // Tài khoản khác thay chủ điều hướng (router đã dựng lại) → không giữ SnackBar (nút "Xem") hay đơn push
    // đang chờ của tài khoản trước để mở trong tài khoản mới.
    ref.listen(navigationOwnerProvider, (_, _) {
      _messengerKey.currentState?.clearSnackBars();
      ref.read(pendingPushOrderProvider.notifier).set(null);
    });
    ref.listen(foregroundPushProvider, (_, next) {
      if (next == null) return;
      ref.invalidate(unreadCountProvider);
      ref.invalidate(notificationListProvider);
      final lang = ref.read(effectiveLanguageProvider);
      _messengerKey.currentState?.showSnackBar(SnackBar(
        content: Text(NotificationStrings.pushReceived.ofLanguage(lang)),
        action: SnackBarAction(
          label: NotificationStrings.view.ofLanguage(lang),
          onPressed: () => ref.read(pendingPushOrderProvider.notifier).set(next.orderId),
        ),
      ));
    });
    // 401 UNAUTHENTICATED giữa phiên → báo một lần; router tự đưa về đăng nhập nếu cần.
    // Đóng phiên Firebase khi đổi/hết phiên thuộc FirebaseIdentity (theo thế hệ phiên, tuần tự), không ở đây.
    ref.listen(authControllerProvider, (prev, next) {
      openPending();
      final notifier = ref.read(authControllerProvider.notifier);
      if (prev?.value != null &&
          next.hasValue &&
          next.value == null &&
          notifier.sessionExpired) {
        notifier.sessionExpired = false;
        _messengerKey.currentState?.showSnackBar(
          SnackBar(content: Text(AuthStrings.sessionExpired.ofLanguage(ref.read(effectiveLanguageProvider)))),
        );
      }
    });
    final language = ref.watch(effectiveLanguageProvider);
    // Chuỗi `Tr` đọc ngôn ngữ ở đây; bọc ngoài MaterialApp nên hộp thoại, bottom sheet và cả
    // ScaffoldMessenger gốc (`messenger.context` sau await) cũng theo ngôn ngữ đang chọn.
    return AppLanguage(
      language: language,
      child: MaterialApp.router(
      scaffoldMessengerKey: _messengerKey,
      title: AppStrings.appName,
      debugShowCheckedModeBanner: false,
      theme: buildAppTheme(),
      darkTheme: buildAppTheme(brightness: Brightness.dark),
      themeMode: ref.watch(themeModeControllerProvider),
      routerConfig: ref.watch(routerProvider),
      // Customer/khách theo lựa chọn, Shipper luôn vi; router không phụ thuộc ngôn ngữ nên giữ màn hiện tại.
      locale: Locale(language),
      supportedLocales: [for (final l in supportedLanguages) Locale(l)],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      ),
    );
  }
}
