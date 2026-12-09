import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/theme.dart';
import '../../../widgets/display.dart';
import '../sell_api.dart';

/// Thẻ sản phẩm còn hàng ở lưới Bán hàng (A02).
/// Điện thoại 174 × 98,5, tablet 212 × 110. Có dòng trong đơn thì viền xanh và nhãn "Trong đơn".
class ProductCard extends StatelessWidget {
  const ProductCard({
    super.key,
    required this.product,
    required this.inOrder,
    required this.onTap,
    this.tablet = false,
  });

  final SellProduct product;
  final bool inOrder;
  final VoidCallback onTap;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final p = product;
    final nameSize = tablet ? 17.0 : 16.0;
    final nameLh = tablet ? 24.5 : 23.0;
    return AppCard(
      selected: inOrder,
      onTap: onTap,
      padding: tablet
          ? const EdgeInsets.fromLTRB(16, 12, 14, 10)
          : const EdgeInsets.fromLTRB(14, 10, 12, 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            height: tablet ? 26 : 24.5,
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Expanded(
                  child: Text(
                    p.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(nameSize, w: AppText.semibold, lh: nameLh),
                  ),
                ),
                if (inOrder) ...[
                  const SizedBox(width: 6),
                  Align(
                    alignment: Alignment.topRight,
                    child: StatusTag('Trong đơn', fontSize: tablet ? 12 : 11.5),
                  ),
                ],
              ],
            ),
          ),
          SizedBox(height: tablet ? 6 : 4),
          Text(
            p.caption,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(
              tablet ? 13 : 12.5,
              c: AppColors.textSecondary,
              lh: tablet ? 19 : 18,
            ),
          ),
          SizedBox(height: tablet ? 6 : 4.5),
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Text(
                p.defaultSalePrice == null
                    ? 'Chưa có giá'
                    : money(p.defaultSalePrice!),
                style: AppText.s(
                  nameSize,
                  w: AppText.semibold,
                  c: AppColors.primaryText,
                  lh: nameLh,
                ),
              ),
              const SizedBox(width: 3),
              Flexible(
                child: Text(
                  p.defaultSalePrice == null ? '' : 'một ${p.priceUnitName}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.s(
                    tablet ? 12.5 : 12,
                    c: AppColors.textSecondary,
                    lh: tablet ? 18 : 17.5,
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

/// Thẻ xương lúc đang tải (H01).
class ProductCardSkeleton extends StatelessWidget {
  const ProductCardSkeleton({super.key, this.tablet = false});
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: EdgeInsets.fromLTRB(tablet ? 16 : 14, 12, 14, 12),
      child: const Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Skeleton(width: 92, height: 16, radius: 6),
          SizedBox(height: 9),
          Skeleton(width: 72, height: 11, radius: 5.5),
          SizedBox(height: 20),
          Skeleton(width: 63.5, height: 16, radius: 6),
        ],
      ),
    );
  }
}
