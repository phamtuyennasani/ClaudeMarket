import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../api/api_client.dart';
import '../../../core/format.dart';
import '../../../core/layout.dart';
import '../../../core/riverpod.dart';
import '../../../core/theme.dart';
import '../../../data/offline/network.dart';
import '../../../data/offline/outbox.dart';
import '../../../data/offline/snapshot.dart';
import '../../../data/offline/sync.dart';
import '../../../data/order_draft.dart';
import '../../../data/payment_method.dart';
import '../../../data/session.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/inputs.dart';
import '../../../widgets/load_states.dart';
import '../../../widgets/modals.dart';
import '../../../widgets/transfer_qr.dart';
import '../../../widgets/unpriced.dart';
import '../sell_api.dart';
import '../sell_data.dart';
import '../sell_offline.dart';
import 'lot_picker_sheet.dart';

/// Câu trên dải mất mạng của khung mẫu A07 (`?demo=offline`).
const kOfflineSaveMessage =
    'Mất kết nối mạng. Đơn sẽ lưu trên máy, có mạng app tự gửi.';

/// Một lần mở thanh toán (màn con hoặc hộp thoại). So theo đối tượng (không viết `==`):
/// mỗi lần mở là một trạng thái mới của [paymentProvider], đóng thì trạng thái đó bị hủy.
class PaymentOpening {
  PaymentOpening({this.demoSaving = false});

  /// Khung mẫu H03 (`?demo=saving`): chỉ hiện trạng thái đang lưu, vẫn cho đóng.
  final bool demoSaving;
}

/// Trạng thái màn thanh toán (A05, H03), giữ bởi [PaymentNotifier].
///
/// Số trên màn chụp từ đơn đang tạo và cập nhật khi đơn đổi (sửa dòng sau khi lô không đủ);
/// lưu xong thì giữ nguyên số tới lúc chuyển sang hộp "Đã lưu đơn".
@immutable
class PaymentState {
  const PaymentState._({
    required this.customer,
    required this.total,
    required this.lineCount,
    required this.unpricedCount,
    required this.given,
    required this.demoSaving,
    this.method = SalePaymentMethod.cash,
    this.credit = false,
    this.saving = false,
    this.saved = false,
    this.quote,
    this.quoteError,
    this.saveError,
    this.localQuote = false,
  });

  final DraftCustomer customer;
  final int total;
  final int lineCount;

  /// Số món bán giá 0đ, chưa chốt giá.
  final int unpricedCount;
  final int given;

  /// Hình thức của tiền khách đưa: tiền mặt hay chuyển khoản.
  final SalePaymentMethod method;

  /// Đang chọn thẻ "Ghi nợ": ghi nợ nguyên đơn, [given] luôn là 0.
  final bool credit;
  final bool saving;

  /// Khung mẫu H03 (`?demo=saving`): chỉ hiện trạng thái đang lưu, vẫn cho đóng.
  final bool demoSaving;

  /// Đã lưu xong, đang chuyển sang hộp "Đã lưu đơn".
  final bool saved;

  /// Kết quả tính thử gần nhất và lỗi của lần tính gần nhất.
  final SaleQuote? quote;
  final Object? quoteError;

  /// Lỗi của lần bấm "Lưu đơn" gần nhất.
  final Object? saveError;

  /// [quote] tính trên máy (mất mạng), nợ cũ lấy từ bản chụp trên máy.
  final bool localQuote;

  /// Đang lưu thật thì không cho rời màn.
  bool get locked => saving && !demoSaving;

  bool get retail => customer.isRetail;

  /// Nợ cũ: lấy từ máy chủ (`debt_before`), chưa tính xong thì dùng nợ lúc chọn khách.
  int get oldDebt => retail ? 0 : (quote?.debtBefore ?? customer.debt);

  /// Khách lẻ không được ghi nợ (`RETAIL_MUST_PAY_FULL`).
  bool get retailShort => retail && given < total;

  bool get transfer => method == SalePaymentMethod.transfer;

  PayTab get tab =>
      credit ? PayTab.debt : (transfer ? PayTab.transfer : PayTab.cash);

  /// Chuyển khoản không có tiền thối: tối đa tiền đơn cộng nợ cũ (`TRANSFER_OVERPAID`).
  int get transferMax => total + oldDebt;
  bool get transferOver => transfer && given > transferMax;

  bool get canSave =>
      !saving && !saved && lineCount > 0 && !retailShort && !transferOver;

  /// Lần lưu trước mất mạng: bấm lại sẽ gửi đúng mã cũ.
  bool get retrying =>
      saveError is ApiException && (saveError as ApiException).isNetwork;

  static const _keep = Object();

  PaymentState _copy({
    DraftCustomer? customer,
    int? total,
    int? lineCount,
    int? unpricedCount,
    int? given,
    SalePaymentMethod? method,
    bool? credit,
    bool? saving,
    bool? saved,
    Object? quote = _keep,
    Object? quoteError = _keep,
    Object? saveError = _keep,
    bool? localQuote,
  }) => PaymentState._(
    customer: customer ?? this.customer,
    total: total ?? this.total,
    lineCount: lineCount ?? this.lineCount,
    unpricedCount: unpricedCount ?? this.unpricedCount,
    given: given ?? this.given,
    method: method ?? this.method,
    credit: credit ?? this.credit,
    demoSaving: demoSaving,
    saving: saving ?? this.saving,
    saved: saved ?? this.saved,
    quote: identical(quote, _keep) ? this.quote : quote as SaleQuote?,
    quoteError: identical(quoteError, _keep) ? this.quoteError : quoteError,
    saveError: identical(saveError, _keep) ? this.saveError : saveError,
    localQuote: localQuote ?? this.localQuote,
  );
}

/// Trạng thái của lần thanh toán đang mở, theo [PaymentOpening].
final paymentProvider = NotifierProvider.autoDispose
    .family<PaymentNotifier, PaymentState, PaymentOpening>(PaymentNotifier.new);

/// Kết quả (trả đủ, một phần, ghi nợ, nợ sau đơn, tiền thối) lấy từ `POST /sales/quote`,
/// gọi lại sau khi người dùng ngừng gõ 300 ms. Mất mạng thì tính trên máy ([localQuote]) với
/// nợ cũ của khách theo bản chụp trên máy.
///
/// "Lưu đơn" ghi đơn vào hàng chờ gửi rồi gửi `POST /sales` ngay nếu có mạng
/// ([SyncNotifier.submit]); mất mạng thì đơn nằm trên máy, có mạng lại app tự gửi.
class PaymentNotifier extends Notifier<PaymentState> {
  PaymentNotifier(this.opening);

  final PaymentOpening opening;

  Timer? _debounce;
  int _quoteSeq = 0;

  @override
  PaymentState build() {
    ref.onDispose(() => _debounce?.cancel());
    ref.listen(orderDraftProvider, (before, draft) {
      // Chỉ gõ ghi chú: tiền không đổi, không tính lại.
      final noteOnly =
          before != null &&
          identical(before.lines, draft.lines) &&
          identical(before.customer, draft.customer);
      if (!noteOnly) _onDraftChanged(draft);
    });
    final draft = ref.read(orderDraftProvider);
    final demoSaving = opening.demoSaving;
    final (tab, given) = demoSaving ? (PayTab.cash, kDemoGiven) : _start(draft);
    if (draft.lineCount > 0) unawaited(Future.microtask(_quoteNow));
    return PaymentState._(
      customer: draft.customer,
      total: draft.total,
      lineCount: draft.lineCount,
      unpricedCount: _unpriced(draft),
      given: given,
      method: tab == PayTab.transfer
          ? SalePaymentMethod.transfer
          : SalePaymentMethod.cash,
      credit: tab == PayTab.debt,
      demoSaving: demoSaving,
      saving: demoSaving,
    );
  }

  static int _unpriced(OrderDraft draft) =>
      draft.lines.where((l) => l.unpriced).length;

  /// Thẻ và tiền khách đưa lúc mở màn: khách sỉ ở Ghi nợ, khách lẻ ở tiền mặt đủ đơn.
  ///
  /// Đơn mở lại từ "Cần xem lại" thì theo lần bán trước: khách đã trả tiền mà màn lại mở ở
  /// Ghi nợ thì bấm lưu là ghi nợ oan cho khách.
  (PayTab, int) _start(OrderDraft draft) {
    final retail = draft.customer.isRetail;
    final replaces = draft.replaces;
    final old = replaces == null
        ? null
        : ref.read(outboxProvider.notifier).byId(replaces);
    final paid = old?.info.integerOrNull('cash_given') ?? 0;
    if (old == null || paid == 0) {
      return retail ? (PayTab.cash, draft.total) : (PayTab.debt, 0);
    }
    final transfer =
        SalePaymentMethod.parse(old.info.strOrNull('method')) ==
        SalePaymentMethod.transfer;
    final short = !retail && paid < old.amount && paid < draft.total;
    return (
      transfer ? PayTab.transfer : PayTab.cash,
      short ? paid : draft.total,
    );
  }

  void _onDraftChanged(OrderDraft draft) {
    if (state.saving || state.saved) return;
    // Đang ghi nợ mà đơn đổi sang khách lẻ thì về tiền mặt, đủ tiền đơn.
    final credit = state.credit && !draft.customer.isRetail;
    state = state._copy(
      customer: draft.customer,
      total: draft.total,
      lineCount: draft.lineCount,
      unpricedCount: _unpriced(draft),
      credit: credit,
      given: credit
          ? 0
          : (state.credit || state.given == state.total ? draft.total : null),
      saveError: null,
    );
    if (draft.lineCount > 0) _quoteNow();
  }

  void setGiven(int value) {
    if (value == state.given || state.saving || state.credit) return;
    // Lỗi nghiệp vụ của lần lưu trước không còn đúng khi đã đổi số; mất mạng thì giữ để bấm "Lưu lại".
    state = state.retrying
        ? state._copy(given: value)
        : state._copy(given: value, saveError: null);
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 300), _quoteNow);
  }

  /// Đổi ghi nợ / tiền mặt / chuyển khoản. Ghi nợ là khách đưa 0đ, gửi máy chủ như đơn tiền mặt
  /// chưa trả đồng nào; rời ghi nợ thì tiền khách đưa về đủ tiền đơn. Sang chuyển khoản mà số
  /// đang nhập có tiền thối (chip làm tròn) thì cũng đặt về đủ tiền đơn.
  void setTab(PayTab tab) {
    if (tab == state.tab || state.saving) return;
    final credit = tab == PayTab.debt;
    if (credit && state.retail) return;
    var next = state._copy(
      credit: credit,
      method: tab == PayTab.transfer
          ? SalePaymentMethod.transfer
          : SalePaymentMethod.cash,
      given: credit ? 0 : (state.credit ? state.total : null),
    );
    if (next.transferOver) next = next._copy(given: next.total);
    state = state.retrying ? next : next._copy(saveError: null);
    _quoteNow();
  }

  /// Phím của [NumberPad]: '0'..'9', '000', 'del'.
  void onKey(String key) {
    if (state.saving || state.credit) return;
    var digits = state.given == 0 ? '' : '${state.given}';
    digits = key == 'del'
        ? (digits.isEmpty ? '' : digits.substring(0, digits.length - 1))
        : digits + key;
    if (digits.length > 12) return;
    setGiven(int.tryParse(digits) ?? 0);
  }

  /// Tính lại ngay (nút "Tính lại" khi lần trước lỗi).
  void requote() => _quoteNow();

  Future<void> _quoteNow() async {
    _debounce?.cancel();
    if (!ref.mounted || state.lineCount == 0 || state.saved) return;
    final seq = ++_quoteSeq;
    // Khách thêm, lô nhận lúc mất mạng chưa có trên máy chủ: có mạng cũng tính trên máy.
    if (!ref.read(networkProvider) ||
        state.customer.isLocal ||
        ref.read(orderDraftProvider).lines.any((l) => l.lotId < 0)) {
      _quoteLocal();
      return;
    }
    final body = ref
        .read(orderDraftProvider)
        .saleBody(cashGiven: state.given, method: state.method);
    try {
      final result = await quoteSale(body);
      if (!ref.mounted || seq != _quoteSeq) return;
      state = state._copy(quote: result, quoteError: null, localQuote: false);
    } on Object catch (e) {
      if (!ref.mounted || seq != _quoteSeq) return;
      if (e is ApiException && e.isNetwork) {
        _quoteLocal();
        return;
      }
      state = state._copy(quoteError: e);
    }
  }

  /// Nợ cũ của khách sỉ khi mất mạng: theo bản chụp trên máy (đã tính các đơn, lần thu chờ
  /// gửi), chưa có bản chụp thì theo nợ lúc chọn khách.
  int? _offlineDebt() {
    final customer = state.customer;
    if (customer.isRetail) return null;
    return ref.read(offlineViewProvider)?.customerDebt(customer.id!) ??
        customer.debt;
  }

  void _quoteLocal() {
    state = state._copy(
      quote: localQuote(
        total: state.total,
        given: state.given,
        debt: _offlineDebt(),
      ),
      quoteError: null,
      localQuote: true,
    );
  }

  /// Lưu đơn qua hàng chờ gửi ([SyncNotifier.submit]). Máy chủ nhận ngay thì như trước:
  /// làm trống đơn đang tạo và tải lại `GET /me`. Mất mạng thì đơn nằm trên máy (hộp "Đã lưu
  /// đơn" báo chờ gửi), đơn đang tạo cũng làm trống để bán đơn tiếp.
  ///
  /// Gửi kèm tiền trả lại khách đang hiện (`expected_change`): nợ của khách vừa đổi ở máy khác
  /// thì máy chủ không lưu (`CHANGE_AMOUNT_DIFFERS`) và màn tính lại. Lô không đủ (409) thì
  /// tải lại danh mục để số còn trên thẻ đúng.
  Future<SavedSale?> save() async {
    if (!state.canSave) return null;
    _debounce?.cancel();
    state = state._copy(saving: true, saveError: null);
    // Lấy sẵn trước khi chờ máy chủ: lưu xong mà màn đã đóng thì vẫn phải làm trống đơn.
    final draft = ref.read(orderDraftProvider.notifier);
    final lastSale = ref.read(lastSavedSaleProvider.notifier);
    final session = ref.read(sessionProvider.notifier);
    final catalog = ref.read(sellCatalogProvider.notifier);
    final sync = ref.read(syncProvider.notifier);
    final order = ref.read(orderDraftProvider);
    final who = ref.read(sessionProvider);
    // Cách chia tiền đúng với số đang nhập (kết quả trên màn có thể chưa kịp tính lại).
    final quote = localQuote(
      total: state.total,
      given: state.given,
      debt: state.retail ? null : state.oldDebt,
    );
    final given = state.given;
    final method = state.method;
    try {
      final result = await sync.submit(
        (offline) => saleOp(
          draft: order,
          given: given,
          method: method,
          quote: quote,
          userId: who.userId ?? 0,
          userName: who.staffName,
          stallId: who.stallId,
          offline: offline,
        ),
        // Đơn mở lại từ "Cần xem lại": bản cũ bị thay khi bản này lưu xong.
        replaces: order.replaces,
      );
      final SavedSale sale;
      switch (result) {
        case SubmitSent(:final response):
          sale = SavedSale.fromJson(
            response.obj('data'),
            justSaved: true,
            debtAfter: response.integerOrNull('debt_after'),
          );
          // Chip ca và "đơn thứ N" đổi theo đơn vừa lưu. Danh mục tự tải lại khi
          // màn Bán hàng mở hộp "Đã lưu đơn".
          session.refreshMeQuietly();
        case SubmitQueued(:final op):
          sale = savedFromOp(op);
      }
      lastSale.set(sale);
      // Đánh dấu đã lưu trước khi làm trống đơn, để số trên màn không nhảy về 0.
      if (ref.mounted) state = state._copy(saved: true, saving: false);
      draft.clear();
      return sale;
    } on Object catch (e) {
      if (e is ApiException) {
        // Chỉ là làm mới phụ: `load` tự giữ lỗi, không ném ra.
        if (e.code == 'LOT_INSUFFICIENT') unawaited(catalog.load());
      }
      if (ref.mounted) {
        state = state._copy(saving: false, saveError: e);
        // Nợ của khách vừa đổi: tính lại để màn hiện số đúng trước khi lưu lại.
        if (e is ApiException && e.code == 'CHANGE_AMOUNT_DIFFERS') {
          unawaited(_quoteNow());
        }
      }
      return null;
    }
  }
}

/// Phụ đề màn thanh toán: "Quán cơm Út Mười, 3 dòng".
String paymentSubtitle(
  DraftCustomer customer,
  int lineCount, {
  bool tablet = false,
}) => '${tablet ? 'Đơn của ' : ''}${customer.name}, $lineCount dòng';

/// Mở thanh toán: tablet là hộp giữa 760 có bàn phím số, điện thoại là màn con.
Future<void> openPayment(
  BuildContext context, {
  bool offline = false,
  bool demoSaving = false,
}) async {
  final demo = demoSaving ? '?demo=saving' : (offline ? '?demo=offline' : '');
  if (!isTablet(context)) {
    context.push('/ban-hang/thanh-toan$demo');
    return;
  }
  final opening = PaymentOpening(demoSaving: demoSaving);
  final draft = context.providers.read(orderDraftProvider);
  final saved = await showAppModal<bool>(
    context,
    title: 'Thanh toán',
    subtitle: paymentSubtitle(draft.customer, draft.lineCount, tablet: true),
    tabletWidth: 760,
    builder: (context) => PaymentForm(opening: opening),
    footer: (context) => Consumer(
      builder: (context, ref, _) {
        final saving = ref.watch(
          paymentProvider(opening).select((s) => s.saving),
        );
        return ModalFooter(
          actions: [
            AppButton(
              label: 'Quay lại',
              variant: ButtonVariant.secondary,
              onPressed: saving ? null : () => Navigator.of(context).pop(false),
            ),
            SaveOrderButton(
              opening: opening,
              expand: false,
              offline: offline,
              onSaved: () => Navigator.of(context).pop(true),
            ),
          ],
        );
      },
    ),
  );
  if (saved == true && context.mounted) context.go('/ban-hang/da-luu');
}

/// Số tiền khách đưa mẫu ở khung H03.
const kDemoGiven = 1000000;

/// Nút "Lưu đơn" / "Đang lưu đơn" (H03) / "Lưu lại" (sau khi mất mạng).
class SaveOrderButton extends ConsumerWidget {
  const SaveOrderButton({
    super.key,
    required this.opening,
    required this.onSaved,
    this.expand = true,
    this.offline = false,
    this.height = 48,
  });

  final PaymentOpening opening;
  final VoidCallback onSaved;
  final bool expand;
  final bool offline;
  final double height;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final c = ref.watch(paymentProvider(opening));
    return AppButton(
      label: c.saving ? 'Đang lưu đơn' : (c.retrying ? 'Lưu lại' : 'Lưu đơn'),
      icon: AppIcons.check,
      loading: c.saving,
      expand: expand,
      height: height,
      onPressed: c.canSave
          ? () async {
              if (offline) {
                showToast(context, kOfflineSaveMessage);
                return;
              }
              final result = await ref
                  .read(paymentProvider(opening).notifier)
                  .save();
              if (result != null && context.mounted) onSaved();
            }
          : null,
    );
  }
}

/// Thân màn thanh toán: tổng đơn, nợ cũ, hình thức trả, tiền khách đưa, chip gợi ý, khối "Kết quả".
/// Tablet có thêm bàn phím số bên phải. Khách sỉ chọn "Ghi nợ" thì không phải nhập tiền: ẩn ô tiền,
/// chip và bàn phím số.
class PaymentForm extends ConsumerStatefulWidget {
  const PaymentForm({super.key, required this.opening});

  final PaymentOpening opening;

  @override
  ConsumerState<PaymentForm> createState() => _PaymentFormState();
}

class _PaymentFormState extends ConsumerState<PaymentForm> {
  final _given = TextEditingController();
  late final _note = TextEditingController(
    text: ref.read(orderDraftProvider).note,
  );

  /// Trạng thái và các dòng của đơn đang hiện, đọc ở đầu [build].
  late PaymentState c;
  late List<DraftLine> _lines;

  PaymentNotifier get _payment =>
      ref.read(paymentProvider(widget.opening).notifier);

  static String _format(int v) => v == 0 ? '' : number(v);

  @override
  void initState() {
    super.initState();
    _given.text = _format(ref.read(paymentProvider(widget.opening)).given);
  }

  @override
  void dispose() {
    _given.dispose();
    _note.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // Số tiền đổi từ chip gợi ý, bàn phím số hoặc khi đơn đổi: nạp lại vào ô nhập.
    ref.listen(paymentProvider(widget.opening).select((s) => s.given), (
      _,
      given,
    ) {
      if (parseMoney(_given.text) != given) _given.text = _format(given);
    });
    c = ref.watch(paymentProvider(widget.opening));
    _lines = ref.watch(orderDraftProvider.select((d) => d.lines));
    final tablet = isTablet(context);
    final form = _form(tablet);
    return PopScope(
      canPop: !c.locked,
      child: tablet && !c.credit
          ? Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(child: form),
                const SizedBox(width: 20),
                SizedBox(
                  width: 250,
                  child: NumberPad(
                    onKey: _payment.onKey,
                    keyHeight: 54,
                    gap: 8,
                  ),
                ),
              ],
            )
          : form,
    );
  }

  Widget _form(bool tablet) {
    // Chuyển khoản không thối tiền: bỏ các chip làm tròn.
    final suggestions = c.transfer
        ? const <int>[]
        : roundSuggestions(c.total, retail: c.retail);
    final enabled = !c.saving && !c.saved;
    final saveError = c.saveError;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SummaryBox(
          lines: [
            SummaryLine('Tổng tiền đơn', money(c.total), emphasis: true),
            if (!c.retail) SummaryLine('Nợ cũ của khách', money(c.oldDebt)),
          ],
        ),
        const SizedBox(height: 11),
        const FieldLabel('Hình thức trả'),
        SegmentedTabs<PayTab>(
          options: PayTab.of(retail: c.retail),
          selected: c.tab,
          labelOf: (t) => t.label,
          flexOf: c.retail ? null : (t) => t.flex,
          onChanged: enabled ? _payment.setTab : (_) {},
        ),
        SizedBox(height: c.credit ? 12 : 11),
        if (!c.credit) ...[
          FieldLabel(c.transfer ? 'Tiền khách chuyển' : 'Tiền khách đưa'),
          AppTextField(
            controller: _given,
            height: tablet ? 60 : 58,
            fontSize: tablet ? 26 : 24,
            fontWeight: AppText.semibold,
            textAlign: TextAlign.end,
            forceFocusStyle: true,
            enabled: enabled,
            keyboardType: tablet ? TextInputType.none : TextInputType.number,
            inputFormatters: [MoneyInputFormatter()],
            onChanged: (t) => _payment.setGiven(parseMoney(t)),
          ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              ChoiceChipButton(
                label: 'Đủ ${money(c.total)}',
                height: 44,
                selected: c.given == c.total,
                onTap: enabled ? () => _payment.setGiven(c.total) : null,
              ),
              for (final v in suggestions)
                ChoiceChipButton(
                  label: money(v),
                  height: 44,
                  selected: c.given == v,
                  onTap: enabled ? () => _payment.setGiven(v) : null,
                ),
            ],
          ),
          const SizedBox(height: 12),
        ],
        const FieldLabel('Ghi chú đơn hàng'),
        NoteField(
          key: const Key('order-note'),
          controller: _note,
          hint: 'Giờ giao, không bắt buộc',
          enabled: enabled,
          onChanged: ref.read(orderDraftProvider.notifier).setNote,
        ),
        const SizedBox(height: 12),
        // Khách chuyển khoản: mã QR hiện sau khi lưu, nội dung là mã thật của đơn.
        if (c.transfer && c.given > 0) ...[
          const TransferQrHint(saveLabel: 'Lưu đơn', document: 'mã đơn'),
          const SizedBox(height: 12),
        ],
        if (c.unpricedCount > 0) ...[
          UnpricedNote(count: c.unpricedCount),
          const SizedBox(height: 10),
        ],
        if (saveError != null) ...[
          _errorCallout(saveError, saving: true),
          const SizedBox(height: 10),
        ],
        _result(),
        const SizedBox(height: 11),
        Text(switch ((c.tab, c.retail)) {
          (PayTab.debt, _) =>
            'Khách chưa trả tiền lúc này, cả đơn ghi vào nợ. Khách trả sau thì ghi ở Khách nợ.',
          (PayTab.cash, true) =>
            'Khách lẻ trả đủ khi mua. Tiền dư thì trả lại khách.',
          (PayTab.cash, false) =>
            'Tiền khách đưa trả cho đơn này trước. Phần dư mới trừ vào nợ cũ, còn dư nữa thì trả lại khách.',
          (PayTab.transfer, true) =>
            'Khách lẻ chuyển khoản đúng số tiền đơn. Chuyển khoản không có tiền thối.',
          (PayTab.transfer, false) =>
            'Tiền khách chuyển trả cho đơn này trước, phần dư trừ vào nợ cũ. Chuyển khoản không có tiền thối.',
        }, style: AppText.s(13, c: AppColors.textSecondary, lh: 19.5)),
      ],
    );
  }

  /// Khối "Kết quả" từ `POST /sales/quote`, hoặc câu báo vì sao chưa lưu được.
  Widget _result() {
    final error = c.quoteError;
    if (c.retailShort) {
      // Báo ngay khi gõ, không chờ máy chủ; câu chữ lấy của máy chủ khi đã có.
      final server =
          error is ApiException && error.code == 'RETAIL_MUST_PAY_FULL'
          ? error.message
          : 'Khách lẻ phải trả đủ. Muốn ghi nợ thì chọn khách sỉ.';
      return Callout(
        '$server Còn thiếu ${money(c.total - c.given)}.',
        tone: CalloutTone.danger,
      );
    }
    if (c.transferOver) {
      final server = error is ApiException && error.code == 'TRANSFER_OVERPAID'
          ? error.message
          : 'Chuyển khoản không có tiền thối. Khách chỉ chuyển tối đa ${money(c.transferMax)}.';
      return Callout(server, tone: CalloutTone.danger);
    }
    final quote = c.quote;
    // Máy chủ báo chuyển dư mà app chưa thấy (nợ cũ đã đổi) thì vẫn hiện câu của máy chủ.
    if (error != null &&
        !(error is ApiException && error.code == 'RETAIL_MUST_PAY_FULL')) {
      return _errorCallout(error, saving: false);
    }
    if (quote == null) {
      return const Skeleton(height: 76, radius: AppRadius.lg);
    }
    return _ResultBox(
      quote: quote,
      retail: c.retail,
      unpriced: c.unpricedCount > 0,
    );
  }

  /// Lỗi khi tính thử hoặc khi lưu. Lô không đủ thì có nút sửa dòng (hộp chọn lô tải lại tồn).
  Widget _errorCallout(Object error, {required bool saving}) {
    var text = errorText(error);
    Widget? action;
    if (error is ApiException) {
      if (error.isNetwork) {
        text = saving
            ? 'Mất kết nối mạng, đơn chưa lưu. Có mạng lại thì bấm "Lưu lại", máy chủ không tạo hai đơn.'
            : 'Mất kết nối mạng, chưa tính được kết quả.';
        if (!saving) {
          action = _calloutButton('Tính lại', _payment.requote);
        }
      } else if (error.code == 'LOT_INSUFFICIENT') {
        final lotId = error.meta.integerOrNull('lot_id');
        final remaining = error.meta.numberOrNull('remaining_qty');
        final index = _lines.indexWhere((l) => l.lotId == lotId);
        if (index >= 0) {
          final line = _lines[index];
          if (remaining != null) {
            text =
                '${error.message} Lô nhận ${dayMonth(line.lotReceivedAt)} chỉ còn ${qty(remaining)} ${line.baseUnit}.';
          }
          action = _calloutButton(
            'Sửa dòng ${line.productName}',
            () => showLotPicker(
              context,
              productId: line.productId,
              productName: line.productName,
              editIndex: index,
            ),
          );
        } else if (remaining != null) {
          text = '${error.message} Lô chỉ còn ${qty(remaining)}.';
        }
      } else if (error.code == 'IDEMPOTENCY_KEY_REUSED') {
        text =
            'Lần gửi trước có thể đã lưu được đơn. Xem lại ở Đơn trong ca trước khi bấm lưu lần nữa.';
      }
    }
    return Callout(
      text,
      tone: CalloutTone.danger,
      child: action == null
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [Text(text), const SizedBox(height: 8), action],
            ),
    );
  }

  Widget _calloutButton(String label, VoidCallback onPressed) => AppButton(
    label: label,
    variant: ButtonVariant.secondary,
    height: 36,
    fontSize: 14,
    padding: const EdgeInsets.symmetric(horizontal: 12),
    onPressed: c.saving ? null : onPressed,
  );
}

/// Khối "Kết quả": nhãn trạng thái và các dòng ghi nợ, trừ nợ, trả lại.
class _ResultBox extends StatelessWidget {
  const _ResultBox({
    required this.quote,
    required this.retail,
    required this.unpriced,
  });
  final SaleQuote quote;
  final bool retail;

  /// Đơn còn món 0đ chưa chốt giá.
  final bool unpriced;

  @override
  Widget build(BuildContext context) {
    final q = quote;
    final lines = paymentResultLines(
      retail: retail,
      status: q.paymentStatus,
      debtAmount: q.debtAmount,
      debtPayment: q.debtPaymentAmount,
      change: q.changeAmount,
      debtAfter: q.debtAfter,
    );
    return Container(
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      decoration: BoxDecoration(
        color: q.paymentStatus == 'paid'
            ? AppColors.primaryTint
            : AppColors.resultBg,
        borderRadius: BorderRadius.circular(AppRadius.lg),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  'Kết quả',
                  style: AppText.s(15, w: AppText.semibold, lh: 22),
                ),
              ),
              // Đơn chưa chốt giá thì chưa thể gọi là "Trả đủ".
              if (unpriced && q.paymentStatus == 'paid')
                const UnpricedTag()
              else
                StatusTag(
                  q.paymentStatusLabel,
                  tone: paymentTone(q.paymentStatus),
                ),
            ],
          ),
          for (final (label, value) in lines)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      label,
                      style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
                    ),
                  ),
                  Text(
                    money(value),
                    style: AppText.s(15, w: AppText.semibold, lh: 22),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
