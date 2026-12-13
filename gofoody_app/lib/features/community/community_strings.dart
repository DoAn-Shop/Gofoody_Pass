import 'package:intl/intl.dart';
import '../../core/l10n/tr.dart';

/// Đường dẫn: bảng tin công khai ở gốc, "Bài viết của tôi" trong nhánh Tôi (cần đăng nhập).
abstract final class CommunityRoutes {
  static const feed = '/community';
  static String post(int id) => '/community/$id';
  static const mine = '/me/my-posts';
  static const create = '/me/my-posts/new';
  static String minePost(int id) => '/me/my-posts/$id';
  static String edit(int id) => '/me/my-posts/$id/edit';
}

final _date = DateFormat('dd/MM/yyyy');

/// Chuỗi tiếng Việt của Cộng đồng công thức.
abstract final class CommunityStrings {
  static const title = Tr('Cộng đồng công thức', 'Recipe Community');
  static const homeEntryHint = Tr('Xem món ngon, chia sẻ công thức của bạn', 'Browse tasty dishes, share your own recipes');
  static const mine = Tr('Bài viết của tôi', 'My posts');
  static const mineSubtitle = Tr('Công thức bạn đã đăng và trạng thái duyệt', 'Recipes you posted and their review status');
  static const create = Tr('Đăng công thức', 'Post a recipe');
  static const edit = Tr('Sửa công thức', 'Edit recipe');
  static const feedEmpty = Tr('Chưa có công thức nào', 'No recipes yet');
  static const feedEmptyHint = Tr('Hãy là người đầu tiên chia sẻ món ngon.', 'Be the first to share a tasty dish.');
  static const mineEmpty = Tr('Bạn chưa đăng công thức nào', 'You have not posted any recipes');
  static const mineEmptyHint = Tr('Bài mới cần Admin duyệt trước khi hiện công khai.', 'New posts must be approved by an Admin before they are public.');
  static const loadMore = Tr('Xem thêm', 'Load more');

  static Tr minutes(int m) => Tr('$m phút', m == 1 ? '1 min' : '$m mins');
  static Tr servings(int n) => Tr('$n người ăn', n == 1 ? 'Serves 1' : 'Serves $n');
  static Tr likes(int n) => Tr('$n thích', n == 1 ? '1 like' : '$n likes');
  static Tr comments(int n) => Tr('$n bình luận', n == 1 ? '1 comment' : '$n comments');
  static Tr postedOn(DateTime d) => Tr('Đăng ngày ${_date.format(d.toLocal())}', 'Posted on ${_date.format(d.toLocal())}');

  // Khớp App\Enums\PostStatus.
  static const statuses = {
    'pending': Tr('Chờ duyệt', 'Pending review'),
    'published': Tr('Đã đăng', 'Published'),
    'rejected': Tr('Bị từ chối', 'Rejected'),
    'hidden': Tr('Bị ẩn', 'Hidden'),
  };
  static Tr rejectReason(String r) => Tr('Lý do từ chối: $r', 'Rejection reason: $r');
  static const hiddenNote = Tr('Bài đã bị ẩn do vi phạm nên không sửa được. Bạn vẫn có thể xóa bài.', 'This post was hidden for a violation and cannot be edited. You can still delete it.');
  static const pendingNote = Tr('Bài đang chờ Admin duyệt, chưa hiện công khai.', 'This post is waiting for Admin approval and is not public yet.');

  // Chi tiết.
  static const ingredients = Tr('Nguyên liệu', 'Ingredients');
  static const steps = Tr('Các bước nấu', 'Cooking steps');
  static Tr step(int i) => Tr('Bước $i', 'Step $i');
  static const selfBuy = Tr('Tự chuẩn bị', 'Prepare yourself');
  static const buyIngredients = Tr('Thêm nguyên liệu vào giỏ', 'Add ingredients to cart');
  static Tr buyHint(int buyable, int total) => Tr('$buyable/$total nguyên liệu có sản phẩm GoFoody đang bán.', '$buyable/$total ingredients have GoFoody products on sale.');
  static const noBuyable = Tr('Chưa có nguyên liệu nào có sản phẩm GoFoody đang bán.', 'No ingredients have GoFoody products on sale yet.');
  static Tr cartAdded(int n) => Tr('Đã thêm $n sản phẩm vào giỏ.', n == 1 ? 'Added 1 product to cart.' : 'Added $n products to cart.');
  static Tr cartPartial(int added, String failed) => Tr('Đã thêm $added sản phẩm. Chưa thêm được: $failed.', 'Added $added ${added == 1 ? 'product' : 'products'}. Could not add: $failed.');
  static Tr cartNone(String failed) => Tr('Chưa thêm được sản phẩm nào: $failed.', 'Could not add any products: $failed.');
  static Tr unlinkedNote(int n) => Tr('Còn $n nguyên liệu bạn cần tự chuẩn bị.', n == 1 ? '1 ingredient left for you to prepare.' : '$n ingredients left for you to prepare.');
  static const cartUnknown = Tr('Chưa rõ đã thêm vào giỏ chưa do lỗi mạng. Hãy xem lại giỏ hàng.', 'We are not sure the items were added due to a network error. Please check your cart.');
  static const like = Tr('Thích', 'Like');
  static const unlike = Tr('Bỏ thích', 'Unlike');
  static const report = Tr('Báo cáo', 'Report');
  static const reportPostTitle = Tr('Báo cáo bài viết', 'Report post');
  static const reportCommentTitle = Tr('Báo cáo bình luận', 'Report comment');
  static const reportExplain = Tr('Vì sao nội dung này không phù hợp?', 'Why is this content inappropriate?');

  // Bình luận.
  static const commentsTitle = Tr('Bình luận', 'Comments');
  static const commentsEmpty = Tr('Chưa có bình luận.', 'No comments yet.');
  static const commentHint = Tr('Viết bình luận…', 'Write a comment…');
  static const send = Tr('Gửi', 'Send');
  static const deleteComment = Tr('Xóa bình luận', 'Delete comment');
  static const commentDeleted = Tr('Đã xóa bình luận.', 'Comment deleted.');
  static const loginToInteract = Tr('Đăng nhập để thích, bình luận hoặc báo cáo.', 'Sign in to like, comment or report.');
  static const login = Tr('Đăng nhập', 'Sign in');
  static Tr commentTooLong(int n, int max) => Tr('Tối đa $max ký tự (hiện $n).', 'Up to $max characters ($n now).');

  // Bài của tôi.
  static const delete = Tr('Xóa bài', 'Delete post');
  static const deleteConfirmTitle = Tr('Xóa bài viết?', 'Delete this post?');
  static const deleteConfirm = Tr('Bài, ảnh, bình luận và lượt thích sẽ bị xóa vĩnh viễn.', 'The post, photos, comments and likes will be permanently deleted.');
  static const cancel = Tr('Hủy', 'Cancel');
  static const confirmDelete = Tr('Xóa', 'Delete');
  static const deleted = Tr('Đã xóa bài viết.', 'Post deleted.');
  static const viewPublic = Tr('Xem bài công khai', 'View public post');

  // Form (giới hạn khớp StorePostRequest).
  static const fieldTitle = Tr('Tên món *', 'Dish name *');
  static const fieldDescription = Tr('Mô tả *', 'Description *');
  static const fieldServings = Tr('Khẩu phần (người) *', 'Servings (people) *');
  static const fieldMinutes = Tr('Thời gian nấu (phút) *', 'Cooking time (minutes) *');
  static const images = Tr('Ảnh món (1–5 ảnh, tối đa 5 MB/ảnh) *', 'Dish photos (1–5 photos, up to 5 MB each) *');
  static const addImage = Tr('Thêm ảnh', 'Add photo');
  static const removeImage = Tr('Bỏ ảnh', 'Remove photo');
  static const addStep = Tr('Thêm bước', 'Add step');
  static const addIngredient = Tr('Thêm nguyên liệu', 'Add ingredient');
  static const ingredientName = Tr('Tên nguyên liệu *', 'Ingredient name *');
  static const ingredientAmount = Tr('Định lượng *', 'Amount *');
  static const linkProduct = Tr('Liên kết sản phẩm GoFoody', 'Link a GoFoody product');
  static const unlinkProduct = Tr('Bỏ liên kết', 'Unlink');
  static const moveUp = Tr('Lên', 'Up');
  static const moveDown = Tr('Xuống', 'Down');
  static const remove = Tr('Xóa', 'Delete');
  static const searchProduct = Tr('Tìm sản phẩm', 'Search products');
  static const searchHint = Tr('Nhập tên sản phẩm', 'Enter a product name');
  static const noProduct = Tr('Không tìm thấy sản phẩm.', 'No products found.');
  static const submitCreate = Tr('Gửi duyệt', 'Submit for review');
  static const submitEdit = Tr('Lưu và gửi duyệt lại', 'Save and resubmit');
  static const editNote = Tr('Sau khi sửa, bài sẽ chờ Admin duyệt lại.', 'After editing, the post will wait for Admin approval again.');
  static const created = Tr('Đã gửi bài. Bài đang chờ Admin duyệt, chưa hiện công khai.', 'Post submitted. It is waiting for Admin approval and is not public yet.');
  static const updated = Tr('Đã lưu. Bài đang chờ Admin duyệt lại.', 'Saved. The post is waiting for Admin approval again.');
  static const required = Tr('Bắt buộc', 'Required');
  static Tr between(int min, int max) => Tr('Từ $min đến $max', 'From $min to $max');
  static Tr maxChars(int max) => Tr('Tối đa $max ký tự', 'Up to $max characters');
  static Tr minChars(int min) => Tr('Tối thiểu $min ký tự', 'At least $min characters');
  static const needImage = Tr('Cần ít nhất 1 ảnh.', 'At least 1 photo is required.');
  static const tooManyImages = Tr('Tối đa 5 ảnh.', 'Up to 5 photos.');
  static Tr imageTooBig(String name) => Tr('Ảnh "$name" lớn hơn 5 MB.', 'Photo "$name" is larger than 5 MB.');
  static const imageFormat = Tr('Chỉ nhận ảnh JPG, PNG, WEBP.', 'Only JPG, PNG and WEBP images are accepted.');
  static const needStep = Tr('Cần ít nhất 1 bước.', 'At least 1 step is required.');
  static const needIngredient = Tr('Cần ít nhất 1 nguyên liệu.', 'At least 1 ingredient is required.');
  static const fixErrors = Tr('Vui lòng kiểm tra lại các ô báo lỗi.', 'Please check the fields with errors.');
  static const uploadUnknown = Tr('Chưa rõ bài đã gửi được chưa do lỗi mạng. Hãy xem "Bài viết của tôi" trước khi gửi lại.', 'We are not sure the post was sent due to a network error. Check "My posts" before sending again.');
}
