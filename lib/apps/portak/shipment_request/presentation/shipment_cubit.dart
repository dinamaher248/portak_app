import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../domain/shipment_repository.dart';
import '../domain/shipment_request.dart';
import '../domain/shipment_rules.dart';

enum ShipmentFormStatus {
  editing,
  saving,
  submitting,
  draftSaved,
  submitted,
  failed,
}

class ShipmentFormState extends Equatable {
  const ShipmentFormState({
    this.request = const ShipmentRequest(),
    this.step = 0,
    this.status = ShipmentFormStatus.editing,
    this.error,
    this.reference,
  });

  final ShipmentRequest request;
  final int step;
  final ShipmentFormStatus status;

  /// Set when the last "next" was refused.
  final ShipmentError? error;

  /// Set once submitted.
  final String? reference;

  bool get isFirstStep => step == 0;
  bool get isReview => step == ShipmentRules.reviewStep;
  bool get busy =>
      status == ShipmentFormStatus.saving ||
      status == ShipmentFormStatus.submitting;

  ShipmentFormState copyWith({
    ShipmentRequest? request,
    int? step,
    ShipmentFormStatus? status,
    ShipmentError? error,
    bool clearError = false,
    String? reference,
  }) {
    return ShipmentFormState(
      request: request ?? this.request,
      step: step ?? this.step,
      status: status ?? this.status,
      error: clearError ? null : (error ?? this.error),
      reference: reference ?? this.reference,
    );
  }

  @override
  List<Object?> get props => [request, step, status, error, reference];
}

/// The six-step request form. Changing a field clears the last error and the
/// "draft saved" note.
class ShipmentCubit extends Cubit<ShipmentFormState> {
  ShipmentCubit(this._repository, this._picker, {ShipmentRequest? draft})
      : super(ShipmentFormState(request: draft ?? const ShipmentRequest()));

  final ShipmentRepository _repository;
  final DocumentPicker _picker;

  void _edit(ShipmentRequest request) => emit(
        state.copyWith(
          request: request,
          status: ShipmentFormStatus.editing,
          clearError: true,
        ),
      );

  void setDirection(ShipmentDirection direction) {
    var request = state.request.copyWith(direction: direction);
    if (!ShipmentRules.usesPath(direction)) {
      request = request.copyWith(clearPath: true);
    }
    _edit(request);
  }

  void setPath(ShipmentPath path) => _edit(state.request.copyWith(path: path));

  void toggleService(String id) {
    final ids = [...state.request.serviceIds];
    if (ids.contains(id)) {
      ids.remove(id);
    } else {
      ids.add(id);
    }
    _edit(state.request.copyWith(serviceIds: ids));
  }

  void setDetails({
    String? origin,
    String? destination,
    String? goods,
    String? cargoTypeId,
    String? factoryName,
    String? invoiceNumber,
  }) {
    _edit(
      state.request.copyWith(
        origin: origin,
        destination: destination,
        goods: goods,
        cargoTypeId: cargoTypeId,
        factoryName: factoryName,
        invoiceNumber: invoiceNumber,
      ),
    );
  }

  Future<void> addDocument() async {
    final name = await _picker.pick();
    if (name == null || isClosed) return;
    _edit(state.request.copyWith(documents: [...state.request.documents, name]));
  }

  void removeDocument(String name) {
    _edit(
      state.request.copyWith(
        documents: [...state.request.documents]..remove(name),
      ),
    );
  }

  /// Moves on if the current step is complete, else sets the error.
  void next() {
    if (state.busy || state.isReview) return;
    final error = ShipmentRules.validate(state.step, state.request);
    if (error != null) {
      emit(state.copyWith(error: error, status: ShipmentFormStatus.editing));
      return;
    }
    emit(
      state.copyWith(
        step: state.step + 1,
        status: ShipmentFormStatus.editing,
        clearError: true,
      ),
    );
  }

  void back() {
    if (state.busy || state.isFirstStep) return;
    emit(
      state.copyWith(
        step: state.step - 1,
        status: ShipmentFormStatus.editing,
        clearError: true,
      ),
    );
  }

  /// Saving a draft needs no complete form.
  Future<void> saveDraft() async {
    if (state.busy) return;
    emit(state.copyWith(status: ShipmentFormStatus.saving, clearError: true));
    try {
      final saved = await _repository.saveDraft(state.request);
      if (isClosed) return;
      emit(state.copyWith(request: saved, status: ShipmentFormStatus.draftSaved));
    } catch (_) {
      if (isClosed) return;
      emit(state.copyWith(status: ShipmentFormStatus.failed));
    }
  }

  /// Submits only a complete request; otherwise jumps to the first
  /// incomplete step with its error.
  Future<void> submit() async {
    if (state.busy) return;
    final incomplete = ShipmentRules.firstIncompleteStep(state.request);
    if (incomplete != null) {
      emit(
        state.copyWith(
          step: incomplete,
          error: ShipmentRules.validate(incomplete, state.request),
          status: ShipmentFormStatus.editing,
        ),
      );
      return;
    }
    emit(state.copyWith(status: ShipmentFormStatus.submitting, clearError: true));
    try {
      final reference = await _repository.submit(state.request);
      if (isClosed) return;
      emit(
        state.copyWith(
          status: ShipmentFormStatus.submitted,
          reference: reference,
        ),
      );
    } catch (_) {
      if (isClosed) return;
      emit(state.copyWith(status: ShipmentFormStatus.failed));
    }
  }
}
