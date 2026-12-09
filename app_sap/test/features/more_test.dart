import 'dart:convert';

import 'package:app_sap/data/session.dart';
import 'package:app_sap/features/more/routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../smoke_paths/more.dart';
import '../support/test_app.dart';

/// Màn của nhóm khác mà thông báo mở tới: thay bằng chữ để kiểm đường dẫn.
final _routes = <RouteBase>[
  ...moreRoutes,
  GoRoute(path: '/ca', builder: (_, _) => const Text('Màn Ca')),
  GoRoute(
    path: '/nhan-hang/:id',
    builder: (_, s) => Text('Phiếu ${s.pathParameters['id']}'),
    routes: [
      GoRoute(
        path: 'gia-bao',
        builder: (_, s) => Text('Giá báo phiếu ${s.pathParameters['id']}'),
      ),
    ],
  ),
];

http.Response _json(Object body, int status) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

String _path(GoRouter router) =>
    router.routerDelegate.currentConfiguration.uri.path;

const _receiptNotice = '1f913279-802a-4f18-a04d-5a0b9cbd8276';
const _baoNotice = '24af762f-5e61-4db1-a68c-e6aba688b7c8';

void main() {
  setUpAppTests();

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
    ('tablet hẹp', narrowTabletSize),
  ]) {
    for (final path in moreSmokePaths) {
      testWidgets('$name $path mở không lỗi', (tester) async {
        setScreenSize(tester, size);
        final errors = captureFlutterErrors();

        await pumpApp(tester, path, routes: _routes);
        await tester.pump(const Duration(seconds: 2));
        await unmountApp(tester);

        expect(errors, isEmpty, reason: errors.join('\n\n'));
      });
    }
  }

  // ------------------------------------------------------------------ Thêm

  testWidgets('Thêm: thẻ ca và số thông báo chưa đọc lấy từ phiên', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/them', routes: _routes);

    expect(find.text('Ca ngày 08/12'), findsOneWidget);
    expect(
      find.text(
        '6 đơn, doanh thu 13.069.800đ. Bấm để chốt ca và xem ca trước.',
      ),
      findsOneWidget,
    );
    expect(find.text('2 chưa đọc'), findsOneWidget);

    // Phiên đổi (ví dụ vừa đọc thông báo ở nơi khác) thì màn vẽ lại.
    AppSession.instance.setBadges(notificationsUnread: 0);
    await _settle(tester);
    expect(find.text('2 chưa đọc'), findsNothing);
    await unmountApp(tester);
  });

  // ------------------------------------------------------------------ Báo cáo

  testWidgets('Báo cáo: số liệu 7 ngày, lô thiếu giá báo ghi "thiếu giá"', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/bao-cao', routes: _routes);

    expect(FakeApi.calls, contains('GET /reports/summary?range=7d'));
    expect(
      find.textContaining('05/12 đến 08/12/2026. Lợi nhuận bằng'),
      findsOneWidget,
    );
    expect(find.text('10 đơn'), findsOneWidget);
    expect(find.text('3 ca'), findsOneWidget);
    expect(find.text('24.749.800đ'), findsOneWidget);
    expect(find.text('74% doanh thu'), findsOneWidget);
    expect(find.text('2.945.500đ'), findsOneWidget);
    expect(find.text('biên 11,9%'), findsOneWidget);
    // Ba cột doanh thu theo ca, ca 08/12 đang mở.
    expect(find.text('13,1'), findsOneWidget);
    expect(find.text('Ca 08/12 đang mở nên cột còn thấp.'), findsOneWidget);

    await tester.scrollUntilVisible(find.text('Xem thêm 1 lô'), 300);
    expect(
      find.text(
        '2 lô chưa có giá báo, lợi nhuận của sạp chưa tính các lô này.',
      ),
      findsOneWidget,
    );
    expect(find.text('905.000đ'), findsOneWidget);
    expect(find.text('đã bán 21 thùng'), findsOneWidget);
    expect(find.text('thiếu giá'), findsOneWidget);

    await tester.ensureVisible(find.text('Xem thêm 1 lô'));
    await _settle(tester);
    await tester.tap(find.text('Xem thêm 1 lô'));
    await _settle(tester);
    expect(find.text('thiếu giá'), findsNWidgets(2));
    expect(find.text('0đ'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('Báo cáo: đổi sang "Ca này" thì tải range=shift', (tester) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/bao-cao', routes: _routes);

    await tester.tap(find.text('Ca này'));
    await _settle(tester);

    expect(FakeApi.calls, contains('GET /reports/summary?range=shift'));
    expect(find.text('Ca 08/12/2026, đang mở'), findsOneWidget);
    expect(find.text('triệu đồng, ca 08/12 đang mở'), findsOneWidget);
    expect(find.text('6 đơn'), findsOneWidget);
    expect(find.text('13.069.800đ'), findsOneWidget);
    expect(find.text('biên 10,5%'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('Báo cáo: danh sách lô bị cắt thì báo chưa đủ', (tester) async {
    setScreenSize(tester, tabletSize);
    FakeApi.overrides['GET /reports/summary'] = (_) => _json({
      ...FakeApi.fixture('GET/reports/summary@range=7d'),
      'profit_by_lot_truncated_at': 2000,
    }, 200);
    await pumpApp(tester, '/bao-cao', routes: _routes);

    await tester.ensureVisible(find.text('Xem thêm 1 lô'));
    await _settle(tester);
    await tester.tap(find.text('Xem thêm 1 lô'));
    await _settle(tester);
    expect(
      find.text('Danh sách chưa đủ: chỉ tải 2.000 lô đầu.'),
      findsOneWidget,
    );
    await unmountApp(tester);
  });

  testWidgets('Báo cáo: mất mạng thì báo lỗi và cho thử lại', (tester) async {
    setScreenSize(tester, phoneSize);
    FakeApi.overrides['GET /reports/summary'] = (_) =>
        throw http.ClientException('offline');
    await pumpApp(tester, '/bao-cao', routes: _routes);

    expect(find.text('Mất kết nối'), findsOneWidget);
    FakeApi.overrides.clear();
    await tester.tap(find.text('Thử lại'));
    await _settle(tester);
    expect(find.text('10 đơn'), findsOneWidget);
    await unmountApp(tester);
  });

  // ------------------------------------------------------------------ Thông báo

  testWidgets(
    'Thông báo: bấm thông báo chưa đọc thì đánh dấu đã đọc và mở giá báo của phiếu',
    (tester) async {
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/thong-bao', routes: _routes);

      expect(find.text('2 thông báo chưa đọc'), findsOneWidget);
      expect(find.text('Có phiếu nhập hàng mới'), findsNWidgets(5));
      expect(
        find.text('Bắp cải, PN-071226-02: 9.000đ thành 9.500đ.'),
        findsOneWidget,
      );
      expect(AppSession.instance.unreadNotifications, 2);

      await tester.tap(find.text('Đầu mối sửa giá báo'));
      await _settle(tester);

      expect(FakeApi.calls, contains('POST /notifications/$_baoNotice/read'));
      expect(_path(router), '/nhan-hang/5/gia-bao');
      expect(find.text('Giá báo phiếu 5'), findsOneWidget);
      expect(AppSession.instance.unreadNotifications, 1);
      await unmountApp(tester);
    },
  );

  testWidgets('Thông báo: phiếu mới mở đúng phiếu nhập', (tester) async {
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(tester, '/thong-bao', routes: _routes);

    await tester.tap(find.text('PN-081226-01, 6 dòng hàng, chờ sạp nhận.'));
    await _settle(tester);

    expect(FakeApi.calls, contains('POST /notifications/$_receiptNotice/read'));
    expect(_path(router), '/nhan-hang/6');
    await unmountApp(tester);
  });

  testWidgets('Thông báo: "Đọc hết" gọi read-all và xóa số trên thanh dưới', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/thong-bao', routes: _routes);

    await tester.tap(find.text('Đọc hết'));
    await _settle(tester);

    expect(FakeApi.calls, contains('POST /notifications/read-all'));
    expect(find.text('Không có thông báo chưa đọc'), findsOneWidget);
    expect(find.text('Đọc hết'), findsNothing);
    expect(AppSession.instance.unreadNotifications, 0);
    await unmountApp(tester);
  });

  testWidgets(
    'Thông báo: mở từ push (?id=) thì tải thông báo rồi mở chứng từ',
    (tester) async {
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(
        tester,
        '/thong-bao?id=$_baoNotice',
        routes: _routes,
      );
      await _settle(tester);

      expect(FakeApi.calls, contains('GET /notifications/$_baoNotice'));
      expect(FakeApi.calls, contains('POST /notifications/$_baoNotice/read'));
      expect(_path(router), '/nhan-hang/5/gia-bao');
      await unmountApp(tester);
    },
  );

  // ------------------------------------------------------------------ Tài khoản

  testWidgets('Tài khoản: thông tin từ phiên, đăng xuất máy khác', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    AppSession.instance.signInForTest({
      ...FakeApi.fixture('GET/me'),
      'other_devices': [
        {
          'id': 7,
          'name': 'iPad',
          'device_type': 'tablet',
          'platform': 'ios',
          'logged_in_at': '2026-12-08T05:48:00+07:00',
          'last_used_at': '2026-12-08T13:40:00+07:00',
          'is_current': false,
        },
      ],
    });
    FakeApi.overrides['DELETE /me/devices/7'] = (_) =>
        _json({'message': 'Đã đăng xuất máy đó.'}, 200);
    await pumpApp(tester, '/tai-khoan', routes: _routes);

    expect(find.text('Trần Thị Mai'), findsWidgets);
    expect(find.text('Đăng nhập bằng số 0935 555 447'), findsOneWidget);
    expect(find.text('Sạp A1'), findsOneWidget);
    expect(find.textContaining('sandbox, đăng nhập từ 12:01'), findsOneWidget);
    expect(find.text('1 máy'), findsOneWidget);
    expect(find.text('iPad'), findsOneWidget);

    await tester.tap(find.text('Đăng xuất'));
    await _settle(tester);
    expect(find.text('Đăng xuất iPad?'), findsOneWidget);
    await tester.tap(find.text('Đăng xuất').last);
    await _settle(tester);

    expect(FakeApi.calls, contains('DELETE /me/devices/7'));
    expect(FakeApi.calls.last, 'GET /me');
    expect(find.text('Không có'), findsOneWidget);
    expect(find.text('Đã đăng xuất iPad.'), findsOneWidget);
    await unmountApp(tester);
  });

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet hẹp', narrowTabletSize),
  ]) {
    testWidgets('$name: Tài khoản có máy khác tên dài không tràn', (
      tester,
    ) async {
      setScreenSize(tester, size);
      final errors = captureFlutterErrors();
      final me = FakeApi.fixture('GET/me');
      AppSession.instance.signInForTest({
        ...me,
        'device': {
          ...(me['device'] as Map<String, dynamic>),
          'name': 'Điện thoại Android (trình duyệt)',
        },
        'other_devices': [
          for (final id in [7, 8])
            {
              'id': id,
              'name': 'Tablet Android (trình duyệt) quầy sau',
              'device_type': 'tablet',
              'logged_in_at': '2026-12-05T05:48:00+07:00',
              'is_current': false,
            },
        ],
      });
      await pumpApp(tester, '/tai-khoan', routes: _routes);
      await tester.pump(const Duration(seconds: 1));

      expect(find.text('2 máy'), findsOneWidget);
      await unmountApp(tester);
      expect(errors, isEmpty, reason: errors.join('\n\n'));
    });
  }

  testWidgets(
    'Tài khoản: sai mật khẩu đang dùng thì báo dưới ô; đổi xong tắt vân tay',
    (tester) async {
      setScreenSize(tester, tabletSize);
      await AppSession.instance.enableBiometric();
      final keys = <String?>[];
      var wrong = true;
      FakeApi.overrides['PUT /me/password'] = (req) {
        keys.add(req.headers['Idempotency-Key']);
        return wrong
            ? _json({
                'message': 'Mật khẩu hiện tại không đúng.',
                'code': 'CURRENT_PASSWORD_INVALID',
              }, 422)
            : _json({
                'message': 'Đã đổi mật khẩu.',
                'revoked_devices': 1,
                'biometric_reset_required': true,
              }, 200);
      };
      await pumpApp(tester, '/tai-khoan', routes: _routes);

      Future<void> fillAndSubmit(String current) async {
        final fields = find.byType(TextField);
        await tester.enterText(fields.at(0), current);
        await tester.enterText(fields.at(1), 'matkhau-moi-2026');
        await tester.enterText(fields.at(2), 'matkhau-moi-2026');
        await tester.tap(find.text('Đổi mật khẩu').last);
        await _settle(tester);
      }

      await fillAndSubmit('sai-mat-khau');
      expect(FakeApi.bodies['PUT /me/password'], {
        'current_password': 'sai-mat-khau',
        'password': 'matkhau-moi-2026',
        'password_confirmation': 'matkhau-moi-2026',
      });
      expect(find.text('Mật khẩu hiện tại không đúng.'), findsOneWidget);
      expect(AppSession.instance.biometricEnabled, isTrue);

      wrong = false;
      await fillAndSubmit('matkhau-thu-nghiem');
      expect(keys, hasLength(2));
      expect(keys[0], isNotEmpty);
      expect(keys[1], keys[0]);
      expect(find.text('Mật khẩu hiện tại không đúng.'), findsNothing);
      expect(AppSession.instance.biometricEnabled, isFalse);
      expect(
        find.text(
          'Đã đổi mật khẩu. 1 máy khác đã bị đăng xuất. '
          'Muốn đăng nhập bằng vân tay thì bật lại.',
        ),
        findsOneWidget,
      );
      expect(FakeApi.calls, contains('GET /me'));
      // Lúc đăng nhập không ghi nhớ: phiên lại hết hạn sau 16 giờ.
      expect(FakeApi.bodies['PUT /auth/remember'], {'remember': false});
      await unmountApp(tester);
    },
  );
}
