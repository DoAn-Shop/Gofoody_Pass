import 'package:dio/dio.dart';
import 'package:flutter/widgets.dart';

import '../l10n/app_strings.dart';
import '../l10n/tr.dart';
import '../session/session_coordinator.dart' show SessionChangedException;

/// Lỗi API đã chuẩn hóa theo envelope chuẩn của backend.
class ApiException implements Exception {
  const ApiException({
    required this.code,
    required this.message,
    this.statusCode,
    this.errors,
    this.requestId,
    this.appMessage,
  });

  /// Lỗi do app tự tạo (không qua server): giữ [Tr] để UI hiện theo ngôn ngữ đang chọn.
  ApiException.app({required this.code, required Tr text, this.statusCode})
      : message = text.vi,
        appMessage = text,
        errors = null,
        requestId = null;

  /// Mã lỗi backend (`VALIDATION_ERROR`, `OUT_OF_STOCK`…) hoặc mã phía app
  /// [networkError] / [timeout] khi không tới được server.
  final String code;
  final String message;
  final int? statusCode;
  final Map<String, dynamic>? errors;
  final String? requestId;

  /// Có khi lỗi do app tạo; `null` = [message] do server trả (đã theo `Accept-Language`).
  final Tr? appMessage;

  /// Thông báo để hiện cho người dùng theo ngôn ngữ của [context].
  String messageOf(BuildContext context) => messageIn(AppLanguage.of(context));

  /// Thông báo dạng [Tr] để lưu vào state; đổi ngôn ngữ sau đó vẫn hiện đúng (lỗi server: cùng một chuỗi).
  Tr get text => appMessage ?? Tr(message);

  /// Như [messageOf] khi đã lấy ngôn ngữ trước `await` (tránh dùng context qua async gap).
  String messageIn(String language) => appMessage?.ofLanguage(language) ?? message;

  static const networkError = 'NETWORK_ERROR';
  static const timeout = 'TIMEOUT';
  static const parseError = 'PARSE_ERROR';

  /// Request bị chặn trước khi gửi vì phiên đã đổi (không tới server). Caller coi như kết quả cũ, bỏ qua.
  static const sessionChanged = 'SESSION_CHANGED';

  /// Body đúng envelope nhưng `data` không đúng kiểu app chờ.
  factory ApiException.parse() =>
      ApiException.app(code: parseError, text: AppStrings.unknownError);

  /// Đọc body lỗi; body không đúng envelope (proxy, HTML…) → SERVER_ERROR.
  factory ApiException.fromResponse(int? statusCode, Object? body) {
    if (body is Map<String, dynamic> && body['code'] is String) {
      final meta = body['meta'];
      return ApiException(
        code: body['code'] as String,
        message: (body['message'] as String?) ?? AppStrings.unknownError.vi,
        appMessage: body['message'] is String ? null : AppStrings.unknownError,
        statusCode: statusCode,
        errors: body['errors'] is Map<String, dynamic>
            ? body['errors'] as Map<String, dynamic>
            : null,
        requestId: meta is Map<String, dynamic> ? meta['request_id'] as String? : null,
      );
    }
    return ApiException.app(code: 'SERVER_ERROR', text: AppStrings.unknownError, statusCode: statusCode);
  }

  factory ApiException.fromDio(DioException e) {
    if (e.error is SessionChangedException) return ApiException.app(code: sessionChanged, text: AppStrings.unknownError);
    switch (e.type) {
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
        return ApiException.app(code: timeout, text: AppStrings.timeoutError);
      case DioExceptionType.connectionError:
        return ApiException.app(code: networkError, text: AppStrings.networkError);
      default:
        final res = e.response;
        if (res == null) {
          return ApiException.app(code: networkError, text: AppStrings.networkError);
        }
        return ApiException.fromResponse(res.statusCode, res.data);
    }
  }

  /// Thông báo lỗi đầu tiên của một field 422 (`errors.email[0]`).
  String? fieldError(String field) {
    final value = errors?[field];
    return value is List && value.isNotEmpty ? value.first.toString() : null;
  }

  @override
  String toString() => 'ApiException($code, $statusCode): $message';
}
