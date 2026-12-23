import 'dart:math' as math;

import 'package:flutter/foundation.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/paged.dart';
import '../../data/period.dart';
import '../../data/shift_name.dart';
import '../../widgets/supplier_text.dart';

// ---------------------------------------------------------------------------
// Báo cáo (G01): GET /reports/summary
// ---------------------------------------------------------------------------

/// Một cột "Doanh thu theo ca" (`revenue_by_shift`).
class ReportShift {
  const ReportShift({
    required this.name,
    required this.isOpen,
    required this.revenue,
    this.spent,
  });

  factory ReportShift.fromJson(Json j) => ReportShift(
    name: ShiftName.fromJson(j),
    isOpen: j.str('status') == 'open',
    revenue: j.integerOrNull('revenue') ?? 0,
    spent: j.integerOrNull('spent'),
  );

  final ShiftName name;
  final bool isOpen;
  final int revenue;

  /// Tiền vựa đã chi trong ca (`spent`): ca đã chốt là tổng chi lúc chốt, ca đang mở là khoản
  /// chi đã lưu nháp. `null` với máy chủ cũ.
  final int? spent;
}

/// Một dòng "Lợi nhuận theo lô" (`profit_by_lot`).
class LotProfit {
  const LotProfit({
    required this.lotId,
    required this.productName,
    this.supplierName,
    this.imageUrl,
    required this.receivedAt,
    required this.unitName,
    required this.soldUnits,
    required this.profit,
  });

  factory LotProfit.fromJson(Json j) => LotProfit(
    lotId: j.integer('lot_id'),
    productName: j.str('product_name'),
    supplierName: j.supplierName,
    imageUrl: j.strOrNull('image_url'),
    receivedAt: j.date('received_at'),
    unitName: j.strOrNull('unit_name') ?? j.strOrNull('base_unit') ?? '',
    soldUnits: j.numberOrNull('sold_units') ?? 0,
    // Lô chưa có giá cho lái: máy chủ gửi null và `missing_bao_price: true`.
    profit: j.flag('missing_bao_price') ? null : j.integerOrNull('profit'),
  );

  final int lotId;
  final String productName;

  /// Nhà cung cấp hàng của lô, null khi lô không ghi.
  final String? supplierName;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
  final String? imageUrl;
  final DateTime receivedAt;

  /// Quy cách bán của lô ("thùng", "bịch", "kg").
  final String unitName;

  /// Số quy cách đã bán trong khoảng đang xem, đã trừ hàng khách trả.
  final double soldUnits;

  /// Lợi nhuận; null khi lô chưa có giá cho lái (app ghi "thiếu giá", không ghi 0).
  final int? profit;

  bool get missingBaoPrice => profit == null;
}

/// Số đã bán theo một đơn vị ("98 thùng"): `sold_units`, `sold.units`, `sold.base`.
class SoldQty {
  const SoldQty(this.unit, this.qty);

  factory SoldQty.fromJson(Json j) =>
      SoldQty(j.strOrNull('unit') ?? '', j.numberOrNull('qty') ?? 0);

  final String unit;
  final double qty;
}

/// "98 thùng", "62 thùng, 12 kg"; rỗng khi chưa bán.
String soldText(List<SoldQty> list) => [
  for (final q in list)
    if (q.qty != 0) '${qty(q.qty)}${q.unit.isEmpty ? '' : ' ${q.unit}'}',
].join(', ');

/// Một dòng của bảng "Theo sản phẩm" (`by_product`).
class ProductReport {
  const ProductReport({
    required this.id,
    required this.name,
    this.supplierNames = const [],
    this.imageUrl,
    required this.sold,
    required this.revenue,
    required this.revenueShare,
    required this.profit,
    required this.margin,
    required this.lotsMissingBaoPrice,
  });

  factory ProductReport.fromJson(Json j) => ProductReport(
    id: j.integer('product_id'),
    name: j.str('name'),
    supplierNames: j.supplierNames,
    imageUrl: j.strOrNull('image_url'),
    sold: j.listOf('sold_units', SoldQty.fromJson),
    revenue: j.integerOrNull('revenue') ?? 0,
    revenueShare: j.numberOrNull('revenue_share'),
    profit: j.integerOrNull('profit'),
    margin: j.numberOrNull('margin'),
    lotsMissingBaoPrice: j.integerOrNull('lots_missing_bao_price') ?? 0,
  );

  final int id;
  final String name;

  /// Nhà cung cấp của các lô đã bán, bán nhiều tiền nhất trước.
  final List<String> supplierNames;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
  final String? imageUrl;
  final List<SoldQty> sold;
  final int revenue;

  /// Phần trong doanh thu của bảng (0,204).
  final double? revenueShare;

  /// Lợi nhuận phần đã có giá cho lái; null khi mọi lô của sản phẩm chưa có giá cho lái.
  final int? profit;
  final double? margin;
  final int lotsMissingBaoPrice;
}

/// Một dòng của bảng "Theo khách" (`by_customer`): khách lẻ gộp một dòng, rồi từng khách sỉ.
class CustomerReport {
  const CustomerReport({
    required this.key,
    required this.name,
    required this.isRetail,
    required this.phone,
    required this.ordersCount,
    required this.revenue,
    required this.paidAtSale,
    required this.newDebt,
    required this.debtCollected,
    required this.sold,
    this.collected,
    this.cashCollected,
    this.transferCollected,
  });

  factory CustomerReport.fromJson(Json j) => CustomerReport(
    key: j.str('key'),
    name: j.str('name'),
    isRetail: j.strOrNull('kind') == 'retail',
    phone: j.strOrNull('phone'),
    ordersCount: j.integerOrNull('orders_count') ?? 0,
    revenue: j.integerOrNull('revenue') ?? 0,
    paidAtSale: j.integerOrNull('paid_at_sale') ?? 0,
    newDebt: j.integerOrNull('new_debt') ?? 0,
    debtCollected: j.integerOrNull('debt_collected') ?? 0,
    sold: j.listOf('sold_units', SoldQty.fromJson),
    collected: j.integerOrNull('collected'),
    cashCollected: j.integerOrNull('cash_collected'),
    transferCollected: j.integerOrNull('transfer_collected'),
  );

  /// `retail` hoặc id khách sỉ.
  final String key;
  final String name;
  final bool isRetail;
  final String? phone;
  final int ordersCount;
  final int revenue;

  /// Khách trả lúc mua.
  final int paidAtSale;
  final int newDebt;

  /// Thu nợ trong khoảng, kể cả nợ của đơn cũ hơn.
  final int debtCollected;

  /// Tiền đã thu của khách (trả lúc mua cộng thu nợ, trừ tiền trả lại khách) và hai phần
  /// tiền mặt, chuyển khoản. `null` với máy chủ cũ.
  final int? collected;
  final int? cashCollected;
  final int? transferCollected;

  /// Đã bán cho khách (khi lọc sản phẩm).
  final List<SoldQty> sold;
}

/// Dòng cộng của bảng "Theo khách" (`by_customer_total`).
class CustomerReportTotal {
  const CustomerReportTotal({
    required this.ordersCount,
    required this.revenue,
    required this.paidAtSale,
    required this.newDebt,
    required this.debtCollected,
    this.collected,
    this.cashCollected,
    this.transferCollected,
  });

  factory CustomerReportTotal.fromJson(Json? j) => CustomerReportTotal(
    ordersCount: j?.integerOrNull('orders_count') ?? 0,
    revenue: j?.integerOrNull('revenue') ?? 0,
    paidAtSale: j?.integerOrNull('paid_at_sale') ?? 0,
    newDebt: j?.integerOrNull('new_debt') ?? 0,
    debtCollected: j?.integerOrNull('debt_collected') ?? 0,
    collected: j?.integerOrNull('collected'),
    cashCollected: j?.integerOrNull('cash_collected'),
    transferCollected: j?.integerOrNull('transfer_collected'),
  );

  final int ordersCount;
  final int revenue;
  final int paidAtSale;
  final int newDebt;
  final int debtCollected;

  /// Cộng các dòng khách; `null` với máy chủ cũ.
  final int? collected;
  final int? cashCollected;
  final int? transferCollected;
}

/// Sản phẩm để chọn trong bộ lọc (`product_options`): mọi sản phẩm có bán trong khoảng.
class ProductOption {
  const ProductOption({
    required this.id,
    required this.name,
    this.supplierNames = const [],
    required this.sold,
  });

  factory ProductOption.fromJson(Json j) => ProductOption(
    id: j.integer('id'),
    name: j.str('name'),
    supplierNames: j.supplierNames,
    sold: j.listOf('sold_units', SoldQty.fromJson),
  );

  final int id;
  final String name;
  final List<String> supplierNames;
  final List<SoldQty> sold;
}

/// Bộ lọc của báo cáo: khoảng thời gian, sản phẩm, khách. Bỏ trống là tính tất cả.
@immutable
class ReportQuery {
  const ReportQuery({
    this.period = const Period.days7(),
    this.products = const {},
    this.customers = const {},
  });

  final Period period;

  /// Sản phẩm đã chọn: id và tên.
  final Map<int, String> products;

  /// Khách đã chọn: khóa (`retail`, `wholesale`, id khách sỉ) và nhãn.
  final Map<String, String> customers;

  /// Khác mặc định (7 ngày, mọi sản phẩm, mọi khách): hiện nút "Xóa bộ lọc".
  bool get isFiltered => this != const ReportQuery();

  /// Đang lọc sản phẩm hay khách (số liệu chỉ tính phần khớp).
  bool get narrows => products.isNotEmpty || customers.isNotEmpty;

  ReportQuery copyWith({
    Period? period,
    Map<int, String>? products,
    Map<String, String>? customers,
  }) => ReportQuery(
    period: period ?? this.period,
    products: products ?? this.products,
    customers: customers ?? this.customers,
  );

  Map<String, Object?> get query => {
    ...period.query,
    'products[]': products.keys.toList(),
    'customers[]': customers.keys.toList(),
  };

  /// "Cà tím", "2 sản phẩm".
  String? get productsLabel => switch (products.length) {
    0 => null,
    1 => products.values.first,
    _ => '${products.length} sản phẩm',
  };

  /// "Khách sỉ", "Khách lẻ", "Quán cơm Út Mười", "2 nhóm khách".
  String? get customersLabel => switch (customers.length) {
    0 => null,
    1 => customers.values.first,
    _ => '${customers.length} nhóm khách',
  };

  @override
  bool operator ==(Object other) =>
      other is ReportQuery &&
      other.period == period &&
      _sameKeys(other.products.keys, products.keys) &&
      _sameKeys(other.customers.keys, customers.keys);

  @override
  int get hashCode => Object.hash(
    period,
    Object.hashAllUnordered(products.keys),
    Object.hashAllUnordered(customers.keys),
  );

  static bool _sameKeys<T>(Iterable<T> a, Iterable<T> b) =>
      a.length == b.length && a.toSet().containsAll(b);
}

/// Báo cáo của vựa trong một khoảng, có thể lọc sản phẩm và khách.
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
    this.period,
    this.filtered = false,
    this.paidAtSale = 0,
    this.newDebt = 0,
    this.debtCollected = 0,
    this.revenueShare,
    this.soldUnits = const [],
    this.soldBase = const [],
    this.byProduct = const [],
    this.byCustomer = const [],
    this.customerTotal = const CustomerReportTotal(
      ordersCount: 0,
      revenue: 0,
      paidAtSale: 0,
      newDebt: 0,
      debtCollected: 0,
    ),
    this.productOptions = const [],
    this.filterProducts = const {},
    this.spent,
    this.spentDraft = 0,
    this.cashCollected,
    this.transferCollected,
  });

  factory StallReport.fromJson(Json j) {
    final s = j.obj('summary');
    final sold = s.objOrNull('sold');
    return StallReport(
      range: j.strOrNull('range') ?? '',
      from: j.dateOrNull('from'),
      to: j.dateOrNull('to'),
      shiftsCount: j.integerOrNull('shifts_count') ?? 0,
      ordersCount: s.integer('orders_count'),
      revenue: s.integer('revenue'),
      collected: s.integerOrNull('collected'),
      profit: s.integer('profit'),
      collectedRatio: s.numberOrNull('collected_ratio'),
      profitMargin: s.numberOrNull('profit_margin'),
      lotsMissingBaoPrice: s.integerOrNull('lots_missing_bao_price') ?? 0,
      shifts: j.listOf('revenue_by_shift', ReportShift.fromJson),
      lots: j.listOf('profit_by_lot', LotProfit.fromJson),
      lotsTruncatedAt: j.integerOrNull('profit_by_lot_truncated_at'),
      period: switch (j.objOrNull('period')) {
        final Json p => PeriodInfo.fromJson(p),
        null => null,
      },
      filtered: j.flag('filtered'),
      paidAtSale: s.integerOrNull('paid_at_sale') ?? 0,
      newDebt: s.integerOrNull('new_debt') ?? 0,
      debtCollected: s.integerOrNull('debt_collected') ?? 0,
      revenueShare: s.numberOrNull('revenue_share'),
      soldUnits: sold?.listOf('units', SoldQty.fromJson) ?? const [],
      soldBase: sold?.listOf('base', SoldQty.fromJson) ?? const [],
      byProduct: j.listOf('by_product', ProductReport.fromJson),
      byCustomer: j.listOf('by_customer', CustomerReport.fromJson),
      customerTotal: CustomerReportTotal.fromJson(
        j.objOrNull('by_customer_total'),
      ),
      productOptions: j.listOf('product_options', ProductOption.fromJson),
      filterProducts: {
        for (final p
            in j.objOrNull('filters')?.objList('products') ?? const <Json>[])
          p.integer('id'): p.str('name'),
      },
      spent: s.integerOrNull('spent'),
      spentDraft: s.integerOrNull('spent_draft') ?? 0,
      cashCollected: s.integerOrNull('cash_collected'),
      transferCollected: s.integerOrNull('transfer_collected'),
    );
  }

  /// `shift`, `7d`, `30d`; rỗng khi xem theo ca đã chốt hoặc khoảng ngày.
  final String range;

  /// Đầu và cuối khoảng đang xem.
  final DateTime? from;
  final DateTime? to;
  final int shiftsCount;
  final int ordersCount;

  /// Doanh thu, gồm cả ghi nợ.
  final int revenue;

  /// Tiền đã thu; null khi lọc sản phẩm (tiền thu không chia theo sản phẩm).
  final int? collected;

  /// Lợi nhuận của vựa, chưa tính các lô thiếu giá cho lái.
  final int profit;

  /// Tiền đã thu trên doanh thu (0,7432); null khi chưa có doanh thu.
  final double? collectedRatio;

  /// Lợi nhuận trên doanh thu; null khi chưa có doanh thu.
  final double? profitMargin;
  final int lotsMissingBaoPrice;

  /// Các cột "Doanh thu theo ca", ca cũ trước.
  final List<ReportShift> shifts;

  /// Lợi nhuận theo lô, lãi cao nhất trước, lô thiếu giá cho lái xếp cuối.
  final List<LotProfit> lots;

  /// Khác null khi số lô vượt giới hạn tải: danh sách [lots] chưa đủ.
  final int? lotsTruncatedAt;

  /// Khoảng theo máy chủ; null với bản API cũ.
  final PeriodInfo? period;

  /// Đang lọc sản phẩm hoặc khách.
  final bool filtered;

  /// Khách trả lúc mua (theo bộ lọc khách).
  final int paidAtSale;
  final int newDebt;
  final int debtCollected;

  /// Doanh thu sau lọc trên doanh thu cả vựa; null khi không lọc.
  final double? revenueShare;

  /// Đã bán theo quy cách và theo đơn vị gốc (khi lọc sản phẩm).
  final List<SoldQty> soldUnits;
  final List<SoldQty> soldBase;
  final List<ProductReport> byProduct;
  final List<CustomerReport> byCustomer;
  final CustomerReportTotal customerTotal;

  /// Sản phẩm có bán trong khoảng (không theo bộ lọc), để chọn trong ô lọc.
  final List<ProductOption> productOptions;

  /// Sản phẩm máy chủ đã lọc theo (`filters.products`): id và tên.
  final Map<int, String> filterProducts;

  /// Tiền vựa đã chi trong khoảng (`summary.spent`), của cả vựa, không theo lọc. `null` với
  /// máy chủ cũ.
  final int? spent;

  /// Phần [spent] của ca đang mở: khoản chi đã lưu nháp, chưa chốt.
  final int spentDraft;

  /// [collected] tách theo hình thức: thu tiền mặt (đã trừ tiền trả lại khách) và thu chuyển
  /// khoản. `null` khi lọc sản phẩm hoặc máy chủ cũ.
  final int? cashCollected;
  final int? transferCollected;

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
    period: period,
    productOptions: productOptions,
    spent: spent == null ? null : 0,
  );
}

/// `GET /reports/summary` theo [query] (khoảng, `products[]`, `customers[]`).
Future<StallReport> fetchReport(ReportQuery query) async {
  final res = await ApiClient.instance.get(
    ApiPaths.reportSummary,
    query: query.query,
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

/// Hai thẻ của màn Thông báo: thông báo chưa xem và thông báo đã xem.
enum NoticeTab {
  unread('Chưa xem', 'unread'),
  read('Đã xem', 'read');

  const NoticeTab(this.label, this.query);

  final String label;

  /// Tham số lọc của `GET /notifications` (`unread=1` hoặc `read=1`).
  final String query;
}

/// Hộp thư đã tải của một thẻ (một hoặc nhiều trang gộp lại), số chưa xem và số đã xem.
@immutable
class NoticePage implements PagedData<NoticePage> {
  const NoticePage({
    required this.items,
    required this.unreadCount,
    this.readCount,
    required this.page,
    required this.lastPage,
  });

  final List<AppNotice> items;
  final int unreadCount;

  /// Số thông báo đã xem (`read_count`); `null` khi máy chủ không gửi.
  final int? readCount;
  @override
  final int page;
  final int lastPage;

  @override
  bool get hasMore => page < lastPage;

  /// Gộp trang sau. Có thông báo mới tới giữa hai lần tải thì trang sau lặp lại vài dòng
  /// của trang trước: bỏ dòng đã có.
  @override
  NoticePage append(NoticePage next) {
    final seen = {for (final n in items) n.id};
    return NoticePage(
      items: [...items, ...next.items.where((n) => !seen.contains(n.id))],
      unreadCount: next.unreadCount,
      readCount: next.readCount,
      page: next.page,
      lastPage: next.lastPage,
    );
  }

  /// Thông báo [id] thành đã xem: số chưa xem bớt một, số đã xem thêm một. Dòng vẫn nằm ở chỗ
  /// cũ (thẻ Chưa xem chỉ bỏ nó ra ở lần tải sau) để danh sách không nhảy và trang sau không hụt.
  NoticePage withRead(String id) => NoticePage(
    items: [for (final n in items) n.id == id ? n.markedRead() : n],
    unreadCount: math.max(0, unreadCount - 1),
    readCount: readCount == null ? null : readCount! + 1,
    page: page,
    lastPage: lastPage,
  );

  /// Mọi thông báo thành đã xem.
  NoticePage allRead() => NoticePage(
    items: [for (final n in items) n.markedRead()],
    unreadCount: 0,
    readCount: readCount == null ? null : readCount! + unreadCount,
    page: page,
    lastPage: lastPage,
  );

  /// Thẻ Chưa xem sau "Đánh dấu đã xem hết": không còn dòng nào, không còn trang sau.
  NoticePage emptied() => NoticePage(
    items: const [],
    unreadCount: 0,
    readCount: readCount == null ? null : readCount! + unreadCount,
    page: page,
    lastPage: page,
  );
}

/// `GET /notifications?unread=1|read=1`: hộp thư của một thẻ, mới nhất trước.
Future<NoticePage> fetchNotices({
  int page = 1,
  NoticeTab tab = NoticeTab.unread,
}) async {
  final res = await ApiClient.instance.get(
    ApiPaths.notifications,
    query: {tab.query: 1, if (page > 1) 'page': page},
  );
  final meta = res.objOrNull('meta') ?? const {};
  return NoticePage(
    items: res.listOf('data', AppNotice.fromJson),
    unreadCount: res.integerOrNull('unread_count') ?? 0,
    readCount: res.integerOrNull('read_count'),
    page: meta.integerOrNull('current_page') ?? page,
    lastPage: meta.integerOrNull('last_page') ?? page,
  );
}

/// `GET /notifications/{id}`: một thông báo (mở từ push).
Future<AppNotice> fetchNotice(String id) async {
  final res = await ApiClient.instance.get(ApiPaths.notification(id));
  return AppNotice.fromJson(res.obj('data'));
}

/// `POST /notifications/{id}/read`. Trả về số thông báo còn chưa đọc.
Future<int> markNoticeRead(String id) async {
  final res = await ApiClient.instance.post(ApiPaths.notificationRead(id));
  return res.integerOrNull('unread_count') ?? 0;
}

/// `POST /notifications/read-all`.
Future<void> markAllNoticesRead() =>
    ApiClient.instance.post(ApiPaths.notificationsReadAll);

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
    ApiPaths.password,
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
    ApiClient.instance.delete(ApiPaths.device(id));
