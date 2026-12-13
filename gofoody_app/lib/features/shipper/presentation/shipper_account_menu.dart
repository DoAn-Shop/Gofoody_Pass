import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../auth/application/auth_controller.dart';
import '../../auth/auth_strings.dart';
import '../../auth/application/account_switch.dart';
import '../../auth/presentation/accounts_screen.dart';
import '../../auth/presentation/logout_button.dart';
import '../shipper_strings.dart';

/// Ảnh đại diện chỉ hiển thị (header, hồ sơ); không có ảnh/ảnh lỗi → chữ cái đầu của tên.
class ShipperAvatar extends StatelessWidget {
  const ShipperAvatar({super.key, required this.name, required this.url, this.radius = 18});

  final String name;
  final String? url;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final trimmed = name.trim();
    return ExcludeSemantics(
      child: CircleAvatar(
        radius: radius,
        backgroundColor: scheme.primaryContainer,
        foregroundImage: url == null ? null : CachedNetworkImageProvider(url!),
        onForegroundImageError: url == null ? null : (_, _) {},
        child: Text(
          trimmed.isEmpty ? '?' : trimmed.characters.first.toUpperCase(),
          style: TextStyle(color: scheme.onPrimaryContainer, fontSize: radius * 0.9, fontWeight: FontWeight.w600),
        ),
      ),
    );
  }
}

/// Tiêu đề AppBar shipper: avatar + tên + vai trò; đăng xuất nằm trong menu, không trên AppBar.
class ShipperAccountTitle extends ConsumerWidget {
  const ShipperAccountTitle({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).value;
    final text = Theme.of(context).textTheme;
    if (user == null) return const Text(AuthStrings.shipperTitle);
    return Row(
      children: [
        ShipperAvatar(name: user.name, url: user.avatarUrl),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(user.name, style: text.titleMedium, maxLines: 1, overflow: TextOverflow.ellipsis),
              Text(
                ShipperAccountStrings.role,
                style: text.bodySmall?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

enum _MenuItem {
  profile(Icons.person_outline, ShipperAccountStrings.profile, ShipperRoutes.profile),
  edit(Icons.edit_outlined, ShipperAccountStrings.editProfile, ShipperRoutes.profileEdit),
  settings(Icons.settings_outlined, ShipperAccountStrings.settings, ShipperRoutes.settings),
  help(Icons.help_outline, ShipperAccountStrings.help, ShipperRoutes.help),
  switchAccount(Icons.switch_account_outlined, ShipperAccountStrings.switchAccount, null), // ẩn khi cờ đổi tài khoản tắt
  logout(Icons.logout, ShipperAccountStrings.logout, null);

  const _MenuItem(this.icon, this.label, this.route);
  final IconData icon;
  final String label;
  final String? route;
}

/// Nút hamburger bên phải AppBar: menu đóng trước rồi mới điều hướng / hỏi xác nhận đăng xuất.
class ShipperMenuButton extends ConsumerWidget {
  const ShipperMenuButton({super.key});

  Future<void> _open(BuildContext context, WidgetRef ref) async {
    final switching = ref.read(accountSwitchingEnabledProvider);
    final item = await showModalBottomSheet<_MenuItem>(
      context: context,
      showDragHandle: true,
      // Mặc định sheet chỉ cao 9/16 màn hình → máy 640dp tràn 17px; cao theo nội dung, thiếu chỗ thì cuộn.
      isScrollControlled: true,
      builder: (sheet) => SafeArea(
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (final i in _MenuItem.values)
                if (i != _MenuItem.switchAccount || switching) ...[
                if (i == _MenuItem.switchAccount || (i == _MenuItem.logout && !switching)) const Divider(height: 1),
                ListTile(
                  leading: Icon(i.icon),
                  title: Text(i.label),
                  onTap: () => Navigator.pop(sheet, i),
                ),
              ],
            ],
          ),
        ),
      ),
    );
    if (item == null || !context.mounted) return;
    if (item.route != null) {
      context.push(item.route!);
    } else if (item == _MenuItem.switchAccount) {
      await showAccountSwitcher(context);
    } else {
      await confirmLogout(context, ref);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) => IconButton(
        tooltip: ShipperAccountStrings.menu,
        icon: const Icon(Icons.menu),
        onPressed: () => _open(context, ref),
      );
}
