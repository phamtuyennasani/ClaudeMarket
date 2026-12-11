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
        builder: (_, s) => Text('Giá báo phiếu ${s.pathParameters['id']}'),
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

/// Hộp thư hai trang, mỗi trang 30 thông báo đã đọc ("Thông báo 1" tới "Thông báo 60"):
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
        'read_at': '2026-12-08T07:45:00+07:00',
        'created_at': '2026-12-08T07:00:00+07:00',
      },
  ],
  'unread_count': 0,
  'meta': {'current_page': page, 'last_page': 2, 'per_page': 30, 'total': 60},
};

int _pageOf(http.Request req) =>
    int.parse(req.url.queryParameters['page'] ?? '1');

/// Số lần đã gọi trang 2 của hộp thư.
int _page2Calls() =>
    FakeApi.calls.where((c) => c == 'GET /notifications?page=2').length;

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

  testWidgets('Thêm: thẻ ca và số thông báo chưa đọc lấy từ phiên', (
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
    expect(find.text('2 chưa đọc'), findsOneWidget);

    // Phiên đổi (ví dụ vừa đọc thông báo ở nơi khác) thì màn vẽ lại.
    FakeApi.session.setBadges(notificationsUnread: 0);
    await _settle(tester);
    expect(find.text('2 chưa đọc'), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('Thêm: dòng "Đơn hàng" mở danh sách đơn, đứng trước Báo cáo', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/them', routes: _routes);

    final orders = tester.getTopLeft(find.text('Đơn hàng'));
    final reports = tester.getTopLeft(find.text('Báo cáo của sạp'));
    expect(orders.dy, lessThan(reports.dy));
    await tester.tap(find.text('Đơn hàng'));
    await _settle(tester);
    // Mở chồng lên Thêm (push) để nút quay lại về Thêm.
    expect(find.text('Màn Đơn hàng'), findsOneWidget);
    await unmountApp(tester);
  });

  // ------------------------------------------------------------------ Báo cáo

  testWidgets('Báo cáo: số liệu 7 ngày, lô thiếu giá báo ghi "thiếu giá"', (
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
        '2 lô chưa có giá báo, lợi nhuận của sạp chưa tính các lô này.',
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
      expect(find.text('17,9% doanh thu của sạp'), findsOneWidget);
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
        'Lô Hành lá và Xà lách nhận 07/12 còn chờ giá báo, nên lợi nhuận '
        'hai sản phẩm này đang tạm tính theo giá báo đã có.',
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
    'Thông báo: bấm thông báo chưa đọc thì đánh dấu đã đọc và mở giá báo của phiếu',
    (tester) async {
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/thong-bao', routes: _routes);

      expect(find.text('2 thông báo chưa đọc'), findsOneWidget);
      expect(find.text('Có phiếu nhập hàng mới'), findsNWidgets(5));
      expect(
        find.text('Bắp cải, PN-071226-02: 9.000đ thành 9.500đ.'),
        findsOneWidget,
      );
      expect(FakeApi.sessionState.unreadNotifications, 2);

      await tester.tap(find.text('Đầu mối sửa giá báo'));
      await _settle(tester);

      expect(FakeApi.calls, contains('POST /notifications/$_baoNotice/read'));
      expect(_path(router), '/nhan-hang/5/gia-bao');
      expect(find.text('Giá báo phiếu 5'), findsOneWidget);
      expect(FakeApi.sessionState.unreadNotifications, 1);
      await unmountApp(tester);
    },
  );

  test('Thông báo đầu mối xác nhận ca: nhận đủ thì xanh, lệch thì cam', () {
    AppNotice confirmed(Map<String, dynamic> data) => AppNotice(
      id: 'n1',
      kind: 'shift.confirmed',
      title: 'Đầu mối đã xác nhận ca',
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

  testWidgets('Thông báo: phiếu mới mở đúng phiếu nhập', (tester) async {
    setScreenSize(tester, tabletSize);
    final router = await pumpApp(tester, '/thong-bao', routes: _routes);

    await tester.tap(find.text('PN-081226-01, 6 dòng hàng, chờ sạp nhận.'));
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
        find.textContaining('Phiếu nhập mới, giá báo, chốt ca'),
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

  testWidgets('Thông báo: "Đọc hết" gọi read-all và xóa số trên thanh dưới', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/thong-bao', routes: _routes);

    await tester.tap(find.text('Đọc hết'));
    await _settle(tester);

    expect(FakeApi.calls, contains('POST /notifications/read-all'));
    expect(find.text('Không có thông báo chưa đọc'), findsOneWidget);
    expect(find.text('Đọc hết'), findsNothing);
    expect(FakeApi.sessionState.unreadNotifications, 0);
    await unmountApp(tester);
  });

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
      final sub = c.listen(noticesProvider, (_, _) {});
      c.read(noticesProvider.notifier).markRead(notice);
      await pumpEventQueue();

      final data = c.read(noticesProvider).data!;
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
