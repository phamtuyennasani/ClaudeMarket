import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/painting.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/theme.dart';
import '../../data/offline/network.dart';
import '../../data/offline/offline_cache.dart';
import '../../data/session.dart';
import '../../widgets/display.dart';
import '../../data/period.dart';
import 'orders_api.dart';

/// Màu riêng của nhóm Đơn và trả hàng, lấy từ bảng màu đang dùng (sáng hoặc tối).
abstract final class OrderColors {
  /// Nền thẻ đơn đang chọn trên điện thoại (B01): #F7FBF9.
  static Color get selectedCardBg => AppColors.selectedTint;

  /// Viền thẻ dòng vừa sửa (B03, thẻ "Su su"): #93B4F5.
  static Color get editedBorder => AppColors.blueBorder;

  /// Chữ "Đã trả 2 bịch" dưới dòng hàng, cùng màu nhãn "Có trả hàng": #0F766E.
  static Color get returned => AppColors.tealText;
}

/// Nhãn và màu trạng thái thanh toán của một đơn.
extension SaleLabels on Sale {
  TagTone get statusTone => switch (payment) {
    SalePayment.paid => TagTone.success,
    SalePayment.partial => TagTone.warn,
    SalePayment.debt => TagTone.orange,
  };

  /// "Tiền mặt 1.000.000đ, ghi nợ 515.000đ", "Chuyển khoản 430.000đ", "Ghi nợ 2.295.000đ"
  /// (dòng dưới cùng của thẻ đơn B01).
  String get paymentNote {
    final parts = <String>[
      if (cashGiven > 0 || debt == 0) '${method.label} ${money(cashGiven)}',
      if (debt > 0)
        cashGiven > 0 ? 'ghi nợ ${money(debt)}' : 'Ghi nợ ${money(debt)}',
      if (change > 0) 'thối ${money(change)}',
    ];
    return parts.join(', ');
  }

  /// Nhãn số tiền khách trả trong chi tiết đơn: "Khách đưa" (tiền mặt), "Khách chuyển".
  String get paidByLabel =>
      method == SalePaymentMethod.transfer ? 'Khách chuyển' : 'Khách đưa';

  /// "Khách sỉ, 0908 555 214"; khách lẻ không có dòng này.
  String? get customerNote {
    final c = customer;
    if (c == null) return null;
    final phone = c.phone;
    return phone == null || phone.isEmpty
        ? 'Khách sỉ'
        : 'Khách sỉ, ${formatPhone(phone)}';
  }

  /// "Bán lúc mất mạng 15:21" (thêm ngày khi khác ngày máy chủ nhận); `null` khi đơn gửi ngay lúc bán.
  String? get offlineLabel {
    final at = offlineAt;
    if (at == null) return null;
    return 'Bán lúc mất mạng ${offlineStamp(at, createdAt)}';
  }

  /// Câu đầy đủ ở chi tiết đơn: giờ bán trên máy, giờ máy chủ nhận và ca tính vào.
  String? get offlineDetail {
    final at = offlineAt;
    if (at == null) return null;
    return 'Đơn bán lúc mất mạng, ${dayMonth(at)} ${time(at)}, lưu trên máy rồi gửi bù. '
        'Máy chủ nhận lúc ${dayMonth(createdAt)} ${time(createdAt)} và tính vào ca đang mở lúc đó.';
  }

  /// "08/12/2026 13:42, Trần Thị Mai bán"
  String get soldNote {
    final when = '${date(createdAt)} ${time(createdAt)}';
    return sellerName == null ? when : '$when, $sellerName bán';
  }
}

extension SaleLineLabels on SaleLine {
  /// "Lô nhận 05/12", thêm quy cách khi một đơn vị không phải 1 kg ("Lô nhận 05/12, Thùng 20 kg").
  String get lotLabel {
    final at = lotReceivedAt;
    final lot = at == null ? 'Lô #$lotId' : 'Lô nhận ${dayMonth(at)}';
    final pack = packagingLabel;
    return unitBaseQty != 1 && pack != null && pack.isNotEmpty
        ? '$lot, $pack'
        : lot;
  }

  /// "2 thùng", "30 kg"
  String get qtyLabel => '${qty(quantity)} $unitName';
}

/// Đọc số lượng người dùng gõ ("2", "2,5"). Ô trống là 0, gõ sai trả về null.
num? parseQty(String text) {
  final s = text.trim().replaceAll(',', '.');
  if (s.isEmpty) return 0;
  final v = double.tryParse(s);
  if (v == null) return null;
  return v == v.roundToDouble() ? v.toInt() : v;
}

/// Đơn đang xem ở màn Đơn hàng (`GET /sales` theo [query]) và chi tiết các đơn đã mở
/// (`GET /sales/{id}`). Giữ bởi [OrdersNotifier], đọc bằng `ref.watch(ordersProvider)`.
@immutable
class OrdersState {
  const OrdersState({
    this.query = const SalesQuery(),
    this.page,
    this.pageQuery,
    this.error,
    this.loading = false,
    this.loadingMore = false,
    this.moreError,
    this.highlightId,
    this.details = const {},
    this.detailErrors = const {},
    this.detailsCachedAt = const {},
  });

  /// Bộ lọc đang dùng; mặc định là mọi đơn của ca đang mở.
  final SalesQuery query;

  /// Lần tải danh sách gần nhất (các trang đã tải gộp lại); `null` khi chưa tải xong.
  final SalesPage? page;

  /// Bộ lọc của [page].
  final SalesQuery? pageQuery;

  /// Lỗi của lần tải danh sách gần nhất.
  final Object? error;
  final bool loading;

  /// Đang tải thêm trang sau (người dùng cuộn gần tới cuối danh sách).
  final bool loadingMore;

  /// Lần tải trang sau gần nhất bị lỗi: cuối danh sách hiện nút "Thử lại".
  final Object? moreError;

  /// Đơn vừa sửa hoặc vừa trả hàng: tô sáng trong danh sách.
  final int? highlightId;

  /// Chi tiết đã tải, theo id đơn.
  final Map<int, Sale> details;

  /// Lỗi của lần tải chi tiết gần nhất, theo id đơn.
  final Map<int, Object> detailErrors;

  /// Mất mạng: chi tiết của các đơn này là bản giữ trên máy, tải lúc đó.
  final Map<int, DateTime> detailsCachedAt;

  /// Chi tiết đã tải của đơn [id].
  Sale? detail(int id) => details[id];

  /// Lỗi của lần tải chi tiết gần nhất (khi chưa có bản nào).
  Object? detailError(int id) => detailErrors[id];

  /// Giờ tải của chi tiết đơn [id] khi đang hiện bản giữ trên máy (mất mạng).
  DateTime? detailCachedAt(int id) => detailsCachedAt[id];

  /// Còn trang sau để tự tải khi cuộn tới gần cuối.
  bool get canLoadMore =>
      (page?.hasMore ?? false) && !loading && !loadingMore && moreError == null;

  static const _keep = Object();

  OrdersState _copy({
    SalesQuery? query,
    Object? page = _keep,
    Object? pageQuery = _keep,
    Object? error = _keep,
    bool? loading,
    bool? loadingMore,
    Object? moreError = _keep,
    Object? highlightId = _keep,
    Map<int, Sale>? details,
    Map<int, Object>? detailErrors,
    Map<int, DateTime>? detailsCachedAt,
  }) => OrdersState(
    query: query ?? this.query,
    page: identical(page, _keep) ? this.page : page as SalesPage?,
    pageQuery: identical(pageQuery, _keep)
        ? this.pageQuery
        : pageQuery as SalesQuery?,
    error: identical(error, _keep) ? this.error : error,
    loading: loading ?? this.loading,
    loadingMore: loadingMore ?? this.loadingMore,
    moreError: identical(moreError, _keep) ? this.moreError : moreError,
    highlightId: identical(highlightId, _keep)
        ? this.highlightId
        : highlightId as int?,
    details: details ?? this.details,
    detailErrors: detailErrors ?? this.detailErrors,
    detailsCachedAt: detailsCachedAt ?? this.detailsCachedAt,
  );
}

/// Kho đơn của màn Đơn hàng.
///
/// Màn danh sách, ngăn chi tiết, màn sửa đơn và hộp trả hàng cùng đọc ở đây, nên sửa đơn
/// hay trả hàng xong thì mọi chỗ đang hiện đơn đó đổi theo. Đổi tài khoản thì làm lại từ đầu.
///
/// Mất mạng: danh sách mặc định (đơn của ca đang mở, trang đầu) và chi tiết các đơn đã mở
/// lấy từ bản giữ trên máy ([OfflineCache]), có ghi giờ tải ([SalesPage.cachedAt],
/// [OrdersState.detailCachedAt]). Bộ lọc khác thì vẫn báo mất mạng.
final ordersProvider = NotifierProvider<OrdersNotifier, OrdersState>(
  OrdersNotifier.new,
);

class OrdersNotifier extends Notifier<OrdersState> {
  /// Tăng mỗi lần tải lại danh sách: kết quả của lần tải cũ về muộn thì bỏ.
  int _ticket = 0;

  /// Tăng mỗi lần đổi tài khoản: chi tiết của tài khoản trước về muộn thì bỏ.
  int _account = 0;

  /// Đơn vừa sửa hoặc vừa có trả hàng ([saleChanged]) và giờ đổi: bản trong bộ nhớ mới hơn
  /// bản giữ trên máy, cho tới khi tải lại được chi tiết đơn.
  final _changedAt = <int, DateTime>{};

  @override
  OrdersState build() {
    ref.watch(accountProvider);
    _ticket++;
    _account++;
    _changedAt.clear();
    return const OrdersState();
  }

  /// Đổi bộ lọc và tải lại từ trang đầu.
  Future<void> setQuery(SalesQuery next) {
    if (next == state.query && state.page != null) return Future.value();
    state = state._copy(query: next, highlightId: null);
    return load();
  }

  OfflineCache get _cache => ref.read(offlineCacheProvider);

  /// Tải trước đơn của ca đang mở và giữ trên máy, để mất mạng vẫn xem được (gọi định kỳ khi
  /// có mạng). Không đổi danh sách đang hiện, lỗi thì bỏ qua.
  Future<void> prefetchShift() async {
    final cache = _cache;
    try {
      final json = await fetchSalesJson(const SalesQuery());
      SalesPage.fromJson(json);
      await cache.put(OfflineCache.shiftSales, json);
    } on Object {
      // Lần sau tải lại.
    }
  }

  /// Danh sách mặc định lấy từ bản giữ trên máy. `false` khi không phải bộ lọc mặc định hoặc
  /// máy chưa giữ bản nào.
  Future<bool> _fromCache(int ticket, SalesQuery asked) async {
    if (asked != const SalesQuery()) return false;
    final saved = await _cache.get(OfflineCache.shiftSales);
    if (saved == null || !ref.mounted || ticket != _ticket) return false;
    final SalesPage page;
    try {
      page = SalesPage.fromJson(saved.value).cachedCopy(saved.at);
    } on Object {
      return false;
    }
    state = state._copy(
      page: page,
      pageQuery: asked,
      error: null,
      loading: false,
    );
    return true;
  }

  /// Tải lại trang đầu theo bộ lọc đang dùng. Lỗi giữ ở [OrdersState.error]; danh sách cũ
  /// vẫn hiện nếu bộ lọc không đổi.
  Future<void> load() async {
    final ticket = ++_ticket;
    final asked = state.query;
    state = state._copy(loading: true, loadingMore: false, moreError: null);
    if (!ref.read(networkProvider) && await _fromCache(ticket, asked)) return;
    if (!ref.mounted || ticket != _ticket) return;
    try {
      final json = await fetchSalesJson(asked);
      final res = SalesPage.fromJson(json);
      if (!ref.mounted || ticket != _ticket) return;
      if (asked == const SalesQuery()) {
        unawaited(_cache.put(OfflineCache.shiftSales, json));
      }
      final named = _nameCustomerFrom(asked, res);
      state = state._copy(
        query: named,
        page: res,
        pageQuery: named,
        error: null,
        loading: false,
      );
    } on Exception catch (e) {
      if (!ref.mounted || ticket != _ticket) return;
      if (e is ApiException && e.isNetwork && await _fromCache(ticket, asked)) {
        return;
      }
      if (!ref.mounted || ticket != _ticket) return;
      state = state._copy(
        error: e,
        // Danh sách cũ là của bộ lọc khác: không hiện lẫn.
        page: state.pageQuery != asked ? null : state.page,
        loading: false,
      );
    }
  }

  /// Lọc một khách mở từ đường dẫn (`/don?khach=5`) chỉ biết id: lấy tên, số điện thoại
  /// từ đơn của khách để nút lọc ghi đúng tên. Bộ lọc vẫn bằng nhau (so theo id).
  SalesQuery _nameCustomerFrom(SalesQuery query, SalesPage res) {
    final c = query.customer.customer;
    if (c == null || c.name != 'Khách #${c.id}') return query;
    for (final s in res.sales) {
      final sc = s.customer;
      if (sc != null && sc.id == c.id) {
        return query.copyWith(
          customer: CustomerFilter.one(
            FilterCustomer(
              id: sc.id,
              name: sc.name,
              initials: InitialsAvatar.initialsOf(sc.name),
              phone: sc.phone,
            ),
          ),
        );
      }
    }
    return query;
  }

  /// Tải trang sau khi cuộn gần hết danh sách, và khi bấm "Thử lại" ở cuối danh sách.
  Future<void> loadMore() async {
    if (!ref.mounted) return;
    final current = state.page;
    if (current == null ||
        !current.hasMore ||
        state.loading ||
        state.loadingMore) {
      return;
    }
    final ticket = _ticket;
    state = state._copy(loadingMore: true, moreError: null);
    try {
      final next = await fetchSales(state.query, page: current.page + 1);
      if (!ref.mounted || ticket != _ticket) return;
      state = state._copy(page: current.append(next), loadingMore: false);
    } on Exception catch (e) {
      if (!ref.mounted || ticket != _ticket) return;
      state = state._copy(loadingMore: false, moreError: e);
    }
  }

  /// Tải chi tiết đơn. Trả về đơn, hoặc `null` khi lỗi (lỗi ở [OrdersState.detailError]).
  /// Không gọi trong lúc dựng màn (hàm đổi state ngay khi bắt đầu).
  Future<Sale?> loadDetail(int id) async {
    final account = _account;
    if (state.detailErrors.containsKey(id)) {
      state = state._copy(detailErrors: {...state.detailErrors}..remove(id));
    }
    final cache = _cache;
    try {
      final json = await fetchSaleJson(id);
      final sale = Sale.fromJson(json);
      if (!ref.mounted || account != _account) return null;
      _changedAt.remove(id);
      state = state._copy(
        details: {...state.details, id: sale},
        detailsCachedAt: {...state.detailsCachedAt}..remove(id),
      );
      unawaited(cache.put(OfflineCache.sale(id), json));
      return sale;
    } on Exception catch (e) {
      if (!ref.mounted || account != _account) return null;
      if (e is ApiException && e.isNetwork) {
        // Đơn vừa sửa, vừa trả hàng trên máy này: bản trong bộ nhớ là bản máy chủ trả lúc đó,
        // mới hơn mọi bản giữ trên máy. Hiện nó kèm giờ đổi, không lùi về bản trước khi sửa
        // (trả hàng lúc mất mạng sẽ tính tiền theo số lượng, giá cũ).
        final changedAt = _changedAt[id];
        final current = state.details[id];
        if (changedAt != null && current != null) {
          state = state._copy(
            detailsCachedAt: {...state.detailsCachedAt, id: changedAt},
          );
          return current;
        }
        final saved = await cache.get(OfflineCache.sale(id));
        if (!ref.mounted || account != _account) return null;
        if (saved != null) {
          try {
            final sale = Sale.fromJson(saved.value);
            state = state._copy(
              details: {...state.details, id: sale},
              detailsCachedAt: {...state.detailsCachedAt, id: saved.at},
            );
            return sale;
          } on Object {
            // Bản giữ không đọc được: báo lỗi mạng như trước.
          }
        }
      }
      state = state._copy(detailErrors: {...state.detailErrors, id: e});
      return null;
    }
  }

  /// Sau khi sửa đơn hoặc trả hàng: giữ bản mới của đơn (máy chủ trả kèm), tô sáng đơn,
  /// tải lại danh sách và ca (chip ca, số đơn trên đầu trang).
  void saleChanged(Sale sale) {
    // Bản giữ trên máy của đơn này (nếu có) là bản trước khi sửa: bỏ, lần mở đơn sau giữ lại.
    _changedAt[sale.id] = DateTime.now();
    unawaited(_cache.remove(OfflineCache.sale(sale.id)));
    state = state._copy(
      details: {...state.details, sale.id: sale},
      detailsCachedAt: {...state.detailsCachedAt}..remove(sale.id),
      highlightId: sale.id,
    );
    unawaited(load());
    ref.read(sessionProvider.notifier).refreshMeQuietly();
  }
}

/// Đơn có [id] không tìm thấy (đường dẫn sai, đơn của sạp khác).
bool isNotFoundError(Object? e) => e is ApiException && e.isNotFound;
