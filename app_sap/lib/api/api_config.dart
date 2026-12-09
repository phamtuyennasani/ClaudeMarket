import 'package:flutter/foundation.dart';

/// Địa chỉ API. Đổi khi chạy bằng
/// `flutter run --dart-define=API_BASE_URL=http://192.168.1.10:8000/api/v1`.
///
/// Mặc định trỏ về backend Laravel chạy trên máy phát triển (`php artisan serve`, cổng 8000):
/// máy ảo Android thấy máy Mac ở 10.0.2.2, máy ảo iOS và web thấy ở 127.0.0.1.
/// Máy thật phải dùng IP mạng LAN của máy Mac.
String apiBaseUrl() {
  const fromEnv = String.fromEnvironment('API_BASE_URL');
  if (fromEnv.isNotEmpty) return fromEnv;
  final android = !kIsWeb && defaultTargetPlatform == TargetPlatform.android;
  return android
      ? 'http://10.0.2.2:8000/api/v1'
      : 'http://127.0.0.1:8000/api/v1';
}
