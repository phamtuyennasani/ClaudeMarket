import 'dart:convert';

import 'package:app_sap/api/token_store.dart';
import 'package:app_sap/data/session.dart';
import 'package:app_sap/features/auth/routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../support/test_app.dart';

final _routes = <RouteBase>[
  ...authRoutes,
  GoRoute(path: '/ban-hang', builder: (_, _) => const Text('Màn Bán hàng')),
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
    expect(AppSession.instance.loggedIn, isTrue);
    expect(AppSession.instance.staffName, 'Trần Thị Mai');
    expect(find.text('Màn Bán hàng'), findsOneWidget);
    await unmountApp(tester);
  });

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
    expect(AppSession.instance.loggedIn, isFalse);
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
    const tabletButton = 'Đăng nhập bằng vân tay hoặc khuôn mặt';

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
      AppSession.instance.phone = '';
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/dang-nhap', routes: _routes);

      expect(find.text('Nhập số điện thoại'), findsOneWidget);
      expect(find.text('Nhập mật khẩu'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('đã bật cho số này thì có nút; gõ số khác thì nút ẩn', (
      tester,
    ) async {
      FakeApi.install(signedIn: false);
      AppSession.instance.biometricPhone = '0935555447';
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/dang-nhap', routes: _routes);
      final phone = find.byType(TextField).first;

      await tester.enterText(phone, '0935 555 447');
      await tester.pump();
      expect(find.text(phoneButton), findsOneWidget);
      expect(find.text('hoặc'), findsOneWidget);

      await tester.enterText(phone, '0908 555 214');
      await tester.pump();
      expect(find.text(phoneButton), findsNothing);
      await unmountApp(tester);
    });

    testWidgets('tablet, mở app mới: điền sẵn số đã bật vân tay và hiện nút', (
      tester,
    ) async {
      FakeApi.install(signedIn: false);
      AppSession.instance
        ..phone = ''
        ..biometricPhone = '0935555447';
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/dang-nhap', routes: _routes);

      expect(find.text('0935 555 447'), findsOneWidget);
      expect(find.text(tabletButton), findsOneWidget);
      await unmountApp(tester);
    });

    test(
      'bật vân tay lưu vào máy, đăng xuất vẫn giữ, mở lại app đọc lại',
      () async {
        FakeApi.install();
        final session = AppSession.instance;
        final store = session.store as MemoryTokenStore;

        await session.setBiometricEnabled(true);
        expect(store.biometricPhone, '0935555447');

        await session.signOut();
        expect(session.loggedIn, isFalse);
        expect(store.biometricPhone, '0935555447');

        // Mở lại app: không còn token, vẫn biết máy đã bật vân tay cho số nào.
        session.biometricPhone = null;
        await session.restore();
        expect(session.biometricPhone, '0935555447');
      },
    );
  });
}
