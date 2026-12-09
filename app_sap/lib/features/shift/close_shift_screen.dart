import 'package:flutter/material.dart';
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

/// F02 Chốt ca, đếm tồn: bảng đếm từ `GET /shifts/current/count-sheet`, app điền sẵn
/// số trên sổ, chỉ sửa lô đếm thấy khác. Bấm "Chốt ca" mở F03 (hộp xác nhận, không hoàn tác).
///
/// - Điện thoại: mỗi lô một thẻ; lô hao hụt có viền cam và ô ghi chú.
/// - Tablet: bảng lô (Sản phẩm và lô, Tồn trên sổ, Tồn đếm được, Hao hụt, Ghi chú hao hụt).
///
/// [openConfirm]: mở sẵn F03 sau khi tải xong bảng (đường dẫn `/ca/chot/xac-nhan`).
/// Xem trạng thái phụ: `/ca/chot?demo=loading`, `/ca/chot/xac-nhan?demo=saving`.
class CloseShiftScreen extends StatefulWidget {
  const CloseShiftScreen({super.key, this.openConfirm = false});

  final bool openConfirm;

  @override
  State<CloseShiftScreen> createState() => _CloseShiftScreenState();
}

class _CloseShiftScreenState extends State<CloseShiftScreen> {
  final _model = CountSheetModel();
  final _countControllers = <int, TextEditingController>{};
  final _noteControllers = <int, TextEditingController>{};

  bool _started = false;
  bool _confirmOpened = false;
  bool _showAll = false;

  /// Đã bấm "Chốt ca" một lần: tô đỏ các ô còn thiếu.
  bool _validated = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    final demo = demoStateOf(GoRouterState.of(context).uri);
    // Khung "đang tải" chỉ là giao diện, không gọi API.
    if (demo != DemoState.loading) _load();
  }

  Future<void> _load() async {
    await _model.load();
    if (!mounted || _model.error != null) return;
    if (widget.openConfirm && !_confirmOpened) {
      _confirmOpened = true;
      _onClose(fromRoute: true);
    }
  }

  @override
  void dispose() {
    for (final c in [..._countControllers.values, ..._noteControllers.values]) {
      c.dispose();
    }
    _model.dispose();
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

  void _reveal(LotCount? lot) {
    if (lot != null && !_visibleLots.contains(lot)) _showAll = true;
  }

  Future<void> _onClose({bool fromRoute = false}) async {
    FocusScope.of(context).unfocus();
    final problem = _model.firstProblem();
    if (problem != null) {
      setState(() {
        _validated = true;
        _reveal(problem.$1);
      });
      showToast(context, problem.$2);
      return;
    }

    final demo = demoStateOf(GoRouterState.of(context).uri);
    final result = await showCenterDialog<Object>(
      context,
      builder: (context) =>
          _CloseConfirmDialog(model: _model, saving: demo == DemoState.saving),
    );
    if (!mounted) return;

    switch (result) {
      case final CloseShiftResult r:
        final c = r.closed;
        final loss = _model.lossText;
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
        await _model.applyStockChanged(e);
        if (!mounted) return;
        // Xóa số đếm cũ của các lô phải đếm lại.
        for (final l in _lots.where((l) => l.needsRecount)) {
          _countControllers[l.lotId]?.text = '';
        }
        setState(() {
          _validated = true;
          for (final l in _lots.where((l) => l.needsRecount)) {
            _reveal(l);
          }
        });
        showToast(context, e.message);
      case 'COUNT_OUT_OF_RANGE' || 'SHRINK_NOTE_REQUIRED':
        final lot = _model.applyLotError(e);
        setState(() {
          _validated = true;
          _reveal(lot);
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
    return ListenableBuilder(
      listenable: _model,
      builder: (context, _) {
        final tablet = isTablet(context);
        final workDate =
            _model.sheet?.shift.workDate ?? AppSession.instance.shiftDate;
        final error = demo == DemoState.loading ? null : _model.error;
        final loading =
            demo == DemoState.loading ||
            (error == null && (_model.loading || _model.sheet == null));
        final ready = !loading && error == null;

        final Widget body;
        if (loading) {
          body = _Loading(tablet: tablet);
        } else if (error != null) {
          body = LoadErrorView(error: error, onRetry: _load);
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
      },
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
    onChanged: (v) => _model.setCounted(l, CountField.parseQty(v)),
  );

  Widget _noteField(LotCount l, {String? hint}) => CountField(
    controller: _noteOf(l),
    hint: hint,
    tone: _noteTone(l),
    textInputAction: TextInputAction.next,
    onChanged: (v) => _model.setNote(l, v),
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
          child: _info,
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
                      TableCol('Sản phẩm và lô', flex: 180),
                      TableCol(
                        'Tồn trên sổ',
                        flex: 133,
                        align: TextAlign.right,
                      ),
                      TableCol('Tồn đếm được', flex: 218),
                      TableCol('Hao hụt', flex: 103, align: TextAlign.right),
                      TableCol('Ghi chú hao hụt', flex: 412),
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
      Column(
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
class _CloseConfirmDialog extends StatefulWidget {
  const _CloseConfirmDialog({required this.model, this.saving = false});

  final CountSheetModel model;

  /// `?demo=saving`: nút "Chốt ca" đang lưu.
  final bool saving;

  @override
  State<_CloseConfirmDialog> createState() => _CloseConfirmDialogState();
}

class _CloseConfirmDialogState extends State<_CloseConfirmDialog> {
  late bool _saving = widget.saving;

  Future<void> _confirm() async {
    setState(() => _saving = true);
    Object result;
    try {
      result = await widget.model.close();
    } on ApiException catch (e) {
      result = e;
    }
    if (!mounted) return;
    Navigator.of(context).pop(result);
  }

  @override
  Widget build(BuildContext context) {
    final model = widget.model;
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
            'Ca ngày ${dayMonth(_nextShiftDate(workDate))} tự mở ngay.',
        lines: [
          SummaryLine('Số đơn trong ca', '${sheet.ordersCount} đơn'),
          SummaryLine('Doanh thu', money(sheet.revenue)),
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
