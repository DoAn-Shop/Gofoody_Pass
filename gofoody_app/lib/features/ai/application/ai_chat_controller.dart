import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/utils/uuid.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/ai_models.dart';
import '../data/ai_repository.dart';

/// Câu hỏi chưa có trả lời. [requestId] giữ nguyên khi gửi lại (idempotency backend), [error] null = đang gửi.
class AiPending {
  const AiPending({required this.content, required this.requestId, this.error});

  final String content;
  final String requestId;
  final ApiException? error;

  bool get sending => error == null;

  /// Lỗi đã rõ, gửi lại cũng vậy (nội dung sai, không có quyền) → chỉ cho bỏ câu hỏi.
  bool get canRetry => !const ['VALIDATION_ERROR', 'FORBIDDEN', 'UNAUTHENTICATED'].contains(error?.code);
}

class AiChat {
  const AiChat({this.conversationId, this.messages = const [], this.pending, this.startingNew = false});

  /// null = chưa có hội thoại; tạo khi gửi câu đầu tiên.
  final int? conversationId;
  final List<AiMessage> messages;
  final AiPending? pending;
  final bool startingNew;

  bool get busy => pending != null || startingNew;

  AiChat _with({int? conversationId, List<AiMessage>? messages, AiPending? pending, bool startingNew = false}) =>
      AiChat(
        conversationId: conversationId ?? this.conversationId,
        messages: messages ?? this.messages,
        pending: pending,
        startingNew: startingNew,
      );
}

/// Hội thoại "Hỏi bếp AI" đang mở: mở màn → hội thoại gần nhất; mỗi lúc chỉ một câu hỏi đang chờ.
///
/// Riverpod 3 giữ nguyên notifier khi build lại và `ref` trỏ ref MỚI, nên `ref.mounted` vẫn true sau
/// khi đổi phiên. State thuộc phiên của [_ticket] (lấy trong build); thao tác gửi request bằng đúng vé đó và chỉ ghi
/// state khi vé vẫn là vé của state hiện tại VÀ còn là phiên đang dùng ([_live]).
class AiChatController extends AsyncNotifier<AiChat> {
  SessionTicket? _ticket;
  int _builds = 0;

  @override
  Future<AiChat> build() async {
    final viewer = ref.watch(viewerIdProvider);
    final repo = ref.watch(aiRepositoryProvider);
    final session = ref.read(sessionCoordinatorProvider);
    final b = ++_builds;
    _ticket = null; // thao tác của state cũ hết hiệu lực ngay khi bắt đầu dựng lại
    final ticket = await session.currentTicket();
    if (b != _builds) return Completer<AiChat>().future; // đã có lần dựng mới hơn: kết quả lần này bỏ
    // Thế hệ đổi (kể cả cùng tài khoản đăng nhập lại, vào/ra trạng thái chuyển phiên) → dựng lại từ server. Watch
    // SAU khi phiên khởi động xong (cùng lượt với vé) để lần nạp phiên đầu không làm dựng lại thừa.
    ref.watch(sessionContextProvider.select((s) => s.generation));
    _ticket = ticket;
    if (viewer == null) return const AiChat();
    // Đang chuyển phiên: không tải gì (request thường bị chặn); dựng lại khi phiên mới/cũ được xác lập.
    if (session.current.phase == SessionPhase.transition) return Completer<AiChat>().future;
    final id = await repo.latestConversationId(ticket: ticket);
    return AiChat(conversationId: id, messages: id == null ? const [] : await repo.messages(id, ticket: ticket));
  }

  bool _live(SessionTicket? t) =>
      ref.mounted && t != null && identical(t, _ticket) && ref.read(sessionCoordinatorProvider).isCurrent(t);

  /// Câu hỏi mới → UUID mới. Đang có câu chờ thì bỏ qua (chặn gửi trùng). Đang tải lại (đổi phiên) → bỏ qua: giá trị
  /// cũ còn giữ trong lúc tải thuộc phiên trước.
  Future<void> send(String content) async {
    final chat = state.value;
    final text = content.trim();
    if (state.isLoading || chat == null || chat.busy || text.isEmpty) return;
    await _submit(AiPending(content: text, requestId: uuidV4()));
  }

  /// Gửi lại đúng câu đang chờ với cùng UUID. Chỉ khi backend báo UUID đã dùng cho câu khác mới đổi UUID.
  Future<void> retry() async {
    final p = state.value?.pending;
    if (p == null || p.sending || !p.canRetry) return;
    final reused = p.error!.code == 'AI_REQUEST_ID_REUSED';
    await _submit(AiPending(content: p.content, requestId: reused ? uuidV4() : p.requestId));
  }

  /// Bỏ câu hỏi lỗi; trả lại nội dung để đưa về ô nhập.
  String? discard() {
    final chat = state.value;
    final p = chat?.pending;
    if (chat == null || p == null || p.sending) return null;
    state = AsyncData(chat._with());
    return p.content;
  }

  /// Ném [ApiException] (vd. 429 tạo hội thoại) để màn báo SnackBar; hội thoại cũ giữ nguyên.
  Future<void> startNew() async {
    final chat = state.value;
    final t = _ticket;
    if (state.isLoading || chat == null || chat.busy || !_live(t)) return;
    state = AsyncData(chat._with(startingNew: true));
    try {
      final id = await ref.read(aiRepositoryProvider).startConversation(ticket: t);
      if (_live(t)) state = AsyncData(AiChat(conversationId: id));
    } catch (_) {
      if (!_live(t)) return; // lỗi của phiên trước: không khôi phục state cũ, không báo lỗi trong phiên mới
      state = AsyncData(chat);
      rethrow;
    }
  }

  Future<void> _submit(AiPending pending) async {
    final t = _ticket;
    if (!_live(t)) return;
    state = AsyncData(state.value!._with(pending: pending));
    final repo = ref.read(aiRepositoryProvider);
    try {
      var id = state.value!.conversationId;
      if (id == null) {
        id = await repo.startConversation(ticket: t);
        if (!_live(t)) return;
        state = AsyncData(state.value!._with(conversationId: id, pending: pending));
      }
      final (question, answer) = await repo.send(id, pending.content, pending.requestId, ticket: t);
      if (!_live(t)) return;
      final chat = state.value!;
      state = AsyncData(chat._with(messages: [...chat.messages, question, answer]));
    } catch (e) {
      if (!_live(t)) return;
      final error = e is ApiException ? e : ApiException.app(code: 'UNKNOWN', text: AppStrings.unknownError);
      final chat = state.value!;
      // Hội thoại không còn (404) → lần gửi lại tạo hội thoại mới.
      state = AsyncData(AiChat(
        conversationId: error.code == 'NOT_FOUND' ? null : chat.conversationId,
        messages: chat.messages,
        pending: AiPending(content: pending.content, requestId: pending.requestId, error: error),
      ));
    }
  }
}

final aiChatControllerProvider =
    AsyncNotifierProvider<AiChatController, AiChat>(AiChatController.new, retry: networkReadRetry);
