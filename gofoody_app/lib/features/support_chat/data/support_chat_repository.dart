import 'package:cloud_firestore/cloud_firestore.dart';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/config/firebase_app.dart';
import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_client.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/firebase_identity.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import '../support_chat_strings.dart';
import 'support_message.dart';

/// Rules giới hạn `text` 1000; `size()` của Rules đếm theo UTF-16 (đã đo trên emulator), khớp `String.length`.
const maxTextLength = 1000;
const _maxPreview = 200;
const _maxName = 100;

/// Cắt đúng [max] đơn vị UTF-16; không để lại nửa emoji (Rules yêu cầu bản xem trước dài đúng [max]).
String clampText(String text, int max) {
  if (text.length <= max) return text;
  final last = text.codeUnitAt(max - 1);
  final splitsEmoji = last >= 0xD800 && last <= 0xDBFF;
  return splitsEmoji ? '${text.substring(0, max - 1)}…' : text.substring(0, max);
}

Map<String, dynamic> messageData(String roomId, String text, {String? imageUrl}) => {
      'senderId': roomId, // uid của khách chính là id phòng
      'senderRole': 'customer',
      'text': text,
      'createdAt': FieldValue.serverTimestamp(),
      'readAt': null,
      'imageUrl': ?imageUrl, // tin chữ giữ đúng 5 khóa như Rules cũ
    };

Map<String, dynamic> newRoomData(String roomId, String customerName, String text, String messageId) => {
      'customerId': roomId,
      'customerName': clampText(customerName, _maxName),
      'lastMessage': clampText(text, _maxPreview),
      'lastMessageAt': FieldValue.serverTimestamp(),
      'lastSenderRole': 'customer',
      'lastMessageId': messageId,
      'unreadForStaff': 1,
      'unreadForCustomer': 0,
      'updatedAt': FieldValue.serverTimestamp(),
    };

Map<String, dynamic> sendUpdateData(String text, String messageId) => {
      'lastMessage': clampText(text, _maxPreview),
      'lastMessageAt': FieldValue.serverTimestamp(),
      'lastSenderRole': 'customer',
      'lastMessageId': messageId,
      'unreadForStaff': FieldValue.increment(1),
      'updatedAt': FieldValue.serverTimestamp(),
    };

/// Lỗi Firebase → [ApiException] để màn hình dùng chung `ErrorView`/SnackBar.
ApiException supportChatError(String firebaseCode) => switch (firebaseCode) {
      'permission-denied' => ApiException.app(code: 'FORBIDDEN', text: SupportChatStrings.forbidden),
      'unavailable' || 'network-request-failed' =>
        ApiException.app(code: ApiException.networkError, text: AppStrings.networkError),
      _ => ApiException.app(code: 'UNKNOWN', text: SupportChatStrings.failed),
    };

Future<T> _guard<T>(Future<T> Function() call) async {
  try {
    return await call();
  } on FirebaseException catch (e) {
    throw supportChatError(e.code);
  }
}

typedef SupportSnapshot = ({List<SupportMessage> messages, bool fromCache});

/// Một trang = một batch; Rules đánh dấu đọc hiện không gọi get/exists nên chỉ vướng trần 500 ghi.
const markPageSize = 50;
const _markRounds = 3;

/// Tách khỏi Firestore để test được thứ tự ghi; cùng giao thức với `markRoomRead` của Admin (admin-chat-core.js).
abstract interface class MarkReadStore {
  Future<({int unread, String? lastMessageId})?> readRoom();
  Future<({int size, Object? cursor, List<String> unreadIds})> page(Object? cursor);
  Future<void> mark(List<String> ids);
  Future<bool> clearCounter(String? lastMessageId);
}

/// Đánh dấu hết tin chưa đọc rồi mới về 0 bộ đếm, nên bộ đếm còn dương nghĩa là còn việc: lỗi giữa chừng thì lần sau làm tiếp.
/// [loaded]: số tin đang hiện trên màn hình, phải quét hết kể cả khi bộ đếm đã đủ (dữ liệu cũ có thể lệch).
Future<void> markRoomRead(MarkReadStore store, {int loaded = 0}) async {
  ApiException? denied;
  for (var round = 0; round < _markRounds; round++) {
    final room = await store.readRoom();
    if (room == null) return;
    denied = null;
    try {
      // Đếm lại từng vòng: bộ đếm có thể đã bị thiết bị khác hạ, tin vừa đánh dấu không còn nằm trong room.unread.
      var marked = 0;
      Object? cursor;
      var scanned = 0;
      var more = true;
      while (more && (scanned < loaded || marked < room.unread)) {
        final page = await store.page(cursor);
        if (page.unreadIds.isNotEmpty) {
          await store.mark(page.unreadIds);
          marked += page.unreadIds.length;
        }
        scanned += page.size;
        cursor = page.cursor;
        more = page.size == markPageSize;
      }
    } on ApiException catch (e) {
      // Thiết bị khác vừa đánh dấu trùng làm Rules từ chối cả batch: đọc lại rồi làm tiếp phần còn thiếu.
      if (e.code != 'FORBIDDEN') rethrow;
      denied = e;
      continue;
    }
    if (await store.clearCounter(room.lastMessageId)) return;
  }
  if (denied != null) throw denied;
}

/// Luôn đọc từ server: cache có thể thiếu tin.
/// [_live] (vé + danh tính Firebase của phiên mở phòng) được kiểm NGAY TRƯỚC mỗi lệnh gửi tới Firestore, kể cả mỗi
/// lần SDK chạy lại callback của transaction: phiên đổi giữa các lô → dừng, không ghi tiếp.
class _FirestoreMarkStore implements MarkReadStore {
  _FirestoreMarkStore(this._room, this._live);

  final DocumentReference<Map<String, dynamic>> _room;
  final bool Function() _live;

  static const _server = GetOptions(source: Source.server);

  void _check() {
    if (!_live()) throw ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);
  }

  int _unread(Map<String, dynamic>? room) => parseOrThrow(() => room!['unreadForCustomer'] as int);

  @override
  Future<({int unread, String? lastMessageId})?> readRoom() => _guard(() async {
        _check();
        final snap = await _room.get(_server);
        if (!snap.exists) return null;
        return (unread: _unread(snap.data()), lastMessageId: snap.data()!['lastMessageId'] as String?);
      });

  @override
  Future<({int size, Object? cursor, List<String> unreadIds})> page(Object? cursor) => _guard(() async {
        _check();
        var query = _room.collection('messages').orderBy('createdAt', descending: true);
        if (cursor != null) query = query.startAfterDocument(cursor as DocumentSnapshot);
        final snap = await query.limit(markPageSize).get(_server);
        return (
          size: snap.size,
          cursor: snap.docs.isEmpty ? null : snap.docs.last,
          unreadIds: [
            for (final d in snap.docs)
              if (SupportMessage.fromMap(d.id, d.data()).isUnreadFromStore) d.id,
          ],
        );
      });

  @override
  Future<void> mark(List<String> ids) async {
    _check();
    final batch = FirebaseFirestore.instance.batch();
    for (final id in ids) {
      batch.update(_room.collection('messages').doc(id), {'readAt': FieldValue.serverTimestamp()});
    }
    return _guard(batch.commit);
  }

  /// Mọi lần gửi tin đều đổi lastMessageId trong cùng batch; transaction đọc phòng nên tin mới chen vào sẽ không bị về 0 đè lên.
  @override
  Future<bool> clearCounter(String? lastMessageId) => _guard(
        () => FirebaseFirestore.instance.runTransaction((tx) async {
          _check(); // mỗi lần SDK chạy (kể cả chạy lại) đều kiểm phiên trước khi đọc/ghi
          final snap = await tx.get(_room);
          if (snap.data()?['lastMessageId'] != lastMessageId) return false;
          _check(); // sau await: callback ném lỗi → transaction không commit
          if (_unread(snap.data()) > 0) {
            tx.update(_room, {'unreadForCustomer': 0, 'updatedAt': FieldValue.serverTimestamp()});
          }
          return true;
        }),
      );
}

/// Chat khách ↔ cửa hàng: Custom Token từ Laravel + Firestore.
/// Đăng nhập/đăng xuất Firebase Auth chỉ qua [FirebaseIdentity] (không gọi SDK Auth trực tiếp ở đây).
class SupportChatRepository {
  SupportChatRepository(this._api, this._identity);

  final ApiClient _api;
  final FirebaseIdentity _identity;

  static Future<void>? _ready;

  /// Khởi tạo lười: thiếu cấu hình Firebase chỉ ảnh hưởng chat, không ảnh hưởng các luồng khác.
  static Future<void> _ensureFirebase() => _ready ??= () async {
        try {
          await ensureFirebaseApp(); // dùng chung với push
          // Không lưu tin nhắn xuống máy: thiết bị dùng chung không còn dữ liệu của khách trước.
          FirebaseFirestore.instance.settings = const Settings(persistenceEnabled: false);
        } catch (_) {
          _ready = null;
          rethrow;
        }
      }();

  DocumentReference<Map<String, dynamic>> _room(String roomId) =>
      FirebaseFirestore.instance.collection('support_rooms').doc(roomId);

  /// Token phải đúng của [userId]; lệch (phản hồi cũ của tài khoản khác) thì không dùng.
  /// [ticket] (cả [signIn]/[uploadImage]): vé của phiên mà phòng chat thuộc về; phiên đã đổi → chặn
  /// trước khi gửi.
  Future<({String token, String uid})> fetchToken(int userId, {SessionTicket? ticket}) async {
    final d = (await _api.post('/firebase/token', ticket: ticket)).dataMap;
    final result = parseOrThrow(() => (token: d['firebase_token'] as String, uid: d['uid'] as String));
    if (result.uid != 'u_$userId') throw ApiException.parse();
    return result;
  }

  /// Khởi tạo Firestore (cấu hình không lưu xuống máy). Test thay bằng bản rỗng vì không có plugin.
  @visibleForTesting
  Future<void> prepareFirestore() => _ensureFirebase();

  /// Luôn xin token mới (backend kiểm tra lại tài khoản) rồi để [FirebaseIdentity] đăng nhập SDK cho đúng phiên [ticket].
  /// Không có vé → không đăng nhập (danh tính Firebase luôn gắn với một phiên).
  Future<String> signIn(int userId, {SessionTicket? ticket}) async {
    if (!_identity.available) {
      throw ApiException.app(code: 'NOT_CONFIGURED', text: SupportChatStrings.notConfigured);
    }
    if (ticket == null) throw ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);
    final uid = 'u_$userId';
    await _guard(() => _identity.acquire(ticket, uid, () async {
          await prepareFirestore();
          return (await fetchToken(userId, ticket: ticket)).token;
        }));
    return uid;
  }

  /// Danh tính Firebase đang gắn đúng phiên [ticket] và phòng [roomId]; kiểm ngay trước mỗi lệnh ghi Firestore.
  bool identityReady(SessionTicket? ticket, String roomId) => _identity.isReady(ticket, roomId);

  /// `unreadForCustomer` của phòng; phòng chưa tồn tại → null.
  Future<int?> roomUnread(String roomId) => _guard(() async {
        final room = await _room(roomId).get();
        return room.exists ? parseOrThrow(() => room.data()!['unreadForCustomer'] as int) : null;
      });

  /// [limit] tin mới nhất, mới → cũ. Có metadata để biết tin nào chưa tới server, snapshot nào mới chỉ từ cache.
  Stream<SupportSnapshot> watchMessages(String roomId, {int limit = markPageSize}) => _room(roomId)
      .collection('messages')
      .orderBy('createdAt', descending: true)
      .limit(limit)
      .snapshots(includeMetadataChanges: true)
      .map((s) => (
            messages: [
              for (final d in s.docs) SupportMessage.fromMap(d.id, d.data(), pending: d.metadata.hasPendingWrites),
            ],
            fromCache: s.metadata.isFromCache,
          ))
      .handleError((Object e, StackTrace st) {
        Error.throwWithStackTrace(e is FirebaseException ? supportChatError(e.code) : e, st);
      });

  /// Upload qua backend → Cloudinary (backend timeout 30s) nên chờ 60s như avatar.
  static const uploadTimeout = Duration(seconds: 60);

  /// Laravel upload vào thư mục phòng của chính khách, trả URL công khai để ghi vào tin.
  Future<String> uploadImage(XFile file, {SessionTicket? ticket}) async {
    final form = FormData.fromMap({
      'image': MultipartFile.fromBytes(await file.readAsBytes(), filename: file.name),
    });
    final res = await _api.post(
      '/support-chat/images',
      data: form,
      options: Options(sendTimeout: uploadTimeout, receiveTimeout: uploadTimeout),
      ticket: ticket, // vé chụp trước khi đọc file: phiên đổi trong lúc đọc → không gửi bằng phiên mới
    );
    return parseOrThrow(() => res.dataMap['image_url'] as String);
  }

  /// Id tin tạo trước để gửi lại đúng tin cũ: Rules chặn ghi đè nên không bao giờ nhân đôi.
  String newMessageId(String roomId) => _room(roomId).collection('messages').doc().id;

  /// Đọc từ server: lượt gửi trước có thể đã tới nơi dù app nhận lỗi.
  Future<bool> messageExists(String roomId, String messageId) => _guard(() async =>
      (await _room(roomId).collection('messages').doc(messageId).get(const GetOptions(source: Source.server))).exists);

  /// Tin và phòng trong cùng một WriteBatch (Rules kiểm `lastMessageId`).
  Future<void> send(
    String roomId,
    String customerName,
    String text, {
    required bool createRoom,
    String? imageUrl,
    String? messageId,
  }) {
    final room = _room(roomId);
    final message = room.collection('messages').doc(messageId);
    final batch = FirebaseFirestore.instance.batch()..set(message, messageData(roomId, text, imageUrl: imageUrl));
    if (createRoom) {
      batch.set(room, newRoomData(roomId, customerName, text, message.id));
    } else {
      batch.update(room, sendUpdateData(text, message.id));
    }
    return _guard(batch.commit);
  }

  /// Tin của cửa hàng → `readAt` theo từng lô, xong hết mới `unreadForCustomer: 0`.
  /// [ticket] = phiên mở phòng; mọi lệnh của lượt đánh dấu kiểm vé + danh tính ngay trước khi gửi.
  Future<void> markAllRead(String roomId, {required int scan, SessionTicket? ticket}) =>
      markRoomRead(_FirestoreMarkStore(_room(roomId), () => _identity.isReady(ticket, roomId)), loaded: scan);
}

final supportChatRepositoryProvider = Provider<SupportChatRepository>(
  (ref) => SupportChatRepository(ref.watch(apiClientProvider), ref.watch(firebaseIdentityProvider)),
);
