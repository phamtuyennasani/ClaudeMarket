import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/format.dart';
import '../../../core/layout.dart';
import '../../../core/theme.dart';
import '../../../data/order_draft.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/inputs.dart';
import '../../../widgets/load_states.dart';
import '../../../widgets/modals.dart';
import '../sell_api.dart';

/// A03 Chọn lô và số lượng: ngăn dưới trên điện thoại, hộp giữa 660 trên tablet.
/// Lô lấy từ `GET /sell/products/{id}` mỗi lần mở nên tồn luôn mới.
///
/// Sản phẩm đã có trong đơn thì nạp sẵn dòng đó (lô, cách bán, hệ số, số lượng, giá) và
/// "Thêm vào đơn" thay dòng đó; [editIndex] để sửa đúng một dòng.
Future<void> showLotPicker(
  BuildContext context, {
  required int productId,
  required String productName,
  int? editIndex,
}) {
  final controller = LotPickerController(productId, editIndex: editIndex)
    ..load();
  return showAppModal<void>(
    context,
    title: productName,
    subtitle: 'Chọn lô, quy cách và số lượng',
    builder: (context) => _LotPickerBody(controller: controller),
    footer: (context) => ListenableBuilder(
      listenable: controller,
      builder: (context, _) => ModalFooter(
        actions: [
          AppButton(
            label: 'Hủy',
            variant: ButtonVariant.secondary,
            onPressed: () => Navigator.of(context).pop(),
          ),
          AppButton(
            label: 'Thêm vào đơn',
            onPressed: controller.canAdd
                ? () {
                    controller.commit();
                    Navigator.of(context).pop();
                  }
                : null,
          ),
        ],
      ),
    ),
  );
}

/// Trạng thái chọn lô dùng chung cho thân và chân hộp thoại.
/// Thân hộp thoại ([_LotPickerBody]) giữ và hủy đối tượng này.
class LotPickerController extends ChangeNotifier {
  LotPickerController(this.productId, {this.editIndex});

  final int productId;
  final int? editIndex;

  /// `null` khi đang tải hoặc tải lỗi.
  ProductLots? data;
  Object? error;

  late SellLot lot;
  late SaleOption option;

  /// Hệ số của cách bán đang chọn (sửa được ở quy cách khác của sản phẩm).
  late double factor;
  num quantity = 1;
  int price = 0;
  bool _disposed = false;

  bool get loading => data == null && error == null;

  /// Lô còn hàng, cũ trước.
  List<SellLot> get lots => data?.lots ?? const [];
  bool get ready => data != null && lots.isNotEmpty;
  String get baseUnit => data?.baseUnit ?? '';

  Future<void> load() async {
    data = null;
    error = null;
    _notify();
    try {
      final result = await fetchProductLots(productId);
      if (_disposed) return;
      data = result;
      if (result.lots.isNotEmpty) _initSelection();
    } on Object catch (e) {
      if (_disposed) return;
      error = e;
    }
    _notify();
  }

  void _initSelection() {
    final draft = OrderDraft.instance;
    final i = editIndex;
    final existing = i != null && i < draft.lines.length
        ? draft.lines[i]
        : draft.lines.where((l) => l.productId == productId).firstOrNull;
    if (existing == null) {
      lot = lots.first;
      option = lot.lotOption;
      factor = option.baseQty;
      quantity = 1;
      price = option.priceFor(factor);
    } else {
      lot = lots.firstWhere(
        (l) => l.id == existing.lotId,
        orElse: () => lots.first,
      );
      option = lot.saleOptions.firstWhere(
        (o) => existing.byBaseUnit
            ? o.isBaseUnit
            : o.packagingId == existing.packagingId,
        orElse: () => lot.lotOption,
      );
      factor = option.factorEditable ? existing.factor : option.baseQty;
      quantity = existing.quantity;
      price = existing.unitPrice;
    }
    _clamp();
  }

  /// Bán tối đa bao nhiêu theo cách bán và hệ số đang chọn.
  double get maxQty {
    if (!ready) return 0;
    if (factor == option.baseQty) return option.maxQuantity;
    if (factor <= 0) return 0;
    return (lot.remainingQty / factor * 1000).floor() / 1000;
  }

  int get total => (quantity * price).round();

  bool get canAdd =>
      ready && factor > 0 && quantity > 0 && quantity <= maxQty && price > 0;

  void selectLot(SellLot value) {
    lot = value;
    option = value.optionLike(option);
    factor = option.baseQty;
    price = option.priceFor(factor);
    _clamp();
    _notify();
  }

  void selectOption(SaleOption value) {
    option = value;
    factor = value.baseQty;
    price = value.priceFor(factor);
    _clamp();
    _notify();
  }

  /// Bịch, thùng thực tế khác hệ số mặc định: giá gợi ý quy theo hệ số mới.
  void setFactor(double value) {
    if (value == factor) return;
    factor = value;
    if (value > 0) price = option.priceFor(value);
    _clamp();
    _notify();
  }

  void setQuantity(num value) {
    quantity = value;
    _notify();
  }

  void setPrice(int value) {
    if (value == price) return;
    price = value;
    _notify();
  }

  void _clamp() {
    final max = maxQty;
    if (max <= 0) return;
    if (quantity > max) quantity = max;
    if (quantity <= 0) quantity = max < 1 ? max : 1;
  }

  void commit() {
    final d = data;
    if (d == null) return;
    final line = DraftLine(
      productId: d.productId,
      productName: d.productName,
      lotId: lot.id,
      lotReceivedAt: lot.receivedAt,
      packagingId: option.packagingId,
      // Mục vừa là quy cách của lô vừa là đơn vị gốc thì gửi theo quy cách của lô.
      byBaseUnit: option.isBaseUnit && !option.isLotPackaging,
      factorEditable: option.factorEditable,
      defaultFactor: option.baseQty,
      factor: factor,
      optionLabel: option.label,
      unitName: option.unitName,
      baseUnit: d.baseUnit,
      quantity: quantity,
      unitPrice: price,
    );
    final draft = OrderDraft.instance;
    final i = editIndex;
    final index = i != null && i < draft.lines.length
        ? i
        : draft.lines.indexWhere(
            (l) => l.productId == d.productId && l.sameSaleAs(line),
          );
    if (index >= 0) {
      draft.updateLine(index, line);
    } else {
      draft.addLine(line);
    }
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}

class _LotPickerBody extends StatefulWidget {
  const _LotPickerBody({required this.controller});
  final LotPickerController controller;

  @override
  State<_LotPickerBody> createState() => _LotPickerBodyState();
}

class _LotPickerBodyState extends State<_LotPickerBody> {
  LotPickerController get c => widget.controller;
  final _price = TextEditingController();
  final _factor = TextEditingController();

  @override
  void initState() {
    super.initState();
    c.addListener(_sync);
    _fill();
  }

  /// Đổi lô, cách bán hoặc hệ số thì nạp lại giá mặc định và hệ số vào ô nhập.
  void _fill() {
    if (!c.ready) return;
    if (parseMoney(_price.text) != c.price) {
      _price.text = c.price == 0 ? '' : number(c.price);
    }
    if (_parseFactor(_factor.text) != c.factor) {
      _factor.text = c.factor == 0 ? '' : qty(c.factor);
    }
  }

  void _sync() {
    _fill();
    setState(() {});
  }

  static double _parseFactor(String text) =>
      double.tryParse(text.trim().replaceAll(',', '.')) ?? 0;

  @override
  void dispose() {
    c.removeListener(_sync);
    c.dispose();
    _price.dispose();
    _factor.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    if (c.loading) return _LotPickerSkeleton(tablet: tablet);
    final error = c.error;
    if (error != null) return LoadErrorView(error: error, onRetry: c.load);
    if (!c.ready) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 18),
        child: Text(
          'Sản phẩm này vừa hết hàng ở sạp. Đóng hộp này để xem lại danh sách.',
          style: AppText.s(14, c: AppColors.textSecondary, lh: 20.5),
        ),
      );
    }

    final unit = c.option.unitName;
    final maxQty = c.maxQty;

    final quantity = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const FieldLabel('Số lượng'),
        // Bấm vào ô số để gõ số lẻ (bán 2,5 kg).
        QuantityStepper(
          value: c.quantity,
          min: 0.001,
          max: maxQty,
          fieldWidth: tablet ? 110 : 92,
          caption: maxQty > 0
              ? '$unit, tối đa ${qty(maxQty)}'
              : '$unit, lô này không đủ',
          onChanged: c.setQuantity,
        ),
      ],
    );

    final price = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        FieldLabel('Giá bán một $unit'),
        AppTextField(
          controller: _price,
          keyboardType: TextInputType.number,
          textAlign: TextAlign.end,
          inputFormatters: [MoneyInputFormatter()],
          onChanged: (t) => c.setPrice(parseMoney(t)),
        ),
        const FieldHint('Nạp sẵn giá mặc định của lô, sửa được'),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (var i = 0; i < c.lots.length; i++) ...[
          if (i > 0) const SizedBox(height: 8),
          _LotOption(
            lot: c.lots[i],
            option: c.lots[i].optionLike(c.option),
            remaining: c.lots[i].id == c.lot.id ? c.maxQty : null,
            selected: c.lots[i].id == c.lot.id,
            tablet: tablet,
            onTap: () => c.selectLot(c.lots[i]),
          ),
        ],
        if (c.lot.saleOptions.length > 1) ...[
          SizedBox(height: tablet ? 13 : 11),
          const FieldLabel('Quy cách bán'),
          SegmentedTabs<SaleOption>(
            options: c.lot.saleOptions,
            selected: c.option,
            labelOf: (o) => o.label,
            onChanged: c.selectOption,
          ),
        ],
        if (c.option.factorEditable) ...[
          SizedBox(height: tablet ? 13 : 11),
          _factorField(tablet),
        ],
        SizedBox(height: tablet ? 14 : 11),
        if (tablet)
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Expanded(child: quantity),
              const SizedBox(width: 20),
              SizedBox(width: 230, child: price),
            ],
          )
        else ...[
          quantity,
          const SizedBox(height: 11),
          price,
        ],
        const SizedBox(height: 12),
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          decoration: BoxDecoration(
            color: AppColors.subtle,
            borderRadius: BorderRadius.circular(AppRadius.lg),
          ),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  '${tablet ? 'Thành tiền, ' : ''}${qty(c.quantity)} $unit × ${money(c.price)}',
                  style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
                ),
              ),
              const SizedBox(width: 10),
              Text(
                money(c.total),
                style: AppText.s(
                  tablet ? 22 : 21,
                  w: AppText.semibold,
                  lh: tablet ? 32 : 30.5,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  /// Ô hệ số của quy cách khác (cách bán thứ ba): "Một bịch thực tế bao nhiêu kg".
  Widget _factorField(bool tablet) {
    final o = c.option;
    final changed = c.factor != o.baseQty;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        FieldLabel('Một ${o.unitName} thực tế bao nhiêu ${c.baseUnit}'),
        Row(
          children: [
            SizedBox(
              width: tablet ? 160 : 132,
              child: AppTextField(
                controller: _factor,
                keyboardType: const TextInputType.numberWithOptions(
                  decimal: true,
                ),
                textAlign: TextAlign.end,
                error: c.factor <= 0,
                inputFormatters: [
                  FilteringTextInputFormatter.allow(RegExp(r'[0-9.,]')),
                ],
                onChanged: (t) => c.setFactor(_parseFactor(t)),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Text(
                c.factor <= 0
                    ? 'Nhập số ${c.baseUnit} của một ${o.unitName}'
                    : changed
                    ? 'Mặc định ${qty(o.baseQty)} ${c.baseUnit}, giá đã quy lại'
                    : 'Mặc định ${qty(o.baseQty)} ${c.baseUnit}, khác thì sửa',
                style: AppText.s(
                  13,
                  c: c.factor <= 0 ? AppColors.danger : AppColors.textSecondary,
                  lh: 19,
                ),
              ),
            ),
          ],
        ),
      ],
    );
  }
}

/// Một lô để chọn: [o] Lô nhận 05/12 / PN-051226-01, đã tồn 4 ngày / [Cũ nhất...]   Còn 4 thùng / 80 kg
class _LotOption extends StatelessWidget {
  const _LotOption({
    required this.lot,
    required this.option,
    required this.selected,
    required this.tablet,
    required this.onTap,
    this.remaining,
  });

  final SellLot lot;

  /// Cách bán đang chọn, quy về lô này (để hiện "Còn 4 thùng").
  final SaleOption option;
  final bool selected;
  final bool tablet;
  final VoidCallback onTap;

  /// Còn bao nhiêu theo hệ số đang sửa (chỉ lô đang chọn).
  final double? remaining;

  @override
  Widget build(BuildContext context) {
    final subSize = tablet ? 13.0 : 12.5;
    final subLh = tablet ? 17.0 : 16.5;
    final tag = lot.isOldest
        ? const StatusTag('Cũ nhất, nên bán trước', tone: TagTone.warn)
        : null;
    final title = Text(
      'Lô nhận ${dayMonth(lot.receivedAt)}',
      style: AppText.s(15, w: AppText.semibold, lh: 19.5),
    );
    final code = lot.receiptCode ?? '';
    return AppCard(
      onTap: onTap,
      radius: AppRadius.lg,
      color: selected ? AppColors.primaryTint : Colors.white,
      selected: selected,
      padding: EdgeInsets.fromLTRB(tablet ? 14 : 12, 12, 14, 12),
      child: Row(
        children: [
          AppRadio(selected: selected),
          SizedBox(width: tablet ? 14 : 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (tablet && tag != null)
                  Row(children: [title, const SizedBox(width: 8), tag])
                else
                  title,
                Text(
                  lot.isOldest && lot.ageDays > 0
                      ? '$code, đã tồn ${lot.ageDays} ngày'
                      : code,
                  style: AppText.s(
                    subSize,
                    c: AppColors.textSecondary,
                    lh: subLh,
                  ),
                ),
                if (!tablet && tag != null) ...[
                  const SizedBox(height: 5.5),
                  tag,
                ],
              ],
            ),
          ),
          const SizedBox(width: 10),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Text(
                'Còn ${qty(remaining ?? option.maxQuantity)} ${option.unitName}',
                style: AppText.s(15, w: AppText.semibold, lh: 19.5),
              ),
              // Đang bán theo đơn vị gốc thì dòng trên đã là số ký, không lặp lại.
              if (option.unitName != lot.baseUnit)
                Text(
                  '${qty(lot.remainingQty)} ${lot.baseUnit}',
                  style: AppText.s(
                    subSize,
                    c: AppColors.textSecondary,
                    lh: subLh,
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

/// Khung xương lúc đang tải lô.
class _LotPickerSkeleton extends StatelessWidget {
  const _LotPickerSkeleton({required this.tablet});
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Skeleton(height: 64, radius: AppRadius.lg),
        const SizedBox(height: 8),
        const Skeleton(height: 64, radius: AppRadius.lg),
        SizedBox(height: tablet ? 13 : 11),
        const Skeleton(width: 96, height: 12, radius: 6),
        const SizedBox(height: 10),
        const Skeleton(height: 48, radius: AppRadius.lg),
        SizedBox(height: tablet ? 14 : 11),
        const Skeleton(width: 72, height: 12, radius: 6),
        const SizedBox(height: 10),
        const Row(
          children: [
            Skeleton(width: 52, height: 52, radius: AppRadius.lg),
            SizedBox(width: 10),
            Skeleton(width: 92, height: 52, radius: AppRadius.lg),
            SizedBox(width: 10),
            Skeleton(width: 52, height: 52, radius: AppRadius.lg),
          ],
        ),
        const SizedBox(height: 12),
        const Skeleton(height: 54, radius: AppRadius.lg),
      ],
    );
  }
}
