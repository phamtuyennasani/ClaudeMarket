import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/offline/outbox.dart';
import '../../data/order_draft.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/inputs.dart';
import '../../app/router_helpers.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../../widgets/offline_banner.dart' show kPendingPath;
import 'sell_api.dart';
import 'sell_data.dart';
import 'widgets/customer_picker.dart';
import 'widgets/lot_picker_sheet.dart';
import 'widgets/order_panel.dart';
import 'widgets/payment_form.dart';
import 'widgets/product_card.dart';
import 'widgets/saved_order_sheet.dart';
import 'widgets/sell_states.dart';
import 'widgets/view_order_bar.dart';

/// A02 Bán hàng: lưới sản phẩm còn hàng, ô tìm không dấu và đơn đang tạo.
///
/// - Điện thoại: thanh "Xem đơn" trên thanh điều hướng (mở màn "Đơn đang tạo").
/// - Tablet: cột phải "Đơn đang tạo" rộng 374.
///
/// Khung phụ: `?demo=loading` (H01), `empty` (đơn trống), `empty-stock` (I01),
/// `no-result` (I02), `offline` (A07), `saving` (H03, mở thanh toán đang lưu).
/// [showSaved] dùng cho `/ban-hang/da-luu` (A06): mở ngăn "Đã lưu đơn" trên màn này.
class SellScreen extends ConsumerStatefulWidget {
  const SellScreen({
    super.key,
    this.demo = DemoState.normal,
    this.emptyStock = false,
    this.showSaved = false,
  });

  final DemoState demo;
  final bool emptyStock;
  final bool showSaved;

  @override
  ConsumerState<SellScreen> createState() => _SellScreenState();
}

class _SellScreenState extends ConsumerState<SellScreen> {
  final _search = TextEditingController();

  /// Đơn đang hiện, danh mục và các số của phiên, đọc ở đầu [build]. Chế độ xem mẫu
  /// "đơn trống" hiện một đơn trống riêng, không đụng tới đơn thật.
  late OrderDraft _draft;
  late SellCatalog _data;
  late String _subtitle;
  late int _unread;

  bool get _demoEmptyDraft =>
      widget.demo == DemoState.empty || widget.emptyStock;
  bool get _offline => widget.demo == DemoState.offline;

  /// Chế độ xem mẫu ép trạng thái, không cần dữ liệu thật.
  bool get _forced => widget.demo == DemoState.loading || widget.emptyStock;

  bool get _loading =>
      widget.demo == DemoState.loading ||
      (!_forced && _data.products == null && _data.error == null);

  List<SellProduct> get _products =>
      widget.emptyStock ? const [] : (_data.products ?? const []);

  @override
  void initState() {
    super.initState();
    _applyDemo();
  }

  @override
  void didUpdateWidget(SellScreen old) {
    super.didUpdateWidget(old);
    // `/ban-hang` và `/ban-hang/da-luu` dùng chung một màn (cùng kiểu trang, không khóa),
    // nên lưu đơn xong màn này được dùng lại: phải tự tải lại danh mục và mở hộp "Đã lưu đơn".
    if (old.demo != widget.demo ||
        old.emptyStock != widget.emptyStock ||
        (widget.showSaved && !old.showSaved)) {
      _applyDemo();
    }
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  void _applyDemo() {
    if (widget.demo == DemoState.noResult) _search.text = kDemoNoResultQuery;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      if (!_forced) _load();
      if (widget.showSaved) _openSaved();
      if (widget.demo == DemoState.saving &&
          !ref.read(orderDraftProvider).isEmpty) {
        openPayment(context, demoSaving: true);
      }
    });
  }

  /// `GET /sell/products`. Đã có danh mục cũ mà tải lại lỗi thì giữ danh mục cũ và báo lỗi.
  Future<void> _load() async {
    final error = await ref.read(sellCatalogProvider.notifier).load();
    if (error != null &&
        mounted &&
        ref.read(sellCatalogProvider).products != null) {
      showApiError(context, error);
    }
  }

  /// A06: hộp "Đã lưu đơn". Vừa lưu thì hiện đơn máy chủ trả về; mở thẳng đường dẫn
  /// thì hiện đơn mới nhất của ca (`GET /sales`).
  Future<void> _openSaved() async {
    final openedAt = currentPath(context);
    var sale = ref.read(lastSavedSaleProvider.notifier).take();
    if (sale == null) {
      try {
        sale = await fetchLatestSale();
      } on Object catch (e) {
        if (!mounted || currentPath(context) != openedAt) return;
        showApiError(context, e);
        context.go('/ban-hang');
        return;
      }
      if (!mounted || currentPath(context) != openedAt) return;
      if (sale == null) {
        showToast(context, 'Ca này chưa có đơn nào.');
        context.go('/ban-hang');
        return;
      }
    }
    final action = await showSavedOrder(context, sale);
    if (!mounted || currentPath(context) != openedAt) return;
    if (action == SavedAction.viewOrder) {
      context.go(sale.isPending ? kPendingPath : '/don/${sale.id}');
    } else {
      context.go('/ban-hang');
    }
  }

  void _retry() {
    showToast(context, 'Đã có mạng lại');
    context.go('/ban-hang');
  }

  List<SellProduct> get _filtered {
    final q = foldVietnamese(_search.text.trim());
    if (q.isEmpty) return _products;
    return _products.where((p) => foldVietnamese(p.name).contains(q)).toList();
  }

  void _openProduct(SellProduct p) =>
      showLotPicker(context, productId: p.id, productName: p.name);

  void _editLine(int i) {
    final line = ref.read(orderDraftProvider).lines[i];
    showLotPicker(
      context,
      productId: line.productId,
      productName: line.productName,
      editIndex: i,
    );
  }

  void _removeLine(int i) =>
      ref.read(orderDraftProvider.notifier).removeLine(i);

  @override
  Widget build(BuildContext context) {
    _draft = _demoEmptyDraft
        ? const OrderDraft()
        : ref.watch(orderDraftProvider);
    _data = ref.watch(sellCatalogProvider);
    final stallName = ref.watch(sessionProvider.select((s) => s.stallName));
    final nextOrderNo = ref.watch(
      sessionProvider.select((s) => s.shift?.nextOrderNo),
    );
    // Đơn lưu trên máy lúc mất mạng chưa có số của máy chủ: đếm thêm để số đơn không đứng yên.
    final waiting = ref.watch(
      outboxProvider.select(
        (ops) => ops.where((o) => o.isSale && o.isOpen).length,
      ),
    );
    _subtitle = widget.demo == DemoState.loading
        ? stallName
        : sellSubtitle(
            stallName: stallName,
            nextOrderNo: nextOrderNo == null ? null : nextOrderNo + waiting,
          );
    _unread = ref.watch(sessionProvider.select((s) => s.unreadNotifications));
    return Adaptive(phone: _phone, tablet: _tablet);
  }

  Widget _phone(BuildContext context) {
    return AppPage(
      tab: NavTab.sell,
      title: 'Bán hàng',
      subtitle: _subtitle,
      background: AppColors.surface,
      phoneActions: [
        IconSquareButton(
          icon: AppIcons.history,
          tooltip: 'Đơn trong ca',
          onPressed: () => context.go('/don'),
        ),
        IconSquareButton(
          icon: AppIcons.bell,
          tooltip: 'Thông báo',
          badge: _unread,
          onPressed: () => context.go('/thong-bao'),
        ),
      ],
      body: Column(
        children: [
          if (_offline)
            OfflineBanner(
              message:
                  'Mất kết nối mạng. Vẫn bán được: đơn lưu trên máy, có mạng app tự gửi.',
              onRetry: _retry,
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
            child: SearchField(
              controller: _search,
              onChanged: (_) => setState(() {}),
            ),
          ),
          Expanded(child: _catalog(tablet: false)),
        ],
      ),
      phoneBottom: ViewOrderBar(
        draft: _draft,
        loading: _loading,
        emptyText: widget.emptyStock
            ? 'Đơn đang trống'
            : 'Đơn đang trống, bấm sản phẩm để thêm',
        onTap: () => context.push(
          '/ban-hang/don-dang-tao${_offline ? '?demo=offline' : ''}',
        ),
      ),
    );
  }

  Widget _tablet(BuildContext context) {
    return AppPage(
      tab: NavTab.sell,
      title: 'Bán hàng',
      subtitle: _subtitle,
      body: Column(
        children: [
          if (_offline)
            OfflineBanner(
              message:
                  'Mất kết nối mạng. Vẫn bán và thu nợ được: đơn, lần thu lưu trên máy, có mạng app tự gửi.',
              onRetry: _retry,
            ),
          Expanded(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Expanded(
                    child: Column(
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: SearchField(
                                controller: _search,
                                hint: 'Tìm sản phẩm, gõ không dấu cũng được',
                                onChanged: (_) => setState(() {}),
                              ),
                            ),
                            const SizedBox(width: 10),
                            AppButton(
                              label: 'Đơn trong ca',
                              icon: AppIcons.receipt,
                              variant: ButtonVariant.secondary,
                              onPressed: () => context.go('/don'),
                            ),
                          ],
                        ),
                        const SizedBox(height: 12),
                        Expanded(child: _catalog(tablet: true)),
                      ],
                    ),
                  ),
                  const SizedBox(width: 14),
                  SizedBox(
                    width: 374,
                    child: OrderPanel(
                      draft: _draft,
                      loading: _loading,
                      onCustomerTap: () => showCustomerPicker(context),
                      onLineTap: _editLine,
                      onLineDelete: _removeLine,
                      onPay: () => openPayment(context, offline: _offline),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  /// Lưới thẻ (tablet) hoặc danh sách dòng (điện thoại) sản phẩm, hay khung trạng thái
  /// (đang tải, chưa có hàng, không có kết quả).
  Widget _catalog({required bool tablet}) {
    final listPadding = tablet
        ? EdgeInsets.zero
        : const EdgeInsets.fromLTRB(16, 0, 16, 16);
    // Tablet: 2 cột thẻ 325 rộng như Figma, cao thêm một dòng nhà cung cấp; thẻ không rộng quá 340.
    const SliverGridDelegate grid = SliverGridDelegateWithMaxCrossAxisExtent(
      maxCrossAxisExtent: 340,
      crossAxisSpacing: 10,
      mainAxisSpacing: 10,
      mainAxisExtent: ProductCard.height,
    );
    final hintStyle = AppText.s(
      tablet ? 13 : 12.5,
      c: AppColors.textSecondary,
      lh: tablet ? 19 : 18,
    );

    if (_loading) {
      return CustomScrollView(
        physics: const NeverScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding: listPadding.copyWith(bottom: 0),
            sliver: tablet
                ? SliverGrid(
                    gridDelegate: grid,
                    delegate: SliverChildBuilderDelegate(
                      (context, i) => const ProductCardSkeleton(),
                      childCount: 9,
                    ),
                  )
                : ProductList(
                    itemCount: 8,
                    itemBuilder: (context, i) =>
                        ProductRowSkeleton(divider: i > 0),
                  ),
          ),
          SliverPadding(
            padding: EdgeInsets.fromLTRB(tablet ? 0 : 16, 11.5, 16, 0),
            sliver: SliverToBoxAdapter(
              child: Text(
                'Đang tải sản phẩm còn hàng của vựa.',
                style: hintStyle,
              ),
            ),
          ),
        ],
      );
    }

    final emptyPadding = tablet
        ? EdgeInsets.zero
        : const EdgeInsets.fromLTRB(16, 0, 16, 20);
    final error = _data.error;
    if (!_forced && _data.products == null && error != null) {
      return Padding(
        padding: emptyPadding,
        child: CardFrame(
          child: LoadErrorView(error: error, onRetry: _load),
        ),
      );
    }
    if (_products.isEmpty) {
      return Padding(
        padding: emptyPadding,
        child: EmptyCard(
          icon: AppIcons.package,
          title: 'Vựa chưa có hàng để bán',
          message:
              'Màn hình này chỉ hiện sản phẩm còn hàng. Khi thương lái gửi phiếu và vựa nhận hàng xong, '
              'sản phẩm sẽ hiện ở đây.',
          action: AppButton(
            label: 'Xem phiếu nhập hàng',
            icon: AppIcons.truck,
            onPressed: () => context.go('/nhan-hang'),
          ),
        ),
      );
    }

    final items = _filtered;
    if (items.isEmpty) {
      return Padding(
        padding: emptyPadding,
        child: EmptyCard(
          icon: AppIcons.search,
          title: 'Không thấy sản phẩm nào khớp “${_search.text.trim()}”',
          message:
              'Vựa không còn lô nào của sản phẩm này, hoặc tên gõ chưa đúng. '
              'Thử gõ ngắn hơn, không dấu cũng được.',
          action: AppButton(
            label: 'Xóa tìm kiếm',
            variant: ButtonVariant.secondary,
            onPressed: () => setState(_search.clear),
          ),
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding: listPadding,
            sliver: tablet
                ? SliverGrid(
                    gridDelegate: grid,
                    delegate: SliverChildBuilderDelegate(
                      (context, i) => ProductCard(
                        product: items[i],
                        inOrder: _draft.containsProduct(items[i].id),
                        onTap: () => _openProduct(items[i]),
                      ),
                      childCount: items.length,
                    ),
                  )
                : ProductList(
                    itemCount: items.length,
                    itemBuilder: (context, i) => ProductRow(
                      product: items[i],
                      divider: i > 0,
                      inOrder: _draft.containsProduct(items[i].id),
                      onTap: () => _openProduct(items[i]),
                    ),
                  ),
          ),
          if (tablet)
            SliverPadding(
              padding: const EdgeInsets.only(top: 11.5, bottom: 8),
              sliver: SliverToBoxAdapter(
                child: Text(
                  'Chỉ hiện sản phẩm còn hàng. Bấm một sản phẩm để chọn lô và số lượng.',
                  style: hintStyle,
                ),
              ),
            ),
        ],
      ),
    );
  }
}
