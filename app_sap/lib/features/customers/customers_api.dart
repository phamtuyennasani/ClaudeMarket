import 'package:flutter/foundation.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/paged.dart';
import '../../data/offline/outbox.dart';
import '../../data/payment_method.dart';
import '../../data/payment_proofs.dart';
import '../../data/session.dart';
import '../../widgets/display.dart' show InitialsAvatar;

// Khách sỉ và công nợ (E01 đến E05): mô hình và lệnh gọi `/customers`, `/collections`.
// Xem `backend/docs/api-app-sap.md`, phần "Khách sỉ và công nợ".
//
// Các hàm ở đây chỉ gọi máy chủ. Màn hình ghi qua `customerActionsProvider`
// (`customers_data.dart`) để danh sách và sổ nợ đang mở tự tải lại sau lệnh ghi.

/// Khách sỉ của vựa (dòng của `GET /customers`, `data` của `GET /customers/{id}`).
@immutable
class WholesaleCustomer {
  const WholesaleCustomer({
    required this.id,
    required this.name,
    required this.initials,
    required this.debt,
    this.phone,
    this.note,
    this.imageUrl,
    this.lastCollectedAt,
    this.lastDebtSale,
    this.lastCollection,
    this.isActive = true,
    this.openingDebt = 0,
  });

  factory WholesaleCustomer.fromJson(Json j) => WholesaleCustomer(
    id: j.integer('id'),
    name: j.str('name'),
    initials: j.strOrNull('initials') ?? '',
    phone: _blankToNull(j.strOrNull('phone')),
    note: _blankToNull(j.strOrNull('note')),
    imageUrl: _blankToNull(j.strOrNull('image_url')),
    debt: j.integer('debt_balance'),
    lastCollectedAt: j.dateOrNull('last_collected_at'),
    lastDebtSale: switch (j.objOrNull('last_debt_sale')) {
      final s? => (
        id: s.integer('id'),
        code: s.str('code'),
        at: s.date('created_at'),
        amount: s.integer('debt_amount'),
      ),
      null => null,
    },
    lastCollection: switch (j.objOrNull('last_collection')) {
      final c? => (
        id: c.integer('id'),
        at: c.date('created_at'),
        amount: c.integer('amount'),
      ),
      null => null,
    },
    isActive: j['is_active'] != false,
    openingDebt: j.integerOrNull('opening_debt') ?? 0,
  );

  final int id;
  final String name;

  /// Chữ viết tắt trên ô tròn ("ÚM").
  final String initials;

  /// Số điện thoại máy chủ giữ (chỉ chữ số), `null` nếu chưa có.
  final String? phone;
  final String? note;

  /// Ảnh vựa chụp cho khách (`image_url`, tải kèm token), `null` khi chưa có ảnh.
  final String? imageUrl;

  /// Nợ hiện tại (`debt_balance`).
  final int debt;

  /// Lần thu nợ gần nhất, `null` nếu chưa thu lần nào.
  final DateTime? lastCollectedAt;

  /// Đơn ghi nợ gần nhất (`last_debt_sale`, chỉ có ở `GET /customers`):
  /// [amount] là phần ghi nợ của đơn, không phải tổng đơn.
  final ({int id, String code, DateTime at, int amount})? lastDebtSale;

  /// Lần thu nợ gần nhất chưa bị đảo (`last_collection`, chỉ có ở `GET /customers`).
  final ({int id, DateTime at, int amount})? lastCollection;
  final bool isActive;

  /// Nợ ban đầu (`opening_debt`): số khách đã nợ trước khi dùng CRM, nhập lúc thêm khách.
  final int openingDebt;

  /// "0908 555 214".
  String? get phoneLabel => phone == null ? null : formatPhone(phone!);

  /// Khách thêm lúc mất mạng, chưa lên máy chủ: [id] là mã tạm (số âm). Bán nợ và thu nợ
  /// vẫn ghi được (xếp hàng sau lệnh thêm khách); sửa, ngừng khách thì chờ có mã thật.
  bool get isLocal => id < 0;

  /// Cùng khách với nợ [value] (lần thu ghi trên máy lúc mất mạng).
  WholesaleCustomer withDebt(int value) => WholesaleCustomer(
    id: id,
    name: name,
    initials: initials,
    debt: value,
    phone: phone,
    note: note,
    imageUrl: imageUrl,
    lastCollectedAt: lastCollectedAt,
    lastDebtSale: lastDebtSale,
    lastCollection: lastCollection,
    isActive: isActive,
    openingDebt: openingDebt,
  );

  /// Tìm tại chỗ như máy chủ: tên không dấu, hoặc số điện thoại khi gõ toàn chữ số.
  bool matches(String query) {
    final q = foldVietnamese(query.trim());
    if (q.isEmpty) return true;
    final digits = q.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.isNotEmpty &&
        digits.length == q.replaceAll(RegExp(r'[\s.()+-]'), '').length) {
      return (phone ?? '').contains(digits);
    }
    return foldVietnamese(name).contains(q);
  }
}

/// Một trang của `GET /customers` kèm `summary` (cả vựa, không theo bộ lọc).
@immutable
class CustomerList implements PagedData<CustomerList> {
  const CustomerList({
    required this.customers,
    required this.owingCount,
    required this.allCount,
    required this.totalDebt,
    required this.query,
    this.page = 1,
    this.lastPage = 1,
    this.offline = false,
  });

  factory CustomerList.fromJson(Json j, {required String query}) {
    final summary = j.obj('summary');
    final meta = j.objOrNull('meta');
    return CustomerList(
      customers: j.listOf('data', WholesaleCustomer.fromJson),
      owingCount: summary.integer('owing_count'),
      allCount: summary.integer('all_count'),
      totalDebt: summary.integer('total_debt'),
      query: query,
      page: meta?.integerOrNull('current_page') ?? 1,
      lastPage: meta?.integerOrNull('last_page') ?? 1,
    );
  }

  final List<WholesaleCustomer> customers;
  final int owingCount;

  /// Số khách đang hoạt động.
  final int allCount;
  final int totalDebt;

  /// Từ tìm đã gửi kèm (`q`), rỗng là không tìm.
  final String query;
  @override
  final int page;
  final int lastPage;

  /// Lấy từ bản chụp trên máy (mất mạng), nợ đã tính các giao dịch chờ gửi.
  final bool offline;

  @override
  bool get hasMore => page < lastPage;

  /// Đã tải hết danh sách không lọc: tìm tại chỗ được, khỏi gọi máy chủ.
  bool get complete => query.isEmpty && !hasMore;

  /// Nối trang kế tiếp.
  @override
  CustomerList append(CustomerList next) => CustomerList(
    customers: [...customers, ...next.customers],
    owingCount: next.owingCount,
    allCount: next.allCount,
    totalDebt: next.totalDebt,
    query: query,
    page: next.page,
    lastPage: next.lastPage,
    offline: next.offline,
  );
}

/// Loại dòng sổ nợ (`type`). Nhãn ngắn và màu theo Figma E02.
enum LedgerKind {
  opening('Nợ ban đầu'),
  sale('Đơn ghi nợ'),
  collection('Thu nợ'),
  reversal('Đảo thu nợ'),
  saleReturn('Trả hàng'),

  /// Thương lái tăng hoặc giảm nợ trên CRM, có lý do ở ghi chú; không phải tiền thu.
  adjustment('Điều chỉnh nợ'),

  /// Loại máy chủ mới thêm mà app chưa biết: dùng nhãn của máy chủ.
  other('');

  const LedgerKind(this.label);
  final String label;

  static LedgerKind parse(String type) => switch (type) {
    'opening' => opening,
    'sale' => sale,
    'collection' => collection,
    'collection_reversal' => reversal,
    'sale_return' => saleReturn,
    'adjustment' => adjustment,
    _ => other,
  };
}

/// Đơn gắn với dòng sổ (`sale`).
@immutable
class LedgerSale {
  const LedgerSale({
    required this.id,
    required this.code,
    required this.statusLabel,
    this.offlineAt,
  });

  factory LedgerSale.fromJson(Json j) => LedgerSale(
    id: j.integer('id'),
    code: j.str('code'),
    statusLabel: j.strOrNull('payment_status_label') ?? '',
    offlineAt: j.dateOrNull('offline_at'),
  );

  /// Giờ máy lúc bán khi mất mạng (đơn gửi bù); `null` là gửi ngay lúc bán.
  final DateTime? offlineAt;

  final int id;

  /// "DB-A1-071226-002".
  final String code;

  /// "Trả một phần", "Ghi nợ"...
  final String statusLabel;
}

/// Một lần thu nợ (`collection` của dòng sổ, `data` của lệnh thu, sửa, đảo).
@immutable
class DebtCollection {
  const DebtCollection({
    required this.id,
    required this.customerId,
    required this.amount,
    required this.createdAt,
    this.shiftId,
    this.saleId,
    this.note,
    this.collectedBy,
    this.isReversed = false,
    this.reversalReason,
    this.canEdit = false,
    this.canReverse = false,
    this.method = SalePaymentMethod.cash,
    this.offlineAt,
    this.code,
    this.byWholesaler = false,
    this.proofs = const [],
  });

  factory DebtCollection.fromJson(Json j) => DebtCollection(
    id: j.integer('id'),
    code: j.strOrNull('code'),
    customerId: j.integer('customer_id'),
    shiftId: j.integerOrNull('shift_id'),
    saleId: j.integerOrNull('sale_id'),
    amount: j.integer('amount'),
    method: SalePaymentMethod.parse(j.strOrNull('payment_method')),
    note: _blankToNull(j.strOrNull('note')),
    collectedBy: j.strOrNull('collected_by'),
    createdAt: j.date('created_at'),
    offlineAt: j.dateOrNull('offline_at'),
    isReversed: j.flag('is_reversed'),
    reversalReason: j.strOrNull('reversal_reason'),
    canEdit: j.flag('can_edit'),
    canReverse: j.flag('can_reverse'),
    byWholesaler: j.flag('by_wholesaler'),
    proofs: j.listOf('proofs', PaymentProof.fromJson),
  );

  final int id;

  /// Mã lần thu theo ca: "TN-A1-081226-002" (máy chủ cũ không có).
  /// Thương lái thu trên CRM: "TL-A1-081226-001".
  final String? code;
  final int customerId;
  final int? shiftId;

  /// Lần thu sinh ra từ tiền dư lúc thanh toán đơn này (không sửa được, chỉ đảo).
  final int? saleId;

  /// Số tiền đã thu (dương).
  final int amount;

  /// Khách trả nợ bằng tiền mặt hay chuyển khoản.
  final SalePaymentMethod method;
  final String? note;
  final String? collectedBy;
  final DateTime createdAt;

  /// Giờ máy lúc thu khi mất mạng (lần thu gửi bù); `null` là gửi ngay.
  final DateTime? offlineAt;
  final bool isReversed;
  final String? reversalReason;

  /// Sửa được số tiền (lần thu trong ca đang mở, không gắn đơn, chưa đảo).
  final bool canEdit;

  /// Đảo được (chưa đảo).
  final bool canReverse;

  /// Thương lái thu trên CRM và giữ tiền: không thuộc ca nào, vựa không sửa, không đảo.
  final bool byWholesaler;

  /// Ảnh chứng minh thanh toán của lần thu.
  final List<PaymentProof> proofs;

  /// Vựa thêm ảnh được: lần thu của vựa còn hiệu lực, không phải tiền dư của một đơn (ảnh khi
  /// đó thuộc về đơn).
  bool get canAddProof => !isReversed && !byWholesaler && saleId == null;
}

/// Một dòng sổ nợ (`ledger` của `GET /customers/{id}`), mới nhất trước.
@immutable
class LedgerEntry {
  const LedgerEntry({
    required this.id,
    required this.kind,
    required this.label,
    required this.amount,
    required this.balanceAfter,
    required this.at,
    this.inOpenShift = false,
    this.note,
    this.user,
    this.sale,
    this.collection,
  });

  factory LedgerEntry.fromJson(Json j) {
    final sale = j.objOrNull('sale');
    final collection = j.objOrNull('collection');
    return LedgerEntry(
      id: j.integer('id'),
      kind: LedgerKind.parse(j.str('type')),
      label: j.strOrNull('label') ?? '',
      amount: j.integer('amount'),
      balanceAfter: j.integer('balance_after'),
      at: j.date('occurred_at'),
      inOpenShift: j.flag('in_open_shift'),
      note: _blankToNull(j.strOrNull('note')),
      user: j.strOrNull('user'),
      sale: sale == null ? null : LedgerSale.fromJson(sale),
      collection: collection == null
          ? null
          : DebtCollection.fromJson(collection),
    );
  }

  final int id;
  final LedgerKind kind;

  /// Nhãn máy chủ gửi ("Trả hàng trừ nợ").
  final String label;

  /// Phát sinh có dấu: dương là tăng nợ (đơn ghi nợ, đảo thu), âm là giảm nợ.
  final int amount;

  /// Nợ của khách sau dòng này.
  final int balanceAfter;
  final DateTime at;
  final bool inOpenShift;

  /// Ghi chú; với dòng đảo thu nợ là lý do đảo.
  final String? note;

  /// Người ghi dòng sổ.
  final String? user;
  final LedgerSale? sale;
  final DebtCollection? collection;

  String get tagLabel => kind == LedgerKind.other ? label : kind.label;

  /// Giờ máy lúc vựa ghi dòng này khi mất mạng: đơn ghi nợ hoặc lần thu gửi bù.
  /// Dòng đảo thu, trả hàng không tính.
  DateTime? get offlineAt => switch (kind) {
    LedgerKind.sale => sale?.offlineAt,
    LedgerKind.collection => collection?.offlineAt,
    _ => null,
  };

  /// Dòng thu nợ (không tính dòng đảo) còn đảo được.
  bool get isReversibleCollection =>
      kind == LedgerKind.collection && (collection?.canReverse ?? false);

  /// Lần thu của dòng này nếu bấm vào thì có ảnh thanh toán để xem, hoặc còn thêm được
  /// ([offline]: mất mạng thì chỉ xem). Tiền dư của đơn thì ảnh nằm ở đơn.
  DebtCollection? proofCollection({required bool offline}) {
    final c = collection;
    if (kind != LedgerKind.collection || c == null || sale != null) return null;
    return c.proofs.isNotEmpty || (c.canAddProof && !offline) ? c : null;
  }
}

/// Số liệu của khách trong ca đang mở (`shift` của `GET /customers/{id}`).
@immutable
class ShiftDebtStats {
  const ShiftDebtStats({
    required this.shiftId,
    required this.newDebt,
    required this.debtOrdersCount,
    required this.collected,
    required this.collectionsCount,
  });

  factory ShiftDebtStats.fromJson(Json j) => ShiftDebtStats(
    shiftId: j.integerOrNull('id'),
    newDebt: j.integerOrNull('new_debt') ?? 0,
    debtOrdersCount: j.integerOrNull('debt_orders_count') ?? 0,
    collected: j.integerOrNull('collected') ?? 0,
    collectionsCount: j.integerOrNull('collections_count') ?? 0,
  );

  final int? shiftId;
  final int newDebt;
  final int debtOrdersCount;
  final int collected;
  final int collectionsCount;
}

/// Sổ nợ một khách (`GET /customers/{id}`), các dòng có phân trang.
@immutable
class CustomerLedger implements PagedData<CustomerLedger> {
  const CustomerLedger({
    required this.customer,
    required this.shift,
    required this.entries,
    this.page = 1,
    this.lastPage = 1,
    this.offline = false,
    this.cachedAt,
  });

  /// Mất mạng: khách và nợ theo bản chụp trên máy. [entries] và [shift] là bản sổ giữ từ
  /// lần xem gần nhất lúc còn mạng ([cachedAt]); chưa xem lần nào thì chưa có dòng sổ.
  factory CustomerLedger.offline(
    WholesaleCustomer customer, {
    CustomerLedger? cached,
    DateTime? cachedAt,
  }) => cached != null
      ? CustomerLedger(
          customer: customer,
          shift: cached.shift,
          entries: cached.entries,
          offline: true,
          cachedAt: cachedAt,
        )
      : CustomerLedger(
          customer: customer,
          shift: const ShiftDebtStats(
            shiftId: null,
            newDebt: 0,
            debtOrdersCount: 0,
            collected: 0,
            collectionsCount: 0,
          ),
          entries: const [],
          offline: true,
        );

  factory CustomerLedger.fromJson(Json j) {
    final meta = j.objOrNull('meta');
    final shift = j.objOrNull('shift');
    return CustomerLedger(
      customer: WholesaleCustomer.fromJson(j.obj('data')),
      shift: shift == null
          ? const ShiftDebtStats(
              shiftId: null,
              newDebt: 0,
              debtOrdersCount: 0,
              collected: 0,
              collectionsCount: 0,
            )
          : ShiftDebtStats.fromJson(shift),
      entries: j.listOf('ledger', LedgerEntry.fromJson),
      page: meta?.integerOrNull('current_page') ?? 1,
      lastPage: meta?.integerOrNull('last_page') ?? 1,
    );
  }

  final WholesaleCustomer customer;
  final ShiftDebtStats shift;

  /// Mới nhất trước.
  final List<LedgerEntry> entries;
  @override
  final int page;
  final int lastPage;

  /// Mất mạng: khách và nợ tính trên máy; các dòng sổ là bản giữ từ lúc [cachedAt], hoặc
  /// chưa có dòng nào.
  final bool offline;

  /// Giờ máy lúc tải bản sổ đang hiện khi [offline]; `null` khi chưa có bản nào trên máy.
  final DateTime? cachedAt;

  @override
  bool get hasMore => page < lastPage;

  /// Nối trang kế tiếp (dòng cũ hơn); số dư và số liệu ca lấy theo trang mới nhất về.
  @override
  CustomerLedger append(CustomerLedger next) => CustomerLedger(
    customer: next.customer,
    shift: next.shift,
    entries: [
      ...entries,
      ...next.entries.where((e) => !entries.any((old) => old.id == e.id)),
    ],
    page: next.page,
    lastPage: next.lastPage,
  );

  /// Lần thu cần đảo khi mở `/khach/:id/dao-thu-no`: lần thu [collectionId] nếu có,
  /// không thì lần thu gần nhất còn đảo được.
  LedgerEntry? collectionToReverse(int? collectionId) {
    final rows = entries.where((e) => e.kind == LedgerKind.collection);
    if (collectionId != null) {
      return rows.where((e) => e.collection?.id == collectionId).firstOrNull;
    }
    return rows.where((e) => e.isReversibleCollection).firstOrNull;
  }
}

/// Kết quả của lệnh thu, sửa, đảo thu nợ: lần thu và khách sau khi ghi.
@immutable
class CollectionResult {
  const CollectionResult({required this.collection, required this.customer});

  factory CollectionResult.fromJson(Json j) => CollectionResult(
    collection: DebtCollection.fromJson(j.obj('data')),
    customer: WholesaleCustomer.fromJson(j.obj('customer')),
  );

  /// Lần thu máy chủ đã ghi; `null` khi lần thu đang nằm trên máy chờ gửi (mất mạng).
  final DebtCollection? collection;

  /// Khách sau lần thu (chờ gửi thì là nợ tính trên máy).
  final WholesaleCustomer customer;

  bool get pending => collection == null;

  /// Câu báo sau khi lưu: "Đã thu nợ, nợ còn 15.400.000đ".
  String toast({String done = 'Đã thu nợ'}) => pending
      ? 'Mất mạng: đã ghi lần thu trên máy, có mạng app tự gửi. Nợ còn ${money(customer.debt)}'
      : '$done, nợ còn ${money(customer.debt)}';
}

ApiClient get _api => ApiClient.instance;

/// Chờ máy chủ ở các màn khách sỉ: mất mạng thì sớm chuyển sang bản chụp trên máy.
const customerWait = Duration(seconds: 8);

/// `GET /customers?filter=owing|all&q=`. [query] tìm tên không dấu hoặc số điện thoại.
/// Tab "Tất cả" xin cả khách đã ngừng (`include_inactive=1`, máy chủ xếp sau khách đang
/// hoạt động) để còn mở lại được; màn Chọn khách lúc bán thì không.
Future<CustomerList> fetchCustomers({
  required bool owingOnly,
  String query = '',
  int page = 1,
}) async {
  final q = query.trim();
  final res = await _api.get(
    ApiPaths.customers,
    query: {
      'filter': owingOnly ? 'owing' : 'all',
      if (!owingOnly) 'include_inactive': 1,
      'q': q,
      if (page > 1) 'page': page,
    },
    wait: customerWait,
  );
  return CustomerList.fromJson(res, query: q);
}

/// `GET /customers/{id}`: số dư, số liệu ca đang mở, các dòng sổ.
Future<CustomerLedger> fetchLedger(int customerId, {int page = 1}) async =>
    CustomerLedger.fromJson(await fetchLedgerJson(customerId, page: page));

/// Kết quả nguyên văn của `GET /customers/{id}`, để giữ một bản trên máy xem lúc mất mạng.
Future<Json> fetchLedgerJson(int customerId, {int page = 1}) => _api.get(
  ApiPaths.customer(customerId),
  query: {if (page > 1) 'page': page},
  wait: customerWait,
);

/// `POST /customers`. [openingDebt] là nợ ban đầu (số khách đã nợ trước khi dùng CRM), 0 thì
/// không gửi. Lỗi: `CUSTOMER_PHONE_TAKEN`, lỗi nhập liệu `name`, `phone`, `note`, `opening_debt`.
Future<WholesaleCustomer> createCustomer({
  required String name,
  String? phone,
  String? note,
  int openingDebt = 0,
  required String idempotencyKey,
}) async {
  final res = await _api.post(
    ApiPaths.customers,
    body: _customerBody(
      name: name,
      phone: phone,
      note: note,
      openingDebt: openingDebt,
    ),
    idempotencyKey: idempotencyKey,
    wait: customerWait,
  );
  return WholesaleCustomer.fromJson(res.obj('data'));
}

/// `PATCH /customers/{id}`: sửa tên, điện thoại, ghi chú.
Future<WholesaleCustomer> updateCustomer(
  int customerId, {
  required String name,
  String? phone,
  String? note,
}) async {
  final res = await _api.patch(
    ApiPaths.customer(customerId),
    body: _customerBody(name: name, phone: phone, note: note),
  );
  return WholesaleCustomer.fromJson(res.obj('data'));
}

/// `POST /customers/{id}/image`: đặt hoặc thay ảnh khách. Máy chủ thu nhỏ rồi trả khách kèm
/// `image_url` mới. Lỗi nhập liệu ở ô `image` (không phải ảnh, quá 5 MB).
Future<WholesaleCustomer> uploadCustomerImage(
  int customerId, {
  required Stream<List<int>> data,
  required int length,
  required String filename,
}) async {
  final res = await _api.upload(
    ApiPaths.customerImage(customerId),
    data: data,
    length: length,
    filename: filename,
    field: 'image',
  );
  return WholesaleCustomer.fromJson(res.obj('data'));
}

/// `DELETE /customers/{id}/image`: bỏ ảnh khách.
Future<WholesaleCustomer> deleteCustomerImage(int customerId) async {
  final res = await _api.delete(ApiPaths.customerImage(customerId));
  return WholesaleCustomer.fromJson(res.obj('data'));
}

/// `PATCH /customers/{id}` chỉ gửi `is_active`: ngừng khách (`false`) hoặc mở lại (`true`).
/// Lỗi: `CUSTOMER_HAS_DEBT` (409, `meta.debt_balance`) khi khách còn nợ.
Future<WholesaleCustomer> setCustomerActive(int customerId, bool active) async {
  final res = await _api.patch(
    ApiPaths.customer(customerId),
    body: {'is_active': active},
  );
  return WholesaleCustomer.fromJson(res.obj('data'));
}

/// Lần thu nợ thành một giao dịch của hàng chờ gửi (`POST /customers/{id}/collections`).
/// [offline]: app đang mất mạng, gửi kèm giờ máy (`offline_at`).
/// Lỗi khi gửi: `COLLECTION_EXCEEDS_DEBT` (`meta.debt_balance`).
OutboxOp collectionOp({
  required WholesaleCustomer customer,
  required int amount,
  required SalePaymentMethod method,
  String note = '',
  required int userId,
  String? userName,
  required int? stallId,
  required bool offline,
  DateTime? now,
}) {
  final at = now ?? DateTime.now();
  return OutboxOp(
    id: newOutboxId(),
    kind: OutboxKind.collection,
    userId: userId,
    userName: userName,
    stallId: stallId,
    createdAt: at,
    path: ApiPaths.customerCollections(customer.id),
    body: {
      'amount': amount,
      'payment_method': method.name,
      if (note.isNotEmpty) 'note': note,
      if (offline) 'offline_at': apiTime(at),
    },
    info: {
      'customer': {
        'id': customer.id,
        'name': customer.name,
        'initials': customer.initials,
        'phone': customer.phone,
        'debt_balance': customer.debt,
      },
      'customer_name': customer.name,
      'amount': amount,
      'method': method.name,
      'debt_before': customer.debt,
      if (note.isNotEmpty) 'note': note,
    },
    debtDelta: {customer.id: -amount},
    // Khách thêm lúc mất mạng: lần thu xếp hàng sau lệnh thêm khách.
    waitsCustomer: customer.isLocal ? customer.id : null,
  );
}

/// Thêm khách sỉ lúc mất mạng thành một giao dịch của hàng chờ gửi (`POST /customers`).
///
/// [id] là mã `Idempotency-Key` của lần bấm thêm; [tempId] là mã tạm (số âm) của khách trên
/// máy tới khi máy chủ cấp mã thật. Nội dung gửi giống hệt lúc có mạng ([createCustomer]), nên
/// lần gọi thẳng trước đó đã tới máy chủ mà mất phản hồi thì gửi lại vẫn chỉ có một khách.
/// Lỗi khi gửi: `CUSTOMER_PHONE_TAKEN` (`meta.customer_id` là khách đã có số đó).
OutboxOp customerOp({
  required String id,
  required int tempId,
  required String name,
  String? phone,
  String? note,
  int openingDebt = 0,
  required int userId,
  String? userName,
  required int? stallId,
  bool tried = false,
  DateTime? now,
}) {
  final body = _customerBody(
    name: name,
    phone: phone,
    note: note,
    openingDebt: openingDebt,
  );
  return OutboxOp(
    id: id,
    kind: OutboxKind.customer,
    userId: userId,
    userName: userName,
    stallId: stallId,
    createdAt: now ?? DateTime.now(),
    path: ApiPaths.customers,
    body: body,
    // Đã gọi thẳng một lần mà mất phản hồi: có thể máy chủ đã nhận, không cho sửa hay bỏ.
    attempts: tried ? 1 : 0,
    info: {
      'temp_id': tempId,
      'customer_name': body['name'],
      'customer': {
        'id': tempId,
        'name': body['name'],
        'initials': InitialsAvatar.initialsOf(body['name']! as String),
        'phone': body['phone'],
        'note': body['note'],
        // Nợ của khách bắt đầu từ nợ ban đầu; đơn, lần thu đang chờ cộng thêm ([pendingCustomers]).
        'debt_balance': openingDebt,
        'opening_debt': openingDebt,
        'last_collected_at': null,
        'is_active': true,
      },
    },
  );
}

/// Số điện thoại [phone] đã có ở một khách trong [customers] (các dòng như `GET /customers`,
/// không tính khách mã [except]) thì ném `CUSTOMER_PHONE_TAKEN` như máy chủ. So theo chữ số.
void checkPhoneFree(Iterable<Json> customers, String? phone, {int? except}) {
  String digits(Object? v) => '${v ?? ''}'.replaceAll(RegExp(r'[^0-9]'), '');
  final wanted = digits(phone);
  if (wanted.isEmpty) return;
  for (final c in customers) {
    if (c['id'] == except || digits(c['phone']) != wanted) continue;
    throw ApiException(
      status: 422,
      code: 'CUSTOMER_PHONE_TAKEN',
      message: 'Số điện thoại này đã có ở khách ${c['name']}.',
      meta: {'customer_id': c['id']},
    );
  }
}

/// Kiểm tại máy như máy chủ trước khi ghi khách vào hàng chờ, để lỗi gõ sai hiện ngay chứ
/// không đợi tới lúc có mạng. Ném [ApiException] cùng dạng với máy chủ.
void checkCustomerInput({
  required String name,
  String? phone,
  String? note,
  int openingDebt = 0,
}) {
  final body = _customerBody(name: name, phone: phone, note: note);
  final n = (body['name']! as String).replaceAll(RegExp(r'\s+'), ' ');
  final p = body['phone'] as String?;
  final errors = <String, List<String>>{
    if (n.length < 2) 'name': ['Tên khách phải có ít nhất 2 ký tự.'],
    if (n.length > 120) 'name': ['Tên khách không dài quá 120 ký tự.'],
    if (p != null && !RegExp(r'^[0-9+().-]{8,30}$').hasMatch(p))
      'phone': ['Số điện thoại chưa đúng định dạng.'],
    if ((body['note'] as String? ?? '').length > 500)
      'note': ['Ghi chú không dài quá 500 ký tự.'],
    if (openingDebt < 0 || openingDebt > kOpeningDebtMax)
      'opening_debt': ['Nợ ban đầu tối đa ${money(kOpeningDebtMax)}.'],
  };
  if (errors.isEmpty) return;
  throw ApiException(
    status: 422,
    message: errors.values.first.first,
    errors: errors,
  );
}

/// `PUT /collections/{id}`: sửa số tiền lần thu trong ca đang mở. [note] là `null` thì giữ ghi
/// chú cũ, trống thì bỏ ghi chú.
/// Lỗi: `COLLECTION_EXCEEDS_DEBT` (`meta.max_amount`), 409 `COLLECTION_SHIFT_CLOSED`,
/// `COLLECTION_REVERSED`, `COLLECTION_FROM_SALE`.
Future<CollectionResult> editCollection(
  int collectionId,
  int amount, {
  required String idempotencyKey,
  SalePaymentMethod? method,
  String? note,
}) async {
  final res = await _api.put(
    ApiPaths.collection(collectionId),
    body: {'amount': amount, 'payment_method': ?method?.name, 'note': ?note},
    idempotencyKey: idempotencyKey,
  );
  return CollectionResult.fromJson(res);
}

/// `POST /collections/{id}/reverse`: đảo thu nợ, [reason] bắt buộc.
/// Lỗi: 409 `COLLECTION_REVERSED`, lỗi nhập liệu `reason`.
Future<CollectionResult> reverseCollection(
  int collectionId,
  String reason, {
  required String idempotencyKey,
}) async {
  final res = await _api.post(
    ApiPaths.collectionReverse(collectionId),
    body: {'reason': reason.trim()},
    idempotencyKey: idempotencyKey,
  );
  return CollectionResult.fromJson(res);
}

/// Mã lỗi cho biết sổ nợ đã đổi ở chỗ khác: tải lại cho đúng.
bool isStaleLedgerError(ApiException e) =>
    e.isConflict ||
    e.isNotFound ||
    e.code == 'COLLECTION_EXCEEDS_DEBT' ||
    e.code == 'IDEMPOTENCY_KEY_REUSED';

/// Nợ ban đầu nhập tay tối đa 12 chữ số, như máy chủ nhận.
const kOpeningDebtMax = 999999999999;

/// Nợ ban đầu chỉ gửi khi lớn hơn 0 (bỏ trống là 0), nên lệnh sửa khách không đụng tới nó.
Map<String, Object?> _customerBody({
  required String name,
  String? phone,
  String? note,
  int openingDebt = 0,
}) => {
  'name': name.trim(),
  'phone': _blankToNull(phone?.replaceAll(RegExp(r'\s'), '')),
  'note': _blankToNull(note?.trim()),
  if (openingDebt > 0) 'opening_debt': openingDebt,
};

String? _blankToNull(String? s) => (s == null || s.trim().isEmpty) ? null : s;
