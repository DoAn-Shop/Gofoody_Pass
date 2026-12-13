import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';

/// Minh họa ba trang giới thiệu, tự vẽ bằng CustomPainter (không ảnh mạng, không asset ngoài).
/// Chung một hệ: vòng nền `surfaceContainerLow`, hình khối `primary`/`secondary`, chi tiết màu nền.
/// `tomato` chỉ dùng cho vé giảm giá ở trang 2 (tomato = giảm giá); không dùng `tag`.
class OnboardingArt extends StatelessWidget {
  const OnboardingArt({super.key, required this.page, required this.size});

  /// 0 = món ăn, 1 = ưu đãi, 2 = đặt và giao.
  final int page;
  final double size;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final palette = _Palette(
      stage: scheme.surfaceContainerLow,
      main: scheme.primary,
      deep: scheme.secondary,
      paper: scheme.surface,
      faint: scheme.onSurfaceVariant.withValues(alpha: 0.35),
      discount: AppColors.tomato,
    );
    return ExcludeSemantics(
      child: CustomPaint(
        size: Size.square(size),
        painter: switch (page) {
          0 => _FoodPainter(palette),
          1 => _RewardsPainter(palette),
          _ => _DeliveryPainter(palette),
        },
      ),
    );
  }
}

class _Palette {
  const _Palette({
    required this.stage,
    required this.main,
    required this.deep,
    required this.paper,
    required this.faint,
    required this.discount,
  });

  final Color stage, main, deep, paper, faint, discount;

  @override
  bool operator ==(Object other) =>
      other is _Palette &&
      other.stage == stage &&
      other.main == main &&
      other.deep == deep &&
      other.paper == paper &&
      other.faint == faint &&
      other.discount == discount;

  @override
  int get hashCode => Object.hash(stage, main, deep, paper, faint, discount);
}

/// Khung vẽ 240×240; mọi tọa độ bên dưới theo khung này.
abstract class _ArtPainter extends CustomPainter {
  _ArtPainter(this.c);
  final _Palette c;

  Paint fill(Color color) => Paint()..color = color;
  Paint stroke(Color color, double width) => Paint()
    ..color = color
    ..style = PaintingStyle.stroke
    ..strokeWidth = width
    ..strokeCap = StrokeCap.round
    ..strokeJoin = StrokeJoin.round;

  void draw(Canvas canvas);

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.width / 240);
    canvas.drawCircle(const Offset(120, 120), 108, fill(c.stage));
    draw(canvas);
  }

  @override
  bool shouldRepaint(_ArtPainter old) => old.c != c || old.runtimeType != runtimeType;
}

/// Trang 1: bát món ăn bốc khói, đôi đũa.
class _FoodPainter extends _ArtPainter {
  _FoodPainter(super.c);

  @override
  void draw(Canvas canvas) {
    // Đũa phía sau bát.
    final chopstick = stroke(c.deep, 5);
    canvas.drawLine(const Offset(150, 58), const Offset(118, 128), chopstick);
    canvas.drawLine(const Offset(166, 62), const Offset(128, 130), chopstick);

    // Phần món: ba vòm nhô lên khỏi miệng bát.
    canvas.drawCircle(const Offset(92, 128), 22, fill(c.deep));
    canvas.drawCircle(const Offset(124, 120), 28, fill(c.main));
    canvas.drawCircle(const Offset(154, 130), 18, fill(c.deep));
    // Lá rau trên món.
    canvas.drawPath(
      Path()
        ..moveTo(116, 112)
        ..cubicTo(118, 100, 128, 94, 140, 94)
        ..cubicTo(138, 106, 128, 112, 116, 112)
        ..close(),
      fill(c.paper),
    );

    // Bát: nửa hình tròn + chân.
    canvas.drawPath(
      Path()
        ..moveTo(52, 132)
        ..lineTo(188, 132)
        ..arcToPoint(const Offset(52, 132), radius: const Radius.circular(68))
        ..close(),
      fill(c.main),
    );
    canvas.drawRRect(
      RRect.fromRectAndRadius(const Rect.fromLTWH(46, 126, 148, 12), const Radius.circular(6)),
      fill(c.main),
    );
    canvas.drawRRect(
      RRect.fromRectAndRadius(const Rect.fromLTWH(96, 198, 48, 8), const Radius.circular(4)),
      fill(c.main),
    );
    // Vạch trang trí trên thân bát.
    canvas.drawLine(const Offset(76, 158), const Offset(164, 158), stroke(c.paper, 3));

    // Khói.
    final steam = stroke(c.faint, 3);
    for (final x in [92.0, 118.0]) {
      canvas.drawPath(
        Path()
          ..moveTo(x, 84)
          ..cubicTo(x - 8, 74, x + 8, 66, x, 54),
        steam,
      );
    }
  }
}

/// Trang 2: hai vé ưu đãi (không có mã) và hộp quà.
class _RewardsPainter extends _ArtPainter {
  _RewardsPainter(super.c);

  /// Vé hình chữ nhật bo góc, khuyết bán nguyệt hai cạnh tại vị trí đường xé.
  Path _ticket(Rect r, double tearX) {
    final body = Path()..addRRect(RRect.fromRectAndRadius(r, const Radius.circular(8)));
    final notches = Path()
      ..addOval(Rect.fromCircle(center: Offset(tearX, r.top), radius: 8))
      ..addOval(Rect.fromCircle(center: Offset(tearX, r.bottom), radius: 8));
    return Path.combine(PathOperation.difference, body, notches);
  }

  void _rotated(Canvas canvas, Offset center, double degrees, void Function() paint) {
    canvas.save();
    canvas.translate(center.dx, center.dy);
    canvas.rotate(degrees * math.pi / 180);
    canvas.translate(-center.dx, -center.dy);
    paint();
    canvas.restore();
  }

  @override
  void draw(Canvas canvas) {
    // Vé sau: ưu đãi giao hàng (biểu tượng xe tối giản).
    _rotated(canvas, const Offset(108, 98), -12, () {
      const r = Rect.fromLTWH(44, 64, 128, 68);
      canvas.drawPath(_ticket(r, 140), fill(c.deep));
      final p = stroke(c.paper, 3);
      canvas.drawRRect(
        RRect.fromRectAndRadius(const Rect.fromLTWH(62, 86, 30, 20), const Radius.circular(3)),
        p,
      );
      canvas.drawLine(const Offset(92, 94), const Offset(104, 94), p);
      canvas.drawLine(const Offset(104, 94), const Offset(110, 104), p);
      canvas.drawLine(const Offset(92, 106), const Offset(110, 106), p);
      canvas.drawCircle(const Offset(72, 112), 4, fill(c.paper));
      canvas.drawCircle(const Offset(102, 112), 4, fill(c.paper));
    });

    // Vé trước: giảm giá (dấu %), đường xé nét đứt.
    _rotated(canvas, const Offset(128, 142), 6, () {
      const r = Rect.fromLTWH(60, 106, 136, 72);
      canvas.drawPath(_ticket(r, 98), fill(c.discount));
      final dash = stroke(c.paper, 2.5);
      for (var y = r.top + 14; y < r.bottom - 10; y += 10) {
        canvas.drawLine(Offset(98, y), Offset(98, y + 4), dash);
      }
      final pct = stroke(c.paper, 5);
      canvas.drawLine(const Offset(132, 160), const Offset(162, 124), pct);
      canvas.drawCircle(const Offset(134, 128), 6, stroke(c.paper, 4));
      canvas.drawCircle(const Offset(160, 156), 6, stroke(c.paper, 4));
    });

    // Hộp quà nhỏ (phần thưởng/minigame).
    canvas.drawRRect(
      RRect.fromRectAndRadius(const Rect.fromLTWH(150, 170, 44, 32), const Radius.circular(3)),
      fill(c.main),
    );
    canvas.drawRRect(
      RRect.fromRectAndRadius(const Rect.fromLTWH(146, 160, 52, 12), const Radius.circular(3)),
      fill(c.main),
    );
    canvas.drawRect(const Rect.fromLTWH(169, 160, 6, 42), fill(c.paper));
    final bow = stroke(c.main, 4);
    canvas.drawPath(
      Path()
        ..moveTo(172, 158)
        ..cubicTo(162, 146, 154, 154, 172, 158)
        ..moveTo(172, 158)
        ..cubicTo(182, 146, 190, 154, 172, 158),
      bow,
    );
  }
}

/// Trang 3: điện thoại với lộ trình đơn, ghim địa chỉ, nút xác nhận; gói hàng bên cạnh.
class _DeliveryPainter extends _ArtPainter {
  _DeliveryPainter(super.c);

  @override
  void draw(Canvas canvas) {
    // Thân máy.
    const phone = Rect.fromLTWH(70, 36, 100, 170);
    canvas.drawRRect(RRect.fromRectAndRadius(phone, const Radius.circular(16)), fill(c.paper));
    canvas.drawRRect(RRect.fromRectAndRadius(phone, const Radius.circular(16)), stroke(c.deep, 5));
    canvas.drawLine(const Offset(108, 50), const Offset(132, 50), stroke(c.deep, 4));

    // Lộ trình nét đứt từ cửa hàng tới ghim.
    final route = Path()
      ..moveTo(94, 160)
      ..cubicTo(94, 120, 148, 136, 146, 96);
    final dash = stroke(c.main, 4);
    for (final metric in route.computeMetrics()) {
      for (var d = 0.0; d < metric.length; d += 12) {
        canvas.drawPath(metric.extractPath(d, math.min(d + 6, metric.length)), dash);
      }
    }
    canvas.drawCircle(const Offset(94, 162), 7, fill(c.deep));
    canvas.drawCircle(const Offset(94, 162), 3, fill(c.paper));

    // Ghim địa chỉ.
    canvas.drawPath(
      Path()
        ..moveTo(146, 98)
        ..cubicTo(134, 84, 130, 76, 130, 70)
        ..arcToPoint(const Offset(162, 70), radius: const Radius.circular(16))
        ..cubicTo(162, 76, 158, 84, 146, 98)
        ..close(),
      fill(c.main),
    );
    canvas.drawCircle(const Offset(146, 70), 6, fill(c.paper));

    // Nút xác nhận đơn.
    canvas.drawRRect(
      RRect.fromRectAndRadius(const Rect.fromLTWH(84, 178, 72, 14), const Radius.circular(3)),
      fill(c.main),
    );

    // Gói hàng chồng lên mép máy.
    const box = Rect.fromLTWH(150, 146, 52, 44);
    canvas.drawRRect(RRect.fromRectAndRadius(box, const Radius.circular(3)), fill(c.deep));
    canvas.drawRect(const Rect.fromLTWH(170, 146, 12, 18), fill(c.paper));
    canvas.drawLine(const Offset(158, 180), const Offset(172, 180), stroke(c.paper, 3));
  }
}
