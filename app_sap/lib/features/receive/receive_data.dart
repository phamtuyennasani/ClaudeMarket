import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/paged.dart';
import '../../core/riverpod.dart';
import '../../data/offline/network.dart';
import '../../data/offline/snapshot.dart';
import '../../data/offline/sync.dart';
import '../../data/session.dart';
import 'receive_api.dart';

/// Tăng mỗi khi một phiếu đổi trên máy chủ (nhận hàng, lưu giá cho lái, tải ảnh lỗi 409):
/// `ref.read(receiptsRevisionProvider.notifier).bump()`. Danh sách phiếu ([receiptsProvider])
/// và màn kiểm hàng đang mở nghe số này để tải lại.
final receiptsRevisionProvider = NotifierProvider<Revision, int>(Revision.new);

/// Ảnh tối đa 15 MB (theo `config/market.php` của backend).
const kImageMaxMb = 15;

/// Video tối đa bao nhiêu MB. Mặc định 200; thương lái đổi ở CRM. Gặp `MEDIA_TOO_LARGE`
/// thì cập nhật theo `meta.max_mb` máy chủ trả về.
final videoMaxMbProvider = NotifierProvider<VideoMaxMb, int>(VideoMaxMb.new);

class VideoMaxMb extends Notifier<int> {
  @override
  int build() {
    // Tài khoản khác có thể thuộc thương lái khác: về lại mặc định.
    ref.watch(accountProvider);
    return 200;
  }

  /// Máy chủ vừa báo giới hạn đang dùng (`meta.max_mb`).
  void setFromServer(int maxMb) {
    if (ref.mounted) state = maxMb;
  }
}

/// Tải lại số trên nút Nhận hàng sau một lệnh ghi. Lỗi thì bỏ qua: số sẽ đúng lại ở lần
/// tải sau. [session] lấy trước khi gọi máy chủ, vì màn gọi có thể đã đóng lúc lệnh xong.
Future<void> refreshReceiveBadges(SessionNotifier session) async {
  try {
    await session.refreshBadges();
  } on Exception {
    // Bỏ qua.
  }
}

/// "2 ảnh", "1 video"; có cả hai thì "3 tệp", chưa có thì "Ảnh". Chữ trong nút vuông
/// [MediaSquareButton].
String mediaShortText(List<ReceiptMedia> media) {
  if (media.isEmpty) return 'Ảnh';
  final videos = media.where((m) => m.isVideo).length;
  if (videos == 0) return '${media.length} ảnh';
  return videos == media.length ? '$videos video' : '${media.length} tệp';
}

/// Số lượng để điền vào ô nhập: "50", "380,5" (không có dấu chấm nghìn).
String qtyInput(double? v) {
  if (v == null) return '';
  if (v == v.roundToDouble()) return v.toInt().toString();
  return v.toString().replaceAll('.', ',');
}

/// Đọc số lượng người dùng gõ ("380,5"); trống là `null`.
double? parseQtyInput(String text) {
  final t = text.trim().replaceAll(',', '.');
  return t.isEmpty ? null : double.tryParse(t);
}

/// Dòng thứ nhất trên thẻ phiếu ở màn C01. [shiftDate] là ngày của ca đang mở
/// (`Session.shiftDate`), để biết phiếu gửi "hôm nay" hay ngày khác.
String receiptSummaryLine(Receipt r, {required DateTime? shiftDate}) {
  final rec = r.receivedAt;
  switch (r.state) {
    case ReceiptState.needsReceive:
      final today = shiftDate ?? r.sentAt;
      final sameDay =
          r.sentAt.year == today.year &&
          r.sentAt.month == today.month &&
          r.sentAt.day == today.day;
      return '${r.linesCount} dòng hàng, gửi lúc ${time(r.sentAt)}'
          '${sameDay ? ' hôm nay' : ' ${dayMonth(r.sentAt)}'}';
    case ReceiptState.needsBaoPrice:
      return '${rec == null ? 'Đã nhận' : 'Đã nhận ${dayMonth(rec)} ${time(rec)}'}, '
          'còn ${r.baoMissingCount} trên ${r.linesCount} dòng chưa có giá cho lái';
    case ReceiptState.done:
    case ReceiptState.cancelled:
      return rec == null
          ? '${r.linesCount} dòng hàng'
          : '${r.linesCount} dòng hàng, nhận ${dayMonth(rec)} ${time(rec)}';
  }
}

/// Dòng thứ hai (chữ nhỏ) trên thẻ phiếu.
String receiptDetailLine(Receipt r) {
  switch (r.state) {
    case ReceiptState.needsReceive:
      final note = r.note?.trim();
      return note == null || note.isEmpty
          ? 'Thương lái chưa ghi chú'
          : 'Ghi chú của thương lái: $note';
    case ReceiptState.needsBaoPrice:
      final due = r.baoPriceDueAt;
      if (due == null) return 'Chưa có hạn về giá cho lái';
      return r.baoPriceOverdue
          ? 'Đã quá hạn về giá cho lái, hạn là hết ngày ${dayMonth(due)}'
          : 'Hạn về giá cho lái: hết ngày ${dayMonth(due)}';
    case ReceiptState.done:
      if (r.isCompleted) return 'Đủ giá cho lái, thương lái đã hoàn tất';
      return r.isShort
          ? 'Đủ giá cho lái, chờ thương lái xác nhận phần thiếu'
          : 'Đủ giá cho lái, chờ thương lái hoàn tất';
    case ReceiptState.cancelled:
      return 'Thương lái đã hủy phiếu này';
  }
}

/// Đánh dấu "giữ nguyên" cho tham số nhận được `null` của các hàm `_copy`.
const _keep = Object();

/// Phần kiểm của một dòng ở C02, chưa gửi máy chủ.
@immutable
class LineCheck {
  const LineCheck._({
    required this.line,
    required this.received,
    required this.price,
    required this.media,
    this.note = '',
    this.uploading = 0,
  });

  /// Dòng chưa kiểm: giá bán mặc định điền sẵn khi thương lái đã nhập trên phiếu, không thì để
  /// trống (không lấy giá lần nhập trước).
  factory LineCheck.of(ReceiptLine line) => LineCheck._(
    line: line,
    received: null,
    price: line.defaultSalePrice,
    media: line.media,
  );

  final ReceiptLine line;

  /// Số thực nhận; `null` là chưa kiểm.
  final double? received;

  /// Giá bán mặc định của lô sẽ tạo. Không bắt buộc: trống thì lô chưa có giá, lúc bán nhập
  /// giá tay.
  final int? price;

  /// Ghi chú của vựa cho dòng, đúng như đang gõ trong ô. Dòng nào cũng ghi được: thiếu, dư hay đủ.
  final String note;

  /// Ghi chú gửi máy chủ: bỏ khoảng trắng hai đầu; trống là `null`.
  String? get sentNote {
    final t = note.trim();
    return t.isEmpty ? null : t;
  }

  /// Ảnh, video đã tải lên máy chủ.
  final List<ReceiptMedia> media;

  /// Số tệp đang tải lên.
  final int uploading;

  bool get isPending => received == null;
  bool get isFull => received != null && received! == line.expectedQty;
  bool get isShort => received != null && received! < line.expectedQty;
  double get shortage => isShort ? line.expectedQty - received! : 0;

  /// Nhận nhiều hơn phiếu: kho tăng theo số trên phiếu, phần dư ([surplus]) chờ thương lái lập
  /// phiếu riêng. Vẫn gửi đúng số đã đếm.
  bool get isOver => received != null && received! > line.expectedQty;

  /// Phần dư, làm tròn 3 chữ số lẻ như ô nhập (55,3 trừ 50 là 5,3).
  double get surplus => isOver
      ? ((received! - line.expectedQty) * 1000).roundToDouble() / 1000
      : 0;

  /// Số thực nhận khác số trên phiếu: tô cam và có dòng nói thiếu, dư bao nhiêu.
  bool get isOff => isShort || isOver;

  /// Có hàng về mà chưa có giá bán mặc định (vẫn nhận được, lô chưa có giá).
  bool get noPrice =>
      received != null && received! > 0 && (price == null || price! <= 0);

  int get photos => media.where((m) => !m.isVideo).length;
  int get videos => media.where((m) => m.isVideo).length;
  bool get hasVideo => videos > 0;

  LineCheck _copy({
    ReceiptLine? line,
    Object? received = _keep,
    Object? price = _keep,
    List<ReceiptMedia>? media,
    String? note,
    int? uploading,
  }) => LineCheck._(
    line: line ?? this.line,
    received: identical(received, _keep) ? this.received : received as double?,
    price: identical(price, _keep) ? this.price : price as int?,
    media: media ?? this.media,
    note: note ?? this.note,
    uploading: uploading ?? this.uploading,
  );
}

/// Bản kiểm hàng đang làm dở của một phiếu (C02), dùng chung với hộp xác nhận C03.
/// Giữ trong [receiptChecksProvider]: còn nguyên khi người dùng rời màn rồi quay lại,
/// bỏ khi nhận hàng xong.
@immutable
class ReceiptCheck {
  const ReceiptCheck._({
    required this.receipt,
    required this.lines,
    this.note = '',
  });

  /// Bản kiểm mới của [receipt]: chưa dòng nào kiểm.
  factory ReceiptCheck.of(Receipt receipt) => ReceiptCheck._(
    receipt: receipt,
    lines: [for (final l in receipt.lines) LineCheck.of(l)],
  );

  final Receipt receipt;
  final List<LineCheck> lines;

  /// Ghi chú của vựa cho cả phiếu, đúng như đang gõ trong ô.
  final String note;

  /// Ghi chú gửi máy chủ: bỏ khoảng trắng hai đầu; trống là `null`.
  String? get sentNote {
    final t = note.trim();
    return t.isEmpty ? null : t;
  }

  List<LineCheck> get pending => lines.where((l) => l.isPending).toList();
  List<LineCheck> get full => lines.where((l) => l.isFull).toList();
  List<LineCheck> get short => lines.where((l) => l.isShort).toList();
  List<LineCheck> get over => lines.where((l) => l.isOver).toList();
  int get checkedCount => lines.length - pending.length;

  LineCheck? byLine(int lineId) {
    for (final l in lines) {
      if (l.line.id == lineId) return l;
    }
    return null;
  }

  /// Nhận bản mới từ máy chủ: giữ ghi chú và số đã kiểm của các dòng còn trên phiếu, lấy lại
  /// ảnh, video.
  ReceiptCheck updated(Receipt fresh) {
    final old = {for (final l in lines) l.line.id: l};
    return ReceiptCheck._(
      receipt: fresh,
      note: note,
      lines: [
        for (final l in fresh.lines)
          old[l.id]?._copy(line: l, media: l.media) ?? LineCheck.of(l),
      ],
    );
  }

  /// Nội dung gửi `POST /receipts/{id}/receive`: đủ mọi dòng, dòng nào có ghi chú thì kèm
  /// theo.
  List<ReceiveLineInput> payload() => [
    for (final l in lines)
      ReceiveLineInput(
        lineId: l.line.id,
        receivedQty: l.received ?? 0,
        defaultSalePrice: l.price != null && l.price! > 0 ? l.price : null,
        note: l.sentNote,
      ),
  ];

  ReceiptCheck _withLine(int lineId, LineCheck Function(LineCheck l) change) =>
      ReceiptCheck._(
        receipt: receipt,
        note: note,
        lines: [for (final l in lines) l.line.id == lineId ? change(l) : l],
      );

  ReceiptCheck _withNote(String value) =>
      ReceiptCheck._(receipt: receipt, lines: lines, note: value);
}

/// Các bản kiểm đang làm dở, theo id phiếu: `ref.watch(receiptChecksProvider)[id]`.
/// Sống suốt phiên đăng nhập; đổi tài khoản thì bỏ hết.
final receiptChecksProvider =
    NotifierProvider<ReceiptChecksNotifier, Map<int, ReceiptCheck>>(
      ReceiptChecksNotifier.new,
    );

/// Các lệnh sửa không làm gì khi phiếu không còn bản kiểm (đã nhận xong, đã đổi tài khoản):
/// lệnh tải ảnh đang chạy dở về muộn thì tự bỏ.
class ReceiptChecksNotifier extends Notifier<Map<int, ReceiptCheck>> {
  @override
  Map<int, ReceiptCheck> build() {
    ref.watch(accountProvider);
    return const {};
  }

  /// Gắn phiếu vừa tải: tạo bản kiểm mới, hoặc cập nhật bản đang làm dở.
  ReceiptCheck attach(Receipt receipt) {
    final check =
        state[receipt.id]?.updated(receipt) ?? ReceiptCheck.of(receipt);
    state = {...state, receipt.id: check};
    return check;
  }

  /// Bỏ bản kiểm (đã nhận hàng xong, hoặc phiếu không còn chờ nhận).
  void discard(int receiptId) {
    if (!ref.mounted || !state.containsKey(receiptId)) return;
    state = {...state}..remove(receiptId);
  }

  /// Số thực nhận của một dòng; `null` là bỏ kiểm.
  void setReceived(int receiptId, int lineId, double? value) =>
      _changeLine(receiptId, lineId, (l) => l._copy(received: value));

  /// Giá bán mặc định của một dòng; `null` là để trống.
  void setPrice(int receiptId, int lineId, int? value) =>
      _changeLine(receiptId, lineId, (l) => l._copy(price: value));

  /// Ghi chú của vựa cho một dòng.
  void setNote(int receiptId, int lineId, String value) =>
      _changeLine(receiptId, lineId, (l) => l._copy(note: value));

  /// Ghi chú của vựa cho cả phiếu.
  void setReceiptNote(int receiptId, String value) =>
      _change(receiptId, (c) => c._withNote(value));

  /// Thêm bớt số tệp đang tải lên của một dòng.
  void addUploading(int receiptId, int lineId, int delta) => _changeLine(
    receiptId,
    lineId,
    (l) => l._copy(uploading: (l.uploading + delta).clamp(0, 1 << 20)),
  );

  /// Một tệp vừa tải lên xong.
  void addMedia(int receiptId, int lineId, ReceiptMedia media) => _changeLine(
    receiptId,
    lineId,
    (l) => l._copy(media: [...l.media, media]),
  );

  /// Một tệp vừa xóa trên máy chủ.
  void removeMedia(int receiptId, int lineId, int mediaId) => _changeLine(
    receiptId,
    lineId,
    (l) => l._copy(media: l.media.where((m) => m.id != mediaId).toList()),
  );

  void _changeLine(
    int receiptId,
    int lineId,
    LineCheck Function(LineCheck l) change,
  ) => _change(receiptId, (c) => c._withLine(lineId, change));

  void _change(int receiptId, ReceiptCheck Function(ReceiptCheck c) change) {
    if (!ref.mounted) return;
    final check = state[receiptId];
    if (check == null) return;
    state = {...state, receiptId: change(check)};
  }
}

/// Danh sách phiếu của một thẻ ở C01 (`GET /receipts?tab=…`), tải từng trang khi cuộn.
/// Sống theo màn danh sách; tự tải lại trang đầu sau mỗi lệnh ghi ([receiptsRevisionProvider])
/// và sau khi gửi bù xong. Mất mạng thì thẻ Cần làm là các phiếu chờ nhận theo bản chụp trên
/// máy ([ReceiptList.cachedAt]), kể cả phiếu đã nhận trên máy còn chờ gửi.
final receiptsProvider = NotifierProvider.autoDispose
    .family<ReceiptsNotifier, Paged<ReceiptList>, ReceiptTab>(
      ReceiptsNotifier.new,
    );

class ReceiptsNotifier extends Notifier<Paged<ReceiptList>>
    with PagedLoader<ReceiptList> {
  ReceiptsNotifier(this.tab);

  final ReceiptTab tab;

  @override
  Paged<ReceiptList> build() {
    ref.watch(accountProvider);
    ref.listen(receiptsRevisionProvider, (_, _) => load());
    ref.listen(syncRevisionProvider, (_, _) => load());
    return firstLoad();
  }

  @override
  Future<ReceiptList> fetchPage(int page) async {
    if (page == 1 && !ref.read(networkProvider)) {
      if (_offline() case final list?) return list;
    }
    try {
      return await fetchReceipts(tab, page: page);
    } on ApiException catch (e) {
      if (e.isNetwork && page == 1 && ref.mounted) {
        if (_offline() case final list?) return list;
      }
      rethrow;
    }
  }

  /// Mất mạng: phiếu chờ nhận theo bản chụp trên máy ([OfflineView.receipts]). Phiếu cần nhập
  /// giá cho lái và thẻ Đã xong cần máy chủ nên để trống.
  ReceiptList? _offline() {
    final view = ref.read(offlineViewProvider);
    if (view == null) return null;
    final waiting = [for (final r in view.receipts) Receipt.fromJson(r)];
    return ReceiptList(
      todoCount: waiting.length,
      doneCount: 0,
      receipts: tab == ReceiptTab.todo ? waiting : const [],
      page: 1,
      lastPage: 1,
      cachedAt: view.snapshot.fetchedAt,
    );
  }

  /// Số phiếu cần làm của máy chủ cũng là số trên nút Nhận hàng. Có phiếu chờ nhận mà bản chụp
  /// chưa có thì tải lại bản chụp, để mất mạng sau đó vẫn nhận được phiếu đó.
  @override
  void onLoaded(ReceiptList data) {
    if (tab == ReceiptTab.todo && data.cachedAt == null) {
      ref
          .read(sessionProvider.notifier)
          .setBadges(receiptsTodo: data.todoCount);
      ref.read(offlineSnapshotProvider.notifier).refreshForReceipts([
        for (final r in data.receipts)
          if (r.state == ReceiptState.needsReceive)
            (id: r.id, revision: r.revision),
      ]);
    }
  }
}

/// Chi tiết một phiếu đang mở ở C02 hoặc hộp xác nhận C03.
@immutable
class ReceiptDetailState {
  const ReceiptDetailState({this.receipt, this.error, this.cachedAt});

  /// Bản tải gần nhất; `null` khi chưa tải xong lần đầu.
  final Receipt? receipt;

  /// Lỗi của lần tải gần nhất.
  final Object? error;

  /// Mất mạng: [receipt] lấy từ bản chụp trên máy tải lúc này; `null` là bản của máy chủ.
  final DateTime? cachedAt;
}

/// Chi tiết phiếu theo id (`GET /receipts/{id}`), sống theo màn C02 và hộp C03 đang mở.
/// Phiếu còn chờ nhận thì gắn vào [receiptChecksProvider]; không còn chờ thì bỏ bản kiểm.
/// Mất mạng thì lấy phiếu chờ nhận trong bản chụp trên máy ([ReceiptDetailState.cachedAt]):
/// vẫn kiểm và nhận được, lần nhận nằm trong hàng chờ gửi.
final receiptDetailProvider = NotifierProvider.autoDispose
    .family<ReceiptDetailNotifier, ReceiptDetailState, int>(
      ReceiptDetailNotifier.new,
    );

class ReceiptDetailNotifier extends Notifier<ReceiptDetailState> {
  ReceiptDetailNotifier(this.receiptId);

  final int receiptId;

  /// Tăng mỗi lần tải: kết quả của lần tải cũ về muộn thì bỏ.
  int _ticket = 0;

  @override
  ReceiptDetailState build() {
    ref.watch(accountProvider);
    unawaited(Future.microtask(load));
    return const ReceiptDetailState();
  }

  /// Tải (lại) phiếu. Lỗi nằm ở [ReceiptDetailState.error], bản đang có vẫn giữ.
  Future<void> load() async {
    if (!ref.mounted) return;
    final ticket = ++_ticket;
    if (state.error != null) {
      state = ReceiptDetailState(
        receipt: state.receipt,
        cachedAt: state.cachedAt,
      );
    }
    if (!ref.read(networkProvider) && _offline()) return;
    try {
      final r = await fetchReceipt(receiptId);
      if (!ref.mounted || ticket != _ticket) return;
      _show(r);
    } on Object catch (e) {
      if (!ref.mounted || ticket != _ticket) return;
      if (e is ApiException && e.isNetwork && _offline()) return;
      state = ReceiptDetailState(
        receipt: state.receipt,
        cachedAt: state.cachedAt,
        error: e,
      );
    }
  }

  void _show(Receipt r, {DateTime? cachedAt}) {
    final checks = ref.read(receiptChecksProvider.notifier);
    if (r.state == ReceiptState.needsReceive) {
      checks.attach(r);
    } else {
      checks.discard(receiptId);
    }
    state = ReceiptDetailState(receipt: r, cachedAt: cachedAt);
  }

  /// Mất mạng: phiếu chờ nhận trong bản chụp trên máy. `false` khi bản chụp không có phiếu này.
  bool _offline() {
    final snap = ref.read(offlineSnapshotProvider);
    final j = snap?.receipt(receiptId);
    if (snap == null || j == null) return false;
    _show(Receipt.fromJson(j), cachedAt: snap.fetchedAt);
    return true;
  }
}
