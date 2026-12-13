import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/session/session_coordinator.dart' show SessionTicket;
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import 'ai_models.dart';

/// Chatbot (chỉ customer).
class AiRepository {
  AiRepository(this._api);

  final ApiClient _api;

  /// Backend gọi AI tối đa 2 lần (~45 s) nên chờ lâu hơn mặc định 15 s.
  static const sendTimeout = Duration(seconds: 60);

  /// Hội thoại mới nhất (backend sắp `last_message_at` giảm dần); chưa có → null.
  /// [ticket]: vé của phiên lúc thao tác bắt đầu; phiên đã đổi → request bị chặn trước khi gửi.
  Future<int?> latestConversationId({SessionTicket? ticket}) async {
    final list = (await _api.get('/ai/conversations', ticket: ticket)).dataList;
    return list.isEmpty ? null : parseOrThrow(() => list.first['id'] as int);
  }

  /// Còn hội thoại rỗng thì backend trả lại nó (200), không tạo thêm.
  Future<int> startConversation({SessionTicket? ticket}) async {
    final res = await _api.post('/ai/conversations', ticket: ticket);
    return parseOrThrow(() => res.dataMap['id'] as int);
  }

  /// 30 tin gần nhất, cũ → mới.
  Future<List<AiMessage>> messages(int conversationId, {SessionTicket? ticket}) async {
    final list = (await _api.get('/ai/conversations/$conversationId/messages', ticket: ticket)).dataList;
    return parseOrThrow(() => [for (final m in list) AiMessage.fromJson(m)]);
  }

  /// Gửi lại cùng [clientRequestId] → backend trả lại cặp tin cũ, không gọi AI và không tính lượt lần hai.
  Future<(AiMessage, AiMessage)> send(
    int conversationId,
    String content,
    String clientRequestId, {
    SessionTicket? ticket,
  }) async {
    final res = await _api.post(
      '/ai/conversations/$conversationId/messages',
      data: {'content': content, 'client_request_id': clientRequestId},
      options: Options(receiveTimeout: sendTimeout),
      ticket: ticket,
    );
    final d = res.dataMap;
    return parseOrThrow(() => (
          AiMessage.fromJson(d['user_message'] as Map<String, dynamic>),
          AiMessage.fromJson(d['assistant_message'] as Map<String, dynamic>),
        ));
  }
}

final aiRepositoryProvider = Provider<AiRepository>((ref) => AiRepository(ref.watch(apiClientProvider)));
