import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart' show SessionTicket, SessionOwnedRef;
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import 'minigame_models.dart';

/// API Minigame. App không gửi kết quả/điểm: chỉ gửi "quay" hoặc lựa chọn đáp án.
class MinigameRepository {
  MinigameRepository(this._api);

  final ApiClient _api;

  // [ticket] ở hub/spin/rewards = vé phiên của màn (lượt quay, voucher trúng là của người dùng).
  Future<MinigameHub> hub({SessionTicket? ticket}) async {
    final res = await _api.get('/minigame', ticket: ticket);
    return parseOrThrow(() => MinigameHub.fromJson(res.dataMap));
  }

  /// Gọi lại sau khi mất mạng trả đúng lượt đã quay (already_played), không phát thêm mã.
  Future<SpinResult> spin({SessionTicket? ticket}) async {
    final res = await _api.post('/minigame/lucky-spin/spins', ticket: ticket);
    return parseOrThrow(() => SpinResult.fromJson(res.dataMap));
  }

  /// Bắt đầu hoặc tiếp tục lượt hôm nay (server trả lại lượt đang làm nếu có).
  /// [ticket]: vé của phiên lúc màn quiz bắt đầu; phiên đã đổi → request bị chặn, không gửi bằng phiên mới.
  Future<QuizAttempt> startQuiz({SessionTicket? ticket}) async {
    final res = await _api.post('/minigame/ingredient-quiz/attempts', ticket: ticket);
    return parseOrThrow(() => QuizAttempt.fromJson(res.dataMap));
  }

  Future<QuizAttempt> submitQuiz(int id, List<int?> answers, {SessionTicket? ticket}) async {
    final res = await _api.post(
      '/minigame/ingredient-quiz/attempts/$id/submit',
      data: {'answers': answers},
      ticket: ticket,
    );
    return parseOrThrow(() => QuizAttempt.fromJson(res.dataMap));
  }

  Future<RewardPage> rewards({int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/minigame/rewards', query: {'page': page}, ticket: ticket);
    return parseOrThrow(() => RewardPage(
          items: [for (final r in res.dataList) RewardItem.fromJson(r)],
          page: res.meta?['current_page'] as int? ?? page,
          lastPage: res.meta?['last_page'] as int? ?? page,
        ));
  }
}

final minigameRepositoryProvider =
    Provider<MinigameRepository>((ref) => MinigameRepository(ref.watch(apiClientProvider)));

/// autoDispose: rời màn rồi quay lại thì tải lại (lượt/ngân sách đổi theo thời gian thực).
final minigameHubProvider =
    FutureProvider.autoDispose<MinigameHub>((ref) async {
  final repo = ref.watch(minigameRepositoryProvider);
  return repo.hub(ticket: await ref.sessionTicket()); // lượt/ngân sách là của người dùng → theo thế hệ phiên
}, retry: networkReadRetry);

/// Nháp lựa chọn quiz: CHỈ lưu trên máy này (Keystore), gắn user_id + attempt_id, chỉ chứa chỉ số người chơi chọn
/// (không có đáp án đúng). Mỗi tài khoản một khóa ([keyOf]) → B không ghi đè nháp của A; đăng xuất/gỡ
/// tài khoản xóa đúng khóa của tài khoản đó. Đọc/ghi/xóa tuần tự; [clearForAccount] tăng epoch nên lệnh ghi cũ bị bỏ.
/// shortcut: không đồng bộ giữa các máy; cần thì thêm API lưu nháp (phải phê duyệt riêng).
class QuizDraftStore {
  QuizDraftStore([this._storage = const FlutterSecureStorage()]);

  /// Khóa một-tài-khoản kiểu cũ (payload có user_id): chỉ đọc để chuyển sang khóa của đúng chủ.
  static const key = 'minigame_quiz_draft';
  static String keyOf(int userId) => '${key}_u$userId';

  final FlutterSecureStorage _storage;
  final _epochs = <int, int>{};
  Future<void> _tail = Future.value();

  /// Số lần reset mọi tài khoản: lệnh ghi tạo trước reset bị bỏ kể cả khi khóa của nó chưa tồn tại lúc liệt kê.
  int _wipes = 0;

  int epoch(int userId) => (_epochs[userId] ?? 0) + _wipes;

  Future<T> _serial<T>(Future<T> Function() op) {
    final result = _tail.then((_) => op());
    _tail = result.then((_) {}, onError: (_) {});
    return result;
  }

  static Object? _owner(String raw) {
    try {
      final j = jsonDecode(raw);
      return j is Map ? j['user_id'] : null;
    } catch (_) {
      return null;
    }
  }

  /// `null` nếu không có nháp hợp lệ cho đúng tài khoản + lượt + bộ câu hỏi này.
  Future<List<int?>?> read(int userId, QuizAttempt attempt) => _serial(() async {
    try {
      final raw = await _storage.read(key: keyOf(userId)) ?? await _migrate(userId);
      if (raw == null) return null;
      final j = jsonDecode(raw) as Map<String, dynamic>;
      if (j['user_id'] != userId || j['attempt_id'] != attempt.id) return null;
      final answers = [for (final v in j['answers'] as List) v as int?];
      if (answers.length != attempt.questions.length) return null;
      for (var i = 0; i < answers.length; i++) {
        final v = answers[i];
        if (v != null && (v < 0 || v >= attempt.questions[i].options.length)) return null;
      }
      return answers;
    } catch (_) {
      return null; // nháp hỏng/Keystore lỗi → làm bài từ đầu, không chặn quiz
    }
  });

  /// Nháp khóa cũ chỉ chuyển khi payload ghi đúng [userId]; của người khác/không rõ chủ thì để nguyên (không gán cho
  /// tài khoản đang dùng, không nhân bản). Khóa cũ chỉ xóa sau khi đã ghi khóa mới.
  Future<String?> _migrate(int userId) async {
    final raw = await _storage.read(key: key);
    if (raw == null || _owner(raw) != userId) return null;
    await _storage.write(key: keyOf(userId), value: raw);
    await _storage.delete(key: key);
    return raw;
  }

  /// [epoch]: lấy lúc màn quiz xác định tài khoản; tài khoản đã bị dọn sau đó → bỏ, không khôi phục nháp đã xóa.
  Future<void> write(int userId, int attemptId, List<int?> answers, {int? epoch}) => _serial(() async {
    if (epoch != null && epoch != this.epoch(userId)) return;
    try {
      await _storage.write(
        key: keyOf(userId),
        value: jsonEncode({'user_id': userId, 'attempt_id': attemptId, 'answers': answers}),
      );
    } catch (_) {} // lưu nháp là tiện ích, lỗi không ảnh hưởng bài làm
  });

  Future<void> _delete(int userId) async {
    await _storage.delete(key: keyOf(userId));
    final legacy = await _storage.read(key: key);
    if (legacy != null && _owner(legacy) == userId) await _storage.delete(key: key);
  }

  /// Lượt đã chốt/hết hạn → bỏ nháp (tiện ích: lỗi bỏ qua).
  Future<void> clear(int userId) => _serial(() async {
    try {
      await _delete(userId);
    } catch (_) {}
  });

  /// Đăng xuất/gỡ tài khoản: chặn lệnh ghi cũ rồi xóa nháp của đúng tài khoản (cả nháp khóa cũ của nó). Lỗi → ném
  /// để vòng đời giữ dấu dọn và thử lại.
  Future<void> clearForAccount(int userId) {
    _epochs[userId] = epoch(userId) + 1;
    return _serial(() => _delete(userId));
  }

  /// Reset tài khoản đã lưu: xóa nháp mọi tài khoản + khóa cũ. Chỉ duyệt tên khóa.
  /// Liệt kê khóa TRONG hàng đợi → không sót khóa do lệnh ghi đang chờ tạo ra.
  Future<void> clearAllAccounts() {
    _wipes++;
    return _serial(() async {
      final keys = (await _storage.readAll()).keys.where((k) => k == key || k.startsWith('${key}_u')).toList();
      for (final k in keys) {
        await _storage.delete(key: k);
      }
    });
  }
}

final quizDraftStoreProvider = Provider<QuizDraftStore>((ref) => QuizDraftStore());
