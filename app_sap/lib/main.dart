import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app/router.dart';
import 'core/layout.dart';
import 'core/theme.dart';
import 'data/session.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('vi_VN');
  // Máy tính bảng chỉ dùng chiều ngang, điện thoại chỉ dùng chiều dọc.
  await lockOrientationForDevice();
  // Có token đã lưu thì vào thẳng Bán hàng (đã bật vân tay thì ở màn Đăng nhập chờ
  // mở bằng vân tay); chờ tối đa vài giây khi mạng chậm.
  await AppSession.instance.restore().timeout(
    const Duration(seconds: 6),
    onTimeout: () {},
  );
  runApp(AppSap(router: createAppRouter()));
}

class AppSap extends StatefulWidget {
  const AppSap({super.key, required this.router});

  final GoRouter router;

  @override
  State<AppSap> createState() => _AppSapState();
}

class _AppSapState extends State<AppSap> {
  late final AppLifecycleListener _lifecycle;

  @override
  void initState() {
    super.initState();
    // Quay lại app: tải lại ca đang mở và các con số trên thanh điều hướng.
    _lifecycle = AppLifecycleListener(
      onResume: () {
        if (AppSession.instance.loggedIn) {
          unawaited(AppSession.instance.refreshMe().catchError((_) {}));
        }
      },
    );
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp.router(
      title: 'Sạp Rau Củ',
      debugShowCheckedModeBanner: false,
      theme: buildAppTheme(),
      routerConfig: widget.router,
      // Chữ thanh trạng thái màu tối trên nền sáng; màn Đăng nhập tự đổi sang chữ trắng.
      builder: (context, child) => AnnotatedRegion<SystemUiOverlayStyle>(
        value: SystemUiOverlayStyle.dark,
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
