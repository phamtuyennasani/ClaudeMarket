import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/paged.dart';
import '../../core/theme.dart';
import '../../data/offline/outbox.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_more.dart';
import '../../widgets/load_states.dart';
import '../../widgets/offline_banner.dart' show kPendingPath;
import 'receive_api.dart';
import 'receive_data.dart';
import 'widgets/receive_widgets.dart';

/// C01 Phiếu nhập hàng của vựa. Kèm I04 (`?demo=empty`) và khung đang tải (`?demo=loading`).
///
/// Thẻ "Cần làm" và "Đã xong" lấy từ [receiptsProvider] (`GET /receipts?tab=todo|done`), số đếm
/// theo `counts`. Cuộn gần tới cuối thì tự tải trang sau của thẻ đang xem.
class ReceiptsScreen extends ConsumerStatefulWidget {
  const ReceiptsScreen({super.key});

  @override
  ConsumerState<ReceiptsScreen> createState() => _ReceiptsScreenState();
}

class _ReceiptsScreenState extends ConsumerState<ReceiptsScreen> {
  ReceiptTab _tab = ReceiptTab.todo;

  /// Hai chế độ xem thử (`?demo=empty`, `?demo=loading`) không gọi máy chủ.
  bool get _live {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    return demo != DemoState.empty && demo != DemoState.loading;
  }

  /// Tải lại trang đầu của cả hai thẻ (kéo xuống, hoặc bấm Thử lại).
  Future<void> _reload() async {
    if (!_live) return;
    final errors = await Future.wait([
      for (final tab in ReceiptTab.values)
        ref.read(receiptsProvider(tab).notifier).load(),
    ]);
    if (!mounted) return;
    // Đang có danh sách mà tải lại lỗi: giữ danh sách, báo bằng thông báo nhanh.
    final error = errors.nonNulls.firstOrNull;
    if (error != null) showApiError(context, error);
  }

  @override
  Widget build(BuildContext context) {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    final tablet = isTablet(context);
    final stall = ref.watch(sessionProvider.select((s) => s.stallName));
    final h = tablet ? 20.0 : 16.0;
    final padding = EdgeInsets.fromLTRB(h, 0, h, 20);

    final live = _live;
    const none = Paged<ReceiptList>();
    final todoState = live
        ? ref.watch(receiptsProvider(ReceiptTab.todo))
        : none;
    final doneState = live
        ? ref.watch(receiptsProvider(ReceiptTab.done))
        : none;
    final current = _tab == ReceiptTab.todo ? todoState : doneState;
    final error = todoState.error ?? doneState.error;

    final todo = todoState.data?.receipts ?? const <Receipt>[];
    final done = doneState.data?.receipts ?? const <Receipt>[];
    final todoCount = demo == DemoState.empty ? 0 : todoState.data?.todoCount;
    final doneCount = demo == DemoState.empty ? 0 : doneState.data?.doneCount;
    final cachedAt = todoState.data?.cachedAt;

    Widget content;
    if (live && error != null) {
      content = LoadErrorView(error: error, onRetry: _reload);
    } else if (demo == DemoState.loading ||
        (live && (todoState.data == null || doneState.data == null))) {
      content = ListView(
        padding: padding,
        children: [
          for (var i = 0; i < 4; i++) ...[
            if (i > 0) SizedBox(height: tablet ? 14 : 12),
            SkeletonListCard(lines: i == 0 ? 3 : 2),
          ],
        ],
      );
    } else if (_tab == ReceiptTab.todo && todo.isEmpty) {
      content = _refreshableEmpty(
        padding,
        cachedAt != null
            ? EmptyCardState(
                icon: AppIcons.wifiOff,
                title: 'Không có phiếu chờ nhận trên máy',
                message:
                    'Mất mạng: theo bản giữ trên máy lúc ${time(cachedAt)} ${dayMonth(cachedAt)}. '
                    'Phiếu cần về giá cho lái và phiếu mới của thương lái hiện lại khi có mạng.',
              )
            : const EmptyCardState(
                icon: AppIcons.check,
                title: 'Không có phiếu nào cần làm',
                message:
                    'Vựa đã nhận hết hàng và nhập đủ giá cho lái. Phiếu mới của thương lái sẽ hiện ở đây, kèm thông báo.',
              ),
      );
    } else if (_tab == ReceiptTab.done && done.isEmpty && cachedAt != null) {
      content = _refreshableEmpty(
        padding,
        const EmptyCardState(
          icon: AppIcons.wifiOff,
          title: 'Chưa xem được phiếu đã xong',
          message: 'Mất mạng: phiếu đã xong hiện lại khi có mạng.',
        ),
      );
    } else if (_tab == ReceiptTab.done && done.isEmpty) {
      content = _refreshableEmpty(
        padding,
        const EmptyCardState(
          icon: AppIcons.truck,
          title: 'Chưa có phiếu đã xong',
          message: 'Phiếu nhận đủ hàng và đủ giá cho lái sẽ chuyển sang đây.',
        ),
      );
    } else {
      final gap = SizedBox(height: tablet ? 14 : 12);
      final items = _tab == ReceiptTab.todo ? todo : done;
      final hasMore = current.data?.hasMore ?? false;
      // "Đã xong gần đây" nằm sau phiếu cần làm cuối cùng: chờ tải hết các trang mới hiện.
      final recent = _tab == ReceiptTab.todo && !hasMore
          ? done.take(2).toList()
          : const <Receipt>[];
      void loadMore() => ref.read(receiptsProvider(_tab).notifier).loadMore();
      content = LoadMoreOnScroll.paged(
        state: current,
        onLoadMore: loadMore,
        child: RefreshIndicator(
          onRefresh: _reload,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: padding,
            children: [
              if (cachedAt != null) ...[
                Callout(
                  'Mất mạng: phiếu chờ nhận theo bản giữ trên máy lúc ${time(cachedAt)} ${dayMonth(cachedAt)}. '
                  'Vẫn nhận hàng được, có mạng app tự gửi. Về giá cho lái cần có mạng.',
                  tone: CalloutTone.warn,
                ),
                gap,
              ],
              for (var i = 0; i < items.length; i++) ...[
                if (i > 0) gap,
                _ReceiptCard(receipt: items[i]),
              ],
              LoadMoreFooter.paged(state: current, onRetry: loadMore),
              if (recent.isNotEmpty) ...[
                SizedBox(height: tablet ? 17.5 : 15),
                Padding(
                  padding: const EdgeInsets.only(left: 2),
                  child: Text(
                    'Đã xong gần đây',
                    style: AppText.s(
                      13.5,
                      w: AppText.semibold,
                      c: AppColors.textSecondary,
                      lh: 19.5,
                    ),
                  ),
                ),
                SizedBox(height: tablet ? 15 : 13),
                for (var i = 0; i < recent.length; i++) ...[
                  if (i > 0) gap,
                  _ReceiptCard(receipt: recent[i]),
                ],
              ],
            ],
          ),
        ),
      );
    }

    String label(ReceiptTab tab) {
      final n = tab == ReceiptTab.todo ? todoCount : doneCount;
      final name = tab == ReceiptTab.todo ? 'Cần làm' : 'Đã xong';
      return n == null ? name : '$name, $n';
    }

    final tabs = SegmentedTabs<ReceiptTab>(
      options: ReceiptTab.values,
      selected: _tab,
      onChanged: (v) => setState(() => _tab = v),
      labelOf: label,
    );

    return AppPage(
      tab: NavTab.receive,
      title: 'Nhận hàng',
      subtitle: tablet
          ? 'Phiếu nhập hàng thương lái gửi cho $stall'
          : 'Phiếu thương lái gửi cho $stall',
      background: tablet ? AppColors.bg : AppColors.surface,
      phoneActions: [
        IconSquareButton(
          icon: AppIcons.bell,
          badge: ref.watch(
            sessionProvider.select((s) => s.unreadNotifications),
          ),
          tooltip: 'Thông báo',
          onPressed: () => context.go('/thong-bao'),
        ),
      ],
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: EdgeInsets.fromLTRB(h, tablet ? 16 : 14, h, 0),
            child: tablet
                ? Align(
                    alignment: Alignment.centerLeft,
                    child: SizedBox(width: 224, child: tabs),
                  )
                : tabs,
          ),
          SizedBox(height: tablet ? 14 : 12),
          Expanded(child: content),
        ],
      ),
    );
  }

  /// Trạng thái trống vẫn kéo xuống để tải lại được (xem thử thì không tải).
  Widget _refreshableEmpty(EdgeInsets padding, Widget child) => LayoutBuilder(
    builder: (context, c) => RefreshIndicator(
      onRefresh: _reload,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: padding,
        children: [
          SizedBox(
            height: (c.maxHeight - padding.vertical).clamp(0, double.infinity),
            child: child,
          ),
        ],
      ),
    ),
  );
}

/// Thẻ một phiếu nhập: điện thoại xếp dọc (nút dưới), tablet một hàng (nút phải).
/// Mỗi phiếu dẫn tới màn theo `app_state`: chờ nhận thì kiểm hàng, cần giá cho lái thì C04, xong thì xem lại.
class _ReceiptCard extends ConsumerWidget {
  const _ReceiptCard({required this.receipt});
  final Receipt receipt;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final r = receipt;
    // Lần nhận phiếu này còn nằm trên máy (nhận lúc mất mạng).
    final op = ref.watch(
      outboxProvider.select(
        (ops) => ops.where((o) => o.isOpen && o.receiptId == r.id).firstOrNull,
      ),
    );
    final failed = op?.status == OutboxStatus.failed;
    final (tone, label) = switch (r.state) {
      _ when op != null =>
        failed
            ? (TagTone.orange, 'Nhận trên máy, cần xem lại')
            : (TagTone.teal, 'Đã nhận, chờ gửi'),
      ReceiptState.needsReceive => (TagTone.blue, 'Chờ nhận hàng'),
      ReceiptState.needsBaoPrice => (TagTone.orange, 'Cần về giá cho lái'),
      ReceiptState.cancelled => (TagTone.neutral, 'Đã hủy'),
      ReceiptState.done =>
        r.isCompleted
            ? (TagTone.success, 'Hoàn tất')
            : (TagTone.teal, 'Đủ giá cho lái'),
    };
    final (bg, fg) = StatusTag.colors(tone);
    final tag = StatusTag(label, tone: tone, dot: true);
    final done = r.state == ReceiptState.done;

    void open() => context.push('/nhan-hang/${r.id}');
    void openBao() => context.push('/nhan-hang/${r.id}/gia-bao');

    final Widget? button = switch (r.state) {
      _ when op != null && !failed => AppButton(
        label: 'Xem chờ gửi',
        variant: ButtonVariant.secondary,
        onPressed: () => context.push(kPendingPath),
      ),
      _ when op != null => AppButton(
        label: 'Kiểm lại',
        icon: AppIcons.check,
        onPressed: open,
      ),
      ReceiptState.needsReceive => AppButton(
        label: 'Nhận hàng',
        icon: AppIcons.check,
        onPressed: open,
      ),
      ReceiptState.needsBaoPrice => AppButton(
        label: 'Về giá cho lái',
        icon: AppIcons.edit,
        variant: ButtonVariant.secondary,
        onPressed: openBao,
      ),
      _ => null,
    };

    final summary = receiptSummaryLine(
      r,
      shiftDate: ref.watch(sessionProvider.select((s) => s.shiftDate)),
    );
    final detail = receiptDetailLine(r);
    final detailColor =
        r.baoPriceOverdue && r.state == ReceiptState.needsBaoPrice
        ? AppColors.danger
        : AppColors.textSecondary;

    if (isTablet(context)) {
      return AppCard(
        onTap: done ? open : null,
        padding: const EdgeInsets.fromLTRB(18, 16, 18, 18),
        child: Row(
          children: [
            IconTile(AppIcons.truck, size: 48, iconSize: 24, bg: bg, fg: fg),
            const SizedBox(width: 16),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Text(
                        r.code,
                        style: AppText.s(16.5, w: AppText.semibold, lh: 22.5),
                      ),
                      const SizedBox(width: 12),
                      Flexible(child: tag),
                    ],
                  ),
                  Text(
                    summary,
                    style: AppText.s(15, c: AppColors.textLabel, lh: 20.5),
                  ),
                  Text(detail, style: AppText.s(13, c: detailColor, lh: 17.5)),
                ],
              ),
            ),
            const SizedBox(width: 16),
            button ??
                AppButton(
                  label: 'Xem',
                  variant: ButtonVariant.secondary,
                  onPressed: open,
                ),
          ],
        ),
      );
    }

    return AppCard(
      onTap: done ? open : null,
      padding: EdgeInsets.fromLTRB(14, 14.5, 14, done ? 14 : 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              IconTile(AppIcons.truck, size: 44, iconSize: 22, bg: bg, fg: fg),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      r.code,
                      style: AppText.s(16, w: AppText.semibold, lh: 21.5),
                    ),
                    const SizedBox(height: 0.5),
                    tag,
                  ],
                ),
              ),
              if (done)
                AppIcon(
                  AppIcons.right,
                  size: 18,
                  color: AppColors.textSecondary,
                ),
            ],
          ),
          const SizedBox(height: 7.5),
          Text(summary, style: AppText.s(14, c: AppColors.textLabel, lh: 20.5)),
          const SizedBox(height: 8),
          Text(detail, style: AppText.s(12.5, c: detailColor, lh: 18)),
          if (button != null) ...[const SizedBox(height: 8.5), button],
        ],
      ),
    );
  }
}
