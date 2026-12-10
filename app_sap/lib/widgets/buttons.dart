import 'package:flutter/material.dart';

import '../core/theme.dart';
import 'app_icon.dart';

enum ButtonVariant {
  /// Nền xanh, chữ trắng ("Đăng nhập", "Thêm vào đơn").
  primary,

  /// Nền trắng, viền #CBD6D0 ("Hủy", "Khách trả hàng").
  secondary,

  /// Nền trắng, viền đỏ nhạt, chữ đỏ ("Đăng xuất khỏi máy này").
  danger,

  /// Nền đỏ đặc, dùng cho hành động không hoàn tác ("Đảo thu nợ").
  dangerSolid,

  /// Không viền, không nền.
  ghost,
}

class AppButton extends StatelessWidget {
  const AppButton({
    super.key,
    required this.label,
    this.onPressed,
    this.variant = ButtonVariant.primary,
    this.icon,
    this.height = 48,
    this.expand = false,
    this.loading = false,
    this.fontSize = 15.5,
    this.padding = const EdgeInsets.symmetric(horizontal: 18),
  });

  final String label;
  final VoidCallback? onPressed;
  final ButtonVariant variant;
  final AppIcons? icon;
  final double height;
  final bool expand;
  final bool loading;
  final double fontSize;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    final (bg, fg, border) = switch (variant) {
      ButtonVariant.primary => (AppColors.primary, Colors.white, null),
      ButtonVariant.secondary => (
        AppColors.surface,
        AppColors.text,
        AppColors.borderStrong,
      ),
      ButtonVariant.danger => (
        AppColors.surface,
        AppColors.danger,
        AppColors.dangerBorder,
      ),
      ButtonVariant.dangerSolid => (AppColors.dangerFill, Colors.white, null),
      ButtonVariant.ghost => (Colors.transparent, AppColors.primaryText, null),
    };
    final disabled = onPressed == null && !loading;
    final weight =
        variant == ButtonVariant.primary || variant == ButtonVariant.dangerSolid
        ? AppText.semibold
        : AppText.medium;

    final content = Row(
      mainAxisSize: expand ? MainAxisSize.max : MainAxisSize.min,
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        if (loading) ...[
          _Spinner(color: fg),
          const SizedBox(width: 10),
        ] else if (icon != null) ...[
          AppIcon(icon!, size: 20, color: fg),
          const SizedBox(width: 8),
        ],
        Flexible(
          child: Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(fontSize, w: weight, c: fg, lh: 22.5),
          ),
        ),
      ],
    );

    return Opacity(
      opacity: disabled ? 0.45 : 1,
      child: SizedBox(
        height: height,
        width: expand ? double.infinity : null,
        child: Material(
          color: bg,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(AppRadius.lg),
            side: border == null ? BorderSide.none : BorderSide(color: border),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: loading ? null : onPressed,
            child: Padding(padding: padding, child: content),
          ),
        ),
      ),
    );
  }
}

class _Spinner extends StatefulWidget {
  const _Spinner({required this.color});
  final Color color;

  @override
  State<_Spinner> createState() => _SpinnerState();
}

class _SpinnerState extends State<_Spinner>
    with SingleTickerProviderStateMixin {
  late final _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 900),
  )..repeat();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => RotationTransition(
    turns: _c,
    child: AppIcon(AppIcons.spinner, size: 20, color: widget.color),
  );
}

/// Biểu tượng quay tròn lúc đang lưu (dùng lại ngoài nút).
class AppSpinner extends StatelessWidget {
  const AppSpinner({super.key, this._color, this.size = 20});
  final Color? _color;
  Color get color => _color ?? AppColors.primary;
  final double size;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: size,
    child: FittedBox(child: _Spinner(color: color)),
  );
}

/// Nút vuông 44 × 44 có viền ở đầu trang (lịch sử, chuông).
class IconSquareButton extends StatelessWidget {
  const IconSquareButton({
    super.key,
    required this.icon,
    this.onPressed,
    this.badge,
    this.bordered = true,
    this.size = 44,
    this.iconSize = 20,
    this._color,
    this.tooltip,
  });

  final AppIcons icon;
  final VoidCallback? onPressed;
  final int? badge;
  final bool bordered;
  final double size;
  final double iconSize;
  final Color? _color;
  Color get color => _color ?? AppColors.text;
  final String? tooltip;

  @override
  Widget build(BuildContext context) {
    final button = SizedBox.square(
      dimension: size,
      child: Material(
        color: bordered ? AppColors.surface : Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.lg),
          side: bordered
              ? BorderSide(color: AppColors.border)
              : BorderSide.none,
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onPressed,
          child: Center(
            child: AppIcon(icon, size: iconSize, color: color),
          ),
        ),
      ),
    );
    final withBadge = badge == null || badge == 0
        ? button
        : Stack(
            clipBehavior: Clip.none,
            children: [
              button,
              Positioned(left: size - 15, top: -5, child: CountBadge(badge!)),
            ],
          );
    return tooltip == null
        ? withBadge
        : Tooltip(message: tooltip!, child: withBadge);
  }
}

/// Chấm số màu cam (số thông báo, số phiếu cần làm).
class CountBadge extends StatelessWidget {
  const CountBadge(this.count, {super.key, this.size = 18});
  final int count;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Container(
      constraints: BoxConstraints(minWidth: size),
      height: size,
      padding: const EdgeInsets.symmetric(horizontal: 4),
      decoration: BoxDecoration(
        color: AppColors.badge,
        borderRadius: BorderRadius.circular(size / 2),
        border: Border.all(color: Colors.white, width: 0),
      ),
      alignment: Alignment.center,
      child: Text(
        '$count',
        style: AppText.s(
          size > 17 ? 11 : 10.5,
          w: AppText.bold,
          c: Colors.white,
          lh: size,
        ),
      ),
    );
  }
}

/// Nút chip lựa chọn nhanh ("Đủ 1.515.000đ", "500.000đ").
class ChoiceChipButton extends StatelessWidget {
  const ChoiceChipButton({
    super.key,
    required this.label,
    required this.selected,
    this.onTap,
    this.height = 42,
  });

  final String label;
  final bool selected;
  final VoidCallback? onTap;
  final double height;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: height,
      child: Material(
        color: selected ? AppColors.primaryTint : AppColors.surface,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.md),
          side: BorderSide(
            color: selected ? AppColors.primary : AppColors.borderStrong,
          ),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 13),
            child: Center(
              widthFactor: 1,
              child: Text(
                label,
                style: AppText.s(
                  14,
                  w: AppText.medium,
                  c: selected ? AppColors.primaryText : AppColors.text,
                  lh: 20,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
