import 'dart:ui';

/// One stroked shape of a Lucide icon.
///
/// Geometry uses the 24x24 coordinate space the icon set is drawn in, so a
/// shape can be scaled to any size at paint time.
abstract class LucideShape {
  const LucideShape();
}

class LucidePathShape extends LucideShape {
  const LucidePathShape(this.d);

  /// SVG path data, exactly as it appears in the source icon.
  final String d;
}

class LucideCircleShape extends LucideShape {
  const LucideCircleShape({
    required this.cx,
    required this.cy,
    required this.r,
  });

  final double cx;
  final double cy;
  final double r;
}

class LucideRectShape extends LucideShape {
  const LucideRectShape({
    required this.x,
    required this.y,
    required this.width,
    required this.height,
    this.rx = 0,
  });

  final double x;
  final double y;
  final double width;
  final double height;
  final double rx;
}

class LucideLineShape extends LucideShape {
  const LucideLineShape({
    required this.x1,
    required this.y1,
    required this.x2,
    required this.y2,
  });

  final double x1;
  final double y1;
  final double x2;
  final double y2;
}

class LucidePolylineShape extends LucideShape {
  const LucidePolylineShape(this.points);

  final List<Offset> points;
}

/// A single icon: its shapes plus the stroke weight it is drawn with.
class LucideIconData {
  const LucideIconData(this.shapes, {this.strokeWidth = 2});

  final List<LucideShape> shapes;

  /// Stroke weight in the 24x24 coordinate space.
  final double strokeWidth;
}
