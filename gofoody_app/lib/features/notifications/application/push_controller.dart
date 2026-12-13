import 'dart:async';
import 'dart:math';

import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/config/env.dart';
import '../../../core/config/firebase_app.dart';
import '../../../core/session/session_coordinator.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/data/app_user.dart';
import '../data/notifications_repository.dart';

/// Lớp mỏng quanh FirebaseMessaging + nơi nhớ "đã xin quyền", để test thay bằng bản giả.
class PushPlatform {
  static const _askedKey = 'push_permission_asked';
  static const _storage = FlutterSecureStorage();

  bool get available => Env.firebaseConfigured;
  Future<void> init() => ensureFirebaseApp();
  Future<bool> askedPermission() async => await _storage.read(key: _askedKey) != null;
  Future<void> requestPermission() async {
    await _storage.write(key: _askedKey, value: '1');
    await FirebaseMessaging.instance.requestPermission();
  }

  // Định danh bản cài (UUID v4, tạo một lần) + số thứ tự tăng dần của mọi lệnh gắn/gỡ token gửi từ máy này.
  // Server bỏ lệnh có seq ≤ lệnh đã áp dụng (đến muộn / gửi lại). Không phải bằng chứng quyền: user lấy từ Sanctum.
  static const _installKey = 'push_installation_id';
  static const _secretKey = 'push_installation_secret';
  static const _seqKey = 'push_seq';

  static List<int> _bytes(int n) => List<int>.generate(n, (_) => Random.secure().nextInt(256));
  static String _hex(List<int> b) => b.map((x) => x.toRadixString(16).padLeft(2, '0')).join();

  /// Bí mật 32 byte đi cùng bản cài – server chỉ cho đổi seq/gắn token của bản cài khi khớp bí mật.
  /// Thiếu một trong hai (bản cài cũ chưa có bí mật) → tạo bản cài mới.
  Future<({String id, String secret})> installation() async {
    final id = await _storage.read(key: _installKey);
    final secret = await _storage.read(key: _secretKey);
    if (id != null && secret != null) return (id: id, secret: secret);
    final b = _bytes(16);
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    final h = _hex(b);
    final fresh = (
      id: '${h.substring(0, 8)}-${h.substring(8, 12)}-${h.substring(12, 16)}-${h.substring(16, 20)}-${h.substring(20)}',
      secret: _hex(_bytes(32)),
    );
    await _storage.write(key: _secretKey, value: fresh.secret); // bí mật trước: tắt app giữa chừng không để id thiếu bí mật
    await _storage.write(key: _installKey, value: fresh.id);
    return fresh;
  }

  /// Lưu trước khi gửi: mất phản hồi rồi gửi lệnh mới vẫn có seq lớn hơn.
  Future<int> nextSeq() async {
    final next = (int.tryParse(await _storage.read(key: _seqKey) ?? '') ?? 0) + 1;
    await _storage.write(key: _seqKey, value: '$next');
    return next;
  }

  // shortcut: API token cũ (deprecated ở firebase_messaging 17) – đã kiểm ở spike lần 4; chuyển sang register()/onRegistered khi nâng cấp và kiểm lại trên emulator.
  // ignore: deprecated_member_use
  Future<String?> getToken() => FirebaseMessaging.instance.getToken();
  // ignore: deprecated_member_use
  Future<void> deleteToken() => FirebaseMessaging.instance.deleteToken();
  // ignore: deprecated_member_use
  Stream<String> get onTokenRefresh => FirebaseMessaging.instance.onTokenRefresh;
  Stream<Map<String, dynamic>> get onForeground => FirebaseMessaging.onMessage.map((m) => m.data);
  Stream<Map<String, dynamic>> get onOpened => FirebaseMessaging.onMessageOpenedApp.map((m) => m.data);
  Future<Map<String, dynamic>?> initialData() async => (await FirebaseMessaging.instance.getInitialMessage())?.data;
}

final pushPlatformProvider = Provider<PushPlatform>((_) => PushPlatform());

/// `recipient_id` = users.id người nhận do server xác định (chuỗi). Thiếu/sai dạng → null → bỏ push (fail-closed;
/// payload cũ thiếu trường này chỉ mất phần mở đơn, thông báo vẫn có trong app).
int? pushRecipient(Map<String, dynamic> data) {
  final id = int.tryParse('${data['recipient_id']}');
  return id != null && id > 0 ? id : null;
}

/// Payload backend (PushService): `type`, `order_id`, `notification_id`, `recipient_id`.
int? pushOrderId(Map<String, dynamic> data) {
  if (data['type'] != 'order_status') return null;
  final id = int.tryParse('${data['order_id']}');
  return id != null && id > 0 ? id : null;
}

/// Đơn cần mở sau khi chạm push; app.dart mở khi đã có khách đăng nhập rồi xóa.
class PendingPushOrder extends Notifier<int?> {
  @override
  int? build() => null;

  void set(int? id) => state = id;
}

final pendingPushOrderProvider = NotifierProvider<PendingPushOrder, int?>(PendingPushOrder.new);

/// Token FCM đã gửi lên server cho khách hiện tại; AuthController.logout gửi kèm để backend gỡ.
/// Provider riêng vì AuthController không được đọc pushControllerProvider (provider đó nghe auth → vòng).
class RegisteredFcmToken extends Notifier<String?> {
  @override
  String? build() => null;

  void set(String? token) => state = token;
}

final registeredFcmTokenProvider = NotifierProvider<RegisteredFcmToken, String?>(RegisteredFcmToken.new);

/// Push đến lúc app đang mở (Android không hiện khay): app.dart hiện SnackBar và làm mới chuông.
class ForegroundPush extends Notifier<({int seq, int orderId})?> {
  @override
  ({int seq, int orderId})? build() => null;

  void add(int orderId) => state = (seq: (state?.seq ?? 0) + 1, orderId: orderId);
}

final foregroundPushProvider = NotifierProvider<ForegroundPush, ({int seq, int orderId})?>(ForegroundPush.new);

/// Khách chạm push của một đơn → app mở màn đăng nhập (KHÔNG mang đường dẫn đơn vào `from`); đơn chỉ
/// mở sau khi tài khoản đăng nhập đúng là `recipient_id`. Giá trị tăng mỗi lần cần mở màn đăng nhập.
class PushLoginRequest extends Notifier<int> {
  @override
  int build() => 0;

  void request() => state++;
}

final pushLoginRequestProvider = NotifierProvider<PushLoginRequest, int>(PushLoginRequest.new);

/// Push FCM cho khách. Lỗi push không bao giờ chặn luồng app.
/// Mọi lệnh gắn token mang vé phiên lúc lệnh BẮT ĐẦU chạy (không chỉ so customer id): phiên đổi trong lúc chờ
/// quyền/token/seq → bỏ; request bị interceptor chặn nếu vé đã cũ. [registeredToken] = token CÓ THỂ đã gắn với khách
/// hiện tại (đặt TRƯỚC khi gửi – mất phản hồi vẫn phải gỡ), xác nhận của server giữ riêng ở [_confirmed].
class PushController {
  PushController(this._ref);

  final Ref _ref;
  final _subs = <StreamSubscription<Object?>>[];
  bool _ready = false;
  int? _customerId;
  // Push chạm trước khi auth khôi phục xong (app tắt hẳn) hoặc lúc đang là Khách: giữ (đơn, người nhận) tới khi một tài
  // khoản được xác minh; khớp người nhận mới mở, khác thì bỏ (mục B).
  bool _authKnown = false;
  ({int orderId, int recipient})? _unverified;
  String? _confirmed;
  Future<void> _chain = Future.value();

  String? get registeredToken => _ref.read(registeredFcmTokenProvider);
  set registeredToken(String? t) => _ref.read(registeredFcmTokenProvider.notifier).set(t);

  PushPlatform get _p => _ref.read(pushPlatformProvider);
  SessionCoordinator get _session => _ref.read(sessionCoordinatorProvider);

  /// Chờ các việc push đang xếp hàng (dùng trong test).
  Future<void> get idle => _chain;

  // Chạy tuần tự: xóa token của người cũ luôn xong trước khi lấy token cho người mới.
  void _run(Future<void> Function() job) => _chain = _chain.then((_) async {
        try {
          await job();
        } catch (_) {}
      });

  Future<void> start() async {
    if (!_p.available) return;
    try {
      await _p.init();
      _subs
        ..add(_p.onForeground.listen(_onForeground))
        ..add(_p.onOpened.listen(_onOpened))
        ..add(_p.onTokenRefresh.listen((t) => _run(() => _register(t))));
      _ready = true;
      _listening = _session..context.addListener(_onSession);
      final initial = await _p.initialData();
      if (initial != null) _onOpened(initial);
    } catch (_) {
      return;
    }
    _run(_register);
  }

  void dispose() {
    for (final s in _subs) {
      s.cancel();
    }
    _listening?.context.removeListener(_onSession); // không dùng Ref trong dispose (Riverpod cấm)
  }

  SessionCoordinator? _listening;

  /// Cổng chuyển phiên đã gỡ token của khách này rồi rollback/khôi phục lại chính khách đó → gắn lại ngay.
  void _onSession() {
    final c = _session.current;
    if (c.phase == SessionPhase.active && c.accountId != null && c.accountId == _customerId && registeredToken == null) {
      _run(_register);
    }
  }

  void userChanged(AppUser? prev, AppUser? user) {
    if (prev != null && prev.id != user?.id) {
      // Đăng xuất / hết phiên / đổi tài khoản: bỏ đơn chờ mở và hủy token của máy (quy tắc 5, 7).
      _ref.read(pendingPushOrderProvider.notifier).set(null);
      _unverified = null; // push giữ cho lượt trước không chuyển sang người sau (mục B)
      registeredToken = null;
      _confirmed = null;
      if (_ready && prev.role == 'customer') _run(_p.deleteToken);
    }
    final wasKnown = _authKnown;
    _customerId = user?.role == 'customer' ? user!.id : null;
    _authKnown = true;
    final held = _unverified;
    if (held != null) {
      if (user == null) {
        if (!wasKnown) _ref.read(pushLoginRequestProvider.notifier).request(); // mở app bằng push khi là Khách
      } else {
        _unverified = null;
        // Mục B: chỉ người nhận đã xác minh mới mở đơn; tài khoản khác (kể cả shipper) → bỏ, không phát lại route riêng.
        if (_customerId == held.recipient) _ref.read(pendingPushOrderProvider.notifier).set(held.orderId);
      }
    }
    if (_ready && _customerId != null) _run(_register);
  }

  Future<void> _register([String? refreshed]) async {
    final id = _customerId;
    if (id == null) return;
    // Vé của phiên lúc lệnh bắt đầu; phiên đổi (kể cả A-gen1 → A-gen2, đang chuyển) ở mọi await → bỏ.
    final session = _session;
    final t = session.captureTicket();
    bool live() => session.isCurrent(t) && _customerId == id;
    if (t.isGuest || t.accountId != id) return;
    // Chỉ hỏi một lần; từ chối thì app vẫn chạy (token vẫn đăng ký, chỉ không hiện thông báo).
    if (!await _p.askedPermission()) await _p.requestPermission();
    final token = refreshed ?? await _p.getToken();
    if (token == null || (token == registeredToken && token == _confirmed) || !live()) return;
    // seq lấy NGAY trước khi gửi, trong chuỗi tuần tự _run → lệnh của tài khoản sau luôn có seq lớn hơn lệnh trước.
    final installation = await _p.installation();
    final seq = await _p.nextSeq();
    if (!live()) return;
    registeredToken = token; // có thể đã gắn từ lúc gửi (mất phản hồi vẫn phải gỡ khi đăng xuất/chuyển)
    final ok = await _ref
        .read(notificationsRepositoryProvider)
        .registerFcmToken(token, installationId: installation.id, secret: installation.secret, seq: seq, ticket: t);
    if (live()) _confirmed = ok ? token : null; // chưa xác nhận → lần kích hoạt sau gửi lại
  }

  /// Bước FCM của cổng chuyển phiên (fail-closed), chạy trong chuỗi tuần tự (sau mọi lệnh gắn đang chờ).
  /// `true` = máy không còn token nào CÓ THỂ đang gắn với phiên [from]: không có gì để gỡ, hoặc server xác nhận đã gỡ
  /// (`detached`). Lỗi mạng/quá hạn/401/server chưa gỡ (seq cũ) → `false`.
  Future<bool> detachLeaving(SessionContext from) {
    final done = Completer<bool>();
    _run(() async {
      try {
        var token = registeredToken;
        if (from.accountId == null || _customerId != from.accountId || (token == null && !_p.available)) {
          done.complete(true); // không phải khách / bản dựng không có FCM: máy này không nhận push của phiên rời
          return;
        }
        if (token == null) {
          // Token RAM null KHÔNG chứng minh server đã gỡ (gắn từ lần chạy trước, _register bị hủy giữa chừng khi
          // vừa khởi động) → lấy token của máy và vẫn gỡ có xác nhận; không lấy được → fail-closed.
          await _p.init();
          token = await _p.getToken().timeout(const Duration(seconds: 10));
          if (token == null) {
            done.complete(false);
            return;
          }
        }
        final t = _session.leavingPushTicket();
        if (t == null || t.accountId != from.accountId) {
          done.complete(false);
          return;
        }
        final installation = await _p.installation();
        final seq = await _p.nextSeq();
        final ok = await _ref
            .read(notificationsRepositoryProvider)
            .detachFcmToken(token, installationId: installation.id, secret: installation.secret, seq: seq, ticket: t);
        if (ok && registeredToken == token) {
          registeredToken = null;
          _confirmed = null;
        }
        done.complete(ok);
        // DELETE đã gửi về muộn sau khi cổng quá hạn/rollback → phiên cũ đang active lại mà server đã gỡ: gắn lại.
        if (ok) _onSession();
      } catch (_) {
        if (!done.isCompleted) done.complete(false);
      }
    });
    return done.future;
  }

  // Chạm push: chỉ mở đơn khi người nhận trùng khách đang đăng nhập (mục B). Khách → giữ (đơn, người nhận), mở màn đăng
  // nhập KHÔNG kèm đường dẫn đơn; đăng nhập đúng người nhận mới mở. Shipper/tài khoản khác → bỏ.
  void _open(int orderId, int recipient) {
    if (_customerId == null) {
      if (_ref.read(authControllerProvider).value != null) return;
      _unverified = (orderId: orderId, recipient: recipient);
      _ref.read(pushLoginRequestProvider.notifier).request();
      return;
    }
    if (_customerId != recipient) return;
    _ref.read(pendingPushOrderProvider.notifier).set(orderId);
  }

  void _onOpened(Map<String, dynamic> data) {
    final id = pushOrderId(data);
    final recipient = pushRecipient(data);
    if (id == null || recipient == null) return;
    if (!_authKnown) {
      _unverified = (orderId: id, recipient: recipient);
      return;
    }
    _open(id, recipient);
  }

  void _onForeground(Map<String, dynamic> data) {
    final id = pushOrderId(data);
    final c = _session.current;
    // Đang chuyển phiên (phase transition) hoặc phiên không còn là khách này → không hiện/không làm mới.
    if (id != null && _customerId != null && pushRecipient(data) == _customerId &&
        c.phase == SessionPhase.active && c.accountId == _customerId) {
      _ref.read(foregroundPushProvider.notifier).add(id);
    }
  }
}

final pushControllerProvider = Provider<PushController>((ref) {
  final c = PushController(ref);
  ref.listen(authControllerProvider, (prev, next) {
    if (next.hasValue) c.userChanged(prev?.value, next.value);
  }, fireImmediately: true);
  ref.onDispose(c.dispose);
  c.start();
  return c;
});
