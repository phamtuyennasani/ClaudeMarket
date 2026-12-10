import 'dart:ui' show PlatformDispatcher;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app/router.dart';
import 'core/layout.dart';
import 'core/riverpod.dart';
import 'core/theme.dart';
import 'data/appearance.dart';
import 'data/session.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('vi_VN');
  // Máy tính bảng chỉ dùng chiều ngang, điện thoại chỉ dùng chiều dọc.
  await lockOrientationForDevice();
  // Có token đã lưu thì vào thẳng Bán hàng (đã bật vân tay thì ở màn Đăng nhập chờ
  // mở bằng vân tay); chờ tối đa vài giây khi mạng chậm.
  final container = ProviderContainer(retry: noRetry);
  // Giao diện sáng, tối đã chọn: đọc trước khi vẽ để màn đầu tiên không nháy sai màu.
  await container
      .read(appearanceProvider.notifier)
      .restore()
      .timeout(const Duration(seconds: 2), onTimeout: () {});
  AppColors.use(
    container
        .read(appearanceProvider)
        .paletteFor(PlatformDispatcher.instance.platformBrightness),
  );
  await container
      .read(sessionProvider.notifier)
      .restore()
      .timeout(const Duration(seconds: 6), onTimeout: () {});
  runApp(
    UncontrolledProviderScope(
      container: container,
      child: AppSap(router: createAppRouter(container)),
    ),
  );
}

class AppSap extends ConsumerStatefulWidget {
  const AppSap({super.key, required this.router});

  final GoRouter router;

  @override
  ConsumerState<AppSap> createState() => _AppSapState();
}

class _AppSapState extends ConsumerState<AppSap> with WidgetsBindingObserver {
  late final AppLifecycleListener _lifecycle;

  /// Theme của MaterialApp, dựng lại khi bảng màu đổi.
  late ThemeData _theme = buildAppTheme();

  @override
  void initState() {
    super.initState();
    // Quay lại app: tải lại ca đang mở và các con số trên thanh điều hướng.
    _lifecycle = AppLifecycleListener(
      onResume: () {
        if (ref.read(sessionProvider).loggedIn) {
          ref.read(sessionProvider.notifier).refreshMeQuietly();
        }
      },
    );
    WidgetsBinding.instance.addObserver(this);
  }

  /// Máy đổi chế độ sáng, tối: giao diện "Tự động" đổi theo.
  @override
  void didChangePlatformBrightness() => setState(() {});

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _lifecycle.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final palette = ref
        .watch(appearanceProvider)
        .paletteFor(View.of(context).platformDispatcher.platformBrightness);
    if (AppColors.use(palette)) {
      // Màu đọc thẳng từ AppColors: cho mọi màn vẽ lại với bảng màu mới, giữ dữ liệu đang nhập.
      _theme = buildAppTheme();
      rebuildAllElements(context);
    }
    return MaterialApp.router(
      title: 'Sạp Rau Củ',
      debugShowCheckedModeBanner: false,
      theme: _theme,
      // Đổi cùng lúc với các màu lấy thẳng từ AppColors, không chuyển dần.
      themeAnimationDuration: Duration.zero,
      routerConfig: widget.router,
      // Chữ thanh trạng thái tối trên nền sáng, sáng trên nền tối; màn Đăng nhập tự đổi sang
      // chữ trắng.
      builder: (context, child) => AnnotatedRegion<SystemUiOverlayStyle>(
        value: AppColors.isDark
            ? SystemUiOverlayStyle.light
            : SystemUiOverlayStyle.dark,
        child: child!,
      ),
      locale: const Locale('vi'),
      supportedLocales: const [Locale('vi')],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
    );
  }
}
