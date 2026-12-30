import '../../widgets/product_photo.dart';
import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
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
import 'widgets/add_line_sheet.dart';
import 'widgets/order_bits.dart';
import '../../widgets/supplier_text.dart';
import '../../widgets/unpriced.dart';

/// Một dòng đang sửa: dòng đang có của đơn ([line]) hoặc dòng thêm mới ([added]).
class _EditRow {
  _EditRow.existing(SaleLine this.line)
    : added = null,
      qtyCtrl = TextEditingController(text: qty(line.quantity)),
      priceCtrl = TextEditingController(text: number(line.unitPrice));

  _EditRow.added(NewSaleLine this.added)
    : line = null,
      qtyCtrl = TextEditingController(text: qty(added.quantity)),
      priceCtrl = TextEditingController(text: number(added.price));

  /// Dòng của đơn; thay bằng bản mới khi tải lại (tồn của lô đổi), giữ nguyên số đang gõ.
  SaleLine? line;
  final NewSaleLine? added;
  final TextEditingController qtyCtrl;
  final TextEditingController priceCtrl;
  bool removed = false;

  bool get isNew => added != null;
  String get name => line?.productName ?? added!.productName;
  String? get supplierName =>
      line != null ? line!.supplierName : added!.supplierName;
  String? get imageUrl => line != null ? line!.imageUrl : added!.imageUrl;
  String get unit => line?.unitName ?? added!.option.unitName;
  int get lotId => line?.lotId ?? added!.lotId;
  String get lotLabel => line?.lotLabel ?? added!.lotLabel;

  /// Số đã bán trên dòng trước khi sửa (dòng mới là 0).
  num get soldQty => line?.quantity ?? 0;

  /// Số còn lấy thêm được từ lô, theo quy cách của dòng.
  double? get available =>
      line != null ? line!.lotRemainingUnits : added!.option.maxQuantity;

  num? get quantity => parseQty(qtyCtrl.text);
  int get price => parseMoney(priceCtrl.text);

  /// Ô giá còn trống. Gõ 0 thì được: 0đ là chưa chốt giá, nhập trước khi chốt ca.
  bool get priceMissing => parseMoneyOrNull(priceCtrl.text) == null;
  bool get unpriced => !priceMissing && price == 0;

  bool get qtyInvalid {
    final q = quantity;
    final a = available;
    return q == null || q <= 0 || (a != null && q - soldQty > a);
  }

  String? get error {
    final q = quantity;
    if (q == null || q <= 0) return 'Số lượng phải lớn hơn 0';
    final a = available;
    if (a != null && q - soldQty > a) return 'Lô chỉ còn ${qty(a)} $unit';
    if (priceMissing) return 'Nhập giá bán, chưa chốt giá thì nhập 0';
    return null;
  }

  bool get changed {
    final l = line;
    if (l == null || removed) return true;
    return quantity != l.quantity || price != l.unitPrice;
  }

  int get total => error == null ? (quantity! * price).round() : 0;

  /// Dòng gửi trong `PUT /sales/{id}`: dòng cũ kèm `id`, dòng mới như `POST /sales`.
  Json toJson() {
    final l = line;
    if (l != null) {
      return {'id': l.id, 'quantity': apiQty(quantity!), 'unit_price': price};
    }
    final a = added!;
    return {
      'lot_id': a.lotId,
      ...a.option.wayOfSale,
      'quantity': apiQty(quantity!),
      'unit_price': price,
    };
  }

  void dispose() {
    qtyCtrl.dispose();
    priceCtrl.dispose();
  }
}

/// B03 Sửa đơn trong ca: đổi số lượng, giá, bỏ dòng (không bỏ hết), thêm dòng; không đổi khách.
/// Khách sỉ còn sửa được số tiền đã trả và hình thức trả khi lúc bán bấm nhầm.
/// Điện thoại và tablet đều là trang đầy đủ. Lưu bằng `PUT /sales/{id}`.
class OrderEditScreen extends ConsumerStatefulWidget {
  const OrderEditScreen({super.key, required this.id});

  /// `null` khi đường dẫn không phải id số.
  final int? id;

  @override
  ConsumerState<OrderEditScreen> createState() => _OrderEditScreenState();
}

class _OrderEditScreenState extends ConsumerState<OrderEditScreen> {
  Sale? _sale;
  Object? _loadError;
  final List<_EditRow> _rows = [];

  /// Ô "Khách đã trả" của khách sỉ. Chưa sửa tiền ([_payFixed]) thì ô theo số máy chủ sẽ tính.
  final _paidCtrl = TextEditingController();
  PayTab _payTab = PayTab.debt;

  /// Người bán đã đổi thẻ hoặc số tiền: gửi đúng số đó (`paid_amount`).
  bool _payFixed = false;

  /// Đang chọn trả đủ: số tiền đi theo tổng đơn khi sửa hàng.
  bool _payFull = false;

  bool _saving = false;

  /// Mã `Idempotency-Key` của lần lưu đang dở; giữ tới khi lưu được.
  String? _key;

  /// Lỗi máy chủ trả về: cả đơn, tiền khách đã trả, từng lô.
  String? _formError;
  String? _payError;
  final _lotErrors = <int, String>{};

  /// Lý do không sửa được do máy chủ báo (ca đã chốt, đơn đã có trả hàng).
  String? _lockedReason;

  /// Chờ người bán ngừng gõ chừng này rồi mới hỏi máy chủ tính thử.
  static const _quoteDelay = Duration(milliseconds: 300);

  /// Kết quả tính thử của máy chủ cho các số đang nhập; `null` khi chưa có (đang gõ, mất mạng):
  /// lúc đó khối tổng dùng số app tự ước tính.
  SaleEditQuote? _quote;
  Timer? _quoteTimer;
  int _quoteTicket = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final id = widget.id;
    if (id == null || !mounted) return;
    setState(() => _loadError = null);
    final sale = await ref.read(ordersProvider.notifier).loadDetail(id);
    if (!mounted) return;
    setState(() {
      if (sale == null) {
        _loadError = ref.read(ordersProvider).detailError(id);
        return;
      }
      _start(sale);
    });
  }

  /// Bắt đầu sửa từ [sale]: các dòng, số khách đã trả như đơn đang có. Gọi trong `setState`.
  void _start(Sale sale) {
    // Ô nhập đang hiện còn dùng tới hết khung hình này nên hủy sau.
    final old = [..._rows];
    WidgetsBinding.instance.addPostFrameCallback((_) {
      for (final r in old) {
        r.dispose();
      }
    });
    _rows
      ..clear()
      ..addAll(sale.lines.map(_EditRow.existing));
    _sale = sale;
    _quoteTimer?.cancel();
    _quoteTicket++;
    _quote = null;
    _key = null;
    _payFixed = false;
    _payFull = false;
    _payTab = PayTab.ofPaid(sale.paid, sale.method);
    _syncPaid();
  }

  /// Tải lại đơn sau lỗi 409: cập nhật quyền sửa và tồn của lô, giữ các số đang gõ. Đơn đã được
  /// sửa ở nơi khác thì bỏ các số đang gõ và sửa lại từ đơn mới, để không ghi đè lần sửa đó.
  Future<void> _reload() async {
    final id = widget.id!;
    final fresh = await ref.read(ordersProvider.notifier).loadDetail(id);
    if (!mounted || fresh == null) return;
    if (fresh.revision != _sale?.revision) {
      setState(() {
        _start(fresh);
        _clearErrors();
        if (fresh.canEdit) {
          _formError =
              'Đơn vừa được sửa ở nơi khác. Đã tải lại đơn mới, sửa lại trên các số này.';
        }
      });
      return;
    }
    final byId = {for (final l in fresh.lines) l.id: l};
    setState(() {
      _sale = fresh;
      for (final r in _rows) {
        final l = r.line;
        if (l != null) r.line = byId[l.id] ?? l;
      }
    });
  }

  @override
  void dispose() {
    _quoteTimer?.cancel();
    for (final r in _rows) {
      r.dispose();
    }
    _paidCtrl.dispose();
    super.dispose();
  }

  /// Các số vừa đổi: bỏ kết quả tính thử cũ, hẹn tính lại khi lần sửa đã hợp lệ.
  /// Gọi trong `setState`.
  void _quoteLater() {
    _quoteTimer?.cancel();
    _quoteTicket++;
    _quote = null;
    if (_sale == null || !_canSave) return;
    _quoteTimer = Timer(_quoteDelay, _runQuote);
  }

  /// `POST /sales/{id}/quote`: máy chủ tính trừ nợ bao nhiêu, trả lại khách bao nhiêu.
  /// Máy chủ từ chối lần sửa (422, 409) thì báo ngay, không đợi tới lúc bấm Lưu.
  /// Lỗi khác (mất mạng, máy chủ lỗi) thì bỏ qua: khối tổng giữ số ước tính, lúc lưu máy chủ tính lại.
  Future<void> _runQuote() async {
    final sale = _sale;
    if (sale == null || !mounted || _saving || !_canSave) return;
    final ticket = ++_quoteTicket;
    try {
      final q = await quoteSaleEdit(
        sale.id,
        lines: [for (final r in _visible) r.toJson()],
        extraCash: _extraCash,
        paid: _paidFix,
        revision: sale.revision,
      );
      if (!mounted || ticket != _quoteTicket) return;
      setState(() {
        _quote = q;
        _syncPaid();
      });
    } on ApiException catch (e) {
      if (!mounted || ticket != _quoteTicket) return;
      if (e.status != 422 && !e.isConflict) return;
      if (e.code == 'SALE_CHANGED') unawaited(_reload());
      setState(() {
        switch (e.code) {
          case final code when _isPayError(code):
            _payError = e.message;
          case 'LOT_INSUFFICIENT' when e.meta['lot_id'] is num:
            _lotErrors[(e.meta['lot_id'] as num).toInt()] = e.message;
          default:
            _formError = e.message;
        }
      });
    }
  }

  List<_EditRow> get _visible => _rows.where((r) => !r.removed).toList();
  int get _oldTotal => _sale!.total;
  int get _newTotal => _visible.fold(0, (sum, r) => sum + r.total);
  int get _delta => _newTotal - _oldTotal;
  bool get _retail => _sale!.isRetail;
  bool get _hasErrors => _visible.any((r) => r.error != null);
  bool get _hasChanges =>
      _rows.any((r) => r.changed && !(r.isNew && r.removed));

  /// Khách đã trả bao nhiêu cho đơn sau lần sửa này. Chưa sửa tiền thì như máy chủ tính: đơn tăng
  /// ghi thêm vào nợ, đơn giảm trừ vào nợ của khách trước ([_quote], chưa có thì app ước tính).
  int get _paid {
    if (_payFixed) {
      return switch (_payTab) {
        PayTab.debt => 0,
        _ => _payFull ? _newTotal : parseMoney(_paidCtrl.text),
      };
    }
    final sale = _sale!;
    if (_quote?.paid case final paid?) return paid;
    final debt = _delta > 0
        ? sale.debt + _delta
        : math.max(sale.debt - _estimatedOffset, 0);
    return math.max(_newTotal - debt, 0);
  }

  /// Phần giảm của đơn trừ vào nợ của khách, app ước tính như máy chủ: đơn có ghi nợ thì cấn vào
  /// tổng nợ hiện tại của khách trước.
  int get _estimatedOffset => _delta < 0 && _sale!.debt > 0
      ? math.min(-_delta, math.max(_sale!.customer?.debtBalance ?? 0, 0))
      : 0;

  /// Đã sửa tiền mà khác lúc bán. Chưa trả đồng nào thì thẻ nào cũng là ghi nợ.
  bool get _payChanged =>
      _payFixed &&
      (_paid != _sale!.paid || (_paid > 0 && _payTab.method != _sale!.method));
  bool get _paidTooBig => _payFixed && _paid > _newTotal;
  bool get _canSave =>
      _sale!.canEdit &&
      _visible.isNotEmpty &&
      (_hasChanges || _payChanged) &&
      !_hasErrors &&
      !_paidTooBig;

  /// Tiền gửi ở `extra_cash`: khách lẻ đưa đủ phần tăng.
  int get _extraCash => _retail ? math.max(_delta, 0) : 0;

  PaidFix? get _paidFix =>
      _payFixed ? (amount: _paid, method: _payTab.method) : null;

  /// Lỗi máy chủ thuộc về số tiền đã trả: hiện ngay dưới ô tiền.
  bool _isPayError(String? code) => switch (code) {
    'PAID_EXCEEDS_TOTAL' ||
    'SALE_HAS_DEBT_PAYMENT' ||
    'SALE_TRANSFER_RECEIVED' => true,
    'DEBT_WOULD_BE_NEGATIVE' => _payFixed,
    _ => false,
  };

  /// Nạp lại ô "Khách đã trả" theo [_paid] khi hàng của đơn đổi hoặc máy chủ vừa tính.
  void _syncPaid() {
    if (_retail || (_payFixed && !_payFull)) return;
    final paid = _paid;
    _paidCtrl.text = paid == 0 ? '' : number(paid);
  }

  /// Đổi thẻ. Rời Ghi nợ thì tiền về đủ đơn như màn Thanh toán; đổi giữa tiền mặt và chuyển khoản
  /// thì giữ số đang có.
  void _setPayTab(PayTab tab) {
    if (tab == _payTab) return;
    final paid = _paid;
    final full = _payTab == PayTab.debt || paid == _newTotal;
    setState(() {
      _payFixed = true;
      _payTab = tab;
      _payFull = tab != PayTab.debt && full;
      if (_payFull) _paidCtrl.text = number(_newTotal);
      _clearErrors();
      _quoteLater();
    });
  }

  void _setPaid(int amount) => setState(() {
    _payFixed = true;
    _payFull = amount > 0 && amount == _newTotal;
    _clearErrors();
    _quoteLater();
  });

  void _clearErrors() {
    _formError = null;
    _payError = null;
    _lotErrors.clear();
  }

  /// Trên tablet "Quay lại" về bảng đơn; trên điện thoại về chi tiết đơn.
  void _back() =>
      goBack(context, isTablet(context) ? '/don' : '/don/${widget.id}');

  /// Người dùng sửa một ô: bỏ các lỗi máy chủ báo lần trước.
  void _touched() => setState(() {
    _clearErrors();
    _quoteLater();
    _syncPaid();
  });

  void _remove(_EditRow r) {
    setState(() {
      r.removed = true;
      _clearErrors();
      _quoteLater();
      _syncPaid();
    });
    showToast(
      context,
      'Đã bỏ dòng ${productLabel(r.name, r.supplierName)}. Bấm "Bỏ thay đổi" để lấy lại.',
    );
  }

  Future<void> _addLine() async {
    final line = await showAddLineSheet(context);
    if (line == null || !mounted) return;
    setState(() {
      _rows.add(_EditRow.added(line));
      _clearErrors();
      _quoteLater();
      _syncPaid();
    });
  }

  Future<void> _save() async {
    if (_saving || !_canSave) return;
    final sale = _sale!;
    final delta = _delta;
    final paid = _paidFix;
    _key ??= ApiClient.newIdempotencyKey();
    // Lấy trước khi chờ máy chủ: lưu xong vẫn báo được cho kho đơn dù màn đã đóng.
    final orders = ref.read(ordersProvider.notifier);
    // Đang lưu thật: bỏ lần tính thử đang chờ, để lỗi của nó không chen vào kết quả lưu.
    _quoteTimer?.cancel();
    _quoteTicket++;
    setState(() {
      _saving = true;
      _clearErrors();
    });
    try {
      final res = await updateSale(
        sale.id,
        lines: [for (final r in _visible) r.toJson()],
        extraCash: _extraCash,
        paid: paid,
        revision: sale.revision,
        idempotencyKey: _key!,
      );
      _key = null;
      orders.saleChanged(res.sale);
      if (!mounted) return;
      showToast(
        context,
        editToast(
          res,
          collected: _retail && delta > 0 ? delta : 0,
          paidFixed: paid != null,
        ),
      );
      _back();
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _saving = false);
      _onError(e);
    }
  }

  void _onError(ApiException e) {
    switch (e.code) {
      case final code when _isPayError(code):
        setState(() => _payError = e.message);
        // Lần thu nợ, tiền ngân hàng báo về vừa có ở nơi khác: lấy lại đơn mới.
        if (e.isConflict) unawaited(_reload());
      case 'LOT_INSUFFICIENT':
        final lotId = e.meta['lot_id'];
        setState(() {
          if (lotId is num) {
            _lotErrors[lotId.toInt()] = e.message;
          } else {
            _formError = e.message;
          }
        });
        unawaited(_reload());
      case 'SALE_SHIFT_CLOSED' || 'SALE_HAS_RETURNS':
        setState(() => _lockedReason = e.message);
        unawaited(_reload());
        unawaited(ref.read(ordersProvider.notifier).load());
      case 'IDEMPOTENCY_KEY_REUSED':
        _key = null;
        setState(() => _formError = e.message);
        unawaited(_reload());
      default:
        if (e.isConflict && e.code != 'REQUEST_IN_PROGRESS') {
          unawaited(_reload());
        }
        // Mất mạng thì chỉ báo; bấm lưu lại sẽ gửi đúng mã cũ.
        if (!e.isNetwork) setState(() => _formError = e.message);
    }
    showApiError(context, e);
  }

  String get _calloutText {
    final d = _delta;
    if (_payFixed) {
      return 'Ghi lại đúng số khách đã trả lúc mua, phần thiếu vào nợ. '
          'Khách trả nợ sau khi mua thì ghi ở Thu nợ, đừng sửa ở đây.';
    }
    if (d > 0) {
      return _retail
          ? 'Tổng đơn tăng ${money(d)}. Khách lẻ không ghi nợ nên thu thêm đủ ${money(d)}.'
          : 'Tổng đơn tăng ${money(d)}, ghi thêm vào nợ. '
                'Khách trả luôn thì sửa ô Khách đã trả.';
    }
    if (d < 0) {
      return _sale!.debt > 0
          ? 'Tổng đơn giảm ${money(-d)}. Phần giảm trừ vào nợ của khách trước, '
                'khách hết nợ mới trả lại tiền.'
          : 'Tổng đơn giảm ${money(-d)}. Đơn đã trả đủ nên trả lại tiền cho khách.';
    }
    return _retail
        ? 'Sửa số lượng hoặc giá trên đúng lô đã bán. Đơn tăng thì thu thêm, đơn giảm thì trả lại tiền.'
        : 'Sửa số lượng, giá trên đúng lô đã bán, hoặc số tiền khách đã trả nếu lúc bán bấm nhầm.';
  }

  /// Dòng thứ ba trở đi của khối tổng: phần tăng ghi nợ / thu thêm, hoặc phần giảm trừ nợ / trả lại.
  /// Có kết quả tính thử của máy chủ ([_quote]) thì dùng số đó và thêm dòng nợ của khách sau khi
  /// sửa; chưa có thì app ước tính như máy chủ: đơn có ghi nợ thì phần giảm cấn vào tổng nợ hiện
  /// tại của khách trước.
  List<(String, int)> get _deltaLines {
    final q = _quote;
    final debtAfter = q?.debtAfter;
    return [
      ..._deltaParts(q),
      if (debtAfter != null) ('Nợ của khách sau khi sửa', debtAfter),
    ];
  }

  List<(String, int)> _deltaParts(SaleEditQuote? q) {
    final d = _delta;
    if (_payFixed) {
      final paid = math.min(_paid, _newTotal);
      return [('Khách đã trả', paid), ('Ghi nợ từ đơn này', _newTotal - paid)];
    }
    if (d < 0 && q != null) {
      return [
        if (q.debtOffset > 0 || q.cashRefund == 0) ('Trừ vào nợ', q.debtOffset),
        if (q.cashRefund > 0) ('Trả lại khách', q.cashRefund),
      ];
    }
    if (d > 0) return [(_retail ? 'Khách đưa thêm' : 'Ghi nợ thêm', d)];
    if (d < 0) {
      final toDebt = _estimatedOffset;
      final refund = -d - toDebt;
      return [
        if (toDebt > 0 || refund == 0) ('Trừ vào nợ', toDebt),
        if (refund > 0) ('Trả lại khách', refund),
      ];
    }
    return [('Chênh lệch', 0)];
  }

  @override
  Widget build(BuildContext context) {
    final sale = _sale;
    if (sale == null) {
      return AppPage(
        tab: NavTab.orders,
        title: 'Sửa đơn',
        onBack: () => goBack(context, '/don'),
        background: AppColors.surface,
        body: widget.id == null
            ? OrderNotFound(onBack: () => goBack(context, '/don'))
            : SaleLoadView(
                error: _loadError,
                onRetry: _load,
                onBack: () => goBack(context, '/don'),
              ),
      );
    }
    final tablet = isTablet(context);
    return AppPage(
      tab: NavTab.orders,
      title: 'Sửa đơn ${sale.code}',
      subtitle: tablet
          ? '${sale.customerLabel}${_retail ? '' : ', khách sỉ'}. Sửa từng dòng trên đúng lô đã bán.'
          : '${sale.customerLabel}, sửa trên đúng lô đã bán',
      onBack: _back,
      background: tablet ? AppColors.bg : AppColors.surface,
      tabletActions: [
        AppButton(
          label: 'Quay lại',
          icon: AppIcons.back,
          variant: ButtonVariant.secondary,
          height: 44,
          fontSize: 14,
          padding: const EdgeInsets.symmetric(horizontal: 14),
          onPressed: _back,
        ),
        const SizedBox(width: 10),
        const ShiftChip(),
        const SizedBox(width: 10),
        const StaffChip(),
      ],
      phoneBottom: sale.canEdit ? _phoneBottom() : null,
      body: sale.canEdit
          ? (tablet ? _tabletBody() : _phoneBody())
          : _locked(sale),
    );
  }

  /// Đơn đã có trả hàng hoặc ca đã chốt thì không sửa được.
  Widget _locked(Sale sale) => SingleChildScrollView(
    padding: const EdgeInsets.all(20),
    child: Callout(
      _lockedReason ??
          (sale.hasReturns
              ? 'Đơn ${sale.code} đã có trả hàng nên không sửa được nữa.'
              : 'Ca của đơn này đã chốt nên không sửa được. Bán nhầm thì ghi khách trả hàng.'),
      tone: CalloutTone.warn,
    ),
  );

  /// Ghi chú đầu trang: lỗi máy chủ nếu có, không thì cách tính tiền khi sửa.
  Widget _topCallout() => _formError != null
      ? Callout(_formError!, tone: CalloutTone.danger)
      : Callout(_calloutText, tone: CalloutTone.info);

  Widget _addButton({bool expand = false}) => AppButton(
    label: 'Thêm dòng',
    icon: AppIcons.plus,
    variant: ButtonVariant.secondary,
    height: 44,
    fontSize: 14.5,
    expand: expand,
    onPressed: _saving ? null : _addLine,
  );

  // ---------------------------------------------------------------- điện thoại

  Widget _phoneBody() {
    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _topCallout(),
          for (final r in _visible) ...[
            const SizedBox(height: 12),
            _phoneCard(r),
          ],
          const SizedBox(height: 12),
          _addButton(expand: true),
          const SizedBox(height: 12),
          AppCard(
            padding: const EdgeInsets.fromLTRB(14, 13.5, 14, 14),
            child: _paymentCard(),
          ),
        ],
      ),
    );
  }

  Widget _phoneCard(_EditRow r) {
    final error = _rowError(r);
    return AppCard(
      borderColor: r.changed ? OrderColors.editedBorder : AppColors.border,
      padding: const EdgeInsets.fromLTRB(14, 12, 6, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: ThumbRow(
                  name: r.name,
                  url: r.imageUrl,
                  child: TwoLineText(
                    r.name,
                    _lotNote(r),
                    supplier: r.supplierName,
                  ),
                ),
              ),
              if (r.changed) _changedTag(r),
              _trashButton(r),
            ],
          ),
          const SizedBox(height: 6),
          Padding(
            padding: const EdgeInsets.only(right: 8),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                SizedBox(
                  width: 96.5,
                  child: _labeled('Số lượng, ${r.unit}', _qtyField(r)),
                ),
                const SizedBox(width: 10),
                SizedBox(
                  width: 125.5,
                  child: _labeled('Giá bán', _priceField(r)),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: SizedBox(
                    height: 44,
                    child: Align(
                      alignment: Alignment.centerRight,
                      child: FittedBox(
                        fit: BoxFit.scaleDown,
                        child: Text(
                          money(r.total),
                          style: AppText.s(15, w: AppText.semibold, lh: 22),
                        ),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
          if (error != null)
            FieldHint(error, error: true)
          else if (r.unpriced)
            const UnpricedHint(),
        ],
      ),
    );
  }

  Widget _labeled(String label, Widget field) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(label, style: AppText.s(12, c: AppColors.textSecondary, lh: 17.5)),
      const SizedBox(height: 4),
      field,
    ],
  );

  Widget _phoneBottom() {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 11.5, 16, 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              ..._summaryRows(tablet: false),
              const SizedBox(height: 10.5),
              Row(
                children: [
                  Expanded(
                    child: AppButton(
                      label: 'Bỏ thay đổi',
                      variant: ButtonVariant.secondary,
                      onPressed: _saving ? null : _back,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: AppButton(
                      label: 'Lưu thay đổi',
                      loading: _saving,
                      onPressed: _canSave ? _save : null,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  // ---------------------------------------------------------------- tablet

  Widget _tabletBody() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(20, 16, 20, 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _topCallout(),
                const SizedBox(height: 14),
                _tabletTable(),
                const SizedBox(height: 10),
                Align(alignment: Alignment.centerLeft, child: _addButton()),
                const SizedBox(height: 14),
                IntrinsicHeight(
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Expanded(
                        child: AppCard(
                          padding: const EdgeInsets.fromLTRB(18, 13.5, 18, 14),
                          child: _paymentCard(),
                        ),
                      ),
                      const SizedBox(width: 14),
                      Expanded(
                        child: AppCard(
                          padding: const EdgeInsets.fromLTRB(18, 13.5, 18, 14),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: _summaryRows(tablet: true),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 4, 20, 20),
          child: Row(
            children: [
              const Spacer(),
              AppButton(
                label: 'Bỏ thay đổi',
                variant: ButtonVariant.secondary,
                onPressed: _saving ? null : _back,
              ),
              const SizedBox(width: 10),
              AppButton(
                label: 'Lưu thay đổi',
                icon: AppIcons.check,
                loading: _saving,
                onPressed: _canSave ? _save : null,
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _tabletTable() {
    final rows = _visible;
    return AppTable(
      rowHeight: 70,
      columns: const [
        TableCol('Sản phẩm và lô', flex: 4405),
        TableCol('Số lượng', flex: 2345),
        TableCol('Giá bán', flex: 2220),
        TableCol('Thành tiền', flex: 1495, align: TextAlign.right),
        TableCol('', width: 76, align: TextAlign.center),
      ],
      rows: [
        for (final r in rows)
          [
            ThumbRow(
              name: r.name,
              url: r.imageUrl,
              child: TwoLineText(
                r.name,
                _lotNote(r),
                supplier: r.supplierName,
                below: r.changed || r.unpriced || _rowError(r) != null
                    ? Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: _rowError(r) != null
                            ? Text(
                                _rowError(r)!,
                                style: AppText.s(
                                  12.5,
                                  c: AppColors.danger,
                                  lh: 18,
                                ),
                              )
                            : r.unpriced
                            ? const UnpricedTag(fontSize: 12)
                            : _changedTag(r),
                      )
                    : null,
              ),
            ),
            Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                SizedBox(width: 90, child: _qtyField(r)),
                const SizedBox(width: 8),
                Flexible(
                  child: Text(
                    r.unit,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
                  ),
                ),
              ],
            ),
            SizedBox(width: 130, child: _priceField(r)),
            cellText(money(r.total), w: AppText.semibold),
            _trashButton(r),
          ],
      ],
    );
  }

  // ---------------------------------------------------------------- dùng chung

  /// "Lô nhận 07/12, Bịch 10 kg, còn 21 bịch".
  String _lotNote(_EditRow r) {
    final a = r.available;
    return a == null ? r.lotLabel : '${r.lotLabel}, còn ${qty(a)} ${r.unit}';
  }

  /// Lỗi nhập của dòng, hoặc lỗi máy chủ báo cho lô của dòng.
  String? _rowError(_EditRow r) => r.error ?? _lotErrors[r.lotId];

  Widget _changedTag(_EditRow r) => r.isNew
      ? const StatusTag('Dòng mới', tone: TagTone.purple)
      : const StatusTag('Đã sửa', tone: TagTone.blue);

  Widget _qtyField(_EditRow r) => AppTextField(
    controller: r.qtyCtrl,
    height: 44,
    textAlign: TextAlign.right,
    enabled: !_saving,
    keyboardType: const TextInputType.numberWithOptions(decimal: true),
    inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9,.]'))],
    error: r.qtyInvalid || _lotErrors.containsKey(r.lotId),
    onChanged: (_) => _touched(),
  );

  Widget _priceField(_EditRow r) => AppTextField(
    controller: r.priceCtrl,
    height: 44,
    textAlign: TextAlign.right,
    enabled: !_saving,
    keyboardType: TextInputType.number,
    inputFormatters: [MoneyInputFormatter()],
    error: r.priceMissing,
    onChanged: (_) => _touched(),
  );

  /// Nút bỏ dòng; tắt khi chỉ còn một dòng (không xóa hết dòng).
  Widget _trashButton(_EditRow r) {
    final last = _visible.length <= 1;
    return IconSquareButton(
      icon: AppIcons.trash,
      bordered: false,
      size: 40,
      color: last ? AppColors.radioBorder : AppColors.textSecondary,
      tooltip: last ? 'Không xóa hết dòng' : 'Bỏ dòng này',
      onPressed: last || _saving ? null : () => _remove(r),
    );
  }

  /// Khách sỉ: hình thức trả và số đã trả cho đơn. Khách lẻ luôn trả đủ nên không nhập gì.
  Widget _paymentCard() {
    if (_retail) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          const FieldLabel('Tiền khách đưa thêm'),
          AppTextField(
            controller: _paidCtrl,
            hint: '0',
            height: 48,
            textAlign: TextAlign.right,
            enabled: false,
          ),
          const FieldHint('Khách lẻ không ghi nợ: phần tăng thu đủ bằng tiền'),
        ],
      );
    }
    final credit = _payTab == PayTab.debt;
    final short = _newTotal - _paid;
    final error = _paidTooBig
        ? 'Không quá tiền đơn ${money(_newTotal)}. Phần trả nợ cũ ghi ở Thu nợ.'
        : _payError;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        const FieldLabel('Hình thức trả'),
        SegmentedTabs<PayTab>(
          options: PayTab.values,
          selected: _payTab,
          labelOf: (t) => t.label,
          flexOf: (t) => t.flex,
          onChanged: _saving ? (_) {} : _setPayTab,
        ),
        if (!credit) ...[
          const SizedBox(height: 12),
          const FieldLabel('Khách đã trả cho đơn này'),
          AppTextField(
            controller: _paidCtrl,
            hint: '0',
            height: 48,
            textAlign: TextAlign.right,
            keyboardType: TextInputType.number,
            inputFormatters: [MoneyInputFormatter()],
            enabled: !_saving,
            error: error != null,
            onChanged: (t) => _setPaid(parseMoney(t)),
          ),
        ],
        FieldHint(
          error ??
              (credit
                  ? 'Khách chưa trả đồng nào, cả đơn ghi vào nợ.'
                  : (short > 0
                        ? 'Còn thiếu ${money(short)}, ghi vào nợ.'
                        : 'Khách trả đủ đơn.')),
          error: error != null,
        ),
      ],
    );
  }

  /// Tổng cũ / Tổng mới / Ghi nợ thêm (hoặc trừ nợ, trả lại).
  List<Widget> _summaryRows({required bool tablet}) {
    final label = AppText.s(15, c: AppColors.textSecondary, lh: 22);
    Widget row(String l, String v, TextStyle style, double height) => SizedBox(
      height: height,
      child: Row(
        children: [
          Expanded(child: Text(l, style: label)),
          Text(v, style: style),
        ],
      ),
    );
    final gap = SizedBox(height: tablet ? 6 : 3.5);
    // Chỉ sửa tiền đã trả thì tổng không đổi, một dòng là đủ.
    final sameTotal = _payFixed && _delta == 0;
    return [
      if (!sameTotal) ...[
        row('Tổng cũ', money(_oldTotal), AppText.s(15, lh: 22), 22),
        gap,
      ],
      row(
        sameTotal ? 'Tổng đơn' : 'Tổng mới',
        money(_newTotal),
        AppText.s(
          tablet ? 20 : 21,
          w: AppText.semibold,
          lh: tablet ? 29 : 30.5,
        ),
        tablet ? 29 : 30.5,
      ),
      for (final (l, v) in _deltaLines) ...[
        gap,
        row(l, money(v), AppText.s(15, w: AppText.semibold, lh: 22), 22),
      ],
    ];
  }
}

/// Câu báo sau khi lưu đơn đã sửa, theo kết quả máy chủ trả về.
/// [collected]: tiền thu thêm của khách lẻ khi đơn tăng. [paidFixed]: có sửa số khách đã trả.
String editToast(
  SaleEditResult r, {
  int collected = 0,
  bool paidFixed = false,
}) {
  final parts = [
    'Đã lưu thay đổi đơn ${r.sale.code}',
    if (paidFixed)
      r.sale.paid > 0
          ? 'khách đã trả ${money(r.sale.paid)} ${r.sale.method.label.toLowerCase()}'
          : 'ghi nợ cả đơn',
    if (collected > 0) 'thu thêm ${money(collected)}',
    if (r.cashRefund > 0) 'trả lại khách ${money(r.cashRefund)}',
    if (r.debtOffset > 0) 'trừ nợ ${money(r.debtOffset)}',
    if (r.debtChange > 0 && !paidFixed) 'ghi nợ thêm ${money(r.debtChange)}',
    if (r.change > 0) 'thối ${money(r.change)}',
  ];
  final debt = r.debtAfter;
  return '${parts.join(', ')}.${debt == null ? '' : ' Nợ của khách ${money(debt)}.'}';
}
