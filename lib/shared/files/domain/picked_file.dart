import 'package:equatable/equatable.dart';

/// A file the person chose on this device, ready to upload.
class PickedFile extends Equatable {
  const PickedFile({
    required this.name,
    required this.bytes,
    this.mimeType = 'application/octet-stream',
  });

  final String name;
  final List<int> bytes;
  final String mimeType;

  int get sizeInBytes => bytes.length;

  @override
  List<Object?> get props => [name, sizeInBytes, mimeType];
}

/// Picking a file, without saying how. The device implementation uses the
/// system picker; a test can hand back a made-up file.
abstract interface class FilePickerPort {
  /// The chosen file, or null when the person cancelled.
  Future<PickedFile?> pick({List<String>? allowedExtensions});
}

enum FileUploadFailure { tooLarge, typeNotAllowed, infected, offline, serverError }

class FileUploadException implements Exception {
  const FileUploadException(this.failure, {this.code});

  final FileUploadFailure failure;
  final String? code;

  @override
  String toString() => 'FileUploadException($failure)';
}
