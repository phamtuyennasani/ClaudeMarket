import 'dart:convert';
import 'dart:io';

import 'package:app_sap/data/order_draft.dart';
import 'package:app_sap/features/sell/routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../smoke_paths/sell.dart';
import '../support/test_app.dart';

/// Đường dẫn của nhóm Bán hàng và chỗ đậu cho các màn nhóm khác mà luồng bán hàng dẫn sang.
final _routes = <RouteBase>[
  ...sellRoutes,
  GoRoute(path: '/don', builder: (_, _) => const Text('Màn Đơn trong ca')),
  GoRoute(
    path: '/don/:id',
    builder: (_, state) => Text('Màn đơn ${state.pathParameters['id']}'),
  ),
];

const _json = {'content-type': 'application/json; charset=utf-8'};

http.Response _fixtureResponse(String name, int status) => http.Response.bytes(
  File('test/fixtures/$name.json').readAsBytesSync(),
  status,
  headers: _json,
);

http.Response _error(int status, Map<String, Object?> body) =>
    http.Response(jsonEncode(body), status, headers: _json);

/// Dòng "Cà tím, lô nhận 05/12, 2 thùng × 340.000đ" (lô 1, quy cách nhập của lô).
const _eggplantLine = {
  'lot_id': 1,
  'packaging_id': 1,
  'quantity': 2,
  'unit_price': 340000,
};

/// Đơn đang tạo của bài thử đang chạy (mỗi bài một kho provider mới, nên bắt đầu trống).
OrderDraft get _draft => FakeApi.container.read(orderDraftProvider);
OrderDraftNotifier get _draftEdit =>
    FakeApi.container.read(orderDraftProvider.notifier);

void _addEggplant() => _draftEdit.addLine(
  DraftLine(
    productId: 1,
    productName: 'Cà tím',
    lotId: 1,
    lotReceivedAt: DateTime(2026, 12, 5, 21, 15),
    packagingId: 1,
    byBaseUnit: false,
    factorEditable: false,
    defaultFactor: 20,
    factor: 20,
    optionLabel: 'Thùng 20 kg',
    unitName: 'thùng',
    baseUnit: 'kg',
    quantity: 2,
    unitPrice: 340000,
  ),
);

/// Đơn ba dòng của khách sỉ như khung A02 trong Figma, để soát bố cục khi đơn có hàng.
void _seedFigmaOrder() {
  final draft = _draftEdit;
  _addEggplant();
  draft.addLine(
    DraftLine(
      productId: 2,
      productName: 'Su su',
      lotId: 8,
      lotReceivedAt: DateTime(2026, 12, 7, 21, 40),
      packagingId: 4,
      byBaseUnit: false,
      factorEditable: false,
      defaultFactor: 10,
      factor: 10,
      optionLabel: 'Bịch 10 kg',
      unitName: 'bịch',
      baseUnit: 'kg',
      quantity: 5,
      unitPrice: 95000,
    ),
  );
  draft.addLine(
    DraftLine(
      productId: 3,
      productName: 'Bắp cải',
      lotId: 6,
      lotReceivedAt: DateTime(2026, 12, 6, 20, 50),
      packagingId: 6,
      byBaseUnit: false,
      factorEditable: false,
      defaultFactor: 1,
      factor: 1,
      optionLabel: 'Ký',
      unitName: 'kg',
      baseUnit: 'kg',
      quantity: 30,
      unitPrice: 12000,
    ),
  );
  draft.setCustomer(
    const DraftCustomer(
      id: 1,
      name: 'Quán cơm Út Mười',
      initials: 'ÚM',
      phone: '0908555214',
      debt: 4060000,
    ),
  );
}

/// `GET /customers` của một sạp có 25 khách sỉ, máy chủ chia hai trang: 20 khách rồi 5 khách.
http.Response _customersPage(http.Request req) {
  final page = int.parse(req.url.queryParameters['page'] ?? '1');
  final ids = page == 1
      ? [for (var id = 1; id <= 20; id++) id]
      : [for (var id = 21; id <= 25; id++) id];
  return http.Response(
    jsonEncode({
      'data': [
        for (final id in ids)
          {
            'id': id,
            'name': 'Khách ${'$id'.padLeft(2, '0')}',
            'initials': 'K',
            'phone': '09085550${'$id'.padLeft(2, '0')}',
            'debt_balance': 0,
          },
      ],
      'meta': {
        'current_page': page,
        'last_page': 2,
        'per_page': 20,
        'total': 25,
      },
    }),
    200,
    headers: _json,
  );
}

/// Khung cuộn đang chứa danh sách khách (thân hộp "Chọn khách" hoặc màn Chọn khách).
Finder _customerScroll() => find
    .ancestor(
      of: find.text('Khách 01'),
      matching: find.byType(SingleChildScrollView),
    )
    .first;

/// Số lần đã gọi trang 2 của danh sách khách.
int _customerPage2Calls() =>
    FakeApi.calls.where((c) => c == 'GET /customers?filter=all&page=2').length;

/// Chờ các lệnh API giả trả lời và màn dựng lại.
Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 350));
  await tester.pump(const Duration(milliseconds: 350));
}

Finder _fieldWithText(String text) =>
    find.byWidgetPredicate((w) => w is TextField && w.controller?.text == text);

String _path(GoRouter router) =>
    router.routerDelegate.currentConfiguration.uri.path;

void main() {
  setUpAppTests();

  for (final (group, seeded) in [
    ('mở mọi đường dẫn, đơn trống', false),
    ('mở mọi đường dẫn, đơn có ba dòng', true),
  ]) {
    for (final (name, size) in [
      ('điện thoại', phoneSize),
      ('tablet', tabletSize),
      ('tablet hẹp', narrowTabletSize),
    ]) {
      for (final path in sellSmokePaths) {
        testWidgets('$group: $name $path', (tester) async {
          if (seeded) _seedFigmaOrder();
          setScreenSize(tester, size);
          final errors = captureFlutterErrors();
          await pumpApp(tester, path, routes: sellRoutes);
          await tester.pump(const Duration(seconds: 2));
          await unmountApp(tester);
          expect(errors, isEmpty, reason: errors.join('\n\n'));
        });
      }
    }
  }

  // Hộp tự mở từ đường dẫn: người dùng chuyển trang thì hộp đóng,
  // không kéo người dùng quay về trang cha của hộp.
  for (final path in sellAutoOpenPaths) {
    testWidgets('tablet: rời $path sang /nhan-hang không bị kéo lại', (
      tester,
    ) async {
      setScreenSize(tester, tabletSize);
      final router = await pumpApp(
        tester,
        path,
        routes: [
          ..._routes,
          GoRoute(path: '/nhan-hang', builder: (_, _) => const Text('Nhận')),
        ],
      );
      await _settle(tester);

      router.go('/nhan-hang');
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));
      expect(_path(router), '/nhan-hang');
      await unmountApp(tester);
    });
  }

  testWidgets('danh mục lấy từ API: còn bao nhiêu, số lô, giá; tìm không dấu', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ban-hang', routes: _routes);
    await _settle(tester);

    expect(FakeApi.calls, contains('GET /sell/products'));
    expect(find.text('Sạp A1, đơn thứ 7 của ca'), findsOneWidget);
    expect(find.text('Cà tím'), findsOneWidget);
    expect(find.text('Còn 22 thùng, 2 lô'), findsOneWidget);
    expect(find.text('340.000đ'), findsOneWidget);
    expect(find.text('Bắp cải'), findsOneWidget);
    expect(find.text('Còn 306 kg, 2 lô'), findsOneWidget);

    await tester.enterText(find.byType(TextField).first, 'ca tim');
    await tester.pump();
    expect(find.text('Cà tím'), findsOneWidget);
    expect(find.text('Bắp cải'), findsNothing);
    expect(find.text('Cà chua'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('chọn lô: lô cũ trước, bán theo ký gửi by_base_unit', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/ban-hang', routes: _routes);
    await _settle(tester);

    await tester.tap(find.text('Cà tím'));
    await _settle(tester);
    expect(FakeApi.calls, contains('GET /sell/products/1'));
    expect(find.text('Lô nhận 05/12'), findsOneWidget);
    expect(find.text('Lô nhận 07/12'), findsOneWidget);
    expect(find.text('Cũ nhất, nên bán trước'), findsOneWidget);
    expect(find.text('PN-051226-01, đã tồn 4 ngày'), findsOneWidget);
    expect(find.text('Còn 4 thùng'), findsOneWidget);
    expect(find.text('Bịch 10 kg'), findsOneWidget);

    await tester.tap(find.text('Ký'));
    await tester.pump();
    expect(_fieldWithText('17.000'), findsOneWidget);
    expect(find.text('Còn 80 kg'), findsOneWidget);

    await tester.tap(find.text('Thêm vào đơn'));
    await _settle(tester);

    final draft = _draft;
    expect(draft.lineCount, 1);
    expect(draft.lines.single.toJson(), {
      'lot_id': 1,
      'by_base_unit': true,
      'quantity': 1,
      'unit_price': 17000,
    });
    expect(find.text('Trong đơn'), findsOneWidget);
    expect(find.text('Lô nhận 05/12, 1 kg × 17.000đ'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('quy cách khác: sửa hệ số thì gửi unit_base_qty, giá quy theo', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ban-hang', routes: _routes);
    await _settle(tester);

    await tester.tap(find.text('Cà tím'));
    await _settle(tester);
    await tester.tap(find.text('Lô nhận 07/12'));
    await tester.pump();
    await tester.tap(find.text('Bịch 10 kg'));
    await tester.pump();
    expect(find.text('Một bịch thực tế bao nhiêu kg'), findsOneWidget);

    final factor = _fieldWithText('10');
    await tester.ensureVisible(factor);
    await tester.enterText(factor, '12');
    await tester.pump();
    expect(_fieldWithText('204.000'), findsOneWidget);
    expect(find.text('bịch, tối đa 30'), findsOneWidget);

    await tester.ensureVisible(find.text('Thêm vào đơn'));
    await tester.tap(find.text('Thêm vào đơn'));
    await _settle(tester);

    expect(_draft.lines.single.toJson(), {
      'lot_id': 9,
      'packaging_id': 2,
      'unit_base_qty': 12,
      'quantity': 1,
      'unit_price': 204000,
    });
    await unmountApp(tester);
  });

  testWidgets('chọn khách sỉ từ API rồi tính thử có customer_id', (
    tester,
  ) async {
    _addEggplant();
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ban-hang/don-dang-tao', routes: _routes);
    await _settle(tester);
    expect(find.text('Khách lẻ'), findsOneWidget);

    await tester.tap(find.text('Khách lẻ'));
    await _settle(tester);
    expect(FakeApi.calls, contains('GET /customers?filter=all'));
    expect(find.text('4.060.000đ'), findsOneWidget);

    await tester.tap(find.text('Quán cơm Út Mười'));
    await _settle(tester);
    expect(_draft.customer.id, 1);
    expect(find.text('Khách sỉ, đang nợ 4.060.000đ'), findsOneWidget);

    await tester.tap(find.text('Thanh toán'));
    await _settle(tester);
    expect(FakeApi.bodies['POST /sales/quote'], {
      'customer_id': 1,
      'cash_given': 680000,
      'lines': [_eggplantLine],
    });
    await unmountApp(tester);
  });

  testWidgets(
    'chọn khách: cuộn tới cuối thì tải trang sau và hiện khách tiếp theo',
    (tester) async {
      FakeApi.overrides['GET /customers'] = _customersPage;
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);

      // Hộp "Chọn khách" trên tablet: mở ra chỉ tải trang đầu.
      await tester.tap(find.text('Khách lẻ'));
      await _settle(tester);
      expect(FakeApi.calls, contains('GET /customers?filter=all'));
      expect(find.text('Khách 01'), findsOneWidget);
      expect(find.text('Khách 20'), findsOneWidget);
      expect(find.text('Khách 21'), findsNothing);
      expect(_customerPage2Calls(), 0);

      await tester.drag(_customerScroll(), const Offset(0, -2000));
      await _settle(tester);
      expect(_customerPage2Calls(), 1);
      expect(find.text('Khách 20'), findsOneWidget);
      expect(find.text('Khách 21'), findsOneWidget);
      expect(find.text('Khách 25'), findsOneWidget);

      // Hết trang: cuộn tiếp không gọi thêm lệnh nào.
      final callsBefore = FakeApi.calls.length;
      await tester.drag(_customerScroll(), const Offset(0, -2000));
      await _settle(tester);
      expect(FakeApi.calls, hasLength(callsBefore));

      await tester.ensureVisible(find.text('Khách 25'));
      await tester.tap(find.text('Khách 25'));
      await _settle(tester);
      expect(_draft.customer.id, 25);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'chọn khách: tải trang sau lỗi thì hiện Thử lại, không tự gọi lại',
    (tester) async {
      var broken = true;
      FakeApi.overrides['GET /customers'] = (req) =>
          broken && req.url.queryParameters['page'] == '2'
          ? _error(500, {'message': 'Server Error'})
          : _customersPage(req);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang/chon-khach', routes: _routes);
      await _settle(tester);
      expect(find.text('Khách 01'), findsOneWidget);
      expect(_customerPage2Calls(), 0);

      await tester.drag(_customerScroll(), const Offset(0, -2000));
      await _settle(tester);
      expect(_customerPage2Calls(), 1);
      expect(
        find.text('Máy chủ đang lỗi. Thử lại sau ít phút.'),
        findsOneWidget,
      );
      expect(find.text('Thử lại'), findsOneWidget);
      expect(find.text('Khách 21'), findsNothing);

      // Cuộn lên rồi lại xuống cuối: vẫn chờ người dùng bấm, không gọi dồn.
      await tester.drag(_customerScroll(), const Offset(0, 600));
      await _settle(tester);
      await tester.drag(_customerScroll(), const Offset(0, -2000));
      await _settle(tester);
      expect(_customerPage2Calls(), 1);

      broken = false;
      await tester.ensureVisible(find.text('Thử lại'));
      await tester.tap(find.text('Thử lại'));
      await _settle(tester);
      expect(_customerPage2Calls(), 2);
      expect(find.text('Thử lại'), findsNothing);
      expect(find.text('Khách 21'), findsOneWidget);
      expect(find.text('Khách 25'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'chọn khách: sạp còn khách chưa tải thì tìm thêm trên máy chủ bằng q',
    (tester) async {
      FakeApi.overrides['GET /customers'] = (req) {
        if (req.url.queryParameters['q'] == null) return _customersPage(req);
        return http.Response(
          jsonEncode({
            'data': [
              {
                'id': 99,
                'name': 'Quán chay Tâm An',
                'initials': 'TA',
                'phone': '0908555099',
                'debt_balance': 150000,
              },
            ],
            'meta': {'current_page': 1, 'last_page': 1, 'total': 1},
          }),
          200,
          headers: _json,
        );
      };
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang/chon-khach', routes: _routes);
      await _settle(tester);

      // Lọc tại chỗ ngay khi gõ; khách ở trang chưa tải thì chờ máy chủ trả lời.
      await tester.enterText(find.byType(TextField).first, 'tam an');
      await tester.pump();
      expect(find.text('Khách 01'), findsNothing);
      expect(find.text('Quán chay Tâm An'), findsNothing);
      await _settle(tester);
      expect(
        FakeApi.calls.where(
          (c) => c.startsWith('GET /customers?filter=all&q='),
        ),
        hasLength(1),
      );
      expect(find.text('Quán chay Tâm An'), findsOneWidget);

      // Xóa chữ tìm: về lại danh sách đã tải, không tải lại.
      final callsBefore = FakeApi.calls.length;
      await tester.enterText(find.byType(TextField).first, '');
      await _settle(tester);
      expect(find.text('Khách 01'), findsOneWidget);
      expect(find.text('Quán chay Tâm An'), findsNothing);
      expect(FakeApi.calls, hasLength(callsBefore));
      await unmountApp(tester);
    },
  );

  testWidgets('lưu đơn: gửi POST /sales có mã, hiện đơn máy chủ trả', (
    tester,
  ) async {
    _addEggplant();
    final keys = <String?>[];
    FakeApi.overrides['POST /sales'] = (req) {
      keys.add(req.headers['Idempotency-Key']);
      return _fixtureResponse('POST/sales', 201);
    };
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(
      tester,
      '/ban-hang/thanh-toan',
      routes: _routes,
    );
    await _settle(tester);

    // Mở màn: tính thử ngay với tiền khách đưa bằng tổng đơn.
    expect(FakeApi.bodies['POST /sales/quote'], {
      'customer_id': null,
      'cash_given': 680000,
      'lines': [_eggplantLine],
    });
    expect(find.text('Kết quả'), findsOneWidget);
    expect(find.text('Trả đủ'), findsOneWidget);

    // Chọn 700.000đ: chờ ngừng gõ 300 ms rồi tính lại.
    await tester.tap(find.text('700.000đ'));
    await tester.pump(const Duration(milliseconds: 100));
    expect((FakeApi.bodies['POST /sales/quote']! as Map)['cash_given'], 680000);
    await _settle(tester);
    expect((FakeApi.bodies['POST /sales/quote']! as Map)['cash_given'], 700000);
    expect(find.text('Trả lại khách'), findsOneWidget);
    expect(find.text('20.000đ'), findsWidgets);

    await tester.tap(find.text('Lưu đơn'));
    await _settle(tester);

    expect(FakeApi.bodies['POST /sales'], {
      'customer_id': null,
      'cash_given': 700000,
      'lines': [_eggplantLine],
    });
    expect(keys, hasLength(1));
    expect(keys.single, isNotEmpty);
    expect(_path(router), '/ban-hang/da-luu');
    expect(find.text('Đã lưu đơn'), findsOneWidget);
    expect(find.text('DB-A1-081226-007, lúc 12:14'), findsOneWidget);
    expect(find.text('680.000đ'), findsWidgets);
    expect(_draft.isEmpty, isTrue);
    expect(FakeApi.calls, contains('GET /me'));

    await tester.tap(find.text('Xem đơn'));
    await _settle(tester);
    expect(_path(router), '/don/11');
    await unmountApp(tester);
  });

  testWidgets(
    'luồng thật trên điện thoại: từ Bán hàng sang Thanh toán, lưu xong '
    'hiện hộp Đã lưu đơn và tải lại danh mục',
    (tester) async {
      _addEggplant();
      FakeApi.overrides['POST /sales'] = (_) =>
          _fixtureResponse('POST/sales', 201);
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);
      final loadsBefore = FakeApi.calls
          .where((c) => c == 'GET /sell/products')
          .length;

      router.push('/ban-hang/thanh-toan');
      await _settle(tester);
      await tester.tap(find.text('Lưu đơn'));
      await _settle(tester);

      expect(_path(router), '/ban-hang/da-luu');
      expect(find.text('Đã lưu đơn'), findsOneWidget);
      expect(
        FakeApi.calls.where((c) => c == 'GET /sell/products').length,
        greaterThan(loadsBefore),
      );
      await unmountApp(tester);
    },
  );

  testWidgets('mất mạng khi lưu: bấm lưu lại gửi đúng mã cũ', (tester) async {
    _addEggplant();
    final keys = <String?>[];
    FakeApi.overrides['POST /sales'] = (req) {
      keys.add(req.headers['Idempotency-Key']);
      if (keys.length == 1) throw http.ClientException('offline');
      return _fixtureResponse('POST/sales', 201);
    };
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(
      tester,
      '/ban-hang/thanh-toan',
      routes: _routes,
    );
    await _settle(tester);

    await tester.tap(find.text('Lưu đơn'));
    await _settle(tester);
    expect(
      find.textContaining('Mất kết nối mạng, đơn chưa lưu'),
      findsOneWidget,
    );
    expect(_draft.isEmpty, isFalse);

    await tester.tap(find.text('Lưu lại'));
    await _settle(tester);
    expect(keys, hasLength(2));
    expect(keys[1], keys[0]);
    expect(_path(router), '/ban-hang/da-luu');
    expect(_draft.isEmpty, isTrue);
    await unmountApp(tester);
  });

  testWidgets('lô không đủ (409): báo còn bao nhiêu, sửa dòng tải lại lô', (
    tester,
  ) async {
    _addEggplant();
    FakeApi.overrides['POST /sales'] = (_) => _error(409, {
      'message': 'Cà tím không đủ hàng trong lô đã chọn.',
      'code': 'LOT_INSUFFICIENT',
      'meta': {'lot_id': 1, 'remaining_qty': 30},
    });
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ban-hang/thanh-toan', routes: _routes);
    await _settle(tester);

    await tester.tap(find.text('Lưu đơn'));
    await _settle(tester);
    expect(
      find.text(
        'Cà tím không đủ hàng trong lô đã chọn. Lô nhận 05/12 chỉ còn 30 kg.',
      ),
      findsOneWidget,
    );
    expect(FakeApi.calls, contains('GET /sell/products'));
    expect(_draft.lineCount, 1);

    FakeApi.calls.clear();
    await tester.tap(find.text('Sửa dòng Cà tím'));
    await _settle(tester);
    expect(FakeApi.calls, contains('GET /sell/products/1'));
    expect(find.text('Lô nhận 05/12'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('khách lẻ trả thiếu: báo RETAIL_MUST_PAY_FULL, không cho lưu', (
    tester,
  ) async {
    _addEggplant();
    FakeApi.overrides['POST /sales/quote'] = (_) => _error(422, {
      'message': 'Khách lẻ phải trả đủ. Muốn ghi nợ thì chọn khách sỉ.',
      'code': 'RETAIL_MUST_PAY_FULL',
      'meta': {'total_amount': 680000, 'missing_amount': 180000},
    });
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ban-hang/thanh-toan', routes: _routes);
    await _settle(tester);

    await tester.enterText(_fieldWithText('680.000'), '500000');
    await _settle(tester);
    expect((FakeApi.bodies['POST /sales/quote']! as Map)['cash_given'], 500000);
    expect(
      find.text(
        'Khách lẻ phải trả đủ. Muốn ghi nợ thì chọn khách sỉ. Còn thiếu 180.000đ.',
      ),
      findsOneWidget,
    );

    await tester.tap(find.text('Lưu đơn'));
    await _settle(tester);
    expect(FakeApi.calls, isNot(contains('POST /sales')));
    await unmountApp(tester);
  });

  testWidgets('mở thẳng /ban-hang/da-luu: hiện đơn mới nhất của ca', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ban-hang/da-luu', routes: _routes);
    await _settle(tester);

    expect(FakeApi.calls, contains('GET /sales?per_page=1'));
    expect(find.text('Đã lưu đơn'), findsOneWidget);
    expect(find.text('DB-A1-081226-006, lúc 12:48'), findsOneWidget);
    expect(find.text('415.000đ'), findsWidgets);
    await unmountApp(tester);
  });

  testWidgets('ca chưa có đơn: mở /ban-hang/da-luu thì về Bán hàng', (
    tester,
  ) async {
    FakeApi.overrides['GET /sales'] = (_) => http.Response(
      jsonEncode({
        'data': <Object>[],
        'meta': {'total': 0},
      }),
      200,
      headers: _json,
    );
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/ban-hang/da-luu', routes: _routes);
    await _settle(tester);

    expect(find.text('Ca này chưa có đơn nào.'), findsOneWidget);
    expect(_path(router), '/ban-hang');
    await unmountApp(tester);
  });
}
