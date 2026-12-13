import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../checkout_strings.dart';
import '../data/checkout_repository.dart';
import '../data/voucher.dart';

/// Mở sheet chọn mã công khai. Trả mã đã chọn hoặc null khi đóng.
/// [subtotal] = tạm tính backend từ preview hợp lệ; null thì không hiện "Cần thêm" (app không tự tính).
/// [shippingFee]/[outOfRange] cũng lấy từ preview hợp lệ: khóa mã giảm phí giao khi phí = 0 hoặc ngoài vùng;
/// null/false = chưa biết → không khóa, backend preview vẫn quyết định cuối.
/// [shipping]: chỉ liệt kê mã đúng loại của ô đang chọn (true = giảm phí giao, false = giảm tiền món).
/// [ticket]: vé phiên của màn đặt hàng; tải kho mã bằng vé này, phiên đổi → bị chặn trước khi gửi.
Future<String?> showVoucherPicker(BuildContext context,
        {required bool shipping, int? subtotal, int? shippingFee, bool outOfRange = false, SessionTicket? ticket}) =>
    showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => VoucherPickerSheet(
          shipping: shipping, subtotal: subtotal, shippingFee: shippingFee, outOfRange: outOfRange, ticket: ticket),
    );

class VoucherPickerSheet extends ConsumerStatefulWidget {
  const VoucherPickerSheet(
      {super.key, required this.shipping, this.subtotal, this.shippingFee, this.outOfRange = false, this.ticket});

  final bool shipping;
  final int? subtotal;
  final int? shippingFee;
  final bool outOfRange;
  final SessionTicket? ticket;

  @override
  ConsumerState<VoucherPickerSheet> createState() => _VoucherPickerSheetState();
}

class _VoucherPickerSheetState extends ConsumerState<VoucherPickerSheet> {
  final _items = <Voucher>[];
  final _codes = <String>{}; // Bỏ trùng theo code khi danh sách đổi giữa hai lần tải trang
  int _page = 0; // 0 = chưa tải xong trang đầu
  bool _hasMore = false;
  bool _loading = false;
  Object? _error; // lỗi trang đầu → ErrorView
  bool _moreFailed = false; // lỗi "Tải thêm" → giữ danh sách, hiện thông báo lỗi + nút "Thử lại"

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (_loading) return;
    setState(() {
      _loading = true;
      _error = null;
      _moreFailed = false;
    });
    try {
      final page = await ref.read(checkoutRepositoryProvider).listCoupons(page: _page + 1, ticket: widget.ticket);
      if (!mounted) return;
      setState(() {
        for (final v in page.items) {
          if (v.isShipping == widget.shipping && _codes.add(v.code)) _items.add(v);
        }
        _page = page.page;
        _hasMore = page.hasMore;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (_page == 0) {
          _error = e;
        } else {
          _moreFailed = true;
        }
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: SizedBox(
        height: MediaQuery.sizeOf(context).height * 0.75,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(AppSpacing.screen, 0, AppSpacing.screen, AppSpacing.sm),
              child: Text((widget.shipping ? CheckoutStrings.voucherTitleShipping : CheckoutStrings.voucherTitle).of(context), style: Theme.of(context).textTheme.titleMedium),
            ),
            Expanded(child: _body()),
          ],
        ),
      ),
    );
  }

  Widget _body() {
    if (_page == 0) {
      return _error == null
          ? const LoadingView()
          : SingleChildScrollView(child: ErrorView(error: _error!, onRetry: _load));
    }
    if (_items.isEmpty && !_hasMore) {
      return SingleChildScrollView(
        child: EmptyView(
          title: CheckoutStrings.voucherEmpty.of(context),
          message: CheckoutStrings.voucherEmptyHint.of(context),
          icon: Icons.local_offer_outlined,
        ),
      );
    }
    return ListView(
      children: [
        for (final v in _items) _tile(v),
        if (_hasMore)
          Padding(
            padding: const EdgeInsets.all(AppSpacing.screen),
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      if (_moreFailed)
                        Padding(
                          padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                          child: Semantics(
                            liveRegion: true,
                            child: Text(
                              CheckoutStrings.voucherLoadMoreError.of(context),
                              key: const Key('voucher-load-more-error'),
                              textAlign: TextAlign.center,
                              style: TextStyle(color: Theme.of(context).colorScheme.error),
                            ),
                          ),
                        ),
                      // Thử lại gọi lại đúng trang lỗi: _page chỉ tăng khi tải thành công.
                      OutlinedButton(
                        key: const Key('voucher-load-more'),
                        onPressed: _load,
                        child: Text(_moreFailed ? CheckoutStrings.retry.of(context) : CheckoutStrings.voucherLoadMore.of(context)),
                      ),
                    ],
                  ),
          ),
      ],
    );
  }

  Widget _tile(Voucher v) {
    final subtotal = widget.subtotal;
    final need = subtotal != null && subtotal < v.minOrderAmount ? v.minOrderAmount - subtotal : null;
    // Hạng trước: lên hạng mới mở được, các lý do khác vô nghĩa nếu chưa đủ hạng.
    final blocked = v.tierLocked
        ? CheckoutStrings.voucherTierLocked(v.minTierLabel ?? '').of(context)
        : v.userLimitReached
        ? CheckoutStrings.voucherUsedUp.of(context)
        : v.isShipping && widget.outOfRange
            ? CheckoutStrings.voucherOutOfRange.of(context)
            : need != null
                ? CheckoutStrings.voucherNeedMore(need).of(context)
                : v.isShipping && widget.shippingFee == 0
                    ? CheckoutStrings.voucherShippingFree.of(context)
                    : null;
    // MergeSemantics: TalkBack đọc tên + mức giảm + lý do khóa trong một lần, kèm trạng thái "đã tắt".
    return MergeSemantics(
      child: ListTile(
        key: Key('voucher-${v.code}'),
        enabled: blocked == null,
        leading: const Icon(Icons.local_offer_outlined),
        title: Text(v.name),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text([
              '${v.code} · ${CheckoutStrings.voucherDiscount(v.type, v.value, v.maxDiscountAmount).of(context)}',
              CheckoutStrings.voucherMinOrder(v.minOrderAmount).of(context),
              CheckoutStrings.voucherExpiry(v.endsAt).of(context),
            ].join('\n')),
            // Màu rõ ràng đè màu mờ của ListTile tắt, để lý do khóa đọc được ở cả sáng và tối.
            if (blocked != null)
              Text(
                blocked,
                key: Key('voucher-reason-${v.code}'),
                style: TextStyle(color: Theme.of(context).colorScheme.error, fontWeight: FontWeight.w600),
              ),
          ],
        ),
        onTap: () => Navigator.pop(context, v.code),
      ),
    );
  }
}
