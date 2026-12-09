import 'package:flutter/material.dart';

import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../wallet/domain/wallet.dart';
import '../domain/tracking.dart';
import 'shipment_detail_page.dart';
import 'tracking_labels.dart';

/// The customer's shipments with their current status.
class ShipmentsPage extends StatefulWidget {
  const ShipmentsPage({
    super.key,
    required this.tracking,
    required this.wallet,
  });

  final TrackingRepository tracking;
  final WalletRepository wallet;

  @override
  State<ShipmentsPage> createState() => _ShipmentsPageState();
}

class _ShipmentsPageState extends State<ShipmentsPage> {
  List<TrackedShipment>? _items;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    try {
      final items = await widget.tracking.shipments();
      if (mounted) setState(() => _items = items);
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final items = _items;
    Widget body;
    if (_failed) {
      body = Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(l10n.trackLoadFailed),
          TextButton(
            key: const Key('track_retry'),
            onPressed: _load,
            child: Text(l10n.trackRetry),
          ),
        ],
      );
    } else if (items == null) {
      body = const CircularProgressIndicator();
    } else if (items.isEmpty) {
      body = Text(l10n.trackEmpty, key: const Key('track_empty'));
    } else {
      body = ListView(
        padding: const EdgeInsets.all(AppSpacing.screen),
        children: [
          for (final s in items)
            Card(
              child: ListTile(
                key: Key('track_item_${s.id}'),
                minTileHeight: AppSizes.input,
                title: Directionality(
                  textDirection: TextDirection.ltr,
                  child: Text(s.reference, textAlign: TextAlign.start),
                ),
                subtitle: Text(
                  '${l10n.trackRoute(s.origin, s.destination)}\n'
                  '${l10n.statusLabel(s.status)}',
                ),
                isThreeLine: true,
                trailing: const Icon(Icons.chevron_right),
                onTap: () async {
                  await Navigator.of(context).push<void>(
                    MaterialPageRoute(
                      builder: (_) => ShipmentDetailPage(
                        shipmentId: s.id,
                        tracking: widget.tracking,
                        wallet: widget.wallet,
                      ),
                    ),
                  );
                  if (mounted) await _load();
                },
              ),
            ),
        ],
      );
    }
    return Scaffold(
      key: const Key('shipments_page'),
      appBar: AppBar(title: Text(l10n.trackTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: body,
        ),
      ),
    );
  }
}
