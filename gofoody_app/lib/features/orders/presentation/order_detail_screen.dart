import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../core/widgets/state_views.dart';
import '../../catalog/presentation/widgets/product_image.dart';
import '../../checkout/checkout_strings.dart';
import '../../checkout/data/checkout_repository.dart' show checkoutRepositoryProvider;
import '../../checkout/data/order_models.dart' show PlacedOrder;
import '../../checkout/presentation/vnpay_payment_screen.dart' show reconcileVnpayOperations;
import '../../reviews/presentation/review_form_dialog.dart';
import '../../reviews/reviews_strings.dart';
import '../../support_requests/support_requests_strings.dart';
import '../application/order_detail_controller.dart';
import '../application/order_list_controller.dart';
import '../application/reorder.dart';
import '../data/order_detail.dart';
import '../data/order_summary.dart';
import '../data/orders_repository.dart';
import '../orders_strings.dart';
import 'widgets/cancel_order_dialog.dart';
import 'widgets/detail_section.dart';
import 'widgets/order_card.dart' show OrderStatusChip, ReservationCountdown;
import 'widgets/order_timeline.dart';
import 'widgets/otp_display.dart';
import 'widgets/reorder_button.dart';

final _time = DateFormat('dd/MM/yyyy HH:mm');

// Khớp ràng buộc {order} của route backend; sai thì báo không tìm thấy, không gọi API.
final _idPattern = RegExp(r'^[1-9][0-9]{0,17}$');

/// Số gọi được: cùng quy tắc số điện thoại của backend (RegisterRequest/UpdateProfileRequest). Khách và shipper dùng chung.
final dialablePhonePattern = RegExp(r'^0\d{9}$');

/// Mở ứng dụng gọi điện với số sẵn (`tel:`), không tự gọi. Test ghi đè để không mở app thật.
final dialerProvider = Provider<Future<bool> Function(Uri)>((_) => launchUrl);

/// Mở app gọi điện; không mở được → snackbar [failMessage] (chuỗi đã lấy theo ngôn ngữ trước `await`).
Future<void> dialPhone(WidgetRef ref, ScaffoldMessengerState messenger, String phone, String failMessage) async {
  var ok = false;
  try {
    ok = await ref.read(dialerProvider)(Uri(scheme: 'tel', path: phone));
  } catch (_) {}
  if (!ok) {
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(failMessage)));
  }
}

/// Chi tiết đơn: Gọi shipper, Thanh toán VNPay, Hủy đơn.
class OrderDetailScreen extends StatelessWidget {
  const OrderDetailScreen({super.key, required this.rawId});

  /// `:id` trên URL, chưa kiểm tra.
  final String rawId;

  @override
  Widget build(BuildContext context) {
    final id = _idPattern.hasMatch(rawId) ? int.parse(rawId) : null;
    return Scaffold(
      appBar: AppBar(title: Text(OrderStrings.detailTitle.of(context))),
      body: id == null ? const _NotFound() : _Body(key: ValueKey(id), id: id),
    );
  }
}

class _NotFound extends StatelessWidget {
  const _NotFound();

  @override
  Widget build(BuildContext context) => EmptyView(
        title: OrderStrings.notFound.of(context),
        message: OrderStrings.notFoundHint.of(context),
        icon: Icons.receipt_long_outlined,
        actionLabel: OrderStrings.backToList.of(context),
        onAction: () => context.go(OrderRoutes.list),
      );
}

class _Body extends ConsumerStatefulWidget {
  const _Body({super.key, required this.id});

  final int id;

  @override
  ConsumerState<_Body> createState() => _BodyState();
}

/// Tự tải lại mỗi 15 giây khi màn đang hiện và đơn chưa kết thúc: backend không báo khi shipper đổi trạng thái.
class _BodyState extends ConsumerState<_Body> with WidgetsBindingObserver {
  static const _interval = Duration(seconds: 15);
  static const _finalStatuses = {'completed', 'cancelled', 'payment_failed'};

  int get id => widget.id;

  Timer? _timer;
  String? _status;
  bool _paused = false;
  bool _visible = true;
  bool _pollPending = false;
  // Lần tải do polling mà lỗi thì giữ dữ liệu cũ; kéo làm mới, Thử lại, hủy đơn vẫn hiện lỗi như trước.
  bool _silent = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    ref.listenManual(orderDetailProvider(id), (prev, next) {
      if (next.isLoading) {
        if (!(prev?.isLoading ?? false)) _silent = _pollPending;
        _pollPending = false;
        return;
      }
      if (!next.hasError) _silent = false;
      // Mỗi lần tải chi tiết thành công → đối soát thanh toán VNPay chưa rõ của đơn này (GET riêng, mới).
      if (next.hasValue && !next.hasError) {
        reconcileVnpayOperations(ref.read(sessionCoordinatorProvider), ref.read(checkoutRepositoryProvider), id).ignore();
      }
      _status = next.value?.status;
      _schedule();
    }, fireImmediately: true);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _paused = state != AppLifecycleState.resumed;
    _schedule();
  }

  // Luôn hủy timer cũ trước: tối đa một timer, không có vòng polling trùng.
  void _schedule() {
    _timer?.cancel();
    _timer = null;
    final s = _status;
    if (_paused || s == null || _finalStatuses.contains(s)) return;
    _timer = Timer(_interval, _tick);
  }

  void _tick() {
    _timer = null;
    if (!mounted) return;
    final provider = orderDetailProvider(id);
    // Đang có request (kéo làm mới, sau hủy...) → listener đặt lịch lại khi xong, không gửi request thứ hai.
    if (ref.read(provider).isLoading) return;
    // Bị route khác che hoặc tab khác đang hiện (TickerMode tắt) → chưa tải, hẹn lần sau.
    if (!_visible) return _schedule();
    _pollPending = true;
    ref.invalidate(provider);
  }

  @override
  Widget build(BuildContext context) {
    _visible = TickerMode.valuesOf(context).enabled;
    final provider = orderDetailProvider(id);
    Widget fill(Widget child) => SliverFillRemaining(hasScrollBody: false, child: child);
    // URL có ?tab (mở từ "Xem đơn hàng"): giữ tab theo status của lần GET thành công gần nhất để Back về đúng tab.
    // Chỉ đổi query, không gọi thêm API; mở từ thẻ (không có ?tab) hoặc status lạ thì để nguyên.
    ref.listen(provider, (_, next) {
      final d = next.value;
      if (d == null) return;
      final uri = GoRouterState.of(context).uri;
      final current = uri.queryParameters['tab'];
      final want = OrderTab.ofStatus(d.status);
      if (current == null || want == null || want.query == current) return;
      context.go(uri.replace(queryParameters: {...uri.queryParameters, 'tab': want.query}).toString());
    });
    return RefreshIndicator(
      // Lỗi đã hiện qua state; không để Future ném ra ngoài.
      onRefresh: () => ref.refresh(provider.future).then<void>((_) {}, onError: (_) {}),
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          ref.watch(provider).when(
                skipError: _silent,
                loading: () => fill(const LoadingView()),
                error: (e, _) => fill(e is ApiException && e.statusCode == 404
                    ? const _NotFound()
                    : ErrorView(error: e, onRetry: () => ref.invalidate(provider))),
                data: (d) => SliverPadding(
                  padding: const EdgeInsets.all(AppSpacing.screen),
                  sliver: SliverList.list(children: _sections(d)),
                ),
              ),
        ],
      ),
    );
  }

  List<Widget> _sections(OrderDetail d) {
    final s = d.shipping;
    final legacyShip = d.discountAppliesTo == 'shipping';
    final productDiscount = d.subtotalDiscountAmount ?? (legacyShip ? 0 : d.discountAmount);
    final shippingDiscount = d.shippingDiscountAmount ?? (legacyShip ? d.discountAmount : 0);
    return [
      DetailSection(children: [
        Wrap(
          spacing: AppSpacing.sm,
          runSpacing: AppSpacing.xs,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Builder(
              builder: (c) => Text(d.code, style: Theme.of(c).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
            ),
            OrderStatusChip(status: d.status, label: d.statusLabel),
          ],
        ),
        MutedText(OrderStrings.placedAt(_time.format(d.createdAt.toLocal())).of(context)),
        if (d.status == 'pending_payment' && d.reservedUntil != null) ReservationCountdown(until: d.reservedUntil!),
        if (d.cancelReason != null) _Danger(OrderStrings.cancelReason(d.cancelReason!).of(context)),
        if (d.cancelledAt != null) _Danger(OrderStrings.cancelledAt(_time.format(d.cancelledAt!.toLocal())).of(context)),
        // Backend quyết định, không tự suy từ status. Thanh toán (màu chính) trên, Hủy (đỏ) dưới.
        if (d.actions.canPay) _PayButton(order: d),
        if (d.actions.canConfirmReceived) _ConfirmReceivedButton(id: d.id, code: d.code),
        if (d.actions.canCancel) _CancelButton(id: d.id, code: d.code),
        if (reorderStatuses.contains(d.status)) ReorderButton(order: d),
        if (d.actions.canRequestSupport)
          Builder(
            builder: (c) => Padding(
              padding: const EdgeInsets.only(top: AppSpacing.sm),
              child: OutlinedButton(
                style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                onPressed: () => c.push(SupportRequestRoutes.form(d.id, d.code)),
                child: Semantics(
                  label: SupportRequestStrings.openFromOrderHint(d.code).of(c),
                  excludeSemantics: true,
                  child: Text(SupportRequestStrings.openFromOrder.of(c)),
                ),
              ),
            ),
          ),
      ]),
      if (d.actions.showOtp) OtpDisplay(orderId: d.id),
      if (d.refundPending) const _RefundNotice(),
      DetailSection(title: OrderStrings.items.of(context), children: [for (final i in d.items) _ItemRow(item: i, orderId: d.id)]),
      DetailSection(children: [
        _Line(OrderStrings.subtotal.of(context), formatVnd(d.subtotal)),
        _Line(OrderStrings.shippingFee.of(context), formatVnd(d.shippingFee)),
        // Hai dòng giảm riêng, mỗi dòng lấy đúng số tiền của nó (không dùng tổng discount_amount cho cả hai).
        // Đơn/response cũ thiếu hai trường tách → suy từ discount_amount + discount_applies_to như trước.
        if (productDiscount > 0)
          _Line(
            d.productCouponCode == null
                ? OrderStrings.discount.of(context)
                : OrderStrings.discountWithCode(d.productCouponCode!).of(context),
            '-${formatVnd(productDiscount)}',
          ),
        if (shippingDiscount > 0)
          _Line(
            d.shippingCouponCode == null
                ? OrderStrings.shippingDiscount.of(context)
                : OrderStrings.shippingDiscountWithCode(d.shippingCouponCode!).of(context),
            '-${formatVnd(shippingDiscount)}',
          ),
        const Divider(),
        _Line(OrderStrings.total.of(context), formatVnd(d.total), total: true),
      ]),
      DetailSection(title: OrderStrings.payment.of(context), children: [
        _Line(OrderStrings.paymentMethod.of(context), OrderStrings.paymentMethodLabel(d.paymentMethod).of(context)),
        _Line(OrderStrings.paymentStatus.of(context), CheckoutStrings.paymentStatusLabel(d.paymentStatus).of(context)),
      ]),
      DetailSection(title: OrderStrings.delivery.of(context), children: [
        Text('${s.receiverName} · ${s.receiverPhone}'),
        Text(s.address),
        if (s.addressNote != null) MutedText(s.addressNote!),
        if (d.note != null) MutedText('${OrderStrings.orderNote.of(context)}: ${d.note}'),
      ]),
      if (d.shipper != null) DetailSection(title: OrderStrings.shipper.of(context), children: [_ShipperRow(shipper: d.shipper!)]),
      DetailSection(title: OrderStrings.timeline.of(context), children: [OrderTimeline(entries: d.timeline)]),
      DetailSection(title: OrderStrings.qrTitle.of(context), children: [_OrderQr(url: d.qrUrl, code: d.code)]),
    ];
  }
}

/// Vẽ đúng `qr_url` backend trả (chỉ chứa token ngẫu nhiên); nền trắng cố định để máy quét đọc được cả khi app ở giao diện Tối.
class _OrderQr extends StatelessWidget {
  const _OrderQr({required this.url, required this.code});

  final String? url;
  final String code;

  @override
  Widget build(BuildContext context) {
    final u = url;
    if (u == null || !u.startsWith('https://')) {
      return MutedText(OrderStrings.qrNotReady.of(context), key: ValueKey('order-qr-missing'));
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: AppSpacing.xs,
      children: [
        Center(
          child: Semantics(
            label: OrderStrings.qrSemantics(code).of(context),
            image: true,
            excludeSemantics: true,
            child: QrImageView(
              key: const ValueKey('order-qr'),
              data: u,
              size: 180,
              backgroundColor: Colors.white,
              padding: const EdgeInsets.all(AppSpacing.sm),
            ),
          ),
        ),
        MutedText(OrderStrings.qrHint.of(context)),
      ],
    );
  }
}

class _Line extends StatelessWidget {
  const _Line(this.label, this.value, {this.total = false});

  final String label;
  final String value;
  final bool total;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    // Vừa một hàng: nhãn trái, giá trị phải. Không vừa (màn hẹp/chữ lớn): hai hàng, không cắt chữ.
    // Row Expanded+Flexible cũ chia đôi bề ngang nên giá trị dài xuống dòng dù bên trái còn trống.
    return MergeSemantics(
      child: OverflowBar(
        alignment: MainAxisAlignment.spaceBetween,
        spacing: AppSpacing.sm,
        overflowSpacing: 2,
        children: [
          Text(label, style: total ? text.titleSmall : text.bodyMedium),
          Text(value,
              style: total
                  ? AppTextStyles.price(size: 17, color: Theme.of(context).colorScheme.secondary)
                  : text.bodyMedium),
        ],
      ),
    );
  }
}

/// Nút thanh toán lại: hỏi xác nhận rồi push màn VNPay sẵn có với `?from=detail`.
/// Màn VNPay pop về đây → GET lại chi tiết + làm mới danh sách; trạng thái luôn lấy từ backend.
class _PayButton extends StatefulWidget {
  const _PayButton({required this.order});

  final OrderDetail order;

  @override
  State<_PayButton> createState() => _PayButtonState();
}

class _PayButtonState extends State<_PayButton> {
  bool _opening = false; // chạm hai lần chỉ mở một hộp thoại / một màn VNPay

  Future<void> _pay() async {
    if (_opening) return;
    setState(() => _opening = true);
    final d = widget.order;
    // Lấy trước khi await: đơn đã thanh toán thì nút này bị gỡ khỏi cây.
    final container = ProviderScope.containerOf(context, listen: false);
    final router = GoRouter.of(context);
    final go = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        scrollable: true,
        content: Text(OrderStrings.payConfirmBody.of(ctx)),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(OrderStrings.payConfirmKeep.of(ctx))),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(OrderStrings.payConfirmGo.of(ctx))),
        ],
      ),
    );
    if (go == true) {
      await router.push<void>(
        '${CheckoutRoutes.vnpay}?from=detail',
        extra: PlacedOrder(
          id: d.id,
          code: d.code,
          status: d.status,
          statusLabel: d.statusLabel,
          paymentMethod: d.paymentMethod,
          paymentStatus: d.paymentStatus,
          total: d.total,
          nextAction: d.status == 'pending_payment' ? 'pay_vnpay' : 'view_order', // cùng quy tắc OrderResource
          reservedUntil: d.reservedUntil,
        ),
      );
      container.invalidate(orderListProvider);
      try {
        await container.refresh(orderDetailProvider(d.id).future);
      } catch (_) {} // lỗi GET đã hiện qua ErrorView
    }
    if (mounted) setState(() => _opening = false);
  }

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: AppSpacing.sm),
        // Nhãn đặt trong chữ của nút: node của nút giữ button/enabled/tap (bọc ngoài bằng excludeSemantics làm mất tap).
        child: FilledButton.icon(
          style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          onPressed: _opening ? null : _pay,
          icon: const Icon(Icons.account_balance_wallet_outlined),
          label: Semantics(
            label: OrderStrings.payOrderHint(widget.order.code).of(context),
            excludeSemantics: true,
            child: Text(OrderStrings.payOrder.of(context)),
          ),
        ),
      );
}

/// Nút xác nhận đã nhận hàng: hỏi xác nhận rồi POST; dù kết quả thế nào cũng GET lại, trạng thái luôn lấy từ backend.
class _ConfirmReceivedButton extends StatefulWidget {
  const _ConfirmReceivedButton({required this.id, required this.code});

  final int id;
  final String code;

  @override
  State<_ConfirmReceivedButton> createState() => _ConfirmReceivedButtonState();
}

class _ConfirmReceivedButtonState extends State<_ConfirmReceivedButton> {
  bool _busy = false; // chạm hai lần chỉ mở một hộp thoại / gửi một POST

  Future<void> _confirm() async {
    final lang = AppLanguage.of(context); // lấy trước await
    if (_busy) return;
    setState(() => _busy = true);
    // Lấy trước khi await: đơn hoàn thành thì nút này bị gỡ khỏi cây.
    final messenger = ScaffoldMessenger.of(context);
    final container = ProviderScope.containerOf(context, listen: false);
    // Xác nhận thuộc phiên lúc bấm (chi tiết đang hiện); phiên đổi → chặn gửi, không làm mới/báo ở phiên mới.
    final session = container.read(sessionCoordinatorProvider);
    final t = session.captureTicket();
    final go = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        scrollable: true,
        title: Text(OrderStrings.confirmReceivedTitle(widget.code).of(ctx)),
        content: Text(OrderStrings.confirmReceivedBody.of(ctx)),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(OrderStrings.confirmReceivedKeep.of(ctx))),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(OrderStrings.confirmReceivedGo.of(ctx))),
        ],
      ),
    );
    if (go == true && session.isCurrent(t)) {
      var message = OrderStrings.confirmReceivedSuccess.ofLanguage(lang);
      try {
        await container.read(ordersRepositoryProvider).confirmReceived(widget.id, ticket: t);
      } on ApiException catch (e) {
        // Lỗi mạng: POST có thể đã thành công nên không báo thất bại chắc chắn.
        message = e.statusCode == 409 ? OrderStrings.confirmReceivedConflict.ofLanguage(lang) : OrderStrings.confirmReceivedUnknown.ofLanguage(lang);
      }
      if (!session.isCurrent(t)) {
        if (mounted) setState(() => _busy = false);
        return;
      }
      container.invalidate(orderListProvider);
      try {
        await container.refresh(orderDetailProvider(widget.id).future);
      } catch (_) {} // lỗi GET đã hiện qua ErrorView
      if (!session.isCurrent(t)) {
        if (mounted) setState(() => _busy = false);
        return;
      }
      messenger
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(message)));
    }
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: AppSpacing.sm),
        child: FilledButton(
          style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          onPressed: _busy ? null : _confirm,
          child: Semantics(
            label: OrderStrings.confirmReceivedHint(widget.code).of(context),
            excludeSemantics: true,
            child: Text(OrderStrings.confirmReceived.of(context)),
          ),
        ),
      );
}

/// Nút hủy: sau khi hộp thoại POST xong thì GET lại chi tiết + làm mới danh sách, không tự gán `cancelled`.
class _CancelButton extends StatelessWidget {
  const _CancelButton({required this.id, required this.code});

  final int id;
  final String code;

  Future<void> _cancel(BuildContext context) async {
    final lang = AppLanguage.of(context); // lấy trước await
    // Lấy trước khi await: đơn đã hủy thì nút này bị gỡ khỏi cây.
    final messenger = ScaffoldMessenger.of(context);
    final container = ProviderScope.containerOf(context, listen: false);
    // Hủy thuộc phiên lúc bấm; kết quả về khi phiên đã đổi → không làm mới/báo ở phiên mới.
    final session = container.read(sessionCoordinatorProvider);
    final t = session.captureTicket();
    final result = await showCancelOrderDialog(context, id: id, code: code, ticket: t);
    if (result == null || !session.isCurrent(t)) return;
    container.invalidate(orderListProvider);
    var message = result.message;
    try {
      await container.refresh(orderDetailProvider(id).future);
    } catch (_) {
      if (result.cancelled) message = OrderStrings.cancelledNotReloaded.ofLanguage(lang); // lỗi GET đã hiện qua ErrorView
    }
    if (!session.isCurrent(t)) return;
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: AppSpacing.sm),
        child: FilledButton(
          // Nút hủy: cặp cố định đỏ đậm + chữ trắng (≈ 6,5:1) ở cả hai chế độ.
          style: FilledButton.styleFrom(
            backgroundColor: cancelRed,
            foregroundColor: Colors.white,
            minimumSize: const Size.fromHeight(48),
          ),
          onPressed: () => _cancel(context),
          child: Semantics(
            label: OrderStrings.cancelOrderHint(code).of(context),
            excludeSemantics: true,
            child: Text(OrderStrings.cancelOrder.of(context)),
          ),
        ),
      );
}

/// Tên + số shipper; nút Gọi chỉ khi số hợp lệ. Không có số thì vẫn hiện tên.
class _ShipperRow extends ConsumerWidget {
  const _ShipperRow({required this.shipper});

  final OrderShipper shipper;

  Future<void> _call(BuildContext context, WidgetRef ref, String phone) =>
      dialPhone(ref, ScaffoldMessenger.of(context), phone, OrderStrings.callFailed.of(context));

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final phone = shipper.phone?.trim();
    final callable = phone != null && dialablePhonePattern.hasMatch(phone);
    // Wrap tự co theo nội dung → spaceBetween vô tác dụng; ép đủ bề rộng để nút Gọi nằm sát phải.
    return SizedBox(
      width: double.infinity,
      child: Wrap(
      spacing: AppSpacing.sm,
      runSpacing: AppSpacing.xs,
      crossAxisAlignment: WrapCrossAlignment.center,
      alignment: WrapAlignment.spaceBetween,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(shipper.name),
            if (phone != null && phone.isNotEmpty) MutedText(phone),
          ],
        ),
        if (callable)
          // Nút Material đã là node riêng (container), không gộp tên/số shipper vào nút.
          OutlinedButton.icon(
            onPressed: () => _call(context, ref, phone),
            icon: const Icon(Icons.call_outlined),
            label: Semantics(
              label: OrderStrings.callShipperHint(shipper.name).of(context),
              excludeSemantics: true,
              child: Text(OrderStrings.callShipper.of(context)),
            ),
          ),
      ],
      ),
    );
  }
}

class _ItemRow extends StatelessWidget {
  const _ItemRow({required this.item, required this.orderId});

  final OrderDetailItem item;
  final int orderId;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final unit = item.unit == null ? '' : ' / ${item.unit}';
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(AppRadius.field),
                child: SizedBox.square(dimension: 48, child: ProductImage(url: item.image)),
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(item.name, style: text.bodyMedium),
                    Text('${formatVnd(item.unitPrice)}$unit × ${item.quantity}', style: text.bodySmall),
                  ],
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              // Sát mép phải (Flexible chia đôi hàng làm giá lơ lửng giữa); chữ lớn thì xuống dòng trong 35% bề ngang.
              ConstrainedBox(
                constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.35),
                child: Text(formatVnd(item.lineTotal),
                    textAlign: TextAlign.end, style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
              ),
            ],
          ),
          _ReviewAction(item: item, orderId: orderId),
        ],
      ),
    );
  }
}

/// Hành động đánh giá theo cờ backend: đã ẩn → chỉ báo; đã có → sửa; `can_review` → tạo mới.
class _ReviewAction extends StatelessWidget {
  const _ReviewAction({required this.item, required this.orderId});

  final OrderDetailItem item;
  final int orderId;

  Future<void> _open(BuildContext context) async {
    // Lấy trước khi await: tải lại đơn có thể dựng lại dòng này.
    final messenger = ScaffoldMessenger.of(context);
    final container = ProviderScope.containerOf(context, listen: false);
    final lang = AppLanguage.of(context); // lấy trước await
    final message = await showReviewFormDialog(
      context,
      orderItemId: item.id, // order_items.id, không phải product_id
      productName: item.name,
      reviewId: item.reviewId,
      rating: item.myRating,
      comment: item.myComment,
    );
    if (message == null) return;
    // Mọi kết quả (kể cả 403 vì admin vừa ẩn, lỗi mạng) đều lấy lại cờ đánh giá từ backend; không gửi lại mutation.
    final uncertain = identical(message, ReviewStrings.unknown) || identical(message, ReviewStrings.unreadable);
    // Chỉ tab "Chờ đánh giá" đổi khi có đánh giá mới. Tạo thành công hoặc chưa rõ kết quả (có thể đã ghi)
    // → tải lại tab đó khi xem lại; sửa đánh giá hoặc lỗi kết thúc thì không. Không invalidate cả family (tab khác không đổi).
    if (identical(message, ReviewStrings.created) || uncertain) container.invalidate(orderListProvider(OrderTab.toReview));
    String reload;
    try {
      await container.refresh(orderDetailProvider(orderId).future);
      reload = uncertain ? ReviewStrings.reloaded.ofLanguage(lang) : '';
    } catch (_) {
      // Không phải polling → _silent = false: ErrorView (có nút Thử lại) thay toàn bộ nội dung đơn,
      // nên không còn nút Đánh giá/Sửa dựng từ cờ cũ.
      reload = ReviewStrings.reloadFailed.ofLanguage(lang);
    }
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(reload.isEmpty ? message.ofLanguage(lang) : '${message.ofLanguage(lang)} $reload')));
  }

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    if (item.myReviewHidden) {
      return Padding(
        padding: const EdgeInsets.only(left: 48 + AppSpacing.md, top: AppSpacing.xs),
        child: Text(ReviewStrings.hidden.of(context), style: text.bodySmall?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant)),
      );
    }
    final editing = item.reviewId != null;
    if (!editing && !item.canReview) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(left: 48 + AppSpacing.md),
      child: Wrap(
        alignment: WrapAlignment.spaceBetween,
        crossAxisAlignment: WrapCrossAlignment.center,
        spacing: AppSpacing.sm,
        children: [
          if (editing && item.myRating != null)
            Semantics(
              label: ReviewStrings.stars(item.myRating!).of(context),
              excludeSemantics: true,
              child: Row(mainAxisSize: MainAxisSize.min, children: [
                for (var n = 1; n <= 5; n++)
                  Icon(n <= item.myRating! ? Icons.star : Icons.star_border, size: 16, color: StatusColors.of(context).star),
              ]),
            ),
          TextButton.icon(
            style: TextButton.styleFrom(minimumSize: const Size(48, 48)),
            onPressed: () => _open(context),
            icon: Icon(editing ? Icons.edit_outlined : Icons.star_outline, size: 18),
            // Nhãn đầy đủ trên con của nút: nút vẫn giữ hành động chạm cho TalkBack.
            label: Semantics(
              label: (editing ? ReviewStrings.editHint(item.name) : ReviewStrings.writeHint(item.name)).of(context),
              excludeSemantics: true,
              child: Text((editing ? ReviewStrings.edit : ReviewStrings.write).of(context)),
            ),
          ),
        ],
      ),
    );
  }
}

class _RefundNotice extends StatelessWidget {
  const _RefundNotice();

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Card(
      color: scheme.surfaceContainerLow,
      margin: const EdgeInsets.only(bottom: AppSpacing.md),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(Icons.info_outline, color: scheme.secondary),
            const SizedBox(width: AppSpacing.sm),
            Expanded(
              child: Text(OrderStrings.refundPending.of(context),
                  style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: scheme.secondary)),
            ),
          ],
        ),
      ),
    );
  }
}

class _Danger extends StatelessWidget {
  const _Danger(this.text);

  final String text;

  @override
  Widget build(BuildContext context) =>
      // dangerFg: bản sáng = cancelRed (~6,5:1 trên trắng; tomato chỉ ~4,1:1), bản tối theo bảng màu tối.
      Text(text, style: Theme.of(context).textTheme.bodySmall?.copyWith(color: StatusColors.of(context).dangerFg));
}
