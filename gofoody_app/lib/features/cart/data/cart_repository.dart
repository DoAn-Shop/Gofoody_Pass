import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/api_response.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import 'cart.dart';

/// Giỏ hàng: mọi thao tác trả 200 kèm cả giỏ.
class CartRepository {
  CartRepository(this._api);

  final ApiClient _api;

  // [ticket]: vé của phiên mà thao tác thuộc về; phiên đã đổi → request bị chặn.
  Future<Cart> fetch({SessionTicket? ticket}) async => _cart(await _api.get('/cart', ticket: ticket));

  Future<Cart> add(int productId, int quantity, {SessionTicket? ticket}) async => _cart(
      await _api.post('/cart/items', data: {'product_id': productId, 'quantity': quantity}, ticket: ticket));

  /// `items` 1..20 dòng, `product_id` không trùng (BulkAddCartItemsRequest); backend cộng dồn vào giỏ.
  Future<BulkAddResult> addMany(Map<int, int> quantities, {SessionTicket? ticket}) async {
    final res = await _api.post('/cart/items/bulk', data: {
      'items': [for (final e in quantities.entries) {'product_id': e.key, 'quantity': e.value}],
    }, ticket: ticket);
    return parseOrThrow(() => BulkAddResult.fromJson(res.dataMap));
  }

  Future<Cart> setQuantity(int lineId, int quantity, {SessionTicket? ticket}) async =>
      _cart(await _api.put('/cart/items/$lineId', data: {'quantity': quantity}, ticket: ticket));

  Future<Cart> remove(int lineId, {SessionTicket? ticket}) async =>
      _cart(await _api.delete('/cart/items/$lineId', ticket: ticket));

  Cart _cart(ApiResponse res) => parseOrThrow(() => Cart.fromJson(res.dataMap));
}

final cartRepositoryProvider = Provider<CartRepository>((ref) => CartRepository(ref.watch(apiClientProvider)));
