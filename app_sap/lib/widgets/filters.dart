import 'dart:async';

import 'package:calendar_date_picker2/calendar_date_picker2.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../data/period.dart';
import '../data/session.dart' show formatPhone;
import 'app_icon.dart';
import 'buttons.dart';
import 'display.dart' show HDivider;
import 'inputs.dart';
import 'load_more.dart';

// Phần dựng dùng chung cho bộ lọc của màn Đơn hàng (B01, B05, B06) và Báo cáo (G01):
// nút lọc trên thanh lọc, nút chọn tròn, ô chọn có tìm kiếm và ô tích, ô nhập ngày.

/// Nút mở bộ lọc trên thanh lọc ("📅 7 ngày ⌄", "👥 Khách: tất cả ⌄").
///
/// Tablet ([compact] false): cao 48, bo 12, chữ 15. Điện thoại: cao 40, bo 20, chữ 14.
/// Đang lọc ([active]) thì nền xanh nhạt, viền xanh, chữ đậm xanh.
class FilterButton extends StatelessWidget {
  const FilterButton({
    super.key,
    required this.label,
    required this.onTap,
    this.icon,
    this.active = false,
    this.compact = false,
    this.maxLabelWidth,
  });

  final String label;
  final AppIcons? icon;
  final bool active;
  final bool compact;
  final VoidCallback onTap;

  /// Chữ dài hơn thì cắt "…".
  final double? maxLabelWidth;

  @override
  Widget build(BuildContext context) {
    final fg = active ? AppColors.primaryText : AppColors.text;
    final iconColor = active ? AppColors.primaryText : AppColors.textLabel;
    final text = Text(
      label,
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
      style: compact
          ? AppText.s(
              14,
              w: active ? AppText.semibold : AppText.medium,
              c: fg,
              lh: 20.5,
            )
          : AppText.s(
              15,
              w: active ? AppText.semibold : AppText.medium,
              c: fg,
              lh: 22,
            ),
    );
    final radius = compact ? 20.0 : AppRadius.lg;
    return SizedBox(
      height: compact ? 40 : 48,
      child: Material(
        color: active ? AppColors.primaryTint : AppColors.surface,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(radius),
          side: BorderSide(
            color: active ? AppColors.primary : AppColors.borderStrong,
          ),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: EdgeInsets.only(
              left: compact ? 12 : 14,
              right: compact ? 12 : 14,
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (icon != null) ...[
                  AppIcon(icon!, size: compact ? 16 : 18, color: iconColor),
                  SizedBox(width: compact ? 6 : 8),
                ],
                if (maxLabelWidth != null)
                  ConstrainedBox(
                    constraints: BoxConstraints(maxWidth: maxLabelWidth!),
                    child: text,
                  )
                else
                  Flexible(child: text),
                SizedBox(width: compact ? 8 : 12),
                AppIcon(
                  AppIcons.down,
                  size: compact ? 15 : 16,
                  color: iconColor,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Nút chọn tròn cao 40, bo 20 ("Ca 07/12", "7 ngày", "Trả đủ").
class PillButton extends StatelessWidget {
  const PillButton({
    super.key,
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 40,
      child: Material(
        color: selected ? AppColors.primaryTint : AppColors.surface,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(20),
          side: BorderSide(
            color: selected ? AppColors.primary : AppColors.borderStrong,
          ),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            // Figma ghi lề 14, nhưng chữ app vẽ rộng hơn Figma 1-2 điểm mỗi nút;
            // lề 13 cho nút rộng đúng như Figma ("Trả một phần" 116,5) để hàng
            // "Tất cả, Trả đủ, Trả một phần, Ghi nợ" vừa một dòng trên điện thoại 390.
            padding: const EdgeInsets.symmetric(horizontal: 13),
            child: Center(
              widthFactor: 1,
              child: Text(
                label,
                maxLines: 1,
                style: AppText.s(
                  14,
                  w: selected ? AppText.semibold : AppText.medium,
                  c: selected ? AppColors.primaryText : AppColors.text,
                  lh: 20.5,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Nhãn nhóm trong hộp lọc ("Thời gian", "Khách", "Thanh toán").
class FilterSectionLabel extends StatelessWidget {
  const FilterSectionLabel(this.text, {super.key});
  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 7),
    child: Text(
      text,
      style: AppText.s(
        13.5,
        w: AppText.medium,
        c: AppColors.textLabel,
        lh: 19.5,
      ),
    ),
  );
}

// ------------------------------------------------------------------ thời gian

/// Các nút chọn thời gian: ca gần nhất, 7 ngày, 30 ngày, (tháng trước), chọn ngày;
/// dưới là dòng tóm tắt khoảng đang chọn và, khi chọn ngày, hai ô nhập ngày.
class PeriodPills extends StatefulWidget {
  const PeriodPills({
    super.key,
    required this.options,
    required this.value,
    required this.onChanged,
    this.openShiftDate,
    this.includeMonth = false,
    this.shortMonth = false,
    this.customLabel = 'Chọn ngày',
    this.withOrders = true,
    this.maxShifts,
  });

  /// `GET /periods`; `null` khi chưa tải được (vẫn có ca đang mở, 7 và 30 ngày).
  final PeriodOptions? options;
  final Period value;
  final ValueChanged<Period> onChanged;
  final DateTime? openShiftDate;

  /// Thêm nút "Tháng 11/2026" (báo cáo).
  final bool includeMonth;

  /// "Tháng 11" thay vì "Tháng 11/2026" (điện thoại).
  final bool shortMonth;
  final String customLabel;

  /// Dòng tóm tắt có số đơn ("..., 7 ca, 300 đơn").
  final bool withOrders;

  /// Số nút ca nhiều nhất (ca đang chọn luôn có nút); `null` là mọi ca `GET /periods` trả.
  final int? maxShifts;

  @override
  State<PeriodPills> createState() => _PeriodPillsState();
}

class _PeriodPillsState extends State<PeriodPills> {
  late bool _custom = widget.value.kind == PeriodKind.range;

  @override
  Widget build(BuildContext context) {
    final o = widget.options;
    final all = o == null
        ? const [Period.current()]
        : [for (final s in o.shifts) s.period];
    final max = widget.maxShifts;
    final shifts = max == null || all.length <= max
        ? all
        : [
            ...all.take(max),
            if (all.skip(max).contains(widget.value)) widget.value,
          ];
    final presets = <Period>[
      o?.preset(PeriodKind.days7)?.period ?? const Period.days7(),
      o?.preset(PeriodKind.days30)?.period ?? const Period.days30(),
      if (widget.includeMonth)
        if (o?.preset(PeriodKind.month) case final m?) m.period,
    ];
    String label(Period p) => p.kind == PeriodKind.shift
        ? 'Ca ${dayMonth(p.date!)}'
        : p.label(
            openShiftDate: widget.openShiftDate,
            shortMonth: widget.shortMonth,
          );

    final caption = _caption();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            for (final p in [...shifts, ...presets])
              PillButton(
                label: label(p),
                selected: !_custom && widget.value == p,
                onTap: () {
                  setState(() => _custom = false);
                  widget.onChanged(p);
                },
              ),
            PillButton(
              label: widget.customLabel,
              selected: _custom,
              onTap: () => setState(() => _custom = true),
            ),
          ],
        ),
        if (caption != null) ...[
          const SizedBox(height: 6),
          Text(
            caption,
            style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
          ),
        ],
        if (_custom) ...[
          const SizedBox(height: 12),
          DateRangeFields(
            initial: widget.value.kind == PeriodKind.range
                ? widget.value
                : null,
            onChanged: widget.onChanged,
          ),
        ],
      ],
    );
  }

  String? _caption() {
    final v = widget.value;
    if (_custom) {
      return v.kind == PeriodKind.range
          ? '${rangeLabel(v.from!, v.to!)}/${v.to!.year}'
          : 'Chọn ngày đầu và ngày cuối trên lịch, tính cả hai ngày.';
    }
    final o = widget.options;
    if (o == null) return null;
    if (widget.withOrders) return o.captionFor(v);
    for (final p in o.presets) {
      if (p.period == v) return p.caption;
    }
    for (final s in o.shifts) {
      if (s.period == v) return date(s.workDate);
    }
    return null;
  }
}

/// Hai ô "Từ ngày" / "Đến ngày" trông như Figma B05 (chữ mờ "dd/mm/yyyy"), không gõ tay:
/// bấm ô nào cũng mở lịch [showDateRangeCalendar] để chọn ngày đầu rồi ngày cuối trên
/// cùng một lịch. Chọn xong thì báo khoảng mới. Lịch không cho chọn ngày sau hôm nay;
/// khoảng dài hơn một năm thì không nhận, ghi lý do dưới hai ô.
class DateRangeFields extends StatefulWidget {
  const DateRangeFields({
    super.key,
    required this.onChanged,
    this.initial,
    this.fromLabel = 'Từ ngày',
    this.toLabel = 'Đến ngày',
  });

  /// Khoảng đang chọn; đổi sang khoảng khác (hoặc `null`) thì hai ô ghi lại theo nó.
  final Period? initial;
  final ValueChanged<Period> onChanged;
  final String fromLabel;
  final String toLabel;

  @override
  State<DateRangeFields> createState() => _DateRangeFieldsState();
}

class _DateRangeFieldsState extends State<DateRangeFields> {
  late DateTime? _from = widget.initial?.from;
  late DateTime? _to = widget.initial?.to;

  /// Khoảng vừa chọn trên lịch bị từ chối (dài quá một năm).
  String? _error;

  /// Khoảng dài nhất (ngày), như máy chủ cho phép.
  static const _maxDays = 366;

  @override
  void didUpdateWidget(DateRangeFields old) {
    super.didUpdateWidget(old);
    final p = widget.initial;
    if (p == old.initial) return;
    _from = p?.from;
    _to = p?.to;
    _error = null;
  }

  Future<void> _pick() async {
    final picked = await showDateRangeCalendar(context, from: _from, to: _to);
    if (picked == null || !mounted) return;
    final (from, to) = picked;
    if (to.difference(from).inDays > _maxDays) {
      setState(() => _error = 'Chỉ xem được khoảng dài nhất một năm.');
      return;
    }
    setState(() {
      _from = from;
      _to = to;
      _error = null;
    });
    widget.onChanged(Period.range(from, to));
  }

  @override
  Widget build(BuildContext context) {
    Widget field(String label, DateTime? value) => Expanded(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          FieldLabel(label),
          _DateBox(value: value, error: _error != null, onTap: _pick),
        ],
      ),
    );
    final error = _error;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            field(widget.fromLabel, _from),
            const SizedBox(width: 12),
            field(widget.toLabel, _to),
          ],
        ),
        if (error != null) FieldHint(error, error: true),
      ],
    );
  }
}

/// Ô ngày bấm để mở lịch, cao 48 như ô nhập trong Figma B05: "02/12/2026",
/// hoặc chữ mờ "dd/mm/yyyy" khi chưa chọn.
class _DateBox extends StatelessWidget {
  const _DateBox({
    required this.value,
    required this.error,
    required this.onTap,
  });

  final DateTime? value;
  final bool error;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final v = value;
    return Material(
      color: AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        side: BorderSide(
          color: error ? AppColors.danger : AppColors.borderStrong,
        ),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: SizedBox(
          height: 48,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 15),
            child: Align(
              alignment: Alignment.centerLeft,
              child: Text(
                v == null ? 'dd/mm/yyyy' : date(v),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: AppText.s(
                  16,
                  c: v == null ? AppColors.placeholder : AppColors.text,
                  lh: 23,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Lịch chọn khoảng ngày (gói `calendar_date_picker2`): bấm ngày đầu rồi ngày cuối,
/// bấm một ngày rồi "Chọn" là xem đúng ngày đó. Tuần bắt đầu từ thứ Hai; không chọn
/// được ngày sau hôm nay hay trước ba năm. Trả về (ngày đầu, ngày cuối), `null` khi hủy.
Future<(DateTime, DateTime)?> showDateRangeCalendar(
  BuildContext context, {
  DateTime? from,
  DateTime? to,
}) async {
  final today = DateUtils.dateOnly(DateTime.now());
  final buttonStyle = AppText.s(
    15,
    w: AppText.semibold,
    c: AppColors.primaryText,
  );
  final picked = await showCalendarDatePicker2Dialog(
    context: context,
    dialogSize: const Size(360, 420),
    borderRadius: BorderRadius.circular(AppRadius.dialog),
    dialogBackgroundColor: AppColors.surface,
    barrierColor: AppColors.scrim,
    value: [?from, ?to],
    config: CalendarDatePicker2WithActionButtonsConfig(
      calendarType: CalendarDatePicker2Type.range,
      firstDate: DateTime(today.year - 3),
      lastDate: today,
      currentDate: today,
      firstDayOfWeek: 1,
      weekdayLabels: const ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'],
      weekdayLabelTextStyle: AppText.s(
        13,
        w: AppText.medium,
        c: AppColors.textSecondary,
      ),
      controlsTextStyle: AppText.s(16, w: AppText.semibold),
      // Một nút "Tháng 12/2026" (bấm để chọn năm) thay cho hai nút tháng, năm riêng.
      disableMonthPicker: true,
      modePickerTextHandler: ({required monthDate, isMonthPicker}) =>
          'Tháng ${monthDate.month}/${monthDate.year}',
      dayTextStyle: AppText.s(14),
      todayTextStyle: AppText.s(
        14,
        w: AppText.semibold,
        c: AppColors.primaryText,
      ),
      selectedDayTextStyle: AppText.s(14, w: AppText.semibold, c: Colors.white),
      selectedRangeDayTextStyle: AppText.s(14, c: AppColors.primaryText),
      disabledDayTextStyle: AppText.s(14, c: AppColors.radioBorder),
      selectedDayHighlightColor: AppColors.primary,
      selectedRangeHighlightColor: AppColors.primarySoft,
      dayBorderRadius: BorderRadius.circular(AppRadius.md),
      gapBetweenCalendarAndButtons: 8,
      buttonPadding: const EdgeInsets.fromLTRB(0, 0, 12, 12),
      cancelButton: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
        child: Text(
          'Hủy',
          style: buttonStyle.copyWith(color: AppColors.textLabel),
        ),
      ),
      okButton: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
        child: Text('Chọn', style: buttonStyle),
      ),
    ),
  );
  final days = [?picked?.firstOrNull, ?picked?.elementAtOrNull(1)];
  if (days.isEmpty) return null;
  final a = DateUtils.dateOnly(days.first);
  final b = DateUtils.dateOnly(days.last);
  return a.isAfter(b) ? (b, a) : (a, b);
}

// ------------------------------------------------------------------ ô chọn

/// Ô chọn trong hộp lọc: các mục đã chọn (nhãn có ×, hoặc chữ) và mũi tên.
/// Điện thoại dùng mũi tên sang phải (mở ngăn chọn), tablet mũi tên xuống.
class SelectBox extends StatelessWidget {
  const SelectBox({
    super.key,
    required this.onTap,
    this.chips = const [],
    this.onRemove,
    this.text,
    this.placeholder = 'Tất cả',
    this.open = false,
    this.chevronRight = false,
  });

  /// Mục đã chọn hiện thành nhãn có ×.
  final List<String> chips;

  /// Bỏ một nhãn (theo vị trí trong [chips]).
  final ValueChanged<int>? onRemove;

  /// Hiện chữ thay cho nhãn ("Tất cả khách sỉ").
  final String? text;
  final String placeholder;

  /// Đang mở danh sách chọn: viền xanh.
  final bool open;
  final bool chevronRight;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final Widget content;
    if (chips.isNotEmpty) {
      content = Wrap(
        spacing: 6,
        runSpacing: 6,
        children: [
          for (var i = 0; i < chips.length; i++)
            _SelectChip(
              label: chips[i],
              onRemove: onRemove == null ? null : () => onRemove!(i),
            ),
        ],
      );
    } else {
      content = Text(
        text ?? placeholder,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: AppText.s(
          16,
          c: text == null ? AppColors.textSecondary : AppColors.text,
          lh: 23,
        ),
      );
    }
    return Material(
      color: AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        side: BorderSide(
          color: open ? AppColors.primary : AppColors.borderStrong,
        ),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Padding(
            padding: EdgeInsets.fromLTRB(chips.isEmpty ? 14 : 10, 8, 14, 8),
            child: Row(
              children: [
                Expanded(child: content),
                const SizedBox(width: 10),
                AppIcon(
                  chevronRight ? AppIcons.right : AppIcons.down,
                  size: 18,
                  color: AppColors.textLabel,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _SelectChip extends StatelessWidget {
  const _SelectChip({required this.label, this.onRemove});
  final String label;
  final VoidCallback? onRemove;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 28,
      padding: const EdgeInsets.only(left: 10, right: 6),
      decoration: BoxDecoration(
        color: AppColors.primarySoft,
        borderRadius: BorderRadius.circular(AppRadius.sm),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            label,
            style: AppText.s(
              14,
              w: AppText.semibold,
              c: AppColors.primaryText,
              lh: 20,
            ),
          ),
          const SizedBox(width: 2),
          GestureDetector(
            onTap: onRemove,
            behavior: HitTestBehavior.opaque,
            child: Padding(
              padding: EdgeInsets.all(2),
              child: AppIcon(
                AppIcons.x,
                size: 12,
                color: AppColors.primaryText,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Một lựa chọn trong danh sách chọn có ô tích.
@immutable
class SelectOption<T> {
  const SelectOption(this.value, this.label, {this.trailing, this.subtitle});
  final T value;
  final String label;

  /// Chữ nhỏ bên phải ("98 thùng").
  final String? trailing;

  /// Dòng phụ dưới tên ("0908 555 214").
  final String? subtitle;
}

/// Danh sách chọn có ô tìm kiếm (gõ không dấu) và ô tích, dùng trong ô thả xuống
/// (tablet) và ngăn trượt (điện thoại). [selected] đổi ngay khi tích.
class MultiSelectList<T> extends StatefulWidget {
  const MultiSelectList({
    super.key,
    required this.options,
    required this.selected,
    required this.onChanged,
    this.searchHint = 'Tìm, gõ không dấu',
    this.checkboxLeading = true,
    this.shrinkWrap = false,
    this.emptyText = 'Không có mục nào khớp.',
  });

  final List<SelectOption<T>> options;
  final Set<T> selected;
  final ValueChanged<Set<T>> onChanged;
  final String searchHint;

  /// Tablet: ô tích bên trái; điện thoại: bên phải.
  final bool checkboxLeading;
  final bool shrinkWrap;
  final String emptyText;

  @override
  State<MultiSelectList<T>> createState() => _MultiSelectListState<T>();
}

class _MultiSelectListState<T> extends State<MultiSelectList<T>> {
  String _query = '';

  @override
  Widget build(BuildContext context) {
    final q = foldVietnamese(_query.trim());
    final shown = q.isEmpty
        ? widget.options
        : [
            for (final o in widget.options)
              if (foldVietnamese(o.label).contains(q) ||
                  (o.subtitle?.contains(q) ?? false))
                o,
          ];
    Widget row(SelectOption<T> o) => _OptionRow<T>(
      option: o,
      checked: widget.selected.contains(o.value),
      leading: widget.checkboxLeading,
      onTap: () {
        final next = {...widget.selected};
        if (!next.remove(o.value)) next.add(o.value);
        widget.onChanged(next);
      },
    );
    return Column(
      mainAxisSize: widget.shrinkWrap ? MainAxisSize.min : MainAxisSize.max,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SearchField(
          hint: widget.searchHint,
          onChanged: (v) => setState(() => _query = v),
        ),
        const SizedBox(height: 8),
        if (shown.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 18),
            child: Text(
              widget.emptyText,
              textAlign: TextAlign.center,
              style: AppText.s(14, c: AppColors.textSecondary, lh: 20),
            ),
          )
        else if (widget.checkboxLeading)
          Flexible(
            child: ListView.builder(
              shrinkWrap: widget.shrinkWrap,
              padding: EdgeInsets.zero,
              itemCount: shown.length,
              itemBuilder: (context, i) => row(shown[i]),
            ),
          )
        else ...[
          // Điện thoại: danh sách trong khung viền, kẻ dòng giữa các mục (Figma).
          const SizedBox(height: 4),
          Flexible(
            child: Container(
              decoration: BoxDecoration(
                color: AppColors.surface,
                borderRadius: BorderRadius.circular(AppRadius.card),
              ),
              foregroundDecoration: cardBorder(),
              clipBehavior: Clip.antiAlias,
              child: ListView.separated(
                shrinkWrap: true,
                padding: EdgeInsets.zero,
                itemCount: shown.length,
                separatorBuilder: (_, _) => const HDivider(),
                itemBuilder: (context, i) => row(shown[i]),
              ),
            ),
          ),
        ],
      ],
    );
  }
}

class _OptionRow<T> extends StatelessWidget {
  const _OptionRow({
    required this.option,
    required this.checked,
    required this.leading,
    required this.onTap,
  });

  final SelectOption<T> option;
  final bool checked;
  final bool leading;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final box = AppCheckbox(value: checked, onChanged: (_) => onTap());
    final title = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          option.label,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: AppText.s(
            15,
            w: checked ? AppText.semibold : AppText.regular,
            lh: 21,
          ),
        ),
        if (option.subtitle != null)
          Text(
            option.subtitle!,
            style: AppText.s(12.5, c: AppColors.textSecondary, lh: 17),
          ),
      ],
    );
    final trailing = option.trailing == null
        ? null
        : Text(
            option.trailing!,
            style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
          );
    // Tablet: dòng bo góc trong khung nổi; điện thoại: dòng vuông trong khung viền.
    final radius = BorderRadius.circular(leading ? AppRadius.md : 0);
    return Material(
      color: checked
          ? (leading ? AppColors.primaryTint : AppColors.subtle)
          : Colors.transparent,
      borderRadius: radius,
      child: InkWell(
        onTap: onTap,
        borderRadius: radius,
        child: Padding(
          padding: EdgeInsets.symmetric(
            horizontal: leading ? 12 : 14,
            vertical: leading ? 11 : 16,
          ),
          child: Row(
            children: leading
                ? [
                    box,
                    const SizedBox(width: 12),
                    Expanded(child: title),
                    if (trailing != null) ...[
                      const SizedBox(width: 10),
                      trailing,
                    ],
                  ]
                : [
                    Expanded(child: title),
                    if (trailing != null) ...[
                      const SizedBox(width: 10),
                      trailing,
                    ],
                    const SizedBox(width: 14),
                    box,
                  ],
          ),
        ),
      ),
    );
  }
}

/// Mở một khung nổi ngay dưới [anchor] (ô chọn, nút lọc) trên tablet; bấm ra ngoài
/// thì đóng. Khung rộng bằng [anchor] hoặc [width].
Future<T?> showAnchoredPanel<T>(
  BuildContext anchor, {
  required WidgetBuilder builder,
  double? width,
  double maxHeight = 420,
  bool alignRight = false,
}) {
  final box = anchor.findRenderObject()! as RenderBox;
  final topLeft = box.localToGlobal(Offset.zero);
  final size = box.size;
  final screen = MediaQuery.sizeOf(anchor);
  final w = width ?? size.width;
  var left = alignRight ? topLeft.dx + size.width - w : topLeft.dx;
  left = left.clamp(8.0, screen.width - w - 8);
  final top = topLeft.dy + size.height + 6;
  final height = (screen.height - top - 12).clamp(160.0, maxHeight);
  return showGeneralDialog<T>(
    context: anchor,
    barrierDismissible: true,
    barrierLabel: 'Đóng',
    barrierColor: Colors.transparent,
    transitionDuration: const Duration(milliseconds: 120),
    pageBuilder: (context, _, _) => Stack(
      children: [
        Positioned(
          left: left,
          top: top,
          width: w,
          child: ConstrainedBox(
            constraints: BoxConstraints(maxHeight: height),
            // Bóng đổ vẽ ngoài khung; nền trắng và viền vẽ trên phần đã cắt góc.
            child: DecoratedBox(
              decoration: BoxDecoration(
                color: AppColors.surface,
                borderRadius: BorderRadius.circular(AppRadius.lg),
                boxShadow: [
                  BoxShadow(
                    color: AppColors.shadow,
                    offset: Offset(0, 12),
                    blurRadius: 28,
                  ),
                ],
              ),
              child: Material(
                color: AppColors.surface,
                elevation: 0,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(AppRadius.lg),
                  side: BorderSide(color: AppColors.border),
                ),
                clipBehavior: Clip.antiAlias,
                child: builder(context),
              ),
            ),
          ),
        ),
      ],
    ),
    transitionBuilder: (context, animation, _, child) =>
        FadeTransition(opacity: animation, child: child),
  );
}

/// Chân danh sách chọn trong khung nổi: "Đã chọn 1 trong 11..." và nút "Bỏ chọn".
class SelectPanelFooter extends StatelessWidget {
  const SelectPanelFooter({
    super.key,
    required this.text,
    required this.onClear,
  });

  final String text;
  final VoidCallback? onClear;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        border: Border(top: BorderSide(color: AppColors.divider)),
      ),
      padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
      child: Row(
        children: [
          Expanded(
            child: Text(
              text,
              style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
            ),
          ),
          const SizedBox(width: 10),
          AppButton(
            label: 'Bỏ chọn',
            variant: ButtonVariant.ghost,
            height: 36,
            fontSize: 13,
            padding: const EdgeInsets.symmetric(horizontal: 8),
            onPressed: onClear,
          ),
        ],
      ),
    );
  }
}

// ------------------------------------------------------------------ chọn khách

/// Một dòng trong danh sách chọn khách: "Tất cả khách", "Khách lẻ", "Tất cả khách sỉ"
/// hoặc một khách sỉ.
@immutable
class CustomerPick {
  const CustomerPick.all() : key = 'all', customer = null;
  const CustomerPick.retail() : key = 'retail', customer = null;
  const CustomerPick.wholesale() : key = 'wholesale', customer = null;
  CustomerPick.one(FilterCustomer c) : key = '${c.id}', customer = c;

  /// `all`, `retail`, `wholesale` hoặc id khách sỉ.
  final String key;
  final FilterCustomer? customer;

  String get label => switch (key) {
    'all' => 'Tất cả khách',
    'retail' => 'Khách lẻ',
    'wholesale' => 'Tất cả khách sỉ',
    _ => customer!.name,
  };

  @override
  bool operator ==(Object other) => other is CustomerPick && other.key == key;

  @override
  int get hashCode => key.hashCode;
}

/// Danh sách chọn khách có ô tìm (tìm ở máy chủ, gõ không dấu hoặc số điện thoại).
/// Khách sỉ tải theo trang ([filterCustomersProvider]): cuộn gần tới cuối thì tải trang sau.
///
/// [multi]: ô tích, chọn nhiều (báo cáo); không thì chấm tròn, chọn một (đơn hàng).
class CustomerPickList extends ConsumerStatefulWidget {
  const CustomerPickList({
    super.key,
    required this.selected,
    required this.onTap,
    this.multi = false,
    this.includeAll = false,
    this.checkboxLeading = true,
    this.shrinkWrap = false,
  });

  /// Khóa ([CustomerPick.key]) đang chọn.
  final Set<String> selected;
  final ValueChanged<CustomerPick> onTap;
  final bool multi;

  /// Thêm dòng "Tất cả khách" đầu danh sách (chọn một).
  final bool includeAll;
  final bool checkboxLeading;
  final bool shrinkWrap;

  @override
  ConsumerState<CustomerPickList> createState() => _CustomerPickListState();
}

class _CustomerPickListState extends ConsumerState<CustomerPickList> {
  /// Chữ đang gõ trong ô tìm.
  String _query = '';

  /// Từ đang hỏi máy chủ: đổi sau khi người dùng ngừng gõ 300 ms.
  String _asked = '';
  Timer? _debounce;

  /// Danh sách hiện gần nhất: giữ lại trong lúc chờ kết quả của từ tìm mới.
  List<FilterCustomer>? _shown;

  @override
  void dispose() {
    _debounce?.cancel();
    super.dispose();
  }

  void _typed(String v) {
    setState(() => _query = v);
    _debounce?.cancel();
    final q = v.trim();
    if (q == _asked) return;
    if (q.isEmpty) {
      setState(() => _asked = q);
      return;
    }
    _debounce = Timer(const Duration(milliseconds: 300), () {
      if (mounted) setState(() => _asked = q);
    });
  }

  @override
  Widget build(BuildContext context) {
    final provider = filterCustomersProvider(_asked);
    final state = ref.watch(provider);
    final loaded = state.data?.customers;
    if (loaded != null) _shown = loaded;
    final customers = loaded ?? (state.error == null ? _shown : null);

    final q = foldVietnamese(_query.trim());
    bool matches(String label) =>
        q.isEmpty || foldVietnamese(label).contains(q);
    final fixed = [
      if (widget.includeAll) const CustomerPick.all(),
      const CustomerPick.retail(),
      const CustomerPick.wholesale(),
    ].where((p) => matches(p.label));
    final rows = <Widget>[
      for (final p in fixed) _row(p),
      if (customers != null)
        for (final c in customers) _row(CustomerPick.one(c), subtitle: c.phone)
      else if (state.error != null)
        _note('Chưa tải được danh sách khách sỉ. Kiểm tra mạng rồi mở lại.')
      else
        const Padding(
          padding: EdgeInsets.symmetric(vertical: 16),
          child: Center(child: AppSpinner()),
        ),
      if (loaded != null && loaded.isEmpty && q.isNotEmpty)
        _note('Không có khách sỉ nào khớp.'),
      if (loaded != null)
        LoadMoreFooter.paged(
          state: state,
          onRetry: ref.read(provider.notifier).loadMore,
          padding: const EdgeInsets.symmetric(vertical: 10),
        ),
    ];
    return Column(
      mainAxisSize: widget.shrinkWrap ? MainAxisSize.min : MainAxisSize.max,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SearchField(hint: 'Tìm khách, gõ không dấu', onChanged: _typed),
        const SizedBox(height: 8),
        Flexible(
          child: LoadMoreOnScroll.paged(
            state: state,
            onLoadMore: ref.read(provider.notifier).loadMore,
            child: ListView(
              shrinkWrap: widget.shrinkWrap,
              padding: EdgeInsets.zero,
              children: rows,
            ),
          ),
        ),
      ],
    );
  }

  Widget _note(String text) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 14, horizontal: 12),
    child: Text(
      text,
      textAlign: TextAlign.center,
      style: AppText.s(13.5, c: AppColors.textSecondary, lh: 19.5),
    ),
  );

  Widget _row(CustomerPick p, {String? subtitle}) {
    final checked = widget.selected.contains(p.key);
    final mark = widget.multi
        ? AppCheckbox(value: checked, onChanged: (_) => widget.onTap(p))
        : AppRadio(selected: checked);
    final title = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          p.label,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: AppText.s(
            15,
            w: checked ? AppText.semibold : AppText.regular,
            lh: 21,
          ),
        ),
        if (subtitle != null)
          Text(
            formatPhone(subtitle),
            style: AppText.s(12.5, c: AppColors.textSecondary, lh: 17),
          ),
      ],
    );
    final leading = widget.checkboxLeading;
    return Material(
      color: checked ? AppColors.primaryTint : Colors.transparent,
      borderRadius: BorderRadius.circular(AppRadius.md),
      child: InkWell(
        onTap: () => widget.onTap(p),
        borderRadius: BorderRadius.circular(AppRadius.md),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 11),
          child: Row(
            children: leading
                ? [mark, const SizedBox(width: 12), Expanded(child: title)]
                : [Expanded(child: title), const SizedBox(width: 12), mark],
          ),
        ),
      ),
    );
  }
}
