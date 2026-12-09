import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/display.dart';
import 'reports_screen.dart';
import 'widgets/more_widgets.dart';

/// G00 Thêm (chỉ điện thoại): thẻ ca đang mở, Đơn hàng, Báo cáo, Thông báo, Tài khoản,
/// đăng xuất.
/// Thẻ ca và số thông báo chưa đọc lấy từ phiên đăng nhập (`GET /me`).
/// Trên tablet các mục này nằm ở thanh bên nên đường dẫn này hiện màn Báo cáo.
class MoreScreen extends StatelessWidget {
  const MoreScreen({super.key});

  @override
  Widget build(BuildContext context) {
    if (isTablet(context)) return const ReportsScreen();
    final s = AppSession.instance;
    return ListenableBuilder(
      listenable: s,
      builder: (context, _) => AppPage(
        tab: NavTab.more,
        title: 'Thêm',
        subtitle: '${s.staffName}, nhân viên ${s.stallName}',
        background: Colors.white,
        body: ListView(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
          children: [
            _ShiftCard(shift: s.shift),
            const SizedBox(height: 12),
            AppCard(
              child: Column(
                children: [
                  _MenuRow(
                    icon: AppIcons.history,
                    title: 'Đơn hàng',
                    subtitle: 'Xem lại đơn đã bán, lọc theo ca và khách',
                    onTap: () => context.push(NavTab.orders.path),
                  ),
                  const HDivider(),
                  _MenuRow(
                    icon: AppIcons.chart,
                    title: 'Báo cáo của sạp',
                    subtitle: 'Doanh thu và lợi nhuận của sạp',
                    onTap: () => context.push(NavTab.reports.path),
                  ),
                  const HDivider(),
                  _MenuRow(
                    icon: AppIcons.bell,
                    title: 'Thông báo',
                    subtitle: 'Phiếu mới, nhắc việc',
                    trailing: s.unreadNotifications > 0
                        ? StatusTag(
                            '${s.unreadNotifications} chưa đọc',
                            tone: TagTone.orange,
                          )
                        : null,
                    onTap: () => context.push(NavTab.notifications.path),
                  ),
                  const HDivider(),
                  _MenuRow(
                    icon: AppIcons.user,
                    title: 'Tài khoản',
                    subtitle: 'Mật khẩu, vân tay hoặc khuôn mặt',
                    onTap: () => context.push(NavTab.account.path),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 12),
            const LogoutButton(),
          ],
        ),
      ),
    );
  }
}

/// Thẻ "Ca ngày 08/12 [Đang mở]": bấm để sang màn ca (chốt ca, xem ca trước).
class _ShiftCard extends StatelessWidget {
  const _ShiftCard({required this.shift});

  /// Ca đang mở trong phiên; null khi sạp chưa có ca mở.
  final SessionShift? shift;

  @override
  Widget build(BuildContext context) {
    final s = shift;
    return AppCard(
      padding: const EdgeInsets.fromLTRB(14, 14, 10, 14.5),
      onTap: () => context.push(NavTab.shift.path),
      child: Row(
        children: [
          IconTile(
            AppIcons.clock,
            size: 44,
            bg: s != null ? AppColors.primarySoft : AppColors.avatarBg,
            fg: s != null ? AppColors.primaryText : AppColors.textLabel,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Wrap(
                  spacing: 10,
                  runSpacing: 4,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Text(
                      s != null
                          ? 'Ca ngày ${dayMonth(s.workDate)}'
                          : 'Chưa mở ca',
                      style: AppText.s(16.5, w: AppText.semibold, lh: 22.5),
                    ),
                    if (s != null)
                      const StatusTag('Đang mở', tone: TagTone.blue, dot: true),
                  ],
                ),
                Text(
                  s != null
                      ? '${s.ordersCount} đơn, doanh thu ${money(s.revenue)}. '
                            'Bấm để chốt ca và xem ca trước.'
                      : 'Bấm để mở ca mới và xem ca trước.',
                  style: AppText.s(12.5, c: AppColors.textSecondary, lh: 17),
                ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          const AppIcon(
            AppIcons.right,
            size: 18,
            color: AppColors.textSecondary,
          ),
        ],
      ),
    );
  }
}

/// Dòng trong khối Báo cáo / Thông báo / Tài khoản (cao 68).
class _MenuRow extends StatelessWidget {
  const _MenuRow({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.onTap,
    this.trailing,
  });

  final AppIcons icon;
  final String title;
  final String subtitle;
  final VoidCallback onTap;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(14, 13, 10, 13),
        child: Row(
          children: [
            IconTile(icon, size: 42),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: AppText.s(15, w: AppText.semibold, lh: 19.5),
                  ),
                  Text(
                    subtitle,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(
                      12.5,
                      c: AppColors.textSecondary,
                      lh: 16.5,
                    ),
                  ),
                ],
              ),
            ),
            if (trailing != null) ...[const SizedBox(width: 10), trailing!],
            const SizedBox(width: 12),
            const AppIcon(
              AppIcons.right,
              size: 18,
              color: AppColors.textSecondary,
            ),
          ],
        ),
      ),
    );
  }
}
