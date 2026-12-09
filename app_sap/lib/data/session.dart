import 'dart:convert';

import 'package:flutter/foundation.dart';

import '../api/api_client.dart';
import '../api/token_store.dart';
import 'biometrics.dart';

export 'biometrics.dart' show BiometricOutcome;

/// Ca đang mở của sạp, theo `shift` trong `GET /me`.
class SessionShift {
  const SessionShift({
    required this.id,
    required this.workDate,
    required this.label,
    required this.openedAt,
    required this.ordersCount,
    required this.nextOrderNo,
    required this.revenue,
    required this.collected,
  });

  factory SessionShift.fromJson(Json j) => SessionShift(
    id: j.integer('id'),
    workDate: j.date('work_date'),
    label: j.str('label'),
    openedAt: j.dateOrNull('opened_at'),
    ordersCount: j.integerOrNull('orders_count') ?? 0,
    nextOrderNo: j.integerOrNull('next_order_no') ?? 1,
    revenue: j.integerOrNull('revenue') ?? 0,
    collected: j.integerOrNull('collected') ?? 0,
  );

  final int id;
  final DateTime workDate;

  /// "Ca ngày 08/12".
  final String label;
  final DateTime? openedAt;
  final int ordersCount;
  final int nextOrderNo;
  final int revenue;
  final int collected;
}

/// Một máy đang đăng nhập tài khoản này (`device`, `other_devices` trong `GET /me`).
class SessionDevice {
  const SessionDevice({
    required this.id,
    required this.name,
    required this.deviceType,
    required this.platform,
    required this.loggedInAt,
    required this.lastUsedAt,
    required this.isCurrent,
  });

  factory SessionDevice.fromJson(Json j) => SessionDevice(
    id: j.integer('id'),
    name: j.strOrNull('name') ?? 'Máy không tên',
    deviceType: j.strOrNull('device_type') ?? 'phone',
    platform: j.strOrNull('platform'),
    loggedInAt: j.dateOrNull('logged_in_at'),
    lastUsedAt: j.dateOrNull('last_used_at'),
    isCurrent: j.flag('is_current'),
  );

  final int id;
  final String name;

  /// `phone` hoặc `tablet`.
  final String deviceType;
  final String? platform;
  final DateTime? loggedInAt;
  final DateTime? lastUsedAt;
  final bool isCurrent;
}

/// Phiên đăng nhập: tài khoản, sạp, ca đang mở và các con số trên thanh điều hướng.
///
/// Lấy từ `POST /auth/login` và `GET /me`. Token giữ trong kho bảo mật của máy khi
/// người dùng tích "Ghi nhớ đăng nhập" hoặc đã bật vân tay, không thì chỉ giữ tới khi tắt app.
///
/// Vân tay hoặc khuôn mặt ([biometrics]) không thay mật khẩu trên máy chủ: nó mở khóa token
/// đã lưu trên máy. Đã bật vân tay thì mở app hoặc bấm "Khóa app" đều về màn Đăng nhập với
/// phiên khóa ([locked]); máy xác nhận đúng người thì dùng lại phiên đó ([unlockWithBiometric]).
class AppSession extends ChangeNotifier {
  AppSession._();
  static final instance = AppSession._();

  /// Thay bằng [MemoryTokenStore] trong bài thử.
  TokenStore store = SecureTokenStore();

  /// Vân tay hoặc khuôn mặt của máy; bài thử thay bằng bản giả.
  Biometrics biometrics = DeviceBiometrics();

  ApiClient get _api => ApiClient.instance;

  /// Đổi giá trị khi đăng nhập hoặc đăng xuất; router nghe cái này để đưa về màn Đăng nhập.
  final authState = ValueNotifier<bool>(false);
  bool get loggedIn => authState.value;

  /// Lúc đăng nhập có tích "Ghi nhớ đăng nhập": token lưu vào kho bảo mật và không hết hạn.
  bool remembered = false;

  /// Token của phiên đang khóa, chờ mở bằng vân tay hoặc khuôn mặt.
  String? _lockedToken;

  /// Máy giữ một phiên đã khóa (mở app khi đã bật vân tay, hoặc vừa bấm "Khóa app").
  bool get locked => _lockedToken != null;

  /// Mở app vào phiên đã khóa: màn Đăng nhập tự hỏi vân tay một lần rồi đặt lại false.
  bool promptOnLogin = false;

  /// Bản `GET /me` gần nhất (bỏ token), để lưu khi bật vân tay.
  String? _meJson;

  int? userId;
  String staffName = '';
  String staffInitials = '';

  /// Số điện thoại hiển thị, dạng `0935 555 447`.
  String phone = '';
  String role = '';

  int? stallId;
  String stallCode = '';
  String stallName = '';

  /// Ca đang mở; `null` nếu sạp chưa có ca mở.
  SessionShift? shift;
  SessionDevice? device;
  List<SessionDevice> otherDevices = const [];

  /// Số phiếu nhập cần làm (trên nút Nhận hàng).
  int pendingReceipts = 0;

  /// Số thông báo chưa đọc (trên nút Thêm).
  int unreadNotifications = 0;

  /// Giờ máy chủ lúc gọi `GET /me` gần nhất.
  DateTime? serverTime;

  /// Số (chỉ chữ số) của tài khoản đã bật vân tay hoặc khuôn mặt trên máy này; `null` là chưa bật.
  /// Là cài đặt của máy (lưu ở [store]): đăng xuất hẳn vẫn giữ, lần đăng nhập bằng mật khẩu
  /// sau của chính số đó lại lưu phiên để mở bằng vân tay. Tài khoản khác đăng nhập thì xóa.
  String? biometricPhone;

  /// Tài khoản đang đăng nhập đã bật vân tay hoặc khuôn mặt trên máy này.
  bool get biometricEnabled =>
      biometricPhone != null && biometricPhone == phoneDigits(phone);

  /// Số [phoneText] mở được bằng vân tay: máy giữ phiên khóa của đúng số đó.
  bool canUnlock(String phoneText) =>
      locked &&
      biometricPhone != null &&
      phoneDigits(phoneText) == biometricPhone;

  /// Token đang nằm trong kho bảo mật.
  bool get _persisted => remembered || biometricEnabled;

  /// Bật vân tay hoặc khuôn mặt cho tài khoản đang đăng nhập: hỏi máy một lần cho chắc
  /// người dùng dùng được, cho phiên không hết hạn (`PUT /auth/remember` khi chưa ghi nhớ),
  /// rồi lưu token vào kho bảo mật. Ném [ApiException] khi không gọi được máy chủ.
  Future<BiometricOutcome> enableBiometric() async {
    if (!await biometrics.available()) return BiometricOutcome.notAvailable;
    final outcome = await biometrics.authenticate(
      'Xác nhận để bật đăng nhập bằng vân tay hoặc khuôn mặt',
    );
    if (outcome != BiometricOutcome.success) return outcome;
    final token = _api.token;
    if (token == null) return BiometricOutcome.sessionEnded;
    if (!remembered) {
      await _api.put('/auth/remember', body: {'remember': true});
    }
    await store.save(
      token: token,
      meJson: _meJson ?? '{}',
      remember: remembered,
    );
    await _writeBiometricPhone(phoneDigits(phone));
    notifyListeners();
    return BiometricOutcome.success;
  }

  /// Tắt vân tay hoặc khuôn mặt. Lúc đăng nhập không tích "Ghi nhớ đăng nhập" thì bỏ token
  /// khỏi kho bảo mật và cho phiên hết hạn lại sau 16 giờ như lúc đăng nhập.
  Future<void> disableBiometric() async {
    if (!biometricEnabled) return;
    await _writeBiometricPhone(null);
    notifyListeners();
    if (remembered) return;
    try {
      await store.clear();
    } on Exception {
      // Kho bảo mật lỗi: lần mở app sau không còn vân tay nên token cũ không được dùng.
    }
    try {
      await _api.put('/auth/remember', body: {'remember': false});
    } on ApiException {
      // Mất mạng: phiên vẫn không hết hạn; đăng xuất máy này ở mục Tài khoản trên máy khác được.
    }
  }

  /// "Khóa app": giữ phiên trên máy và về màn Đăng nhập; mở lại bằng vân tay hoặc khuôn mặt.
  /// Chỉ dùng khi [biometricEnabled] (token đã nằm trong kho bảo mật).
  void lock() {
    final token = _api.token;
    if (!biometricEnabled || token == null) return;
    _lockedToken = token;
    promptOnLogin = false;
    _api.token = null;
    authState.value = false;
    notifyListeners();
  }

  /// Mở phiên đã khóa: hỏi vân tay hoặc khuôn mặt, đúng người thì dùng lại token đã lưu.
  /// Máy chủ không còn nhận token (bị đăng xuất từ máy khác, đổi mật khẩu ở máy khác)
  /// thì xóa phiên và trả [BiometricOutcome.sessionEnded]. Mất mạng thì vẫn vào bằng
  /// bản `GET /me` đã lưu, như mở app có ghi nhớ đăng nhập.
  Future<BiometricOutcome> unlockWithBiometric() async {
    final token = _lockedToken;
    if (token == null) return BiometricOutcome.sessionEnded;
    final outcome = await biometrics.authenticate(
      'Mở Sạp Rau Củ bằng vân tay hoặc khuôn mặt',
    );
    if (outcome != BiometricOutcome.success) return outcome;
    _api.onUnauthorized = _expire;
    _api.token = token;
    try {
      await refreshMe();
    } on ApiException catch (e) {
      if (e.isUnauthorized || e.status == 403) {
        await _clearLocal();
        return BiometricOutcome.sessionEnded;
      }
    }
    _lockedToken = null;
    promptOnLogin = false;
    authState.value = true;
    notifyListeners();
    return BiometricOutcome.success;
  }

  Future<void> _writeBiometricPhone(String? value) async {
    biometricPhone = value;
    try {
      await store.writeBiometricPhone(value);
    } on Exception {
      // Kho bảo mật lỗi: lần mở app sau sẽ phải bật lại.
    }
  }

  DateTime? get shiftDate => shift?.workDate;
  int get shiftOrderCount => shift?.ordersCount ?? 0;
  int get shiftRevenue => shift?.revenue ?? 0;

  /// Mở app: lấy token đã lưu, hiện ngay bản `GET /me` đã lưu rồi tải lại.
  /// Mất mạng thì vẫn vào app bằng bản đã lưu. Đã bật vân tay cho tài khoản đó thì
  /// không vào thẳng: giữ phiên khóa để màn Đăng nhập hỏi vân tay.
  Future<void> restore() async {
    _api.onUnauthorized = _expire;
    final String? token;
    final String? cached;
    final bool remember;
    try {
      biometricPhone = await store.readBiometricPhone();
      token = await store.readToken();
      cached = await store.readMe();
      remember = await store.readRemember();
    } on Exception {
      return;
    }
    if (token == null) return;
    if (cached != null) {
      try {
        _applyMe(jsonDecode(cached) as Json);
      } on Object {
        // Bản lưu hỏng: bỏ qua, tải lại từ máy chủ.
      }
    }
    remembered = remember;
    // Bản lưu hỏng thì không biết số nào: có vân tay là khóa, cho chắc.
    if (biometricPhone != null && (phone.isEmpty || biometricEnabled)) {
      _lockedToken = token;
      promptOnLogin = true;
      return;
    }
    if (!remember) {
      // Token chỉ giữ để mở bằng vân tay mà vân tay không còn bật cho tài khoản này.
      await _clearLocal();
      return;
    }
    _api.token = token;
    authState.value = true;
    try {
      await refreshMe();
    } on ApiException catch (e) {
      if (e.isUnauthorized || e.status == 403) await _clearLocal();
    }
  }

  /// `POST /auth/login`. Ném [ApiException] khi sai mật khẩu (`INVALID_CREDENTIALS`),
  /// tài khoản bị khóa (`ACCOUNT_LOCKED`), chưa gán sạp (`NO_STALL`), mất mạng...
  ///
  /// Số này đã bật vân tay trên máy thì phiên không hết hạn và được lưu để lần sau mở bằng
  /// vân tay. Tài khoản khác đăng nhập thì vân tay của tài khoản trước tắt theo phiên của nó.
  /// Phiên khóa cũ trên máy (nếu có) được đăng xuất khỏi máy chủ.
  Future<void> signIn({
    required String phone,
    required String password,
    required bool remember,
    required bool tablet,
  }) async {
    _api.onUnauthorized = _expire;
    final keepForBiometric =
        biometricPhone != null && biometricPhone == phoneDigits(phone);
    final res = await _api.post(
      '/auth/login',
      body: {
        'phone': phone.replaceAll(RegExp(r'\s'), ''),
        'password': password,
        'device_name': _deviceName(tablet),
        'device_type': tablet ? 'tablet' : 'phone',
        'platform': _platform,
        'remember': remember || keepForBiometric,
      },
    );
    final token = res.str('token');
    final oldToken = _lockedToken;
    _lockedToken = null;
    promptOnLogin = false;
    _api.token = token;
    remembered = remember;
    _applyMe(res);
    if (biometricPhone != null && !biometricEnabled) {
      await _writeBiometricPhone(null);
    }
    if (_persisted) {
      await store.save(token: token, meJson: _meJson!, remember: remember);
    } else {
      await store.clear();
    }
    if (oldToken != null && oldToken != token) {
      await _revoke(oldToken, current: token);
    }
    authState.value = true;
    notifyListeners();
  }

  /// Đăng xuất phiên khóa cũ khỏi máy chủ (đăng nhập lại bằng mật khẩu thay cho vân tay).
  Future<void> _revoke(String oldToken, {required String current}) async {
    _api.token = oldToken;
    try {
      await _api.post('/auth/logout');
    } on ApiException {
      // Mất mạng hoặc phiên cũ đã hết: bỏ qua.
    } finally {
      _api.token = current;
    }
  }

  /// Đăng xuất hẳn: `POST /auth/logout`, rồi xóa token trên máy dù máy chủ có trả lời hay không.
  /// Cài đặt vân tay của máy ([biometricPhone]) vẫn giữ.
  Future<void> signOut() async {
    try {
      await _api.post('/auth/logout');
    } on ApiException {
      // Mất mạng hoặc token đã hết: vẫn đăng xuất trên máy này.
    }
    await _clearLocal();
  }

  /// `GET /me`: gọi khi mở app, khi quay lại app, và sau khi chốt ca.
  Future<void> refreshMe() async {
    final res = await _api.get('/me');
    _applyMe(res);
    if (_persisted) await store.saveMe(_meJson!);
    notifyListeners();
  }

  /// `GET /me/badges`: gọi sau khi nhận hàng, đọc thông báo.
  Future<void> refreshBadges() async {
    final res = await _api.get('/me/badges');
    setBadges(
      receiptsTodo: res.integerOrNull('receipts_todo'),
      notificationsUnread: res.integerOrNull('notifications_unread'),
    );
  }

  void setBadges({int? receiptsTodo, int? notificationsUnread}) {
    if (receiptsTodo != null) pendingReceipts = receiptsTodo;
    if (notificationsUnread != null) unreadNotifications = notificationsUnread;
    notifyListeners();
  }

  void markNotificationsRead() => setBadges(notificationsUnread: 0);

  /// Thay ca đang mở (sau khi chốt ca, ca mới tự mở).
  void setShift(SessionShift? value) {
    shift = value;
    notifyListeners();
  }

  /// Dùng trong bài thử: vào thẳng trạng thái đã đăng nhập với một bản `GET /me`.
  @visibleForTesting
  void signInForTest(Json me) {
    _lockedToken = null;
    promptOnLogin = false;
    _applyMe(me);
    authState.value = true;
    notifyListeners();
  }

  /// Dùng trong bài thử: về trạng thái chưa đăng nhập, không gọi máy chủ.
  @visibleForTesting
  void signOutForTest() {
    _api.token = null;
    _lockedToken = null;
    promptOnLogin = false;
    authState.value = false;
    notifyListeners();
  }

  void _applyMe(Json me) {
    _meJson = jsonEncode(_meOnly(me));
    final user = me.obj('user');
    userId = user.integer('id');
    staffName = user.str('name');
    staffInitials = user.strOrNull('initials') ?? '';
    phone = formatPhone(user.strOrNull('phone') ?? '');
    role = user.strOrNull('role') ?? '';
    final stall = me.objOrNull('stall');
    stallId = stall?.integer('id');
    stallCode = stall?.strOrNull('code') ?? '';
    stallName = stall?.strOrNull('name') ?? 'Sạp $stallCode';
    final s = me.objOrNull('shift');
    shift = s == null ? null : SessionShift.fromJson(s);
    final d = me.objOrNull('device');
    device = d == null ? null : SessionDevice.fromJson(d);
    otherDevices = me.listOf('other_devices', SessionDevice.fromJson);
    final badges = me.objOrNull('badges');
    if (badges != null) {
      pendingReceipts = badges.integerOrNull('receipts_todo') ?? 0;
      unreadNotifications = badges.integerOrNull('notifications_unread') ?? 0;
    }
    serverTime = me.dateOrNull('server_time');
  }

  /// Phần ngữ cảnh của kết quả đăng nhập (bỏ token) để lưu như `GET /me`.
  Json _meOnly(Json res) => {
    for (final e in res.entries)
      if (e.key != 'token' && e.key != 'token_type' && e.key != 'expires_at')
        e.key: e.value,
  };

  void _expire() {
    if (!loggedIn) return;
    _clearLocal();
  }

  Future<void> _clearLocal() async {
    _api.token = null;
    _lockedToken = null;
    promptOnLogin = false;
    remembered = false;
    shift = null;
    device = null;
    otherDevices = const [];
    pendingReceipts = 0;
    unreadNotifications = 0;
    authState.value = false;
    notifyListeners();
    try {
      await store.clear();
    } on Exception {
      // Kho bảo mật lỗi: token cũ sẽ bị máy chủ từ chối ở lần mở sau.
    }
  }

  static String get _platform {
    if (kIsWeb) return 'web';
    return switch (defaultTargetPlatform) {
      TargetPlatform.iOS => 'ios',
      TargetPlatform.android => 'android',
      _ => defaultTargetPlatform.name,
    };
  }

  static String _deviceName(bool tablet) {
    final kind = tablet ? 'Tablet' : 'Điện thoại';
    return switch (_platform) {
      'ios' => tablet ? 'iPad' : 'iPhone',
      'android' => '$kind Android',
      'web' => '$kind (trình duyệt)',
      _ => kind,
    };
  }
}

/// `0935555447` → `0935 555 447`.
/// Chỉ giữ chữ số: "0935 555 447" thành "0935555447".
String phoneDigits(String raw) => raw.replaceAll(RegExp(r'\D'), '');

String formatPhone(String raw) {
  final d = raw.replaceAll(RegExp(r'\D'), '');
  if (d.length != 10) return raw;
  return '${d.substring(0, 4)} ${d.substring(4, 7)} ${d.substring(7)}';
}
