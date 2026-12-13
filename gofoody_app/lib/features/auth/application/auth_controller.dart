import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../auth_strings.dart';
import '../../catalog/data/search_history_store.dart' show searchHistoryStoreProvider;
import '../../minigame/data/minigame_repository.dart' show quizDraftStoreProvider;
import '../../notifications/application/push_controller.dart';
import '../data/app_user.dart';
import '../data/auth_repository.dart';
import '../data/google_sign_in_client.dart';

/// Kết quả thu hồi token trên server sau đăng xuất. `unconfirmed` = lỗi hoặc quá [AuthController.revokeTimeout]:
/// KHÔNG có nghĩa server chưa thu hồi, chỉ là máy chưa nhận được xác nhận.
enum ServerRevocation { confirmed, unconfirmed, notNeeded }

/// Kết quả đăng xuất. Phiên luôn bị chặn trong RAM và app về khách ngay dù kết quả thế nào.
/// Dùng chung cho đăng xuất, gỡ tài khoản và từng tài khoản của "đăng xuất tất cả".
class LogoutResult {
  const LogoutResult({
    required this.credentialsCleared,
    required this.dataCleared,
    required this.server,
    this.accountId,
  });

  /// Tài khoản được xử lý (`null` = không có phiên nào để đăng xuất, hoặc phiên `auth_token` cũ chưa xác minh).
  final int? accountId;

  /// Registry + credential (hoặc auth_token cũ) đã rời máy. `false` = còn sót trên kho.
  final bool credentialsCleared;

  /// Nháp quiz + lịch sử tìm kiếm của tài khoản đã xóa. `false` → dấu dọn còn trong registry, lần mở app / đăng nhập
  /// lại tài khoản đó sẽ dọn tiếp.
  final bool dataCleared;

  /// Hoàn tất trong tối đa [AuthController.revokeTimeout]; không bao giờ lỗi.
  final Future<ServerRevocation> server;

  /// `false` → không được báo "đăng xuất hoàn tất"; cần báo người dùng (chi tiết/khôi phục ở màn quản lý tài khoản).
  bool get localComplete => credentialsCleared && dataCleared;
}

/// Trạng thái đăng nhập: `null` = khách; loading/error chỉ xảy ra lúc mở app (splash).
/// Lỗi của login/register… ném thẳng [ApiException] cho màn hình, không đổi state.
class AuthController extends AsyncNotifier<AppUser?> {
  /// true khi về khách vì server từ chối token (để app hiện "Phiên đăng nhập đã hết hạn").
  bool sessionExpired = false;

  /// Phiên (token, thế hệ, registry) nằm ở SessionCoordinator; state ở đây chỉ đổi cùng lúc với nó.
  SessionCoordinator get _session => ref.read(sessionCoordinatorProvider);
  AuthRepository get _repo => ref.read(authRepositoryProvider);

  static SessionIdentity _identity(AppUser u) =>
      (id: u.id, role: u.role, name: u.name, email: u.email, phone: u.phone, avatarUrl: u.avatarUrl);

  @override
  Future<AppUser?> build() async {
    final session = ref.watch(sessionCoordinatorProvider);
    void onExpired() {
      if (state.value == null) return;
      sessionExpired = true;
      state = const AsyncData(null);
    }

    session.sessionExpired.addListener(onExpired);
    ref.onDispose(() => session.sessionExpired.removeListener(onExpired));

    // Registry lỗi hoặc không có phiên → khách; không đọc auth_token cũ thay registry.
    await session.currentTicket(); // chờ khởi động
    // Dọn tiếp dữ liệu riêng của tài khoản đã gỡ mà lần trước dọn lỗi / app bị tắt giữa chừng.
    for (final id in session.pendingCleanup) {
      await _clearAccountData(id);
    }
    final ticket = session.captureTicket();
    if (ticket.isGuest) return _settled(session);
    try {
      final user = await _repo.me(ticket: ticket);
      // /me phải đúng tài khoản của credential (metadata không phải nguồn phân quyền); lệch → đã bỏ phiên.
      if (await session.confirmIdentity(ticket, _identity(user))) return user;
    } on ApiException catch (e) {
      // 401: coordinator đã bỏ phiên. Lỗi mạng/timeout → giữ token, splash hiện "Thử lại".
      if (e.code != 'UNAUTHENTICATED' && e.code != ApiException.sessionChanged) rethrow;
    }
    return _settled(session);
  }

  /// Phiên lúc khởi động đã bị bỏ/thay (F-L5): nếu trong lúc chờ một đăng nhập đã kích hoạt và ghi AppUser của nó
  /// (onActive) thì giữ đúng AppUser đó, không trả khách đè lên phiên mới.
  AppUser? _settled(SessionCoordinator session) {
    final now = state.value;
    return now != null && session.current.hasCredential && now.id == session.current.accountId ? now : null;
  }

  /// Ý định lấy TRƯỚC khi gọi server (không truyền → tự lấy). Thêm/đăng nhập lại tài khoản truyền ý
  /// định của mình; [cancelSignIn] khi người dùng hủy → phản hồi đến sau bị bỏ + thu hồi token vừa cấp.
  SignInIntent beginSignIn({int? expectUserId}) => _session.beginSignIn(expectUserId: expectUserId);

  void cancelSignIn(SignInIntent intent) => _session.cancelSignIn(intent);

  Future<void> login(String login, String password, {SignInIntent? intent}) async {
    final i = intent ?? beginSignIn();
    return _signIn(await _repo.login(login, password), i);
  }

  /// Mở bảng chọn tài khoản Google; `null` = người dùng hủy.
  Future<String?> googleIdToken() => ref.read(googleSignInClientProvider).idToken();

  Future<void> loginWithGoogle(String idToken, {String? password, SignInIntent? intent}) async {
    final i = intent ?? beginSignIn();
    return _signIn(await _repo.loginWithGoogle(idToken, password: password), i);
  }

  Future<void> register({
    required String name,
    required String email,
    required String phone,
    required String password,
    required String passwordConfirmation,
    required String customerType,
  }) async {
    final i = beginSignIn();
    return _signIn(
      await _repo.register(
        name: name,
        email: email,
        phone: phone,
        password: password,
        passwordConfirmation: passwordConfirmation,
        customerType: customerType,
      ),
      i,
    );
  }

  /// Giới hạn chờ xác nhận thu hồi; quá hạn → `unconfirmed` và token rời RAM. Biến để test rút ngắn.
  @visibleForTesting
  static Duration revokeTimeout = const Duration(seconds: 20);

  /// Bỏ phiên trên máy và về khách ngay; báo server thu hồi token ở nền, một lần, không chặn đăng xuất
  /// (mất mạng thì khỏi đợi). Tài khoản rời danh sách đã lưu, không giữ token để thử lại.
  /// Trả [LogoutResult] phân biệt dọn trên máy và xác nhận của server; không báo thành công sai.
  Future<LogoutResult> logout() {
    // Đọc trước khi đổi state: đổi state làm PushController quên token. Đọc CÙNG lúc coordinator chụp
    // phiên cần đăng xuất (đồng bộ, không await ở giữa) và chỉ gửi khi đó là phiên đang dùng → không gắn FCM của B vào A.
    final fcmToken = ref.read(registeredFcmTokenProvider);
    return _session.signOut().then((out) => _finishSignOut(out, fcmToken));
  }

  /// Gỡ một tài khoản đã lưu. Đang dùng → như [logout]; không dùng → phiên hiện tại,
  /// AppUser và dữ liệu của nó giữ nguyên.
  Future<LogoutResult> removeAccount(int userId) {
    final fcmToken = ref.read(registeredFcmTokenProvider);
    return _session.removeAccount(userId).then((out) => _finishSignOut(out, fcmToken));
  }

  /// Đăng xuất mọi tài khoản đã lưu trên máy này; kết quả theo từng tài khoản (không gộp thành
  /// "thành công" khi có tài khoản lỗi). Lịch sử khách + cài đặt máy giữ nguyên.
  Future<List<LogoutResult>> logoutAll() async {
    final fcmToken = ref.read(registeredFcmTokenProvider);
    final outs = await _session.signOutAll();
    return [for (final out in outs) await _finishSignOut(out, fcmToken)];
  }

  /// Lõi đổi tài khoản. Trả [SwitchOutcome.blocked] khi cổng bảo mật chưa cho đổi.
  /// AppUser chỉ đổi đúng lúc coordinator kích hoạt tài khoản đích.
  Future<SwitchOutcome> switchAccount(int userId) async {
    final repo = _repo;
    AppUser? fetched;
    final out = await _session.switchTo(
      userId,
      verify: (ticket) async {
        final user = await repo.me(ticket: ticket);
        fetched = user;
        return _identity(user);
      },
      onActive: () {
        sessionExpired = false;
        state = AsyncData(fetched);
      },
    );
    if (out == SwitchOutcome.recovery) state = const AsyncData(null);
    return out;
  }

  /// Reset có phạm vi (chỉ sau khi người dùng xác nhận ở màn khôi phục). Dữ liệu riêng của mọi tài khoản xóa
  /// TRƯỚC registry: tắt app giữa chừng thì registry lỗi còn đó, reset lại được. Giữ lịch sử khách + cài đặt máy.
  /// `false` = dữ liệu tài khoản chưa xóa hết (registry vẫn đã reset).
  Future<bool> resetSavedAccounts() async {
    final session = _session;
    var dataCleared = true;
    for (final clear in [ref.read(quizDraftStoreProvider).clearAllAccounts, ref.read(searchHistoryStoreProvider).clearAllAccounts]) {
      try {
        await clear();
      } catch (_) {
        dataCleared = false;
      }
    }
    await session.resetSavedAccounts();
    sessionExpired = false;
    state = const AsyncData(null);
    return dataCleared;
  }

  /// Màn khôi phục: đọc lại registry đang lỗi. Đọc được → dựng lại phiên từ đầu (xác minh `/me` như mở app);
  /// vẫn lỗi → giữ recovery. Trả `true` khi đã thoát recovery.
  Future<bool> retryRecovery() async {
    final session = _session;
    await session.retryRecovery();
    if (session.recoveryIssue != null) return false;
    ref.invalidateSelf();
    await future;
    return true;
  }

  Future<LogoutResult> _finishSignOut(SignOutResult out, String? fcmToken) async {
    final session = _session;
    final google = ref.read(googleSignInClientProvider);
    // Tài khoản coordinator vừa chặn (không lấy từ AppUser: đăng nhập vừa kích hoạt có thể chưa ghi AppUser).
    final userId = out.accountId;
    final dataCleared = userId == null || await _clearAccountData(userId);
    // Trong lúc dọn, một đăng nhập khác có thể đã kích hoạt (và tự ghi AppUser của nó) → không ghi đè khách.
    // Gỡ tài khoản không dùng: phiên hiện tại còn credential → AppUser giữ nguyên.
    if (!session.current.hasCredential) {
      sessionExpired = false;
      state = const AsyncData(null);
    }
    final server = out.revoke == null
        ? Future.value(ServerRevocation.notNeeded)
        : _revoke(out.revoke!, fcmToken: out.wasActive ? fcmToken : null);
    if (out.wasActive) google.signOut().ignore();
    return LogoutResult(accountId: userId, credentialsCleared: out.clean, dataCleared: dataCleared, server: server);
  }

  /// Xóa nháp quiz + lịch sử tìm kiếm của ĐÚNG [userId] (khách/tài khoản khác giữ nguyên). Mọi phần
  /// xong mới bỏ dấu dọn trong registry; còn lỗi → giữ dấu để dọn lại (không nuốt lỗi rồi báo xong).
  Future<bool> _clearAccountData(int userId) async {
    final session = _session;
    final stores = [ref.read(quizDraftStoreProvider).clearForAccount, ref.read(searchHistoryStoreProvider).clearForAccount];
    var ok = true;
    for (final clear in stores) {
      try {
        await clear(userId);
      } catch (_) {
        ok = false;
      }
    }
    if (ok) await session.cleanupDone(userId);
    return ok;
  }

  /// Tải lại hồ sơ (kéo làm mới tab "Tôi"). 401 do coordinator xử lý; lỗi khác ném cho màn hình.
  Future<void> refreshMe() async {
    final ticket = _session.captureTicket(); // vé lúc bắt đầu: đổi/đăng xuất trong lúc chờ → kết quả bị bỏ
    final user = await _repo.me(ticket: ticket);
    if (!await _session.confirmIdentity(ticket, _identity(user))) return;
    if (!_session.isCurrent(ticket)) return; // phiên đổi giữa lúc xác nhận xong và lúc ghi
    state = AsyncData(user);
  }

  Future<void> _signIn(AuthResult result, SignInIntent intent) async {
    final session = _session;
    // Tài khoản từng gỡ mà dữ liệu cũ chưa dọn xong → dọn trước khi nó đăng nhập lại (không hồi sinh dữ liệu
    // đã yêu cầu xóa); vẫn lỗi → coordinator từ chối kích hoạt (cleanupPending).
    if (session.pendingCleanup.contains(result.user.id)) await _clearAccountData(result.user.id);
    final SessionTicket? replaced;
    try {
      // AppUser ghi đúng lúc phiên đổi (trong coordinator), không ghi sau await → không đè phiên mới hơn.
      replaced = await session.activate(result.token, _identity(result.user), intent: intent, onActive: () {
        sessionExpired = false;
        state = AsyncData(result.user);
      });
    } on SessionActivationException catch (e) {
      _revoke(e.revoke).ignore(); // máy không giữ/không dùng token vừa cấp → không để nó sống trên server
      throw ApiException.app(
        code: e.code,
        text: switch (e.code) {
          SessionActivationException.accountsFull => AuthStrings.savedAccountsFull,
          SessionActivationException.recoveryRequired => AuthStrings.sessionRecoveryRequired,
          SessionActivationException.superseded => AuthStrings.signInSuperseded,
          SessionActivationException.identityMismatch => AuthStrings.accountIdentityMismatch,
          SessionActivationException.notAllowed => AuthStrings.accountNotAllowed,
          SessionActivationException.switchBlocked => AuthStrings.accountSwitchUnavailable,
          SessionActivationException.cleanupPending => AuthStrings.accountCleanupPending,
          SessionActivationException.operationBusy => AuthStrings.accountOperationBusy,
          _ => AuthStrings.sessionStorageError,
        },
      );
    }
    if (replaced != null) _revoke(replaced).ignore(); // cùng tài khoản đăng nhập lại: thu hồi token cũ
  }

  /// Thu hồi một lần bằng vé của coordinator. Chỉ `confirmed` khi server trả thành công; lỗi/quá hạn → `unconfirmed`.
  /// Xong hoặc quá hạn đều bỏ token khỏi RAM; không ném, không lưu token để thử lại.
  Future<ServerRevocation> _revoke(SessionTicket ticket, {String? fcmToken}) {
    final session = _session; // chụp trước: kết quả có thể về sau khi provider đã dispose (không dùng ref nữa)
    final repo = _repo;
    final platform = ref.read(pushPlatformProvider);
    Future<void> send() async {
      Map<String, Object?>? order;
      if (fcmToken != null) {
        // Thứ tự bản cài; đọc kho lỗi → gửi kiểu cũ (server vẫn chỉ gỡ khi token còn khớp).
        try {
          final i = await platform.installation();
          order = {'installation_id': i.id, 'installation_secret': i.secret, 'seq': await platform.nextSeq()};
        } catch (_) {}
      }
      await repo.logout(ticket, fcmToken: fcmToken, order: order);
    }

    return send()
        .then((_) => ServerRevocation.confirmed, onError: (Object _) => ServerRevocation.unconfirmed)
        .timeout(revokeTimeout, onTimeout: () => ServerRevocation.unconfirmed)
        .whenComplete(() => session.releaseRevocation(ticket));
  }
}

final authControllerProvider = AsyncNotifierProvider<AuthController, AppUser?>(
  AuthController.new,
  // Không tự thử lại khi /me lỗi: splash cho người dùng bấm "Thử lại".
  retry: (_, _) => null,
);
