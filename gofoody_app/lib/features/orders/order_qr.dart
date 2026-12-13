import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_exception.dart';
import '../../core/session/session_coordinator.dart';
import '../auth/application/auth_controller.dart';
import '../catalog/data/catalog_repository.dart' show parseOrThrow;
import '../shipper/shipper_strings.dart';
import 'orders_strings.dart';

/// QR đơn. Nội dung QR là `qr_url` backend trả (`https://<host>/o/<token>`), app không tự ghép.
/// Hai đường vào cùng một màn: App Link `https://<host>/o/<token>` và QR cũ `gofoody://app/qr/<token>`.
/// QR chỉ chứa token ngẫu nhiên; chỉ mở chi tiết đơn sau khi backend kiểm quyền, không xác nhận giao, không thay OTP.
abstract final class OrderQr {
  static const routePattern = '/qr/:token';
  static const linkRoutePattern = '/o/:token';
  static final tokenPattern = RegExp(r'^[0-9a-f]{32}$');
}

/// Token → đường dẫn chi tiết đơn theo vai trò. id lấy từ backend (đã kiểm quyền), không từ QR.
/// Không có quyền / token lạ → backend trả cùng một 404 NOT_FOUND.
final orderQrTargetProvider = FutureProvider.autoDispose.family<String, String>(
  (ref, token) async {
    // Đích thuộc phiên đã hỏi (dựng lại khi thế hệ đổi; request mang vé đó) → không mở đơn của phiên trước
    // trong phiên mới. Vai trò đọc sau khi có vé, kiểm lại vé để không ghép vai trò phiên này với vé phiên khác.
    final t = await ref.sessionTicket();
    final shipper = (await ref.read(authControllerProvider.future))?.isShipper ?? false;
    if (!ref.read(sessionCoordinatorProvider).isCurrent(t)) {
      throw ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);
    }
    final res = await ref.read(apiClientProvider).get(shipper ? '/shipper/orders/qr/$token' : '/orders/qr/$token', ticket: t);
    final id = parseOrThrow(() => res.dataMap['id'] as int);
    return shipper ? ShipperRoutes.detail(id) : OrderRoutes.detail(id);
  },
  // Không tự thử lại: 404 là kết quả cuối (Riverpod 3 mặc định thử ~10 lần, ~25 s, dễ chạm throttle 20/phút);
  // lỗi mạng thì người dùng bấm "Thử lại".
  retry: (_, _) => null,
);
