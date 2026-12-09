import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import 'auth_data.dart';
import 'login_screen.dart';

/// A01 Đăng nhập. Xem các khung sinh trắc bằng `?demo=bio`, `?demo=bio-fail`, `?demo=bio-offer`.
final authRoutes = <RouteBase>[
  GoRoute(
    path: '/dang-nhap',
    pageBuilder: (context, state) {
      final demo = LoginDemo.parse(state.uri.queryParameters['demo']);
      return tabPage(LoginScreen(key: ValueKey(demo), demo: demo));
    },
  ),
];
