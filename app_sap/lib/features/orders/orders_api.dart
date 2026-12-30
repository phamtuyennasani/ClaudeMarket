import 'package:flutter/foundation.dart';

import '../../api/api_client.dart';
import '../../data/payment_method.dart';
import '../../data/payment_proofs.dart';
import '../../data/transfer_qr.dart';
import '../../data/period.dart';
import '../../data/shift_name.dart';
import '../../widgets/supplier_text.dart';

export '../../data/payment_method.dart';

/// Lệnh API của nhóm Đơn và trả hàng (B01 đến B04), xem `backend/docs/api-app-sap.md`.
///
/// Thêm dòng khi sửa đơn cần danh sách sản phẩm và lô như màn Bán hàng: gọi thẳng
/// `GET /sell/products` ở đây, không dùng mã của nhóm Bán hàng.

ApiClient get _api => ApiClient.instance;

/// Số lượng gửi lên: số nguyên thì gửi `2`, không thì `2.5`.
num apiQty(num v) => v == v.roundToDouble() ? v.toInt() : v;

// ------------------------------------------------------------------ mô hình

/// Trạng thái thanh toán của đơn (`payment_status`).
enum SalePayment {
  paid,
  partial,
  debt;

  static SalePayment parse(String v) => switch (v) {
    'paid' => SalePayment.paid,
    'partial' => SalePayment.partial,
    _ => SalePayment.debt,
  };
}

/// Khách sỉ của đơn (`customer`); khách lẻ thì đơn không có mục này.
class SaleCustomer {
  const SaleCustomer({
    required this.id,
    required this.name,
    required this.phone,
    required this.debtBalance,
  });

  factory SaleCustomer.fromJson(Json j) => SaleCustomer(
    id: j.integer('id'),
    name: j.str('name'),
    phone: j.strOrNull('phone'),
    debtBalance: j.integerOrNull('debt_balance') ?? 0,
  );

  final int id;
  final String name;
  final String? phone;

  /// Tổng nợ hiện tại của khách.
  final int debtBalance;
}

/// Một dòng hàng của đơn (`lines` trong `GET /sales/{id}`).
class SaleLine {
  const SaleLine({
    required this.id,
    required this.lotId,
    required this.lotReceivedAt,
    required this.lotRemainingQty,
    required this.productName,
    this.supplierName,
    this.imageUrl,
    required this.packagingLabel,
    required this.unitName,
    required this.unitBaseQty,
    required this.quantity,
    required this.unitPrice,
    required this.amount,
    required this.returnedQuantity,
    required this.returnedAmount,
    required this.returnableQuantity,
  });

  factory SaleLine.fromJson(Json j) => SaleLine(
    id: j.integer('id'),
    lotId: j.integer('lot_id'),
    lotReceivedAt: j.dateOrNull('lot_received_at'),
    lotRemainingQty: j.numberOrNull('lot_remaining_qty'),
    productName: j.str('product_name'),
    supplierName: j.supplierName,
    imageUrl: j.strOrNull('image_url'),
    packagingLabel: j.strOrNull('packaging_label'),
    unitName: j.str('unit_name'),
    unitBaseQty: j.numberOrNull('unit_base_qty') ?? 1,
    quantity: j.number('quantity'),
    unitPrice: j.integer('unit_price'),
    amount: j.integer('amount'),
    returnedQuantity: j.numberOrNull('returned_quantity') ?? 0,
    returnedAmount: j.integerOrNull('returned_amount') ?? 0,
    returnableQuantity:
        j.numberOrNull('returnable_quantity') ?? j.number('quantity'),
  );

  final int id;
  final int lotId;
  final DateTime? lotReceivedAt;

  /// Tồn của lô theo đơn vị gốc (kg, bó).
  final double? lotRemainingQty;
  final String productName;

  /// Nhà cung cấp hàng của lô, null khi lô không ghi.
  final String? supplierName;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
  final String? imageUrl;

  /// "Bịch 10 kg", "Ký".
  final String? packagingLabel;

  /// "bịch", "kg".
  final String unitName;

  /// Hệ số quy cách: một bịch là 10 kg.
  final double unitBaseQty;
  final double quantity;
  final int unitPrice;
  final int amount;
  final double returnedQuantity;
  final int returnedAmount;

  /// Số còn trả được: đã mua trừ đã trả.
  final double returnableQuantity;

  /// Bán giá 0đ, chưa chốt giá. Khách đã trả lại hết thì không cần giá nữa.
  bool get unpriced => unitPrice == 0 && returnableQuantity > 0;

  /// Tồn của lô tính theo quy cách của dòng ("còn 21 bịch"), làm tròn xuống 3 số lẻ.
  double? get lotRemainingUnits {
    final q = lotRemainingQty;
    if (q == null || unitBaseQty <= 0) return null;
    return (q / unitBaseQty * 1000).floorToDouble() / 1000;
  }
}

/// Một dòng của lần trả hàng.
class SaleReturnLine {
  const SaleReturnLine({
    required this.saleLineId,
    required this.quantity,
    required this.amount,
  });

  factory SaleReturnLine.fromJson(Json j) => SaleReturnLine(
    saleLineId: j.integer('sale_line_id'),
    quantity: j.number('quantity'),
    amount: j.integer('amount'),
  );

  final int saleLineId;
  final double quantity;
  final int amount;
}

/// Một lần khách trả hàng (`returns` của đơn, `data` của `POST /sales/{id}/returns`).
class SaleReturn {
  const SaleReturn({
    required this.id,
    required this.createdAt,
    required this.total,
    required this.debtOffset,
    required this.cashRefund,
    required this.debtAfter,
    required this.lines,
    this.note,
  });

  factory SaleReturn.fromJson(Json j) => SaleReturn(
    id: j.integer('id'),
    createdAt: j.date('created_at'),
    total: j.integer('total_amount'),
    debtOffset: j.integerOrNull('debt_offset_amount') ?? 0,
    cashRefund: j.integerOrNull('cash_refund_amount') ?? 0,
    debtAfter: j.integerOrNull('debt_after'),
    lines: j.listOf('lines', SaleReturnLine.fromJson),
    note: j.strOrNull('note'),
  );

  final int id;
  final DateTime createdAt;
  final int total;

  /// Phần trừ vào nợ của khách.
  final int debtOffset;

  /// Phần trả lại tiền mặt.
  final int cashRefund;

  /// Nợ của khách sau lần trả; `null` với khách lẻ.
  final int? debtAfter;
  final List<SaleReturnLine> lines;

  /// Ghi chú của lần trả, thường là lý do ("hàng dập").
  final String? note;
}

/// Ca của đơn (`shift` trong `GET /sales` và `GET /sales/{id}`).
class SaleShift {
  const SaleShift({
    required this.id,
    required this.name,
    required this.isOpen,
    this.closedAt,
    this.closerName,
  });

  factory SaleShift.fromJson(Json j) => SaleShift(
    id: j.integer('id'),
    name: ShiftName.fromJson(j),
    isOpen: j.flag('is_open'),
    closedAt: j.dateOrNull('closed_at'),
    closerName: j.objOrNull('closer')?.strOrNull('name'),
  );

  final int id;
  final ShiftName name;
  final bool isOpen;
  final DateTime? closedAt;
  final String? closerName;

  /// "Ca 07/12", "Ca sáng 07/12".
  String get label => name.short;
}

/// Một đơn bán. Dòng trong `GET /sales` chỉ có phần tóm tắt ([lines], [returns] rỗng,
/// [canEdit], [canReturn] là false); `GET /sales/{id}` có đủ.
class Sale {
  const Sale({
    required this.id,
    required this.code,
    required this.createdAt,
    required this.sellerName,
    required this.customer,
    required this.customerLabel,
    required this.linesCount,
    required this.total,
    required this.paid,
    required this.debt,
    required this.cashGiven,
    required this.change,
    required this.payment,
    required this.paymentLabel,
    required this.returnedAmount,
    required this.hasReturns,
    this.method = SalePaymentMethod.cash,
    this.offlineAt,
    this.note,
    this.revision,
    this.shift,
    this.canEdit = false,
    this.canReturn = false,
    this.unpricedCount = 0,
    this.lines = const [],
    this.returns = const [],
    this.transfer,
    this.proofs = const [],
  });

  factory Sale.fromJson(Json j) {
    final lines = j.listOf('lines', SaleLine.fromJson);
    return Sale(
      id: j.integer('id'),
      code: j.str('code'),
      createdAt: j.date('created_at'),
      sellerName: j.objOrNull('seller')?.strOrNull('name'),
      customer: switch (j.objOrNull('customer')) {
        final Json c => SaleCustomer.fromJson(c),
        null => null,
      },
      customerLabel: j.strOrNull('customer_label') ?? 'Khách lẻ',
      linesCount: j.integerOrNull('lines_count') ?? lines.length,
      total: j.integer('total_amount'),
      paid: j.integerOrNull('paid_amount') ?? 0,
      debt: j.integerOrNull('debt_amount') ?? 0,
      cashGiven: j.integerOrNull('cash_given') ?? 0,
      change: j.integerOrNull('change_amount') ?? 0,
      payment: SalePayment.parse(j.str('payment_status')),
      paymentLabel: j.str('payment_status_label'),
      method: SalePaymentMethod.parse(j.strOrNull('payment_method')),
      offlineAt: j.dateOrNull('offline_at'),
      note: j.strOrNull('note'),
      revision: j.integerOrNull('revision'),
      returnedAmount: j.integerOrNull('returned_amount') ?? 0,
      hasReturns: j.flag('has_returns'),
      shift: switch (j.objOrNull('shift')) {
        final Json sh => SaleShift.fromJson(sh),
        null => null,
      },
      canEdit: j.flag('can_edit'),
      canReturn: j.flag('can_return'),
      unpricedCount:
          j.integerOrNull('unpriced_lines_count') ??
          lines.where((l) => l.unpriced).length,
      lines: lines,
      returns: j.listOf('returns', SaleReturn.fromJson),
      transfer: switch (j.objOrNull('transfer')) {
        final Json t => TransferStatus.fromJson(t),
        null => null,
      },
      proofs: j.listOf('proofs', PaymentProof.fromJson),
    );
  }

  final int id;

  /// "DB-A1-081226-015".
  final String code;
  final DateTime createdAt;
  final String? sellerName;
  final SaleCustomer? customer;

  /// Tên khách, hoặc "Khách lẻ".
  final String customerLabel;
  final int linesCount;
  final int total;

  /// Phần tiền khách trả cho chính đơn này.
  final int paid;

  /// Phần ghi nợ của đơn.
  final int debt;

  /// Tiền khách đưa lúc bán (cộng phần đưa thêm, hoặc số đã ghi lại khi sửa đơn).
  final int cashGiven;

  /// Tiền thối lại khách.
  final int change;
  final SalePayment payment;

  /// "Trả đủ", "Trả một phần", "Ghi nợ".
  final String paymentLabel;

  /// Hình thức khách trả phần [cashGiven].
  final SalePaymentMethod method;

  /// Giờ máy lúc bấm lưu khi mất mạng (đơn gửi bù, `offline_at`); `null` là gửi ngay lúc bán.
  /// [createdAt] là lúc máy chủ nhận, đơn thuộc ca đang mở lúc đó.
  final DateTime? offlineAt;

  /// Ghi chú nhập lúc tạo đơn; `null` là không ghi.
  final String? note;

  /// Số lần đơn đã sửa. Gửi lại khi lưu sửa đơn, để không ghi đè lần sửa ở máy khác hay của
  /// thương lái trên CRM; `null` khi máy chủ chưa gửi (bản API cũ).
  final int? revision;
  final int returnedAmount;
  final bool hasReturns;

  /// Ca của đơn; `null` khi máy chủ chưa gửi (bản API cũ).
  final SaleShift? shift;
  final bool canEdit;
  final bool canReturn;

  /// Số món chưa chốt giá (`unpriced_lines_count`). Lớn hơn 0 thì đơn được làm nổi và phải nhập
  /// giá trước khi chốt ca.
  final int unpricedCount;
  bool get unpriced => unpricedCount > 0;
  final List<SaleLine> lines;
  final List<SaleReturn> returns;

  /// Tiền chuyển khoản về của đơn (`transfer` của `GET /sales/{id}`, máy chủ đối chiếu theo
  /// webhook SePay); `null` khi đơn không trả bằng chuyển khoản.
  final TransferStatus? transfer;

  /// Ảnh chứng minh thanh toán (chi tiết đơn, `proofs`).
  final List<PaymentProof> proofs;

  bool get isRetail => customer == null;

  /// Đơn của ca đã chốt: không sửa được nữa, khách trả hàng thì vẫn ghi được ([returnable]).
  bool get shiftClosed => shift != null && !shift!.isOpen;

  /// Còn ghi trả hàng được: hàng chưa trả hết. Đơn của ca đã chốt cũng được, máy chủ ghi lần trả
  /// vào ca đang mở nên số của ca cũ không đổi.
  bool get returnable => canReturn;

  /// Phần tiền khách đưa dư, đã trừ vào nợ cũ của khách sỉ.
  int get oldDebtPaid {
    final v = cashGiven - paid - change;
    return v > 0 ? v : 0;
  }
}

/// Số liệu ở đầu màn Đơn hàng (`summary` của `GET /sales`).
///
/// Không lọc khách, cách trả hay mã đơn thì là số liệu của các ca trong khoảng.
/// Có lọc thì tính trên các đơn khớp: [collected], [cashCollected], [transferCollected],
/// [debtCollected] là `null`.
class ShiftSalesSummary {
  const ShiftSalesSummary({
    required this.ordersCount,
    required this.debtOrdersCount,
    required this.revenue,
    required this.collected,
    required this.debtCollected,
    required this.newDebt,
    required this.debtCustomersCount,
    this.paidAmount = 0,
    this.cashCollected,
    this.transferCollected,
  });

  factory ShiftSalesSummary.fromJson(Json j) => ShiftSalesSummary(
    ordersCount: j.integerOrNull('orders_count') ?? 0,
    debtOrdersCount: j.integerOrNull('debt_orders_count') ?? 0,
    revenue: j.integerOrNull('revenue') ?? 0,
    collected: j.integerOrNull('collected'),
    debtCollected: j.integerOrNull('debt_collected'),
    newDebt: j.integerOrNull('new_debt') ?? 0,
    debtCustomersCount: j.integerOrNull('debt_customers_count') ?? 0,
    paidAmount: j.integerOrNull('paid_amount') ?? 0,
    cashCollected: j.integerOrNull('cash_collected'),
    transferCollected: j.integerOrNull('transfer_collected'),
  );

  final int ordersCount;
  final int debtOrdersCount;
  final int revenue;

  /// Tiền đã thu: tiền bán cộng thu nợ. `null` khi đang lọc.
  final int? collected;
  final int? debtCollected;
  final int newDebt;
  final int debtCustomersCount;

  /// Khách trả lúc mua (cộng `paid_amount` của các đơn).
  final int paidAmount;

  /// [collected] chia theo hình thức thu: tiền mặt (đã trừ tiền trả lại khách) và chuyển khoản.
  /// `null` khi đang lọc, hoặc máy chủ cũ chưa gửi.
  final int? cashCollected;
  final int? transferCollected;

  /// Có đủ hai phần tiền mặt, chuyển khoản để hiện hai ô riêng.
  bool get hasMethodSplit => cashCollected != null && transferCollected != null;
}

/// Cách trả để lọc đơn (`payment` của `GET /sales`); `null` là tất cả.
extension SalePaymentLabel on SalePayment {
  String get label => switch (this) {
    SalePayment.paid => 'Trả đủ',
    SalePayment.partial => 'Trả một phần',
    SalePayment.debt => 'Ghi nợ',
  };
}

/// Bộ lọc của màn Đơn hàng.
@immutable
class SalesQuery {
  const SalesQuery({
    this.period = const Period.current(),
    this.customer = const CustomerFilter.all(),
    this.payment,
    this.method,
    this.code = '',
  });

  final Period period;
  final CustomerFilter customer;
  final SalePayment? payment;

  /// Hình thức trả (`method` của `GET /sales`); `null` là tất cả.
  final SalePaymentMethod? method;

  /// Mã đơn gõ ở ô tìm (khớp một phần).
  final String code;

  /// Đang lọc gì đó ngoài ca đang mở (hiện nút "Xóa bộ lọc").
  bool get isFiltered => this != const SalesQuery();

  /// Lọc theo khách, cách trả, hình thức trả hoặc mã đơn (số liệu tính trên các đơn khớp).
  bool get narrowsOrders =>
      !customer.isAll ||
      payment != null ||
      method != null ||
      code.trim().isNotEmpty;

  SalesQuery copyWith({
    Period? period,
    CustomerFilter? customer,
    SalePayment? Function()? payment,
    SalePaymentMethod? Function()? method,
    String? code,
  }) => SalesQuery(
    period: period ?? this.period,
    customer: customer ?? this.customer,
    payment: payment == null ? this.payment : payment(),
    method: method == null ? this.method : method(),
    code: code ?? this.code,
  );

  Map<String, Object?> get query => {
    ...period.query,
    'customer': customer.queryValue,
    'payment': payment?.name,
    'method': method?.name,
    'q': code.trim(),
  };

  @override
  bool operator ==(Object other) =>
      other is SalesQuery &&
      other.period == period &&
      other.customer == customer &&
      other.payment == payment &&
      other.method == method &&
      other.code.trim() == code.trim();

  @override
  int get hashCode =>
      Object.hash(period, customer, payment, method, code.trim());
}

/// Một trang của `GET /sales`.
class SalesPage {
  const SalesPage({
    required this.period,
    required this.shiftName,
    required this.filtered,
    required this.summary,
    required this.sales,
    required this.total,
    required this.page,
    required this.lastPage,
    this.cachedAt,
  });

  factory SalesPage.fromJson(Json j) {
    final meta = j.objOrNull('meta');
    final sales = j.listOf('data', Sale.fromJson);
    return SalesPage(
      period: switch (j.objOrNull('period')) {
        final Json p => PeriodInfo.fromJson(p),
        null => null,
      },
      shiftName: switch (j.objOrNull('shift')) {
        final Json s => ShiftName.fromJson(s),
        null => null,
      },
      filtered: j.flag('filtered'),
      summary: ShiftSalesSummary.fromJson(j.obj('summary')),
      sales: sales,
      total: meta?.integerOrNull('total') ?? sales.length,
      page: meta?.integerOrNull('current_page') ?? 1,
      lastPage: meta?.integerOrNull('last_page') ?? 1,
    );
  }

  /// Khoảng đang xem theo máy chủ; `null` với bản API cũ.
  final PeriodInfo? period;

  /// Tên của ca khi đang xem đúng một ca.
  final ShiftName? shiftName;
  final bool filtered;
  final ShiftSalesSummary summary;

  /// Mới nhất trước.
  final List<Sale> sales;

  /// Tổng số đơn khớp (mọi trang).
  final int total;
  final int page;
  final int lastPage;

  /// Mất mạng: trang này là bản giữ trên máy, tải lúc [cachedAt]; `null` là số của máy chủ.
  final DateTime? cachedAt;

  bool get hasMore => page < lastPage;

  /// Bản giữ trên máy của trang này, tải lúc [at]: không tải thêm trang sau được.
  SalesPage cachedCopy(DateTime at) => SalesPage(
    period: period,
    shiftName: shiftName,
    filtered: filtered,
    summary: summary,
    sales: sales,
    total: total,
    page: page,
    lastPage: page,
    cachedAt: at,
  );

  /// Gộp trang sau vào: giữ số liệu của trang đầu, bỏ đơn trùng.
  SalesPage append(SalesPage next) {
    final seen = {for (final s in sales) s.id};
    return SalesPage(
      period: period,
      shiftName: shiftName,
      filtered: filtered,
      summary: summary,
      sales: [...sales, ...next.sales.where((s) => !seen.contains(s.id))],
      total: next.total,
      page: next.page,
      lastPage: next.lastPage,
    );
  }
}

/// Kết quả `PUT /sales/{id}`.
class SaleEditResult {
  const SaleEditResult({
    required this.sale,
    required this.cashRefund,
    required this.debtOffset,
    required this.change,
    required this.debtChange,
    required this.debtAfter,
  });

  factory SaleEditResult.fromJson(Json j) => SaleEditResult(
    sale: Sale.fromJson(j.obj('data')),
    cashRefund: j.integerOrNull('cash_refund_amount') ?? 0,
    debtOffset: j.integerOrNull('debt_offset_amount') ?? 0,
    change: j.integerOrNull('change_amount') ?? 0,
    debtChange: j.integerOrNull('debt_change') ?? 0,
    debtAfter: j.integerOrNull('debt_after'),
  );

  final Sale sale;
  final int cashRefund;
  final int debtOffset;
  final int change;

  /// Nợ của khách thay đổi bao nhiêu, âm là giảm.
  final int debtChange;
  final int? debtAfter;
}

/// Kết quả tính thử `POST /sales/{id}/quote`: tiền và nợ sẽ ra sao nếu lưu lần sửa này.
class SaleEditQuote {
  const SaleEditQuote({
    required this.total,
    required this.paid,
    required this.cashRefund,
    required this.debtOffset,
    required this.debtChange,
    required this.debtAfter,
  });

  factory SaleEditQuote.fromJson(Json j) => SaleEditQuote(
    total: j.integer('total_amount'),
    paid: j.integerOrNull('paid_amount'),
    cashRefund: j.integerOrNull('cash_refund_amount') ?? 0,
    debtOffset: j.integerOrNull('debt_offset_amount') ?? 0,
    debtChange: j.integerOrNull('debt_change') ?? 0,
    debtAfter: j.integerOrNull('debt_after'),
  );

  /// Tổng đơn sau khi sửa theo máy chủ.
  final int total;

  /// Phần khách đã trả cho đơn sau khi sửa.
  final int? paid;
  final int cashRefund;
  final int debtOffset;

  /// Nợ của khách thay đổi bao nhiêu, âm là giảm.
  final int debtChange;

  /// Nợ của khách sau khi sửa; `null` với khách lẻ.
  final int? debtAfter;
}

/// Kết quả tính thử `POST /sales/{id}/returns/quote`.
class ReturnQuote {
  const ReturnQuote({
    required this.total,
    required this.debtOffset,
    required this.cashRefund,
    required this.debtAfter,
    required this.lineAmounts,
  });

  factory ReturnQuote.fromJson(Json j) => ReturnQuote(
    total: j.integer('total_amount'),
    debtOffset: j.integerOrNull('debt_offset_amount') ?? 0,
    cashRefund: j.integerOrNull('cash_refund_amount') ?? 0,
    debtAfter: j.integerOrNull('debt_after'),
    lineAmounts: {
      for (final l in j.objList('lines'))
        l.integer('sale_line_id'): l.integer('amount'),
    },
  );

  final int total;
  final int debtOffset;
  final int cashRefund;
  final int? debtAfter;

  /// Tiền trả của từng dòng, theo id dòng đơn.
  final Map<int, int> lineAmounts;
}

/// Kết quả `POST /sales/{id}/returns`: lần trả vừa ghi và đơn sau khi trả.
class ReturnResult {
  const ReturnResult({required this.saleReturn, required this.sale});

  factory ReturnResult.fromJson(Json j) => ReturnResult(
    saleReturn: SaleReturn.fromJson(j.obj('data')),
    sale: Sale.fromJson(j.obj('sale')),
  );

  final SaleReturn saleReturn;
  final Sale sale;
}

/// Sản phẩm còn hàng tại vựa (`GET /sell/products`), để thêm dòng khi sửa đơn.
class PickProduct {
  const PickProduct({
    required this.id,
    required this.name,
    this.supplierNames = const [],
    this.imageUrl,
    required this.remainingUnits,
    required this.unitName,
    required this.lotsCount,
    required this.defaultPrice,
    required this.priceUnitName,
  });

  factory PickProduct.fromJson(Json j) => PickProduct(
    id: j.integer('id'),
    name: j.str('name'),
    supplierNames: j.supplierNames,
    imageUrl: j.strOrNull('image_url'),
    remainingUnits: j.numberOrNull('remaining_units') ?? 0,
    unitName: j.strOrNull('unit_name') ?? j.strOrNull('base_unit') ?? '',
    lotsCount: j.integerOrNull('lots_count') ?? 0,
    defaultPrice: j.integerOrNull('default_sale_price'),
    priceUnitName: j.strOrNull('price_unit_name'),
  );

  final int id;
  final String name;

  /// Nhà cung cấp của các lô còn hàng, lô cũ trước.
  final List<String> supplierNames;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
  final String? imageUrl;
  final double remainingUnits;
  final String unitName;
  final int lotsCount;
  final int? defaultPrice;
  final String? priceUnitName;
}

/// Một cách bán của lô (`sale_options`): quy cách của lô, đơn vị gốc, hoặc quy cách khác.
class SaleOption {
  const SaleOption({
    required this.packagingId,
    required this.label,
    required this.unitName,
    required this.baseQty,
    required this.suggestedPrice,
    required this.maxQuantity,
    required this.isLotPackaging,
    required this.isDefault,
    required this.isBaseUnit,
  });

  factory SaleOption.fromJson(Json j) => SaleOption(
    packagingId: j.integerOrNull('packaging_id'),
    label: j.str('label'),
    unitName: j.str('unit_name'),
    baseQty: j.numberOrNull('base_qty') ?? 1,
    suggestedPrice: j.integerOrNull('suggested_price'),
    maxQuantity: j.numberOrNull('max_quantity') ?? 0,
    isLotPackaging: j.flag('is_lot_packaging'),
    isDefault: j['is_default'] as bool? ?? j.flag('is_lot_packaging'),
    isBaseUnit: j.flag('is_base_unit'),
  );

  final int? packagingId;
  final String label;
  final String unitName;
  final double baseQty;
  final int? suggestedPrice;
  final double maxQuantity;
  final bool isLotPackaging;

  /// Cách bán chọn sẵn: quy cách nhập, hoặc quy cách mới khi lô đã phân lại hết.
  final bool isDefault;
  final bool isBaseUnit;

  /// Cách bán gửi trong dòng mới, như `POST /sales`.
  Json get wayOfSale {
    if (isLotPackaging) return {'packaging_id': ?packagingId};
    if (isBaseUnit) return {'by_base_unit': true};
    return {'packaging_id': packagingId};
  }
}

/// Lô còn hàng của một sản phẩm (`lots` trong `GET /sell/products/{id}`).
class PickLot {
  const PickLot({
    required this.id,
    required this.receivedAt,
    this.supplierName,
    required this.isOldest,
    required this.options,
  });

  factory PickLot.fromJson(Json j) => PickLot(
    id: j.integer('id'),
    receivedAt: j.dateOrNull('received_at'),
    supplierName: j.supplierName,
    isOldest: j.flag('is_oldest'),
    options: j.listOf('sale_options', SaleOption.fromJson),
  );

  final int id;
  final DateTime? receivedAt;

  /// Nhà cung cấp hàng của lô, null khi lô không ghi.
  final String? supplierName;
  final bool isOldest;
  final List<SaleOption> options;
}

/// Sản phẩm và các lô còn hàng, xếp lô cũ trước.
class PickProductDetail {
  const PickProductDetail({
    required this.id,
    required this.name,
    required this.lots,
  });

  factory PickProductDetail.fromJson(Json j) {
    final p = j.obj('product');
    return PickProductDetail(
      id: p.integer('id'),
      name: p.str('name'),
      lots: j.listOf('lots', PickLot.fromJson),
    );
  }

  final int id;
  final String name;
  final List<PickLot> lots;
}

// ------------------------------------------------------------------ lệnh

/// `GET /sales`: một trang đơn khớp [query] (mới nhất trước) và số liệu.
Future<SalesPage> fetchSales(
  SalesQuery query, {
  int page = 1,
  int perPage = 50,
}) async => SalesPage.fromJson(
  await fetchSalesJson(query, page: page, perPage: perPage),
);

/// Kết quả nguyên văn của `GET /sales`, để giữ một bản trên máy xem lúc mất mạng.
Future<Json> fetchSalesJson(
  SalesQuery query, {
  int page = 1,
  int perPage = 50,
}) => _api.get(
  ApiPaths.sales,
  query: {...query.query, 'per_page': perPage, if (page > 1) 'page': page},
);

/// Số đơn khớp [query] (nút "Xem 6 đơn" của ngăn lọc).
Future<int> countSales(SalesQuery query) async =>
    (await fetchSales(query, perPage: 1)).total;

/// `GET /sales/{id}`: chi tiết đơn, có dòng hàng, các lần trả, `can_edit`, `can_return`.
Future<Sale> fetchSale(int id) async => Sale.fromJson(await fetchSaleJson(id));

/// `data` nguyên văn của `GET /sales/{id}`, để giữ một bản trên máy xem lúc mất mạng.
Future<Json> fetchSaleJson(int id) async =>
    (await _api.get(ApiPaths.sale(id))).obj('data');

/// Số khách sỉ đã trả cho đơn, ghi lại khi lúc bán bấm nhầm (`paid_amount`, `payment_method`).
typedef PaidFix = ({int amount, SalePaymentMethod method});

/// Nội dung một lần sửa đơn. [extraCash] là tiền khách lẻ đưa thêm khi đơn tăng; [paid] thì đơn
/// về đúng số đó, phần thiếu ghi nợ. `null` là để máy chủ tính theo số đã trả lúc bán.
/// [revision] là bản của đơn đang sửa ([Sale.revision]): đơn đã đổi thì máy chủ trả 409 `SALE_CHANGED`.
Json _editBody(List<Json> lines, int extraCash, PaidFix? paid, int? revision) =>
    {
      'lines': lines,
      'revision': ?revision,
      if (extraCash > 0) 'extra_cash': extraCash,
      if (paid != null) ...{
        'paid_amount': paid.amount,
        'payment_method': paid.method.name,
      },
    };

/// `PUT /sales/{id}`: sửa đơn. [lines] gồm dòng đang có (`id`) và dòng thêm mới.
Future<SaleEditResult> updateSale(
  int id, {
  required List<Json> lines,
  int extraCash = 0,
  PaidFix? paid,
  int? revision,
  required String idempotencyKey,
}) async {
  final res = await _api.put(
    ApiPaths.sale(id),
    body: _editBody(lines, extraCash, paid, revision),
    idempotencyKey: idempotencyKey,
  );
  return SaleEditResult.fromJson(res);
}

/// `POST /sales/{id}/quote`: tính thử lần sửa đơn, gửi đúng nội dung của [updateSale], không lưu.
Future<SaleEditQuote> quoteSaleEdit(
  int id, {
  required List<Json> lines,
  int extraCash = 0,
  PaidFix? paid,
  int? revision,
}) async => SaleEditQuote.fromJson(
  await _api.post(
    ApiPaths.saleEditQuote(id),
    body: _editBody(lines, extraCash, paid, revision),
  ),
);

/// `POST /sales/{id}/returns/quote`: tính thử tiền trả lại và phần trừ nợ.
Future<ReturnQuote> quoteReturn(int id, List<Json> lines) async =>
    ReturnQuote.fromJson(
      await _api.post(ApiPaths.saleReturnQuote(id), body: {'lines': lines}),
    );

/// `POST /sales/{id}/returns`: ghi nhận khách trả hàng. [note] trống thì không gửi.
Future<ReturnResult> createReturn(
  int id,
  List<Json> lines, {
  String note = '',
  required String idempotencyKey,
}) async => ReturnResult.fromJson(
  await _api.post(
    ApiPaths.saleReturns(id),
    body: {'lines': lines, if (note.isNotEmpty) 'note': note},
    idempotencyKey: idempotencyKey,
  ),
);

/// `GET /sell/products`: sản phẩm còn hàng tại vựa.
Future<List<PickProduct>> fetchPickProducts() async => (await _api.get(
  ApiPaths.sellProducts,
)).listOf('data', PickProduct.fromJson);

/// `GET /sell/products/{id}`: các lô còn hàng và cách bán của từng lô.
Future<PickProductDetail> fetchPickProduct(int id) async =>
    PickProductDetail.fromJson(await _api.get(ApiPaths.sellProduct(id)));
