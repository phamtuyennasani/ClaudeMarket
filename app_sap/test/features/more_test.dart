import 'dart:convert';

import 'package:app_sap/data/offline/local_store.dart';
import 'package:app_sap/data/push/push_controller.dart';
import 'package:app_sap/features/more/more_api.dart';
import 'package:app_sap/features/more/more_data.dart';
import 'package:app_sap/features/more/more_providers.dart';
import 'package:app_sap/features/more/routes.dart';
import 'package:app_sap/features/more/widgets/more_widgets.dart';
import 'package:app_sap/widgets/app_icon.dart';
import 'package:app_sap/widgets/display.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../smoke_paths/more.dart';
import '../support/test_app.dart';

/// Màn của nhóm khác mà thông báo mở tới: thay bằng chữ để kiểm đường dẫn.
final _routes = <RouteBase>[
  ...moreRoutes,
  GoRoute(path: '/ca', builder: (_, _) => const Text('Màn Ca')),
  GoRoute(path: '/don', builder: (_, _) => const Text('Màn Đơn hàng')),
  GoRoute(
    path: '/nhan-hang/:id',
    builder: (_, s) => Text('Phiếu ${s.pathParameters['id']}'),
    routes: [
      GoRoute(
        path: 'gia-bao',
        builder: (_, s) => Text('Giá cho lái phiếu ${s.pathParameters['id']}'),
      ),
    ],
  ),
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

/// Vùng cuộn dọc của trang (trang còn hàng nút lọc cuộn ngang).
final _vertical = find
    .byWidgetPredicate(
      (w) => w is Scrollable && w.axisDirection == AxisDirection.down,
    )
    .first;

String _path(GoRouter router) =>
    router.routerDelegate.currentConfiguration.uri.path;

const _receiptNotice = '1f913279-802a-4f18-a04d-5a0b9cbd8276';
const _baoNotice = '24af762f-5e61-4db1-a68c-e6aba688b7c8';

/// Thẻ Chưa xem có hai trang, mỗi trang 30 thông báo ("Thông báo 1" tới "Thông báo 60"):
/// trang đầu dài hơn màn nên phải cuộn mới tới cuối.
Map<String, dynamic> _noticePage(int page) => {
  'data': [
    for (var i = 1; i <= 30; i++)
      {
        'id': 'trang-$page-$i',
        'kind': 'announcement',
        'title': 'Thông báo ${(page - 1) * 30 + i}',
        'body': 'Chợ nghỉ bán ngày 01/01.',
        'data': <String, dynamic>{},
        'read_at': null,
        'created_at': '2026-12-08T07:00:00+07:00',
      },
  ],
  'unread_count': 60,
  'read_count': 0,
  'meta': {'current_page': page, 'last_page': 2, 'per_page': 30, 'total': 60},
};

int _pageOf(http.Request req) =>
    int.parse(req.url.queryParameters['page'] ?? '1');

/// Số lần đã gọi trang 2 của thẻ Chưa xem.
int _page2Calls() => FakeApi.calls
    .where((c) => c == 'GET /notifications?unread=1&page=2')
    .length;

/// Cuộn danh sách thông báo tới cuối.
Future<void> _scrollToEnd(WidgetTester tester) async {
  await tester.drag(find.byType(ListView), const Offset(0, -6000));
  await _settle(tester);
}

void main() {
  setUpAppTests();

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
    ('tablet hẹp', narrowTabletSize),
  ]) {
    for (final path in moreSmokePaths) {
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

  // ------------------------------------------------------------------ Thêm

  testWidgets('Thêm: thẻ ca và số thông báo chưa xem lấy từ phiên', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/them', routes: _routes);

    expect(find.text('Ca ngày 08/12'), findsOneWidget);
    expect(
      find.text(
        '6 đơn, doanh thu 13.069.800đ. Bấm để chốt ca và xem ca trước.',
      ),
      findsOneWidget,
    );
    expect(find.text('2 chưa xem'), findsOneWidget);

    // Phiên đổi (ví dụ vừa đọc thông báo ở nơi khác) thì màn vẽ lại.
    FakeApi.session.setBadges(notificationsUnread: 0);
    await _settle(tester);
    expect(find.text('2 chưa xem'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('Thêm: dòng "Đơn hàng" mở danh sách đơn, đứng trước Báo cáo', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/them', routes: _routes);

    final orders = tester.getTopLeft(find.text('Đơn hàng'));
    final reports = tester.getTopLeft(find.text('Báo cáo của vựa'));
    expect(orders.dy, lessThan(reports.dy));
    await tester.tap(find.text('Đơn hàng'));
    await _settle(tester);
    // Mở chồng lên Thêm (push) để nút quay lại về Thêm.
    expect(find.text('Màn Đơn hàng'), findsOneWidget);
    await unmountApp(tester);
  });

  // ------------------------------------------------------------------ Báo cáo

  testWidgets('Báo cáo: số liệu 7 ngày, lô thiếu giá cho lái ghi "thiếu giá"', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/bao-cao', routes: _routes);

    expect(FakeApi.calls, contains('GET /reports/summary?range=7d'));
    // Điện thoại: đầu trang ghi khoảng và số ca; ba nút lọc, ba thẻ.
    expect(find.text('03/12 đến 09/12/2026, 3 ca'), findsOneWidget);
    expect(find.text('7 ngày'), findsOneWidget);
    expect(find.text('Sản phẩm'), findsNWidgets(2)); // nút lọc và thẻ
    expect(find.text('Tổng quan'), findsOneWidget);
    expect(find.text('10 đơn'), findsOneWidget);
    expect(find.text('3 ca'), findsOneWidget);
    expect(find.text('24.749.800đ'), findsOneWidget);
    expect(find.text('gồm cả thu nợ'), findsOneWidget);
    expect(find.text('2.945.500đ'), findsOneWidget);
    expect(find.text('biên 11,9%'), findsOneWidget);
    // Ba cột doanh thu theo ca, ca 08/12 đang mở.
    expect(find.text('13,1'), findsOneWidget);
    expect(
      find.textContaining('Ca 08/12 đang mở nên cột còn thấp.'),
      findsOneWidget,
    );

    await tester.scrollUntilVisible(
      find.text('Xem thêm 1 lô'),
      300,
      scrollable: _vertical,
    );
    expect(
      find.text(
        '2 lô chưa có giá cho lái, lợi nhuận của vựa chưa tính các lô này.',
      ),
      findsOneWidget,
    );
    expect(find.text('905.000đ'), findsOneWidget);
    expect(find.text('đã bán 21 thùng'), findsOneWidget);
    expect(find.text('thiếu giá'), findsOneWidget);

    await tester.ensureVisible(find.text('Xem thêm 1 lô'));
    await _settle(tester);
    await tester.tap(find.text('Xem thêm 1 lô'));
    await _settle(tester);
    expect(find.text('thiếu giá'), findsNWidgets(2));
    expect(find.text('0đ'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets(
    'Báo cáo: chọn "Ca 08/12, đang mở" trong hộp lọc thì tải ca này',
    (tester) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/bao-cao', routes: _routes);

      await tester.tap(find.text('7 ngày'));
      await _settle(tester);
      expect(find.text('Lọc báo cáo'), findsOneWidget);
      await tester.tap(find.text('Ca 08/12, đang mở'));
      await _settle(tester);
      await tester.tap(find.text('Áp dụng'));
      await _settle(tester);

      expect(FakeApi.calls, contains('GET /reports/summary?range=shift'));
      expect(
        find.textContaining('Ca 08/12/2026, đang mở. Lợi nhuận bằng'),
        findsOneWidget,
      );
      expect(find.text('triệu đồng, ca 08/12 đang mở'), findsOneWidget);
      expect(find.text('6 đơn'), findsOneWidget);
      expect(find.text('13.069.800đ'), findsOneWidget);
      expect(find.text('biên 10,5%'), findsOneWidget);
      // Đổi thời gian là đang lọc: có nút xóa bộ lọc, bấm thì về 7 ngày.
      await tester.tap(find.text('Xóa bộ lọc'));
      await _settle(tester);
      expect(find.text('10 đơn'), findsOneWidget);
      expect(find.text('Xóa bộ lọc'), findsNothing);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'Báo cáo tablet: lọc Cà tím và khách sỉ bằng ô chọn có tìm kiếm, ô tích',
    (tester) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/bao-cao', routes: _routes);

      await tester.tap(find.text('Sản phẩm: tất cả'));
      await _settle(tester);
      // Ô chọn sản phẩm: danh sách lấy từ product_options, số bên phải là đã bán.
      await tester.tap(find.text('Tất cả sản phẩm'));
      await _settle(tester);
      expect(
        find.text('Đã chọn 0 trong 8. Số bên phải là đã bán trong kỳ.'),
        findsOneWidget,
      );
      expect(find.text('34 thùng'), findsOneWidget);
      await tester.enterText(find.byType(TextField).last, 'ca tim');
      await _settle(tester);
      expect(find.text('220 kg'), findsNothing); // Bắp cải đã ẩn
      await tester.tap(find.text('Cà tím').last);
      await _settle(tester);
      expect(
        find.text('Đã chọn 1 trong 8. Số bên phải là đã bán trong kỳ.'),
        findsOneWidget,
      );
      await tester.tapAt(const Offset(1100, 780)); // ra ngoài: đóng ô chọn
      await _settle(tester);

      await tester.tap(find.text('Tất cả khách'));
      await _settle(tester);
      await tester.tap(find.text('Tất cả khách sỉ'));
      await _settle(tester);
      await tester.tapAt(const Offset(1100, 30));
      await _settle(tester);
      // Ô đã chọn: nhãn "Cà tím" bấm × được, ô khách ghi "Tất cả khách sỉ".
      expect(
        find.descendant(of: find.byType(Dialog), matching: find.text('Cà tím')),
        findsOneWidget,
      );
      expect(find.text('Tất cả khách sỉ'), findsOneWidget);
      await tester.tap(find.text('Áp dụng'));
      await _settle(tester);

      expect(
        FakeApi.calls.last,
        'GET /reports/summary?range=7d&products%5B%5D=1&customers%5B%5D=wholesale',
      );
      expect(
        find.text('Cà tím, khách sỉ, 03/12 đến 09/12/2026'),
        findsOneWidget,
      );
      expect(find.text('Số đơn có Cà tím'), findsOneWidget);
      expect(find.text('của khách sỉ'), findsOneWidget);
      // Ô "Đã bán" và dòng Quán cơm Út Mười ở khối Theo khách.
      expect(find.text('13 thùng'), findsNWidgets(2));
      expect(find.text('260 kg'), findsOneWidget);
      expect(find.text('17,9% doanh thu của vựa'), findsOneWidget);
      expect(find.text('Doanh thu Cà tím theo ca'), findsOneWidget);
      expect(find.text('Theo lô'), findsOneWidget);
      expect(find.text('Lô nhận 05/12'), findsOneWidget);
      expect(find.text('Theo khách'), findsNWidgets(2)); // thẻ và khối
      expect(find.text('Quán cơm Út Mười'), findsOneWidget);

      await tester.tap(find.text('Xóa bộ lọc'));
      await _settle(tester);
      expect(find.text('10 đơn'), findsOneWidget);
      expect(find.text('Sản phẩm: tất cả'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets('Báo cáo tablet: thẻ Theo sản phẩm gộp phần sau thành "khác"', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    final base = FakeApi.fixture('GET/reports/summary@range=7d');
    final products = [...(base['by_product'] as List).cast<Map>()];
    FakeApi.overrides['GET /reports/summary'] = (_) => _json({
      ...base,
      'by_product': [
        ...products,
        for (final (i, name) in ['Khổ qua', 'Đậu bắp'].indexed)
          {
            ...products.last,
            'product_id': 90 + i,
            'name': name,
            'lots_missing_bao_price': 0,
          },
      ],
    }, 200);
    await pumpApp(tester, '/bao-cao?xem=san-pham', routes: _routes);

    expect(find.text('Phần trong doanh thu'), findsOneWidget);
    expect(find.text('46,1%'), findsOneWidget);
    expect(find.text('thiếu giá'), findsOneWidget); // Hành lá
    expect(
      find.text(
        'Lô Hành lá và Xà lách nhận 07/12 còn chờ giá cho lái, nên lợi nhuận '
        'hai sản phẩm này đang tạm tính theo giá cho lái đã có.',
      ),
      findsOneWidget,
    );
    // 10 sản phẩm: bảy đầu riêng, ba sau gộp; bấm dòng gộp thì hiện đủ.
    expect(find.text('3 sản phẩm khác'), findsOneWidget);
    expect(find.text('Khổ qua'), findsNothing);
    await tester.tap(find.text('3 sản phẩm khác'));
    await _settle(tester);
    expect(find.text('Khổ qua'), findsOneWidget);
    expect(find.text('3 sản phẩm khác'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('Báo cáo tablet: thẻ Theo khách có dòng cộng', (tester) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/bao-cao?xem=khach', routes: _routes);

    expect(find.text('Trả lúc mua'), findsOneWidget);
    expect(find.text('Không ghi tên'), findsOneWidget);
    expect(find.text('Khách sỉ'), findsNWidgets(3));
    expect(find.text('Cộng 7 ngày'), findsOneWidget);
    expect(find.text('17.393.800đ'), findsOneWidget);
    expect(find.text('7.356.000đ'), findsOneWidget);
    expect(
      find.textContaining('Tiền đã thu 18.393.800đ bằng phần trả lúc mua'),
      findsOneWidget,
    );
    await unmountApp(tester);
  });

  testWidgets('Báo cáo điện thoại: ngăn Chọn sản phẩm, rồi thẻ Khách', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/bao-cao', routes: _routes);

    await tester.tap(find.text('Sản phẩm').first);
    await _settle(tester);
    expect(find.text('Lọc báo cáo'), findsOneWidget);
    // Điện thoại chỉ hiện hai ca gần nhất và "Tháng 11".
    expect(find.text('Ca 05/12'), findsNothing);
    expect(find.text('Tháng 11'), findsOneWidget);
    await tester.tap(find.text('Tất cả sản phẩm'));
    await _settle(tester);
    expect(find.text('Chọn sản phẩm'), findsOneWidget);
    await tester.tap(find.text('Cà tím').last);
    await _settle(tester);
    expect(
      find.text('Đã chọn 1. Số bên phải là đã bán trong kỳ.'),
      findsOneWidget,
    );
    await tester.tap(find.text('Xong, 1 sản phẩm'));
    await _settle(tester);
    expect(find.text('Chọn sản phẩm'), findsNothing);
    await tester.tap(find.text('Áp dụng'));
    await _settle(tester);

    expect(
      FakeApi.calls.last,
      'GET /reports/summary?range=7d&products%5B%5D=1',
    );
    expect(find.text('Cà tím, 7 ngày'), findsOneWidget);
    expect(find.text('Lợi nhuận'), findsOneWidget);
    expect(find.text('Xóa lọc'), findsOneWidget);

    await tester.tap(find.text('Xóa lọc'));
    await _settle(tester);
    await tester.tap(find.text('Khách').last);
    await _settle(tester);
    expect(find.text('Trả lúc mua'), findsOneWidget);
    expect(find.text('tính theo ngày thu'), findsOneWidget);
    expect(
      find.text('2 đơn. Ghi nợ 5.060.000đ, thu nợ 1.000.000đ'),
      findsOneWidget,
    );
    expect(find.text('5 đơn, trả hết lúc mua'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets(
    'Báo cáo: ô Tổng chi và cột tiền chi màu cam cạnh cột doanh thu mỗi ca',
    (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/bao-cao', routes: _routes);

      // Tổng chi 7 ngày: 350.000 + 730.000 + 120.000 nháp của ca 08/12 đang mở.
      expect(find.text('Tổng chi'), findsOneWidget);
      expect(find.text('1.200.000đ'), findsOneWidget);
      expect(find.text('gồm 120.000đ nháp ca đang mở'), findsOneWidget);

      await tester.scrollUntilVisible(
        find.text('Doanh thu và chi theo ca'),
        200,
        scrollable: _vertical,
      );
      await _settle(tester);
      expect(find.text('Tiền chi'), findsOneWidget);
      // Ba cột doanh thu và ba cột chi (triệu đồng).
      expect(find.text('13,1'), findsOneWidget);
      expect(find.text('0,4'), findsOneWidget);
      expect(find.text('0,7'), findsOneWidget);
      expect(find.text('0,1'), findsOneWidget);
      // Cột trong biểu đồ (ô màu của chú thích nằm ngoài).
      Finder bars(Color color) => find.descendant(
        of: find.byType(ReportBarChart),
        matching: find.byWidgetPredicate(
          (w) =>
              w is Container &&
              w.decoration is BoxDecoration &&
              (w.decoration! as BoxDecoration).color == color,
        ),
      );
      expect(bars(MoreColors.barSpent), findsNWidgets(2));
      expect(bars(MoreColors.barSpentOpen), findsOneWidget);
      expect(
        find.textContaining('Cột chi của ca đang mở là khoản chi đã lưu nháp.'),
        findsOneWidget,
      );
      await unmountApp(tester);
    },
  );

  testWidgets(
    'Báo cáo: tablet có hai hàng ô số liệu, hàng dưới là tiền mặt, chuyển khoản, tổng chi',
    (tester) async {
      setScreenSize(tester, tabletSize);
      await pumpApp(tester, '/bao-cao', routes: _routes);

      double top(String text) => tester.getTopLeft(find.text(text)).dy;
      // Ô số liệu đứng trước chú thích màu của biểu đồ (cũng có chữ "Doanh thu").
      double left(String text) => tester.getTopLeft(find.text(text).first).dx;
      expect(top('Số đơn'), top('Lợi nhuận của vựa'));
      expect(top('Thu tiền mặt'), greaterThan(top('Số đơn')));
      expect(top('Thu chuyển khoản'), top('Thu tiền mặt'));
      expect(top('Tổng chi'), top('Thu tiền mặt'));
      // Hai hàng thẳng cột.
      expect(left('Thu tiền mặt'), left('Số đơn'));
      expect(left('Thu chuyển khoản'), left('Doanh thu'));
      expect(find.text('Doanh thu và chi theo ca'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets('Báo cáo: tiền đã thu tách thu tiền mặt và thu chuyển khoản', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/bao-cao', routes: _routes);

    // 18.393.800đ = 14.837.800đ tiền mặt + 3.556.000đ chuyển khoản.
    expect(find.text('Thu tiền mặt'), findsOneWidget);
    expect(find.text('14.837.800đ'), findsOneWidget);
    expect(find.text('81% tiền đã thu'), findsOneWidget);
    expect(find.text('Thu chuyển khoản'), findsOneWidget);
    expect(find.text('3.556.000đ'), findsOneWidget);
    expect(find.text('19% tiền đã thu'), findsOneWidget);

    // Thẻ Khách: cùng hai ô, mỗi khách ghi phần tiền mặt, chuyển khoản.
    await tester.tap(find.text('Khách').last);
    await _settle(tester);
    expect(find.text('Thu tiền mặt'), findsOneWidget);
    expect(find.text('3.556.000đ'), findsOneWidget);
    expect(
      find.text('Thu tiền mặt 12.837.800đ, chuyển khoản 500.000đ'),
      findsOneWidget,
    );
    expect(
      find.text('Thu tiền mặt 2.000.000đ, chuyển khoản 1.000.000đ'),
      findsOneWidget,
    );
    expect(find.text('Thu chuyển khoản 2.056.000đ'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('Báo cáo: tablet, bảng khách có cột thu tiền mặt, chuyển khoản', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    await pumpApp(tester, '/bao-cao', routes: _routes);
    await tester.tap(find.text('Theo khách'));
    await _settle(tester);

    // Hai ô số liệu ở đầu và hai cột của bảng.
    expect(find.text('Thu tiền mặt'), findsNWidgets(2));
    expect(find.text('Thu chuyển khoản'), findsNWidgets(2));
    expect(find.text('12.837.800đ'), findsOneWidget);
    expect(find.text('2.056.000đ'), findsWidgets);
    expect(
      find.textContaining(
        'gồm tiền mặt 14.837.800đ và chuyển khoản 3.556.000đ.',
      ),
      findsOneWidget,
    );
    await unmountApp(tester);
  });

  testWidgets(
    'Báo cáo: đang lọc hoặc máy chủ cũ chưa gửi tiền chi thì không có ô và cột chi',
    (tester) async {
      setScreenSize(tester, phoneSize);
      // Lọc khách: khoản chi là của cả ca nên không hiện.
      FakeApi.overrides['GET /reports/summary'] = (_) => _json(
        FakeApi.fixture('GET/reports/summary@customers[]=1&range=7d'),
        200,
      );
      await pumpApp(tester, '/bao-cao', routes: _routes);
      expect(find.text('Tổng chi'), findsNothing);
      expect(find.text('Tiền chi'), findsNothing);
      await unmountApp(tester);

      // Máy chủ cũ: không có `spent`.
      final old = FakeApi.fixture('GET/reports/summary@range=7d');
      (old['summary'] as Map).remove('spent');
      for (final r in (old['revenue_by_shift'] as List).cast<Map>()) {
        r.remove('spent');
      }
      FakeApi.overrides['GET /reports/summary'] = (_) => _json(old, 200);
      await pumpApp(tester, '/bao-cao', routes: _routes);
      expect(find.text('Tổng chi'), findsNothing);
      expect(find.text('Doanh thu theo ca'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets('Báo cáo: danh sách lô bị cắt thì báo chưa đủ', (tester) async {
    setScreenSize(tester, tabletSize);
    FakeApi.overrides['GET /reports/summary'] = (_) => _json({
      ...FakeApi.fixture('GET/reports/summary@range=7d'),
      'profit_by_lot_truncated_at': 2000,
    }, 200);
    await pumpApp(tester, '/bao-cao', routes: _routes);

    await tester.ensureVisible(find.text('Xem thêm 1 lô'));
    await _settle(tester);
    await tester.tap(find.text('Xem thêm 1 lô'));
    await _settle(tester);
    expect(
      find.text('Danh sách chưa đủ: chỉ tải 2.000 lô đầu.'),
      findsOneWidget,
    );
    await unmountApp(tester);
  });

  testWidgets('Báo cáo: mất mạng thì báo lỗi và cho thử lại', (tester) async {
    setScreenSize(tester, phoneSize);
    FakeApi.overrides['GET /reports/summary'] = (_) =>
        throw http.ClientException('offline');
    await pumpApp(tester, '/bao-cao', routes: _routes);

    expect(find.text('Mất kết nối'), findsOneWidget);
    FakeApi.overrides.clear();
    await tester.tap(find.text('Thử lại'));
    await _settle(tester);
    expect(find.text('10 đơn'), findsOneWidget);
    await unmountApp(tester);
  });

  // ------------------------------------------------------------------ Thông báo

  testWidgets(
    'Thông báo: bấm thông báo chưa đọc thì đánh dấu đã đọc và mở giá cho lái của phiếu',
    (tester) async {
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/thong-bao', routes: _routes);

      expect(find.text('2 thông báo chưa xem'), findsOneWidget);
      expect(find.text('Chưa xem, 2'), findsOneWidget);
      expect(find.text('Đã xem, 4'), findsOneWidget);
      // Thẻ Chưa xem chỉ có hai thông báo chưa xem.
      expect(find.text('Có phiếu nhập hàng mới'), findsOneWidget);
      expect(
        find.text('Bắp cải, PN-071226-02: 9.000đ thành 9.500đ.'),
        findsOneWidget,
      );
      expect(FakeApi.sessionState.unreadNotifications, 2);

      await tester.tap(find.text('Thương lái sửa giá cho lái'));
      await _settle(tester);

      expect(FakeApi.calls, contains('POST /notifications/$_baoNotice/read'));
      expect(_path(router), '/nhan-hang/5/gia-bao');
      expect(find.text('Giá cho lái phiếu 5'), findsOneWidget);
      expect(FakeApi.sessionState.unreadNotifications, 1);
      await unmountApp(tester);
    },
  );

  test('thương lái phân lại hàng: bấm vào mở lô, không mở phiếu nhập', () {
    final n = AppNotice(
      id: 'n',
      kind: 'lot.repacked',
      title: 'Thương lái phân lại hàng',
      body: '',
      data: const {'lot_id': 7, 'receipt_id': 3},
      createdAt: DateTime(2026, 12, 8, 8),
      readAt: null,
    );
    expect(n.route, '/ton-kho/7');
    expect(n.icon, AppIcons.package);
    expect(n.tone, TagTone.orange);
  });

  test('Thông báo thương lái xác nhận ca: nhận đủ thì xanh, lệch thì cam', () {
    AppNotice confirmed(Map<String, dynamic> data) => AppNotice(
      id: 'n1',
      kind: 'shift.confirmed',
      title: 'Thương lái đã xác nhận ca',
      body: '',
      data: data,
      readAt: null,
      createdAt: DateTime(2026, 12, 9),
    );

    final matched = confirmed({'shift_id': 3, 'diff': 0});
    expect(matched.icon, AppIcons.check);
    expect(matched.tone, TagTone.success);
    expect(matched.route, '/ca');

    final short = confirmed({'shift_id': 3, 'diff': -50000});
    expect(short.icon, AppIcons.alert);
    expect(short.tone, TagTone.orange);

    final over = confirmed({'shift_id': 3, 'diff': 20000});
    expect(over.tone, TagTone.orange);

    // Máy chủ không gửi phần chênh thì coi như khớp.
    expect(confirmed({'shift_id': 3}).tone, TagTone.success);
  });

  test(
    'Thông báo tiền chuyển khoản về: đủ thì xanh, thiếu dư thì cam, mở đúng chứng từ',
    () {
      AppNotice notice(String kind, Map<String, dynamic> data) => AppNotice(
        id: 'n1',
        kind: kind,
        title: 'Đã nhận chuyển khoản 680.000đ',
        body: '',
        data: data,
        readAt: null,
        createdAt: DateTime(2026, 12, 9),
      );

      final sale = notice('transfer.received', {
        'sale_id': 11,
        'bank_transfer_id': 3,
      });
      expect(sale.icon, AppIcons.check);
      expect(sale.tone, TagTone.success);
      expect(sale.route, '/don/11');

      final collection = notice('transfer.mismatch', {
        'collection_id': 9,
        'customer_id': 1,
        'bank_transfer_id': 4,
      });
      expect(collection.icon, AppIcons.alert);
      expect(collection.tone, TagTone.orange);
      expect(collection.route, '/khach/1');

      // Thương lái ghi vào sổ nợ trên CRM: mở sổ nợ của khách.
      for (final (kind, icon, tone) in [
        ('debt.collected', AppIcons.coins, TagTone.success),
        ('debt.adjusted', AppIcons.edit, TagTone.orange),
        ('debt.collection_reversed', AppIcons.undo, TagTone.orange),
      ]) {
        final debt = notice(kind, {'customer_id': 1});
        expect(debt.icon, icon);
        expect(debt.tone, tone);
        expect(debt.route, '/khach/1');
      }

      // Thương lái sửa đơn, ghi khách trả hàng trên CRM: mở đơn.
      for (final (kind, icon) in [
        ('sale.updated', AppIcons.edit),
        ('sale.returned', AppIcons.undo),
      ]) {
        final order = notice(kind, {'sale_id': 11});
        expect(order.icon, icon);
        expect(order.tone, TagTone.orange);
        expect(order.route, '/don/11');
      }
    },
  );

  test('Thông báo phần hàng nhận dư: có phiếu mới thì mở thẳng màn về giá', () {
    AppNotice notice(String kind) => AppNotice(
      id: 'n1',
      kind: kind,
      title: '',
      body: '',
      data: {'receipt_id': 12},
      readAt: null,
      createdAt: DateTime(2026, 12, 9),
    );

    final created = notice('receipt.over_created');
    expect(created.icon, AppIcons.truck);
    expect(created.tone, TagTone.blue);
    expect(created.route, '/nhan-hang/12/gia-bao');

    final dismissed = notice('receipt.over_dismissed');
    expect(dismissed.icon, AppIcons.alert);
    expect(dismissed.tone, TagTone.orange);
    expect(dismissed.route, '/nhan-hang/12');
  });

  testWidgets('Thông báo: phiếu mới mở đúng phiếu nhập', (tester) async {
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(tester, '/thong-bao', routes: _routes);

    await tester.tap(find.text('PN-081226-01, 6 dòng hàng, chờ vựa nhận.'));
    await _settle(tester);

    expect(FakeApi.calls, contains('POST /notifications/$_receiptNotice/read'));
    expect(_path(router), '/nhan-hang/6');
    await unmountApp(tester);
  });

  group('Tài khoản: công tắc thông báo đẩy', () {
    const pushId = '11111111-2222-4333-8444-555555555555';
    final pushSwitch = find.byWidgetPredicate(
      (w) => w is MoreSwitch && w.semanticLabel == 'Nhận thông báo đẩy',
    );

    testWidgets('tắt thì gỡ máy này khỏi máy chủ, bật lại thì gửi mã máy', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      (FakeApi.container.read(pushIdStoreProvider) as MemoryLocalStore)
              .data[PushController.installationKey] =
          pushId;
      FakeApi.overrides['PUT /me/push-installations/$pushId'] = (_) =>
          _json({'installation_id': pushId}, 200);
      FakeApi.overrides['DELETE /me/push-installations/$pushId'] = (_) =>
          _json({'message': 'Đã gỡ đăng ký nhận thông báo của máy này.'}, 200);
      await FakeApi.container
          .read(pushControllerProvider)
          .start(GoRouter(routes: _routes));
      await pumpApp(tester, '/tai-khoan', routes: _routes);
      await _settle(tester);

      expect(find.text('Nhận thông báo đẩy'), findsOneWidget);
      expect(
        find.textContaining('Phiếu nhập mới, giá cho lái, chốt ca'),
        findsOneWidget,
      );

      await tester.ensureVisible(pushSwitch);
      await tester.tap(pushSwitch);
      await _settle(tester);
      expect(FakeApi.calls, contains('DELETE /me/push-installations/$pushId'));
      expect(
        find.text(
          'Đã tắt thông báo đẩy. Thông báo vẫn có trong mục Thông báo.',
        ),
        findsOneWidget,
      );
      expect(find.textContaining('Đang tắt. Thông báo vẫn có'), findsOneWidget);

      FakeApi.calls.clear();
      await tester.tap(pushSwitch);
      await _settle(tester);
      expect(FakeApi.calls, contains('PUT /me/push-installations/$pushId'));
      expect(find.text('Đã bật thông báo đẩy trên máy này.'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('bản cài chưa có Firebase: công tắc mờ, bấm không làm gì', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/tai-khoan', routes: _routes);
      await _settle(tester);

      expect(
        find.textContaining('Bản cài này chưa có thông báo đẩy'),
        findsOneWidget,
      );
      await tester.ensureVisible(pushSwitch);
      await tester.tap(pushSwitch);
      await _settle(tester);
      expect(
        FakeApi.calls.where((c) => c.contains('push-installations')),
        isEmpty,
      );
      await unmountApp(tester);
    });
  });

  testWidgets(
    'Thông báo: "Đã xem hết" gọi read-all, thẻ Chưa xem trống và xóa số trên thanh dưới',
    (tester) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/thong-bao', routes: _routes);
      FakeApi.calls.clear();

      await tester.tap(find.text('Đã xem hết'));
      await _settle(tester);

      expect(FakeApi.calls, contains('POST /notifications/read-all'));
      // Thẻ Đã xem tải lại để có các thông báo vừa xem.
      expect(FakeApi.calls, contains('GET /notifications?read=1'));
      expect(find.text('Không có thông báo chưa xem'), findsOneWidget);
      expect(find.text('Đã xem hết thông báo'), findsOneWidget);
      expect(find.text('Chưa xem, 0'), findsOneWidget);
      expect(find.text('Đã xem hết'), findsNothing);
      expect(FakeApi.sessionState.unreadNotifications, 0);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'Thông báo: thẻ Đã xem chỉ có thông báo đã xem, bấm vào thì mở chứng từ',
    (tester) async {
      setScreenSize(tester, tabletSize);
      final router = await pumpApp(tester, '/thong-bao', routes: _routes);
      expect(FakeApi.calls, contains('GET /notifications?unread=1'));
      expect(FakeApi.calls, contains('GET /notifications?read=1'));

      await tester.tap(find.text('Đã xem, 4'));
      await _settle(tester);
      expect(find.text('Có phiếu nhập hàng mới'), findsNWidgets(4));
      expect(find.text('Thương lái sửa giá cho lái'), findsNothing);
      // Chưa xem vẫn là 2, nút đánh dấu vẫn còn.
      expect(find.text('Chưa xem, 2'), findsOneWidget);
      expect(find.text('Đánh dấu đã xem hết'), findsOneWidget);

      FakeApi.calls.clear();
      await tester.tap(find.text('PN-071226-02, 6 dòng hàng, chờ vựa nhận.'));
      await _settle(tester);
      // Đã xem rồi nên không gọi đánh dấu lần nữa.
      expect(FakeApi.calls.where((c) => c.endsWith('/read')), isEmpty);
      expect(_path(router), '/nhan-hang/5');
      await unmountApp(tester);
    },
  );

  testWidgets(
    'Thông báo: thông báo không có chứng từ thì ở lại màn, thẻ Đã xem tải lại',
    (tester) async {
      final unread = FakeApi.fixture('GET/notifications@unread=1');
      (unread['data'] as List).add({
        'id': 'thong-bao-chung',
        'kind': 'announcement',
        'title': 'Chợ nghỉ bán ngày 01/01',
        'body': 'Vựa nghỉ bán cả ngày.',
        'data': <String, dynamic>{},
        'read_at': null,
        'created_at': '2026-12-08T06:00:00+07:00',
      });
      unread['unread_count'] = 3;
      final read = FakeApi.fixture('GET/notifications@read=1');
      FakeApi.overrides['GET /notifications'] = (req) => _json(
        req.url.queryParameters.containsKey('unread') ? unread : read,
        200,
      );
      FakeApi.overrides['POST /notifications/thong-bao-chung/read'] = (_) =>
          _json({'unread_count': 2}, 200);
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/thong-bao', routes: _routes);
      expect(find.text('Chưa xem, 3'), findsOneWidget);
      FakeApi.calls.clear();

      await tester.tap(find.text('Chợ nghỉ bán ngày 01/01'));
      await _settle(tester);
      expect(_path(router), '/thong-bao');
      expect(
        FakeApi.calls,
        contains('POST /notifications/thong-bao-chung/read'),
      );
      expect(FakeApi.calls, contains('GET /notifications?read=1'));
      // Dòng vẫn ở thẻ Chưa xem (đã mờ) tới lần tải sau, số trên thẻ đổi ngay.
      expect(find.text('Chợ nghỉ bán ngày 01/01'), findsOneWidget);
      expect(find.text('Chưa xem, 2'), findsOneWidget);
      expect(find.text('Đã xem, 5'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'Thông báo: mở từ push (?id=) thì tải thông báo rồi mở chứng từ',
    (tester) async {
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(
        tester,
        '/thong-bao?id=$_baoNotice',
        routes: _routes,
      );
      await _settle(tester);

      expect(FakeApi.calls, contains('GET /notifications/$_baoNotice'));
      expect(FakeApi.calls, contains('POST /notifications/$_baoNotice/read'));
      expect(_path(router), '/nhan-hang/5/gia-bao');
      await unmountApp(tester);
    },
  );

  test(
    'Thông báo: bấm thông báo đẩy lúc danh sách còn đang tải, danh sách về sau vẫn hiện là đã đọc',
    () async {
      // Danh sách máy chủ trả vẫn ghi thông báo này chưa đọc (gửi đi trước lệnh đánh dấu đã đọc).
      final notice = await fetchNotice(_baoNotice);
      final c = FakeApi.container;
      final tab = noticesProvider(NoticeTab.unread);
      final sub = c.listen(tab, (_, _) {});
      await c.read(tab.notifier).markRead(notice);
      await pumpEventQueue();

      final data = c.read(tab).data!;
      expect(data.items.firstWhere((n) => n.id == _baoNotice).read, isTrue);
      expect(data.unreadCount, 1);
      sub.close();
    },
  );

  testWidgets('Thông báo: cuộn tới cuối thì tự tải trang sau, không có nút', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    FakeApi.overrides['GET /notifications'] = (req) =>
        _json(_noticePage(_pageOf(req)), 200);
    await pumpApp(tester, '/thong-bao', routes: _routes);

    // Trang đầu dài hơn màn: chưa cuộn thì chưa gọi trang sau.
    expect(find.text('Thông báo 1'), findsOneWidget);
    expect(find.text('Thông báo 31'), findsNothing);
    expect(_page2Calls(), 0);
    expect(find.text('Xem thêm thông báo'), findsNothing);

    await _scrollToEnd(tester);
    expect(_page2Calls(), 1);
    expect(find.text('Thông báo 31'), findsOneWidget);
    expect(find.text('Thông báo 60'), findsOneWidget);
    expect(find.text('Xem thêm thông báo'), findsNothing);

    // Hết trang: cuộn tới cuối lần nữa không gọi gì thêm.
    await _scrollToEnd(tester);
    expect(_page2Calls(), 1);
    expect(FakeApi.calls, isNot(contains('GET /notifications?page=3')));
    await unmountApp(tester);
  });

  testWidgets(
    'Thông báo: kéo liền tay qua chỗ tải trang sau thì danh sách không nhảy',
    (tester) async {
      setScreenSize(tester, phoneSize);
      FakeApi.overrides['GET /notifications'] = (req) =>
          _json(_noticePage(_pageOf(req)), 200);
      await pumpApp(tester, '/thong-bao', routes: _routes);

      double offset() =>
          tester.state<ScrollableState>(_vertical).position.pixels;
      final gesture = await tester.startGesture(
        tester.getCenter(find.byType(ListView)),
      );
      // Đoạn kéo đầu chỉ để máy nhận ra là đang cuộn, chưa làm danh sách chạy.
      await gesture.moveBy(const Offset(0, -40));
      await tester.pump();
      var last = 0.0;
      for (var i = 0; i < 12; i++) {
        await gesture.moveBy(const Offset(0, -200));
        await _settle(tester);
        expect(offset(), greaterThan(last), reason: 'lần kéo thứ ${i + 1}');
        last = offset();
      }
      await gesture.up();
      await _settle(tester);

      expect(_page2Calls(), 1);
      expect(find.text('Thông báo 31'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'Thông báo: tải trang sau lỗi thì hiện "Thử lại", không tự gọi lại',
    (tester) async {
      setScreenSize(tester, phoneSize);
      var offline = true;
      FakeApi.overrides['GET /notifications'] = (req) {
        final page = _pageOf(req);
        if (page == 2 && offline) throw http.ClientException('offline');
        return _json(_noticePage(page), 200);
      };
      await pumpApp(tester, '/thong-bao', routes: _routes);

      await _scrollToEnd(tester);
      expect(_page2Calls(), 1);
      expect(find.text('Thử lại'), findsOneWidget);
      // Trang đầu vẫn hiện.
      expect(find.text('Thông báo 30'), findsOneWidget);
      expect(find.text('Thông báo 31'), findsNothing);

      // Cuộn lên rồi xuống lại tới cuối: không tự gọi lại.
      await tester.drag(find.byType(ListView), const Offset(0, 6000));
      await _settle(tester);
      await _scrollToEnd(tester);
      expect(_page2Calls(), 1);

      offline = false;
      await tester.ensureVisible(find.text('Thử lại'));
      await _settle(tester);
      await tester.tap(find.text('Thử lại'));
      await _settle(tester);
      expect(_page2Calls(), 2);
      expect(find.text('Thông báo 31'), findsOneWidget);
      expect(find.text('Thử lại'), findsNothing);
      await unmountApp(tester);
    },
  );

  // ------------------------------------------------------------------ Tài khoản

  testWidgets('Tài khoản: thông tin từ phiên, đăng xuất máy khác', (
    tester,
  ) async {
    setScreenSize(tester, tabletSize);
    FakeApi.session.signInForTest({
      ...FakeApi.fixture('GET/me'),
      'other_devices': [
        {
          'id': 7,
          'name': 'iPad',
          'device_type': 'tablet',
          'platform': 'ios',
          'logged_in_at': '2026-12-08T05:48:00+07:00',
          'last_used_at': '2026-12-08T13:40:00+07:00',
          'is_current': false,
        },
      ],
    });
    FakeApi.overrides['DELETE /me/devices/7'] = (_) =>
        _json({'message': 'Đã đăng xuất máy đó.'}, 200);
    await pumpApp(tester, '/tai-khoan', routes: _routes);

    expect(find.text('Trần Thị Mai'), findsWidgets);
    expect(find.text('Đăng nhập bằng số 0935 555 447'), findsOneWidget);
    expect(find.text('Sạp A1'), findsOneWidget);
    expect(find.textContaining('sandbox, đăng nhập từ 12:01'), findsOneWidget);
    expect(find.text('1 máy'), findsOneWidget);
    expect(find.text('iPad'), findsOneWidget);

    await tester.tap(find.text('Đăng xuất'));
    await _settle(tester);
    expect(find.text('Đăng xuất iPad?'), findsOneWidget);
    await tester.tap(find.text('Đăng xuất').last);
    await _settle(tester);

    expect(FakeApi.calls, contains('DELETE /me/devices/7'));
    expect(FakeApi.calls.last, 'GET /me');
    expect(find.text('Không có'), findsOneWidget);
    expect(find.text('Đã đăng xuất iPad.'), findsOneWidget);
    await unmountApp(tester);
  });

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet hẹp', narrowTabletSize),
  ]) {
    testWidgets('$name: Tài khoản có máy khác tên dài không tràn', (
      tester,
    ) async {
      setScreenSize(tester, size);
      final errors = captureFlutterErrors();
      final me = FakeApi.fixture('GET/me');
      FakeApi.session.signInForTest({
        ...me,
        'device': {
          ...(me['device'] as Map<String, dynamic>),
          'name': 'Điện thoại Android (trình duyệt)',
        },
        'other_devices': [
          for (final id in [7, 8])
            {
              'id': id,
              'name': 'Tablet Android (trình duyệt) quầy sau',
              'device_type': 'tablet',
              'logged_in_at': '2026-12-05T05:48:00+07:00',
              'is_current': false,
            },
        ],
      });
      await pumpApp(tester, '/tai-khoan', routes: _routes);
      await tester.pump(const Duration(seconds: 1));

      expect(find.text('2 máy'), findsOneWidget);
      await unmountApp(tester);
      expect(errors, isEmpty, reason: errors.join('\n\n'));
    });
  }

  testWidgets(
    'Tài khoản: sai mật khẩu đang dùng thì báo dưới ô; đổi xong tắt vân tay',
    (tester) async {
      setScreenSize(tester, tabletSize);
      await FakeApi.session.enableBiometric();
      final keys = <String?>[];
      var wrong = true;
      FakeApi.overrides['PUT /me/password'] = (req) {
        keys.add(req.headers['Idempotency-Key']);
        return wrong
            ? _json({
                'message': 'Mật khẩu hiện tại không đúng.',
                'code': 'CURRENT_PASSWORD_INVALID',
              }, 422)
            : _json({
                'message': 'Đã đổi mật khẩu.',
                'revoked_devices': 1,
                'biometric_reset_required': true,
              }, 200);
      };
      await pumpApp(tester, '/tai-khoan', routes: _routes);

      Future<void> fillAndSubmit(String current) async {
        final fields = find.byType(TextField);
        await tester.enterText(fields.at(0), current);
        await tester.enterText(fields.at(1), 'matkhau-moi-2026');
        await tester.enterText(fields.at(2), 'matkhau-moi-2026');
        await tester.tap(find.text('Đổi mật khẩu').last);
        await _settle(tester);
      }

      await fillAndSubmit('sai-mat-khau');
      expect(FakeApi.bodies['PUT /me/password'], {
        'current_password': 'sai-mat-khau',
        'password': 'matkhau-moi-2026',
        'password_confirmation': 'matkhau-moi-2026',
      });
      expect(find.text('Mật khẩu hiện tại không đúng.'), findsOneWidget);
      expect(FakeApi.sessionState.biometricEnabled, isTrue);

      wrong = false;
      await fillAndSubmit('matkhau-thu-nghiem');
      expect(keys, hasLength(2));
      expect(keys[0], isNotEmpty);
      expect(keys[1], keys[0]);
      expect(find.text('Mật khẩu hiện tại không đúng.'), findsNothing);
      expect(FakeApi.sessionState.biometricEnabled, isFalse);
      expect(
        find.text(
          'Đã đổi mật khẩu. 1 máy khác đã bị đăng xuất. '
          'Muốn đăng nhập bằng vân tay thì bật lại.',
        ),
        findsOneWidget,
      );
      expect(FakeApi.calls, contains('GET /me'));
      // Lúc đăng nhập không ghi nhớ: phiên lại hết hạn sau 16 giờ.
      expect(FakeApi.bodies['PUT /auth/remember'], {'remember': false});
      await unmountApp(tester);
    },
  );
}
