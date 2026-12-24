import 'dart:convert';

import 'package:app_sap/data/payment_method.dart';
import 'package:app_sap/features/orders/orders_data.dart';
import 'package:app_sap/features/orders/routes.dart';
import 'package:app_sap/widgets/buttons.dart';
import 'package:app_sap/widgets/inputs.dart';
import 'package:calendar_date_picker2/calendar_date_picker2.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../smoke_paths/orders.dart';
import '../support/test_app.dart';

/// Đường dẫn của nhóm Đơn, thêm vài trang đích để thử chuyển trang.
final _routes = <RouteBase>[
  ...orderRoutes,
  GoRoute(path: '/nhan-hang', builder: (_, _) => const Text('Màn Nhận hàng')),
  GoRoute(
    path: '/khach/:id',
    builder: (_, s) => Text('Sổ nợ khách ${s.pathParameters['id']}'),
  ),
];

http.Response _json(Object body, [int status = 200]) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pump();
  await tester.tap(finder);
  await _settle(tester);
}

/// Nút chính theo nhãn (AppButton).
Finder _button(String label) => find.widgetWithText(AppButton, label);

/// Một trang `GET /sales` có [count] đơn (id từ [firstId]), dựng từ đơn đầu của tệp mẫu,
/// để thử danh sách dài hơn một trang.
http.Response _salesPage({
  required int page,
  required int lastPage,
  required int firstId,
  int count = 20,
}) {
  final body = FakeApi.fixture('GET/sales@per_page=50&range=shift');
  final sample = (body['data'] as List).first as Map<String, dynamic>;
  body['data'] = [
    for (var i = 0; i < count; i++)
      {...sample, 'id': firstId + i, 'code': 'DB-THU-${firstId + i}'},
  ];
  body['meta'] = {
    'current_page': page,
    'last_page': lastPage,
    'per_page': count,
    'total': count * lastPage,
  };
  return http.Response(
    jsonEncode(body),
    200,
    headers: {'content-type': 'application/json; charset=utf-8'},
  );
}

/// Số lần đã gọi trang [page] của `GET /sales`.
int _salesPageCalls(int page) => FakeApi.calls
    .where((c) => RegExp('^GET /sales\\?.*[?&]page=$page(&|\$)').hasMatch(c))
    .length;

/// Cuộn danh sách đơn xuống cuối.
Future<void> _scrollToEnd(WidgetTester tester) async {
  await tester.drag(find.byType(Scrollable).first, const Offset(0, -6000));
  await _settle(tester);
}

void main() {
  setUpAppTests();

  // ---------------------------------------------------------------- mở mọi màn

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
    ('tablet hẹp', narrowTabletSize),
  ]) {
    for (final path in orderSmokePaths) {
      testWidgets('$name $path', (tester) async {
        setScreenSize(tester, size);
        final errors = captureFlutterErrors();

        await pumpApp(tester, path, routes: orderRoutes);
        await tester.pump(const Duration(seconds: 2));
        await unmountApp(tester);

        expect(errors, isEmpty, reason: errors.join('\n\n'));
      });
    }
  }

  for (final path in orderAutoOpenPaths) {
    testWidgets('tablet: rời $path sang /nhan-hang không bị kéo lại', (
      tester,
    ) async {
      setScreenSize(tester, tabletSize);
      final router = await pumpApp(tester, path, routes: _routes);

      router.go('/nhan-hang');
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));

      expect(router.routerDelegate.currentConfiguration.uri.path, '/nhan-hang');
      await unmountApp(tester);
    });
  }

  // Tablet: Đơn hàng là mục của thanh bên, đổi sang không trượt như Bán hàng, Nhận hàng...
  // Điện thoại: Đơn hàng mở từ "Thêm", trượt vào như trang con.
  Page<Object?> topPage(WidgetTester tester) =>
      tester.widget<Navigator>(find.byType(Navigator).first).pages.last;

  for (final path in ['/don', '/don/loc', '/don/10', '/don/9/tra-hang']) {
    testWidgets('tablet $path: trang gốc của thanh bên, không trượt', (
      tester,
    ) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, path, routes: _routes);

      expect(topPage(tester), isA<NoTransitionPage<void>>());
      await unmountApp(tester);
    });
  }

  testWidgets(
    'tablet: từ Nhận hàng bấm sang Đơn hàng thì hiện ngay, không trượt',
    (tester) async {
      setScreenSize(tester, tabletSize);
      final router = await pumpApp(tester, '/nhan-hang', routes: _routes);

      router.go('/don');
      await tester.pump();

      // Không có hiệu ứng nên chỉ còn một trang, và trang đó đã ở đúng chỗ ngay khung hình đầu.
      expect(find.text('Màn Nhận hàng'), findsNothing);
      expect(topPage(tester), isA<NoTransitionPage<void>>());
      await unmountApp(tester);
    },
  );

  for (final path in ['/don', '/don/10']) {
    testWidgets('điện thoại $path: trang con, trượt vào', (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, path, routes: _routes);

      expect(topPage(tester), isA<MaterialPage<void>>());
      await unmountApp(tester);
    });
  }

  // ---------------------------------------------------------------- B01

  testWidgets('B01 điện thoại: số liệu ca và thẻ đơn lấy từ GET /sales', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don', routes: _routes);
    await _settle(tester);

    expect(FakeApi.calls, contains('GET /sales?range=shift&per_page=50'));
    expect(find.text('6 đơn'), findsOneWidget);
    expect(find.text('1 đơn có ghi nợ'), findsOneWidget);
    expect(find.text('13.069.800đ'), findsOneWidget);
    expect(find.text('tiền bán cộng thu nợ'), findsOneWidget);
    expect(find.text('DB-A1-081226-006'), findsOneWidget);
    expect(find.text('11:55, Quán phở Hồng, 4 dòng'), findsOneWidget);
    expect(find.text('Ghi nợ 2.296.000đ'), findsWidgets);
    expect(find.text('Tiền mặt 415.000đ'), findsOneWidget);
    expect(find.text('Chuyển khoản 190.000đ'), findsOneWidget);

    await _tap(tester, find.text('DB-A1-081226-005'));
    expect(find.text('Đơn DB-A1-081226-005'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets(
    'B01 điện thoại: thu tiền mặt, chuyển khoản là hàng thứ ba, dưới Tiền đã thu',
    (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don', routes: _routes);
      await _settle(tester);

      expect(find.text('11.083.800đ'), findsOneWidget);
      expect(find.text('98% tiền đã thu'), findsOneWidget);
      expect(find.text('2% tiền đã thu'), findsOneWidget);
      final paid = tester.getTopLeft(find.text('Tiền đã thu'));
      final debt = tester.getTopLeft(find.text('Ghi nợ mới'));
      final cash = tester.getTopLeft(find.text('Thu tiền mặt'));
      final transfer = tester.getTopLeft(find.text('Thu chuyển khoản'));
      expect(cash.dx, paid.dx);
      expect(cash.dy, greaterThan(paid.dy));
      expect(transfer.dx, debt.dx);
      expect(transfer.dy, cash.dy);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'B01 tablet: hai hàng 3 ô, Tiền đã thu đứng cạnh tiền mặt, chuyển khoản',
    (tester) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/don', routes: _routes);
      await _settle(tester);

      Offset at(String label) => tester.getTopLeft(find.text(label));
      expect(at('Doanh thu').dy, at('Số đơn').dy);
      expect(at('Ghi nợ mới').dy, at('Số đơn').dy);
      expect(at('Tiền đã thu').dy, greaterThan(at('Số đơn').dy));
      expect(at('Thu tiền mặt').dy, at('Tiền đã thu').dy);
      expect(at('Thu chuyển khoản').dy, at('Tiền đã thu').dy);
      expect(at('Tiền đã thu').dx, at('Số đơn').dx);
      expect(find.text('190.000đ'), findsWidgets);
      await unmountApp(tester);
    },
  );

  testWidgets('B01 tablet: bấm dòng mở ngăn chi tiết, nút theo can_edit', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don', routes: _routes);
    await _settle(tester);

    // Cột "Khách trả": số tiền, dòng dưới là hình thức trả; đơn ghi nợ hết là "–".
    expect(find.text('Khách trả'), findsOneWidget);
    expect(find.text('5.248.800đ'), findsNWidgets(2));
    expect(
      find.text('Tiền mặt'),
      findsNWidgets(5),
    ); // 4 dòng + nút lọc "Hình thức"
    expect(
      find.text('Chuyển khoản'),
      findsNWidgets(2),
    ); // dòng 081226-004 + nút lọc
    expect(find.text('Thanh toán'), findsNWidgets(2)); // nhãn lọc + đầu cột
    expect(find.text('Hình thức'), findsOneWidget);

    await tester.tap(find.text('DB-A1-081226-005'));
    await _settle(tester);

    expect(FakeApi.calls, contains('GET /sales/9'));
    expect(find.text('Bắp cải'), findsOneWidget);
    expect(find.text('Lô nhận 07/12, Bịch 10 kg'), findsNWidgets(2));
    final edit = tester.widget<AppButton>(_button('Sửa đơn'));
    expect(edit.onPressed, isNotNull);

    // Tên khách sỉ dẫn sang sổ nợ của khách.
    await tester.tap(find.text('Quán phở Hồng').last);
    await _settle(tester);
    expect(find.text('Sổ nợ khách 2'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('B01: tải lỗi thì hiện khung lỗi, bấm Thử lại tải lại', (
    tester,
  ) async {
    FakeApi.overrides['GET /sales'] = (_) => throw http.ClientException('x');
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don', routes: _routes);
    await _settle(tester);

    expect(find.text('Mất kết nối'), findsOneWidget);

    FakeApi.overrides.remove('GET /sales');
    await tester.tap(_button('Thử lại'));
    await _settle(tester);
    expect(find.text('DB-A1-081226-006'), findsOneWidget);
    await unmountApp(tester);
  });

  // ------------------------------------------------------- B05, B06, I09

  testWidgets(
    'B05 điện thoại: ngăn Lọc đơn chọn Ghi nợ thì chỉ còn đơn ghi nợ',
    (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don/loc', routes: _routes);
      await _settle(tester);

      expect(find.text('Lọc đơn'), findsOneWidget);
      expect(find.text('Trả một phần'), findsOneWidget);
      await tester.tap(find.text('Ghi nợ').last);
      await _settle(tester);
      await tester.tap(find.textContaining(RegExp(r'^Xem( \d+)? đơn$')));
      await _settle(tester);

      expect(
        FakeApi.calls,
        contains('GET /sales?range=shift&payment=debt&per_page=50'),
      );
      expect(find.text('DB-A1-081226-005'), findsOneWidget);
      expect(find.text('DB-A1-081226-006'), findsNothing);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'B05 điện thoại: chọn hình thức Chuyển khoản thì gửi method, nút lọc ghi theo',
    (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don/loc', routes: _routes);
      await _settle(tester);

      expect(
        find.text('Chọn thời gian, khách, thanh toán và hình thức trả'),
        findsOneWidget,
      );
      expect(find.text('Hình thức trả'), findsOneWidget);
      await _tap(tester, find.text('Chuyển khoản').last);
      await tester.tap(find.textContaining(RegExp(r'^Xem( \d+)? đơn$')));
      await _settle(tester);

      expect(
        FakeApi.calls,
        contains('GET /sales?range=shift&method=transfer&per_page=50'),
      );
      expect(find.text('DB-A1-081226-004'), findsOneWidget);
      expect(find.text('DB-A1-081226-006'), findsNothing);
      expect(
        find.text('Ca 08/12 đang mở, chuyển khoản, 1 đơn'),
        findsOneWidget,
      );
      // Nút lọc thứ ba ghi hình thức đang lọc.
      expect(find.text('Chuyển khoản'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets('B01 tablet: thanh Hình thức lọc theo chuyển khoản', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don', routes: _routes);
    await _settle(tester);

    await tester.tap(find.text('Chuyển khoản').first); // nút trên thanh lọc
    await _settle(tester);

    expect(
      FakeApi.calls,
      contains('GET /sales?range=shift&method=transfer&per_page=50'),
    );
    expect(find.text('DB-A1-081226-004'), findsOneWidget);
    expect(find.text('DB-A1-081226-006'), findsNothing);
    expect(find.text('Khách đã trả'), findsOneWidget); // số liệu trên đơn khớp
    expect(_button('Xóa bộ lọc'), findsOneWidget);
    // Có lọc: tiền thu không chia được theo đơn nên không có hai ô này.
    expect(find.text('Thu tiền mặt'), findsNothing);
    expect(find.text('Thu chuyển khoản'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets(
    'B02, B07: chi tiết ghi hình thức trả, chuyển khoản là "Khách chuyển"',
    (tester) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/don/10', routes: _routes);
      await _settle(tester);
      expect(find.text('Hình thức trả'), findsOneWidget);
      expect(find.text('Khách đưa'), findsOneWidget);
      await unmountApp(tester);

      await pumpApp(tester, '/don/1', routes: _routes);
      await _settle(tester);
      expect(find.text('Hình thức trả'), findsOneWidget);
      expect(find.text('Khách chuyển'), findsOneWidget);
      expect(find.text('Khách đưa'), findsNothing);

      // Đơn ghi nợ hết: không có hình thức trả.
      await unmountApp(tester);
      await pumpApp(tester, '/don/9', routes: _routes);
      await _settle(tester);
      expect(find.text('Hình thức trả'), findsNothing);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'B05: "Chọn ngày" hiện hai ô dd/mm/yyyy, bấm ô mở lịch chọn khoảng rồi lọc theo khoảng',
    (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don/loc', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Chọn ngày')); // nút trong hàng thời gian
      await _settle(tester);
      // Không gõ tay: không có ô nhập chữ nào trong ngăn.
      expect(
        find.descendant(
          of: find.byType(BottomSheet),
          matching: find.byType(TextField),
        ),
        findsNothing,
      );
      expect(find.text('dd/mm/yyyy'), findsNWidgets(2));

      // Bấm "Hủy" trên lịch: hai ô vẫn trống.
      await tester.tap(find.text('dd/mm/yyyy').first);
      await _settle(tester);
      expect(find.byType(CalendarDatePicker2WithActionButtons), findsOneWidget);
      await tester.tap(find.text('Hủy').last);
      await _settle(tester);
      expect(find.text('dd/mm/yyyy'), findsNWidgets(2));

      // Bấm ô "Đến ngày" cũng mở lịch; chọn một ngày rồi "Chọn" là xem đúng ngày đó.
      await tester.tap(find.text('dd/mm/yyyy').last);
      await _settle(tester);
      final calendar = find.byType(CalendarDatePicker2WithActionButtons);
      await tester.tap(
        find.descendant(of: calendar, matching: find.text('1')).first,
      );
      await tester.pump();
      await tester.tap(
        find.descendant(of: calendar, matching: find.text('Chọn')),
      );
      await _settle(tester);
      expect(calendar, findsNothing);

      final now = DateTime.now();
      final first = DateTime(now.year, now.month);
      String two(int v) => v.toString().padLeft(2, '0');
      final shown = '${two(first.day)}/${two(first.month)}/${first.year}';
      expect(find.text(shown), findsNWidgets(2)); // ô Từ ngày và Đến ngày
      await tester.tap(find.textContaining(RegExp(r'^Xem( \d+)? đơn$')));
      await _settle(tester);

      final iso = '${first.year}-${two(first.month)}-01';
      expect(
        FakeApi.calls,
        contains('GET /sales?from=$iso&to=$iso&per_page=50'),
      );
      await unmountApp(tester);
    },
  );

  testWidgets(
    'B06: đơn 7 ngày của một khách, đơn ca đã chốt mở ra không có nút sửa',
    (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don?ky=7d&khach=1', routes: _routes);
      await _settle(tester);

      expect(
        FakeApi.calls,
        contains('GET /sales?range=7d&customer=1&per_page=50'),
      );
      // Tên khách lấy từ đơn đầu tiên khi tải xong (đường dẫn chỉ có id).
      expect(find.textContaining('Quán cơm Út Mười'), findsWidgets);
      expect(find.text('DB-A1-071226-002'), findsOneWidget);

      await _tap(tester, find.text('DB-A1-051226-001'));
      expect(find.text('Đơn DB-A1-051226-001'), findsOneWidget);
      expect(_button('Sửa đơn'), findsNothing);
      expect(_button('Khách trả hàng'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets('I09: tìm mã đơn không có thì báo không tìm thấy', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don', routes: _routes);
    await _settle(tester);

    await tester.enterText(find.byType(TextField).first, '999');
    await tester.pump(const Duration(seconds: 1));
    await _settle(tester);

    expect(FakeApi.calls, contains('GET /sales?range=shift&q=999&per_page=50'));
    expect(find.text('Không thấy đơn nào khớp “999”'), findsOneWidget);
    // Bấm "Xóa bộ lọc" thì về đơn của ca đang mở.
    await tester.tap(find.text('Xóa bộ lọc').last);
    await _settle(tester);
    expect(find.text('DB-A1-081226-006'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('tablet: mục Đơn hàng đứng thứ hai ở thanh bên', (tester) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don', routes: _routes);
    await _settle(tester);

    final sell = tester.getTopLeft(find.text('Bán hàng').first);
    final orders = tester.getTopLeft(find.text('Đơn hàng').first);
    final receive = tester.getTopLeft(find.text('Nhận hàng').first);
    expect(orders.dy, greaterThan(sell.dy));
    expect(orders.dy, lessThan(receive.dy));
    await unmountApp(tester);
  });

  // ------------------------------------------------- tự tải thêm khi cuộn

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
  ]) {
    testWidgets('B01 $name: cuộn tới cuối thì tự tải trang sau, không cần bấm', (
      tester,
    ) async {
      FakeApi.overrides['GET /sales'] = (req) {
        final page = int.parse(req.url.queryParameters['page'] ?? '1');
        return _salesPage(page: page, lastPage: 2, firstId: page * 100);
      };
      setScreenSize(tester, size);
      await pumpApp(tester, '/don', routes: _routes);
      await _settle(tester);

      // Trang đầu đã đủ dài: chưa cuộn thì chưa gọi trang sau.
      expect(_salesPageCalls(2), 0);
      expect(find.text('Xem thêm'), findsNothing);

      await _scrollToEnd(tester);
      expect(_salesPageCalls(2), 1);
      // Tải thêm không làm danh sách nhảy về đầu.
      final position = tester
          .state<ScrollableState>(find.byType(Scrollable).first)
          .position;
      expect(position.pixels, greaterThan(500));

      // Đơn cuối của trang 2 hiện ra; hết trang nên cuộn nữa cũng không gọi thêm.
      await _scrollToEnd(tester);
      expect(find.text('DB-THU-219'), findsOneWidget);
      expect(_salesPageCalls(2), 1);
      expect(_salesPageCalls(3), 0);
      await unmountApp(tester);
    });
  }

  testWidgets(
    'B01: tải trang sau lỗi thì hiện "Thử lại" cuối danh sách, không tự gọi dồn',
    (tester) async {
      var offline = true;
      FakeApi.overrides['GET /sales'] = (req) {
        final page = int.parse(req.url.queryParameters['page'] ?? '1');
        if (page > 1 && offline) throw http.ClientException('offline');
        return _salesPage(page: page, lastPage: 2, firstId: page * 100);
      };
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don', routes: _routes);
      await _settle(tester);

      await _scrollToEnd(tester);
      expect(_salesPageCalls(2), 1);
      expect(_button('Thử lại'), findsOneWidget);
      expect(find.textContaining('Không kết nối được máy chủ'), findsOneWidget);

      // Cuộn lên rồi xuống lại: vẫn chờ người dùng bấm, không gọi lại.
      await tester.drag(find.byType(Scrollable).first, const Offset(0, 800));
      await _settle(tester);
      await _scrollToEnd(tester);
      expect(_salesPageCalls(2), 1);

      offline = false;
      await _tap(tester, _button('Thử lại'));
      expect(_salesPageCalls(2), 2);
      await _scrollToEnd(tester);
      expect(find.text('DB-THU-219'), findsOneWidget);
      expect(_button('Thử lại'), findsNothing);
      await unmountApp(tester);
    },
  );

  testWidgets('B01: trang đầu chưa kín màn thì tự tải tiếp cho kín', (
    tester,
  ) async {
    FakeApi.overrides['GET /sales'] = (req) {
      final page = int.parse(req.url.queryParameters['page'] ?? '1');
      return _salesPage(page: page, lastPage: 3, firstId: page * 100, count: 2);
    };
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don', routes: _routes);
    await _settle(tester);
    await _settle(tester);

    // Mỗi trang 2 đơn không kín màn tablet: tải lần lượt tới hết 3 trang.
    expect(_salesPageCalls(2), 1);
    expect(_salesPageCalls(3), 1);
    expect(find.text('DB-THU-301'), findsOneWidget);
    await unmountApp(tester);
  });

  // ---------------------------------------------------------------- B02

  testWidgets('B02 điện thoại: dòng hàng, lô, quy cách và tiền của đơn', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/9', routes: _routes);
    await _settle(tester);

    expect(find.text('Đơn DB-A1-081226-005'), findsOneWidget);
    expect(find.text('08/12/2026 11:55, Trần Thị Mai bán'), findsOneWidget);
    expect(find.text('Khách sỉ, 0902 555 761'), findsOneWidget);
    expect(find.text('120 kg × 11.300đ'), findsOneWidget);
    expect(find.text('6 bịch × 92.000đ'), findsOneWidget);
    expect(find.text('Ghi nợ từ đơn này'), findsOneWidget);
    expect(tester.widget<AppButton>(_button('Sửa đơn')).onPressed, isNotNull);
    await unmountApp(tester);
  });

  testWidgets('B07: đơn của ca đã chốt không sửa được nhưng vẫn ghi trả hàng', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/1', routes: _routes);
    await _settle(tester);

    expect(_button('Sửa đơn'), findsNothing);
    expect(find.textContaining('đã chốt lúc 07/12 06:05'), findsOneWidget);
    expect(find.textContaining('tiền tính vào ca đang mở'), findsOneWidget);

    await _tap(tester, _button('Khách trả hàng'));
    expect(_button('Ghi nhận trả hàng'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('B07 tablet: ngăn đơn của ca đã chốt có nút Khách trả hàng', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don/1', routes: _routes);
    await _settle(tester);

    expect(_button('Sửa đơn'), findsNothing);
    expect(_button('Đóng'), findsOneWidget);
    await _tap(tester, _button('Khách trả hàng'));
    expect(_button('Ghi nhận trả hàng'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('B07: đơn của ca đã chốt đã trả hết hàng thì không còn nút nào', (
    tester,
  ) async {
    final sale = FakeApi.fixture('GET/sales/1')['data'] as Map<String, dynamic>;
    sale['can_return'] = false;
    FakeApi.overrides['GET /sales/1'] = (_) => _json({'data': sale});
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/1', routes: _routes);
    await _settle(tester);

    expect(_button('Sửa đơn'), findsNothing);
    expect(_button('Khách trả hàng'), findsNothing);
    expect(find.textContaining('Hàng của đơn đã trả hết'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('B02: đơn có trả hàng hiện số đã trả và các lần trả', (
    tester,
  ) async {
    final returned = FakeApi.fixture('POST/sales/9/returns')['sale'];
    FakeApi.overrides['GET /sales/9'] = (_) => _json({'data': returned});
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/9', routes: _routes);
    await _settle(tester);

    expect(find.text('Có trả hàng'), findsOneWidget);
    expect(find.text('Đã trả 2 bịch'), findsOneWidget);
    expect(find.text('Khách đã trả hàng'), findsOneWidget);
    expect(find.text('Su su 2 bịch'), findsOneWidget);
    expect(find.text('trừ nợ 184.000đ'), findsOneWidget);
    expect(tester.widget<AppButton>(_button('Sửa đơn')).onPressed, isNull);
    await unmountApp(tester);
  });

  testWidgets('B02: đơn chuyển khoản báo tiền về, chưa đủ thì mở lại mã QR', (
    tester,
  ) async {
    Map<String, Object?> transfer(String status, int received) => {
      'code': 'DB-A1-081226-004',
      'status': status,
      'expected_amount': 190000,
      'received_amount': received,
      'remaining_amount': 190000 - received,
      'received_at': received > 0 ? '2026-12-08T11:21:00+07:00' : null,
      'gateway': received > 0 ? 'VPBank' : null,
      'transfers_count': received > 0 ? 1 : 0,
    };
    final sale = FakeApi.fixture('GET/sales/8')['data'] as Map<String, dynamic>;
    sale['transfer'] = transfer('waiting', 0);
    FakeApi.overrides['GET /sales/8'] = (_) => _json({'data': sale});
    FakeApi.overrides['GET /sales/8/transfer'] = (_) =>
        _json({'data': transfer('received', 190000)});
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/8', routes: _routes);
    await _settle(tester);

    expect(
      find.text('Chưa thấy tiền chuyển khoản 190.000đ về tài khoản vựa.'),
      findsOneWidget,
    );
    await _tap(tester, find.text('Hiện mã QR'));
    // Hộp mã QR hỏi máy chủ ngay: tiền đã về.
    expect(find.text('DB-A1-081226-004, Khách lẻ'), findsOneWidget);
    expect(find.byKey(const Key('transfer-received')), findsOneWidget);
    await _tap(tester, find.text('Xong'));

    expect(
      find.text('Đã nhận chuyển khoản 190.000đ, VPBank lúc 11:21 08/12.'),
      findsOneWidget,
    );
    expect(find.text('Hiện mã QR'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('B02: đơn tiền mặt không có dòng chuyển khoản', (tester) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/9', routes: _routes);
    await _settle(tester);
    expect(find.byKey(const Key('transfer-status-note')), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('B02: id không có thì báo không tìm thấy', (tester) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/999', routes: _routes);
    await _settle(tester);
    expect(find.text('Không tìm thấy đơn'), findsOneWidget);
    await unmountApp(tester);
  });

  // ---------------------------------------------------------------- B03

  testWidgets('B03: giảm số lượng, bỏ dòng, gửi PUT đúng và báo trừ nợ', (
    tester,
  ) async {
    String? key;
    final ok = FakeApi.fixture('PUT/sales/9');
    FakeApi.overrides['PUT /sales/9'] = (req) {
      key = req.headers['Idempotency-Key'];
      return _json(ok);
    };
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(tester, '/don/9/sua', routes: _routes);
    await _settle(tester);

    // Ô thứ ba là số lượng Su su (Bắp cải: số lượng, giá; Su su: số lượng...).
    await tester.enterText(find.byType(TextField).at(2), '4');
    await _settle(tester);
    expect(find.text('Đã sửa'), findsOneWidget);

    await tester.tap(find.byTooltip('Bỏ dòng này').last);
    await _settle(tester);
    // Giảm 184.000đ + 84.000đ, đơn ghi nợ nên trừ vào nợ.
    expect(find.text('2.028.000đ'), findsOneWidget);
    expect(find.text('Trừ vào nợ'), findsOneWidget);

    await tester.tap(_button('Lưu thay đổi'));
    await _settle(tester);

    expect(FakeApi.bodies['PUT /sales/9'], {
      'lines': [
        {'id': 17, 'quantity': 120, 'unit_price': 11300},
        {'id': 18, 'quantity': 4, 'unit_price': 92000},
        {'id': 19, 'quantity': 2, 'unit_price': 152000},
      ],
    });
    expect(key, isNotNull);
    expect(find.textContaining('trừ nợ 268.000đ'), findsOneWidget);
    expect(find.textContaining('Nợ của khách 2.028.000đ'), findsOneWidget);
    expect(router.routerDelegate.currentConfiguration.uri.path, '/don');
    expect(FakeApi.calls, contains('GET /me'));
    expect(FakeApi.container.read(ordersProvider).detail(9)!.total, 2028000);
    await unmountApp(tester);
  });

  testWidgets(
    'B03: máy chủ tính thử lần sửa, khối tổng dùng số của máy chủ và báo lỗi sớm',
    (tester) async {
      FakeApi.overrides['POST /sales/9/quote'] = (_) => _json({
        'total_before': 2296000,
        'total_amount': 2212000,
        'paid_amount': 2000000,
        'debt_amount': 212000,
        'cash_refund_amount': 24000,
        'debt_offset_amount': 60000,
        'change_amount': 0,
        'debt_change': -60000,
        'debt_before': 2296000,
        'debt_after': 2236000,
      });
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/don/9/sua', routes: _routes);
      await _settle(tester);
      expect(FakeApi.calls, isNot(contains('POST /sales/9/quote')));

      // Su su từ 6 xuống 4: giảm 184.000đ. Chờ hết thời gian hoãn rồi app mới hỏi máy chủ.
      await tester.enterText(find.byType(TextField).at(2), '4');
      await _settle(tester);
      expect(FakeApi.bodies['POST /sales/9/quote'], {
        'lines': [
          {'id': 17, 'quantity': 120, 'unit_price': 11300},
          {'id': 18, 'quantity': 4, 'unit_price': 92000},
          {'id': 19, 'quantity': 2, 'unit_price': 152000},
          {'id': 20, 'quantity': 14, 'unit_price': 6000},
        ],
      });
      // Số của máy chủ, không phải số app tự ước tính (trừ nợ cả 184.000đ).
      expect(find.text('Trừ vào nợ'), findsOneWidget);
      expect(find.text('60.000đ'), findsOneWidget);
      expect(find.text('Trả lại khách'), findsOneWidget);
      expect(find.text('24.000đ'), findsOneWidget);
      expect(find.text('Nợ của khách sau khi sửa'), findsOneWidget);
      expect(find.text('2.236.000đ'), findsOneWidget);

      // Máy chủ từ chối lần sửa: báo ngay, chưa cần bấm Lưu.
      FakeApi.overrides['POST /sales/9/quote'] = (_) => _json({
        'message': 'Khách đã trả nợ của đơn này bằng một lần thu nợ riêng.',
        'code': 'DEBT_WOULD_BE_NEGATIVE',
      }, 422);
      await tester.enterText(find.byType(TextField).at(2), '3');
      await _settle(tester);
      expect(
        find.text('Khách đã trả nợ của đơn này bằng một lần thu nợ riêng.'),
        findsOneWidget,
      );
      expect(find.text('Nợ của khách sau khi sửa'), findsNothing);
      expect(FakeApi.calls, isNot(contains('PUT /sales/9')));
      await unmountApp(tester);
    },
  );

  testWidgets('B03 khách lẻ: đơn tăng thì gửi extra_cash bằng phần tăng', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don/10/sua', routes: _routes);
    await _settle(tester);

    await tester.enterText(find.byType(TextField).at(0), '3');
    await _settle(tester);
    await tester.tap(_button('Lưu thay đổi'));
    await _settle(tester);

    final body = FakeApi.bodies['PUT /sales/10']! as Map;
    expect(body['extra_cash'], 160000);
    expect((body['lines'] as List).first, {
      'id': 21,
      'quantity': 3,
      'unit_price': 160000,
    });
    expect(find.textContaining('thu thêm 160.000đ'), findsOneWidget);
    await unmountApp(tester);
  });

  group('B03 khách sỉ sửa tiền đã trả', () {
    Finder tab(String label) => find.descendant(
      of: find.byType(SegmentedTabs<PayTab>),
      matching: find.text(label),
    );

    PayTab selected(WidgetTester tester) => tester
        .widget<SegmentedTabs<PayTab>>(find.byType(SegmentedTabs<PayTab>))
        .selected;

    /// Ô "Khách đã trả cho đơn này": ô nhập cuối của màn.
    Finder paidField() => find.byType(TextField).last;
    String paidText(WidgetTester tester) =>
        tester.widget<TextField>(paidField()).controller!.text;

    bool canSave(WidgetTester tester) =>
        tester.widget<AppButton>(_button('Lưu thay đổi')).onPressed != null;

    /// Đơn 9 (2.296.000đ) khách đã trả [paid] bằng [method].
    void paidOrder(int paid, String method) =>
        FakeApi.overrides['GET /sales/9'] = (_) {
          final j = FakeApi.fixture('GET/sales/9');
          (j['data'] as Map<String, dynamic>).addAll({
            'paid_amount': paid,
            'debt_amount': 2296000 - paid,
            'cash_given': paid,
            'payment_method': method,
          });
          return _json(j);
        };

    /// Máy chủ lưu: trả lại đơn với số đã trả vừa gửi.
    void answerSave() => FakeApi.overrides['PUT /sales/9'] = (req) {
      final body = jsonDecode(req.body) as Map;
      final paid = body['paid_amount'] as int;
      final j = FakeApi.fixture('GET/sales/9');
      (j['data'] as Map<String, dynamic>).addAll({
        'paid_amount': paid,
        'debt_amount': 2296000 - paid,
        'cash_given': paid,
        'payment_method': body['payment_method'],
      });
      return _json({...j, 'debt_change': 0, 'debt_after': 2296000 - paid});
    };

    const lines = [
      {'id': 17, 'quantity': 120, 'unit_price': 11300},
      {'id': 18, 'quantity': 6, 'unit_price': 92000},
      {'id': 19, 'quantity': 2, 'unit_price': 152000},
      {'id': 20, 'quantity': 14, 'unit_price': 6000},
    ];

    for (final (name, size) in [
      ('điện thoại 360', const Size(360, 640)),
      ('tablet', tabletSize),
    ]) {
      testWidgets('$name: đơn ghi nợ thành đã trả đủ, rồi trả một phần', (
        tester,
      ) async {
        final errors = captureFlutterErrors();
        answerSave();
        setScreenSize(tester, size);
        await pumpApp(tester, '/don/9/sua', routes: _routes);
        await _settle(tester);

        // Đúng thẻ lúc bán, chưa sửa gì thì chưa lưu được.
        expect(selected(tester), PayTab.debt);
        expect(find.text('Khách đã trả cho đơn này'), findsNothing);
        expect(canSave(tester), isFalse);

        // Rời Ghi nợ: tiền về đủ đơn. Tổng đơn không đổi nên chỉ một dòng tổng.
        await _tap(tester, tab('Tiền mặt'));
        expect(paidText(tester), '2.296.000');
        expect(find.text('Khách trả đủ đơn.'), findsOneWidget);
        expect(find.text('Tổng đơn'), findsOneWidget);
        expect(find.text('Tổng cũ'), findsNothing);
        expect(FakeApi.bodies['POST /sales/9/quote'], {
          'lines': lines,
          'paid_amount': 2296000,
          'payment_method': 'cash',
        });

        // Chuyển khoản một phần: giữ số đang nhập, phần thiếu vào nợ.
        await tester.enterText(paidField(), '1000000');
        await _settle(tester);
        await _tap(tester, tab('Chuyển khoản'));
        expect(paidText(tester), '1.000.000');
        expect(find.text('Còn thiếu 1.296.000đ, ghi vào nợ.'), findsOneWidget);
        expect(find.text('1.296.000đ'), findsOneWidget);

        await tester.tap(_button('Lưu thay đổi'));
        await _settle(tester);
        expect(FakeApi.bodies['PUT /sales/9'], {
          'lines': lines,
          'paid_amount': 1000000,
          'payment_method': 'transfer',
        });
        expect(
          find.textContaining('khách đã trả 1.000.000đ chuyển khoản'),
          findsOneWidget,
        );
        await unmountApp(tester);
        expect(errors, isEmpty, reason: errors.join('\n\n'));
      });
    }

    testWidgets('đơn đã trả đủ thành ghi nợ; chọn lại như cũ thì không lưu', (
      tester,
    ) async {
      paidOrder(2296000, 'transfer');
      answerSave();
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don/9/sua', routes: _routes);
      await _settle(tester);
      expect(selected(tester), PayTab.transfer);
      expect(paidText(tester), '2.296.000');

      await _tap(tester, tab('Tiền mặt'));
      expect(canSave(tester), isTrue);
      await _tap(tester, tab('Chuyển khoản'));
      expect(canSave(tester), isFalse);

      await _tap(tester, tab('Ghi nợ'));
      expect(find.text('Khách đã trả cho đơn này'), findsNothing);
      expect(
        find.text('Khách chưa trả đồng nào, cả đơn ghi vào nợ.'),
        findsOneWidget,
      );
      await tester.tap(_button('Lưu thay đổi'));
      await _settle(tester);
      final body = FakeApi.bodies['PUT /sales/9']! as Map;
      expect(body['paid_amount'], 0);
      expect(body['payment_method'], 'cash');
      expect(find.textContaining('ghi nợ cả đơn'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('trả đủ thì đi theo tổng đơn, nhập quá tiền đơn thì báo', (
      tester,
    ) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/don/9/sua', routes: _routes);
      await _settle(tester);
      await _tap(tester, tab('Tiền mặt'));

      // Su su từ 6 xuống 4: đơn còn 2.112.000đ, khách vẫn trả đủ.
      await tester.enterText(find.byType(TextField).at(2), '4');
      await _settle(tester);
      expect(paidText(tester), '2.112.000');
      expect(find.text('Tổng cũ'), findsOneWidget);
      expect(
        (FakeApi.bodies['POST /sales/9/quote']! as Map)['paid_amount'],
        2112000,
      );

      await tester.enterText(paidField(), '2296000');
      await _settle(tester);
      expect(
        find.text(
          'Không quá tiền đơn 2.112.000đ. Phần trả nợ cũ ghi ở Thu nợ.',
        ),
        findsOneWidget,
      );
      expect(canSave(tester), isFalse);
      await unmountApp(tester);
    });

    testWidgets('chưa sửa tiền thì ô theo số máy chủ tính và không gửi', (
      tester,
    ) async {
      paidOrder(2000000, 'cash');
      FakeApi.overrides['POST /sales/9/quote'] = (_) => _json({
        'total_before': 2296000,
        'total_amount': 1744000,
        'paid_amount': 1700000,
        'debt_amount': 44000,
        'cash_refund_amount': 300000,
        'debt_offset_amount': 252000,
      });
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/don/9/sua', routes: _routes);
      await _settle(tester);
      expect(paidText(tester), '2.000.000');
      expect(find.text('Còn thiếu 296.000đ, ghi vào nợ.'), findsOneWidget);

      await tester.tap(find.byTooltip('Bỏ dòng này').at(1));
      await _settle(tester);
      expect(paidText(tester), '1.700.000');
      expect(find.text('Trả lại khách'), findsOneWidget);
      expect(
        (FakeApi.bodies['POST /sales/9/quote']! as Map).keys,
        isNot(contains('paid_amount')),
      );
      await unmountApp(tester);
    });

    testWidgets('máy chủ không cho sửa tiền thì báo dưới ô tiền', (
      tester,
    ) async {
      const message = 'Ngân hàng đã báo nhận 1.000.000đ cho đơn này.';
      paidOrder(2296000, 'transfer');
      FakeApi.overrides['POST /sales/9/quote'] = (_) =>
          _json({'message': message, 'code': 'SALE_TRANSFER_RECEIVED'}, 409);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don/9/sua', routes: _routes);
      await _settle(tester);
      await _tap(tester, tab('Ghi nợ'));
      expect(
        find.descendant(
          of: find.byType(FieldHint),
          matching: find.text(message),
        ),
        findsOneWidget,
      );
      await unmountApp(tester);
    });

    testWidgets('khách lẻ không có phần này', (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don/10/sua', routes: _routes);
      await _settle(tester);
      expect(find.byType(SegmentedTabs<PayTab>), findsNothing);
      expect(find.text('Tiền khách đưa thêm'), findsOneWidget);
      await unmountApp(tester);
    });
  });

  testWidgets('B03: mất mạng thì bấm lại gửi đúng Idempotency-Key cũ', (
    tester,
  ) async {
    final keys = <String?>[];
    var fail = true;
    final ok = FakeApi.fixture('PUT/sales/10');
    FakeApi.overrides['PUT /sales/10'] = (req) {
      keys.add(req.headers['Idempotency-Key']);
      if (fail) throw http.ClientException('offline');
      return _json(ok);
    };
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don/10/sua', routes: _routes);
    await _settle(tester);

    await tester.enterText(find.byType(TextField).at(0), '3');
    await _settle(tester);
    await tester.tap(_button('Lưu thay đổi'));
    await _settle(tester);
    expect(find.textContaining('Không kết nối được máy chủ'), findsOneWidget);

    fail = false;
    await tester.tap(_button('Lưu thay đổi'));
    await _settle(tester);

    expect(keys, hasLength(2));
    expect(keys.first, isNotNull);
    expect(keys.last, keys.first);
    await unmountApp(tester);
  });

  testWidgets('B03: lỗi nghiệp vụ DEBT_WOULD_BE_NEGATIVE hiện đúng câu', (
    tester,
  ) async {
    const message =
        'Khách đã trả nợ của đơn này bằng một lần thu nợ riêng nên phần giảm lớn hơn số tiền đã trả cho đơn.';
    FakeApi.overrides['PUT /sales/9'] = (_) =>
        _json({'message': message, 'code': 'DEBT_WOULD_BE_NEGATIVE'}, 422);
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don/9/sua', routes: _routes);
    await _settle(tester);

    await tester.enterText(find.byType(TextField).at(2), '1');
    await _settle(tester);
    await tester.tap(_button('Lưu thay đổi'));
    await _settle(tester);

    // Hiện trong hộp ghi chú đầu trang và ở thanh thông báo; vẫn ở màn sửa.
    expect(find.text(message), findsNWidgets(2));
    expect(find.text('Sửa đơn DB-A1-081226-005'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('B03: ca đã chốt (409) thì tải lại và khóa màn sửa', (
    tester,
  ) async {
    const message =
        'Ca của đơn này đã chốt nên không sửa được. Bán nhầm thì ghi khách trả hàng.';
    FakeApi.overrides['PUT /sales/9'] = (_) {
      FakeApi.overrides['GET /sales/9'] = (_) {
        final j = FakeApi.fixture('GET/sales/9');
        (j['data'] as Map)['can_edit'] = false;
        return _json(j);
      };
      return _json({'message': message, 'code': 'SALE_SHIFT_CLOSED'}, 409);
    };
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don/9/sua', routes: _routes);
    await _settle(tester);

    await tester.enterText(find.byType(TextField).at(2), '5');
    await _settle(tester);
    await tester.tap(_button('Lưu thay đổi'));
    await _settle(tester);

    expect(find.text(message), findsWidgets);
    expect(_button('Lưu thay đổi'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets(
    'B03: đơn vừa được sửa ở nơi khác thì không ghi đè, tải lại đơn mới để sửa',
    (tester) async {
      Map<String, dynamic> order(int revision, {num? firstQty}) {
        final j = FakeApi.fixture('GET/sales/9');
        final data = j['data'] as Map;
        data['revision'] = revision;
        if (firstQty != null) (data['lines'] as List)[0]['quantity'] = firstQty;
        return j;
      }

      FakeApi.overrides['GET /sales/9'] = (_) => _json(order(0));
      FakeApi.overrides['PUT /sales/9'] = (_) {
        // Thương lái đã sửa trên CRM trong lúc màn này đang mở.
        FakeApi.overrides['GET /sales/9'] = (_) => _json(order(1, firstQty: 7));
        return _json({
          'message': 'Đơn vừa được sửa ở nơi khác.',
          'code': 'SALE_CHANGED',
          'meta': {'revision': 1},
        }, 409);
      };
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/don/9/sua', routes: _routes);
      await _settle(tester);

      await tester.enterText(find.byType(TextField).at(2), '1');
      await _settle(tester);
      await tester.tap(_button('Lưu thay đổi'));
      await _settle(tester);

      expect((FakeApi.bodies['PUT /sales/9']! as Map)['revision'], 0);
      expect(
        find.text(
          'Đơn vừa được sửa ở nơi khác. Đã tải lại đơn mới, sửa lại trên các số này.',
        ),
        findsOneWidget,
      );
      // Ô số lượng theo đơn mới, số vừa gõ đã bỏ.
      String text(int at) => tester
          .widget<TextField>(find.byType(TextField).at(at))
          .controller!
          .text;
      expect(text(0), '7');
      expect(text(2), isNot('1'));

      // Sửa lại rồi lưu thì gửi bản mới.
      FakeApi.overrides['PUT /sales/9'] = (_) =>
          _json(FakeApi.fixture('PUT/sales/9'));
      await tester.enterText(find.byType(TextField).at(2), '2');
      await _settle(tester);
      await tester.tap(_button('Lưu thay đổi'));
      await _settle(tester);
      expect((FakeApi.bodies['PUT /sales/9']! as Map)['revision'], 1);
      await unmountApp(tester);
    },
  );

  testWidgets('B03: thêm dòng mới từ lô của sản phẩm, gửi như POST /sales', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don/10/sua', routes: _routes);
    await _settle(tester);

    await tester.tap(_button('Thêm dòng'));
    await _settle(tester);
    expect(FakeApi.calls, contains('GET /sell/products'));

    await tester.tap(find.text('Cà tím'));
    await _settle(tester);
    expect(FakeApi.calls, contains('GET /sell/products/1'));
    expect(find.text('Lô cũ nhất'), findsOneWidget);

    // Hộp thêm dòng: ô số lượng rồi ô giá; giá nạp sẵn giá gợi ý của lô.
    final modalFields = find.descendant(
      of: find.byType(Dialog),
      matching: find.byType(TextField),
    );
    await tester.enterText(modalFields.first, '2');
    await _settle(tester);
    await tester.tap(_button('Thêm vào đơn'));
    await _settle(tester);
    expect(find.text('Dòng mới'), findsOneWidget);

    await tester.tap(_button('Lưu thay đổi'));
    await _settle(tester);

    final lines = (FakeApi.bodies['PUT /sales/10']! as Map)['lines'] as List;
    expect(lines.last, {
      'lot_id': 1,
      'packaging_id': 1,
      'quantity': 2,
      'unit_price': 340000,
    });
    await unmountApp(tester);
  });

  // ---------------------------------------------------------------- B04

  testWidgets('B04: chọn số trả, tính thử, ghi nhận có Idempotency-Key', (
    tester,
  ) async {
    String? key;
    final ok = FakeApi.fixture('POST/sales/9/returns');
    FakeApi.overrides['POST /sales/9/returns'] = (req) {
      key = req.headers['Idempotency-Key'];
      return _json(ok, 201);
    };
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/don/9/tra-hang', routes: _routes);
    await _settle(tester);

    expect(find.text('Đã mua 6 bịch'), findsOneWidget);
    await tester.enterText(find.byType(TextField).at(1), '2');
    await _settle(tester);

    expect(FakeApi.bodies['POST /sales/9/returns/quote'], {
      'lines': [
        {'sale_line_id': 18, 'quantity': 2},
      ],
    });
    expect(find.text('Trả 184.000đ'), findsOneWidget);
    expect(find.text('2.112.000đ'), findsOneWidget);

    await tester.tap(_button('Ghi nhận trả hàng'));
    await _settle(tester);

    expect(FakeApi.bodies['POST /sales/9/returns'], {
      'lines': [
        {'sale_line_id': 18, 'quantity': 2},
      ],
    });
    expect(key, isNotNull);
    expect(
      find.text(
        'Đã ghi nhận trả hàng 184.000đ, trừ nợ 184.000đ. Nợ còn 2.112.000đ.',
      ),
      findsOneWidget,
    );
    // Về chi tiết đơn, tải lại danh sách và ca.
    expect(router.routerDelegate.currentConfiguration.uri.path, '/don/9');
    expect(FakeApi.calls, contains('GET /sales?range=shift&per_page=50'));
    expect(FakeApi.calls, contains('GET /me'));
    await unmountApp(tester);
  });

  testWidgets('B02: hiện ghi chú nhập lúc tạo đơn', (tester) async {
    FakeApi.overrides['GET /sales/9'] = (_) {
      final j = FakeApi.fixture('GET/sales/9');
      (j['data'] as Map<String, dynamic>)['note'] = 'Giao trước 6 giờ';
      return _json(j);
    };
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/9', routes: _routes);
    await _settle(tester);
    expect(find.text('Ghi chú: Giao trước 6 giờ'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('B04: ghi chú gửi kèm lần trả và hiện lại ở chi tiết đơn', (
    tester,
  ) async {
    FakeApi.overrides['POST /sales/9/returns'] = (req) {
      final note = (jsonDecode(req.body) as Map)['note'];
      final j = FakeApi.fixture('POST/sales/9/returns');
      final ret = {...j['data'] as Map<String, dynamic>, 'note': note};
      final sale = {
        ...j['sale'] as Map<String, dynamic>,
        'has_returns': true,
        'returns': [ret],
      };
      // Về chi tiết đơn, app tải lại đơn.
      FakeApi.overrides['GET /sales/9'] = (_) => _json({'data': sale});
      return _json({'data': ret, 'sale': sale}, 201);
    };
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/9/tra-hang', routes: _routes);
    await _settle(tester);
    expect(find.text('Ghi chú trả hàng'), findsOneWidget);

    await tester.enterText(find.byType(TextField).at(1), '2');
    await _settle(tester);
    final quotes = FakeApi.calls.where((c) => c.endsWith('/quote')).length;
    await tester.enterText(
      find.descendant(
        of: find.byKey(const Key('return-note')),
        matching: find.byType(TextField),
      ),
      '  Su su dập ',
    );
    await _settle(tester);
    // Ghi chú không đổi số tiền: không hỏi máy chủ tính lại.
    expect(FakeApi.calls.where((c) => c.endsWith('/quote')).length, quotes);

    await tester.tap(_button('Ghi nhận trả hàng'));
    await _settle(tester);
    expect(FakeApi.bodies['POST /sales/9/returns'], {
      'lines': [
        {'sale_line_id': 18, 'quantity': 2},
      ],
      'note': 'Su su dập',
    });
    expect(find.text('Ghi chú: Su su dập'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('B04: RETURN_EXCEEDS_SOLD hiện câu của máy chủ', (tester) async {
    const message = 'Su su: chỉ còn trả được 4 bịch.';
    FakeApi.overrides['POST /sales/9/returns'] = (_) => _json({
      'message': message,
      'code': 'RETURN_EXCEEDS_SOLD',
      'meta': {'sale_line_id': 18, 'max_quantity': 4},
    }, 422);
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/9/tra-hang', routes: _routes);
    await _settle(tester);

    await tester.enterText(find.byType(TextField).at(1), '5');
    await _settle(tester);
    await tester.tap(_button('Ghi nhận trả hàng'));
    await _settle(tester);

    expect(find.text(message), findsWidgets);
    expect(find.text('Tối đa 4 bịch'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('B04 tablet: hộp trả hàng mở sẵn từ đường dẫn', (tester) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/don/9/tra-hang', routes: _routes);
    await _settle(tester);

    expect(find.text('Khách trả hàng'), findsOneWidget);
    expect(find.text('Hành lá'), findsOneWidget);
    await unmountApp(tester);
  });
}
