/// Trạng thái của nhóm Đăng nhập (A01). Vân tay thật nằm ở `SessionNotifier` (gói `local_auth`);
/// [scanDelay] chỉ dùng cho hộp giả lập của các chế độ xem mẫu.
abstract final class AuthDemo {
  /// Đã mời bật vân tay hoặc khuôn mặt trên máy này chưa.
  /// Chỉ mời một lần, sau lần đăng nhập bằng mật khẩu đầu tiên.
  static bool biometricOffered = false;

  /// Thời gian giả lập lúc máy đọc vân tay hoặc khuôn mặt.
  static const scanDelay = Duration(milliseconds: 700);

  /// Chờ màn Bán hàng hiện xong rồi mới mời bật vân tay.
  static const offerDelay = Duration(milliseconds: 300);
}

/// Các chế độ xem mẫu của màn đăng nhập (`/dang-nhap?demo=...`).
enum LoginDemo {
  normal,

  /// `?demo=bio`: mở sẵn hộp "Xác nhận để đăng nhập".
  bio,

  /// `?demo=bio-fail`: báo sinh trắc học không khớp.
  bioFail,

  /// `?demo=bio-offer`: đăng nhập xong, sang Bán hàng và mời bật vân tay.
  bioOffer;

  static LoginDemo parse(String? value) => switch (value) {
    'bio' => bio,
    'bio-fail' => bioFail,
    'bio-offer' => bioOffer,
    _ => normal,
  };
}
