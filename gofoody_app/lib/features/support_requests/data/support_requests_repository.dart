import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import 'support_request.dart';

class SupportRequestsRepository {
  SupportRequestsRepository(this._api);

  final ApiClient _api;

  /// `GET /support-requests?page=` – chỉ yêu cầu của người đang đăng nhập.
  /// [ticket] (cả 3 hàm): vé của phiên mà state/màn thuộc về; phiên đã đổi → chặn trước khi gửi.
  Future<SupportRequestPage> list({int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/support-requests', query: {'page': page}, ticket: ticket);
    return parseOrThrow(() => SupportRequestPage.fromResponse(res));
  }

  /// `GET /support-requests/{id}`; yêu cầu người khác → 404.
  Future<SupportRequest> detail(int id, {SessionTicket? ticket}) async {
    final res = await _api.get('/support-requests/$id', ticket: ticket);
    return parseOrThrow(() => SupportRequest.fromJson(res.dataMap));
  }

  /// `POST /orders/{id}/support-requests`. Trùng loại đang mở → 409 SUPPORT_REQUEST_EXISTS, `errors.support_request_id`.
  /// Không tự gửi lại khi lỗi mạng.
  Future<SupportRequest> create(int orderId, String type, String content, {SessionTicket? ticket}) async {
    final res = await _api.post('/orders/$orderId/support-requests',
        data: {'type': type, 'content': content}, ticket: ticket);
    return parseOrThrow(() => SupportRequest.fromJson(res.dataMap));
  }
}

final supportRequestsRepositoryProvider =
    Provider<SupportRequestsRepository>((ref) => SupportRequestsRepository(ref.watch(apiClientProvider)));
