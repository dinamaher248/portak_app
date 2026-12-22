import '../domain/picked_file.dart';

/// A build without a system picker (web): nothing can be chosen yet.
FilePickerPort createFilePicker() => const _NoFilePicker();

class _NoFilePicker implements FilePickerPort {
  const _NoFilePicker();

  @override
  Future<PickedFile?> pick({List<String>? allowedExtensions}) async => null;
}
