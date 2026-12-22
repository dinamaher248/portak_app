import '../../../core/api/api.dart';
import '../domain/picked_file.dart';

/// Uploads one file and answers with its id, which every other call attaches
/// (`file_id`, `proof_file_id`, or a submission's `files`).
///
/// The `purpose` decides who may read the file, the allowed types and the
/// size limit; the server refuses anything else with a 422.
class ApiFileRepository {
  ApiFileRepository(this._client);

  final ApiClient _client;

  Future<String> upload({
    required String purpose,
    required PickedFile file,
  }) async {
    try {
      final data = asJsonMap(
        await _client.postMultipart(
          '/files',
          fields: <String, String>{'purpose': purpose},
          filename: file.name,
          contentType: file.mimeType,
          bytes: file.bytes,
        ),
      );
      final id = asString(data['id']);
      if (id == null) {
        throw const FileUploadException(FileUploadFailure.serverError);
      }
      return id;
    } on ApiException catch (error) {
      throw FileUploadException(_failureFor(error), code: error.code);
    } on ApiTransportException catch (error) {
      throw FileUploadException(
        error.failure == ApiTransportFailure.offline
            ? FileUploadFailure.offline
            : FileUploadFailure.serverError,
      );
    }
  }

  FileUploadFailure _failureFor(ApiException error) {
    if (error.hasCode('file_too_large')) return FileUploadFailure.tooLarge;
    if (error.hasCode('file_type_not_allowed') ||
        error.hasCode('file_purpose_not_allowed') ||
        error.hasCode('file_purpose_unknown')) {
      return FileUploadFailure.typeNotAllowed;
    }
    if (error.hasCode('file_infected')) return FileUploadFailure.infected;
    return FileUploadFailure.serverError;
  }
}
