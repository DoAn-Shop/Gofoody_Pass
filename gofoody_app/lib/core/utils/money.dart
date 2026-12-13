import 'package:intl/intl.dart';

final _vnd = NumberFormat.decimalPattern('vi_VN');

/// Tiền VND số nguyên từ backend → `9.000đ`.
String formatVnd(int amount) => '${_vnd.format(amount)}đ';
