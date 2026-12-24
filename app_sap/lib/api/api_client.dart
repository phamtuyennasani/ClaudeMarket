import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:http/http.dart' as http;

import 'api_config.dart';
import 'json.dart';

// Nơi nào gọi API cũng cần đường dẫn: đi kèm luôn để không phải import riêng.
export 'api_paths.dart';
export 'json.dart';

/// Lỗi trả về từ API, hoặc không gọi được máy chủ ([isNetwork]).
///
/// [message] là câu tiếng Việt hiện thẳng cho người dùng. Rẽ nhánh theo [code]
/// (`LOT_INSUFFICIENT`, `COLLECTION_EXCEEDS_DEBT`...), xem `backend/docs/api-app-sap.md`.
class ApiException implements Exception {
  ApiException({
    required this.status,
    required this.message,
    this.code,
    this.meta = const {},
    this.errors = const {},
  });

  /// Mã HTTP; 0 là không kết nối được máy chủ.
  final int status;
  final String message;
  final String? code;
  final Json meta;

  /// Lỗi nhập liệu theo trường (HTTP 422 không có [code]).
  final Map<String, List<String>> errors;

  bool get isNetwork => status == 0;
  bool get isUnauthorized => status == 401;
  bool get isConflict => status == 409;
  bool get isNotFound => status == 404;

  /// Máy chủ báo gửi quá nhanh (429): chờ rồi gửi lại, không phải lỗi của dữ liệu.
  bool get isTooMany => status == 429;

  String? fieldError(String field) => errors[field]?.first;

  @override
  String toString() => 'ApiException($status, $code): $message';
}

/// Gọi API `/api/v1` của backend: gửi JSON, kèm token, đổi lỗi thành [ApiException].
///
/// Dùng chung một bản [ApiClient.instance]; bài thử thay bằng bản có `http.Client` giả.
class ApiClient {
  ApiClient({http.Client? client, String? baseUrl})
    : _client = client ?? http.Client(),
      baseUrl = baseUrl ?? apiBaseUrl();

  static ApiClient instance = ApiClient();

  final http.Client _client;
  final String baseUrl;

  /// Token Bearer của phiên hiện tại; `null` khi chưa đăng nhập.
  String? token;

  /// Gọi khi máy chủ trả 401 (token hết hạn, bị thu hồi). Phiên đăng nhập gắn vào đây
  /// để đưa người dùng về màn Đăng nhập.
  void Function()? onUnauthorized;

  /// Gọi sau mỗi lệnh: `true` khi máy chủ trả lời (kể cả trả lỗi), `false` khi không gọi được
  /// máy chủ. Trạng thái mạng của app ([networkProvider]) gắn vào đây.
  void Function(bool reachable)? onReachability;

  static const timeout = Duration(seconds: 20);
  static const uploadTimeout = Duration(minutes: 5);

  static const networkMessage =
      'Không kết nối được máy chủ. Kiểm tra mạng rồi thử lại.';

  /// [wait]: thời gian chờ riêng (mặc định [timeout]). Màn bán hàng chờ ngắn hơn để mất mạng
  /// thì chuyển sang dữ liệu trên máy sớm.
  Future<Json> get(
    String path, {
    Map<String, Object?>? query,
    Duration? wait,
  }) => _send('GET', path, query: query, wait: wait);

  /// [idempotencyKey]: tạo bằng [newIdempotencyKey] mỗi lần người dùng bấm lưu,
  /// gửi lại đúng mã đó khi mất phản hồi để máy chủ không ghi hai lần.
  Future<Json> post(
    String path, {
    Object? body,
    String? idempotencyKey,
    Duration? wait,
  }) => _send(
    'POST',
    path,
    body: body,
    idempotencyKey: idempotencyKey,
    wait: wait,
  );

  Future<Json> put(String path, {Object? body, String? idempotencyKey}) =>
      _send('PUT', path, body: body, idempotencyKey: idempotencyKey);

  Future<Json> patch(String path, {Object? body}) =>
      _send('PATCH', path, body: body);

  Future<Json> delete(String path, {Object? body}) =>
      _send('DELETE', path, body: body);

  /// Gửi một tệp dạng multipart (ảnh, video của dòng phiếu nhập).
  ///
  /// Đọc tệp theo luồng ([data], ví dụ `XFile.openRead()`, với [length] là cỡ tệp)
  /// để video lớn không phải nằm hết trong bộ nhớ.
  Future<Json> upload(
    String path, {
    required Stream<List<int>> data,
    required int length,
    required String filename,
    String field = 'file',
    String? idempotencyKey,
  }) async {
    final request = http.MultipartRequest('POST', _uri(path))
      ..headers.addAll(_headers(idempotencyKey: idempotencyKey))
      ..files.add(http.MultipartFile(field, data, length, filename: filename));
    return _run(() async {
      final streamed = await _client.send(request).timeout(uploadTimeout);
      return http.Response.fromStream(streamed);
    });
  }

  /// Tham số là danh sách (ví dụ `'products[]': [3, 5]`) thì gửi lặp lại khóa
  /// (`products[]=3&products[]=5`); giá trị rỗng và `null` bị bỏ.
  Uri _uri(String path, [Map<String, Object?>? query]) {
    final q = <String, Object>{};
    for (final e in (query ?? const <String, Object?>{}).entries) {
      final v = e.value;
      if (v is Iterable) {
        final list = [
          for (final x in v)
            if (x != null && x.toString().isNotEmpty) x.toString(),
        ];
        if (list.isNotEmpty) q[e.key] = list;
      } else if (v != null && v.toString().isNotEmpty) {
        q[e.key] = v.toString();
      }
    }
    final uri = Uri.parse('$baseUrl$path');
    return q.isEmpty ? uri : uri.replace(queryParameters: q);
  }

  Map<String, String> _headers({bool json = false, String? idempotencyKey}) => {
    'Accept': 'application/json',
    if (json) 'Content-Type': 'application/json',
    if (token != null) 'Authorization': 'Bearer $token',
    'Idempotency-Key': ?idempotencyKey,
  };

  Future<Json> _send(
    String method,
    String path, {
    Map<String, Object?>? query,
    Object? body,
    String? idempotencyKey,
    Duration? wait,
  }) {
    final request = http.Request(method, _uri(path, query))
      ..headers.addAll(
        _headers(json: body != null, idempotencyKey: idempotencyKey),
      );
    if (body != null) request.body = jsonEncode(body);
    return _run(() async {
      final streamed = await _client.send(request).timeout(wait ?? timeout);
      return http.Response.fromStream(streamed);
    });
  }

  Future<Json> _run(Future<http.Response> Function() call) async {
    final http.Response res;
    try {
      res = await call();
    } on TimeoutException {
      onReachability?.call(false);
      throw ApiException(status: 0, code: 'TIMEOUT', message: networkMessage);
    } on http.ClientException {
      onReachability?.call(false);
      throw ApiException(status: 0, code: 'NETWORK', message: networkMessage);
    } on Exception catch (e) {
      // SocketException, HandshakeException... (dart:io không có trên web).
      if (e.runtimeType.toString().contains('Socket') ||
          e.runtimeType.toString().contains('Handshake')) {
        onReachability?.call(false);
        throw ApiException(status: 0, code: 'NETWORK', message: networkMessage);
      }
      rethrow;
    }
    onReachability?.call(true);

    final Json data = _decode(res);
    if (res.statusCode >= 200 && res.statusCode < 300) return data;

    if (res.statusCode == 401) onUnauthorized?.call();
    throw _error(res.statusCode, data);
  }

  Json _decode(http.Response res) {
    if (res.bodyBytes.isEmpty) return {};
    try {
      final v = jsonDecode(utf8.decode(res.bodyBytes));
      return v is Json ? v : {'data': v};
    } on FormatException {
      return {};
    }
  }

  ApiException _error(int status, Json data) {
    final errors = <String, List<String>>{
      for (final e in ((data['errors'] as Json?) ?? const {}).entries)
        e.key: (e.value as List).map((m) => m.toString()).toList(),
    };
    var message = data['message']?.toString();
    // Lỗi nhập liệu: câu của Laravel có thể kèm "(and 1 more error)", lấy câu của trường đầu.
    if (errors.isNotEmpty) message = errors.values.first.first;
    message ??= switch (status) {
      401 => 'Phiên đăng nhập đã hết. Đăng nhập lại.',
      403 => 'Tài khoản không được làm việc này.',
      404 => 'Không tìm thấy, có thể đã bị xóa.',
      429 => 'Thử quá nhiều lần. Chờ một phút rồi thử lại.',
      >= 500 => 'Máy chủ đang lỗi. Thử lại sau ít phút.',
      _ => 'Có lỗi xảy ra ($status).',
    };
    if (status >= 500) message = 'Máy chủ đang lỗi. Thử lại sau ít phút.';
    return ApiException(
      status: status,
      message: message,
      code: data['code']?.toString(),
      meta: (data['meta'] as Json?) ?? const {},
      errors: errors,
    );
  }

  /// Mã cho header `Idempotency-Key` (UUID v4).
  static String newIdempotencyKey() {
    final r = Random.secure();
    final b = List<int>.generate(16, (_) => r.nextInt(256));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    String hex(int from, int to) => b
        .sublist(from, to)
        .map((x) => x.toRadixString(16).padLeft(2, '0'))
        .join();
    return '${hex(0, 4)}-${hex(4, 6)}-${hex(6, 8)}-${hex(8, 10)}-${hex(10, 16)}';
  }
}
