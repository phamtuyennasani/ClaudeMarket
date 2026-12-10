import 'package:flutter/material.dart';

import '../../../core/layout.dart';
import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/display.dart';

/// Bóng của hộp thoại giữa màn: 0 24 32 rgba(16,41,31,.32).
BoxShadow get kDialogShadow => BoxShadow(
  color: AppColors.shadowStrong,
  offset: Offset(0, 24),
  blurRadius: 32,
);

/// Mở [IconDialog] (hoặc hộp thoại giữa màn khác) với nền mờ chung của app.
Future<T?> showCenterDialog<T>(
  BuildContext context, {
  required WidgetBuilder builder,
  bool dismissible = true,
}) {
  return showDialog<T>(
    context: context,
    barrierColor: AppColors.scrim,
    barrierDismissible: dismissible,
    builder: builder,
  );
}

/// Hộp thoại giữa màn có ô biểu tượng tròn, tiêu đề, lời nhắn, khối tóm tắt và hai nút
/// (A01 "Lần sau đăng nhập bằng vân tay...", F03 "Chốt ca ngày ...?").
///
/// - Điện thoại: rộng 346, bo 20, lề 18, biểu tượng nằm trên tiêu đề.
/// - Tablet: rộng 500, bo 18, lề 22, biểu tượng nằm bên trái tiêu đề.
///
/// Cả hai khổ đều là hộp giữa màn như Figma (không phải ngăn trượt dưới).
class IconDialog extends StatelessWidget {
  const IconDialog({
    super.key,
    required this.icon,
    this._iconBg,
    this._iconColor,
    required this.title,
    required this.message,
    this.lines = const [],
    required this.actions,
  });

  final AppIcons icon;
  final Color? _iconBg;
  Color get iconBg => _iconBg ?? AppColors.primarySoft;
  final Color? _iconColor;
  Color get iconColor => _iconColor ?? AppColors.primaryText;
  final String title;
  final String message;
  final List<SummaryLine> lines;

  /// Thường là nút phụ ("Để sau", "Hủy") rồi nút chính; các nút giãn đều.
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final pad = tablet ? 22.0 : 18.0;
    final radius = tablet ? AppRadius.dialog : 20.0;

    final circle = Container(
      width: 48,
      height: 48,
      decoration: BoxDecoration(color: iconBg, shape: BoxShape.circle),
      alignment: Alignment.center,
      child: AppIcon(icon, size: 22, color: iconColor),
    );
    final titleText = Text(
      title,
      style: AppText.s(
        tablet ? 19 : 18.5,
        w: AppText.semibold,
        lh: tablet ? 24.5 : 24,
      ),
    );
    final messageText = Text(
      message,
      style: AppText.s(15, c: AppColors.textLabel, lh: 22.5),
    );

    final header = tablet
        ? Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              circle,
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [titleText, const SizedBox(height: 4), messageText],
                ),
              ),
            ],
          )
        : Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              circle,
              const SizedBox(height: 14),
              titleText,
              const SizedBox(height: 5.5),
              messageText,
            ],
          );

    final gap = tablet ? 16.0 : 14.0;
    return Dialog(
      backgroundColor: Colors.transparent,
      elevation: 0,
      insetPadding: EdgeInsets.symmetric(
        horizontal: tablet ? 40 : 22,
        vertical: 24,
      ),
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: tablet ? 500 : 346),
        child: Container(
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(radius),
            boxShadow: [kDialogShadow],
          ),
          clipBehavior: Clip.antiAlias,
          child: SingleChildScrollView(
            padding: EdgeInsets.all(pad),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                header,
                if (lines.isNotEmpty) ...[
                  SizedBox(height: gap),
                  SummaryBox(lines: lines, emphasisSize: 15),
                ],
                SizedBox(height: gap),
                Row(
                  children: [
                    for (var i = 0; i < actions.length; i++) ...[
                      if (i > 0) const SizedBox(width: 10),
                      Expanded(child: actions[i]),
                    ],
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
