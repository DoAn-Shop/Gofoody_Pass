import 'dart:async';

import 'package:firebase_auth/firebase_auth.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../config/env.dart';
import '../config/firebase_app.dart';
import '../l10n/app_strings.dart';
import '../network/api_exception.dart';
import 'session_coordinator.dart';

/// Lớp mỏng quanh Firebase Auth SDK; chỉ [FirebaseIdentity] gọi (test thay bằng bản giả, không gọi Firebase thật).
abstract interface class FirebaseAuthPort {
  /// Có cấu hình Firebase (dart-define) hay không.
  bool get available;

  /// Khởi tạo Firebase (gọi lại được). Ném khi không khởi tạo được.
  Future<void> ensureReady();

  /// uid SDK đang giữ; `null` khi chưa khởi tạo hoặc chưa đăng nhập.
  String? get currentUid;

  Future<void> signInWithCustomToken(String token);

  Future<void> signOut();
}

class _SdkAuthPort implements FirebaseAuthPort {
  bool _ready = false;

  @override
  bool get available => Env.firebaseConfigured;

  @override
  Future<void> ensureReady() async {
    if (!available) return;
    await ensureFirebaseApp();
    _ready = true;
  }

  @override
  String? get currentUid => _ready ? FirebaseAuth.instance.currentUser?.uid : null;

  @override
  Future<void> signInWithCustomToken(String token) => FirebaseAuth.instance.signInWithCustomToken(token);

  @override
  Future<void> signOut() => FirebaseAuth.instance.signOut();
}

/// Nơi DUY NHẤT đổi danh tính Firebase Auth của app. Danh tính chỉ "dùng được" khi gắn với đúng một phiên
/// GoFoody (vé [SessionTicket]: tài khoản + thế hệ + credential), không chỉ theo uid: A-gen1 và A-gen3 cùng uid vẫn khác.
///
/// - Mọi lệnh SDK (đăng nhập/đăng xuất) chạy tuần tự trong một hàng đợi: lệnh cũ chưa xong thì lệnh mới chờ, không chồng
///   lên nhau. Future SDK đã gửi không hủy được; kết quả về muộn được kiểm lại trong chính bước đó.
/// - Phiên đổi (đăng xuất, 401, đổi tài khoản, rollback, khôi phục) → xếp một bước dọn: SDK đang giữ danh tính không thuộc
///   phiên hiện tại thì đăng xuất cục bộ. Không chờ bước này mới cho đăng xuất Laravel xong; không thu hồi trên server.
/// - Khởi động: không tin danh tính SDK còn lưu từ lần chạy trước (kể cả cùng uid) → dọn; chat xin custom token mới.
/// - Firestore Rules vẫn là lớp phân quyền thật; lớp này chỉ bảo đảm app không dùng danh tính sai phiên.
class FirebaseIdentity {
  FirebaseIdentity(this._session, this._port) {
    _session.context.addListener(_onSession);
    _enqueue(_reconcile).ignore();
  }

  /// Giới hạn CHỜ của người gọi [acquire]; bước SDK vẫn ở trong hàng đợi và tự kiểm phiên khi chạy xong.
  @visibleForTesting
  static Duration acquireTimeout = const Duration(seconds: 30);

  final SessionCoordinator _session;
  final FirebaseAuthPort _port;
  Future<void> _tail = Future.value();
  ({SessionTicket ticket, String uid})? _bound;
  bool _cleanupFailed = false;

  bool get available => _port.available;

  /// Lần dọn gần nhất lỗi (SDK có thể còn giữ danh tính cũ). Không thao tác riêng tư nào dùng được danh tính đó vì
  /// [isReady] đã `false`; lần dọn sau thử lại.
  bool get cleanupUnconfirmed => _cleanupFailed;

  Future<T> _enqueue<T>(Future<T> Function() step) {
    final result = _tail.then((_) => step());
    _tail = result.then((_) {}, onError: (_) {});
    return result;
  }

  void _onSession() {
    final b = _bound;
    if (b == null || !_session.isCurrent(b.ticket)) _enqueue(_reconcile).ignore();
  }

  static ApiException _stale() => ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);

  Future<void> _reconcile() async {
    final b = _bound;
    if (b != null && _session.isCurrent(b.ticket) && _port.currentUid == b.uid) return;
    _bound = null;
    try {
      await _port.ensureReady();
      if (_port.currentUid != null) await _port.signOut();
      _cleanupFailed = false;
    } catch (_) {
      _cleanupFailed = true;
    }
  }

  Future<void> _signOutQuietly() async {
    try {
      if (_port.currentUid != null) await _port.signOut();
    } catch (_) {
      _cleanupFailed = true;
    }
  }

  /// Gắn danh tính Firebase [uid] cho phiên [t]: [token] xin custom token (request mang vé [t]) ngoài hàng đợi, rồi đăng
  /// nhập SDK trong hàng đợi. Kiểm phiên trước/sau khi xin token, trước và sau khi đăng nhập SDK; phiên đã đổi → đăng xuất
  /// danh tính vừa tạo, ném `SESSION_CHANGED`. uid SDK lệch → đăng xuất, ném lỗi parse. Chờ quá [acquireTimeout] → ném
  /// `TIMEOUT` (bước SDK vẫn chạy nốt trong hàng đợi, không bị giải phóng sớm).
  Future<void> acquire(SessionTicket t, String uid, Future<String> Function() token) async {
    // Khách/recovery (vé không có credential) không bao giờ có danh tính Firebase riêng tư.
    if (t.isGuest || !_session.isCurrent(t)) throw _stale();
    final custom = await token();
    if (!_session.isCurrent(t)) throw _stale();
    final step = _enqueue(() async {
      if (!_session.isCurrent(t)) throw _stale();
      _bound = null;
      try {
        await _port.ensureReady();
        await _port.signInWithCustomToken(custom);
      } catch (_) {
        await _signOutQuietly();
        rethrow;
      }
      if (!_session.isCurrent(t)) {
        await _signOutQuietly();
        throw _stale();
      }
      if (_port.currentUid != uid) {
        await _signOutQuietly();
        throw ApiException.parse();
      }
      _bound = (ticket: t, uid: uid);
    });
    try {
      await step.timeout(acquireTimeout);
    } on TimeoutException {
      step.ignore();
      throw ApiException.app(code: ApiException.timeout, text: AppStrings.timeoutError);
    }
  }

  /// Danh tính SDK hiện tại đúng là [uid] của phiên [t] và [t] vẫn là phiên đang dùng. Kiểm ngay trước mỗi thao tác
  /// Firestore riêng tư (gửi, đánh dấu đọc, nhận snapshot).
  bool isReady(SessionTicket? t, String uid) {
    final b = _bound;
    return t != null &&
        b != null &&
        b.uid == uid &&
        _session.isCurrent(t) &&
        _session.isCurrent(b.ticket) &&
        _port.currentUid == uid;
  }

  /// Server vừa tăng phiên bản ủy quyền của chính tài khoản này (tự đổi mật khẩu) → danh tính đang gắn mang
  /// claim `av` cũ, Rules sẽ từ chối. Bỏ gắn ngay (mọi thao tác Firestore dừng) + đăng xuất SDK trong hàng đợi; lần mở
  /// chat sau [acquire] xin custom token MỚI bằng phiên Laravel hiện tại (vẫn hợp lệ sau đổi mật khẩu).
  Future<void> invalidate() {
    _bound = null;
    return _enqueue(_reconcile);
  }

  /// Seam cho cổng chuyển phiên (nối qua `AccountTransitionGate`): chờ bước dọn chạy xong. `true` = SDK không còn danh tính
  /// nào ngoài danh tính của phiên hiện tại. Quá [timeout] hoặc dọn lỗi → `false` (không coi là đã dọn).
  Future<bool> settle({Duration timeout = const Duration(seconds: 10)}) async {
    final step = _enqueue(_reconcile);
    try {
      await step.timeout(timeout);
    } on TimeoutException {
      step.ignore();
      return false;
    }
    final b = _bound;
    return !_cleanupFailed && (b == null ? _port.currentUid == null : _session.isCurrent(b.ticket));
  }

  void dispose() => _session.context.removeListener(_onSession);
}

final firebaseAuthPortProvider = Provider<FirebaseAuthPort>((ref) => _SdkAuthPort());

final firebaseIdentityProvider = Provider<FirebaseIdentity>((ref) {
  final identity = FirebaseIdentity(ref.watch(sessionCoordinatorProvider), ref.watch(firebaseAuthPortProvider));
  ref.onDispose(identity.dispose);
  return identity;
});
