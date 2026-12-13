import '../../../core/network/api_response.dart';
import '../../orders/data/order_detail.dart' show OrderShipping, OrderTimelineEntry;
import '../shipper_strings.dart';

/// 2 tab của `GET /shipper/orders?tab=`; [query] là giá trị gửi lên backend.
enum ShipperTab {
  active('active', ShipperStrings.tabActive),
  history('history', ShipperStrings.tabHistory);

  const ShipperTab(this.query, this.label);

  final String query;
  final String label;

  /// `?tab=` lạ hoặc thiếu → Đang giao (giống mặc định backend).
  static ShipperTab fromQuery(String? q) => values.firstWhere((t) => t.query == q, orElse: () => active);
}

/// 5 giá trị `cash_collection.state`.
enum CashCollectionState {
  toCollect('to_collect'),
  collected('collected'),
  notCollected('not_collected'),
  prepaid('prepaid'),
  unknown('unknown');

  const CashCollectionState(this.value);

  final String value;
}

/// `cash_collection {state, amount, collected_at}` do backend tính theo góc nhìn shipper đang gọi.
/// App chỉ hiển thị, không suy từ `payment_method`/`status`/`cod_amount`.
class CashCollection {
  const CashCollection({required this.state, this.amount = 0, this.collectedAt});

  static const unknown = CashCollection(state: CashCollectionState.unknown);

  final CashCollectionState state;
  final int amount;
  final DateTime? collectedAt;

  /// Thiếu, null, sai kiểu, state lạ, hoặc `amount` trái contract → [unknown] (backend cũ chưa có trường này cũng rơi
  /// vào đây). to_collect/collected: số nguyên ≥ 0 (= total; coupon 100% + miễn phí giao có thể ra 0đ hợp lệ);
  /// not_collected/prepaid: backend luôn gửi đúng 0. `collected_at` sai dạng → bỏ giờ, giữ state.
  factory CashCollection.fromJson(Object? raw) {
    if (raw is! Map) return unknown;
    final s = raw['state'];
    final state = CashCollectionState.values.where((v) => v.value == s).firstOrNull;
    if (state == null || state == CashCollectionState.unknown) return unknown;
    final amount = raw['amount'];
    final needsAmount = state == CashCollectionState.toCollect || state == CashCollectionState.collected;
    if (amount is! int || (needsAmount ? amount < 0 : amount != 0)) return unknown;
    final at = raw['collected_at'];
    return CashCollection(
      state: state,
      amount: amount,
      collectedAt: state == CashCollectionState.collected && at is String ? DateTime.tryParse(at) : null,
    );
  }
}

/// Một dòng `ShipperOrderListResource`; tiền là số nguyên VND do backend tính.
class ShipperOrderSummary {
  const ShipperOrderSummary({
    required this.id,
    required this.code,
    required this.status,
    required this.statusLabel,
    required this.receiverName,
    required this.address,
    required this.distanceKm,
    required this.total,
    required this.paymentMethod,
    required this.codAmount,
    required this.cash,
    required this.itemCount,
    required this.assignedAt,
  });

  final int id;
  final String code;
  final String status;
  final String statusLabel;
  final String receiverName;
  final String address;
  final double? distanceKm;
  final int total;
  final String paymentMethod;
  final int codAmount;
  final CashCollection cash;
  final int itemCount;
  final DateTime? assignedAt;

  factory ShipperOrderSummary.fromJson(Map<String, dynamic> j) {
    final assigned = j['assigned_at'] as String?;
    return ShipperOrderSummary(
      id: j['id'] as int,
      code: j['code'] as String,
      status: j['status'] as String,
      statusLabel: j['status_label'] as String,
      receiverName: j['receiver_name'] as String,
      address: j['address'] as String,
      distanceKm: (j['distance_km'] as num?)?.toDouble(),
      total: j['total'] as int,
      paymentMethod: j['payment_method'] as String,
      codAmount: j['cod_amount'] as int,
      cash: CashCollection.fromJson(j['cash_collection']),
      itemCount: j['item_count'] as int,
      assignedAt: assigned == null ? null : DateTime.parse(assigned),
    );
  }
}

/// Một trang đơn kèm `meta {current_page, last_page, total}`.
class ShipperOrderPage {
  const ShipperOrderPage({required this.items, required this.page, required this.lastPage, required this.total});

  final List<ShipperOrderSummary> items;
  final int page;
  final int lastPage;
  final int total;

  factory ShipperOrderPage.fromResponse(ApiResponse res) {
    final meta = res.meta ?? const {};
    return ShipperOrderPage(
      items: [for (final e in res.dataList) ShipperOrderSummary.fromJson(e)],
      page: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
      total: meta['total'] as int? ?? 0,
    );
  }
}

class ShipperOrderItem {
  const ShipperOrderItem({required this.name, required this.unit, required this.quantity});

  final String name;
  final String? unit;
  final int quantity;

  factory ShipperOrderItem.fromJson(Map<String, dynamic> j) =>
      ShipperOrderItem(name: j['name'] as String, unit: j['unit'] as String?, quantity: j['quantity'] as int);
}

/// Cờ hành động backend tính theo trạng thái + assignment của chính shipper; app không tự suy.
class ShipperActions {
  const ShipperActions({
    required this.canPickUp,
    required this.canStart,
    required this.canVerifyOtp,
    required this.canFail,
  });

  final bool canPickUp;
  final bool canStart;
  final bool canVerifyOtp;
  final bool canFail;

  factory ShipperActions.fromJson(Map<String, dynamic> j) => ShipperActions(
        canPickUp: j['can_pick_up'] as bool,
        canStart: j['can_start'] as bool,
        canVerifyOtp: j['can_verify_otp'] as bool,
        canFail: j['can_fail'] as bool,
      );
}

/// `ShipperOrderDetailResource`: chỉ thông tin cần để giao. Không có `payment_status`:
/// trạng thái tiền mặt hiển thị theo [cash]; [codAmount] giữ để tương thích.
class ShipperOrderDetail {
  const ShipperOrderDetail({
    required this.id,
    required this.code,
    required this.status,
    required this.statusLabel,
    required this.paymentMethod,
    required this.items,
    required this.shipping,
    required this.total,
    required this.codAmount,
    required this.cash,
    required this.note,
    required this.timeline,
    required this.actions,
    required this.mapsUrl,
  });

  final int id;
  final String code;
  final String status;
  final String statusLabel;
  final String paymentMethod;
  final List<ShipperOrderItem> items;
  final OrderShipping shipping;
  final int total;
  final int codAmount;
  final CashCollection cash;
  final String? note;
  final List<OrderTimelineEntry> timeline;
  final ShipperActions actions;
  final String? mapsUrl;

  factory ShipperOrderDetail.fromJson(Map<String, dynamic> j) => ShipperOrderDetail(
        id: j['id'] as int,
        code: j['code'] as String,
        status: j['status'] as String,
        statusLabel: j['status_label'] as String,
        paymentMethod: j['payment_method'] as String,
        items: [for (final e in j['items'] as List) ShipperOrderItem.fromJson(e as Map<String, dynamic>)],
        shipping: OrderShipping.fromJson(j['shipping'] as Map<String, dynamic>),
        total: j['total'] as int,
        codAmount: j['cod_amount'] as int,
        cash: CashCollection.fromJson(j['cash_collection']),
        note: j['note'] as String?,
        timeline: [for (final e in j['timeline'] as List) OrderTimelineEntry.fromJson(e as Map<String, dynamic>)],
        actions: ShipperActions.fromJson(j['actions'] as Map<String, dynamic>),
        mapsUrl: j['maps_url'] as String?,
      );
}
