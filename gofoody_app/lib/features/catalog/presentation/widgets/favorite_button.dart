import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/l10n/app_strings.dart';
import '../../../../core/network/api_exception.dart';
import '../../../../core/session/session_coordinator.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../auth/application/auth_redirect.dart';
import '../../application/catalog_providers.dart';
import '../../application/favorite_controller.dart';
import '../../catalog_strings.dart';
import '../../data/product.dart';

/// Nút tim trên thẻ SP và màn chi tiết. Khách → đăng nhập rồi quay lại màn đang xem.
class FavoriteButton extends ConsumerWidget {
  const FavoriteButton({super.key, required this.product, this.onImage = false});

  final Product product;

  /// Đặt trên ảnh (thẻ SP) → không nền. Ảnh SP đa số nền trắng nên tim viền màu mực (ink) / tim đỏ,
  /// kèm quầng sáng mảnh trên chính icon để vẫn thấy trên ảnh tối; cặp màu cố định vì nền là ảnh, không theo chế độ.
  final bool onImage;

  @visibleForTesting
  static const onImageHalo = Color(0xE6FFFFFF);
  static const _onImageShadows = [Shadow(color: onImageHalo, blurRadius: 3)];

  Future<void> _onPressed(BuildContext context, WidgetRef ref, SessionTicket origin) async {
    if (ref.read(viewerIdProvider) == null) {
      final from = GoRouterState.of(context).uri.toString();
      context.push(Uri(path: AuthRoutes.login, queryParameters: {'from': from}).toString());
      return;
    }
    final lang = AppLanguage.of(context); // lấy trước await
    String message;
    try {
      await ref.read(favoriteControllerProvider.notifier).toggle(product, origin: origin);
      return;
    } on ApiException catch (e) {
      if (e.code == 'UNAUTHENTICATED') return; // interceptor đã xử lý
      if (e.code == ApiException.sessionChanged) return; // tim của phiên trước, không báo lỗi chung
      message = e.messageIn(lang);
    } catch (_) {
      message = AppStrings.unknownError.ofLanguage(lang); // controller đã trả tim về như cũ
    }
    if (!context.mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    ref.watch(favoriteControllerProvider);
    // Vé của phiên lúc dựng (dựng lại khi thế hệ đổi); lần bấm trên nút dựng ở phiên cũ bị từ chối.
    ref.watch(sessionContextProvider.select((s) => s.generation));
    final origin = ref.read(sessionCoordinatorProvider).captureTicket();
    final on = ref.read(favoriteControllerProvider.notifier).isFavorite(product);
    return IconButton(
      onPressed: () => _onPressed(context, ref, origin),
      tooltip: on ? CatalogStrings.unfavorite.of(context) : CatalogStrings.favorite.of(context),
      isSelected: on,
      // Trên ảnh: màu cố định (nền là ảnh, không phải surface) + bóng trên chính icon; ngoài ảnh giữ màu theme.
      icon: onImage
          ? const Icon(Icons.favorite_border, color: AppColors.ink, shadows: _onImageShadows)
          : const Icon(Icons.favorite_border),
      selectedIcon: Icon(Icons.favorite, color: AppColors.tomato, shadows: onImage ? _onImageShadows : null), // ≥ 3:1 sáng/tối
    );
  }
}
