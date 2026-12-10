import 'dart:convert';

import 'package:app_sap/features/shift/routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../smoke_paths/shift.dart';
import '../support/test_app.dart';

final _routes = <RouteBase>[
  ...shiftRoutes,
  GoRoute(path: '/them', builder: (_, _) => const Text('Màn Thêm')),
  GoRoute(path: '/nhan-hang', builder: (_, _) => const Text('Màn Nhận hàng')),
];

/// Danh sách thẻ lô của màn đếm (ô nhập nào cũng có Scrollable riêng).
final _listScroll = find
    .descendant(of: find.byType(ListView), matching: find.byType(Scrollable))
    .first;

/// Chữ [text] trong hộp xác nhận chốt ca (màn đếm phía sau có cùng các dòng tiền).
Finder _inDialog(String text) =>
    find.descendant(of: find.byType(Dialog), matching: find.text(text));

http.Response _json(Object body, int status) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

const _closeKey = 'POST /shifts/current/close';

/// Ghi lại header `Idempotency-Key` của các lần chốt ca, trả lời bằng [reply].
List<String?> _captureClose(http.Response Function() reply) {
  final keys = <String?>[];
  FakeApi.overrides[_closeKey] = (req) {
    keys.add(req.headers['Idempotency-Key']);
    return reply();
  };
  return keys;
}

http.Response _closed() =>
    _json(FakeApi.fixture('POST/shifts/current/close'), 200);

/// `GET /shifts` trả hai trang: trang đầu 20 ca (07/12 lùi về 18/11), trang sau 3 ca cũ hơn
/// (17/11 tới 15/11). [failPage2] trả về true thì trang sau lỗi 500.
void _pagedShifts({bool Function()? failPage2}) {
  final first =
      (FakeApi.fixture('GET/shifts')['data'] as List).first
          as Map<String, dynamic>;
  String two(int v) => v.toString().padLeft(2, '0');
  Map<String, dynamic> row(int n) {
    final day = DateTime(2026, 12, 7 - n);
    return {
      ...first,
      'id': 100 - n,
      'work_date': '${day.year}-${two(day.month)}-${two(day.day)}',
      'label': 'Ca ngày ${two(day.day)}/${two(day.month)}',
    };
  }

  FakeApi.overrides['GET /shifts'] = (req) {
    final page = int.parse(req.url.queryParameters['page'] ?? '1');
    if (page == 2 && (failPage2?.call() ?? false)) {
      return _json({
        'message': 'Máy chủ đang bận',
        'code': 'SERVER_ERROR',
      }, 500);
    }
    return _json({
      'data': [
        for (var n = (page - 1) * 20; n < (page == 1 ? 20 : 23); n++) row(n),
      ],
      'meta': {
        'current_page': page,
        'last_page': 2,
        'per_page': 20,
        'total': 23,
      },
    }, 200);
  };
}

int _page2Calls() =>
    FakeApi.calls.where((c) => c == 'GET /shifts?page=2').length;

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

/// Chờ thanh thông báo tự ẩn (4 giây rồi trượt xuống) để bấm được nút ở chân màn.
Future<void> _waitToast(WidgetTester tester) async {
  await tester.pump(const Duration(seconds: 5));
  await tester.pump(const Duration(seconds: 1));
}

/// Bấm "Chốt ca" ở chân màn đếm tồn rồi "Chốt ca" trong hộp xác nhận.
Future<void> _closeAndConfirm(WidgetTester tester) async {
  await tester.tap(find.text('Chốt ca').last);
  await _settle(tester);
  expect(find.text('Chốt ca ngày 08/12?'), findsOneWidget);
  await tester.tap(find.text('Chốt ca').last);
  await _settle(tester);
}

List<Map<String, dynamic>> _sentLines() =>
    ((FakeApi.bodies[_closeKey]! as Map)['lines'] as List)
        .cast<Map<String, dynamic>>();

void main() {
  setUpAppTests();

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
    ('tablet hẹp', narrowTabletSize),
  ]) {
    for (final path in shiftSmokePaths) {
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

  testWidgets('F01: ca đang mở, số liệu và các ca trước lấy từ API', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca', routes: _routes);

    expect(FakeApi.calls, containsAll(['GET /shifts/current']));
    expect(find.text('Ca ngày 08/12'), findsOneWidget);
    expect(find.text('6 đơn'), findsOneWidget);
    expect(find.text('13.069.800đ'), findsOneWidget);
    expect(find.text('gồm 2.296.000đ ghi nợ'), findsOneWidget);
    expect(find.text('11.273.800đ'), findsOneWidget);
    expect(find.text('gồm 500.000đ thu nợ'), findsOneWidget);
    expect(find.text('1.368.000đ'), findsOneWidget);
    expect(
      find.textContaining('Lợi nhuận chưa tính 2 lô chưa có giá báo'),
      findsOneWidget,
    );
    expect(find.textContaining('sau khi chốt ca 07/12'), findsOneWidget);

    await tester.scrollUntilVisible(find.text('Ca 05/12'), 200);
    expect(find.text('Ca 07/12'), findsOneWidget);
    expect(find.text('2 đơn, hao hụt 6 kg'), findsOneWidget);
    expect(find.text('Chốt 08/12 06:12, Nguyễn Văn Hùng'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets(
    'ca trước hụt cả kg lẫn bó: hiện riêng từng đơn vị, không cộng gộp',
    (tester) async {
      FakeApi.overrides['GET /shifts'] = (_) {
        final body = FakeApi.fixture('GET/shifts');
        final first = (body['data'] as List).first as Map<String, dynamic>;
        first['shrink_qty'] = 6;
        first['shrink_by_unit'] = [
          {'unit': 'bó', 'qty': 2},
          {'unit': 'kg', 'qty': 4},
        ];
        return _json(body, 200);
      };
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ca', routes: _routes);

      await tester.scrollUntilVisible(find.text('Ca 05/12'), 200);
      expect(find.text('2 đơn, hao hụt 4 kg, 2 bó'), findsOneWidget);
      expect(find.text('2 đơn, hao hụt 0 kg'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets('ca trước: chờ đầu mối xác nhận và đã xác nhận có chênh lệch', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca', routes: _routes);

    await tester.scrollUntilVisible(find.text('Ca 05/12'), 200);
    // Ca 07/12 đã chốt, đầu mối chưa nhận tiền.
    expect(find.text('Chờ xác nhận'), findsOneWidget);
    expect(find.text('Tiền nộp về đầu mối 4.800.000đ'), findsOneWidget);
    // Ca 05/12 phải nộp 2.320.000đ, đầu mối nhận 2.300.000đ.
    await tester.scrollUntilVisible(
      find.text('Ghi chú của đầu mối: Sạp giữ lại tiền xe'),
      200,
    );
    expect(find.text('Đã xác nhận'), findsOneWidget);
    expect(
      find.text('Đầu mối đã nhận 2.300.000đ, thiếu 20.000đ'),
      findsOneWidget,
    );
    await unmountApp(tester);
  });

  testWidgets('máy chủ cũ chưa trả phần xác nhận: ca trước vẫn ghi Đã chốt', (
    tester,
  ) async {
    FakeApi.overrides['GET /shifts'] = (_) {
      final body = FakeApi.fixture('GET/shifts');
      for (final row in (body['data'] as List).cast<Map<String, dynamic>>()) {
        row.removeWhere(
          (key, _) =>
              key.startsWith('confirm') ||
              key == 'due_amount' ||
              key == 'received_amount',
        );
      }
      return _json(body, 200);
    };
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca', routes: _routes);

    await tester.scrollUntilVisible(find.text('Ca 05/12'), 200);
    expect(find.text('Đã chốt'), findsNWidgets(2));
    expect(find.textContaining('Tiền nộp về đầu mối'), findsNothing);
    expect(find.textContaining('Đầu mối đã nhận'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('tablet: cột Tiền nộp của bảng ca trước', (tester) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/ca', routes: _routes);

    expect(find.text('Tiền nộp'), findsOneWidget);
    expect(find.text('Chờ xác nhận'), findsOneWidget);
    expect(find.text('Đã xác nhận'), findsOneWidget);
    // Ca chờ xác nhận ghi tiền phải nộp, ca đã xác nhận ghi tiền thực nhận.
    expect(find.text('4.800.000đ'), findsOneWidget);
    expect(find.text('2.300.000đ'), findsOneWidget);
    expect(find.text('thiếu 20.000đ'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('các ca trước: cuộn tới cuối thì tải trang sau', (tester) async {
    _pagedShifts();
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca', routes: _routes);

    // Mở màn chỉ gọi trang đầu, cỡ trang do máy chủ định.
    expect(FakeApi.calls, contains('GET /shifts'));
    expect(_page2Calls(), 0);
    expect(find.text('Ca 15/11'), findsNothing);

    // Cuộn tới ca cuối của trang đầu.
    await tester.scrollUntilVisible(find.text('Ca 18/11'), 300);
    await _settle(tester);
    expect(_page2Calls(), 1);
    // Trang sau nối vào dưới, danh sách không nhảy về đầu.
    expect(find.text('Ca 18/11').hitTestable(), findsOneWidget);

    await tester.scrollUntilVisible(find.text('Ca 15/11'), 300);
    await _settle(tester);
    expect(find.text('Ca 17/11'), findsOneWidget);
    expect(find.text('Ca 15/11').hitTestable(), findsOneWidget);
    // Hết trang: không gọi thêm.
    expect(
      FakeApi.calls.where((c) => c.startsWith('GET /shifts?page=')),
      hasLength(1),
    );
    await unmountApp(tester);
  });

  testWidgets(
    'các ca trước: trang sau lỗi thì hiện Thử lại, không tự gọi lại',
    (tester) async {
      var fail = true;
      _pagedShifts(failPage2: () => fail);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ca', routes: _routes);

      await tester.scrollUntilVisible(find.text('Ca 18/11'), 300);
      await _settle(tester);
      expect(_page2Calls(), 1);
      await tester.scrollUntilVisible(find.text('Thử lại'), 300);
      await _settle(tester);
      expect(
        find.text('Máy chủ đang lỗi. Thử lại sau ít phút.'),
        findsOneWidget,
      );
      expect(find.text('Ca 17/11'), findsNothing);

      // Cuộn lên rồi lại xuống cuối: chờ người dùng bấm, không tự gọi lại.
      await tester.drag(find.byType(Scrollable), const Offset(0, 300));
      await _settle(tester);
      await tester.drag(find.byType(Scrollable), const Offset(0, -300));
      await _settle(tester);
      expect(_page2Calls(), 1);

      fail = false;
      await tester.tap(find.text('Thử lại'));
      await _settle(tester);
      expect(_page2Calls(), 2);
      expect(find.text('Thử lại'), findsNothing);
      await tester.scrollUntilVisible(find.text('Ca 15/11'), 300);
      expect(find.text('Ca 17/11'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'F02 điện thoại: đầu màn đếm có tổng doanh thu, tiền đơn mới, tiền thu nợ',
    (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ca/chot', routes: _routes);
      await _settle(tester);

      // Tổng doanh thu là số nộp về đầu mối: tiền đơn mới cộng tiền thu nợ.
      expect(find.text('Tổng doanh thu'), findsOneWidget);
      expect(find.text('11.273.800đ'), findsOneWidget);
      expect(find.text('Tiền đơn mới'), findsOneWidget);
      expect(find.text('10.773.800đ'), findsOneWidget);
      expect(find.text('Tiền thu nợ'), findsOneWidget);
      expect(find.text('500.000đ'), findsOneWidget);
      expect(find.text('Trả lại khách'), findsNothing);
      // Cùng tổng đó tách theo hình thức trả.
      expect(find.text('Thu tiền mặt'), findsOneWidget);
      expect(find.text('9.273.800đ'), findsOneWidget);
      expect(find.text('Thu chuyển khoản'), findsOneWidget);
      expect(find.text('2.000.000đ'), findsOneWidget);
      // Các số tiền nằm trên các thẻ lô.
      expect(
        tester.getTopLeft(find.text('Tiền thu nợ')).dy,
        lessThan(tester.getTopLeft(find.textContaining('Vẫn bán hàng')).dy),
      );
      await unmountApp(tester);
    },
  );

  testWidgets('F02 tablet: các ô tiền ở đầu màn đếm', (tester) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/ca/chot', routes: _routes);
    await _settle(tester);

    expect(find.text('Tổng doanh thu'), findsOneWidget);
    expect(find.text('11.273.800đ'), findsOneWidget);
    expect(find.text('nộp về đầu mối sau khi chốt'), findsOneWidget);
    expect(find.text('Tiền đơn mới'), findsOneWidget);
    expect(find.text('10.773.800đ'), findsOneWidget);
    expect(find.text('Tiền thu nợ'), findsOneWidget);
    expect(find.text('500.000đ'), findsOneWidget);
    expect(find.text('Thu tiền mặt'), findsOneWidget);
    expect(find.text('9.273.800đ'), findsOneWidget);
    expect(find.text('Thu chuyển khoản'), findsOneWidget);
    expect(find.text('2.000.000đ'), findsOneWidget);
    // Năm ô cùng một hàng.
    expect(
      tester.getTopLeft(find.text('Thu chuyển khoản')).dy,
      tester.getTopLeft(find.text('Tổng doanh thu')).dy,
    );
    await unmountApp(tester);
  });

  testWidgets('F03: hộp xác nhận chốt ca ghi tổng doanh thu và hai khoản', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca/chot/xac-nhan', routes: _routes);
    await _settle(tester);

    // Tách theo nguồn tiền, giống cách đầu mối đối chiếu trên CRM.
    expect(_inDialog('Tổng doanh thu'), findsOneWidget);
    expect(_inDialog('11.273.800đ'), findsOneWidget);
    expect(_inDialog('Tiền đơn mới'), findsOneWidget);
    expect(_inDialog('10.773.800đ'), findsOneWidget);
    expect(_inDialog('Tiền thu nợ'), findsOneWidget);
    expect(_inDialog('500.000đ'), findsOneWidget);
    expect(_inDialog('Trả lại khách'), findsNothing);
    expect(_inDialog('Thu tiền mặt'), findsOneWidget);
    expect(_inDialog('9.273.800đ'), findsOneWidget);
    expect(_inDialog('Thu chuyển khoản'), findsOneWidget);
    expect(_inDialog('2.000.000đ'), findsOneWidget);
    // Không còn dòng doanh thu gồm ghi nợ, để khỏi lẫn với tổng doanh thu.
    expect(_inDialog('Doanh thu'), findsNothing);
    expect(_inDialog('Tiền nộp về đầu mối'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('F03: ca có trả tiền lại khách thì ghi thêm dòng trừ', (
    tester,
  ) async {
    FakeApi.overrides['GET /shifts/current/count-sheet'] = (_) {
      final sheet = FakeApi.fixture('GET/shifts/current/count-sheet');
      (sheet['stats'] as Map<String, dynamic>).addAll({
        'collected': 11173800,
        'cash_refunded': 100000,
        // Tiền trả lại khách là tiền mặt.
        'cash_collected': 9173800,
      });
      return _json(sheet, 200);
    };
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca/chot/xac-nhan', routes: _routes);
    await _settle(tester);

    // Cả ở đầu màn đếm lẫn trong hộp xác nhận.
    expect(find.text('Trả lại khách'), findsNWidgets(2));
    expect(_inDialog('Trả lại khách'), findsOneWidget);
    expect(_inDialog('trừ 100.000đ'), findsOneWidget);
    expect(_inDialog('11.173.800đ'), findsOneWidget);
    expect(_inDialog('9.173.800đ'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('F03: máy chủ cũ chưa tách tiền nộp thì chỉ ghi số tổng', (
    tester,
  ) async {
    FakeApi.overrides['GET /shifts/current/count-sheet'] = (_) {
      final sheet = FakeApi.fixture('GET/shifts/current/count-sheet');
      (sheet['stats'] as Map<String, dynamic>)
        ..remove('sales_paid')
        ..remove('debt_collected')
        ..remove('cash_refunded')
        ..remove('cash_collected')
        ..remove('transfer_collected');
      return _json(sheet, 200);
    };
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca/chot/xac-nhan', routes: _routes);
    await _settle(tester);

    expect(find.text('Tiền đơn mới'), findsNothing);
    expect(find.text('Tiền thu nợ'), findsNothing);
    expect(find.text('Thu tiền mặt'), findsNothing);
    expect(find.text('Thu chuyển khoản'), findsNothing);
    expect(_inDialog('Tổng doanh thu'), findsOneWidget);
    expect(_inDialog('11.273.800đ'), findsOneWidget);
    // Màn đếm phía sau cũng chỉ còn số tổng.
    expect(find.text('Tổng doanh thu'), findsNWidgets(2));
    await unmountApp(tester);
  });

  testWidgets('tablet F01: bảng các ca trước', (tester) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/ca', routes: _routes);

    expect(find.text('Ca 07/12'), findsOneWidget);
    expect(find.text('Ca 05/12'), findsOneWidget);
    expect(find.text('Nguyễn Văn Hùng'), findsNWidgets(2));
    expect(find.text('7.590.000đ'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('F02: bảng đếm lấy từ count-sheet, theo đơn vị gốc của lô', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/ca/chot', routes: _routes);

    expect(find.text('Chốt ca ngày 08/12'), findsOneWidget);
    expect(
      find.textContaining('Hiện 6 trên 12 lô.', findRichText: true),
      findsOneWidget,
    );
    expect(find.text('360 kg'), findsOneWidget);
    // Ba ô tiền ở đầu màn đẩy bảng xuống: cuộn tới nút trước khi bấm.
    await tester.ensureVisible(find.text('Xem thêm 6 lô'));
    await _settle(tester);
    await tester.tap(find.text('Xem thêm 6 lô'));
    await _settle(tester);
    // Hành lá đếm theo bó.
    expect(find.text('166 bó'), findsOneWidget);
    expect(
      find.textContaining('Hiện 12 trên 12 lô.', findRichText: true),
      findsOneWidget,
    );
    await unmountApp(tester);
  });

  testWidgets(
    'F02, F03: chốt ca gửi đủ mọi lô kèm Idempotency-Key và đổi ca trong phiên',
    (tester) async {
      setScreenSize(tester, phoneSize);
      final keys = _captureClose(_closed);
      final router = await pumpApp(tester, '/ca/chot', routes: _routes);

      // Bắp cải nhận 06/12: trên sổ 46 kg, đếm được 42 kg.
      final cabbageField = find.widgetWithText(TextField, '46');
      await tester.scrollUntilVisible(
        cabbageField,
        200,
        scrollable: _listScroll,
      );
      await tester.enterText(cabbageField, '42');
      await _settle(tester);
      expect(find.text('Hao hụt 4 kg'), findsOneWidget);
      expect(find.text('Ghi chú hao hụt'), findsOneWidget);
      // Ô ghi chú là ô trống duy nhất: ô đếm nào cũng điền sẵn số trên sổ.
      await tester.enterText(
        find.byWidgetPredicate(
          (w) => w is TextField && w.controller?.text == '',
        ),
        'Bóc lá ngoài',
      );
      await _settle(tester);

      await _closeAndConfirm(tester);

      expect(keys, hasLength(1));
      expect(keys.single, isNotEmpty);
      final lines = _sentLines();
      expect(lines, hasLength(12));
      final cabbage = lines.firstWhere((l) => l['lot_id'] == 6);
      expect(cabbage['book_qty'], 46);
      expect(cabbage['counted_qty'], 42);
      expect(cabbage['note'], 'Bóc lá ngoài');
      for (final l in lines.where((l) => l['lot_id'] != 6)) {
        expect(l['counted_qty'], l['book_qty']);
        expect(l.containsKey('note'), isFalse);
      }

      // Ca mới (09/12) từ `current` của kết quả chốt ca.
      expect(FakeApi.sessionState.shift!.id, 5);
      expect(FakeApi.sessionState.shift!.workDate, DateTime(2026, 12, 9));
      expect(router.routerDelegate.currentConfiguration.uri.path, '/ca');
      expect(
        find.text(
          'Đã chốt ca 08/12: 6 đơn, doanh thu 13.069.800đ, '
          'hao hụt 4 kg ở 1 lô. Ca 09/12 đã mở.',
        ),
        findsOneWidget,
      );
      await unmountApp(tester);
    },
  );

  testWidgets(
    '409 STOCK_CHANGED: cập nhật số trên sổ, bắt đếm lại lô đó, gửi lại cùng mã',
    (tester) async {
      setScreenSize(tester, phoneSize);
      var changed = true;
      final keys = _captureClose(
        () => changed
            ? _json({
                'message':
                    'Số trên sổ của một số lô đã thay đổi vì có đơn hoặc phiếu mới. '
                    'Hãy đếm lại các lô này.',
                'code': 'STOCK_CHANGED',
                'meta': {
                  'lots': [
                    {
                      'lot_id': 6,
                      'product_name': 'Bắp cải',
                      'book_qty': 36,
                      'seen_book_qty': 46,
                    },
                  ],
                },
              }, 409)
            : _closed(),
      );
      // Bảng đếm tải lại sau lỗi: Bắp cải nhận 06/12 (lô 6) còn 36 kg.
      var sheetLoads = 0;
      FakeApi.overrides['GET /shifts/current/count-sheet'] = (_) {
        final sheet = FakeApi.fixture('GET/shifts/current/count-sheet');
        if (++sheetLoads > 1) {
          for (final l in (sheet['lines'] as List).cast<Map>()) {
            if (l['lot_id'] == 6) l['book_qty'] = 36;
          }
        }
        return _json(sheet, 200);
      };
      await pumpApp(tester, '/ca/chot', routes: _routes);

      await _closeAndConfirm(tester);

      expect(sheetLoads, 2);
      expect(find.textContaining('Hãy đếm lại các lô này.'), findsOneWidget);
      expect(find.textContaining('Số trên sổ của 1 lô đã đổi'), findsOneWidget);
      await tester.scrollUntilVisible(
        find.text('Đếm lại'),
        200,
        scrollable: _listScroll,
      );
      expect(find.text('Đếm lại'), findsOneWidget);
      expect(find.text('Lô nhận 06/12, trên sổ 36 kg'), findsOneWidget);
      expect(FakeApi.sessionState.shift!.id, 4);

      // Chưa đếm lại thì không gửi. Chờ thanh thông báo ẩn để bấm được nút ở chân màn.
      await _waitToast(tester);
      await tester.tap(find.text('Chốt ca').last);
      await _settle(tester);
      expect(
        find.text('Đếm lại lô Bắp cải nhận 06/12: số trên sổ đã đổi.'),
        findsOneWidget,
      );
      expect(keys, hasLength(1));

      // Đếm lại khớp sổ mới rồi chốt: gửi số trên sổ mới, cùng Idempotency-Key.
      changed = false;
      // Ô đếm của lô phải đếm lại đã bị xóa trống.
      final recount = find.byWidgetPredicate(
        (w) => w is TextField && w.controller?.text == '',
      );
      expect(recount, findsOneWidget);
      await tester.enterText(recount.first, '36');
      await _waitToast(tester);
      await _closeAndConfirm(tester);

      expect(keys, hasLength(2));
      expect(keys[1], keys[0]);
      final cabbage = _sentLines().firstWhere((l) => l['lot_id'] == 6);
      expect(cabbage['book_qty'], 36);
      expect(cabbage['counted_qty'], 36);
      expect(FakeApi.sessionState.shift!.id, 5);
      await unmountApp(tester);
    },
  );

  testWidgets('đếm vượt số trên sổ thì báo như COUNT_OUT_OF_RANGE, không gửi', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca/chot', routes: _routes);

    // Cà tím nhận 05/12: trên sổ 80 kg.
    await tester.enterText(find.widgetWithText(TextField, '80').first, '90');
    await _settle(tester);
    expect(find.text('Quá số trên sổ'), findsOneWidget);
    expect(
      find.text(
        'Số đếm phải từ 0 tới 80 kg. Nếu thừa hàng, báo đầu mối điều chỉnh tồn.',
      ),
      findsOneWidget,
    );

    await tester.tap(find.text('Chốt ca').last);
    await _settle(tester);
    expect(
      find.text(
        'Cà tím: số đếm phải từ 0 tới tồn trên sổ (80 kg). '
        'Nếu thừa hàng, báo đầu mối điều chỉnh tồn.',
      ),
      findsOneWidget,
    );
    expect(find.text('Chốt ca ngày 08/12?'), findsNothing);
    expect(FakeApi.calls, isNot(contains(_closeKey)));
    await unmountApp(tester);
  });

  testWidgets('máy chủ báo SHRINK_NOTE_REQUIRED: hiện câu lỗi dưới lô đó', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    _captureClose(
      () => _json({
        'message': 'Su su: lô có hao hụt thì phải ghi chú.',
        'code': 'SHRINK_NOTE_REQUIRED',
        'meta': {'lot_id': 8},
      }, 422),
    );
    await pumpApp(tester, '/ca/chot', routes: _routes);

    await _closeAndConfirm(tester);

    // Một câu ở thông báo, một câu dưới thẻ lô Su su (cuộn tới thẻ đó, các thẻ có ảnh cao hơn).
    await tester.scrollUntilVisible(
      find.text('Lô nhận 07/12, trên sổ 210 kg'),
      200,
      scrollable: _listScroll,
    );
    expect(
      find.text('Su su: lô có hao hụt thì phải ghi chú.'),
      findsNWidgets(2),
    );
    expect(FakeApi.sessionState.shift!.id, 4);
    await unmountApp(tester);
  });

  testWidgets(
    'tablet: rời /ca/chot/xac-nhan sang trang khác không bị kéo lại',
    (tester) async {
      setScreenSize(tester, tabletSize);
      final router = await pumpApp(
        tester,
        '/ca/chot/xac-nhan',
        routes: _routes,
      );
      expect(find.text('Chốt ca ngày 08/12?'), findsOneWidget);

      router.go('/nhan-hang');
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));

      expect(router.routerDelegate.currentConfiguration.uri.path, '/nhan-hang');
      await unmountApp(tester);
    },
  );
}
