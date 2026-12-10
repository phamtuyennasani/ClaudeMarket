import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/layout.dart';
import '../../../core/theme.dart';
import '../../../widgets/display.dart';
import '../orders_api.dart';

/// Một ô số liệu ca ("Số đơn / 15 đơn / 3 đơn có ghi nợ").
class ShiftStat {
  const ShiftStat(this.label, this.value, this.caption);
  final String label;
  final String value;
  final String caption;
}

/// Bốn ô số liệu của ca (B01, H02, I03): điện thoại lưới 2 × 2, tablet một hàng 4 ô.
/// Các ô cách nhau 1 điểm, lộ nền #E6ECE8 làm đường kẻ.
class ShiftStatsGrid extends StatelessWidget {
  const ShiftStatsGrid({super.key, required this.items, this.loading = false});

  /// Số liệu ca từ `summary` của `GET /sales`. [emptyCaption] là dòng dưới
  /// "0 đơn" khi chưa có đơn ("trong ca này" như Figma I03, "trong 7 ngày").
  factory ShiftStatsGrid.of(
    ShiftSalesSummary s, {
    Key? key,
    String emptyCaption = 'trong ca này',
  }) => ShiftStatsGrid(
    key: key,
    items: [
      ShiftStat(
        'Số đơn',
        '${s.ordersCount} đơn',
        s.ordersCount == 0
            ? emptyCaption
            : s.debtOrdersCount > 0
            ? '${s.debtOrdersCount} đơn có ghi nợ'
            : 'không đơn nào ghi nợ',
      ),
      ShiftStat('Doanh thu', money(s.revenue), 'gồm cả phần ghi nợ'),
      // Figma B01 ghi chung "tiền bán cộng thu nợ" cả khi ca có thu nợ.
      ShiftStat(
        'Tiền đã thu',
        money(s.collected ?? s.paidAmount),
        'tiền bán cộng thu nợ',
      ),
      ShiftStat(
        'Ghi nợ mới',
        money(s.newDebt),
        s.debtCustomersCount > 0
            ? 'của ${s.debtCustomersCount} khách sỉ'
            : 'chưa có',
      ),
    ],
  );

  /// Đang tải (H02): chỉ cần nhãn, số liệu là khối xương.
  static const loadingItems = [
    ShiftStat('Số đơn', '', ''),
    ShiftStat('Doanh thu', '', ''),
    ShiftStat('Tiền đã thu', '', ''),
    ShiftStat('Ghi nợ mới', '', ''),
  ];

  /// Ca chưa có đơn (I03).
  static const emptyItems = [
    ShiftStat('Số đơn', '0 đơn', 'trong ca này'),
    ShiftStat('Doanh thu', '0đ', 'gồm cả phần ghi nợ'),
    ShiftStat('Tiền đã thu', '0đ', 'tiền bán cộng thu nợ'),
    ShiftStat('Ghi nợ mới', '0đ', 'chưa có'),
  ];

  final List<ShiftStat> items;

  /// Đang tải (H02): giữ nhãn, số liệu là khối xương.
  final bool loading;

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    Widget cell(ShiftStat s) => Expanded(
      child: _StatCell(stat: s, tablet: tablet, loading: loading),
    );
    const gapH = SizedBox(width: 1);

    final Widget grid = tablet
        ? IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (var i = 0; i < items.length; i++) ...[
                  if (i > 0) gapH,
                  cell(items[i]),
                ],
              ],
            ),
          )
        : Column(
            children: [
              for (var r = 0; r < items.length; r += 2) ...[
                if (r > 0) const SizedBox(height: 1),
                IntrinsicHeight(
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      cell(items[r]),
                      gapH,
                      if (r + 1 < items.length)
                        cell(items[r + 1])
                      else
                        const Spacer(),
                    ],
                  ),
                ),
              ],
            ],
          );

    return Container(
      decoration: BoxDecoration(
        color: AppColors.segmentBg,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      clipBehavior: Clip.antiAlias,
      child: grid,
    );
  }
}

class _StatCell extends StatelessWidget {
  const _StatCell({
    required this.stat,
    required this.tablet,
    required this.loading,
  });

  final ShiftStat stat;
  final bool tablet;
  final bool loading;

  @override
  Widget build(BuildContext context) {
    final label = Text(
      stat.label,
      style: tablet
          ? AppText.s(13, c: AppColors.textSecondary, lh: 19)
          : AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
    );
    final List<Widget> body = loading
        ? [
            SizedBox(height: tablet ? 7.5 : 6.5),
            Skeleton(
              width: tablet ? 120 : 104,
              height: tablet ? 20 : 18,
              radius: 6,
            ),
            SizedBox(height: tablet ? 6 : 5),
            Skeleton(
              width: tablet ? 96 : 84,
              height: tablet ? 10 : 9,
              radius: tablet ? 5 : 4.5,
            ),
            // H02: ô đang tải cao bằng ô có số (tablet 94, điện thoại 82).
            const SizedBox(height: 4),
          ]
        : [
            Text(
              stat.value,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: tablet
                  ? AppText.s(22, w: AppText.semibold, lh: 29.5)
                  : AppText.s(19, w: AppText.semibold, lh: 25.5),
            ),
            Text(
              stat.caption,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: tablet
                  ? AppText.s(12.5, c: AppColors.textSecondary, lh: 18)
                  : AppText.s(12, c: AppColors.textSecondary, lh: 17.5),
            ),
          ];
    return Container(
      color: AppColors.surface,
      padding: tablet
          ? const EdgeInsets.fromLTRB(18, 13.5, 18, 14)
          : const EdgeInsets.fromLTRB(14, 10.5, 14, 11),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [label, ...body],
      ),
    );
  }
}
