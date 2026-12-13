import '../session/session_coordinator.dart';

export '../session/session_coordinator.dart';

/// Kho token một khóa `auth_token` được thay bằng [SessionCoordinator] (registry nhiều tài khoản,
/// migrate `auth_token` cũ). Giữ tên cũ để `main.dart`, onboarding và test sẵn có không phải đổi.
typedef TokenStorage = SessionCoordinator;

final tokenStorageProvider = sessionCoordinatorProvider;
