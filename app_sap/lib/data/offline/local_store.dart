import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Nơi giữ dữ liệu để app làm việc khi mất mạng: hàng chờ gửi ([outboxProvider]) và bản chụp
/// sản phẩm, lô, khách ([offlineSnapshotProvider]). Mỗi khóa một chuỗi JSON.
///
/// Không phải kho bảo mật: chỉ có số liệu bán hàng của sạp, không có token hay mật khẩu.
abstract class LocalStore {
  Future<String?> read(String key);

  /// Ghi [value] vào [key]; `null` là xóa.
  Future<void> write(String key, String? value);
}

/// Bộ nhớ riêng của app trên máy (SharedPreferences trên iOS, Android; localStorage trên web).
class PrefsLocalStore implements LocalStore {
  final _prefs = SharedPreferencesAsync();

  @override
  Future<String?> read(String key) => _prefs.getString(key);

  @override
  Future<void> write(String key, String? value) =>
      value == null ? _prefs.remove(key) : _prefs.setString(key, value);
}

/// Chỉ giữ trong bộ nhớ: dùng trong bài thử.
class MemoryLocalStore implements LocalStore {
  final data = <String, String>{};

  /// Giả máy không ghi được (bộ nhớ đầy, trình duyệt chặn).
  bool failWrites = false;

  @override
  Future<String?> read(String key) async => data[key];

  @override
  Future<void> write(String key, String? value) async {
    if (failWrites) throw StateError('Không ghi được bộ nhớ máy');
    if (value == null) {
      data.remove(key);
    } else {
      data[key] = value;
    }
  }
}

/// Kho trên máy của app; bài thử thay bằng [MemoryLocalStore].
final localStoreProvider = Provider<LocalStore>((ref) => PrefsLocalStore());
