import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/theme.dart';
import '../../data/order_draft.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import 'sell_data.dart';
import 'widgets/customer_picker.dart';
import 'widgets/lot_picker_sheet.dart';
import 'widgets/order_panel.dart';
import 'widgets/payment_form.dart';
import 'widgets/sell_states.dart';

/// A02 Đơn đang tạo (chỉ điện thoại): khách, các dòng (bấm để sửa, nút xóa),
/// "Thêm sản phẩm", tổng tiền và nút "Thanh toán". Trên tablet đường dẫn này chuyển về `/ban-hang`.
class OrderReviewScreen extends ConsumerWidget {
  const OrderReviewScreen({super.key, this.offline = false});

  final bool offline;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final draft = ref.watch(orderDraftProvider);
    final stallName = ref.watch(sessionProvider.select((s) => s.stallName));
    final nextOrderNo = ref.watch(
      sessionProvider.select((s) => s.shift?.nextOrderNo),
    );
    return AppPage(
      tab: NavTab.sell,
      title: 'Đơn đang tạo',
      subtitle: sellSubtitle(stallName: stallName, nextOrderNo: nextOrderNo),
      onBack: () => goBack(context, '/ban-hang'),
      tabletShowsBack: true,
      background: Colors.white,
      body: Column(
        children: [
          if (offline) const OfflineBanner(message: kOfflineSaveMessage),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 14, 16, 20),
              children: [
                CustomerSelectTile(
                  customer: draft.customer,
                  large: true,
                  onTap: () => showCustomerPicker(context),
                ),
                const SizedBox(height: 12),
                _LinesCard(draft: draft),
                const SizedBox(height: 12),
                _AddProductButton(onTap: () => goBack(context, '/ban-hang')),
              ],
            ),
          ),
        ],
      ),
      phoneBottom: _TotalBar(
        total: draft.total,
        onPay: draft.isEmpty
            ? null
            : () => openPayment(context, offline: offline),
      ),
    );
  }
}

class _LinesCard extends ConsumerWidget {
  const _LinesCard({required this.draft});
  final OrderDraft draft;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return Container(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 11, 14, 13),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    'Đơn đang tạo',
                    style: AppText.s(16.5, w: AppText.semibold, lh: 24),
                  ),
                ),
                Text(
                  '${draft.lineCount} dòng',
                  style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
                ),
              ],
            ),
          ),
          if (draft.isEmpty)
            Container(
              decoration: const BoxDecoration(
                border: Border(top: BorderSide(color: AppColors.divider)),
              ),
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 18),
              child: Text(
                'Đơn đang trống. Bấm "Thêm sản phẩm" để chọn hàng.',
                style: AppText.s(14, c: AppColors.textSecondary, lh: 20.5),
              ),
            ),
          for (var i = 0; i < draft.lines.length; i++)
            OrderLineRow(
              line: draft.lines[i],
              padding: const EdgeInsets.fromLTRB(14, 14.5, 4, 14.5),
              deleteSize: 42,
              thumbSize: 42,
              onTap: () => showLotPicker(
                context,
                productId: draft.lines[i].productId,
                productName: draft.lines[i].productName,
                editIndex: i,
              ),
              onDelete: () =>
                  ref.read(orderDraftProvider.notifier).removeLine(i),
            ),
        ],
      ),
    );
  }
}

/// Nút "+ Thêm sản phẩm" nền xanh nhạt.
class _AddProductButton extends StatelessWidget {
  const _AddProductButton({required this.onTap});
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 48,
      child: Material(
        color: AppColors.primarySoft,
        borderRadius: BorderRadius.circular(AppRadius.lg),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const AppIcon(
                AppIcons.plus,
                size: 20,
                color: AppColors.primaryText,
              ),
              const SizedBox(width: 8),
              Text(
                'Thêm sản phẩm',
                style: AppText.s(
                  15.5,
                  w: AppText.semibold,
                  c: AppColors.primaryText,
                  lh: 22.5,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Thanh dưới: "Tổng tiền 1.515.000đ" và nút "Thanh toán".
class _TotalBar extends StatelessWidget {
  const _TotalBar({required this.total, this.onPay});
  final int total;
  final VoidCallback? onPay;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        color: Colors.white,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 11.5, 16, 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      'Tổng tiền',
                      style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
                    ),
                  ),
                  Text(
                    money(total),
                    style: AppText.s(23, w: AppText.semibold, lh: 33.5),
                  ),
                ],
              ),
              const SizedBox(height: 10.5),
              PayButton(label: 'Thanh toán', height: 54, onPressed: onPay),
            ],
          ),
        ),
      ),
    );
  }
}
