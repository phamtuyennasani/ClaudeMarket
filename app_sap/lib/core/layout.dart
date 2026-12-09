import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';

/// Figma có hai khổ: điện thoại 390 × 844 và tablet ngang 1180 × 820.
/// Từ 900 điểm chiều ngang trở lên dùng bố cục tablet.
const double kTabletBreakpoint = 900;

/// Màn hình có cạnh ngắn từ 600 điểm trở lên là máy tính bảng.
const double kTabletShortestSide = 600;

/// Chiều xoay app cho phép trên màn hình cỡ [screen] (điểm, không phải điểm ảnh).
///
/// Máy tính bảng chỉ xoay ngang: dựng dọc thì iPad 11 inch chỉ còn 834 điểm,
/// dưới [kTabletBreakpoint], app sẽ rơi về bố cục điện thoại.
/// Điện thoại chỉ dựng dọc như khung Figma 390 × 844.
List<DeviceOrientation> allowedOrientations(Size screen) =>
    screen.shortestSide >= kTabletShortestSide
    ? const [DeviceOrientation.landscapeLeft, DeviceOrientation.landscapeRight]
    : const [DeviceOrientation.portraitUp];

/// Khóa chiều xoay theo cỡ màn hình của máy, gọi một lần lúc mở app.
/// iOS còn khóa sẵn trong `ios/Runner/Info.plist`; Android chỉ có lệnh này vì cùng một bản
/// cài cho cả điện thoại và máy tính bảng.
Future<void> lockOrientationForDevice() async {
  final display =
      WidgetsBinding.instance.platformDispatcher.implicitView?.display;
  if (display == null || display.devicePixelRatio == 0) return;
  final screen = display.size / display.devicePixelRatio;
  await SystemChrome.setPreferredOrientations(allowedOrientations(screen));
}

bool isTablet(BuildContext context) =>
    MediaQuery.sizeOf(context).width >= kTabletBreakpoint;

/// Dựng widget khác nhau cho điện thoại và tablet.
class Adaptive extends StatelessWidget {
  const Adaptive({super.key, required this.phone, required this.tablet});

  final WidgetBuilder phone;
  final WidgetBuilder tablet;

  @override
  Widget build(BuildContext context) =>
      isTablet(context) ? tablet(context) : phone(context);
}

/// Chế độ xem mẫu của từng màn (để xem đủ các khung trong Figma):
/// thêm `?demo=loading`, `?demo=empty`, `?demo=offline`... vào đường dẫn.
enum DemoState { normal, loading, empty, noResult, offline, saving }

DemoState demoStateOf(Uri uri) {
  switch (uri.queryParameters['demo']) {
    case 'loading':
      return DemoState.loading;
    case 'empty':
      return DemoState.empty;
    case 'no-result':
      return DemoState.noResult;
    case 'offline':
      return DemoState.offline;
    case 'saving':
      return DemoState.saving;
    default:
      return DemoState.normal;
  }
}
