import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../core/theme.dart';
import 'app_icon.dart';

/// Thẻ trắng viền #DFE6E2, bo 14.
class AppCard extends StatelessWidget {
  const AppCard({
    super.key,
    required this.child,
    this.padding = EdgeInsets.zero,
    this._color,
    this._borderColor,
    this.radius = AppRadius.card,
    this.onTap,
    this.selected = false,
    this.attention = false,
  });

  final Widget child;
  final EdgeInsets padding;
  final Color? _color;
  Color get color => _color ?? AppColors.surface;
  final Color? _borderColor;
  Color get borderColor => _borderColor ?? AppColors.border;
  final double radius;
  final VoidCallback? onTap;

  /// Viền xanh và vòng sáng (thẻ sản phẩm "Trong đơn", lô đang chọn).
  final bool selected;

  /// Viền cam, nền kem (phiếu cần nhận, dòng lệch số).
  final bool attention;

  @override
  Widget build(BuildContext context) {
    final border = selected
        ? AppColors.primary
        : attention
        ? AppColors.attentionBorder
        : borderColor;
    final bg = attention ? AppColors.attentionBg : color;
    return Material(
      color: bg,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(radius),
        side: BorderSide(color: border),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(padding: padding, child: child),
      ),
    );
  }
}

enum TagTone { success, warn, orange, blue, teal, purple, neutral, danger }

/// Nhãn trạng thái bo 7: "Trong đơn", "Trả một phần", "Đang mở"...
class StatusTag extends StatelessWidget {
  const StatusTag(
    this.label, {
    super.key,
    this.tone = TagTone.success,
    this.dot = false,
    this.fontSize = 12.5,
  });

  final String label;
  final TagTone tone;
  final bool dot;
  final double fontSize;

  static (Color, Color) colors(TagTone tone) => switch (tone) {
    TagTone.success => (AppColors.primarySoft, AppColors.primaryText),
    TagTone.warn => (AppColors.warnBg, AppColors.warnText),
    TagTone.orange => (AppColors.orangeBg, AppColors.orangeText),
    TagTone.blue => (AppColors.blueBg, AppColors.blueText),
    TagTone.teal => (AppColors.tealBg, AppColors.tealText),
    TagTone.purple => (AppColors.purpleBg, AppColors.purpleText),
    TagTone.neutral => (AppColors.avatarBg, AppColors.textLabel),
    TagTone.danger => (AppColors.dangerBg, AppColors.danger),
  };

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = colors(tone);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 2.5),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(AppRadius.sm),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (dot) ...[
            Container(
              width: 7,
              height: 7,
              decoration: BoxDecoration(color: fg, shape: BoxShape.circle),
            ),
            const SizedBox(width: 6),
          ],
          // Ô hẹp (cột bảng trên tablet 1024): chữ thu nhỏ vừa ô thay vì tràn.
          Flexible(
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(
                label,
                maxLines: 1,
                style: AppText.s(
                  fontSize,
                  w: AppText.semibold,
                  c: fg,
                  lh: fontSize * 1.32,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

enum CalloutTone { success, warn, danger, info }

/// Hộp ghi chú có biểu tượng ("Sửa được khi ca còn mở...").
class Callout extends StatelessWidget {
  const Callout(
    this.text, {
    super.key,
    this.tone = CalloutTone.success,
    this.icon,
    this.child,
  });

  final String text;
  final CalloutTone tone;
  final AppIcons? icon;

  /// Thay cho [text] khi cần nội dung nhiều dòng có định dạng.
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    final (bg, fg, defaultIcon) = switch (tone) {
      CalloutTone.success => (
        AppColors.primaryTint,
        AppColors.primaryInk,
        AppIcons.info,
      ),
      CalloutTone.warn => (
        AppColors.cautionBg,
        AppColors.cautionText,
        AppIcons.alert,
      ),
      CalloutTone.danger => (
        AppColors.dangerBg,
        AppColors.dangerInk,
        AppIcons.alert,
      ),
      CalloutTone.info => (AppColors.blueBg, AppColors.blueInk, AppIcons.info),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(AppRadius.lg),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.only(top: 2),
            child: AppIcon(icon ?? defaultIcon, size: 18, color: fg),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: DefaultTextStyle(
              style: AppText.s(14, c: fg, lh: 20.5),
              child: child ?? Text(text),
            ),
          ),
        ],
      ),
    );
  }
}

/// Một dòng nhãn và giá trị trong khối tổng ("Tổng tiền   1.515.000đ").
class SummaryLine {
  const SummaryLine(
    this.label,
    this.value, {
    this.emphasis = false,
    this.valueColor,
  });
  final String label;
  final String value;

  /// Dòng đầu nổi bật: giá trị chữ to hơn.
  final bool emphasis;
  final Color? valueColor;
}

/// Khối nhiều dòng nhãn và giá trị, có đường kẻ giữa các dòng.
class SummaryBox extends StatelessWidget {
  const SummaryBox({
    super.key,
    required this.lines,
    this.emphasisSize = 19,
    this._borderColor,
  });

  final List<SummaryLine> lines;
  final double emphasisSize;
  final Color? _borderColor;
  Color get borderColor => _borderColor ?? AppColors.divider;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: borderColor),
      ),
      child: Column(
        children: [
          for (var i = 0; i < lines.length; i++)
            Container(
              decoration: BoxDecoration(
                border: i == 0
                    ? null
                    : Border(top: BorderSide(color: borderColor)),
              ),
              padding: EdgeInsets.symmetric(
                horizontal: 14,
                vertical: lines[i].emphasis ? 11 : 11.5,
              ),
              child: _SummaryRow(line: lines[i], emphasisSize: emphasisSize),
            ),
        ],
      ),
    );
  }
}

/// Một dòng của [SummaryBox]. Nhãn và giá trị đủ chỗ thì mỗi bên một dòng
/// ("Ghi nợ từ đơn này   2.790.000đ"). Thiếu chỗ thì giá trị giữ nguyên một dòng
/// nếu nhãn vẫn còn ít nhất 1/3 bề ngang; giá trị dài (tên khách, tên máy)
/// thì xuống dòng ở phần còn lại thay vì tràn.
class _SummaryRow extends StatelessWidget {
  const _SummaryRow({required this.line, required this.emphasisSize});
  final SummaryLine line;
  final double emphasisSize;

  static const _gap = 12.0;

  @override
  Widget build(BuildContext context) {
    final labelStyle = AppText.s(15, c: AppColors.textSecondary, lh: 22);
    final valueStyle = AppText.s(
      line.emphasis ? emphasisSize : 15,
      w: AppText.semibold,
      c: line.valueColor ?? AppColors.text,
      lh: line.emphasis ? emphasisSize * 1.45 : 22,
    );
    final scaler = MediaQuery.textScalerOf(context);
    // Đo như Text vẽ: gộp kiểu chữ mặc định (khoảng cách chữ của theme...).
    final base = DefaultTextStyle.of(context).style;
    double natural(String text, TextStyle style) {
      final painter = TextPainter(
        text: TextSpan(text: text, style: base.merge(style)),
        textDirection: TextDirection.ltr,
        textScaler: scaler,
        maxLines: 1,
      )..layout();
      final w = painter.width.ceilToDouble();
      painter.dispose();
      return w;
    }

    return LayoutBuilder(
      builder: (context, constraints) {
        final avail = constraints.maxWidth - _gap;
        final labelW = natural(line.label, labelStyle);
        final valueW = natural(line.value, valueStyle);
        final width = math.min(labelW, math.max(avail - valueW, avail / 3));
        return Row(
          children: [
            SizedBox(
              width: width,
              child: Text(line.label, style: labelStyle),
            ),
            const SizedBox(width: _gap),
            Expanded(
              child: Text(
                line.value,
                textAlign: TextAlign.right,
                style: valueStyle,
              ),
            ),
          ],
        );
      },
    );
  }
}

/// Tiêu đề nhỏ của một nhóm ("Quy cách bán", "Lô còn hàng").
class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key, this.trailing, this.size = 16.5});
  final String text;
  final Widget? trailing;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: Text(
            text,
            style: AppText.s(size, w: AppText.semibold, lh: size * 1.45),
          ),
        ),
        ?trailing,
      ],
    );
  }
}

/// Ô chữ viết tắt tên ("ÚM", "A1").
class InitialsAvatar extends StatelessWidget {
  const InitialsAvatar(
    this.text, {
    super.key,
    this.size = 32,
    this.circle = true,
    this._color,
    this._textColor,
  });

  final String text;
  final double size;
  final bool circle;
  final Color? _color;
  Color get color => _color ?? AppColors.avatarBg;
  final Color? _textColor;
  Color get textColor => _textColor ?? AppColors.textLabel;

  static String initialsOf(String name) {
    final words = name
        .trim()
        .split(RegExp(r'\s+'))
        .where((w) => w.isNotEmpty)
        .toList();
    if (words.isEmpty) return '';
    final picked = words.length <= 2 ? words : words.sublist(words.length - 2);
    return picked.map((w) => w.characters.first.toUpperCase()).join();
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: color,
        borderRadius: BorderRadius.circular(circle ? size / 2 : 8),
      ),
      alignment: Alignment.center,
      child: Text(
        text,
        style: AppText.s(11, w: AppText.semibold, c: textColor, lh: 16),
      ),
    );
  }
}

/// Ô biểu tượng vuông bo góc dùng trong danh sách ("Thêm", thông báo).
class IconTile extends StatelessWidget {
  const IconTile(
    this.icon, {
    super.key,
    this.size = 44,
    this.iconSize = 22,
    this._bg,
    this._fg,
  });

  final AppIcons icon;
  final double size;
  final double iconSize;
  final Color? _bg;
  Color get bg => _bg ?? AppColors.avatarBg;
  final Color? _fg;
  Color get fg => _fg ?? AppColors.textLabel;

  @override
  Widget build(BuildContext context) => Container(
    width: size,
    height: size,
    decoration: BoxDecoration(
      color: bg,
      borderRadius: BorderRadius.circular(AppRadius.lg),
    ),
    alignment: Alignment.center,
    child: AppIcon(icon, size: iconSize, color: fg),
  );
}

/// Dòng danh sách bấm được: [ô biểu tượng] tiêu đề / mô tả ... [phần phải] [›].
class NavRow extends StatelessWidget {
  const NavRow({
    super.key,
    required this.title,
    this.subtitle,
    this.leading,
    this.trailing,
    this.onTap,
    this.showChevron = true,
    this.padding = const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
  });

  final String title;
  final String? subtitle;
  final Widget? leading;
  final Widget? trailing;
  final VoidCallback? onTap;
  final bool showChevron;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: padding,
        child: Row(
          children: [
            if (leading != null) ...[leading!, const SizedBox(width: 12)],
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: AppText.s(15.5, w: AppText.semibold, lh: 22),
                  ),
                  if (subtitle != null)
                    Text(
                      subtitle!,
                      style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
                    ),
                ],
              ),
            ),
            if (trailing != null) ...[const SizedBox(width: 10), trailing!],
            if (showChevron) ...[
              const SizedBox(width: 8),
              AppIcon(AppIcons.right, size: 18, color: AppColors.textSecondary),
            ],
          ],
        ),
      ),
    );
  }
}

/// Đường kẻ ngang mảnh.
class HDivider extends StatelessWidget {
  const HDivider({super.key, this._color, this.indent = 0});
  final Color? _color;
  Color get color => _color ?? AppColors.divider;
  final double indent;

  @override
  Widget build(BuildContext context) => Container(
    height: 1,
    margin: EdgeInsets.only(left: indent),
    color: color,
  );
}

/// Khối xương nhấp nháy lúc đang tải (H01, H02).
class Skeleton extends StatefulWidget {
  const Skeleton({super.key, this.width, this.height = 14, this.radius = 7});
  final double? width;
  final double height;
  final double radius;

  @override
  State<Skeleton> createState() => _SkeletonState();
}

class _SkeletonState extends State<Skeleton>
    with SingleTickerProviderStateMixin {
  late final _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1400),
  )..repeat();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: _c,
      builder: (context, _) {
        final t = _c.value * 3 - 1;
        return Container(
          width: widget.width,
          height: widget.height,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(widget.radius),
            gradient: LinearGradient(
              begin: Alignment(-1 - t, 0),
              end: Alignment(1 - t, 0),
              colors: [
                AppColors.skeleton,
                AppColors.skeletonHighlight,
                AppColors.skeleton,
              ],
              stops: const [0.25, 0.4, 0.6],
            ),
          ),
        );
      },
    );
  }
}

/// Trạng thái trống (I01 - I08): biểu tượng tròn, tiêu đề, mô tả, nút.
class EmptyState extends StatelessWidget {
  const EmptyState({
    super.key,
    required this.icon,
    required this.title,
    this.message,
    this.action,
    this._iconBg,
    this._iconColor,
  });

  final AppIcons icon;
  final String title;
  final String? message;
  final Widget? action;
  final Color? _iconBg;
  Color get iconBg => _iconBg ?? AppColors.primarySoft;
  final Color? _iconColor;
  Color get iconColor => _iconColor ?? AppColors.primaryText;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 360),
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 64,
                height: 64,
                decoration: BoxDecoration(
                  color: iconBg,
                  shape: BoxShape.circle,
                ),
                alignment: Alignment.center,
                child: AppIcon(icon, size: 28, color: iconColor),
              ),
              const SizedBox(height: 16),
              Text(
                title,
                textAlign: TextAlign.center,
                style: AppText.s(17, w: AppText.semibold, lh: 24.5),
              ),
              if (message != null) ...[
                const SizedBox(height: 6),
                Text(
                  message!,
                  textAlign: TextAlign.center,
                  style: AppText.s(14, c: AppColors.textSecondary, lh: 20.5),
                ),
              ],
              if (action != null) ...[const SizedBox(height: 18), action!],
            ],
          ),
        ),
      ),
    );
  }
}

/// Chữ trong ô bảng: cỡ 15, một dòng.
Widget cellText(String text, {Color? color, FontWeight w = AppText.regular}) =>
    Text(
      text,
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
      style: AppText.s(15, w: w, c: color, lh: 22),
    );

/// Cột của bảng trên tablet.
class TableCol {
  const TableCol(
    this.label, {
    this.flex = 1,
    this.align = TextAlign.start,
    this.width,
  });
  final String label;
  final int flex;
  final TextAlign align;

  /// Bề rộng cố định; nếu có thì bỏ qua [flex].
  final double? width;
}

/// Bảng kiểu tablet: đầu bảng nền #F7F9F8, các dòng kẻ #EDF1EF.
class AppTable extends StatelessWidget {
  const AppTable({
    super.key,
    required this.columns,
    required this.rows,
    this.onRowTap,
    this.rowHeight,
    this.highlightRow,
    this.attentionRows = const {},
    this.bordered = true,
    this.footerRow,
  });

  final List<TableCol> columns;
  final List<List<Widget>> rows;

  /// Dòng cộng cuối bảng, nền #F7F9F8, cao 48 ("Cộng 7 ngày").
  final List<Widget>? footerRow;
  final ValueChanged<int>? onRowTap;
  final double? rowHeight;
  final int? highlightRow;
  final Set<int> attentionRows;
  final bool bordered;

  Widget _cell(TableCol col, Widget child, int index) {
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
        left: index == 0 ? 20 : 12,
        right: index == columns.length - 1 ? 20 : 12,
      ),
      child: aligned,
    );
    return col.width != null
        ? SizedBox(width: col.width, child: padded)
        : Expanded(flex: col.flex, child: padded);
  }

  @override
  Widget build(BuildContext context) {
    final header = Container(
      color: AppColors.subtle,
      height: 38.5,
      child: Row(
        children: [
          for (var i = 0; i < columns.length; i++)
            _cell(
              columns[i],
              Text(
                columns[i].label,
                style: AppText.s(
                  12.5,
                  w: AppText.medium,
                  c: AppColors.textSecondary,
                  lh: 18,
                ),
              ),
              i,
            ),
        ],
      ),
    );
    final table = Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        header,
        const HDivider(),
        for (var r = 0; r < rows.length; r++) ...[
          Material(
            color: highlightRow == r
                ? AppColors.primaryTint
                : attentionRows.contains(r)
                ? AppColors.attentionRow
                : AppColors.surface,
            child: InkWell(
              onTap: onRowTap == null ? null : () => onRowTap!(r),
              hoverColor: AppColors.rowHover,
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: rowHeight ?? 52),
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 10),
                  child: Row(
                    children: [
                      for (var i = 0; i < columns.length; i++)
                        _cell(columns[i], rows[r][i], i),
                    ],
                  ),
                ),
              ),
            ),
          ),
          if (r < rows.length - 1) const HDivider(),
        ],
        if (footerRow case final footer?) ...[
          const HDivider(),
          Container(
            color: AppColors.subtle,
            constraints: const BoxConstraints(minHeight: 48),
            padding: const EdgeInsets.symmetric(vertical: 10),
            child: Row(
              children: [
                for (var i = 0; i < columns.length; i++)
                  _cell(columns[i], footer[i], i),
              ],
            ),
          ),
        ],
      ],
    );
    if (!bordered) return table;
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      clipBehavior: Clip.antiAlias,
      child: table,
    );
  }
}

/// Ô số liệu tóm tắt ở đầu màn tablet ("Số đơn 15 đơn").
class StatTile extends StatelessWidget {
  const StatTile({
    super.key,
    required this.label,
    required this.value,
    this.caption,
    this._valueColor,
  });
  final String label;
  final String value;
  final String? caption;
  final Color? _valueColor;
  Color get valueColor => _valueColor ?? AppColors.text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: AppText.s(13, c: AppColors.textSecondary, lh: 19)),
          const SizedBox(height: 2),
          Text(
            value,
            style: AppText.s(20, w: AppText.semibold, c: valueColor, lh: 28),
          ),
          if (caption != null)
            Text(
              caption!,
              style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
            ),
        ],
      ),
    );
  }
}
