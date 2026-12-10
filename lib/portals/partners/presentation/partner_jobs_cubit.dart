import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../domain/partner_jobs.dart';

class PartnerJobsState extends Equatable {
  const PartnerJobsState({
    this.jobs = const [],
    this.loading = true,
    this.loadFailed = false,
    this.error,
  });

  final List<PartnerJob> jobs;
  final bool loading;
  final bool loadFailed;
  final PartnerError? error;

  @override
  List<Object?> get props => [jobs, loading, loadFailed, error];
}

class PartnerJobsCubit extends Cubit<PartnerJobsState> {
  PartnerJobsCubit(this._repository) : super(const PartnerJobsState());

  final PartnerJobsRepository _repository;

  Future<void> load({PartnerError? error}) async {
    try {
      final jobs = await _repository.jobs();
      if (isClosed) return;
      emit(PartnerJobsState(jobs: jobs, loading: false, error: error));
    } catch (_) {
      if (isClosed) return;
      emit(PartnerJobsState(
        jobs: state.jobs,
        loading: false,
        loadFailed: true,
      ));
    }
  }

  Future<void> advance(String id) => _run(() => _repository.advance(id));

  Future<void> decline(String id) => _run(() => _repository.decline(id));

  Future<void> _run(Future<void> Function() action) async {
    PartnerError? error;
    try {
      await action();
    } on PartnerException catch (e) {
      error = e.error;
    } catch (_) {
      error = PartnerError.failed;
    }
    await load(error: error);
  }
}
