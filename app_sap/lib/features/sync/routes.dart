import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../widgets/offline_banner.dart' show kPendingPath;
import 'pending_screen.dart';

/// Chờ gửi: đơn và lần thu nợ lưu trên máy lúc mất mạng. Mở từ dải báo dưới đầu trang và từ
/// hộp "Đã lưu đơn" của đơn chờ gửi.
final syncRoutes = <RouteBase>[
  GoRoute(
    path: kPendingPath,
    pageBuilder: (context, state) => detailPage(const PendingScreen()),
  ),
];
