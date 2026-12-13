import 'dart:convert';
import 'dart:math';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Tối đa 3 tài khoản lưu trên máy, kể cả tài khoản hết hạn chưa gỡ. Đủ thì không tự loại bớt.
const maxSavedAccounts = 3;

enum SavedAccountStatus { valid, expired }

/// Metadata tối thiểu để hiện danh sách. Không phải nguồn phân quyền: danh tính luôn xác minh lại bằng
/// `GET /me`. Không lưu mật khẩu, ngày sinh, địa chỉ, đơn hàng hay toàn bộ AppUser.
class SavedAccount {
  const SavedAccount({
    required this.userId,
    required this.role,
    required this.name,
    this.credRef,
    this.avatarUrl,
    this.maskedId = '',
    this.status = SavedAccountStatus.valid,
  });

  final int userId;

  /// Mã ngẫu nhiên trỏ tới khóa credential; không chứa token. `null` = không còn credential (hết hạn).
  final String? credRef;
  final String role;
  final String name;
  final String? avatarUrl;
  final String maskedId;
  final SavedAccountStatus status;

  SavedAccount expired() => SavedAccount(
    userId: userId,
    role: role,
    name: name,
    avatarUrl: avatarUrl,
    maskedId: maskedId,
    status: SavedAccountStatus.expired,
  );

  Map<String, Object?> toJson() => {
    'user_id': userId,
    'cred': credRef,
    'role': role,
    'name': name,
    'avatar_url': avatarUrl,
    'masked_id': maskedId,
    'status': status.name,
  };

  static SavedAccount fromJson(Object? j) {
    if (j is! Map<String, dynamic>) throw const FormatException('account');
    final status = SavedAccountStatus.values.asNameMap()[j['status']];
    if (j['user_id'] is! int || j['role'] is! String || j['name'] is! String || status == null) {
      throw const FormatException('account');
    }
    return SavedAccount(
      userId: j['user_id'] as int,
      credRef: j['cred'] as String?,
      role: j['role'] as String,
      name: j['name'] as String,
      avatarUrl: j['avatar_url'] as String?,
      maskedId: (j['masked_id'] as String?) ?? '',
      status: status,
    );
  }

  /// Email `an@x.vn` → `a***@x.vn`; không có email thì SĐT chỉ giữ 3 số cuối.
  static String mask({String? email, String? phone}) {
    if (email != null && email.contains('@')) {
      final at = email.indexOf('@');
      return '${email.substring(0, min(1, at))}***${email.substring(at)}';
    }
    if (phone != null && phone.length > 3) return '***${phone.substring(phone.length - 3)}';
    return '';
  }

  @override
  String toString() => 'SavedAccount($userId, ${status.name})';
}

/// Danh sách tài khoản + con trỏ tài khoản đang dùng, lưu chung trong MỘT khóa để một lần ghi đổi cả hai
/// (không cần journal nhiều khóa). Không coi đó là transaction: [AccountRegistryStore] luôn đọc lại sau khi ghi.
class AccountRegistry {
  const AccountRegistry({this.accounts = const [], this.activeRef, this.pendingCleanup = const []});

  static const version = 1;

  final List<SavedAccount> accounts;
  final String? activeRef;

  /// Tài khoản đã rời danh sách (đăng xuất/gỡ) nhưng dữ liệu riêng trên máy (lịch sử tìm kiếm, nháp quiz)
  /// chưa dọn xong. Chỉ user id, không token/dữ liệu riêng. Ghi CÙNG lần ghi bỏ mục → tắt app giữa chừng vẫn còn dấu.
  final List<int> pendingCleanup;

  SavedAccount? get active =>
      activeRef == null ? null : accounts.where((a) => a.credRef == activeRef).firstOrNull;

  SavedAccount? byUser(int userId) => accounts.where((a) => a.userId == userId).firstOrNull;

  AccountRegistry _with({List<SavedAccount>? accounts, required String? activeRef, List<int>? pending}) =>
      AccountRegistry(accounts: accounts ?? this.accounts, activeRef: activeRef, pendingCleanup: pending ?? pendingCleanup);

  /// Thêm hoặc thay bản cùng `userId` (không tạo bản trùng). `null` = đã đủ [maxSavedAccounts] tài khoản khác.
  AccountRegistry? upsert(SavedAccount account, {required String? activeRef}) {
    final others = accounts.where((a) => a.userId != account.userId).toList();
    if (others.length >= maxSavedAccounts) return null;
    final i = accounts.indexWhere((a) => a.userId == account.userId);
    final next = [...accounts];
    i < 0 ? next.add(account) : next[i] = account;
    return _with(accounts: next, activeRef: activeRef);
  }

  AccountRegistry without(int? userId, {required String? activeRef}) =>
      _with(accounts: accounts.where((a) => a.userId != userId).toList(), activeRef: activeRef);

  /// Bỏ credential, giữ metadata để đăng nhập lại; vẫn tính vào giới hạn.
  AccountRegistry expire(int userId) => _with(
    accounts: [for (final a in accounts) a.userId == userId ? a.expired() : a],
    activeRef: byUser(userId)?.credRef == activeRef ? null : activeRef,
  );

  AccountRegistry markCleanup(int userId) => _with(activeRef: activeRef, pending: {...pendingCleanup, userId}.toList());

  AccountRegistry cleanupDone(int userId) =>
      _with(activeRef: activeRef, pending: pendingCleanup.where((id) => id != userId).toList());

  String encode() => jsonEncode({
    'version': version,
    'active': activeRef,
    'accounts': [for (final a in accounts) a.toJson()],
    if (pendingCleanup.isNotEmpty) 'pending_cleanup': pendingCleanup,
  });

  /// Ném [FormatException] khi hỏng; [UnsupportedRegistryVersion] khi phiên bản khác (bản app mới hơn đã ghi).
  static AccountRegistry decode(String raw) {
    final j = jsonDecode(raw);
    if (j is! Map<String, dynamic> || j['version'] is! int) throw const FormatException('registry');
    if (j['version'] != version) throw UnsupportedRegistryVersion(j['version'] as int);
    final list = j['accounts'];
    final active = j['active'];
    final pending = j['pending_cleanup'] ?? const <Object?>[];
    if (list is! List || (active != null && active is! String) || pending is! List || pending.any((e) => e is! int)) {
      throw const FormatException('registry');
    }
    final accounts = [for (final a in list) SavedAccount.fromJson(a)];
    final ids = accounts.map((a) => a.userId).toSet();
    final refs = accounts.map((a) => a.credRef).whereType<String>().toList();
    if (ids.length != accounts.length || accounts.length > maxSavedAccounts || refs.toSet().length != refs.length) {
      throw const FormatException('registry');
    }
    return AccountRegistry(accounts: accounts, activeRef: active as String?, pendingCleanup: pending.cast<int>());
  }
}

class UnsupportedRegistryVersion implements Exception {
  const UnsupportedRegistryVersion(this.version);
  final int version;
}

/// Phân biệt các kiểu lỗi registry; kiểu nào cũng không kích hoạt tài khoản và không ghi đè registry.
enum RegistryIssue { readFailed, malformed, unsupportedVersion }

/// `registry == null && issue == null` = registry thật sự chưa tồn tại.
typedef RegistryRead = ({AccountRegistry? registry, RegistryIssue? issue});

/// Ghi chưa chắc chắn: đọc lại không thấy đúng giá trị vừa ghi. Không kèm giá trị (có thể là token).
class StorageWriteException implements Exception {
  const StorageWriteException(this.key);
  final String key;

  @override
  String toString() => 'StorageWriteException(${key.startsWith(AccountRegistryStore.credPrefix) ? 'credential' : key})';
}

/// Đọc/ghi registry và credential trong secure storage sẵn có (không thêm package). Chỉ đụng khóa của mình:
/// [registryKey], [credPrefix]*, [legacyTokenKey]. Không bao giờ `deleteAll`.
class AccountRegistryStore {
  AccountRegistryStore([FlutterSecureStorage? storage]) : _storage = storage ?? const FlutterSecureStorage();

  static const registryKey = 'account_registry_v1';
  static const credPrefix = 'account_cred_';

  /// Khóa token một tài khoản của bản cài cũ; chỉ đọc khi registry chưa tồn tại (migration).
  static const legacyTokenKey = 'auth_token';

  final FlutterSecureStorage _storage;

  static final _random = Random.secure();

  /// 128 bit ngẫu nhiên; mỗi lần đăng nhập một mã mới nên credential cũ và credential thay thế không trùng mã.
  static String newRef() => List.generate(16, (_) => _random.nextInt(256).toRadixString(16).padLeft(2, '0')).join();

  Future<RegistryRead> read() async {
    final String? raw;
    try {
      raw = await _storage.read(key: registryKey);
    } catch (_) {
      return (registry: null, issue: RegistryIssue.readFailed);
    }
    if (raw == null) return (registry: null, issue: null);
    try {
      return (registry: AccountRegistry.decode(raw), issue: null);
    } on UnsupportedRegistryVersion {
      return (registry: null, issue: RegistryIssue.unsupportedVersion);
    } catch (_) {
      return (registry: null, issue: RegistryIssue.malformed);
    }
  }

  Future<void> write(AccountRegistry registry) => _put(registryKey, registry.encode());

  Future<String?> readCredential(String ref) => _storage.read(key: '$credPrefix$ref');

  Future<void> writeCredential(String ref, String token) => _put('$credPrefix$ref', token);

  Future<void> deleteCredential(String ref) => _storage.delete(key: '$credPrefix$ref');

  Future<String?> readLegacy() => _storage.read(key: legacyTokenKey);

  Future<void> deleteLegacy() => _storage.delete(key: legacyTokenKey);

  Future<void> deleteRegistry() => _storage.delete(key: registryKey);

  /// Xóa khóa credential không còn tài khoản nào trỏ tới (sót lại khi app bị tắt giữa hai lần ghi).
  /// Chỉ duyệt tên khóa có [credPrefix]; giá trị `readAll` trả về không rời khỏi hàm này.
  Future<void> sweepOrphans(AccountRegistry registry) async {
    final keep = registry.accounts.map((a) => a.credRef).whereType<String>().map((r) => '$credPrefix$r').toSet();
    final keys = (await _storage.readAll()).keys.toList();
    for (final key in keys) {
      if (key.startsWith(credPrefix) && !keep.contains(key)) await _storage.delete(key: key);
    }
  }

  /// Ghi rồi đọc lại: lệnh ghi báo lỗi nhưng thực ra đã ghi vẫn tính là thành công; đọc lại sai → ném.
  Future<void> _put(String key, String value) async {
    try {
      await _storage.write(key: key, value: value);
    } catch (_) {}
    String? back;
    try {
      back = await _storage.read(key: key);
    } catch (_) {}
    if (back != value) throw StorageWriteException(key);
  }
}
