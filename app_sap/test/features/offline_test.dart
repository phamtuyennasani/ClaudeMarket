import 'dart:async';
import 'dart:convert';

import 'package:app_sap/api/api_client.dart';

import 'package:app_sap/data/offline/network.dart';
import 'package:app_sap/data/offline/outbox.dart';
import 'package:app_sap/data/offline/snapshot.dart';
import 'package:app_sap/data/offline/sync.dart';
import 'package:app_sap/data/order_draft.dart';
import 'package:app_sap/data/payment_method.dart';
import 'package:app_sap/features/sell/sell_offline.dart';
import 'package:app_sap/widgets/offline_banner.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../support/test_app.dart';

/// Bán hàng và thu nợ khi mất mạng: bản chụp trên máy, hàng chờ gửi, gửi bù khi có mạng,
/// giao dịch máy chủ không nhận. Xem phần "Bán và thu nợ khi mất mạng" ở `README.md`.

const _jsonHeaders = {'content-type': 'application/json; charset=utf-8'};

http.Response _json(Object body, int status) =>
    http.Response(jsonEncode(body), status, headers: _jsonHeaders);

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 400));
  await tester.pump(const Duration(milliseconds: 400));
}

String _path(GoRouter router) =>
    router.routerDelegate.currentConfiguration.uri.path;

/// Bản chụp của Sạp A1 (`test/fixtures/GET/offline/snapshot.json`), tải lúc 13:00.
OfflineSnapshot _snapshot() {
  final j = FakeApi.fixture('GET/offline/snapshot');
  return OfflineSnapshot(
    stallId: j['stall_id'] as int,
    fetchedAt: DateTime(2026, 12, 8, 13),
    products: (j['products'] as List).cast(),
    customers: (j['customers'] as List).cast(),
  );
}

/// Máy đã có bản chụp và đang mất mạng: mọi lệnh đều không tới máy chủ.
void _goOffline() {
  final c = FakeApi.container;
  c.read(offlineSnapshotProvider.notifier).debugSet(_snapshot());
  FakeApi.offline = true;
  c.read(networkProvider.notifier).debugSet(false);
}

/// Có mạng lại.
void _goOnline() {
  FakeApi.offline = false;
  FakeApi.container.read(networkProvider.notifier).debugSet(true);
}

List<OutboxOp> get _ops => FakeApi.container.read(outboxProvider);

/// Hai thùng cà tím của lô 1 (lô nhận 05/12, thùng 20 kg).
DraftLine _eggplant({num quantity = 2}) => DraftLine(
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
  quantity: quantity,
  unitPrice: 340000,
);

/// Đơn khách lẻ mua cà tím trả đủ, lưu lúc mất mạng. Mặc định của Trần Thị Mai (tài khoản
/// đăng nhập sẵn trong bài thử, mã 2) ở Sạp A1.
OutboxOp _sale({num quantity = 2, int userId = 2, String? userName}) {
  final total = (quantity * 340000).round();
  return saleOp(
    draft: OrderDraft(lines: [_eggplant(quantity: quantity)]),
    given: total,
    method: SalePaymentMethod.cash,
    quote: localQuote(total: total, given: total),
    userId: userId,
    userName: userName,
    stallId: 1,
    offline: true,
  );
}

/// Lần thu 1.000.000đ của Quán cơm Út Mười, lưu lúc mất mạng.
OutboxOp _collection() => OutboxOp(
  id: newOutboxId(),
  kind: OutboxKind.collection,
  userId: 2,
  stallId: 1,
  createdAt: DateTime(2026, 12, 8, 14),
  path: '/customers/1/collections',
  body: const {'amount': 1000000, 'payment_method': 'cash'},
  info: const {'customer_name': 'Quán cơm Út Mười', 'amount': 1000000},
  debtDelta: const {1: -1000000},
);

const _utMuoi = DraftCustomer(
  id: 1,
  name: 'Quán cơm Út Mười',
  initials: 'ÚM',
  phone: '0908555214',
  debt: 4060000,
);

void main() {
  setUpAppTests();

  group('tính trên máy', () {
    test('khách lẻ: trả đủ, dư thì trả lại', () {
      final q = localQuote(total: 680000, given: 700000);
      expect(q.paymentStatus, 'paid');
      expect(q.changeAmount, 20000);
      expect(q.debtAmount, 0);
      expect(q.debtAfter, isNull);
    });

    test('khách sỉ: trả cho đơn trước, dư trừ nợ cũ, còn dư mới trả lại', () {
      final q = localQuote(total: 1515000, given: 2000000, debt: 300000);
      expect(q.paidAmount, 1515000);
      expect(q.debtPaymentAmount, 300000);
      expect(q.changeAmount, 185000);
      expect(q.debtAfter, 0);

      final partial = localQuote(total: 1515000, given: 500000, debt: 300000);
      expect(partial.paymentStatus, 'partial');
      expect(partial.paymentStatusLabel, 'Trả một phần');
      expect(partial.debtAmount, 1015000);
      expect(partial.debtAfter, 1315000);

      final debt = localQuote(total: 1515000, given: 0, debt: 0);
      expect(debt.paymentStatus, 'debt');
      expect(debt.paymentStatusLabel, 'Ghi nợ');
    });
  });

  group('bản chụp trừ các giao dịch trên máy', () {
    OfflineView view({
      Map<int, int> lots = const {},
      Map<int, int> debts = const {},
    }) => OfflineView(_snapshot(), soldMilli: lots, debtDelta: debts);

    test('bán bớt một lô: số còn, số tối đa của từng cách bán', () {
      final v = view(lots: {1: toBaseMilli(2, 20)});
      final eggplant = v.products.firstWhere((p) => p['id'] == 1);
      expect(eggplant['remaining_qty'], 400);
      expect(eggplant['remaining_units'], 20);
      expect(eggplant['lots_count'], 2);

      final lot = (v.productLots(1)!['lots'] as List).cast<Json>().first;
      expect(lot['remaining_qty'], 40);
      final options = {
        for (final o in (lot['sale_options'] as List).cast<Json>())
          o['label']: o['max_quantity'],
      };
      expect(options['Thùng 20 kg'], 2);
      expect(options['Bịch 10 kg'], 4);
    });

    test('lô đã phân lại hàng: số còn và giá theo quy cách mới', () {
      final snapshot = _snapshot();
      final product = snapshot.products.firstWhere((p) => p['id'] == 1);
      final lot = (product['lots'] as List).cast<Json>().first;
      lot['sale_packaging'] = {
        'id': 77,
        'label': 'Bịch 5 kg',
        'unit_name': 'bịch',
        'base_qty': 5,
        'sale_price': 90000,
        'remaining_units': 16,
      };
      // Bán 2 bịch của lô 1, bán hết lô còn lại.
      final other = (product['lots'] as List).cast<Json>().last;
      final v = OfflineView(
        snapshot,
        soldMilli: {
          lot['id'] as int: toBaseMilli(2, 5),
          other['id'] as int: milli(other['remaining_qty']),
        },
        debtDelta: const {},
      );
      final eggplant = v.products.firstWhere((p) => p['id'] == 1);
      expect(eggplant['remaining_qty'], 70);
      expect(eggplant['remaining_units'], 14);
      expect(eggplant['unit_name'], 'bịch');
      expect(eggplant['default_sale_price'], 90000);
      expect(eggplant['price_unit_name'], 'bịch');
      final left = (v.productLots(1)!['lots'] as List).cast<Json>().single;
      expect((left['sale_packaging'] as Json)['remaining_units'], 14);
      expect(left['remaining_units'], 3.5);
    });

    test('bán hết một lô: lô biến mất, lô còn lại không còn là "cũ nhất"', () {
      final v = view(lots: {1: 80000});
      final lots = (v.productLots(1)!['lots'] as List).cast<Json>();
      expect(lots, hasLength(1));
      expect(lots.single['id'], isNot(1));
      expect(lots.single['is_oldest'], isFalse);
      expect(v.products.firstWhere((p) => p['id'] == 1)['lots_count'], 1);
    });

    test('nợ khách theo đơn ghi nợ và lần thu trên máy', () {
      final v = view(debts: {1: 500000 - 1000000});
      expect(v.customerDebt(1), 3560000);
      // Khách không có giao dịch trên máy giữ nguyên số của bản chụp.
      expect(v.customerDebt(2), _snapshot().customers[1]['debt_balance']);
    });

    test('giao dịch đã gửi trước lúc chụp thì bản chụp đã tính rồi', () {
      final c = FakeApi.container;
      c.read(offlineSnapshotProvider.notifier).debugSet(_snapshot());
      OutboxOp sentAt(DateTime at) => OutboxOp(
        id: newOutboxId(),
        kind: OutboxKind.collection,
        userId: 2,
        stallId: 1,
        createdAt: at,
        path: '/customers/1/collections',
        body: const {'amount': 100000},
        info: const {},
        debtDelta: const {1: -100000},
        status: OutboxStatus.sent,
        sentAt: at,
      );
      final outbox = c.read(outboxProvider.notifier);
      return outbox
          .add(sentAt(DateTime(2026, 12, 8, 12)))
          .then((_) => outbox.add(sentAt(DateTime(2026, 12, 8, 14))))
          .then((_) {
            // 12:00 đã có trong bản chụp lúc 13:00; 14:00 thì chưa.
            expect(c.read(offlineViewProvider)!.customerDebt(1), 3960000);
          });
    });
  });

  group('hàng chờ trên máy', () {
    test('một phần tử hỏng không làm mất các giao dịch khác', () async {
      final good = _sale();
      const broken = {'id': 'x', 'kind': 'loai-la'};
      FakeApi.localStore.data[OutboxNotifier.storeKey] = jsonEncode([
        broken,
        good.toJson(),
      ]);
      final c = FakeApi.container;
      final outbox = c.read(outboxProvider.notifier);
      await outbox.ready;
      expect(_ops.single.id, good.id);
      expect(c.read(outboxDeviceProvider).unreadable, 1);

      // Ghi thêm: phần tử hỏng được ghi lại nguyên văn, không bị bỏ.
      await outbox.add(_collection());
      final saved =
          jsonDecode(FakeApi.localStore.data[OutboxNotifier.storeKey]!) as List;
      expect(saved, hasLength(3));
      expect(saved.last, broken);
    });

    test(
      'bản lưu hỏng cả khối được chép lại trước khi ghi hàng chờ mới',
      () async {
        FakeApi.localStore.data[OutboxNotifier.storeKey] = '[{"id": "dang do';
        final outbox = FakeApi.container.read(outboxProvider.notifier);
        await outbox.ready;
        expect(_ops, isEmpty);

        await outbox.add(_sale());
        final copies = FakeApi.localStore.data.entries.where(
          (e) => e.key.startsWith(OutboxNotifier.corruptKeyPrefix),
        );
        expect(copies.single.value, '[{"id": "dang do');
        expect(_ops, hasLength(1));
      },
    );

    test('máy chưa đọc được bản lưu thì không ghi đè lên nó', () async {
      final old = _sale();
      FakeApi.localStore
        ..data[OutboxNotifier.storeKey] = jsonEncode([old.toJson()])
        ..failReads = true;
      final outbox = FakeApi.container.read(outboxProvider.notifier);
      await outbox.ready;
      expect(_ops, isEmpty);

      // Vẫn chưa đọc được: không ghi, giao dịch mới báo là chưa lưu.
      final next = _collection();
      await expectLater(outbox.add(next), throwsStateError);
      expect(
        jsonDecode(FakeApi.localStore.data[OutboxNotifier.storeKey]!),
        hasLength(1),
      );

      // Đọc lại được: giao dịch cũ còn nguyên, giao dịch mới xếp sau.
      FakeApi.localStore.failReads = false;
      await outbox.add(next);
      expect([for (final o in _ops) o.id], [old.id, next.id]);
    });

    test(
      'giao dịch của tài khoản khác: không gửi, có báo, có trừ vào tồn',
      () async {
        final c = FakeApi.container;
        c.read(offlineSnapshotProvider.notifier).debugSet(_snapshot());
        final outbox = c.read(outboxProvider.notifier);
        // Lê Văn Tâm bán 1 thùng cà tím lúc mất mạng rồi đưa máy cho Trần Thị Mai.
        await outbox.add(
          _sale(quantity: 1, userId: 99, userName: 'Lê Văn Tâm'),
        );
        c.read(syncProvider.notifier).kick();
        await pumpEventQueue();

        expect(_ops, isEmpty);
        expect(FakeApi.calls, isNot(contains('POST /sales')));
        final others = c.read(outboxDeviceProvider).others;
        expect(others.single.userName, 'Lê Văn Tâm');
        expect(outboxOwners(others), 'Lê Văn Tâm');
        final eggplant = c
            .read(offlineViewProvider)!
            .products
            .firstWhere((p) => p['id'] == 1);
        expect(eggplant['remaining_qty'], 420);
        c.read(syncProvider.notifier).debugStop();
      },
    );
  });

  group('gửi bù', () {
    Future<void> drain({int times = 1}) async {
      final sync = FakeApi.container.read(syncProvider.notifier);
      for (var i = 0; i < times; i++) {
        sync.kick();
        await pumpEventQueue(times: 50);
      }
      sync.debugStop();
    }

    http.Response serverError(http.Request _) =>
        _json({'message': 'Server Error'}, 500);

    test('máy chủ trả 200 không đúng dạng thì chưa coi là đã gửi', () async {
      await FakeApi.container.read(outboxProvider.notifier).add(_sale());
      FakeApi.overrides['POST /sales'] = (_) => http.Response(
        '<html>Trang bao tri</html>',
        200,
        headers: {'content-type': 'text/html'},
      );
      await drain();
      expect(_ops.single.status, OutboxStatus.pending);
      expect(_ops.single.errorCode, 'BAD_RESPONSE');
    });

    test(
      'máy chủ báo gửi quá nhanh (429): giao dịch chờ gửi lại, không sang Cần xem lại',
      () async {
        await FakeApi.container.read(outboxProvider.notifier).add(_sale());
        FakeApi.overrides['POST /sales'] = (_) => _json({
          'message': 'Gửi quá nhiều yêu cầu. Chờ 20 giây rồi thử lại.',
          'code': 'TOO_MANY_REQUESTS',
          'meta': {'retry_after': 20},
        }, 429);

        await drain(times: SyncNotifier.maxServerErrors + 1);
        expect(_ops.single.status, OutboxStatus.pending);
        expect(_ops.single.errorCode, 'TOO_MANY_REQUESTS');
        expect(_ops.single.serverErrors, 0);

        // Hết bị chặn thì gửi được.
        FakeApi.overrides.remove('POST /sales');
        await drain();
        expect(_ops.single.status, OutboxStatus.sent);
      },
    );

    test(
      'máy chủ lỗi mãi với một giao dịch: nó sang Cần xem lại, giao dịch sau vẫn gửi',
      () async {
        final outbox = FakeApi.container.read(outboxProvider.notifier);
        await outbox.add(_sale());
        await outbox.add(_collection());
        FakeApi.overrides['POST /sales'] = serverError;

        await drain(times: SyncNotifier.maxServerErrors);
        expect(_ops.first.status, OutboxStatus.failed);
        expect(_ops.first.errorCode, 'SERVER_ERROR');
        expect(_ops.last.status, OutboxStatus.sent);

        // "Gửi lại" đếm lại từ đầu.
        await outbox.requeue(_ops.first.id);
        expect(_ops.first.serverErrors, 0);
      },
    );

    test(
      'bản ghi trên máy bị sửa thành lệnh khác: không gửi, sang Cần xem lại',
      () async {
        final good = _sale();
        // Như một bản ghi trong bộ nhớ máy bị sửa tay: vẫn là "đơn bán" nhưng trỏ sang lệnh khác.
        final forged = OutboxOp.fromJson({
          ...good.toJson(),
          'id': newOutboxId(),
          'path': '/me/password',
          'body': {'current_password': 'x', 'password': 'y'},
        });
        expect(good.pathValid, isTrue);
        expect(_collection().pathValid, isTrue);
        expect(forged.pathValid, isFalse);

        final outbox = FakeApi.container.read(outboxProvider.notifier);
        await outbox.add(forged);
        await outbox.add(good);
        await drain();

        expect(_ops.first.status, OutboxStatus.failed);
        expect(_ops.first.errorCode, 'BAD_OP');
        expect(_ops.last.status, OutboxStatus.sent);
        expect(FakeApi.calls, isNot(contains('POST /me/password')));
      },
    );

    test('đăng xuất thì xóa bản chụp trên máy, giữ hàng chờ gửi', () async {
      final store = FakeApi.localStore;
      store.data[OfflineSnapshotNotifier.storeKey] = jsonEncode(
        _snapshot().toJson(),
      );
      await FakeApi.container.read(outboxProvider.notifier).add(_sale());
      FakeApi.offline = true;

      await FakeApi.session.signOut();
      await pumpEventQueue();

      expect(store.data.containsKey(OfflineSnapshotNotifier.storeKey), isFalse);
      expect(store.data.containsKey(OutboxNotifier.storeKey), isTrue);
      expect(FakeApi.container.read(offlineSnapshotProvider), isNull);
    });

    test('máy chủ lỗi với mọi lệnh thì cả hàng chờ vẫn chờ', () async {
      final outbox = FakeApi.container.read(outboxProvider.notifier);
      await outbox.add(_sale());
      await outbox.add(_collection());
      FakeApi.overrides['POST /sales'] = serverError;
      FakeApi.overrides['GET /me/badges'] = serverError;

      await drain(times: SyncNotifier.maxServerErrors + 1);
      expect(
        [for (final o in _ops) o.status],
        [OutboxStatus.pending, OutboxStatus.pending],
      );
      expect(FakeApi.calls, isNot(contains('POST /customers/1/collections')));
    });

    test(
      'lưu bản sửa của đơn cần xem lại: bản cũ được thay, bị từ chối thì trở lại',
      () async {
        final c = FakeApi.container;
        final outbox = c.read(outboxProvider.notifier);
        final old = _sale();
        await outbox.add(old);
        await outbox.markFailed(
          old.id,
          ApiException(status: 409, code: 'LOT_INSUFFICIENT', message: 'Hết'),
        );
        final sync = c.read(syncProvider.notifier);
        await pumpEventQueue();

        // Gửi thẳng mà máy chủ từ chối bản sửa: bản cũ trở lại "Cần xem lại".
        FakeApi.overrides['POST /sales'] = (_) =>
            _json({'message': 'Hết', 'code': 'LOT_INSUFFICIENT'}, 409);
        await expectLater(
          sync.submit((_) => _sale(quantity: 1), replaces: old.id),
          throwsA(isA<ApiException>()),
        );
        expect(_ops.single.id, old.id);
        expect(_ops.single.status, OutboxStatus.failed);

        // Mất mạng: bản sửa vào hàng chờ, thay bản cũ trong cùng một lần ghi.
        c.read(networkProvider.notifier).debugSet(false);
        final queued = await sync.submit(
          (_) => _sale(quantity: 1),
          replaces: old.id,
        );
        expect(queued, isA<SubmitQueued>());
        expect(_ops.single.id, isNot(old.id));
        expect(_ops.single.status, OutboxStatus.pending);
        final saved =
            jsonDecode(FakeApi.localStore.data[OutboxNotifier.storeKey]!)
                as List;
        expect(saved, hasLength(1));
        sync.debugStop();
      },
    );
  });

  testWidgets(
    'mất mạng: bán từ bản chụp, đơn nằm trên máy, có mạng lại tự gửi kèm giờ máy',
    (tester) async {
      _goOffline();
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/ban-hang');
      await _settle(tester);

      // Danh mục và hộp chọn lô lấy từ bản chụp, không gọi máy chủ.
      expect(
        find.text(
          'Mất kết nối mạng. Vẫn bán và thu nợ được, có mạng app tự gửi.',
        ),
        findsOneWidget,
      );
      expect(find.text('Còn 22 thùng, 2 lô'), findsOneWidget);
      expect(find.text('Sạp A1, đơn thứ 7 của ca'), findsOneWidget);
      await tester.tap(find.text('Cà tím').first);
      await _settle(tester);
      expect(find.text('Lô nhận 05/12'), findsWidgets);
      expect(FakeApi.calls.where((c) => c.startsWith('GET /sell')), isEmpty);
      await tester.tap(find.text('Thêm vào đơn'));
      await _settle(tester);
      expect(FakeApi.container.read(orderDraftProvider).lineCount, 1);

      // Thanh toán tính trên máy rồi lưu vào hàng chờ, không gửi gì.
      unawaited(router.push('/ban-hang/thanh-toan'));
      await _settle(tester);
      expect(find.text('Kết quả'), findsOneWidget);
      expect(find.text('Trả đủ'), findsOneWidget);
      await tester.tap(find.text('Lưu đơn'));
      await _settle(tester);

      expect(FakeApi.calls.where((c) => c.startsWith('POST')), isEmpty);
      expect(_path(router), '/ban-hang/da-luu');
      expect(find.text('Đã lưu đơn trên máy'), findsOneWidget);
      final op = _ops.single;
      expect(op.status, OutboxStatus.pending);
      expect(op.body['offline_at'], isA<String>());
      expect(op.body['expected_change'], 0);
      expect(op.body['lines'], [
        {'lot_id': 1, 'packaging_id': 1, 'quantity': 1, 'unit_price': 340000},
      ]);
      expect(op.lotMilli, {1: 20000});

      // Đơn mới: số còn đã trừ đơn chờ gửi, số đơn của ca đếm cả đơn trên máy.
      await tester.tap(find.text('Đơn mới'));
      await _settle(tester);
      expect(find.text('Còn 21 thùng, 2 lô'), findsOneWidget);
      expect(find.text('Sạp A1, đơn thứ 8 của ca'), findsOneWidget);
      expect(
        find.text(
          'Mất kết nối mạng. 1 giao dịch đang lưu trên máy, có mạng app tự gửi.',
        ),
        findsOneWidget,
      );

      // Có mạng lại: gửi bù đúng mã của giao dịch, kèm giờ máy; xong thì chụp lại.
      String? key;
      FakeApi.overrides['POST /sales'] = (req) {
        key = req.headers['Idempotency-Key'];
        return http.Response.bytes(
          utf8.encode(jsonEncode(FakeApi.fixture('POST/sales'))),
          201,
          headers: _jsonHeaders,
        );
      };
      _goOnline();
      await _settle(tester);
      expect(key, op.id);
      expect(
        (FakeApi.bodies['POST /sales']! as Map)['offline_at'],
        op.body['offline_at'],
      );
      expect(_ops.single.status, OutboxStatus.sent);
      expect(_ops.single.serverCode, 'DB-A1-081226-007');
      expect(FakeApi.calls, contains('GET /offline/snapshot'));
      expect(find.textContaining('Mất kết nối mạng'), findsNothing);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'máy không ghi được hàng chờ: mất mạng thì báo chưa lưu, có mạng vẫn gửi thẳng',
    (tester) async {
      _goOffline();
      FakeApi.localStore.failWrites = true;
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/ban-hang');
      await _settle(tester);
      FakeApi.container.read(orderDraftProvider.notifier).restore(
        DraftCustomer.retail,
        [_eggplant(quantity: 1)],
      );
      unawaited(router.push('/ban-hang/thanh-toan'));
      await _settle(tester);

      // Mất mạng: không giữ đơn trong bộ nhớ (bấm lưu lại sẽ thành hai đơn), đơn đang tạo còn.
      await tester.tap(find.text('Lưu đơn'));
      await _settle(tester);
      expect(
        find.textContaining('Máy không lưu được giao dịch để gửi sau'),
        findsOneWidget,
      );
      expect(_ops, isEmpty);
      expect(FakeApi.container.read(orderDraftProvider).lineCount, 1);

      // Có mạng: gửi thẳng như trước khi có hàng chờ.
      _goOnline();
      await _settle(tester);
      await tester.tap(find.text('Lưu đơn'));
      await _settle(tester);
      expect(FakeApi.calls.where((c) => c == 'POST /sales'), hasLength(1));
      expect(_ops, isEmpty);
      expect(_path(router), '/ban-hang/da-luu');
      await unmountApp(tester);
    },
  );

  // Mở lại đơn thì màn Thanh toán theo đúng lần bán trước, không về Ghi nợ mặc định của khách sỉ.
  for (final (tab, typed, given, method) in [
    ('Ghi nợ', null, 0, 'cash'),
    ('Tiền mặt', null, 680000, 'cash'),
    ('Tiền mặt', '300000', 300000, 'cash'),
    ('Chuyển khoản', null, 680000, 'transfer'),
  ]) {
    testWidgets('máy chủ không nhận đơn gửi bù: Cần xem lại, mở lại đơn để sửa '
        '($tab ${typed ?? 'cả đơn'})', (tester) async {
      _goOffline();
      FakeApi.container.read(orderDraftProvider.notifier)
        ..setCustomer(_utMuoi)
        ..addLine(_eggplant());
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/ban-hang/thanh-toan');
      await _settle(tester);
      await tester.tap(find.text(tab).first);
      await _settle(tester);
      if (typed != null) {
        await tester.enterText(find.byType(TextField).first, typed);
        await _settle(tester);
      }
      await tester.enterText(
        find.descendant(
          of: find.byKey(const Key('order-note')),
          matching: find.byType(TextField),
        ),
        'Giao trước 6 giờ',
      );
      await tester.tap(find.text('Lưu đơn'));
      await _settle(tester);
      // Trả đủ thì nợ của khách không đổi, còn thiếu bao nhiêu thì nợ thêm bấy nhiêu.
      expect(
        _ops.single.debtDelta,
        given == 680000 ? isEmpty : {1: 680000 - given},
      );

      // Trong lúc mất mạng máy khác đã bán gần hết lô cà tím.
      FakeApi.overrides['POST /sales'] = (_) => _json({
        'message': 'Cà tím, lô nhận 05/12 chỉ còn 20 kg.',
        'code': 'LOT_INSUFFICIENT',
        'meta': {'lot_id': 1, 'remaining_qty': 20},
      }, 409);
      _goOnline();
      await _settle(tester);
      expect(_ops.single.status, OutboxStatus.failed);
      expect(_ops.single.errorCode, 'LOT_INSUFFICIENT');

      await tester.tap(find.text('Đơn mới'));
      await _settle(tester);
      expect(_path(router), '/ban-hang');
      expect(
        find.text('1 giao dịch lúc mất mạng chưa gửi được, cần xem lại.'),
        findsOneWidget,
      );
      // Màn Chờ gửi mở chồng lên (push).
      await tester.tap(find.text('Xem'));
      await _settle(tester);
      expect(find.text('Cần xem lại (1)'), findsOneWidget);
      expect(find.text('Cà tím, lô nhận 05/12 chỉ còn 20 kg.'), findsOneWidget);
      expect(find.text('Ghi chú: Giao trước 6 giờ'), findsOneWidget);

      final failedId = _ops.single.id;
      await tester.tap(find.text('Mở lại đơn'));
      await _settle(tester);
      final restored = FakeApi.container.read(orderDraftProvider);
      expect(restored.customer.id, 1);
      expect(restored.lines.single.lotId, 1);
      expect(restored.lines.single.quantity, 2);
      expect(restored.note, 'Giao trước 6 giờ');
      // Bản cũ còn ở "Cần xem lại" tới khi đơn sửa xong được lưu: tắt app giữa chừng không mất đơn.
      expect(restored.replaces, failedId);
      expect(_ops.single.id, failedId);
      expect(_ops.single.status, OutboxStatus.failed);
      expect(_path(router), '/ban-hang/don-dang-tao');

      // Lưu lại: máy chủ nhận bản sửa, bản cũ bị thay.
      FakeApi.overrides.remove('POST /sales');
      unawaited(router.push('/ban-hang/thanh-toan'));
      await _settle(tester);
      await tester.tap(find.text('Lưu đơn'));
      await _settle(tester);
      expect(_ops.single.id, isNot(failedId));
      expect(_ops.single.status, OutboxStatus.sent);
      expect(FakeApi.container.read(orderDraftProvider).replaces, isNull);
      final sent = FakeApi.bodies['POST /sales']! as Map;
      expect(sent['cash_given'], given);
      expect(sent['payment_method'], method);
      expect(sent['note'], 'Giao trước 6 giờ');
      await unmountApp(tester);
    });
  }

  testWidgets(
    'mất mạng: thu nợ ghi trên máy, sổ nợ hiện nợ tính trên máy, gửi bù khi có mạng',
    (tester) async {
      _goOffline();
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/khach/1/thu-no');
      await _settle(tester);

      // Hai ô cuối của màn: số tiền thu và ghi chú.
      final fields = find.byType(TextField);
      await tester.enterText(
        fields.at(fields.evaluate().length - 2),
        '1000000',
      );
      await tester.enterText(
        find.descendant(
          of: find.byKey(const Key('collect-note')),
          matching: find.byType(TextField),
        ),
        'Anh Tư trả giùm',
      );
      await tester.tap(find.text('Lưu lần thu'));
      await _settle(tester);

      expect(
        find.text(
          'Mất mạng: đã ghi lần thu trên máy, có mạng app tự gửi. Nợ còn 3.060.000đ',
        ),
        findsOneWidget,
      );
      final op = _ops.single;
      expect(op.path, '/customers/1/collections');
      expect(op.body['amount'], 1000000);
      expect(op.body['offline_at'], isA<String>());
      expect(op.body['note'], 'Anh Tư trả giùm');
      expect(op.info['note'], 'Anh Tư trả giùm');
      expect(
        FakeApi.container.read(offlineViewProvider)!.customerDebt(1),
        3060000,
      );
      expect(_path(router), '/khach/1');
      expect(find.textContaining('chưa xem được các dòng sổ'), findsOneWidget);

      String? key;
      FakeApi.overrides['POST /customers/1/collections'] = (req) {
        key = req.headers['Idempotency-Key'];
        return _json(FakeApi.fixture('POST/customers/1/collections'), 201);
      };
      _goOnline();
      await _settle(tester);
      expect(key, op.id);
      expect(_ops.single.status, OutboxStatus.sent);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'giao dịch của tài khoản khác: dải báo, nhóm riêng ở Chờ gửi, chốt ca hỏi lại',
    (tester) async {
      await FakeApi.container
          .read(outboxProvider.notifier)
          .add(_sale(quantity: 1, userId: 99, userName: 'Lê Văn Tâm'));
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/ban-hang');
      await _settle(tester);
      expect(
        find.text('Máy còn 1 giao dịch chưa gửi của tài khoản khác.'),
        findsOneWidget,
      );
      expect(FakeApi.calls, isNot(contains('POST /sales')));

      await tester.tap(find.text('Xem'));
      await _settle(tester);
      expect(find.text('Của tài khoản khác (1)'), findsOneWidget);
      expect(find.textContaining('Lê Văn Tâm lưu lúc'), findsOneWidget);
      expect(find.text('Gửi lại'), findsNothing);
      expect(find.text('Bỏ'), findsNothing);

      // Chốt ca: không chặn (người này không gửi thay được), chỉ hỏi lại.
      router.go('/ca/chot');
      await _settle(tester);
      await tester.tap(find.text('Chốt ca').last);
      await _settle(tester);
      expect(find.text('Còn 1 giao dịch của tài khoản khác'), findsOneWidget);
      expect(find.text('Vẫn chốt ca'), findsOneWidget);
      expect(FakeApi.calls, isNot(contains('POST /shifts/current/close')));
      await unmountApp(tester);
    },
  );

  testWidgets('còn giao dịch chưa gửi thì không cho chốt ca', (tester) async {
    // Một đơn lúc mất mạng máy chủ không nhận, chưa xử lý. Chốt ca cần mạng (bảng đếm).
    await FakeApi.container
        .read(outboxProvider.notifier)
        .add(
          saleOp(
            draft: OrderDraft(lines: [_eggplant()]),
            given: 680000,
            method: SalePaymentMethod.cash,
            quote: localQuote(total: 680000, given: 680000),
            userId: 2,
            stallId: 1,
            offline: true,
          ),
        );
    final id = _ops.single.id;
    await FakeApi.container
        .read(outboxProvider.notifier)
        .markFailed(
          id,
          ApiException(
            status: 409,
            code: 'LOT_INSUFFICIENT',
            message: 'Cà tím, lô nhận 05/12 chỉ còn 20 kg.',
          ),
        );
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/ca/chot');
    await _settle(tester);

    await tester.tap(find.text('Chốt ca').last);
    await _settle(tester);
    expect(find.text('Còn 1 giao dịch chưa gửi'), findsOneWidget);
    expect(FakeApi.calls, isNot(contains('POST /shifts/current/close')));

    // Màn Chờ gửi mở chồng lên (push): đường dẫn gốc vẫn là /ca/chot.
    await tester.tap(find.text('Xem chờ gửi'));
    await _settle(tester);
    expect(find.text('Cần xem lại (1)'), findsOneWidget);
    await unmountApp(tester);
  });
}
