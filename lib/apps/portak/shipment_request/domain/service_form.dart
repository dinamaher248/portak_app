import 'package:equatable/equatable.dart';

/// The field types the server publishes (D5-07). Anything unknown is kept as
/// [FormFieldType.unknown] so an old app does not crash on a new field.
enum FormFieldType {
  text,
  textarea,
  number,
  date,
  boolean,
  select,
  multiSelect,
  file,
  country,
  currency,
  email,
  phone,
  unknown,
}

FormFieldType formFieldTypeFrom(String? value) {
  switch (value) {
    case 'text':
      return FormFieldType.text;
    case 'textarea':
      return FormFieldType.textarea;
    case 'number':
      return FormFieldType.number;
    case 'date':
      return FormFieldType.date;
    case 'boolean':
      return FormFieldType.boolean;
    case 'select':
      return FormFieldType.select;
    case 'multi_select':
      return FormFieldType.multiSelect;
    case 'file':
      return FormFieldType.file;
    case 'country':
      return FormFieldType.country;
    case 'currency':
      return FormFieldType.currency;
    case 'email':
      return FormFieldType.email;
    case 'phone':
      return FormFieldType.phone;
    default:
      return FormFieldType.unknown;
  }
}

class FormOption extends Equatable {
  const FormOption({required this.value, this.labelEn, this.labelAr});

  final String value;
  final String? labelEn;
  final String? labelAr;

  String label(String languageCode) => languageCode == 'ar'
      ? (labelAr ?? labelEn ?? value)
      : (labelEn ?? labelAr ?? value);

  @override
  List<Object?> get props => [value, labelEn, labelAr];
}

class FormFileRequirement extends Equatable {
  const FormFileRequirement({
    this.documentType,
    this.min = 0,
    this.max = 1,
    this.maxSizeKb,
    this.mimes = const <String>[],
  });

  final String? documentType;
  final int min;
  final int max;
  final int? maxSizeKb;
  final List<String> mimes;

  @override
  List<Object?> get props => [documentType, min, max, maxSizeKb, mimes];
}

/// One field of a published form. [validation] is whatever the server put
/// there (`max_length`, `min`, `max`, `pattern`…); only the limits the
/// screen needs are read out of it.
class FormField extends Equatable {
  const FormField({
    required this.key,
    required this.type,
    this.labelEn,
    this.labelAr,
    this.helpEn,
    this.helpAr,
    this.required = false,
    this.maxLength,
    this.options = const <FormOption>[],
    this.fileRequirement,
    this.defaultValue,
  });

  final String key;
  final FormFieldType type;
  final String? labelEn;
  final String? labelAr;
  final String? helpEn;
  final String? helpAr;
  final bool required;
  final int? maxLength;
  final List<FormOption> options;
  final FormFileRequirement? fileRequirement;
  final Object? defaultValue;

  String label(String languageCode) => languageCode == 'ar'
      ? (labelAr ?? labelEn ?? key)
      : (labelEn ?? labelAr ?? key);

  String? help(String languageCode) =>
      languageCode == 'ar' ? (helpAr ?? helpEn) : (helpEn ?? helpAr);

  @override
  List<Object?> get props => [
        key,
        type,
        labelEn,
        labelAr,
        required,
        maxLength,
        options,
        fileRequirement,
        defaultValue,
      ];
}

class FormSection extends Equatable {
  const FormSection({required this.key, this.titleEn, this.titleAr, this.fields = const <FormField>[]});

  final String key;
  final String? titleEn;
  final String? titleAr;
  final List<FormField> fields;

  String title(String languageCode) => languageCode == 'ar'
      ? (titleAr ?? titleEn ?? key)
      : (titleEn ?? titleAr ?? key);

  @override
  List<Object?> get props => [key, titleEn, titleAr, fields];
}

/// A rule that shows, hides or requires a field depending on other answers.
class FormCondition extends Equatable {
  const FormCondition({required this.target, required this.effect, this.expression});

  final String target;
  final String effect;
  final Object? expression;

  @override
  List<Object?> get props => [target, effect, expression];
}

/// One published form: what the customer sees for one service, and the
/// version the answers must be sent with.
class ServiceForm extends Equatable {
  const ServiceForm({
    required this.serviceKey,
    required this.definition,
    required this.version,
    this.serviceNameEn,
    this.serviceNameAr,
    this.status,
    this.checksum,
    this.sections = const <FormSection>[],
    this.conditions = const <FormCondition>[],
  });

  final String serviceKey;
  final String definition;
  final int version;
  final String? serviceNameEn;
  final String? serviceNameAr;
  final String? status;
  final String? checksum;
  final List<FormSection> sections;
  final List<FormCondition> conditions;

  List<FormField> get fields => <FormField>[
        for (final section in sections) ...section.fields,
      ];

  FormField? field(String key) {
    for (final item in fields) {
      if (item.key == key) return item;
    }
    return null;
  }

  String serviceName(String languageCode) => languageCode == 'ar'
      ? (serviceNameAr ?? serviceNameEn ?? serviceKey)
      : (serviceNameEn ?? serviceNameAr ?? serviceKey);

  /// Keys the conditions hide for the answers given so far.
  Set<String> hiddenKeys(Map<String, Object?> answers) {
    final hidden = <String>{};
    for (final condition in conditions) {
      final matches = FormExpression.matches(condition.expression, answers);
      if (condition.effect == 'hide' && matches) hidden.add(condition.target);
      if (condition.effect == 'show' && !matches) hidden.add(condition.target);
    }
    return hidden;
  }

  @override
  List<Object?> get props =>
      [serviceKey, definition, version, status, checksum, sections, conditions];
}

/// A service the customer can pick for one import path.
class ServiceOption extends Equatable {
  const ServiceOption({
    required this.key,
    this.nameEn,
    this.nameAr,
    this.kind,
    this.formVersion,
  });

  final String key;
  final String? nameEn;
  final String? nameAr;
  final String? kind;
  final int? formVersion;

  String name(String languageCode) => languageCode == 'ar'
      ? (nameAr ?? nameEn ?? key)
      : (nameEn ?? nameAr ?? key);

  @override
  List<Object?> get props => [key, nameEn, nameAr, kind, formVersion];
}

/// How an import starts: bought already, importing new, or shipped already.
class ImportPathOption extends Equatable {
  const ImportPathOption({
    required this.path,
    this.nameEn,
    this.nameAr,
    this.descriptionEn,
    this.descriptionAr,
    this.services = const <ServiceOption>[],
  });

  final String path;
  final String? nameEn;
  final String? nameAr;
  final String? descriptionEn;
  final String? descriptionAr;
  final List<ServiceOption> services;

  String name(String languageCode) => languageCode == 'ar'
      ? (nameAr ?? nameEn ?? path)
      : (nameEn ?? nameAr ?? path);

  String? description(String languageCode) =>
      languageCode == 'ar' ? (descriptionAr ?? descriptionEn) : (descriptionEn ?? descriptionAr);

  @override
  List<Object?> get props => [path, nameEn, nameAr, services];
}

/// The condition grammar of the server (D5-06), evaluated locally so a field
/// can be shown or hidden as the person types. The server checks everything
/// again; this is only for the screen.
class FormExpression {
  const FormExpression._();

  static bool matches(Object? node, Map<String, Object?> answers) {
    final map = node is Map ? node : const <String, Object?>{};
    final op = map['op'];
    switch (op) {
      case 'eq':
        return _value(map['left'], answers) == _value(map['right'], answers);
      case 'neq':
        return _value(map['left'], answers) != _value(map['right'], answers);
      case 'gt':
        return _compare(map['left'], map['right'], answers) > 0;
      case 'lt':
        return _compare(map['left'], map['right'], answers) < 0;
      case 'in':
        final right = map['right'];
        final list = right is List ? right : const <Object?>[];
        return list.contains(_value(map['left'], answers));
      case 'filled':
        return _filled(_value(map['left'], answers));
      case 'and':
        final args = map['args'];
        if (args is! List || args.isEmpty) return false;
        return args.every((child) => matches(child, answers));
      case 'or':
        final args = map['args'];
        if (args is! List || args.isEmpty) return false;
        return args.any((child) => matches(child, answers));
      case 'not':
        return !matches(map['arg'], answers);
      default:
        return false;
    }
  }

  static Object? _value(Object? operand, Map<String, Object?> answers) {
    if (operand is Map && operand.containsKey('field')) {
      return answers[operand['field']?.toString() ?? ''];
    }
    return operand;
  }

  static bool _filled(Object? value) {
    if (value == null) return false;
    if (value is String) return value.trim().isNotEmpty;
    if (value is List) return value.isNotEmpty;
    return true;
  }

  static int _compare(
    Object? left,
    Object? right,
    Map<String, Object?> answers,
  ) {
    final a = _value(left, answers);
    final b = _value(right, answers);
    if (a is num && b is num) return a.compareTo(b);
    if (a is String && b is String) return a.compareTo(b);
    return 0;
  }
}

/// The published-form side of a shipment request.
abstract interface class ServiceFormRepository {
  Future<List<ImportPathOption>> importPaths({String? country});

  Future<List<ServiceOption>> services({String? path, String? country});

  Future<ServiceForm> form(String service, {String? country});

  /// Creates a draft request and answers with its id.
  Future<String> createRequest(String entryPath);

  Future<void> chooseServices({required String requestId, required List<String> services});

  /// Saves the answers for one service and answers with the submission id.
  Future<String> saveSubmission({
    required String service,
    required int formVersion,
    required Map<String, Object?> answers,
    List<String> fileIds,
    bool draft,
  });

  Future<void> attachSubmission({
    required String requestId,
    required String submissionId,
    String? service,
  });

  /// Submits the request and answers with its reference.
  Future<String> submitRequest(String requestId);
}
