import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/format.dart';
import '../../../core/layout.dart';
import '../../../api/api_client.dart';
import '../../../core/theme.dart';
import '../../../data/offline/network.dart';
import '../../../data/offline/snapshot.dart';
import '../../../data/order_draft.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/inputs.dart';
import '../../../widgets/load_states.dart';
import '../../../widgets/modals.dart';
import '../../../widgets/product_photo.dart';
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
  final opening = LotPickerOpening(productId, editIndex: editIndex);
  return showAppModal<void>(
    context,
    title: productName,
    subtitle: 'Chọn lô, quy cách và số lượng',
    builder: (context) => _LotPickerBody(opening: opening),
    footer: (context) => Consumer(
      builder: (context, ref, _) {
        final canAdd = ref.watch(
          lotPickerProvider(opening).select((s) => s.canAdd),
        );
        return ModalFooter(
          actions: [
            AppButton(
              label: 'Hủy',
              variant: ButtonVariant.secondary,
              onPressed: () => Navigator.of(context).pop(),
            ),
            AppButton(
              label: 'Thêm vào đơn',
              onPressed: canAdd
                  ? () {
                      ref.read(lotPickerProvider(opening).notifier).commit();
                      Navigator.of(context).pop();
                    }
                  : null,
            ),
          ],
        );
      },
    ),
  );
}

/// Một lần mở hộp chọn lô. So theo đối tượng (không viết `==`): mỗi lần mở là một trạng thái
/// mới của [lotPickerProvider], tải lại lô từ máy chủ; đóng hộp thì trạng thái đó bị hủy.
class LotPickerOpening {
  LotPickerOpening(this.productId, {this.editIndex});

  final int productId;

  /// Dòng của đơn đang sửa; `null` khi mở từ lưới sản phẩm.
  final int? editIndex;
}

/// Trạng thái chọn lô dùng chung cho thân và chân hộp thoại, giữ bởi [LotPickerNotifier].
@immutable
class LotPickerState {
  const LotPickerState._(
    this.data,
    this.error,
    this._lot,
    this._option,
    this.factor,
    this.quantity,
    this.price,
  );

  const LotPickerState._loading() : this._(null, null, null, null, 0, 1, 0);

  /// `null` khi đang tải hoặc tải lỗi.
  final ProductLots? data;
  final Object? error;

  final SellLot? _lot;
  final SaleOption? _option;

  /// Hệ số của cách bán đang chọn (sửa được ở quy cách khác của sản phẩm).
  final double factor;
  final num quantity;
  final int price;

  bool get loading => data == null && error == null;

  /// Lô còn hàng, cũ trước.
  List<SellLot> get lots => data?.lots ?? const [];
  bool get ready => data != null && lots.isNotEmpty;
  String get baseUnit => data?.baseUnit ?? '';

  /// Lô và cách bán đang chọn. Chỉ đọc khi [ready].
  SellLot get lot => _lot!;
  SaleOption get option => _option!;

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

  LotPickerState _with({
    SellLot? lot,
    SaleOption? option,
    double? factor,
    num? quantity,
    int? price,
  }) => LotPickerState._(
    data,
    error,
    lot ?? _lot,
    option ?? _option,
    factor ?? this.factor,
    quantity ?? this.quantity,
    price ?? this.price,
  );

  /// Số lượng không vượt số bán được, và không về 0.
  LotPickerState _clamped() {
    final max = maxQty;
    if (max <= 0) return this;
    var q = quantity;
    if (q > max) q = max;
    if (q <= 0) q = max < 1 ? max : 1;
    return q == quantity ? this : _with(quantity: q);
  }
}

/// Trạng thái của hộp chọn lô đang mở, theo [LotPickerOpening]. Tự tải lô khi hộp mở.
final lotPickerProvider = NotifierProvider.autoDispose
    .family<LotPickerNotifier, LotPickerState, LotPickerOpening>(
      LotPickerNotifier.new,
    );

class LotPickerNotifier extends Notifier<LotPickerState> {
  LotPickerNotifier(this.opening);

  final LotPickerOpening opening;

  @override
  LotPickerState build() {
    unawaited(Future.microtask(load));
    return const LotPickerState._loading();
  }

  /// Tải lô từ máy chủ. Mất mạng thì lấy lô trong bản chụp trên máy, số còn đã trừ các đơn
  /// chờ gửi.
  Future<void> load() async {
    if (!ref.mounted) return;
    state = const LotPickerState._loading();
    if (!ref.read(networkProvider) && _useSnapshot()) return;
    try {
      final result = await fetchProductLots(opening.productId);
      if (!ref.mounted) return;
      state = _initial(result);
    } on Object catch (e) {
      if (!ref.mounted) return;
      if (e is ApiException && e.isNetwork && _useSnapshot()) return;
      state = LotPickerState._(null, e, null, null, 0, 1, 0);
    }
  }

  bool _useSnapshot() {
    final view = ref.read(offlineViewProvider);
    if (view == null) return false;
    final json = view.productLots(opening.productId);
    state = _initial(
      json == null
          // Có trong bản chụp mà không còn: các đơn trên máy đã bán hết.
          ? ProductLots(
              productId: opening.productId,
              productName: '',
              baseUnit: '',
              lots: const [],
            )
          : ProductLots.fromJson(json),
    );
    return true;
  }

  /// Lựa chọn lúc mở: dòng đang có trong đơn của sản phẩm này, không thì lô cũ nhất.
  LotPickerState _initial(ProductLots data) {
    final lots = data.lots;
    if (lots.isEmpty) return LotPickerState._(data, null, null, null, 0, 1, 0);
    final draft = ref.read(orderDraftProvider);
    final i = opening.editIndex;
    final existing = i != null && i < draft.lines.length
        ? draft.lines[i]
        : draft.lines
              .where((l) => l.productId == opening.productId)
              .firstOrNull;
    if (existing == null) {
      final lot = lots.first;
      final option = lot.lotOption;
      final factor = option.baseQty;
      return LotPickerState._(
        data,
        null,
        lot,
        option,
        factor,
        1,
        option.priceFor(factor),
      )._clamped();
    }
    final lot = lots.firstWhere(
      (l) => l.id == existing.lotId,
      orElse: () => lots.first,
    );
    final option = lot.saleOptions.firstWhere(
      (o) => existing.byBaseUnit
          ? o.isBaseUnit
          : o.packagingId == existing.packagingId,
      orElse: () => lot.lotOption,
    );
    return LotPickerState._(
      data,
      null,
      lot,
      option,
      option.factorEditable ? existing.factor : option.baseQty,
      existing.quantity,
      existing.unitPrice,
    )._clamped();
  }

  void selectLot(SellLot value) {
    final option = value.optionLike(state.option);
    final factor = option.baseQty;
    state = state
        ._with(
          lot: value,
          option: option,
          factor: factor,
          price: option.priceFor(factor),
        )
        ._clamped();
  }

  void selectOption(SaleOption value) {
    final factor = value.baseQty;
    state = state
        ._with(option: value, factor: factor, price: value.priceFor(factor))
        ._clamped();
  }

  /// Bịch, thùng thực tế khác hệ số mặc định: giá gợi ý quy theo hệ số mới.
  void setFactor(double value) {
    if (value == state.factor) return;
    state = state
        ._with(
          factor: value,
          price: value > 0 ? state.option.priceFor(value) : null,
        )
        ._clamped();
  }

  void setQuantity(num value) => state = state._with(quantity: value);

  void setPrice(int value) {
    if (value == state.price) return;
    state = state._with(price: value);
  }

  /// Ghi lựa chọn vào đơn đang tạo: thay dòng đang sửa (hoặc dòng cùng lô, cùng cách bán
  /// của sản phẩm này), không có thì thêm dòng mới.
  void commit() {
    final s = state;
    final d = s.data;
    if (d == null || !s.ready) return;
    final option = s.option;
    final line = DraftLine(
      productId: d.productId,
      productName: d.productName,
      imageUrl: d.imageUrl,
      lotId: s.lot.id,
      lotReceivedAt: s.lot.receivedAt,
      packagingId: option.packagingId,
      // Mục vừa là quy cách của lô vừa là đơn vị gốc thì gửi theo quy cách của lô.
      byBaseUnit: option.isBaseUnit && !option.isLotPackaging,
      factorEditable: option.factorEditable,
      defaultFactor: option.baseQty,
      factor: s.factor,
      optionLabel: option.label,
      unitName: option.unitName,
      baseUnit: d.baseUnit,
      quantity: s.quantity,
      unitPrice: s.price,
    );
    final lines = ref.read(orderDraftProvider).lines;
    final draft = ref.read(orderDraftProvider.notifier);
    final i = opening.editIndex;
    final index = i != null && i < lines.length
        ? i
        : lines.indexWhere(
            (l) => l.productId == d.productId && l.sameSaleAs(line),
          );
    if (index >= 0) {
      draft.updateLine(index, line);
    } else {
      draft.addLine(line);
    }
  }
}

class _LotPickerBody extends ConsumerStatefulWidget {
  const _LotPickerBody({required this.opening});
  final LotPickerOpening opening;

  @override
  ConsumerState<_LotPickerBody> createState() => _LotPickerBodyState();
}

class _LotPickerBodyState extends ConsumerState<_LotPickerBody> {
  final _price = TextEditingController();
  final _factor = TextEditingController();

  /// Trạng thái đang hiện, đọc ở đầu [build].
  late LotPickerState c;

  LotPickerNotifier get _picker =>
      ref.read(lotPickerProvider(widget.opening).notifier);

  /// Đổi lô, cách bán hoặc hệ số thì nạp lại giá mặc định và hệ số vào ô nhập.
  void _fill(LotPickerState c) {
    if (!c.ready) return;
    if (parseMoney(_price.text) != c.price) {
      _price.text = c.price == 0 ? '' : number(c.price);
    }
    if (_parseFactor(_factor.text) != c.factor) {
      _factor.text = c.factor == 0 ? '' : qty(c.factor);
    }
  }

  static double _parseFactor(String text) =>
      double.tryParse(text.trim().replaceAll(',', '.')) ?? 0;

  @override
  void initState() {
    super.initState();
    _fill(ref.read(lotPickerProvider(widget.opening)));
  }

  @override
  void dispose() {
    _price.dispose();
    _factor.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    ref.listen(lotPickerProvider(widget.opening), (_, next) => _fill(next));
    c = ref.watch(lotPickerProvider(widget.opening));
    final tablet = isTablet(context);
    if (c.loading) return _LotPickerSkeleton(tablet: tablet);
    final error = c.error;
    if (error != null) {
      return LoadErrorView(error: error, onRetry: _picker.load);
    }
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
          onChanged: _picker.setQuantity,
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
          onChanged: (t) => _picker.setPrice(parseMoney(t)),
        ),
        const FieldHint('Nạp sẵn giá mặc định của lô, sửa được'),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _StockSummary(data: c.data!, tablet: tablet),
        SizedBox(height: tablet ? 14 : 12),
        for (var i = 0; i < c.lots.length; i++) ...[
          if (i > 0) const SizedBox(height: 8),
          _LotOption(
            lot: c.lots[i],
            option: c.lots[i].optionLike(c.option),
            remaining: c.lots[i].id == c.lot.id ? c.maxQty : null,
            selected: c.lots[i].id == c.lot.id,
            tablet: tablet,
            onTap: () => _picker.selectLot(c.lots[i]),
          ),
        ],
        if (c.lot.saleOptions.length > 1) ...[
          SizedBox(height: tablet ? 13 : 11),
          const FieldLabel('Quy cách bán'),
          SegmentedTabs<SaleOption>(
            options: c.lot.saleOptions,
            selected: c.option,
            labelOf: (o) => o.label,
            onChanged: _picker.selectOption,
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
                onChanged: (t) => _picker.setFactor(_parseFactor(t)),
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

/// Đầu hộp: ảnh sản phẩm và tồn của mọi lô ("Còn 13 thùng ở 2 lô, tổng 260 kg").
class _StockSummary extends StatelessWidget {
  const _StockSummary({required this.data, required this.tablet});
  final ProductLots data;
  final bool tablet;

  /// "Còn 13 thùng ở 2 lô, tổng 260 kg"; các lô khác quy cách thì tính theo đơn vị gốc.
  static String text(ProductLots d) {
    final lots = d.lots;
    final base = lots.fold<double>(0, (sum, l) => sum + l.remainingQty);
    final first = lots.first.lotOption;
    final samePack = lots.every((l) {
      final o = l.lotOption;
      return o.unitName == first.unitName && o.baseQty == first.baseQty;
    });
    final where = '${lots.length} lô';
    if (!samePack || first.isBaseUnit || first.unitName == d.baseUnit) {
      return 'Còn ${qty(base)} ${d.baseUnit} ở $where';
    }
    final units = lots.fold<double>(
      0,
      (sum, l) => sum + l.lotOption.maxQuantity,
    );
    return 'Còn ${qty(units)} ${first.unitName} ở $where, tổng ${qty(base)} ${d.baseUnit}';
  }

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        ProductThumb(
          name: data.productName,
          url: data.imageUrl,
          size: tablet ? 64 : 56,
          radius: 12,
        ),
        SizedBox(width: tablet ? 14 : 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                text(data),
                style: AppText.s(
                  tablet ? 15 : 14.5,
                  w: AppText.semibold,
                  lh: tablet ? 20.5 : 19.5,
                ),
              ),
              if (data.lots.length > 1)
                Text(
                  'Bán lô cũ trước để hàng không bị tồn',
                  style: AppText.s(
                    tablet ? 13.5 : 12.5,
                    c: AppColors.textSecondary,
                    lh: tablet ? 18 : 17,
                  ),
                ),
            ],
          ),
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
      color: selected ? AppColors.primaryTint : AppColors.surface,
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
        Row(
          children: [
            Skeleton(
              width: tablet ? 64 : 56,
              height: tablet ? 64 : 56,
              radius: AppRadius.lg,
            ),
            SizedBox(width: tablet ? 14 : 12),
            const Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Skeleton(width: 200, height: 14, radius: 6),
                SizedBox(height: 8),
                Skeleton(width: 150, height: 11, radius: 5.5),
              ],
            ),
          ],
        ),
        SizedBox(height: tablet ? 14 : 12),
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
