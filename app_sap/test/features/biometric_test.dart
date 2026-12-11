import 'dart:convert';

import 'package:app_sap/api/api_client.dart';
import 'package:app_sap/api/token_store.dart';
import 'package:app_sap/data/biometrics.dart';
import 'package:app_sap/features/auth/routes.dart';
import 'package:app_sap/features/more/routes.dart';
import 'package:app_sap/features/more/widgets/more_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;
import 'package:local_auth/local_auth.dart';

import '../support/test_app.dart';

/// Đăng nhập bằng vân tay hoặc khuôn mặt thật (`local_auth`), chạy với vân tay giả
/// ([FakeBiometrics]) và API giả.
final _routes = <RouteBase>[
  ...authRoutes,
  ...moreRoutes,
  GoRoute(path: '/ban-hang', builder: (_, _) => const Text('Màn Bán hàng')),
];

const _phoneButton = 'Dùng vân tay hoặc khuôn mặt';
const _tabletButton = 'Đăng nhập bằng vân tay hoặc khuôn mặt';

http.Response _json(Object body, int status) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

MemoryTokenStore get _store => FakeApi.tokenStore;

/// Đăng nhập (không ghi nhớ), bật vân tay rồi khóa app.
Future<void> _enableAndLock() async {
  expect(await FakeApi.session.enableBiometric(), BiometricOutcome.success);
  FakeApi.session.lock();
  expect(FakeApi.sessionState.locked, isTrue);
  FakeApi.calls.clear();
  FakeApi.bodies.clear();
}

/// Máy vừa mở app: kho bảo mật có token, bản `GET /me` và số đã bật vân tay.
Future<void> _coldStartWithBiometric({bool remember = false}) async {
  _store
    ..token = 'test-token'
    ..me = jsonEncode(FakeApi.fixture('GET/me'))
    ..remember = remember
    ..biometricPhone = '0935555447';
  FakeApi.session
    ..signOutForTest()
    ..debugUpdate((s) => s.copyWith(phone: '', biometricPhone: () => null));
  await FakeApi.session.restore();
}

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

void main() {
  setUpAppTests();

  group('bật, tắt', () {
    test(
      'bật khi chưa ghi nhớ: hỏi vân tay, phiên không hết hạn, lưu token',
      () async {
        expect(FakeApi.sessionState.remembered, isFalse);

        expect(
          await FakeApi.session.enableBiometric(),
          BiometricOutcome.success,
        );

        expect(FakeApi.biometrics.reasons, hasLength(1));
        expect(FakeApi.bodies['PUT /auth/remember'], {'remember': true});
        expect(FakeApi.sessionState.biometricEnabled, isTrue);
        expect(_store.biometricPhone, '0935555447');
        expect(_store.token, 'test-token');
        expect(_store.remember, isFalse);
        expect(jsonDecode(_store.me!), containsPair('user', isA<Map>()));
      },
    );

    test('đã ghi nhớ thì không cần đổi hạn phiên', () async {
      FakeApi.session.debugUpdate((s) => s.copyWith(remembered: true));
      expect(await FakeApi.session.enableBiometric(), BiometricOutcome.success);
      expect(FakeApi.calls, isNot(contains('PUT /auth/remember')));
      expect(_store.remember, isTrue);
    });

    test(
      'máy chưa cài vân tay hoặc hủy hộp: không bật, không gọi máy chủ',
      () async {
        FakeApi.biometrics.isAvailable = false;
        expect(
          await FakeApi.session.enableBiometric(),
          BiometricOutcome.notAvailable,
        );

        FakeApi.biometrics
          ..isAvailable = true
          ..outcomes.add(BiometricOutcome.cancelled);
        expect(
          await FakeApi.session.enableBiometric(),
          BiometricOutcome.cancelled,
        );

        expect(FakeApi.sessionState.biometricEnabled, isFalse);
        expect(_store.token, isNull);
        expect(FakeApi.calls, isEmpty);
      },
    );

    test(
      'tắt khi chưa ghi nhớ: bỏ token, phiên hết hạn lại sau 16 giờ',
      () async {
        await FakeApi.session.enableBiometric();

        await FakeApi.session.disableBiometric();

        expect(FakeApi.sessionState.biometricEnabled, isFalse);
        expect(_store.biometricPhone, isNull);
        expect(_store.token, isNull);
        expect(FakeApi.bodies['PUT /auth/remember'], {'remember': false});
        expect(FakeApi.sessionState.loggedIn, isTrue);
      },
    );
  });

  group('khóa, mở bằng vân tay', () {
    test('khóa app rồi mở: dùng lại token cũ, không đăng nhập lại', () async {
      await _enableAndLock();
      expect(FakeApi.sessionState.loggedIn, isFalse);
      expect(ApiClient.instance.token, isNull);
      expect(_store.token, 'test-token');

      expect(
        await FakeApi.session.unlockWithBiometric(),
        BiometricOutcome.success,
      );

      expect(FakeApi.sessionState.loggedIn, isTrue);
      expect(FakeApi.sessionState.locked, isFalse);
      expect(ApiClient.instance.token, 'test-token');
      expect(FakeApi.calls, ['GET /me']);
    });

    test('mở app có ghi nhớ nhưng chưa bật vân tay: vào thẳng', () async {
      _store
        ..token = 'test-token'
        ..me = jsonEncode(FakeApi.fixture('GET/me'))
        ..remember = true;
      FakeApi.session.signOutForTest();
      await FakeApi.session.restore();
      expect(FakeApi.sessionState.loggedIn, isTrue);
      expect(FakeApi.sessionState.locked, isFalse);
    });

    test(
      'phiên khóa không lấy token khỏi kho bảo mật trước khi máy xác nhận vân tay',
      () async {
        await _coldStartWithBiometric();
        expect(FakeApi.sessionState.locked, isTrue);
        expect(_store.tokenReads, 0);
        expect(ApiClient.instance.token, isNull);

        // Vân tay sai hoặc hủy: token vẫn nằm trong kho.
        FakeApi.biometrics.outcomes.add(BiometricOutcome.failed);
        expect(
          await FakeApi.session.unlockWithBiometric(),
          BiometricOutcome.failed,
        );
        expect(_store.tokenReads, 0);
        expect(ApiClient.instance.token, isNull);

        expect(
          await FakeApi.session.unlockWithBiometric(),
          BiometricOutcome.success,
        );
        expect(_store.tokenReads, 1);
        expect(ApiClient.instance.token, 'test-token');
      },
    );

    test('bấm Khóa app: token rời bộ nhớ, mở lại thì đọc từ kho', () async {
      await _enableAndLock();
      expect(ApiClient.instance.token, isNull);
      final before = _store.tokenReads;

      expect(
        await FakeApi.session.unlockWithBiometric(),
        BiometricOutcome.success,
      );
      expect(_store.tokenReads, before + 1);
      expect(ApiClient.instance.token, 'test-token');
    });

    testWidgets(
      'mở app đã bật vân tay: không vào thẳng, tự hỏi vân tay, đúng thì vào Bán hàng',
      (tester) async {
        await _coldStartWithBiometric();
        expect(FakeApi.sessionState.loggedIn, isFalse);
        expect(FakeApi.sessionState.locked, isTrue);
        expect(FakeApi.calls, isEmpty);

        setScreenSize(tester, phoneSize);
        await pumpApp(tester, '/dang-nhap', routes: _routes);
        await _settle(tester);

        expect(FakeApi.biometrics.reasons, hasLength(1));
        expect(FakeApi.sessionState.loggedIn, isTrue);
        expect(find.text('Màn Bán hàng'), findsOneWidget);
        await unmountApp(tester);
      },
    );

    testWidgets(
      'tablet, hủy hộp vân tay lúc mở app: điền sẵn số, còn nút để thử lại',
      (tester) async {
        await _coldStartWithBiometric();
        FakeApi.biometrics.outcomes.add(BiometricOutcome.cancelled);
        setScreenSize(tester, tabletSize);
        await pumpApp(tester, '/dang-nhap', routes: _routes);
        await _settle(tester);

        expect(find.text('0935 555 447'), findsOneWidget);
        expect(find.text(_tabletButton), findsOneWidget);
        expect(FakeApi.sessionState.loggedIn, isFalse);

        await tester.tap(find.text(_tabletButton));
        await _settle(tester);
        expect(find.text('Màn Bán hàng'), findsOneWidget);
        await unmountApp(tester);
      },
    );

    testWidgets('nút chỉ hiện với số của phiên đang khóa', (tester) async {
      await _enableAndLock();
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/dang-nhap', routes: _routes);
      final phone = find.byType(TextField).first;

      expect(find.text('0935 555 447'), findsOneWidget);
      expect(find.text(_phoneButton), findsOneWidget);
      expect(find.text('hoặc'), findsOneWidget);

      await tester.enterText(phone, '0908 555 214');
      await tester.pump();
      expect(find.text(_phoneButton), findsNothing);

      await tester.enterText(phone, '0935555447');
      await tester.pump();
      expect(find.text(_phoneButton), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets('không khớp: báo nhập mật khẩu, vẫn giữ phiên khóa', (
      tester,
    ) async {
      await _enableAndLock();
      FakeApi.biometrics.outcomes.add(BiometricOutcome.failed);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/dang-nhap', routes: _routes);

      await tester.tap(find.text(_phoneButton));
      await _settle(tester);

      expect(
        find.text(
          'Không xác nhận được vân tay hoặc khuôn mặt. Nhập mật khẩu để đăng nhập.',
        ),
        findsOneWidget,
      );
      expect(find.text('Thử lại vân tay hoặc khuôn mặt'), findsOneWidget);
      expect(FakeApi.sessionState.locked, isTrue);
      expect(FakeApi.calls, isEmpty);
      await unmountApp(tester);
    });

    testWidgets('máy tạm khóa vân tay: báo rõ lý do', (tester) async {
      await _enableAndLock();
      FakeApi.biometrics.outcomes.add(BiometricOutcome.lockedOut);
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/dang-nhap', routes: _routes);

      await tester.tap(find.text(_phoneButton));
      await _settle(tester);

      expect(
        find.text(
          'Máy tạm khóa vân tay vì thử sai nhiều lần. Nhập mật khẩu để đăng nhập.',
        ),
        findsOneWidget,
      );
      await unmountApp(tester);
    });

    testWidgets(
      'máy chủ không còn nhận phiên: báo nhập mật khẩu, xóa token, ẩn nút',
      (tester) async {
        await _enableAndLock();
        FakeApi.overrides['GET /me'] = (_) =>
            _json({'message': 'Unauthenticated.'}, 401);
        setScreenSize(tester, phoneSize);
        await pumpApp(tester, '/dang-nhap', routes: _routes);

        await tester.tap(find.text(_phoneButton));
        await _settle(tester);

        expect(
          find.text(
            'Phiên đăng nhập trên máy này đã kết thúc. '
            'Nhập mật khẩu để đăng nhập lại.',
          ),
          findsOneWidget,
        );
        expect(find.text(_phoneButton), findsNothing);
        expect(FakeApi.sessionState.loggedIn, isFalse);
        expect(_store.token, isNull);
        // Vân tay vẫn bật cho số này: đăng nhập mật khẩu lần sau lại mở được bằng vân tay.
        expect(_store.biometricPhone, '0935555447');
        await unmountApp(tester);
      },
    );
  });

  group('đăng nhập bằng mật khẩu khi máy đã bật vân tay', () {
    test(
      'cùng số: phiên mới không hết hạn và được lưu, phiên khóa cũ bị đăng xuất',
      () async {
        await _enableAndLock();
        String? revokedWith;
        FakeApi.overrides['POST /auth/login'] = (_) => _json({
          ...FakeApi.fixture('POST/auth/login'),
          'token': 'new-token',
        }, 200);
        FakeApi.overrides['POST /auth/logout'] = (req) {
          revokedWith = req.headers['Authorization'];
          return _json({'message': 'Đã đăng xuất khỏi máy này.'}, 200);
        };

        await FakeApi.session.signIn(
          phone: '0935 555 447',
          password: 'mat-khau-thu',
          remember: false,
          tablet: false,
        );

        expect(
          (FakeApi.bodies['POST /auth/login']! as Map)['remember'],
          isTrue,
        );
        expect(revokedWith, 'Bearer test-token');
        expect(ApiClient.instance.token, 'new-token');
        expect(_store.token, 'new-token');
        expect(_store.remember, isFalse);
        expect(FakeApi.sessionState.biometricEnabled, isTrue);
        expect(FakeApi.sessionState.locked, isFalse);
      },
    );

    test(
      'tài khoản khác: tắt vân tay của tài khoản trước, không lưu token',
      () async {
        await _enableAndLock();
        final login = FakeApi.fixture('POST/auth/login');
        FakeApi.overrides['POST /auth/login'] = (_) => _json({
          ...login,
          'token': 'other-token',
          'user': {
            ...(login['user']! as Map),
            'id': 9,
            'name': 'Lê Văn Bình',
            'phone': '0908555214',
          },
        }, 200);

        await FakeApi.session.signIn(
          phone: '0908 555 214',
          password: 'mat-khau-thu',
          remember: false,
          tablet: false,
        );

        expect(
          (FakeApi.bodies['POST /auth/login']! as Map)['remember'],
          isFalse,
        );
        expect(FakeApi.sessionState.biometricPhone, isNull);
        expect(_store.biometricPhone, isNull);
        expect(_store.token, isNull);
        expect(FakeApi.calls, contains('POST /auth/logout'));
      },
    );

    testWidgets('máy không có vân tay: đăng nhập xong không mời bật', (
      tester,
    ) async {
      FakeApi.install(signedIn: false);
      FakeApi.biometrics.isAvailable = false;
      setScreenSize(tester, phoneSize);
      await pumpApp(tester, '/dang-nhap', routes: _routes);

      await tester.enterText(find.byType(TextField).first, '0935 555 447');
      await tester.enterText(find.byType(TextField).last, 'mat-khau-thu');
      await tester.tap(find.widgetWithText(InkWell, 'Đăng nhập').last);
      await _settle(tester);

      expect(find.text('Màn Bán hàng'), findsOneWidget);
      expect(
        find.text('Lần sau đăng nhập bằng vân tay hoặc khuôn mặt?'),
        findsNothing,
      );
      await unmountApp(tester);
    });
  });

  group('Tài khoản', () {
    /// Mở Tài khoản, bấm "Đăng xuất khỏi máy này". Trả về router để mở màn Đăng nhập
    /// (danh sách màn của bài thử không tự chuyển như router thật).
    Future<GoRouter> openLogout(WidgetTester tester) async {
      setScreenSize(tester, phoneSize);
      final router = await pumpApp(tester, '/tai-khoan', routes: _routes);
      await _settle(tester);
      final button = find.text('Đăng xuất khỏi máy này');
      await tester.scrollUntilVisible(
        button,
        200,
        scrollable: find.byType(Scrollable).first,
      );
      await tester.tap(button);
      await _settle(tester);
      return router;
    }

    testWidgets('đã bật vân tay: Khóa app giữ phiên, không gọi đăng xuất', (
      tester,
    ) async {
      await FakeApi.session.enableBiometric();
      FakeApi.calls.clear();
      final router = await openLogout(tester);

      expect(find.text('Khóa app'), findsWidgets);
      expect(find.text('Đăng xuất hẳn'), findsWidgets);
      await tester.tap(find.widgetWithText(InkWell, 'Khóa app'));
      await _settle(tester);

      expect(FakeApi.sessionState.loggedIn, isFalse);
      expect(FakeApi.sessionState.locked, isTrue);
      expect(FakeApi.calls, isNot(contains('POST /auth/logout')));
      router.go('/dang-nhap');
      await _settle(tester);
      expect(find.text(_phoneButton), findsOneWidget);
      // Vừa chủ ý khóa thì màn Đăng nhập không tự hỏi vân tay (chỉ lần hỏi lúc bật).
      expect(FakeApi.biometrics.reasons, hasLength(1));
      await unmountApp(tester);
    });

    testWidgets(
      'đã bật vân tay: Đăng xuất hẳn hủy phiên, lần sau nhập mật khẩu',
      (tester) async {
        await FakeApi.session.enableBiometric();
        final router = await openLogout(tester);

        await tester.tap(find.widgetWithText(InkWell, 'Đăng xuất hẳn'));
        await _settle(tester);

        expect(FakeApi.calls, contains('POST /auth/logout'));
        expect(FakeApi.sessionState.loggedIn, isFalse);
        expect(FakeApi.sessionState.locked, isFalse);
        expect(_store.token, isNull);
        router.go('/dang-nhap');
        await _settle(tester);
        expect(find.text(_phoneButton), findsNothing);
        await unmountApp(tester);
      },
    );

    testWidgets('chưa bật vân tay: hộp đăng xuất như cũ', (tester) async {
      await openLogout(tester);
      expect(find.text('Khóa app'), findsNothing);
      expect(find.text('Đăng xuất khỏi máy này?'), findsOneWidget);
      await unmountApp(tester);
    });

    testWidgets(
      'bật công tắc trên máy chưa cài vân tay: báo, công tắc vẫn tắt',
      (tester) async {
        FakeApi.biometrics.isAvailable = false;
        setScreenSize(tester, phoneSize);
        await pumpApp(tester, '/tai-khoan', routes: _routes);
        await _settle(tester);

        final toggle = find.byWidgetPredicate(
          (w) =>
              w is MoreSwitch &&
              w.semanticLabel == 'Đăng nhập bằng vân tay hoặc khuôn mặt',
        );
        await tester.ensureVisible(toggle);
        await tester.tap(toggle);
        await _settle(tester);

        expect(
          find.textContaining('chưa cài vân tay hoặc khuôn mặt'),
          findsOneWidget,
        );
        expect(FakeApi.sessionState.biometricEnabled, isFalse);
        await unmountApp(tester);
      },
    );
  });

  test('lỗi của máy đổi ra kết quả dễ hiểu', () {
    expect(
      DeviceBiometrics.outcomeOf(LocalAuthExceptionCode.userCanceled),
      BiometricOutcome.cancelled,
    );
    expect(
      DeviceBiometrics.outcomeOf(LocalAuthExceptionCode.userRequestedFallback),
      BiometricOutcome.usePassword,
    );
    expect(
      DeviceBiometrics.outcomeOf(LocalAuthExceptionCode.noBiometricsEnrolled),
      BiometricOutcome.notAvailable,
    );
    expect(
      DeviceBiometrics.outcomeOf(LocalAuthExceptionCode.biometricLockout),
      BiometricOutcome.lockedOut,
    );
    expect(
      DeviceBiometrics.outcomeOf(LocalAuthExceptionCode.deviceError),
      BiometricOutcome.error,
    );
  });
}
