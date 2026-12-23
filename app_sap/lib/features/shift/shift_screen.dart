import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/load_more.dart';
import '../../widgets/load_states.dart';
import 'shift_api.dart';
import 'shift_data.dart';
import 'widgets/shift_parts.dart';

/// F01 Ca làm việc: ca đang mở và số liệu (`GET /shifts/current`), các ca trước
/// (`GET /shifts`, cuộn tới cuối thì tải trang sau), nút chốt ca.
///
/// Điện thoại: vào từ màn Thêm (nút quay lại về `/them`, thanh dưới vẫn chọn "Thêm").
/// Tablet: mục "Ca" trên thanh bên.
/// Xem trạng thái phụ: `/ca?demo=loading`, `/ca?demo=empty` (chưa có ca nào đã chốt).
class ShiftScreen extends ConsumerWidget {
  const ShiftScreen({super.key});

  /// Tải lại ca đang mở và trang đầu các ca trước.
  /// Đã có số liệu (kéo để tải lại): giữ số cũ, chỉ báo lỗi.
  Future<void> _load(BuildContext context, WidgetRef ref) async {
    final overview = ref.read(shiftOverviewProvider.notifier);
    final history = ref.read(shiftHistoryProvider.notifier);
    final errors = await Future.wait([overview.load(), history.load()]);
    if (!context.mounted) return;
    final e = errors.nonNulls.firstOrNull;
    if (e != null) showApiError(context, e);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    final tablet = isTablet(context);
    final twoShifts = ref.watch(
      sessionProvider.select((s) => s.shiftName?.slot.isFull == false),
    );
    Future<void> load() => _load(context, ref);

    final Widget body;
    if (demo == DemoState.loading) {
      // Khung "đang tải" chỉ là giao diện, không gọi API.
      body = _Loading(tablet: tablet);
    } else {
      // Ca trong phiên đổi (vừa chốt ca, ca mới tự mở): tải lại.
      ref.listen(sessionProvider.select((s) => s.shift?.id), (_, id) {
        final overview = ref.read(shiftOverviewProvider);
        final loaded = overview.current;
        if (loaded == null ||
            overview.loading ||
            ref.read(shiftHistoryProvider).loading) {
          return;
        }
        if (id != null && id != loaded.shift.id) load();
      });
      final overview = ref.watch(shiftOverviewProvider);
      final history = ref.watch(shiftHistoryProvider);
      final current = overview.current;
      final previous = history.data?.shifts;
      if (overview.isFirstLoad || history.isFirstLoad) {
        body = _Loading(tablet: tablet);
      } else if (current == null || previous == null) {
        final error = (overview.error ?? history.error)!;
        body = error is ApiException && error.isNetwork
            // Mất mạng: số của ca cần máy chủ, nhưng vẫn đếm hàng trước được.
            ? EmptyState(
                icon: AppIcons.wifiOff,
                title: 'Mất kết nối',
                message:
                    'Số liệu của ca cần có mạng. Vẫn đếm hàng trước để chốt ca được: '
                    'app lưu số đếm trên máy, có mạng thì chốt.',
                action: Wrap(
                  spacing: 10,
                  runSpacing: 10,
                  alignment: WrapAlignment.center,
                  children: [
                    AppButton(
                      label: 'Đếm hàng trước',
                      icon: AppIcons.check,
                      onPressed: () => _startClosing(context),
                    ),
                    AppButton(
                      label: 'Thử lại',
                      variant: ButtonVariant.secondary,
                      icon: AppIcons.undo,
                      onPressed: load,
                    ),
                  ],
                ),
              )
            : LoadErrorView(error: error, onRetry: load);
      } else {
        final emptyHistory = demo == DemoState.empty;
        final loadMore = ref.read(shiftHistoryProvider.notifier).loadMore;
        final data = _ShiftData(
          current: current,
          previous: previous,
          history: emptyHistory ? const [] : previous,
        );
        final footer = emptyHistory
            ? const SizedBox.shrink()
            : LoadMoreFooter.paged(state: history, onRetry: loadMore);
        final list = RefreshIndicator(
          onRefresh: load,
          child: tablet
              ? _TabletBody(data: data, footer: footer)
              : _PhoneBody(data: data, footer: footer),
        );
        // `?demo=empty` giấu các ca trước nên không tải thêm trang.
        body = emptyHistory
            ? list
            : LoadMoreOnScroll.paged(
                state: history,
                onLoadMore: loadMore,
                child: list,
              );
      }
    }

    return AppPage(
      tab: NavTab.shift,
      title: 'Ca làm việc',
      subtitle: tablet
          ? twoShifts
                ? 'Ca tự mở sau khi chốt ca trước. Chốt ca sáng vào cuối buổi chiều, ca tối vào sáng hôm sau.'
                : 'Ca tự mở sau khi chốt ca trước. Vựa chốt ca vào buổi sáng.'
          : 'Ca tự mở sau khi chốt ca trước',
      onBack: () => goBack(context, NavTab.more.path),
      showPhoneNav: true,
      background: tablet ? AppColors.bg : AppColors.surface,
      tabletActions: const [ShiftChip(), SizedBox(width: 10), StaffChip()],
      body: body,
    );
  }
}

/// Dữ liệu đã tải của màn ca.
class _ShiftData {
  const _ShiftData({
    required this.current,
    required this.previous,
    required this.history,
  });

  final CurrentShift current;

  /// Các ca đã chốt, mới nhất trước.
  final List<ShiftInfo> previous;

  /// Các ca hiện ở bảng "Các ca trước" (rỗng khi `?demo=empty`).
  final List<ShiftInfo> history;

  ShiftInfo get shift => current.shift;
  ShiftStats get stats => current.stats;
  ShiftInfo? get lastClosed => previous.isEmpty ? null : previous.first;
}

void _startClosing(BuildContext context) => context.go('/ca/chot');

/// Ca sáng, ca tối: giờ bắt đầu chốt được khi chưa tới giờ đó, còn lại là `null`. Ca cả ngày
/// không ghi giờ: vựa chốt vào sáng hôm sau.
DateTime? _waitUntil(ShiftInfo s) {
  final due = s.dueAt;
  return s.name.slot.isFull || due == null || !due.isAfter(DateTime.now())
      ? null
      : due;
}

/// "Chốt ca", hoặc "Chốt ca từ 17:30" khi chưa tới giờ. Vẫn bấm được: vào đếm hàng trước và
/// ghi khoản chi, máy chủ chỉ nhận chốt từ giờ đó.
String _closeLabel(ShiftInfo s) {
  final at = _waitUntil(s);
  return at == null ? 'Chốt ca' : 'Chốt ca từ ${time(at)}';
}

/// Ca cả ngày chốt vào sáng hôm sau: ca mang ngày hôm nay thì sáng mai mới chốt được.
/// Ca sáng và ca tối theo giờ máy chủ báo ([ShiftInfo.dueAt]).
String _closeNote(ShiftInfo s) {
  if (!s.name.slot.isFull) {
    final at = _waitUntil(s);
    return at == null
        ? 'Đã tới lúc chốt ca này.'
        : 'Chốt được từ ${_openedAt(at)}.';
  }
  final today = DateUtils.dateOnly(DateTime.now());
  return DateUtils.dateOnly(s.name.workDate).isBefore(today)
      ? 'Đã tới lúc chốt ca này, nên chốt trước 7 giờ sáng.'
      : 'Chốt ca này vào sáng mai, trước 7 giờ.';
}

/// "06:12 hôm nay", "21:15 hôm qua", "05:30 ngày mai", "21:15 ngày 05/12".
String _openedAt(DateTime at) {
  final today = DateUtils.dateOnly(DateTime.now());
  final day = DateUtils.dateOnly(at);
  final when = day == today
      ? 'hôm nay'
      : day == DateUtils.addDaysToDate(today, -1)
      ? 'hôm qua'
      : day == DateUtils.addDaysToDate(today, 1)
      ? 'ngày mai'
      : 'ngày ${dayMonth(at)}';
  return '${time(at)} $when';
}

String _phoneNote(_ShiftData d) {
  final prev = d.lastClosed;
  final note = _closeNote(d.shift);
  return prev == null
      ? note
      : 'Ca mở ngay sau khi chốt ${prev.name.shortInline}. $note';
}

String _tabletNote(_ShiftData d) {
  final prev = d.lastClosed;
  final opened = d.shift.openedAt;
  final note = _closeNote(d.shift);
  if (opened == null) return note;
  return prev == null
      ? 'Mở lúc ${time(opened)}. $note'
      : 'Mở lúc ${time(opened)} sau khi chốt ${prev.name.shortInline}. $note';
}

List<ShiftStat> _stats(ShiftStats s, {required bool tablet}) => [
  ShiftStat('Số đơn', '${s.ordersCount} đơn', 'trong ca này'),
  ShiftStat(
    'Doanh thu',
    money(s.revenue),
    s.newDebt > 0 ? 'gồm ${money(s.newDebt)} ghi nợ' : 'gồm cả ghi nợ',
  ),
  ShiftStat(
    'Tiền đã thu',
    money(s.collected),
    '${tablet ? 'cộng' : 'gồm'} ${money(s.debtCollected)} thu nợ',
  ),
  ShiftStat('Lợi nhuận của vựa', money(s.profit), 'doanh thu trừ giá cho lái'),
];

/// Lô chưa có giá cho lái chưa được tính vào lợi nhuận.
Widget? _missingBaoNote(ShiftStats s) => s.lotsMissingBaoPrice > 0
    ? Callout(
        'Lợi nhuận chưa tính ${s.lotsMissingBaoPrice} lô chưa có giá cho lái. '
        'Thương lái về giá cho lái xong thì số này tự cập nhật.',
        tone: CalloutTone.warn,
      )
    : null;

String _dateTime(DateTime? d) => d == null ? '' : '${dayMonth(d)} ${time(d)}';

/// Hao hụt của ca theo từng đơn vị gốc: "4 kg, 2 bó".
String _shrink(ShiftInfo s) => s.shrinkLabel;

const _openTag = StatusTag('Đang mở', tone: TagTone.blue, dot: true);
const _closedTag = StatusTag('Đã chốt', tone: TagTone.success, dot: true);
const _pendingTag = StatusTag('Chờ xác nhận', tone: TagTone.warn, dot: true);
const _confirmedTag = StatusTag(
  'Đã xác nhận',
  tone: TagTone.success,
  dot: true,
);

/// Nhãn của ca đã chốt: chờ thương lái xác nhận hay đã xác nhận.
/// Máy chủ cũ chưa trả `confirm_status` thì vẫn ghi "Đã chốt".
StatusTag _closedTagOf(ShiftInfo s) => s.isConfirmed
    ? _confirmedTag
    : s.isPendingConfirm
    ? _pendingTag
    : _closedTag;

// ---------------------------------------------------------------- Điện thoại

class _PhoneBody extends StatelessWidget {
  const _PhoneBody({required this.data, required this.footer});
  final _ShiftData data;

  /// Dòng cuối danh sách: đang tải trang sau của các ca trước, hoặc nút "Thử lại".
  final Widget footer;

  @override
  Widget build(BuildContext context) {
    final c = data.shift;
    final history = data.history;
    final missing = _missingBaoNote(data.stats);
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      children: [
        AppCard(
          padding: const EdgeInsets.fromLTRB(14, 14, 14, 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  const ClockTile(size: 44, iconSize: 22, radius: AppRadius.lg),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          c.name.title,
                          style: AppText.s(17, w: AppText.semibold, lh: 23),
                        ),
                        if (c.openedAt != null)
                          Text(
                            'Mở lúc ${_openedAt(c.openedAt!)}',
                            style: AppText.s(
                              12.5,
                              c: AppColors.textSecondary,
                              lh: 17,
                            ),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 8),
                  _openTag,
                ],
              ),
              const SizedBox(height: 11.5),
              Text(
                _phoneNote(data),
                style: AppText.s(13.5, c: AppColors.textLabel, lh: 19.5),
              ),
              const SizedBox(height: 12.5),
              AppButton(
                label: _closeLabel(c),
                icon: AppIcons.check,
                expand: true,
                onPressed: () => _startClosing(context),
              ),
            ],
          ),
        ),
        const SizedBox(height: 12),
        ShiftStatGrid(
          items: _stats(data.stats, tablet: false),
          columns: 2,
          tablet: false,
        ),
        if (missing != null) ...[const SizedBox(height: 12), missing],
        const SizedBox(height: 12),
        AppCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(14, 11, 14, 5),
                child: Text(
                  'Các ca trước',
                  style: AppText.s(16.5, w: AppText.semibold, lh: 24),
                ),
              ),
              if (history.isEmpty)
                const _NoHistory()
              else
                for (var i = 0; i < history.length; i++) ...[
                  if (i > 0) const HDivider(),
                  _PhoneHistoryRow(shift: history[i]),
                ],
            ],
          ),
        ),
        footer,
      ],
    );
  }
}

class _PhoneHistoryRow extends StatelessWidget {
  const _PhoneHistoryRow({required this.shift});
  final ShiftInfo shift;

  @override
  Widget build(BuildContext context) {
    final by = shift.closedBy;
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 12.5, 14, 13.5),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  shift.name.short,
                  style: AppText.s(15, w: AppText.semibold, lh: 22),
                ),
              ),
              _closedTagOf(shift),
            ],
          ),
          const SizedBox(height: 5),
          Row(
            children: [
              Expanded(
                child: Text(
                  '${shift.ordersCount} đơn'
                  '${shift.expensesTotal > 0 ? ', chi ${money(shift.expensesTotal)}' : ''}'
                  ', hao hụt ${_shrink(shift)}',
                  style: AppText.s(13.5, c: AppColors.textLabel, lh: 19.5),
                ),
              ),
              Text(
                money(shift.revenue),
                style: AppText.s(13.5, w: AppText.semibold, lh: 19.5),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            'Chốt ${_dateTime(shift.closedAt)}${by == null ? '' : ', $by'}',
            style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
          ),
          if (shift.handInLabel.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              shift.handInLabel,
              style: AppText.s(
                12.5,
                c: shift.confirmDiffLabel.isEmpty
                    ? AppColors.textSecondary
                    : AppColors.danger,
                lh: 18,
              ),
            ),
          ],
          if (shift.closeNote case final note?) ...[
            const SizedBox(height: 2),
            Text(
              'Ghi chú chốt ca: $note',
              style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
            ),
          ],
          if (shift.isConfirmed && shift.confirmNote != null) ...[
            const SizedBox(height: 2),
            Text(
              'Ghi chú của thương lái: ${shift.confirmNote}',
              style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
            ),
          ],
        ],
      ),
    );
  }
}

class _NoHistory extends StatelessWidget {
  const _NoHistory();

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(20, 8, 20, 18),
    child: Text(
      'Chưa có ca nào đã chốt.',
      style: AppText.s(14, c: AppColors.textSecondary, lh: 20.5),
    ),
  );
}

// ---------------------------------------------------------------- Tablet

class _TabletBody extends StatelessWidget {
  const _TabletBody({required this.data, required this.footer});
  final _ShiftData data;

  /// Dòng cuối danh sách: đang tải trang sau của các ca trước, hoặc nút "Thử lại".
  final Widget footer;

  @override
  Widget build(BuildContext context) {
    final c = data.shift;
    final history = data.history;
    final twoShifts = history.any((s) => !s.name.slot.isFull);
    final missing = _missingBaoNote(data.stats);
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
      children: [
        AppCard(
          padding: const EdgeInsets.fromLTRB(20, 18, 20, 18),
          child: Row(
            children: [
              const ClockTile(size: 52, iconSize: 26, radius: AppRadius.card),
              const SizedBox(width: 18),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: Text(
                            c.name.title,
                            style: AppText.s(18, w: AppText.semibold, lh: 24.5),
                          ),
                        ),
                        const SizedBox(width: 10.5),
                        _openTag,
                      ],
                    ),
                    Text(
                      _tabletNote(data),
                      style: AppText.s(
                        15,
                        c: AppColors.textSecondary,
                        lh: 20.5,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 16),
              AppButton(
                label: _closeLabel(c),
                icon: AppIcons.check,
                height: 52,
                onPressed: () => _startClosing(context),
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        ShiftStatGrid(
          items: _stats(data.stats, tablet: true),
          columns: 4,
          tablet: true,
        ),
        if (missing != null) ...[const SizedBox(height: 14), missing],
        const SizedBox(height: 14),
        AppCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 13, 20, 15),
                child: Text(
                  'Các ca trước',
                  style: AppText.s(16.5, w: AppText.semibold, lh: 24),
                ),
              ),
              if (history.isEmpty)
                const _NoHistory()
              else
                AppTable(
                  bordered: false,
                  rowHeight: 51.5,
                  columns: [
                    // "Sáng 14/12" dài hơn "Ca 14/12": lấy bớt chỗ của cột Người chốt.
                    TableCol('Ca', flex: twoShifts ? 152 : 124),
                    const TableCol('Trạng thái', flex: 128),
                    const TableCol('Mở lúc', flex: 142),
                    const TableCol('Chốt lúc', flex: 142),
                    TableCol('Người chốt', flex: twoShifts ? 159 : 187),
                    const TableCol('Số đơn', flex: 81, align: TextAlign.right),
                    const TableCol(
                      'Doanh thu',
                      flex: 147,
                      align: TextAlign.right,
                    ),
                    const TableCol(
                      'Tổng chi',
                      flex: 127,
                      align: TextAlign.right,
                    ),
                    const TableCol(
                      'Tiền nộp',
                      flex: 147,
                      align: TextAlign.right,
                    ),
                    const TableCol('Hao hụt', flex: 97, align: TextAlign.right),
                  ],
                  rows: [
                    for (final s in history)
                      [
                        Text(
                          // Cột hẹp và đã có tiêu đề "Ca": "Sáng 14/12" vừa một dòng.
                          s.name.slot.isFull ? s.name.short : s.name.cell,
                          style: AppText.s(15, w: AppText.semibold, lh: 22),
                        ),
                        _closedTagOf(s),
                        _cellText(_dateTime(s.openedAt)),
                        _cellText(_dateTime(s.closedAt)),
                        _CloserCell(shift: s),
                        _cellText('${s.ordersCount}'),
                        _cellText(money(s.revenue)),
                        _cellText(
                          s.expensesTotal > 0 ? money(s.expensesTotal) : '0đ',
                        ),
                        _HandInCell(shift: s),
                        _cellText(_shrink(s)),
                      ],
                  ],
                ),
            ],
          ),
        ),
        footer,
      ],
    );
  }

  static Widget _cellText(String text) => Text(
    text,
    maxLines: 1,
    overflow: TextOverflow.ellipsis,
    style: AppText.s(15, lh: 22),
  );
}

/// Ô "Người chốt" của bảng ca trước: tên người chốt, dưới là ghi chú chốt ca nếu có. Ghi chú dài
/// thì cắt một dòng, nhấn giữ (hoặc rê chuột) để đọc hết.
class _CloserCell extends StatelessWidget {
  const _CloserCell({required this.shift});
  final ShiftInfo shift;

  @override
  Widget build(BuildContext context) {
    final note = shift.closeNote;
    final name = _TabletBody._cellText(shift.closedBy ?? '');
    if (note == null) return name;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        name,
        Tooltip(
          message: note,
          child: Text(
            note,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(12, c: AppColors.textSecondary, lh: 16),
          ),
        ),
      ],
    );
  }
}

/// Ô "Tiền nộp" của bảng ca trước: chờ xác nhận thì ghi tiền phải nộp, đã xác nhận
/// thì ghi tiền thương lái thực nhận, kèm dòng "thiếu ..." khi hai số khác nhau.
class _HandInCell extends StatelessWidget {
  const _HandInCell({required this.shift});
  final ShiftInfo shift;

  @override
  Widget build(BuildContext context) {
    final amount = shift.isConfirmed
        ? shift.receivedAmount
        : shift.isPendingConfirm
        ? (shift.dueAmount ?? shift.collected)
        : null;
    final diff = shift.confirmDiffLabel;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.end,
      children: [
        Text(
          amount == null ? '' : money(amount),
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: AppText.s(15, lh: diff.isEmpty ? 22 : 20),
        ),
        if (diff.isNotEmpty)
          Text(
            diff,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(12, c: AppColors.danger, lh: 16),
          ),
      ],
    );
  }
}

// ---------------------------------------------------------------- Đang tải

class _Loading extends StatelessWidget {
  const _Loading({required this.tablet});
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final heights = tablet
        ? const [90.0, 96.5, 246.5]
        : const [185.0, 169.5, 240.0];
    return ListView(
      padding: tablet
          ? const EdgeInsets.fromLTRB(20, 16, 20, 20)
          : const EdgeInsets.fromLTRB(16, 14, 16, 16),
      children: [
        for (var i = 0; i < heights.length; i++) ...[
          if (i > 0) SizedBox(height: tablet ? 14 : 12),
          Skeleton(height: heights[i], radius: AppRadius.card),
        ],
      ],
    );
  }
}
