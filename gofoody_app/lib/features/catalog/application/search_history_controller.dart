import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/session/session_coordinator.dart';
import '../../auth/application/auth_controller.dart';
import '../data/search_history_store.dart';

/// Phạm vi lịch sử đang dùng: khách / `user_<id>`; `null` khi phiên đang khởi động hoặc lỗi
/// (không đọc, không ghi, không hiện lịch sử của ai).
/// AppUser có thể chậm hơn phiên (đăng xuất: phiên đã rời A, AppUser còn A tới khi dọn xong) → phạm vi tài
/// khoản chỉ hợp lệ khi phiên đang dùng đúng tài khoản đó; lệch → `null`.
final searchHistoryScopeProvider = Provider<String?>((ref) {
  final account = ref.watch(sessionContextProvider.select((s) => s.accountId));
  return switch (ref.watch(authControllerProvider)) {
    AsyncData(:final value) => value == null
        ? SearchHistoryStore.guestScope
        : (value.id == account ? SearchHistoryStore.userScope(value.id) : null),
    _ => null,
  };
});

/// Lịch sử tìm kiếm của phạm vi hiện tại. Đổi phạm vi (đăng nhập/đăng xuất/hết phiên) → build lại,
/// kết quả đọc trễ của phạm vi cũ bị bỏ ([_gen]); lệnh ghi cũ bị store bỏ nhờ epoch.
class SearchHistoryController extends AsyncNotifier<List<String>> {
  SearchHistoryStore get _store => ref.read(searchHistoryStoreProvider);

  String? _scope;
  int _epoch = 0;
  int _gen = 0;

  /// Đọc thất bại → chỉ giữ trong bộ nhớ phiên này, không ghi đè dữ liệu cũ trên máy.
  bool _memoryOnly = false;

  @override
  Future<List<String>> build() async {
    final gen = ++_gen;
    // Cùng tài khoản đăng nhập lại → phạm vi không đổi nhưng thế hệ đổi; dựng lại để thao tác đang chờ của
    // thế hệ cũ bị bỏ (_settled). Lịch sử trên máy vẫn thuộc tài khoản, không bị xóa.
    ref.watch(sessionContextProvider.select((s) => s.generation));
    final scope = _scope = ref.watch(searchHistoryScopeProvider);
    _memoryOnly = false;
    if (scope == null) return const [];
    _epoch = _store.epoch(scope);
    try {
      return await _store.read(scope);
    } catch (_) {
      if (gen == _gen) _memoryOnly = true;
      return const [];
    }
  }

  /// Lượt tìm kiếm đã chốt (bấm Tìm, chọn lịch sử, mở SP từ kết quả). Rỗng/quá dài → bỏ qua.
  ///
  /// [expectedScope]: phạm vi lúc thao tác được khởi tạo (danh sách đang vẽ / hộp thoại mở); khác phạm vi
  /// hiện hành → bỏ, không đụng phạm vi mới (Checkpoint A). null = phạm vi hiện hành.
  Future<void> add(String raw, {String? expectedScope}) async {
    final term = SearchHistoryStore.normalize(raw);
    if (term.isEmpty || term.length > SearchHistoryStore.maxLength) return;
    await _mutate((items) => SearchHistoryStore.push(items, term), expectedScope: expectedScope);
  }

  /// false = chưa xóa được trên máy (đã tải lại đúng dữ liệu đang lưu) hoặc phạm vi đã đổi.
  Future<bool> remove(String term, {String? expectedScope}) =>
      _mutate((items) => [...items.where((e) => e != term)], resyncOnFailure: true, expectedScope: expectedScope);

  /// Chỉ xóa phạm vi hiện tại, chỉ trên máy (không đụng `search_logs` backend).
  Future<bool> clear({String? expectedScope}) async {
    final gen = _gen;
    final scope = _scope;
    if (scope == null || (expectedScope != null && expectedScope != scope) || !await _settled(gen)) return false;
    final deleting = _store.clear(scope);
    _epoch = _store.epoch(scope); // lệnh ghi đã xếp hàng trước đó (epoch cũ) bị bỏ
    state = const AsyncData([]);
    try {
      await deleting;
      return true;
    } catch (_) {
      if (gen == _gen) ref.invalidateSelf();
      return false;
    }
  }

  /// Chờ lần đọc đầu xong (thêm khi đang tải không làm mất dữ liệu cũ); false nếu phạm vi đã đổi trong lúc chờ.
  Future<bool> _settled(int gen) async {
    try {
      await future;
    } catch (_) {}
    // Kiểm lại phạm vi thật (phòng provider chưa kịp build lại sau khi hết phiên/đổi tài khoản).
    return gen == _gen && state.hasValue && ref.read(searchHistoryScopeProvider) == _scope;
  }

  Future<bool> _mutate(
    List<String> Function(List<String>) change, {
    bool resyncOnFailure = false,
    String? expectedScope,
  }) async {
    final gen = _gen;
    final scope = _scope;
    if (scope == null || (expectedScope != null && expectedScope != scope) || !await _settled(gen)) return false;
    // Đọc state sau khi chờ (không dùng kết quả đã chụp) để hai thao tác liền nhau không ghi đè nhau.
    final next = change(state.requireValue);
    state = AsyncData(next);
    if (_memoryOnly) return false;
    try {
      return await _store.write(scope, next, epoch: _epoch);
    } catch (_) {
      if (resyncOnFailure && gen == _gen) ref.invalidateSelf();
      return false;
    }
  }
}

final searchHistoryProvider = AsyncNotifierProvider<SearchHistoryController, List<String>>(SearchHistoryController.new);
