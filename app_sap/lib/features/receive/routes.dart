import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import 'receipt_check_screen.dart';
import 'receipt_confirm.dart';
import 'receipts_screen.dart';
import 'report_price_screen.dart';

/// Nhận hàng và giá cho lái (C01 - C04, I04). `:id` là id phiếu của API.
///
/// - `/nhan-hang` C01 (`?demo=empty` I04, `?demo=loading` khung xương)
/// - `/nhan-hang/:id` C02 (phiếu đã nhận thì chỉ xem)
/// - `/nhan-hang/:id/xac-nhan` C03 (hộp xác nhận nổi trên C02)
/// - `/nhan-hang/:id/gia-bao` C04
final receiveRoutes = <RouteBase>[
  GoRoute(
    path: '/nhan-hang',
    pageBuilder: (context, state) => tabPage(const ReceiptsScreen()),
    routes: [
      // Giá cho lái là trang con của danh sách (không chồng lên C02): quay lại về C01.
      GoRoute(
        path: ':id/gia-bao',
        pageBuilder: (context, state) =>
            detailPage(ReportPriceScreen(id: state.pathParameters['id']!)),
      ),
      GoRoute(
        path: ':id',
        pageBuilder: (context, state) =>
            detailPage(ReceiptCheckScreen(id: state.pathParameters['id']!)),
        routes: [
          GoRoute(
            path: 'xac-nhan',
            pageBuilder: (context, state) => confirmReceiptPage(state),
          ),
        ],
      ),
    ],
  ),
];
