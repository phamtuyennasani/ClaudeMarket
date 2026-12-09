import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/layout.dart';
import 'account_screen.dart';
import 'more_screen.dart';
import 'notifications_screen.dart';
import 'reports_screen.dart';

/// Thêm (G00, chỉ điện thoại), Báo cáo (G01, I08), Thông báo (G02, I07), Tài khoản (G03).
///
/// Điện thoại: `/them` là mục "Thêm" ở thanh dưới, ba màn còn lại là màn con của nó.
/// Tablet: ba màn là mục gốc ở thanh bên; `/them` chuyển sang `/bao-cao`.
final moreRoutes = <RouteBase>[
  GoRoute(
    path: '/them',
    redirect: (context, state) {
      final width = MediaQuery.maybeSizeOf(context)?.width;
      return width != null && width >= kTabletBreakpoint ? '/bao-cao' : null;
    },
    pageBuilder: (context, state) => tabPage(const MoreScreen()),
  ),
  GoRoute(
    path: '/bao-cao',
    pageBuilder: (context, state) => _subPage(context, const ReportsScreen()),
  ),
  // Báo cáo với hộp "Lọc báo cáo" mở sẵn (khung G01 lọc).
  GoRoute(
    path: '/bao-cao/loc',
    pageBuilder: (context, state) =>
        _subPage(context, const ReportsScreen(openFilter: true)),
  ),
  GoRoute(
    path: '/thong-bao',
    pageBuilder: (context, state) =>
        _subPage(context, const NotificationsScreen()),
  ),
  GoRoute(
    path: '/tai-khoan',
    pageBuilder: (context, state) => _subPage(context, const AccountScreen()),
  ),
];

/// Tablet: trang gốc của thanh bên (không trượt). Điện thoại: màn con của "Thêm".
Page<void> _subPage(BuildContext context, Widget child) =>
    isTablet(context) ? tabPage(child) : detailPage(child);
