import '../../../core/l10n/tr.dart';
import '../auth_strings.dart';

/// Kiểm form nhẹ giống luật backend; backend vẫn là nơi quyết định.
abstract final class AuthValidators {
  static final _email = RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$');
  static final _phone = RegExp(r'^0\d{9}$');
  static final _letter = RegExp(
    r'\p{L}',
    unicode: true,
  ); // như Password::letters() của Laravel
  static final _digit = RegExp(r'\d');
  static final _code = RegExp(r'^\d{6}$');

  static Tr? required(String? v) =>
      (v ?? '').trim().isEmpty ? AuthStrings.required : null;

  static Tr? name(String? v) {
    final s = (v ?? '').trim();
    if (s.isEmpty) return AuthStrings.required;
    return s.length < 2 || s.length > 100 ? AuthStrings.invalidName : null;
  }

  static Tr? email(String? v) {
    final s = (v ?? '').trim();
    if (s.isEmpty) return AuthStrings.required;
    return _email.hasMatch(s) ? null : AuthStrings.invalidEmail;
  }

  static Tr? phone(String? v) {
    final s = (v ?? '').trim();
    if (s.isEmpty) return AuthStrings.required;
    return _phone.hasMatch(s) ? null : AuthStrings.invalidPhone;
  }

  static Tr? password(String? v) {
    final s = v ?? '';
    if (s.isEmpty) return AuthStrings.required;
    return s.length >= 8 && _letter.hasMatch(s) && _digit.hasMatch(s)
        ? null
        : AuthStrings.weakPassword;
  }

  static Tr? Function(String?) confirm(String Function() password) =>
      (v) => (v ?? '').isEmpty
      ? AuthStrings.required
      : (v == password() ? null : AuthStrings.passwordMismatch);

  static Tr? code(String? v) {
    final s = (v ?? '').trim();
    if (s.isEmpty) return AuthStrings.required;
    return _code.hasMatch(s) ? null : AuthStrings.invalidCode;
  }
}
