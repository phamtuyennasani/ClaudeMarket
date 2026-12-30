import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/paged.dart';
import '../../data/offline/local_store.dart';
import '../../data/offline/network.dart';
import '../../data/offline/outbox.dart';
import '../../data/offline/snapshot.dart';
import '../../data/session.dart';
import 'shift_api.dart';
import '../../widgets/supplier_text.dart';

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
      // Ca đã chốt ở máy khác (hoặc ca chưa có giao dịch vừa đổi tên): phiên còn giữ ca cũ.
      final known = ref.read(sessionProvider).shift;
      if (known == null ||
          known.id < current.shift.id ||
          (known.id == current.shift.id && known.name != current.shift.name)) {
        ref.read(sessionProvider.notifier).refreshMeQuietly();
      }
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
      supplierName = line.supplierName,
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
    required this.supplierName,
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

  /// Nhà cung cấp hàng của lô, null khi lô không ghi.
  final String? supplierName;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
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

  /// "Cà tím (Vườn rau Đà Lạt)".
  String get label => productLabel(productName, supplierName);

  /// "Cà tím (Vườn rau Đà Lạt) nhận 05/12".
  String get name => '$label nhận ${dayMonth(receivedAt)}';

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
      '$label: số đếm phải từ 0 tới tồn trên sổ (${qty(bookQty)} $baseUnit). '
      'Nếu thừa hàng, báo thương lái điều chỉnh tồn.';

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
    supplierName: supplierName,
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

/// Một khoản chi khác đang nhập ở màn chốt ca: vựa tự đặt tên, nhập số tiền, ghi chú tùy chọn.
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

/// Bảng đếm tồn của màn chốt ca (F02, F03): bảng đã tải, số đang đếm, các khoản chi và ghi chú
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
    this.closeNote = '',
    this.offlineAt,
    this.savedDraft,
    this.savingDraft = false,
  });

  /// Bảng đếm tồn hiện trước bao nhiêu lô ("Hiện 6 trên 12 lô").
  static const firstPage = 6;

  /// Mất mạng: bảng đếm dựng trên máy từ bản chụp tải lúc này (số trên sổ đã trừ các đơn chờ
  /// gửi, chưa có số tiền của ca). Đếm và ghi chi được, chốt ca thì cần mạng. `null` là bảng
  /// của máy chủ.
  final DateTime? offlineAt;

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

  /// Ghi chú đang nhập cho cả ca, không bắt buộc; gửi về thương lái cùng lệnh chốt.
  final String closeNote;

  /// Bản nháp khoản chi trên máy chủ lần gần nhất app biết (tải bảng hoặc vừa bấm "Lưu nháp").
  final ExpenseDraft? savedDraft;

  /// Đang gửi "Lưu nháp".
  final bool savingDraft;

  /// Các khoản chi hoặc ghi chú đang nhập khác bản nháp trên máy chủ (chưa lưu nháp lần nào thì là
  /// có đang nhập gì hay không).
  bool get draftChanged {
    final saved = savedDraft;
    if (closeNote.trim() != (saved?.note ?? '').trim()) return true;
    final now = [
      for (final e in expenseLines)
        _expenseSig(e.kind, e.name, e.amount, e.note),
    ];
    if (saved == null) return now.isNotEmpty;
    final before = [
      for (final e in saved.expenses)
        _expenseSig(e.kind, e.name, e.amount, e.note),
    ];
    return !listEquals(now, before);
  }

  /// Một khoản chi dạng so được: khoản cố định không có tên riêng.
  static String _expenseSig(
    ExpenseKind kind,
    String? name,
    int amount,
    String? note,
  ) => jsonEncode([
    kind.code,
    kind == ExpenseKind.other ? (name ?? '').trim() : '',
    amount,
    (note ?? '').trim(),
  ]);

  /// Tổng chi đang nhập.
  int get expensesTotal =>
      fixedExpenses.values.fold(0, (sum, v) => sum + v) +
      otherExpenses.fold(0, (sum, e) => sum + (e.isBlank ? 0 : e.amount));

  /// Tiền báo cáo: tổng doanh thu (tiền đã thu của ca) trừ tổng chi. Đây là số vựa nộp
  /// về thương lái sau khi chốt.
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
    String? closeNote,
    ExpenseDraft? savedDraft,
    bool? savingDraft,
  }) => CountSheetModel(
    sheet: sheet ?? this.sheet,
    lots: lots ?? this.lots,
    loading: loading ?? this.loading,
    error: identical(error, _keep) ? this.error : error,
    recountCount: recountCount ?? this.recountCount,
    fixedExpenses: fixedExpenses ?? this.fixedExpenses,
    otherExpenses: otherExpenses ?? this.otherExpenses,
    closeNote: closeNote ?? this.closeNote,
    offlineAt: offlineAt,
    savedDraft: savedDraft ?? this.savedDraft,
    savingDraft: savingDraft ?? this.savingDraft,
  );
}

/// Số đã đếm của một lô trong bản nháp: số trên sổ lúc đếm, số đếm được, ghi chú.
typedef _Counted = ({double book, double? counted, String note});

/// Bản nháp đếm tồn và khoản chi giữ trên máy ([LocalStore], đã mã hóa) dưới
/// [CountSheetNotifier.draftKey]: đếm trước lúc mất mạng, rời màn giữa chừng hay tắt app vẫn
/// còn. Chỉ dùng lại cho đúng tài khoản, vựa và ca đã đếm.
@immutable
class _CountDraft {
  const _CountDraft({
    required this.lots,
    required this.fixed,
    required this.other,
    required this.note,
    this.expenseBase,
  });

  /// Lô có số đếm khác số trên sổ, ô đếm trống hoặc có ghi chú, theo mã lô.
  final Map<int, _Counted> lots;
  final Map<ExpenseKind, int> fixed;
  final List<({String name, int amount, String note})> other;

  /// Ghi chú cho cả ca.
  final String note;

  /// `saved_at` của bản nháp trên máy chủ mà các khoản chi và ghi chú trên máy dựa theo (lần tải hoặc lần
  /// "Lưu nháp" gần nhất). Máy chủ có bản nháp khác (máy khác vừa lưu) thì lấy bản của máy chủ.
  final String? expenseBase;
}

/// Bảng đếm tồn của một màn chốt ca đang mở. Khóa là màn giữ bảng: `/ca/chot` và
/// `/ca/chot/xac-nhan` nằm chồng lên nhau, mỗi màn đếm một bảng riêng. Đóng màn là bỏ số đang đếm.
final countSheetProvider = NotifierProvider.autoDispose
    .family<CountSheetNotifier, CountSheetModel, Object>(
      CountSheetNotifier.new,
    );

/// Tải bảng đếm (`GET /shifts/current/count-sheet`), giữ số đếm, gửi chốt ca.
///
/// Mất mạng thì dựng bảng trên máy từ bản chụp ([CountSheetModel.offlineAt]): vựa đếm trước
/// được, chốt ca thì cần mạng. Số đếm và khoản chi lưu nháp trên máy ([draftKey]) mỗi lần đổi;
/// mở lại màn (hoặc có mạng lại, bảng của máy chủ về) thì điền lại, lô nào số trên sổ đã đổi
/// thì phải đếm lại. Chốt xong thì bỏ nháp.
///
/// Khoản chi còn lưu nháp được trên máy chủ ([saveDraft], nút "Lưu nháp"): vựa ghi chi trong
/// ngày, máy nào, tài khoản nào của vựa mở màn chốt ca cũng điền sẵn. Mở màn mà bản nháp trên
/// máy chủ khác bản máy này dựa theo ([_CountDraft.expenseBase]) thì lấy khoản chi của máy chủ.
class CountSheetNotifier extends Notifier<CountSheetModel> {
  CountSheetNotifier(this.owner);

  static const draftKey = 'offline.count_draft.v1';

  /// Đổi số rồi chừng này mới ghi nháp xuống máy (gõ liền nhiều phím chỉ ghi một lần).
  static const saveDelay = Duration(milliseconds: 400);

  /// Màn đang giữ bảng đếm này.
  final Object owner;

  /// Mã `Idempotency-Key` của lần chốt ca, giữ tới khi chốt xong.
  String? _closeKey;

  /// Khóa của dòng chi khác thêm sau cùng.
  int _expenseKey = 0;

  /// `saved_at` của bản nháp khoản chi trên máy chủ mà số đang nhập dựa theo.
  String? _expenseBase;

  Timer? _saveTimer;

  /// Nháp chờ ghi xuống máy; đóng màn trước khi hết [saveDelay] thì ghi ngay.
  String? _pendingDraft;
  late LocalStore _store;

  @override
  CountSheetModel build() {
    _closeKey = null;
    _expenseKey = 0;
    _expenseBase = null;
    _store = ref.read(localStoreProvider);
    ref.onDispose(() {
      _saveTimer?.cancel();
      final draft = _pendingDraft;
      if (draft != null) unawaited(_write(_store, draft));
    });
    // Đang đếm theo bảng trên máy mà có mạng lại: lấy bảng của máy chủ, giữ số đã đếm.
    ref.listen(networkProvider, (before, online) {
      if (online && before == false && state.offlineAt != null) {
        unawaited(load());
      }
    });
    unawaited(Future.microtask(load));
    return const CountSheetModel(loading: true);
  }

  Future<void> load() async {
    if (!ref.mounted) return;
    state = state._copy(loading: true, error: null);
    if (!ref.read(networkProvider) && await _loadOffline()) return;
    try {
      final s = await fetchCountSheet();
      if (!ref.mounted) return;
      await _apply(s);
    } on Object catch (e) {
      if (!ref.mounted) return;
      if (e is ApiException && e.isNetwork && await _loadOffline()) return;
      state = state._copy(loading: false, error: e);
    }
  }

  /// Tải lại bảng mà không đổi màn sang khung đang tải: vừa nhập giá cho đơn chưa chốt giá xong thì
  /// tiền của ca và danh sách đơn đổi, số đã đếm giữ nguyên. Tải không được thì giữ bảng đang hiện,
  /// lúc chốt máy chủ kiểm lại.
  Future<void> refresh() async {
    try {
      final s = await fetchCountSheet();
      if (ref.mounted) await _apply(s);
    } on ApiException {
      // Bỏ qua.
    }
  }

  /// Mất mạng: bảng đếm từ bản chụp trên máy (các lô còn hàng, số trên sổ đã trừ đơn chờ gửi,
  /// cộng lô nhận lúc mất mạng). `false` khi máy chưa có bản chụp.
  Future<bool> _loadOffline() async {
    final view = ref.read(offlineViewProvider);
    final shift = ref.read(sessionProvider).shift;
    if (view == null || shift == null) return false;
    final lines = [
      for (final p in view.products)
        for (final l in p.objList('lots'))
          CountSheetLine(
            lotId: l.integer('id'),
            productName: p.str('name'),
            supplierName: l.supplierName,
            imageUrl: p.strOrNull('image_url'),
            baseUnit: p.strOrNull('base_unit') ?? 'kg',
            receivedAt: l.date('received_at'),
            bookQty: l.number('remaining_qty'),
          ),
    ];
    final sheet = CountSheet(
      shift: ShiftInfo(
        id: shift.id,
        name: shift.name,
        isOpen: true,
        openedAt: shift.openedAt,
        closedAt: null,
        closedBy: null,
        ordersCount: shift.ordersCount,
        revenue: shift.revenue,
        collected: shift.collected,
        shrinkQty: 0,
      ),
      ordersCount: shift.ordersCount,
      revenue: shift.revenue,
      collected: shift.collected,
      lines: lines,
    );
    await _apply(sheet, offlineAt: view.snapshot.fetchedAt);
    return true;
  }

  /// Hiện bảng [s] với số đã đếm: lần tải đầu lấy từ nháp trên máy, các lần sau (tải lại, có
  /// mạng lại) lấy từ số đang hiện. Lô mà số trên sổ đã đổi so với lúc đếm thì phải đếm lại.
  ///
  /// Tải lại bảng đang hiện thì xét mọi lô, kể cả lô còn để nguyên số app điền sẵn: người đếm
  /// đang nhìn số cũ trên màn, số trên sổ đổi mà lặng lẽ lấy số mới thì ô đếm hiện một số, lúc
  /// chốt lại gửi số khác (cùng cách với 409 `STOCK_CHANGED`, [applyStockChanged]).
  Future<void> _apply(CountSheet s, {DateTime? offlineAt}) async {
    // Ca đang đếm đã chốt ở máy khác: bảng này là của ca mới, không mang số đếm cũ sang.
    final first = state.sheet == null || state.sheet!.shift.id != s.shift.id;
    final draft = first ? await _readDraft(s.shift.id) : _fromState(all: true);
    if (!ref.mounted) return;
    final outbox = ref.read(outboxProvider.notifier);
    // Lô nhận lúc mất mạng đã có mã thật: số đếm theo mã tạm chuyển sang mã thật.
    int real(int lotId) => outbox.resolvedLotId(lotId) ?? lotId;
    final saved = <int, _Counted>{
      for (final e in draft?.lots.entries ?? const <MapEntry<int, _Counted>>[])
        real(e.key): e.value,
    };
    // Lô đang ghi "Đếm lại" từ trước thì tải lại bảng vẫn ghi vậy.
    final flagged = {
      if (!first)
        for (final l in state.lots)
          if (l.recount) real(l.lotId),
    };
    final lots = <LotCount>[];
    for (final line in s.lines) {
      final lot = LotCount(line);
      final c = saved[line.lotId];
      if (c == null) {
        lots.add(lot);
      } else if (c.book == line.bookQty) {
        lots.add(
          lot._copy(
            countedQty: c.counted,
            note: c.note,
            recount: flagged.contains(line.lotId),
          ),
        );
      } else {
        lots.add(lot._copy(countedQty: null, note: c.note, recount: true));
      }
    }
    final recount = lots.where((l) => l.needsRecount).length;
    // Lần tải đầu: máy chủ có bản nháp khoản chi khác bản máy này dựa theo (máy khác, người khác
    // vừa lưu, hoặc máy này chưa có nháp) thì lấy khoản chi của máy chủ; không thì lấy số trên
    // máy (có thể đã sửa thêm sau lần lưu nháp).
    final server = s.expenseDraft;
    final fromServer =
        first && server != null && draft?.expenseBase != server.savedAtRaw;
    if (first) _expenseBase = server?.savedAtRaw ?? draft?.expenseBase;
    final Map<ExpenseKind, int> fixed;
    final List<OtherExpense> other;
    final String note;
    if (fromServer) {
      note = server.note ?? '';
      fixed = {
        for (final e in server.expenses)
          if (e.kind != ExpenseKind.other && e.amount > 0) e.kind: e.amount,
      };
      other = [
        for (final e in server.expenses)
          if (e.kind == ExpenseKind.other)
            OtherExpense(
              key: ++_expenseKey,
              name: e.name,
              amount: e.amount,
              note: e.note ?? '',
            ),
      ];
    } else if (first) {
      note = draft?.note ?? '';
      fixed = draft?.fixed ?? const {};
      other = [
        for (final e in draft?.other ?? const [])
          OtherExpense(
            key: ++_expenseKey,
            name: e.name,
            amount: e.amount,
            note: e.note,
          ),
      ];
    } else {
      // Tải lại bảng thì giữ nguyên các khoản chi và ghi chú đang nhập (cùng khóa dòng, ô nhập còn
      // nguyên).
      note = state.closeNote;
      fixed = state.fixedExpenses;
      other = state.otherExpenses;
    }
    state = CountSheetModel(
      sheet: s,
      lots: lots,
      recountCount: recount,
      fixedExpenses: fixed,
      otherExpenses: other,
      closeNote: note,
      offlineAt: offlineAt,
      savedDraft: server ?? state.savedDraft,
      savingDraft: state.savingDraft,
    );
    if (recount > 0 || fromServer) _scheduleSave();
  }

  /// Số đang hiện, dạng nháp (để tải lại bảng mà không mất số đã đếm). Nháp ghi xuống máy chỉ
  /// giữ lô người đếm đã sửa; [all] lấy mọi lô (tải lại bảng đang hiện, xem [_apply]).
  _CountDraft _fromState({bool all = false}) => _CountDraft(
    lots: {
      for (final l in state.lots)
        if (all || l.countedQty != l.bookQty || l.note.trim().isNotEmpty)
          l.lotId: (book: l.bookQty, counted: l.countedQty, note: l.note),
    },
    fixed: state.fixedExpenses,
    other: [
      for (final e in state.otherExpenses)
        if (!e.isBlank) (name: e.name, amount: e.amount, note: e.note),
    ],
    note: state.closeNote,
    expenseBase: _expenseBase,
  );

  /// Nháp trên máy của đúng tài khoản, vựa và ca [shiftId]; không có hoặc không đọc được thì
  /// `null`.
  Future<_CountDraft?> _readDraft(int shiftId) async {
    final session = ref.read(sessionProvider);
    try {
      final raw = await _store.read(draftKey);
      if (raw == null) return null;
      final j = jsonDecode(raw) as Json;
      if (j.integerOrNull('user_id') != session.userId ||
          j.integerOrNull('stall_id') != session.stallId ||
          j.integerOrNull('shift_id') != shiftId) {
        return null;
      }
      return _CountDraft(
        lots: {
          for (final l in j.objList('lots'))
            l.integer('lot_id'): (
              book: l.number('book'),
              counted: l.numberOrNull('counted'),
              note: l.strOrNull('note') ?? '',
            ),
        },
        fixed: {
          for (final e in j.obj('fixed').entries)
            ExpenseKind.fromCode(e.key): (e.value as num).toInt(),
        },
        other: [
          for (final e in j.objList('other'))
            (
              name: e.strOrNull('name') ?? '',
              amount: e.integerOrNull('amount') ?? 0,
              note: e.strOrNull('note') ?? '',
            ),
        ],
        note: j.strOrNull('close_note') ?? '',
        expenseBase: j.strOrNull('expense_base'),
      );
    } on Object {
      return null;
    }
  }

  /// Hẹn ghi nháp xuống máy sau [saveDelay].
  void _scheduleSave() {
    final sheet = state.sheet;
    final session = ref.read(sessionProvider);
    if (sheet == null) return;
    final d = _fromState();
    _pendingDraft = jsonEncode({
      'user_id': session.userId,
      'stall_id': session.stallId,
      'shift_id': sheet.shift.id,
      'saved_at': DateTime.now().toIso8601String(),
      'lots': [
        for (final e in d.lots.entries)
          {
            'lot_id': e.key,
            'book': e.value.book,
            'counted': e.value.counted,
            'note': e.value.note,
          },
      ],
      'fixed': {for (final e in d.fixed.entries) e.key.code: e.value},
      'other': [
        for (final e in d.other)
          {'name': e.name, 'amount': e.amount, 'note': e.note},
      ],
      'close_note': d.note,
      'expense_base': d.expenseBase,
    });
    _saveTimer?.cancel();
    _saveTimer = Timer(saveDelay, () {
      final draft = _pendingDraft;
      _pendingDraft = null;
      if (draft != null) unawaited(_write(_store, draft));
    });
  }

  /// Ghi nháp; không ghi được thì thôi (chỉ là nháp, số vẫn đang trên màn).
  static Future<void> _write(LocalStore store, String? draft) async {
    try {
      await store.write(draftKey, draft);
    } on Object {
      // Bỏ qua.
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
    _scheduleSave();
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
    _scheduleSave();
  }

  void removeOtherExpense(int key) {
    state = state._copy(
      otherExpenses: [
        for (final e in state.otherExpenses)
          if (e.key != key) e,
      ],
    );
    _scheduleSave();
  }

  /// Ghi chú cho cả ca.
  void setCloseNote(String note) {
    state = state._copy(closeNote: note);
    _scheduleSave();
  }

  void _change(int lotId, LotCount Function(LotCount lot) change) {
    final i = state.lots.indexWhere((l) => l.lotId == lotId);
    if (i < 0) return;
    state = state._copy(lots: [...state.lots]..[i] = change(state.lots[i]));
    _scheduleSave();
  }

  /// "Lưu nháp": gửi các khoản chi và ghi chú đang nhập lên máy chủ
  /// (`PUT /shifts/current/expense-draft`), chưa chốt ca. Khoản khác còn thiếu tên hay số tiền vẫn lưu, lúc chốt mới bắt đủ.
  Future<ExpenseDraft> saveDraft() async {
    state = state._copy(savingDraft: true);
    try {
      final saved = await saveExpenseDraft(
        state.expenseLines,
        note: state.closeNote,
      );
      if (ref.mounted) {
        _expenseBase = saved.savedAtRaw;
        state = state._copy(savingDraft: false, savedDraft: saved);
        // Nháp trên máy ghi lại bản máy chủ vừa lưu.
        _scheduleSave();
      }
      return saved;
    } on Object {
      if (ref.mounted) state = state._copy(savingDraft: false);
      rethrow;
    }
  }

  /// `POST /shifts/current/close` với đủ mọi lô, các khoản chi và ghi chú. Tạo `Idempotency-Key` ở lần bấm đầu
  /// và giữ tới khi chốt xong, để bấm lại sau khi mất mạng không chốt hai lần.
  /// Chốt xong thì đổi ca đang mở trong phiên đăng nhập sang ca mới.
  Future<CloseShiftResult> close() async {
    final key = _closeKey ??= ApiClient.newIdempotencyKey();
    // Lấy trước khi chờ máy chủ: chốt xong vẫn đổi được ca trong phiên dù màn đã đóng.
    final session = ref.read(sessionProvider.notifier);
    final result = await closeShift(
      [for (final l in state.lots) l.toLine()],
      shiftId: state.sheet!.shift.id,
      expenses: state.expenseLines,
      note: state.closeNote,
      idempotencyKey: key,
    );
    _closeKey = null;
    // Chốt xong: bỏ nháp đếm của ca vừa chốt.
    _saveTimer?.cancel();
    _pendingDraft = null;
    unawaited(_write(_store, null));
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
      if (fresh.shift.id != state.sheet?.shift.id) return _apply(fresh);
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
    _scheduleSave();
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
