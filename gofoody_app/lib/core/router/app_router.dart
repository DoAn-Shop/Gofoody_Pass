import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'package:latlong2/latlong.dart';

import '../session/session_coordinator.dart';
import '../../features/address/address_strings.dart';
import '../../features/ai/presentation/ai_chat_screen.dart';
import '../../features/address/presentation/address_form_screen.dart';
import '../../features/address/presentation/address_list_screen.dart';
import '../../features/address/presentation/location_picker_screen.dart';
import '../../features/auth/application/auth_controller.dart';
import '../../features/auth/application/auth_redirect.dart';
import '../../features/auth/presentation/forgot_password_screen.dart';
import '../../features/auth/presentation/accounts_screen.dart';
import '../../features/auth/presentation/login_screen.dart';
import '../../features/auth/presentation/register_screen.dart';
import '../../features/auth/presentation/reset_password_screen.dart';
import '../../features/auth/presentation/splash_screen.dart';
import '../../features/cart/presentation/cart_screen.dart';
import '../../features/catalog/catalog_routes.dart';
import '../../features/checkout/checkout_strings.dart';
import '../../features/community/community_strings.dart';
import '../../features/community/presentation/community_feed_screen.dart';
import '../../features/community/presentation/my_posts_screen.dart';
import '../../features/community/presentation/post_detail_screen.dart';
import '../../features/community/presentation/post_form_screen.dart';
import '../../features/checkout/data/order_models.dart';
import '../../features/checkout/presentation/checkout_screen.dart';
import '../../features/checkout/presentation/order_result_screen.dart';
import '../../features/checkout/presentation/sepay_payment_screen.dart';
import '../../features/checkout/presentation/vnpay_payment_screen.dart';
import '../../features/checkout/presentation/vnpay_webview_screen.dart';
import '../../features/catalog/data/product_query.dart';
import '../../features/catalog/presentation/categories_screen.dart';
import '../../features/catalog/presentation/favorites_screen.dart';
import '../../features/catalog/presentation/product_detail_screen.dart';
import '../../features/catalog/presentation/product_list_screen.dart';
import '../../features/home/presentation/home_screen.dart';
import '../../features/me/presentation/change_password_screen.dart';
import '../../features/me/presentation/me_screen.dart';
import '../../features/me/presentation/profile_edit_screen.dart';
import '../../features/me/presentation/membership_screen.dart';
import '../../features/minigame/presentation/ingredient_quiz_screen.dart';
import '../../features/minigame/presentation/lucky_spin_screen.dart';
import '../../features/minigame/presentation/minigame_hub_screen.dart';
import '../../features/minigame/presentation/minigame_rewards_screen.dart';
import '../../features/notifications/notifications_strings.dart';
import '../../features/onboarding/application/onboarding_controller.dart';
import '../../features/onboarding/presentation/onboarding_screen.dart';
import '../../features/notifications/presentation/notifications_screen.dart';
import '../../features/orders/data/order_summary.dart';
import '../../features/orders/order_qr.dart';
import '../../features/orders/presentation/order_detail_screen.dart';
import '../../features/orders/presentation/order_qr_screen.dart';
import '../../features/orders/presentation/orders_screen.dart';
import '../../features/shipper/data/shipper_order.dart';
import '../../features/shipper/presentation/shipper_home_screen.dart';
import '../../features/shipper/presentation/shipper_order_detail_screen.dart';
import '../../features/shipper/presentation/shipper_profile_screen.dart';
import '../../features/shipper/presentation/shipper_settings_screen.dart';
import '../../features/support_chat/presentation/support_chat_screen.dart';
import '../../features/support_requests/presentation/support_request_detail_screen.dart';
import '../../features/support_requests/presentation/support_request_form_screen.dart';
import '../../features/support_requests/presentation/support_requests_screen.dart';
import 'main_shell.dart';

abstract final class AppRoutes {
  static const home = '/home';
  static const categories = '/categories';
  static const ai = '/ai';
  static const cart = '/cart';
  static const me = '/me';
}

/// Route thiếu extra: không hiện gì, về giỏ đúng một lần sau frame đầu (khách thì auth guard chuyển tiếp /login).
class _GoCart extends StatefulWidget {
  const _GoCart();

  @override
  State<_GoCart> createState() => _GoCartState();
}

class _GoCartState extends State<_GoCart> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.go(AppRoutes.cart);
    });
  }

  @override
  Widget build(BuildContext context) => const Scaffold();
}

StatefulShellBranch _tab(String path, Widget screen, {List<RouteBase> routes = const []}) =>
    StatefulShellBranch(
      routes: [GoRoute(path: path, builder: (_, _) => screen, routes: routes)],
    );

/// hoặc A đăng xuất/hết hạn rồi B đăng nhập) → [routerProvider] dựng GoRouter mới: root navigator, mọi nhánh
/// StatefulShellRoute, dialog/bottom sheet trên root, extra của route và lịch sử Back của A đều bị thay; router mới vào
/// từ splash, redirect đưa về Home (customer) / Shipper Home. Chỉ đọc sau khi phiên mới đã ghi (commit) – đổi bị chặn

class NavigationOwner extends Notifier<int> {
  int? _owner;
  late SessionContext _ownerSession;
  bool _viaGuest = false; // đã qua Khách kể từ phiên chủ: redirect (login?from=) đã thay stack riêng
  bool _carry = false;

  /// Vị trí của router vừa bị thay (routerProvider ghi khi dispose).
  String? lastLocation;

  /// Router mới bắt đầu ở đâu: phiên kết thúc → vị trí cũ (redirect quyết định); tài khoản khác → null (splash, không
  /// phát lại đường dẫn của tài khoản trước).
  String? takeCarry() {
    final l = _carry ? lastLocation : null;
    _carry = false;
    return l;
  }

  @override
  int build() {
    final session = ref.watch(sessionCoordinatorProvider);
    _owner = session.current.accountId;
    _ownerSession = session.current;
    void changed() {
      final now = session.current;
      if (now.phase == SessionPhase.guest || now.phase == SessionPhase.recovery) {
        // Phiên đăng nhập kết thúc (đăng xuất/401/recovery) → router mới TẠI vị trí hiện tại: redirect
        // vẫn đưa về login?from=, nhưng dialog/sheet/stack lồng của thế hệ cũ (kể cả trên trang công khai) bị dỡ.
        final left = _owner != null && !_viaGuest;
        _viaGuest = true;
        if (left) {
          _carry = true;
          state++;
        }
        return;
      }
      final id = now.accountId;
      if (id == null) return; // đang chuyển
      // Cùng tài khoản mà credential mới, không qua Khách (đăng nhập lại/thay credential) = thế hệ mới → dỡ
      // dialog/sheet/stack của thế hệ cũ. Rollback/khôi phục giữ credential → giữ điều hướng.
      final fresh = id != _owner || (!_viaGuest && !now.sameCredential(_ownerSession));
      final had = _owner;
      _owner = id;
      _ownerSession = now;
      _viaGuest = false;
      if (had != null && fresh) {
        _carry = false; // tài khoản/thế hệ mới tiếp quản: về splash, không mang vị trí cũ
        state++;
      }
    }

    session.context.addListener(changed);
    ref.onDispose(() => session.context.removeListener(changed));
    return 0;
  }
}

final navigationOwnerProvider = NotifierProvider<NavigationOwner, int>(NavigationOwner.new);

final routerProvider = Provider<GoRouter>((ref) {
  // Tài khoản khác thay chủ điều hướng → router mới (không giữ màn/dialog/stack riêng của tài khoản trước).
  ref.watch(navigationOwnerProvider);
  final owner = ref.read(navigationOwnerProvider.notifier);
  // Báo go_router chạy lại redirect mỗi khi trạng thái đăng nhập đổi.
  final authChanged = ValueNotifier<int>(0);
  ref.listen(authControllerProvider, (_, _) => authChanged.value++);
  // Bỏ qua/Bắt đầu đổi cờ → redirect thay /onboarding bằng /login.
  ref.listen(onboardingControllerProvider, (_, _) => authChanged.value++);

  final router = GoRouter(
    initialLocation: owner.takeCarry() ?? AuthRoutes.splash,
    refreshListenable: authChanged,
    redirect: (_, state) => authRedirect(
      state.uri,
      ref.read(authControllerProvider),
      onboardingDone: ref.read(onboardingControllerProvider),
    ),
    routes: [
      GoRoute(path: AuthRoutes.splash, builder: (_, _) => const SplashScreen()),
      GoRoute(path: AuthRoutes.onboarding, builder: (_, _) => const OnboardingScreen()),
      GoRoute(
        path: AuthRoutes.login,
        builder: (_, s) => LoginScreen(from: s.uri.queryParameters['from']),
      ),
      // Tài khoản đã lưu (khách/khách hàng/shipper) + thêm/đăng nhập lại (`?user=<id>`).
      GoRoute(
        path: AuthRoutes.accounts,
        builder: (_, _) => const AccountsScreen(),
        routes: [
          GoRoute(
            path: 'add',
            builder: (_, s) => LoginScreen(adding: true, expectUserId: int.tryParse(s.uri.queryParameters['user'] ?? '')),
          ),
        ],
      ),
      GoRoute(
        path: AuthRoutes.register,
        builder: (_, s) => RegisterScreen(from: s.uri.queryParameters['from']),
      ),
      GoRoute(
        path: AuthRoutes.forgotPassword,
        builder: (_, _) => const ForgotPasswordScreen(),
      ),
      GoRoute(
        path: AuthRoutes.resetPassword,
        // Thiếu email (mở thẳng link) → quay lại bước nhập email.
        redirect: (_, s) => (s.uri.queryParameters['email'] ?? '').isEmpty
            ? AuthRoutes.forgotPassword
            : null,
        builder: (_, s) =>
            ResetPasswordScreen(email: s.uri.queryParameters['email']!),
      ),
      GoRoute(
        path: AuthRoutes.shipper,
        builder: (_, s) => ShipperHomeScreen(initial: ShipperTab.fromQuery(s.uri.queryParameters['tab'])),
        routes: [
          // id sai → màn tự báo không tìm thấy.
          GoRoute(path: 'orders/:id', builder: (_, s) => ShipperOrderDetailScreen(rawId: s.pathParameters['id']!)),
          // Tài khoản shipper.
          GoRoute(
            path: 'profile',
            builder: (_, _) => const ShipperProfileScreen(),
            routes: [GoRoute(path: 'edit', builder: (_, _) => const ShipperProfileEditScreen())],
          ),
          GoRoute(
            path: 'settings',
            builder: (_, _) => const ShipperSettingsScreen(),
            routes: [GoRoute(path: 'password', builder: (_, _) => const ShipperPasswordScreen())],
          ),
          GoRoute(path: 'help', builder: (_, _) => const ShipperHelpScreen()),
        ],
      ),
      // Deep link gofoody://app/qr/<token> (khách + shipper); token sai dạng → màn tự báo không tìm thấy.
      GoRoute(path: OrderQr.routePattern, builder: (_, s) => OrderQrScreen(rawToken: s.pathParameters['token']!)),
      // App Link https://<host>/o/<token> – cùng màn, cùng API resolve có kiểm quyền.
      GoRoute(path: OrderQr.linkRoutePattern, builder: (_, s) => OrderQrScreen(rawToken: s.pathParameters['token']!)),
      GoRoute(
        path: CatalogRoutes.search,
        builder: (_, s) => ProductListScreen(
          initial: ProductQuery.fromRouteParams(s.uri.queryParameters),
          browse: s.extra == CatalogRoutes.browseExtra,
        ),
      ),
      GoRoute(
        path: CatalogRoutes.productPattern,
        // id sai dạng → 0 → backend 404 → màn "không còn bán".
        builder: (_, s) => ProductDetailScreen(id: int.tryParse(s.pathParameters['id']!) ?? 0),
      ),
      GoRoute(
        path: CatalogRoutes.favorites,
        builder: (_, _) => const FavoritesScreen(),
      ),
      // Bảng tin công khai (khách vãng lai xem được); id sai dạng → 0 → backend 404.
      GoRoute(
        path: CommunityRoutes.feed,
        builder: (_, _) => const CommunityFeedScreen(),
        routes: [
          GoRoute(path: ':id', builder: (_, s) => PostDetailScreen(id: int.tryParse(s.pathParameters['id']!) ?? 0)),
        ],
      ),
      // Cấp gốc (như /me/notifications) – push từ /community (ngoài shell) vào route trong shell
      // làm trùng key trang shell (lỗi thật trên emulator 23/11). Vẫn dưới /me → cần đăng nhập.
      GoRoute(
        path: CommunityRoutes.mine,
        builder: (_, _) => const MyPostsScreen(),
        routes: [
          GoRoute(path: 'new', builder: (_, _) => const PostFormScreen()),
          GoRoute(
            path: ':id',
            builder: (_, s) => MyPostDetailScreen(id: int.tryParse(s.pathParameters['id']!) ?? 0),
            routes: [
              GoRoute(path: 'edit', builder: (_, s) => PostFormScreen(id: int.tryParse(s.pathParameters['id']!) ?? 0)),
            ],
          ),
        ],
      ),
      GoRoute(
        path: NotificationRoutes.list, // dưới /me → cần đăng nhập
        builder: (_, _) => const NotificationsScreen(),
      ),
      GoRoute(
        path: AddressRoutes.list,
        builder: (_, _) => const AddressListScreen(),
      ),
      GoRoute(
        path: AddressRoutes.form,
        // Form cần extra (mở lại từ deep link sẽ mất) → về danh sách.
        redirect: (_, s) => s.extra is AddressFormArgs ? null : AddressRoutes.list,
        builder: (_, s) => AddressFormScreen(args: s.extra! as AddressFormArgs),
      ),
      GoRoute(
        path: AddressRoutes.picker,
        builder: (_, s) => LocationPickerScreen(initial: s.extra as LatLng?),
      ),
      GoRoute(path: CheckoutRoutes.checkout, builder: (_, _) => const CheckoutScreen()),
      GoRoute(
        path: CheckoutRoutes.result,
        // Kết quả cần extra; mở lại không có extra → về giỏ.
        redirect: (_, s) => s.extra is PlacedOrder ? null : AppRoutes.cart,
        builder: (_, s) => OrderResultScreen(order: s.extra! as PlacedOrder),
      ),
      GoRoute(
        path: CheckoutRoutes.sepay,
        builder: (_, s) => switch (s.extra) {
          PlacedOrder order when order.paymentMethod == 'sepay' => SepayPaymentScreen(
              order: order,
              fromDetail: s.uri.queryParameters['from'] == 'detail',
            ),
          _ => const _GoCart(),
        },
      ),
      GoRoute(
        path: CheckoutRoutes.vnpay,
        redirect: (_, s) => s.extra is PlacedOrder ? null : AppRoutes.cart,
        // Refresh (401 → mất token) khôi phục route đã push mà không chạy redirect trên, extra khi đó là null.
        builder: (_, s) => switch (s.extra) {
          PlacedOrder order => VnpayPaymentScreen(
              order: order,
              fromDetail: s.uri.queryParameters['from'] == 'detail', // mở từ chi tiết đơn thì thoát về chi tiết
            ),
          _ => const _GoCart(),
        },
      ),
      GoRoute(
        path: CheckoutRoutes.vnpayWeb,
        redirect: (_, s) => s.extra is VnpayPayment ? null : AppRoutes.cart,
        builder: (_, s) => VnpayWebViewScreen(payment: s.extra! as VnpayPayment),
      ),
      StatefulShellRoute.indexedStack(
        builder: (_, _, shell) => MainShell(shell: shell),
        branches: [
          _tab(AppRoutes.home, const HomeScreen()),
          _tab(AppRoutes.categories, const CategoriesScreen()),
          _tab(AppRoutes.ai, const AiChatScreen()),
          _tab(AppRoutes.cart, const CartScreen()),
          _tab(AppRoutes.me, const MeScreen(), routes: [
            // Trong nhánh "Tôi" → giữ thanh dưới; bấm lại "Tôi" về /me và hủy provider danh sách đơn.
            GoRoute(
              path: 'orders',
              builder: (_, s) => OrdersScreen(initial: OrderTab.fromQuery(s.uri.queryParameters['tab'])),
              routes: [
                // Chi tiết đơn; id sai → màn tự báo không tìm thấy.
                GoRoute(
                  path: ':id',
                  builder: (_, s) => OrderDetailScreen(rawId: s.pathParameters['id']!),
                  routes: [
                    // id sai dạng → 0 → backend 404, form hiện lỗi.
                    GoRoute(
                      path: 'support-request',
                      builder: (_, s) => SupportRequestFormScreen(
                        orderId: int.tryParse(s.pathParameters['id']!) ?? 0,
                        orderCode: s.uri.queryParameters['code'],
                      ),
                    ),
                  ],
                ),
              ],
            ),
            GoRoute(path: 'support-chat', builder: (_, _) => const SupportChatScreen()),
            GoRoute(path: 'membership', builder: (_, _) => const MembershipScreen()),
            // PUT /me, PUT /me/password cho phép customer và shipper.
            GoRoute(path: 'profile', builder: (_, _) => const ProfileEditScreen()),
            GoRoute(path: 'password', builder: (_, _) => const ChangePasswordScreen()),
            GoRoute(
              path: 'minigame',
              builder: (_, _) => const MinigameHubScreen(),
              routes: [
                GoRoute(path: 'lucky-spin', builder: (_, _) => const LuckySpinScreen()),
                GoRoute(path: 'quiz', builder: (_, _) => const IngredientQuizScreen()),
                GoRoute(path: 'rewards', builder: (_, _) => const MinigameRewardsScreen()),
              ],
            ),
            GoRoute(
              path: 'support-requests',
              builder: (_, _) => const SupportRequestsScreen(),
              routes: [
                GoRoute(path: ':id', builder: (_, s) => SupportRequestDetailScreen(rawId: s.pathParameters['id']!)),
              ],
            ),
          ]),
        ],
      ),
    ],
  );
  // Router bị thay khi dựng lại MaterialApp; Router widget gỡ listener khỏi delegate/provider cũ trong
  // frame đó → chỉ dispose SAU frame (không bao giờ dispose khi widget còn dùng). authChanged sau router (router gỡ
  // listener của nó trước).
  ref.onDispose(() {
    // Màn trên cùng (kể cả màn push – routeInformationProvider chỉ báo nền) → redirect của router mới xét đúng màn đó.
    final m = router.routerDelegate.currentConfiguration;
    final top = m.isEmpty ? null : m.last;
    owner.lastLocation = m.isEmpty ? null : (top is ImperativeRouteMatch ? top.matches.uri : m.uri).toString();
    WidgetsBinding.instance
      ..addPostFrameCallback((_) {
        router.dispose();
        authChanged.dispose();
      })
      ..scheduleFrame();
  });
  return router;
});
