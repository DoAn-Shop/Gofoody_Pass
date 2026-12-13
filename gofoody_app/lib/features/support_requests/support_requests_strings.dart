import '../../core/l10n/tr.dart';

abstract final class SupportRequestRoutes {
  static const list = '/me/support-requests';
  static String detail(int id) => '$list/$id';
  static String form(int orderId, String orderCode) =>
      Uri(path: '/me/orders/$orderId/support-request', queryParameters: {'code': orderCode}).toString();
}

/// Chuỗi feature yêu cầu hỗ trợ.
abstract final class SupportRequestStrings {
  static const title = Tr('Yêu cầu hỗ trợ', 'Support requests');
  static const detailTitle = Tr('Chi tiết yêu cầu', 'Request details');
  static const emptyTitle = Tr('Chưa có yêu cầu hỗ trợ', 'No support requests yet');
  static const emptyHint = Tr('Bạn có thể gửi yêu cầu từ trang chi tiết đơn hàng.', 'You can send a request from the order details page.');
  static const viewOrders = Tr('Xem đơn hàng', 'View orders');
  static const loadMore = Tr('Xem thêm', 'Load more');
  static const loadMoreFailed = Tr('Chưa tải được thêm yêu cầu.', 'Could not load more requests.');
  static const notFound = Tr('Không tìm thấy yêu cầu', 'Request not found');
  static const notFoundHint = Tr('Yêu cầu không tồn tại hoặc không thuộc tài khoản của bạn.', 'The request does not exist or does not belong to your account.');
  static const backToList = Tr('Về danh sách yêu cầu', 'Back to requests');

  // Khớp SupportRequestType ở backend (lang/vi/enums.php).
  static const types = {
    'cancel': Tr('Hủy đơn', 'Cancel order'),
    'refund': Tr('Hoàn tiền', 'Refund'),
    'complaint': Tr('Khiếu nại', 'Complaint'),
    'other': Tr('Khác', 'Other'),
  };

  static const formTitle = Tr('Gửi yêu cầu hỗ trợ', 'Send a support request');
  static Tr formOrder(String code) => Tr('Đơn hàng $code', 'Order $code');
  static const formType = Tr('Loại yêu cầu', 'Request type');
  static const formContent = Tr('Nội dung yêu cầu', 'Request details');
  static const formCancelNote = Tr('Yêu cầu hủy không tự hủy đơn; cửa hàng sẽ xem xét và phản hồi.', 'A cancellation request does not cancel the order automatically; the store will review and reply.');
  static Tr tooLong(int n) => Tr('Nội dung dài $n ký tự, tối đa 1000 ký tự.', 'The message is $n characters long, the maximum is 1000.');
  static const send = Tr('Gửi yêu cầu', 'Send request');
  static const sending = Tr('Đang gửi yêu cầu', 'Sending request');
  static const sent = Tr('Đã gửi yêu cầu hỗ trợ.', 'Support request sent.');
  // Request có thể đã tới server: không đoán kết quả, không tự gửi lại.
  static const sendUnknown = Tr('Chưa rõ yêu cầu đã gửi được chưa. Hãy kiểm tra mục Yêu cầu hỗ trợ trước khi gửi lại.', 'We are not sure the request was sent. Check Support requests before sending again.');
  static const openFromOrder = Tr('Gửi yêu cầu hỗ trợ', 'Send a support request');
  static Tr openFromOrderHint(String code) => Tr('Gửi yêu cầu hỗ trợ cho đơn $code', 'Send a support request for order $code');

  static const order = Tr('Đơn hàng', 'Order');
  static const content = Tr('Nội dung bạn gửi', 'Your message');
  static const reply = Tr('Phản hồi của cửa hàng', 'Store reply');
  static const history = Tr('Lịch sử xử lý', 'Processing history');
  static Tr createdAt(String at) => Tr('Gửi lúc $at', 'Sent at $at');
  static Tr refundConfirmed(String amount, String? method) => Tr('Cửa hàng đã xác nhận hoàn $amount${method == null ? '' : ' qua $method'}. '
      'Đây là xác nhận thủ công của nhân viên, không phải hoàn tự động từ VNPay.', 'The store has confirmed a refund of $amount${method == null ? '' : ' via $method'}. '
          'This is a manual confirmation by staff, not an automatic VNPay refund.');
  static const refundNotConfirmed = Tr('Cửa hàng chưa xác nhận đã chuyển tiền hoàn cho yêu cầu này.', 'The store has not confirmed the refund transfer for this request yet.');
  static Tr historyRefund(String amount) => Tr('Xác nhận hoàn $amount', 'Refund of $amount confirmed');
}
