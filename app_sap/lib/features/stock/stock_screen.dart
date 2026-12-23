import '../../widgets/product_photo.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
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
import '../receive/widgets/receive_widgets.dart';
import 'lot_detail.dart';
import 'stock_api.dart';
import 'stock_data.dart';
import 'widgets/stat_strip.dart';
import '../../widgets/supplier_text.dart';

/// D01 Tồn kho của vựa (`GET /stock`). Kèm I05 (`?demo=empty`) và khung đang tải (`?demo=loading`).
///
/// [openLotId]: mở thẳng `/ton-kho/:lotId` trên tablet thì hiện ngăn chi tiết lô (D02).
class StockScreen extends ConsumerStatefulWidget {
  const StockScreen({super.key, this.openLotId});
  final String? openLotId;

  @override
  ConsumerState<StockScreen> createState() => _StockScreenState();
}

class _StockScreenState extends ConsumerState<StockScreen> {
  /// Sản phẩm đang mở danh sách lô. Mặc định mở sản phẩm đầu tiên như Figma.
  Set<int>? _expanded;

  @override
  void initState() {
    super.initState();
    final id = widget.openLotId;
    if (id != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) async {
        if (!mounted) return;
        final openedAt = currentPath(context);
        await showLotSheet(context, id);
        if (mounted && currentPath(context) == openedAt) {
          goBack(context, '/ton-kho');
        }
      });
    }
  }

  Future<void> _load() => ref.read(stockProvider.notifier).load();

  void _toggle(int productId) => setState(() {
    final s = _expanded!;
    s.contains(productId) ? s.remove(productId) : s.add(productId);
  });

  void _openLot(int lotId) {
    if (isTablet(context)) {
      showLotSheet(context, '$lotId');
    } else {
      context.push('/ton-kho/$lotId');
    }
  }

  @override
  Widget build(BuildContext context) {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    final tablet = isTablet(context);
    final empty = demo == DemoState.empty;
    final stock = ref.watch(stockProvider);
    final data = stock.data;
    final error = stock.error;
    final products = empty
        ? const <StockProduct>[]
        : data?.products ?? const <StockProduct>[];
    final summary = empty
        ? StockSummary.empty
        : data?.summary ?? StockSummary.empty;
    if (products.isNotEmpty) _expanded ??= {products.first.id};
    final loading =
        demo == DemoState.loading || (!empty && data == null && error == null);
    final h = tablet ? 20.0 : 16.0;
    final gap = SizedBox(height: tablet ? 14 : 10);
    final strip = _summaryStrip(summary, tablet, loading);

    Widget body;
    if (loading) {
      body = ListView(
        padding: EdgeInsets.fromLTRB(h, tablet ? 16 : 14, h, 20),
        children: [
          strip,
          for (var i = 0; i < 5; i++) ...[
            gap,
            SkeletonListCard(lines: i == 0 ? 2 : 1),
          ],
        ],
      );
    } else if (error != null && !empty && data == null) {
      body = LoadErrorView(
        error: error,
        onRetry: ref.read(stockProvider.notifier).retry,
      );
    } else if (products.isEmpty) {
      final padding = EdgeInsets.fromLTRB(h, tablet ? 16 : 14, h, 20);
      body = LayoutBuilder(
        builder: (context, c) => RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: padding,
            children: [
              SizedBox(
                height: (c.maxHeight - padding.vertical).clamp(
                  0,
                  double.infinity,
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    strip,
                    gap,
                    Expanded(
                      child: EmptyCardState(
                        icon: AppIcons.package,
                        title: 'Vựa chưa có lô nào còn hàng',
                        message:
                            'Tồn kho tăng khi vựa nhận hàng theo phiếu của thương lái, và giảm theo từng đơn bán.',
                        action: AppButton(
                          label: 'Xem phiếu nhập hàng',
                          icon: AppIcons.truck,
                          variant: ButtonVariant.secondary,
                          onPressed: () => context.go('/nhan-hang'),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      );
    } else if (tablet) {
      body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(h, 16, h, 20),
          children: [strip, gap, _tabletTable(products)],
        ),
      );
    } else {
      body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(h, 14, h, 16),
          children: [
            strip,
            for (final p in products) ...[gap, _phoneGroup(p)],
          ],
        ),
      );
    }

    final stallName = ref.watch(sessionProvider.select((s) => s.stallName));
    return AppPage(
      tab: NavTab.stock,
      title: 'Tồn kho',
      subtitle: 'Số trên sổ của $stallName, cập nhật sau mỗi đơn',
      background: tablet ? AppColors.bg : AppColors.surface,
      phoneActions: [
        IconSquareButton(
          icon: AppIcons.bell,
          badge: ref.watch(
            sessionProvider.select((s) => s.unreadNotifications),
          ),
          tooltip: 'Thông báo',
          onPressed: () => context.go('/thong-bao'),
        ),
      ],
      body: body,
    );
  }

  Widget _summaryStrip(StockSummary s, bool tablet, bool loading) {
    final aging = s.agingLots
        .map(
          (l) =>
              '${l.productName}${tablet ? ' nhận' : ''} ${dayMonth(l.receivedAt)}',
        )
        .join(', ');
    return StatStrip(
      size: tablet ? StatStripSize.large : StatStripSize.compact,
      loading: loading,
      items: [
        StatStripItem(
          'Lô còn hàng',
          '${s.lotsCount} lô',
          caption: '${s.productsCount} sản phẩm',
        ),
        StatStripItem(
          tablet ? 'Lô tồn quá 2 ngày' : 'Tồn quá 2 ngày',
          '${s.agingLotsCount} lô',
          caption: s.agingLotsCount == 0
              ? 'không có'
              : s.agingLotsCount > s.agingLots.length
              ? '$aging...'
              : aging,
        ),
        StatStripItem(
          tablet ? 'Lô chưa có giá bán mặc định' : 'Chưa có giá bán',
          '${s.noPriceLotsCount} lô',
          caption: s.lotsCount == 0
              ? 'không có'
              : tablet
              ? 'phải nhập giá tay khi bán'
              : null,
        ),
      ],
    );
  }

  // ---------------------------------------------------------------- Điện thoại

  Widget _phoneGroup(StockProduct p) {
    final open = _expanded!.contains(p.id);
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          InkWell(
            onTap: () => _toggle(p.id),
            child: Padding(
              padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
              child: Row(
                children: [
                  AppIcon(open ? AppIcons.down : AppIcons.right, size: 18),
                  const SizedBox(width: 10),
                  ProductThumb(name: p.name, url: p.imageUrl, radius: 9),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Text(
                              p.name,
                              style: AppText.s(16, w: AppText.semibold, lh: 23),
                            ),
                            const SizedBox(width: 8),
                            Text(
                              '${p.lots.length} lô',
                              style: AppText.s(
                                12.5,
                                c: AppColors.textSecondary,
                                lh: 18,
                              ),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Text(
                                productQtyText(p),
                                textAlign: TextAlign.right,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: AppText.s(
                                  14,
                                  w: AppText.semibold,
                                  lh: 20.5,
                                ),
                              ),
                            ),
                          ],
                        ),
                        SupplierText.all(p.supplierNames),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
          if (open)
            for (final l in p.lots) _phoneLotRow(l),
        ],
      ),
    );
  }

  /// Một lô gọn trong ba dòng:
  /// Lô nhận 05/12 [Tồn 4 ngày]            4 thùng >
  /// Nhà cung cấp: Vườn rau Đà Lạt
  /// Giá bán 340.000đ   Giá cho lái 295.000đ
  Widget _phoneLotRow(StockLot l) {
    final sub = AppText.s(12.5, c: AppColors.textSecondary, lh: 18);
    return Material(
      color: AppColors.subtle,
      child: InkWell(
        onTap: () => _openLot(l.id),
        child: Container(
          decoration: BoxDecoration(
            border: Border(top: BorderSide(color: AppColors.divider)),
          ),
          padding: const EdgeInsets.fromLTRB(14, 11, 10, 11),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  // Chữ to hoặc số còn dài thì nhãn số ngày tồn xuống dòng, không tràn.
                  Expanded(
                    child: Wrap(
                      spacing: 8,
                      runSpacing: 4,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        Text(
                          lotRowTitle(l),
                          style: AppText.s(15, w: AppText.semibold, lh: 22),
                        ),
                        if (l.isAging)
                          StatusTag(
                            'Tồn ${l.ageDays} ngày',
                            tone: TagTone.warn,
                            fontSize: 12,
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 8),
                  Text(
                    lotUnits(l, l.remainingUnits),
                    style: AppText.s(15, w: AppText.semibold, lh: 22),
                  ),
                  const SizedBox(width: 4),
                  AppIcon(
                    AppIcons.right,
                    size: 16,
                    color: AppColors.textSecondary,
                  ),
                ],
              ),
              const SizedBox(height: 3),
              if (lotSupplierText(l) case final supplier?)
                Text(
                  supplier,
                  key: ValueKey('lot-supplier-${l.id}'),
                  style: sub,
                ),
              Wrap(
                spacing: 16,
                children: [
                  _phonePrice(
                    'Giá bán',
                    l.defaultSalePrice,
                    'Chưa có giá bán',
                    sub,
                  ),
                  _phonePrice(
                    'Giá cho lái',
                    l.baoPrice,
                    'Chưa có giá cho lái',
                    sub,
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// "Giá bán 340.000đ": nhãn xám, số đậm hơn để lướt mắt thấy ngay.
  Widget _phonePrice(String label, int? price, String none, TextStyle style) {
    if (price == null) return Text(none, style: style);
    return Text.rich(
      TextSpan(
        text: '$label ',
        children: [
          TextSpan(
            text: money(price),
            style: AppText.s(12.5, w: AppText.medium, lh: 18),
          ),
        ],
      ),
      style: style,
    );
  }

  // ---------------------------------------------------------------- Tablet

  Widget _tabletTable(List<StockProduct> products) {
    final cell = AppText.s(15, lh: 22);
    final rows = <FlexTableRow>[];
    for (final p in products) {
      final open = _expanded!.contains(p.id);
      rows.add(
        FlexTableRow(
          minHeight: 67,
          onTap: () => _toggle(p.id),
          cells: [
            Row(
              children: [
                AppIcon(open ? AppIcons.down : AppIcons.right, size: 18),
                const SizedBox(width: 10),
                ProductThumb(name: p.name, url: p.imageUrl, radius: 9),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Flexible(
                            child: Text(
                              p.name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppText.s(16, w: AppText.semibold, lh: 23),
                            ),
                          ),
                          const SizedBox(width: 8),
                          Text(
                            '${p.lots.length} lô',
                            style: AppText.s(
                              13,
                              c: AppColors.textSecondary,
                              lh: 19,
                            ),
                          ),
                        ],
                      ),
                      SupplierText.all(p.supplierNames, size: 13, lh: 18),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox.shrink(),
            Text(
              productQtyText(p),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: AppText.s(15, w: AppText.semibold, lh: 22),
            ),
            const SizedBox.shrink(),
            const SizedBox.shrink(),
            const SizedBox.shrink(),
          ],
        ),
      );
      if (!open) continue;
      for (final l in p.lots) {
        rows.add(
          FlexTableRow(
            minHeight: 67,
            color: AppColors.subtle,
            onTap: () => _openLot(l.id),
            cells: [
              Padding(
                padding: const EdgeInsets.only(left: 26),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      lotRowTitle(l),
                      style: AppText.s(
                        15,
                        w: AppText.semibold,
                        c: AppColors.primaryText,
                        lh: 22,
                      ),
                    ),
                    // Tiêu đề cột đã ghi "nhà cung cấp" nên chỉ cần tên, vừa một dòng.
                    if (l.supplierName case final supplier?)
                      Text(
                        supplier,
                        key: ValueKey('lot-supplier-${l.id}'),
                        style: AppText.s(
                          13,
                          c: AppColors.textSecondary,
                          lh: 18,
                        ),
                      ),
                  ],
                ),
              ),
              Wrap(
                spacing: 8,
                runSpacing: 4,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Text(date(l.receivedAt), style: cell),
                  if (l.isAging)
                    StatusTag('Tồn ${l.ageDays} ngày', tone: TagTone.warn),
                ],
              ),
              Text(lotUnits(l, l.remainingUnits), style: cell),
              Text(
                l.defaultSalePrice == null
                    ? 'Chưa có'
                    : money(l.defaultSalePrice!),
                style: cell,
              ),
              Text(
                l.baoPrice == null ? 'Chưa có' : money(l.baoPrice!),
                style: cell,
              ),
              AppButton(
                label: 'Đổi giá',
                variant: ButtonVariant.secondary,
                height: 40,
                fontSize: 14,
                padding: const EdgeInsets.symmetric(horizontal: 14),
                onPressed: () => _openLot(l.id),
              ),
            ],
          ),
        );
      }
    }
    return FlexTable(
      columns: const [
        TableCol('Sản phẩm, lô, nhà cung cấp', flex: 473),
        TableCol('Ngày nhận', flex: 483),
        TableCol('Còn lại', flex: 352),
        TableCol('Giá bán mặc định', flex: 303),
        TableCol('Giá cho lái', flex: 226),
        TableCol('', flex: 256),
      ],
      rows: rows,
    );
  }
}
