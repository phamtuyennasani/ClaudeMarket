import 'dart:async';
import 'dart:ui' show PlatformDispatcher;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'api/api_config.dart';
import 'app/offline_refresh.dart';
import 'app/router.dart';
import 'core/layout.dart';
import 'core/riverpod.dart';
import 'core/theme.dart';
import 'data/appearance.dart';
import 'data/offline/network.dart';
import 'data/offline/sync.dart';
import 'data/push/push_controller.dart';
import 'data/session.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // Bản phát hành dựng thiếu địa chỉ máy chủ hoặc dùng http: dừng ở màn báo, không gửi gì đi.
  final configError = apiConfigError();
  if (configError != null) {
    runApp(ConfigErrorApp(message: configError));
    return;
  }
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
  // Trạng thái mạng nghe mọi lệnh API từ lệnh đầu tiên: mở app lúc mất mạng thì dải báo hiện ngay.
  container.read(networkProvider);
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

/// Màn duy nhất của một bản dựng sai cấu hình máy chủ, xem [apiConfigError].
class ConfigErrorApp extends StatelessWidget {
  const ConfigErrorApp({super.key, required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      debugShowCheckedModeBanner: false,
      home: Scaffold(
        body: SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Center(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const Text(
                    'App chưa dùng được',
                    style: TextStyle(fontSize: 20, fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 12),
                  Text(message, textAlign: TextAlign.center),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class AppSap extends ConsumerStatefulWidget {
  const AppSap({super.key, required this.router});

  final GoRouter router;

  @override
  ConsumerState<AppSap> createState() => _AppSapState();
}

class _AppSapState extends ConsumerState<AppSap> with WidgetsBindingObserver {
  late final AppLifecycleListener _lifecycle;

  /// Làm mới định kỳ các bản giữ trên máy cho lúc mất mạng ([refreshOfflineCopies]).
  late final Timer _offlineRefresh;

  ProviderContainer get _container =>
      ProviderScope.containerOf(context, listen: false);

  /// Theme của MaterialApp, dựng lại khi bảng màu đổi.
  late ThemeData _theme = buildAppTheme();

  @override
  void initState() {
    super.initState();
    // Bộ gửi bù chạy suốt đời app: mở app là gửi các giao dịch còn chờ từ lần trước.
    ref.read(syncProvider);
    // Thông báo đẩy: gửi token của máy cho máy chủ, mở đúng màn khi bấm vào thông báo.
    // Bản dựng chưa có cấu hình Firebase thì bỏ qua.
    unawaited(ref.read(pushControllerProvider).start(widget.router));
    // Quay lại app: tải lại ca đang mở và các con số trên thanh điều hướng, gửi các giao dịch
    // còn chờ (máy có thể vừa có mạng lại trong lúc app nằm nền).
    // Bản chụp hàng, khách và đơn của ca cũng làm mới, để lỡ mất mạng thì số trên máy mới.
    _lifecycle = AppLifecycleListener(
      onResume: () {
        if (ref.read(sessionProvider).loggedIn) {
          ref.read(sessionProvider.notifier).refreshMeQuietly();
          ref.read(syncProvider.notifier).kick();
          // Có thể vừa đổi quyền thông báo trong Cài đặt của máy, hoặc lần tắt trước bị mất mạng.
          unawaited(ref.read(pushControllerProvider).sync());
          unawaited(refreshOfflineCopies(_container));
        }
      },
    );
    _offlineRefresh = Timer.periodic(
      offlineRefreshEvery,
      (_) => unawaited(refreshOfflineCopies(_container)),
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
    _offlineRefresh.cancel();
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
      title: 'Nông Sản Số',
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
