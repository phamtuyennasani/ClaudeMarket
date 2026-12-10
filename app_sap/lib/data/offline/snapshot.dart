import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../order_draft.dart';
import '../session.dart';
import 'local_store.dart';
import 'outbox.dart';

/// Bản chụp `GET /offline/snapshot` của sạp: sản phẩm còn hàng kèm lô và cách bán, khách sỉ
/// kèm nợ. Mất mạng thì màn Bán hàng, Chọn lô, Chọn khách, Khách nợ lấy số từ đây.
@immutable
class OfflineSnapshot {
  const OfflineSnapshot({
    required this.stallId,
    required this.fetchedAt,
    required this.products,
    required this.customers,
  });

  factory OfflineSnapshot.fromJson(Json j) => OfflineSnapshot(
    stallId: j.integer('stall_id'),
    fetchedAt: DateTime.parse(j.str('fetched_at')),
    products: j.objList('products'),
    customers: j.objList('customers'),
  );

  final int stallId;

  /// Giờ máy lúc bắt đầu tải: giao dịch gửi xong sau giờ này chưa có trong bản chụp.
  final DateTime fetchedAt;

  /// Mỗi sản phẩm như một dòng `GET /sell/products`, thêm `packagings` và `lots` như
  /// `GET /sell/products/{id}`.
  final List<Json> products;

  /// Khách sỉ đang hoạt động, như một dòng `GET /customers`.
  final List<Json> customers;

  Json toJson() => {
    'stall_id': stallId,
    'fetched_at': fetchedAt.toIso8601String(),
    'products': products,
    'customers': customers,
  };
}

/// Bản chụp của sạp đang đăng nhập, giữ trên máy. Tải lại khi có mạng: mở Bán hàng, đăng nhập,
/// gửi xong các giao dịch chờ ([refresh]).
final offlineSnapshotProvider =
    NotifierProvider<OfflineSnapshotNotifier, OfflineSnapshot?>(
      OfflineSnapshotNotifier.new,
    );

class OfflineSnapshotNotifier extends Notifier<OfflineSnapshot?> {
  static const storeKey = offlineSnapshotKey;

  /// Không tải lại quá thường: mở Bán hàng liên tục chỉ tải một lần mỗi chừng này.
  static const minInterval = Duration(minutes: 2);

  int? _stallId;
  DateTime? _lastTry;
  Future<Object?>? _loading;

  LocalStore get _store => ref.read(localStoreProvider);

  @override
  OfflineSnapshot? build() {
    _stallId = ref.watch(sessionProvider.select((s) => s.stallId));
    ref.watch(accountProvider);
    // Chỉ giữ bản chụp trong bộ nhớ khi đang đăng nhập: đăng xuất hoặc khóa app thì bỏ, mở lại
    // bằng vân tay thì đọc lại từ máy.
    final loggedIn = ref.watch(sessionProvider.select((s) => s.loggedIn));
    _lastTry = null;
    _loading = null;
    if (loggedIn) unawaited(_restore());
    return null;
  }

  Future<void> _restore() async {
    final stallId = _stallId;
    if (stallId == null) return;
    try {
      final raw = await _store.read(storeKey);
      if (raw == null || !ref.mounted || state != null) return;
      final snap = OfflineSnapshot.fromJson(jsonDecode(raw) as Json);
      if (snap.stallId == stallId && _stallId == stallId) state = snap;
    } on Object {
      // Bản lưu hỏng: chờ lần tải sau.
    }
  }

  /// `GET /offline/snapshot`. [force] bỏ qua [minInterval] (sau khi gửi xong giao dịch chờ).
  /// Trả lỗi nếu có, không ném: bản chụp cũ vẫn dùng được.
  Future<Object?> refresh({bool force = false}) {
    final running = _loading;
    if (running != null) return running;
    final last = _lastTry;
    if (!force &&
        last != null &&
        DateTime.now().difference(last) < minInterval &&
        state != null) {
      return Future.value();
    }
    final future = _fetch().whenComplete(() => _loading = null);
    _loading = future;
    return future;
  }

  Future<Object?> _fetch() async {
    final stallId = _stallId;
    if (stallId == null || !ref.read(sessionProvider).loggedIn) return null;
    final startedAt = DateTime.now();
    _lastTry = startedAt;
    try {
      final res = await ApiClient.instance.get(
        ApiPaths.offlineSnapshot,
        wait: const Duration(seconds: 15),
      );
      if (!ref.mounted || _stallId != stallId) return null;
      final snap = OfflineSnapshot(
        stallId: res.integerOrNull('stall_id') ?? stallId,
        fetchedAt: startedAt,
        products: res.objList('products'),
        customers: res.objList('customers'),
      );
      state = snap;
      await _store.write(storeKey, jsonEncode(snap.toJson()));
      return null;
    } on Object catch (e) {
      return e;
    }
  }

  /// Dùng trong bài thử: đặt thẳng bản chụp.
  @visibleForTesting
  void debugSet(OfflineSnapshot? value) => state = value;
}

/// Bản chụp đã trừ các giao dịch trên máy chưa có trong đó: tồn lô sau các đơn chờ gửi, nợ
/// khách sau các đơn và lần thu chờ gửi. `null` khi máy chưa tải bản chụp lần nào.
final offlineViewProvider = Provider<OfflineView?>((ref) {
  final snap = ref.watch(offlineSnapshotProvider);
  if (snap == null) return null;
  final ops = ref.watch(outboxProvider);
  // Giao dịch chưa gửi của tài khoản khác đã bán ở cùng sạp trên máy này: hàng đã ra khỏi sạp,
  // tiền đã thu, nên người đang dùng máy cũng phải thấy tồn và nợ đã trừ chúng.
  final others = ref.watch(outboxDeviceProvider).others;
  // Đơn "cần xem lại" đang mở lại ở đơn đang tạo: hàng của nó là hàng của đơn đang sửa,
  // không trừ ở đây kẻo người bán không chọn lại được đúng số đó.
  final reopened = ref.watch(orderDraftProvider.select((d) => d.replaces));
  final lots = <int, int>{};
  final debts = <int, int>{};
  // Khách thêm lúc mất mạng: còn chờ gửi thì hiện với mã tạm; vừa gửi xong mà bản chụp chưa
  // kịp tải lại thì hiện với mã thật, kẻo khách biến mất khỏi danh sách trong lúc đó.
  final added = <Json>[];
  for (final o in ops) {
    final c = o.isCustomer ? o.info.objOrNull('customer') : null;
    if (c == null) continue;
    if (o.isOpen) {
      added.add(c);
    } else if (o.serverRef != null &&
        (o.sentAt?.isAfter(snap.fetchedAt) ?? false)) {
      added.add({...c, 'id': o.serverRef});
    }
  }
  for (final o in [
    ...ops,
    for (final o in others)
      if (o.stallId == snap.stallId) o,
  ]) {
    if (o.id == reopened) continue;
    // Đã gửi trước lúc tải bản chụp thì bản chụp đã tính rồi.
    final counted =
        o.status == OutboxStatus.sent &&
        !(o.sentAt?.isAfter(snap.fetchedAt) ?? false);
    if (counted) continue;
    for (final e in o.lotMilli.entries) {
      lots[e.key] = (lots[e.key] ?? 0) + e.value;
    }
    for (final e in o.debtDelta.entries) {
      debts[e.key] = (debts[e.key] ?? 0) + e.value;
    }
  }
  return OfflineView(snap, soldMilli: lots, debtDelta: debts, added: added);
});

/// Khách sỉ thêm lúc mất mạng còn nằm trên máy (mã tạm, số âm), mỗi khách như một dòng
/// `GET /customers`, nợ theo các đơn và lần thu đang chờ họ. Lúc có mạng máy chủ chưa biết
/// các khách này, nên danh sách khách và màn Chọn khách ghép thêm từ đây.
List<Json> pendingCustomers(Iterable<OutboxOp> ops) {
  final debts = <int, int>{};
  for (final o in ops) {
    final temp = o.waitsCustomer;
    if (temp == null) continue;
    debts[temp] = (debts[temp] ?? 0) + (o.debtDelta[temp] ?? 0);
  }
  return [
    for (final o in ops)
      if (o.isCustomer && o.isOpen)
        if (o.info.objOrNull('customer') case final c?)
          {...c, 'debt_balance': debts[o.tempCustomerId] ?? 0},
  ];
}

/// Số liệu dùng khi mất mạng, cùng dạng JSON với API để các màn đọc bằng `fromJson` sẵn có.
class OfflineView {
  OfflineView(
    this.snapshot, {
    required this.soldMilli,
    required this.debtDelta,
    this.added = const [],
  });

  final OfflineSnapshot snapshot;

  /// Lượng đơn vị gốc (phần nghìn) đã bán trên máy theo lô, chưa có trong bản chụp.
  final Map<int, int> soldMilli;

  /// Nợ đổi theo khách, chưa có trong bản chụp.
  final Map<int, int> debtDelta;

  /// Khách thêm trên máy mà bản chụp chưa có (nợ 0, cộng [debtDelta] như khách khác).
  final List<Json> added;

  late final List<Json> _products = [
    for (final p in snapshot.products) ?_project(p),
  ];

  /// Các dòng như `GET /sell/products`: sản phẩm còn hàng sau các đơn trên máy.
  List<Json> get products => _products;

  /// Như `GET /sell/products/{id}`; `null` khi sản phẩm không còn hàng.
  Json? productLots(int productId) {
    final p = _products.where((p) => p['id'] == productId).firstOrNull;
    if (p == null) return null;
    return {
      'product': {
        'id': p['id'],
        'name': p['name'],
        'base_unit': p['base_unit'],
        'image_url': p['image_url'],
      },
      'packagings': p['packagings'] ?? const [],
      'lots': p['lots'] ?? const [],
    };
  }

  /// Khách sỉ đang hoạt động như `GET /customers?filter=all`, nợ đã tính các giao dịch trên máy.
  late final List<Json> customers = [
    for (final c in [
      ...snapshot.customers,
      for (final a in added)
        if (!snapshot.customers.any((c) => c['id'] == a['id'])) a,
    ])
      if (debtDelta[c['id']] case final d? when d != 0)
        {...c, 'debt_balance': (c['debt_balance'] as num).toInt() + d}
      else
        c,
  ];

  /// Nợ hiện tại của khách theo bản chụp và các giao dịch trên máy.
  int? customerDebt(int customerId) => customers
      .where((c) => c['id'] == customerId)
      .map((c) => (c['debt_balance'] as num).toInt())
      .firstOrNull;

  Json? _project(Json p) {
    final lots = p.objList('lots');
    if (!lots.any((l) => soldMilli.containsKey(l['id']))) return p;
    final left = <Json>[];
    for (final l in lots) {
      final remaining = milli(l['remaining_qty']) - (soldMilli[l['id']] ?? 0);
      if (remaining > 0) left.add(_lot(l, remaining));
    }
    if (left.isEmpty) return null;
    for (var i = 0; i < left.length; i++) {
      left[i] = {...left[i], 'is_oldest': i == 0 && left.length > 1};
    }
    final first = left.first.obj('packaging');
    final unitBase = milli(first['base_qty']);
    final sameUnit = left.every((l) {
      final pk = l.obj('packaging');
      return pk['unit_name'] == first['unit_name'] &&
          milli(pk['base_qty']) == unitBase;
    });
    final total = left.fold<int>(0, (s, l) => s + milli(l['remaining_qty']));
    return {
      ...p,
      'lots': left,
      'lots_count': left.length,
      'remaining_qty': qtyNum(total),
      'remaining_units': sameUnit ? qtyNum(toUnits(total, unitBase)) : null,
      'unit_name': sameUnit ? first['unit_name'] : p['base_unit'],
      'default_sale_price': left.first['default_sale_price'],
      'price_unit_name': first['unit_name'],
    };
  }

  static Json _lot(Json l, int remaining) => {
    ...l,
    'remaining_qty': qtyNum(remaining),
    'remaining_units': qtyNum(
      toUnits(remaining, milli(l.obj('packaging')['base_qty'])),
    ),
    'sale_options': [
      for (final o in l.objList('sale_options'))
        {
          ...o,
          'max_quantity': qtyNum(toUnits(remaining, milli(o['base_qty']))),
        },
    ],
  };
}

/// Số lượng theo phần nghìn như máy chủ (`App\Support\Qty`): 2.5 kg là 2500.
int milli(Object? v) => v == null ? 0 : ((v as num) * 1000).round();

/// 2000 thành 2, 2500 thành 2.5.
num qtyNum(int m) => m % 1000 == 0 ? m ~/ 1000 : m / 1000;

/// Đổi lượng đơn vị gốc sang số quy cách, bỏ phần lẻ dưới một phần nghìn (`Qty::toUnits`).
int toUnits(int baseMilli, int unitBaseMilli) =>
    unitBaseMilli <= 0 ? 0 : (baseMilli * 1000) ~/ unitBaseMilli;

/// Đổi số lượng theo quy cách sang đơn vị gốc (`Qty::toBase`).
int toBaseMilli(num quantity, num factor) =>
    (milli(quantity) * milli(factor) / 1000).round();
