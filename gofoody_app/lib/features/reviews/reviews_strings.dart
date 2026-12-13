import '../../core/l10n/tr.dart';

/// Chuỗi feature đánh giá.
abstract final class ReviewStrings {
  // Chi tiết đơn
  static const write = Tr('Đánh giá', 'Review');
  static const edit = Tr('Sửa đánh giá', 'Edit review');
  static Tr writeHint(String name) => Tr('Đánh giá $name', 'Review $name');
  static Tr editHint(String name) => Tr('Sửa đánh giá $name', 'Edit review of $name');
  static const hidden = Tr('Đánh giá đã bị ẩn', 'This review has been hidden');

  // Form
  static const formTitleNew = Tr('Đánh giá sản phẩm', 'Review product');
  static const formTitleEdit = Tr('Sửa đánh giá', 'Edit review');
  static const pickStars = Tr('Chọn số sao', 'Choose a rating');
  static Tr star(int n) => Tr('$n sao', n == 1 ? '1 star' : '$n stars');
  static const commentLabel = Tr('Nhận xét (không bắt buộc)', 'Comment (optional)');
  static String commentCount(int n, int max) => '$n/$max';
  static Tr tooLong(int n, int max) => Tr('Tối đa $max ký tự (đang $n).', 'Up to $max characters ($n now).');
  static const cancel = Tr('Đóng', 'Close');
  static const submit = Tr('Gửi', 'Send');
  static const sending = Tr('Đang gửi', 'Sending');
  static const created = Tr('Đã gửi đánh giá. Cảm ơn bạn!', 'Review sent. Thank you!');
  static const updated = Tr('Đã cập nhật đánh giá.', 'Review updated.');
  static const unknown = Tr('Chưa rõ kết quả do lỗi mạng.', 'Result unknown due to a network error.');
  static const unreadable = Tr('Đã gửi nhưng không đọc được phản hồi.', 'Sent, but the response could not be read.');
  // Màn chi tiết đơn nối sau thông báo gửi, tùy kết quả tải lại đơn.
  static const reloaded = Tr('Đã tải lại đơn hàng để kiểm tra.', 'Order reloaded for checking.');
  static const reloadFailed = Tr('Chưa tải lại được đơn hàng, hãy bấm Thử lại.', 'Could not reload the order, tap Retry.');

  // Danh sách trên chi tiết SP
  static const section = Tr('Đánh giá của khách', 'Customer reviews');
  // Sao điểm lẻ + phân bố 5→1
  static Tr starsLabel(String avg) => Tr('Đánh giá $avg trên 5 sao', 'Rated $avg out of 5 stars');
  static Tr breakdownRow(int level, int count) => Tr('$level sao: $count đánh giá', '$level ${level == 1 ? 'star' : 'stars'}: $count ${count == 1 ? 'review' : 'reviews'}');
  static const empty = Tr('Chưa có đánh giá nào.', 'No reviews yet.');
  static const loadFailed = Tr('Không tải được đánh giá.', 'Could not load reviews.');
  static const loadMoreFailed = Tr('Không tải thêm được đánh giá.', 'Could not load more reviews.');
  static const retry = Tr('Thử lại', 'Retry');
  static const seeMore = Tr('Xem thêm đánh giá', 'See more reviews');
  static const edited = Tr('(đã sửa)', '(edited)');
  static const anonymous = Tr('Khách hàng', 'Customer');
  static Tr stars(int n) => Tr('Đánh giá $n trên 5 sao', 'Rated $n out of 5 stars');

  // Báo cáo
  static const report = Tr('Báo cáo', 'Report');
  static Tr reportHint(String name) => Tr('Báo cáo đánh giá của $name', 'Report review by $name');
  static const reportTitle = Tr('Báo cáo đánh giá', 'Report review');
  static const reportExplain = Tr('Vì sao đánh giá này không phù hợp?', 'Why is this review inappropriate?');
  // Khớp App\Enums\ReviewReportReason.
  static const reasons = {
    'spam': Tr('Spam, quảng cáo', 'Spam or advertising'),
    'offensive': Tr('Ngôn từ xúc phạm', 'Offensive language'),
    'false_info': Tr('Thông tin sai sự thật', 'False information'),
    'other': Tr('Lý do khác', 'Other reason'),
  };
  static const detailLabel = Tr('Mô tả thêm (không bắt buộc)', 'More details (optional)');
  static const reportSubmit = Tr('Gửi báo cáo', 'Send report');
  static const reported = Tr('Đã gửi báo cáo. Cửa hàng sẽ xem xét.', 'Report sent. The store will review it.');
  static const reportUnknown = Tr('Chưa rõ báo cáo đã gửi được chưa do lỗi mạng. Bạn có thể thử lại sau.', 'We are not sure the report was sent due to a network error. You can try again later.');
}
