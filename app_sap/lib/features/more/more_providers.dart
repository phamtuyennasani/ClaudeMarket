import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/paged.dart';
import '../../data/period.dart';
import '../../data/session.dart';
import 'more_api.dart';

// Dữ liệu của hai màn Thông báo (G02) và Báo cáo (G01). Cả hai chỉ sống khi màn đang mở
// (autoDispose): mở lại màn là tải lại, đổi tài khoản không còn gì của tài khoản cũ.

// ---------------------------------------------------------------------------
// Thông báo (G02)
// ---------------------------------------------------------------------------

/// Hộp thư của màn Thông báo (`GET /notifications`): trang đầu khi mở màn, trang sau khi
/// cuộn gần tới cuối.
final noticesProvider =
    NotifierProvider.autoDispose<NoticesNotifier, Paged<NoticePage>>(
      NoticesNotifier.new,
    );

class NoticesNotifier extends Notifier<Paged<NoticePage>>
    with PagedLoader<NoticePage> {
  @override
  Paged<NoticePage> build() => firstLoad();

  @override
  Future<NoticePage> fetchPage(int page) => fetchNotices(page: page);

  /// Thông báo đã đánh dấu đọc trên máy này. Bấm thông báo đẩy thì màn Thông báo đánh dấu đọc ngay,
  /// lúc danh sách còn đang tải: danh sách về sau có thể vẫn ghi chưa đọc vì máy chủ chưa kịp ghi nhận.
  final _readHere = <String>{};

  /// Số chưa đọc máy chủ vừa trả: nút Thêm / Thông báo của thanh điều hướng theo số này.
  /// Thông báo vừa đọc trên máy mà danh sách còn ghi chưa đọc thì sửa lại trước.
  @override
  void onLoaded(NoticePage data) {
    final stale = [
      for (final n in data.items)
        if (!n.read && _readHere.contains(n.id)) n.id,
    ];
    if (stale.isNotEmpty) {
      replaceData((d) => stale.fold(d, (page, id) => page.withRead(id)));
    }
    ref
        .read(sessionProvider.notifier)
        .setBadges(
          notificationsUnread: state.data?.unreadCount ?? data.unreadCount,
        );
  }

  /// Đánh dấu [n] đã đọc (`POST /notifications/{id}/read`).
  /// Đổi ngay trên màn, không chờ máy chủ trả lời; lỗi thì lần tải sau sẽ hiện lại là chưa đọc.
  void markRead(AppNotice n) {
    if (n.read) return;
    _readHere.add(n.id);
    // Lấy trước: màn mở chứng từ ngay sau lệnh này nên provider có thể đã đóng lúc máy chủ trả lời.
    final session = ref.read(sessionProvider.notifier);
    final unread =
        state.data?.unreadCount ??
        ref.read(sessionProvider).unreadNotifications;
    replaceData((data) => data.withRead(n.id));
    session.setBadges(notificationsUnread: math.max(0, unread - 1));
    unawaited(
      markNoticeRead(n.id).then(
        (count) => session.setBadges(notificationsUnread: count),
        onError: (Object _) {},
      ),
    );
  }

  /// "Đánh dấu đã đọc hết" (`POST /notifications/read-all`). Lỗi thì ném ra để màn báo.
  Future<void> readAll() async {
    await markAllNoticesRead();
    if (!ref.mounted) return;
    replaceData((data) => data.allRead());
    ref.read(sessionProvider.notifier).setBadges(notificationsUnread: 0);
  }
}

// ---------------------------------------------------------------------------
// Báo cáo (G01)
// ---------------------------------------------------------------------------

/// Màn Báo cáo mở với bộ lọc nào (đọc từ đường dẫn) và có gọi máy chủ hay không.
@immutable
class ReportsArgs {
  const ReportsArgs({this.query = const ReportQuery(), this.fetch = true});

  final ReportQuery query;

  /// `false` ở `?demo=loading`: chỉ hiện khung xương, không gọi API.
  final bool fetch;

  @override
  bool operator ==(Object other) =>
      other is ReportsArgs && other.query == query && other.fetch == fetch;

  @override
  int get hashCode => Object.hash(query, fetch);
}

/// Bộ lọc đang áp dụng và báo cáo đã tải theo từng bộ lọc (đổi qua lại không tải lại).
/// Báo cáo là số tổng hợp nên tải một lần cả bảng, không chia trang.
@immutable
class ReportsState {
  const ReportsState({
    required this.query,
    this.reports = const {},
    this.errors = const {},
    this.loading = const {},
  });

  final ReportQuery query;
  final Map<ReportQuery, StallReport> reports;

  /// Lỗi của lần tải đầu theo từng bộ lọc (bộ lọc chưa có số nào để hiện).
  final Map<ReportQuery, Object> errors;
  final Set<ReportQuery> loading;

  /// Báo cáo của bộ lọc đang áp dụng; `null` khi chưa tải xong.
  StallReport? get report => reports[query];

  /// Lỗi cần hiện thay cho báo cáo (màn hiện "Không tải được" và nút Thử lại).
  Object? get error => report == null ? errors[query] : null;

  ReportsState _copy({
    ReportQuery? query,
    Map<ReportQuery, StallReport>? reports,
    Map<ReportQuery, Object>? errors,
    Set<ReportQuery>? loading,
  }) => ReportsState(
    query: query ?? this.query,
    reports: reports ?? this.reports,
    errors: errors ?? this.errors,
    loading: loading ?? this.loading,
  );
}

/// Báo cáo của sạp (`GET /reports/summary`) cho một lần mở màn Báo cáo.
final reportsProvider = NotifierProvider.autoDispose
    .family<ReportsNotifier, ReportsState, ReportsArgs>(ReportsNotifier.new);

class ReportsNotifier extends Notifier<ReportsState> {
  ReportsNotifier(this.args);

  final ReportsArgs args;

  /// Số lần đã tải theo từng bộ lọc: kết quả của lần tải cũ về muộn thì bỏ.
  final _tickets = <ReportQuery, int>{};

  /// Sản phẩm có bán theo từng khoảng thời gian, cho ô chọn sản phẩm của hộp lọc.
  final _productOptions = <Period, Future<List<ProductOption>>>{};

  @override
  ReportsState build() {
    if (!args.fetch) return ReportsState(query: args.query);
    unawaited(Future.microtask(load));
    return ReportsState(query: args.query, loading: {args.query});
  }

  /// Tải (lại) báo cáo của bộ lọc [query], mặc định là bộ lọc đang áp dụng.
  ///
  /// Chưa có số mà lỗi thì lỗi nằm ở [ReportsState.error]. Đã có số (kéo để tải lại) thì giữ
  /// số đang hiện và trả lỗi về, để màn báo bằng thanh thông báo (`showApiError`).
  Future<Object?> load([ReportQuery? query]) async {
    if (!ref.mounted) return null;
    final q = query ?? state.query;
    final ticket = _tickets[q] = (_tickets[q] ?? 0) + 1;
    state = state._copy(
      loading: {...state.loading, q},
      errors: {...state.errors}..remove(q),
    );
    try {
      final report = await fetchReport(q);
      _productOptions[q.period] = SynchronousFuture(report.productOptions);
      if (!ref.mounted || _tickets[q] != ticket) return null;
      state = state._copy(
        query: q == state.query ? _named(state.query, report) : null,
        reports: {...state.reports, q: report},
        loading: {...state.loading}..remove(q),
      );
      return null;
    } on Object catch (e) {
      if (!ref.mounted || _tickets[q] != ticket) return null;
      final kept = state.reports.containsKey(q);
      state = state._copy(
        errors: kept ? null : {...state.errors, q: e},
        loading: {...state.loading}..remove(q),
      );
      return kept ? e : null;
    }
  }

  /// Áp dụng bộ lọc [q]; bộ lọc này chưa có số thì tải.
  void setQuery(ReportQuery q) {
    state = state._copy(query: q);
    if (args.fetch &&
        !state.reports.containsKey(q) &&
        !state.loading.contains(q)) {
      unawaited(load(q));
    }
  }

  /// Sản phẩm có bán trong khoảng [p] (không theo lọc), cho ô chọn sản phẩm.
  /// Lấy từ báo cáo đã tải cùng khoảng; chưa có thì tải riêng một lần.
  Future<List<ProductOption>> productOptions(Period p) {
    if (_productOptions[p] case final known?) return known;
    late final Future<List<ProductOption>> request;
    request = fetchReport(ReportQuery(period: p))
        .then((r) => r.productOptions)
        .catchError((Object e) {
          // Lỗi thì quên đi để lần mở ô chọn sau tải lại. Báo cáo cùng khoảng về trước đó thì
          // danh sách của nó đã thay chỗ: giữ nguyên.
          if (identical(_productOptions[p], request)) _productOptions.remove(p);
          throw e;
        });
    return _productOptions[p] = request;
  }

  /// Bộ lọc mở từ đường dẫn chỉ biết id: lấy tên sản phẩm, khách từ báo cáo.
  static ReportQuery _named(ReportQuery q, StallReport r) => q.copyWith(
    products: {
      for (final e in q.products.entries)
        e.key: r.filterProducts[e.key] ?? e.value,
    },
    customers: {
      for (final e in q.customers.entries)
        e.key:
            [
              for (final c in r.byCustomer)
                if (c.key == e.key) c.name,
            ].firstOrNull ??
            e.value,
    },
  );
}
