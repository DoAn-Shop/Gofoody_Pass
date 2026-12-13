import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/l10n/app_strings.dart';
import '../../../../core/network/api_exception.dart';
import '../../../../core/theme/app_theme.dart';
import '../../application/delivery_otp_controller.dart';
import '../../application/order_detail_controller.dart';
import '../../orders_strings.dart';

final _clock = DateFormat('HH:mm');

/// Mã nhận hàng cho khách: thẻ xanh đậm, ô số nền vàng. Chỉ đặt khi `actions.show_otp`.
/// Mã đi theo chi tiết đơn (polling 15 giây); widget chỉ đếm ngược theo giờ máy, không tự gọi API theo chu kỳ.
/// Không sao chép mã vào clipboard, không ghi log.
class OtpDisplay extends ConsumerStatefulWidget {
  const OtpDisplay({super.key, required this.orderId, this.now = DateTime.now});

  final int orderId;
  final DateTime Function() now; // test truyền đồng hồ giả

  @override
  ConsumerState<OtpDisplay> createState() => _OtpDisplayState();
}

class _OtpDisplayState extends ConsumerState<OtpDisplay> {
  Timer? _timer;
  bool _busy = false; // hộp thoại/POST đang chạy: chạm lặp không mở thêm

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  // Tối đa một timer: hẹn lần vẽ lại sau 1 giây chỉ khi còn đang đếm ngược.
  void _tickUntil(DateTime? deadline, DateTime now) {
    _timer?.cancel();
    _timer = null;
    if (deadline == null || !now.isBefore(deadline)) return;
    _timer = Timer(const Duration(seconds: 1), () {
      if (mounted) setState(() {});
    });
  }

  Future<void> _regenerate() async {
    final lang = AppLanguage.of(context); // lấy trước await
    if (_busy) return;
    setState(() => _busy = true);
    final id = widget.orderId;
    // Lấy trước khi await: đơn đổi trạng thái thì widget này có thể bị gỡ khỏi cây.
    final messenger = ScaffoldMessenger.of(context);
    final container = ProviderScope.containerOf(context, listen: false);
    final go = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        scrollable: true,
        title: Text(OrderStrings.otpRegenerateTitle.of(ctx)),
        content: Text(OrderStrings.otpRegenerateBody.of(ctx)),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(OrderStrings.otpRegenerateKeep.of(ctx))),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(OrderStrings.otpRegenerateConfirm.of(ctx))),
        ],
      ),
    );
    String? message;
    if (go == true) {
      try {
        await container.read(deliveryOtpProvider(id).notifier).regenerate();
        message = OrderStrings.otpRegenerated.ofLanguage(lang);
      } catch (e) {
        // Không rõ kết quả (mạng, timeout, không đọc được): controller đã chuyển state sang otpUnsure,
        // thẻ ẩn mã cũ và chỉ cho Kiểm tra lại (GET); không đoán kết quả, không gửi lại.
        if (e is ApiException && isDefiniteOtpError(e)) {
          switch (e.code) {
            case 'OTP_REGENERATE_LIMIT':
              message = OrderStrings.otpLimitReached.ofLanguage(lang);
              container.invalidate(deliveryOtpProvider(id)); // GET lại để hiện đúng số lượt còn lại
            case 'INVALID_TRANSITION':
              message = e.messageIn(lang);
              container.invalidate(orderDetailProvider(id)); // đơn đã đổi trạng thái: tải lại chi tiết để ẩn mã
            default:
              message = e.messageOf(context);
          }
        }
      }
    }
    if (mounted) setState(() => _busy = false);
    if (message != null) {
      messenger
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final provider = deliveryOtpProvider(widget.orderId);
    final s = ref.watch(provider);
    final now = widget.now();
    final otp = s.value;
    final e = s.error;

    var showCode = otp != null;
    var canRegenerate = true;
    String? notice;
    String? reload; // nhãn nút chỉ GET lại mã (Thử lại / Kiểm tra lại mã)
    if (e != null) {
      // Chỉ lỗi đường truyền khi GET mới giữ mã cũ; otpUnsure (POST không rõ kết quả) không có statusCode nên không vào đây.
      final transient = e is ApiException &&
          (e.code == ApiException.networkError || e.code == ApiException.timeout || (e.statusCode ?? 0) >= 500);
      final code = e is ApiException ? e.code : null;
      if (transient && otp != null) {
        notice = OrderStrings.otpStale.of(context); // giữ mã cũ (polling lỗi tạm thời), báo chưa cập nhật được
      } else {
        // Backend báo mã/đơn không còn hợp lệ, hoặc chưa biết mã nào đang hiệu lực: không hiện mã cũ như còn dùng được.
        showCode = false;
        notice = switch (code) {
          'OTP_EXPIRED' => OrderStrings.otpGone.of(context),
          'INVALID_TRANSITION' => OrderStrings.otpNotDelivering.of(context),
          otpUnsure => (e as ApiException).messageOf(context),
          _ => OrderStrings.otpLoadFailed.of(context),
        };
        canRegenerate = code == 'OTP_EXPIRED';
        reload = switch (code) {
          'OTP_EXPIRED' || 'INVALID_TRANSITION' => null,
          otpUnsure => OrderStrings.otpRecheck.of(context),
          _ => AppStrings.retry.of(context),
        };
      }
    } else if (otp == null) {
      _tickUntil(null, now);
      if (s.isLoading) return const _OtpCard(children: [_Loading()]);
      // Backend trả show_otp = false trong lúc màn còn hiện thẻ: báo thay vì biến mất; lần tải chi tiết kế tiếp sẽ gỡ thẻ.
      return _OtpCard(children: [_Notice(OrderStrings.otpNotDelivering.of(context))]);
    }

    final expired = showCode && otp!.isExpired(now);
    if (expired) notice = OrderStrings.otpExpired.of(context); // HTTP 200 nhưng đã quá expires_at
    final live = showCode && !expired;
    _tickUntil(live ? otp!.expiresAt : null, now);
    if (otp != null && otp.regenerationsLeft <= 0) canRegenerate = false;

    final white = Theme.of(context).textTheme.bodySmall?.copyWith(color: Colors.white);
    return _OtpCard(children: [
      Text(OrderStrings.otpGuide.of(context),
          textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: Colors.white)),
      if (live) ...[
        _Digits(code: otp!.otp),
        Text(OrderStrings.otpExpiresIn(_left(otp.expiresAt.difference(now)), _clock.format(otp.expiresAt.toLocal())).of(context),
            textAlign: TextAlign.center, style: white),
        if (otp.isLocked(now))
          Text(OrderStrings.otpLocked(_clock.format(otp.lockedUntil!.toLocal())).of(context), textAlign: TextAlign.center, style: white)
        // Hết khóa theo giờ máy: attempts_left (0 lúc khóa) đã cũ, chờ lần tải kế tiếp.
        else if (otp.lockedUntil != null)
          Text(OrderStrings.otpUnlocked.of(context), textAlign: TextAlign.center, style: white)
        else
          Text(OrderStrings.otpAttemptsLeft(otp.attemptsLeft).of(context), textAlign: TextAlign.center, style: white),
      ],
      if (notice != null) _Notice(notice),
      if (reload != null)
        // Đang GET lại: vòng xoay thay nút, không gửi request chồng.
        s.isLoading
            ? const _Loading()
            : OutlinedButton(
                style: OutlinedButton.styleFrom(
                  foregroundColor: Colors.white,
                  side: const BorderSide(color: Colors.white),
                  minimumSize: const Size.fromHeight(48),
                ),
                onPressed: () => ref.invalidate(provider),
                child: Text(reload),
              ),
      if (otp != null && (showCode || canRegenerate))
        Text(
          otp.regenerationsLeft > 0
              ? OrderStrings.otpRegenerationsLeft(otp.regenerationsLeft).of(context)
              : OrderStrings.otpNoRegenerations.of(context),
          textAlign: TextAlign.center,
          style: white,
        ),
      if (showCode || canRegenerate)
        OutlinedButton.icon(
          style: OutlinedButton.styleFrom(
            foregroundColor: Colors.white,
            // Mặc định M3 (onSurface 38%) trên nền herb chỉ 1,11:1 → vô hình; trắng 60% = 5,4:1, vẫn mờ hơn trạng thái bật.
            disabledForegroundColor: Colors.white.withValues(alpha: 0.6),
            side: const BorderSide(color: Colors.white),
            minimumSize: const Size.fromHeight(48),
          ),
          onPressed: canRegenerate && !_busy ? _regenerate : null,
          icon: const Icon(Icons.refresh),
          label: Text(OrderStrings.otpRegenerate.of(context)),
        ),
    ]);
  }

  static String _left(Duration d) {
    String two(int n) => n.toString().padLeft(2, '0');
    final s = d.inSeconds;
    final mmss = '${two(s ~/ 60 % 60)}:${two(s % 60)}';
    return s >= 3600 ? '${s ~/ 3600}:$mmss' : mmss;
  }
}

/// Thẻ OTP thương hiệu: cặp cố định herb + chữ trắng + ô số tag/herb, giống nhau ở cả hai chế độ
/// (viền thẻ `outlineVariant` từ CardTheme tách thẻ khỏi nền tối).
class _OtpCard extends StatelessWidget {
  const _OtpCard({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Card(
        color: AppColors.herb,
        margin: const EdgeInsets.only(bottom: AppSpacing.md),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: AppSpacing.sm,
            children: children,
          ),
        ),
      );
}

/// Sáu ô số tách rời; trình đọc màn hình đọc từng chữ số.
class _Digits extends StatelessWidget {
  const _Digits({required this.code});

  final String code;

  @override
  Widget build(BuildContext context) => Semantics(
        container: true, // Card gộp nhãn con thành một node; mã cần node riêng
        label: OrderStrings.otpSemantics(code).of(context),
        excludeSemantics: true,
        // scaleDown: chữ lớn trên màn hẹp thì thu nhỏ cả hàng, không tràn, không xuống dòng giữa mã.
        child: FittedBox(
          fit: BoxFit.scaleDown,
          child: Row(
            mainAxisSize: MainAxisSize.min,
            spacing: 7,
            children: [
              for (final c in code.split(''))
                Container(
                  width: 40,
                  height: 50,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(color: AppColors.tag, borderRadius: BorderRadius.circular(AppRadius.field)),
                  child: Text(c,
                      style: const TextStyle(
                        fontSize: 24,
                        fontWeight: FontWeight.w800,
                        color: AppColors.herb,
                        fontFeatures: [FontFeature.tabularFigures()],
                      )),
                ),
            ],
          ),
        ),
      );
}

class _Notice extends StatelessWidget {
  const _Notice(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(Icons.info_outline, color: AppColors.tag, size: 18),
          const SizedBox(width: AppSpacing.xs),
          Expanded(
            child: Text(text, style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Colors.white)),
          ),
        ],
      );
}

class _Loading extends StatelessWidget {
  const _Loading();

  @override
  Widget build(BuildContext context) => Semantics(
        label: OrderStrings.otpLoading.of(context),
        excludeSemantics: true,
        child: const Center(
          child: SizedBox.square(
            dimension: 24,
            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
          ),
        ),
      );
}
