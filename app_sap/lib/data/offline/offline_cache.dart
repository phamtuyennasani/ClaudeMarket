import 'dart:async';
import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/json.dart';
import '../session.dart';
import 'local_store.dart';

/// Một bản giữ trên máy: kết quả của máy chủ và giờ máy lúc tải.
typedef CachedPage = ({Json value, DateTime at});

/// Bản sao các trang người bán đã xem lúc còn mạng (đơn trong ca, chi tiết đơn, sổ nợ), để
/// mất mạng vẫn xem lại được. Chỉ để xem: số trong đó là số của lúc tải ([CachedPage.at]).
///
/// - Giữ theo tài khoản: người khác đăng nhập thì không đọc được bản của người trước, và lần
///   ghi đầu tiên của họ xóa các bản đó.
/// - Mỗi bản một khóa riêng của [LocalStore] (đã mã hóa), kèm một bảng kê; quá [maxEntries]
///   bản thì bỏ bản cũ nhất.
/// - Hỏng hay không ghi được thì bỏ qua: đây chỉ là bản xem lại, không phải dữ liệu phải gửi.
final offlineCacheProvider = Provider<OfflineCache>(OfflineCache.new);

class OfflineCache {
  OfflineCache(this._ref);

  static const indexKey = 'offline.cache.v1';
  static const entryPrefix = 'offline.cache.v1.';
  static const maxEntries = 40;

  /// Đơn của ca đang mở, trang đầu (`GET /sales` không lọc).
  static const shiftSales = 'sales.shift';

  /// Chi tiết một đơn (`GET /sales/{id}`).
  static String sale(int id) => 'sale.$id';

  /// Sổ nợ một khách, trang đầu (`GET /customers/{id}`).
  static String ledger(int customerId) => 'ledger.$customerId';

  final Ref _ref;

  /// Bảng kê đã đọc từ máy: khóa và giờ tải. `null` khi chưa đọc.
  Map<String, DateTime>? _index;
  int? _owner;

  /// Các lệnh chạy lần lượt, để hai lần ghi không đè bảng kê của nhau.
  Future<void> _tail = Future.value();

  LocalStore get _store => _ref.read(localStoreProvider);
  int? get _user => _ref.read(sessionProvider).userId;

  Future<T> _inTurn<T>(Future<T> Function() body) {
    final result = _tail.then((_) => body());
    _tail = result.then<void>((_) {}, onError: (Object _) {});
    return result;
  }

  /// Máy chưa đọc được bảng kê (kho bảo mật lỗi): ném lỗi, lần gọi sau đọc lại. Không coi là
  /// bảng kê rỗng, kẻo mọi bản đã giữ thành không có cho tới khi tắt app, và lần ghi sau đè
  /// mất bảng kê cũ. Bảng kê đọc được mà hỏng thì bắt đầu lại từ rỗng.
  Future<void> _load() async {
    if (_index != null) return;
    final raw = await _store.read(indexKey);
    final index = <String, DateTime>{};
    int? owner;
    try {
      if (raw != null) {
        final j = jsonDecode(raw) as Json;
        owner = j.integerOrNull('user_id');
        for (final e in j.obj('entries').entries) {
          index[e.key] = DateTime.parse(e.value as String);
        }
      }
    } on Object {
      index.clear();
      owner = null;
    }
    _index = index;
    _owner = owner;
  }

  Future<void> _saveIndex() => _store.write(
    indexKey,
    jsonEncode({
      'user_id': _owner,
      'entries': {
        for (final e in _index!.entries) e.key: e.value.toIso8601String(),
      },
    }),
  );

  /// Giữ [value] (kết quả vừa tải của máy chủ) dưới [key]. Không ném lỗi.
  Future<void> put(String key, Json value) => _inTurn(() async {
    final user = _user;
    if (user == null) return;
    try {
      await _load();
      final index = _index!;
      if (_owner != user) {
        for (final old in index.keys.toList()) {
          await _store.write('$entryPrefix$old', null);
        }
        index.clear();
        _owner = user;
      }
      await _store.write('$entryPrefix$key', jsonEncode(value));
      index[key] = DateTime.now();
      while (index.length > maxEntries) {
        final oldest = index.entries
            .reduce((a, b) => a.value.isBefore(b.value) ? a : b)
            .key;
        index.remove(oldest);
        await _store.write('$entryPrefix$oldest', null);
      }
      await _saveIndex();
    } on Object {
      // Không giữ được bản xem lại: bỏ qua, lần tải sau giữ lại.
      _index = null;
    }
  });

  /// Bỏ bản đã giữ dưới [key] (bản đó đã cũ: đơn vừa sửa, vừa có trả hàng). Không ném lỗi.
  Future<void> remove(String key) => _inTurn(() async {
    try {
      await _load();
      if (_index!.remove(key) == null) return;
      await _store.write('$entryPrefix$key', null);
      await _saveIndex();
    } on Object {
      _index = null;
    }
  });

  /// Bản đã giữ dưới [key] của tài khoản đang dùng; `null` khi chưa có hoặc không đọc được.
  Future<CachedPage?> get(String key) => _inTurn(() async {
    final user = _user;
    if (user == null) return null;
    try {
      await _load();
      final at = _owner == user ? _index![key] : null;
      if (at == null) return null;
      final raw = await _store.read('$entryPrefix$key');
      if (raw == null) return null;
      return (value: jsonDecode(raw) as Json, at: at);
    } on Object {
      return null;
    }
  });
}
