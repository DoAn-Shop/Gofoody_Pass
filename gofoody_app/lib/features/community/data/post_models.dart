import 'package:image_picker/image_picker.dart';

import '../../../core/network/api_response.dart';
import '../../catalog/data/product.dart';

/// Tác giả: backend chỉ trả tên + avatar (không email/SĐT/user_id).
class PostAuthor {
  const PostAuthor({required this.name, required this.avatarUrl});

  final String name;
  final String? avatarUrl;

  factory PostAuthor.fromJson(Object? j) {
    final m = j is Map<String, dynamic> ? j : const <String, dynamic>{};
    return PostAuthor(name: m['name'] as String? ?? '', avatarUrl: m['avatar_url'] as String?);
  }
}

/// Thẻ bài `GET /posts`. [status]/[rejectReason] chỉ có ở `GET /posts/mine…`.
class PostCard {
  const PostCard({
    required this.id,
    required this.title,
    required this.description,
    required this.coverImageUrl,
    required this.cookMinutes,
    required this.servings,
    required this.author,
    required this.likeCount,
    required this.commentCount,
    required this.isLiked,
    required this.isMine,
    required this.publishedAt,
    this.status,
    this.rejectReason,
  });

  final int id;
  final String title;
  final String description;
  final String? coverImageUrl;
  final int cookMinutes;
  final int servings;
  final PostAuthor author;
  final int likeCount;
  final int commentCount;
  final bool isLiked;
  final bool isMine;
  final DateTime? publishedAt;
  final String? status;
  final String? rejectReason;

  bool get isHidden => status == 'hidden';

  factory PostCard.fromJson(Map<String, dynamic> j) {
    final published = j['published_at'] as String?;
    return PostCard(
      id: j['id'] as int,
      title: j['title'] as String,
      description: j['description'] as String? ?? '',
      coverImageUrl: j['cover_image_url'] as String?,
      cookMinutes: j['cook_minutes'] as int,
      servings: j['servings'] as int,
      author: PostAuthor.fromJson(j['author']),
      likeCount: j['like_count'] as int? ?? 0,
      commentCount: j['comment_count'] as int? ?? 0,
      isLiked: j['is_liked'] as bool? ?? false,
      isMine: j['is_mine'] as bool? ?? false,
      publishedAt: published == null ? null : DateTime.parse(published),
      status: j['status'] as String?,
      rejectReason: j['reject_reason'] as String?,
    );
  }
}

class PostImageRef {
  const PostImageRef({required this.id, required this.url});

  final int id;
  final String url;
}

/// [product] null = chưa liên kết hoặc SP không còn bán (backend lọc `visible`) → khách tự chuẩn bị.
class PostIngredient {
  const PostIngredient({required this.name, required this.amount, required this.product});

  final String name;
  final String amount;
  final Product? product;
}

/// Chi tiết bài: thẻ + ảnh, bước, nguyên liệu, `cart_items` (product_id duy nhất, còn bán) và số nguyên liệu tự mua.
class PostDetail {
  const PostDetail({
    required this.card,
    required this.images,
    required this.steps,
    required this.ingredients,
    required this.cartProductIds,
    required this.unlinkedCount,
  });

  final PostCard card;
  final List<PostImageRef> images;
  final List<String> steps;
  final List<PostIngredient> ingredients;

  /// Gửi thẳng `POST /cart/items/bulk`, mỗi id quantity 1 (không quy đổi định lượng).
  final List<int> cartProductIds;
  final int unlinkedCount;

  factory PostDetail.fromJson(Map<String, dynamic> j) => PostDetail(
        card: PostCard.fromJson(j),
        images: [
          for (final e in j['images'] as List)
            PostImageRef(id: (e as Map<String, dynamic>)['id'] as int, url: e['url'] as String),
        ],
        steps: [for (final s in j['steps'] as List) s as String],
        ingredients: [
          for (final e in j['ingredients'] as List)
            PostIngredient(
              name: (e as Map<String, dynamic>)['name'] as String,
              amount: e['amount'] as String,
              product: e['product'] is Map<String, dynamic> ? Product.fromJson(e['product'] as Map<String, dynamic>) : null,
            ),
        ],
        cartProductIds: [
          for (final e in j['cart_items'] as List) (e as Map<String, dynamic>)['product_id'] as int,
        ],
        unlinkedCount: j['unlinked_ingredient_count'] as int? ?? 0,
      );
}

class PostComment {
  const PostComment({
    required this.id,
    required this.content,
    required this.author,
    required this.isMine,
    required this.createdAt,
  });

  final int id;
  final String content;
  final PostAuthor author;
  final bool isMine;
  final DateTime createdAt;

  factory PostComment.fromJson(Map<String, dynamic> j) => PostComment(
        id: j['id'] as int,
        content: j['content'] as String,
        author: PostAuthor.fromJson(j['author']),
        isMine: j['is_mine'] as bool? ?? false,
        createdAt: DateTime.parse(j['created_at'] as String),
      );
}

/// Một trang của danh sách phân trang (`meta.current_page/last_page`).
class Paged<T> {
  const Paged({required this.items, required this.page, required this.lastPage});

  final List<T> items;
  final int page;
  final int lastPage;

  factory Paged.from(ApiResponse res, T Function(Map<String, dynamic>) parse) => Paged(
        items: [for (final e in res.dataList) parse(e)],
        page: res.meta?['current_page'] as int? ?? 1,
        lastPage: res.meta?['last_page'] as int? ?? 1,
      );
}

/// Một dòng nguyên liệu trong form; [productName] chỉ để hiển thị liên kết.
class IngredientDraft {
  const IngredientDraft({required this.name, required this.amount, this.productId, this.productName});

  final String name;
  final String amount;
  final int? productId;
  final String? productName;
}

/// Nội dung gửi `POST /posts` hoặc `PUT /posts/{id}` (sửa = thay toàn bộ nội dung).
class PostDraft {
  const PostDraft({
    required this.title,
    required this.description,
    required this.cookMinutes,
    required this.servings,
    required this.steps,
    required this.ingredients,
    this.keepImageIds = const [],
    this.newImages = const [],
  });

  final String title;
  final String description;
  final int cookMinutes;
  final int servings;
  final List<String> steps;
  final List<IngredientDraft> ingredients;
  final List<int> keepImageIds;
  final List<XFile> newImages;

  /// Trường văn bản dạng khóa mảng Laravel (`steps[0]`, `ingredients[0][name]`); ảnh do repository thêm.
  Map<String, String> toFields() => {
        'title': title,
        'description': description,
        'cook_minutes': '$cookMinutes',
        'servings': '$servings',
        for (var i = 0; i < steps.length; i++) 'steps[$i]': steps[i],
        for (var i = 0; i < ingredients.length; i++) ...{
          'ingredients[$i][name]': ingredients[i].name,
          'ingredients[$i][amount]': ingredients[i].amount,
          if (ingredients[i].productId != null) 'ingredients[$i][product_id]': '${ingredients[i].productId}',
        },
        for (var i = 0; i < keepImageIds.length; i++) 'keep_image_ids[$i]': '${keepImageIds[i]}',
      };
}
