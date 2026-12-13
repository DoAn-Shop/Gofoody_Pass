import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/api_response.dart';
import '../../../core/session/session_coordinator.dart';
import 'app_user.dart';

typedef AuthResult = ({String token, AppUser user});

/// Gọi các endpoint `/auth/*` và `GET /me`. Không lưu token: việc đó của AuthController.
class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  /// Chuỗi cố định, không thêm package đọc tên máy.
  static const deviceName = 'GoFoody Android';

  Future<AuthResult> login(String login, String password) async => _authResult(
    await _api.post(
      '/auth/login',
      data: {'login': login, 'password': password, 'device_name': deviceName},
    ),
  );

  /// [password] chỉ gửi sau khi server báo GOOGLE_LINK_REQUIRED (liên kết lần đầu).
  Future<AuthResult> loginWithGoogle(String idToken, {String? password}) async => _authResult(
    await _api.post(
      '/auth/google',
      data: {'id_token': idToken, 'password': ?password, 'device_name': deviceName},
    ),
  );

  Future<AuthResult> register({
    required String name,
    required String email,
    required String phone,
    required String password,
    required String passwordConfirmation,
    required String customerType,
  }) async => _authResult(
    await _api.post(
      '/auth/register',
      data: {
        'name': name,
        'email': email,
        'phone': phone,
        'password': password,
        'password_confirmation': passwordConfirmation,
        'customer_type': customerType,
        'device_name': deviceName,
      },
    ),
  );

  /// [ticket]: vé thu hồi do SessionCoordinator cấp khi đăng xuất (phiên trên máy đã bị bỏ trước khi gọi), chỉ gọi
  /// được `POST /auth/logout`. [fcmToken]: token push của máy này → backend gỡ nếu còn khớp.
  /// [order] = `installation_id` + `installation_secret` + `seq` của bản cài → lệnh gỡ đến muộn không gỡ
  /// được đăng ký mới hơn của cùng tài khoản.
  Future<void> logout(SessionTicket ticket, {String? fcmToken, Map<String, Object?>? order}) => _api.post(
    '/auth/logout',
    data: fcmToken == null ? null : {'fcm_token': fcmToken, ...?order},
    ticket: ticket,
  );

  Future<AppUser> me({SessionTicket? ticket}) async =>
      AppUser.fromJson((await _api.get('/me', ticket: ticket)).dataMap);

  /// Trả message của backend (luôn cùng một câu, kể cả email không tồn tại).
  Future<String> forgotPassword(String email) async => (await _api.post(
    '/auth/forgot-password',
    data: {'email': email},
  )).message;

  Future<String> resetPassword({
    required String email,
    required String code,
    required String password,
    required String passwordConfirmation,
  }) async => (await _api.post(
    '/auth/reset-password',
    data: {
      'email': email,
      'code': code,
      'password': password,
      'password_confirmation': passwordConfirmation,
    },
  )).message;

  AuthResult _authResult(ApiResponse res) {
    final data = res.dataMap;
    final token = data['token'];
    final user = data['user'];
    if (token is! String || user is! Map<String, dynamic>) {
      throw ApiException.parse();
    }
    return (token: token, user: AppUser.fromJson(user));
  }
}

final authRepositoryProvider = Provider<AuthRepository>(
  (ref) => AuthRepository(ref.watch(apiClientProvider)),
);
