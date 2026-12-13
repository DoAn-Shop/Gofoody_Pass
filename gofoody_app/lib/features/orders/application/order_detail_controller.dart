import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/order_detail.dart';
import '../data/orders_repository.dart';

/// Chi tiết một đơn theo id. Mỗi id một provider; đổi tài khoản/đăng xuất → build lại, không giữ đơn của người trước.
/// Dựng lại khi thế hệ phiên đổi (kể cả cùng tài khoản đăng nhập lại); request gửi bằng vé của lần dựng.
final orderDetailProvider = FutureProvider.autoDispose.family<OrderDetail, int>((ref, id) async {
  // Chưa có người xem thì không gọi API; router tự đưa về đăng nhập.
  if (ref.watch(viewerIdProvider) == null) {
    throw ApiException.app(code: 'UNAUTHENTICATED', text: AppStrings.unknownError, statusCode: 401);
  }
  final repo = ref.watch(ordersRepositoryProvider);
  return repo.detail(id, ticket: await ref.sessionTicket());
// Không tự thử lại (kể cả mất mạng): chi tiết đơn còn dùng cho polling 15 s "lỗi im lặng" và GET xác minh sau
// hủy/thanh toán chưa rõ kết quả – thử lại ngầm sẽ đổi các luồng đó. Lỗi (404/403/mạng) hiện ngay, người dùng bấm "Thử lại".
}, retry: (_, _) => null);
