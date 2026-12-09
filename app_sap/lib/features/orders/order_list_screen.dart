import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/load_states.dart';
import 'order_detail_screen.dart';
import 'order_return_screen.dart';
import 'orders_api.dart';
import 'orders_data.dart';
import 'widgets/list_skeleton.dart';
import 'widgets/order_bits.dart';
import 'widgets/shift_stats.dart';

/// Cột bảng đơn trên tablet (B01, H02). Tỉ lệ theo bề rộng cột trong Figma.
const _tableColumns = [
  TableCol('Mã đơn', flex: 2020),
  TableCol('Giờ', flex: 715),
  TableCol('Khách', flex: 1660),
  TableCol('Dòng', flex: 595, align: TextAlign.right),
  TableCol('Tổng tiền', flex: 1165, align: TextAlign.right),
  TableCol('Khách đưa', flex: 1165, align: TextAlign.right),
  TableCol('Ghi nợ', flex: 1165, align: TextAlign.right),
  TableCol('Thanh toán', flex: 1970),
];

/// Cột "Khách đưa" và bề rộng bảng dưới mức đó thì ẩn cột này.
const _paidColumn = 5;
const _narrowTableWidth = 1000.0;

/// Bảng hẹp (tablet 1024): không có "Khách đưa"; cột có độ dài biết trước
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

const _loadingNote =
    'Đang tải đơn của ca. Các danh sách khác trong app cũng hiện khung chờ như thế này.';

/// B01 Đơn trong ca (kèm H02 `?demo=loading`, I03 `?demo=empty`), dữ liệu từ `GET /sales`.
///
/// Tablet: bấm một dòng mở B02 ở ngăn phải; [openId] mở sẵn ngăn đó (đường dẫn `/don/:id`),
/// thêm [openReturn] thì mở sẵn hộp B04 (đường dẫn `/don/:id/tra-hang`).
class OrderListScreen extends StatefulWidget {
  const OrderListScreen({super.key, this.openId, this.openReturn = false});

  final int? openId;
  final bool openReturn;

  @override
  State<OrderListScreen> createState() => _OrderListScreenState();
}

class _OrderListScreenState extends State<OrderListScreen> {
  /// Dòng đang mở ở ngăn phải (tablet).
  int? _selected;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      // Chế độ xem mẫu chỉ ép giao diện, không gọi API.
      if (demoStateOf(GoRouterState.of(context).uri) == DemoState.normal) {
        OrdersStore.instance.load();
      }
      final id = widget.openId;
      if (id != null) _openFromRoute(id);
    });
  }

  Future<void> _openFromRoute(int id) async {
    if (!mounted || !isTablet(context)) return;
    final openedAt = currentPath(context);
    final store = OrdersStore.instance;
    final sale = await store.loadDetail(id) ?? store.detail(id);
    // Người dùng đã chuyển trang trong lúc tải: không mở gì nữa.
    if (!mounted || currentPath(context) != openedAt) return;
    if (sale == null) {
      final e = store.detailError(id);
      if (e != null) showApiError(context, e);
      context.go('/don');
      return;
    }
    if (widget.openReturn) {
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

  /// Mở B02 ở ngăn phải và làm theo nút được bấm.
  Future<OrderSheetAction?> _openSheet(Sale sale, {bool loaded = false}) async {
    setState(() => _selected = sale.id);
    final action = await showOrderSheet(context, sale, loaded: loaded);
    if (!mounted) return action;
    setState(() => _selected = null);
    switch (action) {
      case OrderSheetAction.edit:
        context.push('/don/${sale.id}/sua');
      case OrderSheetAction.returnGoods:
        final detail = OrdersStore.instance.detail(sale.id);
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
    final store = OrdersStore.instance;
    await store.load();
    if (mounted && store.error != null && store.page != null) {
      showApiError(context, store.error!);
    }
  }

  @override
  Widget build(BuildContext context) {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    return ListenableBuilder(
      listenable: OrdersStore.instance,
      builder: (context, _) {
        final store = OrdersStore.instance;
        final page = demo == DemoState.normal ? store.page : null;
        final failed = demo == DemoState.normal && page == null
            ? store.error
            : null;
        final loading =
            demo == DemoState.loading ||
            (demo == DemoState.normal && page == null && failed == null);
        final sales = page?.sales ?? const <Sale>[];
        final empty =
            demo == DemoState.empty ||
            (!loading && failed == null && sales.isEmpty);
        final tablet = isTablet(context);
        final shiftDate = page?.shiftDate ?? AppSession.instance.shiftDate;
        final shift = shiftDate == null
            ? 'Ca đang mở'
            : 'Ca ${dayMonth(shiftDate)}';

        final String subtitle;
        if (empty) {
          subtitle = '$shift, chưa có đơn';
        } else if (page == null) {
          subtitle = shift;
        } else {
          final s = page.summary;
          subtitle = tablet
              ? '$shift, ${s.ordersCount} đơn, doanh thu ${money(s.revenue)}'
              : '$shift, ${s.ordersCount} đơn';
        }

        final stats = loading
            ? const ShiftStatsGrid(
                items: ShiftStatsGrid.loadingItems,
                loading: true,
              )
            : page == null
            ? const ShiftStatsGrid(items: ShiftStatsGrid.emptyItems)
            : ShiftStatsGrid.of(page.summary);

        final highlight =
            store.highlightId ?? (sales.isEmpty ? null : sales.first.id);

        final Widget body;
        if (failed != null) {
          body = LoadErrorView(error: failed, onRetry: store.load);
        } else if (empty) {
          body = _EmptyBody(
            stats: stats,
            tablet: tablet,
            shift: shift,
            onRefresh: demo == DemoState.normal ? _refresh : null,
          );
        } else if (tablet) {
          body = _TabletBody(
            stats: stats,
            loading: loading,
            sales: sales,
            highlight: _selected ?? highlight,
            onOpen: _openOrder,
            onRefresh: _refresh,
          );
        } else {
          body = _PhoneBody(
            stats: stats,
            loading: loading,
            sales: sales,
            highlight: highlight,
            onOpen: _openOrder,
            onRefresh: _refresh,
          );
        }

        return AppPage(
          tab: NavTab.sell,
          title: 'Đơn trong ca',
          subtitle: subtitle,
          onBack: () => goBack(context, NavTab.sell.path),
          showPhoneNav: true,
          background: tablet ? AppColors.bg : Colors.white,
          tabletActions: [
            AppButton(
              label: 'Bán hàng',
              icon: AppIcons.plus,
              height: 44,
              fontSize: 14,
              padding: const EdgeInsets.symmetric(horizontal: 14),
              onPressed: () => context.go(NavTab.sell.path),
            ),
            const SizedBox(width: 10),
            const ShiftChip(),
            const SizedBox(width: 10),
            const StaffChip(),
          ],
          body: body,
        );
      },
    );
  }
}

// ------------------------------------------------------------------ điện thoại

class _PhoneBody extends StatelessWidget {
  const _PhoneBody({
    required this.stats,
    required this.loading,
    required this.sales,
    required this.highlight,
    required this.onOpen,
    required this.onRefresh,
  });

  final Widget stats;
  final bool loading;
  final List<Sale> sales;
  final int? highlight;
  final ValueChanged<Sale> onOpen;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) {
    if (loading) {
      return ListView(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 20),
        children: [
          stats,
          const SizedBox(height: 12),
          const ListSkeleton(),
          const SizedBox(height: 11.5),
          Text(
            _loadingNote,
            style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
          ),
        ],
      );
    }
    return RefreshIndicator(
      onRefresh: onRefresh,
      child: ListView.separated(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 20),
        itemCount: sales.length + 1,
        separatorBuilder: (_, _) => const SizedBox(height: 12),
        itemBuilder: (context, i) => i == 0
            ? stats
            : _OrderCard(
                sale: sales[i - 1],
                selected: sales[i - 1].id == highlight,
                onTap: () => onOpen(sales[i - 1]),
              ),
      ),
    );
  }
}

/// Thẻ đơn trên điện thoại: mã + nhãn, giờ / khách / số dòng + tổng tiền, cách trả.
class _OrderCard extends StatelessWidget {
  const _OrderCard({
    required this.sale,
    required this.selected,
    required this.onTap,
  });

  final Sale sale;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      selected: selected,
      color: selected ? OrderColors.selectedCardBg : Colors.white,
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
              OrderTags(sale, returnFirst: true),
            ],
          ),
          const SizedBox(height: 4.5),
          Row(
            children: [
              Expanded(
                child: Text(
                  '${time(sale.createdAt)}, ${sale.customerLabel}, ${sale.linesCount} dòng',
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
          Text(
            sale.paymentNote,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
          ),
        ],
      ),
    );
  }
}

// ------------------------------------------------------------------ tablet

class _TabletBody extends StatelessWidget {
  const _TabletBody({
    required this.stats,
    required this.loading,
    required this.sales,
    required this.highlight,
    required this.onOpen,
    required this.onRefresh,
  });

  final Widget stats;
  final bool loading;
  final List<Sale> sales;
  final int? highlight;
  final ValueChanged<Sale> onOpen;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) {
    final highlightRow = sales.indexWhere((o) => o.id == highlight);
    final content = SingleChildScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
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
          ] else
            LayoutBuilder(
              builder: (context, constraints) {
                // Tablet hẹp hơn khung Figma (ví dụ 1024 điểm): bỏ cột "Khách đưa"
                // (vẫn xem được trong chi tiết đơn) để mã đơn và giờ không bị cắt.
                final narrow = constraints.maxWidth < _narrowTableWidth;
                List<Widget> pick(List<Widget> cells) => narrow
                    ? [
                        for (var i = 0; i < cells.length; i++)
                          if (i != _paidColumn) cells[i],
                      ]
                    : cells;
                return AppTable(
                  columns: narrow ? _narrowColumns : _tableColumns,
                  rowHeight: 50,
                  highlightRow: highlightRow < 0 ? null : highlightRow,
                  onRowTap: (i) => onOpen(sales[i]),
                  rows: [for (final o in sales) pick(_row(o))],
                );
              },
            ),
        ],
      ),
    );
    return loading
        ? content
        : RefreshIndicator(onRefresh: onRefresh, child: content);
  }

  List<Widget> _row(Sale o) {
    const muted = AppColors.textSecondary;
    return [
      cellText(o.code, w: AppText.semibold, color: AppColors.primaryText),
      cellText(time(o.createdAt)),
      cellText(o.customerLabel, color: o.isRetail ? muted : AppColors.text),
      cellText('${o.linesCount}'),
      cellText(money(o.total), w: AppText.semibold),
      o.cashGiven > 0
          ? cellText(money(o.cashGiven))
          : cellText('–', color: muted),
      o.debt > 0 ? cellText(money(o.debt)) : cellText('–', color: muted),
      FittedBox(fit: BoxFit.scaleDown, child: OrderTags(o, gap: 4)),
    ];
  }
}

// ------------------------------------------------------------------ chưa có đơn

/// I03: ô số liệu và khung trống chiếm phần còn lại của màn.
class _EmptyBody extends StatelessWidget {
  const _EmptyBody({
    required this.stats,
    required this.tablet,
    required this.shift,
    required this.onRefresh,
  });

  final Widget stats;
  final bool tablet;
  final String shift;

  /// Kéo xuống để tải lại; `null` ở chế độ xem mẫu.
  final Future<void> Function()? onRefresh;

  @override
  Widget build(BuildContext context) {
    final view = CustomScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      slivers: [
        SliverPadding(
          padding: tablet
              ? const EdgeInsets.fromLTRB(20, 16, 20, 20)
              : const EdgeInsets.fromLTRB(16, 14, 16, 20),
          sliver: SliverFillRemaining(
            hasScrollBody: false,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                stats,
                SizedBox(height: tablet ? 14 : 12),
                Expanded(
                  child: AppCard(
                    child: _ShiftEmpty(
                      tablet: tablet,
                      message:
                          'Đơn bán trong ${shift.toLowerCase()} hiện ở đây ngay sau khi lưu.',
                    ),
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

/// Khung trống I03 theo đúng cỡ trong Figma (vòng 68/72, tiêu đề 18/19).
/// `EmptyState` dùng chung cố định vòng 64, tiêu đề 17 và ép chữ trong 360 điểm.
class _ShiftEmpty extends StatelessWidget {
  const _ShiftEmpty({required this.tablet, required this.message});

  final bool tablet;
  final String message;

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
              decoration: const BoxDecoration(
                color: AppColors.avatarBg,
                shape: BoxShape.circle,
              ),
              alignment: Alignment.center,
              child: AppIcon(
                AppIcons.receipt,
                size: tablet ? 32 : 30,
                color: AppColors.textLabel,
              ),
            ),
            SizedBox(height: tablet ? 16 : 15.5),
            Text(
              'Ca này chưa có đơn nào',
              textAlign: TextAlign.center,
              style: tablet
                  ? AppText.s(19, w: AppText.semibold, lh: 27.5)
                  : AppText.s(18, w: AppText.semibold, lh: 23.5),
            ),
            SizedBox(height: tablet ? 7.5 : 8),
            ConstrainedBox(
              constraints: BoxConstraints(maxWidth: tablet ? 520 : 280),
              child: Text(
                message,
                textAlign: TextAlign.center,
                style: tablet
                    ? AppText.s(15, c: AppColors.textSecondary, lh: 22.5)
                    : AppText.s(14.5, c: AppColors.textSecondary, lh: 22),
              ),
            ),
            const SizedBox(height: 18),
            AppButton(
              label: 'Bán hàng',
              icon: AppIcons.plus,
              onPressed: () => context.go(NavTab.sell.path),
            ),
          ],
        ),
      ),
    );
  }
}
