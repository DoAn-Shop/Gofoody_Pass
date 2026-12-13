import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/cart/application/cart_controller.dart';
import '../l10n/app_strings.dart';
import '../session/session_coordinator.dart';

/// Thanh điều hướng 5 tab: Trang chủ | Danh mục | Hỏi bếp AI | Giỏ | Tôi.
class MainShell extends ConsumerWidget {
  const MainShell({super.key, required this.shell});

  static const _cartTab = 3;

  final StatefulNavigationShell shell;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    // Badge = số dòng giỏ.
    // Đang dựng lại vì đổi phiên → không hiện số dòng giỏ của phiên trước.
    final lines = ref.watch(cartControllerProvider).ownedValue?.items.length ?? 0;
    final destinations = [
      NavigationDestination(
        icon: Icon(Icons.home_outlined),
        selectedIcon: Icon(Icons.home),
        label: AppStrings.navHome.of(context),
      ),
      NavigationDestination(
        icon: Icon(Icons.grid_view_outlined),
        selectedIcon: Icon(Icons.grid_view),
        label: AppStrings.navCategories.of(context),
      ),
      NavigationDestination(
        icon: Icon(Icons.auto_awesome_outlined),
        selectedIcon: Icon(Icons.auto_awesome),
        label: AppStrings.navAi.of(context),
      ),
      NavigationDestination(
        icon: Badge.count(count: lines, isLabelVisible: lines > 0, child: const Icon(Icons.shopping_basket_outlined)),
        selectedIcon: Badge.count(count: lines, isLabelVisible: lines > 0, child: const Icon(Icons.shopping_basket)),
        label: AppStrings.navCart.of(context),
      ),
      NavigationDestination(
        icon: Icon(Icons.person_outline),
        selectedIcon: Icon(Icons.person),
        label: AppStrings.navMe.of(context),
      ),
    ];
    return Scaffold(
      body: shell,
      bottomNavigationBar: NavigationBar(
        selectedIndex: shell.currentIndex,
        // Chữ lớn/màn hẹp: không đủ chỗ cho cả 5 nhãn → chỉ hiện nhãn tab đang chọn;
        // nhãn ẩn vẫn có trong semantics và tooltip.
        labelBehavior: _labelsFit(context, [for (final d in destinations) d.label])
            ? NavigationDestinationLabelBehavior.alwaysShow
            : NavigationDestinationLabelBehavior.onlyShowSelected,
        // Bấm lại tab đang mở → về màn đầu của tab đó. Vào tab Giỏ → tải lại giỏ.
        onDestinationSelected: (i) {
          if (i == _cartTab) ref.invalidate(cartControllerProvider);
          shell.goBranch(i, initialLocation: i == shell.currentIndex);
        },
        destinations: destinations,
      ),
    );
  }

  // NavigationBar chỉ phóng chữ nhãn tới ×1.3 (_kMaxLabelTextScaleFactor, không public).
  static const _maxLabelScale = 1.3;
  static const _labelGap = 4.0; // khoảng trống tối thiểu giữa hai nhãn cạnh nhau

  /// Mọi nhãn (kiểu đậm khi chọn, rộng nhất) vừa một dòng trong ô của nó, chừa [_labelGap].
  static bool _labelsFit(BuildContext context, List<String> labels) {
    final theme = Theme.of(context);
    // Nhãn thật = DefaultTextStyle của Material (bodyMedium) + labelTextStyle của theme.
    final style = theme.textTheme.bodyMedium!.merge(
      theme.navigationBarTheme.labelTextStyle?.resolve(const {WidgetState.selected}),
    );
    final scaler = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: _maxLabelScale);
    final cell = (MediaQuery.sizeOf(context).width - MediaQuery.paddingOf(context).horizontal) / labels.length;
    return labels.every((label) {
      final p = TextPainter(
        text: TextSpan(text: label, style: style),
        textScaler: scaler,
        maxLines: 1,
        textDirection: TextDirection.ltr,
      )..layout();
      final fits = p.width <= cell - _labelGap;
      p.dispose();
      return fits;
    });
  }
}
