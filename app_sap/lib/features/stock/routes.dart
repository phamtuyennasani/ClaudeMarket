import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/layout.dart';
import 'lot_detail.dart';
import 'stock_screen.dart';

/// Tồn kho (D01, D02, I05).
///
/// - `/ton-kho` D01 (`?demo=empty` I05, `?demo=loading` khung xương)
/// - `/ton-kho/:lotId` D02: điện thoại là màn riêng; tablet là màn tồn kho kèm ngăn phải chi tiết lô.
final stockRoutes = <RouteBase>[
  GoRoute(
    path: '/ton-kho',
    pageBuilder: (context, state) => tabPage(const StockScreen()),
    routes: [
      GoRoute(
        path: ':lotId',
        pageBuilder: (context, state) {
          final id = state.pathParameters['lotId']!;
          return isTablet(context)
              ? tabPage(StockScreen(openLotId: id))
              : detailPage(LotDetailScreen(lotId: id));
        },
      ),
    ],
  ),
];
