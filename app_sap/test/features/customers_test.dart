// Khách sỉ và công nợ (E01 đến E05) trên API giả: mở mọi đường dẫn ở ba khổ,
// dữ liệu từ API hiện lên màn, lệnh ghi gửi đúng nội dung, lỗi nghiệp vụ hiện đúng câu.
import 'dart:convert';
import 'dart:typed_data';

import 'package:app_sap/data/offline/network.dart';
import 'package:app_sap/data/offline/outbox.dart';
import 'package:app_sap/data/transfer_qr.dart';
import 'package:app_sap/features/customers/add_customer_sheet.dart';
import 'package:app_sap/features/customers/customers_data.dart';
import 'package:app_sap/features/customers/routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';

import '../smoke_paths/customers.dart';
import '../support/test_app.dart';

final _routes = <RouteBase>[
  ...customerRoutes,
  GoRoute(
    path: '/don/:id',
    builder: (_, state) => Text('Màn đơn ${state.pathParameters['id']}'),
  ),
  GoRoute(path: '/nhan-hang', builder: (_, _) => const Text('Màn nhận hàng')),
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

/// Các ô nhập đang hiện; ô của hộp nằm sau ô tìm của trang.
Finder _field(int fromEnd) {
  final all = find.byType(TextField);
  return all.at(all.evaluate().length - 1 - fromEnd);
}

/// Khung cuộn dọc chứa [inList] (bỏ qua khung cuộn ngang của bảng, ô nhập).
Finder _listOf(WidgetTester tester, Finder inList) {
  final lists = find.ancestor(of: inList, matching: find.byType(Scrollable));
  final vertical = tester
      .stateList<ScrollableState>(lists)
      .firstWhere((s) => s.axisDirection == AxisDirection.down);
  return find.byWidget(vertical.widget);
}

/// Vuốt danh sách chứa [inList] lên tới tận cuối.
Future<void> _scrollToEnd(WidgetTester tester, Finder inList) async {
  await tester.drag(_listOf(tester, inList), const Offset(0, -6000));
  await _settle(tester);
}

int _count(String call) => FakeApi.calls.where((c) => c == call).length;

/// Ảnh giả máy ảnh trả về (không cần giải mã được: ô ảnh hiện chữ viết tắt khi lỗi).
final _photo = XFile.fromData(
  Uint8List.fromList(List.filled(64, 7)),
  name: 'co-ba.jpg',
);

/// Máy ảnh và thư viện ảnh giả: ghi lại nguồn được mở, trả [_photo].
List<ImageSource> _fakePicker() {
  final opened = <ImageSource>[];
  FakeApi.container.read(customerPhotoPickerProvider.notifier).debugSet((
    source,
  ) async {
    opened.add(source);
    return _photo;
  });
  return opened;
}

/// Khách vừa thêm (`POST /customers`) kèm [imageUrl].
http.Response _addedCustomer({String? imageUrl, int status = 200}) {
  final j = FakeApi.fixture('POST/customers');
  (j['data'] as Map<String, Object?>)['image_url'] = imageUrl;
  return _json(j, status);
}

/// `GET /customers` hai trang: trang 1 là "Khách 01" đến "Khách 30" (cao hơn màn hình),
/// trang 2 là hai khách của tệp mẫu (Quán cơm Út Mười, Quán phở Hồng).
/// Có `q` thì máy chủ tìm trên cả hai trang: trả Quán phở Hồng.
http.Response _pagedCustomers(http.Request req) {
  final body = FakeApi.fixture('GET/customers@filter=owing');
  final sample = (body['data'] as List).cast<Map<String, dynamic>>();
  final searching = req.url.queryParameters.containsKey('q');
  final page = int.parse(req.url.queryParameters['page'] ?? '1');
  body['data'] = searching
      ? [sample[1]]
      : page == 2
      ? sample
      : [
          for (var i = 1; i <= 30; i++)
            {
              ...sample[1],
              'id': 100 + i,
              'name': 'Khách ${'$i'.padLeft(2, '0')}',
              'phone': null,
            },
        ];
  body['meta'] = {
    'current_page': searching ? 1 : page,
    'last_page': searching ? 1 : 2,
    'per_page': 30,
    'total': searching ? 1 : 32,
  };
  return _json(body, 200);
}

/// `GET /customers/1` hai trang: trang 1 là 30 dòng trả hàng (cao hơn màn hình),
/// trang 2 là dòng nợ đầu kỳ ("Nợ cũ ghi khi mở sổ").
http.Response _pagedLedger(http.Request req) {
  final body = FakeApi.fixture('GET/customers/1');
  final page = int.parse(req.url.queryParameters['page'] ?? '1');
  Map<String, Object?> entry(int id, String type) => {
    'id': id,
    'type': type,
    'label': '',
    'amount': type == 'opening' ? 4360000 : -10000,
    'balance_after': 4060000 + (id - 100) * 10000,
    'occurred_at': '2026-12-01T08:00:00+07:00',
    'in_open_shift': false,
    'note': null,
    'user': null,
    'sale': null,
    'collection': null,
  };
  body['ledger'] = page == 2
      ? [entry(100, 'opening')]
      : [for (var id = 101; id <= 130; id++) entry(id, 'sale_return')];
  body['meta'] = {
    'current_page': page,
    'last_page': 2,
    'per_page': 30,
    'total': 31,
  };
  return _json(body, 200);
}

/// Ô số tiền của hộp Thu nợ, ngay trên ô ghi chú.
Finder get _amountField => _field(1);

/// Ô ghi chú của hộp Thu nợ.
final _noteField = find.descendant(
  of: find.byKey(const Key('collect-note')),
  matching: find.byType(TextField),
);

void main() {
  setUpAppTests();

  test('đăng xuất: lựa chọn "Tất cả" của danh sách về lại "Đang nợ"', () async {
    FakeApi.container.read(customerShowAllProvider.notifier).set(true);
    expect(FakeApi.container.read(customerShowAllProvider), isTrue);

    await FakeApi.session.signOut();

    expect(FakeApi.container.read(customerShowAllProvider), isFalse);
  });

  group('mở mọi màn', () {
    for (final (name, size) in [
      ('điện thoại', phoneSize),
      ('tablet', tabletSize),
      ('tablet hẹp', narrowTabletSize),
    ]) {
      for (final path in customerSmokePaths) {
        testWidgets('$name $path', (tester) async {
          setScreenSize(tester, size);
          final errors = captureFlutterErrors();

          await pumpApp(tester, path, routes: _routes);
          await tester.pump(const Duration(seconds: 2));
          await unmountApp(tester);

          expect(errors, isEmpty, reason: errors.join('\n\n'));
        });
      }
    }
  });

  // Hộp tự mở từ đường dẫn: người dùng chuyển trang thì hộp đóng,
  // nhưng không bị kéo về trang cha của hộp.
  for (final path in customerAutoOpenPaths) {
    testWidgets('tablet: rời $path sang /nhan-hang không bị kéo lại', (
      tester,
    ) async {
      setScreenSize(tester, tabletSize);
      final router = await pumpApp(tester, path, routes: _routes);

      router.go('/nhan-hang');
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));

      expect(_path(router), '/nhan-hang');
      await unmountApp(tester);
    });
  }

  group('danh sách E01', () {
    testWidgets('số đếm, tổng nợ và khách từ API; đổi tab gọi filter=all', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach', routes: _routes);
      await _settle(tester);

      expect(FakeApi.calls, contains('GET /customers?filter=owing'));
      expect(find.text('2 khách đang nợ, tổng 6.356.000đ'), findsOneWidget);
      expect(find.text('Đang nợ, 2'), findsOneWidget);
      expect(find.text('Tất cả, 8'), findsOneWidget);
      expect(find.text('Quán cơm Út Mười'), findsOneWidget);
      expect(find.text('4.060.000đ'), findsOneWidget);
      expect(find.text('Thu gần nhất 08/12'), findsOneWidget);
      expect(find.text('Chưa thu lần nào'), findsOneWidget);
      expect(find.text('Chị Hạnh'), findsNothing);

      await tester.tap(find.text('Tất cả, 8'));
      await _settle(tester);

      expect(
        FakeApi.calls,
        contains('GET /customers?filter=all&include_inactive=1'),
      );
      expect(find.text('Chị Hạnh'), findsOneWidget);
      // Khách đã ngừng nằm cuối tab Tất cả để còn mở lại được.
      expect(find.text('Quán chè Bà Tám'), findsOneWidget);
      expect(find.text('Đã ngừng'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets(
      'tablet: bảng có đơn ghi nợ và lần thu gần nhất, bấm Sổ nợ mở /khach/1',
      (tester) async {
        setScreenSize(tester, tabletSize);
        final router = await pumpApp(tester, '/khach', routes: _routes);
        await _settle(tester);

        expect(find.text('Đơn ghi nợ gần nhất'), findsOneWidget);
        // Quán cơm Út Mười: đơn ghi nợ 07/12 phần nợ 2.790.000đ, thu 500.000đ ngày 08/12.
        expect(find.text('07/12, 2.790.000đ'), findsOneWidget);
        expect(find.text('08/12, 500.000đ'), findsOneWidget);
        // Quán phở Hồng: đơn ghi nợ 08/12, chưa thu lần nào.
        expect(find.text('08/12, 2.296.000đ'), findsOneWidget);
        expect(find.text('Chưa thu lần nào'), findsOneWidget);
        expect(find.text('Thu nợ'), findsNWidgets(2));

        await tester.tap(find.text('Sổ nợ').first);
        await _settle(tester);
        expect(_path(router), '/khach/1');
        await unmountApp(tester);
      },
    );

    testWidgets('danh sách đủ thì tìm tại chỗ, không dấu và theo số', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach', routes: _routes);
      await _settle(tester);

      await tester.enterText(find.byType(TextField), 'pho hong');
      await tester.pump(const Duration(milliseconds: 400));
      expect(find.text('Quán phở Hồng'), findsOneWidget);
      expect(find.text('Quán cơm Út Mười'), findsNothing);

      await tester.enterText(find.byType(TextField), '0908 555');
      await tester.pump(const Duration(milliseconds: 400));
      expect(find.text('Quán cơm Út Mười'), findsOneWidget);
      expect(find.text('Quán phở Hồng'), findsNothing);

      await tester.enterText(find.byType(TextField), 'bun rieu');
      await tester.pump(const Duration(milliseconds: 400));
      expect(find.text('Không tìm thấy khách'), findsOneWidget);

      expect(FakeApi.calls.where((c) => c.contains('q=')), isEmpty);
      await unmountApp(tester);
    });

    testWidgets('danh sách nhiều trang: gọi q sau khi ngừng gõ', (
      tester,
    ) async {
      FakeApi.overrides['GET /customers'] = _pagedCustomers;
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach', routes: _routes);
      await _settle(tester);
      expect(find.text('Khách 01'), findsOneWidget);
      // Quán phở Hồng nằm ở trang 2, chưa tải: lọc tại chỗ không thấy được.
      expect(find.text('Quán phở Hồng'), findsNothing);

      await tester.enterText(find.byType(TextField), 'hong');
      await tester.pump(const Duration(milliseconds: 100));
      expect(FakeApi.calls.where((c) => c.contains('q=')), isEmpty);

      await tester.pump(const Duration(milliseconds: 300));
      await _settle(tester);
      expect(FakeApi.calls, contains('GET /customers?filter=owing&q=hong'));
      expect(find.text('Quán phở Hồng'), findsOneWidget);
      expect(find.text('Khách 01'), findsNothing);
      await unmountApp(tester);
    });

    testWidgets('cuộn tới cuối: tự gọi page=2, hiện khách trang sau', (
      tester,
    ) async {
      FakeApi.overrides['GET /customers'] = _pagedCustomers;
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach', routes: _routes);
      await _settle(tester);

      // Trang đầu dài hơn màn hình: chưa cuộn thì chưa gọi trang sau, và không có nút nào.
      expect(_count('GET /customers?filter=owing&page=2'), 0);
      expect(find.text('Xem thêm khách'), findsNothing);
      expect(find.text('Quán phở Hồng'), findsNothing);

      await _scrollToEnd(tester, find.text('Khách 01'));

      expect(_count('GET /customers?filter=owing&page=2'), 1);
      expect(find.text('Khách 30'), findsOneWidget);
      expect(find.text('Quán cơm Út Mười'), findsOneWidget);
      expect(find.text('Quán phở Hồng'), findsOneWidget);
      expect(find.text('Xem thêm khách'), findsNothing);
      expect(find.text('Thử lại'), findsNothing);

      // Hết trang: cuộn nữa không gọi thêm.
      await _scrollToEnd(tester, find.text('Khách 01'));
      expect(FakeApi.calls.where((c) => c.contains('page=')), hasLength(1));
      await unmountApp(tester);
    });

    testWidgets('trang sau lỗi: hiện Thử lại, không tự gọi lại tới khi bấm', (
      tester,
    ) async {
      var offline = true;
      FakeApi.overrides['GET /customers'] = (req) {
        if (offline && req.url.queryParameters['page'] == '2') {
          throw http.ClientException('offline');
        }
        return _pagedCustomers(req);
      };
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach', routes: _routes);
      await _settle(tester);

      await _scrollToEnd(tester, find.text('Khách 01'));
      expect(_count('GET /customers?filter=owing&page=2'), 1);
      expect(find.text('Thử lại'), findsOneWidget);
      expect(find.textContaining('Không kết nối được máy chủ'), findsOneWidget);
      // Trang đầu vẫn hiện.
      expect(find.text('Khách 01'), findsOneWidget);
      expect(find.text('Khách 30'), findsOneWidget);

      // Cuộn lên rồi lại xuống cuối: không tự gọi lại trang lỗi.
      await tester.drag(
        _listOf(tester, find.text('Khách 01')),
        const Offset(0, 500),
      );
      await _settle(tester);
      await _scrollToEnd(tester, find.text('Khách 01'));
      await tester.pump(const Duration(seconds: 2));
      expect(_count('GET /customers?filter=owing&page=2'), 1);
      expect(find.text('Thử lại'), findsOneWidget);

      offline = false;
      await tester.ensureVisible(find.text('Thử lại'));
      await tester.pump();
      await tester.tap(find.text('Thử lại'));
      await _settle(tester);

      expect(_count('GET /customers?filter=owing&page=2'), 2);
      expect(find.text('Quán phở Hồng'), findsOneWidget);
      expect(find.text('Thử lại'), findsNothing);
      await unmountApp(tester);
    });

    testWidgets('tablet: thu nợ từ bảng, danh sách tải lại ngầm', (
      tester,
    ) async {
      var loads = 0;
      FakeApi.overrides['GET /customers'] = (_) {
        final body = FakeApi.fixture('GET/customers@filter=owing');
        // Từ lần tải thứ hai, máy chủ trả nợ mới của Quán cơm Út Mười.
        if (++loads > 1) {
          ((body['data'] as List)[0] as Map)['debt_balance'] = 3060000;
        }
        return _json(body, 200);
      };
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach', routes: _routes);
      await _settle(tester);
      expect(find.text('4.060.000đ'), findsOneWidget);

      await tester.tap(find.text('Thu nợ').first);
      await _settle(tester);
      await tester.enterText(_amountField, '1000000');
      await tester.tap(find.text('Lưu lần thu'));
      await tester.pump();
      // Đang tải lại: bảng vẫn hiện khách, không quay về khung đang tải.
      expect(find.text('Quán cơm Út Mười'), findsWidgets);
      expect(find.text('Đang tải danh sách khách'), findsNothing);
      await _settle(tester);
      // Hộp "Đã ghi lần thu" mở để thêm ảnh thanh toán; đóng thì báo nợ còn lại.
      expect(find.text('Đã ghi lần thu'), findsOneWidget);
      await tester.tap(find.byKey(const Key('collected-close')));
      await _settle(tester);

      expect(FakeApi.bodies['POST /customers/1/collections'], {
        'amount': 1000000,
        'payment_method': 'cash',
      });
      expect(
        find.text('Đã thu nợ Quán cơm Út Mười, nợ còn 3.060.000đ'),
        findsOneWidget,
      );
      expect(_count('GET /customers?filter=owing'), 2);
      expect(find.text('3.060.000đ'), findsOneWidget);
      expect(find.text('4.060.000đ'), findsNothing);
      expect(FakeApi.calls, contains('GET /me'));
      await unmountApp(tester);
    });

    testWidgets('tải lại sau lệnh ghi bị lỗi: giữ danh sách, báo nổi', (
      tester,
    ) async {
      var offline = false;
      FakeApi.overrides['GET /customers'] = (_) {
        if (offline) throw http.ClientException('offline');
        return _json(FakeApi.fixture('GET/customers@filter=owing'), 200);
      };
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach', routes: _routes);
      await _settle(tester);

      offline = true;
      await tester.tap(find.text('Thu nợ').first);
      await _settle(tester);
      await tester.enterText(_amountField, '1000000');
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);

      expect(_count('GET /customers?filter=owing'), 2);
      expect(find.textContaining('Không kết nối được máy chủ'), findsOneWidget);
      expect(find.text('Quán cơm Út Mười'), findsOneWidget);
      expect(find.text('4.060.000đ'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('đổi bộ lọc qua lại: giữ danh sách đã tải, tải lại ngầm', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Tất cả, 8'));
      await _settle(tester);
      expect(find.text('Chị Hạnh'), findsOneWidget);

      await tester.tap(find.text('Đang nợ, 2'));
      await tester.pump();
      // Danh sách "Đang nợ" đã tải vẫn hiện ngay trong lúc tải lại.
      expect(find.text('Quán phở Hồng'), findsOneWidget);
      expect(find.text('Chị Hạnh'), findsNothing);
      await _settle(tester);
      expect(_count('GET /customers?filter=owing'), 2);
      expect(_count('GET /customers?filter=all&include_inactive=1'), 1);
      await unmountApp(tester);
    });

    testWidgets('demo empty và no-result ép khung Figma', (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach?demo=empty', routes: _routes);
      await _settle(tester);
      expect(find.text('Vựa chưa có khách sỉ'), findsOneWidget);
      expect(
        FakeApi.calls.where((c) => c.startsWith('GET /customers')),
        isEmpty,
      );
      await unmountApp(tester);

      await pumpApp(tester, '/khach?demo=no-result', routes: _routes);
      await _settle(tester);
      expect(find.text('Không tìm thấy khách'), findsOneWidget);
      await unmountApp(tester);
    });
  });

  group('thêm và sửa khách E05', () {
    testWidgets('gửi POST /customers, về danh sách Tất cả', (tester) async {
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/khach/them', routes: _routes);
      await _settle(tester);

      await tester.enterText(_field(3), 'Quán bún Cô Ba');
      await tester.enterText(_field(2), '0907555318');
      await tester.enterText(_field(0), 'Giao cổng sau');
      await tester.tap(find.text('Thêm khách'));
      await _settle(tester);

      expect(FakeApi.bodies['POST /customers'], {
        'name': 'Quán bún Cô Ba',
        'phone': '0907555318',
        'note': 'Giao cổng sau',
      });
      expect(find.text('Đã thêm khách Quán bún Cô Ba'), findsOneWidget);
      expect(_path(router), '/khach');
      expect(FakeApi.container.read(customerShowAllProvider), isTrue);
      expect(
        FakeApi.calls,
        contains('GET /customers?filter=all&include_inactive=1'),
      );
      expect(FakeApi.calls, contains('GET /me'));
      await unmountApp(tester);
    });

    testWidgets('nợ ban đầu: gõ có dấu chấm, gửi kèm opening_debt', (
      tester,
    ) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/them', routes: _routes);
      await _settle(tester);
      expect(
        find.text('Số khách đã nợ trước khi dùng app. Bỏ trống là 0.'),
        findsOneWidget,
      );

      await tester.enterText(_field(3), 'Quán bún Cô Ba');
      final opening = find.descendant(
        of: find.byKey(const ValueKey('customer-opening-debt')),
        matching: find.byType(TextField),
      );
      await tester.enterText(opening, '4500000');
      await _settle(tester);
      expect(find.text('4.500.000'), findsOneWidget);
      await tester.tap(find.text('Thêm khách'));
      await _settle(tester);

      expect(FakeApi.bodies['POST /customers'], {
        'name': 'Quán bún Cô Ba',
        'phone': null,
        'note': null,
        'opening_debt': 4500000,
      });
      await unmountApp(tester);
    });

    testWidgets('sửa khách đã lên máy chủ: không có ô nợ ban đầu', (
      tester,
    ) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Sửa khách'));
      await _settle(tester);
      expect(find.text('Sửa thông tin khách'), findsOneWidget);
      expect(find.text('Nợ ban đầu'), findsNothing);
      await unmountApp(tester);
    });

    testWidgets('số điện thoại trùng: báo dưới ô điện thoại, giữ hộp', (
      tester,
    ) async {
      FakeApi.overrides['POST /customers'] = (_) => _json({
        'message': 'Số điện thoại này đã có ở khách Quán cơm Út Mười.',
        'code': 'CUSTOMER_PHONE_TAKEN',
        'meta': {'customer_id': 1},
      }, 422);
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/them', routes: _routes);
      await _settle(tester);

      await tester.enterText(_field(3), 'Trùng số');
      await tester.enterText(_field(2), '0908555214');
      await tester.tap(find.text('Thêm khách'));
      await _settle(tester);

      expect(
        find.text('Số điện thoại này đã có ở khách Quán cơm Út Mười.'),
        findsOneWidget,
      );
      expect(find.text('Thêm khách sỉ'), findsWidgets);
      await unmountApp(tester);
    });

    testWidgets('lỗi nhập liệu hiện theo trường', (tester) async {
      FakeApi.overrides['POST /customers'] = (_) => _json({
        'message': 'Tên phải có ít nhất 2 ký tự. (and 1 more error)',
        'errors': {
          'name': ['Tên phải có ít nhất 2 ký tự.'],
          'phone': ['Số điện thoại chưa đúng định dạng.'],
        },
      }, 422);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/them', routes: _routes);
      await _settle(tester);

      await tester.enterText(_field(3), 'A');
      await tester.enterText(_field(2), '12');
      await tester.tap(find.text('Thêm khách'));
      await _settle(tester);

      expect(find.text('Tên phải có ít nhất 2 ký tự.'), findsOneWidget);
      expect(find.text('Số điện thoại chưa đúng định dạng.'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('sửa thông tin khách gửi PATCH /customers/1', (tester) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Sửa khách'));
      await _settle(tester);
      expect(find.text('Sửa thông tin khách'), findsOneWidget);
      await tester.enterText(_field(0), 'Giao cổng sau');
      await tester.tap(find.text('Lưu thay đổi'));
      await _settle(tester);

      expect(FakeApi.bodies['PATCH /customers/1'], {
        'name': 'Quán cơm Út Mười',
        'phone': '0908555214',
        'note': 'Giao cổng sau',
      });
      expect(
        find.text('Đã lưu thông tin khách Quán cơm Út Mười'),
        findsOneWidget,
      );
      await unmountApp(tester);
    });

    testWidgets('thêm khách kèm ảnh: lưu khách rồi gửi ảnh multipart', (
      tester,
    ) async {
      final opened = _fakePicker();
      FakeApi.overrides['POST /customers/9/image'] = (_) => _addedCustomer(
        imageUrl: 'http://test/api/v1/customers/9/image?v=abc',
      );
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/khach/them', routes: _routes);
      await _settle(tester);
      expect(
        find.text('Không bắt buộc. Có ảnh thì dễ nhận mặt khách lúc bán.'),
        findsOneWidget,
      );
      expect(find.text('Bỏ ảnh'), findsNothing);

      await tester.tap(find.text('Chụp ảnh'));
      await _settle(tester);
      expect(opened, [ImageSource.camera]);
      expect(
        find.text('Ảnh mới, lưu khách thì app gửi ảnh lên.'),
        findsOneWidget,
      );
      expect(find.text('Chọn ảnh khác'), findsOneWidget);
      expect(find.text('Bỏ ảnh'), findsOneWidget);

      await tester.enterText(_field(3), 'Quán bún Cô Ba');
      await tester.tap(find.text('Thêm khách'));
      await _settle(tester);

      expect(
        FakeApi.calls.where((c) => c.startsWith('POST /customers')).toList(),
        ['POST /customers', 'POST /customers/9/image'],
      );
      expect(FakeApi.bodies['POST /customers/9/image'], 'multipart');
      expect(find.text('Đã thêm khách Quán bún Cô Ba'), findsOneWidget);
      expect(_path(router), '/khach');
      await unmountApp(tester);
    });

    testWidgets(
      'ảnh gửi lỗi: hộp vẫn mở, bấm lại thì sửa khách đã thêm và gửi lại ảnh',
      (tester) async {
        _fakePicker();
        var fail = true;
        FakeApi.overrides['POST /customers/9/image'] = (_) => fail
            ? _json({
                'message': 'Ảnh khách tối đa 5 MB.',
                'errors': {
                  'image': ['Ảnh khách tối đa 5 MB.'],
                },
              }, 422)
            : _addedCustomer(imageUrl: 'http://test/api/v1/customers/9/image');
        FakeApi.overrides['PATCH /customers/9'] = (_) => _addedCustomer();
        setScreenSize(tester, tabletSize);
        await pumpApp(tester, '/khach/them', routes: _routes);
        await _settle(tester);

        await tester.tap(find.text('Chọn ảnh'));
        await _settle(tester);
        await tester.enterText(_field(3), 'Quán bún Cô Ba');
        await tester.tap(find.text('Thêm khách'));
        await _settle(tester);

        expect(
          find.textContaining(
            'Đã lưu khách, chưa gửi được ảnh: Ảnh khách tối đa 5 MB.',
          ),
          findsOneWidget,
        );
        expect(find.text('Thêm khách sỉ'), findsWidgets);

        fail = false;
        await tester.tap(find.text('Thêm khách'));
        await _settle(tester);

        expect(_count('POST /customers'), 1);
        expect(_count('PATCH /customers/9'), 1);
        expect(_count('POST /customers/9/image'), 2);
        expect(find.text('Đã thêm khách Quán bún Cô Ba'), findsOneWidget);
        await unmountApp(tester);
      },
    );

    testWidgets('sửa khách đang có ảnh: Bỏ ảnh gửi DELETE sau PATCH', (
      tester,
    ) async {
      final ledger = FakeApi.fixture('GET/customers/1');
      final customer = ledger['data'] as Map<String, Object?>;
      customer['image_url'] = 'http://test/api/v1/customers/1/image?v=abc';
      FakeApi.overrides['GET /customers/1'] = (_) => _json(ledger, 200);
      FakeApi.overrides['DELETE /customers/1/image'] = (_) => _json({
        'data': {...customer, 'image_url': null},
      }, 200);
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Sửa khách'));
      await _settle(tester);
      expect(find.text('Ảnh đang dùng của khách.'), findsOneWidget);
      expect(find.text('Chọn ảnh khác'), findsOneWidget);

      await tester.tap(find.text('Bỏ ảnh'));
      await _settle(tester);
      expect(find.text('Lưu thay đổi thì bỏ ảnh của khách.'), findsOneWidget);
      expect(find.text('Bỏ ảnh'), findsNothing);
      await tester.tap(find.text('Lưu thay đổi'));
      await _settle(tester);

      final writes = FakeApi.calls.where((c) => !c.startsWith('GET ')).toList();
      expect(writes, ['PATCH /customers/1', 'DELETE /customers/1/image']);
      expect(
        find.text('Đã lưu thông tin khách Quán cơm Út Mười'),
        findsOneWidget,
      );
      await unmountApp(tester);
    });

    testWidgets('mất mạng: nút chụp, chọn ảnh tắt và nói rõ vì sao', (
      tester,
    ) async {
      final opened = _fakePicker();
      FakeApi.offline = true;
      FakeApi.container.read(networkProvider.notifier).debugSet(false);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/them', routes: _routes);
      await _settle(tester);

      expect(
        find.text('Mất mạng: có mạng lại mới thêm hoặc đổi ảnh được.'),
        findsOneWidget,
      );
      await tester.tap(find.text('Chụp ảnh'), warnIfMissed: false);
      await _settle(tester);
      expect(opened, isEmpty);
      await unmountApp(tester);
    });

    testWidgets('khách còn nợ: nút ngừng tắt, có câu nói rõ vì sao', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.byTooltip('Sửa thông tin khách'));
      await _settle(tester);
      expect(
        find.text('Khách còn nợ 4.060.000đ, thu hết nợ rồi mới ngừng được.'),
        findsOneWidget,
      );
      await tester.tap(find.text('Ngừng khách này'), warnIfMissed: false);
      await _settle(tester);

      expect(find.text('Ngừng khách'), findsNothing);
      expect(FakeApi.bodies['PATCH /customers/1'], isNull);
      await unmountApp(tester);
    });

    testWidgets('ngừng khách hết nợ: hỏi lại rồi gửi is_active false', (
      tester,
    ) async {
      var active = true;
      FakeApi.overrides['GET /customers/1'] = (_) {
        final body = FakeApi.fixture('GET/customers/1');
        (body['data'] as Map<String, dynamic>)
          ..['debt_balance'] = 0
          ..['is_active'] = active;
        return _json(body, 200);
      };
      FakeApi.overrides['PATCH /customers/1'] = (req) {
        active = (jsonDecode(req.body) as Map<String, dynamic>)['is_active'];
        final body = FakeApi.fixture('PATCH/customers/1');
        (body['data'] as Map<String, dynamic>)
          ..['debt_balance'] = 0
          ..['is_active'] = active;
        return _json(body, 200);
      };
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Sửa khách'));
      await _settle(tester);
      await tester.tap(find.text('Ngừng khách này'));
      await _settle(tester);
      // Chưa gửi gì cho tới khi bấm xác nhận.
      expect(find.text('Ngừng khách Quán cơm Út Mười?'), findsOneWidget);
      expect(FakeApi.bodies['PATCH /customers/1'], isNull);
      await tester.tap(find.text('Ngừng khách'));
      await _settle(tester);

      expect(FakeApi.bodies['PATCH /customers/1'], {'is_active': false});
      expect(find.text('Đã ngừng khách Quán cơm Út Mười'), findsOneWidget);
      expect(find.text('Sửa thông tin khách'), findsNothing);
      expect(find.textContaining('đã ngừng'), findsOneWidget);

      // Sổ nợ của khách đã ngừng: mở lại không hỏi, gửi is_active true.
      // Chờ thông báo nhanh tắt, nó đang che nút Sửa khách.
      await tester.pump(const Duration(seconds: 4));
      await _settle(tester);
      await tester.tap(find.text('Sửa khách'));
      await _settle(tester);
      await tester.tap(find.text('Mở lại khách này'));
      await _settle(tester);

      expect(FakeApi.bodies['PATCH /customers/1'], {'is_active': true});
      expect(find.text('Đã mở lại khách Quán cơm Út Mười'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('máy chủ báo khách còn nợ: hiện câu của máy chủ, giữ hộp', (
      tester,
    ) async {
      FakeApi.overrides['GET /customers/1'] = (_) {
        final body = FakeApi.fixture('GET/customers/1');
        (body['data'] as Map<String, dynamic>)['debt_balance'] = 0;
        return _json(body, 200);
      };
      FakeApi.overrides['PATCH /customers/1'] = (_) => _json({
        'message': 'Khách còn nợ nên chưa ngừng được.',
        'code': 'CUSTOMER_HAS_DEBT',
        'meta': {'debt_balance': 515000},
      }, 409);
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Sửa khách'));
      await _settle(tester);
      await tester.tap(find.text('Ngừng khách này'));
      await _settle(tester);
      await tester.tap(find.text('Ngừng khách'));
      await _settle(tester);

      expect(find.text('Khách còn nợ nên chưa ngừng được.'), findsOneWidget);
      expect(find.text('Sửa thông tin khách'), findsOneWidget);
      await unmountApp(tester);
    });
  });

  group('sổ nợ E02', () {
    testWidgets('tablet: số liệu ca, dòng sổ, nút Sửa / Đảo theo API', (
      tester,
    ) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      expect(FakeApi.calls, contains('GET /customers/1'));
      expect(find.text('4.060.000đ'), findsWidgets);
      expect(find.text('500.000đ'), findsOneWidget);
      expect(find.text('1 lần thu'), findsOneWidget);
      expect(find.text('0 đơn'), findsOneWidget);
      expect(find.text('Nguyễn Văn Hùng thu tiền mặt'), findsNWidgets(2));
      expect(find.text('DB-A1-071226-002, trả một phần'), findsOneWidget);
      expect(
        find.text('Trần Thị Mai đảo lần thu lúc 11:05, Ghi nhầm khách'),
        findsOneWidget,
      );
      expect(find.text('Sửa'), findsOneWidget);
      expect(find.text('Đảo'), findsOneWidget);
      expect(find.text('Đã đảo'), findsOneWidget);

      await tester.tap(find.text('DB-A1-071226-002, trả một phần'));
      await _settle(tester);
      expect(find.text('Màn đơn 4'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('tablet: cuộn tới cuối sổ, tự gọi page=2 và hiện dòng cũ hơn', (
      tester,
    ) async {
      FakeApi.overrides['GET /customers/1'] = _pagedLedger;
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      expect(find.text('Khách trả hàng, trừ nợ'), findsNWidgets(30));
      expect(_count('GET /customers/1?page=2'), 0);
      expect(find.text('Xem các dòng cũ hơn'), findsNothing);
      expect(find.text('Nợ cũ ghi khi mở sổ'), findsNothing);

      await _scrollToEnd(tester, find.text('Khách trả hàng, trừ nợ').first);

      expect(_count('GET /customers/1?page=2'), 1);
      expect(find.text('Khách trả hàng, trừ nợ'), findsNWidgets(30));
      expect(find.text('Nợ cũ ghi khi mở sổ'), findsOneWidget);
      expect(find.text('Xem các dòng cũ hơn'), findsNothing);
      await unmountApp(tester);
    });

    testWidgets('điện thoại: trang sau của sổ lỗi thì có Thử lại', (
      tester,
    ) async {
      var offline = true;
      FakeApi.overrides['GET /customers/1'] = (req) {
        if (offline && req.url.queryParameters['page'] == '2') {
          throw http.ClientException('offline');
        }
        return _pagedLedger(req);
      };
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);
      expect(_count('GET /customers/1?page=2'), 0);

      await _scrollToEnd(tester, find.text('Nợ hiện tại'));
      await tester.pump(const Duration(seconds: 2));
      expect(_count('GET /customers/1?page=2'), 1);
      expect(find.text('Thử lại'), findsOneWidget);

      offline = false;
      await _scrollToEnd(tester, find.text('Thử lại'));
      expect(_count('GET /customers/1?page=2'), 1);
      await tester.tap(find.text('Thử lại'));
      await _settle(tester);

      expect(_count('GET /customers/1?page=2'), 2);
      expect(find.text('Thử lại'), findsNothing);
      await _scrollToEnd(tester, find.text('Khách trả hàng, trừ nợ').first);
      expect(find.text('Nợ cũ ghi khi mở sổ'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('khách không có trong vựa: báo không tìm thấy', (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/99', routes: _routes);
      await _settle(tester);
      expect(find.text('Không tìm thấy khách'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('mất mạng: hiện Mất kết nối, Thử lại tải được', (tester) async {
      FakeApi.overrides['GET /customers/1'] = (_) =>
          throw http.ClientException('offline');
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);
      expect(find.text('Mất kết nối'), findsOneWidget);

      FakeApi.overrides.remove('GET /customers/1');
      await tester.tap(find.text('Thử lại'));
      await _settle(tester);
      expect(find.text('Quán cơm Út Mười'), findsWidgets);
      await unmountApp(tester);
    });
  });

  group('thu nợ E03', () {
    testWidgets('gửi amount kèm Idempotency-Key, báo nợ còn lại', (
      tester,
    ) async {
      String? key;
      FakeApi.overrides['POST /customers/1/collections'] = (req) {
        key = req.headers['Idempotency-Key'];
        return _json(FakeApi.fixture('POST/customers/1/collections'), 201);
      };
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/khach/1/thu-no', routes: _routes);
      await _settle(tester);

      await tester.enterText(_amountField, '1000000');
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);

      expect(FakeApi.bodies['POST /customers/1/collections'], {
        'amount': 1000000,
        'payment_method': 'cash',
      });
      expect(key, matches(RegExp(r'^[0-9a-f-]{36}$')));
      // Hộp "Đã ghi lần thu" mở để thêm ảnh thanh toán; đóng thì báo nợ còn lại.
      expect(find.text('Đã ghi lần thu'), findsOneWidget);
      await tester.tap(find.byKey(const Key('collected-close')));
      await _settle(tester);
      expect(find.text('Đã thu nợ, nợ còn 3.060.000đ'), findsOneWidget);
      expect(_path(router), '/khach/1');
      expect(FakeApi.calls, contains('GET /me'));
      // Sổ nợ (hai màn chồng nhau dùng chung) và danh sách khách phía sau cùng tải lại.
      expect(_count('GET /customers/1'), 2);
      expect(_count('GET /customers?filter=owing'), 2);
      await unmountApp(tester);
    });

    testWidgets('ghi chú: gửi kèm lần thu, đã bỏ khoảng trắng hai đầu', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1/thu-no', routes: _routes);
      await _settle(tester);

      await tester.enterText(_amountField, '1000000');
      await tester.enterText(_noteField, ' Anh Tư trả giùm ');
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);

      expect(FakeApi.bodies['POST /customers/1/collections'], {
        'amount': 1000000,
        'payment_method': 'cash',
        'note': 'Anh Tư trả giùm',
      });
      await unmountApp(tester);
    });

    testWidgets('sửa lần thu: đổi ghi chú thì gửi, xóa trống thì gửi trống', (
      tester,
    ) async {
      FakeApi.overrides['GET /customers/1'] = (_) {
        final body = FakeApi.fixture('GET/customers/1');
        for (final e in (body['ledger'] as List).cast<Map<String, dynamic>>()) {
          final c = e['collection'];
          if (c is Map<String, dynamic> && c['id'] == 3) {
            e['note'] = c['note'] = 'Anh Tư trả giùm';
          }
        }
        return _json(body, 200);
      };
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);
      expect(find.textContaining('Anh Tư trả giùm'), findsOneWidget);

      for (final note in ['Chị Năm trả', '']) {
        await tester.tap(find.text('Sửa'));
        await _settle(tester);
        expect(
          tester.widget<TextField>(_noteField).controller!.text,
          'Anh Tư trả giùm',
        );
        await tester.enterText(_noteField, note);
        await tester.tap(find.text('Lưu thay đổi'));
        await _settle(tester);
        expect(FakeApi.bodies['PUT /collections/3'], {
          'amount': 500000,
          'payment_method': 'cash',
          'note': note,
        });
      }
      await unmountApp(tester);
    });

    testWidgets(
      'thương lái thu và điều chỉnh trên CRM: chỉ xem, không sửa, đảo',
      (tester) async {
        FakeApi.overrides['GET /customers/1'] = (_) {
          final body = FakeApi.fixture('GET/customers/1');
          body['ledger'] = [
            {
              'id': 902,
              'type': 'adjustment',
              'label': 'Điều chỉnh nợ',
              'amount': -400000,
              'balance_after': 17000000,
              'occurred_at': '2026-12-08T16:10:00+07:00',
              'in_open_shift': false,
              'note': 'Bớt tiền hàng dập',
              'user': 'Cô Sáu',
              'sale': null,
              'collection': null,
            },
            {
              'id': 901,
              'type': 'collection',
              'label': 'Thu nợ',
              'amount': -1000000,
              'balance_after': 17400000,
              'occurred_at': '2026-12-08T16:00:00+07:00',
              'in_open_shift': false,
              'note': null,
              'user': 'Cô Sáu',
              'sale': null,
              'collection': {
                'id': 77,
                'code': 'TL-A1-081226-001',
                'customer_id': 1,
                'shift_id': null,
                'sale_id': null,
                'amount': 1000000,
                'payment_method': 'transfer',
                'collected_by': 'Cô Sáu',
                'created_at': '2026-12-08T16:00:00+07:00',
                'is_reversed': false,
                'by_wholesaler': true,
                'can_edit': false,
                'can_reverse': false,
              },
            },
          ];
          return _json(body, 200);
        };

        for (final size in [phoneSize, tabletSize]) {
          setScreenSize(tester, size);
          await pumpApp(tester, '/khach/1', routes: _routes);
          await _settle(tester);

          expect(find.text('Điều chỉnh nợ'), findsOneWidget);
          expect(
            find.textContaining(
              'Cô Sáu (thương lái) giảm nợ, Bớt tiền hàng dập',
            ),
            findsOneWidget,
          );
          expect(
            find.textContaining(
              'TL-A1-081226-001, Cô Sáu (thương lái) thu chuyển khoản',
            ),
            findsOneWidget,
          );
          expect(find.text('Sửa'), findsNothing);
          expect(find.text('Đảo'), findsNothing);
          await unmountApp(tester);
        }
      },
    );

    testWidgets('mất mạng: lần thu ghi trên máy, có mạng lại tự gửi đúng mã cũ', (
      tester,
    ) async {
      final keys = <String?>[];
      var offline = true;
      FakeApi.overrides['POST /customers/1/collections'] = (req) {
        keys.add(req.headers['Idempotency-Key']);
        if (offline) throw http.ClientException('offline');
        return _json(FakeApi.fixture('POST/customers/1/collections'), 201);
      };
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/1/thu-no', routes: _routes);
      await _settle(tester);

      await tester.enterText(_amountField, '1000000');
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);
      // Không bắt bấm lại: lần thu nằm trên máy, nợ tính trên máy.
      expect(
        find.text(
          'Mất mạng: đã ghi lần thu trên máy, có mạng app tự gửi. Nợ còn 3.060.000đ',
        ),
        findsOneWidget,
      );
      final op = FakeApi.container.read(outboxProvider).single;
      expect(op.status, OutboxStatus.pending);
      expect(keys.toSet(), {op.id});

      // Có mạng lại: gửi đúng mã cũ, máy chủ không ghi hai lần.
      offline = false;
      // Máy dò lại mạng mỗi 15 giây; gọi được thì gửi bù ngay.
      final tries = keys.length;
      await tester.pump(const Duration(seconds: 16));
      await _settle(tester);
      expect(keys.length, greaterThan(tries));
      expect(keys.toSet(), {op.id});
      expect(
        FakeApi.container.read(outboxProvider).single.status,
        OutboxStatus.sent,
      );
      await unmountApp(tester);
    });

    testWidgets('COLLECTION_EXCEEDS_DEBT: báo dưới ô, nhận nợ mới', (
      tester,
    ) async {
      FakeApi.overrides['POST /customers/1/collections'] = (_) => _json({
        'message': 'Không thu quá số nợ hiện tại.',
        'code': 'COLLECTION_EXCEEDS_DEBT',
        'meta': {'debt_balance': 300000},
      }, 422);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1/thu-no', routes: _routes);
      await _settle(tester);

      await tester.enterText(_amountField, '1000000');
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);

      expect(find.text('Không thu quá số nợ hiện tại.'), findsOneWidget);
      expect(find.text('Thu hết 300.000đ'), findsOneWidget);
      expect(find.text('Thu nợ'), findsWidgets);
      await unmountApp(tester);
    });

    testWidgets('không cho thu quá nợ đang hiện, không gửi lệnh', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1/thu-no', routes: _routes);
      await _settle(tester);

      await tester.enterText(_amountField, '5000000');
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);

      expect(
        find.text('Không thu quá số nợ hiện tại (4.060.000đ)'),
        findsOneWidget,
      );
      expect(FakeApi.bodies['POST /customers/1/collections'], isNull);
      await unmountApp(tester);
    });

    testWidgets('thu nợ bằng chuyển khoản gửi payment_method transfer', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1/thu-no', routes: _routes);
      await _settle(tester);

      // Mặc định tiền mặt; phụ đề không còn ghi "chỉ nhận tiền mặt".
      expect(find.text('Hình thức trả'), findsOneWidget);
      expect(find.textContaining('chỉ nhận tiền mặt'), findsNothing);
      await tester.tap(find.text('Chuyển khoản'));
      await _settle(tester);
      await tester.enterText(_amountField, '1000000');
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);

      expect(FakeApi.bodies['POST /customers/1/collections'], {
        'amount': 1000000,
        'payment_method': 'transfer',
      });
      await unmountApp(tester);
    });

    /// Trạng thái tiền về của lần thu 9 (`GET /collections/9/transfer`).
    void answerTransfer(String status, {int received = 0}) =>
        FakeApi.overrides['GET /collections/9/transfer'] = (_) => _json({
          'data': {
            'code': 'TN-A1-081226-002',
            'status': status,
            'expected_amount': 1000000,
            'received_amount': received,
            'remaining_amount': received >= 1000000 ? 0 : 1000000 - received,
            'received_at': received > 0 ? '2026-12-08T15:42:00+07:00' : null,
            'gateway': received > 0 ? 'VPBank' : null,
            'transfers_count': received > 0 ? 1 : 0,
          },
        }, 200);

    testWidgets(
      'thu nợ chuyển khoản: lưu xong hiện mã QR có mã thu nợ thật, tiền về thì báo đã nhận',
      (tester) async {
        FakeApi.overrides['POST /customers/1/collections'] = (_) {
          final body = FakeApi.fixture('POST/customers/1/collections');
          (body['data'] as Map<String, dynamic>)
            ..['id'] = 9
            ..['amount'] = 1000000
            ..['payment_method'] = 'transfer';
          return _json(body, 201);
        };
        answerTransfer('waiting');
        setScreenSize(tester, phoneSize);
        await pumpApp(tester, '/khach/1/thu-no', routes: _routes);
        await _settle(tester);

        await tester.tap(find.text('Chuyển khoản'));
        await _settle(tester);
        // Lần thu chưa có mã nên chưa có mã QR, chỉ nhắc.
        expect(find.byKey(const Key('transfer-qr')), findsNothing);
        expect(
          find.text(
            'Bấm Lưu lần thu, app hiện mã QR có mã thu nợ cho khách quét. Tiền về tài khoản vựa là app báo ngay.',
          ),
          findsOneWidget,
        );
        await tester.enterText(_amountField, '1000000');
        await _settle(tester);
        await tester.tap(find.text('Lưu lần thu'));
        await _settle(tester);
        expect(FakeApi.bodies['POST /customers/1/collections'], {
          'amount': 1000000,
          'payment_method': 'transfer',
        });

        // Hộp mã QR với mã thật của lần thu.
        expect(find.text('Đã ghi lần thu'), findsOneWidget);
        expect(find.text('TN-A1-081226-002, Quán cơm Út Mười'), findsOneWidget);
        expect(
          tester
              .widget<Text>(find.byKey(const Key('transfer-qr-content')))
              .data,
          'TN-A1-081226-002',
        );
        final image = tester.widget<Image>(
          find.descendant(
            of: find.byKey(const Key('transfer-qr-image')),
            matching: find.byType(Image),
          ),
        );
        expect(Uri.parse((image.image as NetworkImage).url).queryParameters, {
          'acc': '0071000123456',
          'bank': '970436',
          'amount': '1000000',
          'des': 'TN-A1-081226-002',
          'template': 'qronly',
        });
        expect(FakeApi.calls, contains('GET /collections/9/transfer'));
        expect(find.text('Đóng'), findsOneWidget);

        answerTransfer('received', received: 1000000);
        await tester.pump(TransferWatch.interval);
        await _settle(tester);
        expect(find.byKey(const Key('transfer-received')), findsOneWidget);
        expect(find.text('VPBank lúc 15:42'), findsOneWidget);
        await tester.tap(find.text('Xong'));
        await _settle(tester);
        expect(find.text('Đã ghi lần thu'), findsNothing);
        expect(find.textContaining('Đã thu nợ, nợ còn'), findsOneWidget);
        await unmountApp(tester);
      },
    );

    testWidgets('thu nợ tiền mặt thì không có hộp mã QR', (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1/thu-no', routes: _routes);
      await _settle(tester);
      expect(find.byKey(const Key('transfer-qr-hint')), findsNothing);
      await tester.enterText(_amountField, '1000000');
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);
      expect(find.byKey(const Key('transfer-qr')), findsNothing);
      // Hộp "Đã ghi lần thu" mở để thêm ảnh thanh toán; đóng thì báo nợ còn lại.
      expect(find.text('Đã ghi lần thu'), findsOneWidget);
      await tester.tap(find.byKey(const Key('collected-close')));
      await _settle(tester);
      expect(find.textContaining('Đã thu nợ, nợ còn'), findsOneWidget);
      expect(FakeApi.calls.where((c) => c.endsWith('/transfer')), isEmpty);
      await unmountApp(tester);
    });

    testWidgets('sửa lần thu chuyển khoản: mở lại được mã QR của lần thu', (
      tester,
    ) async {
      FakeApi.overrides['GET /customers/1'] = (_) {
        final body = FakeApi.fixture('GET/customers/1');
        for (final e in (body['ledger'] as List).cast<Map<String, dynamic>>()) {
          final c = e['collection'];
          if (c is Map<String, dynamic> && c['id'] == 3) {
            c['payment_method'] = 'transfer';
            c['code'] = 'TN-A1-081226-001';
          }
        }
        return _json(body, 200);
      };
      FakeApi.overrides['GET /collections/3/transfer'] = (_) => _json({
        'data': {
          'code': 'TN-A1-081226-001',
          'status': 'waiting',
          'expected_amount': 500000,
          'received_amount': 0,
          'remaining_amount': 500000,
          'received_at': null,
          'gateway': null,
          'transfers_count': 0,
        },
      }, 200);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Sửa'));
      await _settle(tester);
      expect(find.text('Sửa lần thu'), findsOneWidget);
      // Sửa thì không nhắc lưu để có mã QR, mà cho mở lại mã QR của lần thu.
      expect(find.byKey(const Key('transfer-qr-hint')), findsNothing);
      await tester.ensureVisible(find.byKey(const Key('collect-show-qr')));
      await tester.tap(find.byKey(const Key('collect-show-qr')));
      await _settle(tester);
      expect(
        tester.widget<Text>(find.byKey(const Key('transfer-qr-content'))).data,
        'TN-A1-081226-001',
      );
      expect(FakeApi.calls, contains('GET /collections/3/transfer'));
      await unmountApp(tester);
    });

    testWidgets('sổ nợ ghi mã thu nợ và hình thức của từng lần thu', (
      tester,
    ) async {
      FakeApi.overrides['GET /customers/1'] = (_) {
        final body = FakeApi.fixture('GET/customers/1');
        for (final e in (body['ledger'] as List).cast<Map<String, dynamic>>()) {
          final c = e['collection'];
          if (c is! Map<String, dynamic>) continue;
          switch (c['id']) {
            case 3:
              c['code'] = 'TN-A1-081226-001';
              c['payment_method'] = 'transfer';
            case 2:
              c['code'] = 'TN-A1-071226-001';
          }
        }
        return _json(body, 200);
      };
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      expect(
        find.text('TN-A1-081226-001, Nguyễn Văn Hùng thu chuyển khoản'),
        findsOneWidget,
      );
      expect(
        find.text('TN-A1-071226-001, Trần Thị Mai thu tiền mặt'),
        findsOneWidget,
      );
      expect(
        find.text(
          'Trần Thị Mai đảo lần thu TN-A1-071226-001 lúc 11:05, Ghi nhầm khách',
        ),
        findsOneWidget,
      );
      // Lần thu cũ chưa có mã (máy chủ cũ) thì như trước.
      expect(find.text('Nguyễn Văn Hùng thu tiền mặt'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('sửa lần thu chuyển khoản: hộp mở sẵn Chuyển khoản', (
      tester,
    ) async {
      FakeApi.overrides['GET /customers/1'] = (_) {
        final body = FakeApi.fixture('GET/customers/1');
        for (final e in (body['ledger'] as List).cast<Map<String, dynamic>>()) {
          final c = e['collection'];
          if (c is Map<String, dynamic> && c['id'] == 3) {
            c['payment_method'] = 'transfer';
          }
        }
        return _json(body, 200);
      };
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Sửa'));
      await _settle(tester);
      await tester.enterText(_amountField, '600000');
      await tester.tap(find.text('Lưu thay đổi'));
      await _settle(tester);

      expect(FakeApi.bodies['PUT /collections/3'], {
        'amount': 600000,
        'payment_method': 'transfer',
      });
      await unmountApp(tester);
    });

    testWidgets('sửa lần thu trong ca: PUT /collections/3', (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Sửa'));
      await _settle(tester);
      expect(find.text('Sửa lần thu'), findsOneWidget);
      expect(find.text('500.000'), findsOneWidget);
      expect(find.text('Nợ trước lần thu này'), findsOneWidget);

      await tester.enterText(_amountField, '600000');
      await tester.tap(find.text('Lưu thay đổi'));
      await _settle(tester);

      // Lần thu cũ là tiền mặt: gửi lại đúng hình thức đó.
      expect(FakeApi.bodies['PUT /collections/3'], {
        'amount': 600000,
        'payment_method': 'cash',
      });
      expect(find.text('Đã sửa lần thu, nợ còn 3.960.000đ'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('hộp sửa có nút Đảo lần thu này, mở hộp đảo', (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Sửa'));
      await _settle(tester);
      await tester.tap(find.text('Đảo lần thu này'));
      await _settle(tester);

      expect(find.text('Sửa lần thu'), findsNothing);
      expect(find.text('Đảo lần thu nợ ngày 08/12?'), findsOneWidget);
      await tester.enterText(_field(0), 'Thu nhầm khách');
      await tester.tap(find.text('Đảo thu nợ').last);
      await _settle(tester);
      expect(FakeApi.bodies['POST /collections/3/reverse'], {
        'reason': 'Thu nhầm khách',
      });
      await unmountApp(tester);
    });

    testWidgets('sửa lần thu của ca đã chốt: báo COLLECTION_SHIFT_CLOSED', (
      tester,
    ) async {
      FakeApi.overrides['PUT /collections/3'] = (_) => _json({
        'message': 'Lần thu này thuộc ca đã chốt nên không sửa được, chỉ đảo.',
        'code': 'COLLECTION_SHIFT_CLOSED',
      }, 409);
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/khach/1', routes: _routes);
      await _settle(tester);

      await tester.tap(find.text('Sửa'));
      await _settle(tester);
      await tester.tap(find.text('Lưu thay đổi'));
      await _settle(tester);

      expect(
        find.text('Lần thu này thuộc ca đã chốt nên không sửa được, chỉ đảo.'),
        findsOneWidget,
      );
      // 409: tải lại sổ phía sau.
      expect(FakeApi.calls.where((c) => c == 'GET /customers/1').length, 2);
      await unmountApp(tester);
    });
  });

  group('đảo thu nợ E04', () {
    testWidgets('?thu=1: bắt buộc lý do, gửi reason', (tester) async {
      setScreenSize(tester, tabletSize);
      final router = await pumpApp(
        tester,
        '/khach/1/dao-thu-no?thu=1',
        routes: _routes,
      );
      await _settle(tester);

      expect(find.text('Đảo lần thu nợ ngày 06/12?'), findsOneWidget);
      expect(find.textContaining('thuộc ca đã chốt'), findsOneWidget);

      await tester.tap(find.text('Đảo thu nợ').last);
      await _settle(tester);
      expect(find.text('Nhập lý do đảo để lưu lịch sử'), findsOneWidget);
      expect(FakeApi.bodies['POST /collections/1/reverse'], isNull);

      await tester.enterText(_field(0), 'Ghi nhầm khách');
      await tester.tap(find.text('Đảo thu nợ').last);
      await _settle(tester);

      expect(FakeApi.bodies['POST /collections/1/reverse'], {
        'reason': 'Ghi nhầm khách',
      });
      expect(
        find.text('Đã đảo lần thu ngày 06/12, nợ là 4.560.000đ'),
        findsOneWidget,
      );
      expect(_path(router), '/khach/1');
      await unmountApp(tester);
    });

    testWidgets('không có tham số: lấy lần thu gần nhất còn đảo được', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1/dao-thu-no', routes: _routes);
      await _settle(tester);

      expect(find.text('Đảo lần thu nợ ngày 08/12?'), findsOneWidget);
      await tester.enterText(_field(0), 'Ghi nhầm khách');
      await tester.tap(find.text('Đảo thu nợ').last);
      await _settle(tester);
      expect(FakeApi.bodies['POST /collections/3/reverse'], {
        'reason': 'Ghi nhầm khách',
      });
      await unmountApp(tester);
    });

    testWidgets('COLLECTION_REVERSED: báo trong hộp, tải lại sổ', (
      tester,
    ) async {
      FakeApi.overrides['POST /collections/1/reverse'] = (_) => _json({
        'message': 'Lần thu này đã được đảo rồi.',
        'code': 'COLLECTION_REVERSED',
      }, 409);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1/dao-thu-no?thu=1', routes: _routes);
      await _settle(tester);

      await tester.enterText(_field(0), 'Ghi lại');
      await tester.tap(find.text('Đảo thu nợ').last);
      await _settle(tester);

      expect(find.text('Lần thu này đã được đảo rồi.'), findsOneWidget);
      // Hai màn sổ nợ chồng nhau dùng chung một sổ: tải lần đầu, rồi tải lại sau lỗi 409.
      expect(_count('GET /customers/1'), 2);
      await unmountApp(tester);
    });

    testWidgets('lần thu đã đảo hoặc khách chưa thu: báo rồi về sổ nợ', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      var router = await pumpApp(
        tester,
        '/khach/1/dao-thu-no?thu=2',
        routes: _routes,
      );
      await _settle(tester);
      expect(find.text('Lần thu này đã được đảo rồi'), findsOneWidget);
      expect(_path(router), '/khach/1');
      await unmountApp(tester);

      router = await pumpApp(tester, '/khach/3/dao-thu-no', routes: _routes);
      await _settle(tester);
      expect(
        find.text('Khách này không có lần thu nào cần đảo'),
        findsOneWidget,
      );
      expect(_path(router), '/khach/3');
      await unmountApp(tester);
    });
  });
}
