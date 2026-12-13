import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:latlong2/latlong.dart';

import '../../../core/network/api_client.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import 'address.dart';

/// Sổ địa chỉ + báo phí. Vùng giao và phí do backend quyết định.
class AddressRepository {
  AddressRepository(this._api);

  final ApiClient _api;

  // [ticket]: vé của phiên mà sổ địa chỉ thuộc về; phiên đã đổi → request bị chặn.
  Future<List<Address>> list({SessionTicket? ticket}) async {
    final res = await _api.get('/addresses', ticket: ticket);
    return parseOrThrow(() => Address.listFrom(res.dataList));
  }

  Future<Address> create(AddressInput input, {SessionTicket? ticket}) async {
    final res = await _api.post('/addresses', data: input.toJson(), ticket: ticket);
    return parseOrThrow(() => Address.fromJson(res.dataMap));
  }

  Future<Address> update(int id, AddressInput input, {SessionTicket? ticket}) async {
    final res = await _api.put('/addresses/$id', data: input.toJson(), ticket: ticket);
    return parseOrThrow(() => Address.fromJson(res.dataMap));
  }

  Future<void> delete(int id, {SessionTicket? ticket}) => _api.delete('/addresses/$id', ticket: ticket);

  Future<ShippingQuote> quote(LatLng p) async {
    final res = await _api.post('/shipping/quote', data: {'lat': p.latitude, 'lng': p.longitude});
    return parseOrThrow(() => ShippingQuote.fromJson(res.dataMap));
  }
}

final addressRepositoryProvider =
    Provider<AddressRepository>((ref) => AddressRepository(ref.watch(apiClientProvider)));
