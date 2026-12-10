import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../domain/portal_access_grant.dart';
import '../domain/portal_access_repository.dart';

enum PortalAccessStatus { loading, loaded, failed }

class PortalAccessState extends Equatable {
  const PortalAccessState({
    this.status = PortalAccessStatus.loading,
    this.grants = const [],
  });

  final PortalAccessStatus status;

  /// Active grants only. A withdrawn grant never reaches the screen.
  final List<PortalAccessGrant> grants;

  @override
  List<Object?> get props => [status, grants];
}

class PortalAccessCubit extends Cubit<PortalAccessState> {
  PortalAccessCubit(this._repository, {required this.granteeId})
      : super(const PortalAccessState());

  final PortalAccessRepository _repository;

  /// Null when nobody is signed in: there is nothing to load and the list is
  /// empty.
  final String? granteeId;

  Future<void> load() async {
    final id = granteeId;
    if (id == null) {
      emit(const PortalAccessState(status: PortalAccessStatus.loaded));
      return;
    }
    emit(const PortalAccessState());
    try {
      final all = await _repository.grantsFor(id);
      if (isClosed) return;
      emit(
        PortalAccessState(
          status: PortalAccessStatus.loaded,
          grants: all.where((g) => g.isActive).toList(),
        ),
      );
    } catch (_) {
      if (isClosed) return;
      emit(const PortalAccessState(status: PortalAccessStatus.failed));
    }
  }
}
