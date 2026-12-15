import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/paged.dart';
import '../../core/theme.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/customer_avatar.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_more.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'add_customer_sheet.dart';
import 'collect_debt_sheet.dart';
import 'customers_api.dart';
import 'customers_data.dart';
import 'widgets/customer_widgets.dart';

/// E01 Khách sỉ và công nợ (và I06 chưa có khách, khung tải), theo `GET /customers`.
///
/// - Điện thoại: ô tìm, "Đang nợ | Tất cả", thẻ danh sách bấm vào mở sổ nợ.
/// - Tablet: ô tìm cạnh bộ chọn, bảng có nút "Sổ nợ" và "Thu nợ".
///
/// Danh sách tải theo trang: cuộn gần tới cuối thì tự tải trang sau.
///
/// Tìm theo tên không dấu hoặc số điện thoại: danh sách đã tải hết thì lọc tại chỗ,
/// chưa hết (nhiều trang) thì gọi `q` sau khi người dùng ngừng gõ 300 ms.
///
/// [openAdd]: mở sẵn hộp "Thêm khách sỉ" (đường dẫn `/khach/them`, khung E05).
class CustomerListScreen extends ConsumerStatefulWidget {
  const CustomerListScreen({super.key, this.openAdd = false});
  final bool openAdd;

  @override
  ConsumerState<CustomerListScreen> createState() => _CustomerListScreenState();
}

class _CustomerListScreenState extends ConsumerState<CustomerListScreen> {
  final _search = TextEditingController();
  String _query = '';

  /// Từ tìm lúc người dùng đã ngừng gõ 300 ms: tới lúc đó mới hỏi máy chủ.
  String _settledQuery = '';
  Timer? _debounce;
  DemoState _demo = DemoState.normal;
  bool _started = false;

  /// Đã đổi "Đang nợ | Tất cả" ít nhất một lần: giữ cả hai danh sách, để đổi qua lại
  /// không phải tải từ đầu.
  bool _bothFilters = false;

  /// Danh sách đang cuộn (đặt trong `build`): danh sách của bộ lọc, hoặc kết quả tìm trên
  /// máy chủ. `null` khi đang lọc tại chỗ hoặc chưa có gì để tải thêm.
  CustomerQuery? _paging;

  @override
  void initState() {
    super.initState();
    if (widget.openAdd) {
      WidgetsBinding.instance.addPostFrameCallback((_) async {
        if (!mounted) return;
        final openedAt = currentPath(context);
        await _add();
        if (mounted && currentPath(context) == openedAt) context.go('/khach');
      });
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _demo = demoStateOf(GoRouterState.of(context).uri);
    // `?demo=no-result`: điền sẵn một từ tìm không có khách nào (gõ không dấu).
    if (_demo == DemoState.noResult) {
      _search.text = 'bun rieu';
      _query = _settledQuery = _search.text;
    }
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  /// `?demo=loading`, `?demo=empty`: ép khung Figma, không gọi API (không đọc provider danh sách).
  bool get _live => _demo != DemoState.loading && _demo != DemoState.empty;

  /// Tải lại trang đầu của các danh sách [lists], giữ dữ liệu đang hiện; lỗi thì báo nổi.
  Future<void> _reload(Iterable<CustomerQuery> lists) async {
    final errors = await Future.wait([
      for (final list in lists)
        ref.read(customerListProvider(list).notifier).load(),
    ]);
    final error = errors.nonNulls.firstOrNull;
    if (error != null && mounted) showApiError(context, error);
  }

  /// Kéo xuống: tải lại danh sách của bộ lọc và kết quả tìm đang hiện.
  Future<void> _refresh() {
    final showAll = ref.read(customerShowAllProvider);
    return _reload({(showAll: showAll, query: ''), ?_paging});
  }

  /// Đổi "Đang nợ | Tất cả": danh sách đã mở trước đó thì tải lại, vẫn giữ dữ liệu đang hiện.
  /// Danh sách chưa mở thì provider tự tải lần đầu khi `build` đọc tới.
  void _onFilterChanged(bool? previous, bool showAll) {
    final opened = _bothFilters;
    _bothFilters = true;
    if (opened && _live) _reload([(showAll: showAll, query: '')]);
  }

  void _setShowAll(bool value) =>
      ref.read(customerShowAllProvider.notifier).set(value);

  /// Danh sách chưa tải hết thì tìm trên máy chủ, chờ người dùng ngừng gõ.
  void _onQuery(String value) {
    setState(() => _query = value);
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 300), () {
      if (mounted) setState(() => _settledQuery = _query);
    });
  }

  void _clearSearch() {
    _search.clear();
    _onQuery('');
  }

  /// Cuộn gần tới cuối (hoặc bấm "Thử lại" ở cuối danh sách): tải trang sau.
  void _loadMore() {
    final list = _paging;
    if (!mounted || list == null) return;
    ref.read(customerListProvider(list).notifier).loadMore();
  }

  Future<void> _add() async {
    final showAll = ref.read(customerShowAllProvider.notifier);
    final added = await showAddCustomer(context);
    if (added == null || !mounted) return;
    _clearSearch();
    showAll.set(true);
    showToast(
      context,
      added.isLocal
          ? 'Mất mạng: đã ghi khách ${added.name} trên máy, có mạng app tự gửi. Bán nợ cho khách này vẫn được.'
          : 'Đã thêm khách ${added.name}',
    );
  }

  void _open(WholesaleCustomer c) => context.go('/khach/${c.id}');

  Future<void> _collect(WholesaleCustomer c) async {
    final result = await showCollectDebt(context, c);
    if (result != null && mounted) {
      showToast(context, result.toast(done: 'Đã thu nợ ${c.name}'));
    }
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final demo = _demo;
    final live = _live;
    final showAll = ref.watch(customerShowAllProvider);
    final today = ref.watch(sessionProvider.select((s) => s.serverTime));
    final unread = ref.watch(
      sessionProvider.select((s) => s.unreadNotifications),
    );
    ref.listen(customerShowAllProvider, _onFilterChanged);
    // Tải lại ngầm sau một lệnh ghi bị lỗi: danh sách cũ vẫn hiện, báo bằng thanh thông báo.
    ref.listen(customerReloadErrorProvider, (_, error) {
      if (error != null) showApiError(context, error);
    });

    // Danh sách không tìm của bộ lọc đang chọn, và của bộ lọc kia nếu đã mở.
    final listQuery = (showAll: showAll, query: '');
    final current = live ? ref.watch(customerListProvider(listQuery)) : null;
    final other = live && _bothFilters
        ? ref.watch(customerListProvider((showAll: !showAll, query: '')))
        : null;
    final base = current?.data;
    final summary = base ?? other?.data;
    final loading =
        demo == DemoState.loading || (current != null && current.isFirstLoad);
    final noCustomers =
        demo == DemoState.empty ||
        (base != null && base.allCount == 0 && base.customers.isEmpty);
    final q = _query.trim();

    // Kết quả tìm trên máy chủ, khi danh sách của bộ lọc còn trang chưa tải và người dùng
    // đã ngừng gõ. Trong lúc chờ (hoặc khi tìm lỗi) thì lọc tạm trên các trang đã tải.
    final searchQuery =
        q.isNotEmpty &&
            base != null &&
            !base.complete &&
            _settledQuery.trim() == q
        ? (showAll: showAll, query: q)
        : null;
    final search = searchQuery == null
        ? null
        : ref.watch(customerListProvider(searchQuery));
    if (searchQuery != null) {
      ref.listen(customerListProvider(searchQuery), (previous, next) {
        final error = next.error;
        if (error != null && !identical(error, previous?.error)) {
          showApiError(context, error);
        }
      });
    }
    final found = search?.data;
    final shown = base == null
        ? const <WholesaleCustomer>[]
        : found != null
        ? found.customers
        : q.isEmpty
        ? base.customers
        : base.customers.where((c) => c.matches(q)).toList();

    // Danh sách tải thêm trang khi cuộn tới cuối: của bộ lọc, hoặc kết quả tìm trên máy chủ.
    _paging = q.isEmpty ? (live ? listQuery : null) : searchQuery;
    final paging =
        (q.isEmpty ? current : search) ?? const Paged<CustomerList>();

    final subtitle = noCustomers
        ? 'Chưa có khách sỉ'
        : summary != null
        ? '${summary.owingCount} khách đang nợ, tổng ${money(summary.totalDebt)}'
        : loading
        ? 'Đang tải danh sách khách'
        : 'Khách sỉ của vựa';

    final searchField = SearchField(
      hint: 'Tìm tên hoặc số điện thoại',
      controller: _search,
      onChanged: _onQuery,
    );
    final filter = SegmentedTabs<bool>(
      options: const [false, true],
      selected: showAll,
      onChanged: _setShowAll,
      labelOf: (isAll) {
        final label = isAll ? 'Tất cả' : 'Đang nợ';
        final count = demo == DemoState.empty
            ? 0
            : isAll
            ? summary?.allCount
            : summary?.owingCount;
        return count == null ? label : '$label, $count';
      },
    );
    final footer = LoadMoreFooter.paged(state: paging, onRetry: _loadMore);

    final Widget content;
    if (loading) {
      content = tablet ? const _TabletSkeleton() : const _PhoneSkeleton();
    } else if (base == null && current?.error != null) {
      content = _EmptyCard(
        tablet: tablet,
        child: LoadErrorView(
          error: current!.error!,
          onRetry: () => _reload([listQuery]),
        ),
      );
    } else if (noCustomers) {
      content = _EmptyCard(
        tablet: tablet,
        child: CustomerEmptyState(
          tablet: tablet,
          icon: AppIcons.users,
          title: 'Vựa chưa có khách sỉ',
          message:
              'Khách sỉ là khách được mua nợ. Thêm khách ở đây, '
              'hoặc thêm ngay lúc chọn khách khi bán hàng.',
          action: AppButton(
            label: 'Thêm khách sỉ',
            icon: AppIcons.plus,
            onPressed: _add,
          ),
        ),
      );
    } else if (shown.isEmpty) {
      final searching = q.isNotEmpty;
      content = _EmptyCard(
        tablet: tablet,
        child: CustomerEmptyState(
          tablet: tablet,
          icon: searching ? AppIcons.search : AppIcons.check,
          title: searching ? 'Không tìm thấy khách' : 'Không có khách đang nợ',
          message: searching
              ? 'Không có khách nào khớp “$q”. Thử gõ tên khác hoặc số điện thoại.'
              : 'Mọi khách sỉ đã trả hết nợ.',
          action: searching
              ? AppButton(
                  label: 'Xóa tìm kiếm',
                  variant: ButtonVariant.secondary,
                  onPressed: _clearSearch,
                )
              : AppButton(
                  label: 'Xem tất cả khách',
                  variant: ButtonVariant.secondary,
                  onPressed: () => _setShowAll(true),
                ),
        ),
      );
    } else {
      content = LoadMoreOnScroll.paged(
        state: paging,
        onLoadMore: _loadMore,
        child: RefreshIndicator(
          onRefresh: _refresh,
          child: tablet
              ? _tabletTable(shown, footer: footer, today: today)
              : _phoneList(shown, footer: footer, today: today),
        ),
      );
    }

    return AppPage(
      tab: NavTab.customers,
      title: 'Khách sỉ và công nợ',
      subtitle: subtitle,
      background: tablet ? AppColors.bg : AppColors.surface,
      phoneActions: [
        IconSquareButton(
          icon: AppIcons.plus,
          tooltip: 'Thêm khách sỉ',
          onPressed: _add,
        ),
        IconSquareButton(
          icon: AppIcons.bell,
          tooltip: 'Thông báo',
          badge: unread,
          onPressed: () => context.go(NavTab.notifications.path),
        ),
      ],
      tabletActions: [
        CompactButton(
          label: 'Thêm khách sỉ',
          tone: CompactTone.primary,
          icon: AppIcons.plus,
          height: 44,
          onPressed: _add,
        ),
        const SizedBox(width: 10),
        const ShiftChip(),
        const SizedBox(width: 10),
        const StaffChip(),
      ],
      body: tablet
          ? Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 0),
              child: Column(
                children: [
                  Row(
                    children: [
                      Expanded(child: searchField),
                      const SizedBox(width: 10),
                      SizedBox(width: 220, child: filter),
                    ],
                  ),
                  const SizedBox(height: 14),
                  Expanded(child: content),
                ],
              ),
            )
          : Column(
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 14, 16, 0),
                  child: searchField,
                ),
                const SizedBox(height: 12),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: filter,
                ),
                const SizedBox(height: 12),
                Expanded(child: content),
              ],
            ),
    );
  }

  // ---------------------------------------------------------------- điện thoại

  /// [footer]: vòng tải trang sau, hoặc nút "Thử lại" khi tải trang sau bị lỗi.
  Widget _phoneList(
    List<WholesaleCustomer> list, {
    required Widget footer,
    required DateTime? today,
  }) {
    return SingleChildScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
      child: Column(
        children: [
          _Card(
            child: Column(
              children: [
                for (var i = 0; i < list.length; i++)
                  _PhoneRow(
                    customer: list[i],
                    first: i == 0,
                    today: today,
                    onTap: () => _open(list[i]),
                  ),
              ],
            ),
          ),
          footer,
        ],
      ),
    );
  }

  // -------------------------------------------------------------------- tablet

  static const _columns = [
    TableCol('Khách', flex: 259),
    TableCol('Nợ hiện tại', flex: 141, align: TextAlign.right),
    TableCol('Đơn ghi nợ gần nhất', flex: 214),
    TableCol('Lần thu gần nhất', flex: 214),
    TableCol('', flex: 218),
  ];

  Widget _tabletTable(
    List<WholesaleCustomer> list, {
    required Widget footer,
    required DateTime? today,
  }) {
    final cell = AppText.s(15, lh: 22);
    final muted = AppText.s(15, c: AppColors.textSecondary, lh: 22);
    return SingleChildScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.only(bottom: 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          AppTable(
            columns: _columns,
            rowHeight: 67,
            onRowTap: (i) => _open(list[i]),
            rows: [
              for (final c in list)
                [
                  Row(
                    children: [
                      CustomerAvatar(initials: c.initials, url: c.imageUrl),
                      const SizedBox(width: 12),
                      Flexible(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              c.name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppText.s(
                                15,
                                w: AppText.semibold,
                                lh: 19.5,
                              ),
                            ),
                            Text(
                              c.isLocal
                                  ? ['Chờ gửi', ?c.phoneLabel].join(', ')
                                  : c.isActive
                                  ? c.phoneLabel ?? 'Chưa có số điện thoại'
                                  : ['Đã ngừng', ?c.phoneLabel].join(', '),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppText.s(
                                12.5,
                                c: AppColors.textSecondary,
                                lh: 16.5,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  Text(
                    money(c.debt),
                    maxLines: 1,
                    style: AppText.s(15, w: AppText.semibold, lh: 22),
                  ),
                  _recentCell(
                    c.lastDebtSale == null
                        ? null
                        : (c.lastDebtSale!.at, c.lastDebtSale!.amount),
                    empty: 'Chưa có',
                    today: today,
                    cell: cell,
                    muted: muted,
                  ),
                  _recentCell(
                    c.lastCollection == null
                        ? null
                        : (c.lastCollection!.at, c.lastCollection!.amount),
                    empty: 'Chưa thu lần nào',
                    today: today,
                    cell: cell,
                    muted: muted,
                  ),
                  Row(
                    children: [
                      CompactButton(label: 'Sổ nợ', onPressed: () => _open(c)),
                      if (c.debt > 0) ...[
                        const SizedBox(width: 8),
                        CompactButton(
                          label: 'Thu nợ',
                          tone: CompactTone.soft,
                          onPressed: () => _collect(c),
                        ),
                      ],
                    ],
                  ),
                ],
            ],
          ),
          footer,
        ],
      ),
    );
  }
}

/// Ô "Hôm nay, 515.000đ" hoặc "04/12, 1.500.000đ" của bảng khách; chưa có thì [empty].
Widget _recentCell(
  (DateTime, int)? recent, {
  required String empty,
  required DateTime? today,
  required TextStyle cell,
  required TextStyle muted,
}) => Text(
  recent == null ? empty : '${dayLabel(recent.$1, today)}, ${money(recent.$2)}',
  maxLines: 1,
  overflow: TextOverflow.ellipsis,
  style: recent == null ? muted : cell,
);

/// Thẻ trắng viền #DFE6E2 bo 14 chứa danh sách.
class _Card extends StatelessWidget {
  const _Card({required this.child});
  final Widget child;

  @override
  Widget build(BuildContext context) => Container(
    decoration: BoxDecoration(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.card),
    ),
    foregroundDecoration: cardBorder(),
    clipBehavior: Clip.antiAlias,
    child: child,
  );
}

/// Thẻ trống cao hết phần còn lại (khung I06).
class _EmptyCard extends StatelessWidget {
  const _EmptyCard({required this.child, required this.tablet});
  final Widget child;
  final bool tablet;

  @override
  Widget build(BuildContext context) => Padding(
    padding: tablet
        ? const EdgeInsets.only(bottom: 20)
        : const EdgeInsets.fromLTRB(16, 0, 16, 20),
    child: SizedBox.expand(child: _Card(child: child)),
  );
}

class _PhoneRow extends StatelessWidget {
  const _PhoneRow({
    required this.customer,
    required this.first,
    required this.today,
    required this.onTap,
  });
  final WholesaleCustomer customer;
  final bool first;

  /// Giờ máy chủ (`Session.serverTime`), để biết lần thu nào là "hôm nay".
  final DateTime? today;
  final VoidCallback onTap;

  String get _caption {
    if (customer.isLocal) return 'Thêm lúc mất mạng, chờ gửi';
    if (!customer.isActive) return 'Đã ngừng';
    final paid = customer.lastCollectedAt;
    if (paid == null) return 'Chưa thu lần nào';
    return 'Thu gần nhất ${isToday(paid, today) ? 'hôm nay' : dayMonth(paid)}';
  }

  @override
  Widget build(BuildContext context) {
    final c = customer;
    return Material(
      color: AppColors.surface,
      child: InkWell(
        onTap: onTap,
        child: Container(
          decoration: BoxDecoration(
            border: first
                ? null
                : Border(top: BorderSide(color: AppColors.divider)),
          ),
          padding: const EdgeInsets.fromLTRB(14, 12, 10, 12),
          child: Row(
            children: [
              CustomerAvatar(initials: c.initials, url: c.imageUrl),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      c.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.s(15, w: AppText.semibold, lh: 19.5),
                    ),
                    Text(
                      _caption,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.s(
                        12.5,
                        c: AppColors.textSecondary,
                        lh: 16.5,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Text(
                money(c.debt),
                style: AppText.s(15, w: AppText.semibold, lh: 22),
              ),
              const SizedBox(width: 12),
              AppIcon(AppIcons.right, size: 18, color: AppColors.textSecondary),
            ],
          ),
        ),
      ),
    );
  }
}

// ------------------------------------------------------------- khung đang tải

class _PhoneSkeleton extends StatelessWidget {
  const _PhoneSkeleton();

  @override
  Widget build(BuildContext context) {
    const names = [150.0, 128.0, 140.0, 156.0, 96.0, 120.0, 110.0];
    return SingleChildScrollView(
      physics: const NeverScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
      child: _Card(
        child: Column(
          children: [
            for (var i = 0; i < names.length; i++)
              Container(
                decoration: BoxDecoration(
                  border: i == 0
                      ? null
                      : Border(top: BorderSide(color: AppColors.divider)),
                ),
                padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
                child: Row(
                  children: [
                    const Skeleton(width: 38, height: 38, radius: 19),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Skeleton(width: names[i], height: 14),
                          const SizedBox(height: 8),
                          const Skeleton(width: 96, height: 10),
                        ],
                      ),
                    ),
                    const Skeleton(width: 92, height: 16),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _TabletSkeleton extends StatelessWidget {
  const _TabletSkeleton();

  @override
  Widget build(BuildContext context) {
    const names = [150.0, 128.0, 140.0, 156.0, 110.0];
    return SingleChildScrollView(
      physics: const NeverScrollableScrollPhysics(),
      padding: const EdgeInsets.only(bottom: 20),
      child: AppTable(
        columns: _CustomerListScreenState._columns,
        rowHeight: 67,
        rows: [
          for (final w in names)
            [
              Row(
                children: [
                  const Skeleton(width: 38, height: 38, radius: 19),
                  const SizedBox(width: 12),
                  Flexible(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Skeleton(width: w, height: 14),
                        const SizedBox(height: 8),
                        const Skeleton(width: 92, height: 10),
                      ],
                    ),
                  ),
                ],
              ),
              const Skeleton(width: 96, height: 14),
              const Skeleton(width: 130, height: 14),
              const Skeleton(width: 130, height: 14),
              const Row(
                children: [
                  Skeleton(width: 68, height: 40, radius: 10),
                  SizedBox(width: 8),
                  Skeleton(width: 75, height: 40, radius: 10),
                ],
              ),
            ],
        ],
      ),
    );
  }
}
