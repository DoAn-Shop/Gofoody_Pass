import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/confirm_dialog.dart';
import '../../../core/widgets/state_views.dart';
import '../application/catalog_providers.dart';
import '../application/product_list_controller.dart';
import '../application/search_history_controller.dart';
import '../catalog_strings.dart';
import '../data/product_query.dart';
import '../data/search_history_store.dart';
import 'widgets/product_grid.dart';
import 'widgets/search_history_section.dart';

/// Nguồn của một thao tác lịch sử: phạm vi + vé phiên lúc thao tác được tạo.
typedef _Origin = ({String? scope, SessionTicket ticket});

/// Tìm kiếm + lọc + sắp xếp + phân trang. Gõ xong 400 ms mới gọi API.
class ProductListScreen extends ConsumerStatefulWidget {
  const ProductListScreen({super.key, this.initial = const ProductQuery(), this.browse = false});

  final ProductQuery initial;

  /// Mở để xem danh sách → không tự bật bàn phím dù chưa có bộ lọc.
  final bool browse;

  @override
  ConsumerState<ProductListScreen> createState() => _ProductListScreenState();
}

class _ProductListScreenState extends ConsumerState<ProductListScreen> {
  static const _debounce = Duration(milliseconds: 400);

  /// Còn cách đáy bao nhiêu px thì tải trang tiếp.
  static const _loadMoreThreshold = 600.0;

  /// Ít hơn số này (khi lọc danh mục + có từ khóa) → gợi ý tìm mọi danh mục.
  static const _fewResults = 5;

  late ProductQuery _query = widget.initial;
  late final _text = TextEditingController(text: widget.initial.q);
  Timer? _timer;

  /// Phạm vi lịch sử lúc từ khóa hiện hành được đặt (gõ/Tìm/chọn lịch sử). Lọc/sắp xếp không đổi giá trị này:
  /// từ khóa của phiên cũ vẫn thuộc phiên cũ dù màn còn mở sau khi hết phiên (Checkpoint C).
  /// Kèm vé phiên → A-thế-hệ-1 và A-thế-hệ-3 (cùng phạm vi `user_<id>`) vẫn phân biệt được.
  late _Origin _queryOrigin;

  @override
  void initState() {
    super.initState();
    _queryOrigin = _origin(); // chụp lúc mở màn (không để `late` chụp trễ lúc đọc lần đầu)
  }

  _Origin _origin([String? scope]) => (
        scope: scope ?? ref.read(searchHistoryScopeProvider),
        ticket: ref.read(sessionCoordinatorProvider).captureTicket(),
      );

  @override
  void dispose() {
    _timer?.cancel();
    _text.dispose();
    super.dispose();
  }

  /// Lọc/sắp xếp/danh mục: không đổi từ khóa nên không đổi [_queryOrigin].
  void _apply(ProductQuery q) {
    if (q == _query) return;
    setState(() => _query = q);
  }

  /// Đặt từ khóa kèm phạm vi chụp lúc người dùng tạo lượt đó; giữ nguyên null (auth chưa xác định →
  /// không bao giờ ghi lịch sử), không đọc lại phạm vi lúc áp dụng (debounce chạy trễ sau khi hết phiên).
  void _setKeyword(String v, _Origin origin) {
    _queryOrigin = origin;
    _apply(_query.copyWith(q: v));
  }

  void _onTyping(String v) {
    setState(() {}); // hiện/ẩn nút xóa
    _timer?.cancel();
    final origin = _origin(); // phạm vi + phiên lúc gõ, không phải lúc timer chạy
    _timer = Timer(_debounce, () => _setKeyword(v, origin));
  }

  // Lượt chủ động (Tìm/chọn lịch sử/xóa ô): phạm vi hiện hành, kể cả khi trùng từ khóa cũ.
  void _search(String v) {
    _timer?.cancel();
    _setKeyword(v, _origin());
  }

  /// Bấm Tìm trên bàn phím = lượt tìm đã chốt → ghi lịch sử một lần. Gõ/debounce/lọc/sắp xếp/tải thêm không ghi.
  void _submit(String v) {
    _search(v);
    _remember(v);
  }

  void _remember(String v, {String? expectedScope}) => ref
      .read(searchHistoryProvider.notifier)
      .add(v, expectedScope: expectedScope)
      .ignore();

  void _clear() {
    _text.clear();
    setState(() {}); // ẩn nút xóa, hiện lại lịch sử kể cả khi query đã trống
    _search('');
  }

  /// Màn mở để tìm (ô tìm kiếm trang chủ, AI; chưa có bộ lọc) – nơi duy nhất hiện lịch sử.
  /// Xem danh sách ("Xem thêm"), danh mục, banner giữ nguyên như cũ.
  bool get _searchContext =>
      !widget.browse && widget.initial == const ProductQuery();

  /// [scope] = phạm vi của danh sách lịch sử lúc được vẽ. Đã đổi (hết phiên/đăng xuất) → thao tác của
  /// danh sách cũ bị hủy: không điền từ khóa của người trước, không đụng lịch sử phạm vi mới (Checkpoint A).
  /// Thêm điều kiện phiên lúc tạo thao tác vẫn là phiên đang dùng (không chỉ so phạm vi theo user id).
  bool _staleScope(_Origin o) =>
      o.scope == null ||
      ref.read(searchHistoryScopeProvider) != o.scope ||
      !ref.read(sessionCoordinatorProvider).isCurrent(o.ticket);

  void _selectHistory(String term, _Origin origin) {
    if (_staleScope(origin)) return;
    _text.value = TextEditingValue(
      text: term,
      selection: TextSelection.collapsed(offset: term.length),
    );
    FocusScope.of(context).unfocus();
    setState(() {});
    // Gán controller.value không gọi onChanged → không thêm request debounce.
    _search(term);
    _remember(term, expectedScope: origin.scope);
  }

  /// Mở SP từ kết quả đang hiện: chỉ ghi khi kết quả đúng là của từ khóa đang hiển thị trong ô (không stale)
  /// và từ khóa được đặt trong phạm vi hiện hành (không ghi từ khóa của phiên cũ sang khách – Checkpoint C).
  void _openedFromResults(ProductQuery shown) {
    if (shown == _query &&
        !_staleScope(_queryOrigin) &&
        SearchHistoryStore.normalize(_text.text) ==
            SearchHistoryStore.normalize(shown.q)) {
      _remember(shown.q, expectedScope: _queryOrigin.scope);
    }
  }

  Future<void> _removeHistory(String term, _Origin origin) async {
    if (_staleScope(origin)) return;
    final notifier = ref.read(searchHistoryProvider.notifier);
    if (!await notifier.remove(term, expectedScope: origin.scope)) {
      _deleteFailed(origin);
    }
  }

  /// Phạm vi chụp lúc mở hộp thoại; người dùng xác nhận sau khi phạm vi đổi → hủy im lặng.
  Future<void> _clearHistory(_Origin origin) async {
    if (_staleScope(origin)) return;
    final confirmed = await showConfirmDialog(
      context,
      title: CatalogStrings.clearHistoryTitle.of(context),
      message: CatalogStrings.clearHistoryMessage.of(context),
      cancelLabel: CatalogStrings.cancel.of(context),
      confirmLabel: CatalogStrings.clearAllHistory.of(context),
      destructive: true,
    );
    if (!confirmed || !mounted || _staleScope(origin)) return;
    final notifier = ref.read(searchHistoryProvider.notifier);
    if (!await notifier.clear(expectedScope: origin.scope)) _deleteFailed(origin);
  }

  /// Chỉ báo lỗi khi vẫn cùng phạm vi (bị hủy vì đổi phạm vi không phải lỗi xóa).
  void _deleteFailed(_Origin origin) {
    if (!mounted || _staleScope(origin)) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(CatalogStrings.historyDeleteFailed.of(context))),
    );
  }

  Future<void> _pickCategory() async {
    // Bọc trong record để phân biệt "Tất cả danh mục" (null) với đóng sheet.
    final picked = await showModalBottomSheet<(int?,)>(
      context: context,
      showDragHandle: true,
      builder: (_) => _CategorySheet(selected: _query.categoryId),
    );
    if (picked != null) _apply(_query.copyWith(categoryId: () => picked.$1));
  }

  void _clearCategory() => _apply(_query.copyWith(categoryId: () => null));

  /// Chip làm hẹp kết quả đang bật → 0 kết quả thì gợi ý xóa. "Còn hàng" tắt chỉ làm rộng nên không tính.
  bool get _narrowed => _query.onSale || _query.under50k;

  /// Bỏ chip lọc, "Còn hàng" về mặc định bật; giữ từ khóa, danh mục, sort.
  void _clearFilters() => _apply(_query.copyWith(onSale: false, under50k: false, inStock: true));

  bool _suggestAll(int total) =>
      _query.categoryId != null &&
      _query.q.trim().isNotEmpty &&
      total < _fewResults;

  Future<void> _pickSort() async {
    final picked = await showModalBottomSheet<ProductSort>(
      context: context,
      showDragHandle: true,
      builder: (_) => _SortSheet(
        selected: _query.effectiveSort,
        hasKeyword: _query.q.trim().isNotEmpty,
      ),
    );
    if (picked != null) _apply(_query.copyWith(sort: picked));
  }

  @override
  Widget build(BuildContext context) {
    final shown = _query;
    final provider = productListProvider(shown);
    final list = ref.watch(provider);
    // Ô trống trong ngữ cảnh tìm kiếm → lịch sử nằm trên danh sách (vẫn duyệt SP được); có chữ → chỉ kết quả.
    // Luôn watch để controller bám đúng phạm vi tài khoản suốt lúc màn mở (kể cả khi ô đang có chữ).
    final historyState = ref.watch(searchHistoryProvider);
    // Danh sách chỉ hiện khi controller đã đọc xong phạm vi này → phạm vi đi kèm các thao tác trên danh sách.
    // Watch thế hệ để danh sách (và vé đi kèm) vẽ lại khi phiên đổi mà phạm vi không đổi (cùng tài khoản).
    ref.watch(sessionContextProvider.select((s) => s.generation));
    final historyOrigin = _origin(ref.watch(searchHistoryScopeProvider));
    final history = _searchContext && _text.text.trim().isEmpty
        ? switch (historyState) {
            AsyncData(:final value) => value,
            _ => null, // đang đọc/đổi tài khoản → không hiện gì, tránh lộ lịch sử phạm vi cũ
          }
        : null;
    return Scaffold(
      appBar: AppBar(
        titleSpacing: 0,
        title: Semantics(
          label: CatalogStrings.searchTitle.of(context),
          textField: true,
          child: TextField(
            controller: _text,
            // Mở để tìm (ô tìm kiếm trang chủ, AI; chưa có bộ lọc) → bật bàn phím ngay.
            autofocus: !widget.browse && widget.initial == const ProductQuery(),
            textInputAction: TextInputAction.search,
            onChanged: _onTyping,
            onSubmitted: _submit,
            decoration: InputDecoration(
              // Chữ phóng to: gọn lại để ô (kể cả viền focus) nằm trọn thanh 56 px; chữ 100% giữ cao 52.
              isDense: MediaQuery.textScalerOf(context).scale(16) > 16,
              hintText: CatalogStrings.searchHint.of(context),
              prefixIcon: const Icon(Icons.search),
              suffixIcon: _text.text.isEmpty
                  ? null
                  : IconButton(
                      onPressed: _clear,
                      tooltip: CatalogStrings.clearSearch.of(context),
                      icon: const Icon(Icons.close),
                    ),
            ),
          ),
        ),
        actions: const [SizedBox(width: AppSpacing.screen)],
      ),
      body: Column(
        children: [
          _FilterChips(
            query: _query,
            onChanged: _apply,
            onPickCategory: _pickCategory,
            onClearCategory: _clearCategory,
          ),
          Expanded(
            child: AsyncValueView(
              value: list,
              onRetry: () => ref.invalidate(provider),
              data: (s) => NotificationListener<ScrollNotification>(
                onNotification: (n) {
                  if (n.metrics.extentAfter < _loadMoreThreshold &&
                      s.loadMoreError == null) {
                    ref.read(provider.notifier).loadMore();
                  }
                  return false;
                },
                child: RefreshIndicator(
                  onRefresh: () => ref.refresh(provider.future),
                  child: CustomScrollView(
                    slivers: [
                      if (history != null)
                        SliverToBoxAdapter(
                          child: SearchHistorySection(
                            items: history,
                            onSelect: (t) => _selectHistory(t, historyOrigin),
                            onRemove: (t) => _removeHistory(t, historyOrigin),
                            onClearAll: () => _clearHistory(historyOrigin),
                          ),
                        ),
                      SliverToBoxAdapter(
                        child: Padding(
                          padding: const EdgeInsets.fromLTRB(
                            AppSpacing.screen,
                            0,
                            AppSpacing.sm,
                            0,
                          ),
                          // Wrap: màn hẹp + chữ lớn thì nút sắp xếp xuống dòng thay vì tràn.
                          child: Wrap(
                            alignment: WrapAlignment.spaceBetween,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            children: [
                              Text(
                                CatalogStrings.resultCount(
                                  s.total,
                                  _query.q.trim(),
                                ).of(context),
                                style: Theme.of(context).textTheme.bodySmall,
                              ),
                              TextButton.icon(
                                onPressed: _pickSort,
                                icon: const Icon(Icons.sort),
                                label: Text(
                                  CatalogStrings.sortNames[_query
                                      .effectiveSort]!.of(context),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                      if (s.items.isEmpty)
                        SliverFillRemaining(
                          hasScrollBody: false,
                          child: EmptyView(
                            title: CatalogStrings.searchEmpty.of(context),
                            message: CatalogStrings.searchEmptyHint.of(context),
                            icon: Icons.search_off,
                            // EmptyView chỉ có một nút: xóa chip lọc trước, còn rỗng thì mới gợi ý mọi danh mục.
                            actionLabel: _narrowed
                                ? CatalogStrings.clearFilters.of(context)
                                : _suggestAll(s.total)
                                ? CatalogStrings.searchAllCategories.of(context)
                                : null,
                            onAction: _narrowed
                                ? _clearFilters
                                : _suggestAll(s.total)
                                ? _clearCategory
                                : null,
                          ),
                        )
                      else ...[
                        SliverPadding(
                          padding: const EdgeInsets.symmetric(
                            horizontal: AppSpacing.screen,
                          ),
                          sliver: ProductSliverGrid(
                            products: s.items,
                            onOpenProduct: () => _openedFromResults(shown),
                          ),
                        ),
                        SliverToBoxAdapter(
                          child: ProductListFooter(
                            state: s,
                            onRetry: () =>
                                ref.read(provider.notifier).loadMore(),
                          ),
                        ),
                        if (_suggestAll(s.total))
                          SliverToBoxAdapter(
                            child: Padding(
                              padding: const EdgeInsets.all(AppSpacing.screen),
                              child: Center(
                                child: OutlinedButton.icon(
                                  onPressed: _clearCategory,
                                  icon: const Icon(Icons.search),
                                  label: Text(
                                    CatalogStrings.searchAllCategories.of(context),
                                  ),
                                ),
                              ),
                            ),
                          ),
                      ],
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _FilterChips extends ConsumerWidget {
  const _FilterChips({
    required this.query,
    required this.onChanged,
    required this.onPickCategory,
    required this.onClearCategory,
  });

  final ProductQuery query;
  final ValueChanged<ProductQuery> onChanged;
  final VoidCallback onPickCategory;
  final VoidCallback onClearCategory;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final categoryName =
        ref
            .watch(categoriesProvider)
            .value
            ?.where((c) => c.id == query.categoryId)
            .firstOrNull
            ?.name ??
        CatalogStrings.chipCategory.of(context);
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.screen,
        vertical: AppSpacing.sm,
      ),
      child: Row(
        spacing: AppSpacing.sm,
        children: [
          // Đang lọc danh mục → đứng đầu, luôn thấy, ✕ để bỏ.
          if (query.categoryId != null)
            InputChip(
              label: Text(categoryName),
              selected: true,
              showCheckmark: false,
              onPressed: onPickCategory,
              deleteIcon: const Icon(Icons.close, size: 18),
              // Vùng bấm ✕ = hộp icon + padding phải; hộp 18 chỉ cho ≈ 34dp → nới hộp để ≥ 48dp.
              deleteIconBoxConstraints: const BoxConstraints(minWidth: 32),
              deleteButtonTooltipMessage: CatalogStrings.removeCategory(
                categoryName,
              ).of(context),
              onDeleted: onClearCategory,
            ),
          FilterChip(
            label: Text(CatalogStrings.chipInStock.of(context)),
            selected: query.inStock,
            onSelected: (v) => onChanged(query.copyWith(inStock: v)),
          ),
          FilterChip(
            label: Text(CatalogStrings.chipOnSale.of(context)),
            selected: query.onSale,
            onSelected: (v) => onChanged(query.copyWith(onSale: v)),
          ),
          FilterChip(
            label: Text(CatalogStrings.chipUnder50k.of(context)),
            selected: query.under50k,
            onSelected: (v) => onChanged(query.copyWith(under50k: v)),
          ),
          if (query.categoryId == null)
            FilterChip(
              label: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(CatalogStrings.chipCategory.of(context)),
                  Icon(Icons.arrow_drop_down, size: 18),
                ],
              ),
              selected: false,
              showCheckmark: false,
              onSelected: (_) => onPickCategory(),
            ),
        ],
      ),
    );
  }
}

class _CategorySheet extends ConsumerWidget {
  const _CategorySheet({required this.selected});

  final int? selected;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final categories = ref.watch(categoriesProvider);
    Widget tile(String name, int? id) => ListTile(
      title: Text(name),
      selected: id == selected,
      trailing: id == selected ? const Icon(Icons.check) : null,
      onTap: () => Navigator.pop(context, (id,)),
    );
    return AsyncValueView(
      value: categories,
      onRetry: () => ref.invalidate(categoriesProvider),
      data: (list) => ListView(
        shrinkWrap: true,
        children: [
          tile(CatalogStrings.allCategories.of(context), null),
          for (final c in list) tile(c.name, c.id),
        ],
      ),
    );
  }
}

class _SortSheet extends StatelessWidget {
  const _SortSheet({required this.selected, required this.hasKeyword});

  final ProductSort selected;

  /// "Liên quan" chỉ có nghĩa khi có từ khóa.
  final bool hasKeyword;

  @override
  Widget build(BuildContext context) => ListView(
    shrinkWrap: true,
    children: [
      for (final e in CatalogStrings.sortNames.entries)
        if (hasKeyword || e.key != ProductSort.relevance)
          ListTile(
            title: Text(e.value.of(context)),
            selected: e.key == selected,
            trailing: e.key == selected ? const Icon(Icons.check) : null,
            onTap: () => Navigator.pop(context, e.key),
          ),
    ],
  );
}
