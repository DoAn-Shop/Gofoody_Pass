import '../../../core/network/api_response.dart';

/// Một mã công khai từ `GET /coupons`. App chỉ hiển thị; giảm bao nhiêu do backend tính khi áp dụng.
class Voucher {
  const Voucher({
    required this.code,
    required this.name,
    required this.type,
    required this.value,
    required this.minOrderAmount,
    required this.maxDiscountAmount,
    required this.startsAt,
    required this.endsAt,
    required this.perUserLimit,
    required this.userLimitReached,
    this.minTierLabel,
    this.tierLocked = false,
  });

  final String code;
  final String name;
  final String type; // percent | fixed | ship_pct | ship_fixed
  final int value;
  final int minOrderAmount;
  final int? maxDiscountAmount;
  final DateTime startsAt;
  final DateTime endsAt;
  final int? perUserLimit;
  final bool userLimitReached;
  final String? minTierLabel; // null = mọi hạng
  final bool tierLocked; // backend so hạng hiện tại của khách

  bool get isPercent => type == 'percent';
  bool get isShipping => type == 'ship_pct' || type == 'ship_fixed'; // giảm trên phí giao, không trên tạm tính

  factory Voucher.fromJson(Map<String, dynamic> j) => Voucher(
        code: j['code'] as String,
        name: j['name'] as String,
        type: j['type'] as String,
        value: j['value'] as int,
        minOrderAmount: j['min_order_amount'] as int,
        maxDiscountAmount: j['max_discount_amount'] as int?,
        startsAt: DateTime.parse(j['starts_at'] as String),
        endsAt: DateTime.parse(j['ends_at'] as String),
        perUserLimit: j['per_user_limit'] as int?,
        userLimitReached: j['user_limit_reached'] as bool,
        minTierLabel: j['min_tier_label'] as String?,
        tierLocked: j['tier_locked'] as bool? ?? false,
      );
}

/// Một trang 20 mã, theo mẫu ProductPage.
class VoucherPage {
  const VoucherPage({required this.items, required this.page, required this.lastPage});

  final List<Voucher> items;
  final int page;
  final int lastPage;

  bool get hasMore => page < lastPage;

  factory VoucherPage.fromResponse(ApiResponse res) {
    final meta = res.meta ?? const {};
    return VoucherPage(
      items: [for (final e in res.dataList) Voucher.fromJson(e)],
      page: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
    );
  }
}
