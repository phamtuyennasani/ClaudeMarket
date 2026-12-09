import '../../api/api_client.dart';
import '../../core/format.dart';

/// Một ca làm việc của sạp (`Present::shift` trong API). Ca mang tên ngày mở ("Ca ngày 08/12").
class ShiftInfo {
  const ShiftInfo({
    required this.id,
    required this.workDate,
    required this.label,
    required this.isOpen,
    required this.openedAt,
    required this.closedAt,
    required this.closedBy,
    required this.ordersCount,
    required this.revenue,
    required this.collected,
    required this.shrinkQty,
    this.shrinkByUnit,
  });

  factory ShiftInfo.fromJson(Json j) => ShiftInfo(
    id: j.integer('id'),
    workDate: j.date('work_date'),
    label: j.str('label'),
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
  );

  final int id;
  final DateTime workDate;
  final String label;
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

  /// Lợi nhuận của sạp: doanh thu trừ giá báo (chưa tính lô thiếu giá báo).
  final int profit;
  final int lotsMissingBaoPrice;
}

/// Ca đang mở kèm số liệu (F01).
class CurrentShift {
  const CurrentShift({required this.shift, required this.stats});

  final ShiftInfo shift;
  final ShiftStats stats;
}

/// Một lô trong bảng đếm tồn (`lines` của `GET /shifts/current/count-sheet`).
class CountSheetLine {
  const CountSheetLine({
    required this.lotId,
    required this.productName,
    required this.baseUnit,
    required this.receivedAt,
    required this.bookQty,
  });

  factory CountSheetLine.fromJson(Json j) => CountSheetLine(
    lotId: j.integer('lot_id'),
    productName: j.str('product_name'),
    baseUnit: j.strOrNull('base_unit') ?? 'kg',
    receivedAt: j.date('received_at'),
    bookQty: j.number('book_qty'),
  );

  final int lotId;
  final String productName;

  /// Đơn vị gốc của sản phẩm (`kg`, `bó`).
  final String baseUnit;
  final DateTime receivedAt;

  /// Số trên sổ lúc tải bảng, đơn vị gốc.
  final double bookQty;
}

/// Bảng đếm tồn để chốt ca (F02).
class CountSheet {
  const CountSheet({
    required this.shift,
    required this.ordersCount,
    required this.revenue,
    required this.lines,
  });

  factory CountSheet.fromJson(Json j) {
    final stats = j.obj('stats');
    return CountSheet(
      shift: ShiftInfo.fromJson(j.obj('shift')),
      ordersCount: stats.integer('orders_count'),
      revenue: stats.integer('revenue'),
      lines: j.listOf('lines', CountSheetLine.fromJson),
    );
  }

  final ShiftInfo shift;
  final int ordersCount;
  final int revenue;
  final List<CountSheetLine> lines;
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
  final res = await ApiClient.instance.get('/shifts/current');
  return CurrentShift(
    shift: ShiftInfo.fromJson(res.obj('data')),
    stats: ShiftStats.fromJson(res.obj('stats')),
  );
}

/// `GET /shifts`: các ca đã chốt, mới nhất trước (trang đầu).
Future<List<ShiftInfo>> fetchClosedShifts() async {
  final res = await ApiClient.instance.get('/shifts', query: {'per_page': 30});
  return res.listOf('data', ShiftInfo.fromJson);
}

/// `GET /shifts/current/count-sheet`: mọi lô còn hàng kèm số trên sổ.
Future<CountSheet> fetchCountSheet() async {
  final res = await ApiClient.instance.get('/shifts/current/count-sheet');
  return CountSheet.fromJson(res);
}

/// `POST /shifts/current/close`. Gửi đủ mọi lô của bảng đếm.
///
/// Lỗi cần xử lý riêng: 409 `STOCK_CHANGED` (`meta.lots` là các lô phải đếm lại),
/// 409 `SHIFT_NOT_DUE`, 422 `COUNT_OUT_OF_RANGE`, 422 `SHRINK_NOTE_REQUIRED`.
Future<CloseShiftResult> closeShift(
  List<CountedLine> lines, {
  required String idempotencyKey,
}) async {
  final res = await ApiClient.instance.post(
    '/shifts/current/close',
    body: {
      'lines': [for (final l in lines) l.toJson()],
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
