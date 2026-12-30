import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/format.dart';
import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/inputs.dart';
import '../../../widgets/load_states.dart';
import '../../../widgets/modals.dart';
import '../../../widgets/supplier_text.dart';
import '../../../widgets/unpriced.dart';
import '../orders_api.dart';
import '../orders_data.dart';

/// Dòng thêm mới khi sửa đơn: lô, cách bán, số lượng và giá đã chọn.
class NewSaleLine {
  const NewSaleLine({
    required this.productName,
    this.supplierName,
    this.imageUrl,
    required this.lotId,
    required this.lotReceivedAt,
    required this.option,
    required this.quantity,
    required this.price,
  });

  final String productName;

  /// Nhà cung cấp hàng của lô đã chọn, null khi lô không ghi.
  final String? supplierName;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
  final String? imageUrl;
  final int lotId;
  final DateTime? lotReceivedAt;
  final SaleOption option;
  final num quantity;
  final int price;

  /// "Lô nhận 07/12", thêm quy cách khi một đơn vị không phải 1 ("Lô nhận 07/12, Bịch 10 kg").
  String get lotLabel {
    final at = lotReceivedAt;
    final lot = at == null ? 'Lô #$lotId' : 'Lô nhận ${dayMonth(at)}';
    return option.baseQty != 1 ? '$lot, ${option.label}' : lot;
  }
}

/// Thêm một dòng vào đơn đang sửa (B03): chọn sản phẩm (`GET /sell/products`), rồi lô,
/// cách bán, số lượng và giá (`GET /sell/products/{id}`). Trả về dòng đã chọn.
Future<NewSaleLine?> showAddLineSheet(BuildContext context) {
  return showAppModal<NewSaleLine>(
    context,
    title: 'Thêm dòng vào đơn',
    subtitle: 'Chọn sản phẩm, lô và số lượng',
    builder: (context) => const _AddLineBody(),
    footer: (context) => Consumer(
      builder: (context, ref, _) {
        final c = ref.watch(addLineProvider);
        return ModalFooter(
          actions: [
            AppButton(
              label: 'Hủy',
              variant: ButtonVariant.secondary,
              onPressed: () => Navigator.of(context).pop(),
            ),
            AppButton(
              label: 'Thêm vào đơn',
              icon: AppIcons.plus,
              onPressed: c.canAdd
                  ? () => Navigator.of(context).pop(c.result)
                  : null,
            ),
          ],
        );
      },
    ),
  );
}

/// Trạng thái chọn dòng mới, dùng chung cho thân và chân hộp. Giữ bởi [AddLineNotifier].
@immutable
class AddLineState {
  const AddLineState({
    this.products,
    this.productsError,
    this.query = '',
    this.product,
    this.detail,
    this.detailError,
    this.lot,
    this.option,
    this.qtyText = '1',
    this.priceText = '',
  });

  final List<PickProduct>? products;
  final Object? productsError;
  final String query;

  final PickProduct? product;
  final PickProductDetail? detail;
  final Object? detailError;
  final PickLot? lot;
  final SaleOption? option;

  /// Chữ trong ô "Số lượng" và ô "Giá".
  final String qtyText;
  final String priceText;

  /// Sản phẩm khớp ô tìm (gõ không dấu cũng được).
  List<PickProduct> get visible {
    final all = products ?? const <PickProduct>[];
    final q = foldVietnamese(query.trim());
    if (q.isEmpty) return all;
    return all.where((p) => foldVietnamese(p.name).contains(q)).toList();
  }

  num? get quantity => parseQty(qtyText);

  /// `null` khi ô giá còn trống; 0đ là chưa chốt giá.
  int? get price => parseMoneyOrNull(priceText);

  String? get qtyError {
    final o = option;
    final q = quantity;
    if (o == null) return null;
    if (q == null || q <= 0) return 'Số lượng phải lớn hơn 0';
    if (q > o.maxQuantity) {
      return 'Lô chỉ còn ${qty(o.maxQuantity)} ${o.unitName}';
    }
    return null;
  }

  bool get canAdd =>
      product != null &&
      lot != null &&
      option != null &&
      qtyError == null &&
      price != null;

  NewSaleLine get result => NewSaleLine(
    productName: product!.name,
    supplierName: lot!.supplierName,
    imageUrl: product!.imageUrl,
    lotId: lot!.id,
    lotReceivedAt: lot!.receivedAt,
    option: option!,
    quantity: quantity!,
    price: price!,
  );

  static const _keep = Object();

  AddLineState _copy({
    Object? products = _keep,
    Object? productsError = _keep,
    String? query,
    Object? product = _keep,
    Object? detail = _keep,
    Object? detailError = _keep,
    Object? lot = _keep,
    Object? option = _keep,
    String? qtyText,
    String? priceText,
  }) => AddLineState(
    products: identical(products, _keep)
        ? this.products
        : products as List<PickProduct>?,
    productsError: identical(productsError, _keep)
        ? this.productsError
        : productsError,
    query: query ?? this.query,
    product: identical(product, _keep) ? this.product : product as PickProduct?,
    detail: identical(detail, _keep)
        ? this.detail
        : detail as PickProductDetail?,
    detailError: identical(detailError, _keep) ? this.detailError : detailError,
    lot: identical(lot, _keep) ? this.lot : lot as PickLot?,
    option: identical(option, _keep) ? this.option : option as SaleOption?,
    qtyText: qtyText ?? this.qtyText,
    priceText: priceText ?? this.priceText,
  );

  /// Chọn lô: cách bán chọn sẵn là quy cách đang bày bán của lô, giá theo cách bán đó.
  AddLineState _withLot(PickLot l) => _withOption(
    l.options.isEmpty
        ? null
        : l.options.firstWhere(
            (o) => o.isDefault,
            orElse: () => l.options.first,
          ),
    lot: l,
  );

  /// Đổi cách bán: ô giá lấy lại giá gợi ý.
  AddLineState _withOption(SaleOption? o, {PickLot? lot}) {
    final p = o?.suggestedPrice;
    return _copy(
      lot: lot ?? this.lot,
      option: o,
      priceText: p == null ? '' : number(p),
    );
  }
}

/// Hộp "Thêm dòng vào đơn" đang mở; đóng hộp là bỏ. Thân và chân hộp cùng đọc ở đây.
final addLineProvider =
    NotifierProvider.autoDispose<AddLineNotifier, AddLineState>(
      AddLineNotifier.new,
    );

class AddLineNotifier extends Notifier<AddLineState> {
  @override
  AddLineState build() {
    unawaited(Future.microtask(loadProducts));
    return const AddLineState();
  }

  Future<void> loadProducts() async {
    if (!ref.mounted) return;
    state = state._copy(productsError: null);
    try {
      final list = await fetchPickProducts();
      if (!ref.mounted) return;
      state = state._copy(products: list);
    } on Exception catch (e) {
      if (!ref.mounted) return;
      state = state._copy(productsError: e);
    }
  }

  void setQuery(String q) => state = state._copy(query: q);

  Future<void> pickProduct(PickProduct p) async {
    state = state._copy(
      product: p,
      detail: null,
      detailError: null,
      lot: null,
      option: null,
    );
    try {
      final d = await fetchPickProduct(p.id);
      if (!ref.mounted || state.product != p) return;
      final next = state._copy(detail: d);
      state = d.lots.isEmpty ? next : next._withLot(d.lots.first);
    } on Exception catch (e) {
      if (!ref.mounted || state.product != p) return;
      state = state._copy(detailError: e);
    }
  }

  /// Quay lại danh sách sản phẩm.
  void clearProduct() => state = state._copy(
    product: null,
    detail: null,
    detailError: null,
    lot: null,
    option: null,
  );

  void pickLot(PickLot l) => state = state._withLot(l);

  void pickOption(SaleOption o) => state = state._withOption(o);

  /// Người dùng gõ ô "Số lượng", ô "Giá".
  void setQty(String text) => state = state._copy(qtyText: text);
  void setPrice(String text) => state = state._copy(priceText: text);
}

class _AddLineBody extends ConsumerStatefulWidget {
  const _AddLineBody();

  @override
  ConsumerState<_AddLineBody> createState() => _AddLineBodyState();
}

class _AddLineBodyState extends ConsumerState<_AddLineBody> {
  final _qtyCtrl = TextEditingController(text: '1');
  final _priceCtrl = TextEditingController();

  /// Trạng thái của lần dựng này (gán ở đầu [build]).
  late AddLineState c;

  AddLineNotifier get n => ref.read(addLineProvider.notifier);

  @override
  void dispose() {
    _qtyCtrl.dispose();
    _priceCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // Chọn lô hoặc đổi cách bán thì ô giá lấy lại giá gợi ý.
    ref.listen(addLineProvider.select((s) => s.priceText), (_, next) {
      if (_priceCtrl.text != next) _priceCtrl.text = next;
    });
    c = ref.watch(addLineProvider);
    return c.product == null ? _products() : _lotAndQuantity();
  }

  // ---------------------------------------------------------------- bước 1

  Widget _products() {
    final list = c.visible;
    final Widget content;
    if (c.productsError != null) {
      content = LoadErrorView(error: c.productsError!, onRetry: n.loadProducts);
    } else if (c.products == null) {
      content = const _RowsSkeleton();
    } else if (list.isEmpty) {
      content = Padding(
        padding: const EdgeInsets.symmetric(vertical: 20),
        child: Text(
          c.products!.isEmpty
              ? 'Vựa chưa có sản phẩm nào còn hàng.'
              : 'Không có sản phẩm khớp "${c.query.trim()}".',
          textAlign: TextAlign.center,
          style: AppText.s(14, c: AppColors.textSecondary, lh: 20.5),
        ),
      );
    } else {
      content = AppCard(
        child: Column(
          children: [
            for (var i = 0; i < list.length; i++) ...[
              if (i > 0) const HDivider(),
              _ProductRow(
                product: list[i],
                onTap: () => n.pickProduct(list[i]),
              ),
            ],
          ],
        ),
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SearchField(onChanged: n.setQuery),
        const SizedBox(height: 12),
        content,
      ],
    );
  }

  // ---------------------------------------------------------------- bước 2

  Widget _lotAndQuantity() {
    final p = c.product!;
    final d = c.detail;
    final header = Row(
      children: [
        Expanded(
          child: Text(
            p.name,
            style: AppText.s(16.5, w: AppText.semibold, lh: 24),
          ),
        ),
        AppButton(
          label: 'Đổi sản phẩm',
          variant: ButtonVariant.ghost,
          height: 40,
          fontSize: 14,
          padding: const EdgeInsets.symmetric(horizontal: 10),
          onPressed: n.clearProduct,
        ),
      ],
    );
    final Widget content;
    if (c.detailError != null) {
      content = LoadErrorView(
        error: c.detailError!,
        onRetry: () => n.pickProduct(p),
      );
    } else if (d == null) {
      content = const _RowsSkeleton(count: 2);
    } else if (d.lots.isEmpty) {
      content = Padding(
        padding: const EdgeInsets.symmetric(vertical: 20),
        child: Text(
          'Sản phẩm này đã hết hàng.',
          textAlign: TextAlign.center,
          style: AppText.s(14, c: AppColors.textSecondary, lh: 20.5),
        ),
      );
    } else {
      content = _form(d);
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [header, const SizedBox(height: 8), content],
    );
  }

  Widget _form(PickProductDetail d) {
    final o = c.option;
    final err = c.qtyError;
    final q = c.quantity;
    final total = err == null && q != null ? (q * (c.price ?? 0)).round() : 0;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const FieldLabel('Lô'),
        for (var i = 0; i < d.lots.length; i++) ...[
          if (i > 0) const SizedBox(height: 8),
          _LotCard(
            lot: d.lots[i],
            selected: c.lot?.id == d.lots[i].id,
            onTap: () => n.pickLot(d.lots[i]),
          ),
        ],
        if (c.lot != null && c.lot!.options.isNotEmpty) ...[
          const SizedBox(height: 14),
          const FieldLabel('Cách bán'),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final opt in c.lot!.options)
                _Choice(
                  label: opt.label,
                  selected: identical(opt, o),
                  onTap: () => n.pickOption(opt),
                ),
            ],
          ),
        ],
        if (o != null) ...[
          const SizedBox(height: 14),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    FieldLabel('Số lượng, ${o.unitName}'),
                    AppTextField(
                      controller: _qtyCtrl,
                      height: 48,
                      textAlign: TextAlign.right,
                      keyboardType: const TextInputType.numberWithOptions(
                        decimal: true,
                      ),
                      inputFormatters: [
                        FilteringTextInputFormatter.allow(RegExp(r'[0-9,.]')),
                      ],
                      error: err != null,
                      onChanged: n.setQty,
                    ),
                    FieldHint(
                      err ?? 'Tối đa ${qty(o.maxQuantity)} ${o.unitName}',
                      error: err != null,
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    FieldLabel('Giá một ${o.unitName}'),
                    AppTextField(
                      controller: _priceCtrl,
                      height: 48,
                      textAlign: TextAlign.right,
                      keyboardType: TextInputType.number,
                      inputFormatters: [MoneyInputFormatter()],
                      error: c.price == null,
                      onChanged: n.setPrice,
                    ),
                    if (c.price == 0)
                      const UnpricedHint()
                    else
                      FieldHint(
                        c.price == null
                            ? 'Nhập giá bán, chưa chốt giá thì nhập 0'
                            : 'Thành tiền ${money(total)}',
                        error: c.price == null,
                      ),
                  ],
                ),
              ),
            ],
          ),
        ],
      ],
    );
  }
}

class _ProductRow extends StatelessWidget {
  const _ProductRow({required this.product, required this.onTap});
  final PickProduct product;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final p = product;
    final price = p.defaultPrice;
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(14, 11, 10, 11),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    p.name,
                    style: AppText.s(15, w: AppText.semibold, lh: 20),
                  ),
                  SupplierText.all(p.supplierNames, lh: 17),
                  Text(
                    'Còn ${qty(p.remainingUnits)} ${p.unitName}, ${p.lotsCount} lô',
                    style: AppText.s(12.5, c: AppColors.textSecondary, lh: 17),
                  ),
                ],
              ),
            ),
            if (price != null)
              Text(
                '${money(price)}/${p.priceUnitName ?? p.unitName}',
                style: AppText.s(13.5, c: AppColors.textLabel, lh: 19.5),
              ),
            const SizedBox(width: 4),
            AppIcon(AppIcons.right, size: 18, color: AppColors.textSecondary),
          ],
        ),
      ),
    );
  }
}

class _LotCard extends StatelessWidget {
  const _LotCard({
    required this.lot,
    required this.selected,
    required this.onTap,
  });

  final PickLot lot;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final at = lot.receivedAt;
    final own = lot.options.where((o) => o.isDefault).firstOrNull;
    return AppCard(
      selected: selected,
      onTap: onTap,
      padding: const EdgeInsets.fromLTRB(14, 10, 14, 10),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  at == null ? 'Lô #${lot.id}' : 'Lô nhận ${dayMonth(at)}',
                  style: AppText.s(15, w: AppText.semibold, lh: 20),
                ),
                SupplierText(lot.supplierName, lh: 17),
                if (own != null)
                  Text(
                    'Còn ${qty(own.maxQuantity)} ${own.unitName}, ${own.label}',
                    style: AppText.s(12.5, c: AppColors.textSecondary, lh: 17),
                  ),
              ],
            ),
          ),
          if (lot.isOldest) const StatusTag('Lô cũ nhất', tone: TagTone.warn),
        ],
      ),
    );
  }
}

/// Nút chọn một cách bán ("Thùng 20 kg", "Ký").
class _Choice extends StatelessWidget {
  const _Choice({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? AppColors.primaryTint : AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.md),
        side: BorderSide(
          color: selected ? AppColors.primary : AppColors.borderStrong,
        ),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
          child: Text(
            label,
            style: AppText.s(
              14,
              w: selected ? AppText.semibold : AppText.regular,
              c: selected ? AppColors.primaryText : AppColors.text,
              lh: 20,
            ),
          ),
        ),
      ),
    );
  }
}

/// Vài hàng xương lúc đang tải danh sách sản phẩm hoặc lô.
class _RowsSkeleton extends StatelessWidget {
  const _RowsSkeleton({this.count = 4});
  final int count;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        for (var i = 0; i < count; i++)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 10),
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Skeleton(width: 140.0 - i * 10, height: 14, radius: 6),
                      const SizedBox(height: 8),
                      const Skeleton(width: 110, height: 10, radius: 5),
                    ],
                  ),
                ),
                const Skeleton(width: 80, height: 14, radius: 6),
              ],
            ),
          ),
      ],
    );
  }
}
