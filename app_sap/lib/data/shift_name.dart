import 'package:flutter/foundation.dart';

import '../api/api_client.dart';
import '../core/format.dart';

/// Loại ca (`slot`). Vựa bán 1 ca mỗi ngày chỉ có [full]; vựa bán 2 ca có [morning] và
/// [night], hai ca cùng ngày làm việc.
enum ShiftSlot {
  full,
  morning,
  night;

  /// Máy chủ cũ không trả `slot`: hiểu là ca cả ngày.
  static ShiftSlot fromCode(String? code) => switch (code) {
    'morning' => morning,
    'night' => night,
    _ => full,
  };

  bool get isFull => this == full;
}

/// Tên một ca: ngày làm việc và loại ca. Mọi chỗ hiện tên ca đều lấy ở đây, không tự ghép từ
/// ngày: vựa 2 ca có hai ca cùng ngày. Chữ giống `label` của máy chủ. Ca tối mang ngày nó bắt đầu.
@immutable
class ShiftName {
  const ShiftName(this.workDate, [this.slot = ShiftSlot.full]);

  factory ShiftName.fromJson(Json j) =>
      ShiftName(j.date('work_date'), ShiftSlot.fromCode(j.strOrNull('slot')));

  final DateTime workDate;
  final ShiftSlot slot;

  /// "Ca", "Ca sáng", "Ca tối".
  String get kind => switch (slot) {
    ShiftSlot.full => 'Ca',
    ShiftSlot.morning => 'Ca sáng',
    ShiftSlot.night => 'Ca tối',
  };

  /// "Ca ngày 08/12", "Ca sáng 08/12".
  String get title => slot.isFull ? 'Ca ngày ${dayMonth(workDate)}' : short;

  /// "Ca 08/12", "Ca sáng 08/12".
  String get short => '$kind ${dayMonth(workDate)}';

  /// "Ca 08/12/2026", "Ca sáng 08/12/2026".
  String get withYear => '$kind ${date(workDate)}';

  /// "08/12", "Sáng 08/12": trong cột đã có tiêu đề "Ca".
  String get cell => switch (slot) {
    ShiftSlot.full => dayMonth(workDate),
    ShiftSlot.morning => 'Sáng ${dayMonth(workDate)}',
    ShiftSlot.night => 'Tối ${dayMonth(workDate)}',
  };

  /// [title] giữa câu: "ca ngày 08/12", "ca sáng 08/12".
  String get titleInline => _lower(title);

  /// [short] giữa câu: "ca 08/12", "ca sáng 08/12".
  String get shortInline => _lower(short);

  static String _lower(String s) => s[0].toLowerCase() + s.substring(1);

  @override
  bool operator ==(Object other) =>
      other is ShiftName && other.workDate == workDate && other.slot == slot;

  @override
  int get hashCode => Object.hash(workDate, slot);
}
