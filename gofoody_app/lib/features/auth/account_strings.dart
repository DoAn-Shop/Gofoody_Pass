import '../../core/l10n/tr.dart';

/// Chuỗi của đổi/thêm/quản lý tài khoản đã lưu (Customer vi/en; Shipper luôn hiện tiếng Việt).
abstract final class AccountStrings {
  static const switchTitle = Tr('Chuyển tài khoản', 'Switch account');
  static const manageTitle = Tr('Tài khoản trên máy này', 'Accounts on this device');
  static const manage = Tr('Quản lý tài khoản', 'Manage accounts');
  static const add = Tr('Thêm tài khoản', 'Add account');
  static const reauthTitle = Tr('Đăng nhập lại', 'Sign in again');
  static const reauthHint = Tr('Đăng nhập lại đúng tài khoản {name}.', 'Sign in again as {name}.');
  static const current = Tr('Đang dùng', 'Current');
  static const expired = Tr('Cần đăng nhập lại', 'Sign-in required');
  static const savedOnDevice = Tr('Tài khoản đã lưu', 'Saved accounts');
  static const otherAccounts = Tr('Tài khoản khác', 'Other accounts');
  static const roleCustomer = Tr('Khách hàng', 'Customer');
  static const roleShipper = Tr('Shipper', 'Shipper');
  static const full = Tr(
    'Đã lưu đủ 3 tài khoản. Gỡ một tài khoản để thêm tài khoản mới.',
    '3 accounts are saved. Remove one to add another.',
  );
  static const switching = Tr('Đang chuyển tài khoản…', 'Switching account…');
  static const remove = Tr('Gỡ khỏi máy này', 'Remove from this device');
  static const removeConfirm = Tr(
    'Gỡ {name} khỏi máy này? Lần sau cần đăng nhập lại bằng mật khẩu hoặc Google.',
    'Remove {name} from this device? You will need to sign in again next time.',
  );
  static const removed = Tr('Đã gỡ {name} khỏi máy này.', 'Removed {name} from this device.');
  static const logoutCurrent = Tr('Đăng xuất tài khoản này', 'Sign out of this account');
  static const logoutAll = Tr('Đăng xuất tất cả', 'Sign out of all accounts');
  static const logoutAllConfirm = Tr(
    'Đăng xuất và gỡ mọi tài khoản đã lưu trên máy này?',
    'Sign out and remove every saved account on this device?',
  );
  static const logoutAllAction = Tr('Đăng xuất', 'Sign out');
  static const removeAction = Tr('Gỡ', 'Remove');
  static const confirm = Tr('Đồng ý', 'Confirm');
  static const cancel = Tr('Hủy', 'Cancel');
  static const empty = Tr('Chưa có tài khoản nào được lưu trên máy này.', 'No account is saved on this device yet.');
  static const useSaved = Tr('Dùng tài khoản đã lưu', 'Use a saved account');

  // Phản hồi trung thực: không báo "hoàn tất" khi chưa có xác nhận.
  static const serverUnconfirmed = Tr(
    'Đã đăng xuất trên máy này. Chưa nhận được xác nhận thu hồi từ máy chủ; phiên trên máy chủ sẽ tự hết hạn.',
    'Signed out on this device. The server has not confirmed the sign-out yet; the server session will expire on its own.',
  );
  static const logoutAllPartial = Tr(
    'Đã đăng xuất hoàn tất {done}/{total} tài khoản. Phần còn lại sẽ được dọn tiếp ở lần mở app sau.',
    'Fully signed out {done} of {total} accounts. The rest will be cleaned up next time the app starts.',
  );
  static const logoutAllDone = Tr('Đã đăng xuất mọi tài khoản trên máy này.', 'Signed out of every account on this device.');

  // Kết quả đổi tài khoản (SwitchOutcome)
  static const outcomeBlocked = Tr(
    'Chưa thể chuyển tài khoản trên bản app này.',
    'Switching accounts is not available in this app build.',
  );
  static const outcomeUnavailable = Tr(
    'Không kết nối được để chuyển tài khoản. Bạn vẫn đang dùng tài khoản hiện tại.',
    'Could not connect to switch accounts. You are still using the current account.',
  );
  static const outcomeNeedsReauth = Tr(
    'Phiên của tài khoản này đã hết hạn. Hãy đăng nhập lại.',
    'This account\'s session has expired. Please sign in again.',
  );
  static const outcomeBusy = Tr(
    'Đang có thao tác chưa hoàn tất (thanh toán, gửi tin, xác nhận đơn…). Hãy chờ xong rồi chuyển tài khoản.',
    'An action is still in progress (payment, message, order update…). Wait for it to finish, then switch.',
  );
  static const outcomeMismatch = Tr(
    'Thông tin lưu của tài khoản này không còn đúng. Hãy đăng nhập lại.',
    'The saved sign-in for this account is no longer valid. Please sign in again.',
  );
  static const outcomeNotAllowed = Tr(
    'Tài khoản này không dùng được trên ứng dụng di động.',
    'This account cannot be used in the mobile app.',
  );
  static const outcomeStorage = Tr(
    'Không lưu được lựa chọn tài khoản trên máy. Bạn vẫn đang dùng tài khoản hiện tại.',
    'Could not save the account choice on this device. You are still using the current account.',
  );
  static const outcomeSuperseded = Tr('Thao tác đã được thay bằng thao tác mới hơn.', 'Replaced by a newer action.');
  static const outcomeNotFound = Tr('Tài khoản này không còn trên máy.', 'This account is no longer on this device.');

  // Khôi phục registry
  static const recoveryTitle = Tr('Không đọc được danh sách tài khoản', 'Could not read the saved accounts');
  static const recoveryBody = Tr(
    'Danh sách tài khoản trên máy này đang lỗi nên app tạm dùng chế độ khách. Hãy thử đọc lại. Nếu vẫn lỗi, bạn có thể xóa danh sách tài khoản đã lưu rồi đăng nhập lại.',
    'The saved account list on this device is damaged, so the app is in guest mode. Try reading it again. If it still fails, you can clear the saved accounts and sign in again.',
  );
  static const recoveryRetry = Tr('Thử đọc lại', 'Try again');
  static const recoveryReset = Tr('Xóa tài khoản đã lưu', 'Clear saved accounts');
  static const recoveryResetConfirm = Tr(
    'Xóa danh sách tài khoản và dữ liệu riêng của chúng trên máy này? Ngôn ngữ, giao diện và lịch sử khi chưa đăng nhập được giữ. Tài khoản trên máy chủ không bị ảnh hưởng.',
    'Clear the saved accounts and their data on this device? Language, theme and guest history are kept. Your accounts on the server are not affected.',
  );
  static const recoveryStillFailing = Tr('Vẫn chưa đọc được. Hãy thử lại sau.', 'Still unreadable. Please try again later.');
  static const recoveryResetIncomplete = Tr(
    'Đã xóa danh sách tài khoản, nhưng một phần dữ liệu riêng chưa xóa được.',
    'The saved accounts were cleared, but some account data could not be removed.',
  );
}
