import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Giá trị đã lưu → [ThemeMode]; rỗng hoặc lạ → Sáng (mặc định).
ThemeMode parseThemeMode(String? value) => switch (value) {
      'dark' => ThemeMode.dark,
      'system' => ThemeMode.system,
      _ => ThemeMode.light,
    };

/// Lưu chế độ giao diện theo thiết bị, cùng kho với token nhưng khác key:
/// đăng xuất/hết phiên (`TokenStorage.clear`) chỉ xóa `auth_token`, không đụng key này.
class ThemeModeStorage {
  ThemeModeStorage([FlutterSecureStorage? storage])
      : _storage = storage ?? const FlutterSecureStorage();

  static const key = 'theme_mode';
  static const readTimeout = Duration(seconds: 2);
  final FlutterSecureStorage _storage;

  /// Lần đọc vẫn đang chạy sau khi [read] quá hạn chờ; hoàn tất bằng chế độ đã lưu, hoặc null nếu lỗi.
  Future<ThemeMode?>? lateRead;

  /// Không bao giờ ném lỗi: kho hỏng, chậm quá [readTimeout] hay giá trị lạ đều trả Sáng.
  /// Quá hạn chờ thì không bỏ lần đọc mà giữ ở [lateRead] để controller áp khi có kết quả.
  Future<ThemeMode> read() async {
    final pending = _storage.read(key: key);
    try {
      return parseThemeMode(await pending.timeout(readTimeout));
    } on TimeoutException {
      lateRead = pending.then<ThemeMode?>(parseThemeMode, onError: (_) => null);
      return ThemeMode.light;
    } catch (_) {
      return ThemeMode.light;
    }
  }

  /// Ném lỗi khi ghi thất bại để [ThemeModeController] giữ chế độ cũ.
  Future<void> write(ThemeMode mode) => _storage.write(key: key, value: mode.name);
}

final themeModeStorageProvider = Provider<ThemeModeStorage>((ref) => ThemeModeStorage());

/// Chế độ đọc sẵn trong `main()` trước `runApp` (chống nháy); test/mặc định = Sáng.
final initialThemeModeProvider = Provider<ThemeMode>((ref) => ThemeMode.light);

/// Nguồn chế độ giao diện duy nhất cho Customer và Shipper.
class ThemeModeController extends Notifier<ThemeMode> {
  ThemeMode? _late;
  // Đã có lần ghi thành công: từ đó kết quả đọc muộn (giá trị cũ) không bao giờ được áp; không hạ lại.
  bool _saved = false;
  int _pendingWrites = 0;
  // Ghi tuần tự: lần ghi sau chỉ bắt đầu khi lần trước xong → kho và giao diện giữ lựa chọn sau cùng.
  Future<void> _lastWrite = Future.value();

  @override
  ThemeMode build() {
    ref.read(themeModeStorageProvider).lateRead?.then((mode) {
      _late = mode;
      _applyLate();
    });
    return ref.read(initialThemeModeProvider);
  }

  /// Kết quả đọc muộn chỉ áp khi chưa lưu được lựa chọn nào và không còn lần ghi đang chạy; không ghi lại kho.
  void _applyLate() {
    if (_late != null && !_saved && _pendingWrites == 0 && ref.mounted) state = _late!;
  }

  /// Ghi kho trước rồi mới đổi giao diện. Ghi lỗi → giữ chế độ cũ và trả `false`
  /// để UI báo "không lưu được", không báo thành công giả.
  Future<bool> set(ThemeMode mode) async {
    final storage = ref.read(themeModeStorageProvider);
    // Phiên mở bằng Sáng tạm thời (lateRead) hoặc còn lần ghi khác đang chờ: vẫn ghi để kho giữ đúng lựa chọn này.
    if (mode == state && storage.lateRead == null && _pendingWrites == 0) return true;
    _pendingWrites++;
    final write = _lastWrite.then((_) => storage.write(mode));
    _lastWrite = write.then((_) {}, onError: (_) {});
    try {
      await write;
      _saved = true;
      if (ref.mounted) state = mode;
      return true;
    } catch (_) {
      return false;
    } finally {
      _pendingWrites--;
      _applyLate();
    }
  }
}

final themeModeControllerProvider =
    NotifierProvider<ThemeModeController, ThemeMode>(ThemeModeController.new);
