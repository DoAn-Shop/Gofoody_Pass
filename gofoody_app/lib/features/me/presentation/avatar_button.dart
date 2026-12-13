import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../auth/data/app_user.dart';
import '../application/avatar_controller.dart';
import '../me_strings.dart';

/// Avatar + huy hiệu máy ảnh; dùng chung tab Tôi + Shipper; chạm để chọn Thư viện/Chụp ảnh.
class AvatarButton extends ConsumerWidget {
  const AvatarButton({super.key, required this.user, this.size = 56});

  final AppUser user;

  final double size;

  // shortcut: chưa gọi ImagePicker.retrieveLostData(); Android hủy app lúc đang chụp thì mất ảnh, thêm khi gặp trên máy thật.
  Future<void> _change(BuildContext context, WidgetRef ref) async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      builder: (sheet) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.photo_library_outlined),
              title: Text(MeStrings.fromGallery.of(sheet)),
              onTap: () => Navigator.pop(sheet, ImageSource.gallery),
            ),
            ListTile(
              leading: const Icon(Icons.photo_camera_outlined),
              title: Text(MeStrings.fromCamera.of(sheet)),
              onTap: () => Navigator.pop(sheet, ImageSource.camera),
            ),
          ],
        ),
      ),
    );
    if (source == null || !context.mounted) return;
    final messenger = ScaffoldMessenger.of(context);
    final lang = AppLanguage.of(context); // lấy trước await
    final XFile? file;
    try {
      file = await ref.read(avatarPickerProvider)(source);
    } on Exception {
      messenger.showAppSnackBar(SnackBar(content: Text(MeStrings.pickerFailed.ofLanguage(lang))));
      return;
    }
    if (file == null) return;
    String message;
    try {
      final outcome = await ref.read(avatarControllerProvider.notifier).upload(file);
      if (outcome == null) return;
      message = outcome == AvatarOutcome.updated ? MeStrings.avatarUpdated.ofLanguage(lang) : MeStrings.avatarUnconfirmed.ofLanguage(lang);
    } on ApiException catch (e) {
      if (e.code == 'UNAUTHENTICATED') return; // interceptor + AuthController đưa về đăng nhập
      if (e.code == ApiException.sessionChanged) return; // ảnh của phiên trước, không báo lỗi chung
      message = e.fieldError('avatar') ?? e.messageIn(lang);
    }
    messenger.showAppSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final uploading = ref.watch(avatarControllerProvider);
    final name = user.name.trim();
    final scheme = Theme.of(context).colorScheme;
    final fallback = ColoredBox(
      color: scheme.surfaceContainerLow,
      // Chữ cái trang trí: không gộp vào nhãn "Đổi ảnh đại diện".
      child: ExcludeSemantics(
        child: Center(
          child: Text(
            name.isEmpty ? '?' : name.characters.first.toUpperCase(),
            style: TextStyle(color: scheme.primary, fontSize: 22, fontWeight: FontWeight.w600),
          ),
        ),
      ),
    );
    final url = user.avatarUrl;
    return Semantics(
      container: true, // nút riêng, không gộp vào nhãn tên của ListTile
      button: true,
      enabled: !uploading,
      label: MeStrings.changeAvatar.of(context),
      child: InkWell(
        customBorder: const CircleBorder(),
        onTap: uploading ? null : () => _change(context, ref),
        child: SizedBox.square(
          dimension: size,
          child: Stack(
            children: [
              ClipOval(
                child: SizedBox.square(
                  dimension: size,
                  child: url == null
                      ? fallback
                      : CachedNetworkImage(
                          imageUrl: url,
                          fit: BoxFit.cover,
                          placeholder: (_, _) => fallback,
                          errorWidget: (_, _, _) => fallback,
                        ),
                ),
              ),
              if (uploading)
                const Positioned.fill(
                  child: Center(child: CircularProgressIndicator(strokeWidth: 2)),
                )
              else
                Positioned(
                  right: 0,
                  bottom: 0,
                  child: CircleAvatar(
                    radius: 10,
                    backgroundColor: scheme.primary,
                    child: Icon(Icons.photo_camera, size: 12, color: scheme.onPrimary),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
