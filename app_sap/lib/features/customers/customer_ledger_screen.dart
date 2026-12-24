import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/paged.dart';
import '../../core/theme.dart';
import '../../data/offline/outbox.dart';
import '../../data/session.dart';
import '../../data/transfer_qr.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/load_more.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../../widgets/payment_proofs.dart';
import 'add_customer_sheet.dart';
import 'collect_debt_sheet.dart';
import 'customers_api.dart';
import 'customers_data.dart';
import 'reverse_collection_dialog.dart';
import 'widgets/customer_widgets.dart';

/// Việc mở sẵn khi vào sổ nợ bằng đường dẫn con.
enum LedgerAction {
  /// `/khach/:id/thu-no` (E03).
  collect,

  /// `/khach/:id/dao-thu-no` (E04).
  reverse,
}

/// E02 Sổ nợ một khách (`GET /customers/{id}`): nợ hiện tại, ghi nợ và đã thu trong ca,
/// các dòng sổ. Điện thoại: danh sách thẻ, nút "Thu nợ" ở đáy. Tablet: dải ô số liệu và bảng.
/// Các dòng sổ tải theo trang: cuộn gần tới cuối thì tự tải các dòng cũ hơn.
class CustomerLedgerScreen extends ConsumerStatefulWidget {
  const CustomerLedgerScreen({
    super.key,
    required this.customerId,
    this.autoOpen,
    this.collectionId,
  });

  /// Id khách trên đường dẫn; `null` khi đường dẫn không phải số.
  final int? customerId;
  final LedgerAction? autoOpen;

  /// Lần thu cần đảo khi [autoOpen] là [LedgerAction.reverse] (`?thu=<id>`);
  /// mặc định lần thu gần nhất còn đảo được.
  final int? collectionId;

  @override
  ConsumerState<CustomerLedgerScreen> createState() =>
      _CustomerLedgerScreenState();
}

class _CustomerLedgerScreenState extends ConsumerState<CustomerLedgerScreen> {
  DemoState _demo = DemoState.normal;
  bool _started = false;

  /// Đường dẫn lúc mở màn, để hộp tự mở không kéo người dùng quay lại khi họ đã chuyển trang.
  String? _openedAt;
  late bool _autoPending = widget.autoOpen != null;

  String get _home => '/khach/${widget.customerId}';

  /// Id khách khi màn có đọc sổ: đường dẫn là số và không phải `?demo=loading`
  /// (giữ khung đang tải, không gọi API).
  int? get _liveId => _demo == DemoState.loading ? null : widget.customerId;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      _openedAt = currentPath(context);
      _maybeAutoOpen();
    });
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _demo = demoStateOf(GoRouterState.of(context).uri);
  }

  /// Tải lại trang đầu của sổ (kéo xuống, bấm "Thử lại"). Sổ đang hiện thì giữ nguyên,
  /// lỗi báo bằng thanh thông báo.
  Future<void> _reload() async {
    final id = _liveId;
    if (id == null) return;
    final error = await ref.read(customerLedgerProvider(id).notifier).load();
    if (error != null && mounted) showApiError(context, error);
  }

  /// Cuộn gần tới cuối (hoặc bấm "Thử lại" ở cuối sổ): tải các dòng cũ hơn.
  void _loadMore() {
    final id = _liveId;
    if (!mounted || id == null) return;
    ref.read(customerLedgerProvider(id).notifier).loadMore();
  }

  void _maybeAutoOpen() {
    final id = _liveId;
    if (!_autoPending || _openedAt == null || id == null || !mounted) return;
    final data = ref.read(customerLedgerProvider(id)).data;
    if (data == null) return;
    _autoPending = false;
    if (currentPath(context) != _openedAt) return;
    _runAutoOpen(data);
  }

  Future<void> _runAutoOpen(CustomerLedger data) async {
    final openedAt = _openedAt;
    switch (widget.autoOpen!) {
      case LedgerAction.collect:
        if (data.customer.debt <= 0) {
          showToast(context, 'Khách này đang không nợ');
        } else {
          await _collect(data.customer);
        }
      case LedgerAction.reverse:
        final entry = data.collectionToReverse(widget.collectionId);
        if (entry == null) {
          showToast(
            context,
            widget.collectionId == null
                ? 'Khách này không có lần thu nào cần đảo'
                : 'Không thấy lần thu này trong sổ nợ của khách',
          );
        } else if (!entry.isReversibleCollection) {
          showToast(context, 'Lần thu này đã được đảo rồi');
        } else {
          await _reverse(data, entry.collection!);
        }
    }
    if (mounted && currentPath(context) == openedAt) goBack(context, _home);
  }

  Future<void> _collect(
    WholesaleCustomer c, {
    DebtCollection? edit,
    VoidCallback? onReverse,
  }) async {
    final result = await showCollectDebt(
      context,
      c,
      edit: edit,
      onReverse: onReverse,
    );
    if (result == null || !mounted) return;
    showToast(
      context,
      result.toast(done: edit == null ? 'Đã thu nợ' : 'Đã sửa lần thu'),
    );
  }

  Future<void> _reverse(CustomerLedger data, DebtCollection c) async {
    final result = await showReverseCollection(
      context,
      data.customer,
      c,
      openShiftId: data.shift.shiftId,
    );
    if (result == null || !mounted) return;
    showToast(
      context,
      'Đã đảo lần thu ngày ${dayMonth(c.createdAt)}, nợ là ${money(result.customer.debt)}',
    );
  }

  Future<void> _editCustomer(WholesaleCustomer c) async {
    final saved = await showAddCustomer(context, edit: c);
    if (saved == null || !mounted) return;
    showToast(
      context,
      saved.isActive == c.isActive
          ? 'Đã lưu thông tin khách ${saved.name}'
          : saved.isActive
          ? 'Đã mở lại khách ${saved.name}'
          : 'Đã ngừng khách ${saved.name}',
    );
  }

  /// Dòng gắn với đơn (đơn ghi nợ, trả hàng, tiền dư) thì mở chi tiết đơn.
  /// Bấm một dòng sổ: đơn thì mở chi tiết đơn, lần thu thì xem và thêm ảnh thanh toán.
  void _openEntry(LedgerEntry e, {required bool offline}) {
    if (e.sale case final sale?) {
      context.push('/don/${sale.id}');
      return;
    }
    final c = e.proofCollection(offline: offline);
    if (c == null) return;
    showPaymentProofs(
      context,
      target: TransferTarget.collection(c.id),
      saved: c.proofs,
      canAdd: c.canAddProof && !offline,
      subtitle: [
        ?c.code,
        '${money(c.amount)} ngày ${dayMonth(c.createdAt)}',
      ].join(', '),
    );
  }

  @override
  Widget build(BuildContext context) {
    final id = _liveId;
    final ledger = id == null
        ? const Paged<CustomerLedger>()
        : ref.watch(customerLedgerProvider(id));
    final today = ref.watch(sessionProvider.select((s) => s.serverTime));
    if (id != null) {
      // Sổ vừa tải xong: mở hộp của đường dẫn con (`/khach/:id/thu-no`...).
      ref.listen(customerLedgerProvider(id), (_, _) => _maybeAutoOpen());
    }
    // Tải lại ngầm sau một lệnh ghi bị lỗi: sổ cũ vẫn hiện, báo bằng thanh thông báo.
    ref.listen(customerReloadErrorProvider, (_, error) {
      if (error != null) showApiError(context, error);
    });

    final error = ledger.error;
    if (widget.customerId == null ||
        (error is ApiException && error.isNotFound)) {
      return _notFound(context);
    }
    final data = ledger.data;
    if (data == null) {
      return _shell(
        context,
        title: 'Sổ nợ',
        subtitle: error == null ? 'Đang tải sổ nợ' : null,
        body: error != null
            ? LoadErrorView(error: error, onRetry: _reload)
            : isTablet(context)
            ? const _TabletLoading()
            : const _PhoneLoading(),
      );
    }
    return _page(context, ledger, data, today);
  }

  Widget _notFound(BuildContext context) => AppPage(
    tab: NavTab.customers,
    title: 'Sổ nợ',
    onBack: () => goBack(context, '/khach'),
    tabletShowsBack: true,
    body: EmptyState(
      icon: AppIcons.users,
      title: 'Không tìm thấy khách',
      message: 'Khách này không còn trong danh sách khách sỉ của vựa.',
      action: AppButton(
        label: 'Về danh sách khách',
        variant: ButtonVariant.secondary,
        onPressed: () => context.go('/khach'),
      ),
    ),
  );

  /// Khung trang chung: đầu trang, nút Thu nợ (tắt khi chưa có dữ liệu hoặc khách hết nợ).
  Widget _shell(
    BuildContext context, {
    required String title,
    String? subtitle,
    required Widget body,
    CustomerLedger? data,
  }) {
    final c = data?.customer;
    final canCollect = c != null && c.debt > 0;
    return AppPage(
      tab: NavTab.customers,
      title: title,
      subtitle: subtitle,
      onBack: () => goBack(context, '/khach'),
      background: isTablet(context) ? AppColors.bg : AppColors.surface,
      phoneActions: [
        IconSquareButton(
          icon: AppIcons.edit,
          tooltip: 'Sửa thông tin khách',
          // Khách thêm lúc mất mạng chưa có trên máy chủ: sửa ở màn Chờ gửi.
          onPressed: c == null || c.isLocal ? null : () => _editCustomer(c),
        ),
      ],
      tabletActions: [
        CompactButton(
          label: 'Quay lại',
          icon: AppIcons.back,
          height: 44,
          onPressed: () => goBack(context, '/khach'),
        ),
        const SizedBox(width: 10),
        CompactButton(
          label: 'Sửa khách',
          icon: AppIcons.edit,
          height: 44,
          onPressed: c == null || c.isLocal ? null : () => _editCustomer(c),
        ),
        const SizedBox(width: 10),
        CompactButton(
          label: 'Thu nợ',
          tone: CompactTone.primary,
          icon: AppIcons.coins,
          height: 44,
          onPressed: canCollect ? () => _collect(c) : null,
        ),
        const SizedBox(width: 10),
        const ShiftChip(),
        const SizedBox(width: 10),
        const StaffChip(),
      ],
      phoneBottom: PhoneActionBar(
        children: [
          AppButton(
            label: 'Thu nợ',
            icon: AppIcons.coins,
            height: 54,
            onPressed: canCollect ? () => _collect(c) : null,
          ),
        ],
      ),
      body: body,
    );
  }

  Widget _page(
    BuildContext context,
    Paged<CustomerLedger> ledger,
    CustomerLedger data,
    DateTime? today,
  ) {
    final tablet = isTablet(context);
    // Cuối sổ: vòng tải các dòng cũ hơn, hoặc nút "Thử lại" khi tải bị lỗi.
    final footer = LoadMoreFooter.paged(state: ledger, onRetry: _loadMore);
    final c = data.customer;
    final phone = c.phoneLabel;
    final who = [
      'Khách sỉ',
      ?phone,
      if (c.isLocal) 'chờ gửi',
      if (!c.isActive) 'đã ngừng',
    ].join(', ');
    return _shell(
      context,
      title: c.name,
      subtitle: tablet
          ? '$who. Nợ cộng dồn theo khách, không theo từng đơn.'
          : who,
      data: data,
      body: LoadMoreOnScroll.paged(
        state: ledger,
        onLoadMore: _loadMore,
        child: RefreshIndicator(
          onRefresh: _reload,
          child: tablet
              ? _tablet(data, footer: footer, today: today)
              : _phone(data, footer: footer, today: today),
        ),
      ),
    );
  }

  Widget? _action(CustomerLedger data, LedgerEntry e, {required bool tablet}) {
    final col = e.collection;
    if (e.kind != LedgerKind.collection || col == null) return null;
    // Mất mạng: sổ là bản giữ trên máy, sửa và đảo lần thu cần máy chủ nên không có nút.
    if (data.offline) {
      return col.isReversed
          ? Text(
              'Đã đảo',
              style: tablet
                  ? AppText.s(15, c: AppColors.textSecondary, lh: 22)
                  : AppText.s(13, c: AppColors.textSecondary, lh: 19),
            )
          : null;
    }
    if (col.canEdit) {
      return CompactButton(
        label: 'Sửa',
        height: 38,
        onPressed: () => _collect(
          data.customer,
          edit: col,
          onReverse: () => _reverse(data, col),
        ),
      );
    }
    if (col.canReverse) {
      return CompactButton(
        label: 'Đảo',
        tone: CompactTone.dangerOutline,
        height: 38,
        onPressed: () => _reverse(data, col),
      );
    }
    if (col.isReversed) {
      return Text(
        'Đã đảo',
        style: tablet
            ? AppText.s(15, c: AppColors.textSecondary, lh: 22)
            : AppText.s(13, c: AppColors.textSecondary, lh: 19),
      );
    }
    return null;
  }

  /// "Sau đơn lúc 13:42" / "Sau lần thu ngày 07/12" theo dòng sổ mới nhất.
  String? _balanceNote(CustomerLedger data) {
    final last = data.entries.firstOrNull;
    // Mất mạng: nợ ở trên đã tính các giao dịch trên máy, không còn là nợ sau dòng sổ cuối.
    if (last == null || data.offline) return null;
    final what = switch (last.kind) {
      LedgerKind.sale => 'đơn',
      LedgerKind.collection => 'lần thu',
      LedgerKind.reversal => 'lần đảo thu',
      LedgerKind.saleReturn => 'lần trả hàng',
      LedgerKind.opening => 'nợ ban đầu',
      LedgerKind.adjustment => 'lần điều chỉnh nợ',
      LedgerKind.other => 'dòng sổ',
    };
    final when = last.inOpenShift
        ? 'lúc ${time(last.at)}'
        : 'ngày ${dayMonth(last.at)}';
    return 'sau $what $when';
  }

  // ---------------------------------------------------------------- điện thoại

  Widget _phone(
    CustomerLedger data, {
    required Widget footer,
    required DateTime? today,
  }) {
    final c = data.customer;
    final note = _balanceNote(data);
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      children: [
        Container(
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          padding: const EdgeInsets.fromLTRB(16, 13.5, 16, 15),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Nợ hiện tại',
                style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
              ),
              Text(
                money(c.debt),
                style: AppText.s(28, w: AppText.semibold, lh: 36.5),
              ),
              Text(
                '${note == null ? '' : '${note[0].toUpperCase()}${note.substring(1)}. '}'
                'Nợ cộng dồn theo khách, không theo từng đơn.',
                style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
              ),
            ],
          ),
        ),
        const SizedBox(height: 12),
        _CachedNote(data),
        StatStrip(cells: _shiftCells(data, tablet: false)),
        const SizedBox(height: 12),
        Container(
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadius.card),
          ),
          foregroundDecoration: cardBorder(),
          clipBehavior: Clip.antiAlias,
          child: data.entries.isEmpty
              ? Padding(
                  padding: const EdgeInsets.all(20),
                  child: Text(
                    _emptyText(data),
                    textAlign: TextAlign.center,
                    style: AppText.s(14, c: AppColors.textSecondary, lh: 20.5),
                  ),
                )
              : Column(
                  children: [
                    for (var i = 0; i < data.entries.length; i++)
                      _PhoneEntry(
                        entry: data.entries[i],
                        first: i == 0,
                        today: today,
                        action: _action(data, data.entries[i], tablet: false),
                        offline: data.offline,
                        onTap: () =>
                            _openEntry(data.entries[i], offline: data.offline),
                      ),
                  ],
                ),
        ),
        footer,
      ],
    );
  }

  List<Widget> _shiftCells(CustomerLedger data, {required bool tablet}) => [
    StatCell(
      tablet: tablet,
      label: 'Ghi nợ trong ca này',
      value: money(data.shift.newDebt),
      caption: '${data.shift.debtOrdersCount} đơn',
    ),
    StatCell(
      tablet: tablet,
      label: 'Đã thu trong ca này',
      value: money(data.shift.collected),
      caption: '${data.shift.collectionsCount} lần thu',
    ),
  ];

  // -------------------------------------------------------------------- tablet

  static const _columns = [
    TableCol('Thời gian', flex: 169),
    TableCol('Loại', flex: 131),
    TableCol('Chứng từ', flex: 354),
    TableCol('Phát sinh', flex: 142, align: TextAlign.right),
    TableCol('Nợ sau', flex: 142, align: TextAlign.right),
    TableCol('', flex: 106),
  ];

  Widget _tablet(
    CustomerLedger data, {
    required Widget footer,
    required DateTime? today,
  }) {
    final c = data.customer;
    final cell = AppText.s(15, lh: 22);
    return SingleChildScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          StatStrip(
            cells: [
              StatCell(
                tablet: true,
                label: 'Nợ hiện tại',
                value: money(c.debt),
                caption: _balanceNote(data) ?? ' ',
              ),
              ..._shiftCells(data, tablet: true),
            ],
          ),
          const SizedBox(height: 14),
          _CachedNote(data),
          if (data.entries.isEmpty)
            Container(
              padding: const EdgeInsets.all(28),
              decoration: BoxDecoration(
                color: AppColors.surface,
                borderRadius: BorderRadius.circular(AppRadius.card),
                border: Border.all(color: AppColors.border),
              ),
              child: Text(
                _emptyText(data),
                textAlign: TextAlign.center,
                style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
              ),
            )
          else
            AppTable(
              columns: _columns,
              rowHeight: 51,
              onRowTap: (i) =>
                  _openEntry(data.entries[i], offline: data.offline),
              rows: [
                for (final e in data.entries)
                  [
                    Text(dayTimeLabel(e.at, today), maxLines: 1, style: cell),
                    LedgerTag(e),
                    Row(
                      children: [
                        Flexible(
                          child: Tooltip(
                            message: ledgerDocument(e),
                            child: Text(
                              ledgerDocument(e),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: cell,
                            ),
                          ),
                        ),
                        if (e.proofCollection(offline: data.offline)
                            case final c?) ...[
                          const SizedBox(width: 10),
                          _mark(c, offline: data.offline),
                        ],
                      ],
                    ),
                    Text(
                      signedMoney(e.amount),
                      maxLines: 1,
                      style: AppText.s(
                        15,
                        w: AppText.semibold,
                        c: amountColor(e.amount),
                        lh: 22,
                      ),
                    ),
                    Text(
                      money(e.balanceAfter),
                      maxLines: 1,
                      style: AppText.s(15, w: AppText.semibold, lh: 22),
                    ),
                    _action(data, e, tablet: true) ?? const SizedBox.shrink(),
                  ],
              ],
            ),
          footer,
        ],
      ),
    );
  }
}

ProofMark _mark(DebtCollection c, {required bool offline}) => ProofMark(
  target: TransferTarget.collection(c.id),
  saved: c.proofs,
  canAdd: c.canAddProof && !offline,
);

/// Một dòng sổ nợ trên điện thoại: nhãn loại và số phát sinh, chứng từ, giờ và nợ sau.
class _PhoneEntry extends StatelessWidget {
  const _PhoneEntry({
    required this.entry,
    required this.first,
    required this.today,
    required this.offline,
    this.action,
    this.onTap,
  });
  final LedgerEntry entry;
  final bool first;

  /// Giờ máy chủ (`Session.serverTime`), để biết dòng nào là "Hôm nay".
  final DateTime? today;

  /// Mất mạng: sổ là bản giữ trên máy, chưa thêm ảnh được.
  final bool offline;
  final Widget? action;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final e = entry;
    final proofs = e.proofCollection(offline: offline);
    final sub = AppText.s(12.5, c: AppColors.textSecondary, lh: 18);
    return Material(
      color: AppColors.surface,
      child: InkWell(
        onTap: e.sale != null || proofs != null ? onTap : null,
        child: Container(
          decoration: BoxDecoration(
            border: first
                ? null
                : Border(top: BorderSide(color: AppColors.divider)),
          ),
          padding: const EdgeInsets.fromLTRB(14, 12, 14, 13.5),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  LedgerTag(e),
                  const Spacer(),
                  Text(
                    signedMoney(e.amount),
                    style: AppText.s(
                      15,
                      w: AppText.semibold,
                      c: amountColor(e.amount),
                      lh: 22,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 5.5),
              Row(
                crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(ledgerDocument(e), style: sub),
                        Text(
                          '${dayTimeLabel(e.at, today)}, nợ sau ${money(e.balanceAfter)}',
                          style: sub,
                        ),
                        if (proofs != null) ...[
                          const SizedBox(height: 5),
                          _mark(proofs, offline: offline),
                        ],
                      ],
                    ),
                  ),
                  if (action != null) ...[const SizedBox(width: 10), action!],
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Mất mạng mà máy có giữ bản sổ của khách: báo các dòng sổ là của lúc nào, và nợ hiện tại
/// đã tính bao nhiêu giao dịch chờ gửi chưa có trong các dòng đó.
class _CachedNote extends ConsumerWidget {
  const _CachedNote(this.data);
  final CustomerLedger data;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final at = data.cachedAt;
    if (!data.offline || at == null) return const SizedBox.shrink();
    final id = data.customer.id;
    final waiting = ref.watch(
      outboxProvider.select(
        (ops) =>
            ops.where((o) => o.isOpen && o.debtDelta.containsKey(id)).length,
      ),
    );
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Callout(
        'Mất mạng: các dòng sổ và số liệu ca là bản lúc ${time(at)} ${dayMonth(at)}.'
        '${waiting > 0 ? ' Nợ hiện tại đã tính $waiting giao dịch chờ gửi trên máy, chưa có trong các dòng này.' : ''}',
        tone: CalloutTone.warn,
      ),
    );
  }
}

// ------------------------------------------------------------- khung đang tải

class _PhoneLoading extends StatelessWidget {
  const _PhoneLoading();

  @override
  Widget build(BuildContext context) {
    Widget card(Widget child) => Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      clipBehavior: Clip.antiAlias,
      child: child,
    );
    return ListView(
      physics: const NeverScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      children: [
        card(
          const Padding(
            padding: EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Skeleton(width: 80, height: 12),
                SizedBox(height: 12),
                Skeleton(width: 190, height: 28),
                SizedBox(height: 12),
                Skeleton(width: 260, height: 11),
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        card(
          Column(
            children: [
              for (var i = 0; i < 4; i++)
                Container(
                  decoration: BoxDecoration(
                    border: i == 0
                        ? null
                        : Border(top: BorderSide(color: AppColors.divider)),
                  ),
                  padding: const EdgeInsets.all(14),
                  child: const Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Skeleton(width: 80, height: 22),
                          Spacer(),
                          Skeleton(width: 100, height: 16),
                        ],
                      ),
                      SizedBox(height: 10),
                      Skeleton(width: 210, height: 11),
                      SizedBox(height: 8),
                      Skeleton(width: 170, height: 11),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

class _TabletLoading extends StatelessWidget {
  const _TabletLoading();

  @override
  Widget build(BuildContext context) {
    Widget cell(String label) => Container(
      color: AppColors.surface,
      padding: const EdgeInsets.fromLTRB(18, 13.5, 18, 13),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: AppText.s(13, c: AppColors.textSecondary, lh: 19)),
          const SizedBox(height: 6),
          const Skeleton(width: 130, height: 20),
          const SizedBox(height: 8),
          const Skeleton(width: 80, height: 10),
        ],
      ),
    );
    return SingleChildScrollView(
      physics: const NeverScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          StatStrip(
            cells: [
              cell('Nợ hiện tại'),
              cell('Ghi nợ trong ca này'),
              cell('Đã thu trong ca này'),
            ],
          ),
          const SizedBox(height: 14),
          AppTable(
            columns: _CustomerLedgerScreenState._columns,
            rowHeight: 51,
            rows: [
              for (final w in const [210.0, 180.0, 230.0, 160.0, 200.0, 190.0])
                [
                  const Skeleton(width: 100, height: 14),
                  const Skeleton(width: 76, height: 22),
                  Skeleton(width: w, height: 14),
                  const Skeleton(width: 92, height: 14),
                  const Skeleton(width: 92, height: 14),
                  const SizedBox.shrink(),
                ],
            ],
          ),
        ],
      ),
    );
  }
}

/// Câu ở chỗ các dòng sổ khi sổ trống. Mất mạng mà máy chưa giữ bản sổ nào của khách thì sổ
/// chỉ có nợ trên máy, chưa có dòng nào.
String _emptyText(CustomerLedger data) => data.customer.isLocal
    ? 'Khách này thêm lúc mất mạng, chưa gửi lên máy chủ nên chưa có dòng sổ. Nợ ở trên là nợ tính trên máy; bán nợ và thu nợ vẫn ghi được, có mạng app gửi khách trước rồi tới các giao dịch.'
    : data.offline && data.cachedAt == null
    ? 'Mất mạng nên chưa xem được các dòng sổ. Nợ ở trên là nợ tính trên máy; thu nợ vẫn ghi được, có mạng app tự gửi.'
    : 'Chưa có giao dịch nào với khách này.';
