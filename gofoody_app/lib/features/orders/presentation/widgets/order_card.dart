import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../../core/theme/app_theme.dart';
import '../../../../core/utils/money.dart';
import '../../../catalog/presentation/widgets/product_image.dart';
import '../../data/order_summary.dart';
import '../../orders_strings.dart';

final _time = DateFormat('dd/MM/yyyy HH:mm');

/// Thẻ một đơn trong danh sách. Chạm thẻ mở chi tiết.
class OrderCard extends StatelessWidget {
  const OrderCard({super.key, required this.order});

  final OrderSummary order;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      // TalkBack đọc cả thẻ một lần như một nút: mã, trạng thái, số món, giờ, tổng tiền.
      child: MergeSemantics(
        child: Semantics(
          button: true,
          child: InkWell(
            // push (không go): giữ màn danh sách bên dưới → Back về đúng tab, không tải lại.
            onTap: () => context.push(OrderRoutes.detail(order.id)),
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  // Ảnh minh họa món đầu, không mang thông tin riêng → không đọc.
                  ExcludeSemantics(
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(AppRadius.field),
                      child: SizedBox.square(dimension: 64, child: ProductImage(url: order.firstItemImage)),
                    ),
                  ),
                  const SizedBox(width: AppSpacing.md),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Wrap(
                          spacing: AppSpacing.sm,
                          runSpacing: AppSpacing.xs,
                          crossAxisAlignment: WrapCrossAlignment.center,
                          children: [
                            Text(order.code, style: text.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                            OrderStatusChip(status: order.status, label: order.statusLabel),
                          ],
                        ),
                        const SizedBox(height: AppSpacing.xs),
                        Text(OrderStrings.itemCount(order.itemCount).of(context), style: text.bodySmall),
                        Text(_time.format(order.createdAt.toLocal()), style: text.bodySmall),
                        const SizedBox(height: AppSpacing.xs),
                        Text(formatVnd(order.total),
                            style: AppTextStyles.price(size: 15, color: Theme.of(context).colorScheme.secondary)),
                        if (order.showsCountdown) ...[
                          const SizedBox(height: AppSpacing.xs),
                          ReservationCountdown(until: order.reservedUntil!),
                        ],
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Badge trạng thái đơn, dùng chung cho thẻ danh sách và chi tiết:
/// vàng = chờ, xanh = đang xử lý/giao/xong, đỏ = thất bại/hủy. Luôn kèm nhãn chữ, không chỉ dựa vào màu.
/// Vàng nhạt riêng, không dùng [AppColors.tag] vì token đó chỉ dành cho thẻ giá và OTP.
class OrderStatusChip extends StatelessWidget {
  const OrderStatusChip({super.key, required this.status, required this.label});

  final String status;
  final String label;

  /// (nền, chữ) theo [StatusColors] của chế độ hiện tại; trạng thái lạ → xám trung tính.
  static (Color, Color) colorsOf(String status, [StatusColors c = StatusColors.light]) => switch (status) {
        'pending_payment' || 'pending_confirmation' || 'redelivery_requested' => (c.warnBg, c.warnFg),
        'payment_failed' || 'delivery_failed' || 'cancelled' => (c.dangerBg, c.dangerFg),
        'confirmed' ||
        'preparing' ||
        'ready_for_delivery' ||
        'assigned_to_shipper' ||
        'shipper_received' ||
        'delivering' ||
        'delivered' ||
        'completed' =>
          (c.successBg, c.successFg),
        _ => (c.neutralBg, c.neutralFg),
      };

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = colorsOf(status, StatusColors.of(context));
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm, vertical: 2),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(AppRadius.badge)),
      child: Text(label, style: Theme.of(context).textTheme.labelMedium?.copyWith(color: fg)),
    );
  }
}

/// "Còn mm:ss để thanh toán", chỉ hiển thị (không gọi API); hết hạn thì dừng timer.
/// Giờ máy lệch với server thì số hiển thị lệch theo; backend vẫn là nơi quyết định hết hạn.
class ReservationCountdown extends StatefulWidget {
  const ReservationCountdown({super.key, required this.until, this.now = DateTime.now});

  final DateTime until;
  final DateTime Function() now; // test truyền đồng hồ giả

  @override
  State<ReservationCountdown> createState() => _ReservationCountdownState();
}

class _ReservationCountdownState extends State<ReservationCountdown> {
  Timer? _timer;
  late int _seconds = _left();

  int _left() => widget.until.difference(widget.now()).inSeconds;

  @override
  void initState() {
    super.initState();
    _start();
  }

  // Hủy timer cũ trước, nên không bao giờ có hai timer cùng chạy.
  void _start() {
    _timer?.cancel();
    _timer = null;
    if (_seconds > 0) {
      _timer = Timer.periodic(const Duration(seconds: 1), (_) {
        setState(() => _seconds = _left());
        if (_seconds <= 0) _timer?.cancel();
      });
    }
  }

  @override
  void didUpdateWidget(ReservationCountdown old) {
    super.didUpdateWidget(old);
    if (old.until != widget.until) {
      _seconds = _left();
      _start();
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final style =
        Theme.of(context).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.error, fontWeight: FontWeight.w600);
    if (_seconds <= 0) return Text(OrderStrings.reservationExpired.of(context), style: style);
    String two(int n) => n.toString().padLeft(2, '0');
    return Text(OrderStrings.timeLeft('${two(_seconds ~/ 60)}:${two(_seconds % 60)}').of(context), style: style);
  }
}
