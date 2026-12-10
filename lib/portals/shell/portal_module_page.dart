import 'package:flutter/material.dart';

import '../../core/l10n/l10n.dart';
import '../../core/layout/layout.dart';
import '../../core/widgets/widgets.dart';
import '../access/domain/portal_id.dart';
import '../access/presentation/portal_names.dart';

/// Opening screen of one portal module. Every module is a starting shell
/// until its features are built; real modules replace it one by one.
class PortalModulePage extends StatelessWidget {
  const PortalModulePage({super.key, required this.portal});

  final PortalId portal;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Scaffold(
      appBar: AppBar(title: Text(portal.displayName(l10n))),
      body: SafeArea(
        child: ContentFrame(
          child: Center(
            child: MessageStateView(
              icon: Icons.construction_outlined,
              title: l10n.placeholderTitle,
              message: l10n.placeholderBody,
            ),
          ),
        ),
      ),
    );
  }
}
