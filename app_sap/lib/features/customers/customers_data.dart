import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/paged.dart';
import '../../core/riverpod.dart';
import '../../data/offline/network.dart';
import '../../data/offline/offline_cache.dart';
import '../../data/offline/outbox.dart';
import '../../data/offline/snapshot.dart';
import '../../data/offline/sync.dart';
import '../../data/payment_method.dart';
import '../../data/session.dart';
import 'customers_api.dart';
import 'customers_api.dart' as api;

// Khách sỉ và công nợ (E01 đến E05): các provider giữ dữ liệu của nhóm màn này.
//
// - Danh sách khách và sổ nợ là provider tự hủy khi không còn màn nào dùng; mỗi provider tải
//   theo trang ([PagedLoader]) và tự tải lại sau mỗi lệnh ghi ([customersRevisionProvider]).
// - Lệnh ghi đi qua [customerActionsProvider].

/// Tăng sau mỗi lệnh ghi của nhóm khách sỉ (thêm, sửa khách; thu, sửa, đảo thu nợ), và khi
/// máy chủ báo sổ nợ đã đổi ở máy khác. Danh sách khách và sổ nợ đang mở nghe để tải lại
/// (thu nợ ở tablet từ danh sách, thu nợ ở sổ nợ rồi quay về danh sách...).
final customersRevisionProvider = NotifierProvider<Revision, int>(Revision.new);

/// Lựa chọn "Đang nợ | Tất cả" của danh sách khách (true: tất cả). Giữ khi đổi giữa
/// `/khach/them` và `/khach` (hai màn danh sách cùng nằm trong ngăn trang nên cả hai dùng
/// giá trị này), và khi rời mục Khách sỉ rồi quay lại.
final customerShowAllProvider = NotifierProvider<CustomerShowAll, bool>(
  CustomerShowAll.new,
);

class CustomerShowAll extends Notifier<bool> {
  @override
  bool build() {
    // Đổi tài khoản thì về "Đang nợ".
    ref.watch(accountProvider);
    return false;
  }

  void set(bool showAll) => state = showAll;
}

/// Lỗi của một lần tải lại ngầm sau lệnh ghi, trong khi dữ liệu cũ vẫn đang hiện. Các màn
/// khách sỉ đang mở nghe để báo bằng thanh thông báo.
///
/// Giá trị chỉ có trong lúc báo rồi về null ngay: lỗi giống hệt lần trước vẫn báo lại, và màn
/// mở sau không báo lỗi cũ.
final customerReloadErrorProvider =
    NotifierProvider.autoDispose<CustomerReloadError, Object?>(
      CustomerReloadError.new,
    );

class CustomerReloadError extends Notifier<Object?> {
  @override
  Object? build() => null;

  void report(Object error) {
    state = error;
    state = null;
  }
}

/// Gọi trong `build` của provider giữ danh sách: sau mỗi lệnh ghi, và sau khi gửi bù xong các
/// giao dịch lúc mất mạng, thì tải lại trang đầu, giữ dữ liệu đang hiện. Lỗi thì báo qua
/// [customerReloadErrorProvider].
void _reloadAfterWrite(Ref ref, Future<Object?> Function() load) {
  Future<void> reload() async {
    final error = await load();
    if (error != null && ref.mounted) {
      ref.read(customerReloadErrorProvider.notifier).report(error);
    }
  }

  ref.listen(customersRevisionProvider, (_, _) => reload());
  ref.listen(syncRevisionProvider, (_, _) => reload());
}

/// Mất mạng thì dùng [offline] (bản chụp trên máy) thay cho [fetch]; không có bản chụp thì
/// báo lỗi mạng như trước.
Future<T> _orOffline<T>(
  Ref ref,
  Future<T> Function() fetch,
  FutureOr<T?> Function(OfflineView view) offline,
) async {
  Future<T?> local() async => switch (ref.read(offlineViewProvider)) {
    final view? => await offline(view),
    null => null,
  };
  if (!ref.read(networkProvider)) {
    if (await local() case final v?) return v;
  }
  try {
    return await fetch();
  } on ApiException catch (e) {
    if (e.isNetwork && ref.mounted) {
      if (await local() case final v?) return v;
    }
    rethrow;
  }
}

/// Một danh sách khách của `GET /customers`: bộ lọc "Đang nợ | Tất cả" ([showAll]) và từ tìm
/// gửi kèm ([query], rỗng là không tìm).
typedef CustomerQuery = ({bool showAll, String query});

/// Danh sách khách theo [CustomerQuery], tải theo trang.
///
/// - `query` rỗng: danh sách của bộ lọc. Màn E01 lọc tại chỗ trên danh sách này khi nó đã tải
///   hết ([CustomerList.complete]).
/// - `query` có chữ: kết quả tìm trên máy chủ, dùng khi danh sách của bộ lọc còn trang chưa tải.
final customerListProvider = NotifierProvider.autoDispose
    .family<CustomerListNotifier, Paged<CustomerList>, CustomerQuery>(
      CustomerListNotifier.new,
    );

class CustomerListNotifier extends Notifier<Paged<CustomerList>>
    with PagedLoader<CustomerList> {
  CustomerListNotifier(this.query);
  final CustomerQuery query;

  @override
  Paged<CustomerList> build() {
    _reloadAfterWrite(ref, load);
    return firstLoad();
  }

  @override
  Future<CustomerList> fetchPage(int page) => _orOffline(ref, () async {
    final list = await fetchCustomers(
      owingOnly: !query.showAll,
      query: query.query,
      page: page,
    );
    return page == 1 && ref.mounted ? _withPending(list) : list;
  }, _offline);

  /// Có mạng mà trên máy còn khách thêm lúc mất mạng chưa gửi được (đang chờ, hoặc máy chủ
  /// không nhận): máy chủ chưa biết các khách đó, ghép họ lên đầu trang đầu để vẫn mở được sổ
  /// và thu nợ.
  CustomerList _withPending(CustomerList list) {
    final all = [
      for (final j in pendingCustomers(ref.read(outboxProvider)))
        WholesaleCustomer.fromJson(j),
    ];
    if (all.isEmpty) return list;
    final q = query.query.trim();
    return CustomerList(
      customers: [
        for (final c in all)
          if ((query.showAll || c.debt > 0) && c.matches(q)) c,
        ...list.customers,
      ],
      owingCount: list.owingCount + all.where((c) => c.debt > 0).length,
      allCount: list.allCount + all.length,
      totalDebt: list.totalDebt + all.fold(0, (sum, c) => sum + c.debt),
      query: list.query,
      page: list.page,
      lastPage: list.lastPage,
    );
  }

  /// Danh sách theo bản chụp trên máy: lọc, tìm và xếp như máy chủ.
  CustomerList _offline(OfflineView view) {
    final all = [for (final j in view.customers) WholesaleCustomer.fromJson(j)];
    final q = query.query.trim();
    final list =
        [
          for (final c in all)
            if ((query.showAll || c.debt > 0) && c.matches(q)) c,
        ]..sort((a, b) {
          final byDebt = b.debt.compareTo(a.debt);
          return byDebt != 0 ? byDebt : a.name.compareTo(b.name);
        });
    return CustomerList(
      customers: list,
      owingCount: all.where((c) => c.debt > 0).length,
      allCount: all.length,
      totalDebt: all.fold(0, (sum, c) => sum + c.debt),
      query: q,
      offline: true,
    );
  }
}

/// Sổ nợ một khách (`GET /customers/{id}`) theo id khách, các dòng sổ tải theo trang.
/// Màn sổ nợ và màn sổ nợ mở sẵn hộp (`/khach/:id/thu-no`...) của cùng một khách dùng chung.
final customerLedgerProvider = NotifierProvider.autoDispose
    .family<CustomerLedgerNotifier, Paged<CustomerLedger>, int>(
      CustomerLedgerNotifier.new,
    );

class CustomerLedgerNotifier extends Notifier<Paged<CustomerLedger>>
    with PagedLoader<CustomerLedger> {
  CustomerLedgerNotifier(this.customerId);
  final int customerId;

  @override
  Paged<CustomerLedger> build() {
    _reloadAfterWrite(ref, load);
    return firstLoad();
  }

  @override
  Future<CustomerLedger> fetchPage(int page) async {
    final cache = ref.read(offlineCacheProvider);
    final outbox = ref.read(outboxProvider.notifier);
    await outbox.ready;
    if (!ref.mounted) throw StateError('Sổ nợ đã đóng');
    // Khách thêm lúc mất mạng: đường dẫn còn cầm mã tạm. Đã lên máy chủ thì đọc sổ theo mã
    // thật; còn chờ gửi thì chỉ có khách và nợ tính trên máy, không hỏi máy chủ.
    final id = outbox.resolvedCustomerId(customerId);
    if (id == null) {
      final j = pendingCustomers(
        ref.read(outboxProvider),
      ).where((c) => c['id'] == customerId).firstOrNull;
      if (j == null) {
        throw ApiException(status: 404, message: 'Không tìm thấy khách này.');
      }
      return CustomerLedger.offline(WholesaleCustomer.fromJson(j));
    }
    return _orOffline(ref, () async {
      final res = await fetchLedgerJson(id, page: page);
      final ledger = CustomerLedger.fromJson(res);
      // Giữ trang đầu trên máy để mất mạng vẫn xem lại được sổ.
      if (page == 1) unawaited(cache.put(OfflineCache.ledger(id), res));
      return ledger;
    }, (view) => _offline(view, id, cache));
  }

  /// Mất mạng: khách và nợ theo bản chụp (đã tính các giao dịch chờ gửi), các dòng sổ theo
  /// bản giữ từ lần xem gần nhất lúc còn mạng. Khách đã ngừng không có trong bản chụp thì lấy
  /// theo bản giữ.
  static Future<CustomerLedger?> _offline(
    OfflineView view,
    int id,
    OfflineCache cache,
  ) async {
    final j = view.customers.where((c) => c['id'] == id).firstOrNull;
    final saved = await cache.get(OfflineCache.ledger(id));
    CustomerLedger? kept;
    if (saved != null) {
      try {
        kept = CustomerLedger.fromJson(saved.value);
      } on Object {
        // Bản giữ không còn đọc được: coi như chưa có.
      }
    }
    final customer = j == null ? kept?.customer : WholesaleCustomer.fromJson(j);
    if (customer == null) return null;
    return CustomerLedger.offline(
      customer,
      cached: kept,
      cachedAt: kept == null ? null : saved?.at,
    );
  }
}

/// Lệnh ghi của nhóm khách sỉ. Mỗi lệnh ghi xong thì các màn khách sỉ tải lại
/// ([customersRevisionProvider]), chip ca và số đếm đầu trang lấy lại từ `GET /me`.
final customerActionsProvider = Provider<CustomerActions>(CustomerActions.new);

class CustomerActions {
  CustomerActions(this._ref);
  final Ref _ref;

  /// Thêm khách sỉ. Có mạng: `POST /customers`. Mất mạng (hoặc gọi mà mất phản hồi): ghi
  /// khách vào hàng chờ gửi với mã tạm (số âm, [WholesaleCustomer.isLocal]) và trả khách đó;
  /// bán nợ, thu nợ cho khách này xếp hàng sau lệnh thêm khách. Lần gửi bù dùng lại
  /// [idempotencyKey] và đúng nội dung, nên máy chủ chỉ có một khách.
  ///
  /// [openingDebt] là nợ ban đầu: số khách đã nợ trước khi dùng CRM, bỏ trống là 0. Khách thêm
  /// lúc mất mạng cũng bắt đầu từ số này.
  ///
  /// Lỗi: `CUSTOMER_PHONE_TAKEN`, lỗi nhập liệu `name`, `phone`, `note`, `opening_debt` (mất
  /// mạng thì kiểm tại máy theo bản chụp); máy chưa có bản chụp thì báo lỗi mạng như trước.
  Future<WholesaleCustomer> createCustomer({
    required String name,
    String? phone,
    String? note,
    int openingDebt = 0,
    required String idempotencyKey,
  }) async {
    ApiException? lost;
    if (_ref.read(networkProvider)) {
      try {
        final saved = await api.createCustomer(
          name: name,
          phone: phone,
          note: note,
          openingDebt: openingDebt,
          idempotencyKey: idempotencyKey,
        );
        _afterWrite();
        return saved;
      } on ApiException catch (e) {
        if (!e.isNetwork || !_ref.mounted) rethrow;
        lost = e;
      }
    }
    final view = _ref.read(offlineViewProvider);
    if (view == null) {
      throw lost ??
          ApiException(
            status: 0,
            code: 'NETWORK',
            message: ApiClient.networkMessage,
          );
    }
    final who = _ref.read(sessionProvider);
    final outbox = _ref.read(outboxProvider.notifier);
    final sync = _ref.read(syncProvider.notifier);
    final revision = _ref.read(customersRevisionProvider.notifier);
    checkCustomerInput(
      name: name,
      phone: phone,
      note: note,
      openingDebt: openingDebt,
    );
    await outbox.ready;
    // Bấm lại cùng một lần thêm (lần trước đã ghi xuống máy): trả đúng khách đó.
    var op = outbox.byId(idempotencyKey);
    if (op == null) {
      checkPhoneFree(view.customers, phone);
      op = customerOp(
        id: idempotencyKey,
        tempId: outbox.newTempCustomerId(),
        name: name,
        phone: phone,
        note: note,
        openingDebt: openingDebt,
        userId: who.userId ?? 0,
        userName: who.staffName,
        stallId: who.stallId,
        tried: lost != null,
      );
      try {
        await outbox.add(op);
      } on Object {
        throw deviceStorageFailed();
      }
    }
    if (_ref.mounted) {
      sync.kick();
      revision.bump();
    }
    final customer = op.info.obj('customer');
    return WholesaleCustomer.fromJson({
      ...customer,
      'id': op.serverRef ?? customer['id'],
    });
  }

  /// Sửa tên, điện thoại, ghi chú, nợ ban đầu của một khách thêm lúc mất mạng mà chắc chắn
  /// chưa tới máy chủ ([op]: chưa gửi lần nào, hoặc máy chủ đã từ chối). Giao dịch thêm khách
  /// được thay bằng bản mới (mã mới), khách giữ mã tạm nên các đơn, lần thu đang chờ vẫn theo
  /// đúng khách.
  Future<WholesaleCustomer> updatePendingCustomer(
    OutboxOp op, {
    required String name,
    String? phone,
    String? note,
    int openingDebt = 0,
  }) async {
    final temp = op.tempCustomerId;
    final outbox = _ref.read(outboxProvider.notifier);
    final sync = _ref.read(syncProvider.notifier);
    final revision = _ref.read(customersRevisionProvider.notifier);
    checkCustomerInput(
      name: name,
      phone: phone,
      note: note,
      openingDebt: openingDebt,
    );
    // Lần thu đang chờ của khách này phải còn nằm trong số nợ, kẻo lúc gửi máy chủ từ chối.
    if (temp != null) {
      var waiting = 0;
      for (final o in _ref.read(outboxProvider)) {
        if (o.waitsCustomer == temp) waiting += o.debtDelta[temp] ?? 0;
      }
      if (openingDebt + waiting < 0) {
        const message =
            'Nợ ban đầu nhỏ hơn số đã thu đang chờ gửi của khách này.';
        throw ApiException(
          status: 422,
          message: message,
          errors: {
            'opening_debt': [message],
          },
        );
      }
    }
    checkPhoneFree(
      _ref.read(offlineViewProvider)?.customers ??
          pendingCustomers(_ref.read(outboxProvider)),
      phone,
      except: temp,
    );
    if (temp == null || !sync.hold(op.id)) {
      throw ApiException(
        status: 409,
        code: 'OP_BUSY',
        message:
            'Khách này đang được gửi lên máy chủ nên không sửa ở đây được nữa. '
            'Chờ gửi xong rồi sửa ở sổ nợ của khách.',
      );
    }
    final next = customerOp(
      id: newOutboxId(),
      tempId: temp,
      name: name,
      phone: phone,
      note: note,
      openingDebt: openingDebt,
      userId: op.userId,
      userName: op.userName,
      stallId: op.stallId,
      now: op.createdAt,
    );
    try {
      await outbox.replace(op.id, next);
    } on Object {
      throw deviceStorageFailed();
    } finally {
      sync.release(op.id);
    }
    if (_ref.mounted) revision.bump();
    return WholesaleCustomer.fromJson(next.info.obj('customer'));
  }

  /// `PATCH /customers/{id}`: sửa tên, điện thoại, ghi chú.
  Future<WholesaleCustomer> updateCustomer(
    int customerId, {
    required String name,
    String? phone,
    String? note,
  }) async {
    final saved = await api.updateCustomer(
      customerId,
      name: name,
      phone: phone,
      note: note,
    );
    _afterWrite();
    return saved;
  }

  /// Đặt ảnh mới cho khách ([data] là nội dung tệp, đọc theo luồng), hoặc bỏ ảnh khi [data]
  /// là `null`. Cần mạng: ảnh không xếp vào hàng chờ gửi.
  Future<WholesaleCustomer> setCustomerImage(
    int customerId, {
    Stream<List<int>>? data,
    int length = 0,
    String filename = 'anh-khach.jpg',
  }) async {
    final saved = data == null
        ? await api.deleteCustomerImage(customerId)
        : await api.uploadCustomerImage(
            customerId,
            data: data,
            length: length,
            filename: filename,
          );
    _afterWrite();
    return saved;
  }

  /// `PATCH /customers/{id}` với `is_active`: ngừng khách hoặc mở lại. Lỗi: `CUSTOMER_HAS_DEBT`.
  Future<WholesaleCustomer> setCustomerActive(
    int customerId,
    bool active,
  ) async {
    final saved = await api.setCustomerActive(customerId, active);
    _afterWrite();
    return saved;
  }

  /// Thu nợ qua hàng chờ gửi ([SyncNotifier.submit]): có mạng thì `POST
  /// /customers/{id}/collections` ngay, mất mạng thì ghi trên máy và trả nợ tính trên máy
  /// ([CollectionResult.pending]). Lỗi: `COLLECTION_EXCEEDS_DEBT`.
  Future<CollectionResult> collectDebt(
    WholesaleCustomer customer,
    int amount, {
    SalePaymentMethod method = SalePaymentMethod.cash,
    String note = '',
  }) async {
    final who = _ref.read(sessionProvider);
    final result = await _ref
        .read(syncProvider.notifier)
        .submit(
          (offline) => collectionOp(
            customer: customer,
            amount: amount,
            method: method,
            note: note,
            userId: who.userId ?? 0,
            userName: who.staffName,
            stallId: who.stallId,
            offline: offline,
          ),
        );
    switch (result) {
      case SubmitSent(:final response):
        _afterWrite();
        return CollectionResult.fromJson(response);
      case SubmitQueued():
        if (_ref.mounted) _ref.read(customersRevisionProvider.notifier).bump();
        return CollectionResult(
          collection: null,
          customer: customer.withDebt(customer.debt - amount),
        );
    }
  }

  /// `PUT /collections/{id}`: sửa số tiền, hình thức trả, ghi chú lần thu trong ca đang mở.
  Future<CollectionResult> editCollection(
    int collectionId,
    int amount, {
    required String idempotencyKey,
    SalePaymentMethod? method,
    String? note,
  }) async {
    final result = await api.editCollection(
      collectionId,
      amount,
      idempotencyKey: idempotencyKey,
      method: method,
      note: note,
    );
    _afterWrite();
    return result;
  }

  /// `POST /collections/{id}/reverse`: đảo thu nợ, [reason] bắt buộc.
  Future<CollectionResult> reverseCollection(
    int collectionId,
    String reason, {
    required String idempotencyKey,
  }) async {
    final result = await api.reverseCollection(
      collectionId,
      reason,
      idempotencyKey: idempotencyKey,
    );
    _afterWrite();
    return result;
  }

  /// Máy chủ báo nợ hoặc lần thu đã đổi ở máy khác ([isStaleLedgerError]): tải lại sổ và
  /// danh sách phía sau cho đúng.
  void ledgerChanged() {
    if (_ref.mounted) _ref.read(customersRevisionProvider.notifier).bump();
  }

  void _afterWrite() {
    if (!_ref.mounted) return;
    _ref.read(customersRevisionProvider.notifier).bump();
    _ref.read(sessionProvider.notifier).refreshMeQuietly();
  }
}
