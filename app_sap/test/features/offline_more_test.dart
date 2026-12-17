import 'dart:convert';

import 'package:app_sap/api/api_client.dart';
import 'package:app_sap/app/offline_refresh.dart';
import 'package:app_sap/data/offline/network.dart';
import 'package:app_sap/data/offline/offline_cache.dart';
import 'package:app_sap/data/offline/outbox.dart';
import 'package:app_sap/data/offline/snapshot.dart';
import 'package:app_sap/data/offline/sync.dart';
import 'package:app_sap/data/order_draft.dart';
import 'package:app_sap/data/session.dart';
import 'package:app_sap/features/customers/customers_api.dart';
import 'package:app_sap/features/customers/customers_data.dart';
import 'package:app_sap/features/orders/orders_api.dart';
import 'package:app_sap/features/orders/orders_data.dart';
import 'package:app_sap/features/sell/sell_offline.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;

import '../support/test_app.dart';

/// Mất mạng cho các thao tác còn lại (nhóm 1): thêm khách lúc mất mạng (mã tạm, đơn và lần
/// thu xếp sau khách), sửa và bỏ giao dịch chưa gửi, xem đơn trong ca và sổ nợ từ bản giữ trên
/// máy, làm mới bản chụp định kỳ.

const _jsonHeaders = {'content-type': 'application/json; charset=utf-8'};

http.Response _json(Object body, int status) =>
    http.Response(jsonEncode(body), status, headers: _jsonHeaders);

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 400));
  await tester.pump(const Duration(milliseconds: 400));
}

OfflineSnapshot _snapshot() {
  final j = FakeApi.fixture('GET/offline/snapshot');
  return OfflineSnapshot(
    stallId: j['stall_id'] as int,
    fetchedAt: DateTime(2026, 12, 8, 13),
    products: (j['products'] as List).cast(),
    customers: (j['customers'] as List).cast(),
  );
}

void _goOffline() {
  final c = FakeApi.container;
  c.read(offlineSnapshotProvider.notifier).debugSet(_snapshot());
  FakeApi.offline = true;
  c.read(networkProvider.notifier).debugSet(false);
}

void _goOnline() {
  FakeApi.offline = false;
  FakeApi.container.read(networkProvider.notifier).debugSet(true);
}

List<OutboxOp> get _ops => FakeApi.container.read(outboxProvider);
OutboxNotifier get _outbox => FakeApi.container.read(outboxProvider.notifier);
SyncNotifier get _sync => FakeApi.container.read(syncProvider.notifier);
CustomerActions get _actions => FakeApi.container.read(customerActionsProvider);

Future<void> _drain() async {
  _sync.kick();
  await pumpEventQueue(times: 50);
  _sync.debugStop();
}

/// Thêm Quán bún Cô Ba lúc mất mạng.
Future<WholesaleCustomer> _addCoBa({String key = 'them-co-ba'}) =>
    _actions.createCustomer(
      name: 'Quán bún Cô Ba',
      phone: '0907 555 318',
      note: 'Giao cổng sau',
      idempotencyKey: key,
    );

DraftLine _eggplant() => DraftLine(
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
  quantity: 1,
  unitPrice: 340000,
);

/// Đơn ghi nợ hết 340.000đ cho [customer].
OutboxOp _debtSale(WholesaleCustomer customer, {bool offline = true}) {
  const total = 340000;
  return saleOp(
    draft: OrderDraft(
      customer: DraftCustomer(
        id: customer.id,
        name: customer.name,
        initials: customer.initials,
        phone: customer.phone,
        debt: customer.debt,
      ),
      lines: [_eggplant()],
    ),
    given: 0,
    method: SalePaymentMethod.cash,
    quote: localQuote(total: total, given: 0, debt: customer.debt),
    userId: 2,
    stallId: 1,
    offline: offline,
  );
}

void main() {
  setUpAppTests();

  group('thêm khách lúc mất mạng', () {
    test(
      'khách mã tạm, đơn ghi nợ xếp sau khách, có mạng thì gửi khách trước rồi tới đơn',
      () async {
        _goOffline();
        final added = await _addCoBa();
        expect(added.isLocal, isTrue);
        expect(added.debt, 0);
        final op = _ops.single;
        expect(op.kind, OutboxKind.customer);
        expect(op.id, 'them-co-ba');
        expect(op.path, '/customers');
        // Nội dung gửi giống hệt lúc có mạng: gửi bù vẫn chỉ có một khách.
        expect(op.body, {
          'name': 'Quán bún Cô Ba',
          'phone': '0907555318',
          'note': 'Giao cổng sau',
        });
        final view = FakeApi.container.read(offlineViewProvider)!;
        expect(view.customerDebt(added.id), 0);

        final queued = await _sync.submit((_) => _debtSale(added));
        expect(queued, isA<SubmitQueued>());
        final sale = _ops.last;
        expect(sale.waitsCustomer, added.id);
        expect(sale.path, '/sales');
        expect(
          FakeApi.container.read(offlineViewProvider)!.customerDebt(added.id),
          340000,
        );
        // Bấm thêm lại cùng lần đó (lần trước đã ghi): trả đúng khách cũ, không thêm khách mới.
        expect((await _addCoBa()).id, added.id);
        expect(_ops, hasLength(2));

        _goOnline();
        await _drain();
        final sent = [
          for (final c in FakeApi.calls)
            if (c.startsWith('POST')) c,
        ];
        expect(sent, ['POST /customers', 'POST /sales']);
        expect((FakeApi.bodies['POST /sales']! as Json)['customer_id'], 9);
        expect(_ops.first.serverRef, 9);
        expect(_ops.last.waitsCustomer, isNull);
        expect(_ops.every((o) => o.status == OutboxStatus.sent), isTrue);
        expect(_outbox.resolvedCustomerId(added.id), 9);
      },
    );

    test(
      'nợ ban đầu lúc mất mạng: khách bắt đầu từ số đó, gửi bù kèm opening_debt',
      () async {
        _goOffline();
        final added = await _actions.createCustomer(
          name: 'Quán bún Cô Ba',
          openingDebt: 2750000,
          idempotencyKey: 'co-ba-no-cu',
        );
        expect(added.debt, 2750000);
        expect(added.openingDebt, 2750000);
        expect(_ops.single.body['opening_debt'], 2750000);
        expect(
          FakeApi.container.read(offlineViewProvider)!.customerDebt(added.id),
          2750000,
        );

        await _sync.submit((_) => _debtSale(added));
        expect(
          FakeApi.container.read(offlineViewProvider)!.customerDebt(added.id),
          3090000,
        );
        final pending = pendingCustomers(_ops).single;
        expect(pending['debt_balance'], 3090000);

        // Sửa khách chưa gửi: đổi nợ ban đầu thì nợ trên máy đổi theo.
        await _actions.updatePendingCustomer(
          _ops.first,
          name: 'Quán bún Cô Ba',
          openingDebt: 1000000,
        );
        expect(_ops.first.body['opening_debt'], 1000000);
        expect(pendingCustomers(_ops).single['debt_balance'], 1340000);

        _goOnline();
        await _drain();
        expect(
          (FakeApi.bodies['POST /customers']! as Json)['opening_debt'],
          1000000,
        );
      },
    );

    test(
      'kiểm tại máy: tên quá ngắn, số điện thoại đã có ở khách khác',
      () async {
        _goOffline();
        await expectLater(
          _actions.createCustomer(name: 'A', idempotencyKey: 'k1'),
          throwsA(
            isA<ApiException>().having(
              (e) => e.fieldError('name'),
              'name',
              isNotNull,
            ),
          ),
        );
        final utMuoi = _snapshot().customers.first;
        await expectLater(
          _actions.createCustomer(
            name: 'Khách mới',
            phone: utMuoi['phone'] as String,
            idempotencyKey: 'k2',
          ),
          throwsA(
            isA<ApiException>()
                .having((e) => e.code, 'code', 'CUSTOMER_PHONE_TAKEN')
                .having((e) => e.meta['customer_id'], 'meta', utMuoi['id']),
          ),
        );
        expect(_ops, isEmpty);
      },
    );

    test(
      'có mạng mà mất phản hồi: ghi trên máy với cùng mã, không cho sửa hay bỏ',
      () async {
        FakeApi.container
            .read(offlineSnapshotProvider.notifier)
            .debugSet(_snapshot());
        FakeApi.offline = true;
        final added = await _addCoBa(key: 'mat-phan-hoi');
        expect(added.isLocal, isTrue);
        expect(FakeApi.calls, contains('POST /customers'));
        expect(_ops.single.id, 'mat-phan-hoi');
        expect(_ops.single.neverSent, isFalse);
        expect(_sync.editable('mat-phan-hoi'), isFalse);
        _sync.debugStop();
        FakeApi.container.read(networkProvider.notifier).debugStopProbe();
      },
    );

    test(
      'máy chủ báo trùng số điện thoại: Dùng khách đã có, đơn chờ ghi cho khách đó',
      () async {
        _goOffline();
        final added = await _addCoBa();
        await _sync.submit((_) => _debtSale(added));
        FakeApi.overrides['POST /customers'] = (_) => _json({
          'message': 'Số điện thoại này đã có ở khách Quán cơm Út Mười.',
          'code': 'CUSTOMER_PHONE_TAKEN',
          'meta': {'customer_id': 1},
        }, 422);
        _goOnline();
        await _drain();
        expect(_ops.first.status, OutboxStatus.failed);
        expect(_ops.first.errorMeta['customer_id'], 1);
        // Đơn của khách đó đứng chờ, không gửi.
        expect(_ops.last.status, OutboxStatus.pending);
        expect(FakeApi.calls, isNot(contains('POST /sales')));
        // Khách còn đơn chờ thì không bỏ được.
        await expectLater(_outbox.remove(_ops.first.id), throwsStateError);

        await _outbox.adoptCustomer(_ops.first.id, 1);
        expect(_ops.single.isSale, isTrue);
        expect(_ops.single.body['customer_id'], 1);
        expect(_ops.single.debtDelta, {1: 340000});
        await _drain();
        expect((FakeApi.bodies['POST /sales']! as Json)['customer_id'], 1);
        expect(_ops.single.status, OutboxStatus.sent);
      },
    );

    test(
      'sửa khách chưa gửi: bản mới mã mới, đơn chờ vẫn theo khách và hiện tên mới',
      () async {
        _goOffline();
        final added = await _addCoBa();
        await _sync.submit((_) => _debtSale(added));
        final op = _ops.first;

        final saved = await _actions.updatePendingCustomer(
          op,
          name: 'Bún bò Cô Ba',
          phone: '0907 555 319',
        );
        expect(saved.id, added.id);
        expect(_ops.first.id, isNot(op.id));
        expect(_ops.first.tempCustomerId, added.id);
        expect(_ops.first.body['name'], 'Bún bò Cô Ba');
        expect(_ops.last.customerName, 'Bún bò Cô Ba');
        expect(_ops.last.waitsCustomer, added.id);
        _sync.debugStop();
      },
    );

    test('khách chờ gửi có trong danh sách khách lúc có mạng', () async {
      _goOffline();
      final added = await _addCoBa();
      // Máy chủ đang lỗi: khách vẫn chờ gửi trong lúc danh sách tải từ máy chủ.
      FakeApi.overrides['POST /customers'] = (_) =>
          _json({'message': 'Server Error'}, 503);
      _goOnline();
      await pumpEventQueue(times: 20);
      _sync.debugStop();
      expect(_ops.single.status, OutboxStatus.pending);
      final c = FakeApi.container;
      const all = (showAll: true, query: '');
      final sub = c.listen(customerListProvider(all), (_, _) {});
      addTearDown(sub.close);
      await pumpEventQueue(times: 20);
      final list = c.read(customerListProvider(all)).data!;
      expect(list.customers.first.id, added.id);
      expect(list.customers.first.isLocal, isTrue);

      // Sổ nợ của khách chờ gửi: chỉ có khách và nợ trên máy, không hỏi máy chủ.
      final ledgerSub = c.listen(customerLedgerProvider(added.id), (_, _) {});
      addTearDown(ledgerSub.close);
      await pumpEventQueue(times: 20);
      final ledger = c.read(customerLedgerProvider(added.id)).data!;
      expect(ledger.customer.name, 'Quán bún Cô Ba');
      expect(ledger.offline, isTrue);
      expect(FakeApi.calls, isNot(contains('GET /customers/${added.id}')));
    });
  });

  group('sửa, bỏ giao dịch chưa gửi', () {
    test('giữ lại thì không gửi, thôi giữ thì gửi tiếp', () async {
      final op = collectionOp(
        customer: WholesaleCustomer.fromJson(_snapshot().customers.first),
        amount: 100000,
        method: SalePaymentMethod.cash,
        userId: 2,
        stallId: 1,
        offline: true,
      );
      await _outbox.add(op);
      expect(_sync.hold(op.id), isTrue);
      await _drain();
      expect(FakeApi.calls.where((c) => c.startsWith('POST')), isEmpty);

      final next = op.withCollectionAmount(newOutboxId(), 50000);
      await _outbox.replace(op.id, next);
      _sync.release(op.id);
      await pumpEventQueue(times: 50);
      _sync.debugStop();
      expect(_ops.single.id, next.id);
      expect(_ops.single.status, OutboxStatus.sent);
      expect(
        (FakeApi.bodies['POST /customers/1/collections']! as Json)['amount'],
        50000,
      );
    });

    test(
      'Ẩn giao dịch đã gửi: không bỏ khỏi máy, tồn trên máy vẫn tính tới khi có bản chụp mới',
      () async {
        _goOffline();
        final c = FakeApi.container;
        num left() =>
            c
                    .read(offlineViewProvider)!
                    .productLots(1)!
                    .objList('lots')
                    .firstWhere((l) => l['id'] == 1)['remaining_qty']
                as num;
        final base = left();
        await _sync.submit(
          (_) => _debtSale(
            WholesaleCustomer.fromJson(_snapshot().customers.first),
          ),
        );
        _goOnline();
        await _drain();
        expect(_ops.single.status, OutboxStatus.sent);
        // Bản chụp trên máy còn là bản trước khi gửi (chưa kịp tải lại).
        c.read(offlineSnapshotProvider.notifier).debugSet(_snapshot());
        expect(left(), base - 20);

        await _outbox.clearSent();
        expect(_ops.single.hidden, isTrue);
        expect(left(), base - 20);
        // Đọc lại từ máy vẫn còn ẩn.
        final saved =
            jsonDecode(FakeApi.localStore.data[OutboxNotifier.storeKey]!)
                as List;
        expect(OutboxOp.fromJson(saved.single as Json).hidden, isTrue);
      },
    );

    test('đã thử gửi mà mất phản hồi thì không sửa, bỏ được nữa', () async {
      final op = collectionOp(
        customer: WholesaleCustomer.fromJson(_snapshot().customers.first),
        amount: 100000,
        method: SalePaymentMethod.cash,
        userId: 2,
        stallId: 1,
        offline: true,
      );
      await _outbox.add(op);
      expect(_sync.editable(op.id), isTrue);
      await _outbox.noteAttempt(
        op.id,
        ApiException(status: 0, code: 'NETWORK', message: 'Mất mạng'),
      );
      expect(_sync.editable(op.id), isFalse);
      expect(_sync.hold(op.id), isFalse);
      _sync.debugStop();
    });
  });

  group('bản giữ trên máy để xem lúc mất mạng', () {
    test(
      'của tài khoản nào thì chỉ người đó đọc được, quá nhiều thì bỏ bản cũ',
      () async {
        final cache = FakeApi.container.read(offlineCacheProvider);
        await cache.put('a', {'x': 1});
        expect((await cache.get('a'))!.value, {'x': 1});
        expect(
          FakeApi.localStore.data.keys.where(
            (k) => k.startsWith('offline.cache'),
          ),
          isNotEmpty,
        );

        FakeApi.session.signInForTest({
          ...FakeApi.fixture('GET/me'),
          'user': {...FakeApi.fixture('GET/me')['user'] as Json, 'id': 77},
        });
        expect(FakeApi.container.read(sessionProvider).userId, 77);
        expect(await cache.get('a'), isNull);
        await cache.put('b', {'y': 2});
        expect(
          FakeApi.localStore.data.containsKey('${OfflineCache.entryPrefix}a'),
          isFalse,
        );

        for (var i = 0; i < OfflineCache.maxEntries + 3; i++) {
          await cache.put('k$i', {'i': i});
        }
        expect(await cache.get('b'), isNull);
        expect((await cache.get('k${OfflineCache.maxEntries + 2}'))!.value, {
          'i': OfflineCache.maxEntries + 2,
        });
      },
    );

    test(
      'máy chưa đọc được bảng kê thì lần sau đọc lại, không coi là chưa giữ gì',
      () async {
        final c = FakeApi.container;
        await c.read(offlineCacheProvider).put('a', {'x': 1});
        // Mở app lại (bảng kê chưa đọc) đúng lúc máy chưa đọc được bộ nhớ.
        c.invalidate(offlineCacheProvider);
        final cache = c.read(offlineCacheProvider);
        FakeApi.localStore.failReads = true;
        expect(await cache.get('a'), isNull);
        FakeApi.localStore.failReads = false;
        expect((await cache.get('a'))!.value, {'x': 1});
      },
    );

    test(
      'đơn vừa sửa trên máy: mất mạng mở lại vẫn là bản sau khi sửa, không lùi về bản giữ cũ',
      () async {
        final c = FakeApi.container;
        final orders = c.read(ordersProvider.notifier);
        await orders.load();
        final id = c.read(ordersProvider).page!.sales.first.id;
        final before = (await orders.loadDetail(id))!;
        await pumpEventQueue();

        // Sửa đơn: máy chủ trả bản mới (tổng tiền khác).
        final json = FakeApi.fixture('GET/sales/$id').obj('data');
        orders.saleChanged(
          Sale.fromJson({...json, 'total_amount': before.total + 1000}),
        );
        await pumpEventQueue();
        expect(
          await c.read(offlineCacheProvider).get(OfflineCache.sale(id)),
          isNull,
        );

        _goOffline();
        final shown = await orders.loadDetail(id);
        expect(shown!.total, before.total + 1000);
        expect(c.read(ordersProvider).detailCachedAt(id), isNotNull);
        c.read(networkProvider.notifier).debugStopProbe();
      },
    );

    test('đơn trong ca và chi tiết đơn xem lại được lúc mất mạng', () async {
      final orders = FakeApi.container.read(ordersProvider.notifier);
      await orders.load();
      final online = FakeApi.container.read(ordersProvider).page!;
      expect(online.cachedAt, isNull);
      final id = online.sales.first.id;
      await orders.loadDetail(id);
      await pumpEventQueue();

      _goOffline();
      await orders.load();
      final state = FakeApi.container.read(ordersProvider);
      expect(state.error, isNull);
      expect(state.page!.cachedAt, isNotNull);
      expect(state.page!.hasMore, isFalse);
      expect(
        [for (final s in state.page!.sales) s.id],
        [for (final s in online.sales) s.id],
      );

      // Lọc khác thì vẫn báo mất mạng.
      await orders.setQuery(const SalesQuery(code: '999'));
      expect(FakeApi.container.read(ordersProvider).error, isA<ApiException>());

      expect(await orders.loadDetail(id), isNotNull);
      expect(
        FakeApi.container.read(ordersProvider).detailCachedAt(id),
        isNotNull,
      );
      FakeApi.container.read(networkProvider.notifier).debugStopProbe();
    });

    test(
      'sổ nợ xem lại được lúc mất mạng, nợ tính cả giao dịch chờ gửi',
      () async {
        final c = FakeApi.container;
        final sub = c.listen(customerLedgerProvider(1), (_, _) {});
        addTearDown(sub.close);
        await pumpEventQueue(times: 20);
        final online = c.read(customerLedgerProvider(1)).data!;
        expect(online.entries, isNotEmpty);
        await pumpEventQueue();

        _goOffline();
        await c.read(customerLedgerProvider(1).notifier).load();
        final ledger = c.read(customerLedgerProvider(1)).data!;
        expect(ledger.offline, isTrue);
        expect(ledger.cachedAt, isNotNull);
        expect(ledger.entries.length, online.entries.length);
        expect(
          ledger.customer.debt,
          c.read(offlineViewProvider)!.customerDebt(1),
        );
        c.read(networkProvider.notifier).debugStopProbe();
      },
    );
  });

  group('làm mới định kỳ', () {
    test('có mạng: tải bản chụp và đơn của ca; mất mạng thì thôi', () async {
      final c = FakeApi.container;
      await refreshOfflineCopies(c);
      expect(FakeApi.calls, contains('GET /offline/snapshot'));
      expect(FakeApi.calls.any((x) => x.startsWith('GET /sales?')), isTrue);
      expect(
        await c.read(offlineCacheProvider).get(OfflineCache.shiftSales),
        isNotNull,
      );

      FakeApi.calls.clear();
      c.read(networkProvider.notifier).debugSet(false);
      await refreshOfflineCopies(c);
      expect(FakeApi.calls, isEmpty);
    });
  });

  testWidgets(
    'Chờ gửi: khách thêm lúc mất mạng, đơn chờ khách, sửa và bỏ giao dịch chưa gửi',
    (tester) async {
      _goOffline();
      final added = await _addCoBa();
      await _sync.submit((_) => _debtSale(added));
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/cho-gui');
      await _settle(tester);

      expect(find.text('Thêm khách, Quán bún Cô Ba'), findsOneWidget);
      expect(find.text('Chờ khách'), findsOneWidget);
      expect(
        find.text('Gửi sau khi khách Quán bún Cô Ba lưu xong.'),
        findsOneWidget,
      );
      expect(find.text('Sửa khách'), findsOneWidget);
      expect(find.text('Sửa đơn'), findsOneWidget);

      // Bỏ khách khi còn đơn chờ: báo, không bỏ.
      await tester.tap(find.text('Bỏ').first);
      await _settle(tester);
      expect(_ops, hasLength(2));
      await tester.pump(const Duration(seconds: 4));

      // Bỏ đơn rồi mới bỏ được khách.
      await tester.tap(find.text('Bỏ').last);
      await _settle(tester);
      await tester.tap(find.text('Bỏ hẳn'));
      await _settle(tester);
      expect(_ops.single.isCustomer, isTrue);
      await tester.tap(find.text('Bỏ'));
      await _settle(tester);
      await tester.tap(find.text('Bỏ hẳn'));
      await _settle(tester);
      expect(_ops, isEmpty);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'Chờ gửi: sửa số tiền lần thu đúng lúc khách của nó vừa lưu xong thì lần thu theo khách thật',
    (tester) async {
      _goOffline();
      final added = await _addCoBa();
      await _sync.submit((_) => _debtSale(added));
      await _sync.submit(
        (offline) => collectionOp(
          customer: WholesaleCustomer(
            id: added.id,
            name: added.name,
            initials: added.initials,
            phone: added.phone,
            debt: 340000,
          ),
          amount: 100000,
          method: SalePaymentMethod.cash,
          userId: 2,
          stallId: 1,
          offline: offline,
        ),
      );
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/cho-gui');
      await _settle(tester);

      await tester.tap(find.text('Sửa số tiền'));
      await _settle(tester);
      expect(find.text('Sửa lần thu chờ gửi'), findsOneWidget);
      // Hộp đang mở thì khách lưu xong trên máy chủ (mã 77): lần thu trên máy đổi sang mã thật.
      await _outbox.markSent(_ops.first.id, {'id': 77});
      await tester.enterText(find.byType(TextField), '50000');
      await tester.tap(find.text('Lưu thay đổi'));
      await _settle(tester);

      final collection = _ops.firstWhere((o) => o.isCollection);
      expect(collection.amount, 50000);
      expect(collection.waitsCustomer, isNull);
      expect(collection.path, '/customers/77/collections');
      expect(collection.debtDelta, {77: -50000});
      await unmountApp(tester);
    },
  );

  testWidgets('Chờ gửi: sau khi bấm Ẩn thì mục Đã gửi không còn', (
    tester,
  ) async {
    _goOffline();
    await _sync.submit(
      (_) => _debtSale(WholesaleCustomer.fromJson(_snapshot().customers.first)),
    );
    await _outbox.markSent(_ops.single.id, {
      'id': 13,
      'code': 'DB-A1-081226-013',
    });
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/cho-gui');
    await _settle(tester);
    expect(find.text('Đã gửi hôm nay'), findsOneWidget);
    await tester.tap(find.text('Ẩn'));
    await _settle(tester);
    expect(find.text('Đã gửi hôm nay'), findsNothing);
    expect(_ops.single.hidden, isTrue);
    await unmountApp(tester);
  });

  testWidgets(
    'Chờ gửi: máy chủ báo trùng số điện thoại thì có nút Dùng khách đã có',
    (tester) async {
      _goOffline();
      final added = await _addCoBa();
      await _sync.submit((_) => _debtSale(added));
      await _outbox.markFailed(
        _ops.first.id,
        ApiException(
          status: 422,
          code: 'CUSTOMER_PHONE_TAKEN',
          message: 'Số điện thoại này đã có ở khách Quán cơm Út Mười.',
          meta: const {'customer_id': 1},
        ),
      );
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/cho-gui');
      await _settle(tester);

      expect(
        find.text(
          'Khách Quán bún Cô Ba chưa lưu được (xem mục Cần xem lại) nên giao dịch này chưa gửi.',
        ),
        findsOneWidget,
      );
      await tester.tap(find.text('Dùng khách đã có'));
      await _settle(tester);
      await tester.tap(find.text('Dùng khách đã có').last);
      await _settle(tester);
      expect(_ops.single.isSale, isTrue);
      expect(_ops.single.body['customer_id'], 1);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'mất mạng: thêm khách ở màn Khách, xem sổ nợ và đơn trong ca từ bản giữ trên máy',
    (tester) async {
      setScreenSize(tester, phoneSize);
      // Có mạng: mở sổ nợ và danh sách đơn một lần, máy giữ bản để xem lại.
      await pumpApp(tester, '/khach/1');
      await _settle(tester);
      await unmountApp(tester);
      await FakeApi.container.read(ordersProvider.notifier).load();
      await tester.pump();

      _goOffline();
      FakeApi.container.invalidate(customerLedgerProvider(1));
      final router = await pumpApp(tester, '/khach/1');
      await _settle(tester);
      expect(
        find.textContaining('Mất mạng: các dòng sổ và số liệu ca là bản lúc'),
        findsOneWidget,
      );
      expect(find.textContaining('chưa xem được các dòng sổ'), findsNothing);

      router.go('/don');
      await _settle(tester);
      expect(
        find.textContaining('Mất mạng: đây là danh sách lúc'),
        findsOneWidget,
      );

      router.go('/khach/them');
      await _settle(tester);
      final fields = find.byType(TextField);
      await tester.enterText(
        fields.at(fields.evaluate().length - 4),
        'Quán bún Cô Ba',
      );
      await tester.enterText(
        fields.at(fields.evaluate().length - 3),
        '0907555318',
      );
      await tester.tap(find.text('Thêm khách'));
      await _settle(tester);
      expect(
        find.textContaining('Mất mạng: đã ghi khách Quán bún Cô Ba trên máy'),
        findsOneWidget,
      );
      expect(_ops.single.isCustomer, isTrue);
      expect(find.text('Thêm lúc mất mạng, chờ gửi'), findsOneWidget);
      await unmountApp(tester);
    },
  );
}
