/// Mô hình và lệnh API của nhóm Bán hàng (A02 đến A06).
/// Xem mục "Bán hàng" ở `backend/docs/api-app-sap.md`.
library;

import 'dart:math' as math;

import 'package:flutter/foundation.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/paged.dart';
import '../../data/order_draft.dart';
import '../../data/payment_method.dart';
import '../../widgets/supplier_text.dart';

ApiClient get _api => ApiClient.instance;

/// Một sản phẩm còn hàng ở lưới Bán hàng (`GET /sell/products`).
@immutable
class SellProduct {
  const SellProduct({
    required this.id,
    required this.name,
    this.supplierNames = const [],
    required this.lotsCount,
    required this.remaining,
    required this.unitName,
    required this.defaultSalePrice,
    required this.priceUnitName,
    this.imageUrl,
  });

  factory SellProduct.fromJson(Json j) => SellProduct(
    id: j.integer('id'),
    name: j.str('name'),
    supplierNames: j.supplierNames,
    lotsCount: j.integer('lots_count'),
    // Các lô khác quy cách thì `unit_name` là đơn vị gốc; máy chủ cũ gửi
    // `remaining_units` là null, khi đó hiện theo `remaining_qty`.
    remaining: j.numberOrNull('remaining_units') ?? j.number('remaining_qty'),
    unitName: j.str('unit_name'),
    defaultSalePrice: j.integerOrNull('default_sale_price'),
    priceUnitName: j.strOrNull('price_unit_name') ?? j.str('unit_name'),
    imageUrl: j.strOrNull('image_url'),
  );

  final int id;
  final String name;

  /// Nhà cung cấp của các lô còn hàng, lô cũ trước.
  final List<String> supplierNames;
  final int lotsCount;

  /// Còn bao nhiêu, tính theo [unitName].
  final double remaining;
  final String unitName;

  /// Giá bán mặc định của lô cũ nhất, theo [priceUnitName]. `null` khi lô chưa có giá.
  final int? defaultSalePrice;
  final String priceUnitName;

  /// Ảnh thương lái tải lên ở CRM (`GET /products/{id}/image`); `null` khi chưa có ảnh.
  final String? imageUrl;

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
    required this.isDefault,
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
    isDefault: j['is_default'] as bool? ?? j.flag('is_lot_packaging'),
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

  /// Cách bán chọn sẵn: quy cách nhập, hoặc quy cách mới khi lô đã phân lại hết. Máy chủ và
  /// bản chụp cũ không có `is_default` thì là quy cách nhập.
  final bool isDefault;
  final bool isBaseUnit;
  final bool factorEditable;

  /// Cùng loại cách bán (để giữ lựa chọn khi đổi sang lô khác).
  bool sameKindAs(SaleOption other) => isBaseUnit
      ? other.isBaseUnit
      : !other.isBaseUnit && other.packagingId == packagingId;

  /// Giá gợi ý khi đổi hệ số: quy theo giá gợi ý của hệ số mặc định.
  int? priceFor(double factor) {
    final p = suggestedPrice;
    if (p == null || p == 0) return null;
    if (baseQty <= 0 || factor == baseQty) return p;
    return (p * factor / baseQty).round();
  }
}

/// Một lô còn hàng của sản phẩm ở hộp Chọn lô (A03).
@immutable
class SellLot {
  const SellLot({
    required this.id,
    required this.receiptCode,
    this.supplierName,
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
    supplierName: j.supplierName,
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

  /// Nhà cung cấp hàng của lô (`supplier_name`), null khi lô không có nhà cung cấp.
  final String? supplierName;
  final DateTime receivedAt;
  final int ageDays;

  /// Lô cũ nhất, nên bán trước (máy chủ chỉ đánh dấu khi sản phẩm có từ hai lô).
  final bool isOldest;

  /// Còn bao nhiêu theo đơn vị gốc.
  final double remainingQty;
  final String baseUnit;
  final List<SaleOption> saleOptions;

  /// Cách bán chọn sẵn của lô.
  SaleOption get lotOption => saleOptions.firstWhere(
    (o) => o.isDefault,
    orElse: () => saleOptions.first,
  );

  /// Cách bán cùng loại với [option] ở lô này; không có thì theo cách bán chọn sẵn của lô.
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
    this.imageUrl,
    required this.baseUnit,
    required this.lots,
  });

  factory ProductLots.fromJson(Json j) {
    final p = j.obj('product');
    return ProductLots(
      productId: p.integer('id'),
      productName: p.str('name'),
      imageUrl: p.strOrNull('image_url'),
      baseUnit: p.str('base_unit'),
      lots: j.listOf('lots', SellLot.fromJson),
    );
  }

  final int productId;
  final String productName;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
  final String? imageUrl;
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
    this.method = SalePaymentMethod.cash,
    this.pendingId,
    this.unpricedCount = 0,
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
      method: SalePaymentMethod.parse(j.strOrNull('payment_method')),
      unpricedCount: j.integerOrNull('unpriced_lines_count') ?? 0,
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

  /// Hình thức của tiền khách đưa ([cashGiven]).
  final SalePaymentMethod method;

  /// Nợ của khách sỉ: sau đơn khi [justSaved], còn không là nợ hiện tại.
  final int? debtAfter;

  /// Vừa lưu ở máy này (có `debt_after` đúng của đơn).
  final bool justSaved;

  bool get isRetail => customerId == null;

  /// Số món bán giá 0đ, chưa chốt giá.
  final int unpricedCount;

  /// Đơn lưu lúc mất mạng, đang nằm trong hàng chờ gửi (mã giao dịch trên máy): chưa có
  /// [id] và [code] của máy chủ.
  final String? pendingId;
  bool get isPending => pendingId != null;

  /// `debt_payment_amount` của chi tiết đơn (máy chủ cũ không có).
  final int? debtPaymentFromServer;

  /// Phần tiền khách đưa dư ra đã trừ vào nợ cũ: `debt_payment_amount` của
  /// chi tiết đơn, không có thì suy từ tiền khách đưa.
  int get debtPaymentAmount =>
      debtPaymentFromServer ??
      math.max(0, cashGiven - paidAmount - changeAmount);
}

/// Khách sỉ của vựa cho màn Chọn khách (`GET /customers?filter=all`): các trang đã tải gộp lại.
@immutable
class CustomerPage implements PagedData<CustomerPage> {
  const CustomerPage({
    required this.customers,
    required this.page,
    required this.lastPage,
  });

  factory CustomerPage.fromJson(Json j) {
    final meta = j.objOrNull('meta');
    return CustomerPage(
      customers: j.listOf('data', DraftCustomer.fromJson),
      page: meta?.integerOrNull('current_page') ?? 1,
      lastPage: meta?.integerOrNull('last_page') ?? 1,
    );
  }

  final List<DraftCustomer> customers;

  @override
  final int page;
  final int lastPage;

  /// Máy chủ còn khách chưa gửi về: cuộn tới cuối thì tải trang sau, tìm thì hỏi máy chủ bằng `q`.
  @override
  bool get hasMore => page < lastPage;

  @override
  CustomerPage append(CustomerPage next) {
    final seen = {for (final c in customers) c.id};
    return CustomerPage(
      customers: [
        ...customers,
        ...next.customers.where((c) => !seen.contains(c.id)),
      ],
      page: next.page,
      lastPage: next.lastPage,
    );
  }
}

/// Chờ máy chủ ở các màn bán hàng: mất mạng thì sớm chuyển sang bản chụp trên máy.
const sellWait = Duration(seconds: 8);

/// `GET /sell/products`: sản phẩm còn hàng tại vựa.
Future<List<SellProduct>> fetchSellProducts({String? q}) async {
  final res = await _api.get(
    ApiPaths.sellProducts,
    query: {'q': q},
    wait: sellWait,
  );
  return res.listOf('data', SellProduct.fromJson);
}

/// `GET /sell/products/{id}`: các lô còn hàng (cũ trước) và cách bán của từng lô.
Future<ProductLots> fetchProductLots(int productId) async =>
    ProductLots.fromJson(
      await _api.get(ApiPaths.sellProduct(productId), wait: sellWait),
    );

/// `POST /sales/quote`: tính thử, không lưu.
Future<SaleQuote> quoteSale(Json body) async =>
    SaleQuote.fromJson(await _api.post(ApiPaths.saleQuote, body: body));

/// `GET /customers?filter=all&q=&page=`: khách đang hoạt động của vựa, mỗi lần một trang.
Future<CustomerPage> fetchSellCustomers({String? q, int page = 1}) async {
  final res = await _api.get(
    ApiPaths.customers,
    query: {'filter': 'all', 'q': q, if (page > 1) 'page': page},
    wait: sellWait,
  );
  return CustomerPage.fromJson(res);
}

/// Đơn mới nhất của ca đang mở (`GET /sales`, phần tử đầu); ca chưa có đơn thì `null`.
Future<SavedSale?> fetchLatestSale() async {
  final res = await _api.get(ApiPaths.sales, query: {'per_page': 1});
  final list = res.objList('data');
  return list.isEmpty ? null : SavedSale.fromJson(list.first, justSaved: false);
}
