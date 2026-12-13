import '../../core/l10n/tr.dart';

abstract final class NotificationRoutes {
  // Top-level dưới /me (như /me/favorites) → cần đăng nhập (AuthRoutes.protected), không có thanh dưới.
  static const list = '/me/notifications';
}

/// Chuỗi feature thông báo trong app.
abstract final class NotificationStrings {
  static const title = Tr('Thông báo', 'Notifications');
  static const readAll = Tr('Đọc tất cả', 'Mark all as read');
  static const readAllFailed = Tr('Chưa đánh dấu được, vui lòng thử lại.', 'Could not mark as read, please try again.');
  static const emptyTitle = Tr('Chưa có thông báo', 'No notifications yet');
  static const emptyHint = Tr('Khi đơn hàng của bạn đổi trạng thái, thông báo sẽ hiện ở đây.', 'When your order status changes, notifications will appear here.');
  static const loadMore = Tr('Xem thêm', 'Load more');
  static const loadMoreFailed = Tr('Chưa tải được thêm thông báo.', 'Could not load more notifications.');
  static const unread = Tr('Chưa đọc', 'Unread');
  static const pushReceived = Tr('Đơn hàng của bạn vừa được cập nhật.', 'Your order has just been updated.'); // push khi app đang mở
  static const view = Tr('Xem', 'View');
  static Tr bellLabel(int unread) => Tr(unread > 0 ? 'Thông báo, $unread chưa đọc' : 'Thông báo', unread > 0 ? 'Notifications, $unread unread' : 'Notifications');
}
