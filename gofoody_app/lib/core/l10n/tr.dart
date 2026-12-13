import 'package:flutter/widgets.dart';

/// Một chuỗi giao diện song ngữ viết tay (không codegen).
/// Khai báo như hằng trong `*_strings.dart`: `static const retry = Tr('Thử lại', 'Retry');`
/// rồi dùng `AppStrings.retry.of(context)`. Không có key nội bộ nên không bao giờ hiện `ui.xyz`.
///
/// Placeholder `{ten}`: `Tr('Số lượng {n}', 'Quantity {n}').of(context, {'n': 3})`.
/// Thiếu bản tiếng Anh (null/rỗng) → hiện tiếng Việt.
class Tr {
  const Tr(this.vi, [this.en]);

  final String vi;
  final String? en;

  /// Theo [AppLanguage] gần nhất; widget gọi tự dựng lại khi đổi ngôn ngữ
  /// (Shipper luôn `vi` vì app đặt [AppLanguage] theo ngôn ngữ hiệu lực).
  String of(BuildContext context, [Map<String, Object?> args = const {}]) =>
      ofLanguage(AppLanguage.of(context), args);

  /// Dùng khi không có [BuildContext] (test, ngoài cây widget).
  String ofLanguage(String language, [Map<String, Object?> args = const {}]) {
    final en = this.en;
    var text = language == 'en' && en != null && en.isNotEmpty ? en : vi;
    args.forEach((k, v) => text = text.replaceAll('{$k}', '$v'));
    return text;
  }
}

/// Bọc luật kiểm trả [Tr] (không cần context, dễ test) thành validator của `Form` theo ngôn ngữ [context].
String? Function(String?) trValidator(BuildContext context, Tr? Function(String?) rule) =>
    (v) => rule(v)?.of(context);

/// Ngôn ngữ giao diện cho [Tr.of], do `GoFoodyApp` đặt quanh router (bao cả hộp thoại, bottom sheet).
/// Không đọc `Localizations` của MaterialApp: thiếu `locale` thì MaterialApp mặc định en_US,
/// còn GoFoody mặc định `vi` → không có [AppLanguage] phía trên = `vi`.
class AppLanguage extends InheritedWidget {
  const AppLanguage({super.key, required this.language, required super.child});

  final String language;

  static String of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<AppLanguage>()?.language ?? 'vi';

  @override
  bool updateShouldNotify(AppLanguage oldWidget) => oldWidget.language != language;
}
