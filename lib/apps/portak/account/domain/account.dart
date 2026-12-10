import 'package:equatable/equatable.dart';

/// SAMPLE support rules. The real limits come from the client.
class SupportRules {
  const SupportRules._();

  static const int maxMessageLength = 500;
}

enum DocumentKind { invoice, packingList, other }

class CustomerDocument extends Equatable {
  const CustomerDocument({
    required this.id,
    required this.name,
    required this.kind,
    required this.shipmentRef,
  });

  final String id;
  final String name;
  final DocumentKind kind;
  final String shipmentRef;

  @override
  List<Object?> get props => [id, name, kind, shipmentRef];
}

class SupportMessage extends Equatable {
  const SupportMessage({required this.id, required this.text});

  final String id;
  final String text;

  @override
  List<Object?> get props => [id, text];
}

enum SupportError { empty, tooLong }

class SupportException implements Exception {
  const SupportException(this.error);

  final SupportError error;
}

abstract interface class AccountRepository {
  Future<List<CustomerDocument>> documents();

  Future<List<SupportMessage>> supportMessages();

  /// Throws [SupportException] for an empty or too-long text.
  Future<void> sendSupport(String text);
}
