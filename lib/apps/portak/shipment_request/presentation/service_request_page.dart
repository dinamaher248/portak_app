// `FormField` here is the published-form model, not the Material widget.
import 'package:flutter/material.dart' hide FormField;

import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../../../core/widgets/primary_button.dart';
import '../../../../core/widgets/state_views.dart';
import '../../../../shared/files/data/api_file_repository.dart';
import '../../../../shared/files/domain/picked_file.dart';
import '../domain/service_form.dart';

/// The new-request flow of the real API: the office publishes what a service
/// asks for, so this page renders that form instead of a fixed list of
/// fields.
///
/// Path -> service -> published form -> submit. Answers, files and the
/// submission itself are all created on the server; nothing is kept on the
/// device.
class ServiceRequestPage extends StatefulWidget {
  const ServiceRequestPage({
    super.key,
    required this.forms,
    this.files,
    this.picker,
  });

  final ServiceFormRepository forms;

  /// Needed only when a form has a file field.
  final ApiFileRepository? files;
  final FilePickerPort? picker;

  @override
  State<ServiceRequestPage> createState() => _ServiceRequestPageState();
}

class _ServiceRequestPageState extends State<ServiceRequestPage> {
  final Map<String, Object?> _answers = <String, Object?>{};
  final Map<String, TextEditingController> _controllers =
      <String, TextEditingController>{};
  final Map<String, List<PickedFile>> _picked = <String, List<PickedFile>>{};

  List<ImportPathOption>? _paths;
  ImportPathOption? _path;
  List<ServiceOption>? _services;
  ServiceOption? _service;
  ServiceForm? _form;

  bool _failed = false;
  bool _busy = false;
  String? _error;
  String? _reference;

  @override
  void initState() {
    super.initState();
    _loadPaths();
  }

  @override
  void dispose() {
    for (final controller in _controllers.values) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _loadPaths() async {
    setState(() => _failed = false);
    try {
      final paths = await widget.forms.importPaths();
      if (mounted) setState(() => _paths = paths);
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  Future<void> _choosePath(ImportPathOption path) async {
    setState(() {
      _path = path;
      _services = null;
      _service = null;
      _form = null;
    });
    try {
      final services = await widget.forms.services(path: path.path);
      if (mounted) setState(() => _services = services);
    } catch (_) {
      if (mounted) setState(() => _services = const <ServiceOption>[]);
    }
  }

  Future<void> _chooseService(ServiceOption service) async {
    setState(() {
      _service = service;
      _error = null;
    });
    try {
      final form = await widget.forms.form(service.key);
      if (mounted) setState(() => _form = form);
    } catch (_) {
      if (mounted) setState(() => _error = context.l10n.formLoadFailed);
    }
  }

  Future<void> _pickFile(FormField field) async {
    final picker = widget.picker;
    if (picker == null) return;
    final requirement = field.fileRequirement;
    final extensions = requirement == null
        ? null
        : <String>[
            for (final mime in requirement.mimes)
              if (mime.contains('/')) mime.split('/').last,
          ];
    final file = await picker.pick(
      allowedExtensions: extensions == null || extensions.isEmpty ? null : extensions,
    );
    if (file == null) return;
    setState(() {
      _picked.putIfAbsent(field.key, () => <PickedFile>[]).add(file);
    });
  }

  bool _missingRequired(ServiceForm form) {
    final hidden = form.hiddenKeys(_answers);
    for (final field in form.fields) {
      if (!field.required || hidden.contains(field.key)) continue;
      if (field.type == FormFieldType.file) {
        if ((_picked[field.key] ?? const <PickedFile>[]).isEmpty) return true;
        continue;
      }
      final value = _answers[field.key];
      if (value == null) return true;
      if (value is String && value.trim().isEmpty) return true;
      if (value is List && value.isEmpty) return true;
    }
    return false;
  }

  Future<void> _submit() async {
    final form = _form;
    final path = _path;
    final service = _service;
    if (form == null || path == null || service == null) return;
    if (_missingRequired(form)) {
      setState(() => _error = context.l10n.formRequired);
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final requestId = await widget.forms.createRequest(path.path);
      await widget.forms.chooseServices(
        requestId: requestId,
        services: <String>[service.key],
      );
      final fileIds = <String>[];
      final uploader = widget.files;
      if (uploader != null) {
        for (final entry in _picked.entries) {
          for (final file in entry.value) {
            fileIds.add(
              await uploader.upload(purpose: 'form_attachment', file: file),
            );
          }
        }
      }
      final submissionId = await widget.forms.saveSubmission(
        service: service.key,
        formVersion: form.version,
        answers: _answers,
        fileIds: fileIds,
        draft: false,
      );
      await widget.forms.attachSubmission(
        requestId: requestId,
        submissionId: submissionId,
        service: service.key,
      );
      final reference = await widget.forms.submitRequest(requestId);
      if (!mounted) return;
      setState(() {
        _reference = reference;
        _busy = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = context.l10n.shipFailed;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final reference = _reference;
    if (reference != null) {
      return Scaffold(
        backgroundColor: AppColors.background,
        appBar: AppBar(title: Text(l10n.shipSubmit)),
        body: Center(
          child: MessageStateView(
            icon: Icons.check_circle_outline,
            title: l10n.shipSubmittedTitle,
            message: l10n.shipSubmittedBody(reference),
            actionLabel: l10n.shipBackHome,
            onAction: () => Navigator.of(context).maybePop(),
          ),
        ),
      );
    }

    final form = _form;
    final children = <Widget>[];
    if (_failed) {
      children.add(
        MessageStateView(
          icon: Icons.error_outline,
          title: l10n.stateErrorTitle,
          message: l10n.stateErrorMessage,
          actionLabel: l10n.actionRetry,
          onAction: _loadPaths,
        ),
      );
    } else if (_paths == null) {
      children.add(const Center(child: CircularProgressIndicator()));
    } else if (form != null) {
      children.addAll(_formChildren(form));
    } else if (_services != null) {
      children.addAll(_serviceChildren(l10n.formChooseService));
    } else if (_path != null) {
      children.add(const Center(child: CircularProgressIndicator()));
    } else {
      children.addAll(_pathChildren());
    }

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text(form?.serviceName(
              Localizations.localeOf(context).languageCode,
            ) ??
            l10n.shipSubmit),
      ),
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.screen),
        children: children,
      ),
    );
  }

  List<Widget> _pathChildren() {
    final paths = _paths ?? const <ImportPathOption>[];
    final language = Localizations.localeOf(context).languageCode;
    return <Widget>[
      AppSectionHeading(title: context.l10n.formChoosePath),
      const SizedBox(height: AppSpacing.sm),
      for (final path in paths) ...[
        AppCard(
          onTap: () => _choosePath(path),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(path.name(language), style: AppTextStyles.sectionTitle),
              if (path.description(language) != null) ...[
                const SizedBox(height: AppSpacing.xs),
                Text(
                  path.description(language)!,
                  style: AppTextStyles.bodySecondary,
                ),
              ],
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.sm),
      ],
    ];
  }

  List<Widget> _serviceChildren(String title) {
    final services = _services ?? const <ServiceOption>[];
    final language = Localizations.localeOf(context).languageCode;
    if (services.isEmpty) {
      return <Widget>[
        MessageStateView(
          icon: Icons.inbox_outlined,
          title: context.l10n.formChooseService,
          message: context.l10n.formNoServices,
        ),
      ];
    }
    return <Widget>[
      AppSectionHeading(title: title),
      const SizedBox(height: AppSpacing.sm),
      for (final service in services) ...[
        AppCard(
          onTap: () => _chooseService(service),
          child: Text(
            service.name(language),
            style: AppTextStyles.sectionTitle,
          ),
        ),
        const SizedBox(height: AppSpacing.sm),
      ],
    ];
  }

  List<Widget> _formChildren(ServiceForm form) {
    final language = Localizations.localeOf(context).languageCode;
    final hidden = form.hiddenKeys(_answers);
    final children = <Widget>[];
    for (final section in form.sections) {
      final fields = <FormField>[
        for (final field in section.fields)
          if (!hidden.contains(field.key)) field,
      ];
      if (fields.isEmpty) continue;
      children.add(AppSectionHeading(title: section.title(language)));
      children.add(const SizedBox(height: AppSpacing.sm));
      for (final field in fields) {
        children.add(_field(field, language));
        children.add(const SizedBox(height: AppSpacing.sm));
      }
    }
    if (_error != null) {
      children.add(
        Text(
          _error!,
          style: AppTextStyles.bodySmall.copyWith(color: AppColors.errorText),
        ),
      );
      children.add(const SizedBox(height: AppSpacing.sm));
    }
    children.add(
      PrimaryButton(
        label: context.l10n.shipSubmit,
        loading: _busy,
        onPressed: _submit,
      ),
    );
    children.add(const SizedBox(height: AppSpacing.section));
    return children;
  }

  Widget _field(FormField field, String language) {
    final label = field.label(language);
    final help = field.help(language);
    final required = field.required ? ' *' : '';
    switch (field.type) {
      case FormFieldType.boolean:
        return AppCard(
          child: SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: Text('$label$required', style: AppTextStyles.sectionTitle),
            value: _answers[field.key] == true,
            onChanged: (value) => setState(() => _answers[field.key] = value),
          ),
        );
      case FormFieldType.select:
        return AppCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('$label$required', style: AppTextStyles.sectionTitle),
              const SizedBox(height: AppSpacing.xs),
              DropdownButton<String>(
                isExpanded: true,
                value: _answers[field.key]?.toString(),
                hint: Text(label),
                items: <DropdownMenuItem<String>>[
                  for (final option in field.options)
                    DropdownMenuItem<String>(
                      value: option.value,
                      child: Text(option.label(language)),
                    ),
                ],
                onChanged: (value) => setState(() => _answers[field.key] = value),
              ),
              if (help != null) Text(help, style: AppTextStyles.bodySmall),
            ],
          ),
        );
      case FormFieldType.multiSelect:
        final chosen = <String>[
          for (final value in (_answers[field.key] as List<Object?>? ?? const <Object?>[]))
            value.toString(),
        ];
        return AppCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('$label$required', style: AppTextStyles.sectionTitle),
              const SizedBox(height: AppSpacing.xs),
              Wrap(
                spacing: AppSpacing.xs,
                runSpacing: AppSpacing.xs,
                children: <Widget>[
                  for (final option in field.options)
                    FilterChip(
                      label: Text(option.label(language)),
                      selected: chosen.contains(option.value),
                      onSelected: (selected) {
                        setState(() {
                          final next = <String>[...chosen];
                          if (selected) {
                            next.add(option.value);
                          } else {
                            next.remove(option.value);
                          }
                          _answers[field.key] = next;
                        });
                      },
                    ),
                ],
              ),
            ],
          ),
        );
      case FormFieldType.file:
        final files = _picked[field.key] ?? const <PickedFile>[];
        return AppCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('$label$required', style: AppTextStyles.sectionTitle),
              if (help != null) Text(help, style: AppTextStyles.bodySmall),
              const SizedBox(height: AppSpacing.xs),
              for (final file in files)
                Text(
                  '${file.name} · ${context.l10n.formUploaded}',
                  style: AppTextStyles.bodySmall,
                ),
              TextButton(
                onPressed: widget.picker == null ? null : () => _pickFile(field),
                child: Text(context.l10n.actionUpload),
              ),
            ],
          ),
        );
      case FormFieldType.number:
      case FormFieldType.date:
      case FormFieldType.text:
      case FormFieldType.textarea:
      case FormFieldType.email:
      case FormFieldType.phone:
      case FormFieldType.country:
      case FormFieldType.currency:
      case FormFieldType.unknown:
        return AppCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('$label$required', style: AppTextStyles.sectionTitle),
              const SizedBox(height: AppSpacing.xs),
              TextField(
                controller: _controllerFor(field),
                maxLength: field.maxLength,
                maxLines: field.type == FormFieldType.textarea ? 4 : 1,
                keyboardType: field.type == FormFieldType.number
                    ? const TextInputType.numberWithOptions(decimal: true)
                    : TextInputType.text,
                decoration: InputDecoration(
                  hintText: help,
                  counterText: '',
                ),
                onChanged: (value) => _answers[field.key] =
                    field.type == FormFieldType.number
                        ? (num.tryParse(value) ?? value)
                        : value,
              ),
            ],
          ),
        );
    }
  }

  TextEditingController _controllerFor(FormField field) {
    final existing = _controllers[field.key];
    if (existing != null) return existing;
    final controller = TextEditingController(
      text: field.defaultValue?.toString() ?? '',
    );
    _controllers[field.key] = controller;
    return controller;
  }
}
