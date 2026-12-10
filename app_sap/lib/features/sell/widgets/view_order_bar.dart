import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/theme.dart';
import '../../../data/order_draft.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/display.dart';

/// Thanh "Xem đơn" trên thanh điều hướng điện thoại (A02):
/// [3] Xem đơn / Quán cơm Út Mười ........ 1.515.000đ ›
/// Đơn trống thì là khối xám "Đơn đang trống, bấm sản phẩm để thêm".
class ViewOrderBar extends StatelessWidget {
  const ViewOrderBar({
    super.key,
    required this.draft,
    this.onTap,
    this.loading = false,
    this.emptyText = 'Đơn đang trống, bấm sản phẩm để thêm',
  });

  final OrderDraft draft;
  final VoidCallback? onTap;
  final bool loading;
  final String emptyText;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      child: SizedBox(height: 56, child: _content()),
    );
  }

  Widget _content() {
    if (loading) return const Skeleton(height: 56, radius: AppRadius.card);
    if (draft.isEmpty) {
      return Container(
        decoration: BoxDecoration(
          color: AppColors.segmentBg,
          borderRadius: BorderRadius.circular(AppRadius.card),
        ),
        alignment: Alignment.center,
        padding: const EdgeInsets.symmetric(horizontal: 16),
        child: Text(
          emptyText,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: AppText.s(14.5, c: AppColors.textSecondary, lh: 21),
        ),
      );
    }
    return Material(
      color: AppColors.primary,
      borderRadius: BorderRadius.circular(AppRadius.card),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.only(left: 16, right: 14),
          child: Row(
            children: [
              Container(
                width: 26,
                height: 26,
                decoration: const BoxDecoration(
                  color: Colors.white,
                  shape: BoxShape.circle,
                ),
                alignment: Alignment.center,
                child: Text(
                  '${draft.lineCount}',
                  // Vòng trắng trên thanh xanh ở cả hai giao diện nên chữ giữ xanh đậm của bản sáng.
                  style: AppText.s(
                    13,
                    w: AppText.bold,
                    c: AppPalette.light.primaryText,
                    lh: 19,
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Xem đơn',
                      style: AppText.s(
                        15,
                        w: AppText.semibold,
                        c: Colors.white,
                        lh: 19,
                      ),
                    ),
                    Text(
                      draft.customer.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.s(
                        12.5,
                        c: AppColors.onPrimaryMuted,
                        lh: 15.5,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Text(
                money(draft.total),
                style: AppText.s(
                  17,
                  w: AppText.semibold,
                  c: Colors.white,
                  lh: 24.5,
                ),
              ),
              const SizedBox(width: 12),
              const AppIcon(AppIcons.right, size: 18, color: Colors.white),
            ],
          ),
        ),
      ),
    );
  }
}
