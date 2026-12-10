import 'dart:io';

/// Checks which parts of `lib/` may import which. Pure string work so it can
/// be tested without running the app.
///
/// Zones, by path inside `lib/`:
/// - `core`            `core/**`
/// - `shared`          `shared/**`
/// - `apps/<name>`     one zone per app
/// - `portals`         `portals/**`
/// - `entry/<name>`    `main_<name>.dart`
/// - `legacy`          everything else (old screens, `main.dart`)
const String packageName = 'portak_app';

final RegExp _directive = RegExp(
  r'''^\s*(?:import|export|part)\s+['"]([^'"]+)['"]''',
  multiLine: true,
);
final RegExp _entryFile = RegExp(r'^main_(portak|drivers|broker|portal)\.dart$');

String zoneOf(String libPath) {
  if (libPath.startsWith('core/')) return 'core';
  if (libPath.startsWith('shared/')) return 'shared';
  if (libPath.startsWith('portals/')) return 'portals';
  if (libPath.startsWith('apps/')) {
    final parts = libPath.split('/');
    return parts.length > 2 ? 'apps/${parts[1]}' : 'apps';
  }
  final entry = _entryFile.firstMatch(libPath);
  if (entry != null) return 'entry/${entry.group(1)}';
  return 'legacy';
}

/// The zones [from] may import, besides itself.
Set<String> _allowedTargets(String from) {
  switch (from) {
    case 'core':
      return {'core'};
    case 'shared':
      return {'core', 'shared'};
    case 'portals':
      return {'core', 'shared', 'portals'};
    case 'legacy':
      // Old code keeps working but may only reach the new design system.
      return {'core', 'legacy'};
    case 'entry/portak':
      return {'core', 'shared', 'apps/portak'};
    case 'entry/drivers':
      return {'core', 'shared', 'apps/drivers'};
    case 'entry/broker':
      return {'core', 'shared', 'apps/broker'};
    case 'entry/portal':
      return {'core', 'shared', 'portals'};
  }
  if (from.startsWith('apps/')) return {'core', 'shared', from};
  return {from};
}

bool isAllowed(String fromZone, String toZone) =>
    fromZone == toZone || _allowedTargets(fromZone).contains(toZone);

/// Resolves an import written in [libPath] to a path inside `lib/`, or null
/// for `dart:`, other packages and anything outside `lib/`.
String? resolveImport(String libPath, String directive) {
  if (directive.startsWith('dart:')) return null;
  if (directive.startsWith('package:')) {
    const prefix = 'package:$packageName/';
    return directive.startsWith(prefix)
        ? directive.substring(prefix.length)
        : null;
  }
  final resolved = Uri.parse('/lib/$libPath').resolve(directive).path;
  return resolved.startsWith('/lib/') ? resolved.substring(5) : null;
}

/// Violations found in one file, as readable messages.
List<String> checkSource(String libPath, String source) {
  final from = zoneOf(libPath);
  final problems = <String>[];
  for (final match in _directive.allMatches(source)) {
    final directive = match.group(1)!;
    final target = resolveImport(libPath, directive);
    if (target == null) continue;
    final to = zoneOf(target);
    if (!isAllowed(from, to)) {
      problems.add('$libPath ($from) must not import $target ($to)');
    }
  }
  return problems;
}

/// Violations across every Dart file under [lib].
List<String> checkTree(Directory lib) {
  final root = lib.absolute.path.replaceAll('\\', '/');
  final problems = <String>[];
  final files = lib
      .listSync(recursive: true)
      .whereType<File>()
      .where((file) => file.path.endsWith('.dart'))
      .toList()
    ..sort((a, b) => a.path.compareTo(b.path));
  for (final file in files) {
    final path = file.absolute.path.replaceAll('\\', '/');
    final libPath = path.substring(root.length + 1);
    problems.addAll(checkSource(libPath, file.readAsStringSync()));
  }
  return problems;
}
