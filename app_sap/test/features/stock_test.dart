import 'dart:convert';

import 'package:app_sap/features/stock/routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../smoke_paths/stock.dart';
import '../support/test_app.dart';

/// Đường dẫn của trang trên cùng, kể cả trang mở bằng `push`.
String _location(GoRouter router) => router.state.uri.path;

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

void main() {
  setUpAppTests();

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
    ('tablet hẹp', narrowTabletSize),
  ]) {
    for (final path in stockSmokePaths) {
      testWidgets('$name $path', (tester) async {
        setScreenSize(tester, size);
        final errors = captureFlutterErrors();

        await pumpApp(tester, path, routes: stockRoutes);
        await tester.pump(const Duration(seconds: 2));
        await unmountApp(tester);

        expect(errors, isEmpty, reason: errors.join('\n\n'));
      });
    }
  }

  testWidgets('D01: số liệu tồn kho và lô lấy từ API', (tester) async {
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/ton-kho', routes: stockRoutes);

    expect(FakeApi.calls, contains('GET /stock'));
    expect(find.text('12 lô'), findsOneWidget);
    expect(find.text('9 sản phẩm'), findsOneWidget);
    expect(find.text('6 lô'), findsOneWidget);
    expect(find.text('0 lô'), findsOneWidget);
    // Sản phẩm đầu tiên mở sẵn danh sách lô.
    expect(find.text('22 thùng, 440 kg'), findsOneWidget);
    expect(find.text('Lô nhận 05/12'), findsOneWidget);
    expect(find.text('Tồn 4 ngày'), findsOneWidget);
    expect(find.text('Giá cho lái 295.000đ'), findsOneWidget);
    expect(find.text('4 thùng'), findsOneWidget);

    await tester.tap(find.text('Lô nhận 05/12'));
    await _settle(tester);
    expect(_location(router), '/ton-kho/1');
    await unmountApp(tester);
  });

  testWidgets(
    'D01: sản phẩm có lô khác quy cách, máy chủ cũ gửi remaining_units null',
    (tester) async {
      final stock = FakeApi.fixture('GET/stock');
      final first = (stock['data'] as List).first as Map<String, dynamic>;
      // Lô thứ hai bán theo ký: sản phẩm tính theo đơn vị gốc.
      (first['lots'] as List)[1]['packaging'] = {
        'id': 2,
        'label': 'Ký',
        'unit_name': 'kg',
        'base_qty': 1,
      };
      first['remaining_units'] = null;
      first['unit_name'] = 'kg';
      FakeApi.overrides['GET /stock'] = (_) => http.Response(
        jsonEncode(stock),
        200,
        headers: {'content-type': 'application/json; charset=utf-8'},
      );
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ton-kho', routes: stockRoutes);

      expect(find.text('Thử lại'), findsNothing);
      expect(find.text('440 kg'), findsOneWidget);
      expect(find.text('Lô nhận 05/12'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets('D01: mỗi lô ghi nhà cung cấp, dòng lô trên điện thoại gọn', (
    tester,
  ) async {
    final stock = FakeApi.fixture('GET/stock');
    final first = (stock['data'] as List).first as Map<String, dynamic>;
    final lots = (first['lots'] as List).cast<Map<String, Object?>>();
    lots[0]['supplier_name'] = 'Vườn rau Đà Lạt';
    lots[1]['supplier_name'] = null;
    FakeApi.overrides['GET /stock'] = (_) => http.Response(
      jsonEncode(stock),
      200,
      headers: {'content-type': 'application/json; charset=utf-8'},
    );

    for (final (size, text) in [
      (const Size(360, 640), 'Nhà cung cấp: Vườn rau Đà Lạt'),
      (phoneSize, 'Nhà cung cấp: Vườn rau Đà Lạt'),
      (tabletSize, 'Vườn rau Đà Lạt'),
      (narrowTabletSize, 'Vườn rau Đà Lạt'),
    ]) {
      setScreenSize(tester, size);
      final errors = captureFlutterErrors();
      await pumpApp(tester, '/ton-kho', routes: stockRoutes);
      await _settle(tester);

      final supplier = find.byKey(ValueKey('lot-supplier-${lots[0]['id']}'));
      expect(tester.widget<Text>(supplier).data, text);
      // Dòng sản phẩm cũng ghi nhà cung cấp của các lô.
      expect(find.text('Vườn rau Đà Lạt'), findsAtLeastNWidgets(1));
      final title = tester.getRect(find.text('Lô nhận 05/12'));
      expect(tester.getRect(supplier).left, title.left);
      expect(
        tester.getRect(supplier).top,
        greaterThanOrEqualTo(title.bottom - 1),
      );
      // Tên nhà cung cấp nằm trọn một dòng.
      expect(tester.getSize(supplier).height, lessThan(20));
      if (size.width < 600) {
        // Ba dòng: ngày nhận, số ngày tồn và số còn; nhà cung cấp; hai giá.
        final row = title.center.dy;
        expect(tester.getCenter(find.text('Tồn 4 ngày')).dy, closeTo(row, 2));
        expect(tester.getCenter(find.text('4 thùng')).dy, closeTo(row, 2));
        expect(
          tester.getCenter(find.text('Giá bán 340.000đ').first).dy,
          closeTo(tester.getCenter(find.text('Giá cho lái 295.000đ')).dy, 1),
        );
      }
      // Lô không có nhà cung cấp thì không có dòng này.
      expect(
        find.byKey(ValueKey('lot-supplier-${lots[1]['id']}')),
        findsNothing,
      );
      await unmountApp(tester);
      expect(errors, isEmpty, reason: errors.join('\n\n'));
    }
  });

  testWidgets('D02: chi tiết lô, đổi giá thấp hơn giá cho lái thì cảnh báo', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);

    expect(find.text('Cà tím, lô nhận 05/12'), findsOneWidget);
    expect(find.text('PN-051226-01, thùng 20 kg'), findsOneWidget);
    expect(find.text('25 thùng'), findsOneWidget);
    expect(find.text('21 thùng'), findsOneWidget);
    expect(find.text('295.000đ một thùng'), findsOneWidget);
    expect(find.text('338.095đ một thùng'), findsOneWidget);
    expect(find.text('905.000đ'), findsOneWidget);
    expect(find.text('340.000'), findsOneWidget);

    await tester.enterText(find.byType(TextField), '290000');
    await tester.pump();
    expect(
      find.text('Thấp hơn giá cho lái 295.000đ: bán theo giá này thì vựa lỗ.'),
      findsOneWidget,
    );

    await tester.tap(find.text('Lưu giá mới'));
    await _settle(tester);
    expect(FakeApi.bodies['PUT /lots/1/default-price'], {
      'default_sale_price': 290000,
    });
    expect(
      find.textContaining('thấp hơn giá cho lái 295.000đ'),
      findsOneWidget,
    );
    expect(_location(router), '/ton-kho');
    await unmountApp(tester);
  });

  testWidgets('D02: lô vừa bán hết thì báo dưới ô giá', (tester) async {
    const message = 'Lô đã hết hàng nên không đổi giá bán mặc định nữa.';
    FakeApi.overrides['PUT /lots/1/default-price'] = (_) => http.Response(
      jsonEncode({'message': message, 'code': 'LOT_EMPTY'}),
      409,
      headers: {'content-type': 'application/json; charset=utf-8'},
    );
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);

    await tester.enterText(find.byType(TextField), '350000');
    await tester.tap(find.text('Lưu giá mới'));
    await _settle(tester);

    expect(find.text(message), findsOneWidget);
    expect(_location(router), '/ton-kho/1');
    expect(FakeApi.calls.where((c) => c == 'GET /lots/1').length, 2);
    await unmountApp(tester);
  });

  testWidgets('D02: lịch sử thương lái điều chỉnh tồn', (tester) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ton-kho/9', routes: stockRoutes);

    expect(find.text('31 thùng'), findsOneWidget);
    expect(find.text('thương lái thêm 1'), findsOneWidget);
    await tester.ensureVisible(
      find.text('Kiểm lại: vựa đã nhận thêm một thùng'),
    );
    await tester.pump();
    expect(find.text('Thương lái điều chỉnh tồn'), findsOneWidget);
    expect(find.text('30 thành 31 thùng'), findsOneWidget);
    expect(find.text('+1'), findsOneWidget);
    expect(find.text('08/12 08:20, Thương lái'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('D02 tablet: bấm Đổi giá mở ngăn chi tiết lô', (tester) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/ton-kho', routes: stockRoutes);

    await tester.tap(find.text('Đổi giá').first);
    await _settle(tester);

    expect(FakeApi.calls, contains('GET /lots/1'));
    expect(find.text('Cà tím, lô nhận 05/12'), findsOneWidget);
    expect(find.text('Lưu giá mới'), findsOneWidget);
    await unmountApp(tester);
  });
}
