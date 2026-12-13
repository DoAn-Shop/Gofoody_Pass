import 'package:flutter/material.dart';

import '../../../../core/theme/app_theme.dart';

/// Thẻ một mục của màn chi tiết đơn (khách và shipper dùng chung): tiêu đề tùy chọn + các dòng nội dung.
class DetailSection extends StatelessWidget {
  const DetailSection({super.key, this.title, required this.children});

  final String? title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Card(
        margin: const EdgeInsets.only(bottom: AppSpacing.md),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: AppSpacing.xs,
            children: [
              if (title != null)
                Text(title!, style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
              ...children,
            ],
          ),
        ),
      );
}

/// Dòng chữ phụ (bodySmall) trong [DetailSection].
class MutedText extends StatelessWidget {
  const MutedText(this.text, {super.key});

  final String text;

  @override
  Widget build(BuildContext context) => Text(text, style: Theme.of(context).textTheme.bodySmall);
}
