import 'package:equatable/equatable.dart';
import 'package:flutter/material.dart';

import 'state_views.dart';

/// The state of a screen that reads data.
sealed class ViewState<T> extends Equatable {
  const ViewState();

  @override
  List<Object?> get props => const [];
}

class ViewLoading<T> extends ViewState<T> {
  const ViewLoading();
}

class ViewEmpty<T> extends ViewState<T> {
  const ViewEmpty();
}

class ViewOffline<T> extends ViewState<T> {
  const ViewOffline();
}

class ViewError<T> extends ViewState<T> {
  const ViewError([this.message]);

  final String? message;

  @override
  List<Object?> get props => [message];
}

class ViewData<T> extends ViewState<T> {
  const ViewData(this.data);

  final T data;

  @override
  List<Object?> get props => [data];
}

/// Renders a [ViewState] with pull-to-refresh in every settled state.
class ViewStateBuilder<T> extends StatelessWidget {
  const ViewStateBuilder({
    super.key,
    required this.state,
    required this.onRefresh,
    required this.builder,
    this.empty,
  });

  final ViewState<T> state;
  final Future<void> Function() onRefresh;
  final Widget Function(BuildContext context, T data) builder;
  final Widget? empty;

  @override
  Widget build(BuildContext context) {
    final current = state;
    if (current is ViewLoading<T>) {
      return const SingleChildScrollView(child: LoadingStateView());
    }
    final Widget child = switch (current) {
      ViewData<T>(:final data) => builder(context, data),
      ViewEmpty<T>() => empty ?? const EmptyStateView(),
      ViewOffline<T>() => OfflineStateView(onRetry: onRefresh),
      ViewError<T>(:final message) =>
        ErrorStateView(onRetry: onRefresh, message: message),
      ViewLoading<T>() => const LoadingStateView(),
    };
    return RefreshIndicator(
      onRefresh: onRefresh,
      child: LayoutBuilder(
        builder: (context, constraints) => SingleChildScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: constraints.maxHeight),
            child: child,
          ),
        ),
      ),
    );
  }
}
