import 'dart:async';
import 'dart:convert';

import 'package:app_sap/data/offline/local_store.dart';
import 'package:app_sap/data/push/push_controller.dart';
import 'package:app_sap/data/push/push_platform.dart';
import 'package:app_sap/data/session.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;

import '../support/fake_api.dart';

/// Thông báo đẩy: gửi mã máy (FID) cho máy chủ, hiện thông báo lúc app đang mở,
/// bấm vào thì mở đúng thông báo trong hộp thư.

const _installation = '11111111-2222-4333-8444-555555555555';
const _put = 'PUT /me/push-installations/$_installation';

class FakePushPlatform implements PushPlatform {
  bool available = true;
  PushPermission permission = PushPermission.authorized;
  String? currentFid = 'fid-may-1';
  PushMessage? launch;
  final shown = <PushMessage>[];
  final fids = StreamController<String>.broadcast();
  final removed = StreamController<String>.broadcast();
  final incoming = StreamController<PushMessage>.broadcast();
  final taps = StreamController<PushMessage>.broadcast();

  @override
  Future<bool> start() async => available;

  @override
  Future<PushPermission> requestPermission() async => permission;

  @override
  Future<String?> fid() async => currentFid;

  @override
  Stream<String> get fidChanged => fids.stream;

  @override
  Stream<String> get fidRemoved => removed.stream;

  @override
  Stream<PushMessage> get foreground => incoming.stream;

  @override
  Stream<PushMessage> get opened => taps.stream;

  @override
  Future<PushMessage?> launchMessage() async => launch;

  @override
  Future<void> show(PushMessage message) async => shown.add(message);
}

late FakePushPlatform platform;
late MemoryLocalStore ids;
late ProviderContainer c;

GoRouter _router() => GoRouter(
  initialLocation: '/ban-hang',
  routes: [
    for (final path in ['/ban-hang', '/thong-bao', '/dang-nhap'])
      GoRoute(path: path, builder: (_, _) => const SizedBox()),
  ],
);

Future<void> _settle() => Future<void>.delayed(Duration.zero);

List<Object?> _puts() => [
  for (final call in FakeApi.calls)
    if (call == _put) call,
];

void main() {
  setUp(() {
    FakeApi.install();
    platform = FakePushPlatform();
    ids = MemoryLocalStore()
      ..data[PushController.installationKey] = _installation;
    c = ProviderContainer(
      parent: FakeApi.container,
      // Bộ điều khiển phải dựng trong kho con để đọc được nền tảng và bộ nhớ giả ở trên.
      overrides: [
        pushPlatformProvider.overrideWithValue(platform),
        pushIdStoreProvider.overrideWithValue(ids),
        pushControllerProvider.overrideWith((ref) {
          final controller = PushController(ref);
          ref.onDispose(controller.dispose);
          return controller;
        }),
      ],
    );
    FakeApi.overrides[_put] = (_) => http.Response(
      jsonEncode({'installation_id': _installation}),
      200,
      headers: {'content-type': 'application/json; charset=utf-8'},
    );
  });

  tearDown(() {
    c.dispose();
    FakeApi.dispose();
  });

  group('PushMessage', () {
    test('mở thông báo trong hộp thư theo mã, không có mã thì mở hộp thư', () {
      const notice = PushMessage(
        title: 'Có phiếu nhập hàng mới',
        data: {'notification_id': '9f1c-ab', 'kind': 'receipt.new'},
      );
      expect(notice.route, '/thong-bao?id=9f1c-ab');
      expect(const PushMessage(data: {'kind': 'test'}).route, '/thong-bao');
      expect(PushMessage.decode(notice.encode()), notice);
      expect(PushMessage.decode('không phải json'), isNull);
      expect(PushMessage.decode(null), isNull);
    });
  });

  test('bản dựng chưa có Firebase thì không gửi gì cho máy chủ', () async {
    platform.available = false;
    final push = c.read(pushControllerProvider);
    await push.start(_router());
    await push.register();
    expect(push.enabled, isFalse);
    expect(_puts(), isEmpty);
  });

  test('mở app khi đang đăng nhập: gửi mã máy, quyền và nền tảng', () async {
    await c.read(pushControllerProvider).start(_router());
    await _settle();
    expect(_puts(), hasLength(1));
    expect(FakeApi.bodies[_put], {
      'platform': 'android',
      'fid': 'fid-may-1',
      'permission_status': 'authorized',
    });
    expect(ids.data[PushController.fidKey], 'fid-may-1');
  });

  test(
    'Firebase báo lại cùng mã thì không gửi trùng; đăng xuất rồi đăng nhập lại thì gửi lại',
    () async {
      final push = c.read(pushControllerProvider);
      await push.start(_router());
      await _settle();
      platform.fids.add('fid-may-1');
      await _settle();
      await push.register();
      expect(_puts(), hasLength(1));

      final me = FakeApi.fixture('GET/me');
      FakeApi.session.signOutForTest();
      await _settle();
      FakeApi.session.signInForTest(me);
      await _settle();
      await push.register();
      expect(_puts(), hasLength(2));
    },
  );

  test('mã cài đặt tạo một lần rồi giữ nguyên', () async {
    ids.data.clear();
    final push = c.read(pushControllerProvider);
    final first = await push.installationId();
    expect(
      first,
      matches(RegExp(r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab]')),
    );
    expect(await push.installationId(), first);
  });

  test(
    'mã mới thì gửi lại, mã hết hiệu lực thì gửi fid rỗng, từ chối quyền vẫn báo máy chủ',
    () async {
      final push = c.read(pushControllerProvider);
      await push.start(_router());
      await _settle();

      // Như Firebase thật: cấp mã mới thì lần hỏi mã sau cũng ra mã mới.
      platform
        ..currentFid = 'fid-may-2'
        ..fids.add('fid-may-2');
      await _settle();
      await push.register();
      expect((FakeApi.bodies[_put]! as Map)['fid'], 'fid-may-2');

      platform.permission = PushPermission.denied;
      platform.removed.add('fid-may-2');
      await _settle();
      await push.register(clear: true);
      expect(FakeApi.bodies[_put], {
        'platform': 'android',
        'fid': null,
        'permission_status': 'denied',
      });
    },
  );

  test('Firebase chậm trả mã thì dùng mã đã gửi lần trước', () async {
    ids.data[PushController.fidKey] = 'fid-da-luu';
    platform.currentFid = null;
    await c.read(pushControllerProvider).start(_router());
    await _settle();
    expect((FakeApi.bodies[_put]! as Map)['fid'], 'fid-da-luu');
  });

  test('chưa đăng nhập thì chờ, đăng nhập xong mới gửi', () async {
    FakeApi.session.signOutForTest();
    final push = c.read(pushControllerProvider);
    await push.start(_router());
    await _settle();
    expect(_puts(), isEmpty);

    FakeApi.session.signInForTest(FakeApi.fixture('GET/me'));
    await _settle();
    await push.register();
    expect(_puts(), isNotEmpty);
  });

  test('gửi lỗi vì mất mạng thì bỏ qua, không làm hỏng app', () async {
    FakeApi.offline = true;
    final push = c.read(pushControllerProvider);
    await push.start(_router());
    await expectLater(push.register(), completes);
  });

  testWidgets('bấm vào thông báo thì mở thông báo đó trong hộp thư', (
    tester,
  ) async {
    final router = _router();
    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await c.read(pushControllerProvider).start(router);

    platform.taps.add(
      const PushMessage(
        data: {'notification_id': 'abc', 'kind': 'shift.confirmed'},
      ),
    );
    await tester.pumpAndSettle();
    expect(
      router.routerDelegate.currentConfiguration.uri.toString(),
      '/thong-bao?id=abc',
    );
  });

  testWidgets('mở app bằng cách bấm thông báo lúc app đã tắt', (tester) async {
    platform.launch = const PushMessage(
      data: {'notification_id': 'xyz', 'kind': 'receipt.new'},
    );
    final router = _router();
    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await c.read(pushControllerProvider).start(router);
    await tester.pumpAndSettle();
    expect(
      router.routerDelegate.currentConfiguration.uri.toString(),
      '/thong-bao?id=xyz',
    );
  });

  test('bấm thông báo lúc chưa đăng nhập: giữ lại cho màn Đăng nhập', () async {
    FakeApi.session.signOutForTest();
    final push = c.read(pushControllerProvider);
    await push.start(_router());
    push.open(const PushMessage(data: {'notification_id': 'abc'}));
    expect(push.takePendingRoute(), '/thong-bao?id=abc');
    expect(push.takePendingRoute(), isNull);
  });

  test(
    'thông báo tới lúc app đang mở: hiện lên thanh trạng thái, tải lại số chưa đọc',
    () async {
      await c.read(pushControllerProvider).start(_router());
      FakeApi.calls.clear();
      const message = PushMessage(
        title: 'Đầu mối đã xác nhận ca',
        body: 'Ca ngày 07/12 đã nhận đủ tiền.',
        data: {'notification_id': 'abc', 'kind': 'shift.confirmed'},
      );
      platform.incoming.add(message);
      await _settle();
      await _settle();
      expect(platform.shown, [message]);
      expect(FakeApi.calls, contains('GET /me/badges'));
      expect(c.read(sessionProvider).unreadNotifications, isNotNull);
    },
  );
}
