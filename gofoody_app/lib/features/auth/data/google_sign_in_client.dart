import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_sign_in/google_sign_in.dart';

import '../../../core/config/env.dart';
import '../../../core/network/api_exception.dart';
import '../auth_strings.dart';

/// Lấy Google ID token để gửi `POST /auth/google`. Không lưu token, không log token.
class GoogleSignInClient {
  Future<void>? _init;

  /// google_sign_in 7: initialize() đúng một lần trước mọi lệnh khác; lỗi thì lần sau thử lại.
  Future<void> _ensureInit() => _init ??= GoogleSignIn.instance
      .initialize(serverClientId: Env.googleServerClientId)
      .catchError((Object e) {
        _init = null;
        throw e;
      });

  /// `null` = người dùng hủy chọn tài khoản (không báo lỗi).
  Future<String?> idToken() async {
    if (Env.googleServerClientId.isEmpty) {
      throw ApiException.app(code: 'GOOGLE_NOT_CONFIGURED', text: AuthStrings.googleNotConfigured);
    }
    try {
      await _ensureInit();
      final token = (await GoogleSignIn.instance.authenticate()).authentication.idToken;
      if (token == null || token.isEmpty) {
        throw const GoogleSignInException(code: GoogleSignInExceptionCode.unknownError);
      }
      return token;
    } on GoogleSignInException catch (e) {
      if (e.code == GoogleSignInExceptionCode.canceled || e.code == GoogleSignInExceptionCode.interrupted) {
        return null;
      }
      debugPrint('Google Sign-In lỗi: ${e.code.name}');
      final config = e.code == GoogleSignInExceptionCode.clientConfigurationError ||
          e.code == GoogleSignInExceptionCode.providerConfigurationError;
      throw ApiException.app(
        code: 'GOOGLE_SIGN_IN_FAILED',
        text: config ? AuthStrings.googleNotConfigured : AuthStrings.googleFailed,
      );
    }
  }

  /// Đăng xuất GoFoody thì quên tài khoản Google đã chọn (signOut, không disconnect). Lỗi bỏ qua.
  Future<void> signOut() async {
    if (Env.googleServerClientId.isEmpty) return;
    try {
      await _ensureInit();
      await GoogleSignIn.instance.signOut();
    } catch (e) {
      debugPrint('Google signOut lỗi: ${e.runtimeType}');
    }
  }
}

final googleSignInClientProvider = Provider<GoogleSignInClient>((ref) => GoogleSignInClient());
