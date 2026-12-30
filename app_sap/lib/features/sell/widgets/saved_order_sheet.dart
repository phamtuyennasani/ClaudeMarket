import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/format.dart';
import '../../../core/theme.dart';
import '../../../data/payment_method.dart';
import '../../../data/session.dart';
import '../../../data/transfer_qr.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/modals.dart';
import '../../../widgets/payment_proofs.dart';
import '../../../widgets/transfer_qr.dart';
import '../../../widgets/unpriced.dart';
import '../sell_api.dart';
import '../sell_data.dart';

enum SavedAction { viewOrder, newOrder }

/// A06 Đã lưu đơn: ngăn dưới trên điện thoại, hộp giữa 520 trên tablet.
/// Số liệu là đơn máy chủ trả về (`POST /sales`, hoặc đơn mới nhất của ca khi mở thẳng).
/// Đơn lưu lúc mất mạng ([SavedSale.isPending]) thì là số tính trên máy, chưa có mã đơn;
/// "Xem đơn" mở màn Chờ gửi.
///
/// Khách trả bằng chuyển khoản thì hộp hiện mã QR có mã đơn thật làm nội dung và chờ tiền về
/// (máy chủ nhận webhook SePay), về đủ thì đổi sang "Đã nhận chuyển khoản".
///
/// Đơn vừa lưu mà khách có trả tiền thì thêm được ảnh chứng minh thanh toán ngay trong hộp;
/// thêm sau thì vào chi tiết đơn.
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

class _SavedBody extends ConsumerWidget {
  const _SavedBody({required this.sale});
  final SavedSale sale;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final transfer = sale.method == SalePaymentMethod.transfer;
    final waitTransfer =
        transfer &&
        !sale.isPending &&
        sale.cashGiven > 0 &&
        ref.watch(sessionProvider.select((s) => s.bank != null));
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
    final summary = SummaryBox(
      lines: [
        if (waitTransfer) SummaryLine('Tổng tiền đơn', money(sale.totalAmount)),
        SummaryLine('Khách', sale.customerName),
        SummaryLine(
          transfer ? 'Khách chuyển' : 'Khách đưa',
          money(sale.cashGiven),
        ),
        for (final (label, value) in lines) SummaryLine(label, money(value)),
      ],
    );
    // Mở lại hộp của đơn cũ thì không biết đơn đã có ảnh nào: xem và thêm ở chi tiết đơn.
    final proofs = sale.justSaved && !sale.isPending && sale.cashGiven > 0
        ? PaymentProofsBlock(target: TransferTarget.sale(sale.id))
        : null;
    if (waitTransfer) {
      final target = TransferTarget.sale(sale.id);
      final received = ref.watch(
        transferWatchProvider(target).select((s) => s?.done ?? false),
      );
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          TransferWaitPanel(
            target: target,
            code: sale.code,
            amount: sale.cashGiven,
          ),
          const SizedBox(height: 14),
          summary,
          const SizedBox(height: 12),
          if (proofs != null) ...[proofs, const SizedBox(height: 12)],
          received
              ? const Callout(
                  'Đơn đã lưu thì không hủy. Bán nhầm thì sửa đơn trong ca, hoặc ghi khách trả hàng.',
                )
              : const Callout(
                  'Đóng hộp này lúc nào cũng được: tiền về sau thì app vẫn báo, xem lại ở chi tiết đơn.',
                ),
        ],
      );
    }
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
        // Đơn chưa chốt giá thì chưa thể gọi là "Trả đủ".
        if (sale.unpricedCount == 0 || sale.paymentStatus != 'paid')
          StatusTag(
            sale.paymentStatusLabel,
            tone: paymentTone(sale.paymentStatus),
          )
        else
          const UnpricedTag(),
        const SizedBox(height: 14),
        summary,
        const SizedBox(height: 12),
        if (sale.unpricedCount > 0) ...[
          UnpricedNote(count: sale.unpricedCount),
          const SizedBox(height: 12),
        ],
        if (proofs != null) ...[proofs, const SizedBox(height: 12)],
        if (sale.isPending) ...[
          Callout(
            transfer && sale.cashGiven > 0
                ? 'Mất mạng nên đơn đang lưu trên máy này, chưa có mã đơn để làm mã QR. Có mạng app tự gửi lên máy chủ, rồi mở chi tiết đơn, bấm Hiện mã QR cho khách quét.'
                : 'Mất mạng nên đơn đang lưu trên máy này, chưa có mã đơn. Có mạng app tự gửi lên máy chủ; máy chủ không nhận (lô đã hết, nợ đã đổi) thì đơn nằm ở mục Chờ gửi để sửa.',
            key: const Key('saved-pending'),
            tone: CalloutTone.warn,
            icon: AppIcons.wifiOff,
          ),
          if (sale.cashGiven > 0) ...[
            const SizedBox(height: 8),
            Text(
              'Ảnh chứng minh thanh toán: thêm ở chi tiết đơn sau khi đơn gửi xong.',
              key: const Key('saved-pending-proof'),
              style: AppText.s(13, c: AppColors.textSecondary, lh: 18.5),
            ),
          ],
        ] else
          const Callout(
            'Đơn đã lưu thì không hủy. Bán nhầm thì sửa đơn trong ca, hoặc ghi khách trả hàng.',
          ),
      ],
    );
  }
}
