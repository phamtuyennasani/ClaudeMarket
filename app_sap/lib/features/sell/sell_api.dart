/// Mô hình và lệnh API của nhóm Bán hàng (A02 đến A06).
/// Xem mục "Bán hàng" ở `backend/docs/api-app-sap.md`.
library;

import 'dart:math' as math;

import 'package:flutter/foundation.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../data/order_draft.dart';
import '../../data/session.dart';

ApiClient get _api => ApiClient.instance;

/// Một sản phẩm còn hàng ở lưới Bán hàng (`GET /sell/products`).
@immutable
class SellProduct {
  const SellProduct({
    required this.id,
    required this.name,
    required this.lotsCount,
    required this.remaining,
    required this.unitName,
    required this.defaultSalePrice,
    required this.priceUnitName,
  });

  factory SellProduct.fromJson(Json j) => SellProduct(
    id: j.integer('id'),
    name: j.str('name'),
    lotsCount: j.integer('lots_count'),
    // Các lô khác quy cách thì máy chủ không gửi `remaining_units`
    // và `unit_name` là đơn vị gốc: hiện theo `remaining_qty`.
    remaining: j.numberOrNull('remaining_units') ?? j.number('remaining_qty'),
    unitName: j.str('unit_name'),
    defaultSalePrice: j.integerOrNull('default_sale_price'),
    priceUnitName: j.strOrNull('price_unit_name') ?? j.str('unit_name'),
  );

  final int id;
  final String name;
  final int lotsCount;

  /// Còn bao nhiêu, tính theo [unitName].
  final double remaining;
  final String unitName;

  /// Giá bán mặc định của lô cũ nhất, theo [priceUnitName]. `null` khi lô chưa có giá.
  final int? defaultSalePrice;
  final String priceUnitName;

  /// "Còn 22 thùng, 2 lô"
  String get caption => 'Còn ${qty(remaining)} $unitName, $lotsCount lô';
}

/// Một cách bán của lô (một mục `sale_options` trong `GET /sell/products/{id}`).
@immutable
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
    required this.factorEditable,
  });

  factory SaleOption.fromJson(Json j) => SaleOption(
    packagingId: j.integerOrNull('packaging_id'),
    label: j.str('label'),
    unitName: j.str('unit_name'),
    baseQty: j.number('base_qty'),
    suggestedPrice: j.integerOrNull('suggested_price'),
    maxQuantity: j.number('max_quantity'),
    isLotPackaging: j.flag('is_lot_packaging'),
    isBaseUnit: j.flag('is_base_unit'),
    factorEditable: j.flag('factor_editable'),
  );

  final int? packagingId;

  /// "Thùng 20 kg", "Bịch 10 kg", "Ký".
  final String label;
  final String unitName;

  /// Hệ số: một [unitName] bằng bao nhiêu đơn vị gốc.
  final double baseQty;
  final int? suggestedPrice;
  final double maxQuantity;
  final bool isLotPackaging;
  final bool isBaseUnit;
  final bool factorEditable;

  /// Cùng loại cách bán (để giữ lựa chọn khi đổi sang lô khác).
  bool sameKindAs(SaleOption other) => isBaseUnit
      ? other.isBaseUnit
      : !other.isBaseUnit && other.packagingId == packagingId;

  /// Giá gợi ý khi đổi hệ số: quy theo giá gợi ý của hệ số mặc định.
  int priceFor(double factor) {
    final p = suggestedPrice ?? 0;
    if (p == 0 || baseQty <= 0 || factor == baseQty) return p;
    return (p * factor / baseQty).round();
  }
}

/// Một lô còn hàng của sản phẩm ở hộp Chọn lô (A03).
@immutable
class SellLot {
  const SellLot({
    required this.id,
    required this.receiptCode,
    required this.receivedAt,
    required this.ageDays,
    required this.isOldest,
    required this.remainingQty,
    required this.baseUnit,
    required this.saleOptions,
  });

  factory SellLot.fromJson(Json j) => SellLot(
    id: j.integer('id'),
    receiptCode: j.strOrNull('receipt_code'),
    receivedAt: j.date('received_at'),
    ageDays: j.integerOrNull('age_days') ?? 0,
    isOldest: j.flag('is_oldest'),
    remainingQty: j.number('remaining_qty'),
    baseUnit: j.str('base_unit'),
    saleOptions: j.listOf('sale_options', SaleOption.fromJson),
  );

  final int id;

  /// "PN-051226-01".
  final String? receiptCode;
  final DateTime receivedAt;
  final int ageDays;

  /// Lô cũ nhất, nên bán trước (máy chủ chỉ đánh dấu khi sản phẩm có từ hai lô).
  final bool isOldest;

  /// Còn bao nhiêu theo đơn vị gốc.
  final double remainingQty;
  final String baseUnit;
  final List<SaleOption> saleOptions;

  /// Cách bán theo quy cách nhập của lô.
  SaleOption get lotOption => saleOptions.firstWhere(
    (o) => o.isLotPackaging,
    orElse: () => saleOptions.first,
  );

  /// Cách bán cùng loại với [option] ở lô này; không có thì theo quy cách của lô.
  SaleOption optionLike(SaleOption? option) {
    if (option == null) return lotOption;
    return saleOptions.firstWhere(
      (o) => o.sameKindAs(option),
      orElse: () => lotOption,
    );
  }
}

/// Dữ liệu hộp Chọn lô: sản phẩm và các lô còn hàng, cũ trước.
@immutable
class ProductLots {
  const ProductLots({
    required this.productId,
    required this.productName,
    required this.baseUnit,
    required this.lots,
  });

  factory ProductLots.fromJson(Json j) {
    final p = j.obj('product');
    return ProductLots(
      productId: p.integer('id'),
      productName: p.str('name'),
      baseUnit: p.str('base_unit'),
      lots: j.listOf('lots', SellLot.fromJson),
    );
  }

  final int productId;
  final String productName;
  final String baseUnit;
  final List<SellLot> lots;
}

/// Kết quả tính thử màn Thanh toán (`POST /sales/quote`).
@immutable
class SaleQuote {
  const SaleQuote({
    required this.totalAmount,
    required this.cashGiven,
    required this.paidAmount,
    required this.debtAmount,
    required this.debtPaymentAmount,
    required this.changeAmount,
    required this.paymentStatus,
    required this.paymentStatusLabel,
    required this.debtBefore,
    required this.debtAfter,
  });

  factory SaleQuote.fromJson(Json j) => SaleQuote(
    totalAmount: j.integer('total_amount'),
    cashGiven: j.integer('cash_given'),
    paidAmount: j.integer('paid_amount'),
    debtAmount: j.integer('debt_amount'),
    debtPaymentAmount: j.integerOrNull('debt_payment_amount') ?? 0,
    changeAmount: j.integer('change_amount'),
    paymentStatus: j.str('payment_status'),
    paymentStatusLabel: j.str('payment_status_label'),
    debtBefore: j.integerOrNull('debt_before'),
    debtAfter: j.integerOrNull('debt_after'),
  );

  final int totalAmount;
  final int cashGiven;
  final int paidAmount;

  /// Ghi nợ từ đơn này.
  final int debtAmount;

  /// Phần dư trừ vào nợ cũ.
  final int debtPaymentAmount;

  /// Tiền trả lại khách.
  final int changeAmount;

  /// `paid`, `partial`, `debt`.
  final String paymentStatus;

  /// "Trả đủ", "Trả một phần", "Ghi nợ".
  final String paymentStatusLabel;

  /// Nợ của khách sỉ trước và sau đơn; khách lẻ là `null`.
  final int? debtBefore;
  final int? debtAfter;
}

/// Đơn đã lưu, cho hộp "Đã lưu đơn" (A06).
@immutable
class SavedSale {
  const SavedSale({
    required this.id,
    required this.code,
    required this.createdAt,
    required this.customerId,
    required this.customerName,
    required this.totalAmount,
    required this.paidAmount,
    required this.debtAmount,
    required this.cashGiven,
    required this.changeAmount,
    required this.paymentStatus,
    required this.paymentStatusLabel,
    required this.debtAfter,
    required this.justSaved,
    this.debtPaymentFromServer,
  });

  /// Một đơn trong `data` của `POST /sales` ([justSaved], kèm `debt_after`)
  /// hoặc của `GET /sales` (lấy nợ hiện tại của khách).
  factory SavedSale.fromJson(
    Json j, {
    required bool justSaved,
    int? debtAfter,
  }) {
    final customer = j.objOrNull('customer');
    return SavedSale(
      id: j.integer('id'),
      code: j.str('code'),
      createdAt: j.date('created_at'),
      customerId: customer?.integer('id'),
      customerName: j.strOrNull('customer_label') ?? 'Khách lẻ',
      totalAmount: j.integer('total_amount'),
      paidAmount: j.integer('paid_amount'),
      debtAmount: j.integer('debt_amount'),
      cashGiven: j.integer('cash_given'),
      changeAmount: j.integer('change_amount'),
      paymentStatus: j.str('payment_status'),
      paymentStatusLabel: j.str('payment_status_label'),
      debtAfter: justSaved
          ? debtAfter
          : customer?.integerOrNull('debt_balance'),
      justSaved: justSaved,
      debtPaymentFromServer: j.integerOrNull('debt_payment_amount'),
    );
  }

  final int id;

  /// "DB-A1-081226-015".
  final String code;
  final DateTime createdAt;
  final int? customerId;
  final String customerName;
  final int totalAmount;
  final int paidAmount;
  final int debtAmount;
  final int cashGiven;
  final int changeAmount;
  final String paymentStatus;
  final String paymentStatusLabel;

  /// Nợ của khách sỉ: sau đơn khi [justSaved], còn không là nợ hiện tại.
  final int? debtAfter;

  /// Vừa lưu ở máy này (có `debt_after` đúng của đơn).
  final bool justSaved;

  bool get isRetail => customerId == null;

  /// `debt_payment_amount` của chi tiết đơn (máy chủ cũ không có).
  final int? debtPaymentFromServer;

  /// Phần tiền khách đưa dư ra đã trừ vào nợ cũ: `debt_payment_amount` của
  /// chi tiết đơn, không có thì suy từ tiền khách đưa.
  int get debtPaymentAmount =>
      debtPaymentFromServer ??
      math.max(0, cashGiven - paidAmount - changeAmount);
}

/// Một trang khách cho màn Chọn khách và tổng số khách khớp.
@immutable
class CustomerPage {
  const CustomerPage(this.customers, this.total);
  final List<DraftCustomer> customers;
  final int total;

  /// Máy chủ còn khách chưa gửi về (phải tìm bằng `q`).
  bool get partial => total > customers.length;
}

/// `GET /sell/products`: sản phẩm còn hàng tại sạp.
Future<List<SellProduct>> fetchSellProducts({String? q}) async {
  final res = await _api.get('/sell/products', query: {'q': q});
  return res.listOf('data', SellProduct.fromJson);
}

/// `GET /sell/products/{id}`: các lô còn hàng (cũ trước) và cách bán của từng lô.
Future<ProductLots> fetchProductLots(int productId) async =>
    ProductLots.fromJson(await _api.get('/sell/products/$productId'));

/// `POST /sales/quote`: tính thử, không lưu.
Future<SaleQuote> quoteSale(Json body) async =>
    SaleQuote.fromJson(await _api.post('/sales/quote', body: body));

/// `POST /sales`: lưu đơn. Mất mạng thì gửi lại đúng [idempotencyKey].
Future<SavedSale> createSale(
  Json body, {
  required String idempotencyKey,
}) async {
  final res = await _api.post(
    '/sales',
    body: body,
    idempotencyKey: idempotencyKey,
  );
  return SavedSale.fromJson(
    res.obj('data'),
    justSaved: true,
    debtAfter: res.integerOrNull('debt_after'),
  );
}

/// `GET /customers?filter=all&q=`: khách đang hoạt động của sạp.
Future<CustomerPage> fetchSellCustomers({String? q}) async {
  final res = await _api.get('/customers', query: {'filter': 'all', 'q': q});
  final customers = res.listOf('data', DraftCustomer.fromJson);
  final total = res.objOrNull('meta')?.integerOrNull('total');
  return CustomerPage(customers, total ?? customers.length);
}

/// Đơn mới nhất của ca đang mở (`GET /sales`, phần tử đầu); ca chưa có đơn thì `null`.
Future<SavedSale?> fetchLatestSale() async {
  final res = await _api.get('/sales', query: {'per_page': 1});
  final list = res.objList('data');
  return list.isEmpty ? null : SavedSale.fromJson(list.first, justSaved: false);
}

/// Danh mục còn hàng của sạp. Giữ lại giữa các lần mở màn Bán hàng
/// để không phải hiện khung xương mỗi lần quay lại.
class SellCatalog extends ChangeNotifier {
  SellCatalog._();
  static final instance = SellCatalog._();

  /// `null` khi chưa tải lần nào (hiện khung xương).
  List<SellProduct>? products;

  /// Lỗi của lần tải gần nhất khi chưa có [products].
  Object? error;
  bool loading = false;
  int? _stallId;
  int _seq = 0;

  /// Tải lại danh mục. Lỗi khi chưa có danh mục thì giữ ở [error] (màn hiện
  /// "Không tải được"); đã có danh mục cũ thì giữ danh mục cũ và trả lỗi về để báo.
  Future<Object?> load() async {
    final stallId = AppSession.instance.stallId;
    if (stallId != _stallId) {
      _stallId = stallId;
      products = null;
    }
    final seq = ++_seq;
    loading = true;
    error = null;
    notifyListeners();
    Object? failure;
    try {
      final list = await fetchSellProducts();
      if (seq == _seq) products = list;
    } on Object catch (e) {
      if (seq == _seq && products == null) error = e;
      failure = e;
    }
    if (seq == _seq) {
      loading = false;
      notifyListeners();
    }
    return failure;
  }
}
