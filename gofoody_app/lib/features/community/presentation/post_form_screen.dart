import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../core/widgets/state_views.dart';
import '../../catalog/data/catalog_repository.dart';
import '../../catalog/data/product.dart';
import '../../catalog/data/product_query.dart';
import '../../catalog/presentation/widgets/product_image.dart';
import '../community_strings.dart';
import '../data/community_repository.dart';
import '../data/post_models.dart';

// Giới hạn khớp StorePostRequest / UpdatePostRequest (backend vẫn kiểm lại).
const _maxImages = 5;
const _maxImageBytes = 5 * 1024 * 1024;
const _maxSteps = 20;
const _maxIngredients = 20;
const _imageExt = {'jpg', 'jpeg', 'png', 'webp'};

/// Chọn nhiều ảnh (thay được trong test, như `chatImagePickerProvider`). [limit] = số ảnh còn được thêm.
final postImagePickerProvider = Provider<Future<List<XFile>> Function(int limit)>(
  (ref) => (limit) => limit <= 1
      ? ImagePicker()
          .pickImage(source: ImageSource.gallery, maxWidth: 1600, maxHeight: 1600, imageQuality: 85)
          .then((f) => [?f])
      : ImagePicker().pickMultiImage(limit: limit, maxWidth: 1600, maxHeight: 1600, imageQuality: 85),
);

/// Tạo (`id == null`) hoặc sửa bài của tôi. Sửa: nạp `GET /posts/mine/{id}` rồi điền sẵn form.
class PostFormScreen extends ConsumerWidget {
  const PostFormScreen({super.key, this.id});

  final int? id;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final id = this.id;
    if (id == null) {
      return Scaffold(appBar: AppBar(title: Text(CommunityStrings.create.of(context))), body: const _PostForm());
    }
    final detail = ref.watch(myPostDetailProvider(id));
    return Scaffold(
      appBar: AppBar(title: Text(CommunityStrings.edit.of(context))),
      body: AsyncValueView(
        value: detail,
        onRetry: () => ref.invalidate(myPostDetailProvider(id)),
        data: (d) => d.card.isHidden
            ? EmptyView(icon: Icons.visibility_off_outlined, title: CommunityStrings.hiddenNote.of(context))
            : _PostForm(initial: d),
      ),
    );
  }
}

class _NewImage {
  _NewImage(this.file, this.bytes);

  final XFile file;
  final Uint8List bytes;
}

class _StepField {
  _StepField([String text = '']) : text = TextEditingController(text: text);

  final TextEditingController text;
  final key = UniqueKey();
}

class _IngredientField {
  _IngredientField({String name = '', String amount = '', this.product})
      : name = TextEditingController(text: name),
        amount = TextEditingController(text: amount);

  final TextEditingController name;
  final TextEditingController amount;
  Product? product;
  final key = UniqueKey();
}

class _PostForm extends ConsumerStatefulWidget {
  const _PostForm({this.initial});

  final PostDetail? initial;

  @override
  ConsumerState<_PostForm> createState() => _PostFormState();
}

class _PostFormState extends ConsumerState<_PostForm> {
  final _form = GlobalKey<FormState>();
  late final _title = TextEditingController(text: widget.initial?.card.title);
  late final _description = TextEditingController(text: widget.initial?.card.description);
  late final _servings = TextEditingController(text: widget.initial?.card.servings.toString());
  late final _minutes = TextEditingController(text: widget.initial?.card.cookMinutes.toString());
  late final List<PostImageRef> _kept = [...?widget.initial?.images];
  final _added = <_NewImage>[];
  late final List<_StepField> _steps = widget.initial == null
      ? [_StepField()]
      : [for (final s in widget.initial!.steps) _StepField(s)];
  late final List<_IngredientField> _ingredients = widget.initial == null
      ? [_IngredientField()]
      : [
          for (final i in widget.initial!.ingredients)
            _IngredientField(name: i.name, amount: i.amount, product: i.product),
        ];
  String? _imageError;
  ApiException? _server; // lỗi 422 của lần gửi gần nhất, hiện dưới từng ô
  bool _saving = false;

  bool get _isEdit => widget.initial != null;
  int get _imageCount => _kept.length + _added.length;

  /// Nháp và ảnh đã chọn thuộc phiên mở màn; đăng/sửa gửi bằng vé này (phiên đổi → chặn trước khi gửi).
  late final Future<SessionTicket> _origin;

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
  }

  @override
  void dispose() {
    for (final c in [_title, _description, _servings, _minutes]) {
      c.dispose();
    }
    for (final s in _steps) {
      s.text.dispose();
    }
    for (final i in _ingredients) {
      i.name.dispose();
      i.amount.dispose();
    }
    super.dispose();
  }

  // ---------- kiểm tra ----------

  String? _text(String? v, {int min = 1, required int max}) {
    final n = (v ?? '').trim().runes.length; // Laravel đếm ký tự, không đếm byte
    if (n == 0) return CommunityStrings.required.of(context);
    if (n < min) return CommunityStrings.minChars(min).of(context);
    if (n > max) return CommunityStrings.maxChars(max).of(context);
    return null;
  }

  String? _int(String? v, int min, int max) {
    final n = int.tryParse((v ?? '').trim());
    if ((v ?? '').trim().isEmpty) return CommunityStrings.required.of(context);
    if (n == null || n < min || n > max) return CommunityStrings.between(min, max).of(context);
    return null;
  }

  String? _err(String field) => _server?.fieldError(field);

  // ---------- ảnh ----------

  Future<void> _pickImages() async {
    final lang = AppLanguage.of(context); // lấy trước await
    final room = _maxImages - _imageCount;
    if (room <= 0) return setState(() => _imageError = CommunityStrings.tooManyImages.of(context));
    final List<XFile> files;
    try {
      files = await ref.read(postImagePickerProvider)(room);
    } catch (_) {
      if (mounted) setState(() => _imageError = AppStrings.unknownError.of(context));
      return;
    }
    if (!mounted || files.isEmpty) return;
    final problems = <String>[];
    final ok = <_NewImage>[];
    for (final f in files.take(room)) {
      final ext = f.name.split('.').last.toLowerCase();
      if (!_imageExt.contains(ext)) {
        problems.add(CommunityStrings.imageFormat.ofLanguage(lang));
        continue;
      }
      final bytes = await f.readAsBytes();
      if (bytes.length > _maxImageBytes) {
        problems.add(CommunityStrings.imageTooBig(f.name).ofLanguage(lang));
        continue;
      }
      ok.add(_NewImage(f, bytes));
    }
    if (files.length > room) problems.add(CommunityStrings.tooManyImages.ofLanguage(lang));
    if (!mounted) return;
    setState(() {
      _added.addAll(ok);
      _imageError = problems.isEmpty ? null : problems.toSet().join('\n');
    });
  }

  // ---------- gửi ----------

  Future<void> _submit() async {
    final lang = AppLanguage.of(context); // lấy trước await
    if (_saving) return;
    setState(() {
      _server = null;
      _imageError = _imageCount == 0 ? CommunityStrings.needImage.of(context) : (_imageCount > _maxImages ? CommunityStrings.tooManyImages.of(context) : null);
    });
    final valid = _form.currentState!.validate();
    if (!valid || _imageError != null || _steps.isEmpty || _ingredients.isEmpty) {
      ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(CommunityStrings.fixErrors.of(context))));
      return;
    }
    final draft = PostDraft(
      title: _title.text.trim(),
      description: _description.text.trim(),
      cookMinutes: int.parse(_minutes.text.trim()),
      servings: int.parse(_servings.text.trim()),
      steps: [for (final s in _steps) s.text.text.trim()],
      ingredients: [
        for (final i in _ingredients)
          IngredientDraft(name: i.name.text.trim(), amount: i.amount.text.trim(), productId: i.product?.id),
      ],
      keepImageIds: [for (final k in _kept) k.id],
      newImages: [for (final a in _added) a.file],
    );
    setState(() => _saving = true);
    final messenger = ScaffoldMessenger.of(context);
    final router = GoRouter.of(context);
    final repo = ref.read(communityRepositoryProvider);
    final session = ref.read(sessionCoordinatorProvider);
    final origin = await _origin;
    void unlock() {
      if (mounted) setState(() => _saving = false);
    }

    try {
      if (_isEdit) {
        await repo.update(widget.initial!.card.id, draft, ticket: origin);
      } else {
        await repo.create(draft, ticket: origin);
      }
      if (!session.isCurrent(origin)) return unlock(); // kết quả của phiên mở màn, không báo/điều hướng ở phiên mới
      messenger.showAppSnackBar(SnackBar(content: Text(_isEdit ? CommunityStrings.updated.ofLanguage(lang) : CommunityStrings.created.ofLanguage(lang))));
      if (_isEdit) {
        router.pop();
      } else {
        router.pushReplacement(CommunityRoutes.mine);
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == ApiException.sessionChanged || !session.isCurrent(origin)) return unlock(); // không báo lỗi chung
      setState(() {
        _saving = false;
        if (e.statusCode == 422) _server = e;
      });
      if (e.code == 'UNAUTHENTICATED') return;
      final unknown = e.code == ApiException.timeout || e.code == ApiException.networkError || (e.statusCode ?? 0) >= 500;
      messenger.showAppSnackBar(SnackBar(
        content: Text(unknown ? CommunityStrings.uploadUnknown.of(context) : (e.statusCode == 422 ? CommunityStrings.fixErrors.of(context) : e.messageOf(context))),
      ));
      if (e.statusCode == 422) _form.currentState!.validate();
    } catch (_) {
      if (!mounted) return;
      setState(() => _saving = false);
      messenger.showAppSnackBar(SnackBar(content: Text(AppStrings.unknownError.of(context))));
    }
  }

  // ---------- giao diện ----------

  void _move<T>(List<T> list, int i, int to) => setState(() => list.insert(to, list.removeAt(i)));

  Widget _rowActions<T>(List<T> list, int i, String keyPrefix, VoidCallback onRemove) => Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          IconButton(
            key: Key('$keyPrefix-up-$i'),
            tooltip: CommunityStrings.moveUp.of(context),
            icon: const Icon(Icons.arrow_upward),
            onPressed: i == 0 || _saving ? null : () => _move(list, i, i - 1),
          ),
          IconButton(
            key: Key('$keyPrefix-down-$i'),
            tooltip: CommunityStrings.moveDown.of(context),
            icon: const Icon(Icons.arrow_downward),
            onPressed: i == list.length - 1 || _saving ? null : () => _move(list, i, i + 1),
          ),
          IconButton(
            key: Key('$keyPrefix-remove-$i'),
            tooltip: CommunityStrings.remove.of(context),
            icon: const Icon(Icons.delete_outline),
            onPressed: list.length == 1 || _saving ? null : onRemove, // tối thiểu 1 dòng
          ),
        ],
      );

  Future<void> _linkProduct(_IngredientField f) async {
    final p = await showModalBottomSheet<Product>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true, // không lấn thanh trạng thái khi bàn phím đẩy sheet lên
      builder: (_) => const _ProductPicker(),
    );
    if (p != null && mounted) setState(() => f.product = p);
  }

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Form(
      key: _form,
      child: ListView(
        padding: const EdgeInsets.all(AppSpacing.screen),
        children: [
          if (_isEdit)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.md),
              child: Text(CommunityStrings.editNote.of(context), style: text.bodyMedium),
            ),
          TextFormField(
            key: const Key('post-title'),
            controller: _title,
            decoration: InputDecoration(labelText: CommunityStrings.fieldTitle.of(context), errorText: _err('title')),
            textCapitalization: TextCapitalization.sentences,
            validator: (v) => _text(v, min: 3, max: 150),
          ),
          const SizedBox(height: AppSpacing.md),
          TextFormField(
            key: const Key('post-description'),
            controller: _description,
            minLines: 2,
            maxLines: 6,
            decoration: InputDecoration(labelText: CommunityStrings.fieldDescription.of(context), errorText: _err('description')),
            textCapitalization: TextCapitalization.sentences,
            validator: (v) => _text(v, max: 2000),
          ),
          const SizedBox(height: AppSpacing.md),
          // Mỗi ô một dòng: nhãn nghỉ (chưa nổi) vẽ cỡ 16sp, một dòng – hai ô nửa bề rộng cắt "Khẩu phần (người) *".
          TextFormField(
            key: const Key('post-servings'),
            controller: _servings,
            keyboardType: TextInputType.number,
            decoration: InputDecoration(labelText: CommunityStrings.fieldServings.of(context), errorText: _err('servings')),
            validator: (v) => _int(v, 1, 50),
          ),
          const SizedBox(height: AppSpacing.md),
          TextFormField(
            key: const Key('post-minutes'),
            controller: _minutes,
            keyboardType: TextInputType.number,
            decoration: InputDecoration(labelText: CommunityStrings.fieldMinutes.of(context), errorText: _err('cook_minutes')),
            validator: (v) => _int(v, 1, 1440),
          ),
          const SizedBox(height: AppSpacing.lg),
          Text(CommunityStrings.images.of(context), style: text.titleMedium),
          const SizedBox(height: AppSpacing.sm),
          Wrap(
            spacing: AppSpacing.sm,
            runSpacing: AppSpacing.sm,
            children: [
              for (final k in _kept)
                _Thumb(
                  key: Key('post-kept-${k.id}'),
                  image: ProductImage(url: k.url),
                  onRemove: _saving ? null : () => setState(() => _kept.remove(k)),
                ),
              for (final a in _added)
                _Thumb(
                  image: Image.memory(a.bytes, fit: BoxFit.cover, errorBuilder: (_, _, _) => const Icon(Icons.broken_image_outlined)),
                  onRemove: _saving ? null : () => setState(() => _added.remove(a)),
                ),
              if (_imageCount < _maxImages)
                SizedBox.square(
                  dimension: 88,
                  child: OutlinedButton(
                    key: const Key('post-add-image'),
                    // Padding mặc định làm tràn ô 88px.
                    style: OutlinedButton.styleFrom(padding: const EdgeInsets.all(AppSpacing.xs)),
                    onPressed: _saving ? null : _pickImages,
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [Icon(Icons.add_photo_alternate_outlined), Text(CommunityStrings.addImage.of(context), textAlign: TextAlign.center)],
                    ),
                  ),
                ),
            ],
          ),
          if ((_imageError ?? _err('images') ?? _err('keep_image_ids')) case final e?)
            Padding(
              padding: const EdgeInsets.only(top: AppSpacing.xs),
              child: Text(e, key: const Key('post-image-error'), style: TextStyle(color: Theme.of(context).colorScheme.error)),
            ),
          const SizedBox(height: AppSpacing.lg),
          Text(CommunityStrings.ingredients.of(context), style: text.titleMedium),
          if (_err('ingredients') case final e?) Text(e, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          // Dòng nguyên liệu phẳng, ngăn bằng Divider mảnh thay vì mỗi dòng một thẻ.
          for (var i = 0; i < _ingredients.length; i++)
            DecoratedBox(
              key: _ingredients[i].key,
              decoration: BoxDecoration(
                border: i == 0 ? null : Border(top: BorderSide(color: Theme.of(context).colorScheme.outlineVariant)),
              ),
              child: Padding(
                padding: const EdgeInsets.only(top: AppSpacing.md),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          flex: 3,
                          child: TextFormField(
                            key: Key('ingredient-name-$i'),
                            controller: _ingredients[i].name,
                            decoration: InputDecoration(
                              labelText: CommunityStrings.ingredientName.of(context),
                              errorText: _err('ingredients.$i.name'),
                            ),
                            validator: (v) => _text(v, max: 100),
                          ),
                        ),
                        const SizedBox(width: AppSpacing.sm),
                        Expanded(
                          flex: 2,
                          child: TextFormField(
                            key: Key('ingredient-amount-$i'),
                            controller: _ingredients[i].amount,
                            decoration: InputDecoration(
                              labelText: CommunityStrings.ingredientAmount.of(context),
                              errorText: _err('ingredients.$i.amount'),
                            ),
                            validator: (v) => _text(v, max: 50),
                          ),
                        ),
                      ],
                    ),
                    Row(
                      children: [
                        Expanded(
                          child: _ingredients[i].product == null
                              ? TextButton.icon(
                                  key: Key('ingredient-link-$i'),
                                  style: TextButton.styleFrom(alignment: Alignment.centerLeft),
                                  onPressed: _saving ? null : () => _linkProduct(_ingredients[i]),
                                  icon: const Icon(Icons.link),
                                  label: Text(CommunityStrings.linkProduct.of(context)),
                                )
                              : InputChip(
                                  key: Key('ingredient-product-$i'),
                                  label: Text(_ingredients[i].product!.name, overflow: TextOverflow.ellipsis),
                                  deleteButtonTooltipMessage: CommunityStrings.unlinkProduct.of(context),
                                  onDeleted: _saving ? null : () => setState(() => _ingredients[i].product = null),
                                ),
                        ),
                        _rowActions(_ingredients, i, 'ingredient', () {
                          final f = _ingredients.removeAt(i);
                          setState(() {});
                          WidgetsBinding.instance.addPostFrameCallback((_) {
                            f.name.dispose();
                            f.amount.dispose();
                          });
                        }),
                      ],
                    ),
                    if (_err('ingredients.$i.product_id') case final e?)
                      Text(e, style: TextStyle(color: Theme.of(context).colorScheme.error)),
                  ],
                ),
              ),
            ),
          if (_ingredients.length < _maxIngredients)
            TextButton.icon(
              key: const Key('ingredient-add'),
              onPressed: _saving ? null : () => setState(() => _ingredients.add(_IngredientField())),
              icon: const Icon(Icons.add),
              label: Text(CommunityStrings.addIngredient.of(context)),
            ),
          const SizedBox(height: AppSpacing.lg),
          Text(CommunityStrings.steps.of(context), style: text.titleMedium),
          if (_err('steps') case final e?) Text(e, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          for (var i = 0; i < _steps.length; i++)
            Padding(
              key: _steps[i].key,
              padding: const EdgeInsets.only(top: AppSpacing.sm),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  TextFormField(
                    key: Key('step-$i'),
                    controller: _steps[i].text,
                    minLines: 1,
                    maxLines: 5,
                    textCapitalization: TextCapitalization.sentences,
                    decoration: InputDecoration(labelText: '${CommunityStrings.step(i + 1).of(context)} *', errorText: _err('steps.$i')),
                    validator: (v) => _text(v, max: 1000),
                  ),
                  Align(
                    alignment: Alignment.centerRight,
                    child: _rowActions(_steps, i, 'step', () {
                      final f = _steps.removeAt(i);
                      setState(() {});
                      WidgetsBinding.instance.addPostFrameCallback((_) => f.text.dispose());
                    }),
                  ),
                ],
              ),
            ),
          if (_steps.length < _maxSteps)
            TextButton.icon(
              key: const Key('step-add'),
              onPressed: _saving ? null : () => setState(() => _steps.add(_StepField())),
              icon: const Icon(Icons.add),
              label: Text(CommunityStrings.addStep.of(context)),
            ),
          const SizedBox(height: AppSpacing.lg),
          FilledButton(
            key: const Key('post-submit'),
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
            onPressed: _saving ? null : _submit,
            child: _saving
                ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2))
                : Text(_isEdit ? CommunityStrings.submitEdit.of(context) : CommunityStrings.submitCreate.of(context)),
          ),
          const SizedBox(height: AppSpacing.lg),
        ],
      ),
    );
  }
}

class _Thumb extends StatelessWidget {
  const _Thumb({super.key, required this.image, required this.onRemove});

  final Widget image;
  final VoidCallback? onRemove;

  @override
  Widget build(BuildContext context) => SizedBox.square(
        dimension: 88,
        child: Stack(
          fit: StackFit.expand,
          children: [
            ClipRRect(borderRadius: BorderRadius.circular(AppRadius.field), child: image),
            Positioned(
              top: 0,
              right: 0,
              // Nút xóa nhìn nhỏ (28dp) nhưng vùng chạm `padded` 48×48.
              child: IconButton.filledTonal(
                key: const Key('post-thumb-remove'),
                tooltip: CommunityStrings.removeImage.of(context),
                style: IconButton.styleFrom(
                  fixedSize: const Size.square(28),
                  minimumSize: const Size.square(28),
                  padding: EdgeInsets.zero,
                  iconSize: 16,
                  tapTargetSize: MaterialTapTargetSize.padded,
                  visualDensity: VisualDensity.standard,
                ),
                onPressed: onRemove,
                icon: const Icon(Icons.close),
              ),
            ),
          ],
        ),
      );
}

/// Tìm sản phẩm đang bán để liên kết nguyên liệu (`GET /products?q=`).
class _ProductPicker extends ConsumerStatefulWidget {
  const _ProductPicker();

  @override
  ConsumerState<_ProductPicker> createState() => _ProductPickerState();
}

class _ProductPickerState extends ConsumerState<_ProductPicker> {
  final _q = TextEditingController();
  Future<List<Product>>? _results;

  @override
  void dispose() {
    _q.dispose();
    super.dispose();
  }

  void _search() {
    final q = _q.text.trim();
    if (q.isEmpty) return;
    final results = ref.read(catalogRepositoryProvider).products(ProductQuery(q: q)).then((p) => p.items);
    setState(() {
      _results = results;
    });
  }

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        // Tối đa 70% màn hình; co lại khi bàn phím chiếm chỗ (trước đây cao cứng → tràn lên trên).
        child: ConstrainedBox(
          constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.7),
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.all(AppSpacing.screen),
                child: TextField(
                  key: const Key('product-search'),
                  controller: _q,
                  autofocus: true,
                  textInputAction: TextInputAction.search,
                  onSubmitted: (_) => _search(),
                  decoration: InputDecoration(
                    labelText: CommunityStrings.searchProduct.of(context),
                    hintText: CommunityStrings.searchHint.of(context),
                    suffixIcon: IconButton(
                        icon: const Icon(Icons.search),
                        tooltip: CommunityStrings.searchProduct.of(context),
                        onPressed: _search),
                  ),
                ),
              ),
              Expanded(
                child: _results == null
                    ? const SizedBox.shrink()
                    : FutureBuilder<List<Product>>(
                        future: _results,
                        builder: (context, s) {
                          if (s.connectionState != ConnectionState.done) return const LoadingView();
                          if (s.hasError) return ErrorView(error: s.error!, onRetry: _search);
                          final items = s.data!;
                          if (items.isEmpty) {
                            return EmptyView(icon: Icons.search_off, title: CommunityStrings.noProduct.of(context));
                          }
                          return ListView(
                            children: [
                              for (final p in items)
                                ListTile(
                                  key: Key('product-pick-${p.id}'),
                                  leading: SizedBox.square(dimension: 48, child: ProductImage(url: p.imageUrl)),
                                  title: Text(p.name),
                                  subtitle: Text('${formatVnd(p.currentPrice)} / ${p.unit}'),
                                  onTap: () => Navigator.pop(context, p),
                                ),
                            ],
                          );
                        },
                      ),
              ),
            ],
          ),
        ),
      );
}
