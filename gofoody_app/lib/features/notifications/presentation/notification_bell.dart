import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/session/session_coordinator.dart';
import '../../catalog/application/catalog_providers.dart';
import '../application/notification_providers.dart';
import '../notifications_strings.dart';

/// Chuông + số chưa đọc trên AppBar Trang chủ. Khách chưa đăng nhập không thấy; lỗi tải số thì chỉ hiện chuông.
class NotificationBell extends ConsumerWidget {
  const NotificationBell({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (ref.watch(viewerIdProvider) == null) return const SizedBox.shrink();
    final unread = ref.watch(unreadCountProvider).ownedValue ?? 0; // không hiện số của phiên trước
    return IconButton(
      tooltip: NotificationStrings.bellLabel(unread).of(context),
      icon: Badge.count(
        count: unread,
        isLabelVisible: unread > 0,
        child: const Icon(Icons.notifications_outlined),
      ),
      onPressed: () async {
        await context.push(NotificationRoutes.list);
        // Quay về: lấy lại số thật (có thể đã đọc hoặc có thông báo mới).
        if (context.mounted) ref.invalidate(unreadCountProvider);
      },
    );
  }
}
