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
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'receive_api.dart';
import 'receive_data.dart';
import 'widgets/receive_widgets.dart';
import '../../widgets/supplier_text.dart';

/// Phiếu đang về giá cho lái ở C04.
@immutable
class BaoPricesState {
  const BaoPricesState({this.receipt, this.error, this.saving = false});

  /// Bản tải gần nhất, các dòng kèm số bán; `null` khi chưa tải xong lần đầu.
  final Receipt? receipt;

  /// Lỗi của lần tải gần nhất.
  final Object? error;

  /// Đang lưu giá cho lái (kể cả lúc tải lại ngay sau khi lưu).
  final bool saving;
}

/// Giá cho lái của một phiếu (`GET` và `PUT /receipts/{id}/bao-prices`), sống theo màn C04.
final baoPricesProvider = NotifierProvider.autoDispose
    .family<BaoPricesNotifier, BaoPricesState, int>(BaoPricesNotifier.new);

class BaoPricesNotifier extends Notifier<BaoPricesState> {
  BaoPricesNotifier(this.receiptId);

  final int receiptId;

  /// Tạo khi bấm Lưu, giữ tới khi lưu xong để gửi lại khi mất mạng.
  String? _idempotencyKey;

  /// Tăng mỗi lần tải: kết quả của lần tải cũ về muộn thì bỏ.
  int _ticket = 0;

  @override
  BaoPricesState build() {
    ref.watch(accountProvider);
    unawaited(Future.microtask(load));
    return const BaoPricesState();
  }

  /// Tải (lại) phiếu. Lỗi nằm ở [BaoPricesState.error], bản đang có vẫn giữ.
  Future<void> load() async {
    if (!ref.mounted) return;
    final ticket = ++_ticket;
    if (state.error != null) _set(receipt: state.receipt);
    try {
      final r = await fetchBaoPrices(receiptId);
      if (!ref.mounted || ticket != _ticket) return;
      _set(receipt: r);
    } on Object catch (e) {
      if (!ref.mounted || ticket != _ticket) return;
      _set(receipt: state.receipt, error: e);
    }
  }

  /// Lưu [prices] (giá cho lái theo id dòng) và trả về phiếu sau khi lưu; lỗi thì ném ra để màn báo.
  ///
  /// Còn dòng chưa có giá, hoặc máy chủ báo 409 (thương lái vừa chốt dòng `BAO_PRICE_LOCKED`,
  /// phiếu đã đóng `RECEIPT_BAO_PRICE_CLOSED`) thì tải lại phiếu; [BaoPricesState.saving]
  /// còn bật tới khi tải lại xong.
  Future<Receipt> save(Map<int, int> prices) async {
    // Lấy trước khi chờ: màn có thể đã đóng lúc máy chủ trả lời.
    final revision = ref.read(receiptsRevisionProvider.notifier);
    final session = ref.read(sessionProvider.notifier);
    final key = _idempotencyKey ??= ApiClient.newIdempotencyKey();
    _set(receipt: state.receipt, error: state.error, saving: true);
    Future<void>? reload;
    try {
      final saved = await saveBaoPrices(receiptId, prices, idempotencyKey: key);
      _idempotencyKey = null;
      revision.bump();
      unawaited(refreshReceiveBadges(session));
      if (saved.baoMissingCount > 0) reload = load();
      return saved;
    } on ApiException catch (e) {
      // Mất mạng thì giữ mã cũ: bấm lại sẽ gửi đúng lệnh này.
      if (!e.isNetwork) _idempotencyKey = null;
      if (e.isConflict) reload = load();
      rethrow;
    } finally {
      unawaited(_endSaving(reload));
    }
  }

  Future<void> _endSaving(Future<void>? reload) async {
    await reload;
    if (!ref.mounted) return;
    _set(receipt: state.receipt, error: state.error, saving: false);
  }

  void _set({Receipt? receipt, Object? error, bool? saving}) =>
      state = BaoPricesState(
        receipt: receipt,
        error: error,
        saving: saving ?? state.saving,
      );
}

/// C04 Về giá cho lái (`/nhan-hang/:id/gia-bao`): vựa báo giá về thương lái sau khi bán,
/// theo quy cách nhập. Dữ liệu từ [baoPricesProvider].
class ReportPriceScreen extends ConsumerStatefulWidget {
  const ReportPriceScreen({super.key, required this.id});

  /// Id phiếu trên đường dẫn.
  final String id;

  @override
  ConsumerState<ReportPriceScreen> createState() => _ReportPriceScreenState();
}

class _ReportPriceScreenState extends ConsumerState<ReportPriceScreen> {
  late final int? _id = int.tryParse(widget.id);

  /// Ô giá cho lái của các dòng sửa được, theo id dòng.
  final _controllers = <int, TextEditingController>{};

  @override
  void initState() {
    super.initState();
    final id = _id;
    if (id == null) return;
    // Mỗi bản phiếu máy chủ trả về: tạo, bỏ ô nhập và cập nhật chữ trong ô.
    ref.listenManual(
      baoPricesProvider(id).select((s) => s.receipt),
      (before, receipt) => _syncControllers(before, receipt),
      fireImmediately: true,
    );
  }

  @override
  void dispose() {
    for (final c in _controllers.values) {
      c.dispose();
    }
    super.dispose();
  }

  bool _editable(Receipt r, ReceiptLine l) =>
      r.canEditBaoPrice && !l.baoPriceLocked && l.lotId != null;

  Future<void> _load() async {
    final id = _id;
    if (id != null) await ref.read(baoPricesProvider(id).notifier).load();
  }

  /// [before] là bản đang hiện, [r] là bản máy chủ vừa trả.
  void _syncControllers(Receipt? before, Receipt? r) {
    if (r == null) return;
    String text(int? price) => price == null ? '' : number(price);
    final old = {
      for (final l in before?.lines ?? const <ReceiptLine>[]) l.id: l.baoPrice,
    };
    for (final l in r.lines) {
      final c = _controllers[l.id];
      if (!_editable(r, l)) {
        _controllers.remove(l.id)?.dispose();
      } else if (c == null) {
        _controllers[l.id] = TextEditingController(text: text(l.baoPrice));
      } else if (c.text == text(old[l.id])) {
        // Giữ số người dùng đang gõ dở; ô chưa sửa thì lấy giá mới của máy chủ.
        c.text = text(l.baoPrice);
      }
    }
  }

  bool _isMissing(ReceiptLine l) {
    final c = _controllers[l.id];
    return c != null && c.text.trim().isEmpty;
  }

  int _missing(Receipt r) => r.lines.where(_isMissing).length;

  Future<void> _save(Receipt r) async {
    final prices = <int, int>{
      for (final l in r.lines)
        if (_controllers[l.id] case final c?)
          if (parseMoney(c.text) case final p when p > 0 && p != l.baoPrice)
            l.id: p,
    };
    if (prices.isEmpty) {
      showToast(
        context,
        _missing(r) == r.lines.where((l) => _controllers[l.id] != null).length
            ? 'Nhập giá cho ít nhất một dòng rồi bấm Lưu.'
            : 'Giá cho lái chưa đổi.',
        tone: ToastTone.info,
      );
      return;
    }
    try {
      final saved = await ref
          .read(baoPricesProvider(r.id).notifier)
          .save(prices);
      if (!mounted) return;
      if (saved.baoMissingCount == 0) {
        showToast(
          context,
          'Đã lưu giá ${saved.code}. Phiếu đã đủ giá cho lái.',
        );
        context.go('/nhan-hang');
        return;
      }
      showToast(
        context,
        'Đã lưu giá. Còn ${saved.baoMissingCount} dòng chưa có giá cho lái.',
      );
    } on Object catch (e) {
      if (mounted) showApiError(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    void back() => goBack(context, '/nhan-hang');
    final tabletActions = [
      TabletBackButton(onPressed: back),
      const SizedBox(width: 10),
      const ShiftChip(),
      const SizedBox(width: 10),
      const StaffChip(),
    ];
    final id = _id;
    final state = id == null
        ? const BaoPricesState()
        : ref.watch(baoPricesProvider(id));
    final r = state.receipt;
    final h = tablet ? 20.0 : 16.0;

    if (r == null) {
      final Widget body;
      if (id == null) {
        body = Padding(
          padding: EdgeInsets.all(h),
          child: const SizedBox.expand(
            child: EmptyCardState(
              icon: AppIcons.check,
              title: 'Không tìm thấy phiếu',
              message: 'Phiếu này không có trong danh sách phiếu nhập của vựa.',
            ),
          ),
        );
      } else if (state.error case final error?) {
        body = LoadErrorView(error: error, onRetry: _load);
      } else {
        body = ListView(
          padding: EdgeInsets.fromLTRB(h, 14, h, 16),
          children: [
            for (var i = 0; i < 5; i++) ...[
              if (i > 0) const SizedBox(height: 10),
              const SkeletonListCard(),
            ],
          ],
        );
      }
      return AppPage(
        tab: NavTab.receive,
        title: 'Giá cho lái',
        onBack: back,
        tabletActions: tabletActions,
        background: tablet ? AppColors.bg : AppColors.surface,
        body: body,
      );
    }

    final canSave = r.canEditBaoPrice && _controllers.isNotEmpty;
    final saveButton = AppButton(
      label: 'Lưu giá cho lái',
      icon: AppIcons.check,
      height: tablet ? 52 : 54,
      expand: !tablet,
      loading: state.saving,
      onPressed: canSave ? () => _save(r) : null,
    );

    return AppPage(
      tab: NavTab.receive,
      title: 'Giá cho lái ${r.code}',
      subtitle: tablet
          ? 'Giá vựa báo về cho lái sau khi bán. Tính theo quy cách nhập.'
          : 'Giá vựa báo về cho lái, theo quy cách nhập',
      onBack: back,
      tabletActions: tabletActions,
      background: tablet ? AppColors.bg : AppColors.surface,
      phoneBottom: canSave ? PhoneActionBar(children: [saveButton]) : null,
      body: tablet
          ? _tabletBody(r, canSave ? saveButton : null)
          : _phoneBody(r),
    );
  }

  Widget _deadlineCallout(Receipt r) {
    if (!r.canEditBaoPrice) {
      if (r.state == ReceiptState.needsReceive) {
        return const Callout(
          'Phiếu chưa nhận hàng nên chưa về giá cho lái được. Nhận hàng xong rồi về giá cho lái.',
          tone: CalloutTone.warn,
        );
      }
      return const Callout(
        'Phiếu đã hoàn tất, giá cho lái chỉ có thể sửa bởi thương lái.',
        icon: AppIcons.lock,
      );
    }
    final missing = _missing(r);
    if (missing == 0) {
      return const Callout(
        'Đã đủ giá cho lái ở mọi dòng. Bấm Lưu để về giá cho lái.',
        icon: AppIcons.check,
      );
    }
    final due = r.baoPriceDueAt;
    if (due == null) {
      return Callout(
        'Còn $missing dòng chưa có giá cho lái.',
        tone: CalloutTone.warn,
      );
    }
    if (r.baoPriceOverdue) {
      return Callout(
        'Còn $missing dòng chưa có giá cho lái. Đã quá hạn nhập (hết ngày ${date(due)}), nhập ngay để thương lái tính tiền.',
        tone: CalloutTone.danger,
      );
    }
    final rec = r.receivedAt;
    final days = rec == null
        ? null
        : DateTime(
            due.year,
            due.month,
            due.day,
          ).difference(DateTime(rec.year, rec.month, rec.day)).inDays;
    return Callout(
      'Còn $missing dòng chưa có giá cho lái. Hạn nhập là hết ngày ${date(due)}'
      '${days == null || days <= 0 ? '' : ', tức $days ngày từ lúc nhận hàng'}.',
      tone: CalloutTone.warn,
    );
  }

  Widget _priceField(ReceiptLine l, {String? suffix, double height = 46}) =>
      CompactNumberField(
        controller: _controllers[l.id]!,
        hint: 'Nhập giá',
        suffix: suffix,
        height: height,
        warn: _isMissing(l),
        inputFormatters: [MoneyInputFormatter()],
        onChanged: (_) => setState(() {}),
      );

  Widget _nameBlock(ReceiptLine l) => ThumbRow(
    name: l.productName,
    url: l.imageUrl,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          l.productName,
          style: AppText.s(15, w: AppText.semibold, lh: 19.5),
        ),
        SupplierText(l.supplierName),
        Text(
          l.packaging.label,
          style: AppText.s(12.5, c: AppColors.textSecondary, lh: 16.5),
        ),
      ],
    ),
  );

  String _avgText(ReceiptLine l) {
    final avg = l.stats?.avgSalePrice;
    return avg == null ? 'Chưa bán' : money(avg);
  }

  String _defaultText(ReceiptLine l) =>
      l.defaultSalePrice == null ? 'Chưa có' : money(l.defaultSalePrice!);

  /// Giá cho lái không sửa được: đã chốt, hàng không về, hoặc phiếu đã đóng.
  (String, String?) _fixedBao(Receipt r, ReceiptLine l) {
    if (l.lotId == null) return ('Không có', 'Hàng không về');
    final price = l.baoPrice == null ? 'Chưa có' : money(l.baoPrice!);
    if (l.baoPriceLocked) return (price, 'Thương lái đã chốt');
    return (price, r.isCompleted ? 'Phiếu đã hoàn tất' : null);
  }

  // ---------------------------------------------------------------- Điện thoại

  Widget _phoneBody(Receipt r) {
    // Dòng chưa có giá cho lái lên đầu, dòng không sửa được xuống cuối.
    int rank(ReceiptLine l) =>
        !_editable(r, l) ? 2 : (l.baoPrice == null ? 0 : 1);
    final order = List.of(r.lines)..sort((a, b) => rank(a).compareTo(rank(b)));
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
        children: [
          _deadlineCallout(r),
          for (final l in order) ...[
            const SizedBox(height: 10),
            _phoneCard(r, l),
          ],
        ],
      ),
    );
  }

  Widget _phoneCard(Receipt r, ReceiptLine l) {
    final missing = _isMissing(l);
    final editable = _controllers.containsKey(l.id);
    final stat = AppText.s(12.5, c: AppColors.textSecondary, lh: 19);
    final (fixed, fixedNote) = _fixedBao(r, l);
    return AppCard(
      attention: missing,
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: _nameBlock(l)),
              if (missing)
                const Padding(
                  padding: EdgeInsets.only(top: 6),
                  child: StatusTag('Chưa có giá cho lái', tone: TagTone.orange),
                ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Thực nhận ${qty(l.receivedQty ?? 0)}, đã bán ${qty(l.stats?.soldUnits ?? 0)}',
                      style: stat,
                    ),
                    Text(
                      l.stats?.avgSalePrice == null
                          ? 'Chưa bán'
                          : 'Bán bình quân ${_avgText(l)}',
                      style: stat,
                    ),
                    Text('Giá bán mặc định ${_defaultText(l)}', style: stat),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              SizedBox(
                width: 130,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Giá về cho lái',
                      style: AppText.s(
                        12,
                        c: AppColors.textSecondary,
                        lh: 17.5,
                      ),
                    ),
                    const SizedBox(height: 4),
                    if (editable)
                      _priceField(l)
                    else ...[
                      Row(
                        children: [
                          if (l.baoPriceLocked) ...[
                            AppIcon(
                              AppIcons.lock,
                              size: 14,
                              color: AppColors.textSecondary,
                            ),
                            const SizedBox(width: 6),
                          ],
                          Flexible(
                            child: Text(
                              fixed,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppText.s(16, w: AppText.semibold, lh: 23),
                            ),
                          ),
                        ],
                      ),
                      if (fixedNote != null)
                        Text(
                          fixedNote,
                          style: AppText.s(
                            12,
                            c: AppColors.textSecondary,
                            lh: 17.5,
                          ),
                        ),
                    ],
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------- Tablet

  Widget _tabletBody(Receipt r, Widget? saveButton) {
    Widget amount(ReceiptLine l, double n) =>
        TwoLineCell('${qty(n)} ${l.unit}', sub: l.inBaseUnit(n));
    Widget price(ReceiptLine l, int? value, String none) => value == null
        ? TwoLineCell(none, muted: true)
        : TwoLineCell(money(value), sub: 'một ${l.unit}');
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: RefreshIndicator(
            onRefresh: _load,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(20, 14, 20, 14),
              children: [
                _deadlineCallout(r),
                const SizedBox(height: 14),
                // Cùng khung với bảng kiểm hàng (C02): cột canh trái, ô nhập lấp hết cột.
                FlexTable(
                  gap: 16,
                  edge: 16,
                  columns: const [
                    TableCol('Sản phẩm', flex: 26),
                    TableCol('Thực nhận', flex: 13),
                    TableCol('Đã bán', flex: 13),
                    TableCol('Bán bình quân', flex: 14),
                    TableCol('Giá bán', flex: 14),
                    TableCol('Giá về cho lái', flex: 20),
                  ],
                  rows: [
                    for (final l in r.lines)
                      FlexTableRow(
                        minHeight: 73,
                        color: _isMissing(l)
                            ? AppColors.attentionRow
                            : AppColors.surface,
                        cells: [
                          _nameBlock(l),
                          amount(l, l.receivedQty ?? 0),
                          amount(l, l.stats?.soldUnits ?? 0),
                          price(l, l.stats?.avgSalePrice, 'Chưa bán'),
                          price(l, l.defaultSalePrice, 'Chưa có'),
                          if (_controllers.containsKey(l.id))
                            LayoutBuilder(
                              builder: (context, box) => _priceField(
                                l,
                                height: 48,
                                suffix: box.maxWidth >= 160
                                    ? 'đ/${l.unit}'
                                    : 'đ',
                              ),
                            )
                          else
                            _tabletFixedBao(r, l),
                        ],
                      ),
                  ],
                ),
              ],
            ),
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 16),
          child: Row(
            children: [
              Expanded(
                child: Align(
                  alignment: Alignment.centerLeft,
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 640),
                    child: Text(
                      'Dòng thương lái đã nhập giá vốn thì giá cho lái bị khóa, chỉ thương lái sửa. '
                      'Khi thương lái sửa giá, vựa nhận thông báo.',
                      style: AppText.s(
                        13.5,
                        c: AppColors.textSecondary,
                        lh: 19.5,
                      ),
                    ),
                  ),
                ),
              ),
              if (saveButton != null) ...[
                const SizedBox(width: 16),
                saveButton,
              ],
            ],
          ),
        ),
      ],
    );
  }

  Widget _tabletFixedBao(Receipt r, ReceiptLine l) {
    final (fixed, note) = _fixedBao(r, l);
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(fixed, style: AppText.s(15, w: AppText.semibold, lh: 21)),
        if (note != null)
          Row(
            children: [
              if (l.baoPriceLocked) ...[
                AppIcon(
                  AppIcons.lock,
                  size: 13,
                  color: AppColors.textSecondary,
                ),
                const SizedBox(width: 5),
              ],
              Flexible(
                child: Text(
                  note,
                  style: AppText.s(12.5, c: AppColors.textSecondary, lh: 17),
                ),
              ),
            ],
          ),
      ],
    );
  }
}
