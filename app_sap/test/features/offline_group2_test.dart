import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:app_sap/api/api_client.dart';
import 'package:app_sap/data/offline/network.dart';
import 'package:app_sap/data/offline/outbox.dart';
import 'package:app_sap/data/offline/snapshot.dart';
import 'package:app_sap/data/offline/sync.dart';
import 'package:app_sap/data/order_draft.dart';
import 'package:app_sap/features/orders/order_return_screen.dart';
import 'package:app_sap/features/orders/orders_api.dart';
import 'package:app_sap/features/orders/return_offline.dart';
import 'package:app_sap/features/receive/receipt_confirm.dart';
import 'package:app_sap/features/receive/receive_api.dart';
import 'package:app_sap/features/receive/receive_data.dart';
import 'package:app_sap/features/receive/receive_offline.dart';
import 'package:app_sap/features/sell/sell_offline.dart';
import 'package:app_sap/features/shift/shift_api.dart';
import 'package:app_sap/features/shift/shift_data.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;

import '../support/test_app.dart';

/// Mất mạng, nhóm 2: nhận hàng lúc mất mạng (lô mới bán được ngay, đơn bán lô đó xếp sau lần
/// nhận), khách trả hàng của đơn không ghi nợ, đếm hàng trước khi chốt ca.

const _jsonHeaders = {'content-type': 'application/json; charset=utf-8'};

http.Response _json(Object body, int status) =>
    http.Response(jsonEncode(body), status, headers: _jsonHeaders);

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 400));
  await tester.pump(const Duration(milliseconds: 400));
}

/// Bản chụp mẫu thêm phiếu chờ nhận PN-081226-01 (`GET /receipts/6`). Dòng su su (mã 15) có
/// lô xem trước như máy chủ trả; các dòng khác không có. [withSuSu]: false là su su đã bán hết
/// (không có trong danh mục).
OfflineSnapshot _snapshot({bool withSuSu = true}) {
  final j = FakeApi.fixture('GET/offline/snapshot');
  final products = (j['products'] as List).cast<Json>();
  final suSu = products.firstWhere((p) => p['id'] == 2);
  final lot = suSu.objList('lots').single;
  final receipt = FakeApi.fixture('GET/receipts/6').obj('data');
  final options = lot.objList('sale_options');
  return OfflineSnapshot(
    stallId: j['stall_id'] as int,
    fetchedAt: DateTime(2026, 12, 8, 13),
    products: [
      for (final p in products)
        if (withSuSu || p['id'] != 2) p,
    ],
    customers: (j['customers'] as List).cast(),
    receipts: [
      {
        ...receipt,
        'lines': [
          for (final l in receipt.objList('lines'))
            {
              ...l,
              if (l['id'] == 15) ...{
                'product': {
                  'id': 2,
                  'name': 'Su su',
                  'base_unit': 'kg',
                  'image_url': suSu['image_url'],
                  'packagings': suSu['packagings'],
                },
                'lot_preview': {
                  ...lot,
                  'id': -15,
                  'receipt_id': 6,
                  'receipt_code': 'PN-081226-01',
                  'received_at': '2026-12-08T13:42:00+07:00',
                  'age_days': 0,
                  'received_qty': 500,
                  'received_units': 50,
                  'remaining_qty': 500,
                  'remaining_units': 50,
                  'bao_price': null,
                  'bao_price_locked': false,
                  'sale_options': [
                    {...options[0], 'max_quantity': 50},
                    {...options[1], 'max_quantity': 500},
                  ],
                },
              },
            },
        ],
      },
    ],
  );
}

void _goOffline({bool withSuSu = true}) {
  final c = FakeApi.container;
  c
      .read(offlineSnapshotProvider.notifier)
      .debugSet(_snapshot(withSuSu: withSuSu));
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
OfflineView get _view => FakeApi.container.read(offlineViewProvider)!;

Future<void> _drain() async {
  _sync.kick();
  await pumpEventQueue(times: 50);
  _sync.debugStop();
}

List<String> get _posts => [
  for (final c in FakeApi.calls)
    if (c.startsWith('POST')) c,
];

/// Kiểm phiếu PN-081226-01: đủ mọi dòng, cà tím (dòng 16) không về. [price]: giá bán mặc định
/// của su su nếu đổi.
ReceiptCheck _check({int? price}) {
  final c = FakeApi.container;
  final receipt = Receipt.fromJson(_snapshot().receipt(6)!);
  final checks = c.read(receiptChecksProvider.notifier)..attach(receipt);
  for (final l in receipt.lines) {
    checks.setReceived(6, l.id, l.id == 16 ? 0 : l.expectedQty);
  }
  if (price != null) checks.setPrice(6, 15, price);
  return c.read(receiptChecksProvider)[6]!;
}

OutboxOp _receiptOp({ReceiptCheck? check, bool preview = true}) => receiptOp(
  check: check ?? _check(),
  snapshot: preview ? _snapshot().receipt(6) : null,
  userId: 2,
  stallId: 1,
);

/// Đơn khách lẻ 5 bịch su su từ lô [lotId], trả đủ.
OutboxOp _suSuSale(bool offline, {int lotId = -15}) {
  const total = 475000;
  return saleOp(
    draft: OrderDraft(
      lines: [
        DraftLine(
          productId: 2,
          productName: 'Su su',
          lotId: lotId,
          lotReceivedAt: DateTime(2026, 12, 8, 13, 42),
          packagingId: 4,
          byBaseUnit: false,
          factorEditable: false,
          defaultFactor: 10,
          factor: 10,
          optionLabel: 'Bịch 10 kg',
          unitName: 'bịch',
          baseUnit: 'kg',
          quantity: 5,
          unitPrice: 95000,
        ),
      ],
    ),
    given: total,
    method: SalePaymentMethod.cash,
    quote: localQuote(total: total, given: total),
    userId: 2,
    stallId: 1,
    offline: offline,
  );
}

Sale _sale(int id) =>
    Sale.fromJson(FakeApi.fixture('GET/sales/$id').obj('data'));

void main() {
  setUpAppTests();

  group('nhận hàng lúc mất mạng', () {
    test(
      'lô mới bán được ngay; có mạng gửi lần nhận trước rồi tới đơn, đơn mang mã lô thật',
      () async {
        _goOffline();
        final c = FakeApi.container;
        final check = _check();
        final sub = c.listen(receiveProvider(6), (_, _) {});
        final outcome = await c
            .read(receiveProvider(6).notifier)
            .confirm(check);
        sub.close();
        expect(outcome, isA<ReceiveQueued>());
        expect(c.read(receiptChecksProvider)[6], isNull);
        final op = _ops.single;
        expect(op.kind, OutboxKind.receipt);
        expect(op.path, '/receipts/6/receive');
        expect(op.body['revision'], 0);
        expect(op.body['lines'], hasLength(6));
        // Chỉ dòng có hàng về và có lô xem trước sinh lô trên máy.
        expect(op.receiptTempLots, {-15});

        final suSu = _view.products.firstWhere((p) => p['id'] == 2);
        expect(suSu['lots_count'], 2);
        expect(suSu['remaining_units'], 71);
        final lot = _view.productLots(2)!.objList('lots').last;
        expect(lot['id'], -15);
        expect(lot['remaining_units'], 50);
        expect(lot['default_sale_price'], 95000);
        // Phiếu nhận trên máy còn chờ gửi vẫn trong danh sách lúc mất mạng ("Đã nhận, chờ gửi").
        expect(_view.receipts.single['id'], 6);

        final sale = await _sync.submit(_suSuSale);
        expect(sale, isA<SubmitQueued>());
        expect(_ops.last.tempLots, {-15});
        expect(_ops.last.waits, isTrue);
        expect(
          _view.productLots(2)!.objList('lots').last['remaining_units'],
          45,
        );
        // Đơn chờ phiếu: lần nhận gửi trước, đơn không gửi được trước đó.
        expect(_outbox.nextSendable()?.id, op.id);

        _goOnline();
        await _drain();
        expect(_posts, ['POST /receipts/6/receive', 'POST /sales']);
        final lines = (FakeApi.bodies['POST /sales']! as Json).objList('lines');
        expect(lines.single['lot_id'], 14);
        expect(_outbox.resolvedLotId(-15), 14);
        expect(_ops.first.lotMap[-15], 14);
        expect(_ops.last.lotMilli, {14: 50000});
        expect(_ops.every((o) => o.status == OutboxStatus.sent), isTrue);
        // Đã gửi lần nhận: bản chụp cũ còn ghi phiếu chờ nhận nhưng danh sách bỏ phiếu đó.
        expect(_view.receipts, isEmpty);
      },
    );

    test(
      'sản phẩm đang hết hàng: lô nhận trên máy thêm sản phẩm vào danh mục, giá theo giá vựa nhập',
      () async {
        _goOffline(withSuSu: false);
        expect(_view.products.any((p) => p['id'] == 2), isFalse);
        await _sync.submit((_) => _receiptOp(check: _check(price: 100000)));

        final suSu = _view.products.firstWhere((p) => p['id'] == 2);
        expect(suSu['name'], 'Su su');
        expect(suSu['lots_count'], 1);
        expect(suSu['remaining_units'], 50);
        expect(suSu['unit_name'], 'bịch');
        expect(suSu['default_sale_price'], 100000);
        final lot = _view.productLots(2)!.objList('lots').single;
        expect(
          [for (final o in lot.objList('sale_options')) o['suggested_price']],
          [100000, 10000],
        );
        expect(_view.productLots(2)!['packagings'], hasLength(2));
      },
    );

    test('lô nhận một phần: số còn và số tối đa theo số vựa nhận thật', () {
      final line = _snapshot().receipt(6)!.objList('lines').first;
      final lot = receivedLot(
        line,
        received: 45.5,
        price: 96000,
        at: DateTime(2026, 12, 8, 14, 5),
      )!;
      expect(lot['id'], -15);
      expect(lot['remaining_qty'], 455);
      expect(lot['remaining_units'], 45.5);
      expect(lot['received_at'], startsWith('2026-12-08T14:05:00'));
      expect(
        [for (final o in lot.objList('sale_options')) o['max_quantity']],
        [45.5, 455],
      );
      expect(
        [for (final o in lot.objList('sale_options')) o['suggested_price']],
        [96000, 9600],
      );
      // Hàng không về thì không có lô.
      expect(
        receivedLot(line, received: 0, price: 96000, at: DateTime(2026)),
        isNull,
      );
    });

    test(
      'thương lái sửa phiếu: lần nhận bị từ chối, đơn chờ; kiểm lại thì lần mới thay chỗ, đơn gửi theo',
      () async {
        _goOffline();
        await _sync.submit((_) => _receiptOp());
        await _sync.submit(_suSuSale);
        FakeApi.overrides['POST /receipts/6/receive'] = (_) => _json({
          'message': 'Thương lái vừa sửa phiếu này. Kiểm lại rồi cập nhật.',
          'code': 'RECEIPT_CHANGED',
          'meta': {'revision': 1},
        }, 409);
        _goOnline();
        await _drain();
        final failed = _ops.first;
        expect(failed.status, OutboxStatus.failed);
        expect(_ops.last.status, OutboxStatus.pending);
        expect(_posts, ['POST /receipts/6/receive']);
        // Còn đơn bán lô của lần nhận này thì không bỏ được.
        await expectLater(_outbox.remove(failed.id), throwsStateError);

        FakeApi.overrides.remove('POST /receipts/6/receive');
        final again = await _sync.submit(
          (_) => _receiptOp(preview: false),
          replaces: failed.id,
        );
        expect(again, isA<SubmitSent>());
        expect(_ops, hasLength(2));
        expect(_ops.first.isReceipt, isTrue);
        expect(_ops.first.id, isNot(failed.id));
        expect(_ops.last.tempLots, isEmpty);
        await _drain();
        expect(_posts.last, 'POST /sales');
        expect(
          (FakeApi.bodies['POST /sales']! as Json)
              .objList('lines')
              .single['lot_id'],
          14,
        );
        expect(_ops.every((o) => o.status == OutboxStatus.sent), isTrue);
      },
    );

    test(
      'phiếu đã nhận ở máy khác: dùng lô đã nhận, bỏ lần nhận trên máy, đơn ghi vào lô đó',
      () async {
        _goOffline();
        await _sync.submit((_) => _receiptOp());
        await _sync.submit(_suSuSale);
        await _outbox.markFailed(
          _ops.first.id,
          ApiException(
            status: 409,
            code: 'RECEIPT_NOT_WAITING',
            message: 'Phiếu này đã được nhận.',
          ),
        );
        await _outbox.adoptReceipt(_ops.first.id, {-15: 14});
        expect(_ops.single.isSale, isTrue);
        expect(_ops.single.waits, isFalse);
        expect(_ops.single.body.objList('lines').single['lot_id'], 14);
        expect(_ops.single.info.objList('lines').single['lot_id'], 14);
        expect(_outbox.resolvedLotId(-15), 14);
        _goOnline();
        await _drain();
        expect(_posts, ['POST /sales']);
      },
    );

    test(
      'đơn đang tạo cầm mã lô tạm: lần nhận gửi xong thì đổi sang mã thật',
      () async {
        _goOffline();
        final c = FakeApi.container;
        await _sync.submit((_) => _receiptOp());
        final (_, lines) = draftOf(_suSuSale(true));
        c
            .read(orderDraftProvider.notifier)
            .restore(DraftCustomer.retail, lines);
        _goOnline();
        await _drain();
        expect(c.read(orderDraftProvider).lines.single.lotId, 14);
      },
    );

    test(
      'lô nhận lúc mất mạng không còn trên máy: lưu đơn báo chọn lô khác',
      () async {
        _goOffline();
        await expectLater(
          _sync.submit(_suSuSale),
          throwsA(
            isA<ApiException>().having((e) => e.code, 'code', 'LOT_GONE'),
          ),
        );
        expect(_ops, isEmpty);
      },
    );
  });

  group('khách trả hàng lúc mất mạng', () {
    test(
      'đơn không ghi nợ: tính trên máy như máy chủ, trả nốt phần còn lại lấy đúng số tiền còn lại',
      () async {
        _goOffline();
        final sale = _sale(6);
        expect(returnableOffline(sale), isTrue);
        expect(returnableOffline(_sale(9)), isFalse);
        final body = [
          {'sale_line_id': 11, 'quantity': 2},
          {'sale_line_id': 12, 'quantity': 46},
        ];
        final q = localReturnQuote(sale, body, const {});
        expect(q.lineAmounts, {11: 320000, 12: 276000});
        expect(q.total, 596000);
        expect(q.cashRefund, 596000);
        expect(q.debtOffset, 0);

        await _sync.submit(
          (_) =>
              returnOp(sale: sale, body: body, quote: q, userId: 2, stallId: 1),
        );
        final op = _ops.single;
        expect(op.kind, OutboxKind.saleReturn);
        expect(op.path, '/sales/6/returns');
        expect(op.body['expected_refund'], 596000);
        expect(op.lotMilli, {11: -20000, 13: -46000});
        // Hàng trả nhập lại lô: cà rốt lô 11 còn 180 kg thành 200 kg.
        final carrot = _view.productLots(4)!.objList('lots').single;
        expect(carrot['remaining_qty'], 200);

        final queued = queuedReturns(_ops, 6);
        expect(queued[11], (milli: 2000, amount: 320000));
        // Trả nốt 4 bịch cà rốt còn lại: lấy đúng phần tiền còn lại của dòng.
        final rest = localReturnQuote(sale, [
          {'sale_line_id': 11, 'quantity': 4},
        ], queued);
        expect(rest.total, 640000);
      },
    );

    test(
      'máy chủ tính tiền trả lại khác: cần xem lại, ghi theo số máy chủ thì gửi được',
      () async {
        _goOffline();
        final sale = _sale(6);
        final body = [
          {'sale_line_id': 11, 'quantity': 1},
        ];
        await _sync.submit(
          (_) => returnOp(
            sale: sale,
            body: body,
            quote: localReturnQuote(sale, body, const {}),
            userId: 2,
            stallId: 1,
          ),
        );
        var refused = true;
        FakeApi.overrides['POST /sales/6/returns'] = (req) {
          final sent = jsonDecode(req.body) as Json;
          if (refused) {
            return _json({
              'message': 'Máy chủ tính tiền trả lại khách là 150.000đ.',
              'code': 'REFUND_AMOUNT_DIFFERS',
              'meta': {
                'cash_refund_amount': 150000,
                'debt_offset_amount': 10000,
                'expected_refund': sent['expected_refund'],
              },
            }, 409);
          }
          return _json({
            'data': {
              'id': 7,
              'created_at': '2026-12-08T14:00:00+07:00',
              'total_amount': 160000,
              'debt_offset_amount': 10000,
              'cash_refund_amount': 150000,
              'debt_after': 0,
              'lines': [
                {'sale_line_id': 11, 'quantity': 1, 'amount': 160000},
              ],
            },
            'sale': FakeApi.fixture('GET/sales/6')['data'],
          }, 201);
        };
        _goOnline();
        await _drain();
        final op = _ops.single;
        expect(op.status, OutboxStatus.failed);
        expect(op.errorMeta['cash_refund_amount'], 150000);

        refused = false;
        await _outbox.replace(
          op.id,
          returnWithRefund(op, newOutboxId(), 150000),
        );
        await _drain();
        expect(_ops.single.status, OutboxStatus.sent);
        expect(
          (FakeApi.bodies['POST /sales/6/returns']! as Json)['expected_refund'],
          150000,
        );
      },
    );

    test(
      'bản nháp trả hàng: mất mạng thì tính trên máy và ghi vào hàng chờ; đơn ghi nợ thì cần mạng',
      () async {
        _goOffline();
        final c = FakeApi.container;
        final sale = _sale(6);
        final sub = c.listen(returnDraftProvider(sale), (_, _) {});
        final draft = c.read(returnDraftProvider(sale).notifier);
        draft.toggle(0, true);
        await Future<void>.delayed(const Duration(milliseconds: 350));
        var d = c.read(returnDraftProvider(sale));
        expect(d.offlineQuote, isTrue);
        expect(d.quote?.cashRefund, 160000);
        draft.setNote(' Hàng dập ');
        final outcome = await draft.submit();
        expect(outcome, isA<ReturnQueued>());
        expect(outcome!.message, contains('trả lại khách 160.000đ'));
        // Ghi chú nằm trong giao dịch chờ gửi, cả khi ghi lại theo số tiền của máy chủ.
        expect(_ops.single.body['note'], 'Hàng dập');
        expect(_ops.single.info['note'], 'Hàng dập');
        expect(
          returnWithRefund(_ops.single, 'x', 150000).body['note'],
          'Hàng dập',
        );
        sub.close();
        await pumpEventQueue();

        // Mở lại hộp trả hàng: dòng cà rốt chỉ còn trả được 5 bịch.
        final again = c.listen(returnDraftProvider(sale), (_, _) {});
        d = c.read(returnDraftProvider(sale));
        expect(d.maxOf(0), 5);
        expect(d.returnedOf(0), 1);
        again.close();

        // Đơn ghi nợ: không tính trên máy, ghi nhận báo lỗi mạng.
        final debtSale = _sale(9);
        final sub2 = c.listen(returnDraftProvider(debtSale), (_, _) {});
        final debtDraft = c.read(returnDraftProvider(debtSale).notifier);
        debtDraft.toggle(0, true);
        await Future<void>.delayed(const Duration(milliseconds: 350));
        expect(c.read(returnDraftProvider(debtSale)).offlineQuote, isFalse);
        expect(await debtDraft.submit(), isNull);
        expect(c.read(returnDraftProvider(debtSale)).submitError, isNotNull);
        expect(_ops, hasLength(1));
        sub2.close();
      },
    );
  });

  group('đếm hàng trước khi chốt ca', () {
    test(
      'khoản chi lưu nháp trên máy chủ: máy khác lưu thì lấy của máy chủ, sửa thêm trên máy này thì giữ',
      () async {
        final c = FakeApi.container;
        final sheet = FakeApi.fixture('GET/shifts/current/count-sheet');
        var draft = <String, Object?>{
          'expenses': [
            {
              'kind': 'loading',
              'name': 'Bốc xếp',
              'amount': 100000,
              'note': null,
            },
          ],
          'total': 100000,
          'saved_at': '2026-12-08T10:20:00+07:00',
          'saved_by': 'Trần Thị Mai',
        };
        FakeApi.overrides['GET /shifts/current/count-sheet'] = (_) =>
            _json({...sheet, 'expense_draft': draft}, 200);
        FakeApi.overrides['PUT /shifts/current/expense-draft'] = (_) => _json({
          'data': {
            'expenses': [
              {'kind': 'wage', 'name': 'Lương', 'amount': 200000, 'note': null},
            ],
            'total': 200000,
            'saved_at': '2026-12-08T15:00:00+07:00',
            'saved_by': 'Trần Thị Mai',
          },
        }, 200);

        Future<CountSheetModel> open(Object owner) async {
          c.listen(countSheetProvider(owner), (_, _) {});
          await pumpEventQueue(times: 20);
          return c.read(countSheetProvider(owner));
        }

        // Máy này chưa có nháp: lấy bản của máy chủ.
        final first = Object();
        var m = await open(first);
        expect(m.fixedExpenses, {ExpenseKind.loading: 100000});
        expect(m.savedDraft!.savedBy, 'Trần Thị Mai');
        expect(m.draftChanged, isFalse);
        c.read(countSheetProvider(first).notifier)
          ..setFixedExpense(ExpenseKind.loading, 0)
          ..setFixedExpense(ExpenseKind.freight, 30000);
        expect(c.read(countSheetProvider(first)).draftChanged, isTrue);
        await Future<void>.delayed(const Duration(milliseconds: 500));

        // Mở lại, máy chủ vẫn bản cũ: giữ số đã sửa trên máy.
        m = await open(Object());
        expect(m.fixedExpenses, {ExpenseKind.freight: 30000});
        expect(m.draftChanged, isTrue);

        // Máy khác vừa lưu bản mới: lấy bản của máy chủ.
        draft = {
          ...draft,
          'expenses': [
            {
              'kind': 'other',
              'name': 'Đá lạnh',
              'amount': 40000,
              'note': '2 bao',
            },
          ],
          'total': 40000,
          'saved_at': '2026-12-08T11:05:00+07:00',
          'note': 'Nhờ chốt giúp',
          'saved_by': 'Nguyễn Văn Hùng',
        };
        final third = Object();
        m = await open(third);
        expect(m.fixedExpenses, isEmpty);
        expect(m.otherExpenses.single.name, 'Đá lạnh');
        expect(m.otherExpenses.single.note, '2 bao');
        expect(m.closeNote, 'Nhờ chốt giúp');
        expect(m.draftChanged, isFalse);

        // Lưu nháp: nháp trên máy ghi lại bản máy chủ vừa lưu.
        final n3 = c.read(countSheetProvider(third).notifier);
        final saved = await n3.saveDraft();
        expect(saved.savedAtRaw, '2026-12-08T15:00:00+07:00');
        expect(c.read(countSheetProvider(third)).savedDraft, same(saved));
        expect(
          (FakeApi.bodies['PUT /shifts/current/expense-draft']!
              as Json)['expenses'],
          [
            {
              'kind': 'other',
              'name': 'Đá lạnh',
              'amount': 40000,
              'note': '2 bao',
            },
          ],
        );
        await Future<void>.delayed(const Duration(milliseconds: 500));
        final local =
            jsonDecode(
                  (await FakeApi.localStore.read(CountSheetNotifier.draftKey))!,
                )
                as Json;
        expect(local['expense_base'], '2026-12-08T15:00:00+07:00');
      },
    );

    test(
      'mất mạng: bảng đếm từ bản chụp, số đếm lưu nháp; có mạng thì giữ số, lô sổ đổi phải đếm lại',
      () async {
        _goOffline();
        final c = FakeApi.container;
        final first = Object();
        final sub = c.listen(countSheetProvider(first), (_, _) {});
        await pumpEventQueue(times: 20);
        var m = c.read(countSheetProvider(first));
        expect(m.offlineAt, isNotNull);
        expect(m.lots, hasLength(12));
        expect(m.lots.first.lotId, 1);
        expect(m.sheet!.shift.id, 4);
        final notifier = c.read(countSheetProvider(first).notifier);
        notifier
          ..setCounted(8, 205)
          ..setNote(8, 'Dập')
          ..setCounted(1, 78)
          ..setFixedExpense(ExpenseKind.loading, 50000)
          ..setCloseNote('Xe về trễ');
        await Future<void>.delayed(const Duration(milliseconds: 500));
        expect(
          await FakeApi.localStore.read(CountSheetNotifier.draftKey),
          isNotNull,
        );
        sub.close();
        await pumpEventQueue();

        // Có mạng: lô cà tím 1 vừa bán bớt trên máy khác (sổ 60 kg).
        _goOnline();
        final sheet = FakeApi.fixture('GET/shifts/current/count-sheet');
        FakeApi.overrides['GET /shifts/current/count-sheet'] = (_) => _json({
          ...sheet,
          'lines': [
            for (final l in sheet.objList('lines'))
              l['lot_id'] == 1 ? {...l, 'book_qty': 60} : l,
          ],
        }, 200);
        final second = Object();
        final sub2 = c.listen(countSheetProvider(second), (_, _) {});
        await pumpEventQueue(times: 20);
        m = c.read(countSheetProvider(second));
        expect(m.offlineAt, isNull);
        final suSu = m.lots.firstWhere((l) => l.lotId == 8);
        expect(suSu.countedQty, 205);
        expect(suSu.note, 'Dập');
        final eggplant = m.lots.firstWhere((l) => l.lotId == 1);
        expect(eggplant.needsRecount, isTrue);
        expect(eggplant.bookQty, 60);
        expect(m.recountCount, 1);
        expect(m.fixedExpenses, {ExpenseKind.loading: 50000});
        expect(m.closeNote, 'Xe về trễ');

        // Chốt xong thì bỏ nháp.
        final n2 = c.read(countSheetProvider(second).notifier)
          ..setCounted(1, 60);
        await n2.close();
        await pumpEventQueue();
        expect(
          await FakeApi.localStore.read(CountSheetNotifier.draftKey),
          isNull,
        );
        sub2.close();
      },
    );
  });

  testWidgets(
    'Chờ gửi: lần nhận bị từ chối có nút Kiểm lại phiếu, đơn bán lô của nó chờ phiếu',
    (tester) async {
      _goOffline();
      await _sync.submit((_) => _receiptOp());
      await _sync.submit(_suSuSale);
      await _outbox.markFailed(
        _ops.first.id,
        ApiException(
          status: 409,
          code: 'RECEIPT_CHANGED',
          message: 'Thương lái vừa sửa phiếu này.',
        ),
      );
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/cho-gui');
      await _settle(tester);

      expect(find.text('Nhận hàng, PN-081226-01'), findsOneWidget);
      expect(find.text('Kiểm lại phiếu'), findsOneWidget);
      expect(find.text('Chờ phiếu'), findsOneWidget);
      expect(
        find.text(
          'Phiếu PN-081226-01 nhận lúc mất mạng chưa lưu được (xem mục Cần xem lại) nên đơn này chưa gửi.',
        ),
        findsOneWidget,
      );
      // Còn đơn bán lô của lần nhận: không bỏ được.
      await tester.tap(find.text('Bỏ').first);
      await _settle(tester);
      expect(_ops, hasLength(2));
      await tester.pump(const Duration(seconds: 4));
      await unmountApp(tester);
    },
  );

  testWidgets('Chờ gửi: phiếu đã nhận ở nơi khác thì Dùng lô đã nhận', (
    tester,
  ) async {
    _goOffline();
    await _sync.submit((_) => _receiptOp());
    await _sync.submit(_suSuSale);
    await _outbox.markFailed(
      _ops.first.id,
      ApiException(
        status: 409,
        code: 'RECEIPT_NOT_WAITING',
        message: 'Phiếu này đã được nhận.',
      ),
    );
    // Có mạng: phiếu trên máy chủ đã nhận (lô su su là lô 14).
    FakeApi.overrides['GET /receipts/6'] = (_) => http.Response.bytes(
      File('test/fixtures/POST/receipts/6/receive.json').readAsBytesSync(),
      200,
      headers: _jsonHeaders,
    );
    _goOnline();
    setScreenSize(tester, phoneSize);
    await pumpApp(tester, '/cho-gui');
    await _settle(tester);

    await tester.tap(find.text('Dùng lô đã nhận'));
    await _settle(tester);
    await tester.tap(find.text('Dùng lô đã nhận').last);
    await _settle(tester);
    expect(_ops.single.isSale, isTrue);
    expect(_ops.single.body.objList('lines').single['lot_id'], 14);
    await unmountApp(tester);
  });

  testWidgets(
    'mất mạng: Nhận hàng hiện phiếu chờ nhận từ bản chụp và vẫn kiểm được',
    (tester) async {
      _goOffline();
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/nhan-hang');
      await _settle(tester);
      expect(
        find.textContaining('Mất mạng: phiếu chờ nhận theo bản giữ'),
        findsOneWidget,
      );
      expect(find.text('PN-081226-01'), findsOneWidget);

      router.go('/nhan-hang/6');
      await _settle(tester);
      expect(find.text('Nhận hàng PN-081226-01'), findsOneWidget);
      expect(
        find.textContaining('Mất mạng: phiếu lấy từ bản giữ trên máy'),
        findsOneWidget,
      );
      await unmountApp(tester);
    },
  );

  test(
    'nhập nhiều hơn phiếu: lô trên máy tính bằng số trên phiếu như máy chủ',
    () async {
      _goOffline();
      _check();
      final c = FakeApi.container;
      // Phiếu ghi 50 bịch su su, vựa gõ 60.
      c.read(receiptChecksProvider.notifier).setReceived(6, 15, 60);
      final op = _receiptOp(check: c.read(receiptChecksProvider)[6]!);
      await _sync.submit((_) => op);

      final line = op.info
          .objList('lines')
          .firstWhere((l) => l['line_id'] == 15);
      expect(line['received'], 50);
      expect(line.obj('lot')['remaining_units'], 50);
      expect(_view.productLots(2)!.objList('lots').last['remaining_units'], 50);
      // Nội dung gửi giữ số đã gõ để thương lái lập phiếu cho phần dư.
      final sent = op.body
          .objList('lines')
          .firstWhere((l) => l['line_id'] == 15);
      expect(sent['received_qty'], 60);
    },
  );

  testWidgets(
    'ghi chú của vựa cho cả phiếu đi theo lần nhận trên máy, hiện ở Chờ gửi và phiếu',
    (tester) async {
      _goOffline();
      _check();
      final c = FakeApi.container;
      c
          .read(receiptChecksProvider.notifier)
          .setReceiptNote(6, ' Xe tới trễ 1 tiếng ');
      final op = _receiptOp(check: c.read(receiptChecksProvider)[6]!);
      expect(op.body['note'], 'Xe tới trễ 1 tiếng');
      await _sync.submit((_) => op);

      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/cho-gui');
      await _settle(tester);
      expect(find.text('Ghi chú: Xe tới trễ 1 tiếng'), findsOneWidget);
      await unmountApp(tester);

      await pumpApp(tester, '/nhan-hang/6');
      await _settle(tester);
      expect(
        find.text('Ghi chú lúc nhận hàng: Xe tới trễ 1 tiếng'),
        findsOneWidget,
      );
      await unmountApp(tester);
    },
  );

  test(
    'bản chụp còn bản sửa cũ của phiếu thì không dựng lô trên máy từ nó',
    () async {
      _goOffline();
      final c = FakeApi.container;
      // Phiếu trên màn là bản sửa 1 (tải lúc còn mạng), bản chụp còn bản sửa 0.
      final receipt = Receipt.fromJson({
        ..._snapshot().receipt(6)!,
        'revision': 1,
      });
      final checks = c.read(receiptChecksProvider.notifier)..attach(receipt);
      for (final l in receipt.lines) {
        checks.setReceived(6, l.id, l.expectedQty);
      }
      final sub = c.listen(receiveProvider(6), (_, _) {});
      final outcome = await c
          .read(receiveProvider(6).notifier)
          .confirm(c.read(receiptChecksProvider)[6]!);
      sub.close();
      expect(outcome, isA<ReceiveQueued>());
      expect(_ops.single.body['revision'], 1);
      expect(_ops.single.receiptTempLots, isEmpty);
    },
  );

  test(
    'số còn trả được tính theo phần nghìn: 2,3 trừ 1,1 đã trả trên máy còn đúng 1,2',
    () {
      final j = FakeApi.fixture('GET/sales/6').obj('data');
      final lines = j.objList('lines');
      final sale = Sale.fromJson({
        ...j,
        'lines': [
          {
            ...lines.first,
            'quantity': 2.3,
            'returned_quantity': 0,
            'returnable_quantity': 2.3,
          },
          ...lines.skip(1),
        ],
      });
      final d = ReturnDraft(
        sale,
        queued: {lines.first.integer('id'): (milli: 1100, amount: 0)},
      );
      expect(d.maxOf(0), 1.2);
      expect(d.returnedOf(0), 1.1);
    },
  );

  test(
    'tải lại bảng đếm đang hiện: lô để nguyên số điền sẵn mà sổ đã đổi cũng phải đếm lại',
    () async {
      _goOffline();
      final c = FakeApi.container;
      final key = Object();
      final sub = c.listen(countSheetProvider(key), (_, _) {});
      await pumpEventQueue(times: 20);
      c.read(countSheetProvider(key).notifier)
        ..setCounted(8, 205)
        ..setNote(8, 'Dập');
      final before = c
          .read(countSheetProvider(key))
          .lots
          .firstWhere((l) => l.lotId == 1);
      expect(before.countedQty, before.bookQty);
      expect(before.bookQty, isNot(60));

      // Có mạng lại: bảng của máy chủ ghi lô cà tím 1 còn 60 kg (máy khác vừa bán).
      final sheet = FakeApi.fixture('GET/shifts/current/count-sheet');
      FakeApi.overrides['GET /shifts/current/count-sheet'] = (_) => _json({
        ...sheet,
        'lines': [
          for (final l in sheet.objList('lines'))
            l['lot_id'] == 1 ? {...l, 'book_qty': 60} : l,
        ],
      }, 200);
      _goOnline();
      await pumpEventQueue(times: 20);
      final m = c.read(countSheetProvider(key));
      expect(m.offlineAt, isNull);
      final eggplant = m.lots.firstWhere((l) => l.lotId == 1);
      expect(eggplant.bookQty, 60);
      expect(eggplant.needsRecount, isTrue);
      expect(m.recountCount, greaterThanOrEqualTo(1));
      final suSu = m.lots.firstWhere((l) => l.lotId == 8);
      expect(suSu.countedQty, 205);
      expect(suSu.note, 'Dập');
      sub.close();
      await pumpEventQueue();
    },
  );

  testWidgets(
    'lần nhận vừa gửi xong mà phiếu trên màn còn là bản chờ nhận thì không cho kiểm lại',
    (tester) async {
      _goOffline();
      await _sync.submit((_) => _receiptOp());
      // Máy chủ đã nhận lần nhận này; màn còn giữ phiếu của bản chụp (chờ nhận).
      await _outbox.markSent(_ops.single.id, {
        'id': 6,
        'code': 'PN-081226-01',
        'lines': [
          {'id': 15, 'lot_id': 14},
        ],
      });
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/nhan-hang/6');
      await _settle(tester);
      expect(find.text('Đã nhận, đã gửi lên máy chủ'), findsOneWidget);
      expect(find.text('Cập nhật đã nhận hàng'), findsNothing);
      await unmountApp(tester);
    },
  );

  test(
    'lô vừa gửi xong mà bản chụp đang tải dở đã có thì không hiện hai lần',
    () async {
      _goOffline();
      await _sync.submit((_) => _receiptOp());
      _goOnline();
      await _drain();
      expect(_ops.single.lotMap[-15], 14);

      // Bản chụp bắt đầu tải trước lúc gửi xong, nhưng máy chủ đã tính phiếu: có sẵn lô 14.
      final snap = _snapshot();
      FakeApi.container
          .read(offlineSnapshotProvider.notifier)
          .debugSet(
            OfflineSnapshot(
              stallId: snap.stallId,
              fetchedAt: DateTime(2026, 12, 8, 13),
              products: [
                for (final p in snap.products)
                  if (p['id'] == 2)
                    {
                      ...p,
                      'lots': [
                        ...p.objList('lots'),
                        {...p.objList('lots').single, 'id': 14},
                      ],
                    }
                  else
                    p,
              ],
              customers: snap.customers,
            ),
          );
      final lots = _view.productLots(2)!.objList('lots');
      expect(lots, hasLength(2));
      expect(lots.where((l) => l['id'] == 14), hasLength(1));
    },
  );

  test(
    'gửi xong giao dịch lúc bản chụp đang tải dở thì tải thêm một lần sau đó',
    () async {
      final snapshot = FakeApi.container.read(offlineSnapshotProvider.notifier);
      int fetches() =>
          FakeApi.calls.where((x) => x == 'GET /offline/snapshot').length;

      final first = snapshot.refresh(force: true);
      // Gửi xong trong lúc lần trên chưa về: lần đó có thể đã tính giao dịch, có thể chưa.
      unawaited(snapshot.refresh(force: true));
      // Lệnh tải lại thường (mở Bán hàng) trong lúc đó thì không tải thêm.
      unawaited(snapshot.refresh());
      await first;
      await pumpEventQueue();
      expect(fetches(), 2);
    },
  );

  test(
    'danh sách Nhận hàng có phiếu chờ nhận mà bản chụp chưa có thì tải lại bản chụp một lần',
    () async {
      final c = FakeApi.container;
      Future<void> loadList() async {
        final sub = c.listen(receiptsProvider(ReceiptTab.todo), (_, _) {});
        await c.read(receiptsProvider(ReceiptTab.todo).notifier).load();
        await pumpEventQueue();
        sub.close();
      }

      int snapshots() =>
          FakeApi.calls.where((x) => x == 'GET /offline/snapshot').length;

      await loadList();
      expect(snapshots(), 1);
      // Bản chụp mẫu chưa có phiếu đó: không tải lại nữa cho tới khi phiếu đổi bản sửa.
      await loadList();
      expect(snapshots(), 1);

      // Bản chụp đã có phiếu (đúng bản sửa): không tải lại.
      c.read(offlineSnapshotProvider.notifier).debugSet(_snapshot());
      c.read(offlineSnapshotProvider.notifier).refreshForReceipts([
        (id: 6, revision: 0),
      ]);
      expect(snapshots(), 1);
      // Thương lái sửa phiếu sau lần chụp: tải lại.
      c.read(offlineSnapshotProvider.notifier).refreshForReceipts([
        (id: 6, revision: 1),
      ]);
      await pumpEventQueue();
      expect(snapshots(), 2);
    },
  );

  testWidgets(
    'mất mạng: phiếu vừa nhận trên máy vẫn ở Cần làm, nhãn Đã nhận, chờ gửi',
    (tester) async {
      _goOffline();
      await _sync.submit((_) => _receiptOp());
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/nhan-hang');
      await _settle(tester);
      expect(find.text('PN-081226-01'), findsOneWidget);
      expect(find.text('Đã nhận, chờ gửi'), findsOneWidget);
      expect(find.text('Xem chờ gửi'), findsOneWidget);
      await unmountApp(tester);
    },
  );

  testWidgets(
    'mất mạng: màn Ca cho đếm hàng trước, bấm Chốt ca thì báo cần có mạng',
    (tester) async {
      _goOffline();
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/ca');
      await _settle(tester);
      await tester.tap(find.text('Đếm hàng trước'));
      await _settle(tester);
      expect(
        find.textContaining('Mất mạng: bảng đếm theo số trên máy'),
        findsOneWidget,
      );
      await tester.tap(find.text('Chốt ca').last);
      await _settle(tester);
      expect(find.text('Chốt ca cần có mạng'), findsOneWidget);
      await unmountApp(tester);
    },
  );
}
