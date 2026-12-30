import '../../widgets/product_photo.dart';
import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/offline/network.dart';
import '../../data/offline/outbox.dart';
import '../../data/offline/snapshot.dart';
import '../../data/offline/sync.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'orders_api.dart';
import 'orders_data.dart';
import 'return_offline.dart';
import 'widgets/order_bits.dart';

/// Số trả lại của từng dòng trong một lần khách trả hàng (B04), giữ bởi [ReturnDraftNotifier].
@immutable
class ReturnDraft {
  ReturnDraft(this.sale, {this.queued = const {}})
    : _qty = List<num?>.filled(sale.lines.length, 0),
      _checked = List<bool>.filled(sale.lines.length, false),
      _maxOverride = const {},
      _lineErrors = const {},
      quote = null,
      offlineQuote = false,
      quoting = false,
      quoteError = null,
      submitting = false,
      submitError = null;

  const ReturnDraft._(
    this.sale,
    this._qty,
    this._checked,
    this._maxOverride,
    this._lineErrors, {
    required this.queued,
    required this.quote,
    required this.offlineQuote,
    required this.quoting,
    required this.quoteError,
    required this.submitting,
    required this.submitError,
  });

  final Sale sale;

  /// Phần đã trả trong các lần trả hàng trên máy mà [sale] chưa có ([queuedReturns]).
  final Map<int, ({int milli, int amount})> queued;
  final List<num?> _qty;
  final List<bool> _checked;

  /// Số còn trả được máy chủ báo lại (`RETURN_EXCEEDS_SOLD`), theo id dòng.
  final Map<int, double> _maxOverride;

  /// Lỗi của từng dòng từ máy chủ, theo id dòng.
  final Map<int, String> _lineErrors;

  final ReturnQuote? quote;

  /// [quote] tính trên máy ([localReturnQuote]) vì mất mạng.
  final bool offlineQuote;
  final bool quoting;

  /// Lỗi tính thử (mất mạng...): vẫn cho ghi nhận, máy chủ tính lại khi ghi.
  final Object? quoteError;

  final bool submitting;

  /// Lỗi của lần ghi nhận gần nhất, hiện trong khung nhập.
  final String? submitError;

  List<SaleLine> get lines => sale.lines;

  bool isChecked(int i) => _checked[i];
  num? qtyOf(int i) => _qty[i];

  /// Số đã trả của dòng, gồm các lần trả trên máy chưa gửi. Cộng trừ theo phần nghìn như máy
  /// chủ: trừ số thực thì 2,3 − 1,1 ra 1,1999..., gõ đúng 1,2 lại bị báo vượt.
  double returnedOf(int i) =>
      (milli(lines[i].returnedQuantity) + (queued[lines[i].id]?.milli ?? 0)) /
      1000;

  /// Số tối đa còn trả được của dòng.
  double maxOf(int i) =>
      _maxOverride[lines[i].id] ??
      math.max(
            0,
            milli(lines[i].returnableQuantity) -
                (queued[lines[i].id]?.milli ?? 0),
          ) /
          1000;

  /// Dòng đã trả hết: không chọn được nữa.
  bool isDone(int i) => maxOf(i) <= 0;

  /// Số gõ sai hoặc vượt số còn trả được.
  bool hasError(int i) {
    final q = _qty[i];
    return q == null || q < 0 || q > maxOf(i);
  }

  String? lineError(int i) => _lineErrors[lines[i].id];

  /// Giá trị trả của dòng: theo máy chủ nếu đã tính thử, không thì số lượng × giá.
  int valueOf(int i) {
    if (!_checked[i] || hasError(i)) return 0;
    final fromQuote = quote?.lineAmounts[lines[i].id];
    if (fromQuote != null) return fromQuote;
    return (_qty[i]! * lines[i].unitPrice).round();
  }

  int get value => quote?.total ?? _localValue;
  int get _localValue => [
    for (var i = 0; i < lines.length; i++) valueOf(i),
  ].fold(0, (a, b) => a + b);

  /// Các dòng gửi máy chủ: dòng đã chọn, số đúng và lớn hơn 0.
  List<Json> get body => [
    for (var i = 0; i < lines.length; i++)
      if (_checked[i] && !hasError(i) && _qty[i]! > 0)
        {'sale_line_id': lines[i].id, 'quantity': apiQty(_qty[i]!)},
  ];

  bool get anyError => [
    for (var i = 0; i < lines.length; i++) _checked[i] && hasError(i),
  ].contains(true);

  /// Món chưa chốt giá (0đ) mà lần trả này chưa trả hết. Đơn có trả hàng thì không sửa được nữa,
  /// nên phần khách còn giữ sẽ không nhập giá được. Cùng luật với máy chủ (`SALE_UNPRICED`), kiểm
  /// ở đây để lúc mất mạng không xếp hàng một lần trả chắc chắn bị từ chối.
  String? get unpricedProblem {
    if (body.isEmpty) return null;
    for (var i = 0; i < lines.length; i++) {
      final max = maxOf(i);
      if (lines[i].unitPrice != 0 || max <= 0) continue;
      if (!_checked[i] || (_qty[i] ?? 0) < max) {
        return '${lines[i].productName} chưa chốt giá. Sửa đơn để nhập giá trước rồi mới ghi trả hàng, hoặc ghi trả hết món này.';
      }
    }
    return null;
  }

  bool get canSubmit =>
      !submitting && !anyError && body.isNotEmpty && unpricedProblem == null;

  /// Đã chọn hàng trả nhưng chưa có kết quả tính thử của máy chủ.
  bool get awaitingQuote => body.isNotEmpty && quote == null;

  static const _keep = Object();

  ReturnDraft _copy({
    List<num?>? qty,
    List<bool>? checked,
    Map<int, double>? maxOverride,
    Map<int, String>? lineErrors,
    Object? quote = _keep,
    bool? offlineQuote,
    bool? quoting,
    Object? quoteError = _keep,
    bool? submitting,
    Object? submitError = _keep,
  }) => ReturnDraft._(
    sale,
    qty ?? _qty,
    checked ?? _checked,
    maxOverride ?? _maxOverride,
    lineErrors ?? _lineErrors,
    queued: queued,
    quote: identical(quote, _keep) ? this.quote : quote as ReturnQuote?,
    offlineQuote: offlineQuote ?? this.offlineQuote,
    quoting: quoting ?? this.quoting,
    quoteError: identical(quoteError, _keep) ? this.quoteError : quoteError,
    submitting: submitting ?? this.submitting,
    submitError: identical(submitError, _keep)
        ? this.submitError
        : submitError as String?,
  );

  /// Bản mới với số trả lại và ô tích của dòng [i].
  ReturnDraft _withLine(int i, num? qty, bool checked) =>
      _copy(qty: [..._qty]..[i] = qty, checked: [..._checked]..[i] = checked);

  /// Bản mới ghi lại dòng máy chủ báo trả quá số đã bán (`RETURN_EXCEEDS_SOLD`).
  ReturnDraft _withServerError(Exception e) {
    if (e is! ApiException || e.code != 'RETURN_EXCEEDS_SOLD') return this;
    final id = e.meta['sale_line_id'];
    final max = e.meta['max_quantity'];
    if (id is! num) return this;
    return _copy(
      lineErrors: {..._lineErrors, id.toInt(): e.message},
      maxOverride: max is num
          ? {..._maxOverride, id.toInt(): max.toDouble()}
          : null,
    );
  }
}

/// Bản nháp trả hàng của một đơn, sống theo hộp (tablet) hoặc màn (điện thoại) đang mở:
/// đóng lại là bỏ. Đọc `ref.watch(returnDraftProvider(sale))`, ra lệnh qua `.notifier`.
final returnDraftProvider = NotifierProvider.autoDispose
    .family<ReturnDraftNotifier, ReturnDraft, Sale>(ReturnDraftNotifier.new);

/// Mỗi lần đổi số, sau một nhịp ngắn gọi `POST /sales/{id}/returns/quote` để máy chủ tính
/// phần trừ nợ và tiền trả lại. Bấm ghi nhận thì gửi `POST /sales/{id}/returns` kèm
/// `Idempotency-Key`; mã giữ nguyên cho tới khi ghi được, để mất mạng bấm lại không ghi hai lần.
///
/// Đơn không ghi nợ ([returnableOffline]): mất mạng thì tính trên máy ([localReturnQuote]) và
/// lần trả đi qua hàng chờ gửi ([SyncNotifier.submit]) kèm số tiền trả lại khách; có mạng thì
/// vẫn gửi ngay như trước.
class ReturnDraftNotifier extends Notifier<ReturnDraft> {
  ReturnDraftNotifier(this.sale);

  static const quoteDelay = Duration(milliseconds: 300);

  final Sale sale;
  String? _key;

  /// Ghi chú gửi kèm lần trả; không ảnh hưởng số tiền nên đổi thì không tính lại.
  String _note = '';
  Timer? _timer;
  int _ticket = 0;

  @override
  ReturnDraft build() {
    // Hộp đã đóng: hủy lần tính thử đang chờ.
    ref.onDispose(() => _timer?.cancel());
    return ReturnDraft(
      sale,
      queued: queuedReturns(
        ref.read(outboxProvider),
        sale.id,
        since: ref.read(ordersProvider).detailCachedAt(sale.id),
      ),
    );
  }

  /// Tích chọn dòng: số trả lại mặc định 1 (hoặc cả phần còn lại nếu chưa tới 1).
  num toggle(int i, bool checked) {
    if (state.isDone(i)) return 0;
    final max = state.maxOf(i);
    final num q = checked ? (max < 1 ? max : 1) : 0;
    _changed(state._withLine(i, q, checked));
    return q;
  }

  void setQty(int i, num? q) =>
      _changed(state._withLine(i, q, q == null || q > 0));

  void setNote(String note) => _note = note.trim();

  void _changed(ReturnDraft next) {
    _timer?.cancel();
    _ticket++;
    state = next._copy(
      quote: null,
      offlineQuote: false,
      quoteError: null,
      quoting: false,
      submitError: null,
      lineErrors: const {},
    );
    if (state.body.isEmpty || state.anyError || state.unpricedProblem != null) {
      return;
    }
    _timer = Timer(quoteDelay, _runQuote);
  }

  Future<void> _runQuote() async {
    final ticket = ++_ticket;
    final offlineOk = returnableOffline(sale);
    if (offlineOk && !ref.read(networkProvider)) return _quoteLocal();
    state = state._copy(quoting: true);
    try {
      final q = await quoteReturn(sale.id, state.body);
      if (!ref.mounted || ticket != _ticket) return;
      state = state._copy(quote: q, quoting: false);
    } on Exception catch (e) {
      if (!ref.mounted || ticket != _ticket) return;
      if (offlineOk && e is ApiException && e.isNetwork) return _quoteLocal();
      state = state._copy(quoteError: e, quoting: false)._withServerError(e);
    }
  }

  void _quoteLocal() => state = state._copy(
    quote: localReturnQuote(sale, state.body, state.queued),
    offlineQuote: true,
    quoting: false,
  );

  /// Ghi nhận trả hàng. Trả về kết quả, hoặc `null` khi lỗi (lỗi ở [ReturnDraft.submitError]).
  Future<ReturnOutcome?> submit() async {
    if (!state.canSubmit) return null;
    _timer?.cancel();
    // Lấy trước khi chờ máy chủ: ghi xong vẫn báo được cho kho đơn dù hộp đã đóng.
    final orders = ref.read(ordersProvider.notifier);
    if (!returnableOffline(sale)) return _submitOnline(orders);
    final sync = ref.read(syncProvider.notifier);
    final who = ref.read(sessionProvider);
    final body = state.body;
    final quote = state.quote ?? localReturnQuote(sale, body, state.queued);
    state = state._copy(submitting: true, submitError: null);
    try {
      final result = await sync.submit(
        (_) => returnOp(
          sale: sale,
          body: body,
          quote: quote,
          userId: who.userId ?? 0,
          userName: who.staffName,
          stallId: who.stallId,
          note: _note,
        ),
      );
      if (ref.mounted) state = state._copy(submitting: false);
      switch (result) {
        case SubmitSent(:final response):
          final res = ReturnResult.fromJson(response);
          orders.saleChanged(res.sale);
          return ReturnSaved(res);
        case SubmitQueued():
          return ReturnQueued(total: quote.total, refund: quote.cashRefund);
      }
    } on Exception catch (e) {
      _failed(e, orders);
      return null;
    }
  }

  /// Đơn có ghi nợ: gửi thẳng (cần mạng), máy chủ trừ nợ theo số nợ lúc ghi.
  Future<ReturnOutcome?> _submitOnline(OrdersNotifier orders) async {
    final key = _key ??= ApiClient.newIdempotencyKey();
    state = state._copy(submitting: true, submitError: null);
    try {
      final res = await createReturn(
        sale.id,
        state.body,
        note: _note,
        idempotencyKey: key,
      );
      _key = null;
      orders.saleChanged(res.sale);
      if (ref.mounted) state = state._copy(submitting: false);
      return ReturnSaved(res);
    } on Exception catch (e) {
      if (e is ApiException && e.code == 'IDEMPOTENCY_KEY_REUSED') _key = null;
      _failed(e, orders);
      return null;
    }
  }

  void _failed(Exception e, OrdersNotifier orders) {
    if (e is ApiException &&
        (e.isConflict ||
            e.code == 'RETURN_EXCEEDS_SOLD' ||
            e.code == 'IDEMPOTENCY_KEY_REUSED')) {
      // Đơn đã đổi (máy khác, hoặc lần gửi trước đã ghi): tải lại đơn và danh sách.
      unawaited(orders.loadDetail(sale.id));
      unawaited(orders.load());
    }
    if (ref.mounted) {
      state = state
          ._copy(submitting: false, submitError: errorText(e))
          ._withServerError(e);
    }
  }
}

/// Kết quả một lần bấm "Ghi nhận trả hàng" thành công.
sealed class ReturnOutcome {
  const ReturnOutcome();

  /// Câu báo nhanh sau khi ghi.
  String get message;
}

/// Máy chủ đã ghi lần trả.
final class ReturnSaved extends ReturnOutcome {
  const ReturnSaved(this.result);
  final ReturnResult result;

  @override
  String get message => returnToast(result.saleReturn);
}

/// Chưa gửi được (mất mạng, hoặc đang xếp sau giao dịch khác): lần trả đã ghi trên máy, app tự
/// gửi. [refund] là tiền mặt trả lại khách.
final class ReturnQueued extends ReturnOutcome {
  const ReturnQueued({required this.total, required this.refund});
  final int total;
  final int refund;

  @override
  String get message =>
      'Đã ghi trả hàng ${money(total)} trên máy, trả lại khách ${money(refund)} tiền mặt. App tự gửi lên máy chủ khi có mạng.';
}

/// "Đã ghi nhận trả hàng 340.000đ, trừ nợ 340.000đ. Nợ còn 18.575.000đ".
String returnToast(SaleReturn r) {
  final parts = [
    'Đã ghi nhận trả hàng ${money(r.total)}',
    if (r.debtOffset > 0) 'trừ nợ ${money(r.debtOffset)}',
    if (r.cashRefund > 0) 'trả lại ${money(r.cashRefund)} tiền mặt',
  ];
  final debt = r.debtAfter;
  return '${parts.join(', ')}.${debt == null ? '' : ' Nợ còn ${money(debt)}.'}';
}

/// B04 trên tablet: hộp giữa rộng 720 nằm trên bảng B01. [sale] là chi tiết đơn (có dòng).
Future<void> showReturnModal(BuildContext context, Sale sale) async {
  final draftProvider = returnDraftProvider(sale);
  await showAppModal<void>(
    context,
    title: 'Khách trả hàng',
    subtitle:
        'Đơn ${sale.code} của ${sale.customerLabel}, ${sale.paymentLabel.toLowerCase()}',
    tabletWidth: 720,
    builder: (context) => ReturnForm(sale: sale),
    footer: (modalContext) => ModalFooter(
      actions: [
        AppButton(
          label: 'Hủy',
          variant: ButtonVariant.secondary,
          onPressed: () => Navigator.of(modalContext).pop(),
        ),
        Consumer(
          builder: (_, ref, _) {
            final draft = ref.watch(draftProvider);
            return AppButton(
              label: 'Ghi nhận trả hàng',
              icon: AppIcons.check,
              loading: draft.submitting,
              onPressed: draft.canSubmit
                  ? () async {
                      final res = await ref
                          .read(draftProvider.notifier)
                          .submit();
                      if (res == null || !modalContext.mounted) return;
                      Navigator.of(modalContext).pop();
                      if (context.mounted) showToast(context, res.message);
                    }
                  : null,
            );
          },
        ),
      ],
    ),
  );
}

/// B04 Khách trả hàng trên điện thoại (màn con của chi tiết đơn), tải `GET /sales/{id}`.
class OrderReturnScreen extends ConsumerStatefulWidget {
  const OrderReturnScreen({super.key, required this.id});

  /// `null` khi đường dẫn không phải id số.
  final int? id;

  @override
  ConsumerState<OrderReturnScreen> createState() => _OrderReturnScreenState();
}

class _OrderReturnScreenState extends ConsumerState<OrderReturnScreen> {
  /// Đơn đã tải; bản nháp trả hàng ([returnDraftProvider]) gắn theo đơn này.
  Sale? _sale;
  Object? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final id = widget.id;
    if (id == null || !mounted) return;
    setState(() => _error = null);
    final sale = await ref.read(ordersProvider.notifier).loadDetail(id);
    if (!mounted) return;
    setState(() {
      if (sale == null) {
        _error = ref.read(ordersProvider).detailError(id);
      } else {
        _sale = sale;
      }
    });
  }

  void _back() =>
      goBack(context, widget.id == null ? '/don' : '/don/${widget.id}');

  Future<void> _submit(Sale sale) async {
    final res = await ref.read(returnDraftProvider(sale).notifier).submit();
    if (!mounted) return;
    if (res == null) {
      final e = ref.read(returnDraftProvider(sale)).submitError;
      if (e != null) showToast(context, e);
      return;
    }
    showToast(context, res.message);
    _back();
  }

  @override
  Widget build(BuildContext context) {
    final sale = _sale;
    if (sale == null) {
      return AppPage(
        tab: NavTab.orders,
        title: 'Khách trả hàng',
        onBack: _back,
        background: AppColors.surface,
        body: widget.id == null
            ? OrderNotFound(onBack: () => goBack(context, '/don'))
            : SaleLoadView(
                error: _error,
                onRetry: _load,
                onBack: () => goBack(context, '/don'),
              ),
      );
    }
    final draft = ref.watch(returnDraftProvider(sale));
    return AppPage(
      tab: NavTab.orders,
      title: 'Khách trả hàng',
      subtitle: 'Đơn ${sale.code}, ${sale.customerLabel}',
      onBack: _back,
      background: isTablet(context) ? AppColors.bg : AppColors.surface,
      tabletShowsBack: true,
      phoneBottom: PhoneActionBar(
        children: [
          AppButton(
            label: 'Ghi nhận trả hàng',
            icon: AppIcons.check,
            height: 54,
            loading: draft.submitting,
            onPressed: draft.canSubmit ? () => _submit(sale) : null,
          ),
        ],
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 20),
        child: ReturnForm(sale: sale),
      ),
    );
  }
}

/// Phần nhập của B04: chọn dòng và số trả lại, ghi chú, khối "Xử lý tiền", câu nhắc quy tắc.
class ReturnForm extends ConsumerStatefulWidget {
  const ReturnForm({super.key, required this.sale});

  /// Đơn đang trả hàng (có dòng); bản nháp lấy ở [returnDraftProvider].
  final Sale sale;

  @override
  ConsumerState<ReturnForm> createState() => _ReturnFormState();
}

class _ReturnFormState extends ConsumerState<ReturnForm> {
  late final List<TextEditingController> _ctrls = [
    for (var i = 0; i < widget.sale.lines.length; i++)
      TextEditingController(text: '0'),
  ];

  /// Bản nháp của lần dựng này (gán ở đầu [build]).
  late ReturnDraft _d;

  ReturnDraftNotifier get _draft =>
      ref.read(returnDraftProvider(widget.sale).notifier);

  @override
  void dispose() {
    for (final c in _ctrls) {
      c.dispose();
    }
    super.dispose();
  }

  void _toggle(int i, bool checked) {
    if (_d.isDone(i)) return;
    final q = _draft.toggle(i, checked);
    _ctrls[i].text = qty(q);
  }

  Widget _qtyField(int i) => SizedBox(
    width: isTablet(context) ? 90 : 72,
    child: AppTextField(
      controller: _ctrls[i],
      height: 44,
      textAlign: TextAlign.right,
      enabled: !_d.isDone(i),
      keyboardType: const TextInputType.numberWithOptions(decimal: true),
      inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9,.]'))],
      error: _d.isChecked(i) && (_d.hasError(i) || _d.lineError(i) != null),
      onChanged: (t) => _draft.setQty(i, parseQty(t)),
    ),
  );

  Widget _unit(int i) => Text(
    _d.lines[i].unitName,
    style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
  );

  /// "Đã mua 6 bịch" hoặc "Đã mua 6 bịch, đã trả 2".
  String _boughtLabel(int i) {
    final l = _d.lines[i];
    final done = _d.returnedOf(i);
    final returned = done > 0 ? ', đã trả ${qty(done)}' : '';
    return 'Đã mua ${l.qtyLabel}$returned';
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final d = _d = ref.watch(returnDraftProvider(widget.sale));
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        tablet ? _table() : _cards(),
        SizedBox(height: tablet ? 14 : 12),
        const FieldLabel('Ghi chú trả hàng'),
        NoteField(
          key: const Key('return-note'),
          hint: 'Lý do khách trả, không bắt buộc',
          enabled: !d.submitting,
          onChanged: _draft.setNote,
        ),
        SizedBox(height: tablet ? 14 : 12),
        if (d.submitError != null) ...[
          Callout(d.submitError!, tone: CalloutTone.danger),
          SizedBox(height: tablet ? 14 : 12),
        ],
        _MoneyBox(draft: d),
        if (d.unpricedProblem case final problem?)
          FieldHint(problem, error: true)
        else if (d.quoteError != null && d.submitError == null)
          FieldHint(errorText(d.quoteError!), error: true)
        else if (d.offlineQuote)
          const FieldHint(
            'Mất mạng: app tính trên máy, trả khách đủ tiền hàng. Có mạng app tự gửi lần trả này.',
          )
        else if (!returnableOffline(widget.sale) && !ref.watch(networkProvider))
          const FieldHint(
            'Đơn có ghi nợ nên trả hàng cần có mạng để trừ đúng nợ của khách.',
            error: true,
          ),
        SizedBox(height: tablet ? 14 : 12),
        const Callout(
          'Hàng trả nhập lại đúng lô cũ và ghi vào ca đang mở. Đơn trả một phần hoặc ghi nợ thì trừ '
          'vào nợ trước; đơn đã trả đủ bằng tiền thì trả lại tiền, nợ để nguyên.',
        ),
      ],
    );
  }

  /// Điện thoại: thẻ nhiều hàng, mỗi hàng [ô tích] tên / lô / đã mua ... [ô số] đơn vị.
  Widget _cards() {
    final d = _d;
    final lines = d.lines;
    return AppCard(
      child: Column(
        children: [
          for (var i = 0; i < lines.length; i++) ...[
            if (i > 0) const HDivider(),
            InkWell(
              onTap: d.isDone(i) ? null : () => _toggle(i, !d.isChecked(i)),
              child: Padding(
                padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
                child: Row(
                  children: [
                    AppCheckbox(
                      value: d.isChecked(i),
                      size: 26,
                      onChanged: (v) => _toggle(i, v),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: ThumbRow(
                        name: lines[i].productName,
                        url: lines[i].imageUrl,
                        child: TwoLineText(
                          lines[i].productName,
                          lines[i].lotLabel,
                          supplier: lines[i].supplierName,
                          below: Text(
                            _boughtLabel(i),
                            style: AppText.s(
                              12.5,
                              c: AppColors.textSecondary,
                              lh: 16.5,
                            ),
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            _qtyField(i),
                            const SizedBox(width: 8),
                            _unit(i),
                          ],
                        ),
                        const SizedBox(height: 3.5),
                        _rowNote(i),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }

  /// "Trả 340.000đ" / "Không trả" / lỗi số lượng dưới ô số (điện thoại).
  Widget _rowNote(int i) {
    final d = _d;
    if (d.isDone(i)) {
      return Text(
        'Đã trả hết',
        style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
      );
    }
    if (d.isChecked(i) && (d.hasError(i) || d.lineError(i) != null)) {
      return Text(
        'Tối đa ${qty(d.maxOf(i))} ${d.lines[i].unitName}',
        style: AppText.s(12.5, c: AppColors.danger, lh: 18),
      );
    }
    final v = d.valueOf(i);
    return v > 0
        ? Text(
            'Trả ${money(v)}',
            style: AppText.s(12.5, w: AppText.semibold, lh: 18),
          )
        : Text(
            'Không trả',
            style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
          );
  }

  /// Tablet: bảng [ô tích] Sản phẩm và lô / Đã mua / Số trả lại / Giá trị trả.
  Widget _table() {
    final d = _d;
    final lines = d.lines;
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.lg),
      ),
      foregroundDecoration: cardBorder(
        radius: AppRadius.lg,
        color: AppColors.divider,
      ),
      clipBehavior: Clip.antiAlias,
      child: AppTable(
        bordered: false,
        rowHeight: 70,
        onRowTap: (i) => _toggle(i, !d.isChecked(i)),
        columns: const [
          TableCol('', flex: 690),
          TableCol('Sản phẩm và lô', flex: 1945),
          TableCol('Đã mua', flex: 935),
          TableCol('Số trả lại', flex: 1935),
          TableCol('Giá trị trả', flex: 1235, align: TextAlign.right),
        ],
        rows: [
          for (var i = 0; i < lines.length; i++)
            [
              AppCheckbox(
                value: d.isChecked(i),
                size: 26,
                onChanged: (v) => _toggle(i, v),
              ),
              ThumbRow(
                name: lines[i].productName,
                url: lines[i].imageUrl,
                child: TwoLineText(
                  lines[i].productName,
                  lines[i].lotLabel,
                  supplier: lines[i].supplierName,
                ),
              ),
              d.returnedOf(i) > 0
                  ? TwoLineText(
                      lines[i].qtyLabel,
                      'đã trả ${qty(d.returnedOf(i))}',
                    )
                  : cellText(lines[i].qtyLabel),
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [_qtyField(i), const SizedBox(width: 8), _unit(i)],
              ),
              d.isDone(i)
                  ? cellText('Đã trả hết', color: AppColors.textSecondary)
                  : d.isChecked(i) && (d.hasError(i) || d.lineError(i) != null)
                  ? Text(
                      'Tối đa ${qty(d.maxOf(i))} ${lines[i].unitName}',
                      style: AppText.s(13, c: AppColors.danger, lh: 19),
                    )
                  : cellText(
                      money(d.valueOf(i)),
                      w: AppText.semibold,
                      color: d.valueOf(i) > 0
                          ? AppColors.text
                          : AppColors.textSecondary,
                    ),
            ],
        ],
      ),
    );
  }
}

/// Khối "Xử lý tiền" nền xanh nhạt: giá trị trả, trừ nợ, trả tiền mặt, nợ sau khi trả.
class _MoneyBox extends StatelessWidget {
  const _MoneyBox({required this.draft});
  final ReturnDraft draft;

  @override
  Widget build(BuildContext context) {
    final q = draft.quote;
    Widget row(String label, String value, {bool strong = false}) => Row(
      children: [
        Expanded(
          child: Text(
            label,
            style: strong
                ? AppText.s(15, w: AppText.semibold, lh: 22)
                : AppText.s(15, c: AppColors.textSecondary, lh: 22),
          ),
        ),
        Text(value, style: AppText.s(15, w: AppText.semibold, lh: 22)),
      ],
    );
    // Chờ máy chủ tính thì hiện "…", tính không được (mất mạng) thì "–".
    String amount(int? v) => draft.awaitingQuote || v == null
        ? (draft.quoteError == null && draft.unpricedProblem == null
              ? '…'
              : '–')
        : money(v);
    final customer = draft.sale.customer;
    final rows = [
      row('Xử lý tiền', money(draft.value), strong: true),
      row('Trừ vào nợ của khách', amount(q?.debtOffset ?? 0)),
      row('Trả lại tiền mặt', amount(q?.cashRefund ?? 0)),
      if (customer != null)
        row(
          'Nợ của khách sau khi trả',
          amount(q?.debtAfter ?? customer.debtBalance),
        ),
    ];
    return Container(
      padding: const EdgeInsets.fromLTRB(14, 11.5, 14, 12),
      decoration: BoxDecoration(
        color: AppColors.primaryTint,
        borderRadius: BorderRadius.circular(AppRadius.lg),
      ),
      child: Column(
        children: [
          for (var i = 0; i < rows.length; i++) ...[
            if (i > 0) const SizedBox(height: 6),
            rows[i],
          ],
        ],
      ),
    );
  }
}
