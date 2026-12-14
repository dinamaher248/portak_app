import 'dart:math' as math;

import 'package:flutter/widgets.dart';

import 'lucide_icon_data.dart';

export 'lucide_icon_data.dart';

/// Draws one [LucideIconData] as a stroked vector icon.
///
/// The icon set the design uses is Lucide, which is drawn as stroked outlines
/// in a 24x24 box. Rendering the same path data keeps the glyph shapes
/// identical to the design instead of approximating them with another font.
class LucideIcon extends StatelessWidget {
  const LucideIcon(
    this.data, {
    super.key,
    this.size = 20,
    this.color,
    this.strokeWidth,
    this.flipForRtl = false,
  });

  final LucideIconData data;
  final double size;
  final Color? color;

  /// Overrides the icon's own stroke weight (in the 24x24 space).
  final double? strokeWidth;

  /// Mirrors the glyph when the reading direction is right to left. Used for
  /// directional icons such as chevrons and arrows, which follow the reading
  /// direction rather than the writing system.
  final bool flipForRtl;

  @override
  Widget build(BuildContext context) {
    final resolved = color ??
        DefaultTextStyle.of(context).style.color ??
        const Color(0xFF000000);
    final flip = flipForRtl && Directionality.of(context) == TextDirection.rtl;
    return SizedBox(
      width: size,
      height: size,
      child: CustomPaint(
        painter: _LucidePainter(
          data: data,
          color: resolved,
          strokeWidth: strokeWidth ?? data.strokeWidth,
          flip: flip,
        ),
      ),
    );
  }
}

class _LucidePainter extends CustomPainter {
  _LucidePainter({
    required this.data,
    required this.color,
    required this.strokeWidth,
    required this.flip,
  });

  final LucideIconData data;
  final Color color;
  final double strokeWidth;
  final bool flip;

  @override
  void paint(Canvas canvas, Size size) {
    final scale = size.width / 24.0;
    canvas.save();
    if (flip) {
      canvas.translate(size.width, 0);
      canvas.scale(-1, 1);
    }
    canvas.scale(scale);
    final paint = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = strokeWidth
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round
      ..isAntiAlias = true;
    for (final shape in data.shapes) {
      canvas.drawPath(_pathFor(shape), paint);
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(covariant _LucidePainter oldDelegate) =>
      oldDelegate.data != data ||
      oldDelegate.color != color ||
      oldDelegate.strokeWidth != strokeWidth ||
      oldDelegate.flip != flip;
}

Path _pathFor(LucideShape shape) {
  if (shape is LucidePathShape) return parseLucidePath(shape.d);
  if (shape is LucideCircleShape) {
    return Path()
      ..addOval(Rect.fromCircle(
        center: Offset(shape.cx, shape.cy),
        radius: shape.r,
      ));
  }
  if (shape is LucideRectShape) {
    return Path()
      ..addRRect(RRect.fromRectAndRadius(
        Rect.fromLTWH(shape.x, shape.y, shape.width, shape.height),
        Radius.circular(shape.rx),
      ));
  }
  if (shape is LucideLineShape) {
    return Path()
      ..moveTo(shape.x1, shape.y1)
      ..lineTo(shape.x2, shape.y2);
  }
  if (shape is LucidePolylineShape) {
    final path = Path();
    for (var i = 0; i < shape.points.length; i++) {
      final point = shape.points[i];
      if (i == 0) {
        path.moveTo(point.dx, point.dy);
      } else {
        path.lineTo(point.dx, point.dy);
      }
    }
    return path;
  }
  throw StateError('Unsupported Lucide shape: $shape');
}

const _commands = 'MmLlHhVvCcSsQqTtAaZz';

final _token = RegExp(
  '[$_commands]|[-+]?(?:\\d*\\.\\d+|\\d+\\.?)(?:[eE][-+]?\\d+)?',
);

List<String> _tokenize(String d) =>
    _token.allMatches(d).map((m) => m.group(0)!).toList();

bool _isCommand(String token) =>
    token.length == 1 && _commands.contains(token);

/// Converts SVG path data into a Flutter [Path].
///
/// Supports the commands the icon set uses: absolute and relative move, line,
/// horizontal, vertical, cubic, smooth cubic, quadratic, smooth quadratic, arc
/// and close, including implicit repeated coordinates.
Path parseLucidePath(String d) {
  final tokens = _tokenize(d);
  final path = Path();
  var i = 0;
  double x = 0;
  double y = 0;
  double startX = 0;
  double startY = 0;
  double? cubicControlX;
  double? cubicControlY;
  double? quadControlX;
  double? quadControlY;
  String? command;

  double take() {
    if (i >= tokens.length || _isCommand(tokens[i])) {
      throw FormatException('Missing coordinate in path: $d');
    }
    return double.parse(tokens[i++]);
  }

  while (i < tokens.length) {
    if (_isCommand(tokens[i])) {
      command = tokens[i++];
    } else if (command == null) {
      throw FormatException('Path must start with a command: $d');
    }
    final current = command!;
    final upper = current.toUpperCase();
    final relative = current != upper;
    var nextCubicX = null as double?;
    var nextCubicY = null as double?;
    var nextQuadX = null as double?;
    var nextQuadY = null as double?;

    switch (upper) {
      case 'M':
        final nx = take();
        final ny = take();
        x = relative ? x + nx : nx;
        y = relative ? y + ny : ny;
        path.moveTo(x, y);
        startX = x;
        startY = y;
        // Additional pairs after a move are treated as line commands.
        command = relative ? 'l' : 'L';
        break;
      case 'L':
        final nx = take();
        final ny = take();
        x = relative ? x + nx : nx;
        y = relative ? y + ny : ny;
        path.lineTo(x, y);
        break;
      case 'H':
        final nx = take();
        x = relative ? x + nx : nx;
        path.lineTo(x, y);
        break;
      case 'V':
        final ny = take();
        y = relative ? y + ny : ny;
        path.lineTo(x, y);
        break;
      case 'C':
        final c1x = take();
        final c1y = take();
        final c2x = take();
        final c2y = take();
        final nx = take();
        final ny = take();
        final absC1x = relative ? x + c1x : c1x;
        final absC1y = relative ? y + c1y : c1y;
        final absC2x = relative ? x + c2x : c2x;
        final absC2y = relative ? y + c2y : c2y;
        final absX = relative ? x + nx : nx;
        final absY = relative ? y + ny : ny;
        path.cubicTo(absC1x, absC1y, absC2x, absC2y, absX, absY);
        nextCubicX = absC2x;
        nextCubicY = absC2y;
        x = absX;
        y = absY;
        break;
      case 'S':
        final c2x = take();
        final c2y = take();
        final nx = take();
        final ny = take();
        final absC1x = cubicControlX == null ? x : 2 * x - cubicControlX;
        final absC1y = cubicControlY == null ? y : 2 * y - cubicControlY;
        final absC2x = relative ? x + c2x : c2x;
        final absC2y = relative ? y + c2y : c2y;
        final absX = relative ? x + nx : nx;
        final absY = relative ? y + ny : ny;
        path.cubicTo(absC1x, absC1y, absC2x, absC2y, absX, absY);
        nextCubicX = absC2x;
        nextCubicY = absC2y;
        x = absX;
        y = absY;
        break;
      case 'Q':
        final c1x = take();
        final c1y = take();
        final nx = take();
        final ny = take();
        final absC1x = relative ? x + c1x : c1x;
        final absC1y = relative ? y + c1y : c1y;
        final absX = relative ? x + nx : nx;
        final absY = relative ? y + ny : ny;
        path.quadraticBezierTo(absC1x, absC1y, absX, absY);
        nextQuadX = absC1x;
        nextQuadY = absC1y;
        x = absX;
        y = absY;
        break;
      case 'T':
        final nx = take();
        final ny = take();
        final absC1x = quadControlX == null ? x : 2 * x - quadControlX;
        final absC1y = quadControlY == null ? y : 2 * y - quadControlY;
        final absX = relative ? x + nx : nx;
        final absY = relative ? y + ny : ny;
        path.quadraticBezierTo(absC1x, absC1y, absX, absY);
        nextQuadX = absC1x;
        nextQuadY = absC1y;
        x = absX;
        y = absY;
        break;
      case 'A':
        final rx = take();
        final ry = take();
        final rotation = take();
        final largeArc = take() != 0;
        final clockwise = take() != 0;
        final nx = take();
        final ny = take();
        final absX = relative ? x + nx : nx;
        final absY = relative ? y + ny : ny;
        _arcTo(
          path,
          fromX: x,
          fromY: y,
          toX: absX,
          toY: absY,
          rx: rx,
          ry: ry,
          rotation: rotation,
          largeArc: largeArc,
          clockwise: clockwise,
        );
        x = absX;
        y = absY;
        break;
      case 'Z':
        path.close();
        x = startX;
        y = startY;
        break;
    }
    cubicControlX = nextCubicX;
    cubicControlY = nextCubicY;
    quadControlX = nextQuadX;
    quadControlY = nextQuadY;
  }
  return path;
}

/// Endpoint to center arc conversion, following the SVG specification. The
/// icon set only uses unrotated arcs, so a rotated arc falls back to a
/// straight line rather than drawing the wrong curve.
void _arcTo(
  Path path, {
  required double fromX,
  required double fromY,
  required double toX,
  required double toY,
  required double rx,
  required double ry,
  required double rotation,
  required bool largeArc,
  required bool clockwise,
}) {
  if (rotation != 0 || rx == 0 || ry == 0) {
    path.lineTo(toX, toY);
    return;
  }
  var radiusX = rx.abs();
  var radiusY = ry.abs();
  final dx2 = (fromX - toX) / 2;
  final dy2 = (fromY - toY) / 2;
  final lambda =
      (dx2 * dx2) / (radiusX * radiusX) + (dy2 * dy2) / (radiusY * radiusY);
  if (lambda > 1) {
    final factor = math.sqrt(lambda);
    radiusX *= factor;
    radiusY *= factor;
  }
  final sign = largeArc != clockwise ? 1.0 : -1.0;
  final numerator = radiusX * radiusX * radiusY * radiusY -
      radiusX * radiusX * dy2 * dy2 -
      radiusY * radiusY * dx2 * dx2;
  final denominator =
      radiusX * radiusX * dy2 * dy2 + radiusY * radiusY * dx2 * dx2;
  final coefficient = denominator == 0
      ? 0.0
      : sign * math.sqrt(math.max(0, numerator) / denominator);
  // Offset from the chord midpoint to the arc centre.
  final centerOffsetX = coefficient * (radiusX * dy2 / radiusY);
  final centerOffsetY = coefficient * (-(radiusY * dx2) / radiusX);
  final centerX = centerOffsetX + (fromX + toX) / 2;
  final centerY = centerOffsetY + (fromY + toY) / 2;
  final startAngle = math.atan2(
    (dy2 - centerOffsetY) / radiusY,
    (dx2 - centerOffsetX) / radiusX,
  );
  final endAngle = math.atan2(
    (-dy2 - centerOffsetY) / radiusY,
    (-dx2 - centerOffsetX) / radiusX,
  );
  var sweep = endAngle - startAngle;
  if (!clockwise && sweep > 0) sweep -= 2 * math.pi;
  if (clockwise && sweep < 0) sweep += 2 * math.pi;
  final rect = Rect.fromCenter(
    center: Offset(centerX, centerY),
    width: 2 * radiusX,
    height: 2 * radiusY,
  );
  path.arcTo(rect, startAngle, sweep, true);
}
