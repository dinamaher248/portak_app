import '../../../../core/api/api.dart';
import '../domain/service_form.dart';

/// The published forms and the request they belong to, against the API.
///
/// The office decides what a service asks for; the app renders whatever it
/// publishes and the server checks it again. Nothing here is a fixed field
/// list.
class ApiServiceFormRepository implements ServiceFormRepository {
  ApiServiceFormRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<ImportPathOption>> importPaths({String? country}) async {
    final list = await _client.getList(
      '/customer/import-paths',
      query: country == null ? null : <String, String>{'country': country},
    );
    return <ImportPathOption>[
      for (final item in list) _importPath(asJsonMap(item)),
    ];
  }

  @override
  Future<List<ServiceOption>> services({String? path, String? country}) async {
    final list = await _client.getList(
      '/customer/services',
      query: <String, String>{
        if (path != null) 'path': path,
        if (country != null) 'country': country,
      },
    );
    return <ServiceOption>[
      for (final item in list) _service(asJsonMap(item)),
    ];
  }

  @override
  Future<ServiceForm> form(String service, {String? country}) async {
    final data = asJsonMap(
      await _client.getObject(
        '/customer/services/$service/form',
        query: country == null ? null : <String, String>{'country': country},
      ),
    );
    final definition = asJsonMap(data['form']);
    final serviceInfo = asJsonMap(data['service']);
    return ServiceForm(
      serviceKey: asString(serviceInfo['key']) ?? service,
      serviceNameEn: asString(asJsonMap(serviceInfo['name'])['en']),
      serviceNameAr: asString(asJsonMap(serviceInfo['name'])['ar']),
      definition: asString(definition['definition']) ?? service,
      version: asInt(definition['version']) ?? 1,
      status: asString(definition['status']),
      checksum: asString(definition['checksum']),
      sections: <FormSection>[
        for (final section in asJsonMapList(definition['sections']))
          _section(section),
      ],
      conditions: <FormCondition>[
        for (final condition in asJsonMapList(definition['conditions']))
          FormCondition(
            target: asString(condition['target']) ?? '',
            effect: asString(condition['effect']) ?? '',
            expression: condition['expression'],
          ),
      ],
    );
  }

  @override
  Future<String> createRequest(String entryPath) async {
    final data = asJsonMap(
      await _client.postObject(
        '/customer/shipment-requests',
        body: <String, Object?>{'entry_path': entryPath},
      ),
    );
    return _id(data);
  }

  @override
  Future<void> chooseServices({
    required String requestId,
    required List<String> services,
  }) async {
    await _client.send(
      'PUT',
      '/customer/shipment-requests/$requestId/services',
      body: <String, Object?>{'services': services},
    );
  }

  @override
  Future<String> saveSubmission({
    required String service,
    required int formVersion,
    required Map<String, Object?> answers,
    List<String> fileIds = const <String>[],
    bool draft = true,
  }) async {
    final data = asJsonMap(
      await _client.postObject(
        '/customer/services/$service/submissions',
        body: <String, Object?>{
          'form_version': formVersion,
          'answers': answers,
          'files': fileIds,
          'draft': draft,
        },
      ),
    );
    return _id(data);
  }

  @override
  Future<void> attachSubmission({
    required String requestId,
    required String submissionId,
    String? service,
  }) async {
    await _client.send(
      'PUT',
      '/customer/shipment-requests/$requestId/forms',
      body: <String, Object?>{
        'submission_id': submissionId,
        if (service != null) 'service': service,
      },
    );
  }

  @override
  Future<String> submitRequest(String requestId) async {
    final data = asJsonMap(
      await _client.postObject('/customer/shipment-requests/$requestId/submit'),
    );
    return asString(data['reference']) ?? _id(data);
  }

  String _id(Map<String, Object?> data) =>
      asString(data['id']) ?? (throw const ApiException(
            status: 0,
            code: 'missing_id',
            message: 'The server did not return an id.',
          ));

  ImportPathOption _importPath(Map<String, Object?> map) {
    final requestType = asJsonMap(map['request_type']);
    return ImportPathOption(
      path: asString(map['path']) ?? asString(requestType['key']) ?? '',
      nameEn: asString(asJsonMap(requestType['name'])['en']),
      nameAr: asString(asJsonMap(requestType['name'])['ar']),
      descriptionEn: asString(asJsonMap(requestType['description'])['en']),
      descriptionAr: asString(asJsonMap(requestType['description'])['ar']),
      services: <ServiceOption>[
        for (final service in asJsonMapList(map['services'])) _service(service),
      ],
    );
  }

  ServiceOption _service(Map<String, Object?> map) => ServiceOption(
        key: asString(map['key']) ?? '',
        nameEn: asString(asJsonMap(map['name'])['en']),
        nameAr: asString(asJsonMap(map['name'])['ar']),
        kind: asString(map['kind']),
        formVersion: asInt(map['form_version']),
      );

  FormSection _section(Map<String, Object?> map) => FormSection(
        key: asString(map['key']) ?? '',
        titleEn: asString(asJsonMap(map['title'])['en']),
        titleAr: asString(asJsonMap(map['title'])['ar']),
        fields: <FormField>[
          for (final field in asJsonMapList(map['fields'])) _field(field),
        ],
      );

  FormField _field(Map<String, Object?> map) {
    final validation = asJsonMap(map['validation']);
    final requirement = asJsonMap(map['file_requirement']);
    return FormField(
      key: asString(map['key']) ?? '',
      type: formFieldTypeFrom(asString(map['type'])),
      labelEn: asString(asJsonMap(map['label'])['en']),
      labelAr: asString(asJsonMap(map['label'])['ar']),
      helpEn: asString(asJsonMap(map['help'])['en']),
      helpAr: asString(asJsonMap(map['help'])['ar']),
      required: asBool(map['required']),
      maxLength: asInt(validation['max_length']),
      options: <FormOption>[
        for (final option in asJsonMapList(map['options']))
          if (asBool(option['active']) || !option.containsKey('active'))
            FormOption(
              value: asString(option['value']) ?? '',
              labelEn: asString(asJsonMap(option['label'])['en']),
              labelAr: asString(asJsonMap(option['label'])['ar']),
            ),
      ],
      fileRequirement: requirement.isEmpty
          ? null
          : FormFileRequirement(
              documentType: asString(requirement['document_type']),
              min: asInt(requirement['min']) ?? 0,
              max: asInt(requirement['max']) ?? 1,
              maxSizeKb: asInt(requirement['max_size_kb']),
              mimes: <String>[
                for (final mime in asJsonList(requirement['mimes'])) mime.toString(),
              ],
            ),
      defaultValue: map['default'],
    );
  }
}
