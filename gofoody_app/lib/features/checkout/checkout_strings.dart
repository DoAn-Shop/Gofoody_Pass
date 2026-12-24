import '../../core/utils/money.dart';
import '../../core/l10n/tr.dart';

/// Đường dẫn đặt hàng: dưới /cart → cần đăng nhập (AuthRoutes.protected).
abstract final class CheckoutRoutes {
  static const checkout = '/cart/checkout';
  static const result = '/cart/checkout/result'; // extra: PlacedOrder
  static const sepay = '/cart/checkout/sepay';
  static const vnpay = '/cart/checkout/vnpay'; // extra: PlacedOrder (next_action = pay_vnpay)
  static const vnpayWeb = '/cart/checkout/vnpay/web'; // extra: VnpayPayment
}

abstract final class CheckoutStrings {
  static const title = Tr('Xác nhận đơn hàng', 'Confirm order');
  static const address = Tr('Giao đến', 'Deliver to');
  static const changeAddress = Tr('Đổi', 'Change');
  static const chooseAddress = Tr('Chọn địa chỉ giao hàng', 'Choose a delivery address');
  static const addAddress = Tr('Thêm địa chỉ mới', 'Add new address');
  static const noAddress = Tr('Bạn chưa có địa chỉ giao hàng', 'You have no delivery address yet');
  static const noAddressHint = Tr('Thêm địa chỉ để GoFoody tính phí giao và giao hàng cho bạn.', 'Add an address so GoFoody can calculate the delivery fee and deliver to you.');
  static const payment = Tr('Phương thức thanh toán', 'Payment method');
  static const cod = Tr('Thanh toán khi nhận hàng (COD)', 'Cash on delivery (COD)');
  static const sepay = Tr('BIDV (VietQR)', 'BIDV (VietQR)');
  static const sepayQr = Tr('Mã QR thanh toán BIDV (VietQR)', 'BIDV (VietQR) payment QR code');
  static const sepayLiveHint = Tr('Quét mã bằng app của mọi ngân hàng', 'Scan with any Vietnamese banking app');
  static const sepayTitle = Tr('Thanh toán BIDV', 'BIDV payment');
  static const sepayToTransfer = Tr('Số tiền cần chuyển', 'Amount to transfer');
  static const sepayExact = Tr('Chuyển đúng số tiền, giữ nguyên nội dung', 'Send the exact amount, keep the note as is');
  static const sepayWaiting = Tr('Đang chờ ngân hàng báo tiền về', 'Waiting for the bank to confirm');
  static const sepayStop = Tr('Mã đã hết hạn, vui lòng không chuyển tiền nữa. Nếu bạn vừa chuyển, hãy chờ kết quả, không chuyển lại.', 'This code has expired. Please do not send any money. If you have just made the transfer, wait for the result and do not send it again.');
  static Tr sepayMismatch(String received) => Tr(
        'Cửa hàng đã nhận $received, không khớp tổng đơn. Khoản này sẽ được hoàn lại.',
        'The store received $received, not the order total. This amount will be refunded.',
      );
  static Tr sepayRetry(String total) => Tr(
        'Nếu vẫn mua, chuyển lại đúng $total.',
        'Still buying? Send exactly $total.',
      );
  static const sepayHolder = Tr('Người nhận', 'Recipient');
  static const sepayAccount = Tr('Số tài khoản', 'Account number');
  static const sepayCopyAccount = Tr('Sao chép số tài khoản', 'Copy account number');
  static const sepayCopyAmount = Tr('Sao chép số tiền', 'Copy amount');
  static const sepayMemo = Tr('Nội dung chuyển khoản', 'Transfer note');
  static const sepayCopy = Tr('Sao chép nội dung', 'Copy transfer note');
  static const sepayCopied = Tr('Đã sao chép', 'Copied');
  static const sepaySave = Tr('Lưu ảnh', 'Save image');
  static const sepaySaveHint = Tr('Lưu ảnh mã QR vào thư viện ảnh', 'Save the QR code image to your photo library');
  static const sepaySaved = Tr('Đã lưu ảnh QR. Mở app ngân hàng, chọn quét mã từ ảnh.', 'QR image saved. Open your banking app and scan the code from the image.');
  static const sepaySaveDenied = Tr(
        'Chưa lưu được vì GoFoody chưa có quyền lưu ảnh. Hãy cho phép trong Cài đặt của điện thoại, hoặc sao chép thông tin để chuyển khoản.',
        'Not saved because GoFoody is not allowed to save images. Allow it in your phone settings, or copy the details to make the transfer.',
      );
  static const sepaySaveFull = Tr(
        'Chưa lưu được vì điện thoại hết bộ nhớ. Hãy xóa bớt dữ liệu, hoặc sao chép thông tin để chuyển khoản.',
        'Not saved because your phone is out of storage. Free up some space, or copy the details to make the transfer.',
      );
  static const sepaySaveFailed = Tr(
        'Chưa lưu được ảnh. Hãy thử lại, hoặc sao chép thông tin để chuyển khoản.',
        'The image was not saved. Try again, or copy the details to make the transfer.',
      );
  static const sepayImageNote = Tr('Chỉ dùng cho đơn này', 'For this order only');
  static const sepayImageNoteUntil = Tr('Chỉ dùng cho đơn này, hiệu lực đến {time}', 'For this order only, valid until {time}');
  static const sepayLoading = Tr('Đang lấy mã thanh toán…', 'Getting your payment code…');
  static const sepaySyncing = Tr('Đang cập nhật thời gian còn lại…', 'Updating the time left…');
  static Tr sepayLeft(String time) => Tr('Còn lại $time', '$time left');
  static const sepayRefund = Tr('Có giao dịch chờ hoàn tiền', 'A transfer is awaiting refund');
  static const sepayZero = Tr('Đơn 0đ cần chọn COD.', 'Choose COD for a zero total.');
  static const vnpay = Tr('VNPay', 'VNPay');
  static const codHint = Tr('Thanh toán tiền mặt khi nhận hàng', 'Pay cash on delivery');
  static const vnpayHint = Tr('Thanh toán trực tuyến qua VNPay', 'Pay online with VNPay');
  static const items = Tr('Sản phẩm', 'Items');
  static String lineQty(int q, int unitPrice) => '$q × ${formatVnd(unitPrice)}';
  static const note = Tr('Ghi chú cho đơn hàng (không bắt buộc)', 'Order note (optional)');
  static const subtotal = Tr('Tạm tính', 'Subtotal');
  static const shippingFee = Tr('Phí giao hàng', 'Delivery fee');
  static const freeShipping = Tr('Miễn phí', 'Free');
  // Hai dòng giảm tách riêng (một đơn có tối đa một mã giảm món + một mã giảm phí giao).
  static const discount = Tr('Giảm tiền món', 'Item discount');
  static Tr discountWithCode(String code) => Tr('Giảm tiền món ($code)', 'Item discount ($code)');
  // Mã giảm phí giao ghi rõ để khách không nhầm với giảm tiền món.
  static const shippingDiscount = Tr('Giảm phí giao hàng', 'Delivery fee discount');
  static Tr shippingDiscountWithCode(String code) => Tr('Giảm phí giao hàng ($code)', 'Delivery fee discount ($code)');
  static const paymentDetails = Tr('Chi tiết thanh toán', 'Payment details');
  static const grandTotal = Tr('Tổng thanh toán', 'Total payment');
  static const zeroTotalCod = Tr('Đơn hàng 0đ: bạn không phải trả tiền khi nhận hàng.', 'This order is 0đ: nothing to pay on delivery.');
  static const zeroTotalVnpay = Tr('Đơn hàng 0đ không thanh toán qua VNPay. Hãy chọn "Thanh toán khi nhận hàng (COD)" để đặt đơn.', 'A 0đ order cannot be paid with VNPay. Choose "Cash on delivery (COD)" to place the order.');

  // Mã giảm giá: backend kiểm và tính, app chỉ gửi mã.
  static const couponTitle = Tr('Mã giảm giá', 'Discount code');
  // Hai ô voucher độc lập, mỗi ô chỉ nhận đúng loại mã của nó.
  static const productVoucherTitle = Tr('Voucher giảm tiền món', 'Item discount voucher');
  static const shippingVoucherTitle = Tr('Voucher giảm phí giao hàng', 'Delivery fee voucher');
  static const shippingCouponHint = Tr('Nhập mã giảm phí giao hàng', 'Enter a delivery fee code');
  static const voucherTitleShipping = Tr('Chọn mã giảm phí giao hàng', 'Choose a delivery fee code');
  static const couponHint = Tr('Nhập mã giảm giá', 'Enter a discount code');
  static const couponApply = Tr('Áp dụng', 'Apply');
  static const couponRemove = Tr('Bỏ mã', 'Remove code');
  static Tr couponApplied(String code) => Tr('Đã áp dụng mã $code', 'Code $code applied');
  static const couponTooMany = Tr('Bạn đã thử quá nhiều mã, vui lòng thử lại sau ít phút.', 'You have tried too many codes. Please try again in a few minutes.');
  static const couponRemovedReview = Tr('Mã giảm giá không còn dùng được nên đã được bỏ. Hãy xem lại tổng tiền rồi đặt hàng.', 'The discount code can no longer be used and has been removed. Please review the total and place your order again.');
  // Chọn mã công khai.
  static const couponPick = Tr('Chọn mã', 'Choose code');
  static const voucherTitle = Tr('Chọn mã giảm giá', 'Choose a discount code');
  static const voucherEmpty = Tr('Chưa có mã giảm giá', 'No discount codes yet');
  static const voucherEmptyHint = Tr('Bạn vẫn có thể nhập mã nếu đã có.', 'You can still enter a code if you have one.');
  static const voucherLoadMore = Tr('Tải thêm', 'Load more');
  static const voucherLoadMoreError = Tr('Không tải thêm được mã. Kiểm tra mạng rồi bấm Thử lại.', 'Could not load more codes. Check your connection and tap Retry.');
  static const voucherUsedUp = Tr('Đã hết lượt', 'Fully redeemed');
  static Tr voucherDiscount(String type, int value, int? max) {
    final cap = max == null ? '' : ', tối đa ${formatVnd(max)}';
    final capEn = max == null ? '' : ', up to ${formatVnd(max)}';
    return switch (type) {
      'percent' => Tr('Giảm $value%$cap', '$value% off$capEn'),
      'fixed' => Tr('Giảm ${formatVnd(value)}', '${formatVnd(value)} off'),
      // 100% có trần chỉ miễn phí khi phí giao ≤ trần → không gọi là "miễn phí".
      'ship_pct' => value >= 100 && max == null
          ? const Tr('Miễn phí giao hàng', 'Free delivery')
          : Tr('Giảm $value% phí giao$cap', '$value% off delivery$capEn'),
      'ship_fixed' => Tr('Giảm ${formatVnd(value)} phí giao', '${formatVnd(value)} off delivery'),
      _ => const Tr('Mã giảm giá', 'Discount code'), // loại mới backend thêm sau: không đoán mức giảm
    };
  }
  static const voucherShippingFree = Tr('Đơn đã được miễn phí giao', 'This order already has free delivery');
  static const voucherOutOfRange = Tr('Địa chỉ ngoài vùng giao', 'Address is outside the delivery area');
  static Tr voucherMinOrder(int amount) => Tr(amount > 0 ? 'Đơn từ ${formatVnd(amount)}' : 'Mọi đơn hàng', amount > 0 ? 'Orders from ${formatVnd(amount)}' : 'Any order');
  static Tr voucherNeedMore(int amount) => Tr('Cần thêm ${formatVnd(amount)}', '${formatVnd(amount)} more needed');
  static Tr voucherTierLocked(String tier) => Tr('Dành cho hạng $tier trở lên', 'For $tier tier and above');
  static Tr voucherExpiry(DateTime d) {
    final l = d.toLocal();
    String two(int n) => n.toString().padLeft(2, '0');
    final at = '${two(l.day)}/${two(l.month)}/${l.year} ${two(l.hour)}:${two(l.minute)}';
    return Tr('HSD $at', 'Expires $at');
  }
  static const total = Tr('Tổng cộng', 'Total');
  static Tr distance(num km) => Tr('Khoảng cách ${km.toStringAsFixed(1)} km', 'Distance ${km.toStringAsFixed(1)} km');
  static Tr place(int total) => Tr('Đặt hàng · ${formatVnd(total)}', 'Place order · ${formatVnd(total)}');
  static const placeNoTotal = Tr('Đặt hàng', 'Place order'); // preview chưa khớp lựa chọn hiện tại: không hiện số tiền
  static const placing = Tr('Đang đặt hàng…', 'Placing order…');
  static const cannotPlace = Tr('Đơn hàng chưa thể đặt. Hãy xem lại thông tin đơn ở trên.', 'This order cannot be placed yet. Please review the order details above.');

  // Kết quả chưa rõ (mất mạng, hết giờ, lỗi máy chủ): gửi lại đúng yêu cầu cũ.
  static const unknownTitle = Tr('Chưa rõ đơn đã được tạo hay chưa', 'Not sure whether the order was created');
  static const unknownBody =
      Tr('Kết nối bị gián đoạn khi đặt hàng. Bấm "Thử lại" để kiểm tra: nếu đơn đã tạo, GoFoody hiện đúng đơn đó, không tạo đơn mới.', 'The connection was interrupted while placing the order. Tap "Retry" to check: if the order was created, GoFoody will show that order and will not create a new one.');
  static const retry = Tr('Thử lại', 'Retry');

  static const priceChangedTitle = Tr('Tổng tiền đã thay đổi', 'The total has changed');
  static Tr priceChangedBody(int oldTotal, int newTotal) => Tr('Tổng tiền đã đổi từ ${formatVnd(oldTotal)} thành ${formatVnd(newTotal)}. Hãy xem lại đơn rồi bấm đặt hàng lần nữa.', 'The total changed from ${formatVnd(oldTotal)} to ${formatVnd(newTotal)}. Please review the order and place it again.');
  static const review = Tr('Xem lại đơn', 'Review order');
  static const cartEmptyMaybePlaced =
      Tr('Giỏ hàng đang trống. Có thể đơn trước đã được tạo, hãy kiểm tra lại đơn hàng của bạn trước khi đặt tiếp.', 'Your cart is empty. Your previous order may already have been created; please check your orders before ordering again.');
  static const backToCart = Tr('Về giỏ hàng', 'Back to cart');

  // Kết quả
  static const resultTitle = Tr('Đặt hàng thành công', 'Order placed successfully');
  static const orderCode = Tr('Mã đơn', 'Order code');
  static const status = Tr('Trạng thái', 'Status');
  static const paymentMethod = Tr('Thanh toán', 'Payment');
  static const paymentStatus = Tr('Trạng thái thanh toán', 'Payment status');
  static const paidAt = Tr('Thanh toán lúc', 'Paid at');
  static const pendingConfirmation = Tr('Chờ xác nhận', 'Awaiting confirmation');
  static const shopWillConfirm = Tr('Cửa hàng sẽ xác nhận và chuẩn bị đơn.', 'The store will confirm and prepare your order.');
  static const continueShopping = Tr('Tiếp tục mua sắm', 'Continue shopping');
  static const backHome = Tr('Về trang chủ', 'Back to home');

  static Tr method(String m) => switch (m) { 'sepay' => sepay, 'vnpay' => vnpay, _ => cod };
  static Tr paymentStatusLabel(String s) => switch (s) {
    'cod_pending' => const Tr('Thu tiền khi giao', 'Pay on delivery'),
    'unpaid' => const Tr('Chưa thanh toán', 'Unpaid'),
    'pending' => const Tr('Đang chờ thanh toán', 'Awaiting payment'),
    'paid' => const Tr('Đã thanh toán', 'Paid'),
    'failed' => const Tr('Thanh toán thất bại', 'Payment failed'),
    'refunded' => const Tr('Đã hoàn tiền', 'Refunded'),
    'partially_refunded' => const Tr('Đã hoàn một phần', 'Partially refunded'),
    _ => Tr(s),
  };

  // VNPay
  static const cancelReason = 'Khách hủy thanh toán VNPay';
  static const vnpayTitle = Tr('Thanh toán VNPay', 'VNPay payment');
  static const vnpayLeaveTitle = Tr('Rời trang thanh toán?', 'Leave the payment page?');
  static const vnpayLeaveBody =
      Tr('Đơn hàng vẫn được giữ, chưa bị hủy. Nếu bạn đã trả tiền, GoFoody sẽ cập nhật kết quả trong giây lát.', 'Your order is still reserved and has not been cancelled. If you have already paid, GoFoody will update the result shortly.');
  static const vnpayStay = Tr('Ở lại', 'Stay');
  static const vnpayLeave = Tr('Rời trang', 'Leave');
  static const vnpayLoadErrorTitle = Tr('Không tải được trang thanh toán', 'Could not load the payment page');
  static const vnpayLoadErrorBody =
      Tr('Vui lòng kiểm tra kết nối mạng. Đơn hàng chưa bị hủy; nếu bạn đã trả tiền, GoFoody sẽ cập nhật khi nhận được kết quả.', 'Please check your connection. Your order has not been cancelled; if you have already paid, GoFoody will update it once the result arrives.');
  static const vnpayReload = Tr('Tải lại', 'Reload');
  static const vnpayCheckStatus = Tr('Kiểm tra trạng thái đơn', 'Check order status');
  static const opening = Tr('Đang mở trang thanh toán…', 'Opening the payment page…');
  static const waiting = Tr('Đang chờ kết quả thanh toán…', 'Waiting for the payment result…');
  static const noResultTitle = Tr('Chưa nhận được kết quả thanh toán', 'No payment result yet');
  static const noResultBody =
      Tr('Nếu bạn đã trả tiền, hãy bấm "Kiểm tra lại" sau ít phút. Đơn hàng vẫn được giữ đến hết thời gian giữ hàng.', 'If you have already paid, tap "Check again" in a few minutes. Your order stays reserved until the hold time ends.');
  static Tr holdUntil(DateTime t) {
    final l = t.toLocal();
    String two(int n) => n.toString().padLeft(2, '0');
    final at = '${two(l.hour)}:${two(l.minute)}';
    return Tr('Giữ hàng đến $at', 'Reserved until $at');
  }

  static const paidTitle = Tr('Thanh toán thành công', 'Payment successful');
  static const failedTitle = Tr('Thanh toán không thành công', 'Payment unsuccessful');
  // payment_failed có hai nguồn cùng payload: VNPay báo thất bại/khách hủy (IPN) hoặc hết giờ giữ hàng (scheduler).
  static const failedBody =
      Tr('Đơn đã kết thúc vì thanh toán không thành công hoặc đã hết thời gian giữ hàng. Hàng đã được hoàn kho, bạn có thể đặt đơn mới.', 'The order has ended because the payment failed or the hold time ran out. The items have been returned to stock and you can place a new order.');
  static const cancelledTitle = Tr('Đơn hàng đã hủy', 'Order cancelled');
  static const refundTitle = Tr('Đơn đã hủy nhưng GoFoody đã nhận tiền', 'Order cancelled but GoFoody received your payment');
  static const refundBody = Tr('GoFoody sẽ hoàn tiền thủ công cho bạn. Vui lòng giữ lại mã đơn để đối chiếu.', 'GoFoody will refund you manually. Please keep the order code for reference.');
  static const checkAgain = Tr('Kiểm tra lại', 'Check again');
  static const continuePay = Tr('Tiếp tục thanh toán', 'Continue payment');
  static const payAgain = Tr('Thanh toán lại', 'Pay again');
  static const payAgainTitle = Tr('Tạo lượt thanh toán mới?', 'Create a new payment attempt?');
  static const payAgainBody =
      Tr('Nếu bạn đã trả tiền ở lượt trước, đừng trả thêm: bấm "Kiểm tra lại" trước. Trả hai lần sẽ phải chờ hoàn tiền thủ công.', 'If you already paid in the previous attempt, do not pay again: tap "Check again" first. Paying twice means waiting for a manual refund.');
  static const cancelOrder = Tr('Hủy đơn', 'Cancel order');
  static const cancelTitle = Tr('Hủy đơn hàng này?', 'Cancel this order?');
  static const cancelBody = Tr('Hàng đang giữ sẽ được trả lại kho. Nếu bạn đã trả tiền, GoFoody sẽ hoàn tiền thủ công.', 'Reserved items will be returned to stock. If you have already paid, GoFoody will refund you manually.');
  static const keep = Tr('Không', 'No');
  static const confirm = Tr('Đồng ý', 'Yes');
  static const expired = Tr('Đã hết thời gian giữ hàng', 'The hold time has ended');
  static const attemptsExceeded = Tr('Đã hết số lần thanh toán', 'No payment attempts left');
  static const createUnknown =
      Tr('Không rõ đã tạo được lượt thanh toán hay chưa (lần trước có thể đã tạo lượt). Bấm "Kiểm tra lại" trước khi thanh toán lại.', 'Not sure whether a payment attempt was created (the previous try may have created one). Tap "Check again" before paying again.');
  static const badConfig = Tr('Cấu hình thanh toán không hợp lệ, chưa thể mở VNPay. Vui lòng thử lại sau.', 'The payment configuration is invalid, so VNPay cannot be opened. Please try again later.');

  // Trang chủ
  static Tr deliverTo(String address) => Tr('Giao đến: $address', 'Deliver to: $address');
}
