import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import '../theme/theme.dart';
import 'app_card.dart';

class AdminTableRow {
  const AdminTableRow({required this.cells, this.action});

  /// One widget per column, in column order.
  final List<Widget> cells;
  final Widget? action;
}

/// Admin data table. Scrolls sideways when the screen is too narrow.
class AdminTable extends StatelessWidget {
  const AdminTable({
    super.key,
    required this.columns,
    required this.rows,
    this.columnWidth = 140,
  });

  final List<String> columns;
  final List<AdminTableRow> rows;
  final double columnWidth;

  @override
  Widget build(BuildContext context) {
    final hasActions = rows.any((row) => row.action != null);
    final headers = [...columns, if (hasActions) context.l10n.columnAction];
    return AppCard(
      padding: EdgeInsets.zero,
      child: LayoutBuilder(
        builder: (context, constraints) {
          final minWidth = columnWidth * headers.length;
          final width =
              constraints.maxWidth > minWidth ? constraints.maxWidth : minWidth;
          return SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: SizedBox(
              width: width,
              child: Table(
                defaultVerticalAlignment: TableCellVerticalAlignment.middle,
                border: const TableBorder(
                  horizontalInside: BorderSide(color: AppColors.border),
                ),
                children: [
                  TableRow(
                    decoration:
                        const BoxDecoration(color: AppColors.pageBackground),
                    children: [
                      for (final header in headers)
                        _cell(Text(header, style: AppTextStyles.badge)),
                    ],
                  ),
                  for (final row in rows)
                    TableRow(
                      children: [
                        for (final cell in row.cells) _cell(cell),
                        if (hasActions)
                          _cell(row.action ?? const SizedBox.shrink()),
                      ],
                    ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  Widget _cell(Widget child) => Padding(
        padding: const EdgeInsets.all(AppSpacing.betweenCards),
        child: Align(alignment: AlignmentDirectional.centerStart, child: child),
      );
}
