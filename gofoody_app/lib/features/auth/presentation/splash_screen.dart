import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/widgets/brand_mark.dart';
import '../../../core/widgets/state_views.dart';
import '../application/auth_controller.dart';
import '../auth_strings.dart';

/// Chờ `/me` lúc mở app. Lỗi mạng/timeout → giữ token, cho bấm "Thử lại".
/// Có kết quả thì router tự chuyển đi – không hẹn giờ, không kéo dài để xem logo.
class SplashScreen extends ConsumerWidget {
  const SplashScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);
    if (auth.hasError && !auth.isLoading) {
      return Scaffold(
        body: SafeArea(
          child: ErrorView(
            error: auth.error!,
            onRetry: () => ref.invalidate(authControllerProvider),
          ),
        ),
      );
    }
    return const Scaffold(body: _BrandedLoading());
  }
}

/// Dấu nhận diện nằm đúng tâm màn hình (hai phần trên/dưới cùng flex) để trùng vị trí
/// splash native (`gravity=center`), tránh giật hình khi Flutter vẽ khung đầu tiên.
class _BrandedLoading extends StatelessWidget {
  const _BrandedLoading();

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    return Stack(
      fit: StackFit.expand,
      children: [
        Column(
          children: [
            const Spacer(),
            const BrandMark(),
            Expanded(
              // Màn rất thấp (ngang, chữ phóng to) thì cắt gọn thay vì tràn.
              child: SingleChildScrollView(
                physics: const NeverScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(24, 8, 24, 72),
                child: Column(
                  children: [
                    Semantics(
                      header: true,
                      child: Text(
                        AppStrings.appName,
                        style: theme.textTheme.headlineMedium?.copyWith(
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.5,
                          color: scheme.secondary,
                        ),
                      ),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      AuthStrings.splashTagline.of(context),
                      textAlign: TextAlign.center,
                      style: theme.textTheme.bodyMedium?.copyWith(color: scheme.onSurfaceVariant),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
        SafeArea(
          child: Align(
            alignment: Alignment.bottomCenter,
            child: Padding(
              padding: const EdgeInsets.only(bottom: 32),
              child: Semantics(
                label: AuthStrings.splashLoading.of(context),
                child: SizedBox.square(
                  dimension: 20,
                  child: CircularProgressIndicator(strokeWidth: 2, color: scheme.primary),
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}
