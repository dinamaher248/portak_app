import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../domain/transport_repository.dart';
import '../domain/transport_task.dart';

class TasksState extends Equatable {
  const TasksState({
    this.tasks = const [],
    this.parties = const [],
    this.deadline = const Duration(minutes: 30),
    this.loading = true,
    this.loadFailed = false,
    this.error,
  });

  final List<TransportTask> tasks;
  final List<TransportParty> parties;
  final Duration deadline;
  final bool loading;
  final bool loadFailed;

  /// The last action's failure; cleared by the next action.
  final TransportError? error;

  TransportParty? party(String? id) {
    for (final p in parties) {
      if (p.id == id) return p;
    }
    return null;
  }

  @override
  List<Object?> get props =>
      [tasks, parties, deadline, loading, loadFailed, error];
}

/// Loads the tasks and runs one action at a time, then reloads. One cubit
/// serves the driver, company and office screens.
class TasksCubit extends Cubit<TasksState> {
  TasksCubit(this._repository) : super(const TasksState());

  final TransportRepository _repository;

  Future<void> load({TransportError? keepError}) async {
    try {
      final tasks = await _repository.tasks();
      final parties = await _repository.parties();
      final deadline = await _repository.assignmentDeadline();
      if (isClosed) return;
      emit(
        TasksState(
          tasks: tasks,
          parties: parties,
          deadline: deadline,
          loading: false,
          error: keepError,
        ),
      );
    } catch (_) {
      if (isClosed) return;
      emit(
        TasksState(
          tasks: state.tasks,
          parties: state.parties,
          deadline: state.deadline,
          loading: false,
          loadFailed: true,
        ),
      );
    }
  }

  /// Runs [action], then reloads. A refused or failed action shows its error.
  Future<void> run(Future<void> Function(TransportRepository) action) async {
    TransportError? error;
    try {
      await action(_repository);
    } on TransportException catch (e) {
      error = e.error;
    } catch (_) {
      error = TransportError.failed;
    }
    await load(keepError: error);
  }
}
