import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/paged.dart';
import '../../data/session.dart';
import 'shift_api.dart';

/// Ca đang mở và số liệu của màn F01, giữ bởi [ShiftOverviewNotifier].
///
/// - Chưa có [current], không có [error]: đang tải lần đầu (màn hiện khung xương).
/// - Chưa có [current], có [error]: tải lần đầu lỗi (màn hiện "Không tải được" và nút Thử lại).
/// - Có [current]: số đang hiện; [loading] là đang tải lại.
@immutable
class ShiftOverview {
  const ShiftOverview({this.current, this.error, this.loading = false});

  final CurrentShift? current;
  final Object? error;
  final bool loading;

  /// Đang tải lần đầu, chưa có gì để hiện.
  bool get isFirstLoad => current == null && error == null;
}

/// Ca đang mở của màn F01 (`GET /shifts/current`). Rời màn là bỏ.
final shiftOverviewProvider =
    NotifierProvider.autoDispose<ShiftOverviewNotifier, ShiftOverview>(
      ShiftOverviewNotifier.new,
    );

class ShiftOverviewNotifier extends Notifier<ShiftOverview> {
  /// Tăng mỗi lần tải: kết quả của lần tải cũ về muộn thì bỏ.
  int _ticket = 0;

  @override
  ShiftOverview build() {
    // Đổi tài khoản thì tải lại từ đầu.
    ref.watch(accountProvider);
    _ticket++;
    unawaited(Future.microtask(load));
    return const ShiftOverview(loading: true);
  }

  /// Tải (lại) ca đang mở, cùng cách báo lỗi với [PagedLoader.load]: chưa có số liệu mà lỗi
  /// thì lỗi nằm ở [ShiftOverview.error]; đã có thì giữ số đang hiện và trả lỗi về, để màn
  /// báo bằng thanh thông báo.
  Future<Object?> load() async {
    if (!ref.mounted) return null;
    final ticket = ++_ticket;
    state = ShiftOverview(current: state.current, loading: true);
    try {
      final current = await fetchCurrentShift();
      if (!ref.mounted || ticket != _ticket) return null;
      state = ShiftOverview(current: current);
      return null;
    } on Object catch (e) {
      if (!ref.mounted || ticket != _ticket) return null;
      if (state.current == null) {
        state = ShiftOverview(error: e);
        return null;
      }
      state = ShiftOverview(current: state.current);
      return e;
    }
  }
}

/// Các ca đã chốt ở bảng "Các ca trước" của màn F01 (`GET /shifts`), tải theo trang:
/// trang đầu khi mở màn, trang sau khi cuộn gần tới cuối. Rời màn là bỏ.
final shiftHistoryProvider =
    NotifierProvider.autoDispose<ShiftHistoryNotifier, Paged<ShiftHistory>>(
      ShiftHistoryNotifier.new,
    );

class ShiftHistoryNotifier extends Notifier<Paged<ShiftHistory>>
    with PagedLoader<ShiftHistory> {
  @override
  Paged<ShiftHistory> build() {
    // Đổi tài khoản thì tải lại từ đầu.
    ref.watch(accountProvider);
    return firstLoad();
  }

  @override
  Future<ShiftHistory> fetchPage(int page) => fetchClosedShifts(page: page);
}

/// Một lô phải đếm khi chốt ca. Số lượng theo đơn vị gốc của sản phẩm ([baseUnit]).
@immutable
class LotCount {
  LotCount(CountSheetLine line)
    : lotId = line.lotId,
      productName = line.productName,
      imageUrl = line.imageUrl,
      baseUnit = line.baseUnit,
      receivedAt = line.receivedAt,
      bookQty = line.bookQty,
      countedQty = line.bookQty,
      note = '',
      recount = false,
      serverError = null;

  const LotCount._({
    required this.lotId,
    required this.productName,
    required this.imageUrl,
    required this.baseUnit,
    required this.receivedAt,
    required this.bookQty,
    required this.countedQty,
    required this.note,
    required this.recount,
    required this.serverError,
  });

  final int lotId;
  final String productName;

  /// Ảnh sản phẩm (`image_url`), null khi đầu mối chưa tải ảnh.
  final String? imageUrl;
  final String baseUnit;
  final DateTime receivedAt;

  /// Tồn trên sổ (app điền sẵn vào ô đếm). Gửi lại đúng số này khi chốt ca.
  final double bookQty;

  /// Tồn đếm được. Null khi ô đếm đang trống.
  final double? countedQty;

  /// Ghi chú hao hụt.
  final String note;

  /// Số trên sổ đã đổi trong lúc đếm (409 `STOCK_CHANGED`): phải đếm lại lô này.
  final bool recount;

  /// Lỗi máy chủ báo riêng cho lô này (`COUNT_OUT_OF_RANGE`, `SHRINK_NOTE_REQUIRED`).
  final String? serverError;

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

  static const _keep = Object();

  LotCount _copy({
    double? bookQty,
    Object? countedQty = _keep,
    String? note,
    bool? recount,
    Object? serverError = _keep,
  }) => LotCount._(
    lotId: lotId,
    productName: productName,
    imageUrl: imageUrl,
    baseUnit: baseUnit,
    receivedAt: receivedAt,
    bookQty: bookQty ?? this.bookQty,
    countedQty: identical(countedQty, _keep)
        ? this.countedQty
        : countedQty as double?,
    note: note ?? this.note,
    recount: recount ?? this.recount,
    serverError: identical(serverError, _keep)
        ? this.serverError
        : serverError as String?,
  );
}

/// Một khoản chi khác đang nhập ở màn chốt ca: sạp tự đặt tên, nhập số tiền, ghi chú tùy chọn.
@immutable
class OtherExpense {
  const OtherExpense({
    required this.key,
    this.name = '',
    this.amount = 0,
    this.note = '',
  });

  /// Khóa của dòng trên màn (giữ ô nhập khi thêm, xóa dòng khác).
  final int key;
  final String name;
  final int amount;
  final String note;

  /// Dòng còn trống hết: bỏ qua, không gửi.
  bool get isBlank => name.trim().isEmpty && amount <= 0 && note.trim().isEmpty;
  bool get needsName => !isBlank && name.trim().isEmpty;
  bool get needsAmount => !isBlank && amount <= 0;

  OtherExpense copyWith({String? name, int? amount, String? note}) =>
      OtherExpense(
        key: key,
        name: name ?? this.name,
        amount: amount ?? this.amount,
        note: note ?? this.note,
      );
}

/// Bảng đếm tồn của màn chốt ca (F02, F03): bảng đã tải, số đang đếm và các khoản chi
/// đang nhập. Giữ bởi [CountSheetNotifier].
@immutable
class CountSheetModel {
  const CountSheetModel({
    this.sheet,
    this.lots = const [],
    this.loading = false,
    this.error,
    this.recountCount = 0,
    this.fixedExpenses = const {},
    this.otherExpenses = const [],
  });

  /// Bảng đếm tồn hiện trước bao nhiêu lô ("Hiện 6 trên 12 lô").
  static const firstPage = 6;

  final CountSheet? sheet;
  final List<LotCount> lots;
  final bool loading;
  final Object? error;

  /// Số lô vừa phải đếm lại sau lần chốt bị từ chối vì sổ đã đổi.
  final int recountCount;

  /// Số tiền đang nhập của ba khoản chi cố định (bốc xếp, cước xe, lương).
  final Map<ExpenseKind, int> fixedExpenses;

  /// Các khoản chi khác đang nhập, theo thứ tự thêm.
  final List<OtherExpense> otherExpenses;

  /// Tổng chi đang nhập.
  int get expensesTotal =>
      fixedExpenses.values.fold(0, (sum, v) => sum + v) +
      otherExpenses.fold(0, (sum, e) => sum + (e.isBlank ? 0 : e.amount));

  /// Tiền báo cáo: tổng doanh thu (tiền đã thu của ca) trừ tổng chi. Đây là số sạp nộp
  /// về đầu mối sau khi chốt.
  int get reportAmount => (sheet?.collected ?? 0) - expensesTotal;

  /// Các khoản chi gửi lên khi chốt: khoản cố định có số tiền, khoản khác không trống.
  List<ExpenseLine> get expenseLines => [
    for (final kind in ExpenseKind.fixed)
      if ((fixedExpenses[kind] ?? 0) > 0)
        ExpenseLine(kind: kind, amount: fixedExpenses[kind]!),
    for (final e in otherExpenses)
      if (!e.isBlank)
        ExpenseLine(
          kind: ExpenseKind.other,
          name: e.name,
          amount: e.amount,
          note: e.note,
        ),
  ];

  /// Số khoản chi sẽ gửi.
  int get expenseCount => expenseLines.length;

  /// Khoản chi khác đầu tiên còn thiếu tên hoặc số tiền, null nếu ổn.
  (OtherExpense, String)? expenseProblem() {
    for (final e in otherExpenses) {
      if (e.needsName) return (e, 'Nhập tên cho khoản chi khác.');
      if (e.needsAmount) {
        return (e, 'Nhập số tiền đã chi cho khoản ${e.name.trim()}.');
      }
    }
    return null;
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

  static const _keep = Object();

  CountSheetModel _copy({
    CountSheet? sheet,
    List<LotCount>? lots,
    bool? loading,
    Object? error = _keep,
    int? recountCount,
    Map<ExpenseKind, int>? fixedExpenses,
    List<OtherExpense>? otherExpenses,
  }) => CountSheetModel(
    sheet: sheet ?? this.sheet,
    lots: lots ?? this.lots,
    loading: loading ?? this.loading,
    error: identical(error, _keep) ? this.error : error,
    recountCount: recountCount ?? this.recountCount,
    fixedExpenses: fixedExpenses ?? this.fixedExpenses,
    otherExpenses: otherExpenses ?? this.otherExpenses,
  );
}

/// Bảng đếm tồn của một màn chốt ca đang mở. Khóa là màn giữ bảng: `/ca/chot` và
/// `/ca/chot/xac-nhan` nằm chồng lên nhau, mỗi màn đếm một bảng riêng. Đóng màn là bỏ số đang đếm.
final countSheetProvider = NotifierProvider.autoDispose
    .family<CountSheetNotifier, CountSheetModel, Object>(
      CountSheetNotifier.new,
    );

/// Tải bảng đếm (`GET /shifts/current/count-sheet`), giữ số đếm, gửi chốt ca.
class CountSheetNotifier extends Notifier<CountSheetModel> {
  CountSheetNotifier(this.owner);

  /// Màn đang giữ bảng đếm này.
  final Object owner;

  /// Mã `Idempotency-Key` của lần chốt ca, giữ tới khi chốt xong.
  String? _closeKey;

  /// Khóa của dòng chi khác thêm sau cùng.
  int _expenseKey = 0;

  @override
  CountSheetModel build() {
    _closeKey = null;
    _expenseKey = 0;
    unawaited(Future.microtask(load));
    return const CountSheetModel(loading: true);
  }

  Future<void> load() async {
    if (!ref.mounted) return;
    state = state._copy(loading: true, error: null);
    try {
      final s = await fetchCountSheet();
      if (!ref.mounted) return;
      state = CountSheetModel(
        sheet: s,
        lots: s.lines.map(LotCount.new).toList(),
        // Tải lại bảng thì giữ các khoản chi đang nhập.
        fixedExpenses: state.fixedExpenses,
        otherExpenses: state.otherExpenses,
      );
    } on Object catch (e) {
      if (!ref.mounted) return;
      state = state._copy(loading: false, error: e);
    }
  }

  void setCounted(int lotId, double? value) =>
      _change(lotId, (l) => l._copy(countedQty: value, serverError: null));

  void setNote(int lotId, String note) => _change(
    lotId,
    // Lỗi "thiếu ghi chú" của máy chủ hết khi đã có chữ.
    (l) => l.serverError != null && note.trim().isNotEmpty
        ? l._copy(note: note, serverError: null)
        : l._copy(note: note),
  );

  /// Số tiền của một khoản chi cố định; 0 là không chi.
  void setFixedExpense(ExpenseKind kind, int amount) {
    final next = {...state.fixedExpenses};
    if (amount > 0) {
      next[kind] = amount;
    } else {
      next.remove(kind);
    }
    state = state._copy(fixedExpenses: next);
  }

  /// Thêm một dòng chi khác còn trống, trả về khóa của dòng.
  int addOtherExpense() {
    final key = ++_expenseKey;
    state = state._copy(
      otherExpenses: [
        ...state.otherExpenses,
        OtherExpense(key: key),
      ],
    );
    return key;
  }

  void setOtherExpense(int key, {String? name, int? amount, String? note}) {
    state = state._copy(
      otherExpenses: [
        for (final e in state.otherExpenses)
          e.key == key ? e.copyWith(name: name, amount: amount, note: note) : e,
      ],
    );
  }

  void removeOtherExpense(int key) {
    state = state._copy(
      otherExpenses: [
        for (final e in state.otherExpenses)
          if (e.key != key) e,
      ],
    );
  }

  void _change(int lotId, LotCount Function(LotCount lot) change) {
    final i = state.lots.indexWhere((l) => l.lotId == lotId);
    if (i < 0) return;
    state = state._copy(lots: [...state.lots]..[i] = change(state.lots[i]));
  }

  /// `POST /shifts/current/close` với đủ mọi lô và các khoản chi. Tạo `Idempotency-Key` ở lần bấm đầu
  /// và giữ tới khi chốt xong, để bấm lại sau khi mất mạng không chốt hai lần.
  /// Chốt xong thì đổi ca đang mở trong phiên đăng nhập sang ca mới.
  Future<CloseShiftResult> close() async {
    final key = _closeKey ??= ApiClient.newIdempotencyKey();
    // Lấy trước khi chờ máy chủ: chốt xong vẫn đổi được ca trong phiên dù màn đã đóng.
    final session = ref.read(sessionProvider.notifier);
    final result = await closeShift(
      [for (final l in state.lots) l.toLine()],
      expenses: state.expenseLines,
      idempotencyKey: key,
    );
    _closeKey = null;
    session.setShift(SessionShift.fromJson(result.currentJson));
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
    CountSheet? sheet;
    List<LotCount>? merged;
    try {
      // Tải lại bảng: số đơn, doanh thu mới cho hộp xác nhận và các lô mới nhận.
      final fresh = await fetchCountSheet();
      if (!ref.mounted) return;
      final byId = {for (final l in state.lots) l.lotId: l};
      merged = <LotCount>[];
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
    } on ApiException {
      // Không tải lại được: dùng số trên sổ máy chủ vừa báo.
      if (!ref.mounted) return;
    }
    final lots = <LotCount>[];
    var marked = 0;
    for (final l in merged ?? state.lots) {
      final book = books[l.lotId];
      if (book == null) {
        lots.add(l);
      } else if (book != 0) {
        lots.add(
          l._copy(
            bookQty: book,
            countedQty: null,
            recount: true,
            serverError: null,
          ),
        );
        marked++;
      }
    }
    state = state._copy(sheet: sheet, lots: lots, recountCount: marked);
  }

  /// 422 `COUNT_OUT_OF_RANGE`, `SHRINK_NOTE_REQUIRED`: gắn câu lỗi vào lô máy chủ nêu.
  /// Trả về lô đó (null nếu không tìm thấy).
  LotCount? applyLotError(ApiException e) {
    final id = e.meta.integerOrNull('lot_id');
    final i = state.lots.indexWhere((l) => l.lotId == id);
    if (i < 0) return null;
    final lot = state.lots[i]._copy(
      serverError: e.message,
      bookQty: e.meta.numberOrNull('book_qty'),
    );
    state = state._copy(lots: [...state.lots]..[i] = lot);
    return lot;
  }
}
