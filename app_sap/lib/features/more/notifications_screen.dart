import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/layout.dart';
import '../../core/paged.dart';
import '../../core/theme.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_more.dart';
import '../../widgets/load_states.dart';
import 'more_api.dart';
import 'more_data.dart';
import 'more_providers.dart';
import 'widgets/more_widgets.dart';

/// G02 Thông báo, hai thẻ Chưa xem (`GET /notifications?unread=1`) và Đã xem (`?read=1`);
/// I07 khi `?demo=empty`, khung xương khi `?demo=loading`.
/// Bấm một thông báo thì đánh dấu đã xem và mở chứng từ liên quan. Cuộn gần tới cuối thì tự tải
/// trang sau của thẻ đang xem.
///
/// `?id=<mã thông báo>` (mở từ push): tải thông báo đó, đánh dấu đã xem rồi mở chứng từ.
class NotificationsScreen extends ConsumerStatefulWidget {
  const NotificationsScreen({super.key});

  @override
  ConsumerState<NotificationsScreen> createState() =>
      _NotificationsScreenState();
}

class _NotificationsScreenState extends ConsumerState<NotificationsScreen> {
  bool _started = false;

  /// Thẻ đang xem, mở màn là thẻ Chưa xem.
  NoticeTab _tab = NoticeTab.unread;

  /// Đang gọi "Đánh dấu đã xem hết" (nút đang quay).
  bool _readingAll = false;

  NoticesNotifier _notices(NoticeTab tab) =>
      ref.read(noticesProvider(tab).notifier);

  /// Khung "đang tải" và "trống" chỉ là giao diện, không gọi API.
  static bool _isMock(DemoState demo) =>
      demo == DemoState.loading || demo == DemoState.empty;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    final uri = GoRouterState.of(context).uri;
    if (_isMock(demoStateOf(uri))) return;
    final pushId = uri.queryParameters['id'];
    if (pushId != null && pushId.isNotEmpty) _openFromPush(pushId);
  }

  /// Kéo xuống để tải lại cả hai thẻ: lỗi thì giữ danh sách đang hiện, chỉ báo lỗi.
  Future<void> _refresh() async {
    final errors = await Future.wait([
      for (final tab in NoticeTab.values) _notices(tab).load(),
    ]);
    final error = errors.nonNulls.firstOrNull;
    if (error != null && mounted) showApiError(context, error);
  }

  /// Thẻ Đã xem tải lại trang đầu sau khi có thông báo vừa thành đã xem.
  void _reloadRead() {
    if (mounted) unawaited(_notices(NoticeTab.read).load());
  }

  /// Đánh dấu đã xem rồi mở chứng từ của thông báo. Không chờ máy chủ trả lời để mở màn ngay;
  /// thông báo không có chứng từ thì ở lại màn, máy chủ ghi xong thì thẻ Đã xem có nó.
  void _open(AppNotice n) {
    final saved = _notices(NoticeTab.unread).markRead(n);
    final route = n.route;
    if (route != null) {
      context.go(route);
      return;
    }
    unawaited(saved.then((ok) => ok ? _reloadRead() : null));
  }

  Future<void> _openFromPush(String id) async {
    try {
      final n = await fetchNotice(id);
      if (mounted) _open(n);
    } on ApiException catch (e) {
      if (mounted) showApiError(context, e);
    }
  }

  /// "Đánh dấu đã xem hết": `POST /notifications/read-all`.
  Future<void> _readAll() async {
    if (_readingAll) return;
    setState(() => _readingAll = true);
    try {
      await _notices(NoticeTab.unread).readAll();
      _reloadRead();
    } on ApiException catch (e) {
      if (mounted) showApiError(context, e);
    } finally {
      if (mounted) setState(() => _readingAll = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    final tablet = isTablet(context);
    // Khung mẫu không đụng tới provider nên không có lệnh gọi nào.
    const none = Paged<NoticePage>();
    final mock = _isMock(demo);
    final unreadState = mock
        ? none
        : ref.watch(noticesProvider(NoticeTab.unread));
    final readState = mock ? none : ref.watch(noticesProvider(NoticeTab.read));
    final state = _tab == NoticeTab.unread ? unreadState : readState;
    final data = state.data;

    // Số trên hai thẻ: thẻ Chưa xem đổi ngay khi bấm đọc trên máy nên lấy số của thẻ đó trước.
    final counts = unreadState.data ?? readState.data;
    final unreadCount = demo == DemoState.empty ? 0 : counts?.unreadCount;
    final readCount = demo == DemoState.empty
        ? 0
        : unreadState.data?.readCount ?? readState.data?.readCount;

    final nothingAtAll =
        demo == DemoState.empty || (unreadCount == 0 && readCount == 0);
    final empty =
        nothingAtAll || (data != null && data.items.isEmpty && !state.loading);
    final loading = demo == DemoState.loading || (!empty && state.isFirstLoad);
    final error = state.error;
    final unread = loading ? 0 : unreadCount ?? 0;
    final subtitle = loading
        ? 'Đang tải thông báo'
        : unread > 0
        ? '$unread thông báo chưa xem'
        : 'Không có thông báo chưa xem';
    final canReadAll = !loading && unreadState.error == null && unread > 0;

    final Widget content;
    if (loading) {
      content = _LoadingList(tablet: tablet);
    } else if (error != null) {
      content = LoadErrorView(
        error: error,
        onRetry: () => _notices(_tab).load(),
      );
    } else if (nothingAtAll) {
      content = _EmptyBody(
        tablet: tablet,
        title: 'Chưa có thông báo',
        message:
            'Phiếu nhập hàng mới, nhắc chốt ca, nhắc về giá cho lái và các lần '
            'thương lái đổi giá sẽ hiện ở đây.',
        onRefresh: mock ? null : _refresh,
      );
    } else if (empty || data == null) {
      content = _tab == NoticeTab.unread
          ? _EmptyBody(
              tablet: tablet,
              icon: AppIcons.check,
              title: 'Đã xem hết thông báo',
              message:
                  'Thông báo mới sẽ hiện ở đây. Thông báo đã xem nằm ở thẻ Đã xem.',
              onRefresh: _refresh,
            )
          : _EmptyBody(
              tablet: tablet,
              title: 'Chưa có thông báo đã xem',
              message:
                  'Bấm vào một thông báo hoặc đánh dấu đã xem hết thì thông báo chuyển sang đây.',
              onRefresh: _refresh,
            );
    } else {
      void loadMore() => _notices(_tab).loadMore();
      content = LoadMoreOnScroll.paged(
        state: state,
        onLoadMore: loadMore,
        child: RefreshIndicator(
          onRefresh: _refresh,
          child: _List(
            items: data.items,
            tablet: tablet,
            onTap: _open,
            // Vòng tải trang sau; tải lỗi thì hiện nút "Thử lại" chứ không tự gọi lại.
            footer: LoadMoreFooter.paged(
              state: state,
              onRetry: loadMore,
              padding: const EdgeInsets.only(top: 12),
            ),
          ),
        ),
      );
    }

    String label(NoticeTab tab) {
      final n = tab == NoticeTab.unread ? unreadCount : readCount;
      return n == null || loading ? tab.label : '${tab.label}, $n';
    }

    final tabs = SegmentedTabs<NoticeTab>(
      options: NoticeTab.values,
      selected: _tab,
      onChanged: (v) => setState(() => _tab = v),
      labelOf: label,
    );
    final h = tablet ? 20.0 : 16.0;
    final body = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: EdgeInsets.fromLTRB(h, tablet ? 16 : 14, h, 0),
          child: tablet
              ? Align(
                  alignment: Alignment.centerLeft,
                  child: SizedBox(width: 280, child: tabs),
                )
              : tabs,
        ),
        Expanded(child: content),
      ],
    );

    return AppPage(
      tab: NavTab.notifications,
      title: 'Thông báo',
      subtitle: subtitle,
      onBack: () => goBack(context, NavTab.more.path),
      showPhoneNav: true,
      background: tablet ? AppColors.bg : AppColors.surface,
      phoneActions: [if (canReadAll) _ReadAllLink(onTap: _readAll)],
      tabletActions: [
        if (canReadAll) ...[
          AppButton(
            label: 'Đánh dấu đã xem hết',
            variant: ButtonVariant.secondary,
            height: 44,
            fontSize: 14,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            loading: _readingAll,
            onPressed: _readAll,
          ),
          const SizedBox(width: 10),
        ],
        const ShiftChip(),
        const SizedBox(width: 10),
        const StaffChip(),
      ],
      body: body,
    );
  }
}

/// Chữ "Đã xem hết" bên phải đầu trang điện thoại.
class _ReadAllLink extends StatelessWidget {
  const _ReadAllLink({required this.onTap});
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.transparent,
      borderRadius: BorderRadius.circular(AppRadius.md),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 12),
          child: Text(
            'Đã xem hết',
            style: AppText.s(
              14,
              w: AppText.semibold,
              c: AppColors.primaryText,
              lh: 20.5,
            ),
          ),
        ),
      ),
    );
  }
}

class _List extends StatelessWidget {
  const _List({
    required this.items,
    required this.tablet,
    required this.onTap,
    required this.footer,
  });
  final List<AppNotice> items;
  final bool tablet;
  final ValueChanged<AppNotice> onTap;

  /// Dòng cuối: vòng tải trang sau hoặc nút "Thử lại" (không có gì thì không chiếm chỗ).
  final Widget footer;

  @override
  Widget build(BuildContext context) {
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: tablet
          ? const EdgeInsets.fromLTRB(20, 16, 20, 20)
          : const EdgeInsets.fromLTRB(16, 14, 16, 24),
      children: [
        AppCard(
          child: Column(
            children: [
              for (var i = 0; i < items.length; i++) ...[
                if (i > 0) const HDivider(),
                tablet
                    ? _TabletRow(notice: items[i], onTap: () => onTap(items[i]))
                    : _PhoneRow(notice: items[i], onTap: () => onTap(items[i])),
              ],
            ],
          ),
        ),
        footer,
      ],
    );
  }
}

/// Ô biểu tượng: chưa đọc thì có màu theo loại, đã đọc thì xám.
IconTile _tile(AppNotice n, {required double size, required double iconSize}) {
  final (bg, fg) = n.read || n.tone == TagTone.neutral
      ? (AppColors.avatarBg, AppColors.textLabel)
      : StatusTag.colors(n.tone);
  return IconTile(n.icon, size: size, iconSize: iconSize, bg: bg, fg: fg);
}

Widget _unreadDot(double size, bool visible) => Container(
  width: size,
  height: size,
  decoration: BoxDecoration(
    color: visible ? AppColors.badge : Colors.transparent,
    shape: BoxShape.circle,
  ),
);

class _PhoneRow extends StatelessWidget {
  const _PhoneRow({required this.notice, required this.onTap});
  final AppNotice notice;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final n = notice;
    return Material(
      color: n.read ? AppColors.surface : MoreColors.unreadPhone,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(14, 13, 14, 13.5),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _tile(n, size: 40, iconSize: 22),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      n.title,
                      style: AppText.s(
                        15,
                        w: n.read ? AppText.medium : AppText.semibold,
                        lh: 21,
                      ),
                    ),
                    Text(
                      n.body,
                      style: AppText.s(13, c: AppColors.textSecondary, lh: 18),
                    ),
                    const SizedBox(height: 1.5),
                    Text(
                      dayTime(n.createdAt),
                      style: AppText.s(12, c: AppColors.textMuted, lh: 17),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: _unreadDot(9, !n.read),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _TabletRow extends StatelessWidget {
  const _TabletRow({required this.notice, required this.onTap});
  final AppNotice notice;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final n = notice;
    return Material(
      color: n.read ? AppColors.surface : MoreColors.unreadTablet,
      child: InkWell(
        onTap: onTap,
        hoverColor: AppColors.rowHover,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
          child: Row(
            children: [
              _unreadDot(10, !n.read),
              const SizedBox(width: 14),
              _tile(n, size: 44, iconSize: 20),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      n.title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.s(
                        15,
                        w: n.read ? AppText.medium : AppText.semibold,
                        lh: 21,
                      ),
                    ),
                    Text(
                      n.body,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.s(
                        13.5,
                        c: AppColors.textSecondary,
                        lh: 19,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 16),
              Text(
                dayTime(n.createdAt),
                style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// I07 và thẻ trống: thẻ trắng kéo hết chiều cao, giữa có biểu tượng. Có [onRefresh] thì kéo
/// xuống để tải lại được.
class _EmptyBody extends StatelessWidget {
  const _EmptyBody({
    required this.tablet,
    required this.title,
    required this.message,
    this.icon = AppIcons.bell,
    this.onRefresh,
  });
  final bool tablet;
  final AppIcons icon;
  final String title;
  final String message;
  final RefreshCallback? onRefresh;

  @override
  Widget build(BuildContext context) {
    final card = Padding(
      padding: tablet
          ? const EdgeInsets.fromLTRB(20, 16, 20, 20)
          : const EdgeInsets.fromLTRB(16, 14, 16, 20),
      child: SizedBox.expand(
        child: AppCard(
          child: LayoutBuilder(
            builder: (context, box) => SingleChildScrollView(
              physics: const AlwaysScrollableScrollPhysics(),
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: box.maxHeight),
                child: Center(
                  child: MoreEmptyState(
                    icon: icon,
                    title: title,
                    message: message,
                    tablet: tablet,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
    final refresh = onRefresh;
    return refresh == null
        ? card
        : RefreshIndicator(onRefresh: refresh, child: card);
  }
}

class _LoadingList extends StatelessWidget {
  const _LoadingList({required this.tablet});
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final tile = tablet ? 44.0 : 40.0;
    return ListView(
      physics: const NeverScrollableScrollPhysics(),
      padding: tablet
          ? const EdgeInsets.fromLTRB(20, 16, 20, 20)
          : const EdgeInsets.fromLTRB(16, 14, 16, 24),
      children: [
        AppCard(
          child: Column(
            children: [
              for (var i = 0; i < 5; i++) ...[
                if (i > 0) const HDivider(),
                Padding(
                  padding: tablet
                      ? const EdgeInsets.fromLTRB(44, 14, 20, 14)
                      : const EdgeInsets.fromLTRB(14, 13, 14, 13.5),
                  child: Row(
                    crossAxisAlignment: tablet
                        ? CrossAxisAlignment.center
                        : CrossAxisAlignment.start,
                    children: [
                      Skeleton(width: tile, height: tile, radius: AppRadius.lg),
                      SizedBox(width: tablet ? 14 : 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Skeleton(width: tablet ? 260 : 170, height: 14),
                            const SizedBox(height: 8),
                            FractionallySizedBox(
                              widthFactor: tablet ? 0.55 : 0.9,
                              child: const Skeleton(height: 12),
                            ),
                            if (!tablet) ...[
                              const SizedBox(height: 8),
                              const Skeleton(width: 80, height: 10),
                            ],
                          ],
                        ),
                      ),
                      if (tablet) ...[
                        const SizedBox(width: 16),
                        const Skeleton(width: 90, height: 12),
                      ],
                    ],
                  ),
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }
}
