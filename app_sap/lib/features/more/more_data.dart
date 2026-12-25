import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../data/period.dart';
import '../../data/session.dart';
import '../../data/shift_name.dart';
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
    // Thương lái lập phiếu cho phần hàng nhận dư: hàng đã vào kho, vựa về giá.
    'receipt.new' || 'receipt.over_created' => AppIcons.truck,
    'receipt.over_dismissed' => AppIcons.alert,
    'receipt.bao_price_changed' => AppIcons.edit,
    'receipt.bao_price_reminder' => AppIcons.alert,
    'lot.default_price_changed' => AppIcons.tag,
    // Thương lái phân lại hàng thay vựa: bấm vào mở lô.
    'lot.repacked' => AppIcons.package,
    'shift.close_reminder' => AppIcons.clock,
    'shift.confirmed' => _confirmDiff == 0 ? AppIcons.check : AppIcons.alert,
    'transfer.received' => AppIcons.check,
    'transfer.mismatch' => AppIcons.alert,
    // Thương lái ghi vào sổ nợ của khách trên CRM.
    'debt.collected' => AppIcons.coins,
    'debt.adjusted' => AppIcons.edit,
    'debt.collection_reversed' => AppIcons.undo,
    // Thương lái sửa đơn, ghi khách trả hàng trên CRM: bấm vào mở đơn.
    'sale.updated' => AppIcons.edit,
    'sale.returned' => AppIcons.undo,
    _ => AppIcons.bell,
  };

  /// Màu ô biểu tượng lúc chưa đọc; đã đọc thì ô xám.
  TagTone get tone => switch (kind) {
    'receipt.bao_price_changed' ||
    'receipt.bao_price_reminder' ||
    'receipt.over_dismissed' ||
    'lot.default_price_changed' ||
    'lot.repacked' => TagTone.orange,
    // Thương lái nhận đủ thì xanh lá, nhận thiếu hoặc thừa thì cam để vựa chú ý.
    'shift.confirmed' => _confirmDiff == 0 ? TagTone.success : TagTone.orange,
    // Tiền chuyển khoản về (webhook SePay): đủ thì xanh lá, thiếu hoặc dư thì cam.
    'transfer.received' => TagTone.success,
    'transfer.mismatch' => TagTone.orange,
    'debt.collected' => TagTone.success,
    'debt.adjusted' || 'debt.collection_reversed' => TagTone.orange,
    // Tiền tính vào ca đang mở nên màu cam để vựa đọc ngay.
    'sale.updated' || 'sale.returned' => TagTone.orange,
    _ => TagTone.blue,
  };

  /// Tiền thương lái thực nhận trừ tiền phải nộp của thông báo `shift.confirmed`;
  /// máy chủ không gửi thì coi như khớp.
  int get _confirmDiff => data.integerOrNull('diff') ?? 0;

  /// Màn của chứng từ liên quan; null thì chỉ đánh dấu đã đọc.
  String? get route {
    final receipt = data.integerOrNull('receipt_id');
    final lot = data.integerOrNull('lot_id');
    final sale = data.integerOrNull('sale_id');
    final customer = data.integerOrNull('customer_id');
    switch (kind) {
      case 'receipt.bao_price_changed' ||
              'receipt.bao_price_reminder' ||
              'receipt.over_created'
          when receipt != null:
        return '/nhan-hang/$receipt/gia-bao';
      case 'lot.default_price_changed' || 'lot.repacked' when lot != null:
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

  /// Máy chủ đòi mật khẩu mới có cả chữ và số; app kiểm trước để báo ngay ở ô nhập.
  static bool hasLetterAndDigit(String password) =>
      RegExp('[A-Za-z]').hasMatch(password) && RegExp(r'\d').hasMatch(password);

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
// Báo cáo của vựa (G01, I08)
// ---------------------------------------------------------------------------

/// Một cột của biểu đồ "Doanh thu theo ca" (hoặc theo ngày, [ReportView.barsByDay]).
/// [open] là ca đang mở, hoặc ngày có ca đang mở (cột màu nhạt).
/// [spent] khác null thì có thêm cột tiền chi (màu cam) đứng cạnh cột doanh thu.
class ReportBar {
  const ReportBar(
    this.date,
    this.revenue, {
    this.open = false,
    this.decimals = 1,
    this.spent,
  });

  /// Chữ dưới cột: "08/12"; xem riêng một ngày 2 ca thì "Ca sáng", "Ca tối".
  final String date;
  final int revenue;
  final bool open;

  /// Tiền vựa đã chi trong ca; null là không vẽ cột chi.
  final int? spent;

  /// Số chữ số lẻ khi ghi triệu đồng: 1 ("24,1"), 2 khi cột nhỏ ("3,06").
  final int decimals;

  /// Doanh thu, triệu đồng: 24.120.000 -> "24,1"; 3.060.000 (2 số lẻ) -> "3,06".
  String get value => _millions(revenue);

  /// Tiền chi, triệu đồng như [value]; null khi không có cột chi.
  String? get spentValue => spent == null ? null : _millions(spent!);

  String _millions(int amount) {
    final scale = decimals == 2 ? 100 : 10;
    final parts = (amount / (1000000 / scale)).round();
    final frac = (parts % scale).abs().toString().padLeft(decimals, '0');
    return '${parts ~/ scale},$frac';
  }
}

/// Phần [part] trong tiền đã thu [collected]: "83% tiền đã thu"; chưa thu gì thì "chưa có".
String collectedShare(int part, int? collected) {
  if (collected == null || collected <= 0) return 'chưa có';
  return '${(part * 100 / collected).round()}% tiền đã thu';
}

/// Tiền đã thu của một khách theo hình thức: "Thu tiền mặt 2.000.000đ, chuyển khoản 1.000.000đ",
/// chỉ một hình thức thì ghi một phần. Không thu gì hoặc máy chủ cũ thì null.
String? collectedSplitText(CustomerReport c) {
  final cash = c.cashCollected;
  final transfer = c.transferCollected;
  if (cash == null || transfer == null || (cash == 0 && transfer == 0)) {
    return null;
  }
  if (transfer == 0) return 'Thu tiền mặt ${money(cash)}';
  if (cash == 0) return 'Thu chuyển khoản ${money(transfer)}';
  return 'Thu tiền mặt ${money(cash)}, chuyển khoản ${money(transfer)}';
}

/// Chữ hiện của báo cáo (khoảng ngày, chú thích số liệu).
extension ReportView on StallReport {
  /// Có vẽ cột tiền chi cạnh cột doanh thu: máy chủ có gửi tiền chi và không lọc sản phẩm,
  /// khách (khoản chi là của cả ca, không chia theo sản phẩm hay khách).
  bool get showsSpent => !filtered && spent != null;

  bool get _twoShifts => shifts.any((s) => !s.name.slot.isFull);

  /// Khoảng nhiều ngày có ca sáng, ca tối thì mỗi ngày một cột (cộng hai ca): 30 ngày mà để
  /// theo ca là 60 cột. Vựa 1 ca thì mỗi ca một cột, ca cũng là ngày.
  bool get barsByDay =>
      _twoShifts && shifts.map((s) => s.name.workDate).toSet().length > 1;

  /// "ca", "ngày": mỗi cột của biểu đồ là gì.
  String get barUnit => barsByDay ? 'ngày' : 'ca';

  /// Cột cao nhất dưới 10 triệu thì ghi hai số lẻ cho dễ so.
  List<ReportBar> get bars {
    final withSpent = showsSpent;
    // Theo thứ tự máy chủ trả: ngày cũ trước, ca sáng trước ca tối.
    final rows =
        <Object, ({String label, int revenue, int spent, bool open})>{};
    for (final (i, s) in shifts.indexed) {
      final key = barsByDay ? s.name.workDate : i;
      final old = rows[key];
      rows[key] = (
        label: _twoShifts && !barsByDay
            ? s.name.kind
            : dayMonth(s.name.workDate),
        revenue: (old?.revenue ?? 0) + s.revenue,
        spent: (old?.spent ?? 0) + (s.spent ?? 0),
        open: (old?.open ?? false) || s.isOpen,
      );
    }
    var top = 0;
    for (final r in rows.values) {
      top = math.max(top, r.revenue);
      if (withSpent) top = math.max(top, r.spent);
    }
    return [
      for (final r in rows.values)
        ReportBar(
          r.label,
          r.revenue,
          open: r.open,
          decimals: top < 10000000 ? 2 : 1,
          spent: withSpent ? r.spent : null,
        ),
    ];
  }

  /// "02/12 đến 08/12/2026, 7 ca"; một ngày thì "08/12/2026, 1 ca".
  /// Xem một ca: "Ca 08/12/2026, đang mở", "Ca 07/12/2026, đã chốt".
  String get rangeCaption {
    final p = period;
    if (p != null && p.isShift) {
      final name = shifts.firstOrNull?.name ?? ShiftName(p.to);
      return '${name.withYear}, ${openShift != null ? 'đang mở' : 'đã chốt'}';
    }
    if (p != null) return p.caption;
    final f = from;
    final t = to;
    if (f == null || t == null) return '${number(shiftsCount)} ca';
    return PeriodInfo(
      isShift: false,
      from: f,
      to: t,
      shiftsCount: shiftsCount,
    ).caption;
  }

  String get ordersText => '${number(ordersCount)} đơn';
  String get shiftsText => '${number(shiftsCount)} ca';

  /// "gồm cả thu nợ, 95% doanh thu" (tablet), "gồm cả thu nợ" (điện thoại).
  String collectedCaption({required bool tablet}) {
    final r = collectedRatio;
    if (r == null) return 'chưa có';
    return tablet
        ? 'gồm cả thu nợ, ${(r * 100).round()}% doanh thu'
        : 'gồm cả thu nợ';
  }

  String get profitCaption {
    final m = profitMargin;
    if (m == null) return 'chưa có';
    final pct = (m * 1000).round(); // phần nghìn
    final sign = pct < 0 ? '-' : '';
    return 'biên $sign${pct.abs() ~/ 10},${pct.abs() % 10}%';
  }

  /// Chú thích ô "Tổng chi": phần nháp của ca đang mở, hoặc chưa ghi khoản chi nào.
  String get spentCaption {
    if (spentDraft > 0) return 'gồm ${money(spentDraft)} nháp ca đang mở';
    if ((spent ?? 0) == 0) return 'chưa ghi khoản chi';
    return 'vựa ghi lúc chốt ca';
  }

  /// Chữ trong khung trống: "Chưa có số liệu trong 7 ngày này".
  String emptyTitle(Period p) => switch (p.kind) {
    PeriodKind.current || PeriodKind.shift => 'Chưa có số liệu trong ca này',
    PeriodKind.days7 => 'Chưa có số liệu trong 7 ngày này',
    PeriodKind.days30 => 'Chưa có số liệu trong 30 ngày này',
    PeriodKind.month => 'Chưa có số liệu trong tháng này',
    PeriodKind.range => 'Chưa có số liệu trong khoảng này',
  };
}

/// "12,9%": tỉ lệ một chữ số lẻ, dấu phẩy.
String percent(double ratio) {
  final tenths = (ratio * 1000).round();
  final sign = tenths < 0 ? '-' : '';
  return '$sign${tenths.abs() ~/ 10},${tenths.abs() % 10}%';
}
