import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/offline/outbox.dart';
import '../../data/period.dart';
import '../../data/session.dart';
import '../../data/shift_name.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_more.dart';
import '../../widgets/load_states.dart';
import '../../widgets/unpriced.dart';
import 'order_detail_screen.dart';
import 'order_return_screen.dart';
import 'orders_api.dart';
import 'orders_data.dart';
import 'widgets/list_skeleton.dart';
import 'widgets/order_bits.dart';
import 'widgets/order_filters.dart';
import 'widgets/shift_stats.dart';

/// Cột bảng đơn của một ca trên tablet (B01, H02). Tỉ lệ theo bề rộng cột trong Figma.
/// "Khách trả": tiền khách đưa hoặc chuyển, dòng dưới ghi hình thức trả.
const _tableColumns = [
  TableCol('Mã đơn', flex: 2020),
  TableCol('Giờ', flex: 715),
  TableCol('Khách', flex: 1660),
  TableCol('Dòng', flex: 595, align: TextAlign.right),
  TableCol('Tổng tiền', flex: 1165, align: TextAlign.right),
  TableCol('Khách trả', flex: 1165, align: TextAlign.right),
  TableCol('Ghi nợ', flex: 1165, align: TextAlign.right),
  TableCol('Thanh toán', flex: 1970),
];

/// Bảng hẹp (tablet 1024): không có "Khách trả"; cột có độ dài biết trước
/// (mã đơn, giờ, tiền, nhãn) giữ bề rộng cố định, cột Khách nhận phần còn lại.
const _narrowColumns = [
  TableCol('Mã đơn', width: 204),
  TableCol('Giờ', width: 76),
  TableCol('Khách'),
  TableCol('Dòng', width: 60, align: TextAlign.right),
  TableCol('Tổng tiền', width: 118, align: TextAlign.right),
  TableCol('Ghi nợ', width: 118, align: TextAlign.right),
  TableCol('Thanh toán', width: 150),
];

/// Nhiều ca, lọc một khách (B06): thay cột Khách bằng Thời gian và Ca.
const _rangeColumns = [
  TableCol('Mã đơn', flex: 1930),
  TableCol('Thời gian', flex: 1175),
  TableCol('Ca', flex: 1565),
  TableCol('Dòng', flex: 570, align: TextAlign.right),
  TableCol('Tổng tiền', flex: 1115, align: TextAlign.right),
  TableCol('Khách trả', flex: 1115, align: TextAlign.right),
  TableCol('Ghi nợ', flex: 1115, align: TextAlign.right),
  TableCol('Thanh toán', flex: 1885),
];

/// Nhiều ca, nhiều khách: cần cả Ca và Khách nên bỏ Dòng và Khách trả
/// (xem được trong chi tiết đơn).
const _rangeCustomerColumns = [
  TableCol('Mã đơn', width: 190),
  TableCol('Thời gian', width: 112),
  TableCol('Ca', width: 150),
  TableCol('Khách'),
  // Tổng tiền chữ đậm: "13.655.000đ" cần khoảng 100 điểm, cộng lề 24.
  TableCol('Tổng tiền', width: 124, align: TextAlign.right),
  TableCol('Ghi nợ', width: 112, align: TextAlign.right),
  TableCol('Thanh toán', width: 180),
];

/// Bảng hẹp của khoảng nhiều ca: bỏ thêm Ghi nợ (vẫn thấy trong nhãn thanh toán).
const _narrowRangeColumns = [
  TableCol('Mã đơn', width: 186),
  TableCol('Thời gian', width: 106),
  TableCol('Ca', width: 146),
  TableCol('Khách'),
  TableCol('Tổng tiền', width: 124, align: TextAlign.right),
  TableCol('Thanh toán', width: 150),
];

const _narrowTableWidth = 1000.0;

const _loadingNote =
    'Đang tải đơn. Các danh sách khác trong app cũng hiện khung chờ như thế này.';

/// Cách bày bảng đơn trên tablet.
enum _TableMode {
  /// Một ca (B01): Giờ, Khách.
  shift,

  /// Nhiều ca, lọc một khách hoặc khách lẻ (B06): Thời gian, Ca.
  range,

  /// Nhiều ca, nhiều khách: Thời gian, Ca, Khách.
  rangeCustomers,
}

/// B01 Đơn hàng, dữ liệu từ `GET /sales` theo bộ lọc của [ordersProvider]:
/// mặc định ca đang mở; xem được cả ca đã chốt và khoảng nhiều ngày (B05, B06).
/// Kèm H02 `?demo=loading`, I03 `?demo=empty`, I09 `?demo=no-result`.
///
/// Tablet: bấm một dòng mở chi tiết ở ngăn phải (B02, hoặc B07 khi ca đã chốt);
/// [openId] mở sẵn ngăn đó (đường dẫn `/don/:id`), thêm [openReturn] thì mở sẵn hộp B04
/// (`/don/:id/tra-hang`). [openFilter] mở sẵn hộp chọn thời gian (tablet) hoặc
/// ngăn "Lọc đơn" (điện thoại), đường dẫn `/don/loc`.
class OrderListScreen extends ConsumerStatefulWidget {
  const OrderListScreen({
    super.key,
    this.openId,
    this.openReturn = false,
    this.openFilter = false,
  });

  final int? openId;
  final bool openReturn;
  final bool openFilter;

  @override
  ConsumerState<OrderListScreen> createState() => _OrderListScreenState();
}

class _OrderListScreenState extends ConsumerState<OrderListScreen> {
  OrdersNotifier get _orders => ref.read(ordersProvider.notifier);

  /// Dòng đang mở ở ngăn phải (tablet).
  int? _selected;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final uri = GoRouterState.of(context).uri;
      // Chế độ xem mẫu chỉ ép giao diện, không gọi API.
      if (demoStateOf(uri) == DemoState.normal) {
        final fromUrl = salesQueryFromUri(uri);
        if (fromUrl != null) {
          _orders.setQuery(fromUrl);
        } else {
          _orders.load();
        }
      }
      final id = widget.openId;
      if (id != null) _openFromRoute(id);
      if (widget.openFilter) _openFilterFromRoute();
    });
  }

  Future<void> _openFilterFromRoute() async {
    final openedAt = currentPath(context);
    await _openFilter();
    if (mounted && currentPath(context) == openedAt) context.go('/don');
  }

  Future<void> _openFromRoute(int id) async {
    if (!mounted || !isTablet(context)) return;
    final openedAt = currentPath(context);
    final loaded = await _orders.loadDetail(id);
    // Người dùng đã chuyển trang trong lúc tải: không mở gì nữa.
    if (!mounted || currentPath(context) != openedAt) return;
    final sale = loaded ?? ref.read(ordersProvider).detail(id);
    if (sale == null) {
      final e = ref.read(ordersProvider).detailError(id);
      if (e != null) showApiError(context, e);
      context.go('/don');
      return;
    }
    if (widget.openReturn && sale.returnable) {
      await showReturnModal(context, sale);
      if (mounted && currentPath(context) == openedAt) context.go('/don');
      return;
    }
    final action = await _openSheet(sale, loaded: true);
    // Sửa đơn, xem khách thì trang mới đã chồng lên; các trường hợp khác đưa đường dẫn về `/don`.
    if (action != OrderSheetAction.edit &&
        action != OrderSheetAction.customer &&
        mounted &&
        currentPath(context) == openedAt) {
      context.go('/don');
    }
  }

  /// Mở chi tiết ở ngăn phải và làm theo nút được bấm.
  Future<OrderSheetAction?> _openSheet(Sale sale, {bool loaded = false}) async {
    setState(() => _selected = sale.id);
    final action = await showOrderSheet(context, sale, loaded: loaded);
    if (!mounted) return action;
    setState(() => _selected = null);
    switch (action) {
      case OrderSheetAction.edit:
        context.push('/don/${sale.id}/sua');
      case OrderSheetAction.returnGoods:
        final detail = ref.read(ordersProvider).detail(sale.id);
        if (detail != null) await showReturnModal(context, detail);
      case OrderSheetAction.customer:
        final customer = sale.customer;
        if (customer != null) context.push('/khach/${customer.id}');
      case null:
        break;
    }
    return action;
  }

  void _openOrder(Sale sale) {
    if (isTablet(context)) {
      _openSheet(sale);
    } else {
      context.push('/don/${sale.id}');
    }
  }

  Future<void> _refresh() async {
    await _orders.load();
    if (!mounted) return;
    final orders = ref.read(ordersProvider);
    if (orders.error != null && orders.page != null) {
      showApiError(context, orders.error!);
    }
  }

  void _setQuery(SalesQuery q) => _orders.setQuery(q);

  void _clearFilters() => _setQuery(const SalesQuery());

  /// Tablet: hộp "Chọn thời gian"; điện thoại: ngăn "Lọc đơn".
  Future<void> _openFilter() async {
    final query = ref.read(ordersProvider).query;
    if (isTablet(context)) {
      final p = await showPeriodDialog(context, query.period);
      if (p != null) _setQuery(query.copyWith(period: p));
    } else {
      final q = await showOrderFilterSheet(context, query);
      if (q != null) _setQuery(q);
    }
  }

  @override
  Widget build(BuildContext context) {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    final store = ref.watch(ordersProvider);
    final openShift = ref.watch(sessionProvider.select((s) => s.shiftName));
    final tablet = isTablet(context);
    final query = switch (demo) {
      DemoState.noResult => const SalesQuery(
        period: Period.days30(),
        code: '071226-099',
      ),
      DemoState.normal => store.query,
      _ => const SalesQuery(),
    };
    final page = demo == DemoState.normal && store.pageQuery == query
        ? store.page
        : null;
    final failed = demo == DemoState.normal && page == null
        ? store.error
        : null;
    final loading =
        demo == DemoState.loading ||
        (demo == DemoState.normal && page == null && failed == null);
    final sales = page?.sales ?? const <Sale>[];
    final empty =
        demo == DemoState.empty ||
        demo == DemoState.noResult ||
        (!loading && failed == null && sales.isEmpty);
    final multiShift = !(page?.period?.isShift ?? query.period.isShift);
    final noResult = empty && query.isFiltered;

    final subtitle = _subtitle(
      query: query,
      page: page,
      tablet: tablet,
      empty: empty,
      openShift: openShift,
    );
    final stats = loading
        ? const ShiftStatsGrid(
            items: ShiftStatsGrid.loadingItems,
            loading: true,
          )
        : page == null
        ? const ShiftStatsGrid(items: ShiftStatsGrid.emptyItems)
        : query.narrowsOrders
        ? ShiftStatsGrid(items: _filteredStats(page, query, tablet))
        : ShiftStatsGrid.of(
            page.summary,
            emptyCaption: query.period.phrase,
            tablet: tablet,
          );

    final highlight =
        store.highlightId ??
        (sales.isEmpty || multiShift || query.isFiltered
            ? null
            : sales.first.id);

    final Widget filters = tablet
        ? OrderFilterBar(
            query: query,
            info: page?.period,
            onChanged: demo == DemoState.normal ? _setQuery : (_) {},
          )
        : _PhoneFilters(
            query: query,
            onCode: demo == DemoState.normal
                ? (code) => _setQuery(query.copyWith(code: code))
                : (_) {},
            onOpen: demo == DemoState.normal ? _openFilter : () {},
          );

    final Widget body;
    // Mất mạng: danh sách là bản giữ trên máy. Đơn lưu trên máy chưa gửi thì chưa có trong
    // danh sách của máy chủ: nhắc để người bán biết tìm ở đâu.
    final cachedAt = demo == DemoState.normal ? page?.cachedAt : null;
    final pendingSales = demo == DemoState.normal
        ? ref.watch(
            outboxProvider.select(
              (ops) => ops.where((o) => o.isSale && o.isOpen).length,
            ),
          )
        : 0;
    final note = cachedAt == null && pendingSales == 0
        ? null
        : Padding(
            padding: tablet
                ? const EdgeInsets.fromLTRB(20, 16, 20, 0)
                : const EdgeInsets.fromLTRB(16, 14, 16, 0),
            child: Callout(
              '',
              tone: cachedAt == null ? CalloutTone.info : CalloutTone.warn,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    [
                      if (cachedAt != null)
                        'Mất mạng: đây là danh sách lúc ${time(cachedAt)} ${dayMonth(cachedAt)} giữ trên máy.',
                      if (pendingSales > 0)
                        '$pendingSales đơn lưu trên máy chưa gửi nên chưa có ở đây.',
                    ].join(' '),
                  ),
                  if (pendingSales > 0) ...[
                    const SizedBox(height: 8),
                    AppButton(
                      label: 'Xem đơn chờ gửi',
                      variant: ButtonVariant.secondary,
                      height: 36,
                      fontSize: 14,
                      padding: const EdgeInsets.symmetric(horizontal: 12),
                      onPressed: () => context.push('/cho-gui'),
                    ),
                  ],
                ],
              ),
            ),
          );
    if (failed != null) {
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: tablet
                ? const EdgeInsets.fromLTRB(20, 16, 20, 0)
                : const EdgeInsets.only(top: 14),
            child: filters,
          ),
          Expanded(
            child: LoadErrorView(error: failed, onRetry: _orders.load),
          ),
        ],
      );
    } else if (noResult) {
      body = _NoResultBody(
        filters: filters,
        tablet: tablet,
        code: query.code.trim(),
        onClear: _clearFilters,
      );
    } else if (empty) {
      body = _EmptyBody(
        filters: filters,
        stats: stats,
        tablet: tablet,
        shift: _shiftName(page, openShift),
        onRefresh: demo == DemoState.normal ? _refresh : null,
      );
    } else if (tablet) {
      body = _TabletBody(
        filters: filters,
        stats: stats,
        loading: loading,
        sales: sales,
        mode: !multiShift
            ? _TableMode.shift
            : query.customer.kind == CustomerFilterKind.one ||
                  query.customer.kind == CustomerFilterKind.retail
            ? _TableMode.range
            : _TableMode.rangeCustomers,
        highlight: _selected ?? highlight,
        loadingMore: store.loadingMore,
        moreError: store.moreError,
        canLoadMore: store.canLoadMore,
        onOpen: _openOrder,
        onRefresh: _refresh,
        onLoadMore: _orders.loadMore,
      );
    } else {
      body = _PhoneBody(
        filters: filters,
        stats: stats,
        loading: loading,
        sales: sales,
        multiShift: multiShift,
        oneCustomer: query.customer.kind == CustomerFilterKind.one,
        highlight: highlight,
        loadingMore: store.loadingMore,
        moreError: store.moreError,
        canLoadMore: store.canLoadMore,
        onOpen: _openOrder,
        onRefresh: _refresh,
        onLoadMore: _orders.loadMore,
      );
    }

    final shown = note == null
        ? body
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              note,
              Expanded(child: body),
            ],
          );
    return AppPage(
      tab: NavTab.orders,
      title: 'Đơn hàng',
      subtitle: subtitle,
      onBack: () => goBack(context, NavTab.more.path),
      showPhoneNav: true,
      background: AppColors.bg,
      // I09: nút "Xóa bộ lọc" nằm giữa khung trống nên đầu trang không lặp lại.
      phoneActions: [
        if (query.isFiltered && !noResult)
          AppButton(
            label: 'Xóa lọc',
            variant: ButtonVariant.ghost,
            height: 40,
            fontSize: 15,
            padding: const EdgeInsets.symmetric(horizontal: 6),
            onPressed: _clearFilters,
          ),
      ],
      tabletActions: [
        if (!noResult) ...[
          if (query.isFiltered)
            AppButton(
              label: 'Xóa bộ lọc',
              icon: AppIcons.x,
              variant: ButtonVariant.secondary,
              height: 44,
              fontSize: 14,
              padding: const EdgeInsets.symmetric(horizontal: 14),
              onPressed: _clearFilters,
            )
          else
            AppButton(
              label: 'Bán hàng',
              icon: AppIcons.plus,
              height: 44,
              fontSize: 14,
              padding: const EdgeInsets.symmetric(horizontal: 14),
              onPressed: () => context.go(NavTab.sell.path),
            ),
          const SizedBox(width: 10),
        ],
        const ShiftChip(),
        const SizedBox(width: 10),
        const StaffChip(),
      ],
      body: shown,
    );
  }

  /// "Ca 08/12" của ca đang xem.
  static String _shiftName(SalesPage? page, ShiftName? openShift) =>
      (page?.shiftName ?? openShift)?.short ?? 'Ca đang mở';

  /// Dòng phụ đầu trang: "Ca 08/12 đang mở, 15 đơn, doanh thu 10.640.000đ",
  /// "7 ngày gần nhất, Quán cơm Út Mười, 6 đơn", "30 ngày gần nhất, không có đơn khớp".
  /// Điện thoại có danh sách thì viết gọn "7 ngày" cho đủ chỗ (B06); trống thì đủ chữ như I09.
  static String _subtitle({
    required SalesQuery query,
    required SalesPage? page,
    required bool tablet,
    required bool empty,
    required ShiftName? openShift,
  }) {
    final p = query.period;
    final open = page?.shiftName ?? openShift;
    final when = switch (p.kind) {
      PeriodKind.current =>
        open == null ? 'Ca đang mở' : '${open.short} đang mở',
      PeriodKind.shift => '${p.shift!.short} đã chốt',
      PeriodKind.days7 || PeriodKind.days30 =>
        tablet || empty ? '${p.label()} gần nhất' : p.label(),
      _ => p.label(),
    };
    final parts = [
      when,
      if (!query.customer.isAll) query.customer.label,
      if (query.payment != null) query.payment!.label.toLowerCase(),
      if (query.method != null) query.method!.label.toLowerCase(),
    ];
    if (empty) {
      parts.add(query.isFiltered ? 'không có đơn khớp' : 'chưa có đơn');
    } else if (page != null) {
      parts.add('${number(page.total)} đơn');
      if (tablet && !query.isFiltered) {
        parts.add('doanh thu ${money(page.summary.revenue)}');
      }
    }
    return parts.join(', ');
  }

  /// Ô số liệu khi lọc khách, cách trả hay mã đơn (B06): số trên các đơn khớp.
  static List<ShiftStat> _filteredStats(
    SalesPage page,
    SalesQuery query,
    bool tablet,
  ) {
    final s = page.summary;
    final who = query.customer.phrase;
    return [
      ShiftStat(
        'Số đơn',
        '${number(s.ordersCount)} đơn',
        tablet && who.isNotEmpty ? who : query.period.phrase,
      ),
      ShiftStat('Doanh thu', money(s.revenue), 'gồm cả phần ghi nợ'),
      ShiftStat('Khách đã trả', money(s.paidAmount), 'trả lúc mua hàng'),
      ShiftStat(
        'Ghi nợ từ các đơn',
        money(s.newDebt),
        s.debtOrdersCount > 0
            ? '${s.debtOrdersCount} đơn có ghi nợ'
            : 'không đơn nào ghi nợ',
      ),
    ];
  }
}

/// Đọc bộ lọc trên đường dẫn `/don?ky=7d&khach=le&tt=debt&ht=cash&q=071226`
/// (`ky`: `7d`, `30d`; `ca`: id ca đã chốt kèm `ngay`, vựa 2 ca thêm `loai`: `morning`, `night`; `tu`, `den`: yyyy-mm-dd;
/// `khach`: `le`, `si` hoặc id khách sỉ; `tt`: `paid`, `partial`, `debt`;
/// `ht`: `cash`, `transfer`). Không có tham số nào thì `null`.
SalesQuery? salesQueryFromUri(Uri uri) {
  final p = uri.queryParameters;
  const keys = {'ky', 'ca', 'tu', 'den', 'khach', 'tt', 'ht', 'q'};
  if (!p.keys.any(keys.contains)) return null;
  DateTime? day(String? v) => v == null ? null : DateTime.tryParse(v);
  final from = day(p['tu']);
  final to = day(p['den']);
  final shiftId = int.tryParse(p['ca'] ?? '');
  final shiftDate = day(p['ngay']);
  final period = switch (p['ky']) {
    '7d' => const Period.days7(),
    '30d' => const Period.days30(),
    _ when shiftId != null && shiftDate != null => Period.shift(
      shiftId,
      ShiftName(shiftDate, ShiftSlot.fromCode(p['loai'])),
    ),
    _ when from != null && to != null => Period.range(from, to),
    _ => const Period.current(),
  };
  return SalesQuery(
    period: period,
    customer: switch (p['khach']) {
      'le' => const CustomerFilter.retail(),
      'si' => const CustomerFilter.wholesale(),
      final String id when int.tryParse(id) != null => CustomerFilter.one(
        // Tên thật lấy từ đơn đầu tiên khi tải xong (OrdersNotifier.load).
        FilterCustomer(id: int.parse(id), name: 'Khách #$id', initials: ''),
      ),
      _ => const CustomerFilter.all(),
    },
    payment: switch (p['tt']) {
      'paid' => SalePayment.paid,
      'partial' => SalePayment.partial,
      'debt' => SalePayment.debt,
      _ => null,
    },
    method: switch (p['ht']) {
      'cash' => SalePaymentMethod.cash,
      'transfer' => SalePaymentMethod.transfer,
      _ => null,
    },
    code: p['q'] ?? '',
  );
}

// ------------------------------------------------------------------ điện thoại

/// Ô tìm mã đơn và hàng nút lọc của điện thoại.
class _PhoneFilters extends StatefulWidget {
  const _PhoneFilters({
    required this.query,
    required this.onCode,
    required this.onOpen,
  });

  final SalesQuery query;
  final ValueChanged<String> onCode;
  final VoidCallback onOpen;

  @override
  State<_PhoneFilters> createState() => _PhoneFiltersState();
}

class _PhoneFiltersState extends State<_PhoneFilters> {
  late final _code = TextEditingController(text: widget.query.code);
  DateTime _typedAt = DateTime(0);

  @override
  void didUpdateWidget(_PhoneFilters old) {
    super.didUpdateWidget(old);
    // "Xóa lọc" xóa cả mã đang gõ; đang gõ dở thì giữ chữ của người dùng.
    final typing = DateTime.now().difference(_typedAt).inMilliseconds < 600;
    if (widget.query.code != _code.text && !typing) {
      _code.text = widget.query.code;
    }
  }

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  void _typed(String v) {
    _typedAt = DateTime.now();
    Future<void>.delayed(const Duration(milliseconds: 400), () {
      if (mounted && _code.text == v) widget.onCode(v);
    });
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: SearchField(
            hint: 'Tìm mã đơn',
            controller: _code,
            onChanged: _typed,
          ),
        ),
        const SizedBox(height: 12),
        OrderFilterChips(query: widget.query, onOpen: widget.onOpen),
      ],
    );
  }
}

class _PhoneBody extends StatelessWidget {
  const _PhoneBody({
    required this.filters,
    required this.stats,
    required this.loading,
    required this.sales,
    required this.multiShift,
    required this.oneCustomer,
    required this.highlight,
    required this.loadingMore,
    required this.moreError,
    required this.canLoadMore,
    required this.onOpen,
    required this.onRefresh,
    required this.onLoadMore,
  });

  final Widget filters;
  final Widget stats;
  final bool loading;
  final List<Sale> sales;
  final bool multiShift;
  final bool oneCustomer;
  final int? highlight;
  final bool loadingMore;

  /// Lần tải trang sau gần nhất bị lỗi: cuối danh sách hiện nút "Thử lại".
  final Object? moreError;

  /// Còn trang sau và không đang tải: cuộn gần tới cuối thì tự tải.
  final bool canLoadMore;
  final ValueChanged<Sale> onOpen;
  final Future<void> Function() onRefresh;
  final VoidCallback onLoadMore;

  @override
  Widget build(BuildContext context) {
    const pad = EdgeInsets.symmetric(horizontal: 16);
    if (loading) {
      return ListView(
        padding: const EdgeInsets.only(top: 14, bottom: 20),
        children: [
          filters,
          const SizedBox(height: 12),
          Padding(padding: pad, child: stats),
          const SizedBox(height: 12),
          const Padding(padding: pad, child: ListSkeleton()),
        ],
      );
    }
    // Đầu danh sách: ô lọc, số liệu; sau đó từng đơn, cuối là vòng tải trang sau
    // (hoặc nút "Thử lại" khi tải trang sau bị lỗi).
    final hasFooter = loadingMore || moreError != null;
    final count = sales.length + 2 + (hasFooter ? 1 : 0);
    return LoadMoreOnScroll(
      enabled: canLoadMore,
      onLoadMore: onLoadMore,
      child: RefreshIndicator(
        onRefresh: onRefresh,
        child: ListView.separated(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.only(top: 14, bottom: 20),
          itemCount: count,
          separatorBuilder: (_, _) => const SizedBox(height: 12),
          itemBuilder: (context, i) {
            if (i == 0) return filters;
            if (i == 1) return Padding(padding: pad, child: stats);
            final index = i - 2;
            if (index >= sales.length) {
              return Padding(
                padding: pad,
                child: LoadMoreFooter(
                  loading: loadingMore,
                  error: moreError,
                  onRetry: onLoadMore,
                  padding: EdgeInsets.zero,
                ),
              );
            }
            final sale = sales[index];
            return Padding(
              padding: pad,
              child: _OrderCard(
                sale: sale,
                multiShift: multiShift,
                oneCustomer: oneCustomer,
                selected: sale.id == highlight,
                onTap: () => onOpen(sale),
              ),
            );
          },
        ),
      ),
    );
  }
}

/// Thẻ đơn trên điện thoại: mã + nhãn, giờ / khách / số dòng + tổng tiền, cách trả.
/// Đơn của ca đã chốt có ổ khóa và chữ "Ca đã chốt." ở dòng cuối.
class _OrderCard extends StatelessWidget {
  const _OrderCard({
    required this.sale,
    required this.multiShift,
    required this.oneCustomer,
    required this.selected,
    required this.onTap,
  });

  final Sale sale;
  final bool multiShift;
  final bool oneCustomer;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final shift = sale.shift;
    final String when;
    final String who;
    if (multiShift) {
      when = '${dayMonth(sale.createdAt)} ${time(sale.createdAt)}';
      who = oneCustomer && shift != null
          ? (shift.isOpen ? 'ca đang mở' : shift.name.shortInline)
          : sale.customerLabel;
    } else {
      when = time(sale.createdAt);
      who = sale.customerLabel;
    }
    final offline = sale.offlineLabel;
    final pay = offline == null
        ? sale.paymentNote
        : '$offline. ${sale.paymentNote}';
    final note = sale.shiftClosed ? 'Ca đã chốt. $pay' : pay;
    return AppCard(
      // Đơn vừa bán luôn được tô xanh; chưa chốt giá thì màu cam phải thắng để còn nhận ra.
      selected: selected && !sale.unpriced,
      attention: sale.unpriced,
      color: selected ? OrderColors.selectedCardBg : AppColors.surface,
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 13),
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  sale.code,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.s(
                    15,
                    w: AppText.semibold,
                    c: AppColors.primaryText,
                    lh: 22,
                  ),
                ),
              ),
              const SizedBox(width: 8),
              // Hai nhãn thì mã đơn bị cắt. Còn nợ bao nhiêu đã có ở dòng dưới cùng.
              sale.unpriced
                  ? const UnpricedTag()
                  : OrderTags(sale, returnFirst: true),
            ],
          ),
          const SizedBox(height: 4.5),
          Row(
            children: [
              Expanded(
                child: Text(
                  '$when, $who, ${sale.linesCount} dòng',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.s(13.5, c: AppColors.textLabel, lh: 19.5),
                ),
              ),
              const SizedBox(width: 8),
              Text(
                money(sale.total),
                style: AppText.s(15, w: AppText.semibold, lh: 22),
              ),
            ],
          ),
          const SizedBox(height: 5),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (sale.shiftClosed) ...[
                Padding(
                  padding: EdgeInsets.only(top: 2),
                  child: AppIcon(
                    AppIcons.lock,
                    size: 14,
                    color: AppColors.textSecondary,
                  ),
                ),
                const SizedBox(width: 6),
              ],
              if (offline != null) ...[
                Padding(
                  padding: EdgeInsets.only(top: 2),
                  child: AppIcon(
                    AppIcons.wifiOff,
                    size: 14,
                    color: AppColors.warnText,
                  ),
                ),
                const SizedBox(width: 6),
              ],
              Expanded(
                child: Text(
                  note,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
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

// ------------------------------------------------------------------ tablet

class _TabletBody extends StatelessWidget {
  const _TabletBody({
    required this.filters,
    required this.stats,
    required this.loading,
    required this.sales,
    required this.mode,
    required this.highlight,
    required this.loadingMore,
    required this.moreError,
    required this.canLoadMore,
    required this.onOpen,
    required this.onRefresh,
    required this.onLoadMore,
  });

  final Widget filters;
  final Widget stats;
  final bool loading;
  final List<Sale> sales;
  final _TableMode mode;
  final int? highlight;
  final bool loadingMore;

  /// Lần tải trang sau gần nhất bị lỗi: cuối danh sách hiện nút "Thử lại".
  final Object? moreError;

  /// Còn trang sau và không đang tải: cuộn gần tới cuối thì tự tải.
  final bool canLoadMore;
  final ValueChanged<Sale> onOpen;
  final Future<void> Function() onRefresh;
  final VoidCallback onLoadMore;

  @override
  Widget build(BuildContext context) {
    // Đơn chưa chốt giá giữ nền cam, kể cả khi là đơn vừa bán.
    final highlightRow = sales.indexWhere(
      (o) => o.id == highlight && !o.unpriced,
    );
    final anyClosed = sales.any((s) => s.shiftClosed);
    final content = SingleChildScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          filters,
          const SizedBox(height: 14),
          stats,
          const SizedBox(height: 14),
          if (loading) ...[
            const TableSkeleton(
              columns: _tableColumns,
              cells: [
                SkeletonCell(140),
                SkeletonCell(40),
                SkeletonCell(130, widths: [130, 70, 110, 70, 70, 120, 90]),
                SkeletonCell(16),
                SkeletonCell(84),
                SkeletonCell(84),
                SkeletonCell(70),
                SkeletonCell(92, height: 24, radius: 7),
              ],
            ),
            const SizedBox(height: 13.5),
            Text(
              _loadingNote,
              style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
            ),
          ] else ...[
            LayoutBuilder(
              builder: (context, constraints) {
                // Tablet hẹp hơn khung Figma (ví dụ 1024 điểm): bỏ bớt cột tiền
                // (vẫn xem được trong chi tiết đơn) để mã đơn và giờ không bị cắt.
                final narrow = constraints.maxWidth < _narrowTableWidth;
                final columns = switch (mode) {
                  _TableMode.shift => narrow ? _narrowColumns : _tableColumns,
                  _TableMode.range =>
                    narrow ? _narrowRangeColumns : _rangeColumns,
                  _TableMode.rangeCustomers =>
                    narrow ? _narrowRangeColumns : _rangeCustomerColumns,
                };
                return AppTable(
                  columns: columns,
                  rowHeight: 51,
                  highlightRow: highlightRow < 0 ? null : highlightRow,
                  attentionRows: {
                    for (var i = 0; i < sales.length; i++)
                      if (sales[i].unpriced) i,
                  },
                  onRowTap: (i) => onOpen(sales[i]),
                  rows: [for (final o in sales) _row(o, columns)],
                );
              },
            ),
            LoadMoreFooter(
              loading: loadingMore,
              error: moreError,
              onRetry: onLoadMore,
            ),
            if (anyClosed) ...[
              const SizedBox(height: 14),
              Row(
                children: [
                  AppIcon(
                    AppIcons.lock,
                    size: 15,
                    color: AppColors.textSecondary,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      closedShiftNote,
                      style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
                    ),
                  ),
                ],
              ),
            ],
          ],
        ],
      ),
    );
    if (loading) return content;
    return LoadMoreOnScroll(
      enabled: canLoadMore,
      onLoadMore: onLoadMore,
      child: RefreshIndicator(onRefresh: onRefresh, child: content),
    );
  }

  /// Ô của một dòng theo tên cột đang dùng.
  List<Widget> _row(Sale o, List<TableCol> columns) {
    final muted = AppColors.textSecondary;
    Widget cell(String name) => switch (name) {
      'Mã đơn' => cellText(
        o.code,
        w: AppText.semibold,
        color: AppColors.primaryText,
      ),
      'Giờ' => _TimeCell(o, time(o.createdAt)),
      'Thời gian' => _TimeCell(
        o,
        '${dayMonth(o.createdAt)} ${time(o.createdAt)}',
      ),
      'Ca' => _ShiftCell(o.shift),
      'Khách' => cellText(
        o.customerLabel,
        color: o.isRetail ? muted : AppColors.text,
      ),
      'Dòng' => cellText('${o.linesCount}'),
      'Tổng tiền' => cellText(money(o.total), w: AppText.semibold),
      'Khách trả' =>
        o.cashGiven > 0 ? _PaidCell(o) : cellText('–', color: muted),
      'Ghi nợ' =>
        o.debt > 0 ? cellText(money(o.debt)) : cellText('–', color: muted),
      // Cột hẹp chỉ vừa một nhãn. Đơn chưa chốt giá thì nhãn đó là "Chưa chốt giá", còn nợ bao
      // nhiêu đã có ở cột Ghi nợ.
      _ => FittedBox(
        fit: BoxFit.scaleDown,
        child: o.unpriced ? const UnpricedTag() : OrderTags(o, gap: 4),
      ),
    };
    return [for (final c in columns) cell(c.label)];
  }
}

/// Ô giờ của bảng tablet. Đơn bán lúc mất mạng có biểu tượng mất mạng trước giờ máy chủ
/// nhận; bấm giữ xem giờ bán trên máy.
class _TimeCell extends StatelessWidget {
  const _TimeCell(this.sale, this.text);
  final Sale sale;
  final String text;

  @override
  Widget build(BuildContext context) {
    final offline = sale.offlineLabel;
    if (offline == null) return cellText(text);
    return Tooltip(
      message: offline,
      child: Row(
        children: [
          AppIcon(AppIcons.wifiOff, size: 14, color: AppColors.warnText),
          const SizedBox(width: 5),
          Flexible(child: cellText(text)),
        ],
      ),
    );
  }
}

/// Ô "Khách trả": số tiền, dòng dưới là hình thức trả ("Tiền mặt", "Chuyển khoản").
/// Cao 43 để dòng có ô này cách dòng sau 64 như Figma (dòng một hàng chữ là 51).
class _PaidCell extends StatelessWidget {
  const _PaidCell(this.sale);
  final Sale sale;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 43,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Text(
            money(sale.cashGiven),
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(15, lh: 19.5),
          ),
          Text(
            sale.method.label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(12.5, c: AppColors.textSecondary, lh: 16.5),
          ),
        ],
      ),
    );
  }
}

/// Ô "Ca" của bảng nhiều ca: nhãn xanh "● 08/12, đang mở" hoặc "🔒 07/12, đã chốt".
/// Ca sáng, ca tối dài hơn nên ghi hai dòng: "Sáng 08/12", dưới là "đang mở".
class _ShiftCell extends StatelessWidget {
  const _ShiftCell(this.shift);
  final SaleShift? shift;

  @override
  Widget build(BuildContext context) {
    final s = shift;
    if (s == null) return cellText('–', color: AppColors.textSecondary);
    if (!s.name.slot.isFull) {
      return Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            s.name.cell,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(
              15,
              c: s.isOpen ? null : AppColors.textSecondary,
              lh: 19.5,
            ),
          ),
          Text(
            s.isOpen ? 'đang mở' : 'đã chốt',
            maxLines: 1,
            style: AppText.s(
              12.5,
              w: s.isOpen ? AppText.medium : FontWeight.w400,
              c: s.isOpen ? AppColors.primaryText : AppColors.textSecondary,
              lh: 16.5,
            ),
          ),
        ],
      );
    }
    if (s.isOpen) {
      return Align(
        alignment: Alignment.centerLeft,
        child: StatusTag('${s.name.cell}, đang mở', dot: true),
      );
    }
    return Row(
      children: [
        AppIcon(AppIcons.lock, size: 15, color: AppColors.textSecondary),
        const SizedBox(width: 6),
        Flexible(
          child: Text(
            '${s.name.cell}, đã chốt',
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
          ),
        ),
      ],
    );
  }
}

// ------------------------------------------------------------------ trạng thái trống

/// I03: ca đang mở chưa có đơn. Ô lọc, ô số liệu và khung trống chiếm phần còn lại.
class _EmptyBody extends StatelessWidget {
  const _EmptyBody({
    required this.filters,
    required this.stats,
    required this.tablet,
    required this.shift,
    required this.onRefresh,
  });

  final Widget filters;
  final Widget stats;
  final bool tablet;
  final String shift;

  /// Kéo xuống để tải lại; `null` ở chế độ xem mẫu.
  final Future<void> Function()? onRefresh;

  @override
  Widget build(BuildContext context) {
    return _FillBody(
      tablet: tablet,
      onRefresh: onRefresh,
      header: [
        filters,
        SizedBox(height: tablet ? 14 : 12),
        tablet
            ? stats
            : Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: stats,
              ),
      ],
      card: _EmptyCard(
        tablet: tablet,
        icon: AppIcons.receipt,
        title: 'Ca này chưa có đơn nào',
        message:
            'Đơn bán trong ${shift.toLowerCase()} hiện ở đây ngay sau khi lưu.',
        action: AppButton(
          label: 'Bán hàng',
          icon: AppIcons.plus,
          onPressed: () => context.go(NavTab.sell.path),
        ),
      ),
    );
  }
}

/// I09: không có đơn khớp bộ lọc. Không có ô số liệu, chỉ khung trống và nút xóa lọc.
class _NoResultBody extends StatelessWidget {
  const _NoResultBody({
    required this.filters,
    required this.tablet,
    required this.code,
    required this.onClear,
  });

  final Widget filters;
  final bool tablet;
  final String code;
  final VoidCallback onClear;

  @override
  Widget build(BuildContext context) {
    return _FillBody(
      tablet: tablet,
      header: [filters],
      card: _EmptyCard(
        tablet: tablet,
        icon: AppIcons.search,
        title: code.isEmpty
            ? 'Không thấy đơn nào khớp bộ lọc'
            : 'Không thấy đơn nào khớp “$code”',
        message: code.isEmpty
            ? 'Thử bỏ lọc khách, cách thanh toán hoặc chọn khoảng thời gian dài hơn.'
            : 'Thử gõ ít số hơn, ví dụ chỉ gõ ngày bán ${_dayPart(code)}, '
                  'bỏ lọc khách hoặc chọn khoảng thời gian dài hơn.',
        action: AppButton(
          label: 'Xóa bộ lọc',
          icon: AppIcons.x,
          variant: ButtonVariant.secondary,
          onPressed: onClear,
        ),
      ),
    );
  }

  /// "071226-099" -> "071226" (phần ngày bán của mã đơn).
  static String _dayPart(String code) {
    final m = RegExp(r'\d{6}').firstMatch(code);
    return m?.group(0) ?? 'ddmmyy';
  }
}

/// Phần đầu (ô lọc...) rồi một thẻ chiếm hết phần còn lại của màn; kéo xuống để tải lại.
class _FillBody extends StatelessWidget {
  const _FillBody({
    required this.tablet,
    required this.header,
    required this.card,
    this.onRefresh,
  });

  final bool tablet;
  final List<Widget> header;
  final Widget card;
  final Future<void> Function()? onRefresh;

  @override
  Widget build(BuildContext context) {
    final view = CustomScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      slivers: [
        SliverPadding(
          padding: tablet
              ? const EdgeInsets.fromLTRB(20, 16, 20, 20)
              : const EdgeInsets.only(top: 14, bottom: 20),
          sliver: SliverFillRemaining(
            hasScrollBody: false,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ...header,
                SizedBox(height: tablet ? 14 : 12),
                Expanded(
                  child: Padding(
                    padding: tablet
                        ? EdgeInsets.zero
                        : const EdgeInsets.symmetric(horizontal: 16),
                    child: AppCard(child: card),
                  ),
                ),
              ],
            ),
          ),
        ),
      ],
    );
    final refresh = onRefresh;
    return refresh == null
        ? view
        : RefreshIndicator(onRefresh: refresh, child: view);
  }
}

/// Khung trống theo đúng cỡ trong Figma (vòng 68/72, tiêu đề 18/19).
/// `EmptyState` dùng chung cố định vòng 64, tiêu đề 17 và ép chữ trong 360 điểm.
class _EmptyCard extends StatelessWidget {
  const _EmptyCard({
    required this.tablet,
    required this.icon,
    required this.title,
    required this.message,
    required this.action,
  });

  final bool tablet;
  final AppIcons icon;
  final String title;
  final String message;
  final Widget action;

  @override
  Widget build(BuildContext context) {
    final circle = tablet ? 72.0 : 68.0;
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: circle,
              height: circle,
              decoration: BoxDecoration(
                color: AppColors.avatarBg,
                shape: BoxShape.circle,
              ),
              alignment: Alignment.center,
              child: AppIcon(
                icon,
                size: tablet ? 32 : 30,
                color: AppColors.textLabel,
              ),
            ),
            SizedBox(height: tablet ? 16 : 15.5),
            Text(
              title,
              textAlign: TextAlign.center,
              style: tablet
                  ? AppText.s(19, w: AppText.semibold, lh: 27.5)
                  : AppText.s(18, w: AppText.semibold, lh: 23.5),
            ),
            SizedBox(height: tablet ? 7.5 : 8),
            ConstrainedBox(
              constraints: BoxConstraints(maxWidth: tablet ? 440 : 280),
              child: Text(
                message,
                textAlign: TextAlign.center,
                style: tablet
                    ? AppText.s(15, c: AppColors.textSecondary, lh: 22.5)
                    : AppText.s(14.5, c: AppColors.textSecondary, lh: 22),
              ),
            ),
            const SizedBox(height: 18),
            action,
          ],
        ),
      ),
    );
  }
}
