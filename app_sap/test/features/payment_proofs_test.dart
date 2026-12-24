// Ảnh chứng minh thanh toán: thêm ngay sau khi bán hoặc thu nợ thành công, xem và thêm sau ở
// chi tiết đơn, sổ nợ; gửi lỗi thì giữ ảnh để gửi lại.
import 'dart:convert';
import 'dart:typed_data';

import 'package:app_sap/data/offline/network.dart';
import 'package:app_sap/data/order_draft.dart';
import 'package:app_sap/data/payment_proofs.dart';
import 'package:app_sap/data/transfer_qr.dart';
import 'package:app_sap/features/customers/routes.dart';
import 'package:app_sap/features/orders/routes.dart';
import 'package:app_sap/features/sell/routes.dart';
import 'package:app_sap/widgets/payment_proofs.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';

import '../support/test_app.dart';

final _routes = <RouteBase>[...sellRoutes, ...orderRoutes, ...customerRoutes];

http.Response _json(Object body, int status) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

Map<String, Object?> _proof(int id, {bool canDelete = true}) => {
  'id': id,
  'url': 'http://test/api/v1/payment-proofs/$id',
  'width': 720,
  'height': 1600,
  'created_at': '2026-12-08T12:50:00+07:00',
  'uploaded_by': 'Trần Thị Mai',
  'can_delete': canDelete,
};

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

/// Máy ảnh giả: trả [count] ảnh (không cần giải mã được), ghi lại nguồn và số ảnh còn chỗ.
List<(ImageSource, int)> _fakePicker({int count = 1, int bytes = 64}) {
  final opened = <(ImageSource, int)>[];
  FakeApi.container.read(proofPickerProvider.notifier).debugSet((
    source,
    limit,
  ) async {
    opened.add((source, limit));
    return [
      for (var i = 0; i < count; i++)
        XFile.fromData(
          Uint8List.fromList(List.filled(bytes, 7)),
          name: 'ck-$i.jpg',
        ),
    ];
  });
  return opened;
}

/// Máy chủ giả nhận ảnh ở [path], trả ảnh số 1, 2, 3...; trả về các `Idempotency-Key` đã nhận.
List<String?> _acceptUploads(String path) {
  final keys = <String?>[];
  FakeApi.overrides['POST $path'] = (req) {
    keys.add(req.headers['Idempotency-Key']);
    return _json({'data': _proof(keys.length)}, 201);
  };
  return keys;
}

Future<void> _tapKey(WidgetTester tester, String key) async {
  await tester.ensureVisible(find.byKey(Key(key)));
  await tester.pump();
  await tester.tap(find.byKey(Key(key)));
  await _settle(tester);
}

/// Bấm "Thêm ảnh" rồi chọn [option].
Future<void> _addPhoto(
  WidgetTester tester, [
  String option = 'Chụp ảnh',
]) async {
  await _tapKey(tester, 'proof-add');
  await tester.tap(find.text(option));
  await _settle(tester);
  await _settle(tester);
}

/// Bán một đơn khách lẻ, tới hộp "Đã lưu đơn".
Future<GoRouter> _sell(WidgetTester tester) async {
  FakeApi.container
      .read(orderDraftProvider.notifier)
      .addLine(
        DraftLine(
          productId: 1,
          productName: 'Cà tím',
          lotId: 1,
          lotReceivedAt: DateTime(2026, 12, 5, 21, 15),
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
        ),
      );
  final router = await pumpApp(tester, '/ban-hang/thanh-toan', routes: _routes);
  await _settle(tester);
  await tester.tap(find.text('Lưu đơn'));
  await _settle(tester);
  // Hộp mở sau khi máy chủ trả lời: chờ thêm cho hiệu ứng trượt lên xong.
  await _settle(tester);
  expect(find.text('Đã lưu đơn'), findsOneWidget);
  return router;
}

void main() {
  setUpAppTests();

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
  ]) {
    testWidgets('bán hàng xong, $name: thêm ảnh ngay trong hộp Đã lưu đơn', (
      tester,
    ) async {
      final opened = _fakePicker();
      final keys = _acceptUploads('/sales/11/proofs');
      setScreenSize(tester, size);
      await _sell(tester);
      expect(find.text('Ảnh chứng minh thanh toán'), findsOneWidget);

      await _addPhoto(tester);
      expect(opened, [(ImageSource.camera, 5)]);
      expect(FakeApi.bodies['POST /sales/11/proofs'], 'multipart');
      expect(keys.single, matches(RegExp(r'^[0-9a-f-]{36}$')));
      expect(find.byKey(const Key('proof-1')), findsOneWidget);
      expect(find.textContaining('1 trên 5 ảnh'), findsOneWidget);
      // Hộp vẫn mở để thêm tiếp hoặc sang đơn mới.
      expect(find.text('Đơn mới'), findsOneWidget);
      await unmountApp(tester);
    });
  }

  testWidgets('chọn nhiều ảnh có sẵn: gửi lần lượt, tối đa 5 ảnh', (
    tester,
  ) async {
    _fakePicker(count: 7);
    final keys = _acceptUploads('/sales/11/proofs');
    setScreenSize(tester, phoneSize);
    await _sell(tester);
    await _addPhoto(tester, 'Chọn ảnh có sẵn');
    await _settle(tester);

    expect(keys, hasLength(5));
    expect(keys.toSet(), hasLength(5));
    expect(find.textContaining('5 trên 5 ảnh'), findsOneWidget);
    expect(find.textContaining('chỉ lấy 5 ảnh đầu'), findsOneWidget);
    // Đủ ảnh thì hết ô thêm.
    expect(find.byKey(const Key('proof-add')), findsNothing);
    await unmountApp(tester);
  });

  testWidgets('ảnh quá 10 MB thì báo, không gửi', (tester) async {
    _fakePicker(bytes: kPaymentProofMaxBytes + 1);
    final keys = _acceptUploads('/sales/11/proofs');
    setScreenSize(tester, phoneSize);
    await _sell(tester);
    await _addPhoto(tester);
    expect(keys, isEmpty);
    expect(find.text('Ảnh tối đa 10 MB. Chọn ảnh khác.'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('gửi lỗi: giữ ảnh, bấm Gửi lại dùng đúng mã cũ', (tester) async {
    _fakePicker();
    final keys = <String?>[];
    FakeApi.overrides['POST /sales/11/proofs'] = (req) {
      keys.add(req.headers['Idempotency-Key']);
      return keys.length == 1
          ? _json({'message': 'Máy chủ đang bận.'}, 503)
          : _json({'data': _proof(1)}, 201);
    };
    setScreenSize(tester, phoneSize);
    await _sell(tester);
    await _addPhoto(tester);
    expect(find.byKey(const Key('proof-failed')), findsOneWidget);
    expect(find.byKey(const Key('proof-1')), findsNothing);

    await _tapKey(tester, 'proof-retry');
    expect(keys, hasLength(2));
    expect(keys.toSet(), hasLength(1));
    expect(find.byKey(const Key('proof-failed')), findsNothing);
    expect(find.byKey(const Key('proof-1')), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('bỏ ảnh gửi lỗi thì không gửi nữa', (tester) async {
    _fakePicker();
    FakeApi.overrides['POST /sales/11/proofs'] = (_) =>
        _json({'message': 'Đã đủ 5 ảnh.', 'code': 'PROOF_LIMIT'}, 409);
    setScreenSize(tester, phoneSize);
    await _sell(tester);
    await _addPhoto(tester);
    expect(find.textContaining('Đã đủ 5 ảnh.'), findsOneWidget);
    await _tapKey(tester, 'proof-discard');
    expect(find.byKey(const Key('proof-failed')), findsNothing);
    expect(FakeApi.container.read(paymentProofsProvider).uploads, isEmpty);
    await unmountApp(tester);
  });

  test('mất mạng giữa chừng: có mạng lại thì tự gửi, một mã', () async {
    final container = FakeApi.container;
    final sub = container.listen(paymentProofsProvider, (_, _) {});
    addTearDown(sub.close);
    const target = TransferTarget.sale(11);
    final keys = _acceptUploads('/sales/11/proofs');

    FakeApi.offline = true;
    await container.read(paymentProofsProvider.notifier).add(target, [
      (Uint8List(8), 'ck.jpg'),
    ]);
    final upload = container.read(paymentProofsProvider).uploads.single;
    expect(upload.failed, isTrue);
    expect(upload.offline, isTrue);
    expect(container.read(networkProvider), isFalse);

    FakeApi.offline = false;
    container.read(networkProvider.notifier).debugSet(true);
    await pumpEventQueue();
    expect(keys, [upload.key]);
    expect(container.read(paymentProofsProvider).uploads, isEmpty);
    expect(
      container.read(paymentProofsProvider).of(target, const []).single.id,
      1,
    );
    FakeApi.quiet();
  });

  testWidgets('đóng hộp lúc ảnh đang gửi: chi tiết đơn vẫn có ảnh', (
    tester,
  ) async {
    _fakePicker();
    _acceptUploads('/sales/11/proofs');
    FakeApi.overrides['GET /sales/11'] = (_) =>
        _json(FakeApi.fixture('POST/sales'), 200);
    setScreenSize(tester, phoneSize);
    await _sell(tester);
    await _tapKey(tester, 'proof-add');
    await tester.tap(find.text('Chụp ảnh'));
    await _settle(tester);
    await tester.tap(find.text('Xem đơn'));
    await _settle(tester);
    await _settle(tester);
    expect(find.byKey(const Key('proof-1')), findsOneWidget);
    await unmountApp(tester);
  });

  group('chi tiết đơn', () {
    void withProofs(List<Map<String, Object?>> proofs) {
      FakeApi.overrides['GET /sales/10'] = (_) {
        final body = FakeApi.fixture('GET/sales/10');
        (body['data'] as Map)['proofs'] = proofs;
        return _json(body, 200);
      };
    }

    testWidgets('xem ảnh lớn, xóa ảnh chọn nhầm trong ca', (tester) async {
      withProofs([_proof(7), _proof(8)]);
      FakeApi.overrides['DELETE /payment-proofs/8'] = (_) =>
          _json({'message': 'Đã xóa.'}, 200);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don/10', routes: _routes);
      await _settle(tester);

      await _tapKey(tester, 'proof-8');
      expect(find.text('Ảnh 2 trên 2'), findsOneWidget);
      expect(find.text('12:50 08/12, Trần Thị Mai thêm'), findsOneWidget);
      // Ảnh tải kèm token.
      final image = tester.widget<Image>(
        find.descendant(
          of: find.byType(InteractiveViewer),
          matching: find.byType(Image),
        ),
      );
      expect((image.image as NetworkImage).headers, {
        'Authorization': 'Bearer test-token',
      });

      await tester.tap(find.byKey(const Key('proof-delete')));
      await _settle(tester);
      await tester.tap(find.text('Xóa'));
      await _settle(tester);
      await _settle(tester);
      expect(FakeApi.calls, contains('DELETE /payment-proofs/8'));
      expect(find.byType(InteractiveViewer), findsNothing);
      expect(find.byKey(const Key('proof-8')), findsNothing);
      expect(find.byKey(const Key('proof-7')), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('ảnh của ca đã chốt: không có nút xóa', (tester) async {
      withProofs([_proof(7, canDelete: false)]);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don/10', routes: _routes);
      await _settle(tester);
      await _tapKey(tester, 'proof-7');
      expect(find.text('Ảnh 1 trên 1'), findsOneWidget);
      expect(find.byKey(const Key('proof-delete')), findsNothing);
      await tester.tap(find.byKey(const Key('proof-close')));
      await _settle(tester);
      expect(find.byType(InteractiveViewer), findsNothing);
      await unmountApp(tester);
    });

    testWidgets('đơn ghi nợ hết thì không có khối ảnh', (tester) async {
      FakeApi.overrides['GET /sales/10'] = (_) {
        final body = FakeApi.fixture('GET/sales/10');
        (body['data'] as Map)
          ..['cash_given'] = 0
          ..['paid_amount'] = 0;
        return _json(body, 200);
      };
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/don/10', routes: _routes);
      await _settle(tester);
      expect(find.byKey(const Key('proof-add')), findsNothing);
      await unmountApp(tester);
    });
  });

  group('thu nợ', () {
    final amount = find.byWidgetPredicate(
      (w) => w is TextField && w.textAlign == TextAlign.right,
    );

    testWidgets('thu xong: thêm ảnh trong hộp Đã ghi lần thu', (tester) async {
      _fakePicker();
      final keys = _acceptUploads('/collections/4/proofs');
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1/thu-no', routes: _routes);
      await _settle(tester);
      await tester.enterText(amount, '1000000');
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);
      await _settle(tester);
      expect(find.text('Đã ghi lần thu'), findsOneWidget);
      expect(find.text('3.060.000đ'), findsWidgets);

      await _addPhoto(tester);
      expect(keys, hasLength(1));
      expect(find.byKey(const Key('proof-1')), findsOneWidget);
      await tester.tap(find.byKey(const Key('collected-close')));
      await _settle(tester);
      expect(find.text('Đã thu nợ, nợ còn 3.060.000đ'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('mất mạng: lần thu nằm trên máy nên chưa có hộp thêm ảnh', (
      tester,
    ) async {
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/khach/1/thu-no', routes: _routes);
      await _settle(tester);
      FakeApi.offline = true;
      await tester.enterText(amount, '1000000');
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);
      expect(find.text('Đã ghi lần thu'), findsNothing);
      expect(find.byType(PaymentProofsBlock), findsNothing);
      await unmountApp(tester);
    });

    for (final (name, size) in [
      ('điện thoại', phoneSize),
      ('tablet', tabletSize),
      ('tablet hẹp', narrowTabletSize),
    ]) {
      testWidgets('sổ nợ, $name: bấm lần thu để thêm ảnh sau', (tester) async {
        FakeApi.overrides['GET /customers/1'] = (_) {
          final body = FakeApi.fixture('GET/customers/1');
          for (final e in (body['ledger'] as List).cast<Map>()) {
            final c = e['collection'];
            if (c is Map && c['id'] == 1) {
              c['proofs'] = [_proof(21), _proof(22)];
            }
          }
          return _json(body, 200);
        };
        _fakePicker();
        final keys = _acceptUploads('/collections/3/proofs');
        setScreenSize(tester, size);
        await pumpApp(tester, '/khach/1', routes: _routes);
        await _settle(tester);
        // Lần thu 3 chưa có ảnh, lần thu 1 có hai ảnh; lần thu đã đảo thì không thêm được.
        expect(find.text('Thêm ảnh'), findsOneWidget);
        expect(find.text('2 ảnh'), findsOneWidget);

        await tester.tap(find.text('Thêm ảnh'));
        await _settle(tester);
        expect(find.text('Ảnh chứng minh thanh toán'), findsOneWidget);
        await _addPhoto(tester);
        expect(keys, hasLength(1));
        await tester.tap(find.text('Xong'));
        await _settle(tester);
        expect(find.text('1 ảnh'), findsOneWidget);
        await unmountApp(tester);
      });
    }
  });
}
