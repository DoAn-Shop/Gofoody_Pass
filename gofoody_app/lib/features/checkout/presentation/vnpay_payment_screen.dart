import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/router/app_router.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../orders/data/order_summary.dart';
import '../../orders/orders_strings.dart';
import '../checkout_strings.dart';
import '../data/checkout_repository.dart';
import '../data/order_models.dart';

/// Loại thao tác trong [OperationRegistry]; key = id đơn.
const vnpayPaymentOperation = 'vnpay.payment';
const vnpayCancelOperation = 'vnpay.cancel';

/// Đối soát lượt thanh toán/lệnh hủy VNPay CHƯA RÕ của đơn [orderId] (phiên đang dùng) sau khi màn VNPay đã
/// đóng – vd. scheduler đã chuyển đơn sang `payment_failed` nên không còn nút mở lại màn VNPay. Một GET
/// `payment-status` mới bằng vé phiên (không dùng vé của thao tác: GET không phải lượt gửi lại); cùng quy tắc với màn
/// VNPay: chỉ KẾT CỤC server (không còn chờ thanh toán: đã trả / thất bại / đã hủy / chờ hoàn) mới kết thúc; còn chờ
/// hoặc lỗi → vẫn chưa rõ. IPN về muộn sau `payment_failed` chỉ bật chờ hoàn tiền, không đưa đơn về chờ thanh toán.
/// Đang gửi (preparing/dispatched) hoặc đang đối soát → bỏ qua. Không gửi POST nào.
Future<void> reconcileVnpayOperations(SessionCoordinator session, CheckoutRepository repo, int orderId) async {
  final t = session.captureTicket();
  final ops = [vnpayPaymentOperation, vnpayCancelOperation]
      .map((k) => session.operations.find(k, t, key: '$orderId'))
      .nonNulls
      .where((o) => o.phase == OperationPhase.uncertain)
      .toList();
  if (ops.isEmpty) return;
  for (final op in ops) {
    op.reconciling();
  }
  try {
    final s = await repo.paymentStatus(orderId, ticket: t);
    for (final op in ops) {
      s.awaitingPayment ? op.stillUncertain() : op.reconciled(); // phiên đã đổi: op đã abandoned, hai lệnh này không đổi gì
    }
  } catch (_) {
    for (final op in ops) {
      op.stillUncertain();
    }
  }
}

typedef VnpayLauncher =Future<bool?> Function(BuildContext context, VnpayPayment payment);

/// Mở WebView VNPay. Test ghi đè để không cần WebView thật.
final vnpayLauncherProvider = Provider<VnpayLauncher>(
  (_) => (context, payment) => context.push<bool>(CheckoutRoutes.vnpayWeb, extra: payment),
);

/// Thanh toán + chờ kết quả VNPay. Return URL/Back chỉ là tín hiệu; kết quả lấy từ `payment-status`.
/// Thứ tự hiển thị: refund_pending → paid → pending_payment → payment_failed → cancelled.
class VnpayPaymentScreen extends ConsumerStatefulWidget {
  const VnpayPaymentScreen({super.key, required this.order, this.fromDetail = false});

  final PlacedOrder order;

  /// Mở từ chi tiết đơn (`?from=detail`): thoát bằng pop để Future của push hoàn tất, chi tiết tự tải lại.
  final bool fromDetail;

  static const pollEvery = Duration(seconds: 2);
  static const pollChecks = 16; // lần đầu ngay + 15 × 2 giây = tối đa 30 giây

  @override
  ConsumerState<VnpayPaymentScreen> createState() => _VnpayPaymentScreenState();
}

class _VnpayPaymentScreenState extends ConsumerState<VnpayPaymentScreen> {
  PaymentState? _state;
  VnpayPayment? _payment; // lượt gần nhất, giữ trong bộ nhớ cho "Tiếp tục thanh toán"
  bool _busy = true; // create/cancel/check đơn lẻ đang chạy: chỉ một việc một lúc (mở màn = tạo lượt đầu)
  int _checksLeft = 0; // > 0 = đang trong vòng poll
  Timer? _timer;
  bool _waitedOut = false;
  bool _blocked = false; // hết hạn giữ hàng / hết lượt → không tạo lượt mới
  Tr? _notice;
  bool _exited = false; // Back + nút thoát chạm liên tiếp chỉ điều hướng một lần

  bool get _polling => _checksLeft > 0;
  int get _orderId => widget.order.id;
  CheckoutRepository get _repo => ref.read(checkoutRepositoryProvider);

  /// Đơn/lượt thanh toán thuộc phiên mở màn; mọi request gửi bằng vé này (phiên đổi → bị chặn trước khi
  /// gửi, poll dừng, không mở WebView/không báo lỗi chung ở phiên mới).
  late final Future<SessionTicket> _origin;
  bool _live(SessionTicket t) => mounted && ref.read(sessionCoordinatorProvider).isCurrent(t);
  static bool _changed(Object e) => e is ApiException && e.code == ApiException.sessionChanged;

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
    // Lượt thanh toán/hủy chưa rõ của chính đơn này trong cùng phiên (màn trước đã đóng) → lần đọc trạng thái
    // đầu tiên đối soát luôn nó. Chạy trước `_check` đầu tiên (cùng chờ `_origin`, đăng ký trước).
    final ops = ref.read(sessionCoordinatorProvider).operations;
    _origin.then((t) {
      _op ??= ops.find(vnpayPaymentOperation, t, key: '$_orderId') ?? ops.find(vnpayCancelOperation, t, key: '$_orderId');
    });
    WidgetsBinding.instance.addPostFrameCallback((_) => _payNow());
  }

  @override
  void dispose() {
    _timer?.cancel();
    _op?.stillUncertain(); // màn đóng khi chưa đọc lại trạng thái: chưa rõ (mở lại màn sẽ đối soát), không kẹt "đang gửi"
    super.dispose();
  }

  /// Lượt thanh toán (tạo lượt + WebView) hoặc lệnh hủy đang theo dõi. Mở → đổi/thêm tài khoản bị chặn.
  CriticalOperation? _op;

  /// Mọi thao tác chưa kết thúc của đơn này trong phiên [t] – lượt thanh toán VÀ lệnh hủy. Kết cục server kết
  /// thúc cả hai; trước đây `_op` chuyển sang lệnh hủy thì lượt thanh toán chưa rõ bị bỏ rơi (vẫn chặn đổi tài khoản).
  Iterable<CriticalOperation> _orderOps(SessionTicket t) {
    final ops = ref.read(sessionCoordinatorProvider).operations;
    return [vnpayPaymentOperation, vnpayCancelOperation].map((k) => ops.find(k, t, key: '$_orderId')).nonNulls;
  }

  bool _inWeb = false; // WebView VNPay đang mở: kết quả chỉ có khi đọc lại trạng thái server sau khi đóng

  Future<PaymentState?> _check() async {
    final t = await _origin;
    try {
      final s = await _repo.paymentStatus(_orderId, ticket: t);
      if (!_live(t)) return null;
      // Chỉ KẾT CỤC của server (IPN: đã trả, hết hạn, đã hủy, chờ hoàn) mới kết thúc lượt/lệnh hủy.
      // Còn "chờ thanh toán" sau khi WebView đóng: IPN có thể chưa về, lệnh hủy có thể còn đang xử lý → vẫn chưa rõ.
      // Không suy từ redirect/Return URL.
      if (!_inWeb) {
        for (final op in _orderOps(t)) {
          s.awaitingPayment ? op.stillUncertain() : op.reconciled();
        }
      }
      setState(() => _state = s);
      return s;
    } catch (e) {
      if (!_inWeb && mounted) _orderOps(t).forEach((op) => op.stillUncertain());
      if (_live(t) && !_changed(e)) setState(() => _notice = _messageOf(e));
      return null;
    }
  }

  Tr _messageOf(Object e) => (e is ApiException ? e : ApiException.parse()).text;

  /// Tạo lượt mới rồi mở WebView. Hỏi trạng thái trước, đơn không còn chờ thanh toán thì không tạo.
  Future<void> _pay() async {
    if (_busy || _polling) return;
    setState(() {
      _busy = true;
      _notice = null;
      _waitedOut = false;
    });
    await _payNow();
  }

  Future<void> _payNow() async {
    final p = await _createPayment();
    if (!mounted) return;
    setState(() => _busy = false);
    if (p != null && _live(await _origin)) await _open(p); // phiên đổi: không mở lượt của phiên cũ
  }

  Future<VnpayPayment?> _createPayment() async {
    final s = await _check();
    if (s == null || !s.awaitingPayment) return null;
    final t = await _origin;
    final CriticalOperation op;
    try {
      op = _op = ref.read(sessionCoordinatorProvider).operations.begin(vnpayPaymentOperation, t, key: '$_orderId');
    } on OperationRefusedException {
      return null; // đang đổi phiên / vé cũ: không tạo lượt
    }
    final VnpayPayment p;
    try {
      p = await _repo.createVnpay(_orderId, ticket: op.ticket);
    } catch (e) {
      final status = e is ApiException ? e.statusCode : null;
      op.failed(confirmedRejection: status == 409 || status == 422); // còn lại: chưa rõ tới khi đọc lại trạng thái
      if (_changed(e) || !_live(t)) return null;
      await _onCreateFailed(e is ApiException ? e : ApiException.parse());
      return null;
    }
    if (!_live(t)) return null;
    if (p.returnUrl == null) {
      op.succeeded(); // server đã tạo lượt nhưng app không mở được: không có tiền nào đi qua app
      _notice = CheckoutStrings.badConfig;
      return null;
    }
    return _payment = p;
  }

  Future<void> _onCreateFailed(ApiException e) async {
    if (e.code == 'PAYMENT_NOT_ALLOWED') {
      await _check(); // not_pending: trạng thái backend quyết định màn hiện gì
      final reason = e.errors?['reason'];
      if (reason == 'expired' || reason == 'attempts_exceeded') {
        _blocked = true;
        _notice = reason == 'expired' ? CheckoutStrings.expired : CheckoutStrings.attemptsExceeded;
      }
    } else if (e.code == ApiException.timeout || e.code == ApiException.networkError) {
      _notice = CheckoutStrings.createUnknown; // không tự gửi lại
    } else {
      _notice = e.text;
    }
  }

  Future<void> _open(VnpayPayment p) async {
    // WebView mở = người dùng có thể đang trả tiền → thao tác mở (chặn đổi tài khoản) tới khi đọc lại trạng thái.
    if (_op?.phase.open != true) {
      try {
        _op = ref.read(sessionCoordinatorProvider).operations.begin(vnpayPaymentOperation, await _origin, key: '$_orderId');
      } on OperationRefusedException {
        return; // đang đổi phiên: không mở WebView của phiên cũ
      }
      if (!mounted) return;
    }
    _inWeb = true;
    try {
      await ref.read(vnpayLauncherProvider)(context, p);
    } finally {
      _inWeb = false;
    }
    if (mounted) _startPolling(); // về từ Return URL hay Back đều chờ kết quả, không hủy đơn
  }

  void _startPolling() {
    if (_polling) return;
    setState(() {
      _checksLeft = VnpayPaymentScreen.pollChecks;
      _waitedOut = false;
      _notice = null;
    });
    _poll();
  }

  /// Mỗi lần chờ request trước xong mới hẹn lần sau → không có hai request poll song song.
  Future<void> _poll() async {
    _timer = null;
    final s = await _check();
    if (!mounted) return;
    _checksLeft--;
    // Dừng khi có kết quả cuối, khi lỗi (429, mất mạng) hoặc hết 30 giây.
    if (s == null || !s.awaitingPayment || _checksLeft <= 0) {
      setState(() {
        _waitedOut = s != null && s.awaitingPayment;
        _checksLeft = 0;
      });
      return;
    }
    _timer = Timer(VnpayPaymentScreen.pollEvery, _poll);
  }

  Future<void> _checkAgain() async {
    if (_busy || _polling) return;
    setState(() {
      _busy = true;
      _notice = null;
    });
    await _check();
    if (mounted) setState(() => _busy = false);
  }

  bool get _canContinue => _payment != null && _payment!.usableAt(DateTime.now());

  Future<void> _continue() async {
    if (_busy || _polling) return;
    setState(() {
      _busy = true;
      _notice = null;
    });
    final s = await _check();
    if (!mounted) return;
    setState(() => _busy = false);
    final p = _payment;
    if (s != null && s.awaitingPayment && p != null && p.usableAt(DateTime.now()) && _live(await _origin)) await _open(p);
  }

  Future<bool> _confirm(String title, String body) async =>
      await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(title),
          content: Text(body),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(CheckoutStrings.keep.of(ctx))),
            FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(CheckoutStrings.confirm.of(ctx))),
          ],
        ),
      ) ??
      false;

  Future<void> _payAgain() async {
    if (await _confirm(CheckoutStrings.payAgainTitle.of(context), CheckoutStrings.payAgainBody.of(context)) && mounted) await _pay();
  }

  Future<void> _cancel() async {
    if (_busy || _polling) return;
    if (!await _confirm(CheckoutStrings.cancelTitle.of(context), CheckoutStrings.cancelBody.of(context)) || !mounted) return;
    setState(() {
      _busy = true;
      _notice = null;
    });
    Tr? error;
    final t = await _origin;
    CriticalOperation? op;
    try {
      // Hủy đơn là thao tác quan trọng; kết quả chưa rõ → đọc lại trạng thái ngay dưới (không gửi lại).
      op = _op = ref.read(sessionCoordinatorProvider).operations.begin(vnpayCancelOperation, t, key: '$_orderId');
      await _repo.cancelVnpay(_orderId, ticket: op.ticket);
      op.succeeded();
    } on OperationRefusedException {
      // đang đổi phiên / vé cũ: chưa gửi gì
    } catch (e) {
      final status = e is ApiException ? e.statusCode : null;
      op?.failed(confirmedRejection: status == 409 || status == 422);
      if (!_changed(e)) error = _messageOf(e);
    }
    await _check(); // kể cả khi hủy lỗi (vd. vừa thanh toán xong): hiện đúng trạng thái backend
    if (!mounted) return;
    setState(() {
      _busy = false;
      _notice = error ?? _notice;
    });
  }

  void _exit() {
    if (_exited) return;
    _exited = true;
    if (!widget.fromDetail) {
      context.go(AppRoutes.home);
    } else if (context.canPop()) {
      context.pop();
    } else {
      context.go(OrderRoutes.detail(_orderId)); // không còn trang dưới (hiếm): vẫn về đúng đơn
    }
  }

  /// Chỉ khi mở từ checkout và đã có kết quả: go (thay cả stack) như màn kết quả COD → Back từ chi tiết về đúng tab.
  /// Chỉ điều hướng, không gọi API; dùng chung cờ [_exited] với [_exit].
  void _viewOrder(String orderStatus) {
    if (_exited) return;
    _exited = true;
    final tab = OrderTab.ofStatus(orderStatus);
    final path = OrderRoutes.detail(_orderId);
    context.go(tab == null ? path : '$path?tab=${tab.query}');
  }

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final s = _state;
    final working = _busy || _polling;
    final done = s != null && !s.awaitingPayment;
    final expiresAt = _payment?.expiresAt ?? widget.order.reservedUntil;

    // Icon trạng thái lỗi/cảnh báo giữ tomato: icon ≥ 3:1 trên nền sáng và tối.
    final (IconData icon, Color color, String title, String? body) = switch (s) {
      PaymentState(refundPending: true) => (
        Icons.info_outline,
        AppColors.tomato,
        CheckoutStrings.refundTitle.of(context),
        CheckoutStrings.refundBody.of(context),
      ),
      PaymentState(paymentStatus: 'paid') => (Icons.check_circle, scheme.primary, CheckoutStrings.paidTitle.of(context), null),
      PaymentState(orderStatus: 'payment_failed') => (
        Icons.error_outline,
        AppColors.tomato,
        CheckoutStrings.failedTitle.of(context),
        CheckoutStrings.failedBody.of(context),
      ),
      PaymentState(orderStatus: 'cancelled') => (
        Icons.cancel_outlined,
        scheme.onSurfaceVariant,
        CheckoutStrings.cancelledTitle.of(context),
        null,
      ),
      PaymentState p when !p.awaitingPayment => (
        Icons.info_outline,
        scheme.onSurfaceVariant,
        CheckoutStrings.paymentStatusLabel(p.paymentStatus).of(context),
        null,
      ),
      _ when _waitedOut => (
        Icons.hourglass_empty,
        AppColors.tomato,
        CheckoutStrings.noResultTitle.of(context),
        CheckoutStrings.noResultBody.of(context),
      ),
      _ => (Icons.account_balance_wallet_outlined, scheme.onSurfaceVariant, CheckoutStrings.vnpayTitle.of(context), null),
    };

    Widget row(String label, String value, {TextStyle? style}) => Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: AppSpacing.sm,
        children: [
          // Như màn kết quả: hai cột tỉ lệ cố định để giá trị luôn canh mép phải.
          Expanded(flex: 2, child: Text(label, style: text.bodyMedium?.copyWith(color: scheme.onSurfaceVariant))),
          Expanded(flex: 3, child: Text(value, textAlign: TextAlign.end, style: style ?? text.bodyMedium)),
        ],
      ),
    );

    return PopScope(
      canPop: false,
      // Rời màn khi chưa có kết quả không hủy đơn; đơn vẫn chờ thanh toán đến hết giờ giữ hàng.
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _exit();
      },
      child: Scaffold(
        appBar: AppBar(title: Text(CheckoutStrings.vnpayTitle.of(context)), automaticallyImplyLeading: false),
        body: ListView(
          padding: const EdgeInsets.all(AppSpacing.screen),
          children: [
            if (working && !done)
              const Center(child: CircularProgressIndicator())
            else
              Icon(icon, size: 64, color: color),
            const SizedBox(height: AppSpacing.md),
            Text(
              working && !done ? (_polling ? CheckoutStrings.waiting.of(context) : CheckoutStrings.opening.of(context)) : title,
              style: text.titleMedium,
              textAlign: TextAlign.center,
            ),
            if (body != null && !(working && !done)) ...[
              const SizedBox(height: AppSpacing.sm),
              Text(body, style: text.bodyMedium, textAlign: TextAlign.center),
            ],
            if (_notice != null) ...[
              const SizedBox(height: AppSpacing.sm),
              Text(_notice!.of(context), style: text.bodyMedium?.copyWith(color: scheme.error), textAlign: TextAlign.center),
            ],
            const SizedBox(height: AppSpacing.lg),
            Card(
              margin: EdgeInsets.zero,
              child: Padding(
                padding: const EdgeInsets.all(AppSpacing.screen),
                child: Column(
                  children: [
                    row(CheckoutStrings.orderCode.of(context), widget.order.code, style: text.titleSmall),
                    row(
                      CheckoutStrings.paymentStatus.of(context),
                      CheckoutStrings.paymentStatusLabel(s?.paymentStatus ?? widget.order.paymentStatus).of(context),
                    ),
                    row(CheckoutStrings.total.of(context), formatVnd(widget.order.total), style: AppTextStyles.price(size: 18, color: scheme.secondary)),
                    if (!done && expiresAt != null)
                      Text(CheckoutStrings.holdUntil(expiresAt).of(context), style: text.bodySmall),
                  ],
                ),
              ),
            ),
            const SizedBox(height: AppSpacing.lg),
            // Chỉ hiện nút hợp lệ với trạng thái hiện tại.
            if (done)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: AppSpacing.sm,
                children: [
                  if (!widget.fromDetail && _orderId > 0)
                    OutlinedButton(onPressed: () => _viewOrder(s.orderStatus), child: Text(OrderStrings.viewOrder.of(context))),
                  FilledButton(
                    onPressed: _exit,
                    child: Text(widget.fromDetail ? OrderStrings.backToDetail.of(context) : CheckoutStrings.backHome.of(context)),
                  ),
                ],
              )
            else if (!working)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: AppSpacing.sm,
                children: [
                  if (_canContinue && s != null)
                    FilledButton(onPressed: _continue, child: Text(CheckoutStrings.continuePay.of(context))),
                  OutlinedButton(onPressed: _checkAgain, child: Text(CheckoutStrings.checkAgain.of(context))),
                  if (!_blocked && s != null)
                    OutlinedButton(onPressed: _payAgain, child: Text(CheckoutStrings.payAgain.of(context))),
                  if (s != null)
                    TextButton(
                      onPressed: _cancel,
                      style: TextButton.styleFrom(foregroundColor: scheme.error),
                      child: Text(CheckoutStrings.cancelOrder.of(context)),
                    ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}
