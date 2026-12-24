import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';

/// AppBar tự chọn biểu tượng thanh trạng thái sáng theo nền; [title] trống thì chỉ còn dải thanh trạng thái.
AppBar herbAppBar(BuildContext context, {String? title, List<Widget>? actions}) => AppBar(
      backgroundColor: AppColors.herb,
      foregroundColor: AppColors.paper,
      toolbarHeight: title == null ? 0 : kMinInteractiveDimension,
      automaticallyImplyLeading: title != null,
      leadingWidth: kMinInteractiveDimension,
      title: title == null
          ? null
          // scaleDown: chữ lớn trên màn hẹp thì thu nhỏ tiêu đề, không cắt thành "…".
          : FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(title, style: Theme.of(context).textTheme.titleSmall?.copyWith(color: AppColors.paper)),
            ),
      titleSpacing: 0,
      actions: actions,
    );

/// Nền dưới phần herb: bản Sáng dùng mint để thẻ trắng nổi lên, bản Tối giữ surface.
Color herbPageColor(BuildContext context) {
  final theme = Theme.of(context);
  return theme.brightness == Brightness.light ? theme.colorScheme.surfaceContainerLow : theme.colorScheme.surface;
}

/// Khối herb dưới AppBar, rồi [children] nằm đè lên mép dưới của nó.
class HerbSection extends StatelessWidget {
  const HerbSection({super.key, required this.header, required this.children});

  final Widget header;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ColoredBox(
            color: AppColors.herb,
            child: Padding(padding: const EdgeInsets.symmetric(horizontal: AppSpacing.screen), child: header),
          ),
          Stack(
            clipBehavior: Clip.none,
            children: [
              // top -1: chồng lên khối trên để không hở đường kẻ khi chiều cao chữ lẻ pixel.
              const Positioned(top: -1, left: 0, right: 0, height: AppSpacing.lg, child: ColoredBox(color: AppColors.herb)),
              Padding(
                padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.xs, AppSpacing.screen, 0),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: AppSpacing.sm,
                  children: children,
                ),
              ),
            ],
          ),
        ],
      );
}

/// Phần thành công dùng chung cho BIDV và COD: dấu tích, tiêu đề, thẻ thông tin, các nút ở đáy màn.
class OrderSuccessView extends StatelessWidget {
  const OrderSuccessView({
    super.key,
    required this.title,
    this.amount,
    required this.rows,
    this.notice,
    this.note,
    required this.actions,
  });

  final String title;
  final int? amount;
  final List<(String, Widget)> rows; // giá trị là Text hoặc OrderStatusChip
  final Widget? notice;
  final String? note;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    return SafeArea(
      top: false,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Expanded(
            child: SingleChildScrollView(
              child: HerbSection(
                header: Padding(
                  padding: const EdgeInsets.symmetric(vertical: AppSpacing.screen),
                  child: Column(
                    children: [
                      const Icon(Icons.check_circle, size: 56, color: AppColors.paper),
                      const SizedBox(height: AppSpacing.sm),
                      Semantics(
                        liveRegion: true,
                        child: Text(title, textAlign: TextAlign.center, style: text.titleLarge?.copyWith(color: AppColors.paper)),
                      ),
                      if (amount != null) Text(formatVnd(amount!), style: AppTextStyles.price(size: 26, color: AppColors.paper)),
                    ],
                  ),
                ),
                children: [
                  ?notice,
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(AppSpacing.screen),
                      child: Column(
                        children: [
                          for (final (label, value) in rows)
                            // Trình đọc màn hình đọc nhãn cùng giá trị trong một lần.
                            MergeSemantics(
                              child: Padding(
                                padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
                                child: Row(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  spacing: AppSpacing.sm,
                                  children: [

                                    Expanded(flex: 2, child: Text(label, style: text.bodyMedium?.copyWith(color: scheme.onSurfaceVariant))),
                                    Expanded(
                                      flex: 3,
                                      child: DefaultTextStyle.merge(style: text.bodyMedium, textAlign: TextAlign.end, child: value),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                  ),
                  if (note != null)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
                      child: Text(note!, textAlign: TextAlign.center, style: text.bodyMedium),
                    ),
                ],
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpacing.screen, vertical: AppSpacing.sm),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: AppSpacing.sm,
              children: actions,
            ),
          ),
        ],
      ),
    );
  }
}
