import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'add_customer_sheet.dart';
import 'collect_debt_sheet.dart';
import 'customers_api.dart';
import 'widgets/customer_widgets.dart';

/// E01 Khách sỉ và công nợ (và I06 chưa có khách, khung tải), theo `GET /customers`.
///
/// - Điện thoại: ô tìm, "Đang nợ | Tất cả", thẻ danh sách bấm vào mở sổ nợ.
/// - Tablet: ô tìm cạnh bộ chọn, bảng có nút "Sổ nợ" và "Thu nợ".
///
/// Tìm theo tên không dấu hoặc số điện thoại: danh sách đã tải hết thì lọc tại chỗ,
/// chưa hết (nhiều trang) thì gọi `q` sau khi người dùng ngừng gõ 300 ms.
///
/// [openAdd]: mở sẵn hộp "Thêm khách sỉ" (đường dẫn `/khach/them`, khung E05).
class CustomerListScreen extends StatefulWidget {
  const CustomerListScreen({super.key, this.openAdd = false});
  final bool openAdd;

  @override
  State<CustomerListScreen> createState() => _CustomerListScreenState();
}

class _CustomerListScreenState extends State<CustomerListScreen> {
  final _search = TextEditingController();
  final _sync = CustomerSync.instance;
  String _query = '';
  Timer? _debounce;
  DemoState _demo = DemoState.normal;
  bool _started = false;

  /// Danh sách không tìm của từng bộ lọc (false: đang nợ, true: tất cả).
  final _lists = <bool, CustomerList>{};

  /// Kết quả tìm trên máy chủ (khi danh sách chưa tải hết) và bộ lọc của nó.
  CustomerList? _found;
  bool _foundAll = false;

  Object? _error;
  bool _loadingMore = false;
  int _seq = 0;
  int _searchSeq = 0;

  bool get _showAll => _sync.showAll.value;
  CustomerList? get _base => _lists[_showAll];
  CustomerList? get _summary => _base ?? _lists[!_showAll];

  /// Kết quả tìm trên máy chủ đang dùng được cho ô tìm và bộ lọc hiện tại.
  CustomerList? get _serverFound {
    final q = _query.trim();
    final base = _base;
    final found = _found;
    if (q.isEmpty || base == null || base.complete || found == null) {
      return null;
    }
    return found.query == q && _foundAll == _showAll ? found : null;
  }

  @override
  void initState() {
    super.initState();
    _sync.addListener(_refresh);
    _sync.showAll.addListener(_onFilterChanged);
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
      _query = _search.text;
    }
    // `?demo=loading`, `?demo=empty`: ép khung Figma, không gọi API.
    if (_demo != DemoState.loading && _demo != DemoState.empty) _load();
  }

  @override
  void dispose() {
    _sync.removeListener(_refresh);
    _sync.showAll.removeListener(_onFilterChanged);
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  bool get _live => _demo != DemoState.loading && _demo != DemoState.empty;

  /// Tải trang đầu của bộ lọc đang chọn. [silent]: giữ dữ liệu đang hiện, lỗi thì báo nổi.
  Future<void> _load({bool silent = false}) async {
    if (!_live) return;
    final showAll = _showAll;
    final seq = ++_seq;
    if (!silent && _error != null) setState(() => _error = null);
    try {
      final list = await fetchCustomers(owingOnly: !showAll);
      if (!mounted || seq != _seq) return;
      setState(() {
        _lists[showAll] = list;
        _error = null;
      });
      _searchIfNeeded(immediate: true);
    } catch (e) {
      if (!mounted || seq != _seq) return;
      if (_lists[showAll] != null) {
        if (silent) showApiError(context, e);
      } else {
        setState(() => _error = e);
      }
    }
  }

  /// Sau lệnh ghi hoặc kéo xuống: tải lại danh sách và kết quả tìm.
  Future<void> _refresh() {
    _found = null;
    return _load(silent: true);
  }

  void _onFilterChanged() {
    setState(() {
      _error = null;
      _found = null;
    });
    _load(silent: _base != null);
  }

  void _setShowAll(bool value) => _sync.showAll.value = value;

  void _onQuery(String value) {
    setState(() => _query = value);
    _searchIfNeeded();
  }

  void _clearSearch() {
    _search.clear();
    _onQuery('');
  }

  /// Danh sách chưa tải hết thì tìm trên máy chủ, chờ người dùng ngừng gõ.
  void _searchIfNeeded({bool immediate = false}) {
    _debounce?.cancel();
    final q = _query.trim();
    final base = _base;
    if (!_live || q.isEmpty || base == null || base.complete) return;
    if (_serverFound != null) return;
    _debounce = Timer(
      immediate ? Duration.zero : const Duration(milliseconds: 300),
      _searchServer,
    );
  }

  Future<void> _searchServer() async {
    final q = _query.trim();
    final showAll = _showAll;
    final seq = ++_searchSeq;
    try {
      final found = await fetchCustomers(owingOnly: !showAll, query: q);
      if (!mounted || seq != _searchSeq) return;
      setState(() {
        _found = found;
        _foundAll = showAll;
      });
    } catch (e) {
      if (!mounted || seq != _searchSeq) return;
      showApiError(context, e);
    }
  }

  Future<void> _loadMore() async {
    final found = _serverFound;
    final base = _base;
    final target = found ?? base;
    if (target == null || !target.hasMore || _loadingMore) return;
    final showAll = _showAll;
    setState(() => _loadingMore = true);
    try {
      final next = await fetchCustomers(
        owingOnly: !showAll,
        query: target.query,
        page: target.page + 1,
      );
      if (!mounted) return;
      setState(() {
        _loadingMore = false;
        if (found != null && identical(_found, found)) {
          _found = found.append(next);
        } else if (found == null && identical(_lists[showAll], base)) {
          _lists[showAll] = base!.append(next);
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _loadingMore = false);
      showApiError(context, e);
    }
  }

  Future<void> _add() async {
    final added = await showAddCustomer(context);
    if (added == null || !mounted) return;
    _clearSearch();
    _setShowAll(true);
    showToast(context, 'Đã thêm khách ${added.name}');
  }

  void _open(WholesaleCustomer c) => context.go('/khach/${c.id}');

  Future<void> _collect(WholesaleCustomer c) async {
    final result = await showCollectDebt(context, c);
    if (result != null && mounted) {
      showToast(
        context,
        'Đã thu nợ ${c.name}, nợ còn ${money(result.customer.debt)}',
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final demo = _demo;
    final loading =
        demo == DemoState.loading ||
        (demo != DemoState.empty && _base == null && _error == null);
    final summary = _live ? _summary : null;
    final base = _live ? _base : null;
    final noCustomers =
        demo == DemoState.empty ||
        (base != null && base.allCount == 0 && base.customers.isEmpty);
    final q = _query.trim();
    final found = _serverFound;
    final shown = base == null
        ? const <WholesaleCustomer>[]
        : found != null
        ? found.customers
        : q.isEmpty
        ? base.customers
        : base.customers.where((c) => c.matches(q)).toList();
    final hasMore = q.isEmpty
        ? (base?.hasMore ?? false)
        : (found?.hasMore ?? false);

    final subtitle = noCustomers
        ? 'Chưa có khách sỉ'
        : summary != null
        ? '${summary.owingCount} khách đang nợ, tổng ${money(summary.totalDebt)}'
        : loading
        ? 'Đang tải danh sách khách'
        : 'Khách sỉ của sạp';

    final search = SearchField(
      hint: 'Tìm tên hoặc số điện thoại',
      controller: _search,
      onChanged: _onQuery,
    );
    final filter = SegmentedTabs<bool>(
      options: const [false, true],
      selected: _showAll,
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

    final Widget content;
    if (loading) {
      content = tablet ? const _TabletSkeleton() : const _PhoneSkeleton();
    } else if (base == null && _error != null) {
      content = _EmptyCard(
        tablet: tablet,
        child: LoadErrorView(error: _error!, onRetry: _load),
      );
    } else if (noCustomers) {
      content = _EmptyCard(
        tablet: tablet,
        child: CustomerEmptyState(
          tablet: tablet,
          icon: AppIcons.users,
          title: 'Sạp chưa có khách sỉ',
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
      content = RefreshIndicator(
        onRefresh: _refresh,
        child: tablet
            ? _tabletTable(shown, hasMore: hasMore)
            : _phoneList(shown, hasMore: hasMore),
      );
    }

    return AppPage(
      tab: NavTab.customers,
      title: 'Khách sỉ và công nợ',
      subtitle: subtitle,
      background: tablet ? AppColors.bg : Colors.white,
      phoneActions: [
        IconSquareButton(
          icon: AppIcons.plus,
          tooltip: 'Thêm khách sỉ',
          onPressed: _add,
        ),
        IconSquareButton(
          icon: AppIcons.bell,
          tooltip: 'Thông báo',
          badge: AppSession.instance.unreadNotifications,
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
                      Expanded(child: search),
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
                  child: search,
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

  Widget _moreButton() => Padding(
    padding: const EdgeInsets.only(top: 12),
    child: Center(
      child: AppButton(
        label: 'Xem thêm khách',
        variant: ButtonVariant.secondary,
        loading: _loadingMore,
        onPressed: _loadMore,
      ),
    ),
  );

  // ---------------------------------------------------------------- điện thoại

  Widget _phoneList(List<WholesaleCustomer> list, {required bool hasMore}) {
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
                    onTap: () => _open(list[i]),
                  ),
              ],
            ),
          ),
          if (hasMore) _moreButton(),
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

  Widget _tabletTable(List<WholesaleCustomer> list, {required bool hasMore}) {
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
                      InitialsAvatar(c.initials, size: 38),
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
                              c.phoneLabel ?? 'Chưa có số điện thoại',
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
                    cell: cell,
                    muted: muted,
                  ),
                  _recentCell(
                    c.lastCollection == null
                        ? null
                        : (c.lastCollection!.at, c.lastCollection!.amount),
                    empty: 'Chưa thu lần nào',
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
          if (hasMore) _moreButton(),
        ],
      ),
    );
  }
}

/// Ô "Hôm nay, 515.000đ" hoặc "04/12, 1.500.000đ" của bảng khách; chưa có thì [empty].
Widget _recentCell(
  (DateTime, int)? recent, {
  required String empty,
  required TextStyle cell,
  required TextStyle muted,
}) => Text(
  recent == null ? empty : '${dayLabel(recent.$1)}, ${money(recent.$2)}',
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
      color: Colors.white,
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
    required this.onTap,
  });
  final WholesaleCustomer customer;
  final bool first;
  final VoidCallback onTap;

  String get _caption {
    final paid = customer.lastCollectedAt;
    if (paid == null) return 'Chưa thu lần nào';
    return 'Thu gần nhất ${isToday(paid) ? 'hôm nay' : dayMonth(paid)}';
  }

  @override
  Widget build(BuildContext context) {
    final c = customer;
    return Material(
      color: Colors.white,
      child: InkWell(
        onTap: onTap,
        child: Container(
          decoration: BoxDecoration(
            border: first
                ? null
                : const Border(top: BorderSide(color: AppColors.divider)),
          ),
          padding: const EdgeInsets.fromLTRB(14, 12, 10, 12),
          child: Row(
            children: [
              InitialsAvatar(c.initials, size: 38),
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
              const AppIcon(
                AppIcons.right,
                size: 18,
                color: AppColors.textSecondary,
              ),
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
                      : const Border(top: BorderSide(color: AppColors.divider)),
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
