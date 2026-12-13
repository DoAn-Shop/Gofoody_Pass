import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/read_retry.dart';

/// Thông tin cửa hàng công khai `GET /settings/public`.
class PublicSettings {
  const PublicSettings({
    required this.storeName,
    required this.storeAddress,
    required this.openTime,
    required this.closeTime,
    required this.shippingFreeThreshold,
    required this.shippingMaxRadiusKm,
    required this.storeLat,
    required this.storeLng,
  });

  final String storeName;
  final String storeAddress;
  final String openTime;
  final String closeTime;
  final int shippingFreeThreshold;
  final num shippingMaxRadiusKm;
  final double storeLat;
  final double storeLng;

  factory PublicSettings.fromJson(Map<String, dynamic> json) {
    final hours = json['store_hours'] as Map<String, dynamic>;
    return PublicSettings(
      storeName: json['store_name'] as String,
      storeAddress: json['store_address'] as String,
      openTime: hours['open'] as String,
      closeTime: hours['close'] as String,
      shippingFreeThreshold: _num(json['shipping_free_threshold']).toInt(),
      shippingMaxRadiusKm: _num(json['shipping_max_radius_km']),
      storeLat: _num(json['store_lat']).toDouble(),
      storeLng: _num(json['store_lng']).toDouble(),
    );
  }

  /// Chấp nhận cả số lẫn chuỗi số (settings lưu dạng chuỗi trong CSDL).
  static num _num(Object? v) => v is num ? v : num.parse(v as String);
}

class SettingsRepository {
  SettingsRepository(this._api);

  final ApiClient _api;

  Future<PublicSettings> fetchPublic() async =>
      PublicSettings.fromJson((await _api.get('/settings/public')).dataMap);
}

final settingsRepositoryProvider =
    Provider<SettingsRepository>((ref) => SettingsRepository(ref.watch(apiClientProvider)));

final publicSettingsProvider = FutureProvider<PublicSettings>(
    (ref) => ref.watch(settingsRepositoryProvider).fetchPublic(),
    retry: networkReadRetry);
