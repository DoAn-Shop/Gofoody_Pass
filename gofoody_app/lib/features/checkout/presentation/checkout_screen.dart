import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../core/utils/uuid.dart';
import '../../../core/widgets/state_views.dart';
import '../../address/address_strings.dart';
import '../../address/application/address_controller.dart';
import '../../address/data/address.dart';
import '../../address/presentation/address_form_screen.dart';
import '../../cart/application/cart_controller.dart';
import '../checkout_strings.dart';
import '../data/checkout_repository.dart';
import '../data/order_models.dart';
import 'voucher_picker_sheet.dart';

const placeOrderOperation = 'checkout.place';

/// Chống đơn trùng: một lần bấm "Đặt hàng" = một [PlaceOrderRequest] (một key); kết quả chưa rõ thì
/// giữ nguyên request đó để gửi lại, chỉ bỏ khi backend trả lỗi nghiệp vụ rõ ràng (409/422).
class CheckoutScreen extends ConsumerStatefulWidget {
  const CheckoutScreen({super.key});

  @override
  ConsumerState<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends ConsumerState<CheckoutScreen> {
  static const _addNew = -1; // lựa chọn "Thêm địa chỉ mới" trong bottom sheet

  final _note = TextEditingController();
  // Hai ô voucher độc lập. Bỏ/đổi ô này không chạm ô kia.
  final _product = _VoucherSlot(shipping: false);
  final _shipping = _VoucherSlot(shipping: true);
  List<_VoucherSlot> get _slots => [_product, _shipping];

  int? _addressId;
  String _method = 'cod';

  OrderPreview? _preview;
  (int, String, String?, String?)? _previewFor; // (address_id, payment_method, coupon_code, shipping_coupon_code) của [_preview]
  Object? _previewError;
  bool _previewLoading = false;
  int _seq = 0; // bỏ phản hồi preview cũ khi khách đổi lựa chọn nhanh

  bool _placing = false;
  PlaceOrderRequest? _pending; // ý định đặt hàng chưa rõ kết quả → "Thử lại" gửi đúng request này

  bool get _locked => _placing || _pending != null;

  /// Preview đã xong, không lỗi và đúng lựa chọn hiện tại; ngược lại không được hiện tổng hay lý do của nó.
  OrderPreview? get _currentPreview => !_previewLoading &&
          _previewError == null &&
          _previewFor == (_addressId, _method, _product.applied, _shipping.applied)
      ? _preview
      : null;

  bool get _canPlace => !_locked && (_currentPreview?.canPlaceOrder ?? false);

  /// Màn đặt hàng (giỏ, địa chỉ, voucher) thuộc phiên mở màn; preview/đặt hàng/kho mã gửi bằng vé này.
  /// Phiên đổi → request bị chặn trước khi gửi; kết quả về muộn không ghi màn, không điều hướng, không báo lỗi chung.
  /// `_pending` (idempotency key) được giữ nguyên khi kết quả chưa rõ để đối soát.
  late final Future<SessionTicket> _origin;
  bool _live(SessionTicket t) => mounted && ref.read(sessionCoordinatorProvider).isCurrent(t);

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
    // Lần đặt hàng chưa rõ kết quả của CHÍNH phiên này (màn trước đã đóng) → khôi phục đúng request + key, màn
    // khóa ở "Thử lại". Phiên khác/đã kết thúc: registry không trả (context đã bỏ cùng phiên).
    _origin.then((t) {
      if (!mounted || _pending != null) return;
      final pending = ref.read(sessionCoordinatorProvider).operations.find(placeOrderOperation, t)?.context;
      if (pending is PlaceOrderRequest) setState(() => _pending = pending);
    });
    // Chọn sẵn địa chỉ mặc định; địa chỉ đang chọn bị xóa ở nơi khác → chọn lại.
    ref.listenManual(addressControllerProvider, (_, next) {
      final list = next.value;
      if (list == null || _locked || list.any((a) => a.id == _addressId)) return;
      _select((list.where((a) => a.isDefault).firstOrNull ?? list.firstOrNull)?.id);
    }, fireImmediately: true);
  }

  @override
  void dispose() {
    _note.dispose();
    for (final s in _slots) {
      s.ctrl.dispose();
    }
    super.dispose();
  }

  void _select(int? addressId) {
    setState(() => _addressId = addressId);
    _loadPreview();
  }

  /// [tryProduct]/[tryShipping]: mã khách vừa bấm Áp dụng ở ô tương ứng; chỉ thành `applied` khi backend trả valid=true.
  /// Mọi lần gọi tăng [_seq] nên phản hồi cũ (trước khi bỏ mã/đổi lựa chọn) bị bỏ qua.
  /// Luôn gửi cả hai key (null = ô trống) để backend xử lý theo hai slot.
  Future<OrderPreview?> _loadPreview({String? tryProduct, String? tryShipping}) async {
    final id = _addressId;
    if (id == null) return null;
    final method = _method;
    final productCode = tryProduct ?? _product.applied;
    final shippingCode = tryShipping ?? _shipping.applied;
    final seq = ++_seq;
    setState(() {
      _previewLoading = true;
      _previewError = null;
    });
    SessionTicket? t;
    try {
      t = await _origin;
      final p = await ref.read(checkoutRepositoryProvider).preview(
          addressId: id, paymentMethod: method, couponCode: productCode, shippingCouponCode: shippingCode, ticket: t);
      if (!mounted || seq != _seq || !_live(t)) return null;
      // Ô nào bị từ chối: bỏ mã ô đó, giữ chữ để khách sửa, ô kia giữ nguyên; xem lại tổng (không gửi lại mã sai).
      final rejected = [
        if (productCode != null && p.coupon?.valid != true) (_product, p.coupon),
        if (shippingCode != null && p.shippingCoupon?.valid != true) (_shipping, p.shippingCoupon),
      ];
      if (rejected.isNotEmpty) {
        setState(() {
          for (final (slot, c) in rejected) {
            slot.applied = null;
            slot.error = c?.message ??
                p.issues.where((i) => i.code == 'COUPON_INVALID').firstOrNull?.message ??
                CheckoutStrings.couponRemovedReview.of(context);
          }
          // Ô hợp lệ trong cùng lần preview này được giữ (đã được backend xác nhận).
          if (productCode != null && p.coupon?.valid == true) _product.applied = productCode;
          if (shippingCode != null && p.shippingCoupon?.valid == true) _shipping.applied = shippingCode;
        });
        return await _loadPreview();
      }
      setState(() {
        _preview = p;
        _previewFor = (id, method, productCode, shippingCode);
        _product.applied = productCode;
        _shipping.applied = shippingCode;
        _previewLoading = false;
      });
      return p;
    } catch (e) {
      if (!mounted || seq != _seq) return null;
      // Của phiên trước: không ghi lỗi/không bỏ mã/không tải lại sổ địa chỉ của phiên mới.
      if (t == null || !_live(t) || (e is ApiException && e.code == ApiException.sessionChanged)) return null;
      if ((productCode != null || shippingCode != null) && e is ApiException && e.statusCode == 429) {
        // Thử sai quá nhiều: bỏ mã đang thử (không có thì bỏ cả hai), không tự thử lại, quay về preview còn lại.
        final tried = [if (tryProduct != null) _product, if (tryShipping != null) _shipping];
        setState(() {
          for (final slot in tried.isEmpty ? _slots : tried) {
            slot.applied = null;
            slot.error = CheckoutStrings.couponTooMany.of(context);
          }
        });
        return _loadPreview();
      }
      setState(() {
        _previewError = e;
        _previewLoading = false;
        _product.trying = tryProduct;
        _shipping.trying = tryShipping;
      });
      // 422 address_id: địa chỉ đã bị xóa ở nơi khác → tải lại sổ, listener chọn địa chỉ khác.
      if (e is ApiException && e.fieldError('address_id') != null) ref.invalidate(addressControllerProvider);
      return null;
    }
  }

  void _applyCoupon(_VoucherSlot slot) {
    final code = slot.ctrl.text.trim().toUpperCase();
    if (code.isEmpty || _locked || _previewLoading || slot.applied != null) return;
    FocusScope.of(context).unfocus();
    setState(() => slot.error = null);
    slot.shipping ? _loadPreview(tryShipping: code) : _loadPreview(tryProduct: code);
  }

  /// Chọn mã công khai đúng loại của ô → điền ô nhập → đi đúng luồng Áp dụng (backend kiểm và tính lại).
  /// Chỉ truyền tạm tính khi preview hiện tại hợp lệ; app không tự tính.
  Future<void> _pickVoucher(_VoucherSlot slot) async {
    if (_locked || _previewLoading || slot.applied != null) return;
    final p = _previewError == null ? _preview : null;
    final t = await _origin;
    if (!mounted || !_live(t)) return;
    final code = await showVoucherPicker(
      context,
      ticket: t,
      shipping: slot.shipping,
      subtotal: p?.subtotal,
      shippingFee: p?.shippingFee,
      outOfRange: p?.inRange == false,
    );
    if (code == null || !mounted) return;
    slot.ctrl.text = code;
    _applyCoupon(slot);
  }

  /// "Thử lại" của ErrorView: gửi lại mã khách đã bấm Áp dụng chỉ khi ô vẫn đúng mã đó (chưa sửa/xóa).
  void _retryPreview() {
    String? again(_VoucherSlot s) => s.trying != null && s.ctrl.text.trim().toUpperCase() == s.trying ? s.trying : null;
    _loadPreview(tryProduct: again(_product), tryShipping: again(_shipping));
  }

  void _removeCoupon(_VoucherSlot slot) {
    if (_locked) return;
    slot.ctrl.clear();
    setState(() {
      slot.applied = null;
      slot.error = null;
    });
    _loadPreview();
  }

  Future<void> _place() async {
    if (_placing) return;
    final req =
        _pending ??
        PlaceOrderRequest(
          addressId: _addressId!,
          paymentMethod: _method,
          note: _note.text.trim().isEmpty ? null : _note.text.trim(),
          expectedTotal: _currentPreview!.total,
          idempotencyKey: uuidV4(),
          couponCode: _product.applied,
          shippingCouponCode: _shipping.applied,
        );
    setState(() {
      _placing = true;
      _pending = req;
    });
    final t = await _origin;
    // Phiên đổi: giữ _pending (khóa màn, giữ key cho đối soát); không làm mới giỏ/điều hướng/báo ở phiên mới.
    void stale() {
      if (mounted) setState(() => _placing = false);
    }

    // Đăng ký TRƯỚC khi gửi. Cùng key còn chưa rõ → dùng lại thao tác cũ (không key mới). Context (request) nằm
    // trong registry theo phiên → đóng/mở lại màn trong cùng phiên vẫn gửi lại đúng key; phiên kết thúc → bị bỏ.
    final CriticalOperation op;
    try {
      op = ref.read(sessionCoordinatorProvider).operations.begin(placeOrderOperation, t, key: req.idempotencyKey, context: req);
    } on OperationRefusedException {
      return stale(); // đang đổi phiên / vé cũ / đang gửi: chưa gửi gì
    }
    try {
      final order = await ref.read(checkoutRepositoryProvider).place(req, ticket: op.ticket);
      op.succeeded();
      if (!mounted) return;
      if (!_live(t)) return stale();
      ref.invalidate(cartControllerProvider); // backend đã xóa giỏ
      // Đơn đã có (kể cả 200 khi gửi lại cùng key): VNPay sang thanh toán theo order_id, không tạo đơn lại.
      context.pushReplacement(
        switch (order.nextAction) {
          'pay_vnpay' => CheckoutRoutes.vnpay,
          'pay_sepay' => CheckoutRoutes.sepay,
          _ => CheckoutRoutes.result,
        },
        extra: order,
      );
    } catch (err) {
      // Lỗi ngoài ApiException (body sai kiểu…) cũng là "chưa rõ kết quả", không để nút kẹt.
      final e = err is ApiException ? err : ApiException.parse();
      // 409/422: backend đã tra key và từ chối → chắc chắn chưa có đơn với key này (OrderService::place: tra key
      // trước, lỗi nghiệp vụ nằm trong transaction → rollback). Còn lại (mất mạng, hết giờ, 5xx, 429, body hỏng…) chưa
      // biết đơn đã tạo chưa → giữ request để gửi lại. Bị chặn trước khi gửi → registry tự phân biệt (chưa gửi).
      final settled = e.statusCode == 409 || e.statusCode == 422;
      // Cùng key → lời từ chối phủ cả lượt trước mất phản hồi (tra key dưới khóa giỏ + UNIQUE(user_id, key)).
      op.failed(confirmedRejection: settled, coversEarlier: true);
      if (!mounted) return;
      if (e.code == ApiException.sessionChanged || !_live(t)) return stale();
      setState(() {
        _placing = false;
        if (settled) _pending = null;
      });
      if (settled) {
        await _onRejected(e, req);
      } else {
        _snack(e.messageOf(context));
      }
    }
  }

  Future<void> _onRejected(ApiException e, PlaceOrderRequest req) async {
    switch (e.code) {
      case 'PRICE_CHANGED':
        // Khách phải bấm đặt lại (key mới) sau khi thấy tổng mới.
        final fresh = await _loadPreview();
        if (!mounted) return;
        final total = e.errors?['total'];
        final newTotal = fresh?.total ?? (total is int ? total : null); // sai kiểu thì dialog dùng message
        await showDialog<void>(
          context: context,
          builder: (ctx) => AlertDialog(
            title: Text(CheckoutStrings.priceChangedTitle.of(ctx)),
            content: Text(
              newTotal == null ? e.messageOf(context) : CheckoutStrings.priceChangedBody(req.expectedTotal, newTotal).of(ctx),
            ),
            actions: [
              FilledButton(onPressed: () => Navigator.pop(ctx), child: Text(CheckoutStrings.review.of(ctx))),
            ],
          ),
        );
      case 'COUPON_INVALID':
        // Mã hết hiệu lực giữa chừng: bỏ đúng ô bị từ chối (errors.field), ô kia giữ; xem lại tổng.
        // Không tự đặt lại và không tự đổi expected_total: khách tự bấm đặt lại (key mới).
        final slot = e.errors?['field'] == 'shipping_coupon_code' ? _shipping : _product;
        setState(() {
          slot.applied = null;
          slot.error = e.messageOf(context);
        });
        _snack(CheckoutStrings.couponRemovedReview.of(context));
        _loadPreview();
      case 'PAYMENT_NOT_ALLOWED':
        // VNPay cho đơn 0đ bị chặn → preview lại để hiện lý do và gợi ý COD, không tự đổi phương thức.
        _snack(e.messageOf(context));
        _loadPreview();
      case 'OUT_OF_STOCK' || 'PRODUCT_UNAVAILABLE' || 'OUT_OF_DELIVERY_RANGE':
        _snack(e.messageOf(context));
        ref.invalidate(cartControllerProvider);
        _loadPreview(); // preview mới hiện cảnh báo từng dòng
      default:
        if (e.fieldError('cart') != null) {
          // Không suy ra "đơn trước đã thành công": chỉ báo trung tính, để khách tự kiểm tra.
          ref.invalidate(cartControllerProvider);
          await showDialog<void>(
            context: context,
            builder: (ctx) => AlertDialog(
              content: Text(CheckoutStrings.cartEmptyMaybePlaced.of(ctx)),
              actions: [
                FilledButton(onPressed: () => Navigator.pop(ctx), child: Text(CheckoutStrings.backToCart.of(ctx))),
              ],
            ),
          );
          if (mounted) context.pop();
          return;
        }
        if (e.fieldError('address_id') != null) ref.invalidate(addressControllerProvider);
        _snack(e.fieldError('address_id') ?? e.fieldError('note') ?? e.messageOf(context));
    }
  }

  void _snack(String message) => ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(message)));

  Future<void> _chooseAddress(List<Address> list) async {
    final choice = await showModalBottomSheet<int>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (ctx) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(AppSpacing.screen, 0, AppSpacing.screen, AppSpacing.sm),
              child: Text(CheckoutStrings.chooseAddress.of(ctx), style: Theme.of(ctx).textTheme.titleMedium),
            ),
            for (final a in list)
              ListTile(
                selected: a.id == _addressId,
                leading: Icon(a.id == _addressId ? Icons.radio_button_checked : Icons.radio_button_unchecked),
                title: Text('${a.receiverName} · ${a.receiverPhone}'),
                subtitle: Text(a.inRange ? a.formattedAddress : '${a.formattedAddress}\n${AddressStrings.outOfRange.of(ctx)}'),
                onTap: () => Navigator.pop(ctx, a.id),
              ),
            ListTile(
              leading: Icon(Icons.add_location_alt_outlined, color: Theme.of(ctx).colorScheme.primary),
              title: Text(CheckoutStrings.addAddress.of(ctx)),
              onTap: () => Navigator.pop(ctx, _addNew),
            ),
          ],
        ),
      ),
    );
    if (choice == null || !mounted) return;
    if (choice == _addNew) return _addAddress();
    if (choice != _addressId) _select(choice);
  }

  /// Dùng lại luồng thêm địa chỉ: chọn vị trí → form. Form không trả địa chỉ → so danh sách trước/sau để chọn địa chỉ mới.
  Future<void> _addAddress() async {
    final before = {for (final a in ref.read(addressControllerProvider).value ?? const <Address>[]) a.id};
    final picked = await context.push<PickedPlace>(AddressRoutes.picker);
    if (picked == null || !mounted) return;
    await context.push(AddressRoutes.form, extra: AddressFormArgs(place: picked));
    if (!mounted) return;
    final List<Address> list;
    try {
      list = await ref.read(addressControllerProvider.future);
    } catch (_) {
      return; // lỗi tải sổ đã hiện ở ErrorView
    }
    final added = list.where((a) => !before.contains(a.id)).firstOrNull;
    if (added != null && mounted && !_locked) _select(added.id);
  }

  @override
  Widget build(BuildContext context) {
    final addresses = ref.watch(addressControllerProvider);
    final hasAddress = addresses.value?.isNotEmpty ?? false;
    return PopScope(
      canPop: !_placing, // đang gửi thì chờ kết quả, không rời màn giữa chừng
      child: Scaffold(
        appBar: AppBar(title: Text(CheckoutStrings.title.of(context))),
        body: AsyncValueView(
          value: addresses,
          onRetry: () => ref.invalidate(addressControllerProvider),
          data: (list) => list.isEmpty
              ? EmptyView(
                  title: CheckoutStrings.noAddress.of(context),
                  message: CheckoutStrings.noAddressHint.of(context),
                  icon: Icons.location_off_outlined,
                  actionLabel: CheckoutStrings.addAddress.of(context),
                  onAction: _addAddress,
                )
              : _body(list),
        ),
        bottomNavigationBar: hasAddress ? _bottomBar() : null,
      ),
    );
  }

  /// Bố cục phẳng — các khối nền surface cách nhau bằng đường kẻ 1px, góc 4px, không thẻ lồng/bóng/gradient.
  /// Thứ tự: địa chỉ → món → ghi chú → voucher món → voucher phí giao → phương thức → chi tiết thanh toán.
  Widget _body(List<Address> list) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final address = list.where((a) => a.id == _addressId).firstOrNull;
    final p = _preview;
    final current = _currentPreview;
    final divider = Divider(height: 1, thickness: 1, color: scheme.outlineVariant);
    return ListView(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      children: [
        if (_pending != null && !_placing)
          const Padding(
            padding: EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.md, AppSpacing.screen, 0),
            child: _UnknownResultBanner(),
          ),
        // Nút "Đổi" để dưới như form địa chỉ: màn hẹp + chữ lớn không ép cột tiêu đề.
        _Section(
          title: CheckoutStrings.address.of(context),
          icon: Icons.location_on_outlined,
          children: [
            if (address != null)
              Text('${address.receiverName} · ${address.receiverPhone}\n${address.formattedAddress}', style: text.bodyMedium),
            Align(
              alignment: Alignment.centerRight,
              child: TextButton(
                style: TextButton.styleFrom(shape: _rect),
                onPressed: _locked ? null : () => _chooseAddress(list),
                child: Text(CheckoutStrings.changeAddress.of(context)),
              ),
            ),
          ],
        ),
        divider,
        if (p != null && _previewError == null) ...[
          _Section(
            title: CheckoutStrings.items.of(context),
            icon: Icons.restaurant_menu_outlined,
            children: [
              for (final i in p.items)
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: AppSpacing.sm,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(i.name, style: text.labelLarge),
                          Text(CheckoutStrings.lineQty(i.quantity, i.unitPrice), style: text.bodySmall),
                        ],
                      ),
                    ),
                    Text(formatVnd(i.lineTotal), style: text.bodyMedium),
                  ],
                ),
              for (final issue in p.issues)
                Text(issue.message, style: text.bodySmall?.copyWith(color: scheme.error)),
            ],
          ),
          divider,
        ],
        _Section(
          children: [
            TextField(
              controller: _note,
              enabled: !_locked,
              maxLength: 500,
              maxLines: 2,
              decoration: InputDecoration(labelText: CheckoutStrings.note.of(context), border: _fieldBorder(scheme.outline)),
            ),
          ],
        ),
        divider,
        _voucherSection(_product),
        divider,
        _voucherSection(_shipping),
        divider,
        _Section(
          title: CheckoutStrings.payment.of(context),
          icon: Icons.payments_outlined,
          padding: const EdgeInsets.only(top: AppSpacing.md),
          children: [
            RadioGroup<String>(
              groupValue: _method,
              onChanged: (v) {
                if (_locked || v == null || v == _method) return;
                setState(() => _method = v);
                _loadPreview();
              },
              child: Column(
                children: [
                  RadioListTile<String>(
                    value: 'cod',
                    enabled: !_locked,
                    title: Text(CheckoutStrings.cod.of(context)),
                    subtitle: Text(CheckoutStrings.codHint.of(context)),
                  ),
                  // Backend báo VNPay đang tắt thì không mời chọn; đang chọn sẵn thì giữ để khách thấy và đổi.
                  if (_preview?.paymentMethods?.contains('vnpay') != false || _method == 'vnpay')
                    RadioListTile<String>(
                      value: 'vnpay',
                      enabled: !_locked,
                      title: Text(CheckoutStrings.vnpay.of(context)),
                      subtitle: Text(CheckoutStrings.vnpayHint.of(context)),
                    ),
                  if (_preview?.paymentMethods?.contains('sepay') == true || _method == 'sepay')
                    RadioListTile<String>(
                      value: 'sepay',
                      enabled: !_locked,
                      title: Text(CheckoutStrings.sepay.of(context)),
                      // Chưa có preview thì chưa biết chế độ, không đoán.
                      subtitle: _preview == null
                          ? null
                          : Text(CheckoutStrings.sepayLiveHint.of(context)),
                    ),
                ],
              ),
            ),
            // Đơn 0đ chỉ đặt bằng COD; VNPay 0đ chỉ giải thích và hướng dẫn, không tự đổi phương thức.
            if (current != null && current.total == 0)
              Padding(
                padding: const EdgeInsets.fromLTRB(AppSpacing.screen, 0, AppSpacing.screen, AppSpacing.md),
                child: Text(
                  (switch (_method) {
                    'vnpay' => CheckoutStrings.zeroTotalVnpay,
                    'sepay' => CheckoutStrings.sepayZero,
                    _ => CheckoutStrings.zeroTotalCod,
                  }).of(context),
                  key: const Key('zero-total-hint'),
                  style: text.bodySmall?.copyWith(color: _method != 'cod' ? scheme.error : scheme.onSurfaceVariant),
                ),
              ),
          ],
        ),
        divider,
        if (_previewError != null)
          ErrorView(error: _previewError!, onRetry: _locked ? null : _retryPreview)
        else if (p == null)
          const Padding(padding: EdgeInsets.all(AppSpacing.lg), child: LoadingView())
        else ...[
          if (_previewLoading) const LinearProgressIndicator(minHeight: 2),
          _PaymentDetails(preview: p),
        ],
      ],
    );
  }

  /// Đã áp mã thì thay ô nhập bằng dòng "Đã áp dụng" + "Bỏ mã": không sửa được mã khác với mã sẽ gửi khi đặt.
  /// Nút xếp dưới ô nhập để màn 320px chữ ×1.3 không tràn.
  Widget _voucherSection(_VoucherSlot slot) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final applied = slot.applied;
    final k = slot.shipping ? 'shipping-coupon' : 'coupon'; // key cũ của ô giảm món giữ nguyên
    return _Section(
      title: (slot.shipping ? CheckoutStrings.shippingVoucherTitle : CheckoutStrings.productVoucherTitle).of(context),
      icon: slot.shipping ? Icons.local_shipping_outlined : Icons.local_offer_outlined,
      children: [
        if (applied != null) ...[
          Semantics(
            liveRegion: true,
            child: Row(
              spacing: AppSpacing.sm,
              children: [
                Icon(Icons.check_circle, color: scheme.primary, size: 20),
                Expanded(child: Text(CheckoutStrings.couponApplied(applied).of(context), style: text.bodyMedium)),
              ],
            ),
          ),
          Align(
            alignment: Alignment.centerRight,
            child: TextButton(
              key: Key('$k-remove'),
              style: TextButton.styleFrom(shape: _rect),
              onPressed: _locked ? null : () => _removeCoupon(slot),
              child: Text(CheckoutStrings.couponRemove.of(context)),
            ),
          ),
        ] else ...[
          TextField(
            key: Key('$k-field'),
            controller: slot.ctrl,
            enabled: !_locked,
            maxLength: 30,
            textCapitalization: TextCapitalization.characters,
            textInputAction: TextInputAction.done,
            onSubmitted: (_) => _applyCoupon(slot),
            // Xóa hết mã → bỏ lỗi của mã trước (lỗi cũ không còn gắn với ô trống).
            onChanged: (v) {
              if (v.trim().isEmpty && slot.error != null) setState(() => slot.error = null);
            },
            decoration: InputDecoration(
              labelText: (slot.shipping ? CheckoutStrings.shippingCouponHint : CheckoutStrings.couponHint).of(context),
              errorText: slot.error,
              errorMaxLines: 4,
              border: _fieldBorder(scheme.outline),
              enabledBorder: _fieldBorder(scheme.outline),
              focusedBorder: _fieldBorder(scheme.primary, 2),
              errorBorder: _fieldBorder(scheme.error),
              focusedErrorBorder: _fieldBorder(scheme.error, 2),
            ),
          ),
          ValueListenableBuilder(
            valueListenable: slot.ctrl,
            builder: (_, v, _) => OutlinedButton(
              key: Key('$k-apply'),
              style: OutlinedButton.styleFrom(shape: _rect),
              onPressed: _locked || _previewLoading || v.text.trim().isEmpty ? null : () => _applyCoupon(slot),
              child: Text(CheckoutStrings.couponApply.of(context)),
            ),
          ),
          OutlinedButton.icon(
            key: Key('$k-pick'),
            style: OutlinedButton.styleFrom(shape: _rect),
            onPressed: _locked || _previewLoading ? null : () => _pickVoucher(slot),
            icon: const Icon(Icons.list_alt_outlined),
            label: Text(CheckoutStrings.couponPick.of(context)),
          ),
        ],
      ],
    );
  }

  Widget _bottomBar() {
    final p = _currentPreview;
    final label = _placing
        ? CheckoutStrings.placing.of(context)
        : _pending != null
        ? CheckoutStrings.retry.of(context)
        : p == null || !p.canPlaceOrder
        ? CheckoutStrings.placeNoTotal.of(context)
        : CheckoutStrings.place(p.total).of(context);
    final enabled = _pending != null ? !_placing : _canPlace;
    // Lý do chỉ lấy từ preview hiện hành (không lấy preview cũ/đang tải); backend không gửi message → câu chung.
    final reason = _locked || p == null || p.canPlaceOrder
        ? null
        : p.issues.map((i) => i.message.trim()).where((m) => m.isNotEmpty).firstOrNull ??
              CheckoutStrings.cannotPlace.of(context);
    final scheme = Theme.of(context).colorScheme;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: scheme.surface,
        border: Border(top: BorderSide(color: scheme.outlineVariant)),
      ),
      child: SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.sm, AppSpacing.screen, AppSpacing.sm),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: AppSpacing.xs,
          children: [
            if (reason != null)
              Text(
                reason,
                key: const Key('place-reason'),
                maxLines: 3,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.error),
              ),
            FilledButton(
              key: const Key('place-order'),
              style: FilledButton.styleFrom(shape: _rect, minimumSize: const Size.fromHeight(52)),
              onPressed: enabled ? _place : null,
              child: _placing
                  ? Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: AppSpacing.sm,
                      children: [
                        const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2)),
                        Flexible(child: Text(label)),
                      ],
                    )
                  : Text(label),
            ),
          ],
        ),
      ),
      ),
    );
  }
}

class _UnknownResultBanner extends StatelessWidget {
  const _UnknownResultBanner();

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    return Container(
      margin: const EdgeInsets.only(bottom: AppSpacing.md),
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: scheme.surfaceContainerLow,
        borderRadius: BorderRadius.circular(_radius),
        border: Border.all(color: scheme.error),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: AppSpacing.xs,
        children: [
          Text(CheckoutStrings.unknownTitle.of(context), style: text.titleSmall?.copyWith(color: scheme.error)),
          Text(CheckoutStrings.unknownBody.of(context), style: text.bodySmall),
        ],
      ),
    );
  }
}

const _radius = 4.0;
const _rect = RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(_radius)));
OutlineInputBorder _fieldBorder(Color color, [double width = 1]) => OutlineInputBorder(
  borderRadius: const BorderRadius.all(Radius.circular(_radius)),
  borderSide: BorderSide(color: color, width: width),
);

/// Một ô voucher: [applied] chỉ là mã backend đã xác nhận; chữ trong [ctrl] chỉ là ứng viên.
class _VoucherSlot {
  _VoucherSlot({required this.shipping});

  final bool shipping; // false: coupon_code (giảm tiền món) · true: shipping_coupon_code (giảm phí giao)
  final ctrl = TextEditingController();
  String? applied;
  String? error;
  String? trying; // mã đang áp thì preview lỗi mạng/máy chủ → "Thử lại" gửi lại nếu ô chưa đổi
}

/// Khối phẳng trên nền surface của Scaffold; tiêu đề có icon nhỏ, không bọc Card.
class _Section extends StatelessWidget {
  const _Section({this.title, this.icon, required this.children, this.padding});

  final String? title;
  final IconData? icon;
  final List<Widget> children;
  final EdgeInsetsGeometry? padding; // null: lề chuẩn; RadioListTile tự có lề ngang

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final header = title == null
        ? null
        : Semantics(
            header: true,
            child: Row(
              spacing: AppSpacing.sm,
              children: [
                if (icon != null) Icon(icon, size: 20, color: scheme.onSurfaceVariant),
                Expanded(child: Text(title!, style: Theme.of(context).textTheme.titleSmall)),
              ],
            ),
          );
    // Không bọc ColoredBox: nền surface lấy từ Scaffold, để ListTile vẫn vẽ hiệu ứng chạm lên Material.
    return Padding(
      padding: padding ?? const EdgeInsets.all(AppSpacing.screen),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: AppSpacing.sm,
        children: [
          if (header != null)
            padding == null
                ? header
                : Padding(padding: const EdgeInsets.symmetric(horizontal: AppSpacing.screen), child: header),
          ...children,
        ],
      ),
    );
  }
}

class _PaymentDetails extends StatelessWidget {
  const _PaymentDetails({required this.preview});

  final OrderPreview preview;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final p = preview;
    final fee = p.shippingFee;
    // Backend cũ chỉ có một khối coupon: mã giảm phí giao nằm ở coupon.applies_to = shipping.
    final legacyShip = p.coupon?.appliesTo == 'shipping';
    final productCode = p.coupon?.valid == true && !legacyShip ? p.coupon!.code : null;
    final shippingCode = p.shippingCoupon?.valid == true
        ? p.shippingCoupon!.code
        : (p.coupon?.valid == true && legacyShip ? p.coupon!.code : null);
    Widget row(String label, String value, {TextStyle? style}) => MergeSemantics(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: AppSpacing.sm,
        children: [
          Expanded(child: Text(label, style: style ?? text.bodyMedium)),
          Text(value, style: style ?? text.bodyMedium),
        ],
      ),
    );
    return _Section(
      title: CheckoutStrings.paymentDetails.of(context),
      icon: Icons.receipt_long_outlined,
      children: [
        row(CheckoutStrings.subtotal.of(context), formatVnd(p.subtotal)),
        row(
          CheckoutStrings.shippingFee.of(context),
          fee == null ? '—' : (fee == 0 ? CheckoutStrings.freeShipping.of(context) : formatVnd(fee)),
        ),
        if (p.inRange) Text(CheckoutStrings.distance(p.distanceKm).of(context), style: text.bodySmall),
        if (p.subtotalDiscountAmount > 0)
          row(
            productCode == null ? CheckoutStrings.discount.of(context) : CheckoutStrings.discountWithCode(productCode).of(context),
            '−${formatVnd(p.subtotalDiscountAmount)}',
          ),
        if (p.shippingDiscountAmount > 0)
          row(
            shippingCode == null
                ? CheckoutStrings.shippingDiscount.of(context)
                : CheckoutStrings.shippingDiscountWithCode(shippingCode).of(context),
            '−${formatVnd(p.shippingDiscountAmount)}',
          ),
        Divider(height: AppSpacing.md, thickness: 1, color: scheme.outlineVariant),
        row(CheckoutStrings.grandTotal.of(context), formatVnd(p.total),
            style: AppTextStyles.price(size: 18, color: scheme.secondary)),
      ],
    );
  }
}
