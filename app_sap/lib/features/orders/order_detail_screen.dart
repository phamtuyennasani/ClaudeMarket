import '../../widgets/product_photo.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/riverpod.dart';
import '../../core/theme.dart';
import '../../data/transfer_qr.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/modals.dart';
import '../../widgets/payment_proofs.dart';
import '../../widgets/transfer_qr.dart';
import 'orders_api.dart';
import 'orders_data.dart';
import 'return_offline.dart';
import 'widgets/order_bits.dart';
import '../../widgets/supplier_text.dart';
import '../../widgets/unpriced.dart';

/// Nút ở chân ngăn chi tiết đơn trên tablet (và chỗ bấm tên khách sỉ).
enum OrderSheetAction { edit, returnGoods, customer }

/// B02 trên tablet (B07 khi ca của đơn đã chốt): ngăn phải 520 nằm trên bảng B01. [sale] là dòng của bảng
/// (đủ cho tiêu đề); phần thân tải `GET /sales/{id}`, trừ khi [loaded] (vừa tải xong).
/// Trả về nút người dùng bấm để màn gọi điều hướng tiếp.
Future<OrderSheetAction?> showOrderSheet(
  BuildContext context,
  Sale sale, {
  bool loaded = false,
}) {
  if (!loaded) {
    context.providers.read(ordersProvider.notifier).loadDetail(sale.id);
  }
  return showSideSheet<OrderSheetAction>(
    context,
    title: 'Đơn ${sale.code}',
    subtitle: sale.soldNote,
    builder: (context) => Consumer(
      builder: (context, ref, _) {
        final orders = ref.watch(ordersProvider);
        final detail = orders.detail(sale.id);
        if (detail == null) {
          return SaleLoadView(
            error: orders.detailError(sale.id),
            padded: false,
            onRetry: () =>
                ref.read(ordersProvider.notifier).loadDetail(sale.id),
            onBack: () => Navigator.of(context).pop(),
          );
        }
        return OrderDetailBody(
          sale: detail,
          tablet: true,
          cachedAt: orders.detailCachedAt(sale.id),
          onCustomer: () =>
              Navigator.of(context).pop(OrderSheetAction.customer),
        );
      },
    ),
    footer: (context) => Consumer(
      builder: (context, ref, _) {
        final detail = ref.watch(
          ordersProvider.select((o) => o.detail(sale.id)),
        );
        // Bản giữ trên máy lúc mất mạng: sửa đơn cần máy chủ; trả hàng chỉ ghi được với
        // đơn không ghi nợ ([returnableOffline]).
        final cached = ref.watch(
          ordersProvider.select((o) => o.detailCachedAt(sale.id) != null),
        );
        final onReturn =
            detail != null &&
                detail.returnable &&
                (!cached || returnableOffline(detail))
            ? () => Navigator.of(context).pop(OrderSheetAction.returnGoods)
            : null;
        // B07: đơn của ca đã chốt không sửa được; còn hàng chưa trả thì vẫn ghi khách trả hàng.
        if ((detail ?? sale).shiftClosed) {
          return ModalFooter(
            stretch: true,
            actions: [
              AppButton(
                label: 'Đóng',
                variant: ButtonVariant.secondary,
                onPressed: () => Navigator.of(context).pop(),
              ),
              if (detail == null || detail.returnable)
                AppButton(
                  label: 'Khách trả hàng',
                  icon: AppIcons.undo,
                  onPressed: onReturn,
                ),
            ],
          );
        }
        return ModalFooter(
          stretch: true,
          actions: [
            AppButton(
              label: 'Khách trả hàng',
              icon: AppIcons.undo,
              variant: ButtonVariant.secondary,
              onPressed: onReturn,
            ),
            AppButton(
              label: 'Sửa đơn',
              icon: AppIcons.edit,
              onPressed: detail != null && detail.canEdit && !cached
                  ? () => Navigator.of(context).pop(OrderSheetAction.edit)
                  : null,
            ),
          ],
        );
      },
    ),
  );
}

/// B02 Chi tiết đơn trên điện thoại (màn con của `/don`), tải `GET /sales/{id}`.
/// Đơn của ca đã chốt (B07): ghi chú ở đầu, không có nút sửa; còn hàng chưa trả thì vẫn có nút
/// Khách trả hàng.
class OrderDetailScreen extends ConsumerStatefulWidget {
  const OrderDetailScreen({super.key, required this.id});

  /// `null` khi đường dẫn không phải id số.
  final int? id;

  @override
  ConsumerState<OrderDetailScreen> createState() => _OrderDetailScreenState();
}

class _OrderDetailScreenState extends ConsumerState<OrderDetailScreen> {
  @override
  void initState() {
    super.initState();
    final id = widget.id;
    if (id != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _load(id);
      });
    }
  }

  Future<void> _load(int id) =>
      ref.read(ordersProvider.notifier).loadDetail(id);

  void _back() => goBack(context, '/don');

  @override
  Widget build(BuildContext context) {
    final id = widget.id;
    if (id == null) {
      return AppPage(
        tab: NavTab.orders,
        title: 'Chi tiết đơn',
        onBack: _back,
        body: OrderNotFound(onBack: _back),
      );
    }
    final orders = ref.watch(ordersProvider);
    final sale = orders.detail(id);
    final cachedAt = orders.detailCachedAt(id);
    if (sale == null) {
      return AppPage(
        tab: NavTab.orders,
        title: 'Chi tiết đơn',
        onBack: _back,
        background: AppColors.surface,
        body: SaleLoadView(
          error: orders.detailError(id),
          onRetry: () => _load(id),
          onBack: () => context.go('/don'),
        ),
      );
    }
    return AppPage(
      tab: NavTab.orders,
      title: 'Đơn ${sale.code}',
      subtitle: sale.soldNote,
      onBack: _back,
      background: AppColors.surface,
      // B07: đơn của ca đã chốt chỉ còn nút trả hàng; đã trả hết thì không có thanh nút.
      phoneBottom: sale.shiftClosed && !sale.returnable
          ? null
          : PhoneActionBar(
              children: [
                AppButton(
                  label: 'Khách trả hàng',
                  variant: sale.shiftClosed
                      ? ButtonVariant.primary
                      : ButtonVariant.secondary,
                  onPressed:
                      sale.returnable &&
                          (cachedAt == null || returnableOffline(sale))
                      ? () => context.push('/don/${sale.id}/tra-hang')
                      : null,
                ),
                if (!sale.shiftClosed)
                  AppButton(
                    label: 'Sửa đơn',
                    onPressed: sale.canEdit && cachedAt == null
                        ? () => context.push('/don/${sale.id}/sua')
                        : null,
                  ),
              ],
            ),
      body: RefreshIndicator(
        onRefresh: () => _load(id),
        child: SingleChildScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 20),
          child: OrderDetailBody(
            sale: sale,
            tablet: false,
            cachedAt: cachedAt,
            onCustomer: () {
              final c = sale.customer;
              if (c != null) context.push('/khach/${c.id}');
            },
          ),
        ),
      ),
    );
  }
}

/// Nội dung chi tiết đơn, dùng chung cho màn điện thoại và ngăn phải tablet.
class OrderDetailBody extends StatelessWidget {
  const OrderDetailBody({
    super.key,
    required this.sale,
    required this.tablet,
    this.onCustomer,
    this.cachedAt,
  });

  final Sale sale;
  final bool tablet;

  /// Mất mạng: [sale] là bản giữ trên máy, tải lúc này.
  final DateTime? cachedAt;

  /// Bấm tên khách sỉ: sang sổ nợ của khách.
  final VoidCallback? onCustomer;

  @override
  Widget build(BuildContext context) {
    final gap = SizedBox(height: tablet ? 14 : 12);
    final onTap = sale.isRetail ? null : onCustomer;
    final closed = sale.shiftClosed;
    final at = cachedAt;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (at != null) ...[
          Callout(
            sale.returnable && returnableOffline(sale)
                ? 'Mất mạng: đây là bản lúc ${time(at)} ${dayMonth(at)} giữ trên máy. Sửa đơn cần có mạng; '
                      'khách trả hàng vẫn ghi được, có mạng app tự gửi.'
                : 'Mất mạng: đây là bản lúc ${time(at)} ${dayMonth(at)} giữ trên máy. Sửa đơn, ghi trả hàng cần có mạng.',
            tone: CalloutTone.warn,
          ),
          gap,
        ],
        if (sale.offlineDetail case final offline?) ...[
          Callout(offline, tone: CalloutTone.info),
          gap,
        ],
        // B07 điện thoại: ghi chú ca đã chốt ở đầu; tablet ở cuối như B02.
        if (closed && !tablet) ...[Callout(closedNote(sale)), gap],
        tablet
            ? Material(
                color: Colors.transparent,
                child: InkWell(
                  onTap: onTap,
                  borderRadius: BorderRadius.circular(AppRadius.md),
                  child: _CustomerRow(sale: sale, tappable: onTap != null),
                ),
              )
            : AppCard(
                padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
                onTap: onTap,
                child: _CustomerRow(sale: sale, tappable: onTap != null),
              ),
        if (sale.unpriced) ...[gap, UnpricedNote(count: sale.unpricedCount)],
        if (sale.lines.isNotEmpty) ...[
          gap,
          tablet ? _LinesTable(sale: sale) : _LinesCard(sale: sale),
        ],
        gap,
        SummaryBox(
          lines: [
            SummaryLine('Tổng tiền', money(sale.total), emphasis: true),
            // Ghi nợ hết (khách không đưa tiền) thì không có hình thức trả.
            if (sale.cashGiven > 0)
              SummaryLine('Hình thức trả', sale.method.label),
            SummaryLine(sale.paidByLabel, money(sale.cashGiven)),
            if (sale.change > 0) SummaryLine('Tiền thối', money(sale.change)),
            if (sale.oldDebtPaid > 0)
              SummaryLine('Trả nợ cũ', money(sale.oldDebtPaid)),
            if (!sale.isRetail)
              SummaryLine('Ghi nợ từ đơn này', money(sale.debt)),
            if (sale.returnedAmount > 0)
              SummaryLine('Khách đã trả hàng', money(sale.returnedAmount)),
          ],
        ),
        if (sale.note case final note? when note.isNotEmpty) ...[
          gap,
          Callout('Ghi chú: $note', tone: CalloutTone.info),
        ],
        if (sale.transfer case final transfer?) ...[
          gap,
          TransferStatusNote(
            status: transfer,
            target: TransferTarget.sale(sale.id),
            code: sale.code,
            subtitle: sale.customerLabel,
            canShowQr: at == null,
          ),
        ],
        // Đơn ghi nợ hết thì không có khoản nào để chứng minh.
        if (sale.proofs.isNotEmpty || (sale.cashGiven > 0 && at == null)) ...[
          gap,
          PaymentProofsBlock(
            target: TransferTarget.sale(sale.id),
            saved: sale.proofs,
            canAdd: at == null,
          ),
        ],
        if (sale.returns.isNotEmpty) ...[gap, _ReturnsList(sale: sale)],
        if (closed) ...[
          if (tablet) ...[gap, Callout(closedNote(sale))],
        ] else ...[
          gap,
          Callout(
            _ruleText(sale),
            tone: sale.canEdit ? CalloutTone.success : CalloutTone.warn,
          ),
        ],
      ],
    );
  }

  /// "Ca 07/12 đã chốt lúc 08/12 06:12 nên đơn này không sửa được. Khách trả hàng vẫn ghi được:
  /// hàng về đúng lô cũ, tiền tính vào ca đang mở."
  static String closedNote(Sale sale) {
    final shift = sale.shift;
    final at = shift?.closedAt;
    final when = at == null ? '' : ' lúc ${dayMonth(at)} ${time(at)}';
    final name = shift?.label ?? 'Ca của đơn này';
    return '$name đã chốt$when nên đơn này không sửa được. '
        '${sale.returnable ? 'Khách trả hàng vẫn ghi được: hàng về đúng lô cũ, tiền tính vào ca đang mở.' : 'Hàng của đơn đã trả hết.'}';
  }

  static String _ruleText(Sale sale) {
    if (sale.canEdit) {
      return 'Sửa được ${sale.isRetail ? '' : 'hàng và số tiền khách đã trả '}khi ca còn mở và đơn chưa có trả hàng. '
          'Không đổi khách, không xóa hết dòng.';
    }
    final more = sale.canReturn
        ? 'Vẫn ghi nhận thêm trả hàng được.'
        : 'Hàng của đơn đã trả hết.';
    if (sale.hasReturns) {
      return 'Đơn đã có trả hàng nên không sửa được nữa. $more';
    }
    return 'Ca của đơn này đã chốt nên không sửa được. Bán nhầm thì ghi khách trả hàng.';
  }
}

class _CustomerRow extends StatelessWidget {
  const _CustomerRow({required this.sale, required this.tappable});
  final Sale sale;

  /// Khách sỉ: bấm để xem sổ nợ, có mũi tên bên phải.
  final bool tappable;

  @override
  Widget build(BuildContext context) {
    final note = sale.customerNote;
    return Row(
      children: [
        Expanded(
          child: note == null
              ? Text(
                  sale.customerLabel,
                  style: AppText.s(15, w: AppText.semibold, lh: 19.5),
                )
              : TwoLineText(sale.customerLabel, note),
        ),
        const SizedBox(width: 10),
        OrderTags(sale, gap: 4),
        if (tappable) ...[
          const SizedBox(width: 6),
          AppIcon(AppIcons.right, size: 18, color: AppColors.textSecondary),
        ],
      ],
    );
  }
}

/// "Đã trả 2 bịch" dưới dòng hàng có trả.
Widget? _returnedNote(SaleLine l, {bool end = false}) => l.returnedQuantity > 0
    ? Text(
        'Đã trả ${qty(l.returnedQuantity)} ${l.unitName}',
        textAlign: end ? TextAlign.right : TextAlign.left,
        style: AppText.s(
          12.5,
          w: AppText.medium,
          c: OrderColors.returned,
          lh: 17,
        ),
      )
    : null;

/// Nhãn dưới tên món bán giá 0đ.
const _unpricedTag = Padding(
  padding: EdgeInsets.only(top: 4),
  child: UnpricedTag(fontSize: 12),
);

/// Dòng thêm dưới tên món trên điện thoại: chưa chốt giá, hoặc đã trả bao nhiêu.
Widget? _lineNote(SaleLine l) => l.unpriced ? _unpricedTag : _returnedNote(l);

/// Điện thoại: mỗi dòng hàng một hàng trong thẻ, tiền bên phải.
class _LinesCard extends StatelessWidget {
  const _LinesCard({required this.sale});
  final Sale sale;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      child: Column(
        children: [
          for (var i = 0; i < sale.lines.length; i++) ...[
            if (i > 0) const HDivider(),
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
              child: Row(
                children: [
                  Expanded(
                    child: ThumbRow(
                      name: sale.lines[i].productName,
                      url: sale.lines[i].imageUrl,
                      child: TwoLineText(
                        sale.lines[i].productName,
                        sale.lines[i].lotLabel,
                        supplier: sale.lines[i].supplierName,
                        below: _lineNote(sale.lines[i]),
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  TwoLineText(
                    money(sale.lines[i].amount),
                    '${sale.lines[i].qtyLabel} × ${money(sale.lines[i].unitPrice)}',
                    end: true,
                  ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

/// Tablet: bảng Sản phẩm và lô / Số lượng / Giá / Thành tiền, viền #EDF1EF bo 12.
class _LinesTable extends StatelessWidget {
  const _LinesTable({required this.sale});
  final Sale sale;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.lg),
      ),
      foregroundDecoration: cardBorder(
        radius: AppRadius.lg,
        color: AppColors.divider,
      ),
      clipBehavior: Clip.antiAlias,
      child: AppTable(
        bordered: false,
        rowHeight: 67,
        attentionRows: {
          for (var i = 0; i < sale.lines.length; i++)
            if (sale.lines[i].unpriced) i,
        },
        columns: const [
          TableCol('Sản phẩm và lô', flex: 1810),
          TableCol('Số lượng', flex: 830, align: TextAlign.right),
          TableCol('Giá', flex: 1010, align: TextAlign.right),
          TableCol('Thành tiền', flex: 1095, align: TextAlign.right),
        ],
        rows: [
          for (final l in sale.lines)
            [
              ThumbRow(
                name: l.productName,
                url: l.imageUrl,
                child: TwoLineText(
                  l.productName,
                  l.lotLabel,
                  supplier: l.supplierName,
                  below: l.unpriced ? _unpricedTag : null,
                ),
              ),
              Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [cellText(l.qtyLabel), ?_returnedNote(l, end: true)],
              ),
              cellText(money(l.unitPrice)),
              cellText(money(l.amount), w: AppText.semibold),
            ],
        ],
      ),
    );
  }
}

/// Các lần khách trả hàng của đơn: giờ, giá trị, phần trừ nợ, tiền trả lại, hàng trả, ghi chú.
class _ReturnsList extends StatelessWidget {
  const _ReturnsList({required this.sale});
  final Sale sale;

  @override
  Widget build(BuildContext context) {
    final names = {for (final l in sale.lines) l.id: l};
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle('Khách trả hàng', size: 15.5),
        const SizedBox(height: 8),
        for (var i = 0; i < sale.returns.length; i++) ...[
          if (i > 0) const SizedBox(height: 8),
          _ReturnCard(ret: sale.returns[i], lines: names),
        ],
      ],
    );
  }
}

class _ReturnCard extends StatelessWidget {
  const _ReturnCard({required this.ret, required this.lines});
  final SaleReturn ret;
  final Map<int, SaleLine> lines;

  @override
  Widget build(BuildContext context) {
    final moneyNotes = <String>[
      if (ret.debtOffset > 0) 'trừ nợ ${money(ret.debtOffset)}',
      if (ret.cashRefund > 0) 'trả lại ${money(ret.cashRefund)} tiền mặt',
    ];
    final goods = [
      for (final l in ret.lines)
        if (lines[l.saleLineId] case final line?)
          '${productLabel(line.productName, line.supplierName)} ${qty(l.quantity)} ${line.unitName}',
    ];
    return Container(
      padding: const EdgeInsets.fromLTRB(14, 11, 14, 12),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: AppColors.divider),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  'Lúc ${time(ret.createdAt)} ${dayMonth(ret.createdAt)}',
                  style: AppText.s(14, w: AppText.medium, lh: 20),
                ),
              ),
              Text(
                money(ret.total),
                style: AppText.s(15, w: AppText.semibold, lh: 22),
              ),
            ],
          ),
          if (goods.isNotEmpty)
            Text(
              goods.join(', '),
              style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
            ),
          if (moneyNotes.isNotEmpty)
            Text(
              moneyNotes.join(', '),
              style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
            ),
          if (ret.note case final note? when note.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text('Ghi chú: $note', style: AppText.s(13.5, lh: 19.5)),
            ),
        ],
      ),
    );
  }
}
