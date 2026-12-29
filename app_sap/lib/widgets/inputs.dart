import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/format.dart';
import '../core/theme.dart';
import 'app_icon.dart';
import 'buttons.dart';

/// Nhãn phía trên ô nhập ("Số điện thoại", "Giá bán một thùng").
class FieldLabel extends StatelessWidget {
  const FieldLabel(this.text, {super.key, this.trailing});
  final String text;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 7),
      child: Row(
        children: [
          Expanded(
            child: Text(
              text,
              style: AppText.s(
                13.5,
                w: AppText.medium,
                c: AppColors.textLabel,
                lh: 19.5,
              ),
            ),
          ),
          ?trailing,
        ],
      ),
    );
  }
}

/// Dòng gợi ý dưới ô nhập ("Nạp sẵn giá mặc định của lô, sửa được").
class FieldHint extends StatelessWidget {
  const FieldHint(this.text, {super.key, this.error = false});
  final String text;
  final bool error;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 6),
    child: Text(
      text,
      style: AppText.s(
        12.5,
        c: error ? AppColors.danger : AppColors.textSecondary,
        lh: 18,
      ),
    ),
  );
}

/// Ô nhập chuẩn: cao 52, bo 12, viền #CBD6D0; lúc gõ viền xanh và vòng sáng 3px.
class AppTextField extends StatefulWidget {
  const AppTextField({
    super.key,
    this.controller,
    this.hint,
    this.prefix,
    this.suffix,
    this.keyboardType,
    this.obscure = false,
    this.textAlign = TextAlign.start,
    this.height = 52,
    this.fontSize = 16,
    this.fontWeight = AppText.regular,
    this.onChanged,
    this.onSubmitted,
    this.inputFormatters,
    this.autofocus = false,
    this.enabled = true,
    this.error = false,
    this.focusNode,
    this.maxLines = 1,
    this.textInputAction,
    this.forceFocusStyle = false,
  });

  final TextEditingController? controller;
  final String? hint;
  final Widget? prefix;
  final Widget? suffix;
  final TextInputType? keyboardType;
  final bool obscure;
  final TextAlign textAlign;
  final double height;
  final double fontSize;
  final FontWeight fontWeight;
  final ValueChanged<String>? onChanged;
  final ValueChanged<String>? onSubmitted;
  final List<TextInputFormatter>? inputFormatters;
  final bool autofocus;
  final bool enabled;
  final bool error;
  final FocusNode? focusNode;
  final int maxLines;
  final TextInputAction? textInputAction;

  /// Vẽ trạng thái đang chọn kể cả khi chưa có con trỏ (như các khung trong Figma).
  final bool forceFocusStyle;

  @override
  State<AppTextField> createState() => _AppTextFieldState();
}

class _AppTextFieldState extends State<AppTextField> {
  late final FocusNode _focus = widget.focusNode ?? FocusNode();
  bool _focused = false;

  @override
  void initState() {
    super.initState();
    _focus.addListener(_onFocusChange);
  }

  void _onFocusChange() => setState(() => _focused = _focus.hasFocus);

  @override
  void dispose() {
    // Con trỏ của màn cha còn sống sau khi ô này đóng, nên phải tự gỡ.
    _focus.removeListener(_onFocusChange);
    if (widget.focusNode == null) _focus.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final active = _focused || widget.forceFocusStyle;
    final borderColor = widget.error
        ? AppColors.danger
        : active
        ? AppColors.primary
        : AppColors.borderStrong;
    return AnimatedContainer(
      duration: const Duration(milliseconds: 150),
      height: widget.maxLines == 1 ? widget.height : null,
      decoration: BoxDecoration(
        color: widget.enabled ? AppColors.surface : AppColors.subtle,
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: borderColor),
        boxShadow: active && !widget.error
            ? [BoxShadow(color: AppColors.primaryRing, spreadRadius: 3)]
            : null,
      ),
      padding: const EdgeInsets.symmetric(horizontal: 14),
      child: Row(
        children: [
          if (widget.prefix != null) ...[
            widget.prefix!,
            const SizedBox(width: 10),
          ],
          Expanded(
            child: TextField(
              controller: widget.controller,
              focusNode: _focus,
              keyboardType: widget.keyboardType,
              obscureText: widget.obscure,
              obscuringCharacter: '•',
              textAlign: widget.textAlign,
              autofocus: widget.autofocus,
              enabled: widget.enabled,
              maxLines: widget.maxLines,
              onChanged: widget.onChanged,
              onSubmitted: widget.onSubmitted,
              inputFormatters: widget.inputFormatters,
              textInputAction: widget.textInputAction,
              style: AppText.s(
                widget.fontSize,
                w: widget.fontWeight,
                lh: widget.fontSize * 1.45,
              ),
              decoration: InputDecoration(
                isCollapsed: true,
                border: InputBorder.none,
                hintText: widget.hint,
                hintStyle: AppText.s(widget.fontSize, c: AppColors.placeholder),
                contentPadding: EdgeInsets.symmetric(
                  vertical: widget.maxLines == 1 ? 0 : 14,
                ),
              ),
            ),
          ),
          if (widget.suffix != null) ...[
            const SizedBox(width: 10),
            widget.suffix!,
          ],
        ],
      ),
    );
  }
}

/// Ô ghi chú không bắt buộc (đơn hàng, thu nợ, trả hàng, chốt ca). Mặc định một dòng; ghi chú hay
/// dài thì đặt [maxLines] để chữ tự xuống dòng thay vì trôi ngang.
class NoteField extends StatelessWidget {
  const NoteField({
    super.key,
    this.controller,
    required this.hint,
    this.enabled = true,
    this.maxLines = 1,
    this.onChanged,
  });

  final TextEditingController? controller;
  final String hint;
  final bool enabled;
  final int maxLines;
  final ValueChanged<String>? onChanged;

  @override
  Widget build(BuildContext context) => AppTextField(
    controller: controller,
    hint: hint,
    height: 48,
    enabled: enabled,
    maxLines: maxLines,
    // Bàn phím thường kể cả khi nhiều dòng: phím cuối là "Xong", không chèn dấu xuống dòng.
    keyboardType: TextInputType.text,
    textInputAction: TextInputAction.done,
    // Máy chủ nhận tối đa 500 ký tự.
    inputFormatters: [LengthLimitingTextInputFormatter(500)],
    onChanged: onChanged,
  );
}

/// Ô tìm kiếm có kính lúp, cao 48.
class SearchField extends StatelessWidget {
  const SearchField({
    super.key,
    this.hint = 'Tìm sản phẩm, gõ không dấu',
    this.controller,
    this.onChanged,
  });

  final String hint;
  final TextEditingController? controller;
  final ValueChanged<String>? onChanged;

  @override
  Widget build(BuildContext context) {
    return AppTextField(
      controller: controller,
      hint: hint,
      height: 48,
      onChanged: onChanged,
      textInputAction: TextInputAction.search,
      prefix: AppIcon(
        AppIcons.search,
        size: 20,
        color: AppColors.textSecondary,
      ),
    );
  }
}

/// Định dạng tiền khi gõ: 1000000 -> 1.000.000
class MoneyInputFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final digits = newValue.text.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.isEmpty) return const TextEditingValue();
    final text = number(int.parse(digits));
    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: text.length),
    );
  }
}

/// Ô tích vuông 24 × 24 (bo 8), đã chọn thì nền xanh.
class AppCheckbox extends StatelessWidget {
  const AppCheckbox({
    super.key,
    required this.value,
    this.onChanged,
    this.size = 24,
  });
  final bool value;
  final ValueChanged<bool>? onChanged;
  final double size;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onChanged == null ? null : () => onChanged!(!value),
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 150),
        width: size,
        height: size,
        decoration: BoxDecoration(
          color: value ? AppColors.primary : AppColors.surface,
          borderRadius: BorderRadius.circular(size / 3),
          border: Border.all(
            color: value ? AppColors.primary : AppColors.radioBorder,
            width: 1.5,
          ),
        ),
        alignment: Alignment.center,
        child: value
            ? AppIcon(AppIcons.checkBox, size: size * 0.54, color: Colors.white)
            : null,
      ),
    );
  }
}

/// Ô tích kèm chữ, bấm cả dòng.
class CheckboxRow extends StatelessWidget {
  const CheckboxRow({
    super.key,
    required this.value,
    required this.label,
    this.onChanged,
  });
  final bool value;
  final String label;
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onChanged == null ? null : () => onChanged!(!value),
      borderRadius: BorderRadius.circular(8),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Row(
          children: [
            AppCheckbox(value: value, onChanged: onChanged),
            const SizedBox(width: 10),
            Expanded(child: Text(label, style: AppText.s(15, lh: 22))),
          ],
        ),
      ),
    );
  }
}

/// Nút chọn tròn 24 × 24; đã chọn thì viền xanh và chấm xanh 8 × 8.
class AppRadio extends StatelessWidget {
  const AppRadio({super.key, required this.selected, this.size = 24});
  final bool selected;
  final double size;

  @override
  Widget build(BuildContext context) {
    return AnimatedContainer(
      duration: const Duration(milliseconds: 150),
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: AppColors.surface,
        shape: BoxShape.circle,
        border: Border.all(
          color: selected ? AppColors.primary : AppColors.radioBorder,
        ),
      ),
      alignment: Alignment.center,
      child: selected
          ? Container(
              width: size / 3,
              height: size / 3,
              decoration: BoxDecoration(
                color: AppColors.primary,
                shape: BoxShape.circle,
              ),
            )
          : null,
    );
  }
}

/// Thanh chọn kiểu phân đoạn ("Thùng 20 kg | Bịch 10 kg | Ký").
class SegmentedTabs<T> extends StatelessWidget {
  const SegmentedTabs({
    super.key,
    required this.options,
    required this.selected,
    required this.onChanged,
    required this.labelOf,
    this.height = 48,
    this.fill = true,
    this.flexOf,
    this.maxLines = 1,
  });

  final List<T> options;
  final T selected;
  final ValueChanged<T> onChanged;
  final String Function(T) labelOf;
  final double height;

  /// Chia đều bề rộng cho các nút; `false` thì mỗi nút rộng theo chữ
  /// (cách lề 14) và thanh co theo nội dung.
  final bool fill;

  /// Phần bề rộng của từng nút khi [fill], cho nhãn dài ngắn lệch nhau
  /// ("Ghi nợ | Tiền mặt | Chuyển khoản"). Bỏ trống thì chia đều.
  final int Function(T)? flexOf;

  /// Số dòng tối đa của một nút; nhãn dài hơn thì cắt bằng dấu ba chấm.
  final int maxLines;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: height,
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: AppColors.segmentBg,
        borderRadius: BorderRadius.circular(AppRadius.lg),
      ),
      child: Row(
        mainAxisSize: fill ? MainAxisSize.max : MainAxisSize.min,
        children: [
          for (var i = 0; i < options.length; i++) ...[
            if (i > 0) const SizedBox(width: 3),
            _fit(
              options[i],
              GestureDetector(
                onTap: () => onChanged(options[i]),
                behavior: HitTestBehavior.opaque,
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 150),
                  decoration: BoxDecoration(
                    color: options[i] == selected
                        ? AppColors.segmentOn
                        : Colors.transparent,
                    borderRadius: BorderRadius.circular(9),
                    boxShadow: options[i] == selected
                        ? [
                            BoxShadow(
                              color: AppColors.shadow,
                              offset: Offset(0, 1),
                              blurRadius: 1,
                            ),
                          ]
                        : null,
                  ),
                  alignment: Alignment.center,
                  padding: fill
                      ? null
                      : const EdgeInsets.symmetric(horizontal: 14),
                  child: Text(
                    labelOf(options[i]),
                    maxLines: maxLines,
                    textAlign: TextAlign.center,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(
                      14.5,
                      w: AppText.medium,
                      c: options[i] == selected
                          ? AppColors.text
                          : AppColors.textSecondary,
                      lh: 21,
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

  Widget _fit(T option, Widget child) =>
      fill ? Expanded(flex: flexOf?.call(option) ?? 1, child: child) : child;
}

/// Bộ tăng giảm số lượng: [−] [ 2 ] [+] kèm chú thích bên phải.
class QuantityStepper extends StatelessWidget {
  const QuantityStepper({
    super.key,
    required this.value,
    required this.onChanged,
    this.min = 0,
    this.max,
    this.step = 1,
    this.caption,
    this.size = 52,
    this.fieldWidth = 92,
    this.decimals = 3,
  });

  final num value;
  final ValueChanged<num> onChanged;
  final num min;
  final num? max;
  final num step;
  final String? caption;
  final double size;
  final double fieldWidth;

  /// Số chữ số lẻ được gõ khi bấm vào ô số (bán theo ký: 2,5 kg). 0 là chỉ số nguyên.
  final int decimals;

  /// Số sau khi bấm [+]: bội kế tiếp của [step], vượt [max] thì dừng ở [max]
  /// (lô còn 1,866 thùng: 1 → 1,866). Null khi đã ở [max].
  static num? stepUp(num value, {num step = 1, num? max}) {
    final v = _milli(value), s = _milli(step);
    var next = (v ~/ s + 1) * s;
    if (max != null) {
      final m = _milli(max);
      if (v >= m) return null;
      if (next > m) next = m;
    }
    return _fromMilli(next);
  }

  /// Số sau khi bấm [−]: bội liền trước của [step] (1,866 → 1, 2,5 → 2).
  /// Null khi số đó nhỏ hơn [min].
  static num? stepDown(num value, {num step = 1, num min = 0}) {
    final v = _milli(value), s = _milli(step);
    final prev = v % s == 0 ? v - s : v - v % s;
    return prev < _milli(min) ? null : _fromMilli(prev);
  }

  // Tính theo phần nghìn để 1,866 − 1 không thành 0,8659999.
  static int _milli(num n) => (n * 1000).round();
  static num _fromMilli(int n) => n % 1000 == 0 ? n ~/ 1000 : n / 1000;

  /// Bấm vào ô số: hộp gõ số lượng, nhận dấu phẩy hoặc chấm.
  Future<void> _type(BuildContext context) async {
    final result = await showDialog<num>(
      context: context,
      builder: (_) =>
          _QuantityDialog(value: value, min: min, max: max, decimals: decimals),
    );
    if (result != null && result != value) onChanged(result);
  }

  @override
  Widget build(BuildContext context) {
    Widget square(AppIcons icon, VoidCallback? onTap) => SizedBox.square(
      dimension: size,
      child: Material(
        color: AppColors.surface,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.lg),
          side: BorderSide(color: AppColors.borderStrong),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Center(
            child: AppIcon(
              icon,
              size: 20,
              color: onTap == null ? AppColors.radioBorder : AppColors.text,
            ),
          ),
        ),
      ),
    );

    final down = stepDown(value, step: step, min: min);
    final up = stepUp(value, step: step, max: max);
    return Row(
      children: [
        square(AppIcons.minus, down == null ? null : () => onChanged(down)),
        const SizedBox(width: 10),
        Semantics(
          button: true,
          label: 'Gõ số lượng',
          child: GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: () => _type(context),
            child: Container(
              width: fieldWidth,
              height: size,
              decoration: BoxDecoration(
                color: AppColors.surface,
                borderRadius: BorderRadius.circular(AppRadius.lg),
                border: Border.all(color: AppColors.primary),
                boxShadow: [
                  BoxShadow(color: AppColors.primaryRing, spreadRadius: 3),
                ],
              ),
              alignment: Alignment.center,
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  qty(value),
                  style: AppText.s(22, w: AppText.semibold, lh: 32),
                ),
              ),
            ),
          ),
        ),
        const SizedBox(width: 10),
        square(AppIcons.plus, up == null ? null : () => onChanged(up)),
        if (caption != null) ...[
          const SizedBox(width: 10),
          Flexible(
            child: Text(
              caption!,
              style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
            ),
          ),
        ],
      ],
    );
  }
}

/// Bàn phím số trên tablet (màn thanh toán, thu nợ): 1-9, 000, 0, xóa.
class NumberPad extends StatelessWidget {
  const NumberPad({
    super.key,
    required this.onKey,
    this.keyHeight = 54,
    this.gap = 10,
  });

  /// Nhận '0'..'9', '000' hoặc 'del'.
  final ValueChanged<String> onKey;
  final double keyHeight;
  final double gap;

  @override
  Widget build(BuildContext context) {
    const keys = [
      '1',
      '2',
      '3',
      '4',
      '5',
      '6',
      '7',
      '8',
      '9',
      '000',
      '0',
      'del',
    ];
    return LayoutBuilder(
      builder: (context, c) {
        final w = (c.maxWidth - gap * 2) / 3;
        return Wrap(
          spacing: gap,
          runSpacing: gap,
          children: [
            for (final k in keys)
              SizedBox(
                width: w,
                height: keyHeight,
                child: Material(
                  color: AppColors.surface,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(AppRadius.lg),
                    side: BorderSide(color: AppColors.borderStrong),
                  ),
                  clipBehavior: Clip.antiAlias,
                  child: InkWell(
                    onTap: () => onKey(k),
                    child: Center(
                      child: k == 'del'
                          ? const AppIcon(AppIcons.del, size: 22)
                          : Text(
                              k,
                              style: AppText.s(19, w: AppText.medium, lh: 27.5),
                            ),
                    ),
                  ),
                ),
              ),
          ],
        );
      },
    );
  }
}

class _QuantityDialog extends StatefulWidget {
  const _QuantityDialog({
    required this.value,
    required this.min,
    required this.max,
    required this.decimals,
  });

  final num value;
  final num min;
  final num? max;
  final int decimals;

  @override
  State<_QuantityDialog> createState() => _QuantityDialogState();
}

class _QuantityDialogState extends State<_QuantityDialog> {
  late final _controller = TextEditingController(text: qty(widget.value))
    ..selection = TextSelection(
      baseOffset: 0,
      extentOffset: qty(widget.value).length,
    );
  String? _error;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _submit() {
    // Số lượng không cần dấu phân cách hàng nghìn: phẩy hay chấm đều là dấu thập phân.
    final text = _controller.text.trim().replaceAll(' ', '');
    final parsed = num.tryParse(text.replaceAll(',', '.'));
    final max = widget.max;
    String? error;
    if (parsed == null) {
      error = 'Gõ một số, ví dụ 2,5.';
    } else if (parsed < widget.min) {
      error = 'Ít nhất ${qty(widget.min)}.';
    } else if (max != null && parsed > max) {
      error = 'Nhiều nhất ${qty(max)}.';
    }
    if (error != null) {
      setState(() => _error = error);
      return;
    }
    final factor = _pow10(widget.decimals);
    final rounded = (parsed! * factor).round() / factor;
    Navigator.of(
      context,
    ).pop(rounded == rounded.roundToDouble() ? rounded.toInt() : rounded);
  }

  static int _pow10(int n) => n <= 0 ? 1 : 10 * _pow10(n - 1);

  @override
  Widget build(BuildContext context) {
    final max = widget.max;
    return Dialog(
      backgroundColor: AppColors.surface,
      surfaceTintColor: AppColors.surface,
      insetPadding: const EdgeInsets.all(24),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.dialog),
      ),
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 360),
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                'Số lượng',
                style: AppText.s(19, w: AppText.semibold, lh: 26),
              ),
              const SizedBox(height: 12),
              AppTextField(
                controller: _controller,
                autofocus: true,
                textAlign: TextAlign.right,
                fontSize: 22,
                fontWeight: AppText.semibold,
                error: _error != null,
                keyboardType: TextInputType.numberWithOptions(
                  decimal: widget.decimals > 0,
                ),
                inputFormatters: [
                  FilteringTextInputFormatter.allow(
                    RegExp(widget.decimals > 0 ? r'[0-9.,]' : r'[0-9]'),
                  ),
                ],
                onChanged: (_) {
                  if (_error != null) setState(() => _error = null);
                },
                onSubmitted: (_) => _submit(),
              ),
              if (_error != null)
                FieldHint(_error!, error: true)
              else if (max != null)
                FieldHint(
                  widget.min >= 1
                      ? 'Từ ${qty(widget.min)} tới ${qty(max)}.'
                      : 'Tối đa ${qty(max)}.',
                ),
              const SizedBox(height: 16),
              Row(
                children: [
                  Expanded(
                    child: AppButton(
                      label: 'Quay lại',
                      variant: ButtonVariant.secondary,
                      onPressed: () => Navigator.of(context).pop(),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: AppButton(label: 'Xong', onPressed: _submit),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
