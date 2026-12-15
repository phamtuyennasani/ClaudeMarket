import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../api/api_client.dart';
import '../api/token_store.dart';
import 'biometrics.dart';
import 'offline/local_store.dart';
import 'shift_name.dart';

export 'biometrics.dart' show BiometricOutcome;

/// Ca đang mở của vựa, theo `shift` trong `GET /me`.
class SessionShift {
  const SessionShift({
    required this.id,
    required this.name,
    required this.openedAt,
    required this.ordersCount,
    required this.nextOrderNo,
    required this.revenue,
    required this.collected,
  });

  factory SessionShift.fromJson(Json j) => SessionShift(
    id: j.integer('id'),
    name: ShiftName.fromJson(j),
    openedAt: j.dateOrNull('opened_at'),
    ordersCount: j.integerOrNull('orders_count') ?? 0,
    nextOrderNo: j.integerOrNull('next_order_no') ?? 1,
    revenue: j.integerOrNull('revenue') ?? 0,
    collected: j.integerOrNull('collected') ?? 0,
  );

  final int id;
  final ShiftName name;
  final DateTime? openedAt;
  final int ordersCount;
  final int nextOrderNo;

  final int revenue;
  final int collected;
}

/// Tài khoản nhận tiền chuyển khoản của vựa (`stall.bank` trong `GET /me`), CRM nhập ở màn Sạp.
/// App dùng để dựng mã QR chuyển khoản lúc bán và thu nợ.
@immutable
class StallBank {
  const StallBank({
    required this.bin,
    required this.shortName,
    required this.accountNo,
    this.name = '',
    this.accountName,
  });

  factory StallBank.fromJson(Json j) => StallBank(
    bin: j.str('bin'),
    shortName: j.strOrNull('short_name') ?? j.str('bin'),
    name: j.strOrNull('name') ?? '',
    accountNo: j.str('account_no'),
    accountName: j.strOrNull('account_name'),
  );

  /// Mã BIN của ngân hàng theo Napas ("970436").
  final String bin;

  /// Tên ngắn ("Vietcombank").
  final String shortName;

  /// Tên đầy đủ của ngân hàng.
  final String name;
  final String accountNo;

  /// Tên chủ tài khoản (chữ in hoa, không dấu); có thể trống.
  final String? accountName;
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

/// Phiên đăng nhập: tài khoản, vựa, ca đang mở và các con số trên thanh điều hướng.
///
/// Là một bản chụp không đổi; [SessionNotifier] thay bản mới mỗi lần phiên đổi.
/// Màn đọc bằng `ref.watch(sessionProvider)` (hoặc `.select` một trường) để tự vẽ lại.
@immutable
class Session {
  const Session({
    this.loggedIn = false,
    this.locked = false,
    this.promptOnLogin = false,
    this.remembered = false,
    this.biometricPhone,
    this.userId,
    this.staffName = '',
    this.staffInitials = '',
    this.phone = '',
    this.role = '',
    this.stallId,
    this.stallCode = '',
    this.stallName = '',
    this.bank,
    this.shift,
    this.device,
    this.otherDevices = const [],
    this.pendingReceipts = 0,
    this.unreadNotifications = 0,
    this.serverTime,
    this.accountEpoch = 0,
  });

  /// Đang đăng nhập; router nghe cái này để đưa về màn Đăng nhập.
  final bool loggedIn;

  /// Máy giữ một phiên đã khóa (mở app khi đã bật vân tay, hoặc vừa bấm "Khóa app"),
  /// chờ mở bằng vân tay hoặc khuôn mặt.
  final bool locked;

  /// Mở app vào phiên đã khóa: màn Đăng nhập tự hỏi vân tay một lần
  /// ([SessionNotifier.consumeLoginPrompt]).
  final bool promptOnLogin;

  /// Lúc đăng nhập có tích "Ghi nhớ đăng nhập": token lưu vào kho bảo mật và chỉ hết hạn khi
  /// bỏ app 30 ngày không dùng.
  final bool remembered;

  /// Số (chỉ chữ số) của tài khoản đã bật vân tay hoặc khuôn mặt trên máy này; `null` là chưa bật.
  /// Là cài đặt của máy (lưu ở kho bảo mật): đăng xuất hẳn vẫn giữ, lần đăng nhập bằng mật khẩu
  /// sau của chính số đó lại lưu phiên để mở bằng vân tay. Tài khoản khác đăng nhập thì xóa.
  final String? biometricPhone;

  final int? userId;
  final String staffName;
  final String staffInitials;

  /// Số điện thoại hiển thị, dạng `0935 555 447`. Đăng xuất vẫn giữ để điền sẵn ô đăng nhập.
  final String phone;
  final String role;

  final int? stallId;
  final String stallCode;
  final String stallName;

  /// Tài khoản nhận tiền của vựa; `null` khi CRM chưa nhập (app không hiện mã QR).
  final StallBank? bank;

  /// Ca đang mở; `null` nếu vựa chưa có ca mở.
  final SessionShift? shift;
  final SessionDevice? device;
  final List<SessionDevice> otherDevices;

  /// Số phiếu nhập cần làm (trên nút Nhận hàng).
  final int pendingReceipts;

  /// Số thông báo chưa đọc (trên nút Thêm).
  final int unreadNotifications;

  /// Giờ máy chủ lúc gọi `GET /me` gần nhất.
  final DateTime? serverTime;

  /// Tăng mỗi khi máy thôi giữ dữ liệu của tài khoản đang dùng, xem [accountProvider].
  final int accountEpoch;

  /// Tài khoản đang đăng nhập đã bật vân tay hoặc khuôn mặt trên máy này.
  bool get biometricEnabled =>
      biometricPhone != null && biometricPhone == phoneDigits(phone);

  /// Số [phoneText] mở được bằng vân tay: máy giữ phiên khóa của đúng số đó.
  bool canUnlock(String phoneText) =>
      locked &&
      biometricPhone != null &&
      phoneDigits(phoneText) == biometricPhone;

  /// Token đang nằm trong kho bảo mật.
  bool get persisted => remembered || biometricEnabled;

  DateTime? get shiftDate => shift?.name.workDate;

  /// Tên của ca đang mở, `null` khi chưa mở ca.
  ShiftName? get shiftName => shift?.name;
  int get shiftOrderCount => shift?.ordersCount ?? 0;
  int get shiftRevenue => shift?.revenue ?? 0;

  /// Bản mới với các trường đổi. [shift], [device], [biometricPhone] nhận hàm để đặt được `null`.
  Session copyWith({
    bool? loggedIn,
    bool? locked,
    bool? promptOnLogin,
    bool? remembered,
    ValueGetter<String?>? biometricPhone,
    String? phone,
    ValueGetter<SessionShift?>? shift,
    ValueGetter<SessionDevice?>? device,
    List<SessionDevice>? otherDevices,
    int? pendingReceipts,
    int? unreadNotifications,
    int? accountEpoch,
  }) => Session(
    loggedIn: loggedIn ?? this.loggedIn,
    locked: locked ?? this.locked,
    promptOnLogin: promptOnLogin ?? this.promptOnLogin,
    remembered: remembered ?? this.remembered,
    biometricPhone: biometricPhone == null
        ? this.biometricPhone
        : biometricPhone(),
    userId: userId,
    staffName: staffName,
    staffInitials: staffInitials,
    phone: phone ?? this.phone,
    role: role,
    stallId: stallId,
    stallCode: stallCode,
    stallName: stallName,
    bank: bank,
    shift: shift == null ? this.shift : shift(),
    device: device == null ? this.device : device(),
    otherDevices: otherDevices ?? this.otherDevices,
    pendingReceipts: pendingReceipts ?? this.pendingReceipts,
    unreadNotifications: unreadNotifications ?? this.unreadNotifications,
    serverTime: serverTime,
    accountEpoch: accountEpoch ?? this.accountEpoch,
  );

  /// Bản mới theo một bản `GET /me` (hoặc kết quả `POST /auth/login`).
  Session withMe(Json me) {
    final user = me.obj('user');
    final stall = me.objOrNull('stall');
    final stallCode = stall?.strOrNull('code') ?? '';
    final bank = stall?.objOrNull('bank');
    final s = me.objOrNull('shift');
    final d = me.objOrNull('device');
    final badges = me.objOrNull('badges');
    return Session(
      loggedIn: loggedIn,
      locked: locked,
      promptOnLogin: promptOnLogin,
      remembered: remembered,
      biometricPhone: biometricPhone,
      userId: user.integer('id'),
      staffName: user.str('name'),
      staffInitials: user.strOrNull('initials') ?? '',
      phone: formatPhone(user.strOrNull('phone') ?? ''),
      role: user.strOrNull('role') ?? '',
      stallId: stall?.integer('id'),
      stallCode: stallCode,
      stallName: stall?.strOrNull('name') ?? 'Vựa $stallCode',
      bank: bank == null ? null : StallBank.fromJson(bank),
      shift: s == null ? null : SessionShift.fromJson(s),
      device: d == null ? null : SessionDevice.fromJson(d),
      otherDevices: me.listOf('other_devices', SessionDevice.fromJson),
      pendingReceipts: badges == null
          ? pendingReceipts
          : badges.integerOrNull('receipts_todo') ?? 0,
      unreadNotifications: badges == null
          ? unreadNotifications
          : badges.integerOrNull('notifications_unread') ?? 0,
      serverTime: me.dateOrNull('server_time'),
      accountEpoch: accountEpoch,
    );
  }
}

/// Kho bảo mật giữ token của máy; bài thử thay bằng [MemoryTokenStore].
final tokenStoreProvider = Provider<TokenStore>((ref) => SecureTokenStore());

/// Vân tay hoặc khuôn mặt của máy; bài thử thay bằng bản giả.
final biometricsProvider = Provider<Biometrics>((ref) => DeviceBiometrics());

/// Phiên đăng nhập của app. Đọc: `ref.watch(sessionProvider)`.
/// Ra lệnh (đăng nhập, đăng xuất, tải lại...): `ref.read(sessionProvider.notifier)`.
final sessionProvider = NotifierProvider<SessionNotifier, Session>(
  SessionNotifier.new,
);

/// Đổi giá trị mỗi khi máy thôi giữ dữ liệu của tài khoản đang dùng: đăng xuất hẳn, phiên hết
/// hạn, hoặc tài khoản khác (vựa khác) đăng nhập. "Khóa app" không tính: mở lại bằng vân tay
/// là đúng người đó.
///
/// Provider giữ dữ liệu của tài khoản (đơn đang tạo, danh sách đơn, bản kiểm hàng dở...) gọi
/// `ref.watch(accountProvider)` ở đầu `build` để tự làm lại từ đầu, cho người sau không thấy
/// dữ liệu của người trước.
final accountProvider = Provider<int>(
  (ref) => ref.watch(sessionProvider.select((s) => s.accountEpoch)),
);

/// Giữ và đổi [Session]: lấy từ `POST /auth/login` và `GET /me`. Token giữ trong kho bảo mật
/// của máy khi người dùng tích "Ghi nhớ đăng nhập" hoặc đã bật vân tay, không thì chỉ giữ tới
/// khi tắt app.
///
/// Vân tay hoặc khuôn mặt không thay mật khẩu trên máy chủ: nó mở khóa token đã lưu trên máy.
/// Đã bật vân tay thì mở app hoặc bấm "Khóa app" đều về màn Đăng nhập với phiên khóa
/// ([Session.locked]); máy xác nhận đúng người thì dùng lại phiên đó ([unlockWithBiometric]).
class SessionNotifier extends Notifier<Session> {
  // Token của phiên đang khóa không giữ trong bộ nhớ app: nó nằm trong kho bảo mật của máy và
  // chỉ được lấy ra sau khi máy xác nhận đúng vân tay hoặc khuôn mặt ([unlockWithBiometric]).

  /// Bản `GET /me` gần nhất (bỏ token), để lưu khi bật vân tay.
  String? _meJson;

  ApiClient get _api => ApiClient.instance;
  TokenStore get _store => ref.read(tokenStoreProvider);
  Biometrics get _biometrics => ref.read(biometricsProvider);

  @override
  Session build() {
    // Máy chủ trả 401 (token hết hạn, bị thu hồi) thì về màn Đăng nhập.
    final api = _api..onUnauthorized = _expire;
    ref.onDispose(() {
      if (api.onUnauthorized == _expire) api.onUnauthorized = null;
    });
    return const Session();
  }

  /// Bật vân tay hoặc khuôn mặt cho tài khoản đang đăng nhập: hỏi máy một lần cho chắc
  /// người dùng dùng được, cho phiên không hết hạn (`PUT /auth/remember` khi chưa ghi nhớ),
  /// rồi lưu token vào kho bảo mật. Ném [ApiException] khi không gọi được máy chủ.
  Future<BiometricOutcome> enableBiometric() async {
    if (!await _biometrics.available()) return BiometricOutcome.notAvailable;
    final outcome = await _biometrics.authenticate(
      'Xác nhận để bật đăng nhập bằng vân tay hoặc khuôn mặt',
    );
    if (outcome != BiometricOutcome.success) return outcome;
    final token = _api.token;
    if (token == null) return BiometricOutcome.sessionEnded;
    if (!state.remembered) {
      await _api.put(ApiPaths.remember, body: {'remember': true});
    }
    await _store.save(
      token: token,
      meJson: _meJson ?? '{}',
      remember: state.remembered,
    );
    await _writeBiometricPhone(phoneDigits(state.phone));
    return BiometricOutcome.success;
  }

  /// Tắt vân tay hoặc khuôn mặt. Lúc đăng nhập không tích "Ghi nhớ đăng nhập" thì bỏ token
  /// khỏi kho bảo mật và cho phiên hết hạn lại sau 16 giờ như lúc đăng nhập.
  Future<void> disableBiometric() async {
    if (!state.biometricEnabled) return;
    await _writeBiometricPhone(null);
    if (state.remembered) return;
    try {
      await _store.clear();
    } on Exception {
      // Kho bảo mật lỗi: lần mở app sau không còn vân tay nên token cũ không được dùng.
    }
    try {
      await _api.put(ApiPaths.remember, body: {'remember': false});
    } on ApiException {
      // Mất mạng: phiên vẫn không hết hạn; đăng xuất máy này ở mục Tài khoản trên máy khác được.
    }
  }

  /// "Khóa app": giữ phiên trên máy và về màn Đăng nhập; mở lại bằng vân tay hoặc khuôn mặt.
  /// Chỉ dùng khi [Session.biometricEnabled] (token đã nằm trong kho bảo mật).
  void lock() {
    if (!state.biometricEnabled || _api.token == null) return;
    // Bỏ token khỏi bộ nhớ; bản trong kho bảo mật chờ lần mở bằng vân tay.
    _api.token = null;
    state = state.copyWith(locked: true, promptOnLogin: false, loggedIn: false);
  }

  /// Mở phiên đã khóa: hỏi vân tay hoặc khuôn mặt, đúng người thì dùng lại token đã lưu.
  /// Máy chủ không còn nhận token (bị đăng xuất từ máy khác, đổi mật khẩu ở máy khác)
  /// thì xóa phiên và trả [BiometricOutcome.sessionEnded]. Mất mạng thì vẫn vào bằng
  /// bản `GET /me` đã lưu, như mở app có ghi nhớ đăng nhập.
  Future<BiometricOutcome> unlockWithBiometric() async {
    if (!state.locked) return BiometricOutcome.sessionEnded;
    final outcome = await _biometrics.authenticate(
      'Mở Nông Sản Số bằng vân tay hoặc khuôn mặt',
    );
    if (outcome != BiometricOutcome.success) return outcome;
    // Máy đã xác nhận đúng người: giờ mới lấy token ra khỏi kho bảo mật.
    final String? token;
    try {
      token = await _store.readToken();
    } on Exception {
      // Kho bảo mật tạm lỗi: phiên vẫn còn trong kho, thử lại hoặc nhập mật khẩu.
      return BiometricOutcome.error;
    }
    if (token == null) {
      await _clearLocal();
      return BiometricOutcome.sessionEnded;
    }
    _api.token = token;
    try {
      await refreshMe();
    } on ApiException catch (e) {
      if (e.isUnauthorized || e.status == 403) {
        await _clearLocal();
        return BiometricOutcome.sessionEnded;
      }
    }
    state = state.copyWith(locked: false, promptOnLogin: false, loggedIn: true);
    return BiometricOutcome.success;
  }

  /// Màn Đăng nhập đã tự hỏi vân tay cho lần mở app này: không hỏi lại.
  void consumeLoginPrompt() {
    if (state.promptOnLogin) state = state.copyWith(promptOnLogin: false);
  }

  Future<void> _writeBiometricPhone(String? value) async {
    state = state.copyWith(biometricPhone: () => value);
    try {
      await _store.writeBiometricPhone(value);
    } on Exception {
      // Kho bảo mật lỗi: lần mở app sau sẽ phải bật lại.
    }
  }

  /// Mở app: lấy token đã lưu, hiện ngay bản `GET /me` đã lưu rồi tải lại.
  /// Mất mạng thì vẫn vào app bằng bản đã lưu. Đã bật vân tay cho tài khoản đó thì
  /// không vào thẳng: giữ phiên khóa để màn Đăng nhập hỏi vân tay.
  Future<void> restore() async {
    final bool stored;
    final String? cached;
    final bool remember;
    try {
      final bio = await _store.readBiometricPhone();
      state = state.copyWith(biometricPhone: () => bio);
      stored = await _store.hasToken();
      cached = await _store.readMe();
      remember = await _store.readRemember();
    } on Exception {
      return;
    }
    if (!stored) return;
    if (cached != null) {
      try {
        state = _applyMe(state, jsonDecode(cached) as Json);
      } on Object {
        // Bản lưu hỏng: bỏ qua, tải lại từ máy chủ.
      }
    }
    state = state.copyWith(remembered: remember);
    // Bản lưu hỏng thì không biết số nào: có vân tay là khóa, cho chắc.
    if (state.biometricPhone != null &&
        (state.phone.isEmpty || state.biometricEnabled)) {
      // Token nằm yên trong kho bảo mật cho tới khi máy xác nhận đúng vân tay.
      state = state.copyWith(locked: true, promptOnLogin: true);
      return;
    }
    if (!remember) {
      // Token chỉ giữ để mở bằng vân tay mà vân tay không còn bật cho tài khoản này.
      await _clearLocal();
      return;
    }
    final String? token;
    try {
      token = await _store.readToken();
    } on Exception {
      return;
    }
    if (token == null) return;
    _api.token = token;
    state = state.copyWith(loggedIn: true);
    try {
      await refreshMe();
    } on ApiException catch (e) {
      if (e.isUnauthorized || e.status == 403) await _clearLocal();
    }
  }

  /// `POST /auth/login`. Ném [ApiException] khi sai mật khẩu (`INVALID_CREDENTIALS`),
  /// tài khoản bị khóa (`ACCOUNT_LOCKED`), chưa gán vựa (`NO_STALL`), mất mạng...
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
    final keepForBiometric =
        state.biometricPhone != null &&
        state.biometricPhone == phoneDigits(phone);
    final res = await _api.post(
      ApiPaths.login,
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
    // Máy đang giữ một phiên khóa: lấy token của nó (trước khi kho bị ghi đè bên dưới) chỉ để
    // đăng xuất phiên đó khỏi máy chủ. Mật khẩu vừa được máy chủ nhận nên không cần vân tay.
    String? oldToken;
    if (state.locked) {
      try {
        oldToken = await _store.readToken();
      } on Exception {
        // Không đọc được: phiên cũ tự hết hạn, hoặc đăng xuất ở mục Tài khoản.
      }
    }
    final before = state;
    _api.token = token;
    var next = _applyMe(
      state.copyWith(locked: false, promptOnLogin: false, remembered: remember),
      res,
    );
    // Người khác đăng nhập trên máy đang khóa: bỏ dữ liệu của người trước.
    if (before.userId != null &&
        (before.userId != next.userId || before.stallId != next.stallId)) {
      next = next.copyWith(accountEpoch: next.accountEpoch + 1);
    }
    state = next;
    if (state.biometricPhone != null && !state.biometricEnabled) {
      await _writeBiometricPhone(null);
    }
    if (state.persisted) {
      await _store.save(token: token, meJson: _meJson!, remember: remember);
    } else {
      await _store.clear();
    }
    if (oldToken != null && oldToken != token) {
      await _revoke(oldToken, current: token);
    }
    state = state.copyWith(loggedIn: true);
  }

  /// Đăng xuất phiên khóa cũ khỏi máy chủ (đăng nhập lại bằng mật khẩu thay cho vân tay).
  Future<void> _revoke(String oldToken, {required String current}) async {
    _api.token = oldToken;
    try {
      await _api.post(ApiPaths.logout);
    } on ApiException {
      // Mất mạng hoặc phiên cũ đã hết: bỏ qua.
    } finally {
      _api.token = current;
    }
  }

  /// Đăng xuất hẳn: `POST /auth/logout`, rồi xóa token trên máy dù máy chủ có trả lời hay không.
  /// Cài đặt vân tay của máy ([Session.biometricPhone]) vẫn giữ.
  Future<void> signOut() async {
    try {
      await _api.post(ApiPaths.logout);
    } on ApiException {
      // Mất mạng hoặc token đã hết: vẫn đăng xuất trên máy này.
    }
    await _clearLocal();
  }

  /// `GET /me`: gọi khi mở app, khi quay lại app, và sau khi chốt ca.
  Future<void> refreshMe() async {
    final res = await _api.get(ApiPaths.me);
    if (!ref.mounted) return;
    state = _applyMe(state, res);
    if (state.persisted) await _store.saveMe(_meJson!);
  }

  /// [refreshMe] sau một lệnh ghi (lưu đơn, thu nợ...), không chờ và bỏ qua lỗi mạng:
  /// chip ca và các con số đầu trang cập nhật ở lần tải sau.
  void refreshMeQuietly() {
    refreshMe().catchError((Object _) {});
  }

  /// `GET /me/badges`: gọi sau khi nhận hàng, đọc thông báo.
  Future<void> refreshBadges() async {
    final res = await _api.get(ApiPaths.badges);
    if (!ref.mounted) return;
    setBadges(
      receiptsTodo: res.integerOrNull('receipts_todo'),
      notificationsUnread: res.integerOrNull('notifications_unread'),
    );
  }

  void setBadges({int? receiptsTodo, int? notificationsUnread}) {
    state = state.copyWith(
      pendingReceipts: receiptsTodo,
      unreadNotifications: notificationsUnread,
    );
  }

  void markNotificationsRead() => setBadges(notificationsUnread: 0);

  /// Thay ca đang mở (sau khi chốt ca, ca mới tự mở).
  void setShift(SessionShift? value) {
    state = state.copyWith(shift: () => value);
  }

  /// Dùng trong bài thử: vào thẳng trạng thái đã đăng nhập với một bản `GET /me`.
  @visibleForTesting
  void signInForTest(Json me) {
    state = _applyMe(
      state.copyWith(locked: false, promptOnLogin: false),
      me,
    ).copyWith(loggedIn: true);
  }

  /// Dùng trong bài thử: về trạng thái chưa đăng nhập, không gọi máy chủ.
  @visibleForTesting
  void signOutForTest() {
    _api.token = null;
    state = state.copyWith(
      locked: false,
      promptOnLogin: false,
      loggedIn: false,
    );
  }

  /// Dùng trong bài thử: đặt thẳng một vài trường của phiên.
  @visibleForTesting
  void debugUpdate(Session Function(Session s) change) => state = change(state);

  Session _applyMe(Session s, Json me) {
    _meJson = jsonEncode(_meOnly(me));
    return s.withMe(me);
  }

  /// Phần ngữ cảnh của kết quả đăng nhập (bỏ token) để lưu như `GET /me`.
  Json _meOnly(Json res) => {
    for (final e in res.entries)
      if (e.key != 'token' && e.key != 'token_type' && e.key != 'expires_at')
        e.key: e.value,
  };

  void _expire() {
    if (!ref.mounted || !state.loggedIn) return;
    _clearLocal();
  }

  /// Bỏ phiên trên máy: đăng xuất hẳn, hoặc máy chủ không còn nhận token.
  /// Dữ liệu của tài khoản trong app cũng bỏ theo ([accountProvider]).
  Future<void> _clearLocal() async {
    _api.token = null;
    state = state.copyWith(
      loggedIn: false,
      locked: false,
      promptOnLogin: false,
      remembered: false,
      shift: () => null,
      device: () => null,
      otherDevices: const [],
      pendingReceipts: 0,
      unreadNotifications: 0,
      accountEpoch: state.accountEpoch + 1,
    );
    try {
      await _store.clear();
    } on Exception {
      // Kho bảo mật lỗi: token cũ sẽ bị máy chủ từ chối ở lần mở sau.
    }
    try {
      // Bản chụp sản phẩm và công nợ khách không nằm lại trên máy sau khi phiên kết thúc.
      // Hàng chờ gửi thì giữ: đó là giao dịch chưa lên máy chủ, mất là mất tiền.
      await ref.read(localStoreProvider).write(offlineSnapshotKey, null);
    } on Object {
      // Không xóa được: lần đăng nhập sau tải bản mới đè lên.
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
