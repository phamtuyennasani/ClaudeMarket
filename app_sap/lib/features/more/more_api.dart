import '../../api/api_client.dart';

// ---------------------------------------------------------------------------
// Báo cáo (G01): GET /reports/summary
// ---------------------------------------------------------------------------

/// Một cột "Doanh thu theo ca" (`revenue_by_shift`).
class ReportShift {
  const ReportShift({
    required this.workDate,
    required this.isOpen,
    required this.revenue,
  });

  factory ReportShift.fromJson(Json j) => ReportShift(
    workDate: j.date('work_date'),
    isOpen: j.str('status') == 'open',
    revenue: j.integerOrNull('revenue') ?? 0,
  );

  final DateTime workDate;
  final bool isOpen;
  final int revenue;
}

/// Một dòng "Lợi nhuận theo lô" (`profit_by_lot`).
class LotProfit {
  const LotProfit({
    required this.lotId,
    required this.productName,
    required this.receivedAt,
    required this.unitName,
    required this.soldUnits,
    required this.profit,
  });

  factory LotProfit.fromJson(Json j) => LotProfit(
    lotId: j.integer('lot_id'),
    productName: j.str('product_name'),
    receivedAt: j.date('received_at'),
    unitName: j.strOrNull('unit_name') ?? j.strOrNull('base_unit') ?? '',
    soldUnits: j.numberOrNull('sold_units') ?? 0,
    // Lô chưa có giá báo: máy chủ gửi null và `missing_bao_price: true`.
    profit: j.flag('missing_bao_price') ? null : j.integerOrNull('profit'),
  );

  final int lotId;
  final String productName;
  final DateTime receivedAt;

  /// Quy cách bán của lô ("thùng", "bịch", "kg").
  final String unitName;

  /// Số quy cách đã bán trong khoảng đang xem, đã trừ hàng khách trả.
  final double soldUnits;

  /// Lợi nhuận; null khi lô chưa có giá báo (app ghi "thiếu giá", không ghi 0).
  final int? profit;

  bool get missingBaoPrice => profit == null;
}

/// Báo cáo của sạp trong một khoảng ("Ca này", "7 ngày", "30 ngày").
class StallReport {
  const StallReport({
    required this.range,
    required this.from,
    required this.to,
    required this.shiftsCount,
    required this.ordersCount,
    required this.revenue,
    required this.collected,
    required this.profit,
    required this.collectedRatio,
    required this.profitMargin,
    required this.lotsMissingBaoPrice,
    required this.shifts,
    required this.lots,
    required this.lotsTruncatedAt,
  });

  factory StallReport.fromJson(Json j) {
    final s = j.obj('summary');
    return StallReport(
      range: j.str('range'),
      from: j.dateOrNull('from'),
      to: j.dateOrNull('to'),
      shiftsCount: j.integerOrNull('shifts_count') ?? 0,
      ordersCount: s.integer('orders_count'),
      revenue: s.integer('revenue'),
      collected: s.integer('collected'),
      profit: s.integer('profit'),
      collectedRatio: s.numberOrNull('collected_ratio'),
      profitMargin: s.numberOrNull('profit_margin'),
      lotsMissingBaoPrice: s.integerOrNull('lots_missing_bao_price') ?? 0,
      shifts: j.listOf('revenue_by_shift', ReportShift.fromJson),
      lots: j.listOf('profit_by_lot', LotProfit.fromJson),
      lotsTruncatedAt: j.integerOrNull('profit_by_lot_truncated_at'),
    );
  }

  /// `shift`, `7d` hoặc `30d`.
  final String range;

  /// Ngày ca sớm nhất và muộn nhất trong khoảng.
  final DateTime? from;
  final DateTime? to;
  final int shiftsCount;
  final int ordersCount;

  /// Doanh thu, gồm cả ghi nợ.
  final int revenue;
  final int collected;

  /// Lợi nhuận của sạp, chưa tính các lô thiếu giá báo.
  final int profit;

  /// Tiền đã thu trên doanh thu (0,7432); null khi chưa có doanh thu.
  final double? collectedRatio;

  /// Lợi nhuận trên doanh thu; null khi chưa có doanh thu.
  final double? profitMargin;
  final int lotsMissingBaoPrice;

  /// Các cột "Doanh thu theo ca", ca cũ trước.
  final List<ReportShift> shifts;

  /// Lợi nhuận theo lô, lãi cao nhất trước, lô thiếu giá báo xếp cuối.
  final List<LotProfit> lots;

  /// Khác null khi số lô vượt giới hạn tải: danh sách [lots] chưa đủ.
  final int? lotsTruncatedAt;

  bool get isEmpty => ordersCount == 0 && lots.isEmpty;

  ReportShift? get openShift {
    for (final s in shifts) {
      if (s.isOpen) return s;
    }
    return null;
  }

  /// Bản rỗng của cùng khoảng ngày (khung I08, `?demo=empty`).
  StallReport toEmpty() => StallReport(
    range: range,
    from: from,
    to: to,
    shiftsCount: 0,
    ordersCount: 0,
    revenue: 0,
    collected: 0,
    profit: 0,
    collectedRatio: null,
    profitMargin: null,
    lotsMissingBaoPrice: 0,
    shifts: const [],
    lots: const [],
    lotsTruncatedAt: null,
  );
}

/// `GET /reports/summary?range=shift|7d|30d`.
Future<StallReport> fetchReport(String range) async {
  final res = await ApiClient.instance.get(
    '/reports/summary',
    query: {'range': range},
  );
  return StallReport.fromJson(res);
}

// ---------------------------------------------------------------------------
// Thông báo (G02)
// ---------------------------------------------------------------------------

/// Một thông báo trong hộp thư của tài khoản.
class AppNotice {
  const AppNotice({
    required this.id,
    required this.kind,
    required this.title,
    required this.body,
    required this.data,
    required this.readAt,
    required this.createdAt,
  });

  factory AppNotice.fromJson(Json j) {
    final data = j['data'];
    return AppNotice(
      id: j.str('id'),
      kind: j.strOrNull('kind') ?? 'general',
      title: j.strOrNull('title') ?? '',
      body: j.strOrNull('body') ?? '',
      data: data is Json ? data : const {},
      readAt: j.dateOrNull('read_at'),
      createdAt: j.date('created_at'),
    );
  }

  final String id;

  /// `receipt.new`, `receipt.bao_price_changed`, `announcement`...
  final String kind;
  final String title;
  final String body;

  /// Mã chứng từ để mở đúng màn (`receipt_id`, `lot_id`...).
  final Json data;
  final DateTime? readAt;
  final DateTime createdAt;

  bool get read => readAt != null;

  AppNotice markedRead() => read
      ? this
      : AppNotice(
          id: id,
          kind: kind,
          title: title,
          body: body,
          data: data,
          readAt: DateTime.now(),
          createdAt: createdAt,
        );
}

/// Một trang hộp thư và số chưa đọc.
class NoticePage {
  const NoticePage({
    required this.items,
    required this.unreadCount,
    required this.page,
    required this.lastPage,
  });

  final List<AppNotice> items;
  final int unreadCount;
  final int page;
  final int lastPage;

  bool get hasMore => page < lastPage;
}

/// `GET /notifications`: hộp thư, mới nhất trước.
Future<NoticePage> fetchNotices({int page = 1}) async {
  final res = await ApiClient.instance.get(
    '/notifications',
    query: {if (page > 1) 'page': page},
  );
  final meta = res.objOrNull('meta') ?? const {};
  return NoticePage(
    items: res.listOf('data', AppNotice.fromJson),
    unreadCount: res.integerOrNull('unread_count') ?? 0,
    page: meta.integerOrNull('current_page') ?? page,
    lastPage: meta.integerOrNull('last_page') ?? page,
  );
}

/// `GET /notifications/{id}`: một thông báo (mở từ push).
Future<AppNotice> fetchNotice(String id) async {
  final res = await ApiClient.instance.get('/notifications/$id');
  return AppNotice.fromJson(res.obj('data'));
}

/// `POST /notifications/{id}/read`. Trả về số thông báo còn chưa đọc.
Future<int> markNoticeRead(String id) async {
  final res = await ApiClient.instance.post('/notifications/$id/read');
  return res.integerOrNull('unread_count') ?? 0;
}

/// `POST /notifications/read-all`.
Future<void> markAllNoticesRead() =>
    ApiClient.instance.post('/notifications/read-all');

// ---------------------------------------------------------------------------
// Tài khoản (G03)
// ---------------------------------------------------------------------------

/// `PUT /me/password`. Các máy khác bị đăng xuất; trả về số máy đó.
/// Sai mật khẩu đang dùng: 422 `CURRENT_PASSWORD_INVALID`.
Future<int> changePassword({
  required String current,
  required String password,
  required String confirmation,
  required String idempotencyKey,
}) async {
  final res = await ApiClient.instance.put(
    '/me/password',
    body: {
      'current_password': current,
      'password': password,
      'password_confirmation': confirmation,
    },
    idempotencyKey: idempotencyKey,
  );
  return res.integerOrNull('revoked_devices') ?? 0;
}

/// `DELETE /me/devices/{id}`: đăng xuất một máy khác.
Future<void> signOutDevice(int id) =>
    ApiClient.instance.delete('/me/devices/$id');
