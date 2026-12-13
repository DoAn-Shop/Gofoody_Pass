import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:webview_flutter/webview_flutter.dart';

import '../../../core/theme/app_theme.dart';
import '../checkout_strings.dart';
import '../data/order_models.dart';

/// Chỉ lỗi của trang chính (mất mạng, DNS…) mới che WebView; ảnh/script hỏng không chặn khách thanh toán.
bool vnpayIsPageError(WebResourceError e) => e.isForMainFrame == true;

/// WebView không mở được intent://, tel:, file:… (ERR_UNKNOWN_URL_SCHEME) nên chặn trước thay vì hiện trang lỗi.
bool vnpayAllowsScheme(Uri u) => const {'http', 'https', 'about'}.contains(u.scheme);

/// Trang VNPay trong WebView. Đóng với `true` khi tới Return URL, `false` khi khách rời trang.
/// Cả hai trường hợp đều chưa phải kết quả: màn trước hỏi `payment-status`.
class VnpayWebViewScreen extends StatefulWidget {
  const VnpayWebViewScreen({super.key, required this.payment});

  final VnpayPayment payment;

  @override
  State<VnpayWebViewScreen> createState() => _VnpayWebViewScreenState();
}

class _VnpayWebViewScreenState extends State<VnpayWebViewScreen> {
  late final WebViewController _web;
  int _progress = 0;
  bool _closed = false;
  bool _pageError = false;

  @override
  void initState() {
    super.initState();
    _web = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setNavigationDelegate(NavigationDelegate(
        // Chặn trước khi tải Return URL; onUrlChange bắt thêm trường hợp chuyển trang không qua request.
        onNavigationRequest: (r) {
          final u = Uri.tryParse(r.url);
          if (u == null) return NavigationDecision.navigate;
          if (!vnpayAllowsScheme(u)) return NavigationDecision.prevent;
          if (!widget.payment.isReturn(u)) return NavigationDecision.navigate;
          _close(true);
          return NavigationDecision.prevent;
        },
        // Không tải được trang ≠ thanh toán thất bại: chỉ cho tải lại hoặc về hỏi payment-status.
        onWebResourceError: (e) {
          if (vnpayIsPageError(e) && mounted && !_closed) setState(() => _pageError = true);
        },
        onUrlChange: (c) {
          final u = Uri.tryParse(c.url ?? '');
          if (u != null && widget.payment.isReturn(u)) _close(true);
        },
        onProgress: (p) {
          if (mounted) setState(() => _progress = p);
        },
      ))
      ..loadRequest(widget.payment.paymentUrl);
  }

  bool get _canReload => widget.payment.usableAt(DateTime.now());

  /// Mở lại đúng URL của lượt hiện tại, không gọi create (không sinh lượt P mới).
  void _reload() {
    if (!_canReload) return;
    setState(() => _pageError = false);
    _web.loadRequest(widget.payment.paymentUrl);
  }

  void _close(bool returned) {
    if (_closed || !mounted) return;
    _closed = true;
    context.pop(returned);
  }

  Future<void> _confirmLeave() async {
    final leave = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(CheckoutStrings.vnpayLeaveTitle.of(ctx)),
        content: Text(CheckoutStrings.vnpayLeaveBody.of(ctx)),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(CheckoutStrings.vnpayStay.of(ctx))),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(CheckoutStrings.vnpayLeave.of(ctx))),
        ],
      ),
    );
    if (leave == true) _close(false); // không hủy đơn
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _confirmLeave();
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(CheckoutStrings.vnpayTitle.of(context)),
          leading: IconButton(
            icon: const Icon(Icons.close),
            tooltip: MaterialLocalizations.of(context).closeButtonTooltip,
            onPressed: _confirmLeave,
          ),
          bottom: _progress < 100
              ? PreferredSize(
                  preferredSize: const Size.fromHeight(2),
                  child: LinearProgressIndicator(value: _progress / 100, minHeight: 2),
                )
              : null,
        ),
        // Giữ WebViewWidget trong cây để tải lại dùng chung controller; màn lỗi phủ lên trên.
        body: Stack(
          children: [
            WebViewWidget(controller: _web),
            if (_pageError)
              Positioned.fill(
                child: ColoredBox(
                  color: Theme.of(context).colorScheme.surface,
                  child: VnpayPageErrorView(
                    onReload: _canReload ? _reload : null,
                    onCheckStatus: () => _close(false),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Màn lỗi khi trang VNPay không tải được. `onReload` null khi lượt sắp hết hạn → chỉ còn nút kiểm tra trạng thái.
class VnpayPageErrorView extends StatelessWidget {
  const VnpayPageErrorView({super.key, required this.onReload, required this.onCheckStatus});

  final VoidCallback? onReload;
  final VoidCallback onCheckStatus;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Icon(Icons.wifi_off, size: 56, color: AppColors.tomato), // icon ≥ 3:1 cả hai nền
            const SizedBox(height: AppSpacing.md),
            Text(CheckoutStrings.vnpayLoadErrorTitle.of(context), style: text.titleSmall, textAlign: TextAlign.center),
            const SizedBox(height: AppSpacing.xs),
            Text(CheckoutStrings.vnpayLoadErrorBody.of(context), style: text.bodySmall, textAlign: TextAlign.center),
            const SizedBox(height: AppSpacing.screen),
            if (onReload != null) ...[
              FilledButton(onPressed: onReload, child: Text(CheckoutStrings.vnpayReload.of(context))),
              const SizedBox(height: AppSpacing.sm),
            ],
            OutlinedButton(onPressed: onCheckStatus, child: Text(CheckoutStrings.vnpayCheckStatus.of(context))),
          ],
        ),
      ),
    );
  }
}
