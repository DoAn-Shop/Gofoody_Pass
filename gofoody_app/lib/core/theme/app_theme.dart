import 'package:flutter/material.dart';

/// Token màu thương hiệu.
abstract final class AppColors {
  static const leaf = Color(0xFF1F7A4D);
  static const herb = Color(0xFF0F3D2E);
  static const mint = Color(0xFFEEF5EF);
  static const paper = Color(0xFFFFFFFF);
  static const tag = Color(0xFFFFD84D); // chỉ cho thẻ giá và mã OTP
  static const tomato = Color(0xFFE5432F);
  static const ink = Color(0xFF1B2620);
  static const muted = Color(0xFF5E6B63);
  static const line = Color(0xFFDCE5DE);
}

/// Bảng màu tối: nền xanh rất đậm, chữ sáng ấm, không đảo màu.
/// Widget đọc qua [ColorScheme]/[StatusColors], không dùng trực tiếp.
abstract final class AppDarkColors {
  static const surface = Color(0xFF121A16);
  static const surfaceLow = Color(0xFF1B2620); // nền phụ: header, bong bóng bot
  static const text = Color(0xFFE6EEE8);
  static const textMuted = Color(0xFFA3B1A8);
  static const heading = Color(0xFFA8D5B9);
  static const accent = Color(0xFF6CC79A); // link, nền nút chính (chữ trên nút = herb)
  static const outline = Color(0xFF66796D); // viền ô nhập, ≥ 3:1 trên surface
  static const line = Color(0xFF3A4A40); // viền trang trí, đường kẻ
  static const error = Color(0xFFFF8A7A);
  static const onError = Color(0xFF3B1612);
}

/// Chữ lỗi bản sáng: `tomato` chỉ đạt 4,06:1 trên nền trắng (H4) → chữ dùng tông đậm hơn,
/// trùng `--tomato-text` của Admin. `tomato` vẫn dùng cho icon/badge.
const _lightErrorText = Color(0xFFC7351F);

/// Viền ô nhập bản sáng ≥ 3:1 trên paper (WCAG 1.4.11); `line` giữ cho thẻ và đường kẻ.
const _lightInputOutline = Color(0xFF7F9086);

/// Màu trạng thái theo ngữ nghĩa (chờ / lỗi / thành công / trung tính / sao đánh giá).
/// Bản sáng = giá trị badge đơn hàng và sao đánh giá đang dùng; bản tối theo bảng màu tối.
@immutable
class StatusColors extends ThemeExtension<StatusColors> {
  const StatusColors({
    required this.warnBg,
    required this.warnFg,
    required this.dangerBg,
    required this.dangerFg,
    required this.successBg,
    required this.successFg,
    required this.neutralBg,
    required this.neutralFg,
    required this.star,
  });

  final Color warnBg, warnFg, dangerBg, dangerFg, successBg, successFg, neutralBg, neutralFg, star;

  static const light = StatusColors(
    warnBg: Color(0xFFFFF3C4),
    warnFg: Color(0xFF6B4E00),
    dangerBg: Color(0xFFFDE8E5),
    dangerFg: Color(0xFFB3261E),
    successBg: AppColors.mint,
    successFg: AppColors.herb,
    neutralBg: AppColors.line,
    neutralFg: AppColors.ink,
    star: Color(0xFFB26A00),
  );

  static const dark = StatusColors(
    warnBg: Color(0xFF3A2A0A),
    warnFg: Color(0xFFFFC870),
    dangerBg: Color(0xFF3B1612),
    dangerFg: AppDarkColors.error,
    successBg: Color(0xFF13301F),
    successFg: Color(0xFF8FD6AE),
    neutralBg: Color(0xFF2A3630),
    neutralFg: AppDarkColors.text,
    star: Color(0xFFFFC870),
  );

  static StatusColors of(BuildContext context) =>
      Theme.of(context).extension<StatusColors>() ?? light;

  @override
  StatusColors copyWith({
    Color? warnBg,
    Color? warnFg,
    Color? dangerBg,
    Color? dangerFg,
    Color? successBg,
    Color? successFg,
    Color? neutralBg,
    Color? neutralFg,
    Color? star,
  }) =>
      StatusColors(
        warnBg: warnBg ?? this.warnBg,
        warnFg: warnFg ?? this.warnFg,
        dangerBg: dangerBg ?? this.dangerBg,
        dangerFg: dangerFg ?? this.dangerFg,
        successBg: successBg ?? this.successBg,
        successFg: successFg ?? this.successFg,
        neutralBg: neutralBg ?? this.neutralBg,
        neutralFg: neutralFg ?? this.neutralFg,
        star: star ?? this.star,
      );

  @override
  StatusColors lerp(StatusColors? other, double t) {
    if (other == null) return this;
    Color l(Color a, Color b) => Color.lerp(a, b, t)!;
    return StatusColors(
      warnBg: l(warnBg, other.warnBg),
      warnFg: l(warnFg, other.warnFg),
      dangerBg: l(dangerBg, other.dangerBg),
      dangerFg: l(dangerFg, other.dangerFg),
      successBg: l(successBg, other.successBg),
      successFg: l(successFg, other.successFg),
      neutralBg: l(neutralBg, other.neutralBg),
      neutralFg: l(neutralFg, other.neutralFg),
      star: l(star, other.star),
    );
  }
}

/// Bo góc theo vai trò ngữ nghĩa.
/// Góc vuông/bo nhẹ theo chuẩn màn Checkout và Onboarding; [chip] chỉ cho hình viên thuốc có chủ đích.
abstract final class AppRadius {
  static const chip = 999.0; // pill có chủ đích – không dùng cho badge/nút/bộ lọc
  static const badge = 2.0;
  static const field = 4.0;
  static const button = 4.0;
  static const control = 4.0; // chip lọc, bộ chọn số lượng, chỉ báo tab NavigationBar
  static const card = 6.0;
  static const dialog = 8.0;
  static const sheet = 12.0; // chỉ hai góc trên
}

abstract final class AppSpacing {
  static const xs = 4.0;
  static const sm = 8.0;
  static const md = 12.0;
  static const screen = 16.0;
  static const lg = 24.0;
}

abstract final class AppOpacity {
  /// SP hết hàng / ngừng bán hiện mờ.
  static const soldOut = 0.5;
}

abstract final class AppTextStyles {
  /// Giá tiền: 13 (thẻ) / 20 (chi tiết), 800, chữ số đều.
  static TextStyle price({double size = 13, Color color = AppColors.herb}) => TextStyle(
        fontSize: size,
        fontWeight: FontWeight.w800,
        color: color,
        fontFeatures: const [FontFeature.tabularFigures()],
      );
}

/// ColorScheme theo chế độ. Bản sáng giữ giá trị gốc, chỉ đổi `error` (chữ lỗi)
/// và `outline` (viền ô nhập) vì không đạt tương phản (H4).
ColorScheme _scheme(Brightness brightness) {
  final base = ColorScheme.fromSeed(seedColor: AppColors.leaf, brightness: brightness);
  if (brightness == Brightness.light) {
    return base.copyWith(
      primary: AppColors.leaf,
      onPrimary: AppColors.paper,
      secondary: AppColors.herb,
      onSecondary: AppColors.paper,
      tertiary: AppColors.tag,
      onTertiary: AppColors.herb,
      error: _lightErrorText,
      onError: AppColors.paper,
      surface: AppColors.paper,
      onSurface: AppColors.ink,
      onSurfaceVariant: AppColors.muted,
      surfaceContainerLow: AppColors.mint,
      outline: _lightInputOutline,
      outlineVariant: AppColors.line,
    );
  }
  return base.copyWith(
    primary: AppDarkColors.accent,
    onPrimary: AppColors.herb,
    secondary: AppDarkColors.heading,
    onSecondary: AppColors.herb,
    tertiary: AppColors.tag, // cặp thương hiệu tag + herb giữ nguyên ở cả hai chế độ
    onTertiary: AppColors.herb,
    error: AppDarkColors.error,
    onError: AppDarkColors.onError,
    surface: AppDarkColors.surface,
    onSurface: AppDarkColors.text,
    onSurfaceVariant: AppDarkColors.textMuted,
    surfaceContainerLow: AppDarkColors.surfaceLow,
    outline: AppDarkColors.outline,
    outlineVariant: AppDarkColors.line,
  );
}

/// Theme chung Customer + Shipper. Mọi màu lấy từ [ColorScheme] để bản tối tự đúng.
ThemeData buildAppTheme({Brightness brightness = Brightness.light}) {
  final scheme = _scheme(brightness);

  final textTheme = TextTheme(
    displaySmall: TextStyle(fontSize: 30, fontWeight: FontWeight.w800, color: scheme.secondary),
    titleLarge: TextStyle(fontSize: 20, fontWeight: FontWeight.w700, color: scheme.onSurface),
    titleMedium: TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: scheme.onSurface),
    titleSmall: TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: scheme.onSurface),
    bodyLarge: TextStyle(fontSize: 14, fontWeight: FontWeight.w400, height: 1.45, color: scheme.onSurface),
    bodyMedium: TextStyle(fontSize: 14, fontWeight: FontWeight.w400, height: 1.45, color: scheme.onSurface),
    bodySmall: TextStyle(fontSize: 12, fontWeight: FontWeight.w400, color: scheme.onSurfaceVariant),
    labelLarge: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
    labelMedium: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
    labelSmall: TextStyle(fontSize: 11, fontWeight: FontWeight.w400, color: scheme.onSurfaceVariant),
  );

  final fieldRadius = BorderRadius.circular(AppRadius.field);
  const buttonShape = RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(AppRadius.button)));
  const dialogShape = RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(AppRadius.dialog)));
  final selectedColor = scheme.primary;
  final unselectedColor = scheme.onSurfaceVariant;

  return ThemeData(
    useMaterial3: true,
    brightness: brightness,
    colorScheme: scheme,
    fontFamily: 'BeVietnamPro',
    textTheme: textTheme,
    extensions: [brightness == Brightness.dark ? StatusColors.dark : StatusColors.light],
    scaffoldBackgroundColor: scheme.surface,
    dividerColor: scheme.outlineVariant,
    appBarTheme: AppBarTheme(
      backgroundColor: scheme.surface,
      foregroundColor: scheme.onSurface,
      surfaceTintColor: Colors.transparent,
      elevation: 0,
      titleTextStyle: TextStyle(
        fontFamily: 'BeVietnamPro',
        fontSize: 18,
        fontWeight: FontWeight.w700,
        color: scheme.onSurface,
      ),
    ),
    // Thẻ dùng viền `line`, không đổ bóng.
    cardTheme: CardThemeData(
      color: scheme.surface,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.card),
        side: BorderSide(color: scheme.outlineVariant),
      ),
    ),
    // Mọi nút chữ bo 4dp (M3 mặc định là viên thuốc). IconButton giữ tròn (nút Google là ngoại lệ).
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size.fromHeight(48),
        shape: buttonShape,
        textStyle: const TextStyle(fontFamily: 'BeVietnamPro', fontSize: 14, fontWeight: FontWeight.w700),
      ),
    ),
    elevatedButtonTheme: ElevatedButtonThemeData(
      style: ElevatedButton.styleFrom(minimumSize: const Size(64, 48), elevation: 0, shape: buttonShape),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        minimumSize: const Size(64, 48),
        foregroundColor: scheme.secondary,
        side: BorderSide(color: scheme.secondary),
        shape: buttonShape,
        textStyle: const TextStyle(fontFamily: 'BeVietnamPro', fontSize: 14, fontWeight: FontWeight.w600),
      ),
    ),
    textButtonTheme: TextButtonThemeData(style: TextButton.styleFrom(shape: buttonShape)),
    // FAB mở rộng (Thêm địa chỉ, Đăng bài) là nút chữ → bo 4dp như nút chữ, không 16dp mặc định M3.
    floatingActionButtonTheme: FloatingActionButtonThemeData(shape: buttonShape),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: scheme.surface,
      border: OutlineInputBorder(borderRadius: fieldRadius),
      enabledBorder: OutlineInputBorder(
        borderRadius: fieldRadius,
        borderSide: BorderSide(color: scheme.outline),
      ),
    ),
    chipTheme: ChipThemeData(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.control)),
      side: BorderSide(color: scheme.outlineVariant),
    ),
    // Bản sáng: nền dialog M3 mặc định (#E5EAE3) làm nút chữ leaf chỉ 4,36:1 → dùng surface.
    dialogTheme: DialogThemeData(
      backgroundColor: brightness == Brightness.light ? scheme.surface : null,
      shape: dialogShape,
    ),
    // Lịch chọn ngày sinh: M3 mặc định bo 28dp, lệch với hộp thoại 8dp.
    datePickerTheme: DatePickerThemeData(
      backgroundColor: brightness == Brightness.light ? scheme.surface : null,
      shape: dialogShape,
    ),
    bottomSheetTheme: BottomSheetThemeData(
      backgroundColor: scheme.surface,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet)),
      ),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: scheme.surface,
      indicatorColor: scheme.surfaceContainerLow,
      indicatorShape: const RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(AppRadius.control))),
      surfaceTintColor: Colors.transparent,
      labelTextStyle: WidgetStateProperty.resolveWith(
        (states) => TextStyle(
          fontSize: 11,
          fontWeight: states.contains(WidgetState.selected) ? FontWeight.w700 : FontWeight.w400,
          color: states.contains(WidgetState.selected) ? selectedColor : unselectedColor,
        ),
      ),
      iconTheme: WidgetStateProperty.resolveWith(
        (states) => IconThemeData(
          color: states.contains(WidgetState.selected) ? selectedColor : unselectedColor,
        ),
      ),
    ),
  );
}
