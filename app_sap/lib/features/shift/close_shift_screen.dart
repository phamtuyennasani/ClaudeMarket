import '../../widgets/product_photo.dart';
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
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../auth/widgets/icon_dialog.dart';
import 'shift_api.dart';
import 'shift_data.dart';
import 'widgets/count_field.dart';
import 'widgets/shift_parts.dart';

/// F02 Chốt ca, đếm tồn: bảng đếm từ `GET /shifts/current/count-sheet`, app điền sẵn
/// số trên sổ, chỉ sửa lô đếm thấy khác. Bấm "Chốt ca" mở F03 (hộp xác nhận, không hoàn tác).
///
/// - Điện thoại: mỗi lô một thẻ; lô hao hụt có viền cam và ô ghi chú.
/// - Tablet: bảng lô (Sản phẩm và lô, Tồn trên sổ, Tồn đếm được, Hao hụt, Ghi chú hao hụt).
///
/// [openConfirm]: mở sẵn F03 sau khi tải xong bảng (đường dẫn `/ca/chot/xac-nhan`).
/// Xem trạng thái phụ: `/ca/chot?demo=loading`, `/ca/chot/xac-nhan?demo=saving`.
class CloseShiftScreen extends ConsumerStatefulWidget {
  const CloseShiftScreen({super.key, this.openConfirm = false});

  final bool openConfirm;

  @override
  ConsumerState<CloseShiftScreen> createState() => _CloseShiftScreenState();
}

class _CloseShiftScreenState extends ConsumerState<CloseShiftScreen> {
  /// Bảng đếm của riêng màn này (khóa của [countSheetProvider]).
  late final _provider = countSheetProvider(this);
  final _countControllers = <int, TextEditingController>{};
  final _noteControllers = <int, TextEditingController>{};

  /// Bảng đếm của lần dựng này (gán ở đầu [build]).
  CountSheetModel _model = const CountSheetModel();

  bool _confirmOpened = false;
  bool _showAll = false;

  /// Đã bấm "Chốt ca" một lần: tô đỏ các ô còn thiếu.
  bool _validated = false;

  CountSheetNotifier get _notifier => ref.read(_provider.notifier);

  @override
  void dispose() {
    for (final c in [..._countControllers.values, ..._noteControllers.values]) {
      c.dispose();
    }
    super.dispose();
  }

  TextEditingController _countOf(LotCount lot) => _countControllers.putIfAbsent(
    lot.lotId,
    () => TextEditingController(text: CountField.formatQty(lot.countedQty)),
  );

  TextEditingController _noteOf(LotCount lot) => _noteControllers.putIfAbsent(
    lot.lotId,
    () => TextEditingController(text: lot.note),
  );

  List<LotCount> get _lots => _model.lots;

  List<LotCount> get _visibleLots =>
      _showAll || _lots.length <= CountSheetModel.firstPage
      ? _lots
      : _lots.sublist(0, CountSheetModel.firstPage);

  int get _hiddenCount => _lots.length - _visibleLots.length;

  /// Lô [lot] đang nằm sau nút "Xem thêm" thì mở hết bảng [lots].
  void _reveal(List<LotCount> lots, LotCount? lot) {
    if (lot == null) return;
    final i = lots.indexWhere((l) => l.lotId == lot.lotId);
    if (i < 0 || i >= CountSheetModel.firstPage) _showAll = true;
  }

  Future<void> _onClose({bool fromRoute = false}) async {
    FocusScope.of(context).unfocus();
    final model = ref.read(_provider);
    final problem = model.firstProblem();
    if (problem != null) {
      setState(() {
        _validated = true;
        _reveal(model.lots, problem.$1);
      });
      showToast(context, problem.$2);
      return;
    }

    final demo = demoStateOf(GoRouterState.of(context).uri);
    final result = await showCenterDialog<Object>(
      context,
      builder: (context) => _CloseConfirmDialog(
        provider: _provider,
        saving: demo == DemoState.saving,
      ),
    );
    if (!mounted) return;

    switch (result) {
      case final CloseShiftResult r:
        final c = r.closed;
        final loss = ref.read(_provider).lossText;
        showToast(
          context,
          'Đã chốt ca ${dayMonth(c.workDate)}: ${c.ordersCount} đơn, '
          'doanh thu ${money(c.revenue)}'
          '${loss.isEmpty ? ', không hao hụt' : ', hao hụt $loss'}. '
          'Ca ${dayMonth(r.current.workDate)} đã mở.',
        );
        context.go('/ca');
      case final ApiException e:
        await _onCloseError(e);
      default:
        // Đóng hộp mở từ đường dẫn /ca/chot/xac-nhan thì về màn đếm tồn,
        // trừ khi hộp đóng vì người dùng đã chuyển sang trang khác.
        if (fromRoute && currentPath(context) == '/ca/chot/xac-nhan') {
          goBack(context, '/ca/chot');
        }
    }
  }

  Future<void> _onCloseError(ApiException e) async {
    switch (e.code) {
      case 'STOCK_CHANGED':
        await _notifier.applyStockChanged(e);
        if (!mounted) return;
        final lots = ref.read(_provider).lots;
        // Xóa số đếm cũ của các lô phải đếm lại.
        for (final l in lots.where((l) => l.needsRecount)) {
          _countControllers[l.lotId]?.text = '';
        }
        setState(() {
          _validated = true;
          for (final l in lots.where((l) => l.needsRecount)) {
            _reveal(lots, l);
          }
        });
        showToast(context, e.message);
      case 'COUNT_OUT_OF_RANGE' || 'SHRINK_NOTE_REQUIRED':
        final lot = _notifier.applyLotError(e);
        setState(() {
          _validated = true;
          _reveal(ref.read(_provider).lots, lot);
        });
        showToast(context, e.message);
      default:
        // Mất mạng (bấm lại sẽ gửi đúng mã cũ), ca chưa tới ngày chốt (SHIFT_NOT_DUE)...
        showApiError(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final demo = demoStateOf(GoRouterState.of(context).uri);
    final tablet = isTablet(context);
    if (demo == DemoState.loading) {
      // Khung "đang tải" chỉ là giao diện, không gọi API.
      _model = const CountSheetModel();
    } else {
      if (widget.openConfirm) {
        // Tải xong bảng thì mở sẵn hộp xác nhận (đường dẫn /ca/chot/xac-nhan).
        ref.listen(
          _provider.select(
            (m) => m.sheet != null && !m.loading && m.error == null,
          ),
          (_, loaded) {
            if (!loaded || _confirmOpened) return;
            _confirmOpened = true;
            _onClose(fromRoute: true);
          },
        );
      }
      _model = ref.watch(_provider);
    }
    final workDate =
        _model.sheet?.shift.workDate ??
        ref.watch(sessionProvider.select((s) => s.shiftDate));
    final error = demo == DemoState.loading ? null : _model.error;
    final loading =
        demo == DemoState.loading ||
        (error == null && (_model.loading || _model.sheet == null));
    final ready = !loading && error == null;

    final Widget body;
    if (loading) {
      body = _Loading(tablet: tablet);
    } else if (error != null) {
      body = LoadErrorView(error: error, onRetry: _notifier.load);
    } else {
      body = tablet ? _tabletBody() : _phoneBody();
    }

    return AppPage(
      tab: NavTab.shift,
      title: workDate == null
          ? 'Chốt ca'
          : 'Chốt ca ngày ${dayMonth(workDate)}',
      subtitle: tablet
          ? 'App điền sẵn số trên sổ. Chỉ sửa những lô đếm thấy khác.'
          : 'App điền sẵn số trên sổ, chỉ sửa lô khác',
      onBack: () => goBack(context, '/ca'),
      background: tablet ? AppColors.bg : Colors.white,
      tabletActions: [
        AppButton(
          label: 'Quay lại',
          icon: AppIcons.back,
          variant: ButtonVariant.secondary,
          height: 44,
          fontSize: 14,
          padding: const EdgeInsets.symmetric(horizontal: 14),
          onPressed: () => goBack(context, '/ca'),
        ),
        const SizedBox(width: 10),
        const ShiftChip(),
        const SizedBox(width: 10),
        const StaffChip(),
      ],
      phoneBottom: ready ? _phoneBottom() : null,
      body: body,
    );
  }

  // ---------------------------------------------------------------- chung

  Widget get _info {
    final n = _model.recountCount;
    if (n > 0) {
      return Callout(
        'Số trên sổ của $n lô đã đổi vì có đơn hoặc phiếu mới trong lúc đếm. '
        'Đếm lại các lô ghi "Đếm lại" rồi bấm Chốt ca.',
        tone: CalloutTone.warn,
      );
    }
    return const Callout(
      'Vẫn bán hàng được trong lúc đếm. Nếu số trên sổ thay đổi vì có đơn mới, '
      'app sẽ báo để đếm lại lô đó.',
      tone: CalloutTone.info,
    );
  }

  /// Tiền của ca ở đầu màn đếm. Tổng doanh thu là số nộp về đầu mối: tiền khách trả cho
  /// đơn mới trong ca cộng tiền khách trả nợ cũ, trừ tiền trả lại khách; cùng số đó tách
  /// thành phần thu tiền mặt và phần thu chuyển khoản. Máy chủ cũ chưa tách khoản nào thì
  /// bỏ khoản đó. Số tính lúc mở màn; đơn bán thêm trong lúc đếm thì máy chủ vẫn tính đủ
  /// lúc chốt.
  Widget _money(CountSheet s, {required bool tablet}) {
    final split = s.salesPaid != null;
    if (tablet) {
      final items = [
        ShiftStat(
          'Tổng doanh thu',
          money(s.collected),
          s.cashRefunded > 0
              ? 'đã trừ ${money(s.cashRefunded)} trả lại khách'
              : 'nộp về đầu mối sau khi chốt',
        ),
        if (split) ...[
          ShiftStat(
            'Tiền đơn mới',
            money(s.salesPaid!),
            'khách trả cho đơn trong ca',
          ),
          ShiftStat(
            'Tiền thu nợ',
            money(s.debtCollected),
            'khách trả nợ cũ trong ca',
          ),
        ],
        if (s.byMethod) ...[
          ShiftStat(
            'Thu tiền mặt',
            money(s.cashCollected!),
            'tiền mặt sạp đang giữ',
          ),
          ShiftStat(
            'Thu chuyển khoản',
            money(s.transferCollected!),
            'khách đã chuyển khoản',
          ),
        ],
      ];
      return ShiftStatGrid(items: items, columns: items.length, tablet: true);
    }
    return SummaryBox(
      emphasisSize: 18,
      lines: [
        SummaryLine('Tổng doanh thu', money(s.collected), emphasis: true),
        if (split) ...[
          SummaryLine('Tiền đơn mới', money(s.salesPaid!)),
          SummaryLine('Tiền thu nợ', money(s.debtCollected)),
          if (s.cashRefunded > 0)
            SummaryLine('Trả lại khách', 'trừ ${money(s.cashRefunded)}'),
        ],
        if (s.byMethod) ...[
          SummaryLine('Thu tiền mặt', money(s.cashCollected!)),
          SummaryLine('Thu chuyển khoản', money(s.transferCollected!)),
        ],
      ],
    );
  }

  CountFieldTone _countTone(LotCount l) {
    if (l.isOver || (_validated && l.isEmpty)) return CountFieldTone.error;
    if (l.serverError != null && !l.needsNote) return CountFieldTone.error;
    if (l.hasLoss || l.recount) return CountFieldTone.attention;
    return CountFieldTone.normal;
  }

  CountFieldTone _noteTone(LotCount l) =>
      l.needsNote && (_validated || l.serverError != null)
      ? CountFieldTone.error
      : CountFieldTone.normal;

  Widget _countField(LotCount l) => CountField(
    controller: _countOf(l),
    number: true,
    tone: _countTone(l),
    textInputAction: TextInputAction.next,
    onChanged: (v) => _notifier.setCounted(l.lotId, CountField.parseQty(v)),
  );

  Widget _noteField(LotCount l, {String? hint}) => CountField(
    controller: _noteOf(l),
    hint: hint,
    tone: _noteTone(l),
    textInputAction: TextInputAction.next,
    onChanged: (v) => _notifier.setNote(l.lotId, v),
  );

  /// Câu báo dưới thẻ lô (điện thoại): đếm vượt sổ hoặc lỗi máy chủ.
  String? _lotHint(LotCount l) {
    if (l.isOver) {
      return 'Số đếm phải từ 0 tới ${qty(l.bookQty)} ${l.baseUnit}. '
          'Nếu thừa hàng, báo đầu mối điều chỉnh tồn.';
    }
    return l.serverError;
  }

  static const _noLots = Padding(
    padding: EdgeInsets.symmetric(vertical: 24),
    child: Center(child: Text('Sạp không còn lô nào còn hàng để đếm.')),
  );

  // ---------------------------------------------------------------- điện thoại

  Widget _phoneBody() {
    final lots = _visibleLots;
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      children: [
        _money(_model.sheet!, tablet: false),
        const SizedBox(height: 10),
        _info,
        if (lots.isEmpty) _noLots,
        for (final l in lots) ...[const SizedBox(height: 10), _phoneLotCard(l)],
        if (_hiddenCount > 0) ...[
          const SizedBox(height: 10),
          AppButton(
            label: 'Xem thêm $_hiddenCount lô',
            variant: ButtonVariant.secondary,
            expand: true,
            onPressed: () => setState(() => _showAll = true),
          ),
        ],
      ],
    );
  }

  Widget _phoneLotCard(LotCount l) {
    final strong = AppText.s(
      13.5,
      w: AppText.semibold,
      c: AppColors.danger,
      lh: 19.5,
    );
    final quiet = AppText.s(13, c: AppColors.textSecondary, lh: 19);
    final Widget status;
    if (l.needsRecount) {
      status = Text('Đếm lại', style: strong.copyWith(color: AppColors.badge));
    } else if (l.isEmpty) {
      status = Text('Chưa đếm', style: quiet);
    } else if (l.isOver) {
      status = Text('Quá số trên sổ', style: strong);
    } else if (l.hasLoss) {
      status = Text('Hao hụt ${qty(l.lossQty)} ${l.baseUnit}', style: strong);
    } else {
      status = Text(l.recount ? 'Đã đếm lại' : 'Khớp sổ', style: quiet);
    }

    Widget labelled(String label, Widget field) => Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppText.s(12, c: AppColors.textSecondary, lh: 17.5)),
        const SizedBox(height: 4),
        field,
      ],
    );

    final hint = _lotHint(l);
    return AppCard(
      attention: l.hasLoss || l.isOver || l.recount,
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: ThumbRow(
                  name: l.productName,
                  url: l.imageUrl,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        l.productName,
                        style: AppText.s(15, w: AppText.semibold, lh: 19.5),
                      ),
                      Text(
                        'Lô nhận ${dayMonth(l.receivedAt)}, trên sổ ${qty(l.bookQty)} ${l.baseUnit}',
                        style: AppText.s(
                          12.5,
                          c: AppColors.textSecondary,
                          lh: 16.5,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(width: 8),
              status,
            ],
          ),
          const SizedBox(height: 10),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              SizedBox(
                width: 118,
                child: labelled('Tồn đếm được, ${l.baseUnit}', _countField(l)),
              ),
              if (l.hasLoss) ...[
                const SizedBox(width: 8),
                Expanded(child: labelled('Ghi chú hao hụt', _noteField(l))),
              ],
            ],
          ),
          if (hint != null) FieldHint(hint, error: true),
        ],
      ),
    );
  }

  Widget _phoneBottom() {
    final loss = _model.lossText;
    return PhoneActionBar(
      padding: const EdgeInsets.fromLTRB(16, 11.5, 16, 7),
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text.rich(
              TextSpan(
                children: [
                  TextSpan(
                    text: loss.isNotEmpty
                        ? '${_lots.length} lô, đang hao hụt $loss. '
                        : '${_lots.length} lô, chưa có hao hụt. ',
                    style: AppText.s(14, w: AppText.semibold, lh: 20.5),
                  ),
                  TextSpan(
                    text: 'Hao hụt không vượt quá tồn trên sổ.',
                    style: AppText.s(14, c: AppColors.textSecondary, lh: 20.5),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 10),
            AppButton(
              label: 'Chốt ca',
              icon: AppIcons.check,
              height: 54,
              expand: true,
              onPressed: _onClose,
            ),
          ],
        ),
      ],
    );
  }

  // ---------------------------------------------------------------- tablet

  Widget _tabletBody() {
    final lots = _visibleLots;
    final loss = _model.lossText;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _money(_model.sheet!, tablet: true),
              const SizedBox(height: 14),
              _info,
            ],
          ),
        ),
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(20, 14, 20, 14),
            child: Container(
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(AppRadius.card),
              ),
              foregroundDecoration: cardBorder(),
              clipBehavior: Clip.antiAlias,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  AppTable(
                    bordered: false,
                    rowHeight: 73,
                    attentionRows: {
                      for (var i = 0; i < lots.length; i++)
                        if (lots[i].hasLoss ||
                            lots[i].isOver ||
                            lots[i].recount)
                          i,
                    },
                    columns: const [
                      TableCol('Sản phẩm và lô', flex: 469),
                      TableCol(
                        'Tồn trên sổ',
                        flex: 249,
                        align: TextAlign.right,
                      ),
                      TableCol('Tồn đếm được', flex: 408),
                      TableCol('Hao hụt', flex: 193, align: TextAlign.right),
                      TableCol('Ghi chú hao hụt', flex: 772),
                    ],
                    rows: [for (final l in lots) _tabletRow(l)],
                  ),
                  if (lots.isEmpty) _noLots,
                  if (_hiddenCount > 0) ...[
                    const HDivider(),
                    InkWell(
                      onTap: () => setState(() => _showAll = true),
                      child: SizedBox(
                        height: 48,
                        child: Center(
                          child: Text(
                            'Xem thêm $_hiddenCount lô',
                            style: AppText.s(
                              14.5,
                              w: AppText.medium,
                              c: AppColors.primaryText,
                              lh: 21,
                            ),
                          ),
                        ),
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 0, 20, 16),
          child: Row(
            children: [
              Expanded(
                child: Text.rich(
                  TextSpan(
                    children: [
                      TextSpan(
                        text: 'Hiện ${lots.length} trên ${_lots.length} lô. ',
                        style: AppText.s(15, w: AppText.semibold, lh: 22),
                      ),
                      TextSpan(
                        text: loss.isNotEmpty
                            ? 'Hao hụt đang nhập: $loss. Hao hụt không vượt quá tồn trên sổ.'
                            : 'Chưa có hao hụt. Hao hụt không vượt quá tồn trên sổ.',
                        style: AppText.s(
                          15,
                          c: AppColors.textSecondary,
                          lh: 22,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(width: 16),
              AppButton(
                label: 'Chốt ca',
                icon: AppIcons.check,
                height: 52,
                onPressed: _onClose,
              ),
            ],
          ),
        ),
      ],
    );
  }

  List<Widget> _tabletRow(LotCount l) {
    final strong = AppText.s(
      15,
      w: AppText.semibold,
      c: AppColors.danger,
      lh: 22,
    );
    final quiet = AppText.s(15, c: AppColors.textSecondary, lh: 22);
    final Widget lossCell;
    if (l.needsRecount) {
      lossCell = Text(
        'Đếm lại',
        style: strong.copyWith(color: AppColors.badge),
      );
    } else if (l.isEmpty) {
      lossCell = Text('–', style: quiet);
    } else if (l.isOver) {
      lossCell = Text('Quá sổ', style: strong);
    } else if (l.hasLoss) {
      lossCell = Text('${qty(l.lossQty)} ${l.baseUnit}', style: strong);
    } else {
      lossCell = Text('0', style: quiet);
    }
    return [
      ThumbRow(
        name: l.productName,
        url: l.imageUrl,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              l.productName,
              style: AppText.s(15, w: AppText.semibold, lh: 19.5),
            ),
            Text(
              'Lô nhận ${dayMonth(l.receivedAt)}',
              style: AppText.s(12.5, c: AppColors.textSecondary, lh: 16.5),
            ),
          ],
        ),
      ),
      Text('${qty(l.bookQty)} ${l.baseUnit}', style: AppText.s(15, lh: 22)),
      Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          SizedBox(width: 100, child: _countField(l)),
          const SizedBox(width: 8),
          Text(
            l.baseUnit,
            style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
          ),
        ],
      ),
      lossCell,
      ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 250),
        child: _noteField(l, hint: 'Chỉ cần khi có hao hụt'),
      ),
    ];
  }
}

/// Ngày của ca tự mở sau khi chốt ca [workDate]: ngày kế tiếp, hoặc hôm nay nếu chốt muộn.
DateTime _nextShiftDate(DateTime workDate) {
  final today = DateUtils.dateOnly(DateTime.now());
  final next = DateUtils.addDaysToDate(DateUtils.dateOnly(workDate), 1);
  return next.isAfter(today) ? next : today;
}

/// F03 Xác nhận chốt ca: tóm tắt ca, nhắc không hoàn tác.
/// Bấm "Chốt ca" thì gửi `POST /shifts/current/close`; hộp đóng và trả về
/// [CloseShiftResult] khi xong, hoặc [ApiException] để màn đếm tồn báo lỗi.
class _CloseConfirmDialog extends ConsumerStatefulWidget {
  const _CloseConfirmDialog({required this.provider, this.saving = false});

  /// Bảng đếm của màn đã mở hộp này.
  final NotifierProvider<CountSheetNotifier, CountSheetModel> provider;

  /// `?demo=saving`: nút "Chốt ca" đang lưu.
  final bool saving;

  @override
  ConsumerState<_CloseConfirmDialog> createState() =>
      _CloseConfirmDialogState();
}

class _CloseConfirmDialogState extends ConsumerState<_CloseConfirmDialog> {
  late bool _saving = widget.saving;

  Future<void> _confirm() async {
    setState(() => _saving = true);
    Object result;
    try {
      result = await ref.read(widget.provider.notifier).close();
    } on ApiException catch (e) {
      result = e;
    }
    if (!mounted) return;
    Navigator.of(context).pop(result);
  }

  @override
  Widget build(BuildContext context) {
    final model = ref.watch(widget.provider);
    final sheet = model.sheet!;
    final workDate = sheet.shift.workDate;
    final loss = model.lossText;
    final (warnBg, warnFg) = StatusTag.colors(TagTone.warn);
    return PopScope(
      // Đang lưu thật thì không cho đóng; khung mẫu "đang lưu" thì vẫn đóng được.
      canPop: !_saving || widget.saving,
      child: IconDialog(
        icon: AppIcons.clock,
        iconBg: warnBg,
        iconColor: warnFg,
        title: 'Chốt ca ngày ${dayMonth(workDate)}?',
        message:
            'Sau khi chốt không sửa được đơn và lần thu nợ của ca này. '
            'Tổng doanh thu của ca nộp về đầu mối để đầu mối xác nhận. '
            'Ca ngày ${dayMonth(_nextShiftDate(workDate))} tự mở ngay.',
        lines: [
          SummaryLine('Số đơn trong ca', '${sheet.ordersCount} đơn'),
          // Cùng ba số ở đầu màn đếm; đầu mối đối chiếu theo hai khoản này lúc nhận tiền.
          SummaryLine('Tổng doanh thu', money(sheet.collected)),
          if (sheet.salesPaid != null) ...[
            SummaryLine('Tiền đơn mới', money(sheet.salesPaid!)),
            SummaryLine('Tiền thu nợ', money(sheet.debtCollected)),
            if (sheet.cashRefunded > 0)
              SummaryLine('Trả lại khách', 'trừ ${money(sheet.cashRefunded)}'),
          ],
          // Đầu mối nhận tiền mặt và đối chiếu tiền chuyển khoản riêng.
          if (sheet.byMethod) ...[
            SummaryLine('Thu tiền mặt', money(sheet.cashCollected!)),
            SummaryLine('Thu chuyển khoản', money(sheet.transferCollected!)),
          ],
          SummaryLine('Hao hụt', loss.isNotEmpty ? loss : 'Không có'),
        ],
        actions: [
          AppButton(
            label: 'Hủy',
            variant: ButtonVariant.secondary,
            onPressed: _saving ? null : () => Navigator.of(context).pop(),
          ),
          AppButton(label: 'Chốt ca', loading: _saving, onPressed: _confirm),
        ],
      ),
    );
  }
}

class _Loading extends StatelessWidget {
  const _Loading({required this.tablet});
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: tablet
          ? const EdgeInsets.fromLTRB(20, 14, 20, 20)
          : const EdgeInsets.fromLTRB(16, 14, 16, 16),
      children: [
        Skeleton(height: tablet ? 44.5 : 85, radius: AppRadius.lg),
        if (tablet) ...[
          const SizedBox(height: 14),
          const Skeleton(height: 478, radius: AppRadius.card),
        ] else
          for (var i = 0; i < 4; i++) ...[
            const SizedBox(height: 10),
            const Skeleton(height: 139, radius: AppRadius.card),
          ],
      ],
    );
  }
}
