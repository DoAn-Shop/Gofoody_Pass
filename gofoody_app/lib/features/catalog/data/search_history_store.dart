import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Lịch sử tìm kiếm cục bộ theo từng phạm vi (khách / từng tài khoản).
/// Mỗi phạm vi một khóa riêng, chỉ lưu danh sách từ khóa (mới nhất trước); không có token hay dữ liệu khác.
///
/// Mọi thao tác đọc/ghi/xóa chạy tuần tự qua một hàng đợi; [clear] tăng "epoch" của phạm vi ngay lúc gọi
/// nên lệnh ghi cũ (đã xếp hàng trước khi xóa, vd. lúc đăng xuất) bị bỏ, không khôi phục lịch sử đã xóa.
class SearchHistoryStore {
  SearchHistoryStore([this._storage = const FlutterSecureStorage()]);

  static const maxItems = 15;

  /// Giống `ProductIndexRequest` (`q` max:100): dài hơn thì server không nhận, không lưu.
  static const maxLength = 100;

  static const guestScope = 'guest';
  static String userScope(int userId) => 'user_$userId';
  static String keyOf(String scope) => 'search_history_v1_$scope';

  final FlutterSecureStorage _storage;
  final _epochs = <String, int>{};
  Future<void> _tail = Future.value();

  /// Bỏ khoảng trắng đầu/cuối, gộp khoảng trắng lặp; giữ nguyên dấu và hoa/thường để hiển thị.
  static String normalize(String raw) => raw.trim().replaceAll(RegExp(r'\s+'), ' ');

  /// Đưa [term] lên đầu, bỏ bản trùng không phân biệt hoa/thường (khác dấu là khác: "bò" ≠ "bơ"), giữ [maxItems].
  static List<String> push(List<String> items, String term) {
    final key = term.toLowerCase();
    return [term, ...items.where((e) => e.toLowerCase() != key)].take(maxItems).toList();
  }

  /// Số lần reset mọi tài khoản: cộng vào epoch của MỌI phạm vi tài khoản, kể cả phạm vi chưa có khóa lúc
  /// reset → lệnh ghi tạo trước reset bị bỏ dù khóa của nó chưa tồn tại khi liệt kê. Hai bộ đếm chỉ tăng nên tổng
  /// đổi mỗi lần một trong hai tăng.
  int _accountWipes = 0;

  int epoch(String scope) => (_epochs[scope] ?? 0) + (scope == guestScope ? 0 : _accountWipes);

  Future<T> _serial<T>(Future<T> Function() op) {
    final result = _tail.then((_) => op());
    _tail = result.then((_) {}, onError: (_) {});
    return result;
  }

  /// Dữ liệu hỏng/sai kiểu → rỗng (lần ghi sau ghi đè). Lỗi Keystore ném ra cho controller xử lý.
  Future<List<String>> read(String scope) => _serial(() async {
    final raw = await _storage.read(key: keyOf(scope));
    if (raw == null) return const <String>[];
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! List) return const <String>[];
      var items = <String>[];
      for (final v in decoded.reversed) {
        if (v is! String) continue;
        final term = normalize(v);
        if (term.isNotEmpty && term.length <= maxLength) items = push(items, term);
      }
      return items;
    } on FormatException {
      return const <String>[];
    }
  });

  /// false = bị bỏ vì phạm vi đã bị xóa sau khi lệnh này được tạo ([epoch] cũ).
  Future<bool> write(String scope, List<String> items, {required int epoch}) => _serial(() async {
    if (epoch != this.epoch(scope)) return false;
    await _storage.write(key: keyOf(scope), value: jsonEncode(items));
    return true;
  });

  /// Chỉ xóa khóa của [scope]; không đụng token, onboarding, giao diện, phạm vi khác hay `search_logs` backend.
  Future<void> clear(String scope) {
    _epochs[scope] = epoch(scope) + 1;
    return _serial(() => _storage.delete(key: keyOf(scope)));
  }

  /// Dùng khi đăng xuất và khi gỡ tài khoản khỏi máy. Lỗi → ném (vòng đời giữ dấu dọn, thử lại).
  Future<void> clearForAccount(int userId) => clear(userScope(userId));

  /// Reset tài khoản đã lưu: xóa lịch sử mọi phạm vi tài khoản, GIỮ phạm vi khách. Chỉ duyệt tên khóa.
  /// Liệt kê khóa TRONG hàng đợi (sau mọi lệnh ghi đã xếp trước) → không sót khóa do lệnh ghi đang chờ tạo.
  Future<void> clearAllAccounts() {
    _accountWipes++;
    return _serial(() async {
      final keys = (await _storage.readAll()).keys.where((k) => k.startsWith(keyOf('user_'))).toList();
      for (final k in keys) {
        await _storage.delete(key: k);
      }
    });
  }
}

final searchHistoryStoreProvider = Provider<SearchHistoryStore>((ref) => SearchHistoryStore());
