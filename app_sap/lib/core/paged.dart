import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Một danh sách máy chủ trả theo trang (`meta.current_page`, `meta.last_page`).
/// [append] gộp trang sau vào các trang đã tải.
abstract interface class PagedData<Self> {
  /// Trang cuối cùng đã tải (từ 1).
  int get page;
  bool get hasMore;
  Self append(Self next);
}

/// Trạng thái của một danh sách tải theo trang, giữ bởi [PagedLoader].
///
/// - Chưa có [data], không có [error]: đang tải lần đầu (màn hiện khung xương).
/// - Chưa có [data], có [error]: tải lần đầu lỗi (màn hiện "Không tải được" và nút Thử lại).
/// - Có [data]: danh sách đang hiện, gồm các trang đã tải. [loading] là đang tải lại trang đầu
///   (kéo xuống, hoặc sau một lệnh ghi); [loadingMore] là đang tải trang sau.
/// - [moreError]: lần tải trang sau gần nhất bị lỗi. Cuối danh sách hiện nút "Thử lại" thay vì
///   tự gọi lại, để mất mạng không gọi dồn.
@immutable
class Paged<T> {
  const Paged({
    this.data,
    this.error,
    this.loading = false,
    this.loadingMore = false,
    this.moreError,
  });

  final T? data;
  final Object? error;
  final bool loading;
  final bool loadingMore;
  final Object? moreError;

  /// Đang tải lần đầu, chưa có gì để hiện.
  bool get isFirstLoad => data == null && error == null;

  Paged<T> _with({bool? loading, bool? loadingMore, Object? moreError}) =>
      Paged(
        data: data,
        error: error,
        loading: loading ?? this.loading,
        loadingMore: loadingMore ?? this.loadingMore,
        moreError: moreError,
      );
}

/// Tải một danh sách theo trang: trang đầu khi provider được dùng lần đầu, trang sau khi màn
/// gọi [loadMore] (người dùng cuộn gần tới cuối, xem `LoadMoreOnScroll`).
///
/// Lớp dùng chỉ cần viết [fetchPage] và gọi [firstLoad] trong `build`:
///
/// ```dart
/// class NoticesNotifier extends Notifier<Paged<NoticePage>> with PagedLoader<NoticePage> {
///   @override
///   Paged<NoticePage> build() {
///     ref.watch(accountProvider); // đổi tài khoản thì tải lại từ đầu
///     return firstLoad();
///   }
///
///   @override
///   Future<NoticePage> fetchPage(int page) => fetchNotices(page: page);
/// }
/// ```
mixin PagedLoader<T extends PagedData<T>> on Notifier<Paged<T>> {
  /// Tăng mỗi lần tải lại trang đầu: kết quả của lần tải cũ về muộn thì bỏ.
  int _ticket = 0;

  /// `GET` trang [page] (từ 1) của danh sách.
  Future<T> fetchPage(int page);

  /// Gọi sau mỗi lần tải xong trang đầu hoặc trang sau, với danh sách đã gộp.
  /// Dùng để cập nhật chỗ khác theo số liệu máy chủ vừa trả (ví dụ số trên thanh điều hướng).
  @protected
  void onLoaded(T data) {}

  /// Giá trị trả về của `build`: bắt đầu tải trang đầu.
  @protected
  Paged<T> firstLoad() {
    _ticket++;
    unawaited(Future.microtask(load));
    return const Paged(loading: true);
  }

  /// Tải (lại) trang đầu.
  ///
  /// Chưa có danh sách mà lỗi thì lỗi nằm ở [Paged.error]. Đã có danh sách thì giữ danh sách
  /// đang hiện và trả lỗi về, để màn báo bằng thanh thông báo (`showApiError`).
  Future<Object?> load() async {
    if (!ref.mounted) return null;
    final ticket = ++_ticket;
    state = Paged(data: state.data, loading: true);
    try {
      final data = await fetchPage(1);
      if (!ref.mounted || ticket != _ticket) return null;
      state = Paged(data: data);
      onLoaded(data);
      return null;
    } on Object catch (e) {
      if (!ref.mounted || ticket != _ticket) return null;
      if (state.data == null) {
        state = Paged(error: e);
        return null;
      }
      state = Paged(data: state.data);
      return e;
    }
  }

  /// Tải trang sau và gộp vào danh sách. Không làm gì khi đã hết, đang tải, hoặc chưa có
  /// trang đầu. Lỗi nằm ở [Paged.moreError]; gọi lại để thử tiếp.
  Future<void> loadMore() async {
    if (!ref.mounted) return;
    final current = state.data;
    if (current == null ||
        !current.hasMore ||
        state.loading ||
        state.loadingMore) {
      return;
    }
    final ticket = _ticket;
    state = state._with(loadingMore: true);
    try {
      final next = await fetchPage(current.page + 1);
      if (!ref.mounted || ticket != _ticket) return;
      final merged = current.append(next);
      state = Paged(data: merged);
      onLoaded(merged);
    } on Object catch (e) {
      if (!ref.mounted || ticket != _ticket) return;
      state = state._with(loadingMore: false, moreError: e);
    }
  }

  /// Thay danh sách đang hiện mà không gọi máy chủ (ví dụ đánh dấu một dòng đã đọc).
  @protected
  void replaceData(T Function(T data) change) {
    final current = state.data;
    if (current == null) return;
    state = Paged(
      data: change(current),
      loading: state.loading,
      loadingMore: state.loadingMore,
      moreError: state.moreError,
    );
  }
}
