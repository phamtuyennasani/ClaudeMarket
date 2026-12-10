import 'package:flutter/material.dart';

import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/display.dart';

export '../../../widgets/offline_banner.dart' show OfflineBanner;

/// Khung trắng viền có trạng thái trống ở giữa (I01 chưa có hàng, I02 không có kết quả).
class EmptyCard extends StatelessWidget {
  const EmptyCard({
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
    return CardFrame(
      child: EmptyState(
        icon: icon,
        title: title,
        message: message,
        iconBg: AppColors.avatarBg,
        iconColor: AppColors.textLabel,
        action: action,
      ),
    );
  }
}

/// Khung trắng viền, nội dung ở giữa, cuộn được khi khung thấp (trạng thái trống, lỗi tải).
class CardFrame extends StatelessWidget {
  const CardFrame({super.key, required this.child});
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      child: LayoutBuilder(
        builder: (context, box) => SingleChildScrollView(
          child: ConstrainedBox(
            constraints: BoxConstraints(
              minWidth: box.maxWidth,
              minHeight: box.maxHeight,
            ),
            child: Center(child: child),
          ),
        ),
      ),
    );
  }
}
