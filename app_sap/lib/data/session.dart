import 'dart:convert';

import 'package:flutter/foundation.dart';

import '../api/api_client.dart';
import '../api/token_store.dart';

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
/// người dùng tích "Ghi nhớ đăng nhập", không thì chỉ giữ tới khi tắt app.
class AppSession extends ChangeNotifier {
  AppSession._();
  static final instance = AppSession._();

  /// Thay bằng [MemoryTokenStore] trong bài thử.
  TokenStore store = SecureTokenStore();

  ApiClient get _api => ApiClient.instance;

  /// Đổi giá trị khi đăng nhập hoặc đăng xuất; router nghe cái này để đưa về màn Đăng nhập.
  final authState = ValueNotifier<bool>(false);
  bool get loggedIn => authState.value;

  /// Token đã lưu vào kho bảo mật (người dùng tích "Ghi nhớ đăng nhập").
  bool remembered = false;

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

  /// Số (chỉ chữ số) của tài khoản đã bật vân tay hoặc khuôn mặt trên máy này.
  /// Giữ qua đăng xuất và tắt app (lưu ở [store]); `null` là máy chưa bật.
  /// Vân tay vẫn là giả lập, chưa dùng gói sinh trắc thật.
  String? biometricPhone;

  /// Tài khoản đang đăng nhập đã bật vân tay hoặc khuôn mặt trên máy này.
  bool get biometricEnabled =>
      biometricPhone != null && biometricPhone == phoneDigits(phone);

  /// Bật hoặc tắt vân tay cho tài khoản đang đăng nhập. Tắt chỉ có tác dụng khi
  /// đang bật cho chính tài khoản này.
  Future<void> setBiometricEnabled(bool on) async {
    if (!on && !biometricEnabled) return;
    biometricPhone = on ? phoneDigits(phone) : null;
    notifyListeners();
    try {
      await store.writeBiometricPhone(biometricPhone);
    } on Exception {
      // Kho bảo mật lỗi: lần mở app sau sẽ phải bật lại.
    }
  }

  DateTime? get shiftDate => shift?.workDate;
  int get shiftOrderCount => shift?.ordersCount ?? 0;
  int get shiftRevenue => shift?.revenue ?? 0;

  /// Mở app: lấy token đã lưu, hiện ngay bản `GET /me` đã lưu rồi tải lại.
  /// Mất mạng thì vẫn vào app bằng bản đã lưu.
  Future<void> restore() async {
    _api.onUnauthorized = _expire;
    final String? token;
    final String? cached;
    try {
      biometricPhone = await store.readBiometricPhone();
      token = await store.readToken();
      cached = await store.readMe();
    } on Exception {
      return;
    }
    if (token == null) return;
    _api.token = token;
    remembered = true;
    if (cached != null) {
      try {
        _applyMe(jsonDecode(cached) as Json);
      } on Object {
        // Bản lưu hỏng: bỏ qua, tải lại từ máy chủ.
      }
    }
    authState.value = true;
    try {
      await refreshMe();
    } on ApiException catch (e) {
      if (e.isUnauthorized || e.status == 403) await _clearLocal();
    }
  }

  /// `POST /auth/login`. Ném [ApiException] khi sai mật khẩu (`INVALID_CREDENTIALS`),
  /// tài khoản bị khóa (`ACCOUNT_LOCKED`), chưa gán sạp (`NO_STALL`), mất mạng...
  Future<void> signIn({
    required String phone,
    required String password,
    required bool remember,
    required bool tablet,
  }) async {
    _api.onUnauthorized = _expire;
    final res = await _api.post(
      '/auth/login',
      body: {
        'phone': phone.replaceAll(RegExp(r'\s'), ''),
        'password': password,
        'device_name': _deviceName(tablet),
        'device_type': tablet ? 'tablet' : 'phone',
        'platform': _platform,
        'remember': remember,
      },
    );
    final token = res.str('token');
    _api.token = token;
    remembered = remember;
    _applyMe(res);
    if (remember) {
      await store.save(token: token, meJson: jsonEncode(_meOnly(res)));
    } else {
      await store.clear();
    }
    authState.value = true;
    notifyListeners();
  }

  /// `POST /auth/logout`, rồi xóa token trên máy dù máy chủ có trả lời hay không.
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
    if (remembered) await store.saveMe(jsonEncode(res));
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
    _applyMe(me);
    authState.value = true;
    notifyListeners();
  }

  /// Dùng trong bài thử: về trạng thái chưa đăng nhập, không gọi máy chủ.
  @visibleForTesting
  void signOutForTest() {
    _api.token = null;
    authState.value = false;
    notifyListeners();
  }

  void _applyMe(Json me) {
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
