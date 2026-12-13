import '../../core/l10n/tr.dart';

/// Route Hồ sơ/Đổi mật khẩu trong nhánh "Tôi".
abstract final class MeRoutes {
  static const profile = '/me/profile';
  static const password = '/me/password';
}

/// Chuỗi tab "Tôi".
abstract final class MeStrings {
  // Nhóm menu tab Tôi.
  static const groupAccount = Tr('Tài khoản', 'Account');
  static const groupShopping = Tr('Mua sắm', 'Shopping');
  static const groupSupport = Tr('Hỗ trợ', 'Support');
  static const groupSettings = Tr('Cài đặt', 'Settings');
  static const profileTitle = Tr('Hồ sơ', 'Profile');
  static const profileSubtitle = Tr('Họ tên, số điện thoại', 'Name, phone number');
  // Ngày sinh + địa chỉ cá nhân (không phải địa chỉ giao hàng).
  static const birthDate = Tr('Ngày sinh', 'Date of birth');
  static const notSet = Tr('Chưa cập nhật', 'Not set');
  static const clearBirthDate = Tr('Xóa ngày sinh', 'Clear date of birth');
  static const personalAddress = Tr('Địa chỉ cá nhân', 'Personal address');
  static const editProfileTitle = Tr('Sửa hồ sơ', 'Edit profile');
  static const save = Tr('Lưu thay đổi', 'Save changes');
  static const profileSaved = Tr('Đã cập nhật hồ sơ.', 'Profile updated.');
  static const profileReloadFailed =
      Tr('Đã lưu, nhưng chưa tải lại được hồ sơ. Kéo xuống ở tab Tôi để tải lại.', 'Saved, but the profile could not be reloaded. Pull down on the Me tab to reload.');
  static const changePasswordTitle = Tr('Đổi mật khẩu', 'Change password');
  static const currentPassword = Tr('Mật khẩu hiện tại', 'Current password');
  static const passwordSameAsCurrent = Tr('Mật khẩu mới phải khác mật khẩu hiện tại.', 'The new password must be different from the current one.');
  static const passwordHint =
      Tr('Sau khi đổi, các thiết bị khác đang đăng nhập tài khoản này sẽ bị đăng xuất.', 'After the change, other devices signed in to this account will be signed out.');
  static const passwordChanged = Tr('Đã đổi mật khẩu.', 'Password changed.');

  static const changeAvatar = Tr('Đổi ảnh đại diện', 'Change profile photo');
  static const fromGallery = Tr('Chọn từ thư viện', 'Choose from gallery');
  static const fromCamera = Tr('Chụp ảnh', 'Take a photo');
  static const avatarUpdated = Tr('Đã cập nhật ảnh đại diện.', 'Profile photo updated.');
  static const avatarUnconfirmed =
      Tr('Chưa chắc ảnh mới đã được lưu (mất kết nối hoặc máy chủ phản hồi chậm). '
      'Kéo xuống để tải lại hồ sơ trước khi thử lại.', 'We are not sure the new photo was saved (connection lost or the server responded slowly). Pull down to reload your profile before trying again.');
  static const avatarBadFormat = Tr('Chỉ hỗ trợ ảnh JPG, PNG hoặc WEBP.', 'Only JPG, PNG or WEBP images are supported.');
  static const avatarTooLarge = Tr('Ảnh vượt quá 2 MB sau khi nén. Vui lòng chọn ảnh khác.', 'The image is larger than 2 MB after compression. Please choose another image.');
  static const pickerFailed = Tr('Không mở được thư viện ảnh hoặc máy ảnh.', 'Could not open the photo gallery or camera.');

  // Hạng thành viên VIP.
  static const membershipTitle = Tr('Hạng thành viên', 'Membership tier');
  static Tr tierName(String label) => Tr('Hạng $label', '$label tier');
  static Tr spend(String amount) => Tr('Chi tiêu tích lũy: $amount', 'Total spending: $amount');
  static const spendLabel = Tr('Chi tiêu tích lũy', 'Total spending');
  static const viewDetails = Tr('Xem chi tiết', 'View details');
  static Tr toNext(String amount, String next) => Tr('Chi tiêu thêm $amount để lên hạng $next', 'Spend $amount more to reach $next');
  static const topTier = Tr('Bạn đang ở hạng cao nhất', 'You are at the highest tier');
  static const membershipLoading = Tr('Đang tải hạng thành viên…', 'Loading membership tier…');
  static const membershipError = Tr('Không tải được hạng thành viên. Chạm để thử lại.', 'Could not load your membership tier. Tap to retry.');
  static const tiersTitle = Tr('Các hạng', 'Tiers');
  static Tr tierFrom(String amount) => Tr('Từ $amount', 'From $amount');
  static const currentTier = Tr('Hạng hiện tại', 'Current tier');
  static const tierReached = Tr('Đã đạt', 'Reached');
  static const tierLocked = Tr('Chưa đạt', 'Not reached');
  static const membershipNote =
      Tr('Chi tiêu tính trên các đơn đã hoàn tất và đã thanh toán (tạm tính sau giảm giá, không gồm phí giao). '
      'Đơn bị hoàn tiền toàn bộ sẽ không được tính. Hạng cao hơn mở khóa thêm mã giảm giá.', 'Spending counts completed, paid orders (subtotal after discounts, excluding delivery fees). Fully refunded orders are not counted. Higher tiers unlock more vouchers.');
}
