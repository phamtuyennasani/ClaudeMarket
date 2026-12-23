import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/layout.dart';
import '../../../core/riverpod.dart';
import '../../../core/theme.dart';
import '../../../data/period.dart';
import '../../../data/session.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/filters.dart';
import '../../../widgets/inputs.dart';
import '../../../widgets/modals.dart';
import '../more_api.dart';

// Bộ lọc của màn Báo cáo (G01): hộp "Lọc báo cáo" (tablet) hoặc ngăn trượt (điện thoại)
// gồm thời gian, ô chọn sản phẩm và ô chọn khách (tìm kiếm, chọn nhiều bằng ô tích).

/// Mở hộp "Lọc báo cáo". [loadProducts] cho sản phẩm có bán trong một khoảng
/// (danh sách đổi theo thời gian đang chọn trong hộp).
/// Trả về bộ lọc mới; `null` khi đóng.
Future<ReportQuery?> showReportFilter(
  BuildContext context,
  ReportQuery current,
  Future<List<ProductOption>> Function(Period) loadProducts,
) {
  unawaited(context.providers.read(periodOptionsProvider.notifier).load());
  final pending = ValueNotifier<ReportQuery>(current);
  final tablet = isTablet(context);
  return showAppModal<ReportQuery>(
    context,
    title: 'Lọc báo cáo',
    subtitle: tablet
        ? 'Chọn thời gian, sản phẩm và khách. Bỏ trống là tính tất cả.'
        : 'Bỏ trống là tính tất cả',
    tabletWidth: 680,
    tabletTop: 60,
    builder: (context) => DisposeOnUnmount(
      notifiers: [pending],
      child: Consumer(
        builder: (context, ref, _) {
          final options = ref.watch(
            periodOptionsProvider.select((s) => s.options),
          );
          return ValueListenableBuilder(
            valueListenable: pending,
            builder: (context, value, _) => _ReportFilterBody(
              options: options,
              products: loadProducts,
              value: value,
              tablet: tablet,
              onChanged: (q) => pending.value = q,
            ),
          );
        },
      ),
    ),
    footer: (context) => ModalFooter(
      actions: [
        AppButton(
          label: 'Xóa lọc',
          variant: ButtonVariant.secondary,
          onPressed: () => Navigator.of(context).pop(const ReportQuery()),
        ),
        AppButton(
          label: 'Áp dụng',
          icon: tablet ? AppIcons.check : null,
          onPressed: () => Navigator.of(context).pop(pending.value),
        ),
      ],
    ),
  );
}

class _ReportFilterBody extends ConsumerWidget {
  const _ReportFilterBody({
    required this.options,
    required this.products,
    required this.value,
    required this.tablet,
    required this.onChanged,
  });

  final PeriodOptions? options;
  final Future<List<ProductOption>> Function(Period) products;
  final ReportQuery value;
  final bool tablet;
  final ValueChanged<ReportQuery> onChanged;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final productField = _ProductField(
      value: value,
      products: products(value.period),
      tablet: tablet,
      onChanged: onChanged,
    );
    final customerField = _CustomerField(
      value: value,
      tablet: tablet,
      onChanged: onChanged,
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const FilterSectionLabel('Thời gian'),
        PeriodPills(
          options: options,
          value: value.period,
          openShift: ref.watch(sessionProvider.select((s) => s.shiftName)),
          includeMonth: true,
          shortMonth: !tablet,
          withOrders: false,
          maxShifts: tablet ? null : 2,
          customLabel: tablet ? 'Chọn khoảng ngày' : 'Chọn ngày',
          onChanged: (p) => onChanged(value.copyWith(period: p)),
        ),
        const SizedBox(height: 16),
        if (tablet)
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: productField),
              const SizedBox(width: 14),
              Expanded(child: customerField),
            ],
          )
        else ...[
          productField,
          const SizedBox(height: 14),
          customerField,
        ],
      ],
    );
  }
}

/// "Sản phẩm": nhãn từng sản phẩm đã chọn (bấm × để bỏ), bấm ô để chọn thêm.
class _ProductField extends StatefulWidget {
  const _ProductField({
    required this.value,
    required this.products,
    required this.tablet,
    required this.onChanged,
  });

  final ReportQuery value;
  final Future<List<ProductOption>> products;
  final bool tablet;
  final ValueChanged<ReportQuery> onChanged;

  @override
  State<_ProductField> createState() => _ProductFieldState();
}

class _ProductFieldState extends State<_ProductField> {
  bool _open = false;

  Future<void> _pick(BuildContext anchor) async {
    final selected = ValueNotifier<Map<int, String>>(widget.value.products);
    // Đổi ngay khi tích để ô chọn hiện nhãn mới (như Figma "chọn sản phẩm").
    void sync() =>
        widget.onChanged(widget.value.copyWith(products: selected.value));
    selected.addListener(sync);
    setState(() => _open = true);
    if (widget.tablet) {
      await showAnchoredPanel<void>(
        anchor,
        maxHeight: 420,
        builder: (context) => DisposeOnUnmount(
          notifiers: [selected],
          child: _ProductPanel(
            products: widget.products,
            selected: selected,
            tablet: true,
          ),
        ),
      );
    } else {
      await showProductPickSheet(context, widget.products, selected);
    }
    selected.removeListener(sync);
    if (mounted) setState(() => _open = false);
  }

  @override
  Widget build(BuildContext context) {
    final chosen = widget.value.products;
    final ids = chosen.keys.toList();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const FilterSectionLabel('Sản phẩm'),
        Builder(
          builder: (anchor) => SelectBox(
            chips: chosen.values.toList(),
            placeholder: 'Tất cả sản phẩm',
            open: _open,
            chevronRight: !widget.tablet,
            onRemove: (i) => widget.onChanged(
              widget.value.copyWith(products: {...chosen}..remove(ids[i])),
            ),
            onTap: () => _pick(anchor),
          ),
        ),
        const FieldHint('Chọn được nhiều sản phẩm'),
      ],
    );
  }
}

/// Danh sách chọn sản phẩm: ô tìm, ô tích, số đã bán trong kỳ ở bên phải.
class _ProductPanel extends StatelessWidget {
  const _ProductPanel({
    required this.products,
    required this.selected,
    required this.tablet,
  });

  final Future<List<ProductOption>> products;
  final ValueNotifier<Map<int, String>> selected;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<List<ProductOption>>(
      future: products,
      builder: (context, snap) {
        final list = snap.data;
        if (list != null) return _list(list);
        return Padding(
          padding: const EdgeInsets.symmetric(vertical: 28, horizontal: 16),
          child: Center(
            child: snap.hasError
                ? Text(
                    'Không tải được danh sách sản phẩm.',
                    textAlign: TextAlign.center,
                    style: AppText.s(14, c: AppColors.textSecondary, lh: 20),
                  )
                : const SizedBox(
                    width: 24,
                    height: 24,
                    child: CircularProgressIndicator(strokeWidth: 2.5),
                  ),
          ),
        );
      },
    );
  }

  Widget _list(List<ProductOption> products) {
    final names = {for (final p in products) p.id: p.name};
    return ListenableBuilder(
      listenable: selected,
      builder: (context, _) {
        final list = MultiSelectList<int>(
          options: [
            for (final p in products)
              SelectOption(
                p.id,
                p.name,
                trailing: soldText(p.sold),
                subtitle: p.supplierNames.isEmpty
                    ? null
                    : p.supplierNames.join(', '),
              ),
          ],
          selected: selected.value.keys.toSet(),
          searchHint: 'Tìm sản phẩm, gõ không dấu',
          checkboxLeading: tablet,
          shrinkWrap: tablet,
          emptyText: products.isEmpty
              ? 'Khoảng này chưa bán sản phẩm nào.'
              : 'Không có sản phẩm nào khớp.',
          onChanged: (ids) => selected.value = {
            for (final id in ids) id: names[id] ?? selected.value[id] ?? '',
          },
        );
        if (!tablet) return list;
        return Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Flexible(
              child: Padding(padding: const EdgeInsets.all(8), child: list),
            ),
            SelectPanelFooter(
              text:
                  'Đã chọn ${selected.value.length} trong ${products.length}. '
                  'Số bên phải là đã bán trong kỳ.',
              onClear: selected.value.isEmpty
                  ? null
                  : () => selected.value = const {},
            ),
          ],
        );
      },
    );
  }
}

/// Ngăn "Chọn sản phẩm" trên điện thoại: tìm, tích nhiều; chân "Bỏ chọn", "Xong, N sản phẩm".
Future<void> showProductPickSheet(
  BuildContext context,
  Future<List<ProductOption>> products,
  ValueNotifier<Map<int, String>> selected,
) {
  return _showPickSheet(
    context,
    title: 'Chọn sản phẩm',
    subtitle: (n) => 'Đã chọn $n. Số bên phải là đã bán trong kỳ.',
    doneLabel: (n) => n == 0 ? 'Xong' : 'Xong, $n sản phẩm',
    count: () => selected.value.length,
    listenable: selected,
    onClear: () => selected.value = const {},
    // Ngăn giữ [selected] tới khi đóng hẳn rồi mới hủy.
    body: DisposeOnUnmount(
      notifiers: [selected],
      child: _ProductPanel(
        products: products,
        selected: selected,
        tablet: false,
      ),
    ),
  );
}

/// "Khách": khách lẻ, mọi khách sỉ hoặc từng khách sỉ (chọn nhiều).
class _CustomerField extends StatefulWidget {
  const _CustomerField({
    required this.value,
    required this.tablet,
    required this.onChanged,
  });

  final ReportQuery value;
  final bool tablet;
  final ValueChanged<ReportQuery> onChanged;

  @override
  State<_CustomerField> createState() => _CustomerFieldState();
}

class _CustomerFieldState extends State<_CustomerField> {
  bool _open = false;

  Future<void> _pick(BuildContext anchor) async {
    final selected = ValueNotifier<Map<String, String>>(widget.value.customers);
    void sync() =>
        widget.onChanged(widget.value.copyWith(customers: selected.value));
    selected.addListener(sync);
    setState(() => _open = true);
    if (widget.tablet) {
      await showAnchoredPanel<void>(
        anchor,
        maxHeight: 440,
        builder: (context) => DisposeOnUnmount(
          notifiers: [selected],
          child: _CustomerPanel(selected: selected, tablet: true),
        ),
      );
    } else {
      await _showPickSheet(
        context,
        title: 'Chọn khách',
        subtitle: (n) => n == 0 ? 'Bỏ trống là tính mọi khách.' : 'Đã chọn $n.',
        doneLabel: (n) => n == 0 ? 'Xong' : 'Xong, $n mục',
        count: () => selected.value.length,
        listenable: selected,
        onClear: () => selected.value = const {},
        body: DisposeOnUnmount(
          notifiers: [selected],
          child: _CustomerPanel(selected: selected, tablet: false),
        ),
      );
    }
    selected.removeListener(sync);
    if (mounted) setState(() => _open = false);
  }

  @override
  Widget build(BuildContext context) {
    final chosen = widget.value.customers;
    final text = switch (chosen.length) {
      0 => null,
      1 when chosen.keys.first == 'wholesale' => 'Tất cả khách sỉ',
      _ => chosen.values.join(', '),
    };
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const FilterSectionLabel('Khách'),
        Builder(
          builder: (anchor) => SelectBox(
            text: text,
            placeholder: 'Tất cả khách',
            open: _open,
            chevronRight: !widget.tablet,
            onTap: () => _pick(anchor),
          ),
        ),
        const FieldHint('Khách lẻ, khách sỉ hoặc một khách'),
      ],
    );
  }
}

/// Danh sách chọn khách: khách lẻ, tất cả khách sỉ, từng khách sỉ.
/// Chọn "Tất cả khách sỉ" thì bỏ các khách sỉ lẻ đã chọn và ngược lại.
class _CustomerPanel extends StatelessWidget {
  const _CustomerPanel({required this.selected, required this.tablet});

  final ValueNotifier<Map<String, String>> selected;
  final bool tablet;

  void _toggle(CustomerPick p) {
    final next = {...selected.value};
    if (next.remove(p.key) == null) {
      if (p.key == 'wholesale') {
        next.removeWhere((k, _) => k != 'retail');
        next['wholesale'] = 'Khách sỉ';
      } else {
        if (p.customer != null) next.remove('wholesale');
        next[p.key] = p.key == 'retail' ? 'Khách lẻ' : p.label;
      }
    }
    selected.value = next;
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: selected,
      builder: (context, _) {
        final list = CustomerPickList(
          multi: true,
          shrinkWrap: tablet,
          checkboxLeading: tablet,
          selected: selected.value.keys.toSet(),
          onTap: _toggle,
        );
        if (!tablet) return list;
        return Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Flexible(
              child: Padding(padding: const EdgeInsets.all(8), child: list),
            ),
            SelectPanelFooter(
              text: selected.value.isEmpty
                  ? 'Bỏ trống là tính mọi khách.'
                  : 'Đã chọn ${selected.value.length}.',
              onClear: selected.value.isEmpty
                  ? null
                  : () => selected.value = const {},
            ),
          ],
        );
      },
    );
  }
}

/// Ngăn chọn cao 85% màn hình trên điện thoại: tiêu đề, danh sách, chân hai nút.
Future<void> _showPickSheet(
  BuildContext context, {
  required String title,
  required String Function(int) subtitle,
  required String Function(int) doneLabel,
  required int Function() count,
  required Listenable listenable,
  required VoidCallback onClear,
  required Widget body,
}) {
  return showModalBottomSheet<void>(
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
      height: MediaQuery.sizeOf(context).height * 0.88,
      child: Padding(
        padding: EdgeInsets.only(
          bottom: MediaQuery.viewInsetsOf(context).bottom,
        ),
        child: ListenableBuilder(
          listenable: listenable,
          builder: (context, _) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const SheetHandle(),
              ModalHeader(
                title: title,
                subtitle: subtitle(count()),
                titleSize: 18.5,
                padding: const EdgeInsets.fromLTRB(16, 10, 8, 4),
              ),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                  child: body,
                ),
              ),
              ModalFooter(
                actions: [
                  AppButton(
                    label: 'Bỏ chọn',
                    variant: ButtonVariant.secondary,
                    onPressed: count() == 0 ? null : onClear,
                  ),
                  AppButton(
                    label: doneLabel(count()),
                    onPressed: () => Navigator.of(context).pop(),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    ),
  );
}
