import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import 'membership.dart';

/// Hồ sơ của tôi. Avatar: (multipart `avatar`, ≤ 2 MB, trả `{avatar_url}`).
class MeRepository {
  MeRepository(this._api);

  final ApiClient _api;

  /// Upload qua backend → Cloudinary (backend timeout 30s), nên app chờ 60s.
  static const uploadTimeout = Duration(seconds: 60);

  /// [ticket] (cả [updateProfile]): vé của phiên lúc người dùng bấm, chụp trước khi đọc file → phiên đổi
  /// trong lúc chờ thì bị chặn trước khi gửi (ảnh/hồ sơ của A không cập nhật B).
  Future<String> uploadAvatar(XFile file, {SessionTicket? ticket}) async {
    final form = FormData.fromMap({
      'avatar': MultipartFile.fromBytes(await file.readAsBytes(), filename: file.name),
    });
    final res = await _api.post(
      '/me/avatar',
      data: form,
      options: Options(sendTimeout: uploadTimeout, receiveTimeout: uploadTimeout),
      ticket: ticket,
    );
    return parseOrThrow(() => res.dataMap['avatar_url'] as String);
  }

  /// `PUT /me` (shipper chỉ sửa name/phone/birth_date). App làm mới hồ sơ qua `refreshMe` sau đó.
  /// [birthDate] luôn gửi: null = xóa. [personalAddress] chỉ khách gửi ("" = xóa); shipper để null nên không gửi key
  /// (backend từ chối `personal_address` của shipper).
  Future<void> updateProfile({
    required String name,
    String? phone,
    required DateTime? birthDate,
    String? personalAddress,
    SessionTicket? ticket,
  }) async {
    // phone null = khách chưa có SĐT và để trống: không gửi (backend `sometimes|required`).
    await _api.put('/me', data: {
      'name': name,
      'phone': ?phone,
      'birth_date': birthDate == null ? null : formatDateOnly(birthDate),
      'personal_address': ?personalAddress,
    }, ticket: ticket);
  }

  /// `PUT /me/password`: backend giữ token hiện tại, thu hồi token máy khác.
  Future<void> changePassword({required String current, required String password, required String confirmation}) async {
    await _api.put('/me/password', data: {
      'current_password': current,
      'password': password,
      'password_confirmation': confirmation,
    });
  }

  /// Hạng VIP: chỉ customer; backend tính từ chi tiêu hợp lệ.
  Future<Membership> membership({SessionTicket? ticket}) async {
    final res = await _api.get('/me/membership', ticket: ticket);
    return parseOrThrow(() => Membership.fromJson(res.dataMap));
  }
}

/// Ngày thuần `yyyy-MM-dd` từ các thành phần ngày địa phương (không qua UTC).
String formatDateOnly(DateTime d) =>
    '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

final meRepositoryProvider = Provider<MeRepository>((ref) => MeRepository(ref.watch(apiClientProvider)));

/// autoDispose: rời tab "Tôi"/màn hạng rồi quay lại thì tải lại (hạng đổi khi đơn hoàn tất hoặc bị hoàn tiền).
final membershipProvider =
    FutureProvider.autoDispose<Membership>((ref) async {
  // Hạng VIP là của người dùng → theo thế hệ phiên (A→B không giữ hạng của A).
  final repo = ref.watch(meRepositoryProvider);
  return repo.membership(ticket: await ref.sessionTicket());
}, retry: networkReadRetry);
