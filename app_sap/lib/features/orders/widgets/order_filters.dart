import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/format.dart';
import '../../../core/riverpod.dart';
import '../../../core/theme.dart';
import '../../../data/period.dart';
import '../../../data/session.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/filters.dart';
import '../../../widgets/inputs.dart';
import '../../../widgets/modals.dart';
import '../orders_api.dart';

/// Ghi chú chung của các hộp lọc đơn.
const closedShiftNote =
    'Đơn của ca đã chốt chỉ xem, không sửa và không ghi trả hàng.';

/// Nhãn nút thời gian trên thanh lọc tablet: "Ca 08/12, đang mở",
/// "7 ngày, 02/12 đến 08/12", "Tháng 11/2026". [info] là khoảng máy chủ trả về.
/// [openShiftDate] là ngày của ca đang mở ([Session.shiftDate]).
String tabletPeriodLabel(
  Period p,
  PeriodInfo? info, {
  required DateTime? openShiftDate,
}) {
  return switch (p.kind) {
    PeriodKind.current => p.label(openShiftDate: openShiftDate),
    PeriodKind.shift => 'Ca ${dayMonth(p.date!)}, đã chốt',
    PeriodKind.days7 || PeriodKind.days30 =>
      info == null || info.isShift
          ? '${p.label()} gần nhất'
          : '${p.label()}, ${rangeLabel(info.from, info.to)}',
    _ => p.label(),
  };
}

/// Nhãn nút thời gian trên điện thoại: "Ca 08/12, đang mở", "7 ngày", "Ca 07/12".
String phonePeriodLabel(Period p, {required DateTime? openShiftDate}) =>
    p.kind == PeriodKind.shift
    ? 'Ca ${dayMonth(p.date!)}'
    : p.label(openShiftDate: openShiftDate, shortMonth: true);

CustomerFilter _filterOf(CustomerPick p) => switch (p.key) {
  'all' => const CustomerFilter.all(),
  'retail' => const CustomerFilter.retail(),
  'wholesale' => const CustomerFilter.wholesale(),
  _ => CustomerFilter.one(p.customer!),
};

String _keyOf(CustomerFilter f) => switch (f.kind) {
  CustomerFilterKind.all => 'all',
  CustomerFilterKind.retail => 'retail',
  CustomerFilterKind.wholesale => 'wholesale',
  CustomerFilterKind.one => '${f.customer!.id}',
};

// ------------------------------------------------------------------ tablet

/// Thanh lọc của tablet (B01, B06, I09): hàng trên là ô tìm mã đơn, nút thời gian,
/// nút khách; hàng dưới là hai thanh chọn "Thanh toán" (cách trả) và "Hình thức"
/// (tiền mặt, chuyển khoản), thiếu chỗ thì thanh thứ hai xuống dòng.
class OrderFilterBar extends ConsumerStatefulWidget {
  const OrderFilterBar({
    super.key,
    required this.query,
    required this.info,
    required this.onChanged,
  });

  final SalesQuery query;
  final PeriodInfo? info;
  final ValueChanged<SalesQuery> onChanged;

  @override
  ConsumerState<OrderFilterBar> createState() => _OrderFilterBarState();
}

class _OrderFilterBarState extends ConsumerState<OrderFilterBar> {
  late final _code = TextEditingController(text: widget.query.code);
  Timer? _debounce;

  @override
  void didUpdateWidget(OrderFilterBar old) {
    super.didUpdateWidget(old);
    // "Xóa bộ lọc" xóa cả mã đang gõ.
    if (widget.query.code != _code.text && _debounce?.isActive != true) {
      _code.text = widget.query.code;
    }
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _code.dispose();
    super.dispose();
  }

  void _typed(String v) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      widget.onChanged(widget.query.copyWith(code: v));
    });
  }

  Future<void> _pickPeriod() async {
    final p = await showPeriodDialog(context, widget.query.period);
    if (p != null) widget.onChanged(widget.query.copyWith(period: p));
  }

  Future<void> _pickCustomer(BuildContext anchor) async {
    final pick = await showAnchoredPanel<CustomerPick>(
      anchor,
      width: 320,
      maxHeight: 460,
      builder: (context) => Padding(
        padding: const EdgeInsets.all(8),
        child: CustomerPickList(
          includeAll: true,
          shrinkWrap: true,
          selected: {_keyOf(widget.query.customer)},
          onTap: (p) => Navigator.of(context).pop(p),
        ),
      ),
    );
    if (pick != null) {
      widget.onChanged(widget.query.copyWith(customer: _filterOf(pick)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final q = widget.query;
    final search = SearchField(
      hint: 'Tìm mã đơn',
      controller: _code,
      onChanged: _typed,
    );
    final period = FilterButton(
      icon: AppIcons.calendar,
      label: tabletPeriodLabel(
        q.period,
        widget.info,
        openShiftDate: ref.watch(sessionProvider.select((s) => s.shiftDate)),
      ),
      active: q.period.kind != PeriodKind.current,
      maxLabelWidth: 210,
      onTap: _pickPeriod,
    );
    final customer = Builder(
      builder: (anchor) => FilterButton(
        icon: AppIcons.users,
        label: q.customer.isAll ? 'Khách: tất cả' : q.customer.label,
        active: !q.customer.isAll,
        maxLabelWidth: 160,
        onTap: () => _pickCustomer(anchor),
      ),
    );
    final payment = SegmentedTabs<SalePayment?>(
      fill: false,
      options: const [null, ...SalePayment.values],
      selected: q.payment,
      labelOf: (p) => p?.label ?? 'Tất cả',
      onChanged: (p) => widget.onChanged(q.copyWith(payment: () => p)),
    );
    final method = SegmentedTabs<SalePaymentMethod?>(
      fill: false,
      options: const [null, ...SalePaymentMethod.values],
      selected: q.method,
      labelOf: (m) => m?.label ?? 'Tất cả',
      onChanged: (m) => widget.onChanged(q.copyWith(method: () => m)),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Expanded(child: search),
            const SizedBox(width: 10),
            period,
            const SizedBox(width: 10),
            customer,
          ],
        ),
        const SizedBox(height: 10),
        Wrap(
          spacing: 34,
          runSpacing: 10,
          children: [
            _LabeledSegment(label: 'Thanh toán', child: payment),
            _LabeledSegment(label: 'Hình thức', child: method),
          ],
        ),
      ],
    );
  }
}

/// Nhãn "Thanh toán", "Hình thức" đứng trước thanh chọn trên thanh lọc tablet.
class _LabeledSegment extends StatelessWidget {
  const _LabeledSegment({required this.label, required this.child});

  final String label;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          label,
          style: AppText.s(
            14,
            w: AppText.medium,
            c: AppColors.textLabel,
            lh: 20.5,
          ),
        ),
        const SizedBox(width: 10),
        child,
      ],
    );
  }
}

/// B05 tablet "Chọn thời gian": ca gần nhất, 7 và 30 ngày (kèm số đơn, doanh thu),
/// hoặc gõ khoảng ngày. Trả về khoảng đã chọn, `null` khi hủy.
Future<Period?> showPeriodDialog(BuildContext context, Period current) {
  unawaited(context.providers.read(periodOptionsProvider.notifier).load());
  final pending = ValueNotifier<Period>(current);
  return showAppModal<Period>(
    context,
    title: 'Chọn thời gian',
    subtitle: 'Xem đơn của ca đang mở, ca đã chốt hoặc một khoảng ngày',
    tabletWidth: 620,
    builder: (context) => DisposeOnUnmount(
      notifiers: [pending],
      child: Consumer(
        builder: (context, ref, _) {
          final periods = ref.watch(periodOptionsProvider);
          return ValueListenableBuilder(
            valueListenable: pending,
            builder: (context, value, _) => _PeriodDialogBody(
              options: periods.options,
              failed: periods.failed,
              value: value,
              onChanged: (p) => pending.value = p,
            ),
          );
        },
      ),
    ),
    footer: (context) => ModalFooter(
      actions: [
        AppButton(
          label: 'Hủy',
          variant: ButtonVariant.secondary,
          onPressed: () => Navigator.of(context).pop(),
        ),
        AppButton(
          label: 'Áp dụng',
          icon: AppIcons.check,
          onPressed: () => Navigator.of(context).pop(pending.value),
        ),
      ],
    ),
  );
}

class _PeriodDialogBody extends StatelessWidget {
  const _PeriodDialogBody({
    required this.options,
    required this.failed,
    required this.value,
    required this.onChanged,
  });

  final PeriodOptions? options;
  final bool failed;
  final Period value;
  final ValueChanged<Period> onChanged;

  @override
  Widget build(BuildContext context) {
    final o = options;
    final cards = <Widget>[];
    if (o == null) {
      cards.add(
        failed
            ? const Callout(
                'Chưa tải được danh sách ca. Vẫn chọn được 7 ngày, 30 ngày hoặc gõ khoảng ngày.',
                tone: CalloutTone.warn,
              )
            : const Padding(
                padding: EdgeInsets.symmetric(vertical: 20),
                child: Center(child: AppSpinner()),
              ),
      );
      if (failed) {
        for (final p in const [Period.days7(), Period.days30()]) {
          cards.add(
            _PeriodCard(
              title: '${p.label()} gần nhất',
              note: 'Tính cả hôm nay',
              selected: value == p,
              onTap: () => onChanged(p),
            ),
          );
        }
      }
    } else {
      for (final s in o.shifts) {
        cards.add(
          _PeriodCard(
            title: 'Ca ${dayMonth(s.workDate)}',
            openTag: s.isOpen,
            note: s.note,
            count: '${number(s.ordersCount)} đơn',
            amount: money(s.revenue),
            selected: value == s.period,
            onTap: () => onChanged(s.period),
          ),
        );
      }
      for (final p in o.presets) {
        if (p.period.kind == PeriodKind.month) continue;
        cards.add(
          _PeriodCard(
            title: p.title,
            note: p.caption,
            count: '${number(p.ordersCount)} đơn',
            amount: money(p.revenue),
            selected: value == p.period,
            onTap: () => onChanged(p.period),
          ),
        );
      }
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (var i = 0; i < cards.length; i++) ...[
          if (i > 0) const SizedBox(height: 8),
          cards[i],
        ],
        const SizedBox(height: 16),
        // Chọn một ca hay 7, 30 ngày thì hai ô ngày tự xóa; gõ xong khoảng ngày
        // thì các thẻ bên trên bỏ chọn, ô vẫn giữ chữ đang gõ.
        DateRangeFields(
          initial: value.kind == PeriodKind.range ? value : null,
          fromLabel: 'Hoặc chọn từ ngày',
          onChanged: onChanged,
        ),
        const SizedBox(height: 16),
        const Callout(closedShiftNote),
      ],
    );
  }
}

/// Một lựa chọn trong hộp "Chọn thời gian": chấm tròn, tên, ghi chú, số đơn, doanh thu.
class _PeriodCard extends StatelessWidget {
  const _PeriodCard({
    required this.title,
    required this.note,
    required this.selected,
    required this.onTap,
    this.openTag = false,
    this.count,
    this.amount,
  });

  final String title;
  final String note;
  final bool openTag;
  final String? count;
  final String? amount;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? AppColors.primaryTint : AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        side: BorderSide(
          color: selected ? AppColors.primary : AppColors.border,
        ),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(14, 11, 18, 11),
          child: Row(
            children: [
              AppRadio(selected: selected),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: Text(
                            title,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppText.s(15, w: AppText.semibold, lh: 21),
                          ),
                        ),
                        if (openTag) ...[
                          const SizedBox(width: 10),
                          const StatusTag('Đang mở', dot: true, fontSize: 12),
                        ],
                      ],
                    ),
                    Text(
                      note,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
                    ),
                  ],
                ),
              ),
              if (count != null) ...[
                const SizedBox(width: 12),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text(
                      count!,
                      style: AppText.s(15, w: AppText.semibold, lh: 21),
                    ),
                    if (amount != null)
                      Text(
                        amount!,
                        style: AppText.s(
                          13,
                          c: AppColors.textSecondary,
                          lh: 19,
                        ),
                      ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ điện thoại

/// Hàng nút lọc của điện thoại (B01, B06, I09): thời gian, khách, thanh toán
/// (nút thứ ba ghi cả cách trả và hình thức trả đang lọc). Bấm nút nào cũng mở ngăn "Lọc đơn".
class OrderFilterChips extends ConsumerWidget {
  const OrderFilterChips({
    super.key,
    required this.query,
    required this.onOpen,
  });

  final SalesQuery query;
  final VoidCallback onOpen;

  /// "Trả đủ", "Tiền mặt", "Trả đủ, tiền mặt"; `null` khi không lọc.
  static String? _paymentLabel(SalesQuery q) {
    final p = q.payment?.label;
    final m = q.method?.label;
    if (p == null) return m;
    return m == null ? p : '$p, ${m.toLowerCase()}';
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final q = query;
    final pay = _paymentLabel(q);
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.symmetric(horizontal: 16),
      child: Row(
        children: [
          FilterButton(
            compact: true,
            icon: AppIcons.calendar,
            label: phonePeriodLabel(
              q.period,
              openShiftDate: ref.watch(
                sessionProvider.select((s) => s.shiftDate),
              ),
            ),
            active: q.period.kind != PeriodKind.current,
            onTap: onOpen,
          ),
          const SizedBox(width: 8),
          FilterButton(
            compact: true,
            icon: AppIcons.users,
            label: q.customer.isAll ? 'Khách' : q.customer.label,
            active: !q.customer.isAll,
            maxLabelWidth: 180,
            onTap: onOpen,
          ),
          const SizedBox(width: 8),
          FilterButton(
            compact: true,
            label: pay ?? 'Thanh toán',
            active: pay != null,
            onTap: onOpen,
          ),
        ],
      ),
    );
  }
}

/// B05 điện thoại "Lọc đơn": thời gian, khách, cách trả, hình thức trả. Nút chính ghi
/// số đơn khớp ("Xem 6 đơn"). Trả về bộ lọc mới, `null` khi đóng.
Future<SalesQuery?> showOrderFilterSheet(
  BuildContext context,
  SalesQuery current,
) {
  unawaited(context.providers.read(periodOptionsProvider.notifier).load());
  final pending = ValueNotifier<SalesQuery>(current);
  final count = ValueNotifier<int?>(null);
  Timer? debounce;
  var ticket = 0;
  void recount() {
    debounce?.cancel();
    count.value = null;
    final asked = pending.value;
    final mine = ++ticket;
    debounce = Timer(const Duration(milliseconds: 300), () async {
      try {
        final n = await countSales(asked);
        if (mine == ticket) count.value = n;
      } on Exception {
        // Mất mạng: nút ghi "Xem đơn", vẫn áp dụng được.
      }
    });
  }

  pending.addListener(recount);
  recount();

  return showAppModal<SalesQuery>(
    context,
    title: 'Lọc đơn',
    subtitle: 'Chọn thời gian, khách, thanh toán và hình thức trả',
    builder: (context) => DisposeOnUnmount(
      notifiers: [pending, count],
      child: Consumer(
        builder: (context, ref, _) {
          final options = ref.watch(
            periodOptionsProvider.select((s) => s.options),
          );
          return ValueListenableBuilder(
            valueListenable: pending,
            builder: (context, value, _) => _OrderFilterBody(
              options: options,
              openShiftDate: ref.watch(
                sessionProvider.select((s) => s.shiftDate),
              ),
              value: value,
              onChanged: (q) => pending.value = q,
            ),
          );
        },
      ),
    ),
    footer: (context) => ListenableBuilder(
      listenable: count,
      builder: (context, _) => ModalFooter(
        actions: [
          AppButton(
            label: 'Xóa lọc',
            variant: ButtonVariant.secondary,
            onPressed: () =>
                Navigator.of(context).pop(SalesQuery(code: current.code)),
          ),
          AppButton(
            label: count.value == null
                ? 'Xem đơn'
                : 'Xem ${number(count.value!)} đơn',
            onPressed: () => Navigator.of(context).pop(pending.value),
          ),
        ],
      ),
    ),
  ).whenComplete(() {
    debounce?.cancel();
    ticket++;
  });
}

class _OrderFilterBody extends StatelessWidget {
  const _OrderFilterBody({
    required this.options,
    required this.openShiftDate,
    required this.value,
    required this.onChanged,
  });

  final PeriodOptions? options;
  final DateTime? openShiftDate;
  final SalesQuery value;
  final ValueChanged<SalesQuery> onChanged;

  Future<void> _pickCustomer(BuildContext context) async {
    final picked = await showCustomerPickSheet(context, value.customer);
    if (picked != null) onChanged(value.copyWith(customer: picked));
  }

  @override
  Widget build(BuildContext context) {
    final c = value.customer;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const FilterSectionLabel('Thời gian'),
        PeriodPills(
          options: options,
          value: value.period,
          openShiftDate: openShiftDate,
          shortMonth: true,
          onChanged: (p) => onChanged(value.copyWith(period: p)),
        ),
        const SizedBox(height: 16),
        const FilterSectionLabel('Khách'),
        if (c.kind == CustomerFilterKind.one)
          _ChosenCustomer(
            customer: c.customer!,
            onTap: () => _pickCustomer(context),
            onClear: () =>
                onChanged(value.copyWith(customer: const CustomerFilter.all())),
          )
        else
          SelectBox(
            text: c.isAll ? null : c.label,
            placeholder: 'Tất cả khách',
            chevronRight: true,
            onTap: () => _pickCustomer(context),
          ),
        const SizedBox(height: 16),
        const FilterSectionLabel('Thanh toán'),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            for (final p in const [null, ...SalePayment.values])
              PillButton(
                label: p?.label ?? 'Tất cả',
                selected: value.payment == p,
                onTap: () => onChanged(value.copyWith(payment: () => p)),
              ),
          ],
        ),
        const SizedBox(height: 16),
        const FilterSectionLabel('Hình thức trả'),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            for (final m in const [null, ...SalePaymentMethod.values])
              PillButton(
                label: m?.label ?? 'Tất cả',
                selected: value.method == m,
                onTap: () => onChanged(value.copyWith(method: () => m)),
              ),
          ],
        ),
        const SizedBox(height: 14),
        const Callout(closedShiftNote),
      ],
    );
  }
}

/// Khách sỉ đang chọn trong ngăn lọc: ô chữ tắt, tên, số điện thoại, nút ×.
class _ChosenCustomer extends StatelessWidget {
  const _ChosenCustomer({
    required this.customer,
    required this.onTap,
    required this.onClear,
  });

  final FilterCustomer customer;
  final VoidCallback onTap;
  final VoidCallback onClear;

  @override
  Widget build(BuildContext context) {
    final phone = customer.phone;
    return Material(
      color: AppColors.primaryTint,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        side: BorderSide(color: AppColors.primary),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(12, 10, 6, 10),
          child: Row(
            children: [
              InitialsAvatar(
                customer.initials.isEmpty
                    ? InitialsAvatar.initialsOf(customer.name)
                    : customer.initials,
                size: 34,
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      customer.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.s(15, w: AppText.semibold, lh: 19.5),
                    ),
                    if (phone != null)
                      Text(
                        formatPhone(phone),
                        style: AppText.s(
                          12.5,
                          c: AppColors.textSecondary,
                          lh: 16.5,
                        ),
                      ),
                  ],
                ),
              ),
              IconSquareButton(
                icon: AppIcons.x,
                bordered: false,
                iconSize: 18,
                tooltip: 'Bỏ chọn khách',
                onPressed: onClear,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Ngăn "Chọn khách" trên điện thoại: tất cả, khách lẻ, mọi khách sỉ, hoặc một khách.
Future<CustomerFilter?> showCustomerPickSheet(
  BuildContext context,
  CustomerFilter current,
) async {
  final pick = await showModalBottomSheet<CustomerPick>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    backgroundColor: AppColors.surface,
    barrierColor: AppColors.scrim,
    shape: const RoundedRectangleBorder(
      borderRadius: BorderRadius.vertical(
        top: Radius.circular(AppRadius.sheet),
      ),
    ),
    clipBehavior: Clip.antiAlias,
    builder: (context) => SizedBox(
      height: MediaQuery.sizeOf(context).height * 0.85,
      child: Padding(
        padding: EdgeInsets.only(
          bottom: MediaQuery.viewInsetsOf(context).bottom,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const SheetHandle(),
            const ModalHeader(
              title: 'Chọn khách',
              titleSize: 18.5,
              padding: EdgeInsets.fromLTRB(16, 10, 8, 4),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
                child: CustomerPickList(
                  includeAll: true,
                  checkboxLeading: false,
                  selected: {_keyOf(current)},
                  onTap: (p) => Navigator.of(context).pop(p),
                ),
              ),
            ),
          ],
        ),
      ),
    ),
  );
  return pick == null ? null : _filterOf(pick);
}
