import 'dart:convert';

import 'package:app_sap/data/session.dart';
import 'package:app_sap/features/receive/receive_data.dart';
import 'package:app_sap/features/receive/routes.dart';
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

/// Đường dẫn của trang trên cùng, kể cả trang mở bằng `push`.
String _location(GoRouter router) => router.state.uri.path;

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

/// Điền số thực nhận cho cả 6 dòng của phiếu 6 trên tablet (ô thực nhận và ô giá xen kẽ).
Future<void> _fillReceived(WidgetTester tester, List<String> values) async {
  final fields = find.byType(TextField);
  for (var i = 0; i < values.length; i++) {
    await tester.enterText(fields.at(i * 2), values[i]);
  }
  await tester.pump();
}

void main() {
  setUpAppTests();
  setUp(ReceiptChecks.instance.clear);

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
      find.text('Ghi chú của đầu mối: Hàng về khoảng 21 giờ'),
      findsOneWidget,
    );
    expect(
      find.text('Đã nhận 07/12 21:40, còn 2 trên 6 dòng chưa có giá báo'),
      findsOneWidget,
    );
    expect(find.text('Hạn nhập giá báo: hết ngày 09/12'), findsOneWidget);
    expect(AppSession.instance.pendingReceipts, 2);

    await tester.tap(find.text('Nhập giá báo'));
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
    expect(find.text('Đủ giá báo, đầu mối đã hoàn tất'), findsNWidgets(2));

    await tester.tap(find.text('PN-061226-01'));
    await _settle(tester);
    expect(_location(router), '/nhan-hang/3');
    expect(find.text('Phiếu PN-061226-01'), findsOneWidget);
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

  testWidgets('C02, C03: nhận hàng gửi đủ mọi dòng rồi sang giá báo', (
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
    expect(ReceiptChecks.instance.of(6), isNull);
    await unmountApp(tester);
  });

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

  testWidgets('C03: mất mạng thì giữ hộp, báo lỗi và cho gửi lại', (
    tester,
  ) async {
    var attempts = 0;
    FakeApi.overrides['POST /receipts/6/receive'] = (_) {
      attempts++;
      throw http.ClientException('offline');
    };
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(tester, '/nhan-hang/6', routes: receiveRoutes);

    await _fillReceived(tester, ['50', '30', '400', '40', '20', '300']);
    await tester.tap(find.text('Cập nhật đã nhận hàng'));
    await _settle(tester);
    await tester.tap(find.text('Cập nhật'));
    await _settle(tester);

    expect(find.textContaining('Không kết nối được máy chủ'), findsOneWidget);
    expect(_location(router), '/nhan-hang/6/xac-nhan');
    await tester.tap(find.text('Thử lại'));
    await _settle(tester);
    expect(attempts, 2);
    await unmountApp(tester);
  });

  testWidgets('C04: thống kê từng dòng, lưu giá báo gửi đúng dòng', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(
      tester,
      '/nhan-hang/5/gia-bao',
      routes: receiveRoutes,
    );

    expect(find.text('Giá báo PN-071226-02'), findsOneWidget);
    expect(
      find.text(
        'Còn 2 dòng chưa có giá báo. Hạn nhập là hết ngày 09/12/2026, tức 2 ngày từ lúc nhận hàng.',
      ),
      findsOneWidget,
    );
    // Su su và Cà tím đầu mối đã chốt: không có ô nhập.
    expect(find.text('Đầu mối đã chốt'), findsNWidgets(2));
    expect(find.byType(TextField), findsNWidgets(4));
    expect(find.text('154.909đ'), findsOneWidget);

    await tester.enterText(find.byType(TextField).at(2), '240000');
    await tester.enterText(find.byType(TextField).at(3), '4500');
    await tester.pump();
    await tester.tap(find.text('Lưu giá báo'));
    await _settle(tester);

    expect(FakeApi.bodies['PUT /receipts/5/bao-prices'], {
      'lines': [
        {'line_id': 13, 'bao_price': 240000},
        {'line_id': 14, 'bao_price': 4500},
      ],
    });
    expect(_location(router), '/nhan-hang');
    await unmountApp(tester);
  });

  testWidgets('C04: dòng đầu mối vừa chốt thì báo lỗi và tải lại', (
    tester,
  ) async {
    const message =
        'Bắp cải: đầu mối đã nhập giá vốn nên giá báo bị khóa, chỉ đầu mối sửa.';
    FakeApi.overrides['PUT /receipts/5/bao-prices'] = (_) =>
        _error(409, 'BAO_PRICE_LOCKED', message);
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(
      tester,
      '/nhan-hang/5/gia-bao',
      routes: receiveRoutes,
    );

    // Điện thoại: dòng chưa có giá báo xếp lên đầu.
    await tester.enterText(find.byType(TextField).first, '240000');
    await tester.pump();
    await tester.tap(find.text('Lưu giá báo'));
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
