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
import '../../widgets/load_more.dart';
import '../../widgets/load_states.dart';
import 'more_api.dart';
import 'more_data.dart';
import 'more_providers.dart';
import 'widgets/more_widgets.dart';

/// G02 Thông báo (`GET /notifications`); I07 khi `?demo=empty`, khung xương khi `?demo=loading`.
/// Bấm một thông báo thì đánh dấu đã đọc và mở chứng từ liên quan.
/// Cuộn gần tới cuối thì tự tải trang sau.
///
/// `?id=<mã thông báo>` (mở từ push): tải thông báo đó, đánh dấu đã đọc rồi mở chứng từ.
class NotificationsScreen extends ConsumerStatefulWidget {
  const NotificationsScreen({super.key});

  @override
  ConsumerState<NotificationsScreen> createState() =>
      _NotificationsScreenState();
}

class _NotificationsScreenState extends ConsumerState<NotificationsScreen> {
  bool _started = false;

  /// Đang gọi "Đánh dấu đã đọc hết" (nút đang quay).
  bool _readingAll = false;

  NoticesNotifier get _notices => ref.read(noticesProvider.notifier);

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

  /// Kéo xuống để tải lại: lỗi thì giữ danh sách đang hiện, chỉ báo lỗi.
  Future<void> _refresh() async {
    final error = await _notices.load();
    if (error != null && mounted) showApiError(context, error);
  }

  /// Đánh dấu đã đọc rồi mở chứng từ của thông báo. Không chờ máy chủ trả lời để mở màn ngay.
  void _open(AppNotice n) {
    _notices.markRead(n);
    final route = n.route;
    if (route != null) context.go(route);
  }

  Future<void> _openFromPush(String id) async {
    try {
      final n = await fetchNotice(id);
      if (mounted) _open(n);
    } on ApiException catch (e) {
      if (mounted) showApiError(context, e);
    }
  }

  /// "Đánh dấu đã đọc hết": `POST /notifications/read-all`.
  Future<void> _readAll() async {
    if (_readingAll) return;
    setState(() => _readingAll = true);
    try {
      await _notices.readAll();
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
    final state = _isMock(demo)
        ? const Paged<NoticePage>()
        : ref.watch(noticesProvider);
    final data = state.data;

    final empty =
        demo == DemoState.empty ||
        (data != null && data.items.isEmpty && !state.loading);
    final loading = demo == DemoState.loading || (!empty && state.isFirstLoad);
    final error = state.error;
    final unread = empty || loading ? 0 : data?.unreadCount ?? 0;
    final subtitle = loading
        ? 'Đang tải thông báo'
        : unread > 0
        ? '$unread thông báo chưa đọc'
        : 'Không có thông báo chưa đọc';
    final canReadAll = !loading && error == null && unread > 0;

    final Widget body;
    if (loading) {
      body = _LoadingList(tablet: tablet);
    } else if (error != null) {
      body = LoadErrorView(error: error, onRetry: () => _notices.load());
    } else if (empty || data == null) {
      body = _EmptyBody(tablet: tablet);
    } else {
      body = LoadMoreOnScroll.paged(
        state: state,
        onLoadMore: () => _notices.loadMore(),
        child: RefreshIndicator(
          onRefresh: _refresh,
          child: _List(
            items: data.items,
            tablet: tablet,
            onTap: _open,
            // Vòng tải trang sau; tải lỗi thì hiện nút "Thử lại" chứ không tự gọi lại.
            footer: LoadMoreFooter.paged(
              state: state,
              onRetry: () => _notices.loadMore(),
              padding: const EdgeInsets.only(top: 12),
            ),
          ),
        ),
      );
    }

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
            label: 'Đánh dấu đã đọc hết',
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

/// Chữ "Đọc hết" bên phải đầu trang điện thoại.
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
            'Đọc hết',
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

/// I07: thẻ trắng kéo hết chiều cao, giữa có chuông.
class _EmptyBody extends StatelessWidget {
  const _EmptyBody({required this.tablet});
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: tablet
          ? const EdgeInsets.fromLTRB(20, 16, 20, 20)
          : const EdgeInsets.fromLTRB(16, 14, 16, 20),
      child: SizedBox.expand(
        child: AppCard(
          child: LayoutBuilder(
            builder: (context, box) => SingleChildScrollView(
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: box.maxHeight),
                child: Center(
                  child: MoreEmptyState(
                    icon: AppIcons.bell,
                    title: 'Chưa có thông báo',
                    message:
                        'Phiếu nhập hàng mới, nhắc chốt ca, nhắc nhập giá báo và các lần '
                        'đầu mối đổi giá sẽ hiện ở đây.',
                    tablet: tablet,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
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
