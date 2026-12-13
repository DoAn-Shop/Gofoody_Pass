import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'account_registry.dart';

export 'account_registry.dart' show RegistryIssue, SavedAccount, SavedAccountStatus, maxSavedAccounts;

part 'operation_registry.dart';

/// `restoring` = đã có credential nhưng chưa xác minh danh tính bằng `/me`; `recovery` = registry lỗi.
/// `transition` = đang đổi phiên đang dùng sang tài khoản khác: mọi request thường bị chặn, chưa có tài khoản
/// nào là phiên đang dùng. Tài khoản đích đang xác minh (`GET /me` bằng vé riêng) KHÔNG làm đổi phase.
enum SessionPhase { guest, restoring, active, recovery, transition }

/// Phiên đang dùng (bất biến). [generation] tăng ở MỌI lần đổi phiên (đăng nhập, hết hạn, đăng xuất), nên
/// A-gen1 → B-gen2 → A-gen3 phân biệt được dù cùng user id. Không chứa token.
@immutable
class SessionContext {
  const SessionContext._(this.generation, this.phase, this.accountId, this._credRef);

  final int generation;
  final SessionPhase phase;
  final int? accountId;
  final String? _credRef;

  bool get hasCredential => _credRef != null;

  @override
  String toString() => 'SessionContext(gen=$generation, ${phase.name}, account=$accountId)';

  /// Cùng credential (không lộ ref/token). Rollback/khôi phục tăng [generation] nhưng giữ credential.
  bool sameCredential(SessionContext other) => _credRef == other._credRef;
}

/// `session` = request thường của phiên đang dùng. Hai loại còn lại chỉ [SessionCoordinator] cấp và chỉ gọi được
/// đúng một endpoint: không dùng credential tài khoản khác để gọi API riêng tư tùy ý.
/// `detachPush` = gỡ FCM của phiên ĐANG RỜI trong lúc chuyển phiên (cổng), chỉ `DELETE /me/fcm-token`.
enum TicketPurpose { session, verifyIdentity, revoke, detachPush }

/// Khóa trong `RequestOptions.extra`; giá trị là [SessionTicket] (không phải token).
const sessionTicketKey = 'gf_session';

/// Vé gắn một request với phiên lúc thao tác BẮT ĐẦU. `final class` + constructor private: code ngoài file này
/// không tạo hay giả mạo được vé.
@immutable
final class SessionTicket {
  const SessionTicket._(this.generation, this.purpose, this._credRef, this.accountId, [this._op]);

  final int generation;
  final TicketPurpose purpose;
  final String? _credRef;
  final int? accountId;

  /// Vé của một thao tác quan trọng → interceptor đánh dấu "đã gửi" đúng lúc cho request đi.
  final CriticalOperation? _op;

  bool get isGuest => _credRef == null;

  bool allows(String method, String path) => switch (purpose) {
    TicketPurpose.session => true,
    TicketPurpose.verifyIdentity => method == 'GET' && path == '/me',
    TicketPurpose.revoke => method == 'POST' && path == '/auth/logout',
    TicketPurpose.detachPush => method == 'DELETE' && path == '/me/fcm-token',
  };

  @override
  String toString() => 'SessionTicket(gen=$generation, ${purpose.name})';
}

/// Request bị chặn trước khi gửi: phiên đã đổi (`stale`), vé dùng sai endpoint (`purpose`) hoặc credential không còn.
class SessionChangedException implements Exception {
  const SessionChangedException(this.reason);
  final String reason;

  @override
  String toString() => 'SessionChangedException($reason)';
}

/// Không lưu được phiên vừa đăng nhập. [revoke]: vé để thu hồi token server vừa cấp (máy không giữ nó).
class SessionActivationException implements Exception {
  const SessionActivationException(this.code, this.revoke);

  static const storageError = 'SESSION_STORAGE_ERROR';
  static const accountsFull = 'SAVED_ACCOUNTS_FULL';

  /// Registry trên máy đang lỗi và đọc lại vẫn lỗi; cần màn khôi phục, "thử lại" không đủ.
  static const recoveryRequired = 'SESSION_RECOVERY_REQUIRED';

  /// Người dùng đã làm thao tác vòng đời mới hơn (đăng xuất, đăng nhập khác, hủy) trong lúc chờ server.
  static const superseded = 'SESSION_SUPERSEDED';

  /// Đăng nhập lại cho tài khoản A nhưng server trả tài khoản khác.
  static const identityMismatch = 'ACCOUNT_IDENTITY_MISMATCH';

  /// Vai trò không thuộc app.
  static const notAllowed = 'ACCOUNT_NOT_ALLOWED';

  /// Kích hoạt sẽ thay phiên của tài khoản khác mà cổng bảo mật ([TransitionGate]) chưa cho phép.
  static const switchBlocked = 'ACCOUNT_SWITCH_UNAVAILABLE';

  /// Dữ liệu riêng lần gỡ trước của chính tài khoản này chưa dọn xong (không để dữ liệu đã yêu cầu xóa sống lại).
  static const cleanupPending = 'ACCOUNT_CLEANUP_PENDING';

  /// Phiên đang dùng còn thao tác quan trọng chưa kết thúc an toàn → không thay phiên.
  static const operationBusy = 'ACCOUNT_OPERATION_PENDING';

  final String code;
  final SessionTicket revoke;

  @override
  String toString() => 'SessionActivationException($code)';
}

/// Danh tính từ server (login hoặc `/me`); `core` không import `AppUser` của `features`.
typedef SessionIdentity = ({int id, String role, String name, String email, String? phone, String? avatarUrl});

/// [clean] = false khi chưa xóa xong trên máy (registry hoặc credential); phiên vẫn đã bị chặn trong RAM.
/// [accountId] = tài khoản vừa bị đăng xuất (để dọn dữ liệu riêng của đúng tài khoản đó).
/// [wasActive] = đó là phiên đang dùng (chỉ khi đó mới gửi kèm FCM token của máy).
typedef SignOutResult = ({SessionTicket? revoke, bool clean, int? accountId, bool wasActive});

const SignOutResult _nothing = (revoke: null, clean: true, accountId: null, wasActive: false);

/// Ý định đăng nhập/thêm/đăng nhập lại, lấy TRƯỚC khi gọi server. Thao tác vòng đời mới hơn (đăng xuất, gỡ,
/// đổi, đăng nhập khác, hủy) làm ý định cũ hết hiệu lực: phản hồi đến sau không được kích hoạt. [expectUserId] =
/// đăng nhập lại đúng tài khoản đó (server trả người khác → từ chối).
final class SignInIntent {
  const SignInIntent._(this._id, this.expectUserId);
  final int _id;
  final int? expectUserId;
}

enum SwitchOutcome {
  switched,
  alreadyActive,
  notFound,

  /// Tài khoản đích hết hạn/bị thu hồi/mất credential: cần đăng nhập lại đúng tài khoản đó.
  needsReauth,

  /// Lỗi mạng/quá hạn/kho đọc lỗi: tài khoản hiện tại giữ nguyên, đích KHÔNG bị đánh dấu hết hạn.
  unavailable,
  identityMismatch,
  notAllowed,
  superseded,

  /// Cổng bảo mật chưa cho đổi.
  blocked,

  /// Phiên hiện tại còn thao tác quan trọng chưa kết thúc (xem [OperationRegistry.blocking]); không đổi gì,
  /// phiên/màn/thao tác hiện tại giữ nguyên (thế hệ không đổi).
  busy,

  /// Ghi con trỏ lỗi, đọc lại thấy máy vẫn giữ bản cũ → phiên cũ được khôi phục.
  storageError,

  /// Không xác định được trạng thái trên máy → fail-closed về recovery.
  recovery,
}

/// Điều kiện bảo mật trước khi phiên đang dùng đổi sang tài khoản khác: dọn state riêng, điều hướng + thao tác
/// quan trọng, Firebase/FCM. Chạy khi request thường đã bị chặn; `false`/lỗi → không đổi, phiên cũ quay lại.
typedef TransitionGate = Future<bool> Function(SessionContext from, int toUserId);

enum _Persist { written, kept, unknown }

/// Nguồn duy nhất của phiên trên máy: registry nhiều tài khoản, con trỏ tài khoản đang dùng, token
/// (chỉ trong RAM + secure storage, không ra khỏi `core`). Mọi thao tác ghi chạy tuần tự.
/// Vòng đời nội bộ gồm đổi/thêm/đăng nhập lại/gỡ/đăng xuất tất cả; mọi lần đổi
/// phiên sang tài khoản khác đều qua [TransitionGate], mặc định đóng.
class SessionCoordinator {
  SessionCoordinator([FlutterSecureStorage? storage, TransitionGate? gate])
    : _store = AccountRegistryStore(storage),
      _gate = gate ?? closedGate,
      _gateFixed = gate != null;

  /// App chỉ cho khách hàng và shipper.
  static const appRoles = {'customer', 'shipper'};

  /// Cổng mặc định khi chưa nối cổng thật: KHÔNG đổi phiên sang tài khoản khác.
  /// Không có cờ bật tắt: chỉ test truyền cổng giả qua constructor.
  static Future<bool> closedGate(SessionContext from, int toUserId) async => false;

  /// Giới hạn chờ `GET /me` của tài khoản đích; quá hạn → `unavailable` và vé xác minh bị thu hồi.
  @visibleForTesting
  static Duration verifyTimeout = const Duration(seconds: 20);

  /// Giới hạn TOÀN BỘ cổng (FCM + Firebase). Quá hạn → không đổi (fail-closed); đăng xuất/401 xếp sau cổng trong hàng
  /// đợi nên không bao giờ bị khóa quá mức này.
  @visibleForTesting
  static Duration gateTimeout = const Duration(seconds: 30);

  final AccountRegistryStore _store;
  TransitionGate _gate;
  final bool _gateFixed;

  /// Nối cổng chuyển phiên thật khi bản phát hành bật đổi tài khoản (xem `account_switch.dart`). `null` = về cổng
  /// đóng. Cổng truyền qua constructor (test) không bị thay. Không bật thì production vẫn [closedGate].
  void bindGate(TransitionGate? gate) {
    if (!_gateFixed) _gate = gate ?? closedGate;
  }

  /// Bộ đếm ý định vòng đời: tăng ĐỒNG BỘ ngay khi thao tác bắt đầu (trước mọi await) nên thứ tự là thứ tự
  /// người dùng bấm, không phải thứ tự server trả lời.
  int _intent = 0;

  /// Phiên người dùng đang rời khi phase = transition (đăng xuất lúc đó nhắm đúng phiên này).
  SessionContext? _leaving;

  /// Tăng 1 khi server từ chối phiên đang dùng (401 UNAUTHENTICATED) → AuthController về khách.
  final sessionExpired = ValueNotifier<int>(0);

  final context = ValueNotifier<SessionContext>(const SessionContext._(0, SessionPhase.guest, null, null));

  /// credRef → token: phiên đang dùng và tài khoản đang được xác minh. Không có toString in token.
  final _vault = <String, String>{};

  /// Token chờ thu hồi trên server; chỉ trong RAM, bỏ khi lệnh thu hồi xong (không lưu để thử lại).
  final _revoking = <String, String>{};

  AccountRegistry _registry = const AccountRegistry();
  RegistryIssue? _issue;

  /// Phiên đang dùng đến từ `auth_token` cũ, chưa migrate (registry chưa tồn tại).
  bool _legacy = false;
  Future<void>? _loading;
  Future<void> _tail = Future.value();

  SessionContext get current => context.value;
  RegistryIssue? get recoveryIssue => _issue;
  List<SavedAccount> get savedAccounts => List.unmodifiable(_registry.accounts);

  /// Tài khoản đã gỡ mà dữ liệu riêng trên máy chưa dọn xong; AuthController dọn lại rồi gọi [cleanupDone].
  List<int> get pendingCleanup => List.unmodifiable(_registry.pendingCleanup);

  Future<T> _serial<T>(Future<T> Function() op) {
    final result = _tail.then((_) => op());
    _tail = result.then((_) {}, onError: (_) {});
    return result;
  }

  Future<void> _ensureLoaded() => _loading ??= _serial(_load);

  Future<T> _locked<T>(Future<T> Function() op) async {
    await _ensureLoaded();
    return _serial(op);
  }

  /// Thao tác quan trọng của phiên (chỉ RAM).
  late final operations = OperationRegistry._(this);

  void _set(SessionPhase phase, {int? accountId, String? ref, bool bump = true}) {
    final c = context.value;
    if (phase != SessionPhase.transition) _leaving = null;
    final next = SessionContext._(bump ? c.generation + 1 : c.generation, phase, accountId, ref);
    operations._sessionChanged(next); // trước khi báo listener: không ai thấy phiên mới mà thao tác cũ còn "đang chạy"
    context.value = next;
  }

  // ---------------------------------------------------------------- ý định vòng đời

  SignInIntent beginSignIn({int? expectUserId}) => SignInIntent._(++_intent, expectUserId);

  /// Người dùng hủy thêm/đăng nhập lại: phản hồi đến sau (kể cả Google không hủy được request) không được kích hoạt.
  void cancelSignIn(SignInIntent intent) {
    if (intent._id == _intent) _intent++;
  }

  bool _superseded(SignInIntent? intent) => intent != null && intent._id != _intent;

  /// Đổi phiên đang dùng sang tài khoản khác: chặn request thường TRƯỚC, rồi hỏi cổng. Không qua → phiên cũ quay lại
  /// (thế hệ mới: thao tác dở của phiên cũ đã bị hủy – fail-closed).
  /// `null` = cổng cho qua nhưng [intent] đã bị thay trong lúc chờ cổng (hủy/đăng xuất/gỡ/đăng nhập khác) →
  /// hủy TRƯỚC điểm commit (chưa ghi gì), phiên cũ quay lại. Điểm commit = lúc bắt đầu ghi con trỏ/credential.
  Future<bool?> _enterTransition(SessionContext from, int toUserId, SignInIntent? intent) async {
    _set(SessionPhase.transition);
    _leaving = from;
    bool ok;
    try {
      ok = await _gate(from, toUserId).timeout(gateTimeout);
    } catch (_) {
      ok = false; // lỗi hoặc quá hạn: không đổi
    }
    final cancelled = ok && _superseded(intent);
    if (!ok || cancelled) _restore(from);
    return cancelled ? null : ok;
  }

  void _restore(SessionContext from) => _set(from.phase, accountId: from.accountId, ref: from._credRef);

  /// Ghi registry rồi xác minh trạng thái thật trên máy khi lệnh ghi báo lỗi (không tin RAM).
  Future<_Persist> _persist(AccountRegistry next) async {
    try {
      await _store.write(next);
      _registry = next;
      return _Persist.written;
    } catch (_) {}
    final raw = (await _store.read()).registry?.encode();
    if (raw == next.encode()) {
      _registry = next;
      return _Persist.written;
    }
    return raw != null && raw == _registry.encode() ? _Persist.kept : _Persist.unknown;
  }

  static Future<bool> _attempt(Future<void> Function() op) async {
    try {
      await op();
      return true;
    } catch (_) {
      return false;
    }
  }

  // ---------------------------------------------------------------- khởi động / migration

  Future<void> _load() async {
    _vault.clear();
    _legacy = false;
    _issue = null;
    final read = await _store.read();
    if (read.issue != null) return _recover(read.issue!);
    final registry = read.registry;
    if (registry == null) {
      // Chưa có registry: bản cài cũ một tài khoản. auth_token (nếu có) dùng tạm, migrate sau khi /me xác minh.
      final String? legacy;
      try {
        legacy = await _store.readLegacy();
      } catch (_) {
        return _recover(RegistryIssue.readFailed);
      }
      _registry = const AccountRegistry();
      if (legacy == null) return _set(SessionPhase.guest);
      final ref = AccountRegistryStore.newRef();
      _vault[ref] = legacy;
      _legacy = true;
      return _set(SessionPhase.restoring, ref: ref);
    }
    _registry = registry;
    // Đã có registry: auth_token còn sót chỉ để xóa, không bao giờ đọc làm credential (không hồi sinh sau đăng xuất).
    await _attempt(_store.deleteLegacy);
    await _attempt(() => _store.sweepOrphans(registry));
    final active = registry.active;
    if (active == null) {
      if (registry.activeRef != null) await _save(AccountRegistry(accounts: registry.accounts));
      return _set(SessionPhase.guest);
    }
    final String? token;
    try {
      token = await _store.readCredential(active.credRef!);
    } catch (_) {
      return _recover(RegistryIssue.readFailed);
    }
    if (token == null) {
      // Con trỏ trỏ tới credential không còn: không kích hoạt; bỏ mục đó vì không còn gì để khôi phục.
      await _save(registry.without(active.userId, activeRef: null));
      return _set(SessionPhase.guest);
    }
    _vault[active.credRef!] = token;
    _set(SessionPhase.restoring, accountId: active.userId, ref: active.credRef);
  }

  /// Registry lỗi: không kích hoạt ai, không ghi đè registry trên máy, không quay về auth_token.
  void _recover(RegistryIssue issue) {
    _issue = issue;
    _registry = const AccountRegistry();
    _set(SessionPhase.recovery);
  }

  /// Ghi registry; lỗi thì vẫn dùng bản trong RAM cho lần chạy này (lần mở sau đọc lại từ máy).
  Future<bool> _save(AccountRegistry next) async {
    final ok = await _attempt(() => _store.write(next));
    _registry = next;
    return ok;
  }

  /// Thử đọc lại registry khi đang ở trạng thái lỗi (nút "Thử lại" trên màn khôi phục).
  Future<void> retryRecovery() async {
    await _ensureLoaded();
    return _serial(() async {
      if (_issue != null) await _load();
    });
  }

  /// Reset có phạm vi, CHỈ gọi sau khi người dùng xác nhận (màn khôi phục): xóa registry, credential tài khoản
  /// và auth_token cũ. Giữ giao diện, ngôn ngữ, cờ giới thiệu, lịch sử tìm kiếm. Không thu hồi token trên server.
  Future<void> resetSavedAccounts() async {
    _intent++;
    await _ensureLoaded();
    return _serial(() async {
      _vault.clear();
      _legacy = false;
      _set(SessionPhase.recovery);
      try {
        await _store.sweepOrphans(const AccountRegistry()); // credential trước: tắt app giữa chừng không để con trỏ sống
        await _store.deleteLegacy();
        await _store.deleteRegistry();
      } catch (_) {
        // Reset dở dang vẫn là recovery (không về khách giả), [retryRecovery] đọc lại được.
        _issue ??= RegistryIssue.readFailed;
        rethrow;
      }
      _registry = const AccountRegistry();
      _issue = null;
      _set(SessionPhase.guest);
    });
  }

  // ---------------------------------------------------------------- vé và credential

  SessionTicket captureTicket() {
    final c = context.value;
    return SessionTicket._(c.generation, TicketPurpose.session, c._credRef, c.accountId);
  }

  /// Như [captureTicket] nhưng chờ khởi động xong (vé lấy trước khi khởi động sẽ bị coi là cũ).
  Future<SessionTicket> currentTicket() async {
    await _ensureLoaded();
    return captureTicket();
  }

  bool isCurrent(SessionTicket t) {
    final c = context.value;
    return t.purpose == TicketPurpose.session && t.generation == c.generation && t._credRef == c._credRef;
  }

  /// Chỉ interceptor của `core` gọi: token cho request mang vé [t]; `null` = gửi như khách.
  Future<String?> authorize(SessionTicket t, String method, String path) async {
    await _ensureLoaded();
    if (!t.allows(method, path)) throw const SessionChangedException('purpose');
    final String? token = switch (t.purpose) {
      TicketPurpose.session when !isCurrent(t) || current.phase == SessionPhase.transition =>
        throw const SessionChangedException('stale'),
      TicketPurpose.session => t._credRef == null ? null : _vault[t._credRef] ?? (throw const SessionChangedException('credential')),
      // Vé xác minh chỉ dành cho tài khoản KHÔNG phải phiên đang dùng: đổi xong thì vé cũ hết hiệu lực (F-L7).
      TicketPurpose.verifyIdentity when t._credRef == current._credRef => throw const SessionChangedException('stale'),
      TicketPurpose.verifyIdentity => _vault[t._credRef],
      TicketPurpose.revoke => _revoking[t._credRef],
      // Chỉ còn hiệu lực khi vẫn đang chuyển phiên RỜI đúng credential đó (cổng đã xong/rollback → vé chết).
      TicketPurpose.detachPush when current.phase != SessionPhase.transition || t._credRef != _leaving?._credRef =>
        throw const SessionChangedException('stale'),
      TicketPurpose.detachPush => _vault[t._credRef],
    };
    if (token == null && t.purpose != TicketPurpose.session) throw const SessionChangedException('credential');
    // Điểm cuối trước `handler.next` của interceptor – từ đây request có thể tới server. Bị chặn ở trên = chưa gửi.
    t._op?._markSent();
    return token;
  }

  /// Chỉ interceptor gọi khi request mang vé [t] nhận được phản hồi HTTP mã [status]. Lỗi mạng/quá hạn/hủy không
  /// gọi → lượt đó vẫn "chưa có phản hồi". 4xx = lượt đó đã được trả lời, không phải bằng chứng endpoint không ghi gì (xem `_markAnswered`).
  void responded(SessionTicket t, int? status) => t._op?._markAnswered(status);

  /// Vé `GET /me` bằng credential của một tài khoản đã lưu. `null` = không có credential. Người cấp vé phải gọi
  /// [releaseVerification] khi xong ([switchTo] tự làm) để token đích không nằm lại trong RAM.
  Future<SessionTicket?> verificationTicket(int userId) => _locked(() async {
    final account = _registry.byUser(userId);
    if (account == null) return null;
    try {
      return await _verificationTicket(account);
    } catch (_) {
      return null;
    }
  });

  /// Ném khi kho đọc lỗi (≠ mất credential). Credential đã mất → đánh dấu hết hạn (cần đăng nhập lại), trả `null`.
  Future<SessionTicket?> _verificationTicket(SavedAccount account) async {
    final ref = account.credRef;
    if (ref == null || account.status != SavedAccountStatus.valid) return null;
    final token = _vault[ref] ?? await _store.readCredential(ref);
    if (token == null) {
      await _save(_registry.expire(account.userId));
      return null;
    }
    _vault[ref] = token;
    return SessionTicket._(context.value.generation, TicketPurpose.verifyIdentity, ref, account.userId);
  }

  /// Vé xác minh hết hiệu lực: token đích rời vault (trừ khi nó vừa thành phiên đang dùng). Không nói gì về bản sao
  /// header trong request HTTP đã gửi.
  void releaseVerification(SessionTicket t) {
    if (t.purpose == TicketPurpose.verifyIdentity && t._credRef != context.value._credRef) _vault.remove(t._credRef);
  }

  /// [token] null (không đọc được credential cần thu hồi): vé vẫn cấp nhưng không có token → lệnh thu hồi bị chặn
  /// trước khi gửi, kết quả `unconfirmed` (không báo sai là đã thu hồi hay không cần thu hồi).
  SessionTicket _stash(String? token) {
    final ref = AccountRegistryStore.newRef();
    if (token != null) _revoking[ref] = token;
    return SessionTicket._(context.value.generation, TicketPurpose.revoke, ref, null);
  }

  /// Cổng chuyển phiên: vé gỡ FCM bằng credential của phiên ĐANG RỜI. Chỉ cấp khi đang chuyển phiên và phiên
  /// rời có credential; hết hiệu lực ngay khi phiên mới được đặt hoặc rollback. `null` = không có gì để gỡ bằng vé này.
  SessionTicket? leavingPushTicket() {
    final from = _leaving;
    if (context.value.phase != SessionPhase.transition || from?._credRef == null) return null;
    return SessionTicket._(context.value.generation, TicketPurpose.detachPush, from!._credRef, from.accountId);
  }

  /// Gọi khi lệnh thu hồi xong (thành công hay lỗi) để token không nằm lại trong RAM.
  void releaseRevocation(SessionTicket t) {
    if (t.purpose == TicketPurpose.revoke) _revoking.remove(t._credRef);
  }

  // ---------------------------------------------------------------- vòng đời phiên

  /// 401 UNAUTHENTICATED của request mang vé [t]. Chỉ bỏ phiên đang dùng khi vé đúng thế hệ và đúng credential:
  /// 401 trễ của phiên cũ, của credential đã bị thay, hay của lệnh thu hồi không làm mất phiên hiện tại.
  Future<void> rejected(SessionTicket t) async {
    await _ensureLoaded();
    return _serial(() async {
      switch (t.purpose) {
        case TicketPurpose.revoke:
        case TicketPurpose.detachPush: // 401 khi gỡ FCM lúc chuyển: cổng tự thất bại; phiên đang rời xử lý theo vé của nó
          return;
        case TicketPurpose.verifyIdentity:
          final ref = t._credRef;
          if (ref == null || ref == context.value._credRef) return;
          _vault.remove(ref);
          final account = _registry.accounts.where((a) => a.credRef == ref).firstOrNull;
          if (account == null) return;
          await _save(_registry.expire(account.userId)); // giữ metadata để đăng nhập lại đúng tài khoản
          await _attempt(() => _store.deleteCredential(ref));
        case TicketPurpose.session:
          if (!isCurrent(t) || t._credRef == null) return;
          await _dropActive();
          sessionExpired.value++;
      }
    });
  }

  /// Chặn phiên đang dùng ngay trong RAM, rồi bỏ khỏi registry (con trỏ + mục) và xóa credential.
  /// Thứ tự: registry trước → tắt app giữa chừng chỉ để lại credential mồ côi (lần mở sau dọn), không hồi sinh.
  /// Bỏ luôn mục registry (chưa có màn gỡ tài khoản hết hạn).
  /// [explicit] (đăng xuất/gỡ): cùng lần ghi đó đặt dấu dọn dữ liệu riêng của tài khoản.
  Future<bool> _dropActive({bool explicit = false}) async {
    final c = context.value;
    final ref = c._credRef!;
    _vault.remove(ref);
    _set(SessionPhase.guest);
    if (_legacy) {
      _legacy = false;
      if (await _attempt(_store.deleteLegacy)) return true;
      // Không xóa được auth_token → ghi registry rỗng làm dấu: đã có registry thì auth_token không bao giờ
      // được đọc làm credential nữa (lần mở sau chỉ xóa nó). Vẫn báo chưa sạch.
      await _save(const AccountRegistry());
      return false;
    }
    final next = _registry.without(c.accountId, activeRef: null);
    final saved = await _save(explicit && c.accountId != null ? next.markCleanup(c.accountId!) : next);
    final deleted = await _attempt(() => _store.deleteCredential(ref));
    return saved && deleted;
  }

  /// Gỡ tài khoản KHÔNG phải phiên đang dùng: registry trước (bỏ mục + dấu dọn trong một lần ghi), rồi credential.
  /// Phiên đang dùng, thế hệ và vault của nó không đổi.
  Future<SignOutResult> _removeInactive(SavedAccount account) async {
    final ref = account.credRef;
    SessionTicket? revoke;
    if (ref != null) {
      var token = _vault.remove(ref);
      try {
        token ??= await _store.readCredential(ref);
      } catch (_) {}
      revoke = _stash(token);
    }
    final saved = await _save(
      _registry.without(account.userId, activeRef: _registry.activeRef).markCleanup(account.userId),
    );
    final deleted = ref == null || await _attempt(() => _store.deleteCredential(ref));
    return (revoke: revoke, clean: saved && deleted, accountId: account.userId, wasActive: false);
  }

  Future<SignOutResult> _signOutActive() async {
    final c = context.value;
    final revoke = _stash(_vault[c._credRef]);
    return (revoke: revoke, clean: await _dropActive(explicit: true), accountId: c.accountId, wasActive: true);
  }

  SavedAccount _entry(SessionIdentity u, String ref) => SavedAccount(
    userId: u.id,
    credRef: ref,
    role: u.role,
    name: u.name,
    avatarUrl: u.avatarUrl,
    maskedId: SavedAccount.mask(email: u.email, phone: u.phone),
  );

  /// Lưu phiên vừa đăng nhập rồi mới kích hoạt (không ghi đè phiên đang dùng trước khi lưu xong).
  /// Trả vé thu hồi credential cũ khi cùng tài khoản đăng nhập lại; lỗi lưu → [SessionActivationException].
  /// [onActive] chạy đồng bộ đúng lúc phiên mới thành phiên đang dùng: người gọi ghi AppUser tại đây thì
  /// không thao tác phiên nào (đăng xuất, đăng nhập khác) chen được giữa "phiên đổi" và "AppUser đổi".
  ///
  /// [intent] lấy trước khi gọi server; đã bị thay (đăng xuất/đăng nhập khác/hủy) → không kích hoạt, không lưu,
  /// trả vé thu hồi token vừa cấp. Thay phiên của tài khoản KHÁC → qua [TransitionGate] (mặc định đóng).
  Future<SessionTicket?> activate(String token, SessionIdentity user, {SignInIntent? intent, void Function()? onActive}) async {
    await _ensureLoaded();
    return _serial(() async {
      SessionActivationException refuse(String code) => SessionActivationException(code, _stash(token));
      if (_superseded(intent)) throw refuse(SessionActivationException.superseded);
      final expected = intent?.expectUserId;
      if (expected != null && expected != user.id) throw refuse(SessionActivationException.identityMismatch);
      if (!appRoles.contains(user.role)) throw refuse(SessionActivationException.notAllowed);
      if (_issue != null) {
        await _load(); // không ghi đè registry đang lỗi
        if (_issue != null) throw refuse(SessionActivationException.recoveryRequired);
      }
      if (_registry.pendingCleanup.contains(user.id)) throw refuse(SessionActivationException.cleanupPending);
      final ref = AccountRegistryStore.newRef();
      final prevRef = _registry.byUser(user.id)?.credRef;
      final next = _registry.upsert(_entry(user, ref), activeRef: ref);
      if (next == null) throw refuse(SessionActivationException.accountsFull);
      final from = context.value;
      // Thay credential của phiên đang dùng (tài khoản khác hoặc đăng nhập lại) khi còn thao tác quan
      // trọng chưa kết thúc → từ chối, phiên + thao tác giữ nguyên. Kiểm và đóng cổng nhận thao tác trong cùng một lượt
      // đồng bộ (không await ở giữa) nên không thao tác nào chen vào được.
      if (operations.blocking.isNotEmpty) throw refuse(SessionActivationException.operationBusy);
      // Chỉ phiên ĐÃ xác minh (AppUser đã hiện, có thể có state riêng) mới cần cổng; phiên `restoring` chưa lộ dữ liệu.
      final switching = from.phase == SessionPhase.active && from.accountId != user.id;
      if (switching) {
        final entered = await _enterTransition(from, user.id, intent);
        if (entered == null) throw refuse(SessionActivationException.superseded);
        if (!entered) throw refuse(SessionActivationException.switchBlocked);
      }
      // Đăng nhập lại cùng tài khoản không qua transition → đóng cổng nhận thao tác tới khi phiên mới được đặt.
      operations._frozen = true;
      try {
        await _store.writeCredential(ref, token);
        await _store.write(next);
      } catch (_) {
        operations._frozen = false;
        await _attempt(() => _store.deleteCredential(ref));
        if (switching) _restore(from);
        throw refuse(SessionActivationException.storageError);
      }
      String? prevToken;
      if (prevRef != null) {
        prevToken = _vault[prevRef];
        if (prevToken == null) {
          try {
            prevToken = await _store.readCredential(prevRef);
          } catch (_) {}
        }
      }
      final old = from._credRef;
      if (old != null) _vault.remove(old);
      if (_legacy) {
        _legacy = false;
        await _attempt(_store.deleteLegacy);
      }
      _registry = next;
      _vault[ref] = token;
      _set(SessionPhase.active, accountId: user.id, ref: ref);
      operations._frozen = false;
      onActive?.call();
      if (prevRef == null) return null;
      // Cùng tài khoản đăng nhập lại: bỏ credential cũ trên máy, trả vé để thu hồi đúng token cũ trên server.
      await _attempt(() => _store.deleteCredential(prevRef));
      return prevToken == null ? null : _stash(prevToken);
    });
  }

  /// `/me` của vé [t] trả [user]: kiểm danh tính khớp phiên (metadata không phải nguồn phân quyền),
  /// migrate auth_token cũ nếu cần, cập nhật metadata. `false` = vé cũ, hoặc không khớp → đã bỏ phiên.
  Future<bool> confirmIdentity(SessionTicket t, SessionIdentity user) async {
    await _ensureLoaded();
    return _serial(() async {
      if (!isCurrent(t) || t._credRef == null) return false;
      final c = context.value;
      final ref = c._credRef!;
      if ((c.accountId != null && c.accountId != user.id) || !appRoles.contains(user.role)) {
        await _dropActive();
        sessionExpired.value++;
        return false;
      }
      final entry = _entry(user, ref);
      if (_legacy) {
        final next = _registry.upsert(entry, activeRef: ref)!; // registry rỗng: không thể đầy
        try {
          await _store.writeCredential(ref, _vault[ref]!);
          await _store.write(next);
          _registry = next;
          _legacy = false;
          await _attempt(_store.deleteLegacy); // chỉ xóa sau khi registry đã chắc chắn trên máy
        } catch (_) {
          // Chưa migrate được: giữ auth_token, phiên vẫn dùng trong RAM, lần mở sau thử lại.
          // Không xóa credential vừa ghi: nếu registry thực ra đã ghi thì nó cần; nếu không, lần sau dọn mồ côi.
        }
      } else if (jsonEncode(_registry.byUser(user.id)?.toJson()) != jsonEncode(entry.toJson())) {
        final next = _registry.upsert(entry, activeRef: ref);
        if (next != null) await _save(next);
      }
      _set(SessionPhase.active, accountId: user.id, ref: ref, bump: false);
      return true;
    });
  }

  /// Đăng xuất tài khoản đang dùng trên máy: chặn ngay, bỏ khỏi registry, xóa credential.
  /// Trả vé để thu hồi token trên server một lần; không giữ token để thử lại.
  /// Nhắm phiên người dùng thấy LÚC BẤM (chụp đồng bộ). Phiên đó đã bị đổi đi trong lúc chờ → gỡ đúng tài khoản
  /// đó, phiên hiện tại giữ nguyên. Lúc bấm chưa có phiên (đăng nhập đang lưu) → bỏ phiên đang dùng khi tới lượt.
  /// Mọi đăng nhập/đổi đang chờ server bị hủy ý định (không hồi sinh sau khi đăng xuất).
  Future<SignOutResult> signOut() {
    _intent++;
    final asked = context.value.phase == SessionPhase.transition ? _leaving : context.value;
    return _locked(() async {
      final ref = asked?._credRef;
      if (ref == null || ref == context.value._credRef) {
        return context.value._credRef == null ? _nothing : _signOutActive();
      }
      final account = _registry.accounts.where((a) => a.credRef == ref).firstOrNull;
      return account == null ? _nothing : _removeInactive(account);
    });
  }

  /// Gỡ một tài khoản đã lưu. Đang dùng → như đăng xuất (về khách, không tự chọn tài khoản khác); không dùng →
  /// phiên hiện tại giữ nguyên. Chỉ trả vé thu hồi token của đúng tài khoản đó.
  Future<SignOutResult> removeAccount(int userId) {
    _intent++;
    return _locked(() async {
      if (context.value._credRef != null && context.value.accountId == userId) return _signOutActive();
      final account = _registry.byUser(userId);
      return account == null ? _nothing : _removeInactive(account);
    });
  }

  /// Đăng xuất mọi tài khoản đã lưu TRÊN MÁY NÀY. Chụp danh sách trong một thao tác tuần tự (thêm/đổi chen vào
  /// chạy trước hoặc sau, không làm sót); kết quả theo từng tài khoản.
  Future<List<SignOutResult>> signOutAll() {
    _intent++;
    return _locked(() async => [
      if (context.value._credRef != null) await _signOutActive(),
      for (final account in [..._registry.accounts]) await _removeInactive(account),
    ]);
  }

  /// Dữ liệu riêng của [userId] đã dọn xong → bỏ dấu. Ghi lỗi → dấu còn, lần sau dọn lại (idempotent).
  Future<bool> cleanupDone(int userId) => _locked(
    () async => !_registry.pendingCleanup.contains(userId) || await _save(_registry.cleanupDone(userId)),
  );

  /// Đổi sang tài khoản đã lưu [userId]. Bước: kiểm điều kiện → [verify] (`GET /me` bằng vé xác minh, ngoài hàng
  /// đợi để đăng xuất không phải chờ mạng) → kiểm lại ý định + danh tính → chặn request thường + cổng → ghi con trỏ →
  /// kích hoạt (+ [onActive] đồng bộ). Lỗi ở bất kỳ bước nào trước khi ghi xong: phiên hiện tại giữ nguyên.
  Future<SwitchOutcome> switchTo(
    int userId, {
    required Future<SessionIdentity> Function(SessionTicket) verify,
    void Function()? onActive,
  }) async {
    final intent = beginSignIn(expectUserId: userId);
    final pre = await _locked<Object>(() async {
      if (_issue != null) return SwitchOutcome.recovery;
      final account = _registry.byUser(userId);
      if (account == null) return SwitchOutcome.notFound;
      if (account.credRef != null && account.credRef == context.value._credRef) return SwitchOutcome.alreadyActive;
      if (!appRoles.contains(account.role)) return SwitchOutcome.notAllowed;
      try {
        return await _verificationTicket(account) ?? SwitchOutcome.needsReauth;
      } catch (_) {
        return SwitchOutcome.unavailable;
      }
    });
    if (pre is SwitchOutcome) return pre;
    final ticket = pre as SessionTicket;
    final SessionIdentity who;
    try {
      who = await verify(ticket).timeout(verifyTimeout);
    } catch (_) {
      releaseVerification(ticket);
      if (_superseded(intent)) return SwitchOutcome.superseded;
      // 401 đã được interceptor báo vào [rejected] trước khi lỗi tới đây → đích đã hết hạn. Lỗi khác: không đánh dấu.
      final expired = _registry.byUser(userId)?.status == SavedAccountStatus.expired;
      return expired ? SwitchOutcome.needsReauth : SwitchOutcome.unavailable;
    }
    return _serial(() async {
      try {
        final ref = ticket._credRef!;
        if (_superseded(intent) || _registry.byUser(userId)?.credRef != ref) return SwitchOutcome.superseded;
        if (who.id != userId) {
          // Credential lưu cho A lại là của người khác: không dùng nữa, giữ metadata để đăng nhập lại đúng A.
          _vault.remove(ref);
          await _save(_registry.expire(userId));
          await _attempt(() => _store.deleteCredential(ref));
          return SwitchOutcome.identityMismatch;
        }
        if (!appRoles.contains(who.role)) return SwitchOutcome.notAllowed;
        if (_issue != null) return SwitchOutcome.recovery;
        final from = context.value;
        // Kiểm thao tác quan trọng và chặn request thường (`_set(transition)` – phần đồng bộ đầu của
        // `_enterTransition`) trong cùng một lượt, không await ở giữa → không thao tác nào chen vào. Bận → thế hệ,
        // màn hình, context đối soát và Firebase/FCM giữ nguyên.
        if (operations.blocking.isNotEmpty) return SwitchOutcome.busy;
        switch (await _enterTransition(from, userId, intent)) {
          case null:
            return SwitchOutcome.superseded;
          case false:
            return SwitchOutcome.blocked;
          case true:
        }
        switch (await _persist(_registry.upsert(_entry(who, ref), activeRef: ref)!)) {
          case _Persist.kept:
            _restore(from);
            return SwitchOutcome.storageError;
          case _Persist.unknown:
            _vault.clear();
            _recover(RegistryIssue.readFailed);
            return SwitchOutcome.recovery;
          case _Persist.written:
            if (from._credRef != null) _vault.remove(from._credRef);
            _set(SessionPhase.active, accountId: userId, ref: ref);
            onActive?.call();
            return SwitchOutcome.switched;
        }
      } finally {
        releaseVerification(ticket);
      }
    });
  }

  // ---------------------------------------------------------------- tương thích

  /// Token phiên đang dùng – chỉ cho test kiểm trạng thái; code app không đọc token.
  @visibleForTesting
  Future<String?> read() async {
    await _ensureLoaded();
    final ref = context.value._credRef;
    return ref == null ? null : _vault[ref];
  }

  /// Máy đang giữ phiên, có tài khoản đã lưu, hoặc registry không đọc được (có thể đang giữ) → đã xem giới thiệu.
  Future<bool> hasSavedSession() async {
    await _ensureLoaded();
    return context.value._credRef != null || _issue != null || _registry.accounts.isNotEmpty;
  }

  /// Đường cũ của TokenStorage (test): [expired] = như server từ chối phiên; ngược lại = đăng xuất trên máy.
  /// (Không chạy dọn dữ liệu riêng: dấu dọn của tài khoản còn trong registry cho AuthController xử lý.)
  @visibleForTesting
  Future<void> clear({bool expired = false}) async {
    if (expired) return rejected(await currentTicket());
    final out = await signOut();
    if (out.revoke != null) releaseRevocation(out.revoke!);
  }
}

final sessionCoordinatorProvider = Provider<SessionCoordinator>((ref) => SessionCoordinator());

/// Phiên đang dùng (thế hệ + tài khoản). Tách khỏi `viewerIdProvider` (vẫn là `int?`): consumer cần chặn kết quả trễ
/// theo thế hệ dùng provider này hoặc vé [SessionTicket].
final sessionContextProvider = Provider<SessionContext>((ref) {
  final session = ref.watch(sessionCoordinatorProvider);
  void changed() => ref.invalidateSelf();
  session.context.addListener(changed);
  ref.onDispose(() => session.context.removeListener(changed));
  return session.context.value;
});

/// State riêng tư thuộc đúng một phiên.
extension SessionOwnedRef on Ref {
  /// Gọi trong `build()`: chờ phiên khởi động xong, watch thế hệ (dựng lại khi đổi phiên, kể cả cùng tài khoản đăng
  /// nhập lại và rollback), trả vé của phiên mà state đang dựng thuộc về. Đang chuyển phiên → không bao giờ xong
  /// (request thường bị chặn); dựng lại khi phiên mới/cũ được xác lập.
  Future<SessionTicket> sessionTicket() async {
    final session = read(sessionCoordinatorProvider);
    await session.currentTicket();
    watch(sessionContextProvider.select((s) => s.generation));
    if (session.current.phase == SessionPhase.transition) return Completer<SessionTicket>().future;
    return session.captureTicket();
  }

  /// Kết quả/lỗi của thao tác bắt đầu bằng vé [t] còn được ghi vào state không. `ref.mounted` một mình không đủ:
  /// Riverpod 3 giữ nguyên notifier khi dựng lại.
  bool isLive(SessionTicket? t) => mounted && t != null && read(sessionCoordinatorProvider).isCurrent(t);
}

extension OwnedAsyncValue<T> on AsyncValue<T> {
  /// Như [AsyncValue.value] nhưng `null` khi provider đang dựng lại vì phụ thuộc đổi (đổi phiên/người dùng): giá trị
  /// trước đó thuộc phiên cũ. Kéo làm mới cùng phiên (refresh) vẫn giữ giá trị.
  /// Cũng `null` khi có lỗi – Riverpod 3.4.3 `AsyncError.copyWithPrevious` mang giá trị trước đó, không phân
  /// biệt lỗi sau đổi phiên với lỗi sau làm mới cùng phiên → không hiện (fail-closed). Chỉ là lớp hiển thị, không phải
  /// bằng chứng quyền: request vẫn phải mang vé đúng phiên.
  T? get ownedValue => isReloading || hasError ? null : value;
}
