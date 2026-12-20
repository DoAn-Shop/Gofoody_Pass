import '../../core/utils/money.dart';
import '../../core/l10n/tr.dart';

/// Chuỗi feature "Hỏi bếp AI".
abstract final class AiStrings {
  static const title = Tr('Hỏi bếp AI', 'Ask the AI Chef');
  static const history = Tr('Lịch sử trò chuyện', 'Chat history');
  static const historyEmpty = Tr('Chưa có cuộc trò chuyện nào', 'No conversations yet');
  static const historyHint = Tr('Các cuộc trò chuyện sẽ hiện ở đây sau khi bạn gửi câu hỏi.', 'Your chats will appear here once you send a question.');
  static const untitled = Tr('Cuộc trò chuyện', 'Conversation');
  static const current = Tr('Đang mở', 'Open');
  static const jumpToEnd = Tr('Cuộn đến tin nhắn mới nhất', 'Scroll to latest message');
  static const older = Tr('Xem tin nhắn cũ hơn', 'Load earlier messages');
  static const newChat = Tr('Cuộc trò chuyện mới', 'New conversation');
  static const emptyTitle = Tr('Hôm nay nấu gì?', 'What should we cook today?');
  static const emptyHint = Tr('Hỏi bếp AI món ăn, công thức hoặc nguyên liệu – bếp sẽ gợi ý sản phẩm đang bán.', 'Ask the AI Chef about dishes, recipes or ingredients – the chef will suggest products we sell.');
  static const suggestions = [
    Tr('Nấu canh chua cho 4 người', 'Cook sour soup for 4 people'),
    Tr('Món chay dưới 100.000đ', 'Vegetarian dishes under 100.000đ'),
    Tr('Hôm nay ăn gì cho nhanh?', 'What can I cook quickly today?'),
  ];
  static const inputHint = Tr('Nhập câu hỏi cho bếp…', 'Type a question for the chef…');
  static const inputLabel = Tr('Câu hỏi cho bếp AI', 'Question for the AI Chef');
  static const send = Tr('Gửi câu hỏi', 'Send question');
  static const thinking = Tr('Bếp đang nghĩ…', 'The chef is thinking…');
  static const you = Tr('Bạn', 'You');
  static const bot = Tr('Bếp AI', 'AI Chef');

  // Câu hỏi đang chờ bị lỗi
  static const busy = Tr('Bếp vẫn đang xử lý câu hỏi này. Đợi giây lát rồi bấm "Kiểm tra lại".', 'The chef is still working on this question. Wait a moment, then tap "Check again".');
  static const rateLimited = Tr('Bạn đã hỏi nhiều trong thời gian ngắn (tối đa 10 câu/phút, 50 câu/ngày). Vui lòng thử lại sau.', 'You have asked many questions in a short time (up to 10 per minute, 50 per day). Please try again later.');
  static const unsure = Tr('Chưa rõ câu hỏi đã tới bếp chưa. Bấm "Gửi lại" – câu hỏi sẽ không bị tính hai lần.', 'We are not sure your question reached the chef. Tap "Resend" – it will not be counted twice.');
  static const checkAgain = Tr('Kiểm tra lại', 'Check again');
  static const resend = Tr('Gửi lại', 'Resend');
  static const discard = Tr('Bỏ câu hỏi', 'Discard question');

  // Câu trả lời
  static const fallback = Tr('Bếp AI tạm thời không trả lời được, đây là gợi ý dự phòng.', 'The AI Chef cannot answer right now, here is a backup suggestion.');
  static const searchProducts = Tr('Tìm sản phẩm', 'Search products');
  static const viewProduct = Tr('Xem sản phẩm', 'View product');
  static const addToCart = Tr('Thêm vào giỏ', 'Add to cart');
  static const soldOut = Tr('Hết hàng', 'Sold out');
  static const addAll = Tr('Thêm tất cả', 'Add all');
  static Tr suggestedQty(int q, String? unit) => Tr('Gợi ý: $q ${unit ?? 'sản phẩm'}', 'Suggested: $q ${unit ?? (q == 1 ? 'item' : 'items')}');
  static Tr estimatedTotal(int amount) => Tr('Tạm tính gợi ý: ${formatVnd(amount)}', 'Estimated total: ${formatVnd(amount)}');
  static const priceNote = Tr('Giá cuối cùng tính ở giỏ hàng.', 'The final price is calculated in your cart.');
  static Tr recipe(String name, int? servings) => Tr(servings == null ? 'Công thức: $name' : 'Công thức: $name ($servings người)', servings == null ? 'Recipe: $name' : 'Recipe: $name (serves $servings)');
  static const ingredients = Tr('Nguyên liệu', 'Ingredients');
  static const steps = Tr('Cách làm', 'Steps');
  // Danh sách chỉ là kết quả một lần tra cứu có giới hạn, không khẳng định cửa hàng không bán.
  static const missing = Tr('Chưa tìm thấy trong lần tra cứu này', 'Not found in this search');
  static const unchecked = Tr('Chưa kiểm tra tại cửa hàng', 'Not checked in store');
  static Tr addedAll(int n) => Tr('Đã thêm $n sản phẩm vào giỏ', n == 1 ? 'Added 1 product to cart' : 'Added $n products to cart');
  static Tr addedSome(int n, int skipped) => Tr('Đã thêm $n sản phẩm, $skipped sản phẩm không thêm được (hết hàng hoặc ngừng bán)', 'Added $n ${n == 1 ? 'product' : 'products'}, $skipped could not be added (sold out or discontinued)');
  static const addedNone = Tr('Không thêm được sản phẩm nào (hết hàng hoặc ngừng bán)', 'No products could be added (sold out or discontinued)');
  static const addUnsure = Tr('Chưa rõ đã thêm vào giỏ hay chưa, vui lòng xem giỏ trước khi thêm lại.', 'We are not sure whether the items were added. Please check your cart before adding again.');
}
