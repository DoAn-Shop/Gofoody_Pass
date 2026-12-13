import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../auth/application/auth_controller.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/support_chat_repository.dart';
import '../data/support_message.dart';
import '../support_chat_strings.dart';

/// Ảnh khách đang gửi. Có [url] rồi thì thử lại chỉ ghi Firestore với cùng [messageId], không upload lại.
class PendingImage {
  const PendingImage({required this.file, required this.text, required this.messageId, this.url, this.failed = false});

  final XFile file;
  final String text;
  final String messageId;
  final String? url;
  final bool failed;

  PendingImage copyWith({String? url, bool? failed}) =>
      PendingImage(file: file, text: text, messageId: messageId, url: url ?? this.url, failed: failed ?? this.failed);
}

/// Mở thư viện ảnh và nén như avatar. Test override để khỏi gọi plugin.
final chatImagePickerProvider = Provider<Future<XFile?> Function()>(
  (ref) => () => ImagePicker().pickImage(source: ImageSource.gallery, maxWidth: 1024, maxHeight: 1024, imageQuality: 85),
);

class SupportChat {
  const SupportChat({
    this.messages = const [],
    this.sending = false,
    this.hasOlder = false,
    this.loadingOlder = false,
    this.olderFailed = false,
    this.streamFailed = false,
    this.pendingImage,
  });

  /// Mới → cũ.
  final List<SupportMessage> messages;
  final bool sending;
  final bool hasOlder;
  final bool loadingOlder;
  final bool olderFailed;

  /// Listener realtime đã dừng sau khi có dữ liệu: vẫn hiện tin đã tải, màn cho kết nối lại.
  final bool streamFailed;

  final PendingImage? pendingImage;
}

/// Firestore offline không báo lỗi listener, chỉ dừng ở cache: quá mốc này thì báo để khách thử lại.
const _olderTimeout = Duration(seconds: 15);

/// Phòng chat của khách đang đăng nhập. autoDispose + watch viewer: rời màn hoặc đổi tài khoản
/// là hủy listener, không giữ tin của người trước.
class SupportChatController extends AsyncNotifier<SupportChat> {
  String? _roomId;
  bool _roomExists = false;
  int _roomUnread = 0;
  bool _sending = false;
  PendingImage? _pending;
  int _buildId = 0;
  int _limit = markPageSize;
  StreamSubscription<SupportSnapshot>? _sub;
  bool _loadingOlder = false;
  bool _olderFailed = false;
  bool _streamFailed = false;
  Timer? _olderTimer;
  bool _marking = false;
  bool _markAgain = false;
  int _scan = 0;
  final _marked = <String>{};

  /// Phiên mà phòng chat đang mở thuộc về (request API của phòng gửi bằng vé này).
  SessionTicket? _ticket;

  SupportChatRepository get _repo => ref.read(supportChatRepositoryProvider);

  @override
  Future<SupportChat> build() async {
    _buildId++;
    _roomId = null;
    _sending = false;
    _pending = null;
    _limit = markPageSize;
    _loadingOlder = false;
    _olderFailed = false;
    _streamFailed = false;
    _marking = false;
    _markAgain = false;
    _marked.clear();
    _ticket = null;
    final userId = ref.watch(viewerIdProvider);
    final repo = ref.watch(supportChatRepositoryProvider);
    // Watch thế hệ (cùng tài khoản đăng nhập lại cũng dựng lại, _buildId tăng) + vé của phiên này.
    final t = _ticket = await ref.sessionTicket();
    if (userId == null) return const SupportChat();
    // Không dùng ref.mounted: sau khi rebuild nó trả lời cho lần build mới, không phải lần này.
    var stale = false;
    ref.onDispose(() => stale = true);

    // Phiên đổi trong lúc đăng nhập Firebase → FirebaseIdentity tự đăng xuất danh tính vừa tạo (trong hàng đợi).
    final roomId = await repo.signIn(userId, ticket: t);
    if (stale) return const SupportChat();
    final unread = await repo.roomUnread(roomId);
    if (stale) return const SupportChat();
    _roomId = roomId;
    _roomExists = unread != null;
    _roomUnread = unread ?? 0;

    final first = Completer<SupportChat>();
    ref.onDispose(() {
      _sub?.cancel();
      _olderTimer?.cancel();
    });
    _watch(repo, roomId, first);
    return first.future;
  }

  SupportChat _chat(List<SupportMessage> messages) => SupportChat(
        messages: messages,
        sending: _sending,
        hasOlder: !_loadingOlder && (messages.length >= _limit || _olderFailed),
        loadingOlder: _loadingOlder,
        olderFailed: _olderFailed,
        streamFailed: _streamFailed,
        pendingImage: _pending,
      );

  void _publish(List<SupportMessage> messages) => state = AsyncData(_chat(messages));

  void _watch(SupportChatRepository repo, String roomId, [Completer<SupportChat>? first]) {
    final previous = _sub;
    // shortcut: tin chờ gửi lúc cache thiếu chưa hiện tới khi server trả lời, cần trộn cache với danh sách nếu khách báo lỗi.
    var reopened = first == null;
    // Listener thuộc phiên + danh tính lúc mở. Phiên đổi nhưng chưa kịp dựng lại (onDispose chưa chạy) → snapshot
    // hay lỗi đến muộn không được chạm state (A-gen1 không cập nhật A-gen3, A không cập nhật B).
    final t = _ticket;
    _sub = repo.watchMessages(roomId, limit: _limit).listen(
      (snap) {
        if (!ref.isLive(t)) return; // phiên cũ: im lặng (phiên mới tự dựng lại)
        if (!repo.identityReady(t, roomId)) {
          // Cùng phiên nhưng danh tính Firebase không còn gắn phiên này: dừng listener, không hiện tiếp tin, báo lỗi
          // (nút "Thử lại" của màn dựng lại → đăng nhập Firebase lại).
          _sub?.cancel();
          _olderTimer?.cancel();
          final e = ApiException.app(code: 'UNKNOWN', text: SupportChatStrings.failed);
          if (first != null && !first.isCompleted) {
            first.completeError(e, StackTrace.current);
          } else {
            state = AsyncError(e, StackTrace.current);
          }
          return;
        }
        if (!snap.fromCache) {
          reopened = false;
          _olderTimer?.cancel();
          _loadingOlder = false;
          _olderFailed = false;
        }
        _streamFailed = false;
        // Listener mở lại sau lỗi có thể chỉ có cache thiếu tin: không thu ngắn danh sách tới khi server trả lời.
        final shown = state.value?.messages ?? const <SupportMessage>[];
        final messages = reopened && snap.messages.length < shown.length ? shown : snap.messages;
        if (first == null || first.isCompleted) {
          _publish(messages);
        } else {
          first.complete(_chat(messages));
        }
        _markRead(messages);
      },
      onError: (Object e, StackTrace st) {
        if (!ref.isLive(t)) return;
        if (first != null && !first.isCompleted) {
          first.completeError(e, st);
          return;
        }
        _olderTimer?.cancel();
        // Mất quyền thì không hiện tiếp dữ liệu đã tải; lỗi khác giữ danh sách, màn cho kết nối lại.
        if (e is ApiException && e.code == 'FORBIDDEN') {
          state = AsyncError(e, st);
          return;
        }
        _streamFailed = true;
        if (_loadingOlder) {
          _loadingOlder = false;
          _olderFailed = true;
        }
        _publish(state.value?.messages ?? const []);
      },
    );
    // Hủy sau khi đã mở listener mới: cache trong bộ nhớ còn giữ tin, mất mạng không bị về danh sách trống.
    previous?.cancel();
  }

  /// Không xin lại token: chỉ mở lại listener. Khách bấm mới chạy, không tự thử lại.
  void reconnect() {
    final roomId = _roomId;
    final chat = state.value;
    if (roomId == null || chat == null || !chat.streamFailed) return;
    _streamFailed = false;
    _publish(chat.messages);
    _watch(_repo, roomId);
  }

  void loadOlder() {
    final roomId = _roomId;
    final chat = state.value;
    if (roomId == null || chat == null || !chat.hasOlder) return;
    if (!_olderFailed) _limit += markPageSize; // thử lại vẫn là trang đang tải dở
    _loadingOlder = true;
    _olderFailed = false;
    _olderTimer?.cancel();
    // Listener vẫn sống sau mốc này: có mạng lại thì snapshot từ server tự xóa lỗi.
    _olderTimer = Timer(_olderTimeout, () {
      _loadingOlder = false;
      _olderFailed = true;
      _publish(state.value?.messages ?? const []);
    });
    _publish(chat.messages);
    _watch(_repo, roomId);
  }

  void _markRead(List<SupportMessage> messages) {
    final roomId = _roomId;
    if (roomId == null || !_roomExists) return;
    final ids = [
      for (final m in messages)
        if (m.isUnreadFromStore && !_marked.contains(m.id)) m.id,
    ];
    if (ids.isEmpty && _roomUnread == 0) return;
    _marked.addAll(ids); // readAt của tin vừa ghi còn null trong snapshot cục bộ → không ghi lại
    _roomUnread = 0;
    _scan = ids.isEmpty ? 0 : messages.length;
    if (_marking) {
      _markAgain = true;
      return;
    }
    _runMark(_repo, roomId, _buildId, _ticket);
  }

  /// Không báo lên màn và không thử lại ngay để tránh vòng lặp ghi; bộ đếm trên server còn dương nên lần mở phòng sau làm tiếp.
  /// Mỗi lượt ghi kiểm lại vé [t] + danh tính Firebase ngay trước khi gửi (phiên đổi giữa các lượt → dừng).
  Future<void> _runMark(SupportChatRepository repo, String roomId, int buildId, SessionTicket? t) async {
    _marking = true;
    try {
      do {
        _markAgain = false;
        if (!ref.isLive(t) || !repo.identityReady(t, roomId)) break;
        await repo.markAllRead(roomId, scan: _scan, ticket: t);
      } while (_markAgain && buildId == _buildId);
    } on ApiException catch (e) {
      // Mất mạng, mất quyền, phiên đổi giữa các lô là tình huống đã biết. Chỉ log mã: message có thể chứa dữ liệu riêng.
      if (e.code != ApiException.networkError && e.code != 'FORBIDDEN' && !_staleError(e)) {
        debugPrint('SupportChat.markRead lỗi: ${e.code}');
      }
    } catch (e) {
      debugPrint('SupportChat.markRead lỗi: ${e.runtimeType}');
    } finally {
      if (buildId == _buildId) _marking = false;
    }
  }

  void _setSending(bool value) {
    _sending = value;
    final chat = state.value;
    if (chat != null) _publish(chat.messages);
  }

  /// Ném [ApiException] để màn báo lỗi và trả nội dung về ô nhập. Mỗi lúc chỉ gửi một tin.
  Future<void> send(String content) async {
    final text = content.trim();
    final roomId = _roomId;
    // Nút bấm ở phiên đã đổi (chưa kịp dựng lại) → không gửi nội dung đó bằng phiên/danh tính mới.
    if (roomId == null || _sending || text.isEmpty || !ref.isLive(_ticket)) return;
    if (text.length > maxTextLength) {
      throw ApiException.app(code: 'VALIDATION_ERROR', text: SupportChatStrings.tooLong);
    }
    // Đã rebuild (đổi tài khoản) → kết quả của lượt gửi này không được chạm trạng thái lần build mới.
    final buildId = _buildId;
    final ticket = _ticket;
    _setSending(true);
    try {
      await _commit(_repo, roomId, text, buildId, ticket);
    } catch (e) {
      if (buildId == _buildId && !_staleError(e)) rethrow;
    } finally {
      if (ref.mounted && buildId == _buildId) _setSending(false);
    }
  }

  static bool _staleError(Object e) => e is ApiException && e.code == ApiException.sessionChanged;

  /// Ghi tin + phòng; dùng chung cho tin chữ và tin ảnh.
  /// [ticket] = phiên lúc thao tác bắt đầu (không lấy vé mới sau await). Trước MỖI lệnh ghi: vé còn sống và danh
  /// tính Firebase còn gắn đúng phiên + phòng; không → ném `SESSION_CHANGED`, không gửi.
  Future<void> _commit(SupportChatRepository repo, String roomId, String text, int buildId, SessionTicket? ticket,
      {String? imageUrl, String? messageId}) async {
    bool stale() => buildId != _buildId || !ref.isLive(ticket) || !repo.identityReady(ticket, roomId);
    if (buildId != _buildId || !ref.isLive(ticket)) {
      throw ApiException.app(code: ApiException.sessionChanged, text: SupportChatStrings.failed);
    }
    // Cùng phiên nhưng danh tính Firebase không còn gắn phiên này (vd. đã bị dọn): báo lỗi, không gửi.
    if (!repo.identityReady(ticket, roomId)) throw ApiException.app(code: 'UNKNOWN', text: SupportChatStrings.failed);
    final name = ref.read(authControllerProvider).value?.name ?? '';
    final createRoom = !_roomExists;
    Future<void> send(bool create) =>
        repo.send(roomId, name, text, createRoom: create, imageUrl: imageUrl, messageId: messageId);
    try {
      try {
        await send(createRoom);
      } on ApiException catch (e) {
        // Thiết bị khác vừa tạo phòng → đọc lại, gửi lại đúng một lần bằng nhánh update.
        if (stale() || !createRoom || e.code != 'FORBIDDEN' || await repo.roomUnread(roomId) == null || stale()) {
          rethrow;
        }
        await send(false);
      }
    } on ApiException catch (e) {
      // Id tin cố định: lượt trước đã tới server thì lần này bị Rules từ chối (không ghi đè) → coi là đã gửi.
      if (stale() || messageId == null || e.code != 'FORBIDDEN' || !await repo.messageExists(roomId, messageId)) {
        rethrow;
      }
    }
    if (!stale()) _roomExists = true;
  }

  static const maxImageBytes = 5 * 1024 * 1024; // khớp `max:5120` KB của UploadChatImageRequest
  static const _imageExtensions = ['.jpg', '.jpeg', '.png', '.webp'];

  /// Upload qua Laravel rồi ghi tin có `imageUrl`. [caption] rỗng → "[Hình ảnh]".
  /// Lỗi ném [ApiException]; ảnh vẫn nằm trong [SupportChat.pendingImage] để thử lại hoặc bỏ.
  /// [origin] = vé người gọi chụp TRƯỚC khi chờ (vd. trước khi mở thư viện ảnh). Phiên đổi trong lúc đó → bỏ ảnh,
  /// kể cả khi controller đã dựng lại cho phiên mới (vé hiện tại của controller không còn nói được ảnh chọn lúc nào).
  Future<void> sendImage(XFile file, {String caption = '', SessionTicket? origin}) async {
    final roomId = _roomId;
    final buildId = _buildId; // ảnh chọn ở lần build này (phiên này); dựng lại trong lúc đọc file → bỏ
    if (roomId == null || _sending || _pending != null || !ref.isLive(_ticket)) return;
    if (origin != null && !ref.isLive(origin)) return;
    final name = file.name.toLowerCase();
    if (!_imageExtensions.any(name.endsWith)) {
      throw ApiException.app(code: 'VALIDATION_ERROR', text: SupportChatStrings.imageBadFormat);
    }
    if (await file.length() > maxImageBytes) {
      throw ApiException.app(code: 'VALIDATION_ERROR', text: SupportChatStrings.imageTooLarge);
    }
    final text = caption.trim().isEmpty ? SupportChatStrings.imageText : caption.trim();
    if (text.length > maxTextLength) {
      throw ApiException.app(code: 'VALIDATION_ERROR', text: SupportChatStrings.tooLong);
    }
    // Trạng thái/phiên đổi trong lúc đọc file (cùng tài khoản đăng nhập lại: roomId trùng nhưng build khác).
    if (buildId != _buildId || _roomId != roomId || _sending || _pending != null) return;
    _pending = PendingImage(file: file, text: text, messageId: _repo.newMessageId(roomId));
    await _deliverImage(roomId);
  }

  /// Thử lại ảnh lỗi: có URL rồi thì chỉ ghi lại Firestore với cùng id tin.
  Future<void> retryImage() async {
    final roomId = _roomId;
    final pending = _pending;
    if (roomId == null || _sending || pending == null || !pending.failed) return;
    _pending = pending.copyWith(failed: false);
    await _deliverImage(roomId);
  }

  /// Bỏ ảnh lỗi. Ảnh đã lên Cloudinary thành ảnh mồ côi (chấp nhận).
  void cancelImage() {
    if (_sending || _pending?.failed != true) return;
    _pending = null;
    final chat = state.value;
    if (chat != null) _publish(chat.messages);
  }

  Future<void> _deliverImage(String roomId) async {
    final repo = _repo;
    final buildId = _buildId;
    final ticket = _ticket;
    _setSending(true);
    try {
      var pending = _pending!;
      if (pending.url == null) {
        final url = await repo.uploadImage(pending.file, ticket: ticket);
        if (buildId != _buildId) return;
        pending = _pending = pending.copyWith(url: url);
      }
      try {
        await _commit(repo, roomId, pending.text, buildId, ticket, imageUrl: pending.url, messageId: pending.messageId);
      } on ApiException catch (e) {
        // Rules từ chối URL (vd. sai cloud) → báo riêng, không nói "không có quyền" chung chung.
        if (e.code == 'FORBIDDEN') {
          throw ApiException.app(code: 'FORBIDDEN', text: SupportChatStrings.imageRejected);
        }
        rethrow;
      }
      if (buildId == _buildId) _pending = null;
    } catch (e) {
      if (buildId != _buildId || _staleError(e)) return;
      _pending = _pending?.copyWith(failed: true);
      rethrow;
    } finally {
      if (ref.mounted && buildId == _buildId) _setSending(false);
    }
  }
}

final supportChatControllerProvider =
    AsyncNotifierProvider.autoDispose<SupportChatController, SupportChat>(
  SupportChatController.new,
  // Không tự thử lại: mỗi lần là một POST /firebase/token (throttle 10/phút); màn có nút "Thử lại".
  retry: (_, _) => null,
);
