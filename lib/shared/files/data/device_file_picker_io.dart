import 'dart:io';

import 'package:file_picker/file_picker.dart';

import '../domain/picked_file.dart';

/// The system picker on Android, iOS and desktop. The bytes are read here so
/// the upload does not depend on where the picker put the file.
FilePickerPort createFilePicker() => const DeviceFilePicker();

class DeviceFilePicker implements FilePickerPort {
  const DeviceFilePicker();

  @override
  Future<PickedFile?> pick({List<String>? allowedExtensions}) async {
    final result = await FilePicker.platform.pickFiles(
      type: allowedExtensions == null || allowedExtensions.isEmpty
          ? FileType.any
          : FileType.custom,
      allowedExtensions:
          allowedExtensions == null || allowedExtensions.isEmpty
              ? null
              : allowedExtensions,
      withData: true,
    );
    if (result == null || result.files.isEmpty) return null;
    final picked = result.files.first;
    final bytes = picked.bytes ??
        (picked.path == null ? null : await File(picked.path!).readAsBytes());
    if (bytes == null) return null;
    return PickedFile(
      name: picked.name,
      bytes: bytes,
      mimeType: _mimeFor(picked.extension),
    );
  }

  String _mimeFor(String? extension) {
    switch (extension?.toLowerCase()) {
      case 'pdf':
        return 'application/pdf';
      case 'png':
        return 'image/png';
      case 'jpg':
      case 'jpeg':
        return 'image/jpeg';
      default:
        return 'application/octet-stream';
    }
  }
}
