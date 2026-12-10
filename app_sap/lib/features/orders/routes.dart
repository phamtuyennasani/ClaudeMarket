import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/layout.dart';
import 'order_detail_screen.dart';
import 'order_edit_screen.dart';
import 'order_list_screen.dart';
import 'order_return_screen.dart';

/// Đơn hàng và trả hàng (B01 - B07, H02, I03, I09). `:id` là id số của đơn trong API.
///
/// - `/don`: B01 Đơn hàng, mặc định ca đang mở (`?demo=loading` là H02, `?demo=empty`
///   là I03, `?demo=no-result` là I09). Bộ lọc đọc được từ đường dẫn, ví dụ
///   `/don?ky=7d&khach=le&tt=debt&q=071226` (xem [salesQueryFromUri]).
/// - `/don/loc`: B01 với hộp chọn thời gian (tablet) hoặc ngăn "Lọc đơn" (B05) mở sẵn.
/// - `/don/:id`: điện thoại là màn B02 (B07 khi ca của đơn đã chốt); tablet là B01 với
///   ngăn phải mở sẵn.
/// - `/don/:id/sua`: B03, trang đầy đủ trên cả hai khổ.
/// - `/don/:id/tra-hang`: điện thoại là màn B04; tablet là B01 với hộp B04 mở sẵn.
///
/// Trên tablet, Đơn hàng là một mục của thanh bên: các đường dẫn còn hiện danh sách đơn
/// (`/don`, `/don/loc`, `/don/:id`, `/don/:id/tra-hang`) là trang gốc, đổi mục không trượt.
final orderRoutes = <RouteBase>[
  GoRoute(
    path: '/don',
    pageBuilder: (context, state) => railPage(context, const OrderListScreen()),
  ),
  GoRoute(
    path: '/don/loc',
    pageBuilder: (context, state) =>
        railPage(context, const OrderListScreen(openFilter: true)),
  ),
  GoRoute(
    path: '/don/:id',
    pageBuilder: (context, state) {
      final id = _id(state);
      return railPage(
        context,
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
      return railPage(
        context,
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
