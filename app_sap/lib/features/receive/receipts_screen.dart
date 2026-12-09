import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import 'receive_api.dart';
import 'receive_data.dart';
import 'widgets/receive_widgets.dart';

/// C01 Phiếu nhập hàng của sạp. Kèm I04 (`?demo=empty`) và khung đang tải (`?demo=loading`).
///
/// Thẻ "Cần làm" và "Đã xong" lấy từ `GET /receipts?tab=todo|done`, số đếm theo `counts`.
class ReceiptsScreen extends StatefulWidget {
  const ReceiptsScreen({super.key});

  @override
  State<ReceiptsScreen> createState() => _ReceiptsScreenState();
}

class _ReceiptsScreenState extends State<ReceiptsScreen> {
  int _tab = 0; // 0: Cần làm, 1: Đã xong

  ReceiptList? _todo;
  ReceiptList? _done;
  Object? _error;
  bool _loadingMore = false;

  @override
  void initState() {
    super.initState();
    receiptsRevision.addListener(_load);
    _load();
  }

  @override
  void dispose() {
    receiptsRevision.removeListener(_load);
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final res = await Future.wait([
        fetchReceipts('todo'),
        fetchReceipts('done'),
      ]);
      if (!mounted) return;
      setState(() {
        _todo = res[0];
        _done = res[1];
        _error = null;
      });
      AppSession.instance.setBadges(receiptsTodo: res[0].todoCount);
    } catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  Future<void> _loadMore() async {
    final current = _tab == 0 ? _todo : _done;
    if (current == null || !current.hasMore || _loadingMore) return;
    setState(() => _loadingMore = true);
    try {
      final next = await fetchReceipts(
        _tab == 0 ? 'todo' : 'done',
        page: current.page + 1,
      );
      if (!mounted) return;
      setState(() {
        if (_tab == 0) {
          _todo = current.append(next);
        } else {
          _done = current.append(next);
        }
      });
    } catch (e) {
      if (mounted) showApiError(context, e);
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    final tablet = isTablet(context);
    final stall = AppSession.instance.stallName;
    final h = tablet ? 20.0 : 16.0;
    final padding = EdgeInsets.fromLTRB(h, 0, h, 20);

    final loading =
        demo == DemoState.loading ||
        (demo != DemoState.empty && _todo == null && _error == null);
    final todo = demo == DemoState.empty
        ? const <Receipt>[]
        : _todo?.receipts ?? const <Receipt>[];
    final done = demo == DemoState.empty
        ? const <Receipt>[]
        : _done?.receipts ?? const <Receipt>[];
    final todoCount = demo == DemoState.empty ? 0 : _todo?.todoCount;
    final doneCount = demo == DemoState.empty ? 0 : _done?.doneCount;

    Widget content;
    if (loading) {
      content = ListView(
        padding: padding,
        children: [
          for (var i = 0; i < 4; i++) ...[
            if (i > 0) SizedBox(height: tablet ? 14 : 12),
            SkeletonListCard(lines: i == 0 ? 3 : 2),
          ],
        ],
      );
    } else if (_error != null && demo != DemoState.empty) {
      content = LoadErrorView(
        error: _error!,
        onRetry: () {
          setState(() => _error = null);
          _load();
        },
      );
    } else if (_tab == 0 && todo.isEmpty) {
      content = _refreshableEmpty(
        padding,
        const EmptyCardState(
          icon: AppIcons.check,
          title: 'Không có phiếu nào cần làm',
          message:
              'Sạp đã nhận hết hàng và nhập đủ giá báo. Phiếu mới của đầu mối sẽ hiện ở đây, kèm thông báo.',
        ),
      );
    } else if (_tab == 1 && done.isEmpty) {
      content = _refreshableEmpty(
        padding,
        const EmptyCardState(
          icon: AppIcons.truck,
          title: 'Chưa có phiếu đã xong',
          message: 'Phiếu nhận đủ hàng và đủ giá báo sẽ chuyển sang đây.',
        ),
      );
    } else {
      final gap = SizedBox(height: tablet ? 14 : 12);
      final items = _tab == 0 ? todo : done;
      final recent = _tab == 0 ? done.take(2).toList() : const <Receipt>[];
      final hasMore = (_tab == 0 ? _todo : _done)?.hasMore ?? false;
      content = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: padding,
          children: [
            for (var i = 0; i < items.length; i++) ...[
              if (i > 0) gap,
              _ReceiptCard(receipt: items[i]),
            ],
            if (hasMore) ...[
              gap,
              Center(
                child: AppButton(
                  label: 'Xem thêm phiếu',
                  variant: ButtonVariant.secondary,
                  loading: _loadingMore,
                  onPressed: _loadMore,
                ),
              ),
            ],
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
      );
    }

    String label(int tab) {
      final n = tab == 0 ? todoCount : doneCount;
      final name = tab == 0 ? 'Cần làm' : 'Đã xong';
      return n == null ? name : '$name, $n';
    }

    final tabs = SegmentedTabs<int>(
      options: const [0, 1],
      selected: _tab,
      onChanged: (v) => setState(() => _tab = v),
      labelOf: label,
    );

    return AppPage(
      tab: NavTab.receive,
      title: 'Nhận hàng',
      subtitle: tablet
          ? 'Phiếu nhập hàng đầu mối gửi cho $stall'
          : 'Phiếu đầu mối gửi cho $stall',
      background: tablet ? AppColors.bg : Colors.white,
      phoneActions: [
        IconSquareButton(
          icon: AppIcons.bell,
          badge: AppSession.instance.unreadNotifications,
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

  /// Trạng thái trống vẫn kéo xuống để tải lại được.
  Widget _refreshableEmpty(EdgeInsets padding, Widget child) => LayoutBuilder(
    builder: (context, c) => RefreshIndicator(
      onRefresh: _load,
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
/// Mỗi phiếu dẫn tới màn theo `app_state`: chờ nhận thì kiểm hàng, cần giá báo thì C04, xong thì xem lại.
class _ReceiptCard extends StatelessWidget {
  const _ReceiptCard({required this.receipt});
  final Receipt receipt;

  @override
  Widget build(BuildContext context) {
    final r = receipt;
    final (tone, label) = switch (r.state) {
      ReceiptState.needsReceive => (TagTone.blue, 'Chờ nhận hàng'),
      ReceiptState.needsBaoPrice => (TagTone.orange, 'Cần nhập giá báo'),
      ReceiptState.cancelled => (TagTone.neutral, 'Đã hủy'),
      ReceiptState.done =>
        r.isCompleted
            ? (TagTone.success, 'Hoàn tất')
            : (TagTone.teal, 'Đủ giá báo'),
    };
    final (bg, fg) = StatusTag.colors(tone);
    final tag = StatusTag(label, tone: tone, dot: true);
    final done = r.state == ReceiptState.done;

    void open() => context.push('/nhan-hang/${r.id}');
    void openBao() => context.push('/nhan-hang/${r.id}/gia-bao');

    final Widget? button = switch (r.state) {
      ReceiptState.needsReceive => AppButton(
        label: 'Nhận hàng',
        icon: AppIcons.check,
        onPressed: open,
      ),
      ReceiptState.needsBaoPrice => AppButton(
        label: 'Nhập giá báo',
        icon: AppIcons.edit,
        variant: ButtonVariant.secondary,
        onPressed: openBao,
      ),
      _ => null,
    };

    final summary = receiptSummaryLine(r);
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
                const AppIcon(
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
