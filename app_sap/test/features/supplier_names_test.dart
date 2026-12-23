import 'package:app_sap/api/json.dart';
import 'package:app_sap/data/offline/snapshot.dart';
import 'package:app_sap/data/order_draft.dart';
import 'package:app_sap/features/more/routes.dart';
import 'package:app_sap/features/orders/orders_api.dart';
import 'package:app_sap/features/orders/return_offline.dart';
import 'package:app_sap/features/orders/routes.dart';
import 'package:app_sap/features/receive/routes.dart';
import 'package:app_sap/features/sell/routes.dart';
import 'package:app_sap/features/shift/routes.dart';
import 'package:app_sap/features/stock/routes.dart';
import 'package:app_sap/widgets/product_photo.dart';
import 'package:app_sap/widgets/supplier_text.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import '../support/test_app.dart';

/// Tên dài để lộ lỗi tràn bố cục.
const _supplier = 'Hợp tác xã Nông sản sạch Đơn Dương Lâm Đồng';
const _other = 'Vườn rau Đà Lạt';

/// Máy chủ mới: dòng nào có tên sản phẩm cũng kèm nhà cung cấp, sản phẩm gộp nhiều lô kèm danh sách.
void _addSuppliers(Object? node) {
  if (node is List) {
    node.forEach(_addSuppliers);
  } else if (node is Map) {
    if (node.containsKey('product_name')) node['supplier_name'] = _supplier;
    if (node.containsKey('name') &&
        (node.containsKey('lots_count') || node.containsKey('sold_units')) &&
        !node.containsKey('orders_count')) {
      node['supplier_names'] = [_supplier, _other];
    }
    node.values.toList().forEach(_addSuppliers);
  }
}

DraftLine _draftLine() => DraftLine(
  productId: 1,
  productName: 'Cà tím',
  supplierName: _supplier,
  lotId: 1,
  lotReceivedAt: DateTime(2026, 12, 5),
  packagingId: 1,
  byBaseUnit: false,
  factorEditable: false,
  defaultFactor: 20,
  factor: 20,
  optionLabel: 'Thùng 20 kg',
  unitName: 'thùng',
  baseUnit: 'kg',
  quantity: 2,
  unitPrice: 340000,
);

void main() {
  setUpAppTests();

  // Mọi màn có ảnh sản phẩm: cạnh mỗi ảnh phải có tên nhà cung cấp, và tên dài không làm tràn màn.
  for (final (path, routes) in <(String, List<RouteBase>)>[
    ('/ban-hang', sellRoutes),
    ('/ban-hang/don-dang-tao', sellRoutes),
    ('/don/9', orderRoutes),
    ('/don/10', orderRoutes),
    ('/don/10/sua', orderRoutes),
    ('/don/9/tra-hang', orderRoutes),
    ('/nhan-hang/6', receiveRoutes),
    ('/nhan-hang/5', receiveRoutes),
    ('/nhan-hang/3', receiveRoutes),
    ('/nhan-hang/5/gia-bao', receiveRoutes),
    ('/ton-kho', stockRoutes),
    ('/ca/chot', shiftRoutes),
    ('/bao-cao', moreRoutes),
    ('/bao-cao?xem=san-pham', moreRoutes),
  ]) {
    for (final (name, size) in [
      ('điện thoại nhỏ', const Size(360, 640)),
      ('điện thoại', phoneSize),
      ('tablet', tabletSize),
      ('tablet hẹp', narrowTabletSize),
    ]) {
      testWidgets('$name $path: có tên nhà cung cấp', (tester) async {
        FakeApi.decorate = _addSuppliers;
        setScreenSize(tester, size);
        FakeApi.container
            .read(orderDraftProvider.notifier)
            .addLine(_draftLine());
        final errors = captureFlutterErrors();

        await pumpApp(tester, path, routes: routes);
        await tester.pump(const Duration(seconds: 1));
        if (path == '/bao-cao') {
          // Lợi nhuận theo lô nằm dưới biểu đồ.
          await tester.drag(
            find.byType(Scrollable).first,
            const Offset(0, -700),
          );
          await tester.pump(const Duration(seconds: 1));
        }

        final thumbs = find.byType(ProductThumb).evaluate().length;
        final names = find.textContaining(_supplier).evaluate().length;
        // Tablet: bảng Theo sản phẩm không có ảnh.
        if (!path.contains('san-pham')) expect(thumbs, greaterThan(0));
        expect(names, greaterThanOrEqualTo(thumbs > 0 ? thumbs : 1));
        await unmountApp(tester);
        expect(errors, isEmpty, reason: errors.join('\n\n'));
      });
    }
  }

  testWidgets('cột hẹp: tên nhà cung cấp xuống dòng chứ không bị cắt', (
    tester,
  ) async {
    const names = ['Vườn rau Đà Lạt', 'Hợp tác xã Lâm Đồng'];
    setScreenSize(tester, phoneSize);
    await tester.pumpWidget(
      MaterialApp(
        home: Align(
          alignment: Alignment.topLeft,
          child: SizedBox(
            width: 165,
            child: Column(
              children: [
                SupplierText.all(names, key: const ValueKey('hai')),
                // Cột tên ở màn Khách trả hàng trên điện thoại 375.
                SizedBox(
                  width: 58,
                  child: SupplierText(names[0], key: const ValueKey('hep')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
    RenderParagraph text(String key) => tester.renderObject(
      find.descendant(
        of: find.byKey(ValueKey(key)),
        matching: find.byType(RichText),
      ),
    );
    expect(text('hai').didExceedMaxLines, isFalse);
    expect(text('hep').didExceedMaxLines, isFalse);
  });

  testWidgets('thêm dòng khi sửa đơn: sản phẩm và lô có nhà cung cấp', (
    tester,
  ) async {
    FakeApi.decorate = _addSuppliers;
    setScreenSize(tester, phoneSize);
    final errors = captureFlutterErrors();
    await pumpApp(tester, '/don/10/sua', routes: orderRoutes);
    await tester.pump(const Duration(seconds: 1));
    await tester.ensureVisible(find.textContaining('Thêm').first);
    await tester.tap(find.textContaining('Thêm').first);
    await tester.pump();
    await tester.pump(const Duration(seconds: 1));

    expect(find.text('Thêm dòng vào đơn'), findsOneWidget);
    expect(find.text('$_supplier, $_other'), findsWidgets);
    await tester.tap(find.text('$_supplier, $_other').first);
    await tester.pump();
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('Lô'), findsOneWidget);
    expect(find.text(_supplier), findsWidgets);
    await unmountApp(tester);
    expect(errors, isEmpty, reason: errors.join('\n\n'));
  });

  testWidgets('chi tiết lô và bộ lọc báo cáo có nhà cung cấp', (tester) async {
    FakeApi.decorate = _addSuppliers;
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ton-kho/1', routes: stockRoutes);
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('Nhà cung cấp'), findsOneWidget);
    expect(find.text(_supplier), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('máy chủ cũ chưa gửi nhà cung cấp: không có dòng trống', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/don/10', routes: orderRoutes);
    await tester.pump(const Duration(seconds: 1));
    for (final e in find.byType(SupplierText).evaluate()) {
      expect(e.size!.height, 0);
    }
    await unmountApp(tester);
  });

  test('dòng đơn giữ nhà cung cấp khi lưu trên máy và mở lại', () {
    final line = DraftLine.fromStorage(_draftLine().toStorage());
    expect(line.supplierName, _supplier);
    expect(line.copyWith(lotId: 9).supplierName, _supplier);
    // Đơn chờ gửi lưu bằng app bản cũ chưa có trường này.
    expect(
      DraftLine.fromStorage(
        _draftLine().toStorage()..remove('supplier_name'),
      ).supplierName,
      isNull,
    );
  });

  test('trả hàng lúc mất mạng ghi kèm nhà cung cấp', () {
    final body = FakeApi.fixture('GET/sales/10');
    _addSuppliers(body);
    final sale = Sale.fromJson(body.obj('data'));
    final op = returnOp(
      sale: sale,
      body: [
        {'sale_line_id': sale.lines.first.id, 'quantity': 1},
      ],
      quote: const ReturnQuote(
        total: 0,
        debtOffset: 0,
        cashRefund: 0,
        debtAfter: null,
        lineAmounts: {},
      ),
      userId: 1,
      stallId: 1,
    );
    expect(op.info.objList('lines').first.supplierName, _supplier);
  });

  test('tên hàng viết liền kèm nhà cung cấp', () {
    expect(productLabel('Cà tím', _other), 'Cà tím (Vườn rau Đà Lạt)');
    expect(productLabel('Cà tím', null), 'Cà tím');
    expect(<String, dynamic>{'supplier_name': ' '}.supplierName, isNull);
    expect(
      <String, dynamic>{
        'supplier_names': ['A', null, ''],
      }.supplierNames,
      ['A'],
    );
  });

  test('mất mạng: bán hết lô của một nhà cung cấp thì thôi ghi tên đó', () {
    final body = FakeApi.fixture('GET/offline/snapshot');
    final product = body
        .objList('products')
        .firstWhere((p) => p.objList('lots').length == 2);
    final lots = product.objList('lots');
    lots[0]['supplier_name'] = _supplier;
    lots[1]['supplier_name'] = _other;
    product['supplier_names'] = [_supplier, _other];
    List<String> names(Map<int, int> sold) => OfflineView(
      OfflineSnapshot(
        stallId: 1,
        fetchedAt: DateTime(2026, 12, 8),
        products: [product],
        customers: const [],
      ),
      soldMilli: sold,
      debtDelta: const {},
    ).products.single.supplierNames;

    expect(names(const {}), [_supplier, _other]);
    expect(names({lots[1].integer('id'): 1000}), [_supplier, _other]);
    expect(names({lots[0].integer('id'): milli(lots[0]['remaining_qty'])}), [
      _other,
    ]);
  });
}
