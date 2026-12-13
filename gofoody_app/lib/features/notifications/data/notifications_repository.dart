import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import 'app_notification.dart';

class NotificationsRepository {
  NotificationsRepository(this._api);

  final ApiClient _api;

  /// `GET /notifications?page=` – 20 dòng/trang, mới nhất trước, kèm `meta.unread_count`.
  /// [ticket]: vé của phiên mà danh sách thuộc về; phiên đã đổi → chặn trước khi gửi.
  Future<NotificationPage> list({int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/notifications', query: {'page': page}, ticket: ticket);
    return parseOrThrow(() => NotificationPage.fromResponse(res));
  }

  /// `POST /notifications/{id}/read` – gọi lại vẫn 200 (idempotent); thông báo người khác → 404. Trả số chưa đọc còn lại.
  Future<int> markRead(int id, {SessionTicket? ticket}) async {
    final res = await _api.post('/notifications/$id/read', ticket: ticket);
    return res.meta?['unread_count'] as int? ?? 0;
  }

  /// `POST /notifications/read-all` – chỉ thông báo của người đang đăng nhập.
  Future<void> markAllRead({SessionTicket? ticket}) => _api.post('/notifications/read-all', ticket: ticket);

  /// `PUT /me/fcm-token` – chỉ customer; thiết bị đăng ký sau thay token trước.
  /// Kèm bản cài + seq để server bỏ lệnh đến muộn; phản hồi luôn trung tính (không biết đã áp dụng hay bị bỏ).
  /// Kèm bí mật bản cài; trả `true` chỉ khi server xác nhận token đang gắn với chính tài khoản này
  /// (`data.registered`). 200 không kèm xác nhận (server cũ) → `false`, không coi là đã gắn.
  Future<bool> registerFcmToken(String token, {String? installationId, String? secret, int? seq, SessionTicket? ticket}) async {
    final res = await _api.put('/me/fcm-token', ticket: ticket, data: {
      'fcm_token': token,
      if (installationId != null) ...{'installation_id': installationId, 'seq': seq, 'installation_secret': secret},
    });
    return res.data is Map && (res.data! as Map)['registered'] == true;
  }

  /// `DELETE /me/fcm-token` bằng vé [ticket] (vé gỡ của phiên đang rời khi chuyển tài khoản). `true` chỉ khi
  /// server xác nhận token KHÔNG còn gắn với tài khoản đó (`data.detached`) – cổng chuyển phiên fail-closed nếu không.
  Future<bool> detachFcmToken(
    String token, {
    required String installationId,
    required String secret,
    required int seq,
    required SessionTicket ticket,
  }) async {
    final res = await _api.delete('/me/fcm-token', ticket: ticket, data: {
      'fcm_token': token,
      'installation_id': installationId,
      'seq': seq,
      'installation_secret': secret,
    });
    return res.data is Map && (res.data! as Map)['detached'] == true;
  }
}

final notificationsRepositoryProvider =
    Provider<NotificationsRepository>((ref) => NotificationsRepository(ref.watch(apiClientProvider)));
