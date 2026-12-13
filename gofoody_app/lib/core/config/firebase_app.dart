import 'package:firebase_core/firebase_core.dart';

import 'env.dart';

Future<void>? _app;

/// Khởi tạo Firebase một lần, dùng chung cho chat (Firestore) và push (FCM). Lỗi → lần gọi sau thử lại.
/// Cấu hình lấy từ --dart-define (không dùng google-services.json).
Future<void> ensureFirebaseApp() => _app ??= () async {
      try {
        await Firebase.initializeApp(
          options: const FirebaseOptions(
            apiKey: Env.firebaseApiKey,
            appId: Env.firebaseAppId,
            messagingSenderId: Env.firebaseMessagingSenderId,
            projectId: Env.firebaseProjectId,
          ),
        );
      } catch (_) {
        _app = null;
        rethrow;
      }
    }();
