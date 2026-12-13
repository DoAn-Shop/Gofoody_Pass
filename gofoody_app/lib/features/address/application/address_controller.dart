import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/address.dart';
import '../data/address_repository.dart';

/// Sổ địa chỉ của người đang xem. Sau mỗi thao tác tải lại cả danh sách:
/// backend tự đổi mặc định (địa chỉ đầu tiên, xóa mặc định) và sắp xếp lại.
///
/// Sổ thuộc phiên của [_ticket]; thao tác gửi bằng đúng vé đó. Phiên đổi trong lúc chờ → không tải lại
/// sổ của phiên mới, báo `SESSION_CHANGED` (server có thể đã ghi).
class AddressController extends AsyncNotifier<List<Address>> {
  SessionTicket? _ticket;

  @override
  Future<List<Address>> build() async {
    final viewer = ref.watch(viewerIdProvider);
    final repo = ref.watch(addressRepositoryProvider);
    _ticket = null;
    final t = _ticket = await ref.sessionTicket();
    if (viewer == null) return const [];
    return repo.list(ticket: t);
  }

  /// [id] null → tạo mới.
  /// [origin] = vé của form mở ra (phiên đã đổi → `SESSION_CHANGED`, không lưu vào sổ phiên mới).
  Future<Address> save(AddressInput input, {int? id, SessionTicket? origin}) =>
      _run((r, t) => id == null ? r.create(input, ticket: t) : r.update(id, input, ticket: t), origin);

  Future<void> setDefault(Address a) async {
    _ensureOwned(a);
    await save(a.toInput(isDefault: true), id: a.id);
  }

  Future<void> remove(Address a) async {
    _ensureOwned(a);
    await _run((r, t) => r.delete(a.id, ticket: t));
  }

  /// Địa chỉ phải thuộc sổ đang hiện của phiên này (đối tượng của sổ phiên trước → không gửi; fail-closed khi dựng lại).
  void _ensureOwned(Address a) {
    if (!(state.ownedValue?.any((x) => x.id == a.id) ?? false)) throw _changed;
  }

  static ApiException get _changed =>
      ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);

  Future<T> _run<T>(Future<T> Function(AddressRepository r, SessionTicket t) call, [SessionTicket? origin]) async {
    final t = origin ?? _ticket ?? ref.read(sessionCoordinatorProvider).captureTicket(); // sổ chưa dựng tới bước lấy vé
    if (!ref.isLive(t)) throw _changed;
    try {
      final result = await call(ref.read(addressRepositoryProvider), t);
      if (!ref.isLive(t)) throw _changed;
      ref.invalidateSelf();
      return result;
    } on ApiException catch (e) {
      if (e.code == ApiException.sessionChanged || !ref.isLive(t)) throw _changed;
      // 404: địa chỉ đã bị xóa ở nơi khác → tải lại cho khớp server.
      if (e.statusCode == 404) ref.invalidateSelf();
      rethrow;
    }
  }
}

final addressControllerProvider =
    AsyncNotifierProvider<AddressController, List<Address>>(AddressController.new, retry: networkReadRetry);
