import '../checkout/checkout_strings.dart';
import '../../core/l10n/tr.dart';

/// Đường dẫn đơn hàng: dưới /me → cần đăng nhập (AuthRoutes.protected), nằm trong tab "Tôi".
abstract final class OrderRoutes {
  static const list = '/me/orders'; // ?tab=pending_payment|processing|shipping|completed|to_review|cancelled
  static String detail(int id) => '$list/$id';
}

abstract final class OrderStrings {
  static const title = Tr('Đơn hàng của tôi', 'My orders');
  static const tabPendingPayment = Tr('Chờ thanh toán', 'Awaiting payment');
  static const tabProcessing = Tr('Đang xử lý', 'Processing');
  static const tabShipping = Tr('Đang giao', 'Delivering');
  static const tabCompleted = Tr('Hoàn tất', 'Completed');
  static const tabToReview = Tr('Chờ đánh giá', 'To review');
  static const tabCancelled = Tr('Đã hủy', 'Cancelled');
  static const empty = Tr('Chưa có đơn hàng', 'No orders yet');
  static const emptyHint = Tr('Đơn ở trạng thái này sẽ hiện tại đây. Kéo xuống để tải lại.', 'Orders with this status will appear here. Pull down to refresh.');
  static const emptyToReview = Tr('Không có đơn chờ đánh giá', 'No orders to review');
  static const emptyToReviewHint = Tr('Đơn đã giao còn sản phẩm chưa đánh giá sẽ hiện tại đây. Kéo xuống để tải lại.', 'Delivered orders with unreviewed products will appear here. Pull down to refresh.');
  static const loadMoreFailed = Tr('Không tải thêm được đơn hàng.', 'Could not load more orders.');
  static Tr itemCount(int n) => Tr('$n sản phẩm', n == 1 ? '1 item' : '$n items');
  static Tr timeLeft(String mmss) => Tr('Còn $mmss để thanh toán', '$mmss left to pay');
  static const reservationExpired = Tr('Đã hết thời gian giữ hàng', 'The hold time has ended');

  // Chi tiết đơn.
  static const detailTitle = Tr('Chi tiết đơn hàng', 'Order details');
  static const notFound = Tr('Không tìm thấy đơn hàng', 'Order not found');
  static const notFoundHint = Tr('Đơn không tồn tại hoặc không thuộc tài khoản của bạn.', 'The order does not exist or does not belong to your account.');

  // QR đơn: chỉ để mở nhanh chi tiết đơn, không thay OTP giao hàng.
  static const qrTitle = Tr('Mã QR đơn hàng', 'Order QR code');
  static const qrHint = Tr('Quét bằng camera để mở đơn này trong app GoFoody. Mã không dùng để xác nhận giao hàng.', 'Scan with a camera to open this order in the GoFoody app. This code cannot be used to confirm delivery.');
  static const qrNotReady = Tr('QR chưa sẵn sàng cho đơn này.', 'The QR code is not ready for this order.');
  static Tr qrSemantics(String code) => Tr('Mã QR mở đơn $code trong app GoFoody', 'QR code to open order $code in the GoFoody app');
  static const qrOpenTitle = Tr('Mở đơn từ mã QR', 'Open order from QR code');
  static const qrNotFoundHint = Tr('Mã QR không hợp lệ, hoặc đơn không thuộc tài khoản của bạn.', 'The QR code is invalid, or the order does not belong to your account.');
  static const qrBackHome = Tr('Về trang chính', 'Back to home');
  static const backToList = Tr('Về danh sách đơn', 'Back to orders');
  static Tr placedAt(String time) => Tr('Đặt lúc $time', 'Placed at $time');
  static const refundPendingExtra = Tr('Đơn có khoản chuyển thêm đang chờ hoàn. Cửa hàng sẽ hoàn lại khoản này, đơn của bạn vẫn được xử lý bình thường.', 'This order has an extra transfer awaiting refund. The store will return it, and your order continues as normal.');
  static const refundPending = Tr('Cửa hàng đã nhận được tiền nhưng đơn không còn hiệu lực. Cửa hàng sẽ hoàn tiền cho bạn.', 'The store received your payment, but this order is no longer active. The store will refund you.');
  static Tr cancelReason(String reason) => Tr('Lý do hủy: $reason', 'Cancellation reason: $reason');
  static Tr cancelledAt(String time) => Tr('Hủy lúc $time', 'Cancelled at $time');
  static const items = Tr('Sản phẩm', 'Items');
  static const subtotal = Tr('Tạm tính', 'Subtotal');
  static const shippingFee = Tr('Phí giao hàng', 'Delivery fee');
  static const discount = Tr('Giảm tiền món', 'Item discount');
  static Tr discountWithCode(String code) => Tr('Giảm tiền món ($code)', 'Item discount ($code)');
  static const shippingDiscount = Tr('Giảm phí giao hàng', 'Delivery fee discount');
  static Tr shippingDiscountWithCode(String code) => Tr('Giảm phí giao hàng ($code)', 'Delivery fee discount ($code)');
  static const total = Tr('Tổng cộng', 'Total');
  static const payment = Tr('Thanh toán', 'Payment');
  static const paymentMethod = Tr('Phương thức', 'Method');
  static const paymentStatus = Tr('Trạng thái', 'Status');
  static const delivery = Tr('Giao hàng', 'Delivery');
  static const orderNote = Tr('Ghi chú đơn', 'Order note');
  static const shipper = Tr('Người giao hàng', 'Delivery driver');
  static const timeline = Tr('Tiến trình đơn hàng', 'Order progress');

  // Xem đơn, gọi shipper.
  static const viewOrder = Tr('Xem đơn hàng', 'View order');
  static const callShipper = Tr('Gọi', 'Call');
  static Tr callShipperHint(String name) => Tr('Gọi người giao hàng $name', 'Call delivery driver $name');
  static const callFailed = Tr('Không mở được ứng dụng gọi điện trên thiết bị này.', 'Could not open a phone app on this device.');

  // Hủy đơn.
  static const cancelOrder = Tr('Hủy đơn', 'Cancel order');
  static Tr cancelOrderHint(String code) => Tr('Hủy đơn $code', 'Cancel order $code');
  static Tr cancelTitle(String code) => Tr('Hủy đơn $code?', 'Cancel order $code?');
  static const cancelExplain = Tr('Đơn đã hủy không thể khôi phục. Vui lòng cho cửa hàng biết lý do.', 'Cancelled orders cannot be restored. Please tell the store why.');
  static const cancelReasons = [
    Tr('Tôi muốn thay đổi sản phẩm hoặc số lượng', 'I want to change products or quantities'),
    Tr('Tôi muốn đổi địa chỉ giao hàng', 'I want to change the delivery address'),
    Tr('Tôi đặt nhầm hoặc đặt trùng đơn', 'I ordered by mistake or placed a duplicate order'),
    Tr('Tôi không còn nhu cầu', 'I no longer need it'),
  ];
  static const cancelOther = Tr('Khác', 'Other');
  static const cancelOtherHint = Tr('Nhập lý do hủy', 'Enter a cancellation reason');
  static Tr cancelReasonTooLong(int n) => Tr('Lý do tối đa 255 ký tự (đang có $n).', 'Reason can be at most 255 characters (currently $n).');
  static const cancelKeep = Tr('Không', 'No');
  static const cancelConfirm = Tr('Xác nhận hủy', 'Confirm cancellation');
  static const cancelSending = Tr('Đang hủy đơn', 'Cancelling order');
  static const cancelSuccess = Tr('Đã hủy đơn hàng', 'Order cancelled');
  static const cancelledNotReloaded = Tr('Đã hủy đơn nhưng chưa tải lại được thông tin. Hãy bấm Thử lại.', 'The order was cancelled but its details could not be reloaded. Tap Retry.');
  static const cancelUnknown =
      Tr('Chưa xác định được kết quả hủy đơn do lỗi kết nối. Vui lòng xem lại trạng thái đơn trước khi thử lại.', 'The cancellation result is unknown due to a connection error. Please check the order status before trying again.');
  static const cancelUnreadable =
      Tr('Máy chủ đã phản hồi nhưng ứng dụng không đọc được kết quả hủy. Vui lòng xem lại trạng thái đơn trước khi thử lại.', 'The server responded but the app could not read the cancellation result. Please check the order status before trying again.');

  // Xác nhận đã nhận hàng.
  static const confirmReceived = Tr('Đã nhận hàng', 'Received');
  static Tr confirmReceivedHint(String code) => Tr('Xác nhận đã nhận đơn $code', 'Confirm you received order $code');
  static Tr confirmReceivedTitle(String code) => Tr('Xác nhận đã nhận đơn $code?', 'Confirm you received order $code?');
  static const confirmReceivedBody = Tr('Sau khi xác nhận, đơn hàng sẽ chuyển sang Hoàn tất.', 'After you confirm, the order will be marked as Completed.');
  static const confirmReceivedKeep = Tr('Chưa nhận', 'Not yet');
  static const confirmReceivedGo = Tr('Xác nhận', 'Confirm');
  static const confirmReceivedSuccess = Tr('Đã xác nhận nhận hàng', 'Delivery confirmed');
  static const confirmReceivedConflict = Tr('Đơn hàng đã thay đổi trạng thái. Đã tải lại thông tin mới nhất.', 'The order status has changed. The latest details have been reloaded.');
  static const confirmReceivedUnknown =
      Tr('Chưa xác định được kết quả xác nhận. Vui lòng xem lại trạng thái đơn trước khi thử lại.', 'The confirmation result is unknown. Please check the order status before trying again.');

  // Thanh toán lại từ chi tiết đơn.
  static const payOrder = Tr('Thanh toán', 'Pay');
  static Tr payOrderHint(String code) => Tr('Thanh toán đơn $code qua VNPay', 'Pay for order $code with VNPay');
  static const payConfirmBody =
      Tr('Bạn muốn tiếp tục thanh toán đơn hàng này qua VNPay? Thao tác tiếp tục có thể tạo một lượt thanh toán mới.', 'Do you want to continue paying for this order with VNPay? Continuing may create a new payment attempt.');
  static Tr payBidvHint(String code) => Tr('Thanh toán đơn $code qua BIDV (VietQR)', 'Pay for order $code with BIDV (VietQR)');
  static const paySepayConfirmBody =
      Tr('Bạn muốn tiếp tục thanh toán đơn hàng này qua BIDV (VietQR)?', 'Do you want to continue paying for this order with BIDV (VietQR)?');
  static const payConfirmKeep = Tr('Không', 'No');
  static const payConfirmGo = Tr('Tiếp tục thanh toán', 'Continue payment');
  static const backToDetail = Tr('Về chi tiết đơn', 'Back to order details');

  // Mã nhận hàng.
  static const otpGuide = Tr('Đọc mã này cho shipper khi nhận hàng', 'Read this code to the delivery driver when you receive your order');
  static Tr otpSemantics(String code) => Tr('Mã nhận hàng: ${code.split('').join(' ')}', 'Delivery code: ${code.split('').join(' ')}');
  static Tr otpExpiresIn(String left, String at) => Tr('Hết hạn sau $left (lúc $at)', 'Expires in $left (at $at)');
  static const otpExpired = Tr('Mã đã hết hạn. Hãy tạo lại mã để có mã mới.', 'The code has expired. Regenerate it to get a new code.');
  static const otpGone = Tr('Mã hiện tại không còn hiệu lực. Hãy tạo lại mã để có mã mới.', 'The current code is no longer valid. Regenerate it to get a new code.');
  static Tr otpAttemptsLeft(int n) => Tr('Shipper còn $n lần nhập mã', n == 1 ? 'The driver has 1 attempt left' : 'The driver has $n attempts left');
  static Tr otpLocked(String at) => Tr('Shipper đã nhập sai quá số lần cho phép. Mã tạm khóa đến $at.', 'The driver entered the wrong code too many times. The code is locked until $at.');
  static const otpUnlocked = Tr('Đã hết thời gian khóa, shipper có thể nhập lại mã.', 'The lock has ended; the driver can enter the code again.');
  static Tr otpRegenerationsLeft(int n) => Tr('Còn $n lượt tạo lại mã', n == 1 ? '1 regeneration left' : '$n regenerations left');
  static const otpNoRegenerations = Tr('Đã hết lượt tạo lại mã cho lần giao này', 'No code regenerations left for this delivery');
  static const otpLoading = Tr('Đang tải mã nhận hàng', 'Loading delivery code');
  static const otpStale = Tr('Chưa cập nhật được mã mới nhất. Kéo xuống để thử lại.', 'Could not refresh the latest code. Pull down to try again.');
  static const otpNotDelivering = Tr('Đơn không còn ở trạng thái đang giao. Kéo xuống để tải lại.', 'The order is no longer being delivered. Pull down to refresh.');
  static const otpLoadFailed = Tr('Không tải được mã nhận hàng.', 'Could not load the delivery code.');
  static const otpRegenerate = Tr('Tạo lại mã', 'Regenerate code');
  static const otpRegenerateTitle = Tr('Tạo mã nhận hàng mới?', 'Create a new delivery code?');
  static const otpRegenerateBody = Tr('Mã hiện tại sẽ không dùng được nữa. Bạn cần đọc mã mới cho shipper.', 'The current code will stop working. You will need to read the new code to the driver.');
  static const otpRegenerateKeep = Tr('Không', 'No');
  static const otpRegenerateConfirm = Tr('Tạo mã mới', 'Create new code');
  static const otpRegenerated = Tr('Đã tạo mã nhận hàng mới', 'A new delivery code has been created');
  static const otpLimitReached = Tr('Bạn đã dùng hết lượt tạo lại mã cho lần giao này.', 'You have used all code regenerations for this delivery.');
  static const otpRegenerateUnknown =
      Tr('Chưa xác định được mã mới đã được tạo hay chưa do lỗi kết nối. Mã cũ đã được ẩn vì có thể không còn dùng được.', 'Not sure whether a new code was created due to a connection error. The old code has been hidden because it may no longer work.');
  static const otpRegenerateUnreadable =
      Tr('Chưa xác định được mã mới do ứng dụng không đọc được phản hồi. Mã cũ đã được ẩn vì có thể không còn dùng được.', 'Could not confirm the new code because the app could not read the response. The old code has been hidden because it may no longer work.');
  static const otpRecheck = Tr('Kiểm tra lại mã', 'Check code again');

  // Mua lại.
  static const reorder = Tr('Mua lại', 'Buy again');
  static Tr reorderHint(String code) => Tr('Mua lại các sản phẩm của đơn $code', 'Buy the products of order $code again');
  static const reorderNothing = Tr('Các sản phẩm trong đơn này không còn bán nên không thể mua lại.', 'The products in this order are no longer sold, so it cannot be reordered.');
  static Tr reorderTooMany(int n) => Tr('Đơn có $n sản phẩm, mỗi lần mua lại chỉ thêm được tối đa 20 sản phẩm. Hãy thêm từng sản phẩm từ trang sản phẩm.', 'This order has $n products, but each reorder can add at most 20. Please add products one by one from the product page.');
  static Tr reorderOverQuantity(String name) => Tr('Số lượng $name vượt quá 99 nên không thể mua lại đơn này.', 'The quantity of $name is over 99, so this order cannot be reordered.');
  static Tr reorderAdded(int n) => Tr('Đã thêm $n sản phẩm vào giỏ', n == 1 ? 'Added 1 product to cart' : 'Added $n products to cart');
  static Tr reorderPartial(int added, int total, String failed) => Tr('Đã thêm $added/$total sản phẩm vào giỏ. Không thêm được: $failed.', 'Added $added/$total products to cart. Could not add: $failed.');
  static Tr reorderNone(String failed) => Tr('Không thêm được sản phẩm nào vào giỏ: $failed.', 'Could not add any products to cart: $failed.');
  static const reorderUnknown =
      Tr('Chưa xác định được các sản phẩm đã vào giỏ hay chưa do lỗi kết nối. Hãy xem giỏ trước khi thử lại.', 'Not sure whether the products were added to your cart due to a connection error. Check your cart before trying again.');
  static const skipUnavailable = Tr('ngừng bán', 'discontinued');
  static const skipSoldOut = Tr('hết hàng', 'sold out');
  static Tr skipOnlyLeft(int n) => Tr('chỉ còn $n', 'only $n left');
  static const skipLineLimit = Tr('giỏ đã đủ 99', 'cart already has 99');

  // Khác CheckoutStrings.method: giá trị lạ hiện nguyên văn, không đoán là COD.
  static Tr paymentMethodLabel(String m) => switch (m) {
        'cod' => CheckoutStrings.cod,
        'vnpay' => CheckoutStrings.vnpay,
        'sepay' => CheckoutStrings.sepay,
        _ => Tr(m),
      };
}
