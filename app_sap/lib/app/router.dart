import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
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
import '../features/sync/routes.dart';
import 'gallery_screen.dart';
import 'router_helpers.dart';

const loginPath = '/dang-nhap';

/// Mỗi nhóm màn khai báo đường dẫn trong `features/<nhóm>/routes.dart`.
///
/// Chưa đăng nhập (hoặc token hết hạn, máy chủ trả 401) thì mọi đường dẫn
/// đưa về [loginPath]. Màn Đăng nhập tự chuyển sang Bán hàng khi đăng nhập xong.
///
/// [container] là kho provider của app: router đọc phiên đăng nhập ở đó.
GoRouter createAppRouter(
  ProviderContainer container, {
  String? initialLocation,
}) {
  bool loggedIn() => container.read(sessionProvider).loggedIn;
  // Đăng nhập hoặc đăng xuất thì router xét lại đường dẫn đang đứng.
  final auth = ValueNotifier<bool>(loggedIn());
  container.listen<bool>(
    sessionProvider.select((s) => s.loggedIn),
    (_, next) => auth.value = next,
  );
  return GoRouter(
    initialLocation: initialLocation ?? (loggedIn() ? '/ban-hang' : loginPath),
    refreshListenable: auth,
    redirect: (context, state) {
      if (loggedIn() || state.matchedLocation == loginPath) return null;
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
      ...syncRoutes,
    ],
  );
}
