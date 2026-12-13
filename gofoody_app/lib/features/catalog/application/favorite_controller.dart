import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../data/catalog_repository.dart';
import '../data/product.dart';
import 'catalog_providers.dart';
import 'product_list_controller.dart';

/// Tim đã đổi trong phiên này, theo id SP: đè lên `is_favorite` từ server để mọi màn hiện giống nhau.
/// Đổi người dùng → map rỗng (catalog cũng tải lại theo [viewerIdProvider]).
class FavoriteController extends Notifier<Map<int, bool>> {
  final _pending = <int>{};

  @override
  Map<int, bool> build() {
    ref.watch(viewerIdProvider);
    ref.watch(sessionContextProvider.select((s) => s.generation)); // cùng tài khoản đăng nhập lại cũng xóa
    _pending.clear();
    return const {};
  }

  bool isFavorite(Product p) => state[p.id] ?? p.isFavorite;

  /// Đổi tim ngay; server lỗi → trả lại như cũ rồi ném lỗi cho màn hình báo SnackBar.
  /// Đang gửi cho SP này thì bỏ qua lần bấm thêm.
  ///
  /// Thẻ SP là màn công khai → thao tác thuộc phiên lúc bấm (vé chụp trước mọi await). Phiên đổi trong
  /// lúc chờ → không làm mới/khôi phục tim của phiên mới, báo `SESSION_CHANGED` thay lỗi của phiên cũ.
  /// [origin] = vé của phiên lúc nút được dựng (cùng thế hệ với dữ liệu `is_favorite` nó đang hiện). Nút dựng ở
  /// phiên cũ → từ chối trước mọi cập nhật/gửi, không lấy vé phiên mới lúc bấm.
  Future<void> toggle(Product p, {SessionTicket? origin}) async {
    final t = origin ?? ref.read(sessionCoordinatorProvider).captureTicket();
    if (!ref.isLive(t)) throw ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);
    if (!_pending.add(p.id)) return;
    final next = !isFavorite(p);
    state = {...state, p.id: next};
    try {
      await ref.read(catalogRepositoryProvider).setFavorite(p.id, next, ticket: t);
      if (ref.isLive(t)) ref.invalidate(favoriteListProvider);
    } catch (_) {
      if (!ref.isLive(t)) throw ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);
      state = {...state, p.id: !next};
      rethrow;
    } finally {
      if (ref.isLive(t)) _pending.remove(p.id); // phiên mới đã có tập riêng (build xóa), không mở khóa hộ
    }
  }
}

final favoriteControllerProvider =
    NotifierProvider<FavoriteController, Map<int, bool>>(FavoriteController.new);
