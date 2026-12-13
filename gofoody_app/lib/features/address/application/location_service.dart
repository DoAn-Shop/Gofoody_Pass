import 'dart:async';
import 'dart:ui';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:geocoding/geocoding.dart';
import 'package:geolocator/geolocator.dart';
import 'package:latlong2/latlong.dart';

import '../data/address.dart';

enum LocationIssue { serviceOff, denied, deniedForever, unavailable }

/// Kết quả lấy GPS: có [point] hoặc có [issue]. [approximate]: chỉ được cấp vị trí gần đúng.
class LocationFix {
  const LocationFix.ok(LatLng this.point, {this.approximate = false}) : issue = null;
  const LocationFix.fail(LocationIssue this.issue)
      : point = null,
        approximate = false;

  final LatLng? point;
  final LocationIssue? issue;
  final bool approximate;
}

/// Bọc geolocator + geocoding để test thay bằng bản giả (plugin không chạy trong widget test).
class LocationService {
  static const _vi = Locale('vi', 'VN');
  static const _timeout = Duration(seconds: 10);

  Geocoding? _geocoding;
  Geocoding get _geo => _geocoding ??= Geocoding();

  Future<LocationFix> current() async {
    try {
      if (!await Geolocator.isLocationServiceEnabled()) return const LocationFix.fail(LocationIssue.serviceOff);
      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) permission = await Geolocator.requestPermission();
      if (permission == LocationPermission.deniedForever) {
        return const LocationFix.fail(LocationIssue.deniedForever);
      }
      if (permission == LocationPermission.denied || permission == LocationPermission.unableToDetermine) {
        return const LocationFix.fail(LocationIssue.denied);
      }
      final pos = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: _timeout),
      );
      final accuracy = await Geolocator.getLocationAccuracy();
      return LocationFix.ok(
        LatLng(pos.latitude, pos.longitude),
        approximate: accuracy == LocationAccuracyStatus.reduced,
      );
    } on LocationServiceDisabledException {
      return const LocationFix.fail(LocationIssue.serviceOff);
    } catch (e) {
      debugPrint('LocationService.current lỗi: ${e.runtimeType}'); // không in tọa độ
      return const LocationFix.fail(LocationIssue.unavailable);
    }
  }

  /// Geocoder của máy; lỗi/không có kết quả → null để khách nhập tay.
  Future<PlaceInfo?> reverse(LatLng p) async {
    try {
      final marks = await _geo.placemarkFromCoordinates(p.latitude, p.longitude, locale: _vi).timeout(_timeout);
      if (marks.isEmpty) return null;
      final m = marks.first;
      return PlaceInfo(
        addressLine: _first([m.street, m.thoroughfare, m.name]),
        ward: _first([m.subLocality]),
        district: _first([m.subAdministrativeArea, m.locality]),
        city: _first([m.administrativeArea]),
      );
    } catch (e) {
      debugPrint('LocationService.reverse lỗi: ${e.runtimeType}');
      return null;
    }
  }

  Future<LatLng?> search(String query) async {
    try {
      final found = await _geo.locationFromAddress(query, locale: _vi).timeout(_timeout);
      return found.isEmpty ? null : LatLng(found.first.latitude, found.first.longitude);
    } catch (e) {
      debugPrint('LocationService.search lỗi: ${e.runtimeType}');
      return null;
    }
  }

  Future<bool> openAppSettings() => Geolocator.openAppSettings();

  Future<bool> openLocationSettings() => Geolocator.openLocationSettings();

  static String? _first(List<String?> values) {
    for (final v in values) {
      if (v != null && v.trim().isNotEmpty) return v.trim();
    }
    return null;
  }
}

final locationServiceProvider = Provider<LocationService>((ref) => LocationService());
