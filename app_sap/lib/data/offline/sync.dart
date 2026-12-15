import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/riverpod.dart';
import '../session.dart';
import 'network.dart';
import '../order_draft.dart';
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

/// Sau khi gửi một giao dịch của hàng chờ: đã gửi, sang giao dịch kế (máy chủ không nhận),
/// chờ rồi thử lại, hoặc dừng hẳn (phiên hết hạn).
enum _Step { sent, next, wait, stop }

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
/// - Máy chủ lỗi [SyncNotifier.maxServerErrors] lần liền với cùng một giao dịch trong khi vẫn
///   trả lời đúng lệnh khác: giao dịch đó cũng sang "cần xem lại", không chặn cả hàng chờ.
/// - Máy chủ trả 2xx mà kết quả không có `data.id` (trang bảo trì, cổng wifi): chưa coi là
///   đã gửi, giao dịch vẫn chờ.
/// - Phiên hết hạn (401): dừng; giao dịch nằm chờ tới khi đúng người đó đăng nhập lại.
final syncProvider = NotifierProvider<SyncNotifier, SyncStatus>(
  SyncNotifier.new,
);

class SyncNotifier extends Notifier<SyncStatus> {
  static const retryDelays = [5, 10, 20, 40, 60];

  /// Lưu đơn, thu nợ khi có mạng: chờ máy chủ tối đa chừng này rồi ghi vào hàng chờ.
  static const directWait = Duration(seconds: 10);
  static const drainWait = Duration(seconds: 20);

  /// Máy chủ báo lỗi chừng này lần liền với cùng một giao dịch, trong khi vẫn trả lời đúng lệnh
  /// khác, thì giao dịch đó sang "cần xem lại" thay vì chặn cả hàng chờ.
  static const maxServerErrors = 3;

  Timer? _retry;
  int _backoff = 0;
  bool _draining = false;

  /// Giao dịch đang trên đường tới máy chủ (gửi thẳng hoặc gửi bù).
  String? _inFlight;

  /// Giao dịch người bán đang sửa hoặc đang bỏ ở màn Chờ gửi: không gửi ([hold]).
  final _held = <String>{};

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
    // Người bán thôi sửa đơn chờ gửi (bỏ hết dòng, lưu xong): đơn đó lại gửi được.
    ref.listen(orderDraftProvider.select((d) => d.replaces), (before, now) {
      if (before != null && now == null) kick();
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
  ///
  /// [replaces]: mã của đơn "cần xem lại" mà giao dịch này là bản đã sửa ("Mở lại đơn"). Bản
  /// cũ nằm trên máy tới khi bản mới ghi được xuống máy, và trở lại nếu máy chủ từ chối bản
  /// mới ngay lúc gửi thẳng: tắt app giữa chừng cũng không mất đơn.
  Future<SubmitResult> submit(
    OutboxOp Function(bool offline) build, {
    String? replaces,
  }) async {
    final outbox = _outbox;
    await outbox.ready;
    final offline = !ref.read(networkProvider);
    final op = _withDeps(outbox, build(offline));
    // Giao dịch của khách, lô còn chờ lên máy chủ thì xếp hàng sau khách, phiếu đó, không gửi
    // thẳng.
    final direct = !offline && !_draining && !op.waits && _next(outbox) == null;
    // Chỉ thay bản của chính người này mà chắc chắn máy chủ chưa có: bản "cần xem lại" (máy
    // chủ đã từ chối) hoặc bản chưa gửi lần nào. Bản đã gửi lại, đã thử gửi thì để yên.
    final old = switch (replaces == null ? null : outbox.byId(replaces)) {
      final o?
          when (o.status == OutboxStatus.failed || o.neverSent) &&
              o.userId == op.userId =>
        o,
      _ => null,
    };
    var kept = true;
    try {
      await outbox.add(op, replaces: old?.id);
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
    _inFlight = op.id;
    try {
      final res = await _api.post(
        op.path,
        body: op.body,
        idempotencyKey: op.id,
        wait: directWait,
      );
      if (!_recorded(res)) throw _badResponse();
      try {
        if (kept) {
          // Nhận lại phiếu thay cho lần nhận bị từ chối: các đơn đang bán lô của nó có mã thật.
          final lots = await outbox.markSent(op.id, res.objOrNull('data'));
          if (lots.isNotEmpty && ref.mounted) {
            ref.read(orderDraftProvider.notifier).remapLots(lots);
          }
        } else if (old != null) {
          // Bản mới không ghi được xuống máy nhưng máy chủ đã nhận: bỏ bản cũ.
          await outbox.remove(old.id);
        }
      } on Object {
        // Máy chủ đã nhận; ghi "đã gửi" hỏng thì lần gửi bù sau nhận lại đúng kết quả cũ.
      }
      return SubmitSent(res);
    } on ApiException catch (e) {
      if (!kept) rethrow;
      if (_waitable(e) || e.isUnauthorized) {
        try {
          await outbox.noteAttempt(op.id, e, serverError: _serverError(e));
        } on Object {
          // Chỉ là ghi lại lần thử: giao dịch vẫn nằm trên máy.
        }
        _scheduleRetry();
        return SubmitQueued(outbox.byId(op.id) ?? op);
      }
      // Máy chủ từ chối: người bán đang ở màn đó để sửa. Bản cũ (nếu có) trở lại chỗ của nó.
      try {
        if (old == null) {
          await outbox.remove(op.id);
        } else {
          await outbox.replace(op.id, old);
        }
      } on Object {
        // Không ghi được: trên bộ nhớ đã đúng, lỗi của máy chủ vẫn phải báo ra màn.
      }
      rethrow;
    } on Object {
      if (!kept) rethrow;
      // Lỗi đọc kết quả (máy chủ đã nhận): giữ trên máy, lần gửi lại trả đúng kết quả cũ.
      _scheduleRetry();
      return SubmitQueued(op);
    } finally {
      _draining = false;
      _inFlight = null;
      // Có giao dịch xếp hàng trong lúc gửi thẳng: gửi tiếp.
      if (ref.mounted && _retry == null && _next(outbox) != null) {
        kick();
      }
    }
  }

  /// Giao dịch kế tiếp gửi được: không tính đơn đang mở lại ở đơn đang tạo và các giao dịch
  /// đang giữ lại để sửa, bỏ ([hold]).
  OutboxOp? _next(OutboxNotifier outbox) => outbox.nextSendable(
    held: {..._held, ?ref.read(orderDraftProvider).replaces},
  );

  /// Giao dịch [id] chắc chắn chưa tới máy chủ nên còn sửa, bỏ được: máy chủ đã từ chối ("cần
  /// xem lại"), hoặc chưa gửi lần nào ([OutboxOp.neverSent]) và không đang trên đường gửi.
  bool editable(String id) {
    final op = _outbox.byId(id);
    if (op == null || _inFlight == id) return false;
    return op.status == OutboxStatus.failed || op.neverSent;
  }

  /// Giữ giao dịch [id] lại, không gửi, trong lúc người bán sửa hoặc bỏ nó. Trả `false` khi
  /// giao dịch không còn sửa được ([editable]): đang gửi, đã gửi, hoặc đã thử gửi.
  /// Xong việc phải gọi [release].
  bool hold(String id) {
    if (!editable(id)) return false;
    _held.add(id);
    return true;
  }

  /// Thôi giữ giao dịch [id]: còn trong hàng chờ thì gửi tiếp.
  void release(String id) {
    if (_held.remove(id)) kick();
  }

  /// Giao dịch của một khách hoặc một lô mang mã tạm (thêm, nhận lúc mất mạng): khách, lô đã
  /// lưu xong thì thay mã thật vào ngay; còn chờ gửi thì giữ nguyên để xếp hàng sau; không còn
  /// trên máy (đã bỏ) thì báo lỗi để người bán chọn lại khách, lô.
  OutboxOp _withDeps(OutboxNotifier outbox, OutboxOp op) {
    var next = op;
    final temp = next.waitsCustomer;
    if (temp != null) {
      final real = outbox.resolvedCustomerId(temp);
      if (real != null) {
        next = next.resolvedCustomer(temp, real);
      } else if (outbox.customerOp(temp) == null) {
        throw ApiException(
          status: 409,
          code: 'CUSTOMER_GONE',
          message: 'Khách này không còn trên máy. Chọn lại khách rồi lưu.',
        );
      }
    }
    final temps = next.tempLots;
    if (temps.isEmpty) return next;
    next = next.resolvedLots({
      for (final t in temps) t: ?outbox.resolvedLotId(t),
    });
    if (next.tempLots.any((t) => outbox.receiptOpForLot(t) == null)) {
      throw ApiException(
        status: 409,
        code: 'LOT_GONE',
        message:
            'Có dòng bán từ lô nhận lúc mất mạng mà lần nhận hàng đó không còn trên máy. '
            'Bỏ dòng đó, chọn lô khác rồi lưu.',
      );
    }
    return next;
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
    // Hai lần gọi liền nhau (có mạng lại, app quay lại) cùng chờ đọc hàng chờ: chỉ một vòng gửi.
    if (_draining || !ref.mounted) return;
    _draining = true;
    var sent = 0;
    try {
      while (ref.mounted) {
        final op = _next(outbox);
        if (op == null) break;
        state = SyncStatus(sendingId: op.id);
        // Đánh dấu tới khi kết quả đã ghi xuống máy: trong lúc đó không cho sửa, bỏ ([hold]).
        _inFlight = op.id;
        final _Step step;
        try {
          step = await _send(outbox, op);
        } finally {
          _inFlight = null;
        }
        if (step == _Step.sent) {
          sent++;
          _backoff = 0;
        }
        if (step == _Step.stop) break;
        if (step == _Step.wait) {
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

  /// Gửi một giao dịch của hàng chờ và ghi kết quả xuống máy.
  Future<_Step> _send(OutboxNotifier outbox, OutboxOp op) async {
    if (!op.pathValid) {
      // Bản ghi trên máy không còn là đơn bán hay lần thu nợ: không gửi đi.
      return _refused(
        outbox,
        op,
        ApiException(
          status: 400,
          code: 'BAD_OP',
          message:
              'Giao dịch lưu trên máy không còn đúng dạng nên không gửi được. '
              'Lập lại giao dịch này rồi bấm Bỏ.',
        ),
      );
    }
    Json? data;
    try {
      final res = await _api.post(
        op.path,
        body: op.body,
        idempotencyKey: op.id,
        wait: drainWait,
      );
      if (!_recorded(res)) throw _badResponse();
      data = res.objOrNull('data');
    } on ApiException catch (e) {
      if (e.isUnauthorized) return _Step.stop;
      // Thêm khách, nhận hàng thì phải có mã khách, mã lô của máy chủ mới gửi tiếp được các
      // giao dịch chờ nó, nên không coi "mã đã dùng" là xong.
      if (e.code != 'IDEMPOTENCY_KEY_REUSED' || op.isCustomer || op.isReceipt) {
        return _refused(outbox, op, e);
      }
      // Mã này chỉ của giao dịch này: một lần gửi trước (mất phản hồi) đã lưu được.
    } on Object {
      // Không đọc được câu trả lời của máy chủ: coi như máy chủ trả lời sai dạng.
      return _refused(outbox, op, _badResponse());
    }
    var lots = const <int, int>{};
    try {
      lots = await outbox.markSent(op.id, data);
    } on Object {
      // Máy không ghi được "đã gửi": trên bộ nhớ đã đúng. Mở app lại thì giao dịch gửi lại
      // và máy chủ trả đúng kết quả cũ, không ghi hai lần.
    }
    // Khách thêm, lô nhận lúc mất mạng vừa có mã thật: đơn đang tạo còn cầm mã tạm thì đổi
    // theo.
    final temp = op.tempCustomerId;
    final real = data?.integerOrNull('id');
    if (ref.mounted) {
      final draft = ref.read(orderDraftProvider.notifier);
      if (temp != null && real != null) draft.remapCustomer(temp, real);
      if (lots.isNotEmpty) draft.remapLots(lots);
    }
    return _Step.sent;
  }

  /// Máy chủ không nhận [op]: chờ gửi lại (mất mạng, máy chủ lỗi) hoặc chuyển sang "cần xem
  /// lại" (máy chủ từ chối, hoặc lỗi riêng với giao dịch này trong khi máy chủ vẫn chạy).
  Future<_Step> _refused(
    OutboxNotifier outbox,
    OutboxOp op,
    ApiException e,
  ) async {
    try {
      if (!_waitable(e)) {
        await outbox.markFailed(op.id, e);
        return _Step.next;
      }
      await outbox.noteAttempt(op.id, e, serverError: _serverError(e));
      final errors = outbox.byId(op.id)?.serverErrors ?? 0;
      if (errors < maxServerErrors || !await _serverHealthy()) {
        return _Step.wait;
      }
      // Máy chủ vẫn trả lời các lệnh khác mà lần nào cũng lỗi với giao dịch này: để nó sang
      // "cần xem lại" cho người bán xử lý, các giao dịch sau gửi tiếp.
      await outbox.markFailed(
        op.id,
        ApiException(
          status: e.status,
          code: 'SERVER_ERROR',
          message:
              'Máy chủ báo lỗi cả $errors lần nhận giao dịch này, trong khi các lệnh '
              'khác vẫn chạy. Bấm Gửi lại để thử tiếp, hoặc báo thương lái.',
        ),
      );
      return _Step.next;
    } on Object {
      // Máy không ghi được tình trạng mới: dừng, thử lại sau.
      return _Step.wait;
    }
  }

  /// Máy chủ có đang trả lời đúng không: hỏi `GET /me/badges` và đọc được kết quả của nó.
  /// Trang báo lỗi của hosting hay cổng đăng nhập wifi trả 200 thì không tính là đúng.
  Future<bool> _serverHealthy() async {
    try {
      final res = await _api.get(ApiPaths.badges, wait: drainWait);
      return res['receipts_todo'] is num;
    } on Object {
      return false;
    }
  }

  /// Gửi xong: lấy lại số của máy chủ cho bản chụp, chip ca và các màn đang mở.
  void _afterSent() {
    unawaited(ref.read(offlineSnapshotProvider.notifier).refresh(force: true));
    ref.read(sessionProvider.notifier).refreshMeQuietly();
    ref.read(syncRevisionProvider.notifier).bump();
  }

  /// Lỗi chờ được rồi gửi lại: mất mạng, máy chủ lỗi, máy chủ đang xử lý lần gửi trước, máy
  /// chủ báo gửi quá nhanh (429).
  static bool _waitable(ApiException e) =>
      e.isNetwork ||
      e.status >= 500 ||
      e.isTooMany ||
      e.code == 'REQUEST_IN_PROGRESS';

  /// Máy chủ có trả lời nhưng báo lỗi (5xx) hoặc trả lời sai dạng ([_badResponse]).
  static bool _serverError(ApiException e) => e.status >= 500;

  /// Máy chủ đã ghi giao dịch: kết quả của mọi lệnh trong hàng chờ (`POST /sales`, thu nợ, thêm
  /// khách, nhận hàng, trả hàng) luôn có `data.id`. Trả 2xx mà không có (trang bảo trì của
  /// hosting, cổng đăng nhập wifi trả 200 kèm HTML) thì chưa chắc giao dịch đã tới máy chủ:
  /// không được coi là đã gửi.
  static bool _recorded(Json res) {
    final data = res['data'];
    return data is Json && data['id'] is num;
  }

  static ApiException _badResponse() => ApiException(
    status: 502,
    code: 'BAD_RESPONSE',
    message:
        'Máy chủ trả lời không đúng dạng nên chưa chắc đã nhận giao dịch. '
        'Giao dịch vẫn nằm trên máy, app sẽ gửi lại.',
  );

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
