import 'package:flutter/material.dart';

import '../theme/theme.dart';

class IconBox extends StatelessWidget {
  const IconBox({super.key, required this.icon, this.selected = false});

  final IconData icon;
  final bool selected;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: AppSizes.iconBox,
      height: AppSizes.iconBox,
      decoration: BoxDecoration(
        color: selected ? AppColors.teal : AppColors.pageBackground,
        borderRadius: BorderRadius.circular(AppRadius.iconBox),
      ),
      child: Icon(
        icon,
        size: 20,
        color: selected ? AppColors.surface : AppColors.navy,
      ),
    );
  }
}
