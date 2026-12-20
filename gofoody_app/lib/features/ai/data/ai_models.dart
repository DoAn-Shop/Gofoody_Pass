class AiConversation {
  const AiConversation({required this.id, this.title, this.lastMessageAt});

  final int id;
  final String? title;
  final DateTime? lastMessageAt;

  factory AiConversation.fromJson(Map<String, dynamic> json) => AiConversation(
        id: json['id'] as int,
        title: (json['title'] as String?)?.trim(),
        lastMessageAt: DateTime.tryParse(json['last_message_at'] as String? ?? '')?.toLocal(),
      );
}

/// Tin chatbot (ChatbotService::present). Tin `user` chỉ có 4 field đầu; giá, tồn và
/// `suggested_quantity` do backend lấy từ CSDL, app chỉ hiển thị.
class AiMessage {
  const AiMessage({
    required this.id,
    required this.isUser,
    required this.content,
    this.products = const [],
    this.recipe,
    this.missingIngredients = const [],
    this.uncheckedIngredients = const [],
    this.estimatedTotal,
    this.actions = const [],
    this.isFallback = false,
  });

  final int id;
  final bool isUser;
  final String content;
  final List<AiProduct> products;
  final AiRecipe? recipe;
  final List<String> missingIngredients;

  /// Nguyên liệu cần mua nhưng chưa nằm trong lần tra cứu sản phẩm (tin cũ không có field này → rỗng).
  final List<String> uncheckedIngredients;
  final int? estimatedTotal;
  final List<String> actions;
  final bool isFallback;

  /// Các SP còn thêm được (backend đã kẹp số lượng gợi ý theo tồn kho).
  Map<int, int> get addable => {for (final p in products) if (p.suggestedQuantity > 0) p.id: p.suggestedQuantity};

  factory AiMessage.fromJson(Map<String, dynamic> j) => AiMessage(
        id: j['id'] as int,
        isUser: j['role'] == 'user',
        content: j['content'] as String,
        products: [for (final p in j['products'] as List? ?? const []) AiProduct.fromJson(p as Map<String, dynamic>)],
        recipe: j['recipe'] == null ? null : AiRecipe.fromJson(j['recipe'] as Map<String, dynamic>),
        missingIngredients: [for (final s in j['missing_ingredients'] as List? ?? const []) s as String],
        uncheckedIngredients: [for (final s in j['unchecked_ingredients'] as List? ?? const []) s as String],
        estimatedTotal: j['estimated_total'] as int?,
        actions: [for (final a in j['actions'] as List? ?? const []) a as String],
        isFallback: j['is_fallback'] as bool? ?? false,
      );
}

class AiProduct {
  const AiProduct({
    required this.id,
    required this.name,
    required this.currentPrice,
    this.unit,
    this.imageUrl,
    required this.stock,
    required this.suggestedQuantity,
  });

  final int id;
  final String name;
  final int currentPrice;
  final String? unit;
  final String? imageUrl;
  final int stock;
  final int suggestedQuantity;

  factory AiProduct.fromJson(Map<String, dynamic> j) => AiProduct(
        id: j['id'] as int,
        name: j['name'] as String,
        currentPrice: j['current_price'] as int,
        unit: j['unit'] as String?,
        imageUrl: j['image_url'] as String?,
        stock: j['stock'] as int,
        suggestedQuantity: j['suggested_quantity'] as int,
      );
}

class AiRecipe {
  const AiRecipe({required this.name, this.servings, this.ingredients = const [], this.steps = const []});

  final String name;
  final int? servings;
  final List<String> ingredients;
  final List<String> steps;

  factory AiRecipe.fromJson(Map<String, dynamic> j) => AiRecipe(
        name: j['name'] as String,
        servings: j['servings'] as int?,
        ingredients: [
          for (final i in j['ingredients'] as List? ?? const []) (i as Map<String, dynamic>)['name'] as String,
        ],
        steps: [for (final s in j['steps'] as List? ?? const []) s as String],
      );
}
