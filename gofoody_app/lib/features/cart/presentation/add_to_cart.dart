import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/router/app_router.dart';
import '../../auth/application/auth_redirect.dart';
import '../../catalog/application/catalog_providers.dart';
import '../../catalog/data/product.dart';
import '../application/cart_controller.dart';
import '../cart_strings.dart';

/// Thông báo lỗi giỏ: 409 OUT_OF_STOCK → "Chỉ còn N"/"Đã hết hàng"; 422 → lỗi field `quantity`.
/// [lang] lấy trước `await` (BuildContext có thể đã bị gỡ).
String cartErrorMessage(ApiException e, String lang) {
  if (e.code == 'OUT_OF_STOCK') {
    final items = e.errors?['items'];
    final first = items is List && items.isNotEmpty ? items.first : null;
    final available = first is Map ? first['available'] : null;
    if (available is int) {
      return (available <= 0 ? CartStrings.soldOutNow : CartStrings.onlyLeft(available)).ofLanguage(lang);
    }
  }
  return e.fieldError('quantity') ?? e.messageIn(lang);
}

/// SnackBar giỏ: tự ẩn sau 4 giây kể cả khi có action (Flutter mặc định giữ mãi SnackBar có action),
/// và ẩn ngay khi chuyển tab/màn (ScaffoldMessenger ở gốc app nên SnackBar đi theo sang màn khác).
void showCartSnack(BuildContext context, String message, {SnackBarAction? action}) {
  final messenger = ScaffoldMessenger.of(context)..hideCurrentSnackBar();
  final router = GoRouter.of(context).routerDelegate;
  final snack = messenger.showSnackBar(
    SnackBar(content: Text(message), action: action, persist: false, duration: const Duration(seconds: 4)),
  );
  void hide() => messenger.hideCurrentSnackBar();
  router.addListener(hide);
  snack.closed.whenComplete(() => router.removeListener(hide));
}

/// Thêm SP vào giỏ; khách → mở đăng nhập kèm `from` (như nút yêu thích). Trả true nếu thêm được.
Future<bool> addToCart(BuildContext context, WidgetRef ref, Product product, {int quantity = 1}) =>
    addToCartById(context, ref, product.id, quantity: quantity);

/// Như [addToCart] khi chỉ có id (thẻ gợi ý của chatbot).
Future<bool> addToCartById(BuildContext context, WidgetRef ref, int productId, {int quantity = 1}) async {
  if (ref.read(viewerIdProvider) == null) {
    final from = GoRouterState.of(context).uri.toString();
    context.push(Uri(path: AuthRoutes.login, queryParameters: {'from': from}).toString());
    return false;
  }
  final router = GoRouter.of(context);
  final lang = AppLanguage.of(context); // lấy trước await
  String message;
  SnackBarAction? action;
  var ok = false;
  try {
    await ref.read(cartControllerProvider.notifier).add(productId, quantity);
    ok = true;
    message = CartStrings.added.ofLanguage(lang);
    action = SnackBarAction(label: CartStrings.viewCart.ofLanguage(lang), onPressed: () => router.go(AppRoutes.cart));
  } on ApiException catch (e) {
    if (e.code == 'UNAUTHENTICATED') return false;
    message = cartErrorMessage(e, lang);
  } catch (_) {
    message = AppStrings.unknownError.ofLanguage(lang);
  }
  if (context.mounted) showCartSnack(context, message, action: action);
  return ok;
}
