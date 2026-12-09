import 'package:flutter/foundation.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../data/session.dart';
import 'shift_api.dart';

/// Một lô phải đếm khi chốt ca. Số lượng theo đơn vị gốc của sản phẩm ([baseUnit]).
class LotCount {
  LotCount(CountSheetLine line)
    : lotId = line.lotId,
      productName = line.productName,
      baseUnit = line.baseUnit,
      receivedAt = line.receivedAt,
      bookQty = line.bookQty,
      countedQty = line.bookQty;

  final int lotId;
  final String productName;
  final String baseUnit;
  final DateTime receivedAt;

  /// Tồn trên sổ (app điền sẵn vào ô đếm). Gửi lại đúng số này khi chốt ca.
  double bookQty;

  /// Tồn đếm được. Null khi ô đếm đang trống.
  double? countedQty;

  /// Ghi chú hao hụt.
  String note = '';

  /// Số trên sổ đã đổi trong lúc đếm (409 `STOCK_CHANGED`): phải đếm lại lô này.
  bool recount = false;

  /// Lỗi máy chủ báo riêng cho lô này (`COUNT_OUT_OF_RANGE`, `SHRINK_NOTE_REQUIRED`).
  String? serverError;

  /// "Cà tím nhận 05/12".
  String get name => '$productName nhận ${dayMonth(receivedAt)}';

  double get lossQty {
    final c = countedQty;
    return c == null || c >= bookQty ? 0 : bookQty - c;
  }

  bool get hasLoss => lossQty > 0;

  /// Đếm nhiều hơn số trên sổ: không cho chốt (`COUNT_OUT_OF_RANGE`).
  bool get isOver => (countedQty ?? 0) > bookQty;
  bool get isEmpty => countedQty == null;
  bool get needsNote => hasLoss && note.trim().isEmpty;

  /// Lô phải đếm lại mà ô đếm còn trống.
  bool get needsRecount => recount && isEmpty;

  /// Câu báo khi đếm vượt số trên sổ, cùng ý với lỗi `COUNT_OUT_OF_RANGE` của máy chủ.
  String get overText =>
      '$productName: số đếm phải từ 0 tới tồn trên sổ (${qty(bookQty)} $baseUnit). '
      'Nếu thừa hàng, báo đầu mối điều chỉnh tồn.';

  CountedLine toLine() => CountedLine(
    lotId: lotId,
    bookQty: bookQty,
    countedQty: countedQty ?? bookQty,
    note: hasLoss ? note : null,
  );
}

/// Bảng đếm tồn của màn chốt ca (F02, F03): tải bảng, giữ số đếm, gửi chốt ca.
class CountSheetModel extends ChangeNotifier {
  /// Bảng đếm tồn hiện trước bao nhiêu lô ("Hiện 6 trên 12 lô").
  static const firstPage = 6;

  CountSheet? sheet;
  final List<LotCount> lots = [];
  bool loading = false;
  Object? error;

  /// Số lô vừa phải đếm lại sau lần chốt bị từ chối vì sổ đã đổi.
  int recountCount = 0;

  /// Mã `Idempotency-Key` của lần chốt ca, giữ tới khi chốt xong.
  String? _closeKey;

  bool _disposed = false;

  Future<void> load() async {
    loading = true;
    error = null;
    _notify();
    try {
      final s = await fetchCountSheet();
      sheet = s;
      lots
        ..clear()
        ..addAll(s.lines.map(LotCount.new));
      recountCount = 0;
    } on Object catch (e) {
      error = e;
    }
    loading = false;
    _notify();
  }

  /// Hao hụt đang nhập, cộng theo từng đơn vị gốc.
  Map<String, double> get lossByUnit {
    final out = <String, double>{};
    for (final l in lots) {
      if (l.hasLoss) out[l.baseUnit] = (out[l.baseUnit] ?? 0) + l.lossQty;
    }
    return out;
  }

  int get lossLotCount => lots.where((l) => l.hasLoss).length;

  /// "6 kg ở 2 lô", "4 kg, 3 bó ở 3 lô"; chưa có hao hụt thì chuỗi rỗng.
  String get lossText {
    final byUnit = lossByUnit;
    if (byUnit.isEmpty) return '';
    final parts = [for (final e in byUnit.entries) '${qty(e.value)} ${e.key}'];
    return '${parts.join(', ')} ở $lossLotCount lô';
  }

  void setCounted(LotCount lot, double? value) {
    lot
      ..countedQty = value
      ..serverError = null;
    _notify();
  }

  void setNote(LotCount lot, String note) {
    final hadNote = lot.note.trim().isNotEmpty;
    lot.note = note;
    if (lot.serverError != null && note.trim().isNotEmpty) {
      lot.serverError = null;
      _notify();
      return;
    }
    // Chỉ cần vẽ lại khi ô ghi chú chuyển giữa trống và có chữ.
    if (hadNote != note.trim().isNotEmpty) _notify();
  }

  /// Lỗi đầu tiên cần sửa trước khi chốt, null nếu ổn.
  (LotCount, String)? firstProblem() {
    for (final l in lots) {
      if (l.needsRecount) {
        return (l, 'Đếm lại lô ${l.name}: số trên sổ đã đổi.');
      }
      if (l.isEmpty) return (l, 'Nhập số đếm được cho lô ${l.name}.');
      if (l.isOver) return (l, l.overText);
      if (l.needsNote) return (l, 'Ghi chú hao hụt cho lô ${l.name}.');
    }
    return null;
  }

  /// `POST /shifts/current/close` với đủ mọi lô. Tạo `Idempotency-Key` ở lần bấm đầu
  /// và giữ tới khi chốt xong, để bấm lại sau khi mất mạng không chốt hai lần.
  /// Chốt xong thì đổi ca đang mở trong phiên đăng nhập sang ca mới.
  Future<CloseShiftResult> close() async {
    final key = _closeKey ??= ApiClient.newIdempotencyKey();
    final result = await closeShift([
      for (final l in lots) l.toLine(),
    ], idempotencyKey: key);
    _closeKey = null;
    AppSession.instance.setShift(SessionShift.fromJson(result.currentJson));
    return result;
  }

  /// 409 `STOCK_CHANGED`: số trên sổ đổi vì có đơn hoặc phiếu mới trong lúc đếm.
  /// Lấy số trên sổ mới (`meta.lots`, rồi bảng đếm tải lại), xóa số đếm cũ và đánh dấu
  /// các lô đó để đếm lại. Lô mới nhận trong lúc đếm được thêm vào, lô đã bán hết bị bỏ.
  Future<void> applyStockChanged(ApiException e) async {
    final raw = e.meta['lots'];
    final books = <int, double>{
      if (raw is List)
        for (final m in raw.whereType<Json>())
          m.integer('lot_id'): m.number('book_qty'),
    };
    try {
      // Tải lại bảng: số đơn, doanh thu mới cho hộp xác nhận và các lô mới nhận.
      final fresh = await fetchCountSheet();
      final byId = {for (final l in lots) l.lotId: l};
      final merged = <LotCount>[];
      for (final line in fresh.lines) {
        final old = byId.remove(line.lotId);
        merged.add(old ?? LotCount(line));
        if (old == null ||
            old.bookQty != line.bookQty ||
            books.containsKey(line.lotId)) {
          books[line.lotId] = line.bookQty;
        }
      }
      // Lô không còn trong bảng mới là lô đã bán hết.
      for (final id in byId.keys) {
        books[id] = 0;
      }
      sheet = fresh;
      lots
        ..clear()
        ..addAll(merged);
    } on ApiException {
      // Không tải lại được: dùng số trên sổ máy chủ vừa báo.
    }
    lots.removeWhere((l) => books[l.lotId] == 0);
    var marked = 0;
    for (final l in lots) {
      final book = books[l.lotId];
      if (book == null) continue;
      l
        ..bookQty = book
        ..countedQty = null
        ..recount = true
        ..serverError = null;
      marked++;
    }
    recountCount = marked;
    _notify();
  }

  /// 422 `COUNT_OUT_OF_RANGE`, `SHRINK_NOTE_REQUIRED`: gắn câu lỗi vào lô máy chủ nêu.
  /// Trả về lô đó (null nếu không tìm thấy).
  LotCount? applyLotError(ApiException e) {
    final id = e.meta.integerOrNull('lot_id');
    final i = lots.indexWhere((l) => l.lotId == id);
    if (i < 0) return null;
    final lot = lots[i]..serverError = e.message;
    final book = e.meta.numberOrNull('book_qty');
    if (book != null) lot.bookQty = book;
    _notify();
    return lot;
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}
