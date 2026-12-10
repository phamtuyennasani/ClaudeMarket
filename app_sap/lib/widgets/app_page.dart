import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/format.dart';
import '../core/layout.dart';
import '../core/theme.dart';
import '../data/session.dart';
import 'app_icon.dart';
import 'buttons.dart';
import 'display.dart';
import 'offline_banner.dart';

/// Các mục điều hướng. Điện thoại có 5 mục dưới đáy, tablet có thanh bên trái.
enum NavTab {
  sell('/ban-hang', 'Bán hàng', AppIcons.receipt),
  orders(
    '/don',
    'Đơn hàng',
    AppIcons.history,
  ), // tablet; điện thoại vào từ "Thêm"
  receive('/nhan-hang', 'Nhận hàng', AppIcons.truck),
  stock('/ton-kho', 'Tồn kho', AppIcons.package),
  customers('/khach', 'Khách nợ', AppIcons.users),
  more('/them', 'Thêm', AppIcons.menu), // chỉ điện thoại
  shift('/ca', 'Ca', AppIcons.clock), // tablet
  reports('/bao-cao', 'Báo cáo', AppIcons.chart), // tablet
  notifications('/thong-bao', 'Thông báo', AppIcons.bell), // tablet, ghim dưới
  account('/tai-khoan', 'Tài khoản', AppIcons.user); // tablet, ghim dưới

  const NavTab(this.path, this.label, this.icon);
  final String path;
  final String label;
  final AppIcons icon;

  static const phoneTabs = [sell, receive, stock, customers, more];
  static const tabletTop = [
    sell,
    orders,
    receive,
    stock,
    customers,
    shift,
    reports,
  ];
  static const tabletBottom = [notifications, account];

  /// Trên điện thoại, Đơn hàng/Ca/Báo cáo/Thông báo/Tài khoản nằm trong "Thêm".
  NavTab get phoneTab => switch (this) {
    orders || shift || reports || notifications || account => more,
    _ => this,
  };

  int badge(Session s) => switch (this) {
    receive => s.pendingReceipts,
    notifications => s.unreadNotifications,
    more => s.unreadNotifications,
    _ => 0,
  };
}

/// Khung chung của mọi màn sau đăng nhập.
///
/// - Điện thoại: đầu trang trắng (tiêu đề + dòng phụ + nút), nội dung,
///   thanh hành động [phoneBottom] và thanh điều hướng dưới (chỉ ở màn gốc).
///   Màn con (có [onBack]) có nút quay lại và không có thanh điều hướng.
/// - Tablet: thanh bên trái 92, đầu trang 64 (tiêu đề, ca đang mở, nhân viên).
class AppPage extends ConsumerWidget {
  const AppPage({
    super.key,
    required this.tab,
    required this.title,
    this.subtitle,
    required this.body,
    this.phoneActions = const [],
    this.tabletActions,
    this.phoneBottom,
    this.onBack,
    this.showPhoneNav,
    this._background,
    this.tabletShowsBack = false,
    this.showSyncBanner = true,
  });

  final NavTab tab;
  final String title;
  final String? subtitle;
  final Widget body;

  /// Nút vuông bên phải đầu trang điện thoại.
  final List<Widget> phoneActions;

  /// Phần bên phải đầu trang tablet. Mặc định: chip ca đang mở và nhân viên.
  final List<Widget>? tabletActions;

  /// Thanh dưới cùng trên điện thoại (nút "Xem đơn", "Lưu đơn"...).
  final Widget? phoneBottom;

  /// Có giá trị thì đầu trang điện thoại hiện nút quay lại.
  final VoidCallback? onBack;
  final bool? showPhoneNav;
  final Color? _background;
  Color get background => _background ?? AppColors.bg;

  /// Hiện nút quay lại cả trên đầu trang tablet.
  final bool tabletShowsBack;

  /// Dải báo mất mạng, giao dịch chờ gửi dưới đầu trang ([SyncBanner]). Màn Chờ gửi tắt đi.
  final bool showSyncBanner;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    // Phiên đổi (ca, số trên thanh điều hướng) thì khung trang vẽ lại.
    ref.watch(sessionProvider);
    return isTablet(context) ? _tablet(context) : _phone(context);
  }

  Widget _phone(BuildContext context) {
    final showNav = showPhoneNav ?? onBack == null;
    return Scaffold(
      backgroundColor: background,
      body: Column(
        children: [
          Container(
            color: AppColors.surface,
            child: SafeArea(
              bottom: false,
              child: PhoneHeader(
                title: title,
                subtitle: subtitle,
                actions: phoneActions,
                onBack: onBack,
              ),
            ),
          ),
          if (showSyncBanner) const SyncBanner(),
          Expanded(child: body),
          ?phoneBottom,
          if (showNav) PhoneBottomNav(current: tab.phoneTab),
          if (!showNav && phoneBottom == null)
            Container(
              color: background,
              height: MediaQuery.paddingOf(context).bottom,
            ),
        ],
      ),
    );
  }

  Widget _tablet(BuildContext context) {
    return Scaffold(
      backgroundColor: background,
      body: Row(
        children: [
          TabletRail(current: tab),
          Expanded(
            child: Column(
              children: [
                Container(
                  color: AppColors.surface,
                  child: SafeArea(
                    bottom: false,
                    left: false,
                    child: TabletHeader(
                      title: title,
                      subtitle: subtitle,
                      onBack: tabletShowsBack ? onBack : null,
                      actions:
                          tabletActions ??
                          const [ShiftChip(), SizedBox(width: 10), StaffChip()],
                    ),
                  ),
                ),
                if (showSyncBanner) const SyncBanner(),
                Expanded(child: body),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Đầu trang điện thoại: cao 58, viền dưới.
class PhoneHeader extends StatelessWidget {
  const PhoneHeader({
    super.key,
    required this.title,
    this.subtitle,
    this.actions = const [],
    this.onBack,
  });

  final String title;
  final String? subtitle;
  final List<Widget> actions;
  final VoidCallback? onBack;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 58,
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(bottom: BorderSide(color: AppColors.border)),
      ),
      padding: EdgeInsets.only(left: onBack == null ? 16 : 4, right: 14),
      child: Row(
        children: [
          if (onBack != null)
            IconSquareButton(
              icon: AppIcons.back,
              onPressed: onBack,
              bordered: false,
              iconSize: 22,
              tooltip: 'Quay lại',
            ),
          if (onBack != null) const SizedBox(width: 4),
          Expanded(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.s(19, w: AppText.semibold, lh: 24.5),
                ),
                if (subtitle != null)
                  Text(
                    subtitle!,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
                  ),
              ],
            ),
          ),
          for (var i = 0; i < actions.length; i++) ...[
            if (i > 0) const SizedBox(width: 8),
            actions[i],
          ],
        ],
      ),
    );
  }
}

/// Đầu trang tablet: cao 64.
class TabletHeader extends StatelessWidget {
  const TabletHeader({
    super.key,
    required this.title,
    this.subtitle,
    this.actions = const [],
    this.onBack,
  });

  final String title;
  final String? subtitle;
  final List<Widget> actions;
  final VoidCallback? onBack;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 64,
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(bottom: BorderSide(color: AppColors.border)),
      ),
      padding: EdgeInsets.only(left: onBack == null ? 20 : 8, right: 20),
      child: Row(
        children: [
          if (onBack != null) ...[
            IconSquareButton(
              icon: AppIcons.back,
              onPressed: onBack,
              bordered: false,
              iconSize: 22,
              tooltip: 'Quay lại',
            ),
            const SizedBox(width: 4),
          ],
          Expanded(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.s(20, w: AppText.semibold, lh: 25),
                ),
                if (subtitle != null)
                  Text(
                    subtitle!,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
                  ),
              ],
            ),
          ),
          ...actions,
        ],
      ),
    );
  }
}

/// Chip "● Ca 08/12 đang mở" ở đầu trang tablet.
class ShiftChip extends ConsumerWidget {
  const ShiftChip({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final shiftDate = ref.watch(sessionProvider.select((s) => s.shiftDate));
    final open = shiftDate != null;
    return Container(
      height: 40,
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(
        color: open ? AppColors.primaryTint : AppColors.avatarBg,
        borderRadius: BorderRadius.circular(AppRadius.md),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 8,
            height: 8,
            decoration: BoxDecoration(
              color: open ? AppColors.statusDot : AppColors.radioBorder,
              shape: BoxShape.circle,
            ),
          ),
          const SizedBox(width: 8),
          Text(
            open ? 'Ca ${dayMonth(shiftDate)} đang mở' : 'Chưa mở ca',
            style: AppText.s(
              13.5,
              w: AppText.medium,
              c: open ? AppColors.primaryText : AppColors.textLabel,
              lh: 19.5,
            ),
          ),
        ],
      ),
    );
  }
}

/// Chip "[A1] Trần Thị Mai" ở đầu trang tablet.
class StaffChip extends ConsumerWidget {
  const StaffChip({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(sessionProvider);
    return Material(
      color: AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.md),
        side: BorderSide(color: AppColors.border),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => context.go(NavTab.account.path),
        child: Container(
          height: 42,
          padding: const EdgeInsets.only(left: 6, right: 14),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              InitialsAvatar(
                s.stallCode,
                size: 28,
                circle: false,
                color: AppColors.primarySoft,
                textColor: AppColors.primaryText,
              ),
              const SizedBox(width: 8),
              Text(s.staffName, style: AppText.s(13.5, lh: 19.5)),
            ],
          ),
        ),
      ),
    );
  }
}

/// Thanh điều hướng dưới của điện thoại.
class PhoneBottomNav extends ConsumerWidget {
  const PhoneBottomNav({super.key, required this.current});
  final NavTab current;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(sessionProvider);
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: 62,
          child: Row(
            children: [
              for (final t in NavTab.phoneTabs)
                Expanded(
                  child: _PhoneNavItem(
                    tab: t,
                    selected: t == current,
                    badge: t.badge(s),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _PhoneNavItem extends StatelessWidget {
  const _PhoneNavItem({
    required this.tab,
    required this.selected,
    required this.badge,
  });
  final NavTab tab;
  final bool selected;
  final int badge;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () => context.go(tab.path),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Stack(
            clipBehavior: Clip.none,
            children: [
              AnimatedContainer(
                duration: const Duration(milliseconds: 150),
                width: 52,
                height: 28,
                decoration: BoxDecoration(
                  color: selected ? AppColors.primarySoft : Colors.transparent,
                  borderRadius: BorderRadius.circular(14),
                ),
                alignment: Alignment.center,
                child: AppIcon(
                  tab.icon,
                  size: 22,
                  color: selected ? AppColors.primaryText : AppColors.textLabel,
                ),
              ),
              if (badge > 0)
                Positioned(
                  left: 34,
                  top: -3.5,
                  child: CountBadge(badge, size: 17),
                ),
            ],
          ),
          const SizedBox(height: 2),
          Text(
            tab.label,
            style: AppText.s(
              11.5,
              w: selected ? AppText.semibold : AppText.medium,
              c: selected ? AppColors.primaryText : AppColors.textLabel,
              lh: 16.5,
            ),
          ),
        ],
      ),
    );
  }
}

/// Thanh điều hướng bên trái của tablet, rộng 92.
class TabletRail extends ConsumerWidget {
  const TabletRail({super.key, required this.current});
  final NavTab current;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(sessionProvider);
    Widget item(NavTab t) => Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: _RailItem(tab: t, selected: t == current, badge: t.badge(s)),
    );
    return Container(
      width: 92,
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(right: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        right: false,
        child: Column(
          children: [
            const SizedBox(height: 14),
            Container(
              width: 44,
              height: 44,
              decoration: BoxDecoration(
                color: AppColors.primary,
                borderRadius: BorderRadius.circular(13),
              ),
              alignment: Alignment.center,
              child: const AppIcon(
                AppIcons.leaf,
                size: 22,
                color: Colors.white,
              ),
            ),
            const SizedBox(height: 14),
            for (final t in NavTab.tabletTop) item(t),
            const Spacer(),
            for (final t in NavTab.tabletBottom) item(t),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
  }
}

class _RailItem extends StatelessWidget {
  const _RailItem({
    required this.tab,
    required this.selected,
    required this.badge,
  });
  final NavTab tab;
  final bool selected;
  final int badge;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 75,
      height: 68,
      child: Material(
        color: selected ? AppColors.primarySoft : Colors.transparent,
        borderRadius: BorderRadius.circular(AppRadius.card),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () => context.go(tab.path),
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              Positioned(
                top: 11.5,
                left: 0,
                right: 0,
                child: Center(
                  child: AppIcon(
                    tab.icon,
                    size: 24,
                    color: selected
                        ? AppColors.primaryText
                        : AppColors.textLabel,
                  ),
                ),
              ),
              Positioned(
                top: 39,
                left: 0,
                right: 0,
                child: Text(
                  tab.label,
                  textAlign: TextAlign.center,
                  maxLines: 1,
                  style: AppText.s(
                    12,
                    w: selected ? AppText.semibold : AppText.medium,
                    c: selected ? AppColors.primaryText : AppColors.textLabel,
                    lh: 17.5,
                  ),
                ),
              ),
              if (badge > 0)
                Positioned(left: 39, top: 8, child: CountBadge(badge)),
            ],
          ),
        ),
      ),
    );
  }
}

/// Thanh hành động dưới cùng trên điện thoại (viền trên, nền trắng, chừa vùng an toàn).
class PhoneActionBar extends StatelessWidget {
  const PhoneActionBar({
    super.key,
    required this.children,
    this.padding = const EdgeInsets.fromLTRB(16, 12, 16, 12),
  });

  /// Thường là một hoặc hai [AppButton]; mỗi nút được giãn đều.
  final List<Widget> children;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: padding,
          child: Row(
            children: [
              for (var i = 0; i < children.length; i++) ...[
                if (i > 0) const SizedBox(width: 10),
                Expanded(child: children[i]),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
