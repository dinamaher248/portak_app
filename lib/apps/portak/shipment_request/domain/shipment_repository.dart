import 'shipment_request.dart';

/// Drafts and submission. A draft is never a submitted request, and
/// submitting charges nothing: payment and wallet belong to a later stage.
abstract interface class ShipmentRepository {
  Future<List<ShipmentRequest>> drafts();

  /// Saves and returns the draft with its id and time set.
  Future<ShipmentRequest> saveDraft(ShipmentRequest request);

  Future<void> deleteDraft(String id);

  /// Returns the reference number of the new request and removes the draft.
  Future<String> submit(ShipmentRequest request);
}

/// Picks a document. The real picker (file_picker) is connected with the
/// storage decision; until then only a mock exists.
abstract interface class DocumentPicker {
  /// The picked file's name, or null if cancelled.
  Future<String?> pick();
}
