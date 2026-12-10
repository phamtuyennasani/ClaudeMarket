import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Nơi giữ token đăng nhập và bản `GET /me` gần nhất (để mở app khi mất mạng), cùng vài cài
/// đặt của máy (vân tay, giao diện sáng hay tối).
///
/// Token được giữ khi người dùng tích "Ghi nhớ đăng nhập" ([readRemember] là true),
/// hoặc khi đã bật vân tay: lúc đó app chỉ dùng lại token sau khi máy xác nhận vân tay.
abstract class TokenStore {
  Future<String?> readToken();

  /// Kho đang giữ một token, mà không lấy nó ra. Phiên đang khóa bằng vân tay dùng cái này:
  /// token chỉ được đọc sau khi máy xác nhận đúng người.
  Future<bool> hasToken();
  Future<String?> readMe();

  /// Lúc đăng nhập có tích "Ghi nhớ đăng nhập" không. Bản lưu cũ không có thì coi là có.
  Future<bool> readRemember();

  Future<void> save({
    required String token,
    required String meJson,
    required bool remember,
  });
  Future<void> saveMe(String meJson);

  /// Xóa token, bản `GET /me` và cờ ghi nhớ; giữ cài đặt vân tay của máy.
  Future<void> clear();

  /// Số điện thoại (chỉ chữ số) của tài khoản đã bật vân tay hoặc khuôn mặt trên máy này.
  /// Là cài đặt của máy nên đăng xuất không xóa.
  Future<String?> readBiometricPhone();

  /// Ghi `null` là tắt.
  Future<void> writeBiometricPhone(String? phone);

  /// Giao diện người dùng chọn ở màn Tài khoản: `light`, `dark` hoặc `system`. Là cài đặt của
  /// máy nên đăng xuất không xóa.
  Future<String?> readAppearance();
  Future<void> writeAppearance(String value);
}

/// Kho bảo mật của máy (Keychain trên iOS, Keystore trên Android).
class SecureTokenStore implements TokenStore {
  static const _token = 'auth_token';
  static const _me = 'auth_me';
  static const _remember = 'auth_remember';
  static const _biometric = 'biometric_phone';
  static const _appearance = 'appearance';
  final _storage = const FlutterSecureStorage();

  @override
  Future<String?> readToken() => _storage.read(key: _token);

  @override
  Future<bool> hasToken() => _storage.containsKey(key: _token);

  @override
  Future<String?> readMe() => _storage.read(key: _me);

  @override
  Future<bool> readRemember() async =>
      await _storage.read(key: _remember) != '0';

  @override
  Future<void> save({
    required String token,
    required String meJson,
    required bool remember,
  }) async {
    await _storage.write(key: _token, value: token);
    await _storage.write(key: _me, value: meJson);
    await _storage.write(key: _remember, value: remember ? '1' : '0');
  }

  @override
  Future<void> saveMe(String meJson) => _storage.write(key: _me, value: meJson);

  @override
  Future<void> clear() async {
    await _storage.delete(key: _token);
    await _storage.delete(key: _me);
    await _storage.delete(key: _remember);
  }

  @override
  Future<String?> readBiometricPhone() => _storage.read(key: _biometric);

  @override
  Future<void> writeBiometricPhone(String? phone) => phone == null
      ? _storage.delete(key: _biometric)
      : _storage.write(key: _biometric, value: phone);

  @override
  Future<String?> readAppearance() => _storage.read(key: _appearance);

  @override
  Future<void> writeAppearance(String value) =>
      _storage.write(key: _appearance, value: value);
}

/// Chỉ giữ trong bộ nhớ: dùng trong bài thử.
class MemoryTokenStore implements TokenStore {
  String? token;
  String? me;
  bool remember = true;
  String? biometricPhone;
  String? appearance;

  @override
  Future<String?> readToken() async {
    tokenReads++;
    return token;
  }

  /// Số lần token được lấy ra khỏi kho, để bài thử kiểm phiên khóa không đọc token sớm.
  int tokenReads = 0;

  @override
  Future<bool> hasToken() async => token != null;

  @override
  Future<String?> readMe() async => me;

  @override
  Future<bool> readRemember() async => remember;

  @override
  Future<void> save({
    required String token,
    required String meJson,
    required bool remember,
  }) async {
    this.token = token;
    me = meJson;
    this.remember = remember;
  }

  @override
  Future<void> saveMe(String meJson) async => me = meJson;

  @override
  Future<void> clear() async {
    token = null;
    me = null;
    remember = true;
  }

  @override
  Future<String?> readBiometricPhone() async => biometricPhone;

  @override
  Future<void> writeBiometricPhone(String? phone) async =>
      biometricPhone = phone;

  @override
  Future<String?> readAppearance() async => appearance;

  @override
  Future<void> writeAppearance(String value) async => appearance = value;
}
