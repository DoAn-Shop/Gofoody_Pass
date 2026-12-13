import 'api_exception.dart';

/// Phản hồi thành công `{success, message, data, errors, meta}`.
class ApiResponse {
  const ApiResponse({required this.data, required this.message, this.meta});

  final Object? data;
  final String message;
  final Map<String, dynamic>? meta;

  factory ApiResponse.fromBody(int? statusCode, Object? body) {
    if (body is! Map<String, dynamic> || body['success'] != true) {
      throw ApiException.fromResponse(statusCode, body);
    }
    final meta = body['meta'];
    return ApiResponse(
      data: body['data'],
      message: (body['message'] as String?) ?? '',
      meta: meta is Map<String, dynamic> ? meta : null,
    );
  }

  /// `data` sai kiểu → [ApiException.parseError] thay vì TypeError.
  Map<String, dynamic> get dataMap {
    final d = data;
    if (d is Map<String, dynamic>) return d;
    throw ApiException.parse();
  }

  List<Map<String, dynamic>> get dataList {
    final d = data;
    if (d is List && d.every((e) => e is Map<String, dynamic>)) {
      return d.cast<Map<String, dynamic>>();
    }
    throw ApiException.parse();
  }
}
