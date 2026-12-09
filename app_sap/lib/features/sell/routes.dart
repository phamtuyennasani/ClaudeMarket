import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/layout.dart';
import 'customer_picker_screen.dart';
import 'order_review_screen.dart';
import 'payment_screen.dart';
import 'sell_data.dart';
import 'sell_screen.dart';

/// Đường dẫn nhóm Bán hàng (A02 - A07, H01, H03, I01, I02).
///
/// Khai báo phẳng; trong luồng bán hàng các màn con mở bằng `context.push`
/// nên nút quay lại về đúng màn trước.
final sellRoutes = <RouteBase>[
  // A06: ngăn "Đã lưu đơn" mở trên màn Bán hàng (đơn đã làm trống).
  GoRoute(
    path: '/ban-hang/da-luu',
    pageBuilder: (context, state) => tabPage(const SellScreen(showSaved: true)),
  ),
  // A02 Đơn đang tạo: chỉ có trên điện thoại; tablet đã có cột "Đơn đang tạo".
  GoRoute(
    path: '/ban-hang/don-dang-tao',
    redirect: (context, state) => isTablet(context) ? '/ban-hang' : null,
    pageBuilder: (context, state) => detailPage(
      OrderReviewScreen(offline: demoStateOf(state.uri) == DemoState.offline),
    ),
  ),
  GoRoute(
    path: '/ban-hang/chon-khach',
    pageBuilder: (context, state) => detailPage(const CustomerPickerScreen()),
  ),
  GoRoute(
    path: '/ban-hang/thanh-toan',
    pageBuilder: (context, state) =>
        detailPage(PaymentScreen(demo: demoStateOf(state.uri))),
  ),
  GoRoute(
    path: '/ban-hang',
    pageBuilder: (context, state) => tabPage(
      SellScreen(
        demo: demoStateOf(state.uri),
        emptyStock: state.uri.queryParameters['demo'] == kDemoEmptyStock,
      ),
    ),
  ),
];
