import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/l10n/language_picker.dart';
import '../../../core/theme/theme_mode_picker.dart';
import '../../../core/widgets/state_views.dart';
import '../../address/address_strings.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/auth_strings.dart';
import '../../auth/data/app_user.dart';
import '../../auth/presentation/accounts_screen.dart';
import '../../auth/presentation/logout_button.dart';
import '../../catalog/catalog_routes.dart';
import '../../catalog/catalog_strings.dart';
import '../../community/community_strings.dart';
import '../../minigame/minigame_strings.dart';
import '../../orders/orders_strings.dart';
import '../../support_chat/support_chat_strings.dart';
import '../../support_requests/support_requests_strings.dart';
import '../../notifications/notifications_strings.dart';
import '../me_strings.dart';
import 'avatar_button.dart';
import 'membership_screen.dart';

/// Tab "Tôi": header tài khoản, các nhóm menu, đăng xuất tách riêng ở cuối.
class MeScreen extends ConsumerWidget {
  const MeScreen({super.key});

  Future<void> _refresh(BuildContext context, WidgetRef ref) async {
    try {
      await ref.read(authControllerProvider.notifier).refreshMe();
    } on ApiException catch (e) {
      // 401 đã được interceptor + AuthController xử lý (về đăng nhập).
      if (e.code == 'UNAUTHENTICATED' || !context.mounted) return;
      ScaffoldMessenger.of(context)
          .showAppSnackBar(SnackBar(content: Text(e.messageOf(context))));
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);
    final user = auth.value;
    final customer = user?.role == 'customer';
    return Scaffold(
      appBar: AppBar(title: Text(AuthStrings.meTitle.of(context))),
      body: user == null
          ? auth.isLoading
              ? const LoadingView()
              : ErrorView(
                  error: auth.error ?? ApiException.parse(),
                  onRetry: () => _refresh(context, ref),
                )
          : RefreshIndicator(
              onRefresh: () => _refresh(context, ref),
              child: ListView(
                padding: const EdgeInsets.only(bottom: AppSpacing.lg),
                children: [
                  _MeHeader(user: user),
                  if (customer)
                    const Padding(
                      padding: EdgeInsets.symmetric(horizontal: AppSpacing.screen),
                      child: MembershipCard(), // endpoint chỉ cho customer
                    ),
                  _GroupHeader(MeStrings.groupAccount),
                  _NavTile(
                    key: const Key('me-profile'),
                    icon: Icons.person_outline,
                    title: MeStrings.profileTitle,
                    subtitle: MeStrings.profileSubtitle,
                    route: MeRoutes.profile,
                  ),
                  _NavTile(icon: Icons.location_on_outlined, title: AddressStrings.title, route: AddressRoutes.list),
                  _NavTile(
                    key: const Key('me-password'),
                    icon: Icons.lock_outline,
                    title: MeStrings.changePasswordTitle,
                    route: MeRoutes.password,
                  ),
                  const AccountSwitchTile(), // ẩn khi cờ đổi tài khoản tắt
                  _GroupHeader(MeStrings.groupShopping),
                  _NavTile(icon: Icons.receipt_long_outlined, title: OrderStrings.title, route: OrderRoutes.list),
                  _NavTile(icon: Icons.favorite_border, title: CatalogStrings.favoritesTitle, route: CatalogRoutes.favorites),
                  if (customer) ...[
                    _NavTile(
                      key: const Key('me-minigame'),
                      icon: Icons.videogame_asset_outlined,
                      title: MinigameStrings.title,
                      subtitle: MinigameStrings.menuSubtitle,
                      route: MinigameRoutes.hub,
                    ),
                    _NavTile(
                      key: const Key('me-my-posts'), // chỉ khách hàng đăng bài
                      icon: Icons.edit_note,
                      title: CommunityStrings.mine,
                      subtitle: CommunityStrings.mineSubtitle,
                      route: CommunityRoutes.mine,
                    ),
                    // Endpoint token/Rules, yêu cầu hỗ trợ và thông báo chỉ cho customer.
                    _GroupHeader(MeStrings.groupSupport),
                    _NavTile(icon: Icons.support_agent_outlined, title: SupportChatStrings.title, route: SupportChatRoutes.chat),
                    _NavTile(icon: Icons.assignment_outlined, title: SupportRequestStrings.title, route: SupportRequestRoutes.list),
                    _NavTile(
                      key: const Key('me-notifications'),
                      icon: Icons.notifications_none,
                      title: NotificationStrings.title,
                      route: NotificationRoutes.list,
                    ),
                  ],
                  _GroupHeader(MeStrings.groupSettings),
                  const LanguageTile(),
                  const ThemeModeTile(),
                  const SizedBox(height: AppSpacing.lg),
                  const Padding(
                    padding: EdgeInsets.symmetric(horizontal: AppSpacing.screen),
                    child: LogoutButton(),
                  ),
                ],
              ),
            ),
    );
  }
}

/// Header: avatar (fallback chữ cái đầu), tên, loại khách và email chỉ đọc (không điều hướng).
class _MeHeader extends StatelessWidget {
  const _MeHeader({required this.user});

  final AppUser user;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final muted = Theme.of(context).colorScheme.onSurfaceVariant;
    final type = AuthStrings.customerTypes[user.customerType]?.of(context);
    return Padding(
      padding: const EdgeInsets.all(AppSpacing.screen),
      child: Row(
        children: [
          AvatarButton(user: user, size: 64),
          const SizedBox(width: AppSpacing.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(user.name, style: text.titleLarge, maxLines: 2, overflow: TextOverflow.ellipsis),
                if (type != null) Text(type, style: text.bodyMedium?.copyWith(color: muted)),
                Text(user.email, style: text.bodySmall?.copyWith(color: muted), maxLines: 1, overflow: TextOverflow.ellipsis),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _GroupHeader extends StatelessWidget {
  const _GroupHeader(this.label);

  final Tr label;

  @override
  Widget build(BuildContext context) => Semantics(
        header: true,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.lg, AppSpacing.screen, AppSpacing.xs),
          child: Text(
            label.of(context),
            style: Theme.of(context).textTheme.titleSmall?.copyWith(color: Theme.of(context).colorScheme.primary),
          ),
        ),
      );
}

/// Mục điều hướng: có mũi tên, mở route bằng push (giữ thanh dưới khi route nằm trong nhánh Tôi).
class _NavTile extends StatelessWidget {
  const _NavTile({super.key, required this.icon, required this.title, required this.route, this.subtitle});

  final IconData icon;
  final Tr title;
  final Tr? subtitle;
  final String route;

  @override
  Widget build(BuildContext context) => ListTile(
        leading: Icon(icon),
        title: Text(title.of(context)),
        subtitle: subtitle == null ? null : Text(subtitle!.of(context)),
        trailing: const Icon(Icons.chevron_right),
        onTap: () => context.push(route),
      );
}
