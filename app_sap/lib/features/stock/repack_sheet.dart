import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../core/theme.dart';
import '../../data/offline/network.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../orders/orders_data.dart' show parseQty;
import '../receive/widgets/receive_widgets.dart' show QtyInputFormatter;
import 'stock_api.dart';
import 'stock_data.dart';

/// D03 Phân lại hàng của một lô: ngăn trượt dưới (điện thoại) hoặc hộp giữa 600 (tablet).
///
/// Hàng để vài ngày có trái hư: vựa bỏ phần hư, đóng phần còn lại sang quy cách khác (thùng 20 kg
/// thành bịch 5 kg) và đặt giá cho quy cách đó. Quy cách mới chỉ có ở lô này; các lô khác cùng sản
/// phẩm và phiếu nhập giữ nguyên. Hàng hư ghi vào hao hụt của ca ngay lúc lưu, không hoàn tác được
/// nên hỏi lại trước khi gửi `POST /lots/{id}/repack`. Cần mạng.
///
/// Trả về lô sau khi phân, hoặc null nếu hủy.
Future<LotDetail?> showRepackSheet(BuildContext context, LotDetail detail) {
  final key = GlobalKey<_RepackBodyState>();
  final saving = ValueNotifier(false);
  return showAppModal<LotDetail>(
    context,
    title: 'Phân lại hàng',
    subtitle:
        '${lotTitle(detail.lot)}, còn ${qty(detail.lot.remainingQty)} ${detail.lot.baseUnit}',
    tabletWidth: 600,
    builder: (_) => DisposeOnUnmount(
      notifiers: [saving],
      child: _RepackBody(key: key, detail: detail, saving: saving),
    ),
    footer: (ctx) => ValueListenableBuilder<bool>(
      valueListenable: saving,
      builder: (ctx, busy, _) => ModalFooter(
        actions: [
          AppButton(
            label: 'Hủy',
            variant: ButtonVariant.secondary,
            onPressed: busy ? null : () => Navigator.of(ctx).pop(),
          ),
          AppButton(
            label: 'Lưu phân lại',
            loading: busy,
            onPressed: () => key.currentState?.submit(),
          ),
        ],
      ),
    ),
  );
}

class _RepackBody extends ConsumerStatefulWidget {
  const _RepackBody({super.key, required this.detail, required this.saving});

  final LotDetail detail;
  final ValueNotifier<bool> saving;

  @override
  ConsumerState<_RepackBody> createState() => _RepackBodyState();
}

class _RepackBodyState extends ConsumerState<_RepackBody> {
  final _spoiled = TextEditingController();
  final _note = TextEditingController();
  final _unit = TextEditingController(text: 'bịch');
  final _size = TextEditingController();
  final _price = TextEditingController();

  /// Đóng phần còn lại sang quy cách khác; bỏ tích là chỉ bỏ hàng hư.
  bool _repack = true;

  /// Quy cách mới bày bán là chính; không thì giữ quy cách lô đang bày bán. Lô bán được cả hai.
  bool _whole = true;

  String? _spoiledError;
  String? _noteError;
  String? _unitError;
  String? _sizeError;
  String? _priceError;

  /// Lỗi không gắn với ô nào (mất mạng, lô vừa bán hết...).
  String? _formError;

  /// Mã chống ghi hai lần: tạo khi gửi, giữ khi mất mạng để gửi lại.
  String? _idempotencyKey;

  StockLot get _lot => widget.detail.lot;
  String get _base => _lot.baseUnit;

  double get _lost => (parseQty(_spoiled.text) ?? 0).toDouble();
  double get _factor => (parseQty(_size.text) ?? 0).toDouble();
  double get _after => _round(_lot.remainingQty - _lost);
  String get _unitName => _unit.text.trim().toLowerCase();

  /// Số lượng của máy chủ có ba số lẻ.
  static double _round(double v) => (v * 1000).round() / 1000;

  @override
  void dispose() {
    for (final c in [_spoiled, _note, _unit, _size, _price]) {
      c.dispose();
    }
    super.dispose();
  }

  /// Gõ lại ô nào thì gửi lần sau là một yêu cầu khác.
  void _changed(VoidCallback clear) => setState(() {
    _idempotencyKey = null;
    _formError = null;
    clear();
  });

  /// "30 bịch" hoặc "29 bịch, lẻ 3 kg"; null khi chưa đủ số.
  String? get _packs {
    if (_factor <= 0 || _after < _factor) return null;
    final count = (_after / _factor + 1e-6).floor();
    final odd = _round(_after - count * _factor);
    return '$count $_unitName${odd > 0 ? ', lẻ ${qty(odd)} $_base' : ''}';
  }

  /// Chữ của hai nút: quy cách nào bày bán là chính sau khi lưu. Hai quy cách trùng tên
  /// (bịch 5 kg, bịch 10 kg) thì ghi thêm khối lượng cho khỏi lẫn.
  String _mainLabel(bool whole) {
    final current = _lot.saleUnitName.toLowerCase();
    final sameName = _unitName == current;
    final String name;
    if (whole) {
      name = _unitName.isEmpty
          ? 'quy cách mới'
          : !sameName
          ? _unitName
          : _factor > 0
          ? '$_unitName ${qty(_factor)} $_base'
          : '$_unitName mới';
    } else {
      name = sameName
          ? (_lot.salePackaging?.label ?? _lot.packagingLabel).toLowerCase()
          : current;
    }
    return 'Bán theo $name là chính';
  }

  bool _validate() {
    final spoiled = parseQty(_spoiled.text);
    final price = parseMoney(_price.text);
    setState(() {
      _formError = null;
      _spoiledError = _spoiled.text.trim().isNotEmpty && spoiled == null
          ? 'Gõ một số, ví dụ 2,5'
          : _lost > _lot.remainingQty
          ? 'Lô chỉ còn ${qty(_lot.remainingQty)} $_base trên sổ'
          : !_repack && _lost <= 0
          ? 'Nhập số $_base hư bỏ đi'
          : null;
      _noteError = _lost > 0 && _note.text.trim().isEmpty
          ? 'Ghi lý do hàng hư'
          : null;
      _unitError = _repack && _unitName.isEmpty ? 'Nhập tên quy cách' : null;
      _sizeError = !_repack
          ? null
          : _factor <= 0
          ? 'Nhập một $_unitName bao nhiêu $_base'
          : _spoiledError == null && _factor > _after
          ? 'Sau khi bỏ hàng hư lô còn ${qty(_after)} $_base, không đủ một $_unitName'
          : null;
      _priceError = _repack && price <= 0
          ? 'Nhập giá bán một $_unitName'
          : null;
    });
    return [
      _spoiledError,
      _noteError,
      _unitError,
      _sizeError,
      _priceError,
    ].every((e) => e == null);
  }

  Future<void> submit() async {
    if (widget.saving.value || !_validate()) return;
    FocusScope.of(context).unfocus();
    if (!ref.read(networkProvider)) {
      setState(
        () => _formError =
            'Đang mất mạng. Phân lại hàng cần có mạng, thử lại khi có mạng.',
      );
      return;
    }
    final price = parseMoney(_price.text);
    final ok = await showConfirm(
      context,
      title: 'Lưu phân lại hàng?',
      message: [
        if (_lost > 0)
          'Bỏ ${qty(_lost)} $_base hàng hư, ghi vào hao hụt của ca.',
        if (_repack)
          'Đóng sang $_unitName ${qty(_factor)} $_base, giá ${money(price)} một $_unitName. ${_mainLabel(_whole)}.',
        'Lô còn ${qty(_after)} $_base. Lưu rồi không hoàn tác được.',
      ].join(' '),
      confirmLabel: 'Lưu',
    );
    if (!ok || !mounted) return;
    widget.saving.value = true;
    final stock = ref.read(stockRevisionProvider.notifier);
    try {
      final fresh = await repackLot(
        _lot.id,
        spoiledQty: _lost,
        note: _lost > 0 ? _note.text.trim() : null,
        packaging: _repack
            ? (unitName: _unitName, baseQty: _factor, salePrice: price)
            : null,
        whole: _whole,
        idempotencyKey: _idempotencyKey ??= ApiClient.newIdempotencyKey(),
      );
      stock.bump();
      if (mounted) Navigator.of(context).pop(fresh);
    } on ApiException catch (e) {
      if (!e.isNetwork) _idempotencyKey = null;
      if (!mounted) return;
      widget.saving.value = false;
      setState(() {
        _spoiledError = e.fieldError('spoiled_qty');
        _noteError = e.fieldError('note');
        _unitError = e.fieldError('packaging.unit_name');
        _sizeError = e.fieldError('packaging.base_qty');
        _priceError = e.fieldError('packaging.sale_price');
        final shown = [
          _spoiledError,
          _noteError,
          _unitError,
          _sizeError,
          _priceError,
        ].any((e) => e != null);
        _formError = shown ? null : e.message;
      });
    } catch (e) {
      if (!mounted) return;
      widget.saving.value = false;
      setState(() => _formError = errorText(e));
    }
  }

  /// [label] null khi nhãn đã nằm ở hàng riêng phía trên.
  Widget _field(
    String? label,
    TextEditingController controller, {
    required VoidCallback clear,
    String? error,
    String? hint,
    bool decimal = false,
    bool money = false,
    List<TextInputFormatter>? formatters,
  }) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      if (label != null) FieldLabel(label),
      AppTextField(
        controller: controller,
        hint: hint,
        error: error != null,
        textAlign: decimal || money ? TextAlign.right : TextAlign.start,
        keyboardType: money
            ? TextInputType.number
            : decimal
            ? const TextInputType.numberWithOptions(decimal: true)
            : TextInputType.text,
        inputFormatters:
            formatters ??
            [
              if (money) MoneyInputFormatter(),
              if (decimal) QtyInputFormatter(),
            ],
        textInputAction: TextInputAction.done,
        onChanged: (_) => _changed(clear),
      ),
      if (error != null) FieldHint(error, error: true),
    ],
  );

  @override
  Widget build(BuildContext context) {
    final unit = _unitName.isEmpty ? 'quy cách' : _unitName;
    final price = parseMoney(_price.text);
    final bao = _factor > 0 ? _lot.baoPriceOf(_factor) : null;
    final below = bao != null && price > 0 && price < bao;
    final lossMoney = _lost > 0 ? _lot.baoPriceOf(_lost) : null;
    const gap = SizedBox(height: 14);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _field(
          'Hàng hư bỏ đi ($_base)',
          _spoiled,
          decimal: true,
          hint: '0',
          error: _spoiledError,
          clear: () => _spoiledError = _noteError = _sizeError = null,
        ),
        if (_lost > 0) ...[
          gap,
          _field(
            'Lý do hư',
            _note,
            hint: 'Ví dụ: để lâu, dập, thối',
            error: _noteError,
            formatters: [LengthLimitingTextInputFormatter(500)],
            clear: () => _noteError = null,
          ),
        ],
        gap,
        CheckboxRow(
          value: _repack,
          label: 'Đóng phần còn lại sang quy cách khác',
          onChanged: (v) => _changed(() {
            _repack = v;
            _spoiledError = null;
          }),
        ),
        const FieldHint(
          'Quy cách mới chỉ có ở lô này. Lô khác và phiếu nhập giữ nguyên.',
        ),
        if (_repack) ...[
          gap,
          // Nhãn nằm hàng riêng: tên quy cách dài làm nhãn xuống dòng thì hai ô nhập vẫn thẳng hàng.
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              const Expanded(child: FieldLabel('Tên quy cách')),
              const SizedBox(width: 12),
              Expanded(child: FieldLabel('Một $unit mấy $_base')),
            ],
          ),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: _field(
                  null,
                  _unit,
                  hint: 'bịch',
                  error: _unitError,
                  formatters: [LengthLimitingTextInputFormatter(20)],
                  clear: () => _unitError = null,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: _field(
                  null,
                  _size,
                  decimal: true,
                  error: _sizeError,
                  clear: () => _sizeError = null,
                ),
              ),
            ],
          ),
          gap,
          _field(
            'Giá bán một $unit',
            _price,
            money: true,
            error: _priceError,
            clear: () => _priceError = null,
          ),
          if (below && _priceError == null)
            FieldHint(
              'Thấp hơn giá cho lái ${money(bao)} một $unit: bán theo giá này thì vựa lỗ.',
              error: true,
            ),
          gap,
          SegmentedTabs<bool>(
            options: const [true, false],
            selected: _whole,
            labelOf: _mainLabel,
            // Máy hẹp hoặc tên quy cách dài thì chữ xuống dòng, không bị cắt.
            height: 56,
            maxLines: 2,
            onChanged: (v) => _changed(() => _whole = v),
          ),
        ],
        gap,
        // Số dòng cố định: gõ số nào thì chỉ đổi chữ, các ô nhập không xê dịch.
        SummaryBox(
          lines: [
            SummaryLine(
              'Lô còn lại',
              _after >= 0 ? '${qty(_after)} $_base' : 'Không đủ',
            ),
            if (_repack)
              SummaryLine(
                _whole ? 'Đóng được' : 'Đóng tối đa',
                _packs ?? 'Chưa đủ số',
              ),
            SummaryLine(
              'Trừ vào lợi nhuận',
              _lost <= 0
                  ? 'Không có'
                  : lossMoney == null
                  ? 'Chưa có giá cho lái'
                  : money(lossMoney),
              valueColor: _lost > 0 ? AppColors.danger : null,
            ),
          ],
        ),
        if (_formError case final error?) FieldHint(error, error: true),
      ],
    );
  }
}
