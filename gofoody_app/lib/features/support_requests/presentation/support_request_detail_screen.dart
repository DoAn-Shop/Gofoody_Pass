import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../core/widgets/state_views.dart';
import '../../orders/orders_strings.dart';
import '../application/support_request_providers.dart';
import '../data/support_request.dart';
import '../support_requests_strings.dart';

final _time = DateFormat('dd/MM/yyyy HH:mm');

// Khớp ràng buộc {id} của route backend; sai thì báo không tìm thấy, không gọi API.
final _idPattern = RegExp(r'^[1-9][0-9]{0,17}$');

/// Chi tiết yêu cầu: trạng thái, phản hồi, xác nhận hoàn tiền thủ công, lịch sử.
class SupportRequestDetailScreen extends ConsumerWidget {
  const SupportRequestDetailScreen({super.key, required this.rawId});

  /// `:id` trên URL, chưa kiểm tra.
  final String rawId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final id = _idPattern.hasMatch(rawId) ? int.parse(rawId) : null;
    Widget fill(Widget child) => CustomScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          slivers: [SliverFillRemaining(hasScrollBody: false, child: child)],
        );
    Widget body() {
      final provider = supportRequestDetailProvider(id!);
      return RefreshIndicator(
        onRefresh: () => ref.refresh(provider.future).then<void>((_) {}, onError: (_) {}),
        child: ref.watch(provider).when(
              loading: () => fill(const LoadingView()),
              error: (e, _) => fill(e is ApiException && e.statusCode == 404
                  ? const _NotFound()
                  : ErrorView(error: e, onRetry: () => ref.invalidate(provider))),
              data: (r) => ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(AppSpacing.screen),
                children: _sections(context, r),
              ),
            ),
      );
    }

    return Scaffold(
      appBar: AppBar(title: Text(SupportRequestStrings.detailTitle.of(context))),
      body: id == null ? const _NotFound() : body(),
    );
  }

  List<Widget> _sections(BuildContext context, SupportRequest r) {
    final text = Theme.of(context).textTheme;
    return [
      _Section(children: [
        Text(SupportRequestStrings.types[r.type]?.of(context) ?? r.typeLabel, style: text.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
        Text(r.statusLabel, style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
        Text(SupportRequestStrings.createdAt(_time.format(r.createdAt.toLocal())).of(context), style: text.bodySmall),
        if (r.orderId != null)
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton(
              onPressed: () => context.push(OrderRoutes.detail(r.orderId!)),
              child: Text('${SupportRequestStrings.order.of(context)} ${r.orderCode ?? ''}'.trim()),
            ),
          ),
      ]),
      _Section(title: SupportRequestStrings.content.of(context), children: [Text(r.content)]),
      if (r.resolutionNote != null) _Section(title: SupportRequestStrings.reply.of(context), children: [Text(r.resolutionNote!)]),
      if (r.refundAmount != null)
        _Section(children: [Text(SupportRequestStrings.refundConfirmed(formatVnd(r.refundAmount!), r.refundMethodLabel).of(context))])
      // Trạng thái "Đã giải quyết" không có nghĩa đã hoàn tiền.
      else if (r.type == 'refund')
        _Section(children: [Text(SupportRequestStrings.refundNotConfirmed.of(context))]),
      _Section(title: SupportRequestStrings.history.of(context), children: [
        for (final h in r.history)
          MergeSemantics(
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(h.label, style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
                  Text(_time.format(h.at.toLocal()), style: text.bodySmall),
                  if (h.refundAmount != null) Text(SupportRequestStrings.historyRefund(formatVnd(h.refundAmount!)).of(context)),
                  if (h.note != null) Text(h.note!),
                ],
              ),
            ),
          ),
      ]),
    ];
  }
}

class _NotFound extends StatelessWidget {
  const _NotFound();

  @override
  Widget build(BuildContext context) => EmptyView(
        title: SupportRequestStrings.notFound.of(context),
        message: SupportRequestStrings.notFoundHint.of(context),
        icon: Icons.support_agent_outlined,
        actionLabel: SupportRequestStrings.backToList.of(context),
        onAction: () => context.go(SupportRequestRoutes.list),
      );
}

class _Section extends StatelessWidget {
  const _Section({this.title, required this.children});

  final String? title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Card(
        margin: const EdgeInsets.only(bottom: AppSpacing.md),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: SizedBox(
            width: double.infinity,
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
        ),
      );
}
