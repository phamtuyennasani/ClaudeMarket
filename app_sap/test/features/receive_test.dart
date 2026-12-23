import 'dart:async';
import 'dart:convert';

import 'package:app_sap/data/offline/outbox.dart';
import 'package:app_sap/features/receive/receive_data.dart';
import 'package:app_sap/features/receive/routes.dart';
import 'package:app_sap/features/receive/widgets/receive_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../smoke_paths/receive.dart';
import '../support/test_app.dart';

http.Response _error(int status, String code, String message) => http.Response(
  jsonEncode({'message': message, 'code': code}),
  status,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

http.Response _json(Object body) => http.Response(
  jsonEncode(body),
  200,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

/// Thẻ Cần làm có hai trang, mỗi trang [perPage] phiếu chờ nhận (PN-T-001, PN-T-002...);
/// thẻ Đã xong trả tệp mẫu. [failPage2] trả `true` thì lần gọi trang hai đó mất mạng.
void _twoTodoPages({int perPage = 12, bool Function()? failPage2}) {
  Map<String, Object?> receipt(int n) => {
    'id': 100 + n,
    'code': 'PN-T-${n.toString().padLeft(3, '0')}',
    'status': 'waiting',
    'status_label': 'Chờ nhận hàng',
    'app_state': 'needs_receive',
    'note': null,
    'revision': 0,
    'sent_at': '2026-12-08T13:05:00+07:00',
    'received_at': null,
    'bao_price_due_at': null,
    'bao_price_overdue': false,
    'lines_count': 3,
    'short_lines_count': 0,
    'bao_missing_count': 0,
  };
  FakeApi.overrides['GET /receipts'] = (req) {
    final query = req.url.queryParameters;
    if (query['tab'] != 'todo') {
      return _json(FakeApi.fixture('GET/receipts@tab=done'));
    }
    final page = int.parse(query['page'] ?? '1');
    if (page == 2 && (failPage2?.call() ?? false)) {
      throw http.ClientException('offline');
    }
    return _json({
      'counts': {'todo': perPage * 2, 'done': 2},
      'data': [
        for (var i = 1; i <= perPage; i++) receipt((page - 1) * perPage + i),
      ],
      'meta': {
        'current_page': page,
        'last_page': 2,
        'per_page': perPage,
        'total': perPage * 2,
      },
    });
  };
}

/// Số lần đã gọi trang hai của thẻ Cần làm.
int _todoPage2Calls() => FakeApi.calls
    .where(
      (c) =>
          c.startsWith('GET /receipts?') &&
          c.contains('tab=todo') &&
          c.contains('page=2'),
    )
    .length;

/// Cuộn danh sách phiếu xuống hết.
Future<void> _scrollToEnd(WidgetTester tester) async {
  await tester.drag(find.byType(ListView), const Offset(0, -6000));
  await _settle(tester);
}

/// Đường dẫn của trang trên cùng, kể cả trang mở bằng `push`.
String _location(GoRouter router) => router.state.uri.path;

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

/// Điền số thực nhận cho cả 6 dòng của phiếu 6 trên tablet (ô thực nhận và ô giá xen kẽ;
/// ô ghi chú của dòng thiếu không tính).
Future<void> _fillReceived(WidgetTester tester, List<String> values) async {
  final fields = find.descendant(
    of: find.byType(CompactNumberField),
    matching: find.byType(TextField),
  );
  for (var i = 0; i < values.length; i++) {
    await tester.enterText(fields.at(i * 2), values[i]);
    await tester.pump();
  }
}

/// Ô ghi chú phần thiếu (chỉ hiện ở dòng nhận thiếu).
final _noteFields = find.byWidgetPredicate(
  (w) =>
      w is TextField &&
      w.decoration?.hintText == 'Ví dụ: xe giao thiếu, hàng dập hỏng',
);

/// Ô ghi chú của vựa cho cả phiếu.
final _wholeNote = find.descendant(
  of: find.byKey(const Key('receive-note')),
  matching: find.byType(TextField),
);

void main() {
  setUpAppTests();

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
    ('tablet hẹp', narrowTabletSize),
  ]) {
    for (final path in receiveSmokePaths) {
      testWidgets('$name $path', (tester) async {
        setScreenSize(tester, size);
        final errors = captureFlutterErrors();

        await pumpApp(tester, path, routes: receiveRoutes);
        await tester.pump(const Duration(seconds: 2));
        await unmountApp(tester);

        expect(errors, isEmpty, reason: errors.join('\n\n'));
      });
    }
  }

  testWidgets('C01: danh sách và số đếm từ API, phiếu dẫn tới đúng màn', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/nhan-hang', routes: receiveRoutes);

    expect(FakeApi.calls, contains('GET /receipts?tab=todo'));
    expect(FakeApi.calls, contains('GET /receipts?tab=done'));
    expect(find.text('Cần làm, 2'), findsOneWidget);
    expect(find.text('Đã xong, 2'), findsOneWidget);
    expect(find.text('PN-081226-01'), findsOneWidget);
    expect(find.text('6 dòng hàng, gửi lúc 13:05 hôm nay'), findsOneWidget);
    expect(
      find.text('Ghi chú của thương lái: Hàng về khoảng 21 giờ'),
      findsOneWidget,
    );
    expect(
      find.text('Đã nhận 07/12 21:40, còn 2 trên 6 dòng chưa có giá cho lái'),
      findsOneWidget,
    );
    expect(find.text('Hạn về giá cho lái: hết ngày 09/12'), findsOneWidget);
    expect(FakeApi.sessionState.pendingReceipts, 2);

    await tester.tap(find.text('Về giá cho lái'));
    await _settle(tester);
    expect(_location(router), '/nhan-hang/5/gia-bao');
    await unmountApp(tester);
  });

  testWidgets('C01: thẻ Đã xong mở màn xem lại phiếu', (tester) async {
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/nhan-hang', routes: receiveRoutes);

    await tester.tap(find.text('Đã xong, 2'));
    await tester.pump();
    expect(find.text('PN-051226-01'), findsOneWidget);
    expect(
      find.text('Đủ giá cho lái, thương lái đã hoàn tất'),
      findsNWidgets(2),
    );

    await tester.tap(find.text('PN-061226-01'));
    await _settle(tester);
    expect(_location(router), '/nhan-hang/3');
    expect(find.text('Phiếu PN-061226-01'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('C01: xem thử trống và đang tải không gọi máy chủ', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    for (final demo in ['empty', 'loading']) {
      await pumpApp(tester, '/nhan-hang?demo=$demo', routes: receiveRoutes);
      await unmountApp(tester);
    }
    expect(FakeApi.calls.where((c) => c.startsWith('GET /receipts')), isEmpty);
  });

  testWidgets('C01: kéo xuống tải lại mà lỗi thì giữ danh sách, báo lỗi', (
    tester,
  ) async {
    // Máy chưa có bản chụp (có thì mất mạng hiện phiếu chờ nhận theo bản chụp, xem
    // offline_group2_test.dart).
    FakeApi.overrides['GET /offline/snapshot'] = (_) =>
        throw http.ClientException('offline');
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/nhan-hang', routes: receiveRoutes);
    FakeApi.overrides['GET /receipts'] = (_) =>
        throw http.ClientException('offline');

    await tester.drag(find.byType(ListView), const Offset(0, 300));
    await tester.pump();
    await tester.pump(const Duration(seconds: 1));
    await _settle(tester);

    expect(FakeApi.calls.where((c) => c == 'GET /receipts?tab=todo').length, 2);
    expect(find.textContaining('Không kết nối được máy chủ'), findsOneWidget);
    expect(find.text('PN-081226-01'), findsOneWidget);
    expect(find.text('Cần làm, 2'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('C01: cuộn tới cuối thì tự tải trang sau, không có nút bấm', (
    tester,
  ) async {
    _twoTodoPages();
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/nhan-hang', routes: receiveRoutes);

    expect(find.text('Cần làm, 24'), findsOneWidget);
    expect(find.text('PN-T-001'), findsOneWidget);
    expect(find.text('Xem thêm phiếu'), findsNothing);
    expect(_todoPage2Calls(), 0);

    await _scrollToEnd(tester);
    expect(_todoPage2Calls(), 1);

    // Trang hai nối vào dưới trang một; hết trang thì không gọi nữa.
    await _scrollToEnd(tester);
    expect(find.text('PN-T-024'), findsOneWidget);
    expect(find.text('Đã xong gần đây'), findsOneWidget);
    expect(find.text('Xem thêm phiếu'), findsNothing);
    expect(_todoPage2Calls(), 1);
    expect(FakeApi.calls.where((c) => c.contains('page=3')), isEmpty);
    await unmountApp(tester);
  });

  testWidgets('C01: trang sau lỗi thì hiện Thử lại, không tự gọi lại', (
    tester,
  ) async {
    var offline = true;
    _twoTodoPages(failPage2: () => offline);
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/nhan-hang', routes: receiveRoutes);

    await _scrollToEnd(tester);
    expect(_todoPage2Calls(), 1);

    // Cuộn tiếp không gọi lại: chờ người dùng bấm.
    await _scrollToEnd(tester);
    await tester.drag(find.byType(ListView), const Offset(0, 300));
    await _settle(tester);
    await _scrollToEnd(tester);
    expect(_todoPage2Calls(), 1);
    expect(find.textContaining('Không kết nối được máy chủ'), findsOneWidget);
    expect(find.text('PN-T-012'), findsOneWidget);
    expect(find.text('Đã xong gần đây'), findsNothing);

    offline = false;
    await tester.tap(find.text('Thử lại'));
    await _settle(tester);
    expect(_todoPage2Calls(), 2);
    expect(find.text('Thử lại'), findsNothing);
    await _scrollToEnd(tester);
    expect(find.text('PN-T-024'), findsOneWidget);
    expect(find.text('Đã xong gần đây'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('C02: số đang kiểm dở còn nguyên khi rời màn rồi mở lại', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(tester, '/nhan-hang', routes: receiveRoutes);
    String field(int i) =>
        tester.widget<TextField>(find.byType(TextField).at(i)).controller!.text;

    unawaited(router.push('/nhan-hang/6'));
    await _settle(tester);
    // Su su đủ, Cà tím thiếu 5 thùng và sửa giá bán mặc định.
    await _fillReceived(tester, ['50', '25']);
    await tester.enterText(find.byType(TextField).at(3), '350000');
    await tester.pump();

    router.pop();
    await _settle(tester);
    expect(_location(router), '/nhan-hang');
    expect(find.byType(TextField), findsNothing);

    unawaited(router.push('/nhan-hang/6'));
    await _settle(tester);
    expect(FakeApi.calls.where((c) => c == 'GET /receipts/6').length, 2);
    expect(field(0), '50');
    expect(field(2), '25');
    expect(field(3), '350.000');
    expect(field(4), '');
    final check = FakeApi.container.read(receiptChecksProvider)[6]!;
    expect(check.checkedCount, 2);
    expect(check.short.single.line.productName, 'Cà tím');
    expect(check.byLine(16)!.price, 350000);
    await unmountApp(tester);
  });

  testWidgets('C02: còn dòng chưa kiểm thì không sang hộp xác nhận', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(tester, '/nhan-hang/6', routes: receiveRoutes);

    expect(find.text('Nhận hàng PN-081226-01'), findsOneWidget);
    // Giá bán mặc định điền sẵn theo giá gợi ý.
    expect(find.text('95.000'), findsOneWidget);
    await _fillReceived(tester, ['50', '30', '380', '40', '20']);
    expect(find.text('Thiếu 20 kg so với phiếu'), findsNothing);

    await tester.tap(find.text('Cập nhật đã nhận hàng'));
    await tester.pump();
    expect(find.textContaining('Còn Hành lá chưa kiểm'), findsOneWidget);
    expect(_location(router), '/nhan-hang/6');
    await unmountApp(tester);
  });

  testWidgets('C02, C03: nhận hàng gửi đủ mọi dòng rồi sang giá cho lái', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(tester, '/nhan-hang/6', routes: receiveRoutes);

    await _fillReceived(tester, ['50', '30', '380', '40', '20', '300']);
    await tester.tap(find.text('Cập nhật đã nhận hàng'));
    await _settle(tester);
    expect(_location(router), '/nhan-hang/6/xac-nhan');
    expect(find.text('Cập nhật đã nhận hàng?'), findsOneWidget);
    expect(find.text('Bắp cải, nhận 380 trên 400 kg'), findsOneWidget);
    expect(find.text('5 dòng'), findsOneWidget);

    await tester.tap(find.text('Cập nhật'));
    await _settle(tester);

    final body = FakeApi.bodies['POST /receipts/6/receive']! as Map;
    expect(body['revision'], 0);
    // Không ghi chú thì không gửi trường này.
    expect(body.containsKey('note'), isFalse);
    expect(body['lines'], [
      {'line_id': 15, 'received_qty': 50, 'default_sale_price': 95000},
      {'line_id': 16, 'received_qty': 30, 'default_sale_price': 340000},
      {'line_id': 17, 'received_qty': 380, 'default_sale_price': 12000},
      {'line_id': 18, 'received_qty': 40, 'default_sale_price': 160000},
      {'line_id': 19, 'received_qty': 20, 'default_sale_price': 280000},
      {'line_id': 20, 'received_qty': 300, 'default_sale_price': 6000},
    ]);
    expect(FakeApi.calls, contains('GET /me/badges'));
    expect(_location(router), '/nhan-hang/6/gia-bao');
    expect(FakeApi.container.read(receiptChecksProvider)[6], isNull);
    // Màn C02 đã đóng nên không tải lại phiếu vừa nhận.
    expect(FakeApi.calls.where((c) => c == 'GET /receipts/6').length, 1);
    await unmountApp(tester);
  });

  testWidgets(
    'C02, C03: dòng nhận thiếu có ô ghi chú, chỉ dòng thiếu gửi kèm',
    (tester) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/nhan-hang/6', routes: receiveRoutes);
      expect(_noteFields, findsNothing);

      await _fillReceived(tester, ['50', '30', '380', '40', '20', '300']);
      // Bắp cải thiếu 20 kg: hiện ô ghi chú.
      expect(_noteFields, findsOneWidget);
      expect(find.text('Ghi chú phần thiếu, không bắt buộc'), findsOneWidget);
      await tester.enterText(_noteFields, '  Xe giao thiếu 20 kg ');
      await tester.pump();

      // Sửa thành đủ thì ô ẩn; thiếu lại thì ghi chú cũ còn nguyên.
      await _fillReceived(tester, ['50', '30', '400']);
      expect(_noteFields, findsNothing);
      await _fillReceived(tester, ['50', '30', '380']);
      expect(
        tester.widget<TextField>(_noteFields).controller!.text,
        '  Xe giao thiếu 20 kg ',
      );

      await tester.tap(find.text('Cập nhật đã nhận hàng'));
      await _settle(tester);
      expect(
        find.text(
          'Bắp cải, nhận 380 trên 400 kg\nGhi chú: Xe giao thiếu 20 kg',
        ),
        findsOneWidget,
      );

      await tester.tap(find.text('Cập nhật'));
      await _settle(tester);
      final lines =
          (FakeApi.bodies['POST /receipts/6/receive']! as Map)['lines'];
      expect(lines[1], {
        'line_id': 16,
        'received_qty': 30,
        'default_sale_price': 340000,
      });
      expect(lines[2], {
        'line_id': 17,
        'received_qty': 380,
        'default_sale_price': 12000,
        'note': 'Xe giao thiếu 20 kg',
      });
      await unmountApp(tester);
    },
  );

  testWidgets(
    'C02, C03: ghi chú của vựa cho cả phiếu gửi kèm lần nhận, tải lại phiếu vẫn còn',
    (tester) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/nhan-hang/6', routes: receiveRoutes);
      expect(find.text('Ghi chú phiếu nhập'), findsOneWidget);
      await tester.enterText(_wholeNote, '  Xe tới trễ 1 tiếng ');
      await _fillReceived(tester, ['50', '30', '400', '40', '20', '300']);

      // Thương lái sửa phiếu, app lấy bản mới: ghi chú đang gõ còn nguyên.
      final checks = FakeApi.container.read(receiptChecksProvider.notifier);
      checks.attach(FakeApi.container.read(receiptChecksProvider)[6]!.receipt);
      await tester.pump();
      expect(
        tester.widget<TextField>(_wholeNote).controller!.text,
        '  Xe tới trễ 1 tiếng ',
      );

      await tester.tap(find.text('Cập nhật đã nhận hàng'));
      await _settle(tester);
      expect(find.text('Ghi chú'), findsOneWidget);
      expect(find.text('Xe tới trễ 1 tiếng'), findsOneWidget);

      await tester.tap(find.text('Cập nhật'));
      await _settle(tester);
      final body = FakeApi.bodies['POST /receipts/6/receive']! as Map;
      expect(body['note'], 'Xe tới trễ 1 tiếng');
      await unmountApp(tester);
    },
  );

  testWidgets('C02 điện thoại: ô ghi chú phiếu nhập nằm dưới các dòng hàng', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/nhan-hang/6', routes: receiveRoutes);
    await _scrollToEnd(tester);
    await tester.enterText(_wholeNote, 'Hàng để ở kho sau');
    await tester.pump();

    // Cuộn lên rồi xuống lại thì chữ vẫn còn.
    await tester.drag(find.byType(ListView), const Offset(0, 6000));
    await _settle(tester);
    await _scrollToEnd(tester);
    expect(
      tester.widget<TextField>(_wholeNote).controller!.text,
      'Hàng để ở kho sau',
    );
    expect(
      FakeApi.container.read(receiptChecksProvider)[6]!.sentNote,
      'Hàng để ở kho sau',
    );
    await unmountApp(tester);
  });

  testWidgets(
    'C02, C03: thương lái không nhập giá bán thì ô giá trống, vựa nhận được không cần giá',
    (tester) async {
      final detail = FakeApi.fixture('GET/receipts/6');
      final lines = (detail['data'] as Map<String, dynamic>)['lines'] as List;
      for (final i in [2, 5]) {
        (lines[i] as Map<String, dynamic>)['default_sale_price'] = null;
      }
      FakeApi.overrides['GET /receipts/6'] = (_) => _json(detail);
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/nhan-hang/6', routes: receiveRoutes);

      // Không lấy giá của lần nhập trước: chỉ dòng thương lái nhập giá mới điền sẵn.
      expect(find.text('95.000'), findsOneWidget);
      expect(find.text('12.000'), findsNothing);
      expect(find.text('6.000'), findsNothing);

      await _fillReceived(tester, ['50', '30', '400', '40', '20', '300']);
      await tester.tap(find.text('Cập nhật đã nhận hàng'));
      await _settle(tester);
      expect(find.text('Chưa có giá bán'), findsOneWidget);
      expect(
        find.text('Bắp cải, Hành lá. Lúc bán nhập giá tay.'),
        findsOneWidget,
      );

      await tester.tap(find.text('Cập nhật'));
      await _settle(tester);
      final sent =
          (FakeApi.bodies['POST /receipts/6/receive']! as Map)['lines'] as List;
      expect(sent[1], {
        'line_id': 16,
        'received_qty': 30,
        'default_sale_price': 340000,
      });
      expect(sent[2], {'line_id': 17, 'received_qty': 400});
      expect(sent[5], {'line_id': 20, 'received_qty': 300});
      await unmountApp(tester);
    },
  );

  testWidgets('C02 chỉ xem: dòng có ghi chú của vựa thì hiện dưới dòng', (
    tester,
  ) async {
    final detail = FakeApi.fixture('GET/receipts/3');
    final data = detail['data'] as Map<String, dynamic>;
    ((data['lines'] as List).first as Map<String, dynamic>)['stall_note'] =
        'Dập 2 bịch';
    FakeApi.overrides['GET /receipts/3'] = (_) => _json(detail);
    for (final size in [phoneSize, tabletSize]) {
      setScreenSize(tester, size);
      await pumpApp(tester, '/nhan-hang/3', routes: receiveRoutes);
      expect(find.text('Ghi chú của vựa: Dập 2 bịch'), findsOneWidget);
      // Thương lái không ghi gì thì không có dòng ghi chú nào của thương lái.
      expect(find.textContaining('Ghi chú của thương lái'), findsNothing);
      await unmountApp(tester);
    }
  });

  testWidgets(
    'C02 chỉ xem: hiện ghi chú của phiếu, và cả ghi chú của thương lái lẫn của vựa ở từng dòng',
    (tester) async {
      final detail = FakeApi.fixture('GET/receipts/3');
      final data = detail['data'] as Map<String, dynamic>;
      data['note'] = 'Giao trước 5 giờ sáng';
      data['receive_note'] = 'Xe tới trễ 1 tiếng';
      final lines = (data['lines'] as List).cast<Map<String, dynamic>>();
      lines[0]['note'] = 'Hàng loại 1';
      lines[0]['stall_note'] = 'Dập 2 bịch';
      lines[1]['note'] = 'Để riêng cho khách quen';
      FakeApi.overrides['GET /receipts/3'] = (_) => _json(detail);
      for (final size in [phoneSize, tabletSize]) {
        setScreenSize(tester, size);
        await pumpApp(tester, '/nhan-hang/3', routes: receiveRoutes);
        expect(
          find.text(
            'Ghi chú của thương lái cho cả phiếu: Giao trước 5 giờ sáng',
          ),
          findsOneWidget,
        );
        expect(
          find.text('Ghi chú lúc nhận hàng: Xe tới trễ 1 tiếng'),
          findsOneWidget,
        );
        // Hai ghi chú của cùng một dòng lưu riêng nên hiện cả hai.
        expect(find.text('Ghi chú của thương lái: Hàng loại 1'), findsOneWidget);
        expect(find.text('Ghi chú của vựa: Dập 2 bịch'), findsOneWidget);
        expect(
          find.text('Ghi chú của thương lái: Để riêng cho khách quen'),
          findsOneWidget,
        );
        await unmountApp(tester);
      }
    },
  );

  testWidgets(
    'C02: lúc kiểm hàng hiện ghi chú của phiếu và ghi chú thương lái ghi cho từng dòng',
    (tester) async {
      final detail = FakeApi.fixture('GET/receipts/6');
      final data = detail['data'] as Map<String, dynamic>;
      final lines = (data['lines'] as List).cast<Map<String, dynamic>>();
      lines[1]['note'] = 'Hàng loại 1, để riêng cho khách quen';
      FakeApi.overrides['GET /receipts/6'] = (_) => _json(detail);
      for (final size in [phoneSize, tabletSize]) {
        setScreenSize(tester, size);
        await pumpApp(tester, '/nhan-hang/6', routes: receiveRoutes);
        expect(
          find.text(
            'Ghi chú của thương lái cho cả phiếu: Hàng về khoảng 21 giờ',
          ),
          findsOneWidget,
        );
        expect(
          find.text(
            'Ghi chú của thương lái: Hàng loại 1, để riêng cho khách quen',
          ),
          findsOneWidget,
        );
        // Chỉ dòng có ghi chú mới hiện, năm dòng còn lại không có.
        expect(
          find.textContaining('Ghi chú của thương lái: '),
          findsOneWidget,
        );
        await unmountApp(tester);
      }
    },
  );

  testWidgets(
    'C02 tablet: dòng nhận thiếu vẫn giữ ghi chú của thương lái bên trên ô ghi chú phần thiếu',
    (tester) async {
      final detail = FakeApi.fixture('GET/receipts/6');
      final data = detail['data'] as Map<String, dynamic>;
      final lines = (data['lines'] as List).cast<Map<String, dynamic>>();
      lines[0]['note'] = 'Hàng loại 1';
      FakeApi.overrides['GET /receipts/6'] = (_) => _json(detail);
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/nhan-hang/6', routes: receiveRoutes);

      await _fillReceived(tester, ['48']);
      await tester.pump();
      expect(find.text('Ghi chú của thương lái: Hàng loại 1'), findsOneWidget);
      expect(_noteFields, findsOneWidget);

      // Vựa gõ lý do thiếu: gửi ở trường ghi chú của vựa, ghi chú của thương lái không đổi.
      await tester.enterText(_noteFields, 'Xe giao thiếu 2 bịch');
      await tester.pump();
      expect(find.text('Ghi chú của thương lái: Hàng loại 1'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets('C03: phiếu đã nhận ở máy khác thì báo lỗi và tải lại', (
    tester,
  ) async {
    FakeApi.overrides['POST /receipts/6/receive'] = (_) => _error(
      409,
      'RECEIPT_NOT_WAITING',
      'Phiếu này không còn ở trạng thái chờ nhận hàng.',
    );
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(tester, '/nhan-hang/6', routes: receiveRoutes);

    await _fillReceived(tester, ['50', '30', '400', '40', '20', '300']);
    await tester.tap(find.text('Cập nhật đã nhận hàng'));
    await _settle(tester);
    await tester.tap(find.text('Cập nhật'));
    await _settle(tester);

    expect(
      find.text('Phiếu này không còn ở trạng thái chờ nhận hàng.'),
      findsOneWidget,
    );
    expect(_location(router), '/nhan-hang/6');
    expect(
      FakeApi.calls.where((c) => c == 'GET /receipts/6').length,
      greaterThanOrEqualTo(2),
    );
    await unmountApp(tester);
  });

  testWidgets(
    'C03: mất mạng giữa chừng thì lần nhận nằm trong hàng chờ gửi, app tự gửi lại cùng mã',
    (tester) async {
      final keys = <String?>[];
      FakeApi.overrides['POST /receipts/6/receive'] = (req) {
        keys.add(req.headers['Idempotency-Key']);
        throw http.ClientException('offline');
      };
      setScreenSize(tester, tabletSize);
      final router = await pumpApp(
        tester,
        '/nhan-hang/6',
        routes: receiveRoutes,
      );

      await _fillReceived(tester, ['50', '30', '400', '40', '20', '300']);
      await tester.tap(find.text('Cập nhật đã nhận hàng'));
      await _settle(tester);
      await tester.tap(find.text('Cập nhật'));
      await _settle(tester);

      expect(
        find.textContaining('Đã ghi nhận hàng PN-081226-01 trên máy'),
        findsOneWidget,
      );
      expect(_location(router), '/nhan-hang');
      final op = FakeApi.container.read(outboxProvider).single;
      expect(op.kind, OutboxKind.receipt);
      expect(op.status, OutboxStatus.pending);
      expect(op.attempts, greaterThanOrEqualTo(1));
      // Mỗi lần gửi lại (có mạng lại thì app tự gửi) đều cùng một mã: máy chủ chỉ nhận một lần.
      expect(keys, isNotEmpty);
      expect(keys.toSet(), {op.id});
      await unmountApp(tester);
    },
  );

  testWidgets('C04: thống kê từng dòng, lưu giá cho lái gửi đúng dòng', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(
      tester,
      '/nhan-hang/5/gia-bao',
      routes: receiveRoutes,
    );

    expect(find.text('Giá cho lái PN-071226-02'), findsOneWidget);
    expect(
      find.text(
        'Còn 2 dòng chưa có giá cho lái. Hạn nhập là hết ngày 09/12/2026, tức 2 ngày từ lúc nhận hàng.',
      ),
      findsOneWidget,
    );
    // Su su và Cà tím thương lái đã chốt: không có ô nhập.
    expect(find.text('Thương lái đã chốt'), findsNWidgets(2));
    expect(find.byType(TextField), findsNWidgets(4));
    expect(find.text('154.909đ'), findsOneWidget);

    await tester.enterText(find.byType(TextField).at(2), '240000');
    await tester.enterText(find.byType(TextField).at(3), '4500');
    await tester.pump();
    await tester.tap(find.text('Lưu giá cho lái'));
    await _settle(tester);

    expect(FakeApi.bodies['PUT /receipts/5/bao-prices'], {
      'lines': [
        {'line_id': 13, 'bao_price': 240000},
        {'line_id': 14, 'bao_price': 4500},
      ],
    });
    expect(_location(router), '/nhan-hang');
    // Danh sách bên dưới tải lại sau khi lưu.
    expect(FakeApi.calls.where((c) => c == 'GET /receipts?tab=todo').length, 2);
    await unmountApp(tester);
  });

  testWidgets('C04: dòng thương lái vừa chốt thì báo lỗi và tải lại', (
    tester,
  ) async {
    const message =
        'Bắp cải: thương lái đã nhập giá vốn nên giá cho lái bị khóa, chỉ thương lái sửa.';
    FakeApi.overrides['PUT /receipts/5/bao-prices'] = (_) =>
        _error(409, 'BAO_PRICE_LOCKED', message);
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(
      tester,
      '/nhan-hang/5/gia-bao',
      routes: receiveRoutes,
    );

    // Điện thoại: dòng chưa có giá cho lái xếp lên đầu.
    await tester.enterText(find.byType(TextField).first, '240000');
    await tester.pump();
    await tester.tap(find.text('Lưu giá cho lái'));
    await _settle(tester);

    expect(find.text(message), findsOneWidget);
    expect(_location(router), '/nhan-hang/5/gia-bao');
    expect(
      FakeApi.calls.where((c) => c == 'GET /receipts/5/bao-prices').length,
      2,
    );
    await unmountApp(tester);
  });
}
