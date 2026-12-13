import 'package:latlong2/latlong.dart';

/// `AddressResource`: địa chỉ + ước tính phí theo cấu hình hiện tại.
/// `inRange = false` khi admin thu hẹp bán kính sau khi khách đã lưu.
class Address {
  const Address({
    required this.id,
    required this.receiverName,
    required this.receiverPhone,
    required this.addressLine,
    required this.ward,
    required this.district,
    required this.city,
    required this.formattedAddress,
    required this.lat,
    required this.lng,
    required this.note,
    required this.isDefault,
    required this.distanceKm,
    required this.shippingFeeEstimate,
    required this.inRange,
  });

  final int id;
  final String receiverName;
  final String receiverPhone;
  final String addressLine;
  final String? ward;
  final String? district;
  final String? city;
  final String formattedAddress;
  final double lat;
  final double lng;
  final String? note;
  final bool isDefault;
  final double distanceKm;
  final int? shippingFeeEstimate;
  final bool inRange;

  LatLng get point => LatLng(lat, lng);

  factory Address.fromJson(Map<String, dynamic> j) => Address(
        id: j['id'] as int,
        receiverName: j['receiver_name'] as String,
        receiverPhone: j['receiver_phone'] as String,
        addressLine: j['address_line'] as String,
        ward: j['ward'] as String?,
        district: j['district'] as String?,
        city: j['city'] as String?,
        formattedAddress: j['formatted_address'] as String,
        lat: (j['lat'] as num).toDouble(),
        lng: (j['lng'] as num).toDouble(),
        note: j['note'] as String?,
        isDefault: j['is_default'] as bool,
        distanceKm: (j['distance_km'] as num).toDouble(),
        shippingFeeEstimate: j['shipping_fee_estimate'] as int?,
        inRange: j['in_range'] as bool,
      );

  static List<Address> listFrom(List<dynamic> list) =>
      [for (final e in list) Address.fromJson(e as Map<String, dynamic>)];

  /// PUT cần đủ form (SaveAddressRequest), kể cả khi chỉ đổi mặc định.
  AddressInput toInput({bool? isDefault}) => AddressInput(
        receiverName: receiverName,
        receiverPhone: receiverPhone,
        addressLine: addressLine,
        ward: ward,
        district: district,
        city: city,
        formattedAddress: formattedAddress,
        lat: lat,
        lng: lng,
        note: note,
        isDefault: isDefault ?? this.isDefault,
      );
}

/// Body `POST /addresses` và `PUT /addresses/{id}`.
class AddressInput {
  const AddressInput({
    required this.receiverName,
    required this.receiverPhone,
    required this.addressLine,
    required this.ward,
    required this.district,
    required this.city,
    required this.formattedAddress,
    required this.lat,
    required this.lng,
    required this.note,
    required this.isDefault,
  });

  final String receiverName;
  final String receiverPhone;
  final String addressLine;
  final String? ward;
  final String? district;
  final String? city;
  final String formattedAddress;
  final double lat;
  final double lng;
  final String? note;
  final bool isDefault;

  Map<String, dynamic> toJson() => {
        'receiver_name': receiverName,
        'receiver_phone': receiverPhone,
        'address_line': addressLine,
        'ward': ward,
        'district': district,
        'city': city,
        'formatted_address': formattedAddress,
        'lat': lat,
        'lng': lng,
        'note': note,
        'is_default': isDefault,
      };
}

/// `POST /shipping/quote`: ngoài vùng vẫn 200, `inRange = false`, `shippingFee = null`.
class ShippingQuote {
  const ShippingQuote({
    required this.distanceKm,
    required this.shippingFee,
    required this.inRange,
    required this.maxRadiusKm,
  });

  final double distanceKm;
  final int? shippingFee;
  final bool inRange;
  final num maxRadiusKm;

  factory ShippingQuote.fromJson(Map<String, dynamic> j) => ShippingQuote(
        distanceKm: (j['distance_km'] as num).toDouble(),
        shippingFee: j['shipping_fee'] as int?,
        inRange: j['in_range'] as bool,
        maxRadiusKm: j['max_radius_km'] as num,
      );
}

/// Tên địa điểm từ geocoder của máy; mọi trường có thể rỗng (geocoder lỗi → khách nhập tay).
class PlaceInfo {
  const PlaceInfo({this.addressLine, this.ward, this.district, this.city});

  final String? addressLine;
  final String? ward;
  final String? district;
  final String? city;

  /// Ghép các phần khác rỗng, bỏ phần trùng (geocoder hay lặp tên).
  String get formatted => joinAddress([addressLine, ward, district, city]);
}

String joinAddress(List<String?> parts) {
  final seen = <String>{};
  return [
    for (final p in parts)
      if (p != null && p.trim().isNotEmpty && seen.add(p.trim())) p.trim(),
  ].join(', ');
}

/// Kết quả màn chọn vị trí: tọa độ đã được backend xác nhận trong vùng giao.
class PickedPlace {
  const PickedPlace({required this.point, required this.place, required this.quote});

  final LatLng point;
  final PlaceInfo place;
  final ShippingQuote quote;
}
