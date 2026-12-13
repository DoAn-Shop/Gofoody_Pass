import 'api_exception.dart';

/// Chính sách retry cho provider chỉ đọc. Thay retry mặc định của Riverpod 3
/// (10 lần, chờ 0,2→6,4 s ≈ 38 s + thời gian request, thử lại cả 4xx/429).
/// Chỉ mất kết nối mới tự thử lại 1 lần sau 1 giây; lỗi HTTP (4xx/429/5xx), timeout, phiên đã đổi, dữ liệu sai
/// → hiện lỗi ngay để người dùng bấm "Thử lại". Chỉ áp cho `build()` (GET); thao tác ghi không đi qua retry này.
Duration? networkReadRetry(int retryCount, Object error) =>
    retryCount == 0 && error is ApiException && error.code == ApiException.networkError
        ? const Duration(seconds: 1)
        : null;
