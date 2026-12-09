import 'package:flutter/material.dart';

import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/display.dart';
import '../sell_data.dart';

/// Dải đỏ "Mất kết nối mạng" (A07). Điện thoại: hai dòng dưới đầu trang; tablet: một dòng.
class OfflineBanner extends StatelessWidget {
  const OfflineBanner({super.key, required this.message, this.onRetry});

  final String message;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    return Container(
      color: kOfflineBannerBg,
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 10.5),
      child: Row(
        children: [
          const AppIcon(AppIcons.wifiOff, size: 18, color: Colors.white),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              message,
              style: AppText.s(13.5, c: Colors.white, lh: 18),
            ),
          ),
          const SizedBox(width: 10),
          SizedBox(
            height: 36,
            child: Material(
              color: Colors.transparent,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(9),
                side: const BorderSide(color: kOfflineButtonBorder),
              ),
              clipBehavior: Clip.antiAlias,
              child: InkWell(
                onTap: onRetry,
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 13),
                  child: Center(
                    widthFactor: 1,
                    child: Text(
                      'Thử lại',
                      style: AppText.s(
                        13.5,
                        w: AppText.semibold,
                        c: Colors.white,
                        lh: 18,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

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
