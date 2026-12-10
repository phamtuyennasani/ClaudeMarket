import 'dart:convert';

import 'package:app_sap/api/api_client.dart';
import 'package:app_sap/data/order_draft.dart';
import 'package:app_sap/data/period.dart';
import 'package:app_sap/data/session.dart';
import 'package:app_sap/features/customers/customers_data.dart';
import 'package:app_sap/features/orders/orders_data.dart';
import 'package:app_sap/features/receive/receive_api.dart';
import 'package:app_sap/features/receive/receive_data.dart';
import 'package:app_sap/features/sell/sell_data.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;

import '../support/test_app.dart';

/// Máy đổi tài khoản (đăng xuất hẳn, phiên hết hạn, người khác đăng nhập trên máy đang khóa):
/// dữ liệu của người trước không còn nằm trong app cho người sau thấy.

const _json = {'content-type': 'application/json; charset=utf-8'};

ProviderContainer get _c => FakeApi.container;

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
  quantity: 2,
  unitPrice: 340000,
);

/// Người đang đăng nhập làm dở mỗi thứ một ít: đơn đang tạo, danh sách đơn, chi tiết đơn,
/// bản kiểm hàng, danh mục bán, các khoảng thời gian, lựa chọn "Tất cả" ở Khách sỉ.
Future<void> _useTheApp() async {
  _c.read(orderDraftProvider.notifier)
    ..setCustomer(const DraftCustomer(id: 1, name: 'Quán cơm Út Mười'))
    ..addLine(_eggplant());
  await _c.read(ordersProvider.notifier).load();
  await _c.read(ordersProvider.notifier).loadDetail(10);
  _c.read(receiptChecksProvider.notifier).attach(await fetchReceipt(6));
  await _c.read(sellCatalogProvider.notifier).load();
  await _c.read(periodOptionsProvider.notifier).load();
  _c.read(customerShowAllProvider.notifier).set(true);

  expect(_c.read(orderDraftProvider).lineCount, 1);
  expect(_c.read(ordersProvider).page!.sales, isNotEmpty);
  expect(_c.read(ordersProvider).detail(10), isNotNull);
  expect(_c.read(receiptChecksProvider)[6], isNotNull);
  expect(_c.read(sellCatalogProvider).products, isNotEmpty);
  expect(_c.read(periodOptionsProvider).options, isNotNull);
}

void _expectNothingLeft() {
  expect(_c.read(orderDraftProvider).isEmpty, isTrue);
  expect(_c.read(orderDraftProvider).customer, DraftCustomer.retail);
  expect(_c.read(ordersProvider).page, isNull);
  expect(_c.read(ordersProvider).detail(10), isNull);
  expect(_c.read(receiptChecksProvider)[6], isNull);
  expect(_c.read(sellCatalogProvider).products, isNull);
  expect(_c.read(periodOptionsProvider).options, isNull);
  expect(_c.read(customerShowAllProvider), isFalse);
}

void _expectStillThere() {
  expect(_c.read(orderDraftProvider).lineCount, 1);
  expect(_c.read(ordersProvider).page, isNotNull);
  expect(_c.read(receiptChecksProvider)[6], isNotNull);
  expect(_c.read(sellCatalogProvider).products, isNotNull);
}

/// Kết quả `POST /auth/login` của một nhân viên khác.
http.Response _loginAs({required int userId, int stallId = 1}) {
  final body = FakeApi.fixture('POST/auth/login');
  (body['user'] as Map)['id'] = userId;
  (body['stall'] as Map)['id'] = stallId;
  return http.Response(jsonEncode(body), 200, headers: _json);
}

Future<void> _signIn() => FakeApi.session.signIn(
  phone: '0935 555 447',
  password: 'mat-khau-thu',
  remember: false,
  tablet: false,
);

void main() {
  setUpAppTests();

  test('đăng xuất hẳn: xóa hết dữ liệu của người vừa dùng', () async {
    await _useTheApp();

    await FakeApi.session.signOut();

    expect(FakeApi.calls, contains('POST /auth/logout'));
    expect(FakeApi.sessionState.loggedIn, isFalse);
    _expectNothingLeft();
  });

  test('đăng xuất khi mất mạng: vẫn xóa', () async {
    await _useTheApp();
    FakeApi.overrides['POST /auth/logout'] = (_) =>
        throw http.ClientException('offline');

    await FakeApi.session.signOut();

    _expectNothingLeft();
  });

  test('phiên hết hạn (máy chủ trả 401): xóa như đăng xuất', () async {
    await _useTheApp();
    FakeApi.overrides['GET /me'] = (_) =>
        http.Response('{"message":"Unauthenticated."}', 401, headers: _json);

    await expectLater(
      FakeApi.session.refreshMe(),
      throwsA(isA<ApiException>()),
    );
    await Future<void>.delayed(Duration.zero);

    expect(FakeApi.sessionState.loggedIn, isFalse);
    _expectNothingLeft();
  });

  group('khóa app (đã bật vân tay)', () {
    setUp(() async {
      await _useTheApp();
      expect(await FakeApi.session.enableBiometric(), BiometricOutcome.success);
      FakeApi.session.lock();
      expect(FakeApi.sessionState.locked, isTrue);
    });

    test('khóa rồi mở bằng vân tay: đúng người đó, giữ nguyên', () async {
      _expectStillThere();

      expect(
        await FakeApi.session.unlockWithBiometric(),
        BiometricOutcome.success,
      );

      _expectStillThere();
    });

    test('chính người đó nhập mật khẩu thay vân tay: giữ nguyên', () async {
      FakeApi.overrides['POST /auth/login'] = (_) => _loginAs(userId: 2);

      await _signIn();

      _expectStillThere();
    });

    test('người khác đăng nhập trên máy đang khóa: xóa', () async {
      FakeApi.overrides['POST /auth/login'] = (_) => _loginAs(userId: 3);

      await _signIn();

      expect(FakeApi.sessionState.loggedIn, isTrue);
      _expectNothingLeft();
    });

    test('cùng người nhưng đã chuyển sang sạp khác: xóa', () async {
      FakeApi.overrides['POST /auth/login'] = (_) =>
          _loginAs(userId: 2, stallId: 9);

      await _signIn();

      _expectNothingLeft();
    });

    test('phiên khóa đã bị thu hồi: mở bằng vân tay thì xóa', () async {
      FakeApi.overrides['GET /me'] = (_) =>
          http.Response('{"message":"Unauthenticated."}', 401, headers: _json);

      expect(
        await FakeApi.session.unlockWithBiometric(),
        BiometricOutcome.sessionEnded,
      );

      _expectNothingLeft();
    });
  });
}
