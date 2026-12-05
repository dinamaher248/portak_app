import 'package:flutter/material.dart';

import '../theme/theme.dart';

/// The three branded role identities. Roles without their own artwork use
/// [AppBrand.client].
enum AppBrand {
  client('assets/icons/portak_client.png'),
  driver('assets/icons/portak_driver.png'),
  broker('assets/icons/portak_broker.png');

  const AppBrand(this.asset);

  final String asset;
}

class RoleIcon extends StatelessWidget {
  const RoleIcon(this.brand, {super.key, this.size = 64});

  final AppBrand brand;
  final double size;

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(size * 0.24),
      child: Image.asset(
        brand.asset,
        width: size,
        height: size,
        fit: BoxFit.cover,
        excludeFromSemantics: true,
        errorBuilder: (_, __, ___) =>
            Icon(Icons.local_shipping, size: size, color: AppColors.teal),
      ),
    );
  }
}
