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

/// Quy cách riêng của một lô, có sau khi phân lại hàng ("Bịch 5 kg" giá 90.000đ).
class LotPackaging {
  const LotPackaging({
    required this.id,
    required this.label,
    required this.unitName,
    required this.baseQty,
    required this.salePrice,
    required this.remainingUnits,
  });

  factory LotPackaging.fromJson(Json j) => LotPackaging(
    id: j.integer('id'),
    label: j.str('label'),
    unitName: j.str('unit_name'),
    baseQty: j.number('base_qty'),
    salePrice: j.integerOrNull('sale_price'),
    remainingUnits: j.numberOrNull('remaining_units') ?? 0,
  );

  final int id;

  /// "Bịch 5 kg".
  final String label;
  final String unitName;

  /// Một [unitName] bằng bao nhiêu đơn vị gốc.
  final double baseQty;
  final int? salePrice;

  /// Số còn lại của lô tính theo quy cách này.
  final double remainingUnits;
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
    required this.unitBaseQty,
    required this.receivedUnits,
    required this.remainingQty,
    required this.remainingUnits,
    this.receiptId,
    this.receiptCode,
    this.supplierName,
    this.defaultSalePrice,
    this.salePackaging,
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
      unitBaseQty: p.numberOrNull('base_qty') ?? 1,
      receivedUnits: j.number('received_units'),
      remainingQty: j.number('remaining_qty'),
      remainingUnits: j.number('remaining_units'),
      defaultSalePrice: j.integerOrNull('default_sale_price'),
      salePackaging: switch (j.objOrNull('sale_packaging')) {
        final s? => LotPackaging.fromJson(s),
        null => null,
      },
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

  /// Một [unitName] bằng bao nhiêu đơn vị gốc: thùng 20 kg là 20.
  final double unitBaseQty;
  final double receivedUnits;
  final double remainingQty;
  final double remainingUnits;

  /// Giá bán mặc định một quy cách; `null` là chưa có.
  final int? defaultSalePrice;

  /// Quy cách đang bày bán khi phần còn lại của lô đã phân hết sang quy cách khác;
  /// `null` là vẫn bán theo quy cách nhập [packagingLabel].
  final LotPackaging? salePackaging;

  /// Giá cho lái một quy cách nhập ([unitName]).
  final int? baoPrice;
  final bool baoPriceLocked;

  /// Số còn lại và giá bán theo quy cách đang bày bán.
  String get saleUnitName => salePackaging?.unitName ?? unitName;
  double get saleUnits => salePackaging?.remainingUnits ?? remainingUnits;
  int? get salePrice =>
      salePackaging == null ? defaultSalePrice : salePackaging!.salePrice;

  /// Giá cho lái của [factor] đơn vị gốc: bịch 5 kg của thùng 20 kg là một phần tư giá thùng.
  int? baoPriceOf(double factor) => baoPrice == null || unitBaseQty <= 0
      ? null
      : (baoPrice! * factor / unitBaseQty).round();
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

/// Một lần phân lại hàng của lô: bỏ phần hư, đóng phần còn lại sang quy cách khác.
class LotRepack {
  const LotRepack({
    required this.createdAt,
    required this.spoiledQty,
    required this.afterQty,
    required this.whole,
    this.packagingLabel,
    this.salePrice,
    this.note,
    this.user,
  });

  factory LotRepack.fromJson(Json j) => LotRepack(
    createdAt: j.date('created_at'),
    spoiledQty: j.number('spoiled_qty'),
    afterQty: j.number('after_qty'),
    whole: j.flag('whole'),
    packagingLabel: j.strOrNull('packaging_label'),
    salePrice: j.integerOrNull('sale_price'),
    note: j.strOrNull('note'),
    user: j.strOrNull('user'),
  );

  final DateTime createdAt;

  /// Hàng hư bỏ đi và số còn lại sau đó, theo đơn vị gốc.
  final double spoiledQty;
  final double afterQty;

  /// Phân hết phần còn lại, không còn bán theo quy cách nhập.
  final bool whole;

  /// `null` khi chỉ bỏ hàng hư, giữ quy cách cũ.
  final String? packagingLabel;
  final int? salePrice;
  final String? note;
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
    this.canRepack = false,
    this.ownPackagings = const [],
    this.repacks = const [],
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
    canRepack: j.flag('can_repack'),
    ownPackagings: [
      for (final p in j.objList('own_packagings')) LotPackaging.fromJson(p),
    ],
    repacks: [for (final r in j.objList('repacks')) LotRepack.fromJson(r)],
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

  /// Lô còn hàng thì phân lại được; máy chủ bản cũ không gửi thì ẩn nút.
  final bool canRepack;

  /// Quy cách riêng của lô, quy cách đang bày bán đứng đầu.
  final List<LotPackaging> ownPackagings;

  /// Các lần phân lại hàng, mới nhất trước.
  final List<LotRepack> repacks;
}

ApiClient get _api => ApiClient.instance;

/// `GET /stock`.
Future<StockData> fetchStock() async =>
    StockData.fromJson(await _api.get(ApiPaths.stock));

/// `GET /lots/{id}`.
Future<LotDetail> fetchLot(int id) async =>
    LotDetail.fromJson((await _api.get(ApiPaths.lot(id))).obj('data'));

/// `PUT /lots/{id}/default-price`. Trả lô mới và `below_bao_price` (giá thấp hơn giá cho lái).
/// [packagingId] là quy cách riêng của lô; bỏ trống thì đổi giá của quy cách nhập.
///
/// Lỗi: `LOT_EMPTY` (409, lô đã hết hàng), `LOT_NOT_FOUND` (404).
Future<(LotDetail, bool)> updateLotDefaultPrice(
  int id,
  int price, {
  int? packagingId,
  required String idempotencyKey,
}) async {
  final res = await _api.put(
    ApiPaths.lotDefaultPrice(id),
    body: {'default_sale_price': price, 'packaging_id': ?packagingId},
    idempotencyKey: idempotencyKey,
  );
  return (LotDetail.fromJson(res.obj('data')), res.flag('below_bao_price'));
}

/// `POST /lots/{id}/repack`: bỏ [spoiledQty] hàng hư và (hoặc) đóng phần còn lại sang [packaging].
/// Quy cách mới chỉ có ở lô này. Trả lô mới.
///
/// Lỗi: `LOT_EMPTY`, `LOT_INSUFFICIENT` (409), `PACKAGING_TOO_BIG`, `SHRINK_NOTE_REQUIRED` (422).
Future<LotDetail> repackLot(
  int id, {
  required double spoiledQty,
  String? note,
  ({String unitName, double baseQty, int salePrice})? packaging,
  required bool whole,
  required String idempotencyKey,
}) async {
  final res = await _api.post(
    ApiPaths.lotRepack(id),
    body: {
      'spoiled_qty': spoiledQty,
      'note': ?note,
      if (packaging != null)
        'packaging': {
          'unit_name': packaging.unitName,
          'base_qty': packaging.baseQty,
          'sale_price': packaging.salePrice,
        },
      'whole': whole,
    },
    idempotencyKey: idempotencyKey,
  );
  return LotDetail.fromJson(res.obj('data'));
}
