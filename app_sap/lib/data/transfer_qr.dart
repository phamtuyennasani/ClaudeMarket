import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../api/api_client.dart';
import 'session.dart';

/// Ảnh mã QR VietQR do SePay dựng (https://vietqr.app/img): quét bằng app ngân hàng là điền
/// sẵn ngân hàng, số tài khoản, số tiền và nội dung. Không có [content] thì để khách tự ghi.
/// [template]: `qronly` chỉ có mã, `compact` có thêm biểu tượng VietQR, Napas và ngân hàng.
Uri transferQrUri(
  StallBank bank, {
  required int amount,
  String? content,
  String template = 'compact',
}) => Uri.https('vietqr.app', '/img', {
  'acc': bank.accountNo,
  'bank': bank.bin,
  'amount': '$amount',
  if (content != null && content.isNotEmpty) 'des': content,
  'template': template,
});

/// Tiền khách chuyển về đã tới đâu.
enum TransferState {
  /// Chưa thấy tiền.
  waiting,

  /// Nhận chưa đủ.
  partial,

  /// Nhận đúng số.
  received,

  /// Nhận nhiều hơn số cần thu.
  over;

  static TransferState parse(String? value) => switch (value) {
    'partial' => partial,
    'received' => received,
    'over' => over,
    _ => waiting,
  };
}

/// Tiền chuyển khoản về của một đơn hoặc một lần thu nợ (`GET /sales/{id}/transfer`,
/// `GET /collections/{id}/transfer`, `transfer` trong chi tiết đơn). Máy chủ tính từ các giao
/// dịch SePay báo về có mã chứng từ trong nội dung.
@immutable
class TransferStatus {
  const TransferStatus({
    required this.state,
    required this.expected,
    required this.received,
    this.code,
    this.receivedAt,
    this.gateway,
    this.count = 0,
  });

  factory TransferStatus.fromJson(Json j) => TransferStatus(
    code: j.strOrNull('code'),
    state: TransferState.parse(j.strOrNull('status')),
    expected: j.integerOrNull('expected_amount') ?? 0,
    received: j.integerOrNull('received_amount') ?? 0,
    receivedAt: j.dateOrNull('received_at'),
    gateway: j.strOrNull('gateway'),
    count: j.integerOrNull('transfers_count') ?? 0,
  );

  /// Mã đơn hoặc mã thu nợ (nội dung chuyển khoản).
  final String? code;
  final TransferState state;

  /// Số cần nhận: tiền khách chuyển ghi trên đơn, hoặc số tiền của lần thu.
  final int expected;
  final int received;

  /// Lúc giao dịch gần nhất về tài khoản.
  final DateTime? receivedAt;

  /// Ngân hàng nhận ("VPBank").
  final String? gateway;
  final int count;

  int get remaining => expected > received ? expected - received : 0;

  int get excess => received > expected ? received - expected : 0;

  /// Đã nhận đủ (hoặc dư): thôi chờ.
  bool get done =>
      state == TransferState.received || state == TransferState.over;
}

/// Chứng từ đang chờ tiền chuyển khoản: một đơn hoặc một lần thu nợ.
@immutable
class TransferTarget {
  const TransferTarget.sale(this.id) : isCollection = false;
  const TransferTarget.collection(this.id) : isCollection = true;

  final int id;
  final bool isCollection;

  String get path => isCollection
      ? ApiPaths.collectionTransfer(id)
      : ApiPaths.saleTransfer(id);

  @override
  bool operator ==(Object other) =>
      other is TransferTarget &&
      other.id == id &&
      other.isCollection == isCollection;

  @override
  int get hashCode => Object.hash(id, isCollection);
}

/// Hỏi máy chủ tiền đã về chưa, mỗi [TransferWatch.interval] một lần, trong lúc màn đang hiện
/// mã QR (provider tự hủy khi màn đóng). Đủ tiền thì thôi hỏi.
///
/// Máy chủ biết tiền về nhờ webhook SePay; app chỉ cần hỏi lại trạng thái.
/// Giá trị `null`: chưa hỏi được lần nào (đang hỏi hoặc mất mạng). Lỗi lẻ giữa chừng thì giữ kết
/// quả trước và hỏi lại ở lần sau.
final transferWatchProvider = NotifierProvider.autoDispose
    .family<TransferWatch, TransferStatus?, TransferTarget>(TransferWatch.new);

class TransferWatch extends Notifier<TransferStatus?> {
  TransferWatch(this.target);

  final TransferTarget target;

  /// Khoảng giữa hai lần hỏi.
  static const interval = Duration(seconds: 3);

  /// Sau chừng này lần (khoảng 20 phút) mà chưa thấy tiền thì hỏi thưa lại, mỗi
  /// [slowInterval] một lần: màn quên đóng thì không gọi máy chủ dồn dập mãi.
  static const fastPolls = 400;
  static const slowInterval = Duration(seconds: 30);

  Timer? _timer;
  int _polls = 0;
  bool _busy = false;

  @override
  TransferStatus? build() {
    ref.onDispose(() => _timer?.cancel());
    unawaited(Future.microtask(_poll));
    _every(interval);
    return null;
  }

  void _every(Duration period) {
    _timer?.cancel();
    _timer = Timer.periodic(period, (_) => unawaited(_poll()));
  }

  /// Hỏi ngay (người bán bấm "Kiểm tra lại").
  Future<void> refresh() => _poll();

  Future<void> _poll() async {
    if (!ref.mounted || _busy) return;
    if (state?.done ?? false) {
      _timer?.cancel();
      return;
    }
    if (++_polls == fastPolls) _every(slowInterval);
    _busy = true;
    try {
      final res = await ApiClient.instance.get(
        target.path,
        wait: const Duration(seconds: 8),
      );
      if (!ref.mounted) return;
      final data = res['data'];
      if (data is Json) {
        final next = TransferStatus.fromJson(data);
        state = next;
        if (next.done) _timer?.cancel();
      }
    } on Object {
      // Mất mạng, máy chủ bận: giữ kết quả trước, lần sau hỏi lại.
    } finally {
      _busy = false;
    }
  }
}
