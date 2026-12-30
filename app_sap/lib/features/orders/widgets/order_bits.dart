import 'package:flutter/material.dart';

import '../../../core/layout.dart';
import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/load_states.dart';
import '../orders_api.dart';
import '../orders_data.dart';
import '../../../widgets/supplier_text.dart';
import '../../../widgets/unpriced.dart';

/// Nhãn trạng thái của đơn: "Trả đủ" / "Trả một phần" / "Ghi nợ", kèm "Có trả hàng". Đơn chưa
/// chốt giá thì thay "Trả đủ" bằng "Chưa chốt giá".
class OrderTags extends StatelessWidget {
  const OrderTags(
    this.sale, {
    super.key,
    this.returnFirst = false,
    this.gap = 5,
  });

  final Sale sale;

  /// Điện thoại đặt "Có trả hàng" trước nhãn thanh toán, tablet đặt sau.
  final bool returnFirst;
  final double gap;

  @override
  Widget build(BuildContext context) {
    final status = StatusTag(sale.paymentLabel, tone: sale.statusTone);
    final tags = <Widget>[
      if (sale.hasReturns && returnFirst)
        const StatusTag('Có trả hàng', tone: TagTone.teal),
      if (sale.unpriced) const UnpricedTag(),
      if (!sale.unpriced || sale.payment != SalePayment.paid) status,
      if (sale.hasReturns && !returnFirst)
        const StatusTag('Có trả hàng', tone: TagTone.teal),
    ];
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (var i = 0; i < tags.length; i++) ...[
          if (i > 0) SizedBox(width: gap),
          tags[i],
        ],
      ],
    );
  }
}

/// Tên sản phẩm (15, đậm), nhà cung cấp nếu có và dòng phụ (12.5, xám):
/// "Cà tím / Vườn rau Đà Lạt / Lô nhận 05/12".
class TwoLineText extends StatelessWidget {
  const TwoLineText(
    this.title,
    this.subtitle, {
    super.key,
    this.supplier,
    this.end = false,
    this.below,
  });

  final String title;
  final String subtitle;

  /// Nhà cung cấp hàng của dòng, hiện ngay dưới tên.
  final String? supplier;

  /// Căn phải (cột tiền bên phải ở B02 điện thoại).
  final bool end;

  /// Phần thêm dưới dòng phụ (nhãn "Đã sửa", lỗi nhập).
  final Widget? below;

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: end
          ? CrossAxisAlignment.end
          : CrossAxisAlignment.start,
      children: [
        Text(title, style: AppText.s(15, w: AppText.semibold, lh: 19.5)),
        SupplierText(supplier),
        Text(
          subtitle,
          style: AppText.s(12.5, c: AppColors.textSecondary, lh: 16.5),
        ),
        ?below,
      ],
    );
  }
}

/// Đơn không tồn tại (đường dẫn sai hoặc đơn của vựa khác).
class OrderNotFound extends StatelessWidget {
  const OrderNotFound({super.key, required this.onBack, this.message});

  final VoidCallback onBack;
  final String? message;

  @override
  Widget build(BuildContext context) {
    return EmptyState(
      icon: AppIcons.receipt,
      iconBg: AppColors.avatarBg,
      iconColor: AppColors.textLabel,
      title: 'Không tìm thấy đơn',
      message: message ?? 'Đơn này không có trong vựa, hoặc đường dẫn bị sai.',
      action: AppButton(
        label: 'Về đơn trong ca',
        variant: ButtonVariant.secondary,
        onPressed: onBack,
      ),
    );
  }
}

/// Chưa có chi tiết đơn: khung xương khi đang tải, khung lỗi khi tải hỏng.
class SaleLoadView extends StatelessWidget {
  const SaleLoadView({
    super.key,
    required this.error,
    required this.onRetry,
    required this.onBack,
    this.padded = true,
  });

  final Object? error;
  final VoidCallback onRetry;
  final VoidCallback onBack;

  /// Khung xương tự cuộn và có lề; bỏ khi đặt trong ngăn phải (đã cuộn, đã có lề).
  final bool padded;

  @override
  Widget build(BuildContext context) {
    final e = error;
    if (e == null) return DetailSkeleton(padded: padded);
    if (isNotFoundError(e)) {
      return OrderNotFound(onBack: onBack, message: errorText(e));
    }
    return LoadErrorView(error: e, onRetry: onRetry);
  }
}

/// Khung xương của chi tiết đơn: dòng khách, bảng dòng hàng, khối tổng.
class DetailSkeleton extends StatelessWidget {
  const DetailSkeleton({super.key, this.padded = true});

  /// Thêm lề như thân màn (bỏ khi nằm trong ngăn phải đã có lề).
  final bool padded;

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    Widget box(List<Widget> rows) => Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: AppColors.divider),
      ),
      padding: const EdgeInsets.fromLTRB(14, 14, 14, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (var i = 0; i < rows.length; i++) ...[
            if (i > 0) const SizedBox(height: 14),
            rows[i],
          ],
        ],
      ),
    );
    Widget line(double w) => Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Skeleton(width: w, height: 14, radius: 6),
              const SizedBox(height: 8),
              Skeleton(width: w * 0.7, height: 10, radius: 5),
            ],
          ),
        ),
        const Skeleton(width: 84, height: 14, radius: 6),
      ],
    );
    final content = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        box([line(150)]),
        SizedBox(height: tablet ? 14 : 12),
        box([line(120), line(100), line(130)]),
        SizedBox(height: tablet ? 14 : 12),
        box([
          const Row(
            children: [
              Skeleton(width: 90, height: 14, radius: 6),
              Spacer(),
              Skeleton(width: 110, height: 18, radius: 6),
            ],
          ),
          const Row(
            children: [
              Skeleton(width: 80, height: 12, radius: 6),
              Spacer(),
              Skeleton(width: 90, height: 12, radius: 6),
            ],
          ),
        ]),
      ],
    );
    if (!padded) return content;
    return SingleChildScrollView(
      padding: tablet
          ? const EdgeInsets.fromLTRB(20, 16, 20, 20)
          : const EdgeInsets.fromLTRB(16, 14, 16, 20),
      child: content,
    );
  }
}
