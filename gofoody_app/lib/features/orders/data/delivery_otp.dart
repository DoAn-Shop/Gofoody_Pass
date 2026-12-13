/// Mã OTP giao hàng của khách: `GET /orders/{id}/delivery-otp` và kết quả tạo lại mã.
/// Mã do backend sinh và xác minh; app chỉ hiển thị.
class DeliveryOtp {
  const DeliveryOtp({
    required this.otp,
    required this.expiresAt,
    required this.attemptsLeft,
    required this.lockedUntil,
    required this.regenerationsLeft,
  });

  final String otp;
  final DateTime expiresAt;

  /// Số lần shipper còn được nhập sai; 0 khi đang khóa.
  final int attemptsLeft;

  /// null khi không bị khóa.
  final DateTime? lockedUntil;
  final int regenerationsLeft;

  /// Backend vẫn có thể trả 200 với mã đã quá hạn, nên app tự so với giờ máy.
  bool isExpired(DateTime now) => !now.isBefore(expiresAt);

  bool isLocked(DateTime now) => lockedUntil != null && now.isBefore(lockedUntil!);

  factory DeliveryOtp.fromJson(Map<String, dynamic> j) => DeliveryOtp(
        otp: j['otp'] as String,
        expiresAt: DateTime.parse(j['expires_at'] as String),
        attemptsLeft: j['attempts_left'] as int,
        lockedUntil: j['locked_until'] == null ? null : DateTime.parse(j['locked_until'] as String),
        regenerationsLeft: j['regenerations_left'] as int,
      );

  // Không để mã lọt vào log/thông báo lỗi khi đối tượng bị in ra.
  @override
  String toString() => 'DeliveryOtp(expiresAt: $expiresAt, attemptsLeft: $attemptsLeft, '
      'lockedUntil: $lockedUntil, regenerationsLeft: $regenerationsLeft)';
}
