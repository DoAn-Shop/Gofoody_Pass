import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:gal/gal.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/router/app_router.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../core/widgets/app_snack_bar.dart';
import '../../orders/application/order_list_controller.dart';
import '../../orders/data/order_summary.dart';
import '../../orders/orders_strings.dart';
import '../../orders/presentation/widgets/order_card.dart' show OrderStatusChip;
import '../checkout_strings.dart';
import '../data/checkout_repository.dart';
import '../data/order_models.dart';
import 'order_success_view.dart';
import 'sepay_qr_image.dart';

class SepayPaymentScreen extends ConsumerStatefulWidget {
  const SepayPaymentScreen({super.key, required this.order, this.fromDetail = false});
  final PlacedOrder order;
  final bool fromDetail;

  @override
  ConsumerState<SepayPaymentScreen> createState() => _SepayPaymentScreenState();
}

class _SepayPaymentScreenState extends ConsumerState<SepayPaymentScreen> with WidgetsBindingObserver {
  late final Future<SessionTicket> _origin;
  Timer? _timer;
  var _elapsed = Stopwatch(); // tính từ trước request của _payment hiện tại
  SepayPayment? _payment;
  PaymentState? _status;
  bool _busy = false;
  bool _saving = false; // đang lưu ảnh QR
  ApiException? _error;
  // Vừa từ nền quay lại app: bộ đếm máy có thể đã dừng khi máy ngủ, chưa đồng bộ lại giờ thì chưa cho chuyển tiền.
  // Đếm số lần để request gửi trước khi máy ngủ không bị tính là đã đồng bộ.
  int _resumes = 0;
  int _syncedResumes = 0;
  bool _background = false; // đã qua hidden/paused; chỉ mất focus (thanh thông báo) thì không tính
  bool get _resync => _syncedResumes != _resumes;
  bool get _needsCode => !_expired && (_payment == null || _resync);
  bool _expired = false;
  bool _active = true;
  int get _seconds => (_payment?.remainingSeconds ?? 0) - _elapsed.elapsed.inSeconds;
  bool get _done => _status?.awaitingPayment == false;
  bool get _codeExpired => _expired || (_payment != null && _seconds <= 0);
  bool _live(SessionTicket ticket) => mounted && ref.read(sessionCoordinatorProvider).isCurrent(ticket);

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
    WidgetsBinding.instance.addPostFrameCallback((_) => _refresh());
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (!_active || _done || ModalRoute.of(context)?.isCurrent != true) return;
      if (_payment != null) setState(() {});
      // Cần gọi create thì giãn 10 giây: backend chỉ cho 10 lần/phút.
      if (timer.tick % (_needsCode ? 10 : 5) == 0) _refresh();
    });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _active = state == AppLifecycleState.resumed;
    if (state == AppLifecycleState.hidden || state == AppLifecycleState.paused) _background = true;
    if (!_active || _done) return;
    final returned = _background;
    _background = false;
    if (returned) _resumes++;
    // Chỉ lấy lại focus mà đang thiếu mã thì để bộ đếm 10 giây lo, tránh gọi create dồn dập.
    if (returned || !_needsCode) _refresh();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _refresh() async {
    if (!mounted || _busy || _done) return;
    setState(() => _busy = true);
    final ticket = await _origin;
    if (!_live(ticket)) return;
    final repo = ref.read(checkoutRepositoryProvider);
    try {
      final state = await repo.paymentStatus(widget.order.id, ticket: ticket);
      if (!_live(ticket)) return;
      _status = state;
      if (_done) {
        _timer?.cancel();
        ref.invalidate(orderListProvider);
      } else if (_needsCode) {
        // Chỉ thay đồng hồ khi có dữ liệu mới, nếu không lần đồng bộ lỗi sẽ cho khách thêm giờ không có thật.
        final elapsed = Stopwatch()..start();
        final resumes = _resumes;
        final payment = await repo.createSepay(widget.order, ticket: ticket);
        if (!_live(ticket)) return;
        _payment = payment;
        _elapsed = elapsed;
        _syncedResumes = resumes;
      }
      _error = null;
    } on ApiException catch (e) {
      // Đơn còn chờ nhưng backend không cấp mã nữa: hết giờ giữ hàng. Ẩn QR và tiếp tục chờ kết quả cuối.
      if (!_live(ticket)) return;
      if (e.code == 'PAYMENT_NOT_ALLOWED') {
        _expired = true;
        _error = null;
      } else {
        _error = e;
      }
    } catch (_) {
      if (_live(ticket)) _error = ApiException.parse();
    } finally {
      if (_live(ticket)) setState(() => _busy = false);
    }
  }

  Future<void> _copy(String value) async {
    await Clipboard.setData(ClipboardData(text: value));
    if (!mounted) return;
    ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(CheckoutStrings.sepayCopied.of(context))));
  }

  Future<void> _saveQr(SepayPayment p) async {
    if (_saving) return;
    setState(() => _saving = true);
    var message = CheckoutStrings.sepaySaved;
    try {
      final png = await sepayQrPng(p, orderCode: widget.order.code, language: AppLanguage.of(context));
      await Gal.putImageBytes(png, name: 'GoFoody_${widget.order.code}');
    } on GalException catch (e) {
      message = switch (e.type) {
        GalExceptionType.permissionDenied => CheckoutStrings.sepaySaveDenied,
        GalExceptionType.notEnoughSpace => CheckoutStrings.sepaySaveFull,
        _ => CheckoutStrings.sepaySaveFailed,
      };
    } catch (_) {
      message = CheckoutStrings.sepaySaveFailed;
    }
    if (!mounted) return;
    setState(() => _saving = false);
    // Đơn đã trả hoặc mã hết hạn trong lúc lưu: không mời khách chuyển tiền nữa.
    if (_done || _codeExpired) return;
    ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(message.of(context))));
  }

  void _detail() {
    if (widget.fromDetail && context.canPop()) {
      context.pop();
    } else {
      context.go(OrderRoutes.detail(widget.order.id));
    }
  }

  @override
  Widget build(BuildContext context) {
    final p = _payment;
    final seconds = _seconds;
    final expired = _codeExpired;
    final showCode = p != null && !_done && !expired && !_resync;
    final error = _done ? null : _error;
    final refund = _status?.refundPending == true;
    final paid = !refund && _status?.paymentStatus == 'paid';
    // Đơn hết hạn hoặc bị hủy vẫn báo: tiền của khách chưa được hoàn. Đã trả hoặc backend trả null thì thôi.
    final mismatch = _status?.paymentStatus == 'paid' ? null : _status?.mismatchedAmount;
    final time = '${seconds ~/ 60}:${(seconds % 60).toString().padLeft(2, '0')}';
    final screen = Scaffold(
      backgroundColor: herbPageColor(context),
      appBar: herbAppBar(
        context,
        title: CheckoutStrings.sepayTitle.of(context),
        actions: [
          if (showCode)
            Padding(
              padding: const EdgeInsets.only(left: AppSpacing.sm, right: AppSpacing.screen),
              child: Row(
                spacing: AppSpacing.xs,
                children: [
                  const Icon(Icons.schedule, size: 18),
                  Text(
                    time,
                    key: const Key('sepay-left'),
                    semanticsLabel: CheckoutStrings.sepayLeft(time).of(context),
                    style: AppTextStyles.price(size: 16, color: AppColors.paper),
                  ),
                ],
              ),
            ),
        ],
      ),
      body: paid ? _success() : _pending(p, showCode: showCode, expired: expired, refund: refund, mismatch: mismatch, error: error),
    );
    // Đã trả xong thì không lùi về giỏ vừa đặt, giống màn COD; mở từ chi tiết đơn thì về chi tiết.
    return PopScope(
      canPop: !paid,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        widget.fromDetail ? _detail() : context.go(AppRoutes.home);
      },
      child: screen,
    );
  }

  Widget _success() {
    final status = _status!;
    final paidAt = status.paidAt;
    final waitingShop = status.orderStatus == 'pending_confirmation';
    final label = waitingShop ? CheckoutStrings.pendingConfirmation : OrderTab.ofStatus(status.orderStatus)?.label;
    return OrderSuccessView(
      title: CheckoutStrings.paidTitle.of(context),
      amount: widget.order.total,
      rows: [
        (CheckoutStrings.orderCode.of(context), Text(widget.order.code, style: Theme.of(context).textTheme.titleSmall)),
        (CheckoutStrings.paymentMethod.of(context), Text(CheckoutStrings.sepay.of(context))),
        if (paidAt != null) (CheckoutStrings.paidAt.of(context), Text(DateFormat('dd/MM/yyyy HH:mm').format(paidAt.toLocal()))),
        if (label != null)
          (
            CheckoutStrings.status.of(context),
            Align(alignment: Alignment.centerRight, child: OrderStatusChip(status: status.orderStatus, label: label.of(context))),
          ),
      ],
      note: waitingShop ? CheckoutStrings.shopWillConfirm.of(context) : null,
      actions: [
        FilledButton(onPressed: _detail, child: Text(OrderStrings.viewOrder.of(context))),
        OutlinedButton(onPressed: () => context.go(AppRoutes.home), child: Text(CheckoutStrings.continueShopping.of(context))),
      ],
    );
  }

  Widget _pending(
    SepayPayment? p, {
    required bool showCode,
    required bool expired,
    required bool refund,
    required int? mismatch,
    required ApiException? error,
  }) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final white = text.bodySmall?.copyWith(color: AppColors.paper);
    const buttonPadding = ButtonStyle(
      padding: WidgetStatePropertyAll(EdgeInsets.symmetric(horizontal: AppSpacing.sm, vertical: AppSpacing.sm)),
    );
    return SafeArea(
      top: false,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Expanded(
            child: SingleChildScrollView(
              child: HerbSection(
                // Chữ lớn hoặc số tiền dài: mã đơn xuống dòng dưới, không cắt.
                header: Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: AppSpacing.sm,
                  children: [
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Flexible(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text((_done || expired ? CheckoutStrings.total : CheckoutStrings.sepayToTransfer).of(context), style: white),
                              Text(formatVnd(widget.order.total), style: AppTextStyles.price(size: 26, color: AppColors.paper)),
                            ],
                          ),
                        ),
                        if (showCode)
                          IconButton(
                            tooltip: CheckoutStrings.sepayCopyAmount.of(context),
                            color: AppColors.paper,
                            icon: const Icon(Icons.copy_outlined),
                            onPressed: () => _copy('${p!.amount}'),
                          ),
                      ],
                    ),
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(CheckoutStrings.orderCode.of(context), style: white),
                        Text(widget.order.code, style: text.labelLarge?.copyWith(color: AppColors.paper)),
                      ],
                    ),
                  ],
                ),
                children: [
                  if (mismatch != null) _Notice.mismatch(context, received: mismatch, total: widget.order.total, canRetry: showCode),
                  if (showCode)
                    _QrCard(payment: p!, compact: mismatch != null, onCopy: _copy, onSave: _saving ? null : () => _saveQr(p))
                  else
                    _StateCard(
                      state: switch (_status) {
                        _ when refund => (Icons.hourglass_empty, CheckoutStrings.sepayRefund, CheckoutStrings.refundBody),
                        PaymentState(orderStatus: 'cancelled') => (Icons.cancel_outlined, CheckoutStrings.cancelledTitle, null),
                        _ when _done => (Icons.error_outline, CheckoutStrings.failedTitle, CheckoutStrings.failedBody),
                        _ when expired => (Icons.timer_off_outlined, CheckoutStrings.expired, CheckoutStrings.sepayStop),
                        _ when error != null => (Icons.cloud_off_outlined, CheckoutStrings.noResultTitle, null),
                        _ when p != null => (null, CheckoutStrings.sepaySyncing, null),
                        _ => (null, CheckoutStrings.sepayLoading, null),
                      },
                      error: error?.messageOf(context),
                    ),
                ],
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.xs, AppSpacing.screen, AppSpacing.sm),
            child: Column(
              spacing: AppSpacing.xs,
              children: [
                if (showCode)
                  Semantics(
                    liveRegion: true,
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      spacing: AppSpacing.sm,
                      children: [
                        Icon(
                          error == null ? Icons.circle : Icons.cloud_off_outlined,
                          size: error == null ? 10 : 18,
                          color: error == null ? scheme.primary : scheme.error,
                        ),
                        Flexible(
                          child: Text(
                            error?.messageOf(context) ?? CheckoutStrings.sepayWaiting.of(context),
                            style: text.bodySmall?.copyWith(color: error == null ? scheme.onSurface : scheme.error),
                          ),
                        ),
                      ],
                    ),
                  ),
                // IntrinsicHeight: chữ lớn làm một nút xuống dòng thì hai nút vẫn cao bằng nhau.
                IntrinsicHeight(
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: AppSpacing.sm,
                    children: [
                      if (!_done)
                        Expanded(
                          child: OutlinedButton(
                            style: buttonPadding,
                            onPressed: _busy ? null : _refresh,
                            child: Text(CheckoutStrings.checkAgain.of(context), textAlign: TextAlign.center),
                          ),
                        ),
                      Expanded(
                        child: FilledButton(
                          style: buttonPadding,
                          onPressed: _detail,
                          child: Text(OrderStrings.viewOrder.of(context), textAlign: TextAlign.center),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Thẻ mã QR và thông tin nhận tiền. [compact]: nhường chỗ cho cảnh báo lệch tiền để vẫn gọn một màn 360×640.
class _QrCard extends StatelessWidget {
  const _QrCard({required this.payment, required this.compact, required this.onCopy, required this.onSave});

  final SepayPayment payment;
  final bool compact;
  final void Function(String) onCopy;
  final VoidCallback? onSave; // null: đang lưu

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final p = payment;
    final size = compact ? 144.0 : 176.0;
    // Nền trắng cả ở bản Tối, viền trắng ≥ 4 ô (chuẩn QR; chuỗi VietQR cho mã từ 41 ô) thì máy quét mới nhận.
    final quiet = EdgeInsets.all(size / 12);
    Widget info(Tr label, String value, Tr tip, {Key? key}) => Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [Text(label.of(context), style: text.bodySmall), Text(value, key: key, style: text.titleSmall)],
              ),
            ),
            IconButton(tooltip: tip.of(context), icon: const Icon(Icons.copy_outlined), onPressed: () => onCopy(value)),
          ],
        );
    return Card(
      child: Padding(
        // Có nút lưu thì hàng đầu đã cao 48, không cần thêm lề trên.
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // Chữ lớn thì nút xuống dòng dưới, không cắt.
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: AppSpacing.sm,
                  children: [
                    Text('VietQR', style: text.titleSmall),
                    const SizedBox(height: AppSpacing.screen, child: VerticalDivider(width: 1)),
                    Flexible(child: Text(p.bank, style: text.titleSmall)),
                  ],
                ),
                TextButton.icon(
                  style: TextButton.styleFrom(
                    minimumSize: const Size.square(kMinInteractiveDimension),
                    padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm),
                  ),
                  onPressed: onSave,
                  icon: const Icon(Icons.download_outlined),
                  label: Semantics(
                    label: CheckoutStrings.sepaySaveHint.of(context),
                    excludeSemantics: true,
                    child: Text(CheckoutStrings.sepaySave.of(context)),
                  ),
                ),
              ],
            ),
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.xs),
              child: Center(
                child: QrImageView(
                  data: p.qrContent,
                  size: size,
                  padding: quiet,
                  backgroundColor: Colors.white,
                  semanticsLabel: CheckoutStrings.sepayQr.of(context),
                ),
              ),
            ),
            if (!compact)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                child: Text(CheckoutStrings.sepayExact.of(context), textAlign: TextAlign.center, style: text.bodySmall),
              ),
            Wrap(
              spacing: AppSpacing.sm,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(CheckoutStrings.sepayHolder.of(context), style: text.bodySmall),
                Text(p.accountName, style: text.titleSmall),
              ],
            ),
            info(CheckoutStrings.sepayAccount, p.account, CheckoutStrings.sepayCopyAccount),
            info(CheckoutStrings.sepayMemo, p.memo, CheckoutStrings.sepayCopy, key: const Key('sepay-memo')),
          ],
        ),
      ),
    );
  }
}

/// Thẻ cho mọi lúc không có mã để quét: đang lấy mã, đồng bộ giờ, mất mạng, hết hạn, đơn đã đóng.
class _StateCard extends StatelessWidget {
  const _StateCard({required this.state, required this.error});

  final (IconData?, Tr, Tr?) state; // icon null: đang tải
  final String? error;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final (icon, title, body) = state;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Column(
          spacing: AppSpacing.md,
          children: [
            if (icon == null) const CircularProgressIndicator() else Icon(icon, size: 56, color: scheme.onSurfaceVariant),
            Semantics(liveRegion: true, child: Text(title.of(context), textAlign: TextAlign.center, style: text.titleSmall)),
            if (body != null) Semantics(liveRegion: true, child: Text(body.of(context), textAlign: TextAlign.center, style: text.bodyMedium)),
            if (error != null)
              Semantics(
                liveRegion: true,
                child: Text(error!, textAlign: TextAlign.center, style: text.bodyMedium?.copyWith(color: scheme.error)),
              ),
          ],
        ),
      ),
    );
  }
}

/// Ô cảnh báo ngay dưới phần đầu.
class _Notice extends StatelessWidget {

  _Notice.mismatch(BuildContext context, {required int received, required int total, required bool canRetry})
      : bg = StatusColors.of(context).warnBg,
        fg = StatusColors.of(context).warnFg,
        message = CheckoutStrings.sepayMismatch(formatVnd(received)),
        action = canRetry ? CheckoutStrings.sepayRetry(formatVnd(total)) : null,
        super(key: const Key('sepay-mismatch'));

  final Color bg, fg;
  final Tr message;
  final Tr? action;

  @override
  Widget build(BuildContext context) {
    final style = Theme.of(context).textTheme.bodySmall?.copyWith(color: fg);
    return Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm, vertical: AppSpacing.xs),
        decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(AppRadius.card)),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: AppSpacing.sm,
          children: [
            Icon(Icons.warning_amber_rounded, size: 20, color: fg),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(message.of(context), style: style),
                  if (action != null) Text(action!.of(context), style: style?.copyWith(fontWeight: FontWeight.w700)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
