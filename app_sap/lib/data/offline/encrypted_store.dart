import 'dart:convert';
import 'dart:math';
import 'dart:typed_data';

import 'package:cryptography/cryptography.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'local_store.dart';

/// Nơi cất khóa mã hóa dữ liệu trên máy ([EncryptedLocalStore]). Khóa là chuỗi base64 của 32 byte.
///
/// Khóa là của máy, không của tài khoản: đăng xuất không xóa, vì hàng chờ gửi của người vừa
/// đăng xuất vẫn nằm lại trên máy và phải đọc được khi họ đăng nhập lại.
abstract class DataKeyStore {
  /// Khóa đang cất, `null` khi máy chưa có. Kho của máy lỗi thì ném lỗi.
  Future<String?> read();

  Future<void> write(String value);
}

/// Kho bảo mật của máy (Keychain trên iOS, Keystore trên Android), cùng chỗ với token.
class SecureDataKeyStore implements DataKeyStore {
  static const _key = 'offline_data_key';
  final _storage = const FlutterSecureStorage();

  @override
  Future<String?> read() => _storage.read(key: _key);

  @override
  Future<void> write(String value) => _storage.write(key: _key, value: value);
}

/// Chỉ giữ trong bộ nhớ: dùng trong bài thử.
class MemoryDataKeyStore implements DataKeyStore {
  String? value;

  /// Giả kho bảo mật của máy lỗi lúc đọc hoặc lúc ghi.
  bool failReads = false;
  bool failWrites = false;

  /// Giả kho báo ghi xong nhưng không giữ được khóa.
  bool dropWrites = false;

  @override
  Future<String?> read() async {
    if (failReads) throw StateError('Không đọc được kho bảo mật');
    return value;
  }

  @override
  Future<void> write(String value) async {
    if (failWrites) throw StateError('Không ghi được kho bảo mật');
    if (!dropWrites) this.value = value;
  }
}

/// [LocalStore] có mã hóa: mỗi giá trị được mã hóa bằng AES-256-GCM trước khi xuống bộ nhớ
/// máy, khóa cất trong kho bảo mật ([DataKeyStore]). Người lấy được tệp dữ liệu của app (máy
/// đã root, bản sao lưu, máy tính nối cáp) không đọc được đơn bán, tên khách và công nợ.
///
/// Bản lưu trên máy có dạng `enc1:` + base64(số dùng một lần 12 byte, bản mã, mã xác thực
/// 16 byte). Tên khóa của [LocalStore] được xác thực kèm (AAD), nên không đem bản mã của khóa
/// này đặt vào khóa khác được.
///
/// Các trường hợp không đọc được:
/// - Kho bảo mật lỗi lúc đọc khóa: [read] ném lỗi, như máy chưa đọc được bộ nhớ. Nơi gọi thử
///   lại sau và không ghi đè (xem `OutboxNotifier`).
/// - Máy không còn khóa, khóa không khớp hoặc bản lưu bị sửa: [read] trả nguyên văn bản mã.
///   Đó không phải JSON nên nơi gọi coi là bản lưu hỏng: hàng chờ chép nó sang khóa riêng rồi
///   mới ghi tiếp, bản chụp thì chờ lần tải sau.
/// - Kho bảo mật không cất được khóa mới: [write] ném lỗi, không ghi bản chưa mã hóa.
class EncryptedLocalStore implements LocalStore {
  EncryptedLocalStore(this._inner, this._keys);

  /// Đầu của mọi bản lưu đã mã hóa. JSON không bao giờ bắt đầu như vậy, nên bản lưu của app
  /// đời trước (chưa mã hóa) phân biệt được.
  static const prefix = 'enc1:';

  static const _nonceLength = 12;
  static const _macLength = 16;
  static const _keyLength = 32;

  final LocalStore _inner;
  final DataKeyStore _keys;
  final _algorithm = AesGcm.with256bits(nonceLength: _nonceLength);

  /// Khóa đang cất trong kho (hoàn thành với `null` khi máy chưa có khóa). Giữ lại để mỗi lần
  /// đọc ghi không phải hỏi kho bảo mật.
  Future<SecretKey?>? _stored;

  /// Đang tạo khóa mới. Hai lần ghi cùng lúc phải dùng chung một khóa: mỗi bên tự tạo thì
  /// khóa cất sau đè khóa cất trước, bản ghi của bên kia không còn giải được.
  Future<SecretKey>? _creating;

  /// Lệnh đang chạy trên từng khóa của kho. Đọc và ghi cùng một khóa chạy lần lượt: lần đọc
  /// gặp bản chưa mã hóa sẽ ghi lại bản đó, không được chen vào giữa mà đè lên một lần ghi mới hơn.
  final _queues = <String, Future<void>>{};

  Future<T> _inTurn<T>(String key, Future<T> Function() body) {
    final result = (_queues[key] ?? Future<void>.value()).then((_) => body());
    final tail = result.then<void>((_) {}, onError: (Object _) {});
    _queues[key] = tail;
    tail.whenComplete(() {
      if (identical(_queues[key], tail)) _queues.remove(key);
    });
    return result;
  }

  @override
  Future<String?> read(String key) => _inTurn(key, () => _read(key));

  @override
  Future<void> write(String key, String? value) =>
      _inTurn(key, () => _write(key, value));

  Future<String?> _read(String key) async {
    final raw = await _inner.read(key);
    if (raw == null) return null;
    if (!raw.startsWith(prefix)) {
      // Bản lưu của app đời trước: trả như cũ và mã hóa lại ngay. Chưa mã hóa được thì lần
      // ghi sau làm.
      try {
        await _write(key, raw);
      } on Object {
        // Giữ bản đang có.
      }
      return raw;
    }
    final secret = await _storedKey();
    if (secret == null) return raw;
    try {
      final box = SecretBox.fromConcatenation(
        base64.decode(raw.substring(prefix.length)),
        nonceLength: _nonceLength,
        macLength: _macLength,
        copy: false,
      );
      final clear = await _algorithm.decrypt(
        box,
        secretKey: secret,
        aad: utf8.encode(key),
      );
      return utf8.decode(clear);
    } on Object {
      return raw;
    }
  }

  Future<void> _write(String key, String? value) async {
    if (value == null) return _inner.write(key, null);
    // Bản mã không giải được mà nơi gọi chép sang khóa khác để giữ lại: ghi nguyên văn.
    if (value.startsWith(prefix)) return _inner.write(key, value);
    final secret = await _keyForWrite();
    final box = await _algorithm.encrypt(
      utf8.encode(value),
      secretKey: secret,
      aad: utf8.encode(key),
    );
    await _inner.write(key, '$prefix${base64.encode(box.concatenation())}');
  }

  Future<SecretKey?> _storedKey() {
    final running = _stored;
    if (running != null) return running;
    final future = _readKey();
    _stored = future;
    // Kho lỗi thì lần sau hỏi lại, không giữ lỗi.
    future.then<void>(
      (_) {},
      onError: (Object _) {
        if (identical(_stored, future)) _stored = null;
      },
    );
    return future;
  }

  Future<SecretKey?> _readKey() async {
    final saved = await _keys.read();
    if (saved == null) return null;
    final List<int> bytes;
    try {
      bytes = base64.decode(saved);
    } on FormatException {
      return null;
    }
    return bytes.length == _keyLength ? SecretKey(bytes) : null;
  }

  Future<SecretKey> _keyForWrite() async {
    final creating = _creating;
    if (creating != null) return creating;
    final stored = await _storedKey();
    if (stored != null) return stored;
    return _creating ??= _createKey().whenComplete(() => _creating = null);
  }

  /// Tạo khóa, cất vào kho rồi đọc lại cho chắc đã cất được, xong mới dùng. Không bao giờ mã
  /// hóa bằng một khóa chưa nằm trong kho.
  Future<SecretKey> _createKey() async {
    final random = Random.secure();
    final bytes = Uint8List.fromList([
      for (var i = 0; i < _keyLength; i++) random.nextInt(256),
    ]);
    final encoded = base64.encode(bytes);
    await _keys.write(encoded);
    if (await _keys.read() != encoded) {
      throw StateError('Kho bảo mật của máy không giữ được khóa mã hóa');
    }
    final secret = SecretKey(bytes);
    _stored = Future.value(secret);
    return secret;
  }
}

/// Kho cất khóa mã hóa; bài thử thay bằng [MemoryDataKeyStore].
final dataKeyStoreProvider = Provider<DataKeyStore>(
  (ref) => SecureDataKeyStore(),
);
