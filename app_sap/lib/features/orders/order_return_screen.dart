import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'orders_api.dart';
import 'orders_data.dart';
import 'widgets/order_bits.dart';

/// Số trả lại của từng dòng trong một lần khách trả hàng (B04).
///
/// Mỗi lần đổi số, sau một nhịp ngắn gọi `POST /sales/{id}/returns/quote` để máy chủ tính
/// phần trừ nợ và tiền trả lại. Bấm ghi nhận thì gửi `POST /sales/{id}/returns` kèm
/// `Idempotency-Key`; mã giữ nguyên cho tới khi ghi được, để mất mạng bấm lại không ghi hai lần.
class ReturnDraft extends ChangeNotifier {
  ReturnDraft(this.sale)
    : _qty = List<num?>.filled(sale.lines.length, 0),
      _checked = List<bool>.filled(sale.lines.length, false);

  static const quoteDelay = Duration(milliseconds: 300);

  final Sale sale;
  final List<num?> _qty;
  final List<bool> _checked;

  /// Số còn trả được máy chủ báo lại (`RETURN_EXCEEDS_SOLD`), theo id dòng.
  final _maxOverride = <int, double>{};

  /// Lỗi của từng dòng từ máy chủ, theo id dòng.
  final _lineErrors = <int, String>{};

  ReturnQuote? quote;
  bool quoting = false;

  /// Lỗi tính thử (mất mạng...): vẫn cho ghi nhận, máy chủ tính lại khi ghi.
  Object? quoteError;

  bool submitting = false;

  /// Lỗi của lần ghi nhận gần nhất, hiện trong khung nhập.
  String? submitError;

  String? _key;
  Timer? _timer;
  int _ticket = 0;
  bool _disposed = false;

  List<SaleLine> get lines => sale.lines;

  bool isChecked(int i) => _checked[i];
  num? qtyOf(int i) => _qty[i];

  /// Số tối đa còn trả được của dòng.
  double maxOf(int i) =>
      _maxOverride[lines[i].id] ?? lines[i].returnableQuantity;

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

  List<Json> get _body => [
    for (var i = 0; i < lines.length; i++)
      if (_checked[i] && !hasError(i) && _qty[i]! > 0)
        {'sale_line_id': lines[i].id, 'quantity': apiQty(_qty[i]!)},
  ];

  bool get _anyError => [
    for (var i = 0; i < lines.length; i++) _checked[i] && hasError(i),
  ].contains(true);

  bool get canSubmit => !submitting && !_anyError && _body.isNotEmpty;

  /// Đã chọn hàng trả nhưng chưa có kết quả tính thử của máy chủ.
  bool get awaitingQuote => _body.isNotEmpty && quote == null;

  /// Tích chọn dòng: số trả lại mặc định 1 (hoặc cả phần còn lại nếu chưa tới 1).
  num toggle(int i, bool checked) {
    if (isDone(i)) return 0;
    _checked[i] = checked;
    final max = maxOf(i);
    _qty[i] = checked ? (max < 1 ? max : 1) : 0;
    _changed();
    return _qty[i]!;
  }

  void setQty(int i, num? q) {
    _qty[i] = q;
    _checked[i] = q == null || q > 0;
    _changed();
  }

  void _changed() {
    _timer?.cancel();
    _ticket++;
    quote = null;
    quoteError = null;
    quoting = false;
    submitError = null;
    _lineErrors.clear();
    notifyListeners();
    if (_body.isEmpty || _anyError) return;
    _timer = Timer(quoteDelay, _runQuote);
  }

  Future<void> _runQuote() async {
    final ticket = ++_ticket;
    quoting = true;
    notifyListeners();
    try {
      final q = await quoteReturn(sale.id, _body);
      if (_disposed || ticket != _ticket) return;
      quote = q;
    } on Exception catch (e) {
      if (_disposed || ticket != _ticket) return;
      quoteError = e;
      _readError(e);
    }
    quoting = false;
    notifyListeners();
  }

  /// Ghi nhận trả hàng. Trả về kết quả, hoặc `null` khi lỗi (lỗi ở [submitError]).
  Future<ReturnResult?> submit() async {
    if (!canSubmit) return null;
    _timer?.cancel();
    _key ??= ApiClient.newIdempotencyKey();
    submitting = true;
    submitError = null;
    notifyListeners();
    try {
      final res = await createReturn(sale.id, _body, idempotencyKey: _key!);
      _key = null;
      OrdersStore.instance.saleChanged(res.sale);
      return res;
    } on Exception catch (e) {
      if (e is ApiException && e.code == 'IDEMPOTENCY_KEY_REUSED') _key = null;
      submitError = errorText(e);
      _readError(e);
      if (e is ApiException &&
          (e.isConflict ||
              e.code == 'RETURN_EXCEEDS_SOLD' ||
              e.code == 'IDEMPOTENCY_KEY_REUSED')) {
        // Đơn đã đổi (máy khác, hoặc lần gửi trước đã ghi): tải lại đơn và danh sách.
        unawaited(OrdersStore.instance.loadDetail(sale.id));
        unawaited(OrdersStore.instance.load());
      }
      return null;
    } finally {
      if (!_disposed) {
        submitting = false;
        notifyListeners();
      }
    }
  }

  void _readError(Exception e) {
    if (e is! ApiException || e.code != 'RETURN_EXCEEDS_SOLD') return;
    final id = e.meta['sale_line_id'];
    final max = e.meta['max_quantity'];
    if (id is num) {
      _lineErrors[id.toInt()] = e.message;
      if (max is num) _maxOverride[id.toInt()] = max.toDouble();
    }
  }

  /// Thôi dùng bản nháp (hộp đã đóng): hủy lần tính thử đang chờ, không báo đổi nữa.
  void close() {
    _disposed = true;
    _timer?.cancel();
  }

  @override
  void dispose() {
    close();
    super.dispose();
  }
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
  final draft = ReturnDraft(sale);
  await showAppModal<void>(
    context,
    title: 'Khách trả hàng',
    subtitle:
        'Đơn ${sale.code} của ${sale.customerLabel}, ${sale.paymentLabel.toLowerCase()}',
    tabletWidth: 720,
    builder: (context) => ReturnForm(draft: draft),
    footer: (modalContext) => ModalFooter(
      actions: [
        AppButton(
          label: 'Hủy',
          variant: ButtonVariant.secondary,
          onPressed: () => Navigator.of(modalContext).pop(),
        ),
        ListenableBuilder(
          listenable: draft,
          builder: (_, _) => AppButton(
            label: 'Ghi nhận trả hàng',
            icon: AppIcons.check,
            loading: draft.submitting,
            onPressed: draft.canSubmit
                ? () async {
                    final res = await draft.submit();
                    if (res == null || !modalContext.mounted) return;
                    Navigator.of(modalContext).pop();
                    if (context.mounted) {
                      showToast(context, returnToast(res.saleReturn));
                    }
                  }
                : null,
          ),
        ),
      ],
    ),
  );
  // Hộp còn chạy hiệu ứng đóng nên chỉ dừng bản nháp, không hủy hẳn.
  draft.close();
}

/// B04 Khách trả hàng trên điện thoại (màn con của chi tiết đơn), tải `GET /sales/{id}`.
class OrderReturnScreen extends StatefulWidget {
  const OrderReturnScreen({super.key, required this.id});

  /// `null` khi đường dẫn không phải id số.
  final int? id;

  @override
  State<OrderReturnScreen> createState() => _OrderReturnScreenState();
}

class _OrderReturnScreenState extends State<OrderReturnScreen> {
  ReturnDraft? _draft;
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
    final store = OrdersStore.instance;
    final sale = await store.loadDetail(id);
    if (!mounted) return;
    setState(() {
      if (sale == null) {
        _error = store.detailError(id);
      } else {
        _draft = ReturnDraft(sale);
      }
    });
  }

  @override
  void dispose() {
    _draft?.dispose();
    super.dispose();
  }

  void _back() =>
      goBack(context, widget.id == null ? '/don' : '/don/${widget.id}');

  Future<void> _submit(ReturnDraft draft) async {
    final res = await draft.submit();
    if (!mounted) return;
    if (res == null) {
      final e = draft.submitError;
      if (e != null) showToast(context, e);
      return;
    }
    showToast(context, returnToast(res.saleReturn));
    _back();
  }

  @override
  Widget build(BuildContext context) {
    final draft = _draft;
    if (draft == null) {
      return AppPage(
        tab: NavTab.orders,
        title: 'Khách trả hàng',
        onBack: _back,
        background: Colors.white,
        body: widget.id == null
            ? OrderNotFound(onBack: () => goBack(context, '/don'))
            : SaleLoadView(
                error: _error,
                onRetry: _load,
                onBack: () => goBack(context, '/don'),
              ),
      );
    }
    final sale = draft.sale;
    return AppPage(
      tab: NavTab.orders,
      title: 'Khách trả hàng',
      subtitle: 'Đơn ${sale.code}, ${sale.customerLabel}',
      onBack: _back,
      background: isTablet(context) ? AppColors.bg : Colors.white,
      tabletShowsBack: true,
      phoneBottom: ListenableBuilder(
        listenable: draft,
        builder: (context, _) => PhoneActionBar(
          children: [
            AppButton(
              label: 'Ghi nhận trả hàng',
              icon: AppIcons.check,
              height: 54,
              loading: draft.submitting,
              onPressed: draft.canSubmit ? () => _submit(draft) : null,
            ),
          ],
        ),
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 20),
        child: ReturnForm(draft: draft),
      ),
    );
  }
}

/// Phần nhập của B04: chọn dòng và số trả lại, khối "Xử lý tiền", ghi chú quy tắc.
class ReturnForm extends StatefulWidget {
  const ReturnForm({super.key, required this.draft});
  final ReturnDraft draft;

  @override
  State<ReturnForm> createState() => _ReturnFormState();
}

class _ReturnFormState extends State<ReturnForm> {
  late final List<TextEditingController> _ctrls = [
    for (var i = 0; i < widget.draft.lines.length; i++)
      TextEditingController(text: '0'),
  ];

  @override
  void dispose() {
    for (final c in _ctrls) {
      c.dispose();
    }
    super.dispose();
  }

  void _toggle(int i, bool checked) {
    if (widget.draft.isDone(i)) return;
    final q = widget.draft.toggle(i, checked);
    _ctrls[i].text = qty(q);
  }

  Widget _qtyField(int i) => SizedBox(
    width: isTablet(context) ? 90 : 72,
    child: AppTextField(
      controller: _ctrls[i],
      height: 44,
      textAlign: TextAlign.right,
      enabled: !widget.draft.isDone(i),
      keyboardType: const TextInputType.numberWithOptions(decimal: true),
      inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9,.]'))],
      error:
          widget.draft.isChecked(i) &&
          (widget.draft.hasError(i) || widget.draft.lineError(i) != null),
      onChanged: (t) => widget.draft.setQty(i, parseQty(t)),
    ),
  );

  Widget _unit(int i) => Text(
    widget.draft.lines[i].unitName,
    style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
  );

  /// "Đã mua 6 bịch" hoặc "Đã mua 6 bịch, đã trả 2".
  String _boughtLabel(int i) {
    final l = widget.draft.lines[i];
    final returned = l.returnedQuantity > 0
        ? ', đã trả ${qty(l.returnedQuantity)}'
        : '';
    return 'Đã mua ${l.qtyLabel}$returned';
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final d = widget.draft;
    return ListenableBuilder(
      listenable: d,
      builder: (context, _) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          tablet ? _table() : _cards(),
          SizedBox(height: tablet ? 14 : 12),
          if (d.submitError != null) ...[
            Callout(d.submitError!, tone: CalloutTone.danger),
            SizedBox(height: tablet ? 14 : 12),
          ],
          _MoneyBox(draft: d),
          if (d.quoteError != null && d.submitError == null)
            FieldHint(errorText(d.quoteError!), error: true),
          SizedBox(height: tablet ? 14 : 12),
          const Callout(
            'Hàng trả nhập lại đúng lô cũ và ghi vào ca đang mở. Đơn trả một phần hoặc ghi nợ thì trừ '
            'vào nợ của khách trước; đơn đã trả đủ bằng tiền thì trả lại tiền, nợ để nguyên.',
          ),
        ],
      ),
    );
  }

  /// Điện thoại: thẻ nhiều hàng, mỗi hàng [ô tích] tên / lô / đã mua ... [ô số] đơn vị.
  Widget _cards() {
    final d = widget.draft;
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
                      child: TwoLineText(
                        lines[i].productName,
                        lines[i].lotLabel,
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
    final d = widget.draft;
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
    final d = widget.draft;
    final lines = d.lines;
    return Container(
      decoration: BoxDecoration(
        color: Colors.white,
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
          TableCol('', flex: 755),
          TableCol('Sản phẩm và lô', flex: 1500),
          TableCol('Đã mua', flex: 1020),
          TableCol('Số trả lại', flex: 2115),
          TableCol('Giá trị trả', flex: 1350, align: TextAlign.right),
        ],
        rows: [
          for (var i = 0; i < lines.length; i++)
            [
              AppCheckbox(
                value: d.isChecked(i),
                size: 26,
                onChanged: (v) => _toggle(i, v),
              ),
              TwoLineText(lines[i].productName, lines[i].lotLabel),
              lines[i].returnedQuantity > 0
                  ? TwoLineText(
                      lines[i].qtyLabel,
                      'đã trả ${qty(lines[i].returnedQuantity)}',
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
        ? (draft.quoteError == null ? '…' : '–')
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
