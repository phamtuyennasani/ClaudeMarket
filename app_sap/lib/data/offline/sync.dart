import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/riverpod.dart';
import '../session.dart';
import 'network.dart';
import 'outbox.dart';
import 'snapshot.dart';

/// Kết quả lưu một đơn hoặc lần thu qua [SyncNotifier.submit].
sealed class SubmitResult {
  const SubmitResult();
}

/// Máy chủ đã nhận: [response] là kết quả của lệnh như khi gọi thẳng.
class SubmitSent extends SubmitResult {
  const SubmitSent(this.response);
  final Json response;
}

/// Chưa gửi được (mất mạng, đang xếp sau giao dịch khác): đã ghi trên máy, có mạng sẽ tự gửi.
class SubmitQueued extends SubmitResult {
  const SubmitQueued(this.op);
  final OutboxOp op;
}

/// Trạng thái của bộ gửi bù, cho dải báo đầu trang.
@immutable
class SyncStatus {
  const SyncStatus({this.sendingId, this.nextRetryAt});

  /// Giao dịch đang gửi; `null` khi không gửi gì.
  final String? sendingId;

  /// Lần thử gửi lại kế tiếp (sau khi mất mạng hoặc máy chủ lỗi).
  final DateTime? nextRetryAt;

  bool get sending => sendingId != null;
}

/// Tăng mỗi khi bộ gửi bù gửi xong ít nhất một giao dịch: danh mục bán hàng, danh sách khách,
/// sổ nợ đang mở nghe để tải lại số của máy chủ.
final syncRevisionProvider = NotifierProvider<Revision, int>(Revision.new);

/// Gửi các giao dịch trong hàng chờ ([outboxProvider]) lên máy chủ, cũ trước, từng cái một.
///
/// - Mỗi giao dịch gửi kèm mã của nó ở `Idempotency-Key`: gửi lại sau khi mất phản hồi thì máy
///   chủ trả đúng kết quả lần trước, không ghi hai lần.
/// - Mất mạng, máy chủ lỗi (5xx), máy chủ đang xử lý lần gửi trước: dừng, thử lại sau 5, 10,
///   20, 40, 60 giây, và ngay khi có mạng lại ([networkProvider]) hoặc app quay lại từ nền.
/// - Máy chủ từ chối (lô đã hết, nợ đã đổi, khách đã ngừng...): giao dịch chuyển sang "cần
///   xem lại" và các giao dịch sau vẫn gửi tiếp.
/// - Phiên hết hạn (401): dừng; giao dịch nằm chờ tới khi đúng người đó đăng nhập lại.
final syncProvider = NotifierProvider<SyncNotifier, SyncStatus>(
  SyncNotifier.new,
);

class SyncNotifier extends Notifier<SyncStatus> {
  static const retryDelays = [5, 10, 20, 40, 60];

  /// Lưu đơn, thu nợ khi có mạng: chờ máy chủ tối đa chừng này rồi ghi vào hàng chờ.
  static const directWait = Duration(seconds: 10);
  static const drainWait = Duration(seconds: 20);

  Timer? _retry;
  int _backoff = 0;
  bool _draining = false;

  ApiClient get _api => ApiClient.instance;
  OutboxNotifier get _outbox => ref.read(outboxProvider.notifier);

  @override
  SyncStatus build() {
    ref.onDispose(() => _retry?.cancel());
    ref.listen(networkProvider, (before, online) {
      if (online && before == false) {
        _backoff = 0;
        kick();
      }
    });
    ref.listen(sessionProvider.select((s) => (s.loggedIn, s.userId)), (_, now) {
      if (now.$1) {
        _backoff = 0;
        kick();
      }
    });
    unawaited(Future.microtask(kick));
    return const SyncStatus();
  }

  /// Lưu một giao dịch: ghi xuống máy trước, rồi gửi ngay nếu đang có mạng và không có giao
  /// dịch nào chờ trước nó.
  ///
  /// [build] nhận `offline`: true khi app đang biết là mất mạng, để thêm `offline_at` vào nội
  /// dung. Nội dung giữ nguyên tới khi gửi xong (máy chủ so nội dung theo mã).
  ///
  /// Gửi thẳng mà máy chủ từ chối (lô không đủ, khách lẻ trả thiếu...) thì bỏ khỏi máy và ném
  /// [ApiException] như gọi API thẳng: người bán đang ở màn đó để sửa.
  ///
  /// Máy không ghi được xuống bộ nhớ: có mạng thì vẫn gửi thẳng như khi chưa có hàng chờ (mất
  /// mạng giữa chừng thì báo lỗi, không giữ lại); mất mạng thì ném [deviceStorageFailed].
  Future<SubmitResult> submit(OutboxOp Function(bool offline) build) async {
    final outbox = _outbox;
    await outbox.ready;
    final offline = !ref.read(networkProvider);
    final direct = !offline && !_draining && outbox.nextPending() == null;
    final op = build(offline);
    var kept = true;
    try {
      await outbox.add(op);
    } on Object {
      if (!direct) throw deviceStorageFailed();
      kept = false;
    }
    if (!direct) {
      kick();
      return SubmitQueued(op);
    }
    // Vòng gửi bù không chạy trong lúc gửi thẳng, để không gửi cùng giao dịch hai lần.
    _draining = true;
    try {
      final res = await _api.post(
        op.path,
        body: op.body,
        idempotencyKey: op.id,
        wait: directWait,
      );
      if (kept) {
        try {
          await outbox.markSent(op.id, res.objOrNull('data'));
        } on Object {
          // Máy chủ đã nhận; ghi "đã gửi" hỏng thì lần gửi bù sau nhận lại đúng kết quả cũ.
        }
      }
      return SubmitSent(res);
    } on ApiException catch (e) {
      if (!kept) rethrow;
      if (_waitable(e) || e.isUnauthorized) {
        await outbox.noteAttempt(op.id, e);
        _scheduleRetry();
        return SubmitQueued(outbox.byId(op.id) ?? op);
      }
      await outbox.remove(op.id);
      rethrow;
    } on Object {
      if (!kept) rethrow;
      // Lỗi đọc kết quả (máy chủ đã nhận): giữ trên máy, lần gửi lại trả đúng kết quả cũ.
      _scheduleRetry();
      return SubmitQueued(op);
    } finally {
      _draining = false;
      // Có giao dịch xếp hàng trong lúc gửi thẳng: gửi tiếp.
      if (ref.mounted && _retry == null && outbox.nextPending() != null) {
        kick();
      }
    }
  }

  /// Gửi các giao dịch đang chờ ngay (có mạng lại, app quay lại, nút "Gửi ngay").
  void kick() {
    if (!ref.mounted) return;
    _retry?.cancel();
    _retry = null;
    unawaited(_drain());
  }

  /// Dùng trong bài thử: bỏ lần thử gửi lại đang hẹn, để bài thử kết thúc không còn hẹn giờ.
  @visibleForTesting
  void debugStop() {
    _retry?.cancel();
    _retry = null;
    state = const SyncStatus();
  }

  /// Gửi lại giao dịch máy chủ đã từ chối, giữ nguyên nội dung.
  Future<void> retry(String id) async {
    await _outbox.requeue(id);
    _backoff = 0;
    kick();
  }

  Future<void> _drain() async {
    if (_draining || !ref.mounted) return;
    if (!ref.read(sessionProvider).loggedIn) return;
    // Đang biết là mất mạng: không gửi cho tốn chờ. Có mạng lại ([networkProvider] hỏi thử
    // mỗi 15 giây) thì gửi ngay.
    if (!ref.read(networkProvider)) return;
    final outbox = _outbox;
    await outbox.ready;
    _draining = true;
    var sent = 0;
    try {
      while (ref.mounted) {
        final op = outbox.nextPending();
        if (op == null) break;
        state = SyncStatus(sendingId: op.id);
        try {
          final res = await _api.post(
            op.path,
            body: op.body,
            idempotencyKey: op.id,
            wait: drainWait,
          );
          await outbox.markSent(op.id, res.objOrNull('data'));
          sent++;
          _backoff = 0;
        } on ApiException catch (e) {
          if (e.isUnauthorized) break;
          if (_waitable(e)) {
            await outbox.noteAttempt(op.id, e);
            _scheduleRetry();
            break;
          }
          if (e.code == 'IDEMPOTENCY_KEY_REUSED') {
            // Mã này chỉ của giao dịch này: một lần gửi trước (mất phản hồi) đã lưu được.
            await outbox.markSent(op.id, null);
            sent++;
            continue;
          }
          await outbox.markFailed(op.id, e);
        } on Object {
          // Máy chủ đã nhận mà không đọc được kết quả: lần gửi lại trả đúng kết quả cũ.
          _scheduleRetry();
          break;
        }
      }
    } finally {
      _draining = false;
      if (ref.mounted && _retry == null) state = const SyncStatus();
    }
    if (sent > 0 && ref.mounted) _afterSent();
  }

  /// Gửi xong: lấy lại số của máy chủ cho bản chụp, chip ca và các màn đang mở.
  void _afterSent() {
    unawaited(ref.read(offlineSnapshotProvider.notifier).refresh(force: true));
    ref.read(sessionProvider.notifier).refreshMeQuietly();
    ref.read(syncRevisionProvider.notifier).bump();
  }

  /// Lỗi chờ được rồi gửi lại: mất mạng, máy chủ lỗi, máy chủ đang xử lý lần gửi trước.
  static bool _waitable(ApiException e) =>
      e.isNetwork || e.status >= 500 || e.code == 'REQUEST_IN_PROGRESS';

  void _scheduleRetry() {
    if (!ref.mounted) return;
    final seconds = retryDelays[_backoff.clamp(0, retryDelays.length - 1)];
    _backoff++;
    final at = DateTime.now().add(Duration(seconds: seconds));
    _retry?.cancel();
    _retry = Timer(Duration(seconds: seconds), kick);
    state = SyncStatus(nextRetryAt: at);
  }
}
