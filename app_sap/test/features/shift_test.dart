import 'dart:convert';

import 'package:app_sap/data/session.dart';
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
      await tester.enterText(find.widgetWithText(TextField, '46'), '42');
      await _settle(tester);
      expect(find.text('Hao hụt 4 kg'), findsOneWidget);
      expect(find.text('Ghi chú hao hụt'), findsOneWidget);
      await tester.enterText(find.byType(TextField).at(4), 'Bóc lá ngoài');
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
      expect(AppSession.instance.shift!.id, 5);
      expect(AppSession.instance.shift!.workDate, DateTime(2026, 12, 9));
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
      expect(find.text('Đếm lại'), findsOneWidget);
      expect(find.text('Lô nhận 06/12, trên sổ 36 kg'), findsOneWidget);
      expect(find.textContaining('Số trên sổ của 1 lô đã đổi'), findsOneWidget);
      expect(AppSession.instance.shift!.id, 4);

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
      expect(AppSession.instance.shift!.id, 5);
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

    expect(
      find.text('Su su: lô có hao hụt thì phải ghi chú.'),
      findsNWidgets(2),
    );
    expect(AppSession.instance.shift!.id, 4);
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
