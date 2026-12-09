/// Đọc JSON từ API cho gọn và chặt: thiếu trường bắt buộc thì ném [FormatException]
/// ghi rõ tên trường, thay vì lỗi kiểu `Null is not a subtype of int` khó lần.
typedef Json = Map<String, dynamic>;

extension JsonRead on Json {
  Object? _need(String key) {
    final v = this[key];
    if (v == null) throw FormatException('API thiếu trường "$key"');
    return v;
  }

  /// Số nguyên (tiền, mã, số đếm). Nhận cả `12.0`.
  int integer(String key) => (_need(key) as num).toInt();
  int? integerOrNull(String key) => (this[key] as num?)?.toInt();

  /// Số thập phân (số lượng, hệ số). API gửi tối đa 3 chữ số lẻ.
  double number(String key) => (_need(key) as num).toDouble();
  double? numberOrNull(String key) => (this[key] as num?)?.toDouble();

  String str(String key) => _need(key).toString();
  String? strOrNull(String key) => this[key]?.toString();

  bool flag(String key) => this[key] == true;

  /// Thời gian ISO 8601 (`2026-12-08T13:42:00+07:00`) đọc theo giờ ghi trong chuỗi,
  /// tức giờ Việt Nam như máy chủ gửi, không đổi theo múi giờ của máy.
  /// Ngày (`2026-12-08`) đọc thành 0 giờ ngày đó.
  DateTime date(String key) => parseApiDate(str(key));
  DateTime? dateOrNull(String key) {
    final v = this[key];
    return v == null ? null : parseApiDate(v.toString());
  }

  Json obj(String key) => _need(key) as Json;
  Json? objOrNull(String key) => this[key] as Json?;

  /// Danh sách đối tượng; thiếu hoặc `null` thì trả danh sách rỗng.
  List<Json> objList(String key) =>
      (this[key] as List<dynamic>? ?? const []).cast<Json>();

  /// Ánh xạ danh sách đối tượng sang mô hình.
  List<T> listOf<T>(String key, T Function(Json) parse) =>
      objList(key).map(parse).toList();
}

DateTime parseApiDate(String s) {
  // Bỏ phần múi giờ (+07:00, Z) để giữ đúng giờ đồng hồ ở chợ.
  final wall = s.length > 19 ? s.substring(0, 19) : s;
  return DateTime.parse(wall);
}
