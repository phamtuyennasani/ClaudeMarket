import '../../widgets/product_photo.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/period.dart';
import '../../data/session.dart';
import '../../data/shift_name.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/filters.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import 'more_api.dart';
import 'more_data.dart';
import 'more_providers.dart';
import 'widgets/more_widgets.dart';
import 'widgets/report_filters.dart';
import '../../widgets/supplier_text.dart';

const _profitNote =
    'Lợi nhuận bằng doanh thu trừ giá cho lái của phần hàng đã bán.';

/// Ba thẻ của báo cáo.
enum ReportTab {
  overview('Tổng quan', 'Tổng quan'),
  products('Theo sản phẩm', 'Sản phẩm'),
  customers('Theo khách', 'Khách');

  const ReportTab(this.tabletLabel, this.phoneLabel);
  final String tabletLabel;
  final String phoneLabel;
}

/// Số sản phẩm, số khách sỉ hiện riêng trong bảng tablet; còn lại gộp một dòng "khác".
const _topProducts = 7;
const _topCustomers = 4;

/// G01 Báo cáo của vựa (`GET /reports/summary`): lọc theo thời gian, sản phẩm, khách;
/// ba thẻ Tổng quan, Theo sản phẩm, Theo khách. I08 khi `?demo=empty`,
/// khung xương khi `?demo=loading`.
///
/// Đường dẫn đọc được bộ lọc và thẻ: `/bao-cao?xem=san-pham|khach`, `ky=shift|7d|30d`,
/// `sp=<id sản phẩm>` (lặp được), `khach=le|si|<id>`. `/bao-cao/loc` mở sẵn hộp lọc.
/// Điện thoại: màn con của Thêm. Tablet: mục "Báo cáo" ở thanh bên.
class ReportsScreen extends ConsumerStatefulWidget {
  const ReportsScreen({super.key, this.openFilter = false});

  final bool openFilter;

  @override
  ConsumerState<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends ConsumerState<ReportsScreen> {
  /// Bộ lọc đọc từ đường dẫn lúc mở màn: khóa của [reportsProvider] cho màn này.
  late final ReportsArgs _args;
  ReportTab _tab = ReportTab.overview;
  bool _started = false;

  ReportsNotifier get _reports => ref.read(reportsProvider(_args).notifier);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    final uri = GoRouterState.of(context).uri;
    _args = ReportsArgs(
      query: _readUri(uri),
      // Khung "đang tải" chỉ là giao diện, không gọi API.
      fetch: demoStateOf(uri) != DemoState.loading,
    );
    if (widget.openFilter) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _openFilterOnce());
    }
  }

  /// Đọc thẻ đang xem và bộ lọc từ đường dẫn.
  ReportQuery _readUri(Uri uri) {
    final p = uri.queryParametersAll;
    String? one(String k) => p[k]?.isNotEmpty == true ? p[k]!.first : null;
    _tab = switch (one('xem')) {
      'san-pham' => ReportTab.products,
      'khach' => ReportTab.customers,
      _ => ReportTab.overview,
    };
    final period = switch (one('ky')) {
      'shift' => const Period.current(),
      '30d' => const Period.days30(),
      _ => const Period.days7(),
    };
    final products = {
      for (final id in [...?p['sp']?.map(int.tryParse)]) ?id: 'Sản phẩm #$id',
    };
    final customers = {
      for (final v in p['khach'] ?? const <String>[])
        switch (v) {
          'le' => 'retail',
          'si' => 'wholesale',
          _ => v,
        }: switch (v) {
          'le' => 'Khách lẻ',
          'si' => 'Khách sỉ',
          _ => 'Khách #$v',
        },
    };
    return ReportQuery(
      period: period,
      products: products,
      customers: customers,
    );
  }

  Future<void> _openFilterOnce() async {
    if (!mounted) return;
    final openedAt = currentPath(context);
    await _openFilter();
    if (mounted && currentPath(context) == openedAt) {
      context.go(NavTab.reports.path);
    }
  }

  /// Kéo xuống để tải lại: lỗi thì giữ số đang hiện, chỉ báo lỗi.
  Future<void> _refresh() async {
    final error = await _reports.load();
    if (error != null && mounted) showApiError(context, error);
  }

  Future<void> _openFilter() async {
    final reports = _reports;
    final q = await showReportFilter(
      context,
      ref.read(reportsProvider(_args)).query,
      reports.productOptions,
    );
    if (q != null && mounted) reports.setQuery(q);
  }

  @override
  Widget build(BuildContext context) {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    final tablet = isTablet(context);
    final reports = ref.watch(reportsProvider(_args));
    final query = reports.query;
    final base = reports.report;
    final error = reports.error;
    final report = base == null || demo != DemoState.empty
        ? base
        : base.toEmpty();
    final loading =
        demo == DemoState.loading || (report == null && error == null);
    final state = _ReportState(
      report: report,
      loading: loading,
      error: error,
      onRetry: () => _reports.load(),
      query: query,
      openShift: ref.watch(sessionProvider.select((s) => s.shiftName)),
      tab: _tab,
      onTab: (t) => setState(() => _tab = t),
      onFilter: demo == DemoState.normal || demo == DemoState.empty
          ? _openFilter
          : () {},
    );

    return AppPage(
      tab: NavTab.reports,
      title: 'Báo cáo của vựa',
      subtitle: _subtitle(query, report, tablet),
      onBack: () => goBack(context, NavTab.more.path),
      showPhoneNav: true,
      background: AppColors.bg,
      phoneActions: [
        if (query.isFiltered)
          AppButton(
            label: 'Xóa lọc',
            variant: ButtonVariant.ghost,
            height: 40,
            fontSize: 15,
            padding: const EdgeInsets.symmetric(horizontal: 6),
            onPressed: () => _reports.setQuery(const ReportQuery()),
          ),
      ],
      tabletActions: [
        if (query.isFiltered) ...[
          AppButton(
            label: 'Xóa bộ lọc',
            icon: AppIcons.x,
            variant: ButtonVariant.secondary,
            height: 44,
            fontSize: 14,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            onPressed: () => _reports.setQuery(const ReportQuery()),
          ),
          const SizedBox(width: 10),
        ],
        const ShiftChip(),
        const SizedBox(width: 10),
        const StaffChip(),
      ],
      body: tablet
          ? _TabletBody(state: state)
          : RefreshIndicator(
              onRefresh: _refresh,
              child: _PhoneBody(state: state),
            ),
    );
  }

  /// Không lọc: "02/12 đến 08/12/2026, 7 ca" (tablet thêm câu về lợi nhuận).
  /// Lọc: "Cà tím, khách sỉ, 02/12 đến 08/12/2026" (điện thoại "..., 7 ngày").
  String _subtitle(ReportQuery q, StallReport? report, bool tablet) {
    if (q.narrows) {
      final parts = [
        ?q.productsLabel,
        if (q.customersLabel case final c?) c.toLowerCase(),
      ];
      final when = tablet
          ? (report == null
                ? q.period.label()
                : report.rangeCaption.split(', ').first)
          : q.period.label(shortMonth: true);
      return [...parts, when].join(', ');
    }
    if (report == null) return tablet ? _profitNote : 'Đang tải số liệu';
    return tablet
        ? '${report.rangeCaption}. $_profitNote'
        : report.rangeCaption;
  }
}

/// Những gì hai bố cục cần: báo cáo (null khi đang tải hoặc lỗi), bộ lọc, thẻ đang xem.
class _ReportState {
  const _ReportState({
    required this.report,
    required this.loading,
    required this.error,
    required this.onRetry,
    required this.query,
    required this.openShift,
    required this.tab,
    required this.onTab,
    required this.onFilter,
  });

  final StallReport? report;
  final bool loading;
  final Object? error;
  final VoidCallback onRetry;
  final ReportQuery query;

  /// Tên của ca đang mở trong phiên (nhãn "Ca 08/12, đang mở"); null khi chưa mở ca.
  final ShiftName? openShift;
  final ReportTab tab;
  final ValueChanged<ReportTab> onTab;
  final VoidCallback onFilter;

  bool get ready => !loading && report != null;

  /// Nhãn nút thời gian: "7 ngày", "Ca 08/12, đang mở", "Tháng 11/2026".
  String periodLabel({required bool tablet}) =>
      query.period.label(openShift: openShift, shortMonth: !tablet);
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
    final q = state.query;
    final List<Widget> content;
    if (!state.ready) {
      content = [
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
    } else if (report!.isEmpty) {
      content = [
        _StatGrid(report: report, query: q, tab: state.tab, tablet: false),
        const SizedBox(height: 12),
        SizedBox(
          height: 351,
          child: AppCard(
            child: MoreEmptyState(
              icon: AppIcons.chart,
              title: report.emptyTitle(q.period),
              message:
                  'Báo cáo có số khi vựa có đơn bán. Thử chọn khoảng thời gian khác.',
              messageWidth: 266,
              tablet: false,
            ),
          ),
        ),
      ];
    } else {
      content = [
        _StatGrid(report: report, query: q, tab: state.tab, tablet: false),
        const SizedBox(height: 12),
        ...switch (state.tab) {
          ReportTab.overview => [
            _ChartCard(report: report, query: q, tablet: false),
            const SizedBox(height: 12),
            if (q.products.isEmpty)
              _LotCard(key: ValueKey(report), report: report, tablet: false)
            else ...[
              _ProductLots(report: report, query: q, tablet: false),
              const SizedBox(height: 12),
              _ProductCustomers(report: report, tablet: false),
            ],
          ],
          ReportTab.products => [_ProductList(report: report)],
          ReportTab.customers => [_CustomerList(report: report, query: q)],
        },
      ];
    }
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(0, 14, 0, 24),
      children: [
        _FilterButtons(state: state, tablet: false),
        const SizedBox(height: 12),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SegmentedTabs<ReportTab>(
                options: ReportTab.values,
                selected: state.tab,
                onChanged: state.onTab,
                labelOf: (t) => t.phoneLabel,
              ),
              const SizedBox(height: 12),
              ...content,
            ],
          ),
        ),
      ],
    );
  }
}

/// Nút lọc thời gian, sản phẩm, khách; bấm nút nào cũng mở hộp "Lọc báo cáo".
class _FilterButtons extends StatelessWidget {
  const _FilterButtons({required this.state, required this.tablet});
  final _ReportState state;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final q = state.query;
    final narrow = tablet && MediaQuery.sizeOf(context).width < 1132;
    final buttons = [
      FilterButton(
        compact: !tablet,
        icon: AppIcons.calendar,
        label: state.periodLabel(tablet: tablet),
        // Figma: đang lọc gì thì nút thời gian cũng sáng như hai nút kia.
        active: q.isFiltered,
        maxLabelWidth: 170,
        onTap: state.onFilter,
      ),
      FilterButton(
        compact: !tablet,
        icon: AppIcons.package,
        label:
            q.productsLabel ??
            (tablet && !narrow ? 'Sản phẩm: tất cả' : 'Sản phẩm'),
        active: q.products.isNotEmpty,
        maxLabelWidth: 170,
        onTap: state.onFilter,
      ),
      FilterButton(
        compact: !tablet,
        icon: AppIcons.users,
        label:
            q.customersLabel ?? (tablet && !narrow ? 'Khách: tất cả' : 'Khách'),
        active: q.customers.isNotEmpty,
        maxLabelWidth: 170,
        onTap: state.onFilter,
      ),
    ];
    final row = Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (var i = 0; i < buttons.length; i++) ...[
          if (i > 0) SizedBox(width: tablet ? 10 : 8),
          buttons[i],
        ],
      ],
    );
    if (tablet) return row;
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.symmetric(horizontal: 16),
      child: row,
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
    final ready = state.ready;
    final q = state.query;
    final top = [
      Row(
        children: [
          SegmentedTabs<ReportTab>(
            fill: false,
            options: ReportTab.values,
            selected: state.tab,
            onChanged: state.onTab,
            labelOf: (t) => t.tabletLabel,
          ),
          const Spacer(),
          _FilterButtons(state: state, tablet: true),
        ],
      ),
      const SizedBox(height: 14),
      if (ready)
        _StatGrid(report: report!, query: q, tab: state.tab, tablet: true)
      else if (error == null)
        const _StatGridSkeleton(tablet: true),
      if (ready || error == null) const SizedBox(height: 14),
    ];

    // Thẻ sản phẩm, khách: bảng cao theo nội dung, cả trang cuộn.
    if (ready && !report!.isEmpty && state.tab != ReportTab.overview) {
      return SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ...top,
            if (state.tab == ReportTab.products)
              _ProductTable(report: report)
            else
              _CustomerTable(report: report, query: q),
          ],
        ),
      );
    }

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
      } else if (report!.isEmpty) {
        content = AppCard(
          child: MoreEmptyState(
            icon: AppIcons.chart,
            title: report.emptyTitle(q.period),
            message:
                'Báo cáo có số khi vựa có đơn bán. Thử chọn khoảng thời gian khác.',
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
              child: _ChartCard(report: report, query: q, tablet: true),
            ),
            const SizedBox(width: 14),
            Expanded(
              flex: 450,
              child: q.products.isEmpty
                  ? _LotCard(
                      key: ValueKey(report),
                      report: report,
                      tablet: true,
                    )
                  : SingleChildScrollView(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          _ProductLots(report: report, query: q, tablet: true),
                          const SizedBox(height: 14),
                          _ProductCustomers(report: report, tablet: true),
                        ],
                      ),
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
// Ô số liệu
// ---------------------------------------------------------------------------

/// Ô số liệu đầu báo cáo, đổi theo bộ lọc và thẻ:
/// - mặc định: Số đơn, Doanh thu, Tiền đã thu, Lợi nhuận của vựa, Thu tiền mặt, Thu chuyển khoản,
///   Tổng chi (không lọc khách);
/// - lọc sản phẩm: Số đơn có ..., Đã bán, Doanh thu (phần trong cả vựa), Lợi nhuận;
/// - điện thoại, thẻ Sản phẩm: Doanh thu, Lợi nhuận; thẻ Khách: Trả lúc mua, Ghi nợ mới,
///   Thu nợ, Tiền đã thu, Thu tiền mặt, Thu chuyển khoản.
class _StatGrid extends StatelessWidget {
  const _StatGrid({
    required this.report,
    required this.query,
    required this.tab,
    required this.tablet,
  });

  final StallReport report;
  final ReportQuery query;
  final ReportTab tab;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final r = report;
    final q = query;
    _Stat stat(String label, String value, String caption) =>
        _Stat(label, value, caption, tablet: tablet);
    final who = switch (q.customers.length) {
      0 => null,
      1 => 'của ${q.customersLabel!.toLowerCase()}',
      _ => 'của khách đã chọn',
    };
    // Điện thoại, lọc sản phẩm: ô hẹp nên chỉ ghi "Lợi nhuận" (Figma).
    final profit = stat(
      !tablet && q.products.isNotEmpty ? 'Lợi nhuận' : 'Lợi nhuận của vựa',
      money(r.profit),
      r.profitCaption,
    );

    final List<_Stat> tiles;
    if (!tablet && tab == ReportTab.products) {
      tiles = [
        stat('Doanh thu', money(r.revenue), '${r.byProduct.length} sản phẩm'),
        profit,
      ];
    } else if (!tablet && tab == ReportTab.customers) {
      final t = r.customerTotal;
      final collected =
          r.collected ?? t.collected ?? t.paidAtSale + t.debtCollected;
      // Lọc sản phẩm thì tổng không có hai phần: lấy cộng các dòng khách.
      final cash = r.cashCollected ?? t.cashCollected;
      final transfer = r.transferCollected ?? t.transferCollected;
      tiles = [
        stat(
          'Trả lúc mua',
          money(t.paidAtSale),
          'trong ${money(r.revenue)} doanh thu',
        ),
        stat('Ghi nợ mới', money(t.newDebt), 'của khách sỉ'),
        stat('Thu nợ', money(t.debtCollected), 'tính theo ngày thu'),
        stat('Tiền đã thu', money(collected), 'trả lúc mua cộng thu nợ'),
        if (cash != null && transfer != null) ...[
          stat('Thu tiền mặt', money(cash), collectedShare(cash, collected)),
          stat(
            'Thu chuyển khoản',
            money(transfer),
            collectedShare(transfer, collected),
          ),
        ],
      ];
    } else if (q.products.isNotEmpty) {
      final units = soldText(r.soldUnits);
      final base = soldText(r.soldBase);
      final share = r.revenueShare;
      tiles = [
        stat(
          q.products.length == 1
              ? 'Số đơn có ${q.productsLabel}'
              : 'Số đơn có hàng đã chọn',
          '${number(r.ordersCount)} đơn',
          who ?? q.period.phrase,
        ),
        stat(
          'Đã bán',
          units.isEmpty ? (base.isEmpty ? '0' : base) : units,
          units.isEmpty ? '' : base,
        ),
        stat(
          'Doanh thu',
          money(r.revenue),
          share == null
              ? 'gồm cả ghi nợ'
              : tablet
              ? '${percent(share)} doanh thu của vựa'
              : '${percent(share)} của vựa',
        ),
        profit,
      ];
    } else {
      tiles = [
        stat('Số đơn', r.ordersText, who ?? r.shiftsText),
        stat('Doanh thu', money(r.revenue), 'gồm cả ghi nợ'),
        stat(
          'Tiền đã thu',
          money(r.collected ?? 0),
          r.collected == null || r.isEmpty
              ? 'chưa có'
              : r.collectedCaption(tablet: tablet),
        ),
        profit,
        if (r.cashCollected != null && r.transferCollected != null) ...[
          stat(
            'Thu tiền mặt',
            money(r.cashCollected!),
            collectedShare(r.cashCollected!, r.collected),
          ),
          stat(
            'Thu chuyển khoản',
            money(r.transferCollected!),
            collectedShare(r.transferCollected!, r.collected),
          ),
        ],
        // Khoản chi là của cả ca: lọc khách thì không hiện.
        if (r.showsSpent) stat('Tổng chi', money(r.spent!), r.spentCaption),
      ];
    }
    return _GridFrame(tablet: tablet, tiles: tiles);
  }
}

/// Khung các ô số liệu. Điện thoại hai cột, ô lẻ cuối rộng hết hàng. Tablet một hàng khi có
/// tới 5 ô; nhiều hơn thì hai hàng chia đều cột, hàng dưới thiếu ô thì để trống cho thẳng cột.
class _GridFrame extends StatelessWidget {
  const _GridFrame({required this.tablet, required this.tiles});
  final bool tablet;
  final List<Widget> tiles;

  @override
  Widget build(BuildContext context) {
    final perRow = tablet
        ? (tiles.length <= 5 ? tiles.length : (tiles.length + 1) ~/ 2)
        : 2;
    Widget row(List<Widget> cells) => IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (var i = 0; i < cells.length; i++) ...[
            if (i > 0) const SizedBox(width: 1),
            Expanded(
              child: ColoredBox(color: AppColors.surface, child: cells[i]),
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
      child: Column(
        children: [
          for (var i = 0; i < tiles.length; i += perRow) ...[
            if (i > 0) const SizedBox(height: 1),
            row([
              ...tiles.sublist(i, (i + perRow).clamp(0, tiles.length)),
              if (tablet)
                for (var k = tiles.length; k < i + perRow; k++)
                  const SizedBox.shrink(),
            ]),
          ],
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
            maxLines: tablet ? 1 : 2,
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

// ---------------------------------------------------------------------------
// Tổng quan
// ---------------------------------------------------------------------------

/// Tiêu đề khối: "Doanh thu theo ca  triệu đồng".
class _CardTitle extends StatelessWidget {
  const _CardTitle(this.title, this.note, {required this.tablet});
  final String title;
  final String? note;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.baseline,
      textBaseline: TextBaseline.alphabetic,
      children: [
        Flexible(
          child: Text(
            title,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(16.5, w: AppText.semibold, lh: 24),
          ),
        ),
        if (note != null) ...[
          SizedBox(width: tablet ? 10 : 8),
          Text(
            note!,
            maxLines: 1,
            style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
          ),
        ],
      ],
    );
  }
}

/// Khối "Doanh thu theo ca" có biểu đồ cột; lọc một sản phẩm thì "Doanh thu Cà tím theo ca".
class _ChartCard extends StatelessWidget {
  const _ChartCard({
    required this.report,
    required this.query,
    required this.tablet,
  });
  final StallReport report;
  final ReportQuery query;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final open = report.openShift;
    final bars = report.bars;
    final spent = report.showsSpent;
    final title = query.products.length == 1
        ? 'Doanh thu ${query.productsLabel} theo ${report.barUnit}'
        : spent
        ? 'Doanh thu và chi theo ${report.barUnit}'
        : 'Doanh thu theo ${report.barUnit}';
    // Cột chi của ca đang mở là khoản chi đã lưu nháp, chưa chốt.
    final draftNote = spent && (open?.spent ?? 0) > 0
        ? report.barsByDay
              ? ' Cột chi gồm khoản chi đã lưu nháp của ca đang mở.'
              : ' Cột chi của ca đang mở là khoản chi đã lưu nháp.'
        : '';
    final note = tablet && open != null && !query.narrows
        ? 'triệu đồng, ${open.name.shortInline} đang mở'
        : 'triệu đồng';
    Widget chart(double? plotHeight) => Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: EdgeInsets.only(left: tablet ? 0 : 2),
          child: _CardTitle(title, note, tablet: tablet),
        ),
        if (spent) ...[
          const SizedBox(height: 6),
          Padding(
            padding: EdgeInsets.only(left: tablet ? 0 : 2),
            child: ReportChartLegend(tablet: tablet),
          ),
        ],
        SizedBox(height: tablet ? 15 : 13),
        ReportBarChart(bars: bars, tablet: tablet, plotHeight: plotHeight),
        // Chỉ một cột (xem một ca) thì không có cột nào để so.
        if (!tablet && open != null && bars.length > 1 && !query.narrows) ...[
          const SizedBox(height: 14),
          Padding(
            padding: const EdgeInsets.only(left: 2),
            child: Text(
              '${open.name.short} đang mở nên cột còn thấp.$draftNote $_profitNote',
              style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
            ),
          ),
        ],
      ],
    );
    if (!tablet) {
      return AppCard(
        padding: const EdgeInsets.fromLTRB(12, 11, 12, 14.5),
        child: chart(null),
      );
    }
    // Tablet: vùng cột cao theo khối (Figma 361 khi khối cao 547,5), thấp nhất 150.
    return AppCard(
      padding: const EdgeInsets.fromLTRB(20, 13, 20, 20),
      child: LayoutBuilder(
        builder: (context, box) => Align(
          alignment: Alignment.topCenter,
          child: chart(
            box.hasBoundedHeight
                ? (box.maxHeight + 33 - 186.5).clamp(150, 361).toDouble()
                : null,
          ),
        ),
      ),
    );
  }
}

/// "Lợi nhuận theo lô": điện thoại dạng danh sách, tablet dạng bảng.
/// Hiện trước [_firstLots] lô lãi cao nhất, bấm "Xem thêm" để hiện đủ.
/// Lô chưa có giá cho lái ghi "thiếu giá" (không ghi 0).
class _LotCard extends StatefulWidget {
  const _LotCard({super.key, required this.report, required this.tablet});
  final StallReport report;
  final bool tablet;

  @override
  State<_LotCard> createState() => _LotCardState();
}

const _firstLots = 10;

Widget _lotProfit(LotProfit lot, double lh) {
  final p = lot.profit;
  return p == null
      ? Text(
          'thiếu giá',
          style: AppText.s(15, w: AppText.semibold, c: AppColors.badge, lh: lh),
        )
      : Text(
          money(p),
          style: AppText.s(15, w: AppText.semibold, lh: lh),
        );
}

String _lotSold(LotProfit lot) =>
    '${qty(lot.soldUnits)}${lot.unitName.isEmpty ? '' : ' ${lot.unitName}'}';

class _LotCardState extends State<_LotCard> {
  bool _all = false;

  Widget _lotName(LotProfit lot) => ThumbRow(
    name: lot.productName,
    url: lot.imageUrl,
    child: Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          lot.productName,
          style: AppText.s(15, w: AppText.semibold, lh: 19.5),
        ),
        SupplierText(lot.supplierName),
        Text(
          'Lô nhận ${dayMonth(lot.receivedAt)}',
          style: AppText.s(12.5, c: AppColors.textSecondary, lh: 16.5),
        ),
      ],
    ),
  );

  /// Ghi chú dưới tiêu đề: lô thiếu giá cho lái.
  Widget? _missingNote(EdgeInsets padding) {
    final n = widget.report.lotsMissingBaoPrice;
    if (n <= 0) return null;
    return Padding(
      padding: padding,
      child: Text(
        '$n lô chưa có giá cho lái, lợi nhuận của vựa chưa tính các lô này.',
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
                      _lotProfit(lot, 19.5),
                      Text(
                        'đã bán ${_lotSold(lot)}',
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
                    rowHeight: 67,
                    columns: const [
                      TableCol('Lô', flex: 423),
                      TableCol('Đã bán', flex: 217, align: TextAlign.right),
                      TableCol('Lợi nhuận', flex: 256, align: TextAlign.right),
                    ],
                    rows: [
                      for (final lot in lots)
                        [
                          _lotName(lot),
                          Text(_lotSold(lot), style: AppText.s(15, lh: 22)),
                          _lotProfit(lot, 22),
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

/// Khối có tiêu đề và các dòng "tên / dòng phụ ... số / chú thích" (lọc sản phẩm).
class _TwoSideCard extends StatelessWidget {
  const _TwoSideCard({
    required this.title,
    required this.rows,
    required this.tablet,
  });

  final String title;
  final List<(String, String, Widget, String)> rows;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final h = tablet ? 20.0 : 14.0;
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: EdgeInsets.fromLTRB(h, 12, h, 8),
            child: Text(
              title,
              style: AppText.s(16.5, w: AppText.semibold, lh: 24),
            ),
          ),
          for (var i = 0; i < rows.length; i++) ...[
            if (i > 0) const HDivider(),
            Padding(
              padding: EdgeInsets.fromLTRB(h, 9, h, 9.5),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          rows[i].$1,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: AppText.s(15, w: AppText.semibold, lh: 21),
                        ),
                        Text(
                          rows[i].$2,
                          style: AppText.s(
                            12.5,
                            c: AppColors.textSecondary,
                            lh: 17,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 12),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      rows[i].$3,
                      Text(
                        rows[i].$4,
                        style: AppText.s(
                          12.5,
                          c: AppColors.textSecondary,
                          lh: 17,
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ],
          if (rows.isEmpty)
            Padding(
              padding: EdgeInsets.fromLTRB(h, 4, h, 14),
              child: Text(
                'Chưa có số liệu.',
                style: AppText.s(13.5, c: AppColors.textSecondary, lh: 19.5),
              ),
            ),
          const SizedBox(height: 4),
        ],
      ),
    );
  }
}

/// "Theo lô" khi lọc sản phẩm: lợi nhuận từng lô của sản phẩm đã chọn.
class _ProductLots extends StatelessWidget {
  const _ProductLots({
    required this.report,
    required this.query,
    required this.tablet,
  });

  final StallReport report;
  final ReportQuery query;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final many = query.products.length > 1;
    return _TwoSideCard(
      title: 'Theo lô',
      tablet: tablet,
      rows: [
        for (final lot in report.lots)
          (
            many
                ? '${lot.productName}, lô ${dayMonth(lot.receivedAt)}'
                : 'Lô nhận ${dayMonth(lot.receivedAt)}',
            [?lot.supplierName, 'đã bán ${_lotSold(lot)}'].join(', '),
            _lotProfit(lot, 21),
            'lợi nhuận',
          ),
      ],
    );
  }
}

/// "Theo khách" khi lọc sản phẩm: ba khách mua nhiều nhất, còn lại gộp "khác".
class _ProductCustomers extends StatelessWidget {
  const _ProductCustomers({required this.report, required this.tablet});

  final StallReport report;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final buyers = [
      for (final c in report.byCustomer)
        if (c.revenue != 0) c,
    ]..sort((a, b) => b.revenue.compareTo(a.revenue));
    final shown = buyers.take(3).toList();
    final rest = buyers.skip(3).toList();
    Widget amount(int v) =>
        Text(money(v), style: AppText.s(15, w: AppText.semibold, lh: 21));
    return _TwoSideCard(
      title: 'Theo khách',
      tablet: tablet,
      rows: [
        for (final c in shown)
          (c.name, soldText(c.sold), amount(c.revenue), 'doanh thu'),
        if (rest.isNotEmpty)
          (
            rest.every((c) => !c.isRetail) ? 'Khách sỉ khác' : 'Khách khác',
            soldText(_sumSold([for (final c in rest) ...c.sold])),
            amount(rest.fold(0, (s, c) => s + c.revenue)),
            'doanh thu',
          ),
      ],
    );
  }
}

/// Cộng số đã bán theo từng đơn vị.
List<SoldQty> _sumSold(Iterable<SoldQty> list) {
  final byUnit = <String, double>{};
  for (final q in list) {
    byUnit[q.unit] = (byUnit[q.unit] ?? 0) + q.qty;
  }
  return [for (final e in byUnit.entries) SoldQty(e.key, e.value)];
}

// ---------------------------------------------------------------------------
// Theo sản phẩm
// ---------------------------------------------------------------------------

/// Câu dưới bảng sản phẩm khi có lô chưa có giá cho lái:
/// "Lô Xà lách và Hành lá nhận 07/12 còn chờ giá cho lái, nên lợi nhuận hai sản phẩm này
/// đang tạm tính theo giá cho lái đã có."
String? _missingProductsNote(StallReport r) {
  // Tên sản phẩm kèm nhà cung cấp (theo thứ tự xuất hiện) và ngày nhận các lô chờ giá cho lái.
  final dates = <String, Set<String>>{};
  final products = <String>{};
  for (final lot in r.lots) {
    if (lot.missingBaoPrice) {
      products.add(lot.productName);
      final label = productLabel(lot.productName, lot.supplierName);
      (dates[label] ??= {}).add(dayMonth(lot.receivedAt));
    }
  }
  if (dates.isEmpty) return null;
  String join(List<String> xs) => xs.length == 1
      ? xs.first
      : '${xs.sublist(0, xs.length - 1).join(', ')} và ${xs.last}';
  final allDays = {for (final d in dates.values) ...d};
  final String lots;
  if (allDays.length == 1) {
    lots = '${join(dates.keys.toList())} nhận ${allDays.first}';
  } else {
    lots = join([
      for (final e in dates.entries) '${e.key} nhận ${join(e.value.toList())}',
    ]);
  }
  final n = products.length;
  const words = ['', '', 'hai', 'ba', 'bốn', 'năm'];
  final which = n == 1
      ? 'sản phẩm này'
      : '${n < words.length ? words[n] : '$n'} sản phẩm này';
  return 'Lô $lots còn chờ giá cho lái, nên lợi nhuận $which '
      'đang tạm tính theo giá cho lái đã có.';
}

/// Thanh "phần trong doanh thu" kèm phần trăm. Vạch dài theo [share] / [scale]
/// (sản phẩm cao nhất kín thanh, như Figma).
class _ShareBar extends StatelessWidget {
  const _ShareBar(this.share, {required this.scale});
  final double share;
  final double scale;

  @override
  Widget build(BuildContext context) {
    final fill = scale <= 0 ? 0.0 : (share / scale).clamp(0.0, 1.0).toDouble();
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 90,
          height: 8,
          decoration: BoxDecoration(
            color: AppColors.segmentBg,
            borderRadius: BorderRadius.circular(4),
          ),
          alignment: Alignment.centerLeft,
          child: FractionallySizedBox(
            widthFactor: fill,
            child: Container(
              decoration: BoxDecoration(
                color: AppColors.primary,
                borderRadius: BorderRadius.circular(4),
              ),
            ),
          ),
        ),
        const SizedBox(width: 8),
        SizedBox(
          width: 45,
          child: Text(
            percent(share),
            textAlign: TextAlign.right,
            maxLines: 1,
            style: AppText.s(15, lh: 22),
          ),
        ),
      ],
    );
  }
}

/// Tablet: bảng Sản phẩm / Đã bán / Doanh thu / Phần trong doanh thu / Lợi nhuận / Biên.
/// Bảy sản phẩm đầu hiện riêng, còn lại gộp "N sản phẩm khác" (bấm để xem đủ).
class _ProductTable extends StatefulWidget {
  const _ProductTable({required this.report});
  final StallReport report;

  @override
  State<_ProductTable> createState() => _ProductTableState();
}

class _ProductTableState extends State<_ProductTable> {
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final all = widget.report.byProduct;
    final grouped = !_all && all.length > _topProducts + 1;
    final shown = grouped ? all.take(_topProducts).toList() : all;
    final rest = grouped ? all.skip(_topProducts).toList() : <ProductReport>[];
    final total = all.fold(0, (s, p) => s + p.revenue);
    final muted = AppColors.textSecondary;

    final scale = [
      for (final p in all) p.revenueShare ?? 0,
      if (total > 0) rest.fold(0, (s, p) => s + p.revenue) / total,
    ].fold(0.0, (m, v) => v > m ? v : m);

    List<Widget> row({
      required Widget name,
      required String sold,
      required int revenue,
      required double? share,
      required int? profit,
      required double? margin,
    }) => [
      name,
      sold.isEmpty ? cellText('–', color: muted) : cellText(sold),
      cellText(money(revenue), w: AppText.semibold),
      share == null
          ? cellText('–', color: muted)
          : FittedBox(
              fit: BoxFit.scaleDown,
              alignment: Alignment.centerRight,
              child: _ShareBar(share, scale: scale),
            ),
      profit == null
          ? cellText('thiếu giá', color: AppColors.badge)
          : cellText(money(profit)),
      margin == null ? cellText('–', color: muted) : cellText(percent(margin)),
    ];

    final note = _missingProductsNote(widget.report);
    final restRevenue = rest.fold(0, (s, p) => s + p.revenue);
    final restProfit = rest.fold(0, (s, p) => s + (p.profit ?? 0));
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AppTable(
          rowHeight: 50,
          // Bề rộng cột theo Figma (225, 129, 172,5, 246, 158, 115,5).
          columns: const [
            TableCol('Sản phẩm', flex: 450),
            TableCol('Đã bán', flex: 258, align: TextAlign.right),
            TableCol('Doanh thu', flex: 345, align: TextAlign.right),
            TableCol('Phần trong doanh thu', flex: 492, align: TextAlign.right),
            TableCol('Lợi nhuận', flex: 316, align: TextAlign.right),
            TableCol('Biên', flex: 231, align: TextAlign.right),
          ],
          onRowTap: grouped
              ? (i) => i == shown.length ? _expand() : null
              : null,
          rows: [
            for (final p in shown)
              row(
                name: p.supplierNames.isEmpty
                    ? cellText(p.name, w: AppText.semibold)
                    : _NameNote(p.name, p.supplierNames.join(', ')),
                sold: soldText(p.sold),
                revenue: p.revenue,
                share: p.revenueShare,
                profit: p.profit,
                margin: p.margin,
              ),
            if (rest.isNotEmpty)
              row(
                name: _NameNote(
                  '${rest.length} sản phẩm khác',
                  '${rest.take(2).map((p) => p.name).join(', ')}, ...',
                ),
                sold: '',
                revenue: restRevenue,
                share: total == 0 ? null : restRevenue / total,
                profit: restProfit,
                margin: restRevenue == 0 ? null : restProfit / restRevenue,
              ),
          ],
        ),
        if (note != null) ...[
          const SizedBox(height: 14),
          Text(note, style: AppText.s(13, c: AppColors.textSecondary, lh: 19)),
        ],
      ],
    );
  }

  void _expand() => setState(() => _all = true);
}

/// Tên đậm và dòng phụ nhỏ trong ô bảng ("Khách lẻ / Không ghi tên").
class _NameNote extends StatelessWidget {
  const _NameNote(this.name, this.note);
  final String name;
  final String note;

  @override
  Widget build(BuildContext context) => Column(
    mainAxisSize: MainAxisSize.min,
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(
        name,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: AppText.s(15, w: AppText.semibold, lh: 19.5),
      ),
      Text(
        note,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: AppText.s(12.5, c: AppColors.textSecondary, lh: 16.5),
      ),
    ],
  );
}

/// Điện thoại: mỗi sản phẩm một dòng: tên, doanh thu; đã bán, lãi và biên; thanh phần trăm.
class _ProductList extends StatelessWidget {
  const _ProductList({required this.report});
  final StallReport report;

  @override
  Widget build(BuildContext context) {
    final list = report.byProduct;
    final note = _missingProductsNote(report);
    final scale = list.fold(
      0.0,
      (m, p) => (p.revenueShare ?? 0) > m ? p.revenueShare! : m,
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AppCard(
          child: Column(
            children: [
              for (var i = 0; i < list.length; i++) ...[
                if (i > 0) const HDivider(),
                _ProductRow(product: list[i], scale: scale),
              ],
            ],
          ),
        ),
        if (note != null) ...[
          const SizedBox(height: 12),
          Text(
            note,
            style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
          ),
        ],
      ],
    );
  }
}

class _ProductRow extends StatelessWidget {
  const _ProductRow({required this.product, required this.scale});
  final ProductReport product;

  /// Phần lớn nhất trong danh sách: sản phẩm đó kín thanh.
  final double scale;

  @override
  Widget build(BuildContext context) {
    final p = product;
    final sold = soldText(p.sold);
    final profit = p.profit == null
        ? 'thiếu giá cho lái'
        : 'lãi ${money(p.profit!)}${p.margin == null ? '' : ', ${percent(p.margin!)}'}';
    final caption = AppText.s(12.5, c: AppColors.textSecondary, lh: 17);
    final share = p.revenueShare ?? 0;
    final fill = scale <= 0 ? 0.0 : (share / scale).clamp(0.0, 1.0).toDouble();
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 11, 14, 10.5),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ThumbRow(
            name: p.name,
            url: p.imageUrl,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        p.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppText.s(15, w: AppText.semibold, lh: 19),
                      ),
                    ),
                    Text(
                      money(p.revenue),
                      style: AppText.s(15, w: AppText.semibold, lh: 19),
                    ),
                  ],
                ),
                SupplierText.all(p.supplierNames, lh: 17),
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        sold.isEmpty ? 'chưa bán' : 'đã bán $sold',
                        style: caption,
                      ),
                    ),
                    Text(profit, style: caption),
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(height: 6),
          // Thanh dài theo sản phẩm cao nhất (kín thanh), phần trăm bên phải.
          Row(
            children: [
              Expanded(
                child: Container(
                  height: 6,
                  decoration: BoxDecoration(
                    color: AppColors.segmentBg,
                    borderRadius: BorderRadius.circular(3),
                  ),
                  alignment: Alignment.centerLeft,
                  child: FractionallySizedBox(
                    widthFactor: fill,
                    child: Container(
                      decoration: BoxDecoration(
                        color: AppColors.primary,
                        borderRadius: BorderRadius.circular(3),
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 9.5),
              // Rộng tối thiểu như Figma, số dài ("45,5%") thì nới ra thay vì bị cắt dấu %.
              ConstrainedBox(
                constraints: const BoxConstraints(minWidth: 38.5),
                child: Text(
                  percent(share),
                  textAlign: TextAlign.right,
                  maxLines: 1,
                  softWrap: false,
                  style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// Theo khách
// ---------------------------------------------------------------------------

/// Lọc sản phẩm: số đơn, doanh thu chỉ tính hàng đã chọn, còn tiền trả và nợ
/// là của cả đơn (máy chủ không chia tiền theo sản phẩm).
String? _wholeOrderNote(ReportQuery q) => q.products.isEmpty
    ? null
    : 'Số đơn và doanh thu chỉ tính ${q.products.length == 1 ? q.productsLabel : 'các sản phẩm đã chọn'}; '
          'trả lúc mua, ghi nợ mới và thu nợ là số của cả đơn.';

/// "Cộng 7 ngày", "Cộng ca này", "Cộng tháng 11/2026".
String _totalLabel(Period p) => switch (p.kind) {
  PeriodKind.current || PeriodKind.shift => 'Cộng ca này',
  PeriodKind.days7 => 'Cộng 7 ngày',
  PeriodKind.days30 => 'Cộng 30 ngày',
  PeriodKind.month => 'Cộng ${p.label().toLowerCase()}',
  PeriodKind.range => 'Cộng',
};

/// Tablet: bảng Khách / Số đơn / Doanh thu / Trả lúc mua / Ghi nợ mới / Thu nợ / Thu tiền mặt /
/// Thu chuyển khoản và dòng cộng.
/// Khách lẻ gộp một dòng; bốn khách sỉ đầu hiện riêng, còn lại gộp "N khách sỉ khác".
class _CustomerTable extends StatefulWidget {
  const _CustomerTable({required this.report, required this.query});
  final StallReport report;
  final ReportQuery query;

  @override
  State<_CustomerTable> createState() => _CustomerTableState();
}

class _CustomerTableState extends State<_CustomerTable> {
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final r = widget.report;
    final retail = [
      for (final c in r.byCustomer)
        if (c.isRetail) c,
    ];
    final wholesale = [
      for (final c in r.byCustomer)
        if (!c.isRetail) c,
    ];
    final grouped = !_all && wholesale.length > _topCustomers + 1;
    final shown = grouped ? wholesale.take(_topCustomers).toList() : wholesale;
    final rest = grouped
        ? wholesale.skip(_topCustomers).toList()
        : <CustomerReport>[];
    final muted = AppColors.textSecondary;
    Widget amount(int v, {bool bold = false}) => v == 0
        ? cellText('–', color: muted)
        : cellText(money(v), w: bold ? AppText.semibold : AppText.regular);

    final t = r.customerTotal;
    // Máy chủ cũ chưa tách tiền mặt, chuyển khoản thì bảng giữ sáu cột như trước.
    final split = t.cashCollected != null && t.transferCollected != null;

    List<Widget> row(
      Widget name,
      int orders,
      int revenue,
      int paid,
      int debt,
      int debtCollected,
      int cash,
      int transfer, {
      bool total = false,
    }) => [
      name,
      cellText(number(orders), w: total ? AppText.semibold : AppText.regular),
      amount(revenue, bold: true),
      amount(paid, bold: total),
      amount(debt, bold: total),
      amount(debtCollected, bold: total),
      if (split) ...[amount(cash, bold: total), amount(transfer, bold: total)],
    ];

    int sum(int Function(CustomerReport c) of) =>
        rest.fold(0, (s, c) => s + of(c));

    final rows = [
      for (final c in retail)
        row(
          _NameNote(c.name, 'Không ghi tên'),
          c.ordersCount,
          c.revenue,
          c.paidAtSale,
          c.newDebt,
          c.debtCollected,
          c.cashCollected ?? 0,
          c.transferCollected ?? 0,
        ),
      for (final c in shown)
        row(
          _NameNote(c.name, 'Khách sỉ'),
          c.ordersCount,
          c.revenue,
          c.paidAtSale,
          c.newDebt,
          c.debtCollected,
          c.cashCollected ?? 0,
          c.transferCollected ?? 0,
        ),
      if (rest.isNotEmpty)
        row(
          _NameNote(
            '${rest.length} khách sỉ khác',
            '${rest.take(2).map((c) => c.name).join(', ')}, ...',
          ),
          sum((c) => c.ordersCount),
          sum((c) => c.revenue),
          sum((c) => c.paidAtSale),
          sum((c) => c.newDebt),
          sum((c) => c.debtCollected),
          sum((c) => c.cashCollected ?? 0),
          sum((c) => c.transferCollected ?? 0),
        ),
    ];
    final collected = r.collected;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AppTable(
          rowHeight: 62,
          columns: split
              ? const [
                  TableCol('Khách', flex: 2200),
                  TableCol('Số đơn', flex: 800, align: TextAlign.right),
                  TableCol('Doanh thu', flex: 1600, align: TextAlign.right),
                  TableCol('Trả lúc mua', flex: 1550, align: TextAlign.right),
                  TableCol('Ghi nợ mới', flex: 1550, align: TextAlign.right),
                  TableCol('Thu nợ', flex: 1450, align: TextAlign.right),
                  TableCol('Thu tiền mặt', flex: 1600, align: TextAlign.right),
                  TableCol(
                    'Thu chuyển khoản',
                    flex: 1800,
                    align: TextAlign.right,
                  ),
                ]
              : const [
                  TableCol('Khách', flex: 2380),
                  TableCol('Số đơn', flex: 1020, align: TextAlign.right),
                  TableCol('Doanh thu', flex: 1820, align: TextAlign.right),
                  TableCol('Trả lúc mua', flex: 1780, align: TextAlign.right),
                  TableCol('Ghi nợ mới', flex: 1780, align: TextAlign.right),
                  TableCol('Thu nợ', flex: 1700, align: TextAlign.right),
                ],
          onRowTap: rest.isEmpty
              ? null
              : (i) {
                  if (i == rows.length - 1) setState(() => _all = true);
                },
          rows: rows,
          footerRow: row(
            Text(
              _totalLabel(widget.query.period),
              style: AppText.s(15, w: AppText.semibold, lh: 22),
            ),
            t.ordersCount,
            t.revenue,
            t.paidAtSale,
            t.newDebt,
            t.debtCollected,
            t.cashCollected ?? 0,
            t.transferCollected ?? 0,
            total: true,
          ),
        ),
        const SizedBox(height: 14),
        Text(
          [
            ?_wholeOrderNote(widget.query),
            if (collected != null)
              'Tiền đã thu ${money(collected)} bằng phần trả lúc mua cộng tiền thu nợ'
                  '${r.cashCollected != null && r.transferCollected != null ? ', gồm tiền mặt ${money(r.cashCollected!)} và chuyển khoản ${money(r.transferCollected!)}' : ''}.',
            'Thu nợ tính theo ngày thu, kể cả nợ của đơn cũ hơn.',
          ].join(' '),
          style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
        ),
      ],
    );
  }
}

/// Điện thoại: mỗi khách một dòng: tên, doanh thu; số đơn, ghi nợ, thu nợ; tiền mặt, chuyển khoản.
class _CustomerList extends StatelessWidget {
  const _CustomerList({required this.report, required this.query});
  final StallReport report;
  final ReportQuery query;

  static String _caption(CustomerReport c) {
    final orders = '${number(c.ordersCount)} đơn';
    if (c.newDebt == 0 && c.debtCollected == 0) {
      return c.ordersCount == 0 ? 'Chưa mua' : '$orders, trả hết lúc mua';
    }
    final parts = [
      if (c.newDebt > 0) 'Ghi nợ ${money(c.newDebt)}',
      if (c.debtCollected > 0)
        c.newDebt > 0
            ? 'thu nợ ${money(c.debtCollected)}'
            : 'Thu nợ ${money(c.debtCollected)}',
    ];
    return '$orders. ${parts.join(', ')}';
  }

  @override
  Widget build(BuildContext context) {
    final list = report.byCustomer;
    final note = _wholeOrderNote(query);
    final card = AppCard(
      child: Column(
        children: [
          for (var i = 0; i < list.length; i++) ...[
            if (i > 0) const HDivider(),
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 11, 14, 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          list[i].name,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: AppText.s(15, w: AppText.semibold, lh: 21),
                        ),
                      ),
                      Text(
                        money(list[i].revenue),
                        style: AppText.s(15, w: AppText.semibold, lh: 21),
                      ),
                    ],
                  ),
                  const SizedBox(height: 2),
                  Text(
                    _caption(list[i]),
                    style: AppText.s(12.5, c: AppColors.textSecondary, lh: 17),
                  ),
                  if (collectedSplitText(list[i]) case final split?)
                    Text(
                      split,
                      style: AppText.s(
                        12.5,
                        c: AppColors.textSecondary,
                        lh: 17,
                      ),
                    ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
    if (note == null) return card;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        card,
        const SizedBox(height: 12),
        Text(note, style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18)),
      ],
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
