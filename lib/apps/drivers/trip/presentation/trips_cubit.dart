import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../domain/trip.dart';

class TripsState extends Equatable {
  const TripsState({
    this.trips = const [],
    this.loading = true,
    this.loadFailed = false,
    this.error,
  });

  final List<Trip> trips;
  final bool loading;
  final bool loadFailed;
  final TripError? error;

  Trip? byId(String id) {
    for (final t in trips) {
      if (t.id == id) return t;
    }
    return null;
  }

  @override
  List<Object?> get props => [trips, loading, loadFailed, error];
}

class TripsCubit extends Cubit<TripsState> {
  TripsCubit(this._repository, this.driverId) : super(const TripsState());

  final TripRepository _repository;
  final String driverId;

  Future<void> load({TripError? keepError}) async {
    try {
      final trips = await _repository.trips(driverId);
      if (isClosed) return;
      emit(TripsState(trips: trips, loading: false, error: keepError));
    } catch (_) {
      if (isClosed) return;
      emit(TripsState(trips: state.trips, loading: false, loadFailed: true));
    }
  }

  Future<void> run(Future<void> Function(TripRepository) action) async {
    TripError? error;
    try {
      await action(_repository);
    } on TripException catch (e) {
      error = e.error;
    } catch (_) {
      error = TripError.failed;
    }
    await load(keepError: error);
  }
}
