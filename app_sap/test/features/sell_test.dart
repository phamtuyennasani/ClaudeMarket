import 'dart:convert';
import 'dart:io';

import 'package:app_sap/data/offline/outbox.dart';
import 'package:app_sap/data/order_draft.dart';
import 'package:app_sap/data/payment_method.dart';
import 'package:app_sap/data/session.dart';
import 'package:app_sap/data/transfer_qr.dart';
import 'package:app_sap/features/sell/routes.dart';
import 'package:app_sap/features/sell/widgets/order_panel.dart';
import 'package:app_sap/features/sell/widgets/product_card.dart';
import 'package:app_sap/widgets/buttons.dart';
import 'package:app_sap/widgets/inputs.dart';
import 'package:app_sap/widgets/product_photo.dart';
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

/// `GET /customers` của một vựa có 25 khách sỉ, máy chủ chia hai trang: 20 khách rồi 5 khách.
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

AppButton _button(WidgetTester tester, String label) =>
    tester.widget<AppButton>(find.widgetWithText(AppButton, label));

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

  testWidgets(
    'chọn lô: lô đã nằm hết trong đơn thì ẩn, kể cả đổi cách bán; xóa dòng thì hiện lại',
    (tester) async {
      // 4 thùng của lô 05/12 là cả lô.
      _addEggplant();
      _addEggplant();
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Cà tím'));
      await _settle(tester);
      expect(find.text('Lô nhận 05/12'), findsNothing);
      expect(find.text('Lô nhận 07/12'), findsOneWidget);
      // Chỉ còn một lô hiện nên không còn nhãn "cũ nhất".
      expect(find.text('Cũ nhất, nên bán trước'), findsNothing);
      expect(find.text('Còn 18 thùng ở 1 lô, tổng 360 kg'), findsOneWidget);
      expect(
        find.text('Đã trừ 80 kg đang có trong đơn, ẩn 1 lô đã lấy hết'),
        findsOneWidget,
      );
      expect(find.text('thùng, tối đa 18'), findsOneWidget);

      await tester.ensureVisible(find.text('Ký'));
      await tester.tap(find.text('Ký'));
      await tester.pump();
      expect(find.text('Lô nhận 05/12'), findsNothing);
      expect(find.text('Còn 360 kg'), findsOneWidget);

      await tester.tap(find.text('Hủy'));
      await _settle(tester);
      expect(_draft.lines.single.quantity, 4);

      _draftEdit.removeLine(0);
      await tester.pump();
      await tester.tap(find.text('Cà tím'));
      await _settle(tester);
      expect(find.text('Lô nhận 05/12'), findsOneWidget);
      expect(find.text('Còn 4 thùng'), findsOneWidget);
      expect(find.text('Cũ nhất, nên bán trước'), findsOneWidget);
      expect(find.textContaining('Đã trừ'), findsNothing);
      await unmountApp(tester);
    },
  );

  testWidgets('chọn lô: mọi lô đã nằm hết trong đơn thì báo, không thêm được', (
    tester,
  ) async {
    _addEggplant();
    _addEggplant();
    _draftEdit.addLine(
      DraftLine(
        productId: 1,
        productName: 'Cà tím',
        lotId: 9,
        lotReceivedAt: DateTime(2026, 12, 7, 21, 40),
        packagingId: 1,
        byBaseUnit: false,
        factorEditable: false,
        defaultFactor: 20,
        factor: 20,
        optionLabel: 'Thùng 20 kg',
        unitName: 'thùng',
        baseUnit: 'kg',
        quantity: 18,
        unitPrice: 340000,
      ),
    );
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ban-hang', routes: _routes);
    await _settle(tester);

    await tester.tap(find.text('Cà tím'));
    await _settle(tester);
    expect(
      find.text(
        'Hàng của sản phẩm này đã nằm hết trong đơn. Bớt hoặc xóa dòng ở đơn thì chọn lại được.',
      ),
      findsOneWidget,
    );
    expect(find.textContaining('Lô nhận'), findsNothing);
    expect(_button(tester, 'Thêm vào đơn').onPressed, isNull);
    await unmountApp(tester);
  });

  testWidgets(
    'chọn lô: thêm tiếp cùng lô thì cộng vào dòng cũ, tối đa phần còn',
    (tester) async {
      _addEggplant();
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Cà tím'));
      await _settle(tester);
      expect(find.text('Còn 2 thùng'), findsOneWidget);
      expect(find.text('40 kg'), findsOneWidget);
      expect(find.text('thùng, tối đa 2'), findsOneWidget);
      expect(
        find.text('Đơn đã có 40 kg của lô này, số tối đa đã trừ phần đó'),
        findsOneWidget,
      );

      await tester.tap(find.text('Thêm vào đơn'));
      await _settle(tester);
      expect(_draft.lines.single.quantity, 3);

      await tester.tap(find.text('Cà tím'));
      await _settle(tester);
      expect(find.text('Còn 1 thùng'), findsOneWidget);
      expect(find.text('thùng, tối đa 1'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'sửa dòng: số tối đa không trừ chính dòng đó, lưu thì thay dòng',
    (tester) async {
      _addEggplant();
      _addEggplant();
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang/don-dang-tao', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Lô nhận 05/12, 4 thùng × 340.000đ'));
      await _settle(tester);
      expect(find.text('Còn 4 thùng'), findsOneWidget);
      expect(find.text('thùng, tối đa 4'), findsOneWidget);
      expect(find.textContaining('Đã trừ'), findsNothing);

      await tester.ensureVisible(find.text('Cập nhật dòng'));
      await tester.tap(find.text('Cập nhật dòng'));
      await _settle(tester);
      expect(_draft.lineCount, 1);
      expect(_draft.lines.single.quantity, 4);
      await unmountApp(tester);
    },
  );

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
      // Khách sỉ mở màn ở thẻ Ghi nợ.
      'cash_given': 0,
      'payment_method': 'cash',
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
    'chọn khách: Thêm khách sỉ xong thì đặt luôn khách mới cho đơn đang tạo',
    (tester) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);
      _addEggplant();
      await _settle(tester);

      await tester.tap(find.text('Khách lẻ'));
      await _settle(tester);
      await tester.tap(find.text('Thêm khách sỉ'));
      await _settle(tester);
      // Hộp Thêm khách mở chồng lên hộp Chọn khách, không rời màn Bán hàng.
      expect(find.text('Thêm khách'), findsOneWidget);
      final fields = find.byType(TextField);
      await tester.enterText(
        fields.at(fields.evaluate().length - 4),
        'Quán bún Cô Ba',
      );
      await tester.tap(find.text('Thêm khách'));
      await _settle(tester);

      expect(
        (FakeApi.bodies['POST /customers']! as Map<String, Object?>)['name'],
        'Quán bún Cô Ba',
      );
      expect(_draft.customer.id, 9);
      expect(_draft.customer.name, 'Quán bún Cô Ba');
      expect(_draft.lines, hasLength(1));
      expect(
        find.text('Đã thêm khách Quán bún Cô Ba và chọn cho đơn này'),
        findsOneWidget,
      );
      expect(find.text('Chọn khách'), findsNothing);
      expect(find.text('Thêm khách'), findsNothing);
      await unmountApp(tester);
    },
  );

  testWidgets('màn Chọn khách: thêm khách xong thì về Bán hàng với khách mới', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(
      tester,
      '/ban-hang/chon-khach',
      routes: _routes,
    );
    await _settle(tester);

    await tester.tap(find.text('Thêm khách sỉ'));
    await _settle(tester);
    final fields = find.byType(TextField);
    await tester.enterText(
      fields.at(fields.evaluate().length - 4),
      'Quán bún Cô Ba',
    );
    await tester.tap(find.text('Thêm khách'));
    await _settle(tester);

    expect(_draft.customer.id, 9);
    expect(router.routerDelegate.currentConfiguration.uri.path, '/ban-hang');
    await unmountApp(tester);
  });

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
    'chọn khách: vựa còn khách chưa tải thì tìm thêm trên máy chủ bằng q',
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
      'payment_method': 'cash',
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
      'payment_method': 'cash',
      'lines': [_eggplantLine],
      // Tiền trả lại khách màn đang hiện: nợ của khách vừa đổi thì máy chủ không lưu.
      'expected_change': 20000,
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

  testWidgets('ghi chú đơn: gửi kèm POST /sales, không tính lại tiền, rời màn '
      'vẫn còn', (tester) async {
    _addEggplant();
    FakeApi.overrides['POST /sales'] = (_) =>
        _fixtureResponse('POST/sales', 201);
    final note = find.descendant(
      of: find.byKey(const Key('order-note')),
      matching: find.byType(TextField),
    );
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(
      tester,
      '/ban-hang/thanh-toan',
      routes: _routes,
    );
    await _settle(tester);
    int quotes() => FakeApi.calls.where((c) => c == 'POST /sales/quote').length;
    final before = quotes();
    await tester.enterText(note, '  Giao trước 6 giờ ');
    await _settle(tester);
    expect(quotes(), before);
    expect(_draft.note, 'Giao trước 6 giờ');

    // Quay lại thêm hàng rồi mở lại Thanh toán: ghi chú vẫn còn.
    router.go('/ban-hang');
    await _settle(tester);
    router.go('/ban-hang/thanh-toan');
    await _settle(tester);
    expect(_fieldWithText('Giao trước 6 giờ'), findsOneWidget);

    await tester.tap(find.text('Lưu đơn'));
    await _settle(tester);
    expect((FakeApi.bodies['POST /sales']! as Map)['note'], 'Giao trước 6 giờ');
    // Đơn sau bắt đầu với ghi chú trống.
    expect(_draft.note, isEmpty);
    await unmountApp(tester);
  });

  test('ghi chú đơn: đổi khách thì giữ, bỏ hết dòng thì bỏ theo', () {
    _addEggplant();
    _draftEdit
      ..setNote('Giao trước 6 giờ')
      ..setCustomer(const DraftCustomer(id: 1, name: 'Quán cơm Út Mười'));
    expect(_draft.note, 'Giao trước 6 giờ');
    _draftEdit.removeLine(0);
    expect(_draft.note, isEmpty);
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

  testWidgets(
    'chuyển khoản: bỏ chip làm tròn, không cho chuyển dư, gửi payment_method',
    (tester) async {
      _addEggplant();
      FakeApi.overrides['POST /sales'] = (_) {
        final body = FakeApi.fixture('POST/sales');
        (body['data'] as Map<String, dynamic>)
          ..['cash_given'] = 680000
          ..['change_amount'] = 0
          ..['payment_method'] = 'transfer';
        return http.Response(jsonEncode(body), 201, headers: _json);
      };
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang/thanh-toan', routes: _routes);
      await _settle(tester);

      // Mặc định tiền mặt, có chip làm tròn; chọn 700.000đ rồi mới đổi sang chuyển khoản.
      expect(find.text('Hình thức trả'), findsOneWidget);
      expect(find.text('Tiền khách đưa'), findsOneWidget);
      expect(find.textContaining('chỉ nhận tiền mặt'), findsNothing);
      await tester.tap(find.text('700.000đ'));
      await _settle(tester);

      await tester.tap(find.text('Chuyển khoản'));
      await _settle(tester);
      expect(find.text('Tiền khách chuyển'), findsOneWidget);
      expect(find.text('700.000đ'), findsNothing);
      // Số đang có tiền thối thì đặt về đủ tiền đơn.
      expect(FakeApi.bodies['POST /sales/quote'], {
        'customer_id': null,
        'cash_given': 680000,
        'payment_method': 'transfer',
        'lines': [_eggplantLine],
      });

      // Gõ dư: báo ngay, không lưu.
      await tester.enterText(find.byType(TextField).first, '700000');
      await _settle(tester);
      expect(
        find.text(
          'Chuyển khoản không có tiền thối. Khách chỉ chuyển tối đa 680.000đ.',
        ),
        findsOneWidget,
      );
      await tester.tap(find.text('Lưu đơn'));
      await _settle(tester);
      expect(FakeApi.bodies['POST /sales'], isNull);

      await tester.tap(find.text('Đủ 680.000đ'));
      await _settle(tester);
      await tester.tap(find.text('Lưu đơn'));
      await _settle(tester);
      expect(FakeApi.bodies['POST /sales'], {
        'customer_id': null,
        'cash_given': 680000,
        'payment_method': 'transfer',
        'lines': [_eggplantLine],
        'expected_change': 0,
      });
      // Hộp "Đã lưu đơn" ghi "Khách chuyển".
      expect(find.text('Khách chuyển'), findsOneWidget);
      expect(find.text('Khách đưa'), findsNothing);
      await unmountApp(tester);
    },
  );

  group('khách sỉ chọn hình thức trả', () {
    Finder tab(String label) => find.descendant(
      of: find.byType(SegmentedTabs<PayTab>),
      matching: find.text(label),
    );

    /// Máy chủ tính thử đơn 1.515.000đ của khách đang nợ 4.060.000đ.
    void answerQuote() => FakeApi.overrides['POST /sales/quote'] = (req) {
      final given = (jsonDecode(req.body) as Map)['cash_given'] as int;
      final debt = 1515000 - given;
      return http.Response(
        jsonEncode({
          ...FakeApi.fixture('POST/sales/quote'),
          'total_amount': 1515000,
          'cash_given': given,
          'paid_amount': given,
          'debt_amount': debt,
          'change_amount': 0,
          'payment_status': debt == 0 ? 'paid' : 'debt',
          'payment_status_label': debt == 0 ? 'Trả đủ' : 'Ghi nợ',
          'debt_before': 4060000,
          'debt_after': 4060000 + debt,
        }),
        200,
        headers: _json,
      );
    };

    for (final (name, size) in [
      ('điện thoại 360', const Size(360, 640)),
      ('điện thoại', phoneSize),
      ('tablet', tabletSize),
    ]) {
      testWidgets('$name: thẻ Ghi nợ ghi nợ nguyên đơn, không phải nhập tiền', (
        tester,
      ) async {
        final errors = captureFlutterErrors();
        _seedFigmaOrder();
        answerQuote();
        FakeApi.overrides['POST /sales'] = (_) =>
            _fixtureResponse('POST/sales', 201);
        setScreenSize(tester, size);
        await pumpApp(tester, '/ban-hang/thanh-toan', routes: _routes);
        await _settle(tester);

        // Ba thẻ theo thứ tự Ghi nợ, Tiền mặt, Chuyển khoản; mở màn là Ghi nợ nguyên đơn.
        expect(tab('Ghi nợ'), findsOneWidget);
        expect(
          tester.getCenter(tab('Ghi nợ')).dx,
          lessThan(tester.getCenter(tab('Tiền mặt')).dx),
        );
        expect(
          tester.getCenter(tab('Tiền mặt')).dx,
          lessThan(tester.getCenter(tab('Chuyển khoản')).dx),
        );
        expect((FakeApi.bodies['POST /sales/quote']! as Map)['cash_given'], 0);
        // Chữ nào cũng cách mép thẻ của nó ít nhất 8.
        for (final t in PayTab.values) {
          final box = find.ancestor(
            of: tab(t.label),
            matching: find.byType(AnimatedContainer),
          );
          expect(
            tester.getSize(box.first).width -
                tester.getSize(tab(t.label)).width,
            greaterThanOrEqualTo(16),
            reason: t.label,
          );
        }

        // Chỉ còn ô ghi chú, không có ô tiền.
        expect(find.byType(TextField), findsOneWidget);
        expect(find.byKey(const Key('order-note')), findsOneWidget);
        expect(find.byType(NumberPad), findsNothing);
        expect(find.text('Đủ 1.515.000đ'), findsNothing);
        expect(find.text('Ghi nợ từ đơn này'), findsOneWidget);
        expect(find.text('5.575.000đ'), findsOneWidget);

        // Đổi ý sang tiền mặt: ô tiền về đủ đơn.
        await tester.tap(tab('Tiền mặt'));
        await _settle(tester);
        expect(_fieldWithText('1.515.000'), findsOneWidget);
        expect(find.text('Trả đủ'), findsOneWidget);

        await tester.tap(tab('Ghi nợ'));
        await _settle(tester);
        await tester.tap(find.text('Lưu đơn'));
        await _settle(tester);
        final body = FakeApi.bodies['POST /sales']! as Map;
        expect(body['customer_id'], 1);
        expect(body['cash_given'], 0);
        expect(body['payment_method'], 'cash');
        expect(body['expected_change'], 0);
        await unmountApp(tester);
        expect(errors, isEmpty, reason: errors.join('\n\n'));
      });
    }

    testWidgets('khách lẻ không có thẻ Ghi nợ; đang ghi nợ mà đổi sang khách '
        'lẻ thì về tiền mặt đủ đơn', (tester) async {
      _seedFigmaOrder();
      answerQuote();
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang/thanh-toan', routes: _routes);
      await _settle(tester);
      expect(find.text('Ghi nợ từ đơn này'), findsOneWidget);

      _draftEdit.setCustomer(DraftCustomer.retail);
      await _settle(tester);
      expect(tab('Ghi nợ'), findsNothing);
      expect(tab('Tiền mặt'), findsOneWidget);
      expect(tab('Chuyển khoản'), findsOneWidget);
      expect(_fieldWithText('1.515.000'), findsOneWidget);
      expect(
        (FakeApi.bodies['POST /sales/quote']! as Map)['cash_given'],
        1515000,
      );
      await unmountApp(tester);
    });
  });

  group('mã QR chuyển khoản', () {
    /// Địa chỉ ảnh QR đang hiện trong khối mã QR.
    Uri qrUri(WidgetTester tester) {
      final image = tester.widget<Image>(
        find.descendant(
          of: find.byKey(const Key('transfer-qr-image')),
          matching: find.byType(Image),
        ),
      );
      return Uri.parse((image.image as NetworkImage).url);
    }

    String textOf(WidgetTester tester, Key key) =>
        tester.widget<Text>(find.byKey(key)).data ??
        tester.widget<Text>(find.byKey(key)).textSpan!.toPlainText();

    /// Trạng thái tiền về máy chủ trả cho `GET /sales/11/transfer`.
    Map<String, Object?> transfer(
      String status, {
      int received = 0,
      String code = 'DB-A1-081226-008',
    }) => {
      'code': code,
      'status': status,
      'expected_amount': 680000,
      'received_amount': received,
      'remaining_amount': received >= 680000 ? 0 : 680000 - received,
      'received_at': received > 0 ? '2026-12-09T12:15:20+07:00' : null,
      'gateway': received > 0 ? 'Vietcombank' : null,
      'transfers_count': received > 0 ? 1 : 0,
    };

    void answerTransfer(Map<String, Object?> data) =>
        FakeApi.overrides['GET /sales/11/transfer'] = (_) =>
            http.Response(jsonEncode({'data': data}), 200, headers: _json);

    int transferCalls() =>
        FakeApi.calls.where((c) => c == 'GET /sales/11/transfer').length;

    testWidgets('chọn chuyển khoản thì nhắc mã QR hiện sau khi lưu đơn', (
      tester,
    ) async {
      _addEggplant();
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang/thanh-toan', routes: _routes);
      await _settle(tester);

      expect(find.byKey(const Key('transfer-qr-hint')), findsNothing);
      await tester.tap(find.text('Chuyển khoản'));
      await _settle(tester);
      // Đơn chưa có mã thật nên chưa có mã QR, chỉ nhắc.
      expect(find.byKey(const Key('transfer-qr')), findsNothing);
      expect(
        find.text(
          'Bấm Lưu đơn, app hiện mã QR có mã đơn cho khách quét. Tiền về tài khoản vựa là app báo ngay.',
        ),
        findsOneWidget,
      );

      // Khách chuyển 0đ thì không nhắc.
      await tester.enterText(find.byType(TextField).first, '');
      await _settle(tester);
      expect(find.byKey(const Key('transfer-qr-hint')), findsNothing);
      await unmountApp(tester);
    });

    testWidgets('vựa chưa có tài khoản nhận tiền thì báo, không có mã QR', (
      tester,
    ) async {
      final me = FakeApi.fixture('GET/me');
      (me['stall'] as Map<String, dynamic>).remove('bank');
      FakeApi.container.read(sessionProvider.notifier).signInForTest(me);
      _addEggplant();
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang/thanh-toan', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Chuyển khoản'));
      await _settle(tester);
      expect(find.byKey(const Key('transfer-qr-hint')), findsNothing);
      expect(find.byKey(const Key('transfer-qr-missing')), findsOneWidget);
      await unmountApp(tester);
    });

    /// Bán cà tím bằng chuyển khoản; máy chủ trả đơn 11 mã [code].
    Future<void> saveTransfer(
      WidgetTester tester, {
      String code = 'DB-A1-081226-008',
    }) async {
      _addEggplant();
      FakeApi.overrides['POST /sales'] = (_) {
        final body = FakeApi.fixture('POST/sales');
        (body['data'] as Map<String, dynamic>)
          ..['code'] = code
          ..['cash_given'] = 680000
          ..['change_amount'] = 0
          ..['payment_method'] = 'transfer';
        return http.Response(jsonEncode(body), 201, headers: _json);
      };
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);
      router.push('/ban-hang/thanh-toan');
      await _settle(tester);
      await tester.tap(find.text('Chuyển khoản'));
      await _settle(tester);
      await tester.tap(find.text('Lưu đơn'));
      await _settle(tester);
      expect(find.text('Đã lưu đơn'), findsOneWidget);
    }

    testWidgets(
      'lưu đơn chuyển khoản: mã QR có mã đơn thật, tiền về thì đổi sang đã nhận',
      (tester) async {
        answerTransfer(transfer('waiting'));
        await saveTransfer(tester);

        // Mã QR dựng sau khi lưu, nội dung là mã thật máy chủ đánh.
        expect(find.byKey(const Key('transfer-qr')), findsOneWidget);
        expect(find.text('Vietcombank'), findsOneWidget);
        expect(find.text('0071000123456'), findsOneWidget);
        expect(find.text('TRAN THI MAI'), findsOneWidget);
        expect(
          textOf(tester, const Key('transfer-qr-content')),
          'DB-A1-081226-008',
        );
        expect(
          textOf(tester, const Key('transfer-qr-amount')),
          'Số tiền 680.000đ',
        );
        expect(qrUri(tester).queryParameters, {
          'acc': '0071000123456',
          'bank': '970436',
          'amount': '680000',
          'des': 'DB-A1-081226-008',
          'template': 'qronly',
        });
        expect(find.byKey(const Key('transfer-wait-line')), findsOneWidget);
        expect(
          find.textContaining('Đóng hộp này lúc nào cũng được'),
          findsOneWidget,
        );
        expect(find.text('Tổng tiền đơn'), findsOneWidget);
        expect(find.text('Khách chuyển'), findsOneWidget);
        expect(transferCalls(), 1);

        // Bấm vào mã: hộp phóng to, ảnh có biểu tượng VietQR và ngân hàng.
        // Ảnh trong bài thử không tải được (nút "Tải lại" giữa ảnh): bấm dòng chữ dưới ảnh.
        await tester.ensureVisible(find.text('Bấm mã để phóng to'));
        await tester.tap(find.text('Bấm mã để phóng to'));
        await _settle(tester);
        final large = tester.widget<Image>(
          find.descendant(
            of: find.byKey(const Key('transfer-qr-large')),
            matching: find.byType(Image),
          ),
        );
        expect(
          Uri.parse((large.image as NetworkImage).url).queryParameters,
          containsPair('template', 'compact'),
        );
        await tester.tap(find.text('Đóng').last);
        await _settle(tester);
        expect(find.byKey(const Key('transfer-qr-large')), findsNothing);

        // Chưa thấy tiền: vài giây hỏi lại một lần.
        await tester.pump(TransferWatch.interval);
        await tester.pump();
        expect(transferCalls(), greaterThanOrEqualTo(2));
        expect(find.byKey(const Key('transfer-qr')), findsOneWidget);

        // SePay báo tiền về, máy chủ đối chiếu xong: hộp đổi sang đã nhận.
        answerTransfer(transfer('received', received: 680000));
        await tester.pump(TransferWatch.interval);
        await _settle(tester);
        expect(find.byKey(const Key('transfer-received')), findsOneWidget);
        expect(find.text('Đã nhận chuyển khoản'), findsOneWidget);
        expect(
          textOf(tester, const Key('transfer-received-amount')),
          '680.000đ',
        );
        expect(find.text('Vietcombank lúc 12:15'), findsOneWidget);
        expect(find.byKey(const Key('transfer-qr')), findsNothing);
        expect(
          find.textContaining('Đóng hộp này lúc nào cũng được'),
          findsNothing,
        );

        // Đủ tiền thì thôi hỏi.
        final calls = transferCalls();
        await tester.pump(TransferWatch.interval * 3);
        expect(transferCalls(), calls);
        await unmountApp(tester);
      },
    );

    testWidgets('tiền về thiếu: báo số còn thiếu, mã QR đổi sang số đó', (
      tester,
    ) async {
      answerTransfer(transfer('partial', received: 500000));
      await saveTransfer(tester);
      await tester.pump(const Duration(milliseconds: 600));
      await tester.pump();

      expect(
        find.text(
          'Mới nhận 500.000đ trên 680.000đ. Khách chuyển thêm 180.000đ, nội dung vẫn ghi DB-A1-081226-008.',
        ),
        findsOneWidget,
      );
      expect(qrUri(tester).queryParameters['amount'], '180000');
      expect(find.byKey(const Key('transfer-received')), findsNothing);

      // Khách chuyển dư: đổi sang đã nhận, kèm nhắc trả lại phần dư.
      answerTransfer(transfer('over', received: 700000));
      await tester.pump(TransferWatch.interval);
      await _settle(tester);
      expect(find.byKey(const Key('transfer-received')), findsOneWidget);
      expect(
        find.text(
          'Khách chuyển dư 20.000đ so với 680.000đ. Trả lại khách phần dư.',
        ),
        findsOneWidget,
      );
      await unmountApp(tester);
    });

    testWidgets(
      'đang phóng to mã QR mà tiền về: hộp phóng to tự đóng, thấy ngay đã nhận',
      (tester) async {
        answerTransfer(transfer('waiting'));
        await saveTransfer(tester);

        await tester.ensureVisible(find.text('Bấm mã để phóng to'));
        await tester.tap(find.text('Bấm mã để phóng to'));
        await _settle(tester);
        expect(find.byKey(const Key('transfer-qr-large')), findsOneWidget);

        // Chưa thấy tiền: hộp phóng to vẫn mở.
        await tester.pump(TransferWatch.interval);
        await _settle(tester);
        expect(find.byKey(const Key('transfer-qr-large')), findsOneWidget);

        // Tiền về thiếu: mã phóng to đổi sang số còn thiếu, hộp vẫn mở cho khách quét tiếp.
        answerTransfer(transfer('partial', received: 500000));
        await tester.pump(TransferWatch.interval);
        await _settle(tester);
        final large = tester.widget<Image>(
          find.descendant(
            of: find.byKey(const Key('transfer-qr-large')),
            matching: find.byType(Image),
          ),
        );
        expect(
          Uri.parse((large.image as NetworkImage).url).queryParameters,
          allOf(
            containsPair('amount', '180000'),
            containsPair('template', 'compact'),
            containsPair('des', 'DB-A1-081226-008'),
          ),
        );
        expect(
          find.text(
            'Mới nhận 500.000đ trên 680.000đ. Mã này là số còn thiếu 180.000đ.',
          ),
          findsOneWidget,
        );

        // Tiền về đủ: hộp phóng to tự đóng, khung đã nhận bên dưới không còn bị che.
        answerTransfer(transfer('received', received: 680000));
        await tester.pump(TransferWatch.interval);
        await _settle(tester);
        expect(find.byKey(const Key('transfer-qr-large')), findsNothing);
        expect(find.text('Mã QR chuyển khoản'), findsNothing);
        expect(find.byKey(const Key('transfer-received')), findsOneWidget);
        expect(find.text('Đã nhận chuyển khoản'), findsOneWidget);
        // Hộp "Đã lưu đơn" bên dưới vẫn còn, không bị đóng theo.
        expect(find.text('Đã lưu đơn'), findsOneWidget);
        await unmountApp(tester);
      },
    );

    testWidgets(
      'mất mạng hỏi không được thì vẫn hiện mã QR, có mạng hỏi tiếp',
      (tester) async {
        FakeApi.overrides['GET /sales/11/transfer'] = (_) =>
            throw http.ClientException('offline');
        await saveTransfer(tester);
        expect(find.byKey(const Key('transfer-qr')), findsOneWidget);
        expect(find.byKey(const Key('transfer-wait-line')), findsOneWidget);

        answerTransfer(transfer('received', received: 680000));
        await tester.tap(find.text('Kiểm tra lại'));
        await _settle(tester);
        expect(find.byKey(const Key('transfer-received')), findsOneWidget);
        await unmountApp(tester);
      },
    );
  });

  testWidgets('mất mạng khi lưu: đơn nằm trên máy, có mạng lại tự gửi đúng mã cũ', (
    tester,
  ) async {
    _addEggplant();
    final keys = <String?>[];
    var offline = true;
    FakeApi.overrides['POST /sales'] = (req) {
      keys.add(req.headers['Idempotency-Key']);
      if (offline) throw http.ClientException('offline');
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
    // Không bắt bấm lại: đơn đã ghi trên máy, đơn đang tạo làm trống để bán tiếp.
    expect(_path(router), '/ban-hang/da-luu');
    expect(find.text('Đã lưu đơn trên máy'), findsOneWidget);
    expect(find.textContaining('Chờ gửi, lúc'), findsOneWidget);
    expect(_draft.isEmpty, isTrue);
    final op = FakeApi.container.read(outboxProvider).single;
    expect(op.status, OutboxStatus.pending);
    // Màn Bán hàng tải được danh mục là có mạng lại: app thử gửi bù luôn, vẫn mã đó.
    expect(keys.toSet(), {op.id});

    // Có mạng lại: lần thử sau gửi đúng mã cũ, máy chủ không ghi hai lần.
    offline = false;
    // Máy dò lại mạng mỗi 15 giây; gọi được thì gửi bù ngay.
    final tries = keys.length;
    await tester.pump(const Duration(seconds: 16));
    await _settle(tester);
    expect(keys.length, greaterThan(tries));
    expect(keys.toSet(), {op.id});
    final sent = FakeApi.container.read(outboxProvider).single;
    expect(sent.status, OutboxStatus.sent);
    expect(sent.serverCode, 'DB-A1-081226-007');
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

  testWidgets(
    'điện thoại: danh sách dòng có ô ảnh, chưa có ảnh thì ô chữ cái không gọi mạng',
    (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);

      final rows = find.byType(ProductRow);
      expect(rows, findsWidgets);
      expect(find.byType(ProductCard), findsNothing);
      expect(find.byType(ProductPhoto), findsNWidgets(rows.evaluate().length));
      expect(
        find.descendant(of: rows, matching: find.byType(Image)),
        findsNothing,
      );
      // Chưa có ảnh: ô màu có chữ cái đầu của tên (N03), màu chọn theo tên như CRM.
      final first = tester.widget<ProductRow>(rows.first).product.name;
      final letter = find.descendant(
        of: find.descendant(
          of: rows.first,
          matching: find.byType(ProductPhoto),
        ),
        matching: find.text(ProductPhoto.letterOf(first)),
      );
      expect(letter, findsOneWidget);
      expect(
        tester.widget<Text>(letter).style?.color,
        ProductPhoto.toneOf(first).$2,
      );
      // Dòng đầu 76, các dòng sau thêm đường kẻ trên 1.
      expect(tester.getSize(rows.at(0)).height, 76);
      expect(tester.getSize(rows.at(1)).height, 77);
      await unmountApp(tester);
    },
  );

  for (final (name, size, tablet) in [
    ('điện thoại', phoneSize, false),
    ('tablet', tabletSize, true),
  ]) {
    testWidgets('$name: ảnh sản phẩm tải kèm token, thiếu ảnh thì ô chữ cái', (
      tester,
    ) async {
      final catalog = FakeApi.fixture('GET/sell/products');
      final rows = (catalog['data'] as List).cast<Map<String, Object?>>();
      rows.first['image_url'] = 'http://test/api/v1/products/1/image?v=abc';
      FakeApi.overrides['GET /sell/products'] = (_) =>
          http.Response(jsonEncode(catalog), 200, headers: _json);

      setScreenSize(tester, size);
      final errors = captureFlutterErrors();
      await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);

      // Ảnh không tải được trong bài thử: khung hiện ô chữ cái, không báo lỗi.
      final item = tablet ? find.byType(ProductCard) : find.byType(ProductRow);
      expect(find.byType(ProductPhoto), findsNWidgets(item.evaluate().length));
      if (tablet) {
        expect(tester.getSize(item.first), const Size(325, ProductCard.height));
      }
      final network = _networkImage(
        tester,
        find.ancestor(of: find.text('Cà tím'), matching: item),
      );
      expect(network.url, 'http://test/api/v1/products/1/image?v=abc');
      expect(network.headers, {'Authorization': 'Bearer test-token'});
      // Sản phẩm chưa có ảnh: chỉ nền nhạt, không gọi mạng.
      expect(
        find.descendant(
          of: find.ancestor(of: find.text('Su su'), matching: item),
          matching: find.byType(Image),
        ),
        findsNothing,
      );

      await unmountApp(tester);
      expect(errors, isEmpty, reason: errors.join('\n\n'));
    });
  }

  testWidgets(
    'chọn lô: đầu hộp có ảnh và tồn của mọi lô; dòng trong đơn giữ ảnh',
    (tester) async {
      const url = 'http://test/api/v1/products/1/image?v=abc';
      final detail = FakeApi.fixture('GET/sell/products/1');
      (detail['product'] as Map<String, Object?>)['image_url'] = url;
      FakeApi.overrides['GET /sell/products/1'] = (_) =>
          http.Response(jsonEncode(detail), 200, headers: _json);

      setScreenSize(tester, tabletSize);
      final errors = captureFlutterErrors();
      await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Cà tím'));
      await _settle(tester);
      // Hai lô cùng quy cách thùng 20 kg: 4 + 18 thùng, 80 + 360 kg.
      final summary = find.text('Còn 22 thùng ở 2 lô, tổng 440 kg');
      expect(summary, findsOneWidget);
      expect(find.text('Bán lô cũ trước để hàng không bị tồn'), findsOneWidget);
      expect(
        _networkImage(
          tester,
          find.ancestor(of: summary, matching: find.byType(Row)).first,
        ).url,
        url,
      );

      await tester.tap(find.text('Thêm vào đơn'));
      await _settle(tester);
      expect(_draft.lines.single.imageUrl, url);
      expect(_networkImage(tester, find.byType(OrderLineRow)).url, url);
      await unmountApp(tester);
      expect(errors, isEmpty, reason: errors.join('\n\n'));
    },
  );

  testWidgets('chọn lô: dưới mã phiếu có nhà cung cấp của từng lô', (
    tester,
  ) async {
    final detail = FakeApi.fixture('GET/sell/products/1');
    final lots = (detail['lots'] as List).cast<Map<String, Object?>>();
    lots[0]['supplier_name'] = 'Vườn rau Đà Lạt';
    lots[1]['supplier_name'] = null;
    FakeApi.overrides['GET /sell/products/1'] = (_) =>
        http.Response(jsonEncode(detail), 200, headers: _json);

    for (final size in [phoneSize, tabletSize]) {
      setScreenSize(tester, size);
      await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);
      await tester.tap(find.text('Cà tím'));
      await _settle(tester);

      expect(find.text('Nhà cung cấp: Vườn rau Đà Lạt'), findsOneWidget);
      // Dòng nhà cung cấp nằm ngay dưới mã phiếu của lô đó.
      final code = tester.getRect(find.textContaining('PN-051226-01'));
      final supplier = tester.getRect(
        find.text('Nhà cung cấp: Vườn rau Đà Lạt'),
      );
      expect(supplier.top, closeTo(code.bottom, 1));
      expect(supplier.left, code.left);
      // Lô không có nhà cung cấp thì không có dòng này.
      expect(
        find.byKey(ValueKey('lot-supplier-${lots[1]['id']}')),
        findsNothing,
      );
      await unmountApp(tester);
    }
  });

  testWidgets(
    'chọn lô: lô chưa có giá bán mặc định thì ô giá trống, nhập tay',
    (tester) async {
      final detail = FakeApi.fixture('GET/sell/products/1');
      for (final lot in (detail['lots'] as List).cast<Map<String, Object?>>()) {
        lot['default_sale_price'] = null;
        for (final o
            in (lot['sale_options'] as List).cast<Map<String, Object?>>()) {
          o['suggested_price'] = null;
        }
      }
      FakeApi.overrides['GET /sell/products/1'] = (_) =>
          http.Response(jsonEncode(detail), 200, headers: _json);

      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ban-hang', routes: _routes);
      await _settle(tester);
      await tester.tap(find.text('Cà tím'));
      await _settle(tester);

      expect(
        find.text(
          'Lô chưa có giá bán mặc định, nhập giá tay. Chưa chốt giá thì nhập 0',
        ),
        findsOneWidget,
      );
      expect(
        find.text(
          'Nạp sẵn giá mặc định của lô, sửa được. Chưa chốt giá thì nhập 0',
        ),
        findsNothing,
      );
      expect(_button(tester, 'Thêm vào đơn').onPressed, isNull);
      await unmountApp(tester);
    },
  );

  testWidgets('chọn lô: lô đã phân lại hàng thì chọn sẵn bịch với giá bịch', (
    tester,
  ) async {
    final detail = FakeApi.fixture('GET/sell/products/1');
    final lot = (detail['lots'] as List).first as Map<String, Object?>;
    final options = (lot['sale_options'] as List).cast<Map<String, Object?>>();
    for (final o in options) {
      o['is_default'] = false;
    }
    lot['sale_options'] = [
      {
        'packaging_id': 77,
        'label': 'Bịch 5 kg',
        'unit_name': 'bịch',
        'base_qty': 5,
        'suggested_price': 90000,
        'max_quantity': 14.4,
        'is_lot_packaging': false,
        'is_default': true,
        'is_base_unit': false,
        'factor_editable': true,
      },
      ...options,
    ];
    FakeApi.overrides['GET /sell/products/1'] = (_) =>
        http.Response(jsonEncode(detail), 200, headers: _json);

    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ban-hang', routes: _routes);
    await _settle(tester);
    await tester.tap(find.text('Cà tím'));
    await _settle(tester);
    expect(find.text('90.000'), findsOneWidget);
    await tester.tap(find.text('Thêm vào đơn'));
    await _settle(tester);

    final line = FakeApi.container.read(orderDraftProvider).lines.single;
    expect(line.packagingId, 77);
    expect(line.byBaseUnit, isFalse);
    expect(line.optionLabel, 'Bịch 5 kg');
    expect(line.unitPrice, 90000);
    expect(line.factor, 5);
    await unmountApp(tester);
  });

  testWidgets('chọn lô: lô bán theo ký thì đếm theo ký, không có "tổng"', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ban-hang', routes: _routes);
    await _settle(tester);

    await tester.tap(find.text('Bắp cải'));
    await _settle(tester);
    expect(find.text('Còn 306 kg ở 2 lô'), findsOneWidget);
    await unmountApp(tester);
  });
}

/// Ảnh mạng (kèm token) trong [of]; ảnh giải mã vừa khung nên có thể nằm trong `ResizeImage`.
NetworkImage _networkImage(WidgetTester tester, Finder of) {
  final image = tester.widget<Image>(
    find.descendant(of: of, matching: find.byType(Image)).first,
  );
  final provider = image.image is ResizeImage
      ? (image.image as ResizeImage).imageProvider
      : image.image;
  expect(provider, isA<NetworkImage>());
  return provider as NetworkImage;
}
