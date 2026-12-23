import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/paged.dart';
import '../../widgets/supplier_text.dart';

/// Trạng thái phiếu theo cách app hiện (`app_state` của API).
enum ReceiptState {
  /// Chờ vựa kiểm và nhận hàng (C02).
  needsReceive,

  /// Đã nhận, còn dòng chưa có giá cho lái (C04).
  needsBaoPrice,

  /// Đủ giá cho lái, hoặc thương lái đã hoàn tất phiếu.
  done,

  /// Thương lái đã hủy phiếu.
  cancelled;

  static ReceiptState parse(String value) => switch (value) {
    'needs_receive' => needsReceive,
    'needs_bao_price' => needsBaoPrice,
    'cancelled' => cancelled,
    _ => done,
  };
}

/// Quy cách nhập của một dòng: "Bịch 10 kg", "Ký", "Bó".
class ReceiptPackaging {
  const ReceiptPackaging({
    required this.label,
    required this.unitName,
    this.baseQty,
  });

  factory ReceiptPackaging.fromJson(Json j) => ReceiptPackaging(
    label: j.str('label'),
    unitName: j.str('unit_name'),
    baseQty: j.numberOrNull('base_qty'),
  );

  final String label;

  /// Đơn vị ngắn đi sau số: "bịch", "thùng", "kg", "bó".
  final String unitName;

  /// Một quy cách bằng bao nhiêu đơn vị gốc: thùng 20 kg là 20.
  final double? baseQty;
}

/// Ảnh hoặc video kèm một dòng khi kiểm hàng.
class ReceiptMedia {
  const ReceiptMedia({
    required this.id,
    required this.type,
    required this.size,
    this.originalName,
  });

  factory ReceiptMedia.fromJson(Json j) => ReceiptMedia(
    id: j.integer('id'),
    type: j.str('type'),
    size: j.integerOrNull('size') ?? 0,
    originalName: j.strOrNull('original_name'),
  );

  final int id;

  /// `image` hoặc `video`.
  final String type;

  /// Dung lượng (byte).
  final int size;
  final String? originalName;

  bool get isVideo => type == 'video';
}

/// Số bán của lô sinh ra từ một dòng (màn giá cho lái C04).
class LineStats {
  const LineStats({required this.soldUnits, this.avgSalePrice, this.profit});

  factory LineStats.fromJson(Json j) => LineStats(
    soldUnits: j.number('sold_units'),
    avgSalePrice: j.integerOrNull('avg_sale_price'),
    profit: j.integerOrNull('profit'),
  );

  /// Đã bán, theo quy cách nhập.
  final double soldUnits;

  /// Giá bán bình quân một quy cách; `null` là chưa bán.
  final int? avgSalePrice;
  final int? profit;
}

/// Một dòng hàng trên phiếu nhập. Số lượng theo quy cách nhập (thùng, bịch, ký).
class ReceiptLine {
  const ReceiptLine({
    required this.id,
    required this.productName,
    this.supplierName,
    this.imageUrl,
    required this.packaging,
    this.baseUnit,
    required this.expectedQty,
    this.receivedQty,
    this.overQty = 0,
    this.overState,
    this.defaultSalePrice,
    this.lotId,
    this.baoPrice,
    this.baoPriceLocked = false,
    this.media = const [],
    this.stats,
    this.note,
    this.stallNote,
  });

  factory ReceiptLine.fromJson(Json j) {
    final stats = j.objOrNull('stats');
    return ReceiptLine(
      id: j.integer('id'),
      productName: j.str('product_name'),
      supplierName: j.supplierName,
      imageUrl: j.strOrNull('image_url'),
      packaging: ReceiptPackaging.fromJson(j.obj('packaging')),
      baseUnit: j.strOrNull('base_unit'),
      expectedQty: j.number('expected_qty'),
      receivedQty: j.numberOrNull('received_qty'),
      overQty: j.numberOrNull('over_qty') ?? 0,
      overState: j.strOrNull('over_state'),
      defaultSalePrice: j.integerOrNull('default_sale_price'),
      note: j.strOrNull('note'),
      stallNote: j.strOrNull('stall_note'),
      lotId: j.integerOrNull('lot_id'),
      baoPrice: j.integerOrNull('bao_price'),
      baoPriceLocked: j.flag('bao_price_locked'),
      media: j.listOf('media', ReceiptMedia.fromJson),
      stats: stats == null ? null : LineStats.fromJson(stats),
    );
  }

  final int id;
  final String productName;

  /// Nhà cung cấp hàng của dòng, null khi phiếu không ghi.
  final String? supplierName;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
  final String? imageUrl;
  final ReceiptPackaging packaging;

  /// Đơn vị gốc của sản phẩm: "kg", "bó".
  final String? baseUnit;

  /// Số trên phiếu.
  final double expectedQty;

  /// Số vựa đã nhận, nhiều nhất bằng số trên phiếu; `null` khi phiếu còn chờ nhận.
  final double? receivedQty;

  /// Phần vựa nhận nhiều hơn phiếu (`over_qty`): không nằm trong [receivedQty] và chưa vào kho.
  final double overQty;

  /// Phần dư đang ở đâu (`over_state`): `pending` chờ thương lái lập phiếu, `receipted` đã lập phiếu
  /// riêng, `dismissed` thương lái bỏ qua; `null` khi không dư.
  final String? overState;

  /// Giá bán mặc định của lô (một quy cách). Phiếu chờ nhận: giá thương lái nhập sẵn, không nhập
  /// thì `null`.
  final int? defaultSalePrice;

  /// Ghi chú của thương lái cho riêng dòng này (`note`), nhập lúc tạo phiếu.
  final String? note;

  /// Ghi chú vựa gửi kèm lúc nhận (`stall_note`), dòng nào cũng ghi được. Lưu riêng với [note].
  final String? stallNote;

  /// Lô sinh ra khi nhận; `null` khi chưa nhận hoặc hàng không về.
  final int? lotId;
  final int? baoPrice;

  /// Thương lái đã nhập giá vốn nên giá cho lái bị khóa.
  final bool baoPriceLocked;
  final List<ReceiptMedia> media;

  /// Chỉ có ở `GET /receipts/{id}/bao-prices`.
  final LineStats? stats;

  String get unit => packaging.unitName;

  /// Đổi [n] quy cách ra đơn vị gốc: 12 thùng 10 kg là "120 kg". `null` khi nhập thẳng theo đơn
  /// vị gốc (ký, bó), đổi ra cũng là số đó.
  String? inBaseUnit(double n) {
    final base = baseUnit;
    final each = packaging.baseQty;
    if (base == null || each == null || base == unit) return null;
    return '${qty((n * each * 1000).roundToDouble() / 1000)} $base';
  }

  /// "Cà tím (Vườn rau Đà Lạt)", dùng trong câu báo.
  String get label => productLabel(productName, supplierName);
  bool get isShort => receivedQty != null && receivedQty! < expectedQty;

  /// Số thiếu so với phiếu.
  double get shortage => isShort ? expectedQty - receivedQty! : 0;
  bool get isOver => overQty > 0;
}

/// Phiếu nhập hàng thương lái gửi cho vựa.
class Receipt {
  const Receipt({
    required this.id,
    required this.code,
    required this.status,
    required this.state,
    required this.sentAt,
    required this.linesCount,
    this.note,
    this.receiveNote,
    this.revision = 0,
    this.receivedAt,
    this.baoPriceDueAt,
    this.baoPriceOverdue = false,
    this.shortLinesCount = 0,
    this.overLinesCount = 0,
    this.baoMissingCount = 0,
    this.lines = const [],
    this.canEditBaoPrice = false,
  });

  factory Receipt.fromJson(Json j) => Receipt(
    id: j.integer('id'),
    code: j.str('code'),
    status: j.str('status'),
    state: ReceiptState.parse(j.str('app_state')),
    note: j.strOrNull('note'),
    receiveNote: j.strOrNull('receive_note'),
    revision: j.integerOrNull('revision') ?? 0,
    sentAt: j.date('sent_at'),
    receivedAt: j.dateOrNull('received_at'),
    baoPriceDueAt: j.dateOrNull('bao_price_due_at'),
    baoPriceOverdue: j.flag('bao_price_overdue'),
    linesCount: j.integer('lines_count'),
    shortLinesCount: j.integerOrNull('short_lines_count') ?? 0,
    overLinesCount: j.integerOrNull('over_lines_count') ?? 0,
    baoMissingCount: j.integerOrNull('bao_missing_count') ?? 0,
    lines: j.listOf('lines', ReceiptLine.fromJson),
    canEditBaoPrice: j.flag('can_edit'),
  );

  final int id;

  /// "PN-081226-01".
  final String code;

  /// `waiting`, `short`, `received`, `completed`.
  final String status;
  final ReceiptState state;

  /// Ghi chú của thương lái cho cả phiếu.
  final String? note;

  /// Ghi chú cho cả phiếu của người nhận hàng (`receive_note`): vựa, hoặc thương lái nhận thay.
  /// Lưu riêng với [note].
  final String? receiveNote;

  /// Số lần thương lái sửa phiếu; gửi kèm khi nhận để biết phiếu có đổi giữa chừng.
  final int revision;
  final DateTime sentAt;
  final DateTime? receivedAt;

  /// Hạn về giá cho lái: hết ngày thứ hai sau ngày nhận.
  final DateTime? baoPriceDueAt;
  final bool baoPriceOverdue;
  final int linesCount;
  final int shortLinesCount;

  /// Số dòng vựa nhận nhiều hơn phiếu.
  final int overLinesCount;
  final int baoMissingCount;

  /// Chỉ có ở chi tiết phiếu.
  final List<ReceiptLine> lines;

  /// `can_edit` của màn giá cho lái: phiếu đã nhận và thương lái chưa hoàn tất.
  final bool canEditBaoPrice;

  bool get isCompleted => status == 'completed';

  /// Có dòng thiếu, chờ thương lái xác nhận.
  bool get isShort => status == 'short';

  /// Đã nhận và thương lái chưa hoàn tất: vựa còn nhập, sửa giá cho lái được.
  bool get isPricing => status == 'short' || status == 'received';
}

/// Thẻ của danh sách phiếu ở C01 (`tab` của `GET /receipts`).
enum ReceiptTab {
  /// Cần làm: chờ nhận hàng, hoặc còn dòng chưa có giá cho lái.
  todo,

  /// Đã xong: đủ giá cho lái, đã hoàn tất hoặc đã hủy.
  done,
}

/// Các trang đã tải của danh sách phiếu kèm số đếm của hai thẻ.
class ReceiptList implements PagedData<ReceiptList> {
  const ReceiptList({
    required this.todoCount,
    required this.doneCount,
    required this.receipts,
    required this.page,
    required this.lastPage,
    this.cachedAt,
  });

  factory ReceiptList.fromJson(Json j) {
    final counts = j.obj('counts');
    final meta = j.objOrNull('meta') ?? const {};
    return ReceiptList(
      todoCount: counts.integer('todo'),
      doneCount: counts.integer('done'),
      receipts: j.listOf('data', Receipt.fromJson),
      page: meta.integerOrNull('current_page') ?? 1,
      lastPage: meta.integerOrNull('last_page') ?? 1,
    );
  }

  final int todoCount;
  final int doneCount;
  final List<Receipt> receipts;
  @override
  final int page;
  final int lastPage;

  /// Mất mạng: danh sách lấy từ bản chụp trên máy tải lúc này (chỉ có phiếu chờ nhận);
  /// `null` là số của máy chủ.
  final DateTime? cachedAt;

  @override
  bool get hasMore => page < lastPage;

  /// Nối trang sau vào trang đang có.
  @override
  ReceiptList append(ReceiptList next) => ReceiptList(
    todoCount: next.todoCount,
    doneCount: next.doneCount,
    receipts: [...receipts, ...next.receipts],
    page: next.page,
    lastPage: next.lastPage,
  );
}

ApiClient get _api => ApiClient.instance;

/// `GET /receipts?tab=todo|done`: một trang phiếu của thẻ [tab].
Future<ReceiptList> fetchReceipts(ReceiptTab tab, {int page = 1}) async =>
    ReceiptList.fromJson(
      await _api.get(
        ApiPaths.receipts,
        query: {'tab': tab.name, 'page': page > 1 ? page : null},
      ),
    );

/// `GET /receipts/{id}`: chi tiết phiếu kèm các dòng (C02).
Future<Receipt> fetchReceipt(int id) async =>
    Receipt.fromJson((await _api.get(ApiPaths.receipt(id))).obj('data'));

/// Phần kiểm của một dòng gửi lên khi nhận hàng.
class ReceiveLineInput {
  const ReceiveLineInput({
    required this.lineId,
    required this.receivedQty,
    this.defaultSalePrice,
    this.note,
  });

  final int lineId;
  final double receivedQty;
  final int? defaultSalePrice;

  /// Ghi chú của vựa cho dòng; `null` là không có.
  final String? note;

  Json toJson() => {
    'line_id': lineId,
    'received_qty': receivedQty == receivedQty.roundToDouble()
        ? receivedQty.toInt()
        : receivedQty,
    'default_sale_price': ?defaultSalePrice,
    'note': ?note,
  };
}

/// `POST /receipts/{id}/receive` với đủ mọi dòng của phiếu (C03).
///
/// Lỗi: `RECEIPT_NOT_WAITING`, `RECEIPT_CHANGED` (409), `RECEIPT_LINES_INCOMPLETE` (422).
Future<Receipt> receiveReceipt(
  Receipt receipt,
  List<ReceiveLineInput> lines, {
  required String idempotencyKey,
}) async {
  final res = await _api.post(
    ApiPaths.receiptReceive(receipt.id),
    body: {
      'lines': [for (final l in lines) l.toJson()],
      'revision': receipt.revision,
    },
    idempotencyKey: idempotencyKey,
  );
  return Receipt.fromJson(res.obj('data'));
}

/// `POST /receipts/{id}/lines/{lineId}/media`: một ảnh hoặc video.
///
/// Lỗi: `MEDIA_TOO_LARGE` (422, `meta.max_mb`), `MEDIA_VIDEO_LIMIT` (409),
/// `MEDIA_IMAGE_LIMIT` (409, `meta.max_images`), `TOO_MANY_REQUESTS` (429).
Future<ReceiptMedia> uploadLineMedia(
  int receiptId,
  int lineId, {
  required Stream<List<int>> data,
  required int length,
  required String filename,
}) async {
  final res = await _api.upload(
    ApiPaths.receiptLineMedia(receiptId, lineId),
    data: data,
    length: length,
    filename: filename,
  );
  return ReceiptMedia.fromJson(res.obj('data'));
}

/// `DELETE /receipt-media/{id}`.
Future<void> deleteLineMedia(int mediaId) async {
  await _api.delete(ApiPaths.receiptMedia(mediaId));
}

/// `GET /receipts/{id}/bao-prices`: các dòng kèm `stats` và `bao_price_locked` (C04).
Future<Receipt> fetchBaoPrices(int id) async => Receipt.fromJson(
  (await _api.get(ApiPaths.receiptBaoPrices(id))).obj('data'),
);

/// `PUT /receipts/{id}/bao-prices`. [prices]: giá cho lái theo id dòng; gửi dòng nào lưu dòng đó.
///
/// Lỗi: `BAO_PRICE_LOCKED`, `RECEIPT_BAO_PRICE_CLOSED` (409).
Future<Receipt> saveBaoPrices(
  int id,
  Map<int, int> prices, {
  required String idempotencyKey,
}) async {
  final res = await _api.put(
    ApiPaths.receiptBaoPrices(id),
    body: {
      'lines': [
        for (final e in prices.entries)
          {'line_id': e.key, 'bao_price': e.value},
      ],
    },
    idempotencyKey: idempotencyKey,
  );
  return Receipt.fromJson(res.obj('data'));
}
