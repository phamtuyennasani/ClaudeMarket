import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Nơi giữ token đăng nhập và bản `GET /me` gần nhất (để mở app khi mất mạng).
abstract class TokenStore {
  Future<String?> readToken();
  Future<String?> readMe();
  Future<void> save({required String token, required String meJson});
  Future<void> saveMe(String meJson);

  /// Xóa token và bản `GET /me`; giữ cài đặt vân tay của máy.
  Future<void> clear();

  /// Số điện thoại (chỉ chữ số) của tài khoản đã bật vân tay hoặc khuôn mặt trên máy này.
  /// Là cài đặt của máy nên đăng xuất không xóa.
  Future<String?> readBiometricPhone();

  /// Ghi `null` là tắt.
  Future<void> writeBiometricPhone(String? phone);
}

/// Kho bảo mật của máy (Keychain trên iOS, Keystore trên Android).
class SecureTokenStore implements TokenStore {
  static const _token = 'auth_token';
  static const _me = 'auth_me';
  static const _biometric = 'biometric_phone';
  final _storage = const FlutterSecureStorage();

  @override
  Future<String?> readToken() => _storage.read(key: _token);

  @override
  Future<String?> readMe() => _storage.read(key: _me);

  @override
  Future<void> save({required String token, required String meJson}) async {
    await _storage.write(key: _token, value: token);
    await _storage.write(key: _me, value: meJson);
  }

  @override
  Future<void> saveMe(String meJson) => _storage.write(key: _me, value: meJson);

  @override
  Future<void> clear() async {
    await _storage.delete(key: _token);
    await _storage.delete(key: _me);
  }

  @override
  Future<String?> readBiometricPhone() => _storage.read(key: _biometric);

  @override
  Future<void> writeBiometricPhone(String? phone) => phone == null
      ? _storage.delete(key: _biometric)
      : _storage.write(key: _biometric, value: phone);
}

/// Chỉ giữ trong bộ nhớ: dùng khi không tích "Ghi nhớ đăng nhập" và trong bài thử.
class MemoryTokenStore implements TokenStore {
  String? token;
  String? me;
  String? biometricPhone;

  @override
  Future<String?> readToken() async => token;

  @override
  Future<String?> readMe() async => me;

  @override
  Future<void> save({required String token, required String meJson}) async {
    this.token = token;
    me = meJson;
  }

  @override
  Future<void> saveMe(String meJson) async => me = meJson;

  @override
  Future<void> clear() async {
    token = null;
    me = null;
  }

  @override
  Future<String?> readBiometricPhone() async => biometricPhone;

  @override
  Future<void> writeBiometricPhone(String? phone) async =>
      biometricPhone = phone;
}
