import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/paged.dart';
import '../../core/riverpod.dart';
import '../../data/offline/network.dart';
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
  T? Function(OfflineView view) offline,
) async {
  T? local() => switch (ref.read(offlineViewProvider)) {
    final view? => offline(view),
    null => null,
  };
  if (!ref.read(networkProvider)) {
    if (local() case final v?) return v;
  }
  try {
    return await fetch();
  } on ApiException catch (e) {
    if (e.isNetwork) {
      if (local() case final v?) return v;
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
  Future<CustomerList> fetchPage(int page) => _orOffline(
    ref,
    () => fetchCustomers(
      owingOnly: !query.showAll,
      query: query.query,
      page: page,
    ),
    _offline,
  );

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
  Future<CustomerLedger> fetchPage(int page) => _orOffline(
    ref,
    () => fetchLedger(customerId, page: page),
    (view) => switch (view.customers
        .where((c) => c['id'] == customerId)
        .firstOrNull) {
      final j? => CustomerLedger.offline(WholesaleCustomer.fromJson(j)),
      null => null,
    },
  );
}

/// Lệnh ghi của nhóm khách sỉ. Mỗi lệnh ghi xong thì các màn khách sỉ tải lại
/// ([customersRevisionProvider]), chip ca và số đếm đầu trang lấy lại từ `GET /me`.
final customerActionsProvider = Provider<CustomerActions>(CustomerActions.new);

class CustomerActions {
  CustomerActions(this._ref);
  final Ref _ref;

  /// `POST /customers`. Lỗi: `CUSTOMER_PHONE_TAKEN`, lỗi nhập liệu `name`, `phone`, `note`.
  Future<WholesaleCustomer> createCustomer({
    required String name,
    String? phone,
    String? note,
    required String idempotencyKey,
  }) async {
    final saved = await api.createCustomer(
      name: name,
      phone: phone,
      note: note,
      idempotencyKey: idempotencyKey,
    );
    _afterWrite();
    return saved;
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
  }) async {
    final who = _ref.read(sessionProvider);
    final result = await _ref
        .read(syncProvider.notifier)
        .submit(
          (offline) => collectionOp(
            customer: customer,
            amount: amount,
            method: method,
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

  /// `PUT /collections/{id}`: sửa số tiền lần thu trong ca đang mở.
  Future<CollectionResult> editCollection(
    int collectionId,
    int amount, {
    required String idempotencyKey,
    SalePaymentMethod? method,
  }) async {
    final result = await api.editCollection(
      collectionId,
      amount,
      idempotencyKey: idempotencyKey,
      method: method,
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
