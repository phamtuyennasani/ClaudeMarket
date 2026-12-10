import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'encrypted_store.dart';

/// Nơi giữ dữ liệu để app làm việc khi mất mạng: hàng chờ gửi ([outboxProvider]) và bản chụp
/// sản phẩm, lô, khách ([offlineSnapshotProvider]). Mỗi khóa một chuỗi JSON.
///
/// Không có token hay mật khẩu, nhưng có đơn bán, tên khách và công nợ của sạp, nên app bọc
/// kho này trong [EncryptedLocalStore]: dữ liệu xuống máy đã mã hóa, khóa nằm ở kho bảo mật.
/// Bản chụp bị xóa khi phiên kết thúc (đăng xuất, phiên hết hạn); hàng chờ gửi thì giữ.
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

  /// Giả máy chưa đọc được bộ nhớ (kho của máy lỗi lúc mở app).
  bool failReads = false;

  @override
  Future<String?> read(String key) async {
    if (failReads) throw StateError('Không đọc được bộ nhớ máy');
    return data[key];
  }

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

/// Khóa của bản chụp sản phẩm, lô, khách ([offlineSnapshotProvider]) trong [LocalStore].
const offlineSnapshotKey = 'offline.snapshot.v1';

/// Kho trên máy của app: bộ nhớ riêng của app, mã hóa bằng khóa ở kho bảo mật của máy.
/// Bài thử thay bằng [MemoryLocalStore] (không mã hóa, để bài thử đọc thẳng được bản lưu).
final localStoreProvider = Provider<LocalStore>(
  (ref) =>
      EncryptedLocalStore(PrefsLocalStore(), ref.watch(dataKeyStoreProvider)),
);
