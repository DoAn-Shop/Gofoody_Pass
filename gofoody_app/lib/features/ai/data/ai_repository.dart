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

  /// Chờ lâu hơn mặc định 15 giây vì một lượt hỏi có thể cần nhiều lần gọi AI.
  static const sendTimeout = Duration(seconds: 60);

  /// Backend sắp theo hoạt động gần nhất và chỉ trả hội thoại của tài khoản hiện tại.
  Future<List<AiConversation>> conversations({required SessionTicket ticket}) async {
    final list = (await _api.get('/ai/conversations', ticket: ticket)).dataList;
    return parseOrThrow(() => list.map(AiConversation.fromJson).toList());
  }

  /// Còn hội thoại rỗng thì backend trả lại nó (200), không tạo thêm.
  Future<int> startConversation({SessionTicket? ticket}) async {
    final res = await _api.post('/ai/conversations', ticket: ticket);
    return parseOrThrow(() => res.dataMap['id'] as int);
  }

  static const pageSize = 30;

  /// Mỗi trang xếp tin từ cũ đến mới. Con trỏ là ID tin cũ nhất đã nhận.
  Future<List<AiMessage>> messages(int conversationId, {SessionTicket? ticket, int? beforeId}) async {
    final list = (await _api.get(
      '/ai/conversations/$conversationId/messages',
      query: beforeId == null ? null : {'before_id': beforeId},
      ticket: ticket,
    )).dataList;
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
