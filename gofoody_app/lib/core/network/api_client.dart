import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../features/auth/application/auth_controller.dart';
import '../config/env.dart';
import '../l10n/locale_controller.dart';
import '../session/session_coordinator.dart';
import 'api_exception.dart';
import 'api_response.dart';

/// Bọc Dio: mọi lỗi ra ngoài đều là [ApiException], mọi kết quả là [ApiResponse].
class ApiClient {
  ApiClient(this._dio);

  final Dio _dio;

  // [ticket]: vé lấy lúc thao tác BẮT ĐẦU; phiên đã đổi trước khi gửi → bị chặn (SESSION_CHANGED), không
  // gửi bằng credential của phiên mới. Không truyền → vé của phiên lúc gửi (hành vi cũ, đủ cho request đọc ngắn).
  Future<ApiResponse> get(String path, {Map<String, dynamic>? query, SessionTicket? ticket}) =>
      _send(() => _dio.get<Object?>(path, queryParameters: query, options: _bind(null, ticket)));

  /// [options] chỉ dùng khi cần cấu hình riêng (timeout upload); không truyền → như cũ.
  /// Header `Authorization` do caller đặt bị bỏ: credential chỉ đến từ vé.
  Future<ApiResponse> post(
    String path, {
    Object? data,
    Map<String, dynamic>? headers,
    Options? options,
    SessionTicket? ticket,
  }) =>
      _send(() => _dio.post<Object?>(
            path,
            data: data,
            options: _bind(options == null ? Options(headers: headers) : options.copyWith(headers: headers), ticket),
          ));

  Future<ApiResponse> put(String path, {Object? data, SessionTicket? ticket}) =>
      _send(() => _dio.put<Object?>(path, data: data, options: _bind(null, ticket)));

  Future<ApiResponse> delete(String path, {Object? data, SessionTicket? ticket}) =>
      _send(() => _dio.delete<Object?>(path, data: data, options: _bind(null, ticket)));

  static Options? _bind(Options? options, SessionTicket? ticket) => ticket == null
      ? options
      : (options ?? Options()).copyWith(extra: {...?options?.extra, sessionTicketKey: ticket});

  Future<ApiResponse> _send(Future<Response<Object?>> Function() call) async {
    try {
      final res = await call();
      return ApiResponse.fromBody(res.statusCode, res.data);
    } on DioException catch (e) {
      throw ApiException.fromDio(e);
    }
  }
}

final dioProvider = Provider<Dio>((ref) {
  final session = ref.watch(sessionCoordinatorProvider);
  final dio = Dio(BaseOptions(
    baseUrl: Env.apiBaseUrl,
    connectTimeout: const Duration(seconds: 10),
    receiveTimeout: const Duration(seconds: 15),
    headers: {'Accept': 'application/json', 'Accept-Language': 'vi'},
  ));
  dio.interceptors.add(InterceptorsWrapper(
    onRequest: (options, handler) async {
      // Đọc lúc gửi (không watch): đổi ngôn ngữ thì request kế tiếp dùng ngay, không dựng lại Dio.
      // Auth chưa khởi tạo → chưa biết người dùng: không kéo auth dậy (nó tự gọi GET /me), dùng lựa chọn trên máy.
      options.headers['Accept-Language'] = ref.exists(authControllerProvider)
          ? ref.read(effectiveLanguageProvider)
          : ref.read(localeControllerProvider) ?? 'vi';
      // Credential chỉ đến từ vé (truyền vào hoặc vé của phiên lúc gửi), không từ header caller tự đặt.
      options.headers.remove('Authorization');
      try {
        final given = options.extra[sessionTicketKey];
        final ticket = given is SessionTicket ? given : await session.currentTicket();
        options.extra[sessionTicketKey] = ticket;
        final token = await session.authorize(ticket, options.method, options.path);
        if (token != null) options.headers['Authorization'] = 'Bearer $token';
      } catch (e) {
        // Phiên đã đổi / vé sai mục đích / lỗi bất ngờ → không gửi (fail-closed). Log chỉ in loại lỗi, không in token.
        return handler.reject(DioException(
          requestOptions: options,
          type: DioExceptionType.cancel,
          error: e is SessionChangedException ? e : const SessionChangedException('error'),
        ));
      }
      handler.next(options);
    },
    // Có phản hồi HTTP (mọi mã) → server đã trả lời lượt gửi của thao tác quan trọng mang vé này.
    onResponse: (res, handler) {
      final ticket = res.requestOptions.extra[sessionTicketKey];
      if (ticket is SessionTicket) session.responded(ticket, res.statusCode);
      handler.next(res);
    },
    onError: (e, handler) async {
      // Token hết hạn/bị thu hồi. Sai mật khẩu cũng là 401 nhưng code khác. Chỉ bỏ phiên khi vé của request
      // đúng thế hệ + credential đang dùng: 401 trễ của phiên cũ/credential đã thay/lệnh thu hồi không đụng phiên mới.
      final body = e.response?.data;
      final ticket = e.requestOptions.extra[sessionTicketKey];
      if (e.response != null && ticket is SessionTicket) session.responded(ticket, e.response!.statusCode); // chỉ 4xx là bằng chứng
      if (e.response?.statusCode == 401 &&
          body is Map<String, dynamic> &&
          body['code'] == 'UNAUTHENTICATED' &&
          ticket is SessionTicket) {
        try {
          await session.rejected(ticket);
        } catch (err) {
          debugPrint('Xử lý 401 lỗi: ${err.runtimeType}');
        }
      }
      handler.next(e);
    },
  ));
  return dio;
});

final apiClientProvider = Provider<ApiClient>((ref) => ApiClient(ref.watch(dioProvider)));
