import 'package:flutter/material.dart';

/// SnackBar không xếp hàng: ẩn cái đang hiện rồi mới hiện cái mới, để thông báo
/// sau không phải chờ thông báo trước hết giờ. Giữ nguyên mọi thuộc tính của [snackBar].
extension AppSnackBar on ScaffoldMessengerState {
  ScaffoldFeatureController<SnackBar, SnackBarClosedReason> showAppSnackBar(SnackBar snackBar) {
    hideCurrentSnackBar();
    return showSnackBar(snackBar);
  }
}
