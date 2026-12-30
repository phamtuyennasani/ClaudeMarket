import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/theme.dart';
import '../../../data/order_draft.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/customer_avatar.dart';
import '../../../widgets/display.dart';
import '../../../widgets/product_photo.dart';
import '../../../widgets/supplier_text.dart';
import '../../../widgets/unpriced.dart';
import '../sell_data.dart';

/// Ô khách của đơn đang tạo: [ÚM] Quán cơm Út Mười / Khách sỉ, đang nợ ... [›].
/// [large] là bản ở màn "Đơn đang tạo" của điện thoại (cao 64, viền nhạt).
class CustomerSelectTile extends StatelessWidget {
  const CustomerSelectTile({
    super.key,
    required this.customer,
    this.onTap,
    this.large = false,
  });

  final DraftCustomer customer;
  final VoidCallback? onTap;
  final bool large;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      onTap: onTap,
      radius: large ? AppRadius.card : AppRadius.lg,
      borderColor: large ? AppColors.border : AppColors.borderStrong,
      padding: EdgeInsets.symmetric(horizontal: large ? 14 : 12),
      child: SizedBox(
        height: large ? 64 : 52,
        child: Row(
          children: [
            CustomerAvatar(
              initials: customerInitials(customer),
              url: customer.imageUrl,
              size: large ? 38 : 32,
            ),
            SizedBox(width: large ? 12 : 10),
            Expanded(
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    customer.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(
                      15,
                      w: AppText.semibold,
                      lh: large ? 19.5 : 19,
                    ),
                  ),
                  Text(
                    customerCaption(customer),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.s(
                      12.5,
                      c: AppColors.textSecondary,
                      lh: large ? 16.5 : 15.5,
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            AppIcon(AppIcons.right, size: 18, color: AppColors.textSecondary),
          ],
        ),
      ),
    );
  }
}

/// Một dòng của đơn đang tạo: tên, nhà cung cấp, "Lô nhận 05/12, 2 thùng × 340.000đ", thành tiền, nút xóa.
class OrderLineRow extends StatelessWidget {
  const OrderLineRow({
    super.key,
    required this.line,
    this.onTap,
    this.onDelete,
    this.padding = const EdgeInsets.fromLTRB(16, 13.5, 16, 13.5),
    this.deleteSize = 40,
    this.thumbSize = 44,
  });

  final DraftLine line;
  final VoidCallback? onTap;
  final VoidCallback? onDelete;
  final EdgeInsets padding;
  final double deleteSize;

  /// Ảnh sản phẩm đầu dòng: 44 ở cột đơn của tablet, 42 ở màn Đơn đang tạo của điện thoại.
  final double thumbSize;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.surface,
      child: InkWell(
        onTap: onTap,
        child: Container(
          decoration: BoxDecoration(
            border: Border(top: BorderSide(color: AppColors.divider)),
          ),
          padding: padding,
          child: Row(
            children: [
              ProductThumb(
                name: line.productName,
                url: line.imageUrl,
                size: thumbSize,
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      line.productName,
                      style: AppText.s(15, w: AppText.semibold, lh: 19.5),
                    ),
                    SupplierText(line.supplierName),
                    Text(
                      lineCaption(line),
                      style: AppText.s(
                        12.5,
                        c: AppColors.textSecondary,
                        lh: 16.5,
                      ),
                    ),
                    if (line.unpriced)
                      const Padding(
                        padding: EdgeInsets.only(top: 4),
                        child: UnpricedTag(fontSize: 12),
                      ),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              Text(
                money(line.total),
                style: AppText.s(15, w: AppText.semibold, lh: 22),
              ),
              const SizedBox(width: 6),
              IconSquareButton(
                icon: AppIcons.trash,
                size: deleteSize,
                iconSize: 18,
                bordered: false,
                color: AppColors.textSecondary,
                tooltip: 'Xóa dòng',
                onPressed: onDelete,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Nút "Thanh toán": đơn trống thì là khối xám (A02 đơn trống), không mờ như nút tắt thường.
class PayButton extends StatelessWidget {
  const PayButton({
    super.key,
    required this.label,
    this.onPressed,
    this.height = 56,
  });

  final String label;
  final VoidCallback? onPressed;
  final double height;

  @override
  Widget build(BuildContext context) {
    if (onPressed != null) {
      return AppButton(
        label: label,
        onPressed: onPressed,
        height: height,
        expand: true,
      );
    }
    return Container(
      height: height,
      decoration: BoxDecoration(
        color: AppColors.segmentBg,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      alignment: Alignment.center,
      child: Text(
        label,
        style: AppText.s(
          16.5,
          w: AppText.semibold,
          c: AppColors.textMuted,
          lh: 24,
        ),
      ),
    );
  }
}

/// Cột phải "Đơn đang tạo" trên tablet (rộng 374). Chỉ hiện [draft]; bấm dòng hay nút xóa
/// thì báo về qua [onLineTap], [onLineDelete] (số thứ tự dòng).
class OrderPanel extends StatelessWidget {
  const OrderPanel({
    super.key,
    required this.draft,
    this.onCustomerTap,
    this.onLineTap,
    this.onLineDelete,
    this.onPay,
    this.loading = false,
  });

  final OrderDraft draft;
  final VoidCallback? onCustomerTap;
  final ValueChanged<int>? onLineTap;
  final ValueChanged<int>? onLineDelete;
  final VoidCallback? onPay;
  final bool loading;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 11),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    'Đơn đang tạo',
                    style: AppText.s(16.5, w: AppText.semibold, lh: 24),
                  ),
                ),
                if (!loading)
                  Text(
                    '${draft.lineCount} dòng',
                    style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
                  ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: loading
                ? const Skeleton(height: 52, radius: AppRadius.lg)
                : CustomerSelectTile(
                    customer: draft.customer,
                    onTap: onCustomerTap,
                  ),
          ),
          const SizedBox(height: 12),
          Expanded(child: loading ? const _LinesSkeleton() : _lines()),
          Container(
            decoration: BoxDecoration(
              border: Border(top: BorderSide(color: AppColors.border)),
            ),
            padding: const EdgeInsets.fromLTRB(16, 13, 16, 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                SizedBox(
                  height: 35,
                  child: loading
                      ? const Center(child: Skeleton(height: 22, radius: 8))
                      : Row(
                          children: [
                            Expanded(
                              child: Text(
                                'Tổng tiền',
                                style: AppText.s(
                                  15,
                                  c: AppColors.textSecondary,
                                  lh: 22,
                                ),
                              ),
                            ),
                            Text(
                              money(draft.total),
                              style: AppText.s(24, w: AppText.semibold, lh: 35),
                            ),
                          ],
                        ),
                ),
                const SizedBox(height: 13),
                PayButton(
                  label: loading || draft.isEmpty
                      ? 'Thanh toán'
                      : 'Thanh toán ${money(draft.total)}',
                  onPressed: loading || draft.isEmpty ? null : onPay,
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _lines() {
    if (draft.isEmpty) return const OrderEmptyHint();
    return ListView.builder(
      padding: EdgeInsets.zero,
      itemCount: draft.lines.length,
      itemBuilder: (context, i) => OrderLineRow(
        line: draft.lines[i],
        onTap: onLineTap == null ? null : () => onLineTap!(i),
        onDelete: onLineDelete == null ? null : () => onLineDelete!(i),
      ),
    );
  }
}

/// "Đơn đang trống / Bấm sản phẩm bên trái để thêm vào đơn."
class OrderEmptyHint extends StatelessWidget {
  const OrderEmptyHint({
    super.key,
    this.message = 'Bấm sản phẩm bên trái để thêm vào đơn.',
  });
  final String message;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 56,
              height: 56,
              decoration: BoxDecoration(
                color: AppColors.avatarBg,
                shape: BoxShape.circle,
              ),
              alignment: Alignment.center,
              child: AppIcon(
                AppIcons.receipt,
                size: 24,
                color: AppColors.textLabel,
              ),
            ),
            const SizedBox(height: 7.5),
            Text(
              'Đơn đang trống',
              style: AppText.s(15, w: AppText.semibold, lh: 22),
            ),
            const SizedBox(height: 7.5),
            Text(
              message,
              textAlign: TextAlign.center,
              style: AppText.s(13.5, c: AppColors.textSecondary, lh: 19.5),
            ),
          ],
        ),
      ),
    );
  }
}

class _LinesSkeleton extends StatelessWidget {
  const _LinesSkeleton();

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 6, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (final (a, b) in const [
            (232.0, 156.0),
            (184.0, 108.0),
            (208.0, 132.0),
          ]) ...[
            Skeleton(width: a, height: 12, radius: 6),
            const SizedBox(height: 10),
            Skeleton(width: b, height: 9, radius: 4.5),
            const SizedBox(height: 24),
          ],
        ],
      ),
    );
  }
}
