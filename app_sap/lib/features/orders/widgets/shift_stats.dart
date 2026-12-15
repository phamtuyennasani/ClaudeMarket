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

/// Các ô số liệu của ca (B01, H02, I03). Bốn ô: điện thoại lưới 2 × 2, tablet một hàng 4 ô.
/// Nhiều hơn (thêm Thu tiền mặt, Thu chuyển khoản): điện thoại vẫn 2 ô một hàng, tablet chia
/// hai hàng. Các ô cách nhau 1 điểm, lộ nền #E6ECE8 làm đường kẻ.
class ShiftStatsGrid extends StatelessWidget {
  const ShiftStatsGrid({super.key, required this.items, this.loading = false});

  /// Số liệu ca từ `summary` của `GET /sales`. [emptyCaption] là dòng dưới
  /// "0 đơn" khi chưa có đơn ("trong ca này" như Figma I03, "trong 7 ngày").
  ///
  /// Máy chủ chia tiền đã thu theo hình thức thì thêm ô Thu tiền mặt, Thu chuyển khoản. Điện thoại
  /// đặt hai ô này thành hàng thứ ba, ngay dưới Tiền đã thu; tablet ([tablet]) gom Tiền đã thu và
  /// hai ô này thành hàng dưới.
  factory ShiftStatsGrid.of(
    ShiftSalesSummary s, {
    Key? key,
    String emptyCaption = 'trong ca này',
    bool tablet = false,
  }) {
    final orders = ShiftStat(
      'Số đơn',
      '${s.ordersCount} đơn',
      s.ordersCount == 0
          ? emptyCaption
          : s.debtOrdersCount > 0
          ? '${s.debtOrdersCount} đơn có ghi nợ'
          : 'không đơn nào ghi nợ',
    );
    final revenue = ShiftStat(
      'Doanh thu',
      money(s.revenue),
      'gồm cả phần ghi nợ',
    );
    final collected = s.collected ?? s.paidAmount;
    // Figma B01 ghi chung "tiền bán cộng thu nợ" cả khi ca có thu nợ.
    final paid = ShiftStat(
      'Tiền đã thu',
      money(collected),
      'tiền bán cộng thu nợ',
    );
    final debt = ShiftStat(
      'Ghi nợ mới',
      money(s.newDebt),
      s.debtCustomersCount > 0
          ? 'của ${s.debtCustomersCount} khách sỉ'
          : 'chưa có',
    );
    final cash = s.cashCollected;
    final transfer = s.transferCollected;
    if (cash == null || transfer == null) {
      return ShiftStatsGrid(key: key, items: [orders, revenue, paid, debt]);
    }
    final split = [
      ShiftStat('Thu tiền mặt', money(cash), collectedShare(cash, collected)),
      ShiftStat(
        'Thu chuyển khoản',
        money(transfer),
        collectedShare(transfer, collected),
      ),
    ];
    return ShiftStatsGrid(
      key: key,
      items: tablet
          ? [orders, revenue, debt, paid, ...split]
          : [orders, revenue, paid, debt, ...split],
    );
  }

  /// "75% tiền đã thu"; chưa thu đồng nào thì "chưa có".
  static String collectedShare(int part, int collected) => collected <= 0
      ? 'chưa có'
      : '${(part * 100 / collected).round()}% tiền đã thu';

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
    // Tablet: tới 4 ô thì một hàng, nhiều hơn thì hai hàng. Điện thoại: 2 ô một hàng.
    final perRow = tablet
        ? (items.length <= 4 ? items.length : (items.length + 1) ~/ 2)
        : 2;

    final Widget grid = Column(
      children: [
        for (var r = 0; r < items.length; r += perRow) ...[
          if (r > 0) const SizedBox(height: 1),
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (var i = r; i < r + perRow; i++) ...[
                  if (i > r) gapH,
                  if (i < items.length) cell(items[i]) else const Spacer(),
                ],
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
