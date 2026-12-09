import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import 'customer_ledger_screen.dart';
import 'customer_list_screen.dart';

/// Khách sỉ và công nợ (E01 - E05, I06). `:id` là id khách của API.
///
/// - `/khach`: danh sách (E01). `?demo=empty` (I06), `?demo=loading`, `?demo=no-result`.
/// - `/khach/them`: danh sách mở sẵn hộp "Thêm khách sỉ" (E05).
/// - `/khach/:id`: sổ nợ một khách (E02). `?demo=loading`.
/// - `/khach/:id/thu-no`: sổ nợ mở sẵn hộp "Thu nợ" (E03).
/// - `/khach/:id/dao-thu-no`: sổ nợ mở sẵn hộp "Đảo thu nợ" (E04), `?thu=<id lần thu>`
///   để chọn lần thu; không có thì lấy lần thu gần nhất còn đảo được.
///
/// Các màn mở sẵn hộp dùng trang không hiệu ứng vì nền giống trang bên dưới;
/// đóng hộp thì quay về trang cha.
final customerRoutes = <RouteBase>[
  GoRoute(
    path: '/khach',
    pageBuilder: (context, state) => tabPage(const CustomerListScreen()),
    routes: [
      // Khai báo trước ':id' để "them" không bị hiểu là mã khách.
      GoRoute(
        path: 'them',
        pageBuilder: (context, state) =>
            tabPage(const CustomerListScreen(openAdd: true)),
      ),
      GoRoute(
        path: ':id',
        pageBuilder: (context, state) =>
            detailPage(CustomerLedgerScreen(customerId: _id(state))),
        routes: [
          GoRoute(
            path: 'thu-no',
            pageBuilder: (context, state) => tabPage(
              CustomerLedgerScreen(
                customerId: _id(state),
                autoOpen: LedgerAction.collect,
              ),
            ),
          ),
          GoRoute(
            path: 'dao-thu-no',
            pageBuilder: (context, state) => tabPage(
              CustomerLedgerScreen(
                customerId: _id(state),
                autoOpen: LedgerAction.reverse,
                collectionId: int.tryParse(
                  state.uri.queryParameters['thu'] ?? '',
                ),
              ),
            ),
          ),
        ],
      ),
    ],
  ),
];

int? _id(GoRouterState state) => int.tryParse(state.pathParameters['id']!);
