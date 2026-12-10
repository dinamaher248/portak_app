import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../domain/clearance.dart';

class ClearanceState extends Equatable {
  const ClearanceState({
    this.cases = const [],
    this.loading = true,
    this.loadFailed = false,
    this.error,
  });

  final List<ClearanceCase> cases;
  final bool loading;
  final bool loadFailed;

  /// The last action's failure; cleared by the next action.
  final ClearanceError? error;

  ClearanceCase? byId(String id) {
    for (final c in cases) {
      if (c.id == id) return c;
    }
    return null;
  }

  @override
  List<Object?> get props => [cases, loading, loadFailed, error];
}

class ClearanceCubit extends Cubit<ClearanceState> {
  ClearanceCubit(this._repository) : super(const ClearanceState());

  final ClearanceRepository _repository;

  Future<void> load({ClearanceError? keepError}) async {
    try {
      final cases = await _repository.cases();
      if (isClosed) return;
      emit(ClearanceState(cases: cases, loading: false, error: keepError));
    } catch (_) {
      if (isClosed) return;
      emit(
        ClearanceState(cases: state.cases, loading: false, loadFailed: true),
      );
    }
  }

  /// Runs [action], then reloads. A refused action shows its error.
  Future<void> run(Future<void> Function(ClearanceRepository) action) async {
    ClearanceError? error;
    try {
      await action(_repository);
    } on ClearanceException catch (e) {
      error = e.error;
    } catch (_) {
      error = ClearanceError.failed;
    }
    await load(keepError: error);
  }
}
