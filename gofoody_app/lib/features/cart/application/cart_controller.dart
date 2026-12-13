import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/cart.dart';
import '../data/cart_repository.dart';

/// Cả giỏ của người đang xem. Khách → giỏ rỗng, không gọi API.
/// Mỗi thao tác nhận lại cả giỏ từ server rồi gán thẳng, app không tự tính tiền.
///
/// Giỏ thuộc phiên của [_ticket] (lấy trong build; dựng lại khi thế hệ đổi). Thao tác gửi bằng đúng vé
/// đó; kết quả/lỗi về sau khi phiên đã đổi bị bỏ (không ghi giỏ, không tải lại giỏ phiên mới) → `SESSION_CHANGED`.
class CartController extends AsyncNotifier<Cart> {
  SessionTicket? _ticket;

  @override
  Future<Cart> build() async {
    final viewer = ref.watch(viewerIdProvider);
    final repo = ref.watch(cartRepositoryProvider);
    _ticket = null; // thao tác của giỏ cũ hết hiệu lực ngay khi bắt đầu dựng lại
    final t = _ticket = await ref.sessionTicket();
    if (viewer == null) return Cart.empty;
    final applied = _applied;
    final cart = await repo.fetch(ticket: t);
    // Trong lúc tải, một thao tác cùng phiên đã ghi giỏ (phản hồi mới hơn lần tải này) → giữ giỏ đó.
    return _applied != applied && state.hasValue ? state.requireValue : cart;
  }

  /// [origin] = vé của màn/hành động gọi (vd. chi tiết đơn của A khi Mua lại). Có [origin] mà phiên đã
  /// đổi → `SESSION_CHANGED`, không dùng vé của giỏ phiên mới thay cho callback cũ.
  Future<void> add(int productId, int quantity, {SessionTicket? origin}) =>
      _apply((r, t) => r.add(productId, quantity, ticket: t), origin);

  /// Thêm nhiều SP một lần (Mua lại); giỏ mới lấy từ `cart` trong phản hồi.
  Future<BulkAddResult> addMany(Map<int, int> quantities, {SessionTicket? origin}) async {
    late BulkAddResult result;
    await _apply((r, t) async => (result = await r.addMany(quantities, ticket: t)).cart, origin);
    return result;
  }

  // Dòng phải thuộc giỏ đang hiện của phiên này (dòng của giỏ phiên trước → không gửi).
  Future<void> setQuantity(CartLine line, int quantity) =>
      _apply((r, t) => r.setQuantity(line.id, quantity, ticket: t), null, line);

  Future<void> remove(CartLine line) => _apply((r, t) => r.remove(line.id, ticket: t), null, line);

  int _sent = 0; // số thứ tự request giỏ đã gửi
  int _applied = 0; // số thứ tự của phản hồi đang hiển thị

  static ApiException get _changed =>
      ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);

  // Cùng phiên làm mới giỏ (vé mới, cùng thế hệ) vẫn nhận kết quả; chỉ đổi phiên mới bỏ.
  bool _owns(SessionTicket t) => ref.isLive(t);

  Future<void> _apply(Future<Cart> Function(CartRepository r, SessionTicket t) call,
      [SessionTicket? origin, CartLine? line]) async {
    // Dòng giỏ chỉ hợp lệ khi giỏ đang hiện là của phiên này và còn dòng đó (fail-closed khi đang dựng lại).
    if (line != null && !(state.ownedValue?.items.any((l) => l.id == line.id) ?? false)) throw _changed;
    // [origin] của màn gọi được ưu tiên. Giỏ chưa dựng tới bước lấy vé (vd. Mua lại khi giỏ chưa mở) → phiên lúc thao
    // tác bắt đầu, chụp trước mọi await.
    final t = origin ?? _ticket ?? ref.read(sessionCoordinatorProvider).captureTicket();
    if (!_owns(t)) throw _changed; // phiên đã đổi / đang chuyển phiên: không gửi bằng phiên khác
    final seq = ++_sent;
    try {
      final cart = await call(ref.read(cartRepositoryProvider), t);
      if (!_owns(t)) throw _changed; // giỏ này thuộc phiên trước
      // Phản hồi về trễ của request gửi trước → bỏ, không ghi đè giỏ mới hơn.
      if (seq > _applied) {
        _applied = seq;
        state = AsyncData(cart);
      }
    } on ApiException catch (e) {
      // Lỗi của phiên trước: không tải lại giỏ phiên mới, không báo lỗi nghiệp vụ của phiên cũ.
      if (e.code == ApiException.sessionChanged || !_owns(t)) throw _changed;
      // 409/404: giỏ trên server đã khác (SP bị ẩn, hết hàng, dòng đã xóa) → tải lại để hiện cảnh báo mới.
      if (e.statusCode == 409 || e.statusCode == 404) ref.invalidateSelf();
      rethrow;
    }
  }
}

final cartControllerProvider =
    AsyncNotifierProvider<CartController, Cart>(CartController.new, retry: networkReadRetry);
