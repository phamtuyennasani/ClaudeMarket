import 'package:intl/intl.dart';

final _number = NumberFormat.decimalPattern('vi_VN');

/// 1515000 -> "1.515.000đ"
String money(num value) => '${_number.format(value)}đ';

/// 1515000 -> "1.515.000" (dùng trong ô nhập tiền)
String number(num value) => _number.format(value);

/// Số lượng: 2 -> "2", 2.5 -> "2,5"
String qty(num value) => value == value.roundToDouble()
    ? value.toInt().toString()
    : _number.format(value);

/// "08/12"
String dayMonth(DateTime d) => DateFormat('dd/MM').format(d);

/// "08/12/2026"
String date(DateTime d) => DateFormat('dd/MM/yyyy').format(d);

/// "13:42"
String time(DateTime d) => DateFormat('HH:mm').format(d);

/// Giờ vựa ghi trên máy lúc mất mạng (`offline_at`): "15:21", thêm ngày khi khác ngày
/// máy chủ nhận [received]: "23:50 10/12".
String offlineStamp(DateTime at, DateTime received) =>
    at.year == received.year &&
        at.month == received.month &&
        at.day == received.day
    ? time(at)
    : '${time(at)} ${dayMonth(at)}';

/// Đọc chuỗi tiền người dùng gõ ("1.000.000") ra số.
int parseMoney(String text) => parseMoneyOrNull(text) ?? 0;

/// Như [parseMoney], ô trống là `null`: phân biệt chưa nhập với đã gõ số 0 (giá bán 0đ là chưa
/// chốt giá).
int? parseMoneyOrNull(String text) =>
    int.tryParse(text.replaceAll(RegExp(r'[^0-9]'), ''));

/// Bỏ dấu tiếng Việt để tìm "gõ không dấu cũng được".
String foldVietnamese(String input) {
  const from =
      'àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ';
  const to =
      'aaaaaaaaaaaaaaaaaeeeeeeeeeeeiiiiiooooooooooooooooouuuuuuuuuuuyyyyyd';
  final lower = input.toLowerCase();
  final buffer = StringBuffer();
  for (final ch in lower.split('')) {
    final i = from.indexOf(ch);
    buffer.write(i >= 0 ? to[i] : ch);
  }
  return buffer.toString();
}
