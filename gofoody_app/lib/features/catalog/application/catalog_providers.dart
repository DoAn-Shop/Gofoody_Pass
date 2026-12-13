import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/locale_controller.dart';
import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../auth/application/auth_controller.dart';
import '../data/catalog_repository.dart';
import '../data/product.dart';

/// Id người xem; catalog `watch` provider này để tải lại khi đăng nhập/đăng xuất
/// (`is_favorite` chỉ đúng khi gửi token khách).
final viewerIdProvider =
    Provider<int?>((ref) => ref.watch(authControllerProvider.select((a) => a.value?.id)));

// Thẻ SP mang `is_favorite` riêng người xem → dựng lại theo thế hệ phiên (cả cùng tài khoản đăng nhập lại),
// request mang vé của phiên đó (phản hồi trễ của phiên cũ bị bỏ). Danh mục công khai giữ cache.
final homeProvider = FutureProvider<HomeData>((ref) async {
  ref.watch(viewerIdProvider);
  // Banner/tên danh mục do backend dịch theo Accept-Language → đổi vi/en thì tải lại.
  ref.watch(effectiveLanguageProvider);
  final repo = ref.watch(catalogRepositoryProvider);
  return repo.home(ticket: await ref.sessionTicket());
}, retry: networkReadRetry);

final categoriesProvider = FutureProvider<List<Category>>(
    (ref) => ref.watch(catalogRepositoryProvider).categories(),
    retry: networkReadRetry);

final productDetailProvider = FutureProvider.autoDispose.family<ProductDetail, int>((ref, id) async {
  ref.watch(viewerIdProvider);
  final repo = ref.watch(catalogRepositoryProvider);
  return repo.product(id, ticket: await ref.sessionTicket()); // như homeProvider
}, retry: networkReadRetry);
