import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../core/widgets/state_views.dart';
import '../../orders/presentation/order_detail_screen.dart' show dialPhone, dialablePhonePattern;
import '../../orders/presentation/widgets/detail_section.dart';
import '../../orders/presentation/widgets/order_card.dart' show OrderStatusChip;
import '../../orders/presentation/widgets/order_timeline.dart';
import '../application/shipper_orders_controller.dart';
import '../data/shipper_order.dart';
import '../data/shipper_repository.dart';
import '../shipper_strings.dart';
import 'shipper_cash_collection.dart';
import 'shipper_fail_dialog.dart';
import 'shipper_otp_sheet.dart';

// Cùng quy tắc với màn chi tiết đơn khách: id sai dạng → không gọi API.
final _idPattern = RegExp(r'^[1-9][0-9]{0,17}$');

/// Loại thao tác giao hàng (nhận hàng, bắt đầu giao, OTP/COD, báo thất bại); key = id đơn.
const shipperActionOperation = 'shipper.action';

/// `/shipper/orders/:id`: thông tin giao + nút Lấy hàng / Bắt đầu giao theo cờ `actions` của backend.
class ShipperOrderDetailScreen extends StatelessWidget {
  const ShipperOrderDetailScreen({super.key, required this.rawId});

  /// `:id` trên URL, chưa kiểm tra.
  final String rawId;

  @override
  Widget build(BuildContext context) {
    final id = _idPattern.hasMatch(rawId) ? int.parse(rawId) : null;
    return Scaffold(
      appBar: AppBar(title: const Text(ShipperStrings.detailTitle)),
      // AppBar đã chừa phần trên; SafeArea giữ nút và nội dung cuối khỏi thanh điều hướng/tai thỏ.
      body: SafeArea(top: false, child: id == null ? const _NotFound() : _Body(key: ValueKey(id), id: id)),
    );
  }
}

class _NotFound extends StatelessWidget {
  const _NotFound();

  @override
  Widget build(BuildContext context) => EmptyView(
        title: ShipperStrings.notFound,
        message: ShipperStrings.notFoundHint,
        icon: Icons.receipt_long_outlined,
        actionLabel: ShipperStrings.backToList,
        onAction: () => context.go(ShipperRoutes.home),
      );
}

class _Body extends ConsumerStatefulWidget {
  const _Body({super.key, required this.id});

  final int id;

  @override
  ConsumerState<_Body> createState() => _BodyState();
}

class _BodyState extends ConsumerState<_Body> {
  // Một POST tại một thời điểm: chạm lặp hoặc chạm nút khác khi đang chờ đều bị bỏ qua.
  bool _busy = false;

  /// Gửi một POST chuyển trạng thái (null = người dùng hủy). Không gửi lại khi lỗi; kết quả không chắc chắn → GET để xác minh.
  /// Thao tác thuộc phiên lúc bấm ([t] gửi kèm POST). Kết quả về khi phiên đã đổi → không apply/GET
  /// xác minh/invalidate/báo ở phiên mới.
  /// Vé của phiên lúc màn dựng các nút (cùng thế hệ với dữ liệu đơn đang hiện), không phải vé lúc bấm.
  SessionTicket? _origin;

  @override
  void initState() {
    super.initState();
    ref.listenManual(shipperOrderDetailProvider(widget.id), (_, v) => _resume(v), fireImmediately: true);
  }

  /// Mở lại màn (hoặc kéo tải lại) khi thao tác của đơn này, cùng phiên, còn chưa rõ → dùng chính GET chi
  /// tiết vừa tải để đối soát tiếp, cùng quy tắc với [_run]: trạng thái khác lúc bấm hoặc 404 → reconciled; trạng thái
  /// cũ → vẫn uncertain. Không tự gửi lại POST.
  void _resume(AsyncValue<ShipperOrderDetail> v) {
    if (_busy || v.isLoading) return; // đang tự đối soát trong [_run] / chưa có kết quả mới
    final session = ref.read(sessionCoordinatorProvider);
    final op = session.operations.find(shipperActionOperation, session.captureTicket(), key: '${widget.id}');
    if (op == null || op.phase != OperationPhase.uncertain) return;
    final e = v.error;
    final gone = e is ApiException && e.statusCode == 404;
    if (gone || (v.hasValue && op.context != null && v.value!.status != op.context)) op.reconciled();
  }

  Future<void> _run(Future<ShipperActionResult?> Function(ShipperRepository repo, SessionTicket t) post) async {
    final container = ProviderScope.containerOf(context, listen: false);
    final session = container.read(sessionCoordinatorProvider);
    final t = _origin;
    if (_busy || t == null || !session.isCurrent(t)) return; // nút dựng ở phiên cũ: không gửi bằng phiên mới
    // Thao tác giao hàng của đúng đơn + phiên, đăng ký TRƯỚC khi gửi (đổi/thêm tài khoản bị chặn tới khi kết
    // thúc an toàn). Không tự gửi lại; kết quả chưa rõ → đối soát bằng GET chi tiết có sẵn. Registry không giữ OTP.
    final CriticalOperation op;
    try {
      op = session.operations.begin(shipperActionOperation, t, key: '${widget.id}');
    } on OperationRefusedException {
      return; // đang đổi phiên / thao tác khác của đơn này đang gửi
    }
    setState(() => _busy = true);
    final messenger = ScaffoldMessenger.of(context);
    final provider = shipperOrderDetailProvider(widget.id);
    void unlock() {
      if (mounted) setState(() => _busy = false);
    }

    // Đối soát (review A): GET thành công một mình KHÔNG chứng minh POST đã xử lý xong (GET không khóa, POST có thể
    // commit muộn). Rõ khi: trạng thái đơn đã đổi so với lúc bấm (mọi hành động đều `lockForUpdate` + kiểm trạng thái →
    // POST muộn cùng hành động bị 409, không áp dụng lần hai), hoặc 404 (`visibleTo()->findOrFail` trong transaction:
    // đơn không còn của shipper này, POST nào tới sau cũng 404). Trạng thái cũ → vẫn chưa rõ. Ném lại lỗi GET.
    // Trạng thái lúc bấm LẦN ĐẦU giữ trong op.context → mở lại màn vẫn đối soát tiếp được (xem [_resume]).
    final before = (op.context ??= container.read(provider).value?.status) as String?;
    Future<void> reconcile() async {
      op.reconciling();
      try {
        final after = await container.refresh(provider.future);
        before != null && after.status != before ? op.reconciled() : op.stillUncertain();
      } catch (e) {
        e is ApiException && e.statusCode == 404 ? op.reconciled() : op.stillUncertain();
        rethrow;
      }
    }

    String message;
    try {
      final r = await post(container.read(shipperRepositoryProvider), op.ticket);
      if (r == null) {
        // Hủy trước khi gửi → cancelled. Sheet OTP/dialog đã gửi rồi mới đóng → chưa rõ: đối soát im lặng.
        op.cancel();
        if (op.phase.open && session.isCurrent(t)) await reconcile().catchError((_) {});
        return unlock();
      }
      op.succeeded();
      if (!session.isCurrent(t)) return unlock();
      container.read(provider.notifier).apply(r.order);
      message = r.message;
    } catch (e) {
      final status = e is ApiException ? e.statusCode : null;
      // 409 sai trạng thái / 422 dữ liệu (OTP sai…) = server đã trả lời từ chối. Còn lại (404, 5xx, mạng…) → đối soát.
      op.failed(confirmedRejection: status == 409 || status == 422);
      if ((e is ApiException && e.code == ApiException.sessionChanged) || !session.isCurrent(t)) return unlock();
      // 4xx: backend đã từ chối (409 sai trạng thái, 404 không còn phân công…). Còn lại có thể đã xử lý.
      final rejected = e is ApiException && e.statusCode != null && e.statusCode! >= 400 && e.statusCode! < 500;
      message = rejected ? e.messageIn('vi') : ShipperStrings.uncertain;
      try {
        await reconcile();
      } catch (reloadError) {
        // Lỗi GET đã hiện qua ErrorView (nút Thử lại). 404 = đã tải được kết quả "không còn đơn" → màn NotFound, giữ câu `uncertain`.
        final notFound = reloadError is ApiException && reloadError.statusCode == 404;
        if (!rejected && !notFound) message = ShipperStrings.uncertainNotReloaded;
      }
    }
    if (!session.isCurrent(t)) return unlock(); // phiên đổi trong lúc GET xác minh
    container.invalidate(shipperOrdersProvider);
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    final provider = shipperOrderDetailProvider(widget.id);
    ref.watch(sessionContextProvider.select((s) => s.generation)); // dựng lại (và đổi vé) khi phiên đổi
    _origin = ref.read(sessionCoordinatorProvider).captureTicket();
    Widget fill(Widget child) => SliverFillRemaining(hasScrollBody: false, child: child);
    return RefreshIndicator(
      // Lỗi đã hiện qua state; không để Future ném ra ngoài.
      onRefresh: () => ref.refresh(provider.future).then<void>((_) {}, onError: (_) {}),
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          ref.watch(provider).when(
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

  List<Widget> _sections(ShipperOrderDetail d) {
    final s = d.shipping;
    final km = s.distanceKm;
    final a = d.actions;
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
        // Trạng thái tiền mặt hiện một lần ở đây, cạnh nút thao tác; khối Thanh toán chỉ còn phương thức + tổng.
        ShipperCashCollectionView(cash: d.cash, large: true),
        // Backend quyết định nút nào hiện; app không tự suy từ status.
        if (a.canPickUp)
          _ActionButton(
            label: ShipperStrings.pickUp,
            icon: Icons.inventory_2_outlined,
            busy: _busy,
            onPressed: () => _run((repo, t) => repo.pickUp(d.id, ticket: t)),
          ),
        if (a.canStart)
          _ActionButton(
            label: ShipperStrings.startDelivery,
            icon: Icons.delivery_dining_outlined,
            busy: _busy,
            onPressed: () => _run((repo, t) => repo.startDelivery(d.id, ticket: t)),
          ),
        // Trạng thái sau khi đúng mã (completed, COD đã thu) lấy từ chi tiết backend trả về, app không tự gán.
        if (a.canVerifyOtp)
          _ActionButton(
            label: ShipperStrings.enterOtp,
            icon: Icons.pin_outlined,
            busy: _busy,
            onPressed: () => _run(
                (repo, t) => showShipperOtpSheet(context, verify: (otp) => repo.verifyOtp(d.id, otp, ticket: t))),
          ),
        if (a.canFail)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.sm),
            child: OutlinedButton.icon(
              // Viền/chữ đỏ theo chế độ: dangerFg sáng = cancelRed (6,5:1), tối #FF8A7A; khi tắt dùng viền mờ của M3.
              style: OutlinedButton.styleFrom(
                foregroundColor: StatusColors.of(context).dangerFg,
                side: BorderSide(
                  color: _busy
                      ? Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.12)
                      : StatusColors.of(context).dangerFg,
                ),
                minimumSize: const Size.fromHeight(48),
              ),
              onPressed: _busy
                  ? null
                  : () => _run((repo, t) => showShipperFailDialog(
                        context,
                        code: d.code,
                        submit: (reason, note) => repo.fail(d.id, reason, note, ticket: t),
                      )),
              icon: const Icon(Icons.report_problem_outlined),
              label: const Text(ShipperStrings.failButton),
            ),
          ),
      ]),
      DetailSection(title: ShipperStrings.receiver, children: [
        _ReceiverRow(name: s.receiverName, phone: s.receiverPhone),
        Text(s.address),
        if (s.addressNote != null) MutedText(s.addressNote!),
        if (km != null) MutedText(ShipperStrings.distance(km)),
        if (d.note != null) MutedText(ShipperStrings.orderNoteLine(d.note!)),
      ]),
      DetailSection(title: ShipperStrings.items, children: [
        for (final i in d.items) Text(ShipperStrings.itemLine(i.quantity, i.name, i.unit)),
      ]),
      DetailSection(title: ShipperStrings.money, children: [
        _Line(ShipperStrings.paymentMethod, ShipperStrings.paymentMethodLabel(d.paymentMethod)),
        _Line(ShipperStrings.total, formatVnd(d.total)),
      ]),
      DetailSection(title: ShipperStrings.timeline, children: [OrderTimeline(entries: d.timeline)]),
    ];
  }
}

class _ActionButton extends StatelessWidget {
  const _ActionButton({required this.label, required this.icon, required this.busy, required this.onPressed});

  final String label;
  final IconData icon;
  final bool busy;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: AppSpacing.sm),
        child: FilledButton.icon(
          style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          onPressed: busy ? null : onPressed,
          icon: busy
              // Nhãn nút vẫn giữ; trình đọc màn hình nghe thêm "Đang xử lý" (nút đã tắt, không thêm hành động).
              ? const SizedBox.square(
                  dimension: 18,
                  child: CircularProgressIndicator(strokeWidth: 2, semanticsLabel: ShipperStrings.processing),
                )
              : Icon(icon),
          label: Text(label),
        ),
      );
}

/// Tên + số người nhận; nút Gọi chỉ khi số hợp lệ, mở app gọi điện với số sẵn (không tự gọi).
class _ReceiverRow extends ConsumerWidget {
  const _ReceiverRow({required this.name, required this.phone});

  final String name;
  final String phone;

  Future<void> _call(BuildContext context, WidgetRef ref, String phone) =>
      dialPhone(ref, ScaffoldMessenger.of(context), phone, ShipperStrings.callFailed);

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final p = phone.trim();
    // Row + Expanded để nút Gọi luôn sát mép phải (Wrap spaceBetween không giãn khi vừa một hàng).
    return Row(
      spacing: AppSpacing.sm,
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(name, style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
              if (p.isNotEmpty) MutedText(p),
            ],
          ),
        ),
        if (dialablePhonePattern.hasMatch(p))
          OutlinedButton.icon(
            onPressed: () => _call(context, ref, p),
            icon: const Icon(Icons.call_outlined),
            label: Semantics(
              label: ShipperStrings.callHint(name),
              excludeSemantics: true,
              child: const Text(ShipperStrings.call),
            ),
          ),
      ],
    );
  }
}

class _Line extends StatelessWidget {
  const _Line(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    // Nhãn trái, giá trị căn phải; giá trị dài tự xuống dòng ở cột phải, không cắt chữ.
    return MergeSemantics(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: AppSpacing.sm,
        children: [
          Text(label, style: text.bodyMedium),
          Expanded(child: Text(value, style: text.bodyMedium, textAlign: TextAlign.end)),
        ],
      ),
    );
  }
}
