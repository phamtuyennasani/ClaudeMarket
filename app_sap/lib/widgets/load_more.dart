import 'dart:async';

import 'package:flutter/material.dart';

import '../core/paged.dart';
import '../core/theme.dart';
import 'buttons.dart';
import 'load_states.dart';

/// Tự gọi [onLoadMore] khi người dùng cuộn tới gần cuối danh sách (còn dưới [threshold] điểm),
/// và cả khi các trang đã tải chưa đủ cao để cuộn. Bọc ngay ngoài khung cuộn dọc của danh sách.
///
/// [enabled]: danh sách còn trang sau và không đang tải. Lớp giữ dữ liệu ([PagedLoader.loadMore])
/// tự bỏ qua lần gọi thừa, nên gọi dư không sao.
class LoadMoreOnScroll extends StatelessWidget {
  const LoadMoreOnScroll({
    super.key,
    required this.enabled,
    required this.onLoadMore,
    required this.child,
    this.threshold = 400,
  });

  /// Theo trạng thái của một danh sách [Paged]: còn trang sau, không đang tải, và lần tải
  /// trước không lỗi (lỗi thì chờ người dùng bấm "Thử lại" ở [LoadMoreFooter]).
  LoadMoreOnScroll.paged({
    super.key,
    required Paged<PagedData<Object?>> state,
    required this.onLoadMore,
    required this.child,
    this.threshold = 400,
  }) : enabled =
           (state.data?.hasMore ?? false) &&
           !state.loading &&
           !state.loadingMore &&
           state.moreError == null;

  final bool enabled;
  final VoidCallback onLoadMore;
  final Widget child;
  final double threshold;

  bool _check(ScrollMetrics metrics, int depth) {
    // Chỉ xét khung cuộn dọc nằm ngay bên trong (không tính ô nhập, bảng cuộn ngang lồng trong).
    if (enabled &&
        depth == 0 &&
        metrics.axis == Axis.vertical &&
        metrics.extentAfter < threshold) {
      // Báo cuộn có thể tới giữa lúc dựng khung: đợi xong mới đổi dữ liệu.
      scheduleMicrotask(onLoadMore);
    }
    return false;
  }

  @override
  Widget build(BuildContext context) {
    // Luôn bọc cùng một kiểu, kể cả khi [enabled] là false: đổi cây widget ở đây sẽ dựng lại
    // khung cuộn bên trong và làm danh sách nhảy về đầu.
    return NotificationListener<ScrollMetricsNotification>(
      onNotification: (n) => _check(n.metrics, n.depth),
      child: NotificationListener<ScrollNotification>(
        onNotification: (n) => _check(n.metrics, n.depth),
        child: child,
      ),
    );
  }
}

/// Dòng cuối của danh sách tải theo trang: vòng xoay khi đang tải trang sau; lần tải lỗi thì
/// hiện câu lỗi và nút "Thử lại". Không có gì để hiện thì không chiếm chỗ.
class LoadMoreFooter extends StatelessWidget {
  const LoadMoreFooter({
    super.key,
    required this.loading,
    required this.error,
    required this.onRetry,
    this.padding = const EdgeInsets.only(top: 14),
  });

  /// Theo trạng thái của một danh sách [Paged].
  LoadMoreFooter.paged({
    super.key,
    required Paged<Object?> state,
    required this.onRetry,
    this.padding = const EdgeInsets.only(top: 14),
  }) : loading = state.loadingMore,
       error = state.moreError;

  final bool loading;
  final Object? error;
  final VoidCallback onRetry;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    final error = this.error;
    if (loading) {
      return Padding(
        padding: padding,
        child: const Center(child: AppSpinner()),
      );
    }
    if (error == null) return const SizedBox.shrink();
    return Padding(
      padding: padding,
      child: Column(
        children: [
          Text(
            errorText(error),
            textAlign: TextAlign.center,
            style: AppText.s(13.5, c: AppColors.textSecondary, lh: 19.5),
          ),
          const SizedBox(height: 8),
          AppButton(
            label: 'Thử lại',
            variant: ButtonVariant.secondary,
            height: 40,
            fontSize: 14,
            onPressed: onRetry,
          ),
        ],
      ),
    );
  }
}
