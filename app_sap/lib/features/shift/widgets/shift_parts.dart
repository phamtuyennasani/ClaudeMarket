import 'package:flutter/material.dart';

import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';

/// Ô đồng hồ nền xanh nhạt ở thẻ "Ca ngày 08/12" (điện thoại 44 bo 12, tablet 52 bo 14).
class ClockTile extends StatelessWidget {
  const ClockTile({
    super.key,
    required this.size,
    required this.iconSize,
    required this.radius,
  });
  final double size;
  final double iconSize;
  final double radius;

  @override
  Widget build(BuildContext context) => Container(
    width: size,
    height: size,
    decoration: BoxDecoration(
      color: AppColors.primarySoft,
      borderRadius: BorderRadius.circular(radius),
    ),
    alignment: Alignment.center,
    child: AppIcon(
      AppIcons.clock,
      size: iconSize,
      color: AppColors.primaryText,
    ),
  );
}

/// Một ô số liệu của ca ("Số đơn / 15 đơn / trong ca này").
class ShiftStat {
  const ShiftStat(
    this.label,
    this.value,
    this.caption, {
    this.span = 1,
    this.valueColor,
  });
  final String label;
  final String value;
  final String caption;

  /// Số cột ô này chiếm (ô Tiền báo cáo trên tablet rộng gấp đôi).
  final int span;

  /// Màu số tiền; mặc định màu chữ thường.
  final Color? valueColor;
}

/// Lưới số liệu ca: các ô trắng cách nhau 1 điểm trên nền #E6ECE8, viền ngoài, bo 14.
/// Điện thoại 2 cột, tablet 4 cột.
class ShiftStatGrid extends StatelessWidget {
  const ShiftStatGrid({
    super.key,
    required this.items,
    required this.columns,
    required this.tablet,
  });

  final List<ShiftStat> items;
  final int columns;
  final bool tablet;

  Widget _cell(ShiftStat s) {
    return ColoredBox(
      color: AppColors.surface,
      child: Padding(
        padding: tablet
            ? const EdgeInsets.fromLTRB(18, 13.5, 18, 14.5)
            : const EdgeInsets.fromLTRB(14, 10.5, 14, 11),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              s.label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: AppText.s(
                tablet ? 13 : 12.5,
                c: AppColors.textSecondary,
                lh: tablet ? 19 : 18,
              ),
            ),
            const SizedBox(height: 0.5),
            FittedBox(
              fit: BoxFit.scaleDown,
              alignment: Alignment.centerLeft,
              child: Text(
                s.value,
                style: AppText.s(
                  tablet ? 22 : 19,
                  w: AppText.semibold,
                  c: s.valueColor ?? AppColors.text,
                  lh: tablet ? 29.5 : 25.5,
                ),
              ),
            ),
            Text(
              s.caption,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: AppText.s(
                tablet ? 12.5 : 12,
                c: AppColors.textSecondary,
                lh: tablet ? 18 : 17.5,
              ),
            ),
          ],
        ),
      ),
    );
  }

  int _spanOf(List<ShiftStat> row) =>
      row.fold(0, (sum, s) => sum + s.span.clamp(1, columns));

  @override
  Widget build(BuildContext context) {
    // Xếp ô vào từng hàng theo số cột mỗi ô chiếm; hết chỗ thì sang hàng mới.
    final rows = <List<ShiftStat>>[];
    var used = columns;
    for (final s in items) {
      final span = s.span.clamp(1, columns);
      if (used + span > columns) {
        rows.add([]);
        used = 0;
      }
      rows.last.add(s);
      used += span;
    }
    return Container(
      decoration: BoxDecoration(
        color: AppColors.segmentBg,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      clipBehavior: Clip.antiAlias,
      child: Column(
        children: [
          for (var r = 0; r < rows.length; r++) ...[
            if (r > 0) const SizedBox(height: 1),
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (var c = 0; c < rows[r].length; c++) ...[
                    if (c > 0) const SizedBox(width: 1),
                    Expanded(
                      flex: rows[r][c].span.clamp(1, columns),
                      child: _cell(rows[r][c]),
                    ),
                  ],
                  // Hàng cuối chưa đủ cột: phần còn lại để trắng.
                  if (_spanOf(rows[r]) < columns) ...[
                    const SizedBox(width: 1),
                    Expanded(
                      flex: columns - _spanOf(rows[r]),
                      child: ColoredBox(color: AppColors.surface),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}
