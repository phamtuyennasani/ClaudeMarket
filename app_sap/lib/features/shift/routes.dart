import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import 'close_shift_screen.dart';
import 'shift_screen.dart';

/// Ca và chốt ca (F01 - F03).
/// - `/ca`: ca đang mở, các ca trước (`?demo=loading`, `?demo=empty`).
/// - `/ca/chot`: đếm tồn từng lô (`?demo=loading`).
/// - `/ca/chot/xac-nhan`: màn đếm tồn mở sẵn hộp xác nhận (`?demo=saving`).
final shiftRoutes = <RouteBase>[
  GoRoute(
    path: '/ca',
    pageBuilder: (context, state) => tabPage(const ShiftScreen()),
    routes: [
      GoRoute(
        path: 'chot',
        pageBuilder: (context, state) => detailPage(const CloseShiftScreen()),
        routes: [
          GoRoute(
            path: 'xac-nhan',
            // Không trượt: trông như chỉ hiện hộp xác nhận trên màn đếm tồn.
            pageBuilder: (context, state) => const NoTransitionPage<void>(
              child: CloseShiftScreen(openConfirm: true),
            ),
          ),
        ],
      ),
    ],
  ),
];
