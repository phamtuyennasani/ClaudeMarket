import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/theme.dart';
import '../../../data/payment_method.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/display.dart';
import '../customers_api.dart';

/// [d] có phải hôm nay không. [serverTime] là giờ máy chủ lúc gọi `GET /me` gần nhất
/// (`Session.serverTime`, màn lấy bằng `ref.watch`); chưa có thì theo giờ của máy.
bool isToday(DateTime d, DateTime? serverTime) {
  final today = serverTime ?? DateTime.now();
  return d.year == today.year && d.month == today.month && d.day == today.day;
}

/// "Hôm nay" hoặc "04/12".
String dayLabel(DateTime d, DateTime? serverTime) =>
    isToday(d, serverTime) ? 'Hôm nay' : dayMonth(d);

/// "Hôm nay 13:42" hoặc "07/12 20:35".
String dayTimeLabel(DateTime d, DateTime? serverTime) =>
    '${dayLabel(d, serverTime)} ${time(d)}';

/// Cột "Chứng từ" của một dòng sổ nợ: "DB-A1-071226-002, trả một phần",
/// "TN-A1-081226-001, Nguyễn Văn Hùng thu tiền mặt",
/// "Trần Thị Mai đảo lần thu TN-A1-071226-002 ngày 07/12, ghi nhầm khách".
String ledgerDocument(LedgerEntry e) {
  final sale = e.sale;
  final c = e.collection;
  final who = c?.collectedBy ?? e.user ?? 'Vựa';
  final String base;
  switch (e.kind) {
    case LedgerKind.sale:
      base = sale == null
          ? 'Đơn ghi nợ'
          : sale.statusLabel.isEmpty
          ? sale.code
          : '${sale.code}, ${_lowerFirst(sale.statusLabel)}';
    case LedgerKind.saleReturn:
      base = sale == null
          ? 'Khách trả hàng, trừ nợ'
          : '${sale.code}, trả hàng trừ nợ';
    case LedgerKind.collection:
      final how = c?.method == SalePaymentMethod.transfer
          ? 'chuyển khoản'
          : 'tiền mặt';
      final what = sale == null
          ? '${c?.byWholesaler ?? false ? _wholesaler(who) : who} thu $how'
          : '$who thu tiền dư đơn ${sale.code}';
      base = c?.code == null ? what : '${c!.code}, $what';
    case LedgerKind.reversal:
      final code = c?.code == null ? '' : ' ${c!.code}';
      final when = c == null ? '' : ' ${_collectedWhen(c.createdAt, e.at)}';
      base = '${e.user ?? 'Vựa'} đảo lần thu$code$when';
    case LedgerKind.opening:
      base = 'Nợ cũ ghi khi mở sổ';
    case LedgerKind.adjustment:
      base = '${_wholesaler(e.user)} ${e.amount < 0 ? 'giảm nợ' : 'tăng nợ'}';
    case LedgerKind.other:
      base = e.label;
  }
  final note =
      e.note ?? (e.kind == LedgerKind.reversal ? c?.reversalReason : null);
  final text = note == null ? base : '$base, $note';
  // Ghi trên máy lúc mất mạng rồi gửi bù: thêm giờ bấm lưu.
  final offline = e.offlineAt;
  return offline == null
      ? text
      : '$text, ${e.kind == LedgerKind.collection ? 'thu' : 'bán'} lúc mất mạng ${offlineStamp(offline, e.at)}';
}

/// "Cô Sáu (thương lái)"; tài khoản đặt tên là "Thương lái" thì không lặp lại.
String _wholesaler(String? name) =>
    name == null || name.toLowerCase() == 'thương lái'
    ? 'Thương lái'
    : '$name (thương lái)';

/// "lúc 11:05" nếu thu cùng ngày với lúc đảo, không thì "ngày 06/12".
String _collectedWhen(DateTime collectedAt, DateTime reversedAt) =>
    collectedAt.year == reversedAt.year &&
        collectedAt.month == reversedAt.month &&
        collectedAt.day == reversedAt.day
    ? 'lúc ${time(collectedAt)}'
    : 'ngày ${dayMonth(collectedAt)}';

String _lowerFirst(String s) =>
    s.isEmpty ? s : '${s[0].toLowerCase()}${s.substring(1)}';

/// Bóng của hộp thoại giữa màn trong Figma: 0 24 32 rgba(16,41,31,.32).
Color get kDialogShadow => AppColors.shadowStrong;

/// Bo góc hộp thoại xác nhận trên điện thoại (E04): 20.
const kPhoneDialogRadius = 20.0;

enum CompactTone {
  /// Nền xanh, chữ trắng ("Thêm khách sỉ", "Thu nợ" ở đầu trang tablet).
  primary,

  /// Nền trắng viền #CBD6D0 ("Sổ nợ", "Sửa", "Quay lại").
  outline,

  /// Nền xanh nhạt #E6F4EC, chữ xanh đậm ("Thu nợ" trong bảng).
  soft,

  /// Nền trắng viền đỏ nhạt, chữ đỏ ("Đảo").
  dangerOutline,
}

/// Nút gọn bo 10, chữ 14 (nút trong bảng và ở đầu trang tablet).
/// Bản cục bộ: [AppButton] chung bo 12 và chưa có kiểu nền xanh nhạt.
class CompactButton extends StatelessWidget {
  const CompactButton({
    super.key,
    required this.label,
    this.onPressed,
    this.tone = CompactTone.outline,
    this.icon,
    this.height = 40,
  });

  final String label;
  final VoidCallback? onPressed;
  final CompactTone tone;
  final AppIcons? icon;
  final double height;

  @override
  Widget build(BuildContext context) {
    final (bg, fg, border, weight) = switch (tone) {
      CompactTone.primary => (
        AppColors.primary,
        Colors.white,
        null,
        AppText.semibold,
      ),
      CompactTone.outline => (
        AppColors.surface,
        AppColors.text,
        AppColors.borderStrong,
        AppText.medium,
      ),
      CompactTone.soft => (
        AppColors.primarySoft,
        AppColors.primaryText,
        null,
        AppText.semibold,
      ),
      CompactTone.dangerOutline => (
        AppColors.surface,
        AppColors.danger,
        AppColors.dangerBorder,
        AppText.medium,
      ),
    };
    return Opacity(
      opacity: onPressed == null ? 0.45 : 1,
      child: SizedBox(
        height: height,
        child: Material(
          color: bg,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(AppRadius.md),
            side: border == null ? BorderSide.none : BorderSide(color: border),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onPressed,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 14),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (icon != null) ...[
                    AppIcon(icon!, size: 18, color: fg),
                    const SizedBox(width: 8),
                  ],
                  Text(
                    label,
                    style: AppText.s(14, w: weight, c: fg, lh: 20.5),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Một ô số liệu trong dải ô trắng ngăn bằng vạch 1px ("Ghi nợ trong ca này").
class StatCell extends StatelessWidget {
  const StatCell({
    super.key,
    required this.label,
    required this.value,
    this.caption,
    this.tablet = false,
  });

  final String label;
  final String value;
  final String? caption;

  /// Tablet: nhãn 13, số 22; điện thoại: nhãn 12.5, số 17.
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return Container(
      color: AppColors.surface,
      padding: tablet
          ? const EdgeInsets.fromLTRB(18, 13.5, 18, 13)
          : const EdgeInsets.fromLTRB(14, 10.5, 14, 11),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: tablet
                ? AppText.s(13, c: AppColors.textSecondary, lh: 19)
                : AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
          ),
          Text(
            value,
            maxLines: 1,
            style: tablet
                ? AppText.s(22, w: AppText.semibold, lh: 29.5)
                : AppText.s(17, w: AppText.semibold, lh: 23),
          ),
          if (caption != null)
            Text(
              caption!,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: tablet
                  ? AppText.s(12.5, c: AppColors.textSecondary, lh: 18)
                  : AppText.s(12, c: AppColors.textSecondary, lh: 17.5),
            ),
        ],
      ),
    );
  }
}

/// Dải ô số liệu: nền #E6ECE8 lộ ra thành vạch 1px giữa các ô, viền ngoài bo 14.
class StatStrip extends StatelessWidget {
  const StatStrip({super.key, required this.cells});
  final List<Widget> cells;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.segmentBg,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      foregroundDecoration: cardBorder(),
      clipBehavior: Clip.antiAlias,
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (var i = 0; i < cells.length; i++) ...[
              if (i > 0) const SizedBox(width: 1),
              Expanded(child: cells[i]),
            ],
          ],
        ),
      ),
    );
  }
}

/// Trạng thái trống theo khung I06 (ô tròn 68/72, tiêu đề 18/19).
/// Bản cục bộ vì [EmptyState] chung cố định cỡ 64 và chữ 17.
class CustomerEmptyState extends StatelessWidget {
  const CustomerEmptyState({
    super.key,
    required this.icon,
    required this.title,
    this.message,
    this.action,
    this.tablet = false,
  });

  final AppIcons icon;
  final String title;
  final String? message;
  final Widget? action;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final circle = tablet ? 72.0 : 68.0;
    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(24),
        child: ConstrainedBox(
          constraints: BoxConstraints(maxWidth: tablet ? 401 : 263),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: circle,
                height: circle,
                decoration: BoxDecoration(
                  color: AppColors.avatarBg,
                  shape: BoxShape.circle,
                ),
                alignment: Alignment.center,
                child: AppIcon(
                  icon,
                  size: tablet ? 32 : 30,
                  color: AppColors.textLabel,
                ),
              ),
              const SizedBox(height: 16),
              Text(
                title,
                textAlign: TextAlign.center,
                style: tablet
                    ? AppText.s(19, w: AppText.semibold, lh: 27.5)
                    : AppText.s(18, w: AppText.semibold, lh: 23.5),
              ),
              if (message != null) ...[
                const SizedBox(height: 7.5),
                Text(
                  message!,
                  textAlign: TextAlign.center,
                  style: tablet
                      ? AppText.s(15, c: AppColors.textSecondary, lh: 22.5)
                      : AppText.s(14.5, c: AppColors.textSecondary, lh: 22),
                ),
              ],
              if (action != null) ...[const SizedBox(height: 18), action!],
            ],
          ),
        ),
      ),
    );
  }
}

/// Nhãn loại dòng sổ nợ: Đơn ghi nợ cam, Thu nợ xanh, Đảo thu nợ tím, Trả hàng xanh ngọc,
/// Điều chỉnh nợ xanh dương, Nợ ban đầu xám.
class LedgerTag extends StatelessWidget {
  const LedgerTag(this.entry, {super.key});
  final LedgerEntry entry;

  static TagTone toneOf(LedgerKind kind) => switch (kind) {
    LedgerKind.sale => TagTone.orange,
    LedgerKind.collection => TagTone.success,
    LedgerKind.reversal => TagTone.purple,
    LedgerKind.saleReturn => TagTone.teal,
    LedgerKind.adjustment => TagTone.blue,
    LedgerKind.opening || LedgerKind.other => TagTone.neutral,
  };

  @override
  Widget build(BuildContext context) =>
      StatusTag(entry.tagLabel, tone: toneOf(entry.kind));
}

/// "+515.000đ" (tăng nợ) hoặc "−2.500.000đ" (giảm nợ, dấu trừ U+2212 như Figma).
String signedMoney(int amount) =>
    amount >= 0 ? '+${money(amount)}' : '−${money(-amount)}';

/// Màu số phát sinh: tăng nợ đỏ, giảm nợ xanh.
Color amountColor(int amount) =>
    amount >= 0 ? AppColors.danger : AppColors.primaryText;
