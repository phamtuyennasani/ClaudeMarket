import 'package:flutter/material.dart';

import '../../../core/theme.dart';
import '../../../widgets/display.dart';

class StatStripItem {
  const StatStripItem(this.label, this.value, {this.caption});
  final String label;
  final String value;
  final String? caption;
}

/// Cỡ chữ và lề của dải số liệu theo từng khung Figma.
enum StatStripSize {
  /// Điện thoại (D01, D02): nhãn 12.5, số 17.
  compact,

  /// Ngăn chi tiết lô trên tablet (D02): nhãn 13, số 18.
  sheet,

  /// Đầu màn tồn kho tablet (D01): nhãn 13, số 22.
  large,
}

/// Dải 3 ô số liệu nối nhau, ngăn bằng vạch 1 điểm ("Lô còn hàng | Tồn quá 2 ngày | ...").
class StatStrip extends StatelessWidget {
  const StatStrip({
    super.key,
    required this.items,
    this.size = StatStripSize.compact,
    this.loading = false,
  });

  final List<StatStripItem> items;
  final StatStripSize size;

  /// Hiện khung xương thay cho số.
  final bool loading;

  @override
  Widget build(BuildContext context) {
    final (
      pad,
      labelSize,
      labelLh,
      valueSize,
      valueLh,
      capSize,
      capLh,
    ) = switch (size) {
      StatStripSize.compact => (
        const EdgeInsets.fromLTRB(11, 9.5, 8, 10),
        12.5,
        18.0,
        17.0,
        23.0,
        12.0,
        17.5,
      ),
      StatStripSize.sheet => (
        const EdgeInsets.fromLTRB(12, 9.5, 8, 10.5),
        13.0,
        19.0,
        18.0,
        24.5,
        12.5,
        18.0,
      ),
      StatStripSize.large => (
        const EdgeInsets.fromLTRB(18, 13.5, 12, 14.5),
        13.0,
        19.0,
        22.0,
        29.5,
        12.5,
        18.0,
      ),
    };
    return Container(
      decoration: BoxDecoration(
        color: AppColors.segmentBg,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      clipBehavior: Clip.antiAlias,
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (var i = 0; i < items.length; i++) ...[
              if (i > 0) const SizedBox(width: 1),
              Expanded(
                child: Container(
                  color: AppColors.surface,
                  padding: pad,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        items[i].label,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppText.s(
                          labelSize,
                          c: AppColors.textSecondary,
                          lh: labelLh,
                        ),
                      ),
                      if (loading) ...[
                        SizedBox(height: (valueLh - valueSize * 0.9) / 2 + 2),
                        Skeleton(width: 64, height: valueSize * 0.9, radius: 7),
                        SizedBox(height: (valueLh - valueSize * 0.9) / 2 + 2),
                        const Skeleton(width: 90, height: 11, radius: 6),
                      ] else ...[
                        Text(
                          items[i].value,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: AppText.s(
                            valueSize,
                            w: AppText.semibold,
                            lh: valueLh,
                          ),
                        ),
                        if (items[i].caption != null)
                          Text(
                            items[i].caption!,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppText.s(
                              capSize,
                              c: AppColors.textSecondary,
                              lh: capLh,
                            ),
                          ),
                      ],
                    ],
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
