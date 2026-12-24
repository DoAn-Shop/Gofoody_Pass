import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/painting.dart';
import 'package:intl/intl.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../../../core/utils/money.dart';
import '../checkout_strings.dart';
import '../data/order_models.dart';

const _width = 1080.0;
const _margin = 72.0;
const _qrSize = 800.0;

/// luôn nền trắng chữ đen để máy quét nhận được dù app đang ở bản Tối.
Future<Uint8List> sepayQrPng(SepayPayment p, {required String orderCode, required String language}) async {
  final recorder = ui.PictureRecorder();
  final canvas = Canvas(recorder)..drawColor(const Color(0xFFFFFFFF), BlendMode.src);
  var y = _margin;

  /// Vẽ một đoạn chữ từ [left], trả về chiều cao; không cắt chữ, dài thì xuống dòng.
  double text(String value, double size, FontWeight weight, {TextAlign align = TextAlign.center, double left = _margin, double width = _width - 2 * _margin}) {
    final painter = TextPainter(
      text: TextSpan(
        text: value,
        style: TextStyle(fontFamily: 'BeVietnamPro', fontSize: size, fontWeight: weight, color: const Color(0xFF000000)),
      ),
      textAlign: align,
      textDirection: ui.TextDirection.ltr,
    )..layout(minWidth: width, maxWidth: width);
    painter.paint(canvas, Offset(left, y));
    final height = painter.height;
    painter.dispose();
    return height;
  }

  y += text('GoFoody', 64, FontWeight.w800);
  y += text('VietQR | ${p.bank}', 44, FontWeight.w600);
  // Viền trắng ≥ 4 ô: mã VietQR từ 41 ô nên 4 ô ≤ 78px; hai bên còn 140px.
  y += 88;
  canvas.save();
  canvas.translate((_width - _qrSize) / 2, y);
  QrPainter(data: p.qrContent, version: QrVersions.auto, gapless: true).paint(canvas, const Size.square(_qrSize));
  canvas.restore();
  y += _qrSize + 88;

  y += text(formatVnd(p.amount), 72, FontWeight.w800) + 24;
  for (final (label, value) in [
    (CheckoutStrings.sepayHolder, p.accountName),
    (CheckoutStrings.sepayAccount, p.account),
    (CheckoutStrings.sepayMemo, p.memo),
    (CheckoutStrings.orderCode, orderCode),
  ]) {
    final a = text(label.ofLanguage(language), 36, FontWeight.w400, align: TextAlign.left, width: 440);
    final b = text(value, 40, FontWeight.w700, align: TextAlign.right, left: 528, width: _width - _margin - 528);
    y += (a > b ? a : b) + 16;
  }
  y += 16;
  y += text(sepayQrNote(p.expiresAt, language), 36, FontWeight.w400) + _margin;

  final picture = recorder.endRecording();
  try {
    final image = await picture.toImage(_width.toInt(), y.ceil());
    try {
      return (await image.toByteData(format: ui.ImageByteFormat.png))!.buffer.asUint8List();
    } finally {
      image.dispose();
    }
  } finally {
    picture.dispose();
  }
}

/// [expiresAt] là giờ hết giữ hàng do backend gửi; không có thì không ghi giờ.
String sepayQrNote(DateTime? expiresAt, String language) => expiresAt == null
    ? CheckoutStrings.sepayImageNote.ofLanguage(language)
    : CheckoutStrings.sepayImageNoteUntil.ofLanguage(language, {'time': DateFormat('HH:mm dd/MM').format(expiresAt.toLocal())});
