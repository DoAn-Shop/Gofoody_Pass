import '../../core/l10n/tr.dart';

abstract final class SupportChatRoutes {
  static const chat = '/me/support-chat';
}

/// Chuỗi feature chat hỗ trợ với cửa hàng.
abstract final class SupportChatStrings {
  static const title = Tr('Chat với cửa hàng', 'Chat with the store');
  static const emptyTitle = Tr('Chưa có tin nhắn', 'No messages yet');
  static const emptyHint = Tr('Gửi câu hỏi về đơn hàng hoặc sản phẩm, cửa hàng sẽ phản hồi tại đây.', 'Ask about your orders or products, and the store will reply here.');
  static const inputHint = Tr('Nhập tin nhắn…', 'Type a message…');
  static const inputLabel = Tr('Tin nhắn cho cửa hàng', 'Message to the store');
  static const send = Tr('Gửi tin nhắn', 'Send message');
  static const sending = Tr('Đang gửi…', 'Sending…');
  static const seen = Tr('Đã xem', 'Seen');
  static const loadOlder = Tr('Tải tin cũ hơn', 'Load older messages');
  static const store = Tr('Cửa hàng', 'Store');

  // Ảnh chat. [imageText] phải giống Admin để bản xem trước của phòng thống nhất.
  static const imageText = '[Hình ảnh]';
  static const attach = Tr('Gửi ảnh', 'Send photo');
  static const imageUploading = Tr('Đang gửi ảnh…', 'Sending photo…');
  static const imageFailed = Tr('Chưa gửi được ảnh.', 'Could not send the photo.');
  static const imageCancel = Tr('Bỏ ảnh', 'Remove photo');
  static const imageBadFormat = Tr('Chỉ gửi được ảnh JPG, PNG hoặc WebP.', 'Only JPG, PNG or WebP photos can be sent.');
  static const imageTooLarge = Tr('Ảnh lớn hơn 5 MB.', 'The photo is larger than 5 MB.');
  static const imageRejected = Tr('Ảnh không gửi được vào cuộc trò chuyện. Vui lòng thử lại.', 'The photo could not be sent to the conversation. Please try again.');
  static const imageLoadFailed = Tr('Không tải được ảnh', 'Could not load the photo');
  static const imageReload = Tr('Không tải được ảnh. Chạm để tải lại', 'Could not load the photo. Tap to reload');
  static const imageOpen = Tr('Ảnh trong tin nhắn, chạm để xem lớn', 'Photo in message, tap to enlarge');

  static const notConfigured = Tr('Chat chưa được cấu hình trên bản cài này.', 'Chat is not configured on this installation.');
  static const forbidden = Tr('Bạn không có quyền truy cập cuộc trò chuyện này.', 'You do not have access to this conversation.');
  static const tooLong = Tr('Tin nhắn dài quá 1000 ký tự.', 'The message is longer than 1000 characters.');
  static const failed = Tr('Không kết nối được chat. Vui lòng thử lại.', 'Could not connect to chat. Please try again.');
  static const streamFailed = Tr('Mất kết nối nên tin mới chưa cập nhật.', 'Connection lost, so new messages are not updating.');
  static const olderFailed = Tr('Chưa tải được tin cũ hơn.', 'Could not load older messages.');
  static const loadingOlder = Tr('Đang tải tin cũ hơn', 'Loading older messages');
}
