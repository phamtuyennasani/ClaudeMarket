import 'dart:async';

import 'package:flutter/foundation.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../data/session.dart';

// Khách sỉ và công nợ (E01 đến E05): mô hình và lệnh gọi `/customers`, `/collections`.
// Xem `backend/docs/api-app-sap.md`, phần "Khách sỉ và công nợ".

/// Khách sỉ của sạp (dòng của `GET /customers`, `data` của `GET /customers/{id}`).
@immutable
class WholesaleCustomer {
  const WholesaleCustomer({
    required this.id,
    required this.name,
    required this.initials,
    required this.debt,
    this.phone,
    this.note,
    this.lastCollectedAt,
    this.lastDebtSale,
    this.lastCollection,
    this.isActive = true,
  });

  factory WholesaleCustomer.fromJson(Json j) => WholesaleCustomer(
    id: j.integer('id'),
    name: j.str('name'),
    initials: j.strOrNull('initials') ?? '',
    phone: _blankToNull(j.strOrNull('phone')),
    note: _blankToNull(j.strOrNull('note')),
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
  );

  final int id;
  final String name;

  /// Chữ viết tắt trên ô tròn ("ÚM").
  final String initials;

  /// Số điện thoại máy chủ giữ (chỉ chữ số), `null` nếu chưa có.
  final String? phone;
  final String? note;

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

  /// "0908 555 214".
  String? get phoneLabel => phone == null ? null : formatPhone(phone!);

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

/// Một trang của `GET /customers` kèm `summary` (cả sạp, không theo bộ lọc).
@immutable
class CustomerList {
  const CustomerList({
    required this.customers,
    required this.owingCount,
    required this.allCount,
    required this.totalDebt,
    required this.query,
    this.page = 1,
    this.lastPage = 1,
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
  final int page;
  final int lastPage;

  bool get hasMore => page < lastPage;

  /// Đã tải hết danh sách không lọc: tìm tại chỗ được, khỏi gọi máy chủ.
  bool get complete => query.isEmpty && !hasMore;

  /// Nối trang kế tiếp.
  CustomerList append(CustomerList next) => CustomerList(
    customers: [...customers, ...next.customers],
    owingCount: next.owingCount,
    allCount: next.allCount,
    totalDebt: next.totalDebt,
    query: query,
    page: next.page,
    lastPage: next.lastPage,
  );
}

/// Loại dòng sổ nợ (`type`). Nhãn ngắn và màu theo Figma E02.
enum LedgerKind {
  opening('Nợ đầu kỳ'),
  sale('Đơn ghi nợ'),
  collection('Thu nợ'),
  reversal('Đảo thu nợ'),
  saleReturn('Trả hàng'),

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
  });

  factory LedgerSale.fromJson(Json j) => LedgerSale(
    id: j.integer('id'),
    code: j.str('code'),
    statusLabel: j.strOrNull('payment_status_label') ?? '',
  );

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
  });

  factory DebtCollection.fromJson(Json j) => DebtCollection(
    id: j.integer('id'),
    customerId: j.integer('customer_id'),
    shiftId: j.integerOrNull('shift_id'),
    saleId: j.integerOrNull('sale_id'),
    amount: j.integer('amount'),
    note: _blankToNull(j.strOrNull('note')),
    collectedBy: j.strOrNull('collected_by'),
    createdAt: j.date('created_at'),
    isReversed: j.flag('is_reversed'),
    reversalReason: j.strOrNull('reversal_reason'),
    canEdit: j.flag('can_edit'),
    canReverse: j.flag('can_reverse'),
  );

  final int id;
  final int customerId;
  final int? shiftId;

  /// Lần thu sinh ra từ tiền dư lúc thanh toán đơn này (không sửa được, chỉ đảo).
  final int? saleId;

  /// Số tiền đã thu (dương).
  final int amount;
  final String? note;
  final String? collectedBy;
  final DateTime createdAt;
  final bool isReversed;
  final String? reversalReason;

  /// Sửa được số tiền (lần thu trong ca đang mở, không gắn đơn, chưa đảo).
  final bool canEdit;

  /// Đảo được (chưa đảo).
  final bool canReverse;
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

  /// Dòng thu nợ (không tính dòng đảo) còn đảo được.
  bool get isReversibleCollection =>
      kind == LedgerKind.collection && (collection?.canReverse ?? false);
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
class CustomerLedger {
  const CustomerLedger({
    required this.customer,
    required this.shift,
    required this.entries,
    this.page = 1,
    this.lastPage = 1,
  });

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
  final int page;
  final int lastPage;

  bool get hasMore => page < lastPage;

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

  final DebtCollection collection;
  final WholesaleCustomer customer;
}

/// Báo cho các màn khách sỉ đang mở tải lại sau mỗi lệnh ghi (thu nợ ở tablet
/// từ danh sách, thu nợ ở sổ nợ rồi quay về danh sách...).
class CustomerSync extends ChangeNotifier {
  CustomerSync._();
  static final instance = CustomerSync._();

  /// Lựa chọn "Đang nợ / Tất cả" của danh sách, giữ khi đổi giữa `/khach/them` và `/khach`
  /// (hai màn danh sách cùng nằm trong ngăn trang nên cả hai nghe giá trị này).
  final showAll = ValueNotifier<bool>(false);

  void changed() => notifyListeners();
}

ApiClient get _api => ApiClient.instance;

/// `GET /customers?filter=owing|all&q=`. [query] tìm tên không dấu hoặc số điện thoại.
Future<CustomerList> fetchCustomers({
  required bool owingOnly,
  String query = '',
  int page = 1,
}) async {
  final q = query.trim();
  final res = await _api.get(
    '/customers',
    query: {
      'filter': owingOnly ? 'owing' : 'all',
      'q': q,
      if (page > 1) 'page': page,
    },
  );
  return CustomerList.fromJson(res, query: q);
}

/// `GET /customers/{id}`: số dư, số liệu ca đang mở, các dòng sổ.
Future<CustomerLedger> fetchLedger(int customerId, {int page = 1}) async {
  final res = await _api.get(
    '/customers/$customerId',
    query: {if (page > 1) 'page': page},
  );
  return CustomerLedger.fromJson(res);
}

/// `POST /customers`. Lỗi: `CUSTOMER_PHONE_TAKEN`, lỗi nhập liệu `name`, `phone`, `note`.
Future<WholesaleCustomer> createCustomer({
  required String name,
  String? phone,
  String? note,
  required String idempotencyKey,
}) async {
  final res = await _api.post(
    '/customers',
    body: _customerBody(name: name, phone: phone, note: note),
    idempotencyKey: idempotencyKey,
  );
  _afterWrite();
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
    '/customers/$customerId',
    body: _customerBody(name: name, phone: phone, note: note),
  );
  _afterWrite();
  return WholesaleCustomer.fromJson(res.obj('data'));
}

/// `POST /customers/{id}/collections`. Lỗi: `COLLECTION_EXCEEDS_DEBT` (`meta.debt_balance`).
Future<CollectionResult> collectDebt(
  int customerId,
  int amount, {
  required String idempotencyKey,
}) async {
  final res = await _api.post(
    '/customers/$customerId/collections',
    body: {'amount': amount},
    idempotencyKey: idempotencyKey,
  );
  _afterWrite();
  return CollectionResult.fromJson(res);
}

/// `PUT /collections/{id}`: sửa số tiền lần thu trong ca đang mở.
/// Lỗi: `COLLECTION_EXCEEDS_DEBT` (`meta.max_amount`), 409 `COLLECTION_SHIFT_CLOSED`,
/// `COLLECTION_REVERSED`, `COLLECTION_FROM_SALE`.
Future<CollectionResult> editCollection(
  int collectionId,
  int amount, {
  required String idempotencyKey,
}) async {
  final res = await _api.put(
    '/collections/$collectionId',
    body: {'amount': amount},
    idempotencyKey: idempotencyKey,
  );
  _afterWrite();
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
    '/collections/$collectionId/reverse',
    body: {'reason': reason.trim()},
    idempotencyKey: idempotencyKey,
  );
  _afterWrite();
  return CollectionResult.fromJson(res);
}

/// Mã lỗi cho biết sổ nợ đã đổi ở chỗ khác: tải lại cho đúng.
bool isStaleLedgerError(ApiException e) =>
    e.isConflict ||
    e.isNotFound ||
    e.code == 'COLLECTION_EXCEEDS_DEBT' ||
    e.code == 'IDEMPOTENCY_KEY_REUSED';

/// Sau lệnh ghi: các màn khách tải lại, chip ca và số đếm đầu trang lấy lại từ `GET /me`.
void _afterWrite() {
  CustomerSync.instance.changed();
  unawaited(
    AppSession.instance.refreshMe().catchError((Object _) {
      // Mất mạng: chip ca cập nhật ở lần tải sau.
    }),
  );
}

Map<String, Object?> _customerBody({
  required String name,
  String? phone,
  String? note,
}) => {
  'name': name.trim(),
  'phone': _blankToNull(phone?.replaceAll(RegExp(r'\s'), '')),
  'note': _blankToNull(note?.trim()),
};

String? _blankToNull(String? s) => (s == null || s.trim().isEmpty) ? null : s;
