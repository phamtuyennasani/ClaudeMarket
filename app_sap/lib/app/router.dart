import 'package:go_router/go_router.dart';

import '../data/session.dart';
import '../features/auth/routes.dart';
import '../features/customers/routes.dart';
import '../features/more/routes.dart';
import '../features/orders/routes.dart';
import '../features/receive/routes.dart';
import '../features/sell/routes.dart';
import '../features/shift/routes.dart';
import '../features/stock/routes.dart';
import 'gallery_screen.dart';
import 'router_helpers.dart';

const loginPath = '/dang-nhap';

/// Mỗi nhóm màn khai báo đường dẫn trong `features/<nhóm>/routes.dart`.
///
/// Chưa đăng nhập (hoặc token hết hạn, máy chủ trả 401) thì mọi đường dẫn
/// đưa về [loginPath]. Màn Đăng nhập tự chuyển sang Bán hàng khi đăng nhập xong.
GoRouter createAppRouter({String? initialLocation}) {
  final session = AppSession.instance;
  return GoRouter(
    initialLocation:
        initialLocation ?? (session.loggedIn ? '/ban-hang' : loginPath),
    refreshListenable: session.authState,
    redirect: (context, state) {
      if (session.loggedIn || state.matchedLocation == loginPath) return null;
      return loginPath;
    },
    routes: [
      GoRoute(
        path: '/mau',
        pageBuilder: (context, state) => detailPage(const GalleryScreen()),
      ),
      ...authRoutes,
      ...sellRoutes,
      ...orderRoutes,
      ...receiveRoutes,
      ...stockRoutes,
      ...customerRoutes,
      ...shiftRoutes,
      ...moreRoutes,
    ],
  );
}
