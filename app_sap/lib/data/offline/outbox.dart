import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../session.dart';
import 'local_store.dart';

/// Loại giao dịch trong hàng chờ gửi.
enum OutboxKind { sale, collection }

/// Lỗi khi mất mạng mà máy không ghi được giao dịch xuống bộ nhớ: giao dịch chưa lưu ở đâu cả.
/// Không phải lỗi của máy chủ; [ApiException.status] 400 chỉ để màn hiện câu báo như lỗi khác.
ApiException deviceStorageFailed() => ApiException(
  status: 400,
  code: 'DEVICE_STORAGE_FAILED',
  message:
      'Máy không lưu được giao dịch để gửi sau nên chưa ghi gì. '
      'Có mạng lại thì lưu, hoặc giải phóng bộ nhớ máy.',
);

/// - [pending]: chờ gửi (mất mạng, hoặc đang xếp sau giao dịch khác).
/// - [failed]: máy chủ không nhận (lô đã hết, nợ đã đổi...): người bán phải xem lại.
/// - [sent]: đã gửi xong; giữ một ngày để hiện "Đã gửi" và để tính tồn, nợ trên máy cho tới
///   khi bản chụp mới về ([offlineViewProvider]).
enum OutboxStatus { pending, failed, sent }

/// Một đơn bán hoặc lần thu nợ ghi trên máy, chờ gửi lên máy chủ.
///
/// [id] là mã `Idempotency-Key` của lệnh: gửi lại bao nhiêu lần máy chủ cũng chỉ ghi một lần.
/// [body] giữ nguyên từ lúc tạo (máy chủ so nội dung theo mã), muốn sửa thì tạo giao dịch mới.
@immutable
class OutboxOp {
  const OutboxOp({
    required this.id,
    required this.kind,
    required this.userId,
    required this.stallId,
    required this.createdAt,
    required this.path,
    required this.body,
    required this.info,
    this.lotMilli = const {},
    this.debtDelta = const {},
    this.status = OutboxStatus.pending,
    this.attempts = 0,
    this.errorCode,
    this.errorMessage,
    this.errorMeta = const {},
    this.sentAt,
    this.serverRef,
    this.serverCode,
  });

  factory OutboxOp.fromJson(Json j) => OutboxOp(
    id: j.str('id'),
    kind: OutboxKind.values.byName(j.str('kind')),
    userId: j.integer('user_id'),
    stallId: j.integerOrNull('stall_id'),
    createdAt: DateTime.parse(j.str('created_at')),
    path: j.str('path'),
    body: j.obj('body'),
    info: j.obj('info'),
    lotMilli: _intMap(j['lot_milli']),
    debtDelta: _intMap(j['debt_delta']),
    status: OutboxStatus.values.byName(j.str('status')),
    attempts: j.integerOrNull('attempts') ?? 0,
    errorCode: j.strOrNull('error_code'),
    errorMessage: j.strOrNull('error_message'),
    errorMeta: j.objOrNull('error_meta') ?? const {},
    sentAt: switch (j.strOrNull('sent_at')) {
      final s? => DateTime.parse(s),
      null => null,
    },
    serverRef: j.integerOrNull('server_ref'),
    serverCode: j.strOrNull('server_code'),
  );

  final String id;
  final OutboxKind kind;

  /// Tài khoản đã tạo giao dịch: chỉ gửi bằng phiên của đúng người đó.
  final int userId;
  final int? stallId;

  /// Giờ máy lúc người bán bấm lưu.
  final DateTime createdAt;

  /// `/sales` hoặc `/customers/{id}/collections`.
  final String path;
  final Json body;

  /// Để hiện ở màn Chờ gửi và mở lại đơn: khách, các dòng, số tiền (xem `offline_ops.dart`).
  final Json info;

  /// Lượng đơn vị gốc (phần nghìn) đã bán theo lô, để trừ tồn trên máy.
  final Map<int, int> lotMilli;

  /// Nợ của khách đổi bao nhiêu (đồng, dương là nợ thêm), để tính nợ trên máy.
  final Map<int, int> debtDelta;

  final OutboxStatus status;

  /// Số lần đã gửi mà chưa xong (mất mạng, máy chủ lỗi).
  final int attempts;

  /// Lỗi lần gửi gần nhất: máy chủ từ chối ([OutboxStatus.failed]) hoặc mất mạng.
  final String? errorCode;
  final String? errorMessage;
  final Json errorMeta;

  /// Giờ máy lúc máy chủ nhận xong.
  final DateTime? sentAt;

  /// Mã đơn hoặc lần thu trên máy chủ (`data.id`) và mã đơn (`DB-A1-...`) khi đã gửi.
  final int? serverRef;
  final String? serverCode;

  bool get isSale => kind == OutboxKind.sale;
  bool get isOpen => status != OutboxStatus.sent;

  /// Lưu lúc đã biết mất mạng: [body] có `offline_at`.
  bool get queuedOffline => body.containsKey('offline_at');

  /// Số tiền chính: tổng đơn hoặc số tiền thu.
  int get amount => info.integerOrNull('amount') ?? 0;
  String get customerName => info.strOrNull('customer_name') ?? 'Khách lẻ';

  OutboxOp copyWith({
    OutboxStatus? status,
    int? attempts,
    ValueGetter<String?>? errorCode,
    ValueGetter<String?>? errorMessage,
    Json? errorMeta,
    DateTime? sentAt,
    int? serverRef,
    String? serverCode,
  }) => OutboxOp(
    id: id,
    kind: kind,
    userId: userId,
    stallId: stallId,
    createdAt: createdAt,
    path: path,
    body: body,
    info: info,
    lotMilli: lotMilli,
    debtDelta: debtDelta,
    status: status ?? this.status,
    attempts: attempts ?? this.attempts,
    errorCode: errorCode == null ? this.errorCode : errorCode(),
    errorMessage: errorMessage == null ? this.errorMessage : errorMessage(),
    errorMeta: errorMeta ?? this.errorMeta,
    sentAt: sentAt ?? this.sentAt,
    serverRef: serverRef ?? this.serverRef,
    serverCode: serverCode ?? this.serverCode,
  );

  Json toJson() => {
    'id': id,
    'kind': kind.name,
    'user_id': userId,
    'stall_id': stallId,
    'created_at': createdAt.toIso8601String(),
    'path': path,
    'body': body,
    'info': info,
    'lot_milli': {for (final e in lotMilli.entries) '${e.key}': e.value},
    'debt_delta': {for (final e in debtDelta.entries) '${e.key}': e.value},
    'status': status.name,
    'attempts': attempts,
    'error_code': errorCode,
    'error_message': errorMessage,
    'error_meta': errorMeta,
    'sent_at': sentAt?.toIso8601String(),
    'server_ref': serverRef,
    'server_code': serverCode,
  };

  static Map<int, int> _intMap(Object? v) => {
    for (final e in ((v as Map<String, dynamic>?) ?? const {}).entries)
      int.parse(e.key): (e.value as num).toInt(),
  };
}

/// Hàng chờ gửi của tài khoản đang đăng nhập, cũ trước. Giữ trên máy ([LocalStore]) nên tắt
/// app, hết pin vẫn còn; đổi tài khoản thì hiện hàng của người kia, không xóa của ai.
///
/// Chỉ giữ và ghi. Gửi lên máy chủ là việc của [syncProvider].
final outboxProvider = NotifierProvider<OutboxNotifier, List<OutboxOp>>(
  OutboxNotifier.new,
);

class OutboxNotifier extends Notifier<List<OutboxOp>> {
  static const storeKey = 'offline.outbox.v1';

  /// Giao dịch đã gửi giữ lại bao lâu.
  static const keepSent = Duration(hours: 24);

  /// Mọi giao dịch trên máy, của mọi tài khoản.
  List<OutboxOp> _all = const [];
  int? _userId;
  late Future<void> _ready;

  LocalStore get _store => ref.read(localStoreProvider);

  @override
  List<OutboxOp> build() {
    _userId = ref.watch(sessionProvider.select((s) => s.userId));
    _ready = _load();
    return const [];
  }

  /// Đọc xong hàng chờ trên máy (mở app).
  Future<void> get ready => _ready;

  Future<void> _load() async {
    try {
      final raw = await _store.read(storeKey);
      if (raw != null) {
        _all = [
          for (final j in (jsonDecode(raw) as List).cast<Json>())
            OutboxOp.fromJson(j),
        ];
      }
    } on Object {
      // Bản lưu hỏng: không đọc được thì thôi, không ghi đè cho tới lần ghi sau.
    }
    _prune();
    _publish();
  }

  void _publish() {
    if (!ref.mounted) return;
    state = List.unmodifiable(_all.where((o) => o.userId == _userId));
  }

  Future<void> _save() async {
    _publish();
    await _store.write(
      storeKey,
      jsonEncode([for (final o in _all) o.toJson()]),
    );
  }

  /// Bỏ giao dịch đã gửi quá [keepSent].
  void _prune() {
    final cutoff = DateTime.now().subtract(keepSent);
    _all = [
      for (final o in _all)
        if (o.isOpen || (o.sentAt?.isAfter(cutoff) ?? false)) o,
    ];
  }

  /// Giao dịch chờ gửi đầu tiên của tài khoản đang dùng.
  OutboxOp? nextPending() =>
      state.where((o) => o.status == OutboxStatus.pending).firstOrNull;

  OutboxOp? byId(String id) => _all.where((o) => o.id == id).firstOrNull;

  /// Ghi không được xuống máy (bộ nhớ đầy, trình duyệt chặn) thì bỏ [op] khỏi hàng chờ và ném
  /// lại lỗi: không để giao dịch chỉ nằm trong bộ nhớ, người bán bấm lưu lại sẽ thành hai đơn.
  Future<void> add(OutboxOp op) async {
    await _ready;
    final before = _all;
    _all = [..._all, op];
    try {
      await _save();
    } on Object {
      _all = before;
      _publish();
      rethrow;
    }
  }

  Future<void> _update(String id, OutboxOp Function(OutboxOp) change) async {
    await _ready;
    _all = [for (final o in _all) o.id == id ? change(o) : o];
    await _save();
  }

  /// Gửi chưa được (mất mạng, máy chủ lỗi): vẫn chờ, ghi lại lần thử.
  Future<void> noteAttempt(String id, ApiException e) => _update(
    id,
    (o) => o.copyWith(
      attempts: o.attempts + 1,
      errorCode: () => e.code,
      errorMessage: () => e.message,
    ),
  );

  /// Máy chủ không nhận: chờ người bán xem lại.
  Future<void> markFailed(String id, ApiException e) => _update(
    id,
    (o) => o.copyWith(
      status: OutboxStatus.failed,
      attempts: o.attempts + 1,
      errorCode: () => e.code,
      errorMessage: () => e.message,
      errorMeta: e.meta,
    ),
  );

  /// Máy chủ đã nhận. [data] là `data` của kết quả (đơn hoặc lần thu); `null` khi chỉ biết
  /// một lần gửi trước đã lưu được (`IDEMPOTENCY_KEY_REUSED`).
  Future<void> markSent(String id, Json? data) => _update(
    id,
    (o) => o.copyWith(
      status: OutboxStatus.sent,
      sentAt: DateTime.now(),
      errorCode: () => null,
      errorMessage: () => null,
      errorMeta: const {},
      serverRef: data?.integerOrNull('id'),
      serverCode: data?.strOrNull('code'),
    ),
  );

  /// Gửi lại giao dịch máy chủ đã từ chối, giữ nguyên nội dung.
  Future<void> requeue(String id) => _update(
    id,
    (o) => o.copyWith(
      status: OutboxStatus.pending,
      errorCode: () => null,
      errorMessage: () => null,
      errorMeta: const {},
    ),
  );

  /// Thay giao dịch [id] bằng [next] (nội dung mới, mã mới), ở đúng chỗ của nó trong hàng.
  Future<void> replace(String id, OutboxOp next) async {
    await _ready;
    _all = [for (final o in _all) o.id == id ? next : o];
    await _save();
  }

  /// Bỏ khỏi máy: người bán mở lại đơn để sửa, hoặc bỏ hẳn giao dịch.
  Future<void> remove(String id) async {
    await _ready;
    _all = [
      for (final o in _all)
        if (o.id != id) o,
    ];
    await _save();
  }

  /// Bỏ các giao dịch đã gửi xong khỏi danh sách "Đã gửi".
  Future<void> clearSent() async {
    await _ready;
    _all = [
      for (final o in _all)
        if (o.isOpen || o.userId != _userId) o,
    ];
    await _save();
  }
}

/// Số giao dịch chưa gửi xong của tài khoản đang dùng: (chờ gửi, cần xem lại).
final outboxCountsProvider = Provider<({int pending, int failed})>((ref) {
  final ops = ref.watch(outboxProvider);
  var pending = 0;
  var failed = 0;
  for (final o in ops) {
    if (o.status == OutboxStatus.pending) pending++;
    if (o.status == OutboxStatus.failed) failed++;
  }
  return (pending: pending, failed: failed);
});

/// Mã cho một giao dịch mới: cũng là `Idempotency-Key` của nó.
String newOutboxId() => ApiClient.newIdempotencyKey();

/// Giờ gửi lên máy chủ: theo giờ quốc tế, có múi giờ, để máy chủ đọc đúng dù máy đặt múi nào.
String apiTime(DateTime at) => at.toUtc().toIso8601String();
