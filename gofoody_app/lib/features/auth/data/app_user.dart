import '../../../core/network/api_exception.dart';

/// Người dùng đang đăng nhập, khớp `UserResource` của backend.
class AppUser {
  const AppUser({
    required this.id,
    required this.name,
    required this.email,
    required this.phone,
    required this.role,
    this.customerType,
    this.avatarUrl,
    this.birthDate,
    this.personalAddress,
    this.locale = 'vi',
  });

  final int id;
  final String name;
  final String email;
  final String? phone;
  final String role;
  final String? customerType;
  final String? avatarUrl;

  /// Ngày thuần (giờ địa phương 00:00), không đổi UTC để không lệch ngày.
  final DateTime? birthDate;

  /// Chỉ khách có; không liên quan địa chỉ giao hàng (`/addresses`).
  final String? personalAddress;
  final String locale;

  bool get isShipper => role == 'shipper';

  /// Sai kiểu → [ApiException.parse] để form/màn hình hiện lỗi chung thay vì crash.
  factory AppUser.fromJson(Map<String, dynamic> json) {
    try {
      return AppUser(
        id: json['id'] as int,
        name: json['name'] as String,
        email: json['email'] as String,
        phone: json['phone'] as String?,
        role: json['role'] as String,
        customerType: json['customer_type'] as String?,
        avatarUrl: json['avatar_url'] as String?,
        birthDate: parseDateOnly(json['birth_date'] as String?),
        personalAddress: json['personal_address'] as String?,
        locale: (json['locale'] as String?) ?? 'vi',
      );
    } on TypeError {
      throw ApiException.parse();
    } on FormatException {
      throw ApiException.parse();
    }
  }

  /// `yyyy-MM-dd` → DateTime địa phương; sai định dạng hoặc ngày không có thật (2023-02-30) → FormatException.
  static DateTime? parseDateOnly(String? value) {
    if (value == null) return null;
    final m = RegExp(r'^(\d{4})-(\d{2})-(\d{2})$').firstMatch(value);
    if (m == null) throw FormatException('birth_date', value);
    final d = DateTime(int.parse(m[1]!), int.parse(m[2]!), int.parse(m[3]!));
    if (d.month != int.parse(m[2]!) || d.day != int.parse(m[3]!)) throw FormatException('birth_date', value);
    return d;
  }
}
