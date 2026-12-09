import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/layout.dart';
import 'order_detail_screen.dart';
import 'order_edit_screen.dart';
import 'order_list_screen.dart';
import 'order_return_screen.dart';

/// Đơn và trả hàng (B01 - B04, H02, I03). `:id` là id số của đơn trong API.
///
/// - `/don`: B01 Đơn trong ca (`?demo=loading` là H02, `?demo=empty` là I03).
/// - `/don/:id`: điện thoại là màn B02; tablet là B01 với ngăn phải B02 mở sẵn.
/// - `/don/:id/sua`: B03, trang đầy đủ trên cả hai khổ.
/// - `/don/:id/tra-hang`: điện thoại là màn B04; tablet là B01 với hộp B04 mở sẵn.
final orderRoutes = <RouteBase>[
  GoRoute(
    path: '/don',
    pageBuilder: (context, state) => detailPage(const OrderListScreen()),
  ),
  GoRoute(
    path: '/don/:id',
    pageBuilder: (context, state) {
      final id = _id(state);
      return detailPage(
        Adaptive(
          phone: (_) => OrderDetailScreen(id: id),
          tablet: (_) => OrderListScreen(openId: id),
        ),
      );
    },
  ),
  GoRoute(
    path: '/don/:id/sua',
    pageBuilder: (context, state) =>
        detailPage(OrderEditScreen(id: _id(state))),
  ),
  GoRoute(
    path: '/don/:id/tra-hang',
    pageBuilder: (context, state) {
      final id = _id(state);
      return detailPage(
        Adaptive(
          phone: (_) => OrderReturnScreen(id: id),
          tablet: (_) => OrderListScreen(openId: id, openReturn: true),
        ),
      );
    },
  ),
];

/// Id đơn trên đường dẫn; `null` khi không phải số (đường dẫn cũ dùng mã đơn).
int? _id(GoRouterState state) => int.tryParse(state.pathParameters['id']!);
