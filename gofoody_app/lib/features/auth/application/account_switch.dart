import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/session/firebase_identity.dart';
import '../../../core/session/session_coordinator.dart';
import '../../notifications/application/push_controller.dart';

/// Cờ phát hành của đổi/thêm tài khoản: mặc định BẬT cho mọi bản build. Tắt chủ động bằng `--dart-define=GOFOODY_ACCOUNT_SWITCHING=false`.
/// Tắt: coordinator giữ `closedGate`, lối vào đổi/thêm tài khoản ẩn;
/// màn khôi phục registry và phản hồi đăng xuất vẫn hoạt động (không phụ thuộc cờ).
const accountSwitchingRelease = bool.fromEnvironment('GOFOODY_ACCOUNT_SWITCHING', defaultValue: true);

/// Test ghi đè để kiểm giao diện + cổng thật với phụ thuộc giả.
final accountSwitchingEnabledProvider = Provider<bool>((_) => accountSwitchingRelease);

/// Cổng chuyển phiên THẬT (fail-closed). Chạy khi coordinator đã chặn mọi request thường (phase `transition`) và
/// đã kiểm thao tác quan trọng (OperationRegistry admission) trong cùng lượt đồng bộ. Mọi bước có giới hạn thời gian;
/// toàn bộ cổng còn bị [SessionCoordinator.gateTimeout] chặn trên → đăng xuất/401 không bao giờ bị khóa vô hạn.
class AccountTransitionGate {
  AccountTransitionGate(this._push, this._identity);

  static Duration firebaseTimeout = const Duration(seconds: 10);

  final PushController _push;
  final FirebaseIdentity _identity;

  Future<bool> call(SessionContext from, int toUserId) async {
    // 1. FCM của phiên đang rời: server phải xác nhận đã gỡ (hoặc máy không có token nào có thể đang gắn). Offline,
    //    401, seq cũ, server chưa gỡ → false: không đổi, phiên cũ quay lại (không chế độ suy giảm).
    if (!await _push.detachLeaving(from)) return false;
    // 2. Firebase: phiên rời đã mất hiệu lực (phase transition) nên danh tính gắn với nó không còn dùng được; chờ SDK
    //    đăng xuất xong. Lỗi/quá hạn → false (phiên đích không bao giờ dùng danh tính Firebase của phiên cũ).
    return _identity.settle(timeout: firebaseTimeout);
  }
}

/// `app.dart` watch provider này: chỉ khi bật phát hành mới nối cổng thật vào coordinator. Cổng do test truyền qua
/// constructor không bị thay (xem [SessionCoordinator.bindGate]).
final accountTransitionBindingProvider = Provider<void>((ref) {
  if (!ref.watch(accountSwitchingEnabledProvider)) return;
  final session = ref.watch(sessionCoordinatorProvider);
  final gate = AccountTransitionGate(ref.watch(pushControllerProvider), ref.watch(firebaseIdentityProvider));
  session.bindGate(gate.call);
  ref.onDispose(() => session.bindGate(null));
});

/// Danh sách tài khoản đã lưu (metadata, không phải nguồn phân quyền). Dựng lại khi phiên đổi; màn quản lý tự
/// `invalidate` sau gỡ/đăng xuất (gỡ tài khoản không dùng không đổi phiên).
final savedAccountsProvider = Provider<List<SavedAccount>>((ref) {
  ref.watch(sessionContextProvider);
  return ref.read(sessionCoordinatorProvider).savedAccounts;
});
