import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/layout.dart';
import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/inputs.dart';

/// Ô nhập số gọn cao 46 dùng trong thẻ và bảng (Thực nhận, Giá bán mặc định, Giá cho lái).
/// Khác `AppTextField` ở chỗ đổi được màu viền ([warn] = viền cam #C2410C như Figma).
///
/// Có [label] thì nhãn nằm trong ô, số ở dưới nhãn: thẻ trên điện thoại không tốn thêm một hàng
/// nhãn. [suffix] là đơn vị ở cuối ô, [trailing] là phần gắn liền bên phải ô (nút Đủ của ô Thực
/// nhận). Có một trong ba thì số canh trái; bảng trên tablet đã có đầu cột nên không cần [label].
class CompactNumberField extends StatefulWidget {
  const CompactNumberField({
    super.key,
    required this.controller,
    this.hint,
    this.warn = false,
    this.height = 46,
    this.onChanged,
    this.inputFormatters,
    this.decimal = false,
    this.label,
    this.suffix,
    this.trailing,
  });

  final TextEditingController controller;
  final String? hint;
  final String? label;
  final String? suffix;
  final Widget? trailing;

  /// Viền cam: dòng thiếu số hoặc chưa có giá cho lái.
  final bool warn;
  final double height;
  final ValueChanged<String>? onChanged;
  final List<TextInputFormatter>? inputFormatters;

  /// Cho gõ số lẻ (380,5 kg): bàn phím có dấu phẩy, tối đa 3 chữ số lẻ.
  final bool decimal;

  @override
  State<CompactNumberField> createState() => _CompactNumberFieldState();
}

class _CompactNumberFieldState extends State<CompactNumberField> {
  final _focus = FocusNode();
  bool _focused = false;

  @override
  void initState() {
    super.initState();
    _focus.addListener(() => setState(() => _focused = _focus.hasFocus));
  }

  @override
  void dispose() {
    _focus.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final border = _focused
        ? AppColors.primary
        : widget.warn
        ? AppColors.badge
        : AppColors.borderStrong;
    final label = widget.label;
    final plain =
        label == null && widget.suffix == null && widget.trailing == null;
    final field = TextField(
      controller: widget.controller,
      focusNode: _focus,
      keyboardType: widget.decimal
          ? const TextInputType.numberWithOptions(decimal: true)
          : TextInputType.number,
      textAlign: plain ? TextAlign.right : TextAlign.left,
      textInputAction: TextInputAction.next,
      inputFormatters:
          widget.inputFormatters ??
          [
            if (widget.decimal)
              QtyInputFormatter()
            else
              FilteringTextInputFormatter.digitsOnly,
          ],
      onChanged: widget.onChanged,
      style: plain
          ? AppText.s(16, lh: 23)
          : AppText.s(16, w: AppText.semibold, lh: 22),
      decoration: InputDecoration(
        isCollapsed: true,
        border: InputBorder.none,
        hintText: widget.hint,
        hintStyle: plain
            ? AppText.s(16, c: AppColors.placeholder, lh: 23)
            : AppText.s(15, c: AppColors.placeholder, lh: 22),
      ),
    );
    return AnimatedContainer(
      duration: const Duration(milliseconds: 150),
      height: widget.height,
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: border),
        boxShadow: _focused
            ? [BoxShadow(color: AppColors.primaryRing, spreadRadius: 3)]
            : null,
      ),
      padding: plain
          ? const EdgeInsets.symmetric(horizontal: 14)
          : EdgeInsets.zero,
      alignment: plain ? Alignment.centerRight : null,
      child: plain ? field : _withParts(label, field),
    );
  }

  Widget _withParts(String? label, Widget field) {
    final suffix = widget.suffix;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          // Bấm vào nhãn hay đơn vị cũng vào ô nhập.
          child: GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: _focus.requestFocus,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 10),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (label != null) ...[
                    Text(
                      label,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.s(12, c: AppColors.textSecondary, lh: 16),
                    ),
                    const SizedBox(height: 1),
                  ],
                  Row(
                    children: [
                      Expanded(child: field),
                      if (suffix != null) ...[
                        const SizedBox(width: 4),
                        Text(
                          suffix,
                          style: AppText.s(
                            13,
                            c: AppColors.textSecondary,
                            lh: 22,
                          ),
                        ),
                      ],
                    ],
                  ),
                ],
              ),
            ),
          ),
        ),
        ?widget.trailing,
      ],
    );
  }
}

/// Nút "Đủ" gắn liền bên phải ô Thực nhận trên điện thoại: bấm là điền đúng số trên phiếu, bấm
/// lần nữa thì bỏ. Đang đủ thì nền xanh nhạt.
class FullSegment extends StatelessWidget {
  const FullSegment({super.key, required this.value, required this.onChanged});

  final bool value;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) {
    const right = Radius.circular(AppRadius.lg - 1);
    const radius = BorderRadius.only(topRight: right, bottomRight: right);
    return Semantics(
      checked: value,
      button: true,
      child: Material(
        color: value ? AppColors.primarySoft : AppColors.subtle,
        borderRadius: radius,
        child: InkWell(
          borderRadius: radius,
          onTap: () => onChanged(!value),
          child: Container(
            width: 50,
            decoration: BoxDecoration(
              border: Border(left: BorderSide(color: AppColors.borderStrong)),
            ),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                AppCheckbox(value: value, size: 21),
                const SizedBox(height: 2),
                Text(
                  'Đủ',
                  style: AppText.s(
                    12.5,
                    w: AppText.semibold,
                    c: value ? AppColors.primaryText : AppColors.textLabel,
                    lh: 16,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Ô "Ghi chú" của một dòng hàng ở C02: một hàng thấp, chữ "Ghi chú" nằm sẵn trong ô nên gõ rồi
/// vẫn biết là ô gì. Ghi chú dài thì ô tự cao thêm, tối đa ba hàng. [inTable]: ô trong bảng trên
/// tablet, đầu cột đã ghi "Ghi chú" nên ô chỉ có chữ gợi ý và cao bằng các ô bên cạnh.
class LineNoteField extends StatefulWidget {
  const LineNoteField({
    super.key,
    required this.controller,
    required this.onChanged,
    this.inTable = false,
  });

  final TextEditingController controller;
  final ValueChanged<String> onChanged;
  final bool inTable;

  @override
  State<LineNoteField> createState() => _LineNoteFieldState();
}

class _LineNoteFieldState extends State<LineNoteField> {
  final _focus = FocusNode();
  bool _focused = false;

  @override
  void initState() {
    super.initState();
    _focus.addListener(() => setState(() => _focused = _focus.hasFocus));
  }

  @override
  void dispose() {
    _focus.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: _focus.requestFocus,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 150),
        decoration: BoxDecoration(
          color: AppColors.surface,
          borderRadius: BorderRadius.circular(AppRadius.lg),
          border: Border.all(
            color: _focused ? AppColors.primary : AppColors.borderStrong,
          ),
          boxShadow: _focused
              ? [BoxShadow(color: AppColors.primaryRing, spreadRadius: 3)]
              : null,
        ),
        padding: EdgeInsets.symmetric(
          horizontal: 10,
          vertical: widget.inTable ? 13 : 8,
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (!widget.inTable) ...[
              Text(
                'Ghi chú',
                style: AppText.s(12.5, c: AppColors.textSecondary, lh: 20),
              ),
              const SizedBox(width: 8),
            ],
            Expanded(
              child: TextField(
                controller: widget.controller,
                focusNode: _focus,
                minLines: 1,
                maxLines: 3,
                textInputAction: TextInputAction.done,
                inputFormatters: [LengthLimitingTextInputFormatter(500)],
                onChanged: widget.onChanged,
                style: AppText.s(14, lh: 20),
                decoration: InputDecoration(
                  isCollapsed: true,
                  border: InputBorder.none,
                  hintText: widget.inTable ? 'Nhập ghi chú' : null,
                  hintStyle: AppText.s(14, c: AppColors.placeholder, lh: 20),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Hai dòng trong một ô của bảng trên tablet: số chính, dưới là phần quy đổi hay đơn vị
/// ("12 thùng" / "120 kg"). [muted]: chưa có số nên chữ nhạt.
class TwoLineCell extends StatelessWidget {
  const TwoLineCell(this.main, {super.key, this.sub, this.muted = false});

  final String main;
  final String? sub;
  final bool muted;

  @override
  Widget build(BuildContext context) => Column(
    mainAxisSize: MainAxisSize.min,
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(
        main,
        style: muted
            ? AppText.s(15, c: AppColors.textSecondary, lh: 21)
            : AppText.s(15, w: AppText.semibold, lh: 21),
      ),
      if (sub case final sub?)
        Text(sub, style: AppText.s(12.5, c: AppColors.textSecondary, lh: 17)),
    ],
  );
}

/// Nút ảnh, video vuông của một dòng hàng: máy ảnh, dưới là "Ảnh", "2 ảnh", "3 tệp".
/// [busy]: đang tải tệp lên.
class MediaSquareButton extends StatelessWidget {
  const MediaSquareButton({
    super.key,
    required this.label,
    required this.onTap,
    this.busy = false,
  });

  final String label;
  final VoidCallback onTap;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    return SizedBox.square(
      dimension: 48,
      child: Material(
        color: AppColors.surface,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.lg),
          side: BorderSide(color: AppColors.borderStrong),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              if (busy)
                const AppSpinner(size: 18)
              else
                const AppIcon(AppIcons.camera, size: 19),
              const SizedBox(height: 2),
              FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  busy ? 'Đang tải' : label,
                  maxLines: 1,
                  style: AppText.s(11, c: AppColors.textLabel, lh: 14),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Số lượng gõ tay: chữ số, một dấu phẩy (hoặc chấm) và tối đa 3 chữ số lẻ.
class QtyInputFormatter extends TextInputFormatter {
  static final _pattern = RegExp(r'^\d{0,7}([.,]\d{0,3})?$');

  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) => _pattern.hasMatch(newValue.text) ? newValue : oldValue;
}

/// Nút "Quay lại" ở đầu trang tablet (C02, C04).
class TabletBackButton extends StatelessWidget {
  const TabletBackButton({super.key, required this.onPressed});
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => AppButton(
    label: 'Quay lại',
    icon: AppIcons.back,
    variant: ButtonVariant.secondary,
    height: 44,
    fontSize: 14,
    padding: const EdgeInsets.symmetric(horizontal: 14),
    onPressed: onPressed,
  );
}

/// Trạng thái trống lớn nằm trong thẻ trắng (I04, I05). Cỡ theo Figma:
/// điện thoại vòng 68, chữ 18 / 14.5; tablet vòng 72, chữ 19 / 15.
class EmptyCardState extends StatelessWidget {
  const EmptyCardState({
    super.key,
    required this.icon,
    required this.title,
    required this.message,
    this.action,
  });

  final AppIcons icon;
  final String title;
  final String message;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final circle = tablet ? 72.0 : 68.0;
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      alignment: Alignment.center,
      padding: const EdgeInsets.all(24),
      child: SingleChildScrollView(
        child: ConstrainedBox(
          constraints: BoxConstraints(maxWidth: tablet ? 430 : 290),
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
                  color: AppColors.textSecondary,
                ),
              ),
              const SizedBox(height: 16),
              Text(
                title,
                textAlign: TextAlign.center,
                style: AppText.s(
                  tablet ? 19 : 18,
                  w: AppText.semibold,
                  lh: tablet ? 27.5 : 23.5,
                ),
              ),
              const SizedBox(height: 7.5),
              Text(
                message,
                textAlign: TextAlign.center,
                style: AppText.s(
                  tablet ? 15 : 14.5,
                  c: AppColors.textSecondary,
                  lh: tablet ? 22.5 : 22,
                ),
              ),
              if (action != null) ...[const SizedBox(height: 18), action!],
            ],
          ),
        ),
      ),
    );
  }
}

/// Thẻ khung xương lúc đang tải danh sách (phong cách khung H02).
class SkeletonListCard extends StatelessWidget {
  const SkeletonListCard({super.key, this.lines = 2});
  final int lines;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const FractionallySizedBox(
                  widthFactor: 0.55,
                  child: Skeleton(height: 16, radius: 8),
                ),
                for (var i = 0; i < lines; i++) ...[
                  const SizedBox(height: 12),
                  FractionallySizedBox(
                    widthFactor: i.isEven ? 0.8 : 0.5,
                    child: const Skeleton(height: 12, radius: 6),
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(width: 16),
          const Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Skeleton(width: 72, height: 22, radius: 8),
              SizedBox(height: 12),
              Skeleton(width: 56, height: 12, radius: 6),
            ],
          ),
        ],
      ),
    );
  }
}

/// Bảng kiểu tablet có màu từng dòng (dòng thiếu nền cam nhạt, dòng chưa kiểm nền xám).
/// Giống `AppTable` nhưng cho chọn màu và chiều cao tối thiểu riêng từng dòng.
class FlexTable extends StatelessWidget {
  const FlexTable({
    super.key,
    required this.columns,
    required this.rows,
    this.gap = 24,
    this.edge = 20,
  });

  final List<TableCol> columns;
  final List<FlexTableRow> rows;

  /// Khoảng cách giữa hai cột, và từ cột đầu, cột cuối tới mép bảng.
  final double gap;
  final double edge;

  Widget _cell(int i, Widget child) {
    final col = columns[i];
    final aligned = Align(
      alignment: switch (col.align) {
        TextAlign.right || TextAlign.end => Alignment.centerRight,
        TextAlign.center => Alignment.center,
        _ => Alignment.centerLeft,
      },
      child: child,
    );
    final padded = Padding(
      padding: EdgeInsets.only(
        left: i == 0 ? edge : gap / 2,
        right: i == columns.length - 1 ? edge : gap / 2,
      ),
      child: aligned,
    );
    return col.width != null
        ? SizedBox(width: col.width, child: padded)
        : Expanded(flex: col.flex, child: padded);
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      clipBehavior: Clip.antiAlias,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            color: AppColors.subtle,
            height: 38.5,
            child: Row(
              children: [
                for (var i = 0; i < columns.length; i++)
                  _cell(
                    i,
                    Text(
                      columns[i].label,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.s(
                        12.5,
                        w: AppText.medium,
                        c: AppColors.textSecondary,
                        lh: 18,
                      ),
                    ),
                  ),
              ],
            ),
          ),
          for (var r = 0; r < rows.length; r++) ...[
            const HDivider(),
            Material(
              color: rows[r].color,
              child: InkWell(
                onTap: rows[r].onTap,
                child: ConstrainedBox(
                  constraints: BoxConstraints(minHeight: rows[r].minHeight),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 10),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          children: [
                            for (var i = 0; i < columns.length; i++)
                              _cell(i, rows[r].cells[i]),
                          ],
                        ),
                        if (rows[r].below case final below?)
                          Padding(
                            padding: EdgeInsets.fromLTRB(edge, 8, edge, 0),
                            child: below,
                          ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class FlexTableRow {
  const FlexTableRow({
    required this.cells,
    this._color,
    this.minHeight = 52,
    this.onTap,
    this.below,
  });
  final List<Widget> cells;
  final Color? _color;
  Color get color => _color ?? AppColors.surface;
  final double minHeight;
  final VoidCallback? onTap;

  /// Nội dung trải hết bề ngang dưới các ô của dòng (ghi chú của dòng).
  final Widget? below;
}

/// Hộp nhiều dòng nhãn và giá trị có xuống dòng (hộp xác nhận C03).
/// Nhãn bị giới hạn bề rộng [labelMaxWidth]; giá trị dồn phải và tự xuống dòng.
class KeyValueBox extends StatelessWidget {
  const KeyValueBox({super.key, required this.rows, this.labelMaxWidth = 96});

  final List<(String, String)> rows;
  final double labelMaxWidth;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: AppColors.divider),
      ),
      child: Column(
        children: [
          for (var i = 0; i < rows.length; i++)
            Container(
              decoration: BoxDecoration(
                border: i == 0
                    ? null
                    : Border(top: BorderSide(color: AppColors.divider)),
              ),
              padding: const EdgeInsets.symmetric(
                horizontal: 14,
                vertical: 10.5,
              ),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  ConstrainedBox(
                    constraints: BoxConstraints(maxWidth: labelMaxWidth),
                    child: Text(
                      rows[i].$1,
                      style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Text(
                      rows[i].$2,
                      textAlign: TextAlign.right,
                      style: AppText.s(15, w: AppText.semibold, lh: 22),
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
