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

/// Nơi giữ mã cài đặt của máy và lựa chọn bật, tắt. Không cần mã hóa: không có gì bí mật.
final pushIdStoreProvider = Provider<LocalStore>((ref) => PrefsLocalStore());

final pushControllerProvider = Provider<PushController>((ref) {
  final controller = PushController(ref);
  ref.onDispose(controller.dispose);
  return controller;
});

/// Thông báo đẩy trên máy này, cho công tắc ở màn Tài khoản.
final pushSettingsProvider =
    NotifierProvider<PushSettingsNotifier, PushSettings>(
      PushSettingsNotifier.new,
    );

@immutable
class PushSettings {
  const PushSettings({
    this.available = false,
    this.wanted = true,
    this.blocked = false,
  });

  /// Bản cài nhận được thông báo đẩy (có cấu hình Firebase, chạy trên Android).
  final bool available;

  /// Người dùng bật nhận thông báo đẩy trên máy này (màn Tài khoản). Mặc định bật.
  final bool wanted;

  /// Máy đang chặn quyền hiện thông báo của app (chọn "Không cho phép" khi Android hỏi,
  /// hoặc tắt trong Cài đặt của máy).
  final bool blocked;

  PushSettings copyWith({bool? available, bool? wanted, bool? blocked}) =>
      PushSettings(
        available: available ?? this.available,
        wanted: wanted ?? this.wanted,
        blocked: blocked ?? this.blocked,
      );

  @override
  bool operator ==(Object other) =>
      other is PushSettings &&
      other.available == available &&
      other.wanted == wanted &&
      other.blocked == blocked;

  @override
  int get hashCode => Object.hash(available, wanted, blocked);
}

class PushSettingsNotifier extends Notifier<PushSettings> {
  @override
  PushSettings build() => const PushSettings();

  void update(PushSettings Function(PushSettings s) change) =>
      state = change(state);
}

/// Kết quả bật, tắt thông báo đẩy ở màn Tài khoản.
enum PushToggleResult {
  /// Đã bật, máy chủ đã nhận mã máy.
  on,

  /// Đã tắt, máy chủ đã gỡ máy này.
  off,

  /// Đã bật nhưng máy đang chặn quyền hiện thông báo của app.
  blocked,

  /// Đã lưu lựa chọn trên máy nhưng chưa báo được máy chủ (mất mạng): lần mở app sau báo lại.
  notSaved,
}

/// Thông báo đẩy của app sạp.
///
/// - Đăng nhập xong (và mỗi lần mở app khi đang đăng nhập): xin quyền hiện thông báo, gửi mã nhận
///   thông báo của máy (FID) cho máy chủ (`PUT /me/push-installations/{mã cài đặt}`). Firebase cấp mã
///   mới thì gửi lại; mã hết hiệu lực thì gửi `fid: null`. Đăng xuất thì máy chủ tự gỡ máy này theo
///   phiên, app không phải gọi gì thêm.
/// - Người dùng tắt ở màn Tài khoản ([setWanted]): gỡ máy này khỏi máy chủ
///   (`DELETE /me/push-installations/{mã cài đặt}`), không hiện thông báo tới lúc app đang mở.
///   Lựa chọn lưu trên máy, giữ qua các lần đăng nhập. Bật lại thì gửi mã máy như lúc đăng nhập.
/// - Thông báo tới lúc app đang mở: hiện lên thanh trạng thái như lúc app ở nền, và tải lại số
///   thông báo chưa đọc.
/// - Bấm vào thông báo: mở màn Thông báo với mã thông báo đó ([PushMessage.route]). Chưa đăng nhập
///   (phiên hết hạn, đang khóa vân tay) thì giữ lại, màn Đăng nhập mở nó sau khi đăng nhập xong.
///
/// Gửi lỗi (mất mạng) thì bỏ qua: lần mở app sau hoặc lần quay lại app ([sync]) sẽ gửi lại.
class PushController {
  PushController(this._ref);

  final Ref _ref;
  final _subs = <StreamSubscription<Object?>>[];
  GoRouter? _router;
  bool _enabled = false;
  String? _pending;

  /// Các lần gửi, gỡ đang chờ: chạy lần lượt, để lựa chọn mới nhất luôn tới máy chủ sau cùng.
  Future<void>? _queue;

  /// Lần gửi thành công gần nhất trong phiên đăng nhập này (người, mã máy, quyền), để không gửi
  /// trùng khi Firebase báo cùng một mã hai lần lúc mở app.
  String? _sent;

  /// Người đã được gỡ máy này khỏi máy chủ trong phiên đăng nhập này (đang tắt thông báo đẩy).
  int? _removedFor;

  /// Khóa của mã cài đặt trong [pushIdStoreProvider].
  static const installationKey = 'push.installation_id';

  /// Khóa của mã nhận thông báo (FID) đã gửi lần gần nhất, dùng lại khi Firebase chậm trả mã.
  static const fidKey = 'push.fid';

  /// Khóa của lựa chọn bật, tắt ở màn Tài khoản: `0` là tắt, không có hoặc `1` là bật.
  static const wantedKey = 'push.wanted';

  /// Máy đã bật được thông báo đẩy (có cấu hình Firebase).
  bool get enabled => _enabled;

  PushSettings get _settings => _ref.read(pushSettingsProvider);

  void _setSettings(PushSettings Function(PushSettings s) change) =>
      _ref.read(pushSettingsProvider.notifier).update(change);

  /// Gọi một lần sau khi dựng app, với router của app.
  Future<void> start(GoRouter router) async {
    _router = router;
    final platform = _ref.read(pushPlatformProvider);
    if (!await platform.start()) return;
    _enabled = true;
    final wanted =
        await _read(_ref.read(pushIdStoreProvider), wantedKey) != '0';
    _setSettings((s) => s.copyWith(available: true, wanted: wanted));
    _subs
      ..add(platform.opened.listen(open))
      ..add(platform.foreground.listen(_onForeground))
      ..add(
        platform.fidChanged.listen((f) {
          if (_settings.wanted) unawaited(register(fid: f, ask: false));
        }),
      )
      ..add(
        platform.fidRemoved.listen((_) {
          if (_settings.wanted) unawaited(register(clear: true, ask: false));
        }),
      );
    // Đăng nhập, đổi tài khoản, mở khóa vân tay: báo máy chủ cho đúng người đang dùng máy.
    _ref.listen<
      (bool, int?)
    >(sessionProvider.select((s) => (s.loggedIn, s.userId)), (previous, next) {
      // Đăng xuất thì máy chủ gỡ máy này; lần đăng nhập sau phải gửi lại dù mã không đổi.
      if (!next.$1) {
        _sent = null;
        _removedFor = null;
      }
      if (next.$1 && previous != next) unawaited(sync(ask: true));
    }, fireImmediately: true);
    final launch = await platform.launchMessage();
    if (launch != null) open(launch);
  }

  /// Đưa máy chủ về đúng lựa chọn của người dùng: bật thì gửi mã máy, tắt thì gỡ máy này.
  /// [ask]: được hỏi quyền hiện thông báo (lúc đăng nhập); không thì chỉ đọc quyền hiện tại,
  /// ví dụ lúc quay lại app sau khi người dùng đổi quyền trong Cài đặt của máy.
  Future<void> sync({bool ask = false}) async {
    if (_settings.wanted) {
      await register(ask: ask);
    } else {
      await _unregister();
    }
  }

  /// Công tắc ở màn Tài khoản. Lưu lựa chọn trên máy rồi báo máy chủ.
  Future<PushToggleResult> setWanted(bool value) async {
    await _write(_ref.read(pushIdStoreProvider), wantedKey, value ? '1' : '0');
    _setSettings((s) => s.copyWith(wanted: value));
    if (!value) {
      return await _unregister()
          ? PushToggleResult.off
          : PushToggleResult.notSaved;
    }
    final saved = await register(ask: true);
    if (_settings.blocked) return PushToggleResult.blocked;
    return saved ? PushToggleResult.on : PushToggleResult.notSaved;
  }

  /// Gửi mã nhận thông báo của máy cho máy chủ: [fid] nếu vừa có mã mới, không thì hỏi Firebase.
  /// [clear]: mã của máy hết hiệu lực, gửi `fid: null`. [ask]: hỏi quyền hiện thông báo nếu máy
  /// chưa cho phép. Trả `true` khi máy chủ đã có đúng mã và quyền của máy; chưa đăng nhập hoặc
  /// gửi lỗi thì `false`.
  Future<bool> register({String? fid, bool clear = false, bool ask = true}) {
    if (!_enabled || !_ref.read(sessionProvider).loggedIn) {
      return Future.value(false);
    }
    return _enqueue(() => _register(fid, clear, ask));
  }

  Future<bool> _register(String? fresh, bool clear, bool ask) async {
    if (!_ref.read(sessionProvider).loggedIn) return false;
    final platform = _ref.read(pushPlatformProvider);
    final store = _ref.read(pushIdStoreProvider);
    // Mỗi bước dưới đây tự bắt lỗi của nó (quyền, mã máy, bộ nhớ, gọi API): chuỗi gửi không đứt.
    final permission = ask
        ? await platform.requestPermission()
        : await platform.permission();
    _setSettings(
      (s) => s.copyWith(blocked: permission == PushPermission.denied),
    );
    String? fid;
    if (!clear) {
      fid = fresh ?? await platform.fid() ?? await _read(store, fidKey);
    }
    await _write(store, fidKey, fid);
    final id = await installationId();
    final session = _ref.read(sessionProvider);
    if (!session.loggedIn) return false;
    final sending = '${session.userId}|$fid|${permission.apiValue}';
    if (sending == _sent) return true;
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
      _removedFor = null;
      return true;
    } on ApiException catch (e) {
      debugPrint('Chưa gửi được mã nhận thông báo đẩy: ${e.message}');
    } on Object catch (e) {
      // Lỗi bất ngờ không được làm hỏng chuỗi gửi ở [_enqueue]: lần sau gửi lại.
      debugPrint('Chưa gửi được mã nhận thông báo đẩy: $e');
    }
    return false;
  }

  /// Gỡ máy này khỏi danh sách nhận thông báo đẩy của người đang đăng nhập. Máy chủ không có máy
  /// này thì vẫn trả thành công. Trả `false` khi chưa đăng nhập hoặc gọi lỗi (mất mạng).
  Future<bool> _unregister() {
    if (!_enabled || !_ref.read(sessionProvider).loggedIn) {
      return Future.value(false);
    }
    return _enqueue(() async {
      final session = _ref.read(sessionProvider);
      if (!session.loggedIn) return false;
      if (_removedFor == session.userId) return true;
      try {
        await ApiClient.instance.delete(
          ApiPaths.pushInstallation(await installationId()),
        );
        _removedFor = session.userId;
        _sent = null;
        return true;
      } on ApiException catch (e) {
        debugPrint('Chưa gỡ được máy khỏi thông báo đẩy: ${e.message}');
      } on Object catch (e) {
        debugPrint('Chưa gỡ được máy khỏi thông báo đẩy: $e');
      }
      return false;
    });
  }

  /// Chạy [job] sau các lần gửi, gỡ đang chờ.
  Future<T> _enqueue<T>(Future<T> Function() job) {
    final previous = _queue ?? Future<void>.value();
    final next = previous.then((_) => job());
    final tail = next.then<void>((_) {}, onError: (Object _) {});
    _queue = tail;
    unawaited(
      tail.whenComplete(() {
        if (identical(_queue, tail)) _queue = null;
      }),
    );
    return next;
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
    // Đã tắt mà máy chủ chưa kịp gỡ máy này (lúc tắt bị mất mạng): không hiện lên.
    if (_settings.wanted) {
      unawaited(_ref.read(pushPlatformProvider).show(message));
    }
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
