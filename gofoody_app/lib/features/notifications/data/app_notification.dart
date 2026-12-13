import '../../../core/network/api_response.dart';

/// `NotificationResource` của backend. `data` chỉ có định danh để mở chi tiết:
/// `order_id` (đơn) hoặc `post_id` + `status` (type `community`).
class AppNotification {
  const AppNotification({
    required this.id,
    required this.title,
    required this.body,
    required this.orderId,
    this.postId,
    this.postStatus,
    required this.readAt,
    required this.createdAt,
  });

  final int id;
  final String title;
  final String body;
  final int? orderId;
  final int? postId;
  final String? postStatus;
  final DateTime? readAt;
  final DateTime createdAt;

  bool get isRead => readAt != null;

  factory AppNotification.fromJson(Map<String, dynamic> j) {
    final data = j['data'];
    final readAt = j['read_at'] as String?;
    return AppNotification(
      id: j['id'] as int,
      title: j['title'] as String,
      body: j['body'] as String,
      orderId: data is Map ? data['order_id'] as int? : null,
      postId: data is Map ? data['post_id'] as int? : null,
      postStatus: data is Map ? data['status'] as String? : null,
      readAt: readAt == null ? null : DateTime.parse(readAt),
      createdAt: DateTime.parse(j['created_at'] as String),
    );
  }

  AppNotification markedRead(DateTime at) => AppNotification(
        id: id,
        title: title,
        body: body,
        orderId: orderId,
        postId: postId,
        postStatus: postStatus,
        readAt: readAt ?? at,
        createdAt: createdAt,
      );
}

/// Một trang thông báo kèm `meta {current_page, last_page, unread_count}`.
class NotificationPage {
  const NotificationPage({required this.items, required this.page, required this.lastPage, required this.unreadCount});

  final List<AppNotification> items;
  final int page;
  final int lastPage;
  final int unreadCount;

  factory NotificationPage.fromResponse(ApiResponse res) {
    final meta = res.meta ?? const {};
    return NotificationPage(
      items: [for (final e in res.dataList) AppNotification.fromJson(e)],
      page: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
      unreadCount: meta['unread_count'] as int? ?? 0,
    );
  }
}
