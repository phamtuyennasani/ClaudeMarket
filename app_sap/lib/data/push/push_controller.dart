import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../api/api_client.dart';
import '../offline/local_store.dart';
import '../session.dart';
import 'firebase_push_platform.dart';
import 'push_platform.dart';

/// Firebase và hệ điều hành. Bài thử thay bằng bản giả.
final pushPlatformProvider = Provider<PushPlatform>(
  (ref) => FirebasePushPlatform(),
);

/// Nơi giữ mã cài đặt của máy. Không cần mã hóa: chỉ là một mã ngẫu nhiên.
final pushIdStoreProvider = Provider<LocalStore>((ref) => PrefsLocalStore());

final pushControllerProvider = Provider<PushController>((ref) {
  final controller = PushController(ref);
  ref.onDispose(controller.dispose);
  return controller;
});

/// Thông báo đẩy của app sạp.
///
/// - Đăng nhập xong (và mỗi lần mở app khi đang đăng nhập): xin quyền hiện thông báo, gửi mã nhận
///   thông báo của máy (FID) cho máy chủ (`PUT /me/push-installations/{mã cài đặt}`). Firebase cấp mã
///   mới thì gửi lại; mã hết hiệu lực thì gửi `fid: null`. Đăng xuất thì máy chủ tự gỡ máy này theo
///   phiên, app không phải gọi gì thêm.
/// - Thông báo tới lúc app đang mở: hiện lên thanh trạng thái như lúc app ở nền, và tải lại số
///   thông báo chưa đọc.
/// - Bấm vào thông báo: mở màn Thông báo với mã thông báo đó ([PushMessage.route]). Chưa đăng nhập
///   (phiên hết hạn, đang khóa vân tay) thì giữ lại, màn Đăng nhập mở nó sau khi đăng nhập xong.
///
/// Gửi lỗi (mất mạng) thì bỏ qua: lần mở app sau hoặc lần Firebase cấp mã mới sẽ gửi lại.
class PushController {
  PushController(this._ref);

  final Ref _ref;
  final _subs = <StreamSubscription<Object?>>[];
  GoRouter? _router;
  bool _enabled = false;
  String? _pending;
  Future<void>? _registering;

  /// Lần gửi thành công gần nhất trong phiên đăng nhập này (người, mã máy, quyền), để không gửi
  /// trùng khi Firebase báo cùng một mã hai lần lúc mở app.
  String? _sent;

  /// Khóa của mã cài đặt trong [pushIdStoreProvider].
  static const installationKey = 'push.installation_id';

  /// Khóa của mã nhận thông báo (FID) đã gửi lần gần nhất, dùng lại khi Firebase chậm trả mã.
  static const fidKey = 'push.fid';

  /// Máy đã bật được thông báo đẩy (có cấu hình Firebase).
  bool get enabled => _enabled;

  /// Gọi một lần sau khi dựng app, với router của app.
  Future<void> start(GoRouter router) async {
    _router = router;
    final platform = _ref.read(pushPlatformProvider);
    if (!await platform.start()) return;
    _enabled = true;
    _subs
      ..add(platform.opened.listen(open))
      ..add(platform.foreground.listen(_onForeground))
      ..add(platform.fidChanged.listen((f) => unawaited(register(fid: f))))
      ..add(
        platform.fidRemoved.listen((_) => unawaited(register(clear: true))),
      );
    // Đăng nhập, đổi tài khoản, mở khóa vân tay: gửi lại mã máy cho đúng người đang dùng máy.
    _ref.listen<
      (bool, int?)
    >(sessionProvider.select((s) => (s.loggedIn, s.userId)), (previous, next) {
      // Đăng xuất thì máy chủ gỡ máy này; lần đăng nhập sau phải gửi lại dù mã không đổi.
      if (!next.$1) _sent = null;
      if (next.$1 && previous != next) unawaited(register());
    }, fireImmediately: true);
    final launch = await platform.launchMessage();
    if (launch != null) open(launch);
  }

  /// Gửi mã nhận thông báo của máy cho máy chủ: [fid] nếu vừa có mã mới, không thì hỏi Firebase.
  /// [clear]: mã của máy hết hiệu lực, gửi `fid: null`. Chưa đăng nhập thì thôi.
  /// Lần gọi tới khi lần trước chưa xong thì chạy sau lần đó, để mã mới nhất luôn tới máy chủ sau cùng.
  Future<void> register({String? fid, bool clear = false}) {
    if (!_enabled || !_ref.read(sessionProvider).loggedIn) {
      return Future.value();
    }
    final previous = _registering ?? Future<void>.value();
    final next = previous.then((_) => _register(fid, clear));
    _registering = next;
    return next.whenComplete(() {
      if (identical(_registering, next)) _registering = null;
    });
  }

  Future<void> _register(String? fresh, bool clear) async {
    if (!_ref.read(sessionProvider).loggedIn) return;
    final platform = _ref.read(pushPlatformProvider);
    // Mỗi bước dưới đây tự bắt lỗi của nó (quyền, mã máy, bộ nhớ, gọi API): chuỗi gửi không đứt.
    final store = _ref.read(pushIdStoreProvider);
    final permission = await platform.requestPermission();
    String? fid;
    if (!clear) {
      fid = fresh ?? await platform.fid() ?? await _read(store, fidKey);
    }
    await _write(store, fidKey, fid);
    final id = await installationId();
    final session = _ref.read(sessionProvider);
    if (!session.loggedIn) return;
    final sending = '${session.userId}|$fid|${permission.apiValue}';
    if (sending == _sent) return;
    try {
      await ApiClient.instance.put(
        ApiPaths.pushInstallation(id),
        body: {
          'platform': 'android',
          'fid': fid,
          'permission_status': permission.apiValue,
        },
      );
      _sent = sending;
    } on ApiException catch (e) {
      debugPrint('Chưa gửi được mã nhận thông báo đẩy: ${e.message}');
    } on Object catch (e) {
      // Lỗi bất ngờ không được làm hỏng chuỗi gửi ở [register]: lần sau gửi lại.
      debugPrint('Chưa gửi được mã nhận thông báo đẩy: $e');
    }
  }

  /// Mã cài đặt của máy (UUID): tạo một lần, giữ qua các lần đăng nhập để máy chủ nhận ra máy.
  /// Không đọc, ghi được bộ nhớ thì dùng mã mới cho lần này.
  Future<String> installationId() async {
    final store = _ref.read(pushIdStoreProvider);
    final saved = await _read(store, installationKey);
    if (saved != null) return saved;
    final id = ApiClient.newIdempotencyKey();
    await _write(store, installationKey, id);
    return id;
  }

  static Future<String?> _read(LocalStore store, String key) async {
    try {
      final value = await store.read(key);
      return value == null || value.isEmpty ? null : value;
    } on Object {
      return null;
    }
  }

  static Future<void> _write(
    LocalStore store,
    String key,
    String? value,
  ) async {
    try {
      await store.write(key, value);
    } on Object {
      // Bộ nhớ máy lỗi: lần sau hỏi lại Firebase, hoặc máy chủ coi là máy mới.
    }
  }

  /// Mở màn của thông báo vừa bấm, hoặc giữ lại tới khi đăng nhập xong.
  void open(PushMessage message) {
    final router = _router;
    if (router != null && _ref.read(sessionProvider).loggedIn) {
      _pending = null;
      router.go(message.route);
    } else {
      _pending = message.route;
    }
  }

  /// Màn Đăng nhập gọi sau khi đăng nhập xong: màn của thông báo đã bấm lúc chưa đăng nhập.
  String? takePendingRoute() {
    final route = _pending;
    _pending = null;
    return route;
  }

  void _onForeground(PushMessage message) {
    unawaited(_ref.read(pushPlatformProvider).show(message));
    if (_ref.read(sessionProvider).loggedIn) {
      _ref.read(sessionProvider.notifier).refreshBadges().catchError((_) {});
    }
  }

  void dispose() {
    for (final s in _subs) {
      unawaited(s.cancel());
    }
    _subs.clear();
  }
}
