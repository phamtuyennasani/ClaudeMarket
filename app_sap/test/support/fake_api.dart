import 'dart:convert';
import 'dart:io';

import 'package:app_sap/api/api_client.dart';
import 'package:app_sap/api/token_store.dart';
import 'package:app_sap/core/riverpod.dart';
import 'package:app_sap/core/theme.dart';
import 'package:app_sap/data/offline/local_store.dart';
import 'package:app_sap/data/offline/network.dart';
import 'package:app_sap/data/offline/sync.dart';
import 'package:app_sap/data/push/push_controller.dart';
import 'package:app_sap/data/session.dart';
import 'package:app_sap/data/transfer_qr.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'fake_biometrics.dart';
import 'fake_push.dart';

export 'fake_biometrics.dart';

/// API giả cho bài thử: trả các tệp JSON chụp từ backend thật (dữ liệu mẫu Sạp A1).
///
/// Lệnh `GET /receipts?tab=todo` đọc `test/fixtures/GET/receipts@tab=todo.json`,
/// `POST /sales/quote` đọc `test/fixtures/POST/sales/quote.json`. Không có tệp kèm tham số
/// thì thử tệp không tham số (`?q=` tìm kiếm rơi về danh sách đủ). Không có tệp nào thì 404.
///
/// Thêm tệp mẫu: chạy lệnh thật trên backend rồi lưu kết quả vào đúng đường dẫn.
class FakeApi {
  FakeApi._();

  /// Các lệnh đã gọi, dạng `GET /sales/10`, để bài thử kiểm tra.
  static final calls = <String>[];

  /// Nội dung JSON của các lệnh ghi đã gửi, theo thứ tự.
  static final bodies = <String, Object?>{};

  /// Trả lời riêng cho một lệnh, ví dụ `overrides['POST /sales'] = (req) => ...`.
  static final overrides = <String, http.Response Function(http.Request)>{};

  /// Sửa nội dung của mọi tệp mẫu trước khi trả, ví dụ thêm nhà cung cấp vào mọi dòng có sản phẩm.
  static void Function(Object? body)? decorate;

  /// Mất mạng: mọi lệnh đều không tới máy chủ (vẫn ghi vào [calls]).
  static bool offline = false;

  static ProviderContainer? _container;

  /// Kho provider của bài thử đang chạy. Mỗi bài một kho mới ([install]), nên không bài nào
  /// thấy state của bài trước. `pumpApp` dựng app trên kho này.
  static ProviderContainer get container => _container!;

  /// Ra lệnh cho phiên đăng nhập: `FakeApi.session.signOut()`.
  static SessionNotifier get session =>
      container.read(sessionProvider.notifier);

  /// Phiên đăng nhập hiện tại: `FakeApi.sessionState.loggedIn`.
  static Session get sessionState => container.read(sessionProvider);

  /// Vân tay giả của máy (mặc định máy có vân tay và lần nào cũng khớp).
  static FakeBiometrics get biometrics =>
      container.read(biometricsProvider) as FakeBiometrics;

  /// Kho bảo mật giả của máy.
  static MemoryTokenStore get tokenStore =>
      container.read(tokenStoreProvider) as MemoryTokenStore;

  /// Firebase giả của thông báo đẩy.
  static FakePushPlatform get push =>
      container.read(pushPlatformProvider) as FakePushPlatform;

  /// Bộ nhớ giả của máy: hàng chờ gửi và bản chụp lúc mất mạng.
  static MemoryLocalStore get localStore =>
      container.read(localStoreProvider) as MemoryLocalStore;

  /// Thay [ApiClient.instance] bằng bản đọc tệp mẫu, mở kho provider mới và đăng nhập sẵn
  /// bằng `test/fixtures/GET/me.json`. [signedIn] là false: máy vừa đăng xuất (màn Đăng nhập
  /// còn nhớ số điện thoại của lần trước).
  static void install({bool signedIn = true}) {
    // Bảng màu là biến chung: bài trước đổi sang giao diện tối thì bài sau vẫn bắt đầu ở bản sáng.
    AppColors.use(AppPalette.light);
    calls.clear();
    bodies.clear();
    overrides.clear();
    decorate = null;
    offline = false;
    ApiClient.instance = ApiClient(
      client: MockClient(_handle),
      baseUrl: 'http://test/api/v1',
    );
    dispose();
    _container = ProviderContainer(
      retry: noRetry,
      overrides: [
        tokenStoreProvider.overrideWithValue(MemoryTokenStore()),
        biometricsProvider.overrideWithValue(FakeBiometrics()),
        localStoreProvider.overrideWithValue(MemoryLocalStore()),
        // Thông báo đẩy: Firebase giả, bộ nhớ mã máy trong bộ nhớ. Bài thử tự gọi start().
        pushPlatformProvider.overrideWithValue(FakePushPlatform()),
        pushIdStoreProvider.overrideWithValue(MemoryLocalStore()),
      ],
    );
    ApiClient.instance.token = signedIn ? 'test-token' : null;
    session.signInForTest(fixture('GET/me'));
    if (!signedIn) session.signOutForTest();
  }

  /// Bỏ các hẹn giờ của chế độ mất mạng (hỏi thử mạng mỗi 15 giây, gửi lại giao dịch chờ) và
  /// của hộp mã QR chờ tiền chuyển khoản (hỏi máy chủ mỗi 3 giây).
  ///
  /// Gỡ cả app khỏi cây thì provider tự hủy không còn khung hình nào để hủy, nên hủy tay ở đây.
  static void quiet() {
    final c = _container;
    if (c == null) return;
    if (c.read(syncProvider.exists)) c.read(syncProvider.notifier).debugStop();
    if (c.read(networkProvider.exists)) {
      c.read(networkProvider.notifier).debugStopProbe();
    }
    c.invalidate(transferWatchProvider);
  }

  /// Đóng kho provider của bài thử vừa xong.
  static void dispose() {
    _container?.dispose();
    _container = null;
  }

  /// Đọc một tệp mẫu, ví dụ `fixture('GET/sales/10')`.
  static Json fixture(String name) =>
      jsonDecode(File('test/fixtures/$name.json').readAsStringSync()) as Json;

  static Future<http.Response> _handle(http.Request req) async {
    final path = req.url.path.replaceFirst('/api/v1', '');
    final key = '${req.method} $path';
    calls.add(req.url.hasQuery ? '$key?${req.url.query}' : key);
    if (offline) throw http.ClientException('Mất mạng (bài thử)');
    final type = req.headers['content-type'] ?? '';
    if (type.contains('multipart/form-data')) {
      bodies[key] = 'multipart';
    } else if (req.bodyBytes.isNotEmpty) {
      bodies[key] = jsonDecode(req.body);
    }

    final override = overrides[key];
    if (override != null) return override(req);

    final query =
        req.url.queryParametersAll.entries
            .map((e) => '${e.key}=${e.value.join(',')}')
            .toList()
          ..sort();
    final base = 'test/fixtures/${req.method}$path';
    final candidates = [
      if (query.isNotEmpty) '$base@${query.join('&')}.json',
      '$base.json',
    ];
    for (final f in candidates) {
      final file = File(f);
      if (file.existsSync()) {
        var bytes = file.readAsBytesSync();
        if (decorate case final edit?) {
          final body = jsonDecode(utf8.decode(bytes));
          edit(body);
          bytes = utf8.encode(jsonEncode(body));
        }
        return http.Response.bytes(
          bytes,
          req.method == 'POST' && !path.endsWith('/quote') ? 201 : 200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      }
    }
    return http.Response(
      jsonEncode({
        'message': 'Không có tệp mẫu cho $key',
        'code': 'NO_FIXTURE',
      }),
      404,
      headers: {'content-type': 'application/json; charset=utf-8'},
    );
  }
}
