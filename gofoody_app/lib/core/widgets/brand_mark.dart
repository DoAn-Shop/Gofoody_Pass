import 'package:flutter/material.dart';

/// Dấu nhận diện GoFoody "Refined Bowl & Sprout". Nguồn chuẩn `assets/brand/gofoody_mark_d1.svg`;
/// hình học trùng `android/app/src/main/res/drawable/ic_brand_mark.xml` (khung 72×72) để splash native
/// chuyển sang Flutter Splash không lệch hình.
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 144, this.color});

  final double size;

  /// Mặc định `colorScheme.primary` (leaf ở bản sáng, accent ở bản tối) – khớp `@color/brand_mark`.
  final Color? color;

  @override
  Widget build(BuildContext context) {
    return ExcludeSemantics(
      child: CustomPaint(
        size: Size.square(size),
        painter: _BrandMarkPainter(color ?? Theme.of(context).colorScheme.primary),
      ),
    );
  }
}

class _BrandMarkPainter extends CustomPainter {
  _BrandMarkPainter(this.color);
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.width / 72);
    final paint = Paint()..color = color;
    // Bát: SVG "M17,39H55A19,19 0 0 1 17,39Z" – nửa tròn tâm (36,39), bán kính 19; sweep-flag 1 = clockwise.
    canvas.drawPath(
      Path()
        ..moveTo(17, 39)
        ..lineTo(55, 39)
        ..arcToPoint(const Offset(17, 39), radius: const Radius.circular(19))
        ..close(),
      paint,
    );
    // Lá lớn bên phải: "M36,36C36,26 41,19 50,17C50,27 45,34 36,36Z".
    canvas.drawPath(
      Path()
        ..moveTo(36, 36)
        ..cubicTo(36, 26, 41, 19, 50, 17)
        ..cubicTo(50, 27, 45, 34, 36, 36)
        ..close(),
      paint,
    );
    // Lá nhỏ bên trái: "M36,36C35,30 30,25 23,24C23,31 28,35 36,36Z".
    canvas.drawPath(
      Path()
        ..moveTo(36, 36)
        ..cubicTo(35, 30, 30, 25, 23, 24)
        ..cubicTo(23, 31, 28, 35, 36, 36)
        ..close(),
      paint,
    );
  }

  @override
  bool shouldRepaint(_BrandMarkPainter old) => old.color != color;
}
