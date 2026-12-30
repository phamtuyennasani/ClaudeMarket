import 'dart:convert';

import 'package:app_sap/api/api_client.dart';
import 'package:app_sap/core/theme.dart';
import 'package:app_sap/data/order_draft.dart';
import 'package:app_sap/features/orders/order_return_screen.dart';
import 'package:app_sap/features/orders/orders_api.dart';
import 'package:app_sap/widgets/buttons.dart';
import 'package:app_sap/widgets/display.dart';
import 'package:app_sap/widgets/unpriced.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;

import '../support/test_app.dart';

/// Bán trước với giá 0đ khi chưa chốt giá: thêm vào đơn, nhận ra đơn, nhập giá trước khi chốt ca.
http.Response _json(Object body, [int status = 200]) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

Future<void> _settle(WidgetTester tester) async {
  for (var i = 0; i < 8; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

AppButton _button(WidgetTester tester, String label) => tester
    .widgetList<AppButton>(find.byType(AppButton))
    .lastWhere((b) => b.label == label);

Finder _field(String text) =>
    find.byWidgetPredicate((w) => w is TextField && w.controller?.text == text);

/// Đơn 10 (khách lẻ) với món Cà rốt giá 0đ.
Json _unpricedSale() {
  final sale = FakeApi.fixture('GET/sales/10')['data'] as Json;
  final line = (sale['lines'] as List).first as Json;
  line['unit_price'] = 0;
  line['amount'] = 0;
  return sale
    ..['total_amount'] = 95000
    ..['paid_amount'] = 95000
    ..['cash_given'] = 95000
    ..['unpriced_lines_count'] = 1;
}

void _serveUnpriced() {
  FakeApi.overrides['GET /sales/10'] = (_) => _json({'data': _unpricedSale()});
  FakeApi.overrides['GET /sales'] = (_) {
    final body = FakeApi.fixture('GET/sales');
    ((body['data'] as List).first as Json)['unpriced_lines_count'] = 1;
    return _json(body);
  };
}

void main() {
  setUpAppTests();

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
  ]) {
    testWidgets('$name: gõ giá 0 thì thêm vào đơn được, để trống thì không', (
      tester,
    ) async {
      setScreenSize(tester, size);
      final router = await pumpApp(tester, '/ban-hang');
      await _settle(tester);
      await tester.tap(find.text('Cà tím').first);
      await _settle(tester);

      await tester.enterText(_field('340.000'), '');
      await tester.pump();
      expect(_button(tester, 'Thêm vào đơn').onPressed, isNull);

      await tester.enterText(_field('').last, '0');
      await tester.pump();
      expect(find.byType(UnpricedHint), findsOneWidget);
      expect(_button(tester, 'Thêm vào đơn').onPressed, isNotNull);

      // Đổi cách bán thì giá gợi ý về lại, không giữ số 0 đã gõ.
      await tester.ensureVisible(find.text('Ký'));
      await tester.tap(find.text('Ký'));
      await tester.pump();
      expect(_field('17.000'), findsOneWidget);
      await tester.enterText(_field('17.000'), '0');
      await tester.pump();
      _button(tester, 'Thêm vào đơn').onPressed!();
      await _settle(tester);

      final line = FakeApi.container.read(orderDraftProvider).lines.single;
      expect(line.unitPrice, 0);
      expect(line.toJson()['unit_price'], 0);
      if (size == tabletSize) expect(find.byType(UnpricedTag), findsOneWidget);

      // Màn Thanh toán nhắc nhập giá sau và không ghi "Trả đủ" cho đơn 0đ.
      FakeApi.overrides['POST /sales/quote'] = (_) => _json({
        ...FakeApi.fixture('POST/sales/quote'),
        'total_amount': 0,
        'paid_amount': 0,
        'debt_amount': 0,
        'debt_payment_amount': 0,
        'change_amount': 0,
        'payment_status': 'paid',
        'payment_status_label': 'Trả đủ',
      });
      router.go('/ban-hang/thanh-toan');
      await _settle(tester);
      await _settle(tester);
      expect(find.text('Kết quả'), findsOneWidget);
      expect(find.byType(UnpricedNote), findsOneWidget);
      expect(find.text('Trả đủ'), findsNothing);
      await unmountApp(tester);
    });

    testWidgets('$name: đơn chưa chốt giá nổi bật ở danh sách và chi tiết', (
      tester,
    ) async {
      _serveUnpriced();
      setScreenSize(tester, size);
      final router = await pumpApp(tester, '/don');
      await _settle(tester);

      // Chỉ đơn đầu có nhãn, thay cho "Trả đủ".
      expect(find.byType(UnpricedTag), findsOneWidget);
      if (size == phoneSize) {
        expect(
          tester
              .widgetList<AppCard>(find.byType(AppCard))
              .where((c) => c.attention),
          hasLength(1),
        );
      } else {
        expect(tester.widget<AppTable>(find.byType(AppTable)).attentionRows, {
          0,
        });
      }

      router.go('/don/10');
      await _settle(tester);
      expect(find.byType(UnpricedNote), findsOneWidget);
      expect(find.byType(UnpricedTag), findsAtLeastNWidgets(2));
      await unmountApp(tester);
    });

    testWidgets('$name: chốt ca bị chặn tới khi nhập giá, nhập ngay từ màn', (
      tester,
    ) async {
      _serveUnpriced();
      var priced = false;
      FakeApi.overrides['GET /shifts/current/count-sheet'] = (_) => _json({
        ...FakeApi.fixture('GET/shifts/current/count-sheet'),
        'unpriced_sales': [
          if (!priced)
            {
              'id': 10,
              'code': 'DB-A1-081226-006',
              'created_at': '2026-12-08T12:48:00+07:00',
              'customer_label': 'Khách lẻ',
              'lines': [
                {
                  'id': 21,
                  'product_name': 'Cà rốt',
                  'unit_name': 'bịch',
                  'quantity': 2,
                },
              ],
            },
        ],
      });
      FakeApi.overrides['PUT /sales/10'] = (_) {
        priced = true;
        return _json({
          'data': FakeApi.fixture('GET/sales/10')['data'],
          'cash_refund_amount': 0,
          'debt_offset_amount': 0,
          'change_amount': 0,
          'debt_change': 0,
          'debt_after': null,
        });
      };
      setScreenSize(tester, size);
      final router = await pumpApp(tester, '/ca/chot');
      await _settle(tester);

      expect(find.text('1 đơn chưa chốt giá'), findsOneWidget);
      expect(find.text('Cà rốt 2 bịch'), findsOneWidget);

      _button(tester, 'Chốt ca').onPressed!();
      await _settle(tester);
      expect(find.textContaining('Còn 1 đơn chưa chốt giá.'), findsOneWidget);
      expect(find.byType(Dialog), findsNothing);
      expect(FakeApi.calls, isNot(contains('POST /shifts/current/close')));

      // Nhập giá ở Sửa đơn. Khách lẻ đưa đủ phần tăng.
      _button(tester, 'Nhập giá').onPressed!();
      await _settle(tester);
      await tester.enterText(_field('0'), '');
      await _settle(tester);
      expect(_button(tester, 'Lưu thay đổi').onPressed, isNull);
      await tester.enterText(find.byType(TextField).at(1), '160000');
      await _settle(tester);
      _button(tester, 'Lưu thay đổi').onPressed!();
      await _settle(tester);
      final body = FakeApi.bodies['PUT /sales/10']! as Json;
      expect((body['lines'] as List).first, {
        'id': 21,
        'quantity': 2,
        'unit_price': 160000,
      });
      expect(body['extra_cash'], 320000);

      // Về lại màn chốt ca, hết đơn thiếu giá thì mở được hộp xác nhận.
      expect(
        router.routerDelegate.currentConfiguration.last.matchedLocation,
        '/ca/chot',
      );
      expect(find.text('1 đơn chưa chốt giá'), findsNothing);
      _button(tester, 'Chốt ca').onPressed!();
      await _settle(tester);
      expect(find.byType(Dialog), findsOneWidget);
      await unmountApp(tester);
    });
  }

  testWidgets(
    'máy chủ báo còn đơn 0đ mới bán lúc đang đếm thì hiện danh sách',
    (tester) async {
      var sold = false;
      FakeApi.overrides['GET /shifts/current/count-sheet'] = (_) => _json({
        ...FakeApi.fixture('GET/shifts/current/count-sheet'),
        'unpriced_sales': [
          if (sold)
            {
              'id': 10,
              'code': 'DB-A1-081226-006',
              'created_at': '2026-12-08T12:48:00+07:00',
              'customer_label': 'Khách lẻ',
              'lines': <Object>[],
            },
        ],
      });
      FakeApi.overrides['POST /shifts/current/close'] = (_) {
        sold = true;
        return _json({
          'message': 'Còn 1 đơn chưa chốt giá: DB-A1-081226-006.',
          'code': 'SALES_UNPRICED',
          'meta': <String, Object>{},
        }, 409);
      };
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ca/chot');
      await _settle(tester);
      _button(tester, 'Chốt ca').onPressed!();
      await _settle(tester);
      _button(tester, 'Chốt ca').onPressed!();
      await _settle(tester);

      expect(find.textContaining('DB-A1-081226-006.'), findsOneWidget);
      expect(find.text('1 đơn chưa chốt giá'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  test(
    'trả hàng: món chưa chốt giá phải trả hết, không thì nhập giá trước',
    () {
      final sale = Sale.fromJson(_unpricedSale());
      final provider = returnDraftProvider(sale);
      final sub = FakeApi.container.listen(provider, (_, _) {});
      addTearDown(sub.close);
      final draft = FakeApi.container.read(provider.notifier);

      draft.setQty(1, 1);
      expect(sub.read().unpricedProblem, startsWith('Cà rốt chưa chốt giá.'));
      expect(sub.read().canSubmit, isFalse);
      draft.setQty(0, 2);
      expect(sub.read().unpricedProblem, isNull);
      expect(sub.read().canSubmit, isTrue);
    },
  );

  test('nhãn giữ đủ tương phản ở giao diện tối', () {
    AppColors.use(AppPalette.dark);
    addTearDown(() => AppColors.use(AppPalette.light));
    final (bg, fg) = StatusTag.colors(TagTone.orange);
    final light = fg.computeLuminance() + 0.05;
    final dark = bg.computeLuminance() + 0.05;
    expect(light / dark, greaterThan(4.5));
  });
}
