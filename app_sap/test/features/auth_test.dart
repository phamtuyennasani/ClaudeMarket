import 'dart:convert';

import 'package:app_sap/data/push/push_controller.dart';
import 'package:app_sap/data/push/push_platform.dart';
import 'package:app_sap/features/auth/routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../support/test_app.dart';

final _routes = <RouteBase>[
  ...authRoutes,
  GoRoute(path: '/ban-hang', builder: (_, _) => const Text('Màn Bán hàng')),
  GoRoute(
    path: '/thong-bao',
    builder: (_, state) =>
        Text('Màn Thông báo ${state.uri.queryParameters['id']}'),
  ),
];

Future<void> _fillAndSubmit(WidgetTester tester, String password) async {
  await tester.enterText(find.byType(TextField).last, password);
  await tester.tap(find.widgetWithText(InkWell, 'Đăng nhập').last);
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

void main() {
  setUpAppTests();

  testWidgets('đăng nhập đúng: gửi số không dấu cách, vào Bán hàng', (
    tester,
  ) async {
    FakeApi.install(signedIn: false);
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/dang-nhap', routes: _routes);

    await tester.enterText(find.byType(TextField).first, '0935 555 447');
    await _fillAndSubmit(tester, 'mat-khau-thu');

    final body = FakeApi.bodies['POST /auth/login']! as Map;
    expect(body['phone'], '0935555447');
    expect(body['device_type'], 'phone');
    expect(FakeApi.sessionState.loggedIn, isTrue);
    expect(FakeApi.sessionState.staffName, 'Trần Thị Mai');
    expect(find.text('Màn Bán hàng'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets(
    'bấm thông báo đẩy lúc chưa đăng nhập: đăng nhập xong mở thông báo đó',
    (tester) async {
      FakeApi.install(signedIn: false);
      FakeApi.container
          .read(pushControllerProvider)
          .open(const PushMessage(data: {'notification_id': 'abc'}));
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/dang-nhap', routes: _routes);

      await tester.enterText(find.byType(TextField).first, '0935555447');
      await _fillAndSubmit(tester, 'mat-khau-thu');

      expect(find.text('Màn Thông báo abc'), findsOneWidget);
      expect(find.text('Màn Bán hàng'), findsNothing);
      await unmountApp(tester);
    },
  );

  testWidgets('sai mật khẩu: báo dưới ô mật khẩu, ở lại màn đăng nhập', (
    tester,
  ) async {
    FakeApi.install(signedIn: false);
    FakeApi.overrides['POST /auth/login'] = (_) => http.Response(
      jsonEncode({
        'message': 'Số điện thoại hoặc mật khẩu không đúng.',
        'code': 'INVALID_CREDENTIALS',
      }),
      422,
      headers: {'content-type': 'application/json; charset=utf-8'},
    );
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/dang-nhap', routes: _routes);

    await _fillAndSubmit(tester, 'sai');

    expect(
      find.text('Số điện thoại hoặc mật khẩu không đúng.'),
      findsOneWidget,
    );
    expect(FakeApi.sessionState.loggedIn, isFalse);
    expect(find.text('Màn Bán hàng'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('mất mạng: báo mất kết nối', (tester) async {
    FakeApi.install(signedIn: false);
    FakeApi.overrides['POST /auth/login'] = (_) =>
        throw http.ClientException('offline');
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/dang-nhap', routes: _routes);

    await _fillAndSubmit(tester, 'abc');

    expect(find.textContaining('Không kết nối được máy chủ'), findsOneWidget);
    await unmountApp(tester);
  });

  group('nút vân tay hoặc khuôn mặt', () {
    const phoneButton = 'Dùng vân tay hoặc khuôn mặt';

    testWidgets('máy chưa bật vân tay: không có nút, không có dòng "hoặc"', (
      tester,
    ) async {
      FakeApi.install(signedIn: false);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/dang-nhap', routes: _routes);
      await tester.enterText(find.byType(TextField).first, '0935 555 447');
      await tester.pump();

      expect(find.text(phoneButton), findsNothing);
      expect(find.text('hoặc'), findsNothing);
      expect(find.text('Đăng nhập'), findsWidgets);
      await unmountApp(tester);
    });

    testWidgets('ô trống thì hiện chữ gợi ý ở cả số điện thoại và mật khẩu', (
      tester,
    ) async {
      FakeApi.install(signedIn: false);
      FakeApi.session.debugUpdate((s) => s.copyWith(phone: ''));
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/dang-nhap', routes: _routes);

      expect(find.text('Nhập số điện thoại'), findsOneWidget);
      expect(find.text('Nhập mật khẩu'), findsOneWidget);
      await unmountApp(tester);
    });
  });
}
