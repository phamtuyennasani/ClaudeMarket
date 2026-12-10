import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../data/payment_method.dart';
import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/modals.dart';
import '../sell_api.dart';
import '../sell_data.dart';

enum SavedAction { viewOrder, newOrder }

/// A06 Đã lưu đơn: ngăn dưới trên điện thoại, hộp giữa 520 trên tablet.
/// Số liệu là đơn máy chủ trả về (`POST /sales`, hoặc đơn mới nhất của ca khi mở thẳng).
/// Đơn lưu lúc mất mạng ([SavedSale.isPending]) thì là số tính trên máy, chưa có mã đơn;
/// "Xem đơn" mở màn Chờ gửi.
Future<SavedAction?> showSavedOrder(BuildContext context, SavedSale sale) {
  return showAppModal<SavedAction>(
    context,
    title: sale.isPending ? 'Đã lưu đơn trên máy' : 'Đã lưu đơn',
    subtitle: sale.isPending
        ? 'Chờ gửi, lúc ${time(sale.createdAt)}'
        : '${sale.code}, lúc ${time(sale.createdAt)}',
    tabletWidth: 520,
    builder: (context) => _SavedBody(sale: sale),
    footer: (context) => ModalFooter(
      actions: [
        AppButton(
          label: sale.isPending ? 'Xem chờ gửi' : 'Xem đơn',
          variant: ButtonVariant.secondary,
          onPressed: () => Navigator.of(context).pop(SavedAction.viewOrder),
        ),
        AppButton(
          label: 'Đơn mới',
          icon: AppIcons.plus,
          onPressed: () => Navigator.of(context).pop(SavedAction.newOrder),
        ),
      ],
    ),
  );
}

class _SavedBody extends StatelessWidget {
  const _SavedBody({required this.sale});
  final SavedSale sale;

  @override
  Widget build(BuildContext context) {
    final lines = paymentResultLines(
      retail: sale.isRetail,
      status: sale.paymentStatus,
      debtAmount: sale.debtAmount,
      debtPayment: sale.debtPaymentAmount,
      change: sale.changeAmount,
      debtAfter: sale.debtAfter,
      debtAfterLabel: sale.justSaved
          ? 'Nợ của khách sau đơn'
          : 'Nợ hiện tại của khách',
    );
    return Column(
      children: [
        const SizedBox(height: 8),
        Container(
          width: 60,
          height: 60,
          decoration: BoxDecoration(
            color: AppColors.primarySoft,
            shape: BoxShape.circle,
          ),
          alignment: Alignment.center,
          child: AppIcon(
            AppIcons.check,
            size: 30,
            color: AppColors.primaryText,
          ),
        ),
        const SizedBox(height: 8),
        Text(
          money(sale.totalAmount),
          style: AppText.s(25, w: AppText.semibold, lh: 36.5),
        ),
        const SizedBox(height: 8),
        StatusTag(
          sale.paymentStatusLabel,
          tone: paymentTone(sale.paymentStatus),
        ),
        const SizedBox(height: 14),
        SummaryBox(
          lines: [
            SummaryLine('Khách', sale.customerName),
            SummaryLine(
              sale.method == SalePaymentMethod.transfer
                  ? 'Khách chuyển'
                  : 'Khách đưa',
              money(sale.cashGiven),
            ),
            for (final (label, value) in lines)
              SummaryLine(label, money(value)),
          ],
        ),
        const SizedBox(height: 12),
        if (sale.isPending)
          const Callout(
            'Mất mạng nên đơn đang lưu trên máy này, chưa có mã đơn. Có mạng app tự gửi lên máy chủ; máy chủ không nhận (lô đã hết, nợ đã đổi) thì đơn nằm ở mục Chờ gửi để sửa.',
            tone: CalloutTone.warn,
            icon: AppIcons.wifiOff,
          )
        else
          const Callout(
            'Đơn đã lưu thì không hủy. Bán nhầm thì sửa đơn trong ca, hoặc ghi khách trả hàng.',
          ),
      ],
    );
  }
}
