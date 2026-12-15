import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/layout.dart';
import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';

/// Ô nhập số gọn cao 46 dùng trong thẻ và bảng (Thực nhận, Giá bán mặc định, Giá cho lái).
/// Khác `AppTextField` ở chỗ đổi được màu viền ([warn] = viền cam #C2410C như Figma).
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
  });

  final TextEditingController controller;
  final String? hint;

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
      padding: const EdgeInsets.symmetric(horizontal: 14),
      alignment: Alignment.centerRight,
      child: TextField(
        controller: widget.controller,
        focusNode: _focus,
        keyboardType: widget.decimal
            ? const TextInputType.numberWithOptions(decimal: true)
            : TextInputType.number,
        textAlign: TextAlign.right,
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
        style: AppText.s(16, lh: 23),
        decoration: InputDecoration(
          isCollapsed: true,
          border: InputBorder.none,
          hintText: widget.hint,
          hintStyle: AppText.s(16, c: AppColors.placeholder, lh: 23),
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

/// Nút ảnh, video của một dòng hàng ("2 ảnh", "1 video", "Thêm").
/// [busy]: đang tải tệp lên, hiện vòng quay thay biểu tượng máy ảnh.
class MediaButton extends StatelessWidget {
  const MediaButton({
    super.key,
    required this.label,
    this.onTap,
    this.height = 46,
    this.busy = false,
  });

  final String label;
  final VoidCallback? onTap;
  final double height;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    return SizedBox(
      height: height,
      child: Material(
        color: AppColors.surface,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.lg),
          side: BorderSide(color: AppColors.borderStrong),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: tablet
                ? const EdgeInsets.fromLTRB(12, 0, 14, 0)
                : const EdgeInsets.fromLTRB(10, 0, 12, 0),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (busy)
                  AppSpinner(size: tablet ? 18 : 17)
                else
                  AppIcon(AppIcons.camera, size: tablet ? 20 : 19),
                SizedBox(width: tablet ? 8 : 6),
                Flexible(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(
                      tablet ? 14 : 13.5,
                      lh: tablet ? 20.5 : 19.5,
                    ),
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
  const FlexTable({super.key, required this.columns, required this.rows});

  final List<TableCol> columns;
  final List<FlexTableRow> rows;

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
        left: i == 0 ? 20 : 12,
        right: i == columns.length - 1 ? 20 : 12,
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
                            padding: const EdgeInsets.fromLTRB(20, 8, 20, 0),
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

  /// Nội dung trải hết bề ngang dưới các ô của dòng (ô ghi chú của dòng nhận thiếu).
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
