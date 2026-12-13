import 'package:flutter/material.dart';

import '../../../../core/theme/app_theme.dart';
import '../../catalog_strings.dart';

/// "Tìm kiếm gần đây": danh sách phẳng – icon lịch sử, từ khóa, nút xóa từng dòng; divider mảnh,
/// không card/chip/bóng. Chỉ hiển thị; lưu/xóa do màn tìm kiếm + SearchHistoryController lo.
class SearchHistorySection extends StatelessWidget {
  const SearchHistorySection({
    super.key,
    required this.items,
    required this.onSelect,
    required this.onRemove,
    required this.onClearAll,
  });

  final List<String> items;
  final ValueChanged<String> onSelect;
  final ValueChanged<String> onRemove;
  final VoidCallback onClearAll;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.screen, 0, AppSpacing.sm, 0),
          child: Row(
            children: [
              Expanded(child: Text(CatalogStrings.recentSearches.of(context), style: text.titleSmall)),
              if (items.isNotEmpty)
                TextButton(onPressed: onClearAll, child: Text(CatalogStrings.clearAllHistory.of(context))),
            ],
          ),
        ),
        if (items.isEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.xs, AppSpacing.screen, AppSpacing.md),
            child: Text(CatalogStrings.noRecentSearches.of(context), style: text.bodySmall),
          )
        else
          for (final (i, term) in items.indexed) ...[
            if (i > 0) const Divider(height: 1, indent: AppSpacing.screen, endIndent: AppSpacing.screen),
            ListTile(
              contentPadding: const EdgeInsets.only(left: AppSpacing.screen, right: AppSpacing.xs),
              leading: const Icon(Icons.history),
              title: Text(term, maxLines: 1, overflow: TextOverflow.ellipsis),
              onTap: () => onSelect(term),
              // Nút riêng thắng gesture của dòng: chạm ✕ chỉ xóa, không tìm.
              trailing: IconButton(
                tooltip: CatalogStrings.removeSearchTerm.of(context, {'term': term}),
                icon: const Icon(Icons.close),
                onPressed: () => onRemove(term),
              ),
            ),
          ],
        const Divider(height: 1),
      ],
    );
  }
}
