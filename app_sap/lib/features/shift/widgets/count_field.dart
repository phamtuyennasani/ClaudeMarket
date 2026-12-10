import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/theme.dart';
import '../../../widgets/inputs.dart';

/// Tone viền của ô nhập trong bảng đếm tồn.
enum CountFieldTone {
  normal,

  /// Ô đếm của lô đang hao hụt: viền cam #C2410C ([AppColors.badge]).
  attention,

  /// Đếm vượt số trên sổ hoặc thiếu ghi chú: viền đỏ.
  error,
}

/// Ô nhập cao 46, bo 12 của màn chốt ca (số đếm được, ghi chú hao hụt, khoản chi).
///
/// Bản cục bộ vì [AppTextField] chưa cho đặt màu viền riêng (viền cam cho lô hao hụt).
class CountField extends StatefulWidget {
  const CountField({
    super.key,
    required this.controller,
    this.hint,
    this.number = false,
    this.money = false,
    this.unit,
    this.compact = false,
    this.tone = CountFieldTone.normal,
    this.onChanged,
    this.textInputAction,
  });

  final TextEditingController controller;
  final String? hint;

  /// Ô số lượng: căn phải, bàn phím số, cho gõ số lẻ (2,5).
  final bool number;

  /// Ô số tiền: căn phải, bàn phím số, chèn dấu chấm nghìn khi gõ, có chữ "đ" ở cuối.
  /// Đọc lại bằng `parseMoney`.
  final bool money;

  /// Đơn vị in mờ ở cuối ô số lượng ("kg", "bó").
  final String? unit;

  /// Ô phụ thấp hơn (40, chữ 14.5, bo 10), như ô ghi chú của khoản chi khác.
  final bool compact;
  final CountFieldTone tone;
  final ValueChanged<String>? onChanged;
  final TextInputAction? textInputAction;

  /// Đọc "2,5" hoặc "2.5" ra 2.5; trống thì null.
  static double? parseQty(String text) {
    final t = text.trim().replaceAll(',', '.');
    if (t.isEmpty) return null;
    return double.tryParse(t);
  }

  /// 80 -> "80", 2.5 -> "2,5".
  /// Không chèn dấu chấm nghìn để [parseQty] đọc lại được.
  static String formatQty(double? value) {
    if (value == null) return '';
    if (value == value.roundToDouble()) return value.toInt().toString();
    return value
        .toStringAsFixed(3)
        .replaceFirst(RegExp(r'0+$'), '')
        .replaceAll('.', ',');
  }

  @override
  State<CountField> createState() => _CountFieldState();
}

class _CountFieldState extends State<CountField> {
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
    final border = switch (widget.tone) {
      CountFieldTone.error => AppColors.danger,
      CountFieldTone.attention => AppColors.badge,
      CountFieldTone.normal =>
        _focused ? AppColors.primary : AppColors.borderStrong,
    };
    final ring = _focused && widget.tone == CountFieldTone.normal;
    final fontSize = widget.compact ? 14.5 : 16.0;
    return AnimatedContainer(
      duration: const Duration(milliseconds: 150),
      height: widget.compact ? 40 : 46,
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(widget.compact ? 10 : AppRadius.lg),
        border: Border.all(color: border),
        boxShadow: ring
            ? const [BoxShadow(color: AppColors.primaryRing, spreadRadius: 3)]
            : null,
      ),
      padding: EdgeInsets.symmetric(horizontal: widget.compact ? 12 : 14),
      alignment: Alignment.center,
      child: TextField(
        controller: widget.controller,
        focusNode: _focus,
        textAlign: widget.number || widget.money
            ? TextAlign.end
            : TextAlign.start,
        keyboardType: widget.money
            ? TextInputType.number
            : widget.number
            ? const TextInputType.numberWithOptions(decimal: true)
            : TextInputType.text,
        inputFormatters: widget.money
            ? [MoneyInputFormatter()]
            : widget.number
            ? [FilteringTextInputFormatter.allow(RegExp(r'[0-9.,]'))]
            : null,
        textInputAction: widget.textInputAction,
        onChanged: widget.onChanged,
        style: AppText.s(fontSize, lh: 23),
        decoration: InputDecoration(
          isCollapsed: true,
          border: InputBorder.none,
          hintText: widget.hint,
          hintStyle: AppText.s(fontSize, c: AppColors.placeholder, lh: 23),
          suffixText: widget.money ? 'đ' : widget.unit,
          suffixStyle: AppText.s(fontSize, c: AppColors.textSecondary, lh: 23),
        ),
      ),
    );
  }
}
