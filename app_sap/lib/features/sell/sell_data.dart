import 'package:flutter/material.dart';

import '../../core/format.dart';
import '../../data/order_draft.dart';
import '../../data/session.dart';
import '../../widgets/display.dart';
import 'sell_api.dart';

/// Màu nền dải "Mất kết nối mạng" (Figma A07: #8F1D14). Chưa có trong AppColors.
const kOfflineBannerBg = Color(0xFF8F1D14);

/// Viền nút "Thử lại" trên dải mất mạng: trắng 60%.
const kOfflineButtonBorder = Color(0x99FFFFFF);

/// Chế độ xem mẫu riêng của nhóm Bán hàng (ngoài [DemoState] chung).
const kDemoEmptyStock = 'empty-stock';

/// Từ khóa mẫu ở khung I02 "Tìm sản phẩm, không có kết quả".
const kDemoNoResultQuery = 'dua leo';

/// Dòng phụ đầu trang: "Sạp A1, đơn thứ 7 của ca".
String sellSubtitle() {
  final s = AppSession.instance;
  final next = s.shift?.nextOrderNo;
  return next == null ? s.stallName : '${s.stallName}, đơn thứ $next của ca';
}

/// "Lô nhận 05/12, 2 thùng × 340.000đ"; bịch sửa hệ số thì kèm "(12 kg)".
String lineCaption(DraftLine l) {
  final factor = l.factorChanged ? ' (${qty(l.factor)} ${l.baseUnit})' : '';
  return 'Lô nhận ${dayMonth(l.lotReceivedAt)}, ${qty(l.quantity)} ${l.unitName}$factor × ${money(l.unitPrice)}';
}

/// Dòng phụ dưới tên khách ở ô chọn khách.
String customerCaption(DraftCustomer c) {
  if (c.isRetail) return 'Bấm để chọn khách sỉ';
  return c.debt > 0
      ? 'Khách sỉ, đang nợ ${money(c.debt)}'
      : 'Khách sỉ, không nợ';
}

/// Chữ viết tắt trên ô tròn: máy chủ gửi thì dùng, không thì lấy từ tên.
String customerInitials(DraftCustomer c) =>
    c.initials ?? InitialsAvatar.initialsOf(c.name);

/// Màu nhãn theo `payment_status`.
TagTone paymentTone(String status) => switch (status) {
  'paid' => TagTone.success,
  'partial' => TagTone.warn,
  _ => TagTone.orange,
};

/// Các dòng của khối "Kết quả" ở Thanh toán và của hộp "Đã lưu đơn".
List<(String, int)> paymentResultLines({
  required bool retail,
  required String status,
  required int debtAmount,
  required int debtPayment,
  required int change,
  int? debtAfter,
  String debtAfterLabel = 'Nợ của khách sau đơn',
}) => [
  if (status != 'paid') ('Ghi nợ từ đơn này', debtAmount),
  if (debtPayment > 0) ('Trừ vào nợ cũ', debtPayment),
  if (change > 0 || (retail && status == 'paid')) ('Trả lại khách', change),
  if (!retail && debtAfter != null) (debtAfterLabel, debtAfter),
];

/// Gợi ý số tiền tròn cho chip ở màn thanh toán.
/// Khách sỉ: số tròn nhỏ hơn tổng (trả trước một phần). Khách lẻ: số tròn lớn hơn (để thối lại).
List<int> roundSuggestions(int total, {required bool retail}) {
  if (total <= 0) return const [];
  final out = <int>{};
  if (retail) {
    for (final step in const [100000, 500000, 1000000]) {
      final up = (total / step).ceil() * step;
      if (up > total) out.add(up);
      if (out.length == 2) break;
    }
  } else {
    var magnitude = 1;
    while (magnitude * 10 <= total) {
      magnitude *= 10;
    }
    final down = total ~/ magnitude * magnitude;
    for (final v in [down, down ~/ 2, magnitude ~/ 2]) {
      if (v > 0 && v < total) out.add(v);
      if (out.length == 2) break;
    }
  }
  return out.toList();
}

abstract final class SellSession {
  /// Đơn vừa lưu ở máy này, để `/ban-hang/da-luu` hiện đúng đơn đó (một lần).
  static SavedSale? lastSale;
}
