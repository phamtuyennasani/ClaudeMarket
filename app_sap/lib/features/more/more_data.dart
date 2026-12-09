import 'package:flutter/material.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/display.dart';
import 'more_api.dart';

/// "Hôm nay 13:05", "Hôm qua 16:20", "06/12 15:20".
String dayTime(DateTime at) {
  final today = DateUtils.dateOnly(DateTime.now());
  final day = DateUtils.dateOnly(at);
  if (day == today) return 'Hôm nay ${time(at)}';
  if (day == DateUtils.addDaysToDate(today, -1)) return 'Hôm qua ${time(at)}';
  return '${dayMonth(at)} ${time(at)}';
}

// ---------------------------------------------------------------------------
// Thông báo (G02, I07)
// ---------------------------------------------------------------------------

/// Cách hiện và mở một thông báo theo `kind` và `data`.
extension NoticeView on AppNotice {
  AppIcons get icon => switch (kind) {
    'receipt.new' => AppIcons.truck,
    'receipt.bao_price_changed' => AppIcons.edit,
    'receipt.bao_price_reminder' => AppIcons.alert,
    'lot.default_price_changed' => AppIcons.tag,
    'shift.close_reminder' => AppIcons.clock,
    _ => AppIcons.bell,
  };

  /// Màu ô biểu tượng lúc chưa đọc; đã đọc thì ô xám.
  TagTone get tone => switch (kind) {
    'receipt.bao_price_changed' ||
    'receipt.bao_price_reminder' ||
    'lot.default_price_changed' => TagTone.orange,
    _ => TagTone.blue,
  };

  /// Màn của chứng từ liên quan; null thì chỉ đánh dấu đã đọc.
  String? get route {
    final receipt = data.integerOrNull('receipt_id');
    final lot = data.integerOrNull('lot_id');
    final sale = data.integerOrNull('sale_id');
    final customer = data.integerOrNull('customer_id');
    switch (kind) {
      case 'receipt.bao_price_changed' || 'receipt.bao_price_reminder'
          when receipt != null:
        return '/nhan-hang/$receipt/gia-bao';
      case 'lot.default_price_changed' when lot != null:
        return '/ton-kho/$lot';
    }
    if (kind.startsWith('shift.')) return '/ca';
    if (receipt != null) return '/nhan-hang/$receipt';
    if (sale != null) return '/don/$sale';
    if (customer != null) return '/khach/$customer';
    if (lot != null) return '/ton-kho/$lot';
    return null;
  }
}

// ---------------------------------------------------------------------------
// Tài khoản (G03)
// ---------------------------------------------------------------------------

abstract final class MoreAccount {
  static const minPasswordLength = 8;

  /// "06:12 hôm nay", "21:15 hôm qua", "21:15 ngày 05/12".
  static String since(DateTime at) {
    final today = DateUtils.dateOnly(DateTime.now());
    final day = DateUtils.dateOnly(at);
    final when = day == today
        ? 'hôm nay'
        : day == DateUtils.addDaysToDate(today, -1)
        ? 'hôm qua'
        : 'ngày ${dayMonth(at)}';
    return '${time(at)} $when';
  }

  /// Máy này: "iPhone, từ 05:48 hôm nay" (tablet: "iPad, đăng nhập từ ...").
  static String thisDevice(SessionDevice? d, {required bool tablet}) {
    if (d == null) return tablet ? 'Máy tính bảng này' : 'Điện thoại này';
    final at = d.loggedInAt;
    if (at == null) return d.name;
    return '${d.name}, ${tablet ? 'đăng nhập ' : ''}từ ${since(at)}';
  }

  /// Máy khác đang đăng nhập: "Không có", "1 máy".
  static String otherDevices(List<SessionDevice> others) =>
      others.isEmpty ? 'Không có' : '${others.length} máy';

  /// "điện thoại" / "máy tính bảng" trong câu "Đang bật trên ... này."
  static String deviceWord({required bool tablet}) =>
      tablet ? 'máy tính bảng' : 'điện thoại';
}

// ---------------------------------------------------------------------------
// Báo cáo của sạp (G01, I08)
// ---------------------------------------------------------------------------

enum ReportPeriod {
  shift('Ca này', 'shift'),
  week('7 ngày', '7d'),
  month('30 ngày', '30d');

  const ReportPeriod(this.label, this.range);
  final String label;

  /// Tham số `range` của `GET /reports/summary`.
  final String range;
}

/// Một cột "Doanh thu theo ca". [open] là ca đang mở (cột màu nhạt).
class ReportBar {
  const ReportBar(this.date, this.revenue, {this.open = false});
  final String date;
  final int revenue;
  final bool open;

  /// Triệu đồng, một chữ số lẻ: 24.120.000 -> "24,1".
  String get value {
    final tenths = (revenue / 100000).round();
    return '${tenths ~/ 10},${tenths % 10}';
  }
}

/// Chữ hiện của báo cáo (khoảng ngày, chú thích số liệu).
extension ReportView on StallReport {
  List<ReportBar> get bars => [
    for (final s in shifts)
      ReportBar(dayMonth(s.workDate), s.revenue, open: s.isOpen),
  ];

  /// Điện thoại "05/12 đến 08/12/2026", tablet "05/12 – 08/12/2026",
  /// "Ca 08/12/2026, đang mở" khi xem ca này.
  String rangeText({required bool tablet}) {
    final open = openShift;
    if (range == 'shift') {
      final d = to ?? open?.workDate;
      if (d == null) return 'Ca đang mở';
      return 'Ca ${date(d)}${open != null ? ', đang mở' : ''}';
    }
    final f = from;
    final t = to;
    if (f == null || t == null) return '';
    if (f == t) return date(t);
    return tablet
        ? '${dayMonth(f)} – ${date(t)}'
        : '${dayMonth(f)} đến ${date(t)}';
  }

  String get ordersText => '${number(ordersCount)} đơn';
  String get shiftsText => '${number(shiftsCount)} ca';

  String get collectedCaption {
    final r = collectedRatio;
    return r == null ? 'chưa có' : '${(r * 100).round()}% doanh thu';
  }

  String get profitCaption {
    final m = profitMargin;
    if (m == null) return 'chưa có';
    final pct = (m * 1000).round(); // phần nghìn
    final sign = pct < 0 ? '-' : '';
    return 'biên $sign${pct.abs() ~/ 10},${pct.abs() % 10}%';
  }

  /// Chữ trong khung trống: "Chưa có số liệu trong 7 ngày này".
  String get emptyTitle => switch (range) {
    'shift' => 'Chưa có số liệu trong ca này',
    '7d' => 'Chưa có số liệu trong 7 ngày này',
    _ => 'Chưa có số liệu trong 30 ngày này',
  };
}
