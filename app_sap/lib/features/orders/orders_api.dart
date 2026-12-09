import '../../api/api_client.dart';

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
  });

  factory SaleReturn.fromJson(Json j) => SaleReturn(
    id: j.integer('id'),
    createdAt: j.date('created_at'),
    total: j.integer('total_amount'),
    debtOffset: j.integerOrNull('debt_offset_amount') ?? 0,
    cashRefund: j.integerOrNull('cash_refund_amount') ?? 0,
    debtAfter: j.integerOrNull('debt_after'),
    lines: j.listOf('lines', SaleReturnLine.fromJson),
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
    this.canEdit = false,
    this.canReturn = false,
    this.lines = const [],
    this.returns = const [],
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
      returnedAmount: j.integerOrNull('returned_amount') ?? 0,
      hasReturns: j.flag('has_returns'),
      canEdit: j.flag('can_edit'),
      canReturn: j.flag('can_return'),
      lines: lines,
      returns: j.listOf('returns', SaleReturn.fromJson),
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

  /// Tiền khách đưa lúc bán (cộng phần đưa thêm khi sửa đơn).
  final int cashGiven;

  /// Tiền thối lại khách.
  final int change;
  final SalePayment payment;

  /// "Trả đủ", "Trả một phần", "Ghi nợ".
  final String paymentLabel;
  final int returnedAmount;
  final bool hasReturns;
  final bool canEdit;
  final bool canReturn;
  final List<SaleLine> lines;
  final List<SaleReturn> returns;

  bool get isRetail => customer == null;

  /// Phần tiền khách đưa dư, đã trừ vào nợ cũ của khách sỉ.
  int get oldDebtPaid {
    final v = cashGiven - paid - change;
    return v > 0 ? v : 0;
  }
}

/// Số liệu ca ở đầu màn Đơn trong ca (`summary` của `GET /sales`).
class ShiftSalesSummary {
  const ShiftSalesSummary({
    required this.ordersCount,
    required this.debtOrdersCount,
    required this.revenue,
    required this.collected,
    required this.debtCollected,
    required this.newDebt,
    required this.debtCustomersCount,
  });

  factory ShiftSalesSummary.fromJson(Json j) => ShiftSalesSummary(
    ordersCount: j.integerOrNull('orders_count') ?? 0,
    debtOrdersCount: j.integerOrNull('debt_orders_count') ?? 0,
    revenue: j.integerOrNull('revenue') ?? 0,
    collected: j.integerOrNull('collected') ?? 0,
    debtCollected: j.integerOrNull('debt_collected') ?? 0,
    newDebt: j.integerOrNull('new_debt') ?? 0,
    debtCustomersCount: j.integerOrNull('debt_customers_count') ?? 0,
  );

  final int ordersCount;
  final int debtOrdersCount;
  final int revenue;

  /// Tiền đã thu: tiền bán cộng thu nợ.
  final int collected;
  final int debtCollected;
  final int newDebt;
  final int debtCustomersCount;
}

/// Đơn của một ca: `GET /sales`.
class ShiftSales {
  const ShiftSales({
    required this.shiftDate,
    required this.summary,
    required this.sales,
  });

  final DateTime? shiftDate;
  final ShiftSalesSummary summary;

  /// Mới nhất trước.
  final List<Sale> sales;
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

/// Sản phẩm còn hàng tại sạp (`GET /sell/products`), để thêm dòng khi sửa đơn.
class PickProduct {
  const PickProduct({
    required this.id,
    required this.name,
    required this.remainingUnits,
    required this.unitName,
    required this.lotsCount,
    required this.defaultPrice,
    required this.priceUnitName,
  });

  factory PickProduct.fromJson(Json j) => PickProduct(
    id: j.integer('id'),
    name: j.str('name'),
    remainingUnits: j.numberOrNull('remaining_units') ?? 0,
    unitName: j.strOrNull('unit_name') ?? j.strOrNull('base_unit') ?? '',
    lotsCount: j.integerOrNull('lots_count') ?? 0,
    defaultPrice: j.integerOrNull('default_sale_price'),
    priceUnitName: j.strOrNull('price_unit_name'),
  );

  final int id;
  final String name;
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
    isBaseUnit: j.flag('is_base_unit'),
  );

  final int? packagingId;
  final String label;
  final String unitName;
  final double baseQty;
  final int? suggestedPrice;
  final double maxQuantity;
  final bool isLotPackaging;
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
    required this.isOldest,
    required this.options,
  });

  factory PickLot.fromJson(Json j) => PickLot(
    id: j.integer('id'),
    receivedAt: j.dateOrNull('received_at'),
    isOldest: j.flag('is_oldest'),
    options: j.listOf('sale_options', SaleOption.fromJson),
  );

  final int id;
  final DateTime? receivedAt;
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

/// `GET /sales`: đơn của ca đang mở và số liệu ca. Lấy hết các trang (100 đơn một trang).
Future<ShiftSales> fetchShiftSales() async {
  final sales = <Sale>[];
  Json? first;
  var page = 1;
  while (true) {
    final res = await _api.get(
      '/sales',
      query: {'per_page': 100, if (page > 1) 'page': page},
    );
    first ??= res;
    sales.addAll(res.listOf('data', Sale.fromJson));
    final meta = res.objOrNull('meta');
    final last = meta?.integerOrNull('last_page') ?? 1;
    if (page >= last || page >= 20) break;
    page++;
  }
  return ShiftSales(
    shiftDate: first.objOrNull('shift')?.dateOrNull('work_date'),
    summary: ShiftSalesSummary.fromJson(first.obj('summary')),
    sales: sales,
  );
}

/// `GET /sales/{id}`: chi tiết đơn, có dòng hàng, các lần trả, `can_edit`, `can_return`.
Future<Sale> fetchSale(int id) async =>
    Sale.fromJson((await _api.get('/sales/$id')).obj('data'));

/// `PUT /sales/{id}`: sửa đơn. [lines] gồm dòng đang có (`id`) và dòng thêm mới.
Future<SaleEditResult> updateSale(
  int id, {
  required List<Json> lines,
  int extraCash = 0,
  required String idempotencyKey,
}) async {
  final res = await _api.put(
    '/sales/$id',
    body: {'lines': lines, if (extraCash > 0) 'extra_cash': extraCash},
    idempotencyKey: idempotencyKey,
  );
  return SaleEditResult.fromJson(res);
}

/// `POST /sales/{id}/returns/quote`: tính thử tiền trả lại và phần trừ nợ.
Future<ReturnQuote> quoteReturn(int id, List<Json> lines) async =>
    ReturnQuote.fromJson(
      await _api.post('/sales/$id/returns/quote', body: {'lines': lines}),
    );

/// `POST /sales/{id}/returns`: ghi nhận khách trả hàng.
Future<ReturnResult> createReturn(
  int id,
  List<Json> lines, {
  required String idempotencyKey,
}) async => ReturnResult.fromJson(
  await _api.post(
    '/sales/$id/returns',
    body: {'lines': lines},
    idempotencyKey: idempotencyKey,
  ),
);

/// `GET /sell/products`: sản phẩm còn hàng tại sạp.
Future<List<PickProduct>> fetchPickProducts() async =>
    (await _api.get('/sell/products')).listOf('data', PickProduct.fromJson);

/// `GET /sell/products/{id}`: các lô còn hàng và cách bán của từng lô.
Future<PickProductDetail> fetchPickProduct(int id) async =>
    PickProductDetail.fromJson(await _api.get('/sell/products/$id'));
