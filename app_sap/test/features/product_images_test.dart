import 'dart:convert';

import 'package:app_sap/api/api_client.dart';
import 'package:app_sap/api/api_config.dart';
import 'package:app_sap/features/more/routes.dart';
import 'package:app_sap/features/orders/routes.dart';
import 'package:app_sap/features/receive/routes.dart';
import 'package:app_sap/features/shift/routes.dart';
import 'package:app_sap/features/stock/routes.dart';
import 'package:app_sap/widgets/product_photo.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../support/test_app.dart';

/// Ảnh sản phẩm ở các màn có dòng sản phẩm (Figma: đơn, nhận hàng, tồn kho, chốt ca, báo cáo).
/// Màn Bán hàng và hộp chọn lô thử riêng trong `sell_test.dart`.
final _routes = <RouteBase>[
  ...orderRoutes,
  ...receiveRoutes,
  ...stockRoutes,
  ...shiftRoutes,
  ...moreRoutes,
];

const _url = 'http://test/api/v1/products/1/image?v=abc';

/// Trả tệp mẫu [fixture] cho lệnh [key], dòng đầu (theo [rows]) có ảnh.
void _withImage(
  String key,
  String fixture,
  List<dynamic> Function(Map<String, dynamic> data) rows,
) {
  final data = FakeApi.fixture(fixture);
  (rows(data).first as Map<String, dynamic>)['image_url'] = _url;
  FakeApi.overrides[key] = (_) => http.Response(
    jsonEncode(data),
    200,
    headers: {'content-type': 'application/json; charset=utf-8'},
  );
}

/// Đường dẫn các ảnh mạng đang hiện.
List<String> _imageUrls(WidgetTester tester) => [
  for (final image in tester.widgetList<Image>(find.byType(Image)))
    if ((image.image is ResizeImage
            ? (image.image as ResizeImage).imageProvider
            : image.image)
        case final NetworkImage n)
      n.url,
];

void main() {
  setUpAppTests();

  final cases =
      <(String, String, String, List<dynamic> Function(Map<String, dynamic>))>[
        (
          'B02 chi tiết đơn',
          '/don/10',
          'GET/sales/10',
          (d) => d['data']['lines'] as List,
        ),
        (
          'B03 sửa đơn',
          '/don/10/sua',
          'GET/sales/10',
          (d) => d['data']['lines'] as List,
        ),
        (
          'B04 khách trả hàng',
          '/don/9/tra-hang',
          'GET/sales/9',
          (d) => d['data']['lines'] as List,
        ),
        (
          'C02 kiểm và nhận hàng',
          '/nhan-hang/6',
          'GET/receipts/6',
          (d) => d['data']['lines'] as List,
        ),
        (
          'C04 về giá cho lái',
          '/nhan-hang/5/gia-bao',
          'GET/receipts/5/bao-prices',
          (d) => d['data']['lines'] as List,
        ),
        ('D01 tồn kho', '/ton-kho', 'GET/stock', (d) => d['data'] as List),
        (
          'F02 chốt ca, đếm tồn',
          '/ca/chot',
          'GET/shifts/current/count-sheet',
          (d) => d['lines'] as List,
        ),
        (
          'G01 báo cáo, lợi nhuận theo lô',
          '/bao-cao',
          'GET/reports/summary@range=7d',
          (d) => d['profit_by_lot'] as List,
        ),
      ];

  test('token chỉ đi kèm ảnh nằm trên đúng máy chủ API', () {
    const base = 'https://api.sap.vn/api/v1';
    expect(
      isApiOrigin('https://api.sap.vn/api/v1/products/1/image', base),
      isTrue,
    );
    expect(isApiOrigin('https://api.sap.vn:443/khac', base), isTrue);
    // Khác tên máy, khác giao thức, khác cổng, hoặc tên máy chỉ giống phần đầu.
    expect(isApiOrigin('https://anh.noi-khac.vn/1.jpg', base), isFalse);
    expect(
      isApiOrigin('http://api.sap.vn/api/v1/products/1/image', base),
      isFalse,
    );
    expect(isApiOrigin('https://api.sap.vn:8443/1.jpg', base), isFalse);
    expect(isApiOrigin('https://api.sap.vn.noi-khac.vn/1.jpg', base), isFalse);
    expect(isApiOrigin('/products/1/image', base), isFalse);
  });

  test('bản phát hành chỉ nhận địa chỉ máy chủ https', () {
    String? check(String url, {bool allowHttp = false}) =>
        apiConfigError(url: url, release: true, allowHttp: allowHttp);

    expect(check('https://api.sap.vn/api/v1'), isNull);
    expect(check(''), contains('chưa có địa chỉ máy chủ'));
    expect(check('http://192.168.1.10:8000/api/v1'), contains('https'));
    expect(check('http://192.168.1.10:8000/api/v1', allowHttp: true), isNull);
    // Bản chạy thử (debug) thì không ràng buộc.
    expect(apiConfigError(url: '', release: false), isNull);
  });

  testWidgets('ảnh trỏ sang máy chủ khác thì tải không kèm token', (
    tester,
  ) async {
    await tester.pumpWidget(
      const Directionality(
        textDirection: TextDirection.ltr,
        child: SizedBox(
          width: 80,
          height: 80,
          child: ProductPhoto(
            url: 'https://noi-khac.example/1.jpg',
            name: 'Cà',
          ),
        ),
      ),
    );
    final image = tester.widget<Image>(find.byType(Image));
    final provider = image.image is ResizeImage
        ? (image.image as ResizeImage).imageProvider
        : image.image;
    expect(ApiClient.instance.token, 'test-token');
    expect((provider as NetworkImage).headers, isNull);
    await tester.pumpWidget(const SizedBox());
  });

  for (final (name, path, fixture, rows) in cases) {
    for (final (device, size) in [
      ('điện thoại', phoneSize),
      ('tablet', tabletSize),
    ]) {
      testWidgets('$name ($device): dòng sản phẩm có ảnh, tải kèm token', (
        tester,
      ) async {
        final key = 'GET /${fixture.substring(4).split('@').first}';
        _withImage(key, fixture, rows);
        setScreenSize(tester, size);
        final errors = captureFlutterErrors();
        await pumpApp(tester, path, routes: _routes);
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 500));

        expect(find.byType(ProductThumb), findsWidgets);
        expect(_imageUrls(tester), contains(_url));
        final image = tester
            .widgetList<Image>(find.byType(Image))
            .firstWhere(
              (i) =>
                  (i.image is ResizeImage
                          ? (i.image as ResizeImage).imageProvider
                          : i.image)
                      is NetworkImage,
            );
        final provider = image.image is ResizeImage
            ? (image.image as ResizeImage).imageProvider
            : image.image;
        expect((provider as NetworkImage).headers, {
          'Authorization': 'Bearer test-token',
        });

        await unmountApp(tester);
        expect(errors, isEmpty, reason: errors.join('\n\n'));
      });
    }
  }
}
