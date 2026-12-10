import 'package:flutter/material.dart';

import '../core/layout.dart';
import '../core/theme.dart';
import 'app_icon.dart';
import 'buttons.dart';

export 'toast.dart' show ToastTone, showToast;

/// Đầu hộp thoại: tiêu đề, dòng phụ, nút đóng.
class ModalHeader extends StatelessWidget {
  const ModalHeader({
    super.key,
    required this.title,
    this.subtitle,
    this.titleSize = 19,
    this.subtitleSize = 13.5,
    this.subtitleHeight = 19.5,
    this.padding = const EdgeInsets.fromLTRB(22, 18, 14, 12),
    this.bordered = false,
  });

  final String title;
  final String? subtitle;
  final double titleSize;

  /// Cỡ chữ và chiều cao dòng của dòng phụ: hộp giữa 13,5/19,5,
  /// ngăn trượt điện thoại 13/19 (Figma).
  final double subtitleSize;
  final double subtitleHeight;
  final EdgeInsets padding;
  final bool bordered;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        border: bordered
            ? Border(bottom: BorderSide(color: AppColors.divider))
            : null,
      ),
      padding: padding,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: AppText.s(
                    titleSize,
                    w: AppText.semibold,
                    lh: titleSize * 1.45,
                  ),
                ),
                if (subtitle != null) ...[
                  const SizedBox(height: 2),
                  Text(
                    subtitle!,
                    style: AppText.s(
                      subtitleSize,
                      c: AppColors.textSecondary,
                      lh: subtitleHeight,
                    ),
                  ),
                ],
              ],
            ),
          ),
          IconSquareButton(
            icon: AppIcons.x,
            bordered: false,
            iconSize: 22,
            tooltip: 'Đóng',
            onPressed: () => Navigator.of(context).maybePop(),
          ),
        ],
      ),
    );
  }
}

/// Chân hộp thoại có viền trên.
/// Điện thoại: các nút giãn đều. Tablet: các nút gọn, dồn về bên phải.
class ModalFooter extends StatelessWidget {
  const ModalFooter({
    super.key,
    required this.actions,
    this.stretch,
    this.leading,
  });

  final List<Widget> actions;

  /// Mặc định giãn đều trên điện thoại và dồn phải trên tablet.
  final bool? stretch;

  /// Nội dung bên trái chân hộp thoại trên tablet (ví dụ dòng tổng tiền).
  final Widget? leading;

  @override
  Widget build(BuildContext context) {
    final expand = stretch ?? !isTablet(context);
    return Container(
      decoration: BoxDecoration(
        border: Border(top: BorderSide(color: AppColors.divider)),
      ),
      padding: EdgeInsets.fromLTRB(
        isTablet(context) ? 22 : 16,
        12,
        isTablet(context) ? 22 : 16,
        12,
      ),
      child: SafeArea(
        top: false,
        child: Row(
          children: [
            if (leading != null)
              Expanded(child: leading!)
            else if (!expand)
              const Spacer(),
            for (var i = 0; i < actions.length; i++) ...[
              if (i > 0) const SizedBox(width: 10),
              if (expand) Expanded(child: actions[i]) else actions[i],
            ],
          ],
        ),
      ),
    );
  }
}

/// Mở hộp thoại theo khổ màn:
/// - điện thoại: ngăn trượt từ dưới lên, bo trên 22, có thanh kéo;
/// - tablet: hộp giữa màn rộng [tabletWidth], bo 18.
///
/// [builder] dựng phần thân (có thể cuộn); [footer] là chân cố định.
Future<T?> showAppModal<T>(
  BuildContext context, {
  required String title,
  String? subtitle,
  required WidgetBuilder builder,
  WidgetBuilder? footer,
  double tabletWidth = 660,
  EdgeInsets? bodyPadding,
  bool dismissible = true,
  double? tabletTop,
}) {
  if (isTablet(context)) {
    return showDialog<T>(
      context: context,
      barrierDismissible: dismissible,
      barrierColor: AppColors.scrim,
      builder: (context) => Dialog(
        backgroundColor: AppColors.surface,
        // [tabletTop]: hộp sát trên (chừa chỗ cho ô chọn mở xuống), không giữa màn.
        alignment: tabletTop == null ? null : Alignment.topCenter,
        insetPadding: tabletTop == null
            ? const EdgeInsets.all(24)
            : EdgeInsets.fromLTRB(24, tabletTop, 24, 24),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.dialog),
        ),
        clipBehavior: Clip.antiAlias,
        child: ConstrainedBox(
          constraints: BoxConstraints(
            maxWidth: tabletWidth,
            minWidth: tabletWidth,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ModalHeader(title: title, subtitle: subtitle),
              Flexible(
                child: SingleChildScrollView(
                  padding:
                      bodyPadding ?? const EdgeInsets.fromLTRB(22, 0, 22, 18),
                  child: builder(context),
                ),
              ),
              if (footer != null) footer(context),
            ],
          ),
        ),
      ),
    );
  }
  return showModalBottomSheet<T>(
    context: context,
    isScrollControlled: true,
    isDismissible: dismissible,
    enableDrag: dismissible,
    useSafeArea: true,
    backgroundColor: AppColors.surface,
    barrierColor: AppColors.scrim,
    shape: const RoundedRectangleBorder(
      borderRadius: BorderRadius.vertical(
        top: Radius.circular(AppRadius.sheet),
      ),
    ),
    clipBehavior: Clip.antiAlias,
    builder: (context) => Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const SheetHandle(),
          ModalHeader(
            title: title,
            subtitle: subtitle,
            titleSize: 18.5,
            subtitleSize: 13,
            subtitleHeight: 19,
            padding: const EdgeInsets.fromLTRB(16, 10, 8, 4),
          ),
          Flexible(
            child: SingleChildScrollView(
              padding: bodyPadding ?? const EdgeInsets.fromLTRB(16, 8, 16, 16),
              child: builder(context),
            ),
          ),
          if (footer != null) footer(context),
        ],
      ),
    ),
  );
}

/// Thanh kéo 40 × 5 ở đầu ngăn trượt điện thoại.
class SheetHandle extends StatelessWidget {
  const SheetHandle({super.key});

  @override
  Widget build(BuildContext context) => Center(
    child: Container(
      margin: const EdgeInsets.only(top: 8),
      width: 40,
      height: 5,
      decoration: BoxDecoration(
        color: AppColors.borderStrong,
        borderRadius: BorderRadius.circular(2.5),
      ),
    ),
  );
}

/// Ngăn bên phải trên tablet (chi tiết đơn, sổ nợ...), rộng [width].
Future<T?> showSideSheet<T>(
  BuildContext context, {
  required String title,
  String? subtitle,
  required WidgetBuilder builder,
  WidgetBuilder? footer,
  double width = 520,
}) {
  return showGeneralDialog<T>(
    context: context,
    barrierDismissible: true,
    barrierLabel: 'Đóng',
    barrierColor: AppColors.scrim,
    transitionDuration: const Duration(milliseconds: 220),
    pageBuilder: (context, _, _) => Align(
      alignment: Alignment.centerRight,
      child: Material(
        color: AppColors.surface,
        elevation: 0,
        child: Container(
          width: width,
          height: double.infinity,
          decoration: BoxDecoration(
            color: AppColors.surface,
            boxShadow: [
              BoxShadow(
                color: AppColors.shadowMid,
                offset: Offset(-16, 0),
                blurRadius: 24,
              ),
            ],
          ),
          child: SafeArea(
            left: false,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ModalHeader(
                  title: title,
                  subtitle: subtitle,
                  bordered: true,
                  padding: const EdgeInsets.fromLTRB(22, 18, 14, 14),
                ),
                Expanded(
                  child: SingleChildScrollView(
                    padding: const EdgeInsets.fromLTRB(22, 16, 22, 18),
                    child: builder(context),
                  ),
                ),
                if (footer != null) footer(context),
              ],
            ),
          ),
        ),
      ),
    ),
    transitionBuilder: (context, animation, _, child) => SlideTransition(
      position: Tween(
        begin: const Offset(1, 0),
        end: Offset.zero,
      ).animate(CurvedAnimation(parent: animation, curve: Curves.easeOutCubic)),
      child: child,
    ),
  );
}

/// Hộp xác nhận ngắn. Trả về true khi bấm nút xác nhận.
Future<bool> showConfirm(
  BuildContext context, {
  required String title,
  String? message,
  Widget? content,
  required String confirmLabel,
  String cancelLabel = 'Quay lại',
  bool danger = false,
  AppIcons? confirmIcon,
}) async {
  final result = await showAppModal<bool>(
    context,
    title: title,
    tabletWidth: 480,
    builder: (context) =>
        content ??
        Text(
          message ?? '',
          style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
        ),
    footer: (context) => ModalFooter(
      actions: [
        AppButton(
          label: cancelLabel,
          variant: ButtonVariant.secondary,
          onPressed: () => Navigator.of(context).pop(false),
        ),
        AppButton(
          label: confirmLabel,
          icon: confirmIcon,
          variant: danger ? ButtonVariant.dangerSolid : ButtonVariant.primary,
          onPressed: () => Navigator.of(context).pop(true),
        ),
      ],
    ),
  );
  return result ?? false;
}

/// Hủy [notifiers] khi nội dung hộp/ngăn rời cây, tức là sau hiệu ứng đóng.
///
/// Không hủy lúc Future của `showAppModal`/`showModalBottomSheet` xong: khi đó hộp
/// vẫn đang chạy hiệu ứng đóng, còn dựng lại và còn nghe các notifier này.
class DisposeOnUnmount extends StatefulWidget {
  const DisposeOnUnmount({
    super.key,
    required this.notifiers,
    required this.child,
  });

  final List<ChangeNotifier> notifiers;
  final Widget child;

  @override
  State<DisposeOnUnmount> createState() => _DisposeOnUnmountState();
}

class _DisposeOnUnmountState extends State<DisposeOnUnmount> {
  @override
  void dispose() {
    for (final n in widget.notifiers) {
      n.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.child;
}
