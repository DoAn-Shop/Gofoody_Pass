import '../../core/l10n/tr.dart';

abstract final class AuthStrings {
  static const tagline =
      Tr('Chợ nhỏ cạnh trường – đặt trước giờ học, nhận khi tan lớp.', 'A small market next to campus – order before class, pick up after.');

  // Splash
  static const splashTagline = Tr('Món ngon cho mỗi ngày', 'Good food for every day');
  static const splashLoading = Tr('Đang khởi động GoFoody', 'Starting GoFoody');

  // Field
  static const loginField = Tr('Email hoặc số điện thoại', 'Email or phone number');
  static const name = Tr('Họ và tên', 'Full name');
  static const email = Tr('Email', 'Email');
  static const phone = Tr('Số điện thoại', 'Phone number');
  static const password = Tr('Mật khẩu', 'Password');
  static const newPassword = Tr('Mật khẩu mới', 'New password');
  static const passwordConfirm = Tr('Nhập lại mật khẩu', 'Confirm password');
  static const customerType = Tr('Bạn là', 'You are a');
  static const code = Tr('Mã xác nhận (6 số)', 'Verification code (6 digits)');
  static const showPassword = Tr('Hiện mật khẩu', 'Show password');
  static const hidePassword = Tr('Ẩn mật khẩu', 'Hide password');
  static const customerTypes = {
    'student': Tr('Sinh viên', 'Student'),
    'lecturer': Tr('Giảng viên', 'Lecturer'),
    'other': Tr('Khác', 'Other'),
  };

  // Nút, liên kết
  static const login = Tr('Đăng nhập', 'Log in');
  static const register = Tr('Đăng ký', 'Sign up');
  static const logout = Tr('Đăng xuất', 'Log out');
  static const logoutConfirm = Tr('Bạn có chắc muốn đăng xuất?', 'Are you sure you want to log out?');
  static const cancel = Tr('Hủy', 'Cancel');
  static const forgotPassword = Tr('Quên mật khẩu?', 'Forgot password?');
  static const noAccount = Tr('Chưa có tài khoản?', 'Don\'t have an account?');
  static const haveAccount = Tr('Đã có tài khoản?', 'Already have an account?');
  static const browseAsGuest = Tr('Xem sản phẩm, không cần đăng nhập', 'Browse products without logging in');
  static const sendCode = Tr('Gửi mã xác nhận', 'Send verification code');
  static const resendCode = Tr('Gửi lại mã', 'Resend code');
  static const resetPassword = Tr('Đặt lại mật khẩu', 'Reset password');

  // Tiêu đề màn
  static const registerTitle = Tr('Tạo tài khoản', 'Create account');
  static const forgotTitle = Tr('Quên mật khẩu', 'Forgot password');
  static const forgotHint =
      Tr('Nhập email đã đăng ký, GoFoody sẽ gửi mã xác nhận 6 số (hiệu lực 5 phút).', 'Enter your registered email and GoFoody will send a 6-digit verification code (valid for 5 minutes).');
  static Tr resetHint(String email) => Tr('Nhập mã 6 số đã gửi tới $email và mật khẩu mới.', 'Enter the 6-digit code sent to $email and your new password.');
  static const codeExpired =
      Tr('Mã đã hết hạn hoặc không còn dùng được. Hãy gửi lại mã mới.', 'This code has expired or can no longer be used. Please request a new one.');
  static Tr codeInvalid(Object remaining) => Tr('Mã không đúng, còn $remaining lần thử.', 'Incorrect code. $remaining attempts left.');

  // Phiên
  static const sessionExpired =
      Tr('Phiên đăng nhập đã hết hạn, vui lòng đăng nhập lại.', 'Your session has expired. Please log in again.');
  static const sessionStorageError = Tr(
    'Không lưu được phiên đăng nhập trên máy. Vui lòng thử lại.',
    'Could not save your sign-in on this device. Please try again.',
  );
  static const sessionRecoveryRequired = Tr(
    'Dữ liệu tài khoản đã lưu trên máy đang lỗi nên chưa thể đăng nhập. Hãy thử mở lại ứng dụng.',
    'Saved account data on this device is damaged, so you cannot sign in yet. Try reopening the app.',
  );
  static const logoutIncomplete = Tr(
    'Đã đăng xuất, nhưng chưa xóa hết dữ liệu của tài khoản trên máy này.',
    'Signed out, but some account data could not be removed from this device.',
  );
  static const savedAccountsFull = Tr(
    'Máy đã lưu đủ 3 tài khoản. Hãy gỡ bớt một tài khoản rồi thử lại.',
    'This device already has 3 saved accounts. Remove one and try again.',
  );
  // Đổi/thêm tài khoản
  static const signInSuperseded = Tr(
    'Lần đăng nhập này đã bị hủy vì bạn vừa thực hiện thao tác khác.',
    'This sign-in was cancelled because you started another action.',
  );
  static const accountIdentityMismatch = Tr(
    'Tài khoản vừa đăng nhập không phải tài khoản cần đăng nhập lại.',
    'The account you signed in with is not the one that needs to sign in again.',
  );
  static const accountNotAllowed = Tr(
    'Tài khoản này không dùng được trên ứng dụng.',
    'This account cannot be used in the app.',
  );
  static const accountSwitchUnavailable = Tr(
    'Chưa thể chuyển sang tài khoản khác trên máy này.',
    'Switching to another account is not available on this device yet.',
  );
  /// Phiên hiện tại còn thao tác quan trọng (đặt hàng, thanh toán, giao hàng…) chưa rõ kết quả.
  static const accountOperationBusy = Tr(
    'Đang có thao tác chưa hoàn tất trên tài khoản hiện tại. Hãy chờ xong hoặc kiểm tra lại trước khi đổi tài khoản.',
    'An action on the current account has not finished yet. Wait for it or check it before switching accounts.',
  );
  static const accountCleanupPending = Tr(
    'Dữ liệu cũ của tài khoản này trên máy chưa được dọn xong. Vui lòng thử lại.',
    'Old data of this account on this device has not been cleared yet. Please try again.',
  );

  // Validation (giống luật backend)
  static const required = Tr('Vui lòng nhập thông tin này.', 'Please fill in this field.');
  static const invalidEmail = Tr('Email không hợp lệ.', 'Invalid email address.');
  static const invalidPhone = Tr('Số điện thoại gồm 10 số, bắt đầu bằng 0.', 'Phone number must have 10 digits and start with 0.');
  static const invalidName = Tr('Họ tên từ 2 đến 100 ký tự.', 'Full name must be 2 to 100 characters.');
  static const weakPassword = Tr('Mật khẩu tối thiểu 8 ký tự, có cả chữ và số.', 'Password must be at least 8 characters and contain both letters and numbers.');
  static const passwordMismatch = Tr('Mật khẩu nhập lại không khớp.', 'Passwords do not match.');
  static const invalidCode = Tr('Mã gồm đúng 6 chữ số.', 'The code must be exactly 6 digits.');

  // Google Sign-In
  static const orDivider = Tr('hoặc', 'or');
  static const googleContinue = Tr('Tiếp tục với Google', 'Continue with Google');
  static const googleLinkTitle = Tr('Liên kết với Google', 'Link with Google');
  static const googleLink = Tr('Liên kết', 'Link');
  static const googleNotConfigured = Tr('Đăng nhập Google chưa được cấu hình trên bản app này.', 'Google Sign-In is not configured in this app build.');
  static const googleFailed = Tr('Không đăng nhập được bằng Google. Vui lòng thử lại.', 'Could not sign in with Google. Please try again.');

  // Tab Tôi, shipper
  static const meTitle = Tr('Tôi', 'Me');
  static const shipperTitle = 'Khu vực shipper';
  static String shipperGreeting(String name) => 'Xin chào $name';
  static const shipperHint = 'Màn hình giao hàng cho shipper sẽ có ở bản sau.';
}
