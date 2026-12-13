import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/widgets/state_views.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/application/auth_redirect.dart';
import '../order_qr.dart';
import '../orders_strings.dart';

/// Mở từ deep link `gofoody://app/qr/<token>`: hỏi backend token này thuộc đơn nào mà mình được xem,
/// rồi thay màn này bằng chi tiết đơn. Chỉ điều hướng, không đổi trạng thái gì.
class OrderQrScreen extends ConsumerWidget {
  const OrderQrScreen({super.key, required this.rawToken});

  /// `:token` trên URL, chưa kiểm tra.
  final String rawToken;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final valid = OrderQr.tokenPattern.hasMatch(rawToken);
    return Scaffold(
      appBar: AppBar(title: Text(OrderStrings.qrOpenTitle.of(context))),
      body: SafeArea(child: valid ? _Resolve(token: rawToken) : const _NotFound()),
    );
  }
}

class _Resolve extends ConsumerWidget {
  const _Resolve({required this.token});

  final String token;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    ref.listen(orderQrTargetProvider(token), (_, next) {
      if (next case AsyncData(:final value)) context.go(value);
    });
    return switch (ref.watch(orderQrTargetProvider(token))) {
      AsyncError(:final error) when error is ApiException && error.statusCode == 404 => const _NotFound(),
      AsyncError(:final error) => ErrorView(error: error, onRetry: () => ref.invalidate(orderQrTargetProvider(token))),
      _ => const LoadingView(),
    };
  }
}

class _NotFound extends ConsumerWidget {
  const _NotFound();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final shipper = ref.watch(authControllerProvider).value?.isShipper ?? false;
    return EmptyView(
      title: OrderStrings.notFound.of(context),
      message: OrderStrings.qrNotFoundHint.of(context),
      icon: Icons.qr_code_2_outlined,
      actionLabel: OrderStrings.qrBackHome.of(context),
      onAction: () => context.go(shipper ? AuthRoutes.shipper : AuthRoutes.home),
    );
  }
}
