import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/paged.dart';
import '../../data/shift_name.dart';
import '../../widgets/supplier_text.dart';

/// Loại khoản vựa chi trong ca. Ba khoản cố định ([fixed]) vựa chỉ nhập số tiền;
/// khoản khác ([other]) vựa tự đặt tên.
enum ExpenseKind {
  loading('loading', 'Bốc xếp'),
  freight('freight', 'Cước xe'),
  wage('wage', 'Lương'),
  other('other', 'Khoản khác');

  const ExpenseKind(this.code, this.label);

  /// Mã gửi lên và nhận về (`kind`).
  final String code;
  final String label;

  /// Ba khoản cố định, theo thứ tự hiện trên màn chốt ca.
  static const fixed = [loading, freight, wage];

  static ExpenseKind fromCode(String code) =>
      values.firstWhere((k) => k.code == code, orElse: () => other);
}

/// Một khoản vựa đã chi trong ca (`expenses` của ca đã chốt).
class ShiftExpense {
  const ShiftExpense({
    required this.kind,
    required this.name,
    required this.amount,
    this.note,
  });

  factory ShiftExpense.fromJson(Json j) => ShiftExpense(
    kind: ExpenseKind.fromCode(j.str('kind')),
    name: j.str('name'),
    amount: j.integer('amount'),
    note: j.strOrNull('note'),
  );

  final ExpenseKind kind;

  /// Tên khoản: tên loại với khoản cố định, tên vựa đặt với khoản khác.
  final String name;
  final int amount;
  final String? note;
}

/// Khoản chi và ghi chú đã lưu nháp trên máy chủ cho ca đang mở (`expense_draft`): bấm "Lưu nháp"
/// ở màn chốt ca, máy nào mở màn chốt ca của ca đó cũng điền sẵn. Chưa phải khoản chi của ca.
class ExpenseDraft {
  const ExpenseDraft({
    required this.expenses,
    required this.total,
    required this.savedAt,
    required this.savedAtRaw,
    this.note,
    this.savedBy,
  });

  factory ExpenseDraft.fromJson(Json j) => ExpenseDraft(
    expenses: j.listOf('expenses', ShiftExpense.fromJson),
    total: j.integerOrNull('total') ?? 0,
    savedAt: j.dateOrNull('saved_at'),
    savedAtRaw: j.strOrNull('saved_at'),
    note: j.strOrNull('note'),
    savedBy: j.strOrNull('saved_by'),
  );

  /// Khoản khác có thể còn thiếu tên ([ShiftExpense.name] rỗng) hoặc số tiền (0).
  final List<ShiftExpense> expenses;
  final int total;
  final DateTime? savedAt;

  /// `saved_at` nguyên văn của máy chủ: nháp trên máy ghi lại để biết đã có ai lưu bản mới hơn.
  final String? savedAtRaw;

  /// Ghi chú chốt ca lưu cùng bản nháp.
  final String? note;

  /// Tên người lưu gần nhất.
  final String? savedBy;
}

/// Một ca làm việc của vựa (`Present::shift` trong API).
class ShiftInfo {
  const ShiftInfo({
    required this.id,
    required this.name,
    this.dueAt,
    required this.isOpen,
    required this.openedAt,
    required this.closedAt,
    required this.closedBy,
    required this.ordersCount,
    required this.revenue,
    required this.collected,
    required this.shrinkQty,
    this.shrinkByUnit,
    this.expensesTotal = 0,
    this.expenses,
    this.closeNote,
    this.confirmStatus,
    this.dueAmount,
    this.receivedAmount,
    this.confirmNote,
  });

  factory ShiftInfo.fromJson(Json j) => ShiftInfo(
    id: j.integer('id'),
    name: ShiftName.fromJson(j),
    dueAt: j.dateOrNull('due_at'),
    isOpen: j.str('status') == 'open',
    openedAt: j.dateOrNull('opened_at'),
    closedAt: j.dateOrNull('closed_at'),
    closedBy: j.strOrNull('closed_by'),
    ordersCount: j.integerOrNull('orders_count') ?? 0,
    revenue: j.integerOrNull('revenue') ?? 0,
    collected: j.integerOrNull('collected') ?? 0,
    shrinkQty: j.numberOrNull('shrink_qty') ?? 0,
    shrinkByUnit: j['shrink_by_unit'] == null
        ? null
        : [
            for (final u in j.objList('shrink_by_unit'))
              (unit: u.str('unit'), qty: u.number('qty')),
          ],
    expensesTotal: j.integerOrNull('expenses_total') ?? 0,
    expenses: j['expenses'] == null
        ? null
        : j.listOf('expenses', ShiftExpense.fromJson),
    closeNote: j.strOrNull('close_note'),
    confirmStatus: j.strOrNull('confirm_status'),
    dueAmount: j.integerOrNull('due_amount'),
    receivedAmount: j.integerOrNull('received_amount'),
    confirmNote: j.strOrNull('confirm_note'),
  );

  final int id;
  final ShiftName name;

  /// Từ lúc này thì chốt được; `null` với máy chủ cũ.
  final DateTime? dueAt;
  final bool isOpen;
  final DateTime? openedAt;
  final DateTime? closedAt;

  /// Tên người chốt ca.
  final String? closedBy;
  final int ordersCount;

  /// Doanh thu, gồm cả ghi nợ.
  final int revenue;
  final int collected;

  /// Tổng hao hụt khi chốt ca, cộng chung mọi đơn vị gốc (kg lẫn bó):
  /// chỉ dùng để biết có hao hụt hay không. Hiện số thì dùng [shrinkByUnit].
  final double shrinkQty;

  /// Hao hụt khi chốt ca theo từng đơn vị gốc. `null` với ca đang mở,
  /// hoặc máy chủ cũ chưa trả `shrink_by_unit`.
  final List<({String unit, double qty})>? shrinkByUnit;

  /// Tổng các khoản vựa chi trong ca, ghi lúc chốt. 0 với ca đang mở hoặc máy chủ cũ.
  final int expensesTotal;

  /// Các khoản chi của ca đã chốt, theo thứ tự vựa nhập. `null` khi máy chủ không trả.
  final List<ShiftExpense>? expenses;

  /// Ghi chú của vựa cho cả ca, gửi lúc chốt. `null` khi không ghi, ca đang mở hoặc máy chủ cũ.
  final String? closeNote;

  /// Thương lái xác nhận ca: `pending` khi ca đã chốt và chờ thương lái nhận tiền,
  /// `confirmed` khi đã xác nhận. `null` với ca đang mở hoặc máy chủ cũ.
  final String? confirmStatus;

  /// Tiền vựa phải nộp về thương lái (tiền báo cáo): tiền đã thu của ca trừ tổng chi,
  /// tính lúc chốt.
  final int? dueAmount;

  /// Tiền thương lái thực nhận, có sau khi xác nhận.
  final int? receivedAmount;

  /// Ghi chú của thương lái lúc xác nhận.
  final String? confirmNote;

  bool get isConfirmed => confirmStatus == 'confirmed';
  bool get isPendingConfirm => confirmStatus == 'pending';

  /// Thực nhận trừ phải nộp; âm là thiếu. `null` khi chưa xác nhận.
  int? get confirmDiff => isConfirmed && receivedAmount != null
      ? receivedAmount! - (dueAmount ?? collected)
      : null;

  /// "thiếu 50.000đ", "thừa 50.000đ"; khớp hoặc chưa xác nhận thì rỗng.
  String get confirmDiffLabel {
    final d = confirmDiff;
    if (d == null || d == 0) return '';
    return d < 0 ? 'thiếu ${money(-d)}' : 'thừa ${money(d)}';
  }

  /// Dòng tiền nộp của ca đã chốt: "Thương lái đã nhận 4.750.000đ, thiếu 50.000đ"
  /// hoặc "Tiền nộp về thương lái 4.800.000đ". Rỗng khi máy chủ cũ chưa trả.
  String get handInLabel {
    if (isConfirmed) {
      final diff = confirmDiffLabel;
      return 'Thương lái đã nhận ${money(receivedAmount ?? 0)}'
          '${diff.isEmpty ? '' : ', $diff'}';
    }
    if (isPendingConfirm) {
      return 'Tiền nộp về thương lái ${money(dueAmount ?? collected)}';
    }
    return '';
  }

  /// "4 kg, 2 bó"; không hao hụt thì "0 kg".
  String get shrinkLabel {
    final units = shrinkByUnit;
    if (units == null) return '${qty(shrinkQty)} kg';
    if (units.isEmpty) return '0 kg';
    // kg trước, rồi các đơn vị khác theo thứ tự máy chủ trả.
    final sorted = [...units]
      ..sort((a, b) => (a.unit == 'kg' ? 0 : 1) - (b.unit == 'kg' ? 0 : 1));
    return sorted.map((u) => '${qty(u.qty)} ${u.unit}').join(', ');
  }
}

/// Số liệu của ca đang mở (`stats` trong `GET /shifts/current`).
class ShiftStats {
  const ShiftStats({
    required this.ordersCount,
    required this.revenue,
    required this.collected,
    required this.debtCollected,
    required this.newDebt,
    required this.profit,
    required this.lotsMissingBaoPrice,
  });

  factory ShiftStats.fromJson(Json j) => ShiftStats(
    ordersCount: j.integer('orders_count'),
    revenue: j.integer('revenue'),
    collected: j.integer('collected'),
    debtCollected: j.integerOrNull('debt_collected') ?? 0,
    newDebt: j.integerOrNull('new_debt') ?? 0,
    profit: j.integerOrNull('profit') ?? 0,
    lotsMissingBaoPrice: j.integerOrNull('lots_missing_bao_price') ?? 0,
  );

  final int ordersCount;

  /// Doanh thu, gồm cả ghi nợ.
  final int revenue;

  /// Tiền đã thu, gồm cả tiền thu nợ [debtCollected].
  final int collected;
  final int debtCollected;

  /// Ghi nợ mới trong ca.
  final int newDebt;

  /// Lợi nhuận của vựa: doanh thu trừ giá cho lái (chưa tính lô thiếu giá cho lái).
  final int profit;
  final int lotsMissingBaoPrice;
}

/// Ca đang mở kèm số liệu (F01).
class CurrentShift {
  const CurrentShift({required this.shift, required this.stats});

  final ShiftInfo shift;
  final ShiftStats stats;
}

/// Các trang đã tải của danh sách ca đã chốt (`GET /shifts`), mới nhất trước.
class ShiftHistory implements PagedData<ShiftHistory> {
  const ShiftHistory({
    required this.shifts,
    required this.page,
    required this.lastPage,
  });

  factory ShiftHistory.fromJson(Json j) {
    final meta = j.objOrNull('meta') ?? const {};
    return ShiftHistory(
      shifts: j.listOf('data', ShiftInfo.fromJson),
      page: meta.integerOrNull('current_page') ?? 1,
      lastPage: meta.integerOrNull('last_page') ?? 1,
    );
  }

  final List<ShiftInfo> shifts;
  @override
  final int page;
  final int lastPage;

  @override
  bool get hasMore => page < lastPage;

  /// Nối trang sau vào các trang đang có. Vừa chốt thêm một ca giữa hai lần tải thì trang sau
  /// lặp lại ca cuối của trang trước: bỏ ca đã có.
  @override
  ShiftHistory append(ShiftHistory next) {
    final seen = {for (final s in shifts) s.id};
    return ShiftHistory(
      shifts: [...shifts, ...next.shifts.where((s) => seen.add(s.id))],
      page: next.page,
      lastPage: next.lastPage,
    );
  }
}

/// Một lô trong bảng đếm tồn (`lines` của `GET /shifts/current/count-sheet`).
class CountSheetLine {
  const CountSheetLine({
    required this.lotId,
    required this.productName,
    this.supplierName,
    this.imageUrl,
    required this.baseUnit,
    required this.receivedAt,
    required this.bookQty,
  });

  factory CountSheetLine.fromJson(Json j) => CountSheetLine(
    lotId: j.integer('lot_id'),
    productName: j.str('product_name'),
    supplierName: j.supplierName,
    imageUrl: j.strOrNull('image_url'),
    baseUnit: j.strOrNull('base_unit') ?? 'kg',
    receivedAt: j.date('received_at'),
    bookQty: j.number('book_qty'),
  );

  final int lotId;
  final String productName;

  /// Nhà cung cấp hàng của lô, null khi lô không ghi.
  final String? supplierName;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
  final String? imageUrl;

  /// Đơn vị gốc của sản phẩm (`kg`, `bó`).
  final String baseUnit;
  final DateTime receivedAt;

  /// Số trên sổ lúc tải bảng, đơn vị gốc.
  final double bookQty;
}

/// Đơn của ca còn món bán giá 0đ (`unpriced_sales`): phải nhập giá rồi mới chốt ca được.
class UnpricedSale {
  const UnpricedSale({
    required this.id,
    required this.code,
    required this.createdAt,
    required this.customerLabel,
    required this.items,
  });

  factory UnpricedSale.fromJson(Json j) => UnpricedSale(
    id: j.integer('id'),
    code: j.str('code'),
    createdAt: j.date('created_at'),
    customerLabel: j.strOrNull('customer_label') ?? 'Khách lẻ',
    items: j.listOf(
      'lines',
      (l) =>
          '${l.str('product_name')} ${qty(l.number('quantity'))} ${l.str('unit_name')}',
    ),
  );

  final int id;
  final String code;
  final DateTime createdAt;
  final String customerLabel;

  /// Các món chưa có giá: "Cà tím 2 thùng".
  final List<String> items;
}

/// Bảng đếm tồn để chốt ca (F02).
class CountSheet {
  const CountSheet({
    required this.shift,
    required this.ordersCount,
    required this.revenue,
    required this.collected,
    required this.lines,
    this.salesPaid,
    this.debtCollected = 0,
    this.cashRefunded = 0,
    this.cashCollected,
    this.transferCollected,
    this.expenseDraft,
    this.nextShift,
    this.unpricedSales = const [],
  });

  factory CountSheet.fromJson(Json j) {
    final stats = j.obj('stats');
    return CountSheet(
      shift: ShiftInfo.fromJson(j.obj('shift')),
      ordersCount: stats.integer('orders_count'),
      revenue: stats.integer('revenue'),
      collected: stats.integerOrNull('collected') ?? 0,
      salesPaid: stats.integerOrNull('sales_paid'),
      debtCollected: stats.integerOrNull('debt_collected') ?? 0,
      cashRefunded: stats.integerOrNull('cash_refunded') ?? 0,
      cashCollected: stats.integerOrNull('cash_collected'),
      transferCollected: stats.integerOrNull('transfer_collected'),
      lines: j.listOf('lines', CountSheetLine.fromJson),
      expenseDraft: switch (j.objOrNull('expense_draft')) {
        final Json d => ExpenseDraft.fromJson(d),
        null => null,
      },
      nextShift: switch (j.objOrNull('next_shift')) {
        final Json s => ShiftName.fromJson(s),
        null => null,
      },
      unpricedSales: j.listOf('unpriced_sales', UnpricedSale.fromJson),
    );
  }

  final ShiftInfo shift;

  /// Đơn còn món chưa chốt giá, cũ trước. Rỗng khi đã đủ giá, máy chủ cũ hoặc lúc mất mạng.
  final List<UnpricedSale> unpricedSales;
  final int ordersCount;
  final int revenue;

  /// Tiền đã thu của ca tới lúc này: số vựa nộp về thương lái sau khi chốt.
  final int collected;

  /// Phần tiền nộp đến từ đơn bán trong ca. `null` khi máy chủ cũ chưa tách.
  final int? salesPaid;

  /// Phần tiền nộp đến từ khách trả nợ cũ.
  final int debtCollected;

  /// Tiền mặt đã trả lại khách khi khách trả hàng, đã trừ trong [collected].
  final int cashRefunded;

  /// [collected] tách theo hình thức: phần tiền mặt (đã trừ tiền trả lại khách) và phần
  /// khách chuyển khoản. `null` khi máy chủ cũ chưa tách.
  final int? cashCollected;
  final int? transferCollected;

  /// Có đủ hai phần tiền mặt và chuyển khoản.
  bool get byMethod => cashCollected != null && transferCollected != null;
  final List<CountSheetLine> lines;

  /// Khoản chi đã lưu nháp trên máy chủ. `null` khi chưa ai lưu, máy chủ cũ hoặc bảng dựng
  /// trên máy lúc mất mạng.
  final ExpenseDraft? expenseDraft;

  /// Ca sẽ tự mở nếu chốt ca này lúc tải bảng. `null` với máy chủ cũ hoặc lúc mất mạng.
  final ShiftName? nextShift;
}

/// Kết quả chốt ca: ca vừa chốt và ca mới tự mở.
class CloseShiftResult {
  const CloseShiftResult({
    required this.closed,
    required this.current,
    required this.currentJson,
  });

  final ShiftInfo closed;
  final ShiftInfo current;

  /// Bản JSON của ca mới, để đưa vào phiên đăng nhập.
  final Json currentJson;
}

/// Một khoản chi gửi lên khi chốt ca (`expenses`).
class ExpenseLine {
  const ExpenseLine({
    required this.kind,
    required this.amount,
    this.name,
    this.note,
  });

  final ExpenseKind kind;
  final int amount;

  /// Tên khoản, chỉ gửi với khoản khác.
  final String? name;
  final String? note;

  Json toJson() => {
    'kind': kind.code,
    if (kind == ExpenseKind.other) 'name': name?.trim() ?? '',
    'amount': amount,
    if (note != null && note!.trim().isNotEmpty) 'note': note!.trim(),
  };
}

/// Một dòng gửi lên khi chốt ca.
class CountedLine {
  const CountedLine({
    required this.lotId,
    required this.bookQty,
    required this.countedQty,
    this.note,
  });

  final int lotId;
  final double bookQty;
  final double countedQty;
  final String? note;

  Json toJson() => {
    'lot_id': lotId,
    'book_qty': bookQty,
    'counted_qty': countedQty,
    if (note != null && note!.trim().isNotEmpty) 'note': note!.trim(),
  };
}

/// `GET /shifts/current`: ca đang mở và số liệu.
Future<CurrentShift> fetchCurrentShift() async {
  final res = await ApiClient.instance.get(ApiPaths.currentShift);
  return CurrentShift(
    shift: ShiftInfo.fromJson(res.obj('data')),
    stats: ShiftStats.fromJson(res.obj('stats')),
  );
}

/// `GET /shifts`: một trang các ca đã chốt, mới nhất trước. [page] từ 1; cỡ trang do máy chủ định.
Future<ShiftHistory> fetchClosedShifts({int page = 1}) async {
  final res = await ApiClient.instance.get(
    ApiPaths.shifts,
    query: {if (page > 1) 'page': page},
  );
  return ShiftHistory.fromJson(res);
}

/// `GET /shifts/current/count-sheet`: mọi lô còn hàng kèm số trên sổ.
Future<CountSheet> fetchCountSheet() async {
  final res = await ApiClient.instance.get(ApiPaths.countSheet);
  return CountSheet.fromJson(res);
}

/// `PUT /shifts/current/expense-draft`: lưu nháp các khoản chi đang nhập (cùng dạng `expenses` của
/// lệnh chốt, khoản khác còn thiếu tên hay số tiền vẫn gửi) và ghi chú chốt ca [note], thay cả
/// bản nháp trước.
Future<ExpenseDraft> saveExpenseDraft(
  List<ExpenseLine> expenses, {
  String note = '',
}) async {
  final res = await ApiClient.instance.put(
    ApiPaths.expenseDraft,
    body: {
      'expenses': [for (final e in expenses) e.toJson()],
      'note': note.trim(),
    },
  );
  return ExpenseDraft.fromJson(res.obj('data'));
}

/// `POST /shifts/current/close`. Gửi đủ mọi lô của bảng đếm, các khoản vựa chi trong ca và ghi chú
/// [note] của vựa cho cả ca (để trống là không ghi).
///
/// [shiftId] là ca đang đếm: ca đó đã chốt ở máy khác thì 409 `SHIFT_ALREADY_CLOSED`, không
/// chốt nhầm ca vừa mở.
///
/// Lỗi cần xử lý riêng: 409 `STOCK_CHANGED` (`meta.lots` là các lô phải đếm lại),
/// 409 `SHIFT_NOT_DUE`, 422 `COUNT_OUT_OF_RANGE`, 422 `SHRINK_NOTE_REQUIRED`.
Future<CloseShiftResult> closeShift(
  List<CountedLine> lines, {
  required int shiftId,
  List<ExpenseLine> expenses = const [],
  String note = '',
  required String idempotencyKey,
}) async {
  final res = await ApiClient.instance.post(
    ApiPaths.closeShift,
    body: {
      'shift_id': shiftId,
      'lines': [for (final l in lines) l.toJson()],
      'expenses': [for (final e in expenses) e.toJson()],
      'note': note.trim(),
    },
    idempotencyKey: idempotencyKey,
  );
  final current = res.obj('current');
  return CloseShiftResult(
    closed: ShiftInfo.fromJson(res.obj('closed')),
    current: ShiftInfo.fromJson(current),
    currentJson: current,
  );
}
