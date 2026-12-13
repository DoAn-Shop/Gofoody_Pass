import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

/// Ảnh SP/danh mục/banner từ Cloudinary, có cache; chưa có ảnh hoặc lỗi tải → ô nền mint + icon.
class ProductImage extends StatelessWidget {
  const ProductImage({super.key, required this.url, this.icon = Icons.local_grocery_store_outlined});

  final String? url;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final placeholder = ColoredBox(
      color: scheme.surfaceContainerLow,
      child: Center(child: Icon(icon, size: 40, color: scheme.primary)),
    );
    if (url == null) return placeholder;
    return CachedNetworkImage(
      imageUrl: url!,
      fit: BoxFit.cover,
      placeholder: (_, _) => ColoredBox(color: scheme.surfaceContainerLow),
      errorWidget: (_, _, _) => placeholder,
    );
  }
}
