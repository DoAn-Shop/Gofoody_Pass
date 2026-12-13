import '../auth/application/auth_redirect.dart';

/// Đường dẫn khu vực shipper: chỉ role shipper vào được (auth_redirect giữ shipper dưới /shipper).
abstract final class ShipperRoutes {
  static const home = AuthRoutes.shipper;
  static String detail(int id) => '$home/orders/$id';
  // Tài khoản shipper.
  static const profile = '$home/profile';
  static const profileEdit = '$home/profile/edit';
  static const settings = '$home/settings';
  static const password = '$home/settings/password';
  static const help = '$home/help';
}

/// Chuỗi khu tài khoản shipper (app shipper chỉ tiếng Việt).
abstract final class ShipperAccountStrings {
  static const menu = 'Mở menu tài khoản';
  static const role = 'Shipper';
  static const profile = 'Hồ sơ';
  static const editProfile = 'Chỉnh sửa hồ sơ';
  static const settings = 'Cài đặt';
  static const help = 'Trợ giúp';
  static const switchAccount = 'Chuyển tài khoản';
  static const logout = 'Đăng xuất';
  static const name = 'Họ tên';
  static const email = 'Email';
  static const phone = 'Số điện thoại';
  static const noPhone = 'Chưa có số điện thoại';
  // Ngày sinh đầy đủ; Shipper không có địa chỉ cá nhân.
  static const birthDate = 'Ngày sinh';
  static const notUpdated = 'Chưa cập nhật';
  static const clearBirthDate = 'Xóa ngày sinh';
  static const save = 'Lưu thay đổi';
  static const saved = 'Đã cập nhật hồ sơ';
  static const reloadFailed = 'Đã lưu nhưng chưa tải lại được hồ sơ. Kéo xuống để thử lại.';
  static const avatarHint = 'Chạm ảnh để đổi ảnh đại diện (tối đa 2 MB).';
  static const appearance = 'Giao diện';
  static const security = 'Bảo mật';
  static const changePassword = 'Đổi mật khẩu';
  static const changePasswordHint = 'Các thiết bị khác sẽ bị đăng xuất sau khi đổi.';
  static const currentPassword = 'Mật khẩu hiện tại';
  static const passwordChanged = 'Đã đổi mật khẩu';
  static const helpTitle = 'Trợ giúp giao hàng';
  static const store = 'Cửa hàng';
  static String storeHours(String open, String close) => 'Giờ mở cửa: $open – $close';
  static const guideTitle = 'Hướng dẫn nhanh';
  // Nội dung hướng dẫn tĩnh theo đúng quy trình hiện có; không có hotline/ticket giả.
  static const guide = [
    (
      'Nhận và giao đơn',
      'Mở đơn ở tab "Đang giao", bấm "Đã lấy hàng" khi nhận hàng tại cửa hàng, rồi "Bắt đầu giao". '
          'Các nút chỉ hiện khi đơn cho phép thao tác đó.',
    ),
    (
      'Mã OTP giao hàng',
      'Khi tới nơi, bấm "Nhập mã OTP giao hàng" và hỏi khách mã 6 số hiển thị trong ứng dụng của khách. '
          'Mã hết hạn thì nhờ khách tạo mã mới. Nhập sai quá số lần cho phép sẽ bị tạm khóa xác nhận OTP.',
    ),
    (
      'Giao thất bại',
      'Không giao được (không liên lạc được khách, khách vắng, sai địa chỉ…): bấm "Giao thất bại", chọn lý do; '
          'chọn "Lý do khác" thì phải ghi chú. Mã OTP cũ hết hiệu lực, cửa hàng quyết định giao lại hoặc hủy đơn.',
    ),
    (
      'Thu tiền COD',
      'Chỉ thu đúng số tiền app ghi "Cần thu khách". Đơn VNPay đã thanh toán thì không thu tiền mặt. '
          'Nếu app báo chưa xác định trạng thái thanh toán, liên hệ cửa hàng trước khi thu.',
    ),
  ];
}

/// Chuỗi app shipper.
abstract final class ShipperStrings {
  static const tabActive = 'Đang giao';
  static const tabHistory = 'Lịch sử';
  static const emptyActive = 'Chưa có đơn cần giao';
  static const emptyActiveHint = 'Đơn được phân công cho bạn sẽ hiện tại đây. Kéo xuống để tải lại.';
  static const emptyHistory = 'Chưa có đơn trong lịch sử';
  static const emptyHistoryHint = 'Đơn đã giao xong hoặc giao không thành công sẽ hiện tại đây.';
  static const loadMoreFailed = 'Không tải thêm được đơn hàng.';
  static String itemCount(int n) => '$n sản phẩm';
  static String distance(num km) => '${km.toStringAsFixed(1).replaceAll('.', ',')} km'; // 3,5 km
  static const processing = 'Đang xử lý';
  static String assignedAt(String time) => 'Phân công lúc $time';

  // Trạng thái tiền mặt theo `cash_collection.state` backend tính; app không tự suy.
  static String cashToCollect(String amount) => 'Cần thu khách: $amount';
  static String cashCollected(String amount) => 'Đã ghi nhận thu tiền mặt: $amount';
  static String cashCollectedAt(String time) => 'Ghi nhận lúc $time';
  static const cashNotCollected = 'Không thu tiền';
  static const cashNotCollectedHint = 'Đơn không giao thành công';
  static const cashPrepaid = 'Đã thanh toán qua VNPay';
  static const cashPrepaidHint = 'Không cần thu tiền mặt';
  static const cashUnknown = 'Chưa xác định trạng thái thanh toán';
  static const cashUnknownHint = 'Liên hệ cửa hàng trước khi thu tiền';

  // Chi tiết đơn.
  static const detailTitle = 'Chi tiết giao hàng';
  static const notFound = 'Không tìm thấy đơn hàng';
  static const notFoundHint = 'Đơn không tồn tại hoặc không còn được phân công cho bạn.';
  static const backToList = 'Về danh sách đơn';
  static const receiver = 'Người nhận';
  static const items = 'Sản phẩm';
  static const money = 'Thanh toán';
  static const total = 'Tổng đơn';
  static const paymentMethod = 'Phương thức';
  static String paymentMethodLabel(String m) => switch (m) {
        'cod' => 'Tiền mặt khi nhận hàng (COD)',
        'vnpay' => 'VNPay',
        _ => m,
      };
  static const orderNote = 'Ghi chú đơn';
  static String orderNoteLine(String note) => '$orderNote: $note';
  static String itemLine(int quantity, String name, String? unit) =>
      '$quantity × $name${unit == null ? '' : ' ($unit)'}';
  static const timeline = 'Lịch sử trạng thái';
  static const call = 'Gọi';
  static String callHint(String name) => 'Gọi người nhận $name';
  static const callFailed = 'Không mở được ứng dụng gọi điện.';
  static const pickUp = 'Đã lấy hàng';
  static const startDelivery = 'Bắt đầu giao';
  static const enterOtp = 'Nhập mã OTP giao hàng';
  static const actionFailedReloaded = 'Thao tác chưa thành công. Đã tải lại trạng thái đơn.';
  static const uncertain =
      'Chưa nhận được phản hồi từ máy chủ. Đã tải lại trạng thái đơn, hãy kiểm tra trước khi thao tác tiếp.';
  static const uncertainNotReloaded =
      'Chưa xác định được kết quả và không tải lại được đơn. Bấm Thử lại để tải lại đơn trước khi thao tác tiếp.';

  // OTP.
  static const otpTitle = 'Xác nhận giao hàng';
  static const otpHint = 'Hỏi khách mã OTP 6 số hiển thị trong ứng dụng GoFoody của khách.';
  static const otpFieldLabel = 'Mã OTP 6 số';
  static const otpSubmit = 'Xác nhận';
  static const otpCancel = 'Hủy';
  static String otpInvalid(int? remaining) =>
      remaining == null ? 'Mã OTP không đúng.' : 'Mã OTP không đúng. Còn $remaining lần thử.';
  static const otpExpired = 'Mã OTP đã hết hạn. Nhờ khách tạo mã mới trong ứng dụng rồi nhập lại.';
  static String otpLocked(String? until) => until == null
      ? 'Nhập sai quá số lần cho phép. Tạm khóa xác nhận OTP.'
      : 'Nhập sai quá số lần cho phép. Tạm khóa đến $until.';
  static const otpThrottled = 'Bạn thao tác quá nhanh. Đợi một phút rồi thử lại.';

  // Giao thất bại. Nhãn lý do khớp `failure_reason` trong lang/vi/enums.php của backend.
  static const failButton = 'Giao thất bại';
  static String failTitle(String code) => 'Báo giao thất bại $code';
  static const failExplain = 'Mã OTP hiện tại sẽ không còn dùng được. Cửa hàng sẽ quyết định giao lại hoặc hủy đơn.';
  static const failReasonOther = 'other';
  static const failReasons = {
    'customer_unreachable': 'Không liên lạc được khách',
    'customer_absent': 'Khách không có mặt',
    'wrong_address': 'Sai địa chỉ',
    'customer_refused': 'Khách từ chối nhận',
    'vehicle_issue': 'Sự cố phương tiện',
    failReasonOther: 'Lý do khác',
  };
  static const failNoteOptional = 'Ghi chú (không bắt buộc)';
  static const failNoteRequired = 'Ghi chú (bắt buộc)';
  static String failNoteTooLong(int length) => 'Ghi chú tối đa 255 ký tự (hiện có $length).';
  static const failCancel = 'Hủy';
  static const failSubmit = 'Xác nhận';
}
