import 'dart:convert';

import 'package:app_sap/features/stock/routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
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

  // ---------------------------------------------------------------- D03 Phân lại hàng

  /// Lô 1 (4 thùng 20 kg cà tím) còn hàng nên có nút Phân lại hàng.
  Map<String, dynamic> lot1() {
    final json = FakeApi.fixture('GET/lots/1');
    (json['data'] as Map<String, dynamic>).addAll({
      'can_repack': true,
      'sale_packaging': null,
      'own_packagings': <Object>[],
      'repacks': <Object>[],
    });
    return json;
  }

  /// Lô 1 sau khi bỏ 8 kg hư và phân hết sang bịch 5 kg giá 90.000đ.
  Map<String, dynamic> repackedLot1() {
    final json = lot1();
    const bag = {
      'id': 77,
      'label': 'Bịch 5 kg',
      'unit_name': 'bịch',
      'base_qty': 5,
      'sale_price': 90000,
      'remaining_units': 14.4,
    };
    (json['data'] as Map<String, dynamic>).addAll({
      'remaining_qty': 72,
      'remaining_units': 3.6,
      'shrink_qty': 8,
      'sale_packaging': bag,
      'own_packagings': [bag],
      'repacks': [
        {
          'id': 1,
          'created_at': '2026-12-08T08:30:00+07:00',
          'before_qty': 80,
          'spoiled_qty': 8,
          'after_qty': 72,
          'packaging_label': 'Bịch 5 kg',
          'unit_name': 'bịch',
          'sale_price': 90000,
          'whole': true,
          'note': 'Để lâu bị dập',
          'user': 'Trần Thị Mai',
        },
      ],
    });
    return json;
  }

  http.Response jsonOf(Object body, [int status = 200]) => http.Response(
    jsonEncode(body),
    status,
    headers: {'content-type': 'application/json; charset=utf-8'},
  );

  /// Ô nhập đứng ngay dưới nhãn [label] trong hộp Phân lại hàng.
  /// Ô nhập nằm ngay dưới nhãn, kể cả khi nhãn và ô nhập ở hai hàng riêng.
  Finder fieldUnder(String label) {
    Offset topLeft(Element e) =>
        (e.renderObject! as RenderBox).localToGlobal(Offset.zero);
    final at = topLeft(find.text(label).evaluate().single);
    final columns = find.ancestor(
      of: find.text(label),
      matching: find.byType(Column),
    );
    for (var i = 0; i < columns.evaluate().length; i++) {
      final below =
          find
              .descendant(of: columns.at(i), matching: find.byType(TextField))
              .evaluate()
              .where((e) => topLeft(e).dy > at.dy)
              .where((e) => (topLeft(e).dx - at.dx).abs() < 30)
              .toList()
            ..sort((x, y) => topLeft(x).dy.compareTo(topLeft(y).dy));
      if (below.isNotEmpty) return find.byWidget(below.first.widget);
    }
    throw StateError('Không thấy ô nhập dưới nhãn "$label"');
  }

  Future<void> openRepack(WidgetTester tester) async {
    await tester.ensureVisible(find.text('Phân lại hàng'));
    await tester.tap(find.text('Phân lại hàng'));
    await _settle(tester);
  }

  Future<void> tapSave(WidgetTester tester) async {
    await tester.tap(find.text('Lưu phân lại'));
    await _settle(tester);
  }

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('điện thoại nhỏ', const Size(360, 640)),
    ('tablet', tabletSize),
  ]) {
    testWidgets('D03 $name: bỏ hàng hư, phân hết sang bịch cho riêng lô', (
      tester,
    ) async {
      FakeApi.overrides['GET /lots/1'] = (_) => jsonOf(lot1());
      FakeApi.overrides['POST /lots/1/repack'] = (_) =>
          jsonOf(repackedLot1(), 201);
      setScreenSize(tester, size);
      final errors = captureFlutterErrors();
      await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);
      await _settle(tester);
      await openRepack(tester);

      expect(find.text('Cà tím, lô nhận 05/12, còn 80 kg'), findsOneWidget);
      await tester.enterText(fieldUnder('Hàng hư bỏ đi (kg)'), '8');
      await tester.pump();
      await tester.enterText(fieldUnder('Lý do hư'), 'Để lâu bị dập');
      await tester.enterText(fieldUnder('Một bịch mấy kg'), '5');
      await tester.enterText(fieldUnder('Giá bán một bịch'), '90000');
      await tester.pump();
      // 80 - 8 = 72 kg là 14 bịch 5 kg lẻ 2 kg; 8 kg theo giá cho lái 295.000đ một thùng 20 kg.
      expect(find.text('72 kg'), findsOneWidget);
      expect(find.text('14 bịch, lẻ 2 kg'), findsOneWidget);
      expect(find.text('118.000đ'), findsOneWidget);

      await tapSave(tester);
      expect(
        find.text(
          'Bỏ 8 kg hàng hư, ghi vào hao hụt của ca. Đóng sang bịch 5 kg, giá 90.000đ một bịch. '
          'Bán theo bịch là chính. '
          'Lô còn 72 kg. Lưu rồi không hoàn tác được.',
        ),
        findsOneWidget,
      );
      expect(FakeApi.calls, isNot(contains('POST /lots/1/repack')));
      await tester.tap(find.text('Lưu'));
      await _settle(tester);
      await _settle(tester);

      expect(FakeApi.bodies['POST /lots/1/repack'], {
        'spoiled_qty': 8,
        'note': 'Để lâu bị dập',
        'packaging': {'unit_name': 'bịch', 'base_qty': 5, 'sale_price': 90000},
        'whole': true,
      });
      // Màn chi tiết lô hiện ngay số còn và giá theo bịch.
      expect(find.text('14,4 bịch'), findsOneWidget);
      expect(find.text('72 kg'), findsOneWidget);
      expect(find.text('Giá bán mặc định một bịch'), findsOneWidget);
      expect(find.text('90.000'), findsOneWidget);
      expect(find.text('Phân hết sang Bịch 5 kg, giá 90.000đ'), findsOneWidget);
      expect(find.text('Bỏ hư 8 kg, còn 72 kg'), findsOneWidget);
      expect(find.text('08/12 08:30, Trần Thị Mai'), findsOneWidget);
      await unmountApp(tester);
      expect(errors, isEmpty, reason: errors.join('\n\n'));
    });
  }

  testWidgets('D03: hai nút ghi rõ quy cách bán là chính', (tester) async {
    FakeApi.overrides['GET /lots/1'] = (_) => jsonOf(lot1());
    FakeApi.overrides['POST /lots/1/repack'] = (_) => jsonOf(lot1(), 201);
    setScreenSize(tester, const Size(360, 640));
    await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);
    await openRepack(tester);

    // Máy hẹp: chữ hiện đủ, không bị cắt bằng dấu ba chấm.
    for (final label in ['Bán theo bịch là chính', 'Bán theo thùng là chính']) {
      final text = tester.renderObject<RenderParagraph>(
        find.descendant(of: find.text(label), matching: find.byType(RichText)),
      );
      expect(text.didExceedMaxLines, isFalse, reason: label);
    }

    // Trùng tên với quy cách đang bán thì ghi thêm khối lượng.
    await tester.enterText(fieldUnder('Tên quy cách'), 'Thùng');
    await tester.pump();
    expect(find.text('Bán theo thùng mới là chính'), findsOneWidget);
    expect(find.text('Bán theo thùng 20 kg là chính'), findsOneWidget);
    await tester.enterText(fieldUnder('Một thùng mấy kg'), '10');
    await tester.pump();
    expect(find.text('Bán theo thùng 10 kg là chính'), findsOneWidget);

    // Chọn nút thứ hai thì gửi whole là false.
    await tester.enterText(fieldUnder('Tên quy cách'), 'bịch');
    await tester.pump();
    await tester.enterText(fieldUnder('Giá bán một bịch'), '170000');
    await tester.pump();
    await tester.ensureVisible(find.text('Bán theo thùng là chính'));
    await tester.tap(find.text('Bán theo thùng là chính'));
    await tester.pump();
    await tapSave(tester);
    expect(
      find.textContaining('một bịch. Bán theo thùng là chính.'),
      findsOneWidget,
    );
    await tester.tap(find.text('Lưu'));
    await _settle(tester);
    expect((FakeApi.bodies['POST /lots/1/repack']! as Map)['whole'], isFalse);
    await unmountApp(tester);
  });

  testWidgets('D03: lô đang bán theo bịch thì nút thứ hai giữ bịch đó', (
    tester,
  ) async {
    FakeApi.overrides['GET /lots/1'] = (_) => jsonOf(repackedLot1());
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);
    await tester.ensureVisible(find.text('Phân lại hàng').first);
    await tester.tap(find.text('Phân lại hàng').first);
    await _settle(tester);

    expect(find.text('Bán theo bịch mới là chính'), findsOneWidget);
    expect(find.text('Bán theo bịch 5 kg là chính'), findsOneWidget);
    // Muốn bán lại theo thùng thì nhập đúng quy cách thùng.
    await tester.enterText(fieldUnder('Tên quy cách'), 'thùng');
    await tester.pump();
    expect(find.text('Bán theo thùng là chính'), findsOneWidget);
    expect(find.text('Bán theo bịch là chính'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('D03: tên quy cách trống hay dài thì hai ô nhập vẫn thẳng hàng', (
    tester,
  ) async {
    FakeApi.overrides['GET /lots/1'] = (_) => jsonOf(lot1());
    setScreenSize(tester, const Size(360, 640));
    await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);
    await openRepack(tester);

    for (final name in ['bịch', '', 'thùng xốp loại lớn']) {
      await tester.enterText(fieldUnder('Tên quy cách'), name);
      await tester.pump();
      final size = 'Một ${name.isEmpty ? 'quy cách' : name} mấy kg';
      expect(
        tester.getTopLeft(fieldUnder(size)).dy,
        tester.getTopLeft(fieldUnder('Tên quy cách')).dy,
        reason: 'tên quy cách "$name"',
      );
    }
    await unmountApp(tester);
  });

  testWidgets('D03: thiếu số thì báo ở từng ô, không gửi', (tester) async {
    FakeApi.overrides['GET /lots/1'] = (_) => jsonOf(lot1());
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);
    await openRepack(tester);

    await tapSave(tester);
    expect(find.text('Nhập một bịch bao nhiêu kg'), findsOneWidget);
    expect(find.text('Nhập giá bán một bịch'), findsOneWidget);

    await tester.enterText(fieldUnder('Hàng hư bỏ đi (kg)'), '100');
    await tester.pump();
    await tapSave(tester);
    expect(find.text('Lô chỉ còn 80 kg trên sổ'), findsOneWidget);
    expect(find.text('Ghi lý do hàng hư'), findsOneWidget);

    await tester.enterText(fieldUnder('Hàng hư bỏ đi (kg)'), '78');
    await tester.enterText(fieldUnder('Một bịch mấy kg'), '5');
    await tester.pump();
    await tapSave(tester);
    expect(
      find.text('Sau khi bỏ hàng hư lô còn 2 kg, không đủ một bịch'),
      findsOneWidget,
    );

    // Giá thấp hơn giá cho lái quy theo bịch: 295.000đ / 4 = 73.750đ.
    await tester.enterText(fieldUnder('Hàng hư bỏ đi (kg)'), '');
    await tester.enterText(fieldUnder('Giá bán một bịch'), '70000');
    await tester.pump();
    expect(
      find.text(
        'Thấp hơn giá cho lái 73.750đ một bịch: bán theo giá này thì vựa lỗ.',
      ),
      findsOneWidget,
    );
    expect(FakeApi.calls, isNot(contains('POST /lots/1/repack')));
    await unmountApp(tester);
  });

  testWidgets(
    'D03: chỉ bỏ hàng hư, giữ quy cách cũ; lỗi máy chủ hiện trong hộp',
    (tester) async {
      FakeApi.overrides['GET /lots/1'] = (_) => jsonOf(lot1());
      FakeApi.overrides['POST /lots/1/repack'] = (_) => jsonOf({
        'message': 'Lô chỉ còn 3 kg trên sổ.',
        'code': 'LOT_INSUFFICIENT',
      }, 409);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);
      await openRepack(tester);

      await tester.tap(find.text('Đóng phần còn lại sang quy cách khác'));
      await tester.pump();
      expect(find.text('Tên quy cách'), findsNothing);
      await tester.enterText(fieldUnder('Hàng hư bỏ đi (kg)'), '4,5');
      await tester.pump();
      await tester.enterText(fieldUnder('Lý do hư'), 'Thối');
      await tapSave(tester);
      await tester.tap(find.text('Lưu'));
      await _settle(tester);

      expect(FakeApi.bodies['POST /lots/1/repack'], {
        'spoiled_qty': 4.5,
        'note': 'Thối',
        'whole': true,
      });
      expect(find.text('Lô chỉ còn 3 kg trên sổ.'), findsOneWidget);
      expect(find.text('Lưu phân lại'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets('D02: lô đã phân lại, sửa giá bịch hoặc giá thùng', (
    tester,
  ) async {
    FakeApi.overrides['GET /lots/1'] = (_) => jsonOf(repackedLot1());
    FakeApi.overrides['PUT /lots/1/default-price'] = (_) =>
        jsonOf({...repackedLot1(), 'below_bao_price': true});
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);

    await tester.enterText(find.byType(TextField), '70000');
    await tester.pump();
    expect(
      find.text('Thấp hơn giá cho lái 73.750đ: bán theo giá này thì vựa lỗ.'),
      findsOneWidget,
    );
    // Chọn quy cách nhập thì ô lấy giá thùng, gửi không kèm quy cách.
    await tester.tap(find.text('Thùng 20 kg'));
    await tester.pump();
    expect(find.text('340.000'), findsOneWidget);
    expect(find.text('Giá bán mặc định một thùng'), findsOneWidget);

    await tester.tap(find.text('Bịch 5 kg'));
    await tester.pump();
    await tester.enterText(find.byType(TextField), '70000');
    await tester.tap(find.text('Lưu giá mới'));
    await _settle(tester);
    expect(FakeApi.bodies['PUT /lots/1/default-price'], {
      'default_sale_price': 70000,
      'packaging_id': 77,
    });
    expect(find.textContaining('thấp hơn giá cho lái 73.750đ'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('D01: lô đã phân lại hiện số còn và giá theo quy cách mới', (
    tester,
  ) async {
    final stock = FakeApi.fixture('GET/stock');
    final first = (stock['data'] as List).first as Map<String, dynamic>;
    ((first['lots'] as List).first as Map<String, dynamic>).addAll({
      'remaining_qty': 72,
      'remaining_units': 3.6,
      'sale_packaging': (repackedLot1()['data'] as Map)['sale_packaging'],
    });
    FakeApi.overrides['GET /stock'] = (_) => jsonOf(stock);
    for (final size in [phoneSize, tabletSize]) {
      setScreenSize(tester, size);
      await pumpApp(tester, '/ton-kho', routes: stockRoutes);
      await _settle(tester);
      expect(find.text('14,4 bịch'), findsOneWidget);
      expect(
        find.text(size == phoneSize ? 'Giá bán 90.000đ' : '90.000đ'),
        findsOneWidget,
      );
      await unmountApp(tester);
    }
  });

  testWidgets('D02: máy chủ bản cũ thì không có nút Phân lại hàng', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);
    expect(find.text('Phân lại hàng'), findsNothing);
    expect(find.text('Giá bán mặc định một thùng'), findsOneWidget);
    await unmountApp(tester);
  });
}
