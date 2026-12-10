import 'package:flutter/foundation.dart';

const _fromEnv = String.fromEnvironment('API_BASE_URL');

/// Chỉ để thử bản phát hành trong mạng nội bộ: `--dart-define=ALLOW_HTTP_API=true`.
const _allowHttp = bool.fromEnvironment('ALLOW_HTTP_API');

/// Địa chỉ API. Đổi khi chạy bằng
/// `flutter run --dart-define=API_BASE_URL=http://192.168.1.10:8000/api/v1`.
///
/// Mặc định trỏ về backend Laravel chạy trên máy phát triển (`php artisan serve`, cổng 8000):
/// máy ảo Android thấy máy Mac ở 10.0.2.2, máy ảo iOS và web thấy ở 127.0.0.1.
/// Máy thật phải dùng IP mạng LAN của máy Mac.
///
/// Bản phát hành phải có `API_BASE_URL` bắt đầu bằng `https://`, xem [apiConfigError].
String apiBaseUrl() {
  if (_fromEnv.isNotEmpty) return _fromEnv;
  final android = !kIsWeb && defaultTargetPlatform == TargetPlatform.android;
  return android
      ? 'http://10.0.2.2:8000/api/v1'
      : 'http://127.0.0.1:8000/api/v1';
}

/// Câu báo khi bản phát hành dựng sai địa chỉ máy chủ; `null` là dùng được.
///
/// Bản phát hành gửi mật khẩu và token đăng nhập, nên không được chạy trên `http://` (ai chung
/// mạng wifi cũng đọc được) và không được rơi về địa chỉ máy phát triển. `main` gọi hàm này trước
/// khi dựng app và dừng ở màn báo lỗi nếu có.
String? apiConfigError({
  String url = _fromEnv,
  bool release = kReleaseMode,
  bool allowHttp = _allowHttp,
}) {
  if (!release) return null;
  if (url.isEmpty) {
    return 'Bản phát hành chưa có địa chỉ máy chủ. '
        'Dựng lại với --dart-define=API_BASE_URL=https://.../api/v1';
  }
  final uri = Uri.tryParse(url);
  if (uri == null || uri.host.isEmpty) {
    return 'Địa chỉ máy chủ không đọc được: $url';
  }
  if (uri.scheme != 'https' && !allowHttp) {
    return 'Bản phát hành chỉ kết nối máy chủ qua https. Địa chỉ đang dựng: $url';
  }
  return null;
}

/// [url] cùng máy chủ với API ([baseUrl]): cùng giao thức, tên máy và cổng.
///
/// Token đăng nhập chỉ được gửi kèm lệnh tới đúng máy chủ đó. Đường dẫn ảnh do máy chủ trả về;
/// nếu nó trỏ đi nơi khác thì tải không kèm token.
bool isApiOrigin(String url, String baseUrl) {
  final a = Uri.tryParse(url);
  final b = Uri.tryParse(baseUrl);
  if (a == null || b == null || a.host.isEmpty) return false;
  return a.scheme == b.scheme && a.host == b.host && a.port == b.port;
}
