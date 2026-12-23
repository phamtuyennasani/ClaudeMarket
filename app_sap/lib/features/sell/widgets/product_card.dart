import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/display.dart';
import '../../../widgets/product_photo.dart';
import '../../../widgets/supplier_text.dart';
import '../sell_api.dart';

/// Thẻ sản phẩm còn hàng ở lưới Bán hàng trên tablet (A02): 325 × 128, ảnh 76 bên trái,
/// tên, nhà cung cấp, số còn và giá bên phải. Có dòng trong đơn thì viền xanh và nhãn "Trong đơn".
/// Sản phẩm chưa có ảnh hiện nền nhạt có hình lá để lưới thẳng hàng.
class ProductCard extends StatelessWidget {
  const ProductCard({
    super.key,
    required this.product,
    required this.inOrder,
    required this.onTap,
  });

  final SellProduct product;
  final bool inOrder;
  final VoidCallback onTap;

  /// Chiều cao thẻ trong lưới, đủ cho tên nhà cung cấp hai dòng: thẻ trên tablet nhỏ chỉ rộng cỡ 246
  /// nên một dòng thì "Hợp tác xã Lâm Đồng" đã bị cắt.
  static const double height = 128;

  @override
  Widget build(BuildContext context) {
    final p = product;
    return AppCard(
      selected: inOrder,
      color: inOrder ? _inOrderCardBg : AppColors.surface,
      onTap: onTap,
      padding: const EdgeInsets.fromLTRB(11, 11, 15, 10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ProductThumb(name: p.name, url: p.imageUrl, size: 76, radius: 12),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        p.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppText.s(17, w: AppText.semibold, lh: 24.5),
                      ),
                    ),
                    if (inOrder) ...[
                      const SizedBox(width: 6),
                      const _InOrderTag(tablet: true),
                    ],
                  ],
                ),
                SupplierText.all(p.supplierNames),
                const SizedBox(height: 1.5),
                Text(
                  p.caption,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
                ),
                // Giá nằm sát đáy để các thẻ cùng hàng thẳng nhau.
                const Spacer(),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.baseline,
                  textBaseline: TextBaseline.alphabetic,
                  children: [
                    Text(
                      _price(p),
                      style: AppText.s(
                        17,
                        w: AppText.semibold,
                        c: AppColors.primaryText,
                        lh: 24.5,
                      ),
                    ),
                    const SizedBox(width: 3),
                    Flexible(
                      child: Text(
                        _unit(p),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppText.s(
                          12.5,
                          c: AppColors.textSecondary,
                          lh: 18,
                        ),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Một dòng sản phẩm trong danh sách Bán hàng trên điện thoại (A02): ảnh 56, tên, nhà cung cấp và số còn,
/// giá bên phải. Dòng có trong đơn nền xanh nhạt, vạch xanh bên trái và nhãn "Trong đơn".
/// Các dòng nằm chung một khung viền ([ProductList]); dòng sau có đường kẻ trên.
class ProductRow extends StatelessWidget {
  const ProductRow({
    super.key,
    required this.product,
    required this.inOrder,
    required this.onTap,
    this.divider = true,
  });

  final SellProduct product;
  final bool inOrder;
  final VoidCallback onTap;

  /// Đường kẻ trên (mọi dòng trừ dòng đầu).
  final bool divider;

  @override
  Widget build(BuildContext context) {
    final p = product;
    return Material(
      color: inOrder ? _inOrderRowBg : AppColors.surface,
      child: InkWell(
        onTap: onTap,
        child: Container(
          decoration: BoxDecoration(
            border: Border(
              top: divider
                  ? BorderSide(color: AppColors.divider)
                  : BorderSide.none,
              left: inOrder
                  ? BorderSide(color: AppColors.primary, width: 3)
                  : BorderSide.none,
            ),
          ),
          padding: EdgeInsets.fromLTRB(inOrder ? 7 : 10, 10, 12, 10),
          child: Row(
            children: [
              ProductThumb(name: p.name, url: p.imageUrl, size: 56),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: Text(
                            p.name,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppText.s(16, w: AppText.semibold, lh: 23),
                          ),
                        ),
                        if (inOrder) ...[
                          const SizedBox(width: 6),
                          const _InOrderTag(tablet: false),
                        ],
                      ],
                    ),
                    const SizedBox(height: 3),
                    SupplierText.all(p.supplierNames, lh: 18),
                    Text(
                      p.caption,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.s(
                        12.5,
                        c: AppColors.textSecondary,
                        lh: 18,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(
                    _price(p),
                    style: AppText.s(
                      16,
                      w: AppText.semibold,
                      c: AppColors.primaryText,
                      lh: 21,
                    ),
                  ),
                  if (_unit(p).isNotEmpty)
                    Text(
                      _unit(p),
                      style: AppText.s(
                        12,
                        c: AppColors.textSecondary,
                        lh: 15.5,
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
}

/// Khung viền bo 14 bao các dòng [ProductRow] trên điện thoại. Dòng đầu và dòng cuối bo theo khung.
class ProductList extends StatelessWidget {
  const ProductList({
    super.key,
    required this.itemCount,
    required this.itemBuilder,
  });

  final int itemCount;
  final Widget Function(BuildContext context, int index) itemBuilder;

  @override
  Widget build(BuildContext context) {
    return DecoratedSliver(
      position: DecorationPosition.foreground,
      decoration: BoxDecoration(
        border: Border.all(color: AppColors.border),
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      sliver: SliverPadding(
        padding: const EdgeInsets.all(1),
        sliver: SliverList.builder(
          itemCount: itemCount,
          itemBuilder: (context, i) {
            const r = Radius.circular(AppRadius.card - 1);
            return ClipRRect(
              borderRadius: BorderRadius.vertical(
                top: i == 0 ? r : Radius.zero,
                bottom: i == itemCount - 1 ? r : Radius.zero,
              ),
              child: itemBuilder(context, i),
            );
          },
        ),
      ),
    );
  }
}

Color get _inOrderCardBg => AppColors.selectedTint;
Color get _inOrderRowBg => AppColors.inOrderRow;

String _price(SellProduct p) =>
    p.defaultSalePrice == null ? 'Chưa có giá' : money(p.defaultSalePrice!);

String _unit(SellProduct p) =>
    p.defaultSalePrice == null ? '' : 'một ${p.priceUnitName}';

/// Nhãn "✓ Trong đơn" cạnh tên sản phẩm.
class _InOrderTag extends StatelessWidget {
  const _InOrderTag({required this.tablet});
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.fromLTRB(
        tablet ? 8 : 6,
        tablet ? 2 : 1,
        tablet ? 7 : 6,
        tablet ? 2 : 1,
      ),
      decoration: BoxDecoration(
        color: AppColors.primarySoft,
        borderRadius: BorderRadius.circular(tablet ? 7 : 6),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          AppIcon(
            AppIcons.check,
            size: tablet ? 13 : 12,
            color: AppColors.primaryText,
          ),
          SizedBox(width: tablet ? 4 : 3),
          Text(
            'Trong đơn',
            style: AppText.s(
              tablet ? 12 : 11.5,
              w: AppText.semibold,
              c: AppColors.primaryText,
              lh: tablet ? 17.5 : 16.5,
            ),
          ),
        ],
      ),
    );
  }
}

/// Thẻ xương lúc đang tải trên tablet (H01).
class ProductCardSkeleton extends StatelessWidget {
  const ProductCardSkeleton({super.key});

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: const EdgeInsets.all(11),
      child: const Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Skeleton(width: 76, height: 76, radius: 12),
          SizedBox(width: 14),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              SizedBox(height: 8),
              Skeleton(width: 108.5, height: 16, radius: 6),
              SizedBox(height: 9),
              Skeleton(width: 134, height: 11, radius: 5.5),
              SizedBox(height: 9),
              Skeleton(width: 79.5, height: 16, radius: 6),
            ],
          ),
        ],
      ),
    );
  }
}

/// Dòng xương lúc đang tải trên điện thoại (H01).
class ProductRowSkeleton extends StatelessWidget {
  const ProductRowSkeleton({super.key, this.divider = true});
  final bool divider;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        border: divider
            ? Border(top: BorderSide(color: AppColors.divider))
            : null,
      ),
      padding: const EdgeInsets.fromLTRB(10, 10, 14, 10),
      child: const Row(
        children: [
          Skeleton(width: 56, height: 56, radius: 10),
          SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Skeleton(width: 84.5, height: 15, radius: 6),
                SizedBox(height: 8),
                Skeleton(width: 114, height: 11, radius: 5.5),
              ],
            ),
          ),
          Skeleton(width: 68, height: 15, radius: 6),
        ],
      ),
    );
  }
}
