import '../../widgets/product_photo.dart';
import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/offline/network.dart';
import '../../data/offline/outbox.dart';
import '../../data/session.dart';
import '../../data/shift_name.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../../widgets/offline_banner.dart' show kPendingPath, outboxOwners;
import '../auth/widgets/icon_dialog.dart';
import 'shift_api.dart';
import 'shift_data.dart';
import 'widgets/count_field.dart';
import 'widgets/shift_parts.dart';
import '../../widgets/supplier_text.dart';

/// F02 Chốt ca, đếm tồn: bảng đếm từ `GET /shifts/current/count-sheet`, app điền sẵn
/// số trên sổ, chỉ sửa lô đếm thấy khác. Vựa ghi thêm các khoản chi trong ca (bốc xếp,
/// cước xe, lương, khoản khác); tiền báo cáo là tổng doanh thu trừ tổng chi. Cuối màn là ô ghi
/// chú cho cả ca, không bắt buộc, về CRM cùng ca đã chốt.
/// Bấm "Chốt ca" mở F03 (hộp xác nhận, không hoàn tác). Bấm "Lưu nháp" thì gửi các khoản chi và
/// ghi chú đang nhập lên máy chủ mà chưa chốt: vựa ghi chi trong ngày, lúc chốt máy nào mở màn
/// này cũng có sẵn.
///
/// - Điện thoại: mỗi lô một thẻ, lô hao hụt có viền cam và ô ghi chú; khối "Chi trong ca"
///   ở cuối danh sách.
/// - Tablet: bảng lô (Sản phẩm và lô, Tồn trên sổ, Tồn đếm được, Hao hụt, Ghi chú hao hụt),
///   khối "Chi trong ca" dưới bảng.
///
/// Mất mạng thì bảng dựng trên máy từ bản chụp ([CountSheetModel.offlineAt]): đếm và ghi chi
/// trước được, số lưu nháp trên máy; chốt ca cần có mạng.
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
  final _fixedControllers = <ExpenseKind, TextEditingController>{};
  final _otherControllers = <int, _OtherControllers>{};

  /// Ô ghi chú cho cả ca; tạo khi bảng đã tải để điền sẵn ghi chú đã lưu nháp.
  TextEditingController? _closeNote;

  final _unpricedKey = GlobalKey();
  final _phoneScroll = ScrollController();

  /// Bảng đếm của lần dựng này (gán ở đầu [build]).
  CountSheetModel _model = const CountSheetModel();

  bool _confirmOpened = false;
  bool _showAll = false;

  /// Đã bấm "Chốt ca" một lần: tô đỏ các ô còn thiếu.
  bool _validated = false;

  CountSheetNotifier get _notifier => ref.read(_provider.notifier);

  @override
  void dispose() {
    for (final c in [
      ..._countControllers.values,
      ..._noteControllers.values,
      ..._fixedControllers.values,
    ]) {
      c.dispose();
    }
    for (final c in _otherControllers.values) {
      c.dispose();
    }
    _closeNote?.dispose();
    _phoneScroll.dispose();
    super.dispose();
  }

  TextEditingController _fixedOf(ExpenseKind kind) =>
      _fixedControllers.putIfAbsent(kind, () {
        final v = _model.fixedExpenses[kind] ?? 0;
        return TextEditingController(text: v > 0 ? number(v) : '');
      });

  _OtherControllers _otherOf(OtherExpense e) =>
      _otherControllers.putIfAbsent(e.key, () => _OtherControllers(e));

  void _removeOther(int key) {
    _notifier.removeOtherExpense(key);
    final c = _otherControllers.remove(key);
    // Ô nhập còn trên màn tới hết khung hình này.
    if (c == null) return;
    WidgetsBinding.instance.addPostFrameCallback((_) => c.dispose());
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
    // Bảng dựng trên máy lúc mất mạng: chốt ca phải theo số trên sổ của máy chủ.
    if (ref.read(_provider).offlineAt != null) {
      final retry = await showConfirm(
        context,
        title: 'Chốt ca cần có mạng',
        message:
            'Số đếm, khoản chi và ghi chú đã lưu trên máy. Có mạng lại, app tải số trên sổ của máy chủ và giữ số đã đếm; '
            'lô nào số trên sổ đã đổi thì đếm lại lô đó rồi chốt.',
        confirmLabel: 'Thử tải lại',
      );
      if (!retry || !mounted) return;
      await ref.read(networkProvider.notifier).check();
      if (mounted) await _notifier.load();
      return;
    }
    // Đơn, lần thu lưu trên máy lúc mất mạng chưa vào ca trên máy chủ: chốt lúc này thì tiền
    // và tồn của ca thiếu chúng, rồi chúng rơi sang ca sau. Gửi xong mới cho chốt.
    final waiting = ref.read(outboxCountsProvider);
    final open = waiting.pending + waiting.failed;
    if (open > 0) {
      final view = await showConfirm(
        context,
        title: 'Còn $open giao dịch chưa gửi',
        message:
            'Máy này còn đơn bán hoặc lần thu nợ lưu lúc mất mạng chưa gửi lên máy chủ. Chốt ca bây giờ thì tiền và tồn của ca thiếu chúng. Gửi xong (hoặc xử lý các giao dịch cần xem lại) rồi hãy chốt ca.',
        confirmLabel: 'Xem chờ gửi',
      );
      if (view && mounted) unawaited(context.push(kPendingPath));
      return;
    }
    // Máy khác có thể vừa nhập giá xong: xem lại trước khi báo.
    if (ref.read(_provider).sheet?.unpricedSales.isNotEmpty ?? false) {
      await _notifier.refresh();
      if (!mounted) return;
      final left = ref.read(_provider).sheet?.unpricedSales.length ?? 0;
      if (left > 0) {
        _showUnpriced(
          'Còn $left đơn chưa chốt giá. Nhập giá rồi hãy chốt ca, vì chốt xong không sửa đơn được nữa.',
        );
        return;
      }
    }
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
    final expenseProblem = model.expenseProblem();
    if (expenseProblem != null) {
      setState(() => _validated = true);
      showToast(context, expenseProblem.$2);
      return;
    }

    // Người dùng máy trước đó còn giao dịch của vựa này chưa gửi: người đang chốt không gửi
    // thay được, nên chỉ hỏi lại. Chốt thì ca thiếu chúng và chúng rơi sang ca sau.
    final stallId = ref.read(sessionProvider).stallId;
    final others = [
      for (final o in ref.read(outboxDeviceProvider).others)
        if (o.stallId == stallId) o,
    ];
    if (others.isNotEmpty) {
      final owners = outboxOwners(others);
      final go = await showConfirm(
        context,
        title: 'Còn ${others.length} giao dịch của tài khoản khác',
        message:
            'Máy này còn ${others.length} đơn bán hoặc lần thu nợ ${owners.isEmpty ? 'của tài khoản khác' : 'của $owners'} lưu lúc mất mạng chưa gửi. '
            'App chỉ gửi khi đúng người đó đăng nhập lại trên máy này. Chốt ca bây giờ thì tiền và tồn của ca thiếu chúng.',
        confirmLabel: 'Vẫn chốt ca',
        danger: true,
      );
      if (!go || !mounted) return;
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
          'Đã chốt ${c.name.shortInline}: ${c.ordersCount} đơn, '
          'doanh thu ${money(c.revenue)}'
          '${c.expensesTotal > 0 ? ', chi ${money(c.expensesTotal)}' : ''}'
          '${loss.isEmpty ? ', không hao hụt' : ', hao hụt $loss'}. '
          '${r.current.name.short} đã mở.',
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

  /// Báo còn đơn chưa chốt giá và cuộn tới danh sách các đơn đó.
  void _showUnpriced(String message) {
    showToast(context, message);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final target = _unpricedKey.currentContext;
      if (target != null) {
        Scrollable.ensureVisible(
          target,
          duration: const Duration(milliseconds: 250),
          alignment: 0.05,
        );
      } else if (_phoneScroll.hasClients) {
        // Danh sách nằm ở đầu màn, đã cuộn qua nên chưa dựng.
        _phoneScroll.animateTo(
          0,
          duration: const Duration(milliseconds: 250),
          curve: Curves.easeOut,
        );
      }
    });
  }

  /// Mở Sửa đơn để nhập giá, xong thì tải lại tiền của ca và các đơn còn thiếu giá.
  Future<void> _priceSale(UnpricedSale sale) async {
    FocusScope.of(context).unfocus();
    await context.push('/don/${sale.id}/sua');
    if (mounted) await _notifier.refresh();
  }

  /// Khối "Đơn chưa chốt giá": hàng đã bán với giá 0đ, nhập giá ở đây trước khi chốt ca.
  Widget? _unpricedSales({required bool tablet}) {
    final sales = _model.sheet?.unpricedSales ?? const <UnpricedSale>[];
    if (sales.isEmpty) return null;
    return AppCard(
      key: _unpricedKey,
      attention: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 12, 14, 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${sales.length} đơn chưa chốt giá',
                  style: AppText.s(
                    tablet ? 16 : 15,
                    w: AppText.semibold,
                    c: AppColors.orangeText,
                    lh: 22,
                  ),
                ),
                Text(
                  'Nhập giá hết các đơn này rồi mới chốt ca được.',
                  style: AppText.s(13, c: AppColors.textSecondary, lh: 18.5),
                ),
              ],
            ),
          ),
          for (final s in sales) ...[
            const HDivider(),
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 9, 10, 9),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '${s.customerLabel}, ${time(s.createdAt)}',
                          style: AppText.s(14.5, w: AppText.semibold, lh: 19),
                        ),
                        Text(
                          s.items.join(', '),
                          style: AppText.s(13.5, lh: 18.5),
                        ),
                        Text(
                          s.code,
                          style: AppText.s(
                            12.5,
                            c: AppColors.textSecondary,
                            lh: 17,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 10),
                  AppButton(
                    label: 'Nhập giá',
                    height: 44,
                    fontSize: 14.5,
                    padding: const EdgeInsets.symmetric(horizontal: 14),
                    onPressed: () => _priceSale(s),
                  ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }

  /// "Lưu nháp": gửi các khoản chi và ghi chú đang nhập lên máy chủ, chưa chốt ca.
  Future<void> _onSaveDraft() async {
    FocusScope.of(context).unfocus();
    const offline =
        'Mất mạng: khoản chi và ghi chú vẫn giữ trên máy này. Có mạng lại thì bấm Lưu nháp để máy khác cũng thấy.';
    if (ref.read(_provider).offlineAt != null) {
      showToast(context, offline);
      return;
    }
    try {
      final saved = await _notifier.saveDraft();
      if (!mounted) return;
      final n = saved.expenses.length;
      final what = [
        if (n > 0) '$n khoản chi, tổng ${money(saved.total)}',
        if ((saved.note ?? '').isNotEmpty) 'ghi chú',
      ].join(' và ');
      showToast(
        context,
        what.isEmpty
            ? 'Đã lưu nháp: chưa có khoản chi nào.'
            : 'Đã lưu nháp $what. Lúc chốt ca app điền sẵn.',
      );
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isNetwork) {
        showToast(context, offline);
      } else {
        showApiError(context, e);
      }
    }
  }

  /// Ca đang đếm đã chốt ở máy khác: báo rồi về màn Ca, ở đó hiện ca đang mở. Số đếm là của
  /// ca đã chốt nên không dùng lại.
  void _leaveClosedShift() {
    final name = _model.sheet?.shift.name;
    ref.read(sessionProvider.notifier).refreshMeQuietly();
    showToast(
      context,
      '${name?.short ?? 'Ca này'} đã được chốt ở máy khác. Số đang đếm không dùng nữa.',
    );
    context.go('/ca');
  }

  Future<void> _onCloseError(ApiException e) async {
    switch (e.code) {
      case 'STOCK_CHANGED':
        final counting = ref.read(_provider).sheet?.shift.id;
        await _notifier.applyStockChanged(e);
        if (!mounted) return;
        // Bảng tải lại là của ca khác: ca đang đếm đã chốt, màn đã tự rời đi.
        if (ref.read(_provider).sheet?.shift.id != counting) return;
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
      case 'SHIFT_ALREADY_CLOSED':
        _leaveClosedShift();
      case 'SALES_UNPRICED':
        // Có đơn giá 0đ mới bán trong lúc đếm.
        await _notifier.refresh();
        if (mounted) _showUnpriced(e.message);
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
      // Tải lại bảng (có mạng lại, thử lại): ô đếm của lô phải đếm lại thì xóa số cũ.
      ref.listen(_provider, (before, next) {
        if (before?.sheet == next.sheet) return;
        final counting = before?.sheet?.shift.id;
        if (counting != null && counting != next.sheet?.shift.id) {
          _leaveClosedShift();
          return;
        }
        for (final l in next.lots.where((l) => l.needsRecount)) {
          _countControllers[l.lotId]?.text = '';
        }
      });
      _model = ref.watch(_provider);
    }
    final name =
        _model.sheet?.shift.name ??
        ref.watch(sessionProvider.select((s) => s.shiftName));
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
      title: name == null ? 'Chốt ca' : 'Chốt ${name.titleInline}',
      subtitle: tablet
          ? 'App điền sẵn số trên sổ. Chỉ sửa những lô đếm thấy khác.'
          : 'App điền sẵn số trên sổ, chỉ sửa lô khác',
      onBack: () => goBack(context, '/ca'),
      background: tablet ? AppColors.bg : AppColors.surface,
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

  /// Tiền của ca ở đầu màn đếm. Tổng doanh thu là tiền khách trả cho đơn mới trong ca cộng
  /// tiền khách trả nợ cũ, trừ tiền trả lại khách; cùng số đó tách thành phần thu tiền mặt
  /// và phần thu chuyển khoản. Tổng chi là các khoản đang nhập ở khối "Chi trong ca"; tiền
  /// báo cáo (tổng doanh thu trừ tổng chi) là số nộp về thương lái. Máy chủ cũ chưa tách khoản
  /// nào thì bỏ khoản đó. Số tính lúc mở màn; đơn bán thêm trong lúc đếm thì máy chủ vẫn
  /// tính đủ lúc chốt.
  Widget _money(CountSheetModel m, {required bool tablet}) {
    final at = m.offlineAt;
    if (at != null) {
      return Callout(
        'Mất mạng: bảng đếm theo số trên máy lúc ${time(at)} ${dayMonth(at)}, đã trừ các đơn chờ gửi. '
        'Đếm và ghi khoản chi trước được, app lưu trên máy. Chốt ca và tiền của ca cần có mạng.',
        tone: CalloutTone.warn,
        icon: AppIcons.wifiOff,
      );
    }
    final s = m.sheet!;
    final split = s.salesPaid != null;
    final spent = m.expensesTotal;
    if (tablet) {
      final items = [
        ShiftStat(
          'Tổng doanh thu',
          money(s.collected),
          s.cashRefunded > 0
              ? 'đã trừ ${money(s.cashRefunded)} trả lại khách'
              : 'đơn mới cộng thu nợ',
        ),
        if (split) ...[
          ShiftStat(
            'Tiền đơn mới',
            money(s.salesPaid!),
            'trả cho đơn trong ca',
          ),
          ShiftStat('Tiền thu nợ', money(s.debtCollected), 'khách trả nợ cũ'),
        ],
        if (s.byMethod) ...[
          ShiftStat('Thu tiền mặt', money(s.cashCollected!), 'vựa đang giữ'),
          ShiftStat(
            'Thu chuyển khoản',
            money(s.transferCollected!),
            'khách đã chuyển',
          ),
        ],
        ShiftStat(
          'Tổng chi',
          money(spent),
          m.expenseCount > 0 ? '${m.expenseCount} khoản chi' : 'chưa nhập',
        ),
        ShiftStat(
          'Tiền báo cáo',
          money(m.reportAmount),
          'tổng doanh thu trừ tổng chi, nộp về thương lái',
          span: 2,
          valueColor: AppColors.primaryText,
        ),
      ];
      // Hai hàng 4 cột: hàng trên là tiền thu vào, hàng dưới là hình thức thu,
      // khoản chi và tiền báo cáo (ô rộng gấp đôi vì là số cần nộp).
      return ShiftStatGrid(items: items, columns: 4, tablet: true);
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
        SummaryLine('Tổng chi', spent > 0 ? 'trừ ${money(spent)}' : '0đ'),
        SummaryLine(
          'Tiền báo cáo',
          money(m.reportAmount),
          emphasis: true,
          valueColor: AppColors.primaryText,
        ),
      ],
    );
  }

  // ---------------------------------------------------------------- chi trong ca

  static const _expenseHint =
      'Vựa chi từ tiền đã thu. Khoản nào không chi thì để trống.';

  /// Dòng báo bản nháp khoản chi trên máy chủ ("Đã lưu nháp lúc 10:20 14/12, Trần Thị Mai"),
  /// kèm nhắc khi số đang nhập khác bản đã lưu. Chưa lưu nháp lần nào thì không hiện.
  Widget? _draftStatus({required bool tablet}) {
    final saved = _model.savedDraft;
    final at = saved?.savedAt;
    if (saved == null || at == null) return null;
    final by = saved.savedBy;
    final changed = _model.draftChanged;
    return Text(
      'Đã lưu nháp lúc ${time(at)} ${dayMonth(at)}${by == null ? '' : ', $by'}.'
      '${changed ? ' Có thay đổi chưa lưu nháp.' : ''}',
      key: const ValueKey('expense-draft-status'),
      style: AppText.s(
        tablet ? 13.5 : 12.5,
        w: AppText.medium,
        c: changed ? AppColors.badge : AppColors.primaryText,
        lh: tablet ? 20 : 17.5,
      ),
    );
  }

  /// Nút "Lưu nháp": viền, cạnh nút "Chốt ca".
  Widget _saveDraftButton({required double height, bool expand = false}) =>
      AppButton(
        label: 'Lưu nháp',
        variant: ButtonVariant.secondary,
        height: height,
        expand: expand,
        loading: _model.savingDraft,
        onPressed: _model.savingDraft ? null : _onSaveDraft,
      );

  Widget _fixedField(ExpenseKind kind) => CountField(
    controller: _fixedOf(kind),
    money: true,
    hint: '0',
    textInputAction: TextInputAction.next,
    onChanged: (v) => _notifier.setFixedExpense(kind, parseMoney(v)),
  );

  Widget _otherName(OtherExpense e) => CountField(
    controller: _otherOf(e).name,
    hint: 'Tên khoản chi',
    tone: _validated && e.needsName
        ? CountFieldTone.error
        : CountFieldTone.normal,
    textInputAction: TextInputAction.next,
    onChanged: (v) => _notifier.setOtherExpense(e.key, name: v),
  );

  Widget _otherAmount(OtherExpense e) => CountField(
    controller: _otherOf(e).amount,
    money: true,
    hint: '0',
    tone: _validated && e.needsAmount
        ? CountFieldTone.error
        : CountFieldTone.normal,
    textInputAction: TextInputAction.next,
    onChanged: (v) => _notifier.setOtherExpense(e.key, amount: parseMoney(v)),
  );

  Widget _otherNote(OtherExpense e, {bool compact = false}) => CountField(
    controller: _otherOf(e).note,
    hint: 'Ghi chú, không bắt buộc',
    compact: compact,
    textInputAction: TextInputAction.next,
    onChanged: (v) => _notifier.setOtherExpense(e.key, note: v),
  );

  Widget _removeOtherButton(OtherExpense e, {double size = 40}) =>
      IconSquareButton(
        icon: AppIcons.trash,
        size: size,
        iconSize: 18,
        color: AppColors.textSecondary,
        tooltip: 'Bỏ khoản chi này',
        onPressed: () => _removeOther(e.key),
      );

  /// Nút nền xanh nhạt, chữ xanh: thêm một dòng khoản chi khác.
  Widget _addOtherButton({bool expand = false}) {
    final label = Row(
      mainAxisSize: expand ? MainAxisSize.max : MainAxisSize.min,
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        AppIcon(AppIcons.plus, size: 18, color: AppColors.primaryText),
        const SizedBox(width: 8),
        Text(
          'Thêm khoản chi khác',
          style: AppText.s(
            15,
            w: AppText.semibold,
            c: AppColors.primaryText,
            lh: 20,
          ),
        ),
      ],
    );
    return SizedBox(
      height: 44,
      child: Material(
        color: AppColors.primaryTint,
        borderRadius: BorderRadius.circular(AppRadius.lg),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: _notifier.addOtherExpense,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 18),
            child: label,
          ),
        ),
      ),
    );
  }

  /// Câu báo dưới dòng chi khác còn thiếu tên hoặc số tiền (sau khi đã bấm Chốt ca).
  Widget? _otherHint(OtherExpense e) {
    if (!_validated) return null;
    if (e.needsName) return const FieldHint('Nhập tên khoản chi.', error: true);
    if (e.needsAmount) {
      return const FieldHint('Nhập số tiền đã chi.', error: true);
    }
    return null;
  }

  Widget _expensesHeader({required bool tablet}) {
    final total = _model.expensesTotal;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.baseline,
      textBaseline: TextBaseline.alphabetic,
      children: [
        Text(
          'Chi trong ca',
          style: AppText.s(tablet ? 16 : 15, w: AppText.semibold, lh: 22),
        ),
        if (tablet) ...[
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              _expenseHint,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: AppText.s(13.5, c: AppColors.textSecondary, lh: 20),
            ),
          ),
        ] else
          const Spacer(),
        const SizedBox(width: 10),
        Text(
          'Tổng chi ${money(total)}',
          style: AppText.s(
            tablet ? 15 : 14,
            w: AppText.semibold,
            c: total > 0 ? AppColors.text : AppColors.textSecondary,
            lh: 22,
          ),
        ),
      ],
    );
  }

  /// Dòng "Khoản chi khác ... N khoản" trên các khoản chi khác.
  Widget _otherExpensesLabel() => Row(
    crossAxisAlignment: CrossAxisAlignment.baseline,
    textBaseline: TextBaseline.alphabetic,
    children: [
      Expanded(
        child: Text(
          'Khoản chi khác',
          style: AppText.s(
            13,
            w: AppText.semibold,
            c: AppColors.textLabel,
            lh: 18,
          ),
        ),
      ),
      Text(
        '${_model.otherExpenses.length} khoản',
        style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
      ),
    ],
  );

  Widget _phoneExpenses() {
    final label = AppText.s(15, lh: 22);
    final others = _model.otherExpenses;
    return AppCard(
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _expensesHeader(tablet: false),
          Text(
            _expenseHint,
            style: AppText.s(12.5, c: AppColors.textSecondary, lh: 17.5),
          ),
          ?_draftStatus(tablet: false),
          for (final kind in ExpenseKind.fixed) ...[
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(child: Text(kind.label, style: label)),
                const SizedBox(width: 8),
                SizedBox(width: 150, child: _fixedField(kind)),
              ],
            ),
          ],
          if (others.isNotEmpty) ...[
            const SizedBox(height: 14),
            const HDivider(),
            const SizedBox(height: 12),
            _otherExpensesLabel(),
          ],
          // Mỗi khoản khác là một khối nền nhạt: tên và số tiền, dưới là ghi chú và nút bỏ.
          for (final e in others) ...[
            const SizedBox(height: 8),
            Container(
              decoration: BoxDecoration(
                color: AppColors.subtle,
                borderRadius: BorderRadius.circular(AppRadius.lg),
                border: Border.all(color: AppColors.segmentBg),
              ),
              padding: const EdgeInsets.all(10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      Expanded(child: _otherName(e)),
                      const SizedBox(width: 8),
                      SizedBox(width: 140, child: _otherAmount(e)),
                    ],
                  ),
                  const SizedBox(height: 6),
                  Row(
                    children: [
                      Expanded(child: _otherNote(e, compact: true)),
                      const SizedBox(width: 8),
                      _removeOtherButton(e),
                    ],
                  ),
                  ?_otherHint(e),
                ],
              ),
            ),
          ],
          const SizedBox(height: 10),
          _addOtherButton(expand: true),
        ],
      ),
    );
  }

  /// Tablet: một bảng chung cho mọi khoản chi, cột Khoản chi, Số tiền, Ghi chú
  /// thẳng hàng giữa ba khoản cố định và các khoản khác.
  Widget _tabletExpenses() {
    const gap = SizedBox(width: 12);
    const amountWidth = 220.0;
    const actionWidth = 44.0;
    Widget row(Widget name, Widget amount, Widget note, Widget action) => Row(
      children: [
        Expanded(flex: 3, child: name),
        gap,
        SizedBox(width: amountWidth, child: amount),
        gap,
        Expanded(flex: 4, child: note),
        gap,
        SizedBox(width: actionWidth, child: action),
      ],
    );
    Widget line(Widget child, {Widget? below}) => Container(
      decoration: BoxDecoration(
        border: Border(bottom: BorderSide(color: AppColors.divider)),
      ),
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [child, ?below],
      ),
    );
    final head = AppText.s(
      12.5,
      w: AppText.medium,
      c: AppColors.textSecondary,
      lh: 18,
    );
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      padding: const EdgeInsets.fromLTRB(18, 14, 18, 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _expensesHeader(tablet: true),
          if (_draftStatus(tablet: true) case final status?) ...[
            const SizedBox(height: 4),
            status,
          ],
          const SizedBox(height: 12),
          Container(
            decoration: BoxDecoration(
              border: Border(bottom: BorderSide(color: AppColors.border)),
            ),
            padding: const EdgeInsets.only(bottom: 8),
            child: row(
              Text('Khoản chi', style: head),
              Text('Số tiền', textAlign: TextAlign.end, style: head),
              Text('Ghi chú', style: head),
              const SizedBox.shrink(),
            ),
          ),
          for (final kind in ExpenseKind.fixed)
            line(
              row(
                Text(kind.label, style: AppText.s(15, lh: 22)),
                _fixedField(kind),
                Text(
                  'Khoản cố định',
                  style: AppText.s(13, c: AppColors.textMuted, lh: 18),
                ),
                const SizedBox.shrink(),
              ),
            ),
          for (final e in _model.otherExpenses)
            line(
              row(
                _otherName(e),
                _otherAmount(e),
                _otherNote(e),
                _removeOtherButton(e, size: actionWidth),
              ),
              below: _otherHint(e),
            ),
          const SizedBox(height: 12),
          Align(alignment: Alignment.centerLeft, child: _addOtherButton()),
        ],
      ),
    );
  }

  /// Ô ghi chú của vựa cho cả ca, nằm cuối màn. Không bắt buộc; thương lái đọc trên CRM.
  Widget _closeNoteField() => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      const FieldLabel('Ghi chú chốt ca'),
      NoteField(
        key: const Key('close-note'),
        controller: _closeNote ??= TextEditingController(
          text: _model.closeNote,
        ),
        hint: 'Gửi thương lái, không bắt buộc',
        maxLines: 2,
        onChanged: _notifier.setCloseNote,
      ),
    ],
  );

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

  Widget _countField(LotCount l, {String? unit}) => CountField(
    controller: _countOf(l),
    number: true,
    unit: unit,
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
          'Nếu thừa hàng, báo thương lái điều chỉnh tồn.';
    }
    return l.serverError;
  }

  static const _noLots = Padding(
    padding: EdgeInsets.symmetric(vertical: 24),
    child: Center(child: Text('Vựa không còn lô nào còn hàng để đếm.')),
  );

  // ---------------------------------------------------------------- điện thoại

  Widget _phoneBody() {
    final lots = _visibleLots;
    return ListView(
      controller: _phoneScroll,
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      children: [
        if (_unpricedSales(tablet: false) case final block?) ...[
          block,
          const SizedBox(height: 10),
        ],
        _money(_model, tablet: false),
        const SizedBox(height: 10),
        _info,
        if (lots.isEmpty)
          _noLots
        else ...[
          const SizedBox(height: 10),
          _phoneLotList(lots),
        ],
        if (_hiddenCount > 0) ...[
          const SizedBox(height: 10),
          AppButton(
            label: 'Xem thêm $_hiddenCount lô',
            variant: ButtonVariant.secondary,
            expand: true,
            onPressed: () => setState(() => _showAll = true),
          ),
        ],
        // Đếm xong các lô thì ghi các khoản chi rồi bấm Chốt ca.
        const SizedBox(height: 16),
        _phoneExpenses(),
        const SizedBox(height: 14),
        _closeNoteField(),
      ],
    );
  }

  /// Các lô trong một khối liền, mỗi lô một dòng: ảnh, tên, ngày nhận và số trên sổ,
  /// ô đếm bên phải. Lô khớp sổ không cần chữ nào thêm; lô lệch hiện một dòng báo
  /// ngay dưới (hao hụt kèm ô ghi lý do, quá số trên sổ, phải đếm lại).
  Widget _phoneLotList(List<LotCount> lots) {
    final head = AppText.s(
      12,
      w: AppText.medium,
      c: AppColors.textSecondary,
      lh: 16,
    );
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            color: AppColors.subtle,
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text('Sản phẩm, lô', style: head),
                Text('Tồn đếm được', style: head),
              ],
            ),
          ),
          for (final l in lots) ...[
            Divider(height: 1, thickness: 1, color: AppColors.divider),
            _phoneLotRow(l),
          ],
        ],
      ),
    );
  }

  Widget _phoneLotRow(LotCount l) {
    final strong = AppText.s(
      13,
      w: AppText.semibold,
      c: AppColors.danger,
      lh: 18,
    );
    final quiet = AppText.s(13, c: AppColors.textSecondary, lh: 18);
    final Widget? status;
    if (l.needsRecount) {
      status = Text('Đếm lại', style: strong.copyWith(color: AppColors.badge));
    } else if (l.isEmpty) {
      status = Text('Chưa đếm', style: quiet);
    } else if (l.isOver) {
      status = Text('Quá số trên sổ', style: strong);
    } else if (l.hasLoss) {
      status = Text('Hao hụt ${qty(l.lossQty)} ${l.baseUnit}', style: strong);
    } else if (l.recount) {
      status = Text('Đã đếm lại', style: quiet);
    } else {
      status = null;
    }

    final hint = _lotHint(l);
    final flagged = l.hasLoss || l.isOver || l.needsRecount;
    return ColoredBox(
      color: flagged ? AppColors.attentionRow : AppColors.surface,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 6, 12, 6),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                ProductThumb(
                  name: l.productName,
                  url: l.imageUrl,
                  size: 32,
                  radius: 8,
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        l.productName,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppText.s(14.5, w: AppText.semibold, lh: 18),
                      ),
                      SupplierText(l.supplierName, lh: 16),
                      Text(
                        'Lô ${dayMonth(l.receivedAt)}, sổ ${qty(l.bookQty)} ${l.baseUnit}',
                        style: AppText.s(
                          12.5,
                          c: AppColors.textSecondary,
                          lh: 16,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 10),
                SizedBox(width: 104, child: _countField(l, unit: l.baseUnit)),
              ],
            ),
            if (status != null || hint != null)
              Padding(
                // Thẳng hàng với tên sản phẩm (ảnh 32 cộng khoảng cách 10).
                padding: const EdgeInsets.fromLTRB(42, 6, 0, 2),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    ?status,
                    if (l.hasLoss) ...[
                      const SizedBox(height: 6),
                      _noteField(l, hint: 'Ghi chú hao hụt: dập, héo...'),
                    ],
                    if (hint != null) FieldHint(hint, error: true),
                  ],
                ),
              ),
          ],
        ),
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
            Row(
              children: [
                // Chia đôi: nút Lưu nháp lúc đang gửi còn chỗ cho vòng xoay và chữ.
                Expanded(child: _saveDraftButton(height: 54, expand: true)),
                const SizedBox(width: 10),
                Expanded(
                  child: AppButton(
                    label: 'Chốt ca',
                    icon: AppIcons.check,
                    height: 54,
                    expand: true,
                    onPressed: _onClose,
                  ),
                ),
              ],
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
              _money(_model, tablet: true),
              const SizedBox(height: 14),
              _info,
            ],
          ),
        ),
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(20, 14, 20, 14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (_unpricedSales(tablet: true) case final block?) ...[
                  block,
                  const SizedBox(height: 14),
                ],
                Container(
                  decoration: BoxDecoration(
                    color: AppColors.surface,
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
                          TableCol(
                            'Hao hụt',
                            flex: 193,
                            align: TextAlign.right,
                          ),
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
                // Đếm xong các lô thì ghi các khoản chi rồi bấm Chốt ca.
                const SizedBox(height: 14),
                _tabletExpenses(),
                const SizedBox(height: 14),
                Align(
                  alignment: Alignment.centerLeft,
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 560),
                    child: _closeNoteField(),
                  ),
                ),
              ],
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
              _saveDraftButton(height: 52),
              const SizedBox(width: 10),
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
            SupplierText(l.supplierName),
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

/// Ca tự mở sau khi chốt ca của bảng [sheet]: theo máy chủ. Máy chủ cũ chưa báo (chỉ có ca cả
/// ngày) thì là ngày kế tiếp, hoặc hôm nay nếu chốt muộn.
ShiftName _nextShift(CountSheet sheet) {
  final known = sheet.nextShift;
  if (known != null) return known;
  final today = DateUtils.dateOnly(DateTime.now());
  final next = DateUtils.addDaysToDate(
    DateUtils.dateOnly(sheet.shift.name.workDate),
    1,
  );
  return ShiftName(next.isAfter(today) ? next : today);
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

  /// Ghi chú dài thì chỉ nhắc đoạn đầu, để nút Chốt ca không bị đẩy xuống khỏi màn.
  static String _shortNote(String note) => note.characters.length <= 60
      ? note
      : '${note.characters.take(60).toString().trimRight()}…';

  @override
  Widget build(BuildContext context) {
    final model = ref.watch(widget.provider);
    final sheet = model.sheet!;
    final loss = model.lossText;
    final (warnBg, warnFg) = StatusTag.colors(TagTone.warn);
    return PopScope(
      // Đang lưu thật thì không cho đóng; khung mẫu "đang lưu" thì vẫn đóng được.
      canPop: !_saving || widget.saving,
      child: IconDialog(
        icon: AppIcons.clock,
        iconBg: warnBg,
        iconColor: warnFg,
        title: 'Chốt ${sheet.shift.name.titleInline}?',
        message:
            'Sau khi chốt không sửa được đơn, lần thu nợ và các khoản chi của ca này. '
            'Tiền báo cáo (tổng doanh thu trừ tổng chi) nộp về thương lái để thương lái xác nhận. '
            '${_nextShift(sheet).title} tự mở ngay.',
        lines: [
          SummaryLine('Số đơn trong ca', '${sheet.ordersCount} đơn'),
          // Cùng ba số ở đầu màn đếm; thương lái đối chiếu theo hai khoản này lúc nhận tiền.
          SummaryLine('Tổng doanh thu', money(sheet.collected)),
          if (sheet.salesPaid != null) ...[
            SummaryLine('Tiền đơn mới', money(sheet.salesPaid!)),
            SummaryLine('Tiền thu nợ', money(sheet.debtCollected)),
            if (sheet.cashRefunded > 0)
              SummaryLine('Trả lại khách', 'trừ ${money(sheet.cashRefunded)}'),
          ],
          // Thương lái nhận tiền mặt và đối chiếu tiền chuyển khoản riêng.
          if (sheet.byMethod) ...[
            SummaryLine('Thu tiền mặt', money(sheet.cashCollected!)),
            SummaryLine('Thu chuyển khoản', money(sheet.transferCollected!)),
          ],
          SummaryLine(
            'Tổng chi',
            model.expenseCount > 0
                ? '${money(model.expensesTotal)}, ${model.expenseCount} khoản'
                : 'Không có',
          ),
          SummaryLine('Tiền báo cáo', money(model.reportAmount)),
          SummaryLine('Hao hụt', loss.isNotEmpty ? loss : 'Không có'),
          if (model.closeNote.trim().isNotEmpty)
            SummaryLine('Ghi chú', _shortNote(model.closeNote.trim())),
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

/// Ô nhập tên, số tiền và ghi chú của một dòng chi khác.
class _OtherControllers {
  _OtherControllers(OtherExpense e)
    : name = TextEditingController(text: e.name),
      amount = TextEditingController(
        text: e.amount > 0 ? number(e.amount) : '',
      ),
      note = TextEditingController(text: e.note);

  final TextEditingController name;
  final TextEditingController amount;
  final TextEditingController note;

  void dispose() {
    name.dispose();
    amount.dispose();
    note.dispose();
  }
}
