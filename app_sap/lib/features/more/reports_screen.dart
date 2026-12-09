import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import 'more_api.dart';
import 'more_data.dart';
import 'widgets/more_widgets.dart';

const _profitNote =
    'Lợi nhuận bằng doanh thu trừ giá báo của phần hàng đã bán.';

/// G01 Báo cáo của sạp (`GET /reports/summary`); I08 khi `?demo=empty`,
/// khung xương khi `?demo=loading`.
/// Điện thoại: màn con của Thêm. Tablet: mục "Báo cáo" ở thanh bên.
class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key});

  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  ReportPeriod _period = ReportPeriod.week;

  /// Báo cáo đã tải theo từng khoảng.
  final _reports = <ReportPeriod, StallReport>{};
  final _errors = <ReportPeriod, Object>{};
  final _loading = <ReportPeriod>{};
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    // Khung "đang tải" chỉ là giao diện, không gọi API.
    if (demoStateOf(GoRouterState.of(context).uri) != DemoState.loading) {
      _load(_period);
    }
  }

  Future<void> _load(ReportPeriod p) async {
    setState(() {
      _loading.add(p);
      _errors.remove(p);
    });
    try {
      final report = await fetchReport(p.range);
      _reports[p] = report;
    } on Object catch (e) {
      _errors[p] = e;
      // Đã có số cũ (kéo để tải lại): giữ số cũ, chỉ báo lỗi.
      if (_reports.containsKey(p) && mounted) showApiError(context, e);
    }
    if (mounted) setState(() => _loading.remove(p));
  }

  void _select(ReportPeriod p) {
    setState(() => _period = p);
    final demo = demoStateOf(GoRouterState.of(context).uri);
    if (demo != DemoState.loading &&
        !_reports.containsKey(p) &&
        !_loading.contains(p)) {
      _load(p);
    }
  }

  @override
  Widget build(BuildContext context) {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    final tablet = isTablet(context);
    final base = _reports[_period];
    final error = base == null ? _errors[_period] : null;
    final report = base == null || demo != DemoState.empty
        ? base
        : base.toEmpty();
    final loading =
        demo == DemoState.loading || (report == null && error == null);
    final state = _ReportState(
      report: report,
      loading: loading,
      error: error,
      onRetry: () => _load(_period),
      period: _period,
      onPeriod: _select,
    );

    return AppPage(
      tab: NavTab.reports,
      title: 'Báo cáo của sạp',
      subtitle: tablet
          ? 'Sạp chỉ thấy số liệu của mình. $_profitNote'
          : 'Sạp chỉ thấy số liệu của mình',
      onBack: () => goBack(context, NavTab.more.path),
      showPhoneNav: true,
      background: tablet ? AppColors.bg : Colors.white,
      body: tablet
          ? _TabletBody(state: state)
          : RefreshIndicator(
              onRefresh: () => _load(_period),
              child: _PhoneBody(state: state),
            ),
    );
  }
}

/// Những gì hai bố cục cần: báo cáo (null khi đang tải hoặc lỗi), khoảng đang chọn.
class _ReportState {
  const _ReportState({
    required this.report,
    required this.loading,
    required this.error,
    required this.onRetry,
    required this.period,
    required this.onPeriod,
  });

  final StallReport? report;
  final bool loading;
  final Object? error;
  final VoidCallback onRetry;
  final ReportPeriod period;
  final ValueChanged<ReportPeriod> onPeriod;
}

// ---------------------------------------------------------------------------
// Điện thoại
// ---------------------------------------------------------------------------

class _PhoneBody extends StatelessWidget {
  const _PhoneBody({required this.state});
  final _ReportState state;

  @override
  Widget build(BuildContext context) {
    final report = state.report;
    final error = state.error;
    final List<Widget> content;
    if (state.loading || report == null) {
      content = [
        const Skeleton(width: 260, height: 13),
        const SizedBox(height: 12),
        if (error != null)
          SizedBox(
            height: 360,
            child: LoadErrorView(error: error, onRetry: state.onRetry),
          )
        else ...[
          const _StatGridSkeleton(tablet: false),
          const SizedBox(height: 12),
          const _ChartCardSkeleton(tablet: false),
        ],
      ];
    } else {
      final range = report.rangeText(tablet: false);
      content = [
        Text(
          report.isEmpty ? '$range.' : '$range. $_profitNote',
          style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
        ),
        const SizedBox(height: 12),
        _StatGrid(report: report, tablet: false),
        const SizedBox(height: 12),
        if (report.isEmpty)
          SizedBox(
            height: 351,
            child: AppCard(
              child: MoreEmptyState(
                icon: AppIcons.chart,
                title: report.emptyTitle,
                message:
                    'Báo cáo có số khi sạp có đơn bán. Thử chọn khoảng thời gian khác.',
                messageWidth: 266,
                tablet: false,
              ),
            ),
          )
        else ...[
          _ChartCard(report: report, tablet: false),
          const SizedBox(height: 12),
          _LotCard(key: ValueKey(report), report: report, tablet: false),
        ],
      ];
    }
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
      children: [
        SegmentedTabs<ReportPeriod>(
          options: ReportPeriod.values,
          selected: state.period,
          onChanged: state.onPeriod,
          labelOf: (p) => p.label,
        ),
        const SizedBox(height: 11.5),
        ...content,
      ],
    );
  }
}

// ---------------------------------------------------------------------------
// Tablet
// ---------------------------------------------------------------------------

class _TabletBody extends StatelessWidget {
  const _TabletBody({required this.state});
  final _ReportState state;

  @override
  Widget build(BuildContext context) {
    final report = state.report;
    final error = state.error;
    final ready = !state.loading && report != null;
    final top = [
      Row(
        children: [
          SizedBox(
            width: 250,
            child: SegmentedTabs<ReportPeriod>(
              options: ReportPeriod.values,
              selected: state.period,
              onChanged: state.onPeriod,
              labelOf: (p) => p.label,
            ),
          ),
          const SizedBox(width: 10),
          if (!ready)
            const Skeleton(width: 130, height: 13)
          else
            Flexible(
              child: Text(
                report.rangeText(tablet: true),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: AppText.s(13.5, c: AppColors.textSecondary, lh: 19.5),
              ),
            ),
        ],
      ),
      const SizedBox(height: 14),
      if (ready)
        _StatGrid(report: report, tablet: true)
      else if (error == null)
        const _StatGridSkeleton(tablet: true),
      if (ready || error == null) const SizedBox(height: 14),
    ];

    Widget cards(double? height) {
      final Widget content;
      if (!ready && error != null) {
        content = AppCard(
          child: LoadErrorView(error: error, onRetry: state.onRetry),
        );
      } else if (!ready) {
        content = const Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(flex: 584, child: _ChartCardSkeleton(tablet: true)),
            SizedBox(width: 14),
            Expanded(
              flex: 450,
              child: _ChartCardSkeleton(tablet: true, rows: true),
            ),
          ],
        );
      } else if (report.isEmpty) {
        content = AppCard(
          child: MoreEmptyState(
            icon: AppIcons.chart,
            title: report.emptyTitle,
            message:
                'Báo cáo có số khi sạp có đơn bán. Thử chọn khoảng thời gian khác.',
            messageWidth: 434,
            tablet: true,
          ),
        );
      } else {
        content = Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(
              flex: 584,
              child: _ChartCard(report: report, tablet: true),
            ),
            const SizedBox(width: 14),
            Expanded(
              flex: 450,
              child: _LotCard(
                key: ValueKey(report),
                report: report,
                tablet: true,
              ),
            ),
          ],
        );
      }
      return height == null
          ? content
          : SizedBox(height: height, child: content);
    }

    return LayoutBuilder(
      builder: (context, box) {
        // Đủ cao (tablet ngang 820) thì hai khối dưới kéo hết chiều cao như Figma;
        // thấp hơn thì cuộn, mỗi khối cao 420.
        if (box.maxHeight >= 600) {
          return Padding(
            padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ...top,
                Expanded(child: cards(null)),
              ],
            ),
          );
        }
        return SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [...top, cards(420)],
          ),
        );
      },
    );
  }
}

// ---------------------------------------------------------------------------
// Lợi nhuận theo lô
// ---------------------------------------------------------------------------

/// "Lợi nhuận theo lô": điện thoại dạng danh sách, tablet dạng bảng.
/// Hiện trước [_firstLots] lô lãi cao nhất, bấm "Xem thêm" để hiện đủ.
/// Lô chưa có giá báo ghi "thiếu giá" (không ghi 0).
class _LotCard extends StatefulWidget {
  const _LotCard({super.key, required this.report, required this.tablet});
  final StallReport report;
  final bool tablet;

  @override
  State<_LotCard> createState() => _LotCardState();
}

const _firstLots = 10;

class _LotCardState extends State<_LotCard> {
  bool _all = false;

  Widget _profit(LotProfit lot, double lh) {
    final p = lot.profit;
    return p == null
        ? Text(
            'thiếu giá',
            style: AppText.s(
              15,
              w: AppText.semibold,
              c: AppColors.badge,
              lh: lh,
            ),
          )
        : Text(
            money(p),
            style: AppText.s(15, w: AppText.semibold, lh: lh),
          );
  }

  String _sold(LotProfit lot) =>
      '${qty(lot.soldUnits)}${lot.unitName.isEmpty ? '' : ' ${lot.unitName}'}';

  Widget _lotName(LotProfit lot) => Column(
    mainAxisSize: MainAxisSize.min,
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(
        lot.productName,
        style: AppText.s(15, w: AppText.semibold, lh: 19.5),
      ),
      Text(
        'Lô nhận ${dayMonth(lot.receivedAt)}',
        style: AppText.s(12.5, c: AppColors.textSecondary, lh: 16.5),
      ),
    ],
  );

  /// Ghi chú dưới tiêu đề: lô thiếu giá báo.
  Widget? _missingNote(EdgeInsets padding) {
    final n = widget.report.lotsMissingBaoPrice;
    if (n <= 0) return null;
    return Padding(
      padding: padding,
      child: Text(
        '$n lô chưa có giá báo, lợi nhuận của sạp chưa tính các lô này.',
        style: AppText.s(13, c: AppColors.badge, lh: 19),
      ),
    );
  }

  /// "Xem thêm" và câu báo danh sách chưa đủ, dưới danh sách.
  List<Widget> _footer(int hidden, EdgeInsets padding) {
    final truncated = widget.report.lotsTruncatedAt;
    return [
      if (hidden > 0) ...[
        const HDivider(),
        InkWell(
          onTap: () => setState(() => _all = true),
          child: SizedBox(
            height: 48,
            child: Center(
              child: Text(
                'Xem thêm $hidden lô',
                style: AppText.s(
                  14.5,
                  w: AppText.medium,
                  c: AppColors.primaryText,
                  lh: 21,
                ),
              ),
            ),
          ),
        ),
      ],
      if (truncated != null && (_all || hidden == 0)) ...[
        const HDivider(),
        Padding(
          padding: padding,
          child: Text(
            'Danh sách chưa đủ: chỉ tải ${number(truncated)} lô đầu.',
            style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
          ),
        ),
      ],
    ];
  }

  @override
  Widget build(BuildContext context) {
    final all = widget.report.lots;
    final lots = _all || all.length <= _firstLots
        ? all
        : all.sublist(0, _firstLots);
    final hidden = all.length - lots.length;
    return widget.tablet ? _tablet(lots, hidden) : _phone(lots, hidden);
  }

  Widget _phone(List<LotProfit> lots, int hidden) {
    const pad = EdgeInsets.fromLTRB(14, 0, 14, 9);
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Padding(
            padding: EdgeInsets.fromLTRB(14, 11, 14, 9),
            child: _CardTitle('Lợi nhuận theo lô', 'cao nhất', tablet: false),
          ),
          ?_missingNote(pad),
          for (final lot in lots) ...[
            const HDivider(),
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 11, 14, 11.5),
              child: Row(
                children: [
                  Expanded(child: _lotName(lot)),
                  const SizedBox(width: 12),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      _profit(lot, 19.5),
                      Text(
                        'đã bán ${_sold(lot)}',
                        style: AppText.s(
                          12.5,
                          c: AppColors.textSecondary,
                          lh: 16.5,
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ],
          ..._footer(hidden, const EdgeInsets.fromLTRB(14, 10, 14, 11)),
        ],
      ),
    );
  }

  Widget _tablet(List<LotProfit> lots, int hidden) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Padding(
            padding: EdgeInsets.fromLTRB(20, 13, 20, 15),
            child: _CardTitle('Lợi nhuận theo lô', 'cao nhất', tablet: true),
          ),
          ?_missingNote(const EdgeInsets.fromLTRB(20, 0, 20, 12)),
          Flexible(
            child: SingleChildScrollView(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  AppTable(
                    bordered: false,
                    rowHeight: 62,
                    columns: const [
                      TableCol('Lô', flex: 172),
                      TableCol('Đã bán', flex: 127, align: TextAlign.right),
                      TableCol('Lợi nhuận', flex: 149, align: TextAlign.right),
                    ],
                    rows: [
                      for (final lot in lots)
                        [
                          _lotName(lot),
                          Text(_sold(lot), style: AppText.s(15, lh: 22)),
                          _profit(lot, 22),
                        ],
                    ],
                  ),
                  ..._footer(hidden, const EdgeInsets.fromLTRB(20, 12, 20, 12)),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// Phần dùng chung điện thoại và tablet
// ---------------------------------------------------------------------------

/// Tiêu đề khối: "Doanh thu theo ca  triệu đồng".
class _CardTitle extends StatelessWidget {
  const _CardTitle(this.title, this.note, {required this.tablet});
  final String title;
  final String note;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.baseline,
      textBaseline: TextBaseline.alphabetic,
      children: [
        Text(title, style: AppText.s(16.5, w: AppText.semibold, lh: 24)),
        SizedBox(width: tablet ? 10 : 8),
        Flexible(
          child: Text(
            note,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
          ),
        ),
      ],
    );
  }
}

/// Bốn ô số liệu: Số đơn, Doanh thu, Tiền đã thu, Lợi nhuận của sạp.
/// Điện thoại 2 × 2, tablet 1 × 4; các ô cách nhau 1 điểm cho lộ nền xám.
class _StatGrid extends StatelessWidget {
  const _StatGrid({required this.report, required this.tablet});
  final StallReport report;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final tiles = [
      _Stat('Số đơn', report.ordersText, report.shiftsText, tablet: tablet),
      _Stat(
        'Doanh thu',
        money(report.revenue),
        'gồm cả ghi nợ',
        tablet: tablet,
      ),
      _Stat(
        'Tiền đã thu',
        money(report.collected),
        report.collectedCaption,
        tablet: tablet,
      ),
      _Stat(
        'Lợi nhuận của sạp',
        money(report.profit),
        report.profitCaption,
        tablet: tablet,
      ),
    ];
    return _GridFrame(tablet: tablet, tiles: tiles);
  }
}

class _GridFrame extends StatelessWidget {
  const _GridFrame({required this.tablet, required this.tiles});
  final bool tablet;
  final List<Widget> tiles;

  @override
  Widget build(BuildContext context) {
    Widget row(List<Widget> cells) => IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (var i = 0; i < cells.length; i++) ...[
            if (i > 0) const SizedBox(width: 1),
            Expanded(
              child: ColoredBox(color: Colors.white, child: cells[i]),
            ),
          ],
        ],
      ),
    );
    return Container(
      decoration: BoxDecoration(
        color: AppColors.segmentBg,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      clipBehavior: Clip.antiAlias,
      child: tablet
          ? row(tiles)
          : Column(
              children: [
                row(tiles.sublist(0, 2)),
                const SizedBox(height: 1),
                row(tiles.sublist(2, 4)),
              ],
            ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat(this.label, this.value, this.caption, {required this.tablet});
  final String label;
  final String value;
  final String caption;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: tablet
          ? const EdgeInsets.fromLTRB(18, 13.5, 14, 14.5)
          : const EdgeInsets.fromLTRB(14, 10.5, 10, 11),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: tablet
                ? AppText.s(13, c: AppColors.textSecondary, lh: 19)
                : AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
          ),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Text(
              value,
              style: tablet
                  ? AppText.s(22, w: AppText.semibold, lh: 29.5)
                  : AppText.s(19, w: AppText.semibold, lh: 25.5),
            ),
          ),
          Text(
            caption,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: tablet
                ? AppText.s(12.5, c: AppColors.textSecondary, lh: 18)
                : AppText.s(12, c: AppColors.textSecondary, lh: 17.5),
          ),
        ],
      ),
    );
  }
}

/// Khối "Doanh thu theo ca" có biểu đồ cột.
class _ChartCard extends StatelessWidget {
  const _ChartCard({required this.report, required this.tablet});
  final StallReport report;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final open = report.openShift;
    final bars = report.bars;
    final note = tablet && open != null
        ? 'triệu đồng, ca ${dayMonth(open.workDate)} đang mở'
        : 'triệu đồng';
    final chart = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: EdgeInsets.only(left: tablet ? 0 : 2),
          child: _CardTitle('Doanh thu theo ca', note, tablet: tablet),
        ),
        SizedBox(height: tablet ? 15 : 13),
        ReportBarChart(bars: bars, tablet: tablet),
        // Chỉ một cột (xem "Ca này") thì không có cột nào để so.
        if (!tablet && open != null && bars.length > 1) ...[
          const SizedBox(height: 14),
          Padding(
            padding: const EdgeInsets.only(left: 2),
            child: Text(
              'Ca ${dayMonth(open.workDate)} đang mở nên cột còn thấp.',
              style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
            ),
          ),
        ],
      ],
    );
    return AppCard(
      padding: tablet
          ? const EdgeInsets.fromLTRB(20, 13, 20, 20)
          : const EdgeInsets.fromLTRB(12, 11, 12, 14.5),
      child: tablet
          ? Align(alignment: Alignment.topCenter, child: chart)
          : chart,
    );
  }
}

// ---------------------------------------------------------------------------
// Khung xương lúc đang tải
// ---------------------------------------------------------------------------

class _StatGridSkeleton extends StatelessWidget {
  const _StatGridSkeleton({required this.tablet});
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    Widget tile() => Padding(
      padding: tablet
          ? const EdgeInsets.fromLTRB(18, 16, 18, 16)
          : const EdgeInsets.fromLTRB(14, 13, 14, 13),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Skeleton(width: 64, height: 12),
          SizedBox(height: tablet ? 12 : 10),
          Skeleton(width: tablet ? 150 : 110, height: tablet ? 22 : 19),
          SizedBox(height: tablet ? 10 : 8),
          const Skeleton(width: 72, height: 11),
        ],
      ),
    );
    return _GridFrame(tablet: tablet, tiles: [tile(), tile(), tile(), tile()]);
  }
}

class _ChartCardSkeleton extends StatelessWidget {
  const _ChartCardSkeleton({required this.tablet, this.rows = false});
  final bool tablet;

  /// Khung xương dạng dòng (bảng lợi nhuận theo lô).
  final bool rows;

  @override
  Widget build(BuildContext context) {
    const heights = [0.8, 0.86, 0.9, 0.92, 0.88, 0.84, 0.38];
    final plot = tablet ? 150.0 : 140.0;
    return AppCard(
      padding: EdgeInsets.all(tablet ? 20 : 14),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Skeleton(width: 150, height: 16),
          const SizedBox(height: 22),
          if (rows)
            for (var i = 0; i < 3; i++) ...[
              const Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Skeleton(width: 90, height: 14),
                        SizedBox(height: 7),
                        Skeleton(width: 70, height: 11),
                      ],
                    ),
                  ),
                  Skeleton(width: 80, height: 14),
                ],
              ),
              const SizedBox(height: 22),
            ]
          else
            SizedBox(
              height: plot,
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                mainAxisAlignment: MainAxisAlignment.spaceAround,
                children: [
                  for (final h in heights)
                    Skeleton(
                      width: tablet ? 40 : 27,
                      height: plot * h,
                      radius: 5,
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
