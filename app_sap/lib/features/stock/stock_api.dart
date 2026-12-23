import '../../api/api_client.dart';
import '../../widgets/supplier_text.dart';

/// Lô tồn quá số ngày cho phép (gắn nhãn "Tồn n ngày").
class AgingLot {
  const AgingLot({
    required this.id,
    required this.productName,
    required this.receivedAt,
  });

  factory AgingLot.fromJson(Json j) => AgingLot(
    id: j.integer('id'),
    productName: j.str('product_name'),
    receivedAt: j.date('received_at'),
  );

  final int id;
  final String productName;
  final DateTime receivedAt;
}

/// Dải số liệu đầu màn D01.
class StockSummary {
  const StockSummary({
    required this.lotsCount,
    required this.productsCount,
    required this.agingLotsCount,
    required this.agingLots,
    required this.noPriceLotsCount,
  });

  factory StockSummary.fromJson(Json j) => StockSummary(
    lotsCount: j.integer('lots_count'),
    productsCount: j.integer('products_count'),
    agingLotsCount: j.integer('aging_lots_count'),
    agingLots: j.listOf('aging_lots', AgingLot.fromJson),
    noPriceLotsCount: j.integer('no_price_lots_count'),
  );

  static const empty = StockSummary(
    lotsCount: 0,
    productsCount: 0,
    agingLotsCount: 0,
    agingLots: [],
    noPriceLotsCount: 0,
  );

  final int lotsCount;
  final int productsCount;
  final int agingLotsCount;

  /// Tối đa 5 lô tồn lâu nhất.
  final List<AgingLot> agingLots;
  final int noPriceLotsCount;
}

/// Một lô còn hàng. Số `*_qty` theo đơn vị gốc (kg, bó), `*_units` theo quy cách nhập.
class StockLot {
  const StockLot({
    required this.id,
    required this.productName,
    required this.baseUnit,
    required this.receivedAt,
    required this.ageDays,
    required this.isAging,
    required this.packagingLabel,
    required this.unitName,
    required this.receivedUnits,
    required this.remainingQty,
    required this.remainingUnits,
    this.receiptId,
    this.receiptCode,
    this.supplierName,
    this.defaultSalePrice,
    this.baoPrice,
    this.baoPriceLocked = false,
  });

  factory StockLot.fromJson(Json j) {
    final p = j.obj('packaging');
    return StockLot(
      id: j.integer('id'),
      productName: j.str('product_name'),
      baseUnit: j.str('base_unit'),
      receiptId: j.integerOrNull('receipt_id'),
      receiptCode: j.strOrNull('receipt_code'),
      supplierName: j.supplierName,
      receivedAt: j.date('received_at'),
      ageDays: j.integerOrNull('age_days') ?? 0,
      isAging: j.flag('is_aging'),
      packagingLabel: p.str('label'),
      unitName: p.str('unit_name'),
      receivedUnits: j.number('received_units'),
      remainingQty: j.number('remaining_qty'),
      remainingUnits: j.number('remaining_units'),
      defaultSalePrice: j.integerOrNull('default_sale_price'),
      baoPrice: j.integerOrNull('bao_price'),
      baoPriceLocked: j.flag('bao_price_locked'),
    );
  }

  final int id;
  final String productName;

  /// Đơn vị gốc: "kg", "bó".
  final String baseUnit;
  final int? receiptId;

  /// "PN-051226-01".
  final String? receiptCode;

  /// Nhà cung cấp hàng của lô (`supplier_name`), null khi lô không có nhà cung cấp.
  final String? supplierName;
  final DateTime receivedAt;
  final int ageDays;

  /// Tồn quá 2 ngày.
  final bool isAging;

  /// "Thùng 20 kg".
  final String packagingLabel;

  /// "thùng", "bịch", "kg", "bó".
  final String unitName;
  final double receivedUnits;
  final double remainingQty;
  final double remainingUnits;

  /// Giá bán mặc định một quy cách; `null` là chưa có.
  final int? defaultSalePrice;
  final int? baoPrice;
  final bool baoPriceLocked;
}

/// Một sản phẩm còn hàng kèm các lô (lô cũ nhất trước).
class StockProduct {
  const StockProduct({
    required this.id,
    required this.name,
    this.imageUrl,
    required this.baseUnit,
    required this.remainingQty,
    required this.remainingUnits,
    required this.unitName,
    required this.lots,
  });

  factory StockProduct.fromJson(Json j) => StockProduct(
    id: j.integer('id'),
    name: j.str('name'),
    imageUrl: j.strOrNull('image_url'),
    baseUnit: j.str('base_unit'),
    remainingQty: j.number('remaining_qty'),
    // Các lô khác quy cách thì `unit_name` là đơn vị gốc; máy chủ cũ gửi
    // `remaining_units` là null, khi đó lấy `remaining_qty` (cùng đơn vị gốc).
    remainingUnits:
        j.numberOrNull('remaining_units') ?? j.number('remaining_qty'),
    unitName: j.str('unit_name'),
    lots: j.listOf('lots', StockLot.fromJson),
  );

  final int id;
  final String name;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
  final String? imageUrl;
  final String baseUnit;
  final double remainingQty;
  final double remainingUnits;
  final String unitName;
  final List<StockLot> lots;

  /// Nhà cung cấp của các lô, lô cũ trước, không lặp.
  List<String> get supplierNames => [
    ...{for (final l in lots) ?l.supplierName},
  ];
}

class StockData {
  const StockData({required this.summary, required this.products});

  factory StockData.fromJson(Json j) => StockData(
    summary: StockSummary.fromJson(j.obj('summary')),
    products: j.listOf('data', StockProduct.fromJson),
  );

  final StockSummary summary;
  final List<StockProduct> products;
}

/// Một lần thương lái điều chỉnh tồn trên lô.
class LotAdjustment {
  const LotAdjustment({
    required this.createdAt,
    required this.beforeUnits,
    required this.deltaUnits,
    required this.afterUnits,
    this.note,
    this.user,
  });

  factory LotAdjustment.fromJson(Json j) => LotAdjustment(
    createdAt: j.date('created_at'),
    beforeUnits: j.number('before_units'),
    deltaUnits: j.number('delta_units'),
    afterUnits: j.number('after_units'),
    note: j.strOrNull('note'),
    user: j.strOrNull('user'),
  );

  final DateTime createdAt;
  final double beforeUnits;
  final double deltaUnits;
  final double afterUnits;
  final String? note;

  /// Người điều chỉnh.
  final String? user;
}

/// Chi tiết lô (D02): số nhận, bán, còn, hao hụt, giá và lịch sử điều chỉnh.
class LotDetail {
  const LotDetail({
    required this.lot,
    required this.soldUnits,
    required this.netReceivedUnits,
    required this.adjustedUnits,
    required this.shrinkQty,
    required this.canChangeDefaultPrice,
    required this.adjustments,
    this.avgSalePrice,
    this.profit,
  });

  factory LotDetail.fromJson(Json j) => LotDetail(
    lot: StockLot.fromJson(j),
    soldUnits: j.number('sold_units'),
    avgSalePrice: j.integerOrNull('avg_sale_price'),
    profit: j.integerOrNull('profit'),
    netReceivedUnits:
        j.numberOrNull('net_received_units') ?? j.number('received_units'),
    adjustedUnits: j.numberOrNull('adjusted_units') ?? 0,
    shrinkQty: j.numberOrNull('shrink_qty') ?? 0,
    canChangeDefaultPrice: j.flag('can_change_default_price'),
    adjustments: j.listOf('adjustments', LotAdjustment.fromJson),
  );

  final StockLot lot;
  final double soldUnits;

  /// Giá bán bình quân một quy cách; `null` là chưa bán.
  final int? avgSalePrice;

  /// Lợi nhuận của vựa trên lô; `null` khi chưa có giá cho lái.
  final int? profit;

  /// Thực nhận sau điều chỉnh của thương lái.
  final double netReceivedUnits;
  final double adjustedUnits;

  /// Hao hụt theo đơn vị gốc (phần thương lái điều chỉnh không tính).
  final double shrinkQty;

  /// Lô còn hàng thì đổi được giá bán mặc định.
  final bool canChangeDefaultPrice;

  /// Mới nhất trước.
  final List<LotAdjustment> adjustments;
}

ApiClient get _api => ApiClient.instance;

/// `GET /stock`.
Future<StockData> fetchStock() async =>
    StockData.fromJson(await _api.get(ApiPaths.stock));

/// `GET /lots/{id}`.
Future<LotDetail> fetchLot(int id) async =>
    LotDetail.fromJson((await _api.get(ApiPaths.lot(id))).obj('data'));

/// `PUT /lots/{id}/default-price`. Trả lô mới và `below_bao_price` (giá thấp hơn giá cho lái).
///
/// Lỗi: `LOT_EMPTY` (409, lô đã hết hàng), `LOT_NOT_FOUND` (404).
Future<(LotDetail, bool)> updateLotDefaultPrice(
  int id,
  int price, {
  required String idempotencyKey,
}) async {
  final res = await _api.put(
    ApiPaths.lotDefaultPrice(id),
    body: {'default_sale_price': price},
    idempotencyKey: idempotencyKey,
  );
  return (LotDetail.fromJson(res.obj('data')), res.flag('below_bao_price'));
}
