import 'tr.dart';

/// Chuỗi dùng chung toàn app (gom chuỗi, không dùng ARB).
/// Chuỗi riêng của feature đặt ở `features/<feature>/<feature>_strings.dart`.
abstract final class AppStrings {
  static const appName = 'GoFoody';

  // Trạng thái chung
  static const retry = Tr('Thử lại', 'Retry');
  static const unknownError = Tr('Đã có lỗi xảy ra, vui lòng thử lại.', 'Something went wrong. Please try again.');
  static const networkError = Tr('Không kết nối được máy chủ. Kiểm tra mạng rồi thử lại.', 'Cannot reach the server. Check your connection and try again.');
  static const timeoutError = Tr('Máy chủ phản hồi quá lâu, vui lòng thử lại.', 'The server took too long to respond. Please try again.');
  static const errorTitle = Tr('Không tải được dữ liệu', 'Could not load data');
  static const requestIdLabel = Tr('Mã tra lỗi', 'Error reference');
  static const originalPrice = Tr('Giá gốc', 'Original price');
  static const close = Tr('Đóng', 'Close');
  static const decrease = Tr('Giảm số lượng', 'Decrease quantity');
  static const increase = Tr('Tăng số lượng', 'Increase quantity');
  static Tr quantityLabel(int n) => Tr('Số lượng $n', 'Quantity $n');

  // Thanh điều hướng
  static const navHome = Tr('Trang chủ', 'Home');
  static const navCategories = Tr('Danh mục', 'Categories');
  static const navAi = Tr('Hỏi bếp AI', 'Ask AI Chef');
  static const navCart = Tr('Giỏ', 'Cart');
  static const navMe = Tr('Tôi', 'Me');

  // Giao diện sáng/tối
  static const themeTitle = Tr('Giao diện', 'Appearance');
  static const themeLight = Tr('Sáng', 'Light');
  static const themeDark = Tr('Tối', 'Dark');
  static const themeSystem = Tr('Theo hệ thống', 'System default');
  static const themeSaveFailed = Tr('Không lưu được lựa chọn giao diện', 'Could not save the appearance choice');

  // Ngôn ngữ. Tên ngôn ngữ trong [languageNames] là tên tự xưng, không dịch.
  static const languageTitle = Tr('Ngôn ngữ', 'Language');
  static const languageSaveFailed = Tr('Không lưu được lựa chọn ngôn ngữ', 'Could not save the language choice');
  /// Tên tự xưng của từng ngôn ngữ: giữ nguyên dù đang ở ngôn ngữ nào.
  static const languageNames = {'vi': 'Tiếng Việt', 'en': 'English'};
}
