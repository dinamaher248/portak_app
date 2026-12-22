/// Readers for decoded JSON.
///
/// Each one answers with a safe empty value instead of throwing, so a missing
/// or unexpected field cannot take down a whole screen.
Map<String, Object?> asJsonMap(Object? value) {
  if (value is Map<String, Object?>) return value;
  if (value is Map) {
    return <String, Object?>{
      for (final entry in value.entries) entry.key.toString(): entry.value,
    };
  }
  return const <String, Object?>{};
}

List<Object?> asJsonList(Object? value) {
  if (value is List) return List<Object?>.from(value);
  return const <Object?>[];
}

List<Map<String, Object?>> asJsonMapList(Object? value) => <Map<String, Object?>>[
      for (final item in asJsonList(value)) asJsonMap(item),
    ];

String? asString(Object? value) =>
    value is String && value.isNotEmpty ? value : null;

String asStringOr(Object? value, String fallback) => asString(value) ?? fallback;

int? asInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}

bool asBool(Object? value) => value is bool && value;

DateTime? asDate(Object? value) =>
    value is String ? DateTime.tryParse(value) : null;

/// A bilingual field (`{en, ar}`), read in [languageCode] with a fallback.
String? asLocalized(Object? value, String languageCode) {
  if (value is String) return value.isEmpty ? null : value;
  final map = asJsonMap(value);
  if (map.isEmpty) return null;
  return asString(map[languageCode]) ?? asString(map['en']) ?? asString(map['ar']);
}
