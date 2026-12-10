import 'dart:io';

import 'package:app_sap/app/router.dart';
import 'package:app_sap/core/theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'fake_api.dart';

export 'fake_api.dart';

const phoneSize = Size(390, 844);
const tabletSize = Size(1180, 820);
const narrowTabletSize = Size(1024, 768);

/// Gọi trong `main()` của mỗi tệp thử màn hình: phông chữ, định dạng ngày,
/// và API giả đăng nhập sẵn trước mỗi bài.
void setUpAppTests() {
  setUpAll(() async {
    GoogleFonts.config.allowRuntimeFetching = false;
    await initializeDateFormatting('vi_VN');
    await loadTestFonts();
  });
  setUp(FakeApi.install);
  tearDown(FakeApi.dispose);
}

/// Máy thử không có Inter: nạp Arial (bề ngang gần Inter) dưới tên họ chữ của GoogleFonts.
/// Không có Arial thì bỏ qua (chữ thử mặc định rộng hơn nhiều, có thể báo tràn giả).
Future<void> loadTestFonts() async {
  Future<void> load(String family, String path) async {
    final file = File(path);
    if (!file.existsSync()) return;
    final bytes = file.readAsBytesSync();
    await (FontLoader(
      family,
    )..addFont(Future.value(ByteData.view(bytes.buffer)))).load();
  }

  // macOS, rồi Windows: máy nào có Arial ở đâu thì nạp ở đó.
  final (regular, bold) = Platform.isWindows
      ? (r'C:\Windows\Fonts\arial.ttf', r'C:\Windows\Fonts\arialbd.ttf')
      : (
          '/System/Library/Fonts/Supplemental/Arial.ttf',
          '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
        );
  for (final f in ['Inter_regular', 'Inter_500']) {
    await load(f, regular);
  }
  for (final f in ['Inter_600', 'Inter_700']) {
    await load(f, bold);
  }
}

/// Đặt khổ màn hình cho bài thử.
void setScreenSize(WidgetTester tester, Size size) {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
}

/// Mở app ở [path]. [routes] để thử riêng một nhóm màn (ví dụ `sellRoutes`)
/// mà không dựng cả app; bỏ trống thì dùng router đầy đủ.
Future<GoRouter> pumpApp(
  WidgetTester tester,
  String path, {
  List<RouteBase>? routes,
}) async {
  final router = routes == null
      ? createAppRouter(FakeApi.container, initialLocation: path)
      : GoRouter(initialLocation: path, routes: routes);
  await tester.pumpWidget(
    UncontrolledProviderScope(
      container: FakeApi.container,
      // Cùng ngôn ngữ với app thật (lib/main.dart): lịch chọn ngày, nút hộp thoại bằng tiếng Việt.
      child: MaterialApp.router(
        theme: buildAppTheme(),
        routerConfig: router,
        locale: const Locale('vi'),
        supportedLocales: const [Locale('vi')],
        localizationsDelegates: const [
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
      ),
    ),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
  return router;
}

/// Gỡ app và chờ hết các hẹn giờ (thanh thông báo, hiệu ứng) để bài thử kết thúc sạch.
/// Bỏ cả các hẹn giờ của chế độ mất mạng (hỏi thử mạng, gửi lại giao dịch chờ).
Future<void> unmountApp(WidgetTester tester) async {
  await tester.pumpWidget(const SizedBox());
  FakeApi.quiet();
  await tester.pump(const Duration(seconds: 3));
}

/// Ghi lại lỗi dựng màn (tràn bố cục, ngoại lệ) thay vì làm hỏng bài thử ngay,
/// để báo đủ lỗi của một màn một lần. Bỏ qua lỗi tải phông GoogleFonts.
List<String> captureFlutterErrors() {
  final errors = <String>[];
  final saved = FlutterError.onError;
  FlutterError.onError = (details) {
    final text = details.exceptionAsString();
    if (text.contains('GoogleFonts') || text.contains('google_fonts')) return;
    errors.add(details.toString().split('\n').take(14).join('\n'));
  };
  addTearDown(() => FlutterError.onError = saved);
  return errors;
}
