import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../api/api_client.dart';
import '../../../core/format.dart';
import '../../../core/layout.dart';
import '../../../core/theme.dart';
import '../../../data/order_draft.dart';
import '../../../data/session.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/inputs.dart';
import '../../../widgets/load_states.dart';
import '../../../widgets/modals.dart';
import '../sell_api.dart';
import '../sell_data.dart';
import 'lot_picker_sheet.dart';

const kOfflineSaveMessage =
    'Mất kết nối mạng. Chưa lưu được đơn cho tới khi có mạng lại.';

/// Trạng thái màn thanh toán (A05, H03).
///
/// Kết quả (trả đủ, một phần, ghi nợ, nợ sau đơn, tiền thối) lấy từ `POST /sales/quote`,
/// gọi lại sau khi người dùng ngừng gõ 300 ms. "Lưu đơn" gửi `POST /sales` kèm
/// `Idempotency-Key` giữ trong [OrderDraft] tới khi lưu xong.
///
/// Số trên màn chụp từ đơn đang tạo và cập nhật khi đơn đổi (sửa dòng sau khi lô không đủ);
/// lưu xong thì giữ nguyên số tới lúc chuyển sang hộp "Đã lưu đơn".
class PaymentController extends ChangeNotifier {
  PaymentController({int? initialGiven, this.demoSaving = false})
    : saving = demoSaving {
    _snapshot();
    given = initialGiven ?? total;
    _draft.addListener(_onDraftChanged);
    if (lineCount > 0) _quoteNow();
  }

  OrderDraft get _draft => OrderDraft.instance;

  late DraftCustomer customer;
  late int total;
  late int lineCount;
  late int given;
  bool saving;

  /// Khung mẫu H03 (`?demo=saving`): chỉ hiện trạng thái đang lưu, vẫn cho đóng.
  final bool demoSaving;

  /// Đã lưu xong, đang chuyển sang hộp "Đã lưu đơn".
  bool saved = false;

  /// Kết quả tính thử gần nhất và lỗi của lần tính gần nhất.
  SaleQuote? quote;
  Object? quoteError;

  /// Lỗi của lần bấm "Lưu đơn" gần nhất.
  Object? saveError;

  Timer? _debounce;
  int _quoteSeq = 0;
  bool _disposed = false;

  /// Đang lưu thật thì không cho rời màn.
  bool get locked => saving && !demoSaving;

  bool get retail => customer.isRetail;

  /// Nợ cũ: lấy từ máy chủ (`debt_before`), chưa tính xong thì dùng nợ lúc chọn khách.
  int get oldDebt => retail ? 0 : (quote?.debtBefore ?? customer.debt);

  /// Khách lẻ không được ghi nợ (`RETAIL_MUST_PAY_FULL`).
  bool get retailShort => retail && given < total;
  bool get canSave => !saving && !saved && lineCount > 0 && !retailShort;

  /// Lần lưu trước mất mạng: bấm lại sẽ gửi đúng mã cũ.
  bool get retrying =>
      saveError is ApiException && (saveError as ApiException).isNetwork;

  void _snapshot() {
    customer = _draft.customer;
    total = _draft.total;
    lineCount = _draft.lineCount;
  }

  void _onDraftChanged() {
    if (saving || saved || _disposed) return;
    final oldTotal = total;
    _snapshot();
    if (given == oldTotal) given = total;
    saveError = null;
    _notify();
    if (lineCount > 0) _quoteNow();
  }

  void setGiven(int value) {
    if (value == given || saving) return;
    given = value;
    // Lỗi nghiệp vụ của lần lưu trước không còn đúng khi đã đổi số; mất mạng thì giữ để bấm "Lưu lại".
    if (!retrying) saveError = null;
    _notify();
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 300), _quoteNow);
  }

  /// Phím của [NumberPad]: '0'..'9', '000', 'del'.
  void onKey(String key) {
    if (saving) return;
    var digits = given == 0 ? '' : '$given';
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
    if (lineCount == 0 || saved) return;
    final seq = ++_quoteSeq;
    try {
      final result = await quoteSale(_draft.saleBody(cashGiven: given));
      if (_disposed || seq != _quoteSeq) return;
      quote = result;
      quoteError = null;
    } on Object catch (e) {
      if (_disposed || seq != _quoteSeq) return;
      quoteError = e;
    }
    _notify();
  }

  /// `POST /sales`. Thành công thì làm trống đơn đang tạo và tải lại `GET /me`.
  /// Lô không đủ (409) thì tải lại danh mục để số còn trên thẻ đúng.
  Future<SavedSale?> save() async {
    if (!canSave) return null;
    _debounce?.cancel();
    saving = true;
    saveError = null;
    _notify();
    final draft = _draft;
    try {
      final sale = await createSale(
        draft.saleBody(cashGiven: given),
        idempotencyKey: draft.saveKey,
      );
      SellSession.lastSale = sale;
      saved = true;
      saving = false;
      draft.clear();
      // Chip ca và "đơn thứ N" đổi theo đơn vừa lưu. Danh mục tự tải lại khi
      // màn Bán hàng mở hộp "Đã lưu đơn".
      unawaited(_quietly(AppSession.instance.refreshMe));
      _notify();
      return sale;
    } on Object catch (e) {
      saving = false;
      saveError = e;
      if (e is ApiException) {
        // Mã đã dùng cho một nội dung khác: lần gửi trước đã lưu được ở máy chủ.
        if (e.code == 'IDEMPOTENCY_KEY_REUSED') draft.dropSaveKey();
        if (e.code == 'LOT_INSUFFICIENT') {
          unawaited(_quietly(SellCatalog.instance.load));
        }
      }
      _notify();
      return null;
    }
  }

  static Future<void> _quietly(Future<Object?> Function() call) async {
    try {
      await call();
    } on Object {
      // Chỉ là làm mới phụ, lỗi thì để lần sau.
    }
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    _debounce?.cancel();
    _draft.removeListener(_onDraftChanged);
    super.dispose();
  }
}

/// Phụ đề màn thanh toán: "Quán cơm Út Mười, 3 dòng, chỉ nhận tiền mặt".
String paymentSubtitle(PaymentController c, {bool tablet = false}) =>
    '${tablet ? 'Đơn của ' : ''}${c.customer.name}, ${c.lineCount} dòng, chỉ nhận tiền mặt';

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
  final c = PaymentController(
    initialGiven: demoSaving ? kDemoGiven : null,
    demoSaving: demoSaving,
  );
  final saved = await showAppModal<bool>(
    context,
    title: 'Thanh toán',
    subtitle: paymentSubtitle(c, tablet: true),
    tabletWidth: 760,
    builder: (context) => PaymentForm(controller: c, disposeController: true),
    footer: (context) => ListenableBuilder(
      listenable: c,
      builder: (context, _) => ModalFooter(
        actions: [
          AppButton(
            label: 'Quay lại',
            variant: ButtonVariant.secondary,
            onPressed: c.saving ? null : () => Navigator.of(context).pop(false),
          ),
          SaveOrderButton(
            controller: c,
            expand: false,
            offline: offline,
            onSaved: () => Navigator.of(context).pop(true),
          ),
        ],
      ),
    ),
  );
  if (saved == true && context.mounted) context.go('/ban-hang/da-luu');
}

/// Số tiền khách đưa mẫu ở khung H03.
const kDemoGiven = 1000000;

/// Nút "Lưu đơn" / "Đang lưu đơn" (H03) / "Lưu lại" (sau khi mất mạng).
class SaveOrderButton extends StatelessWidget {
  const SaveOrderButton({
    super.key,
    required this.controller,
    required this.onSaved,
    this.expand = true,
    this.offline = false,
    this.height = 48,
  });

  final PaymentController controller;
  final VoidCallback onSaved;
  final bool expand;
  final bool offline;
  final double height;

  @override
  Widget build(BuildContext context) {
    final c = controller;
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
              final result = await c.save();
              if (result != null && context.mounted) onSaved();
            }
          : null,
    );
  }
}

/// Thân màn thanh toán: tổng đơn, nợ cũ, tiền khách đưa, chip gợi ý, khối "Kết quả".
/// Tablet có thêm bàn phím số bên phải.
class PaymentForm extends StatefulWidget {
  const PaymentForm({
    super.key,
    required this.controller,
    this.disposeController = false,
  });

  final PaymentController controller;

  /// Hủy [controller] khi thân bị gỡ (dùng trong hộp thoại).
  final bool disposeController;

  @override
  State<PaymentForm> createState() => _PaymentFormState();
}

class _PaymentFormState extends State<PaymentForm> {
  PaymentController get c => widget.controller;
  late final _given = TextEditingController(text: _format(c.given));

  static String _format(int v) => v == 0 ? '' : number(v);

  @override
  void initState() {
    super.initState();
    c.addListener(_sync);
  }

  void _sync() {
    if (parseMoney(_given.text) != c.given) _given.text = _format(c.given);
    setState(() {});
  }

  @override
  void dispose() {
    c.removeListener(_sync);
    if (widget.disposeController) c.dispose();
    _given.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final form = _form(tablet);
    return PopScope(
      canPop: !c.locked,
      child: tablet
          ? Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(child: form),
                const SizedBox(width: 20),
                SizedBox(
                  width: 250,
                  child: NumberPad(onKey: c.onKey, keyHeight: 54, gap: 8),
                ),
              ],
            )
          : form,
    );
  }

  Widget _form(bool tablet) {
    final suggestions = roundSuggestions(c.total, retail: c.retail);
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
        const FieldLabel('Tiền khách đưa'),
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
          onChanged: (t) => c.setGiven(parseMoney(t)),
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
              onTap: enabled ? () => c.setGiven(c.total) : null,
            ),
            for (final v in suggestions)
              ChoiceChipButton(
                label: money(v),
                height: 44,
                selected: c.given == v,
                onTap: enabled ? () => c.setGiven(v) : null,
              ),
            if (!c.retail)
              ChoiceChipButton(
                label: 'Ghi nợ cả đơn',
                height: 44,
                selected: c.given == 0,
                onTap: enabled ? () => c.setGiven(0) : null,
              ),
          ],
        ),
        const SizedBox(height: 12),
        if (saveError != null) ...[
          _errorCallout(saveError, saving: true),
          const SizedBox(height: 10),
        ],
        _result(),
        const SizedBox(height: 11),
        Text(
          c.retail
              ? 'Khách lẻ trả đủ khi mua. Tiền dư thì trả lại khách.'
              : 'Tiền khách đưa trả cho đơn này trước. Phần dư mới trừ vào nợ cũ, còn dư nữa thì trả lại khách.',
          style: AppText.s(13, c: AppColors.textSecondary, lh: 19.5),
        ),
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
    final quote = c.quote;
    if (error != null &&
        !(error is ApiException && error.code == 'RETAIL_MUST_PAY_FULL')) {
      return _errorCallout(error, saving: false);
    }
    if (quote == null) {
      return const Skeleton(height: 76, radius: AppRadius.lg);
    }
    return _ResultBox(quote: quote, retail: c.retail);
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
          action = _calloutButton('Tính lại', c.requote);
        }
      } else if (error.code == 'LOT_INSUFFICIENT') {
        final lotId = error.meta.integerOrNull('lot_id');
        final remaining = error.meta.numberOrNull('remaining_qty');
        final draft = OrderDraft.instance;
        final index = draft.lines.indexWhere((l) => l.lotId == lotId);
        if (index >= 0) {
          final line = draft.lines[index];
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
  const _ResultBox({required this.quote, required this.retail});
  final SaleQuote quote;
  final bool retail;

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
