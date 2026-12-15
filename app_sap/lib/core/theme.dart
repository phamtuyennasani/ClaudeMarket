import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

/// Bảng màu của app. Giá trị sáng lấy từ file Figma "ClaudeMarket - App vựa (tablet và điện thoại)";
/// giá trị tối cùng bộ với giao diện tối của CRM (`backend/resources/css/app.css`, khối `.dark`):
/// chữ và nền đạt tương phản từ 4,5:1, nền nút chính vẫn là xanh #0D8558.
class AppPalette {
  const AppPalette({
    required this.bg,
    required this.surface,
    required this.subtle,
    required this.rowHover,
    required this.avatarBg,
    required this.segmentBg,
    required this.segmentOn,
    required this.selectedTint,
    required this.inOrderRow,
    required this.unreadPhone,
    required this.unreadTablet,
    required this.text,
    required this.textSecondary,
    required this.textLabel,
    required this.textMuted,
    required this.placeholder,
    required this.border,
    required this.borderStrong,
    required this.borderHover,
    required this.divider,
    required this.radioBorder,
    required this.primary,
    required this.primaryText,
    required this.primarySoft,
    required this.primaryTint,
    required this.primaryRing,
    required this.primaryInk,
    required this.successText,
    required this.onPrimaryMuted,
    required this.statusDot,
    required this.heroDark,
    required this.barOpen,
    required this.barSpent,
    required this.barSpentOpen,
    required this.badge,
    required this.danger,
    required this.dangerFill,
    required this.dangerBorder,
    required this.attentionBorder,
    required this.attentionBg,
    required this.attentionRow,
    required this.resultBg,
    required this.warnBg,
    required this.warnText,
    required this.orangeBg,
    required this.orangeText,
    required this.blueBg,
    required this.blueText,
    required this.blueInk,
    required this.blueBorder,
    required this.tealBg,
    required this.tealText,
    required this.purpleBg,
    required this.purpleText,
    required this.dangerBg,
    required this.dangerInk,
    required this.cautionBg,
    required this.cautionText,
    required this.cautionStrong,
    required this.skeleton,
    required this.skeletonHighlight,
    required this.scrim,
    required this.shadow,
    required this.shadowMid,
    required this.shadowStrong,
  });

  // Nền và bề mặt
  final Color bg;

  /// Thẻ, ô nhập, nền màn điện thoại.
  final Color surface;

  /// Ô tổng, đầu bảng.
  final Color subtle;
  final Color rowHover;
  final Color avatarBg;
  final Color segmentBg;

  /// Nút đang chọn của thanh phân đoạn.
  final Color segmentOn;

  /// Thẻ đơn đang chọn, thẻ sản phẩm trong đơn.
  final Color selectedTint;

  /// Dòng sản phẩm trong đơn (tablet).
  final Color inOrderRow;

  /// Dòng thông báo chưa đọc trên điện thoại.
  final Color unreadPhone;

  /// Dòng thông báo chưa đọc trên tablet.
  final Color unreadTablet;
  // Chữ
  final Color text;
  final Color textSecondary;
  final Color textLabel;
  final Color textMuted;
  final Color placeholder;
  // Viền
  final Color border;

  /// Ô nhập, nút phụ.
  final Color borderStrong;
  final Color borderHover;
  final Color divider;
  final Color radioBorder;
  // Màu chính (xanh lá). primary là nền nút có chữ trắng; primaryText là chữ và biểu tượng xanh.
  final Color primary;
  final Color primaryText;
  final Color primarySoft;
  final Color primaryTint;
  final Color primaryRing;

  /// Chữ của hộp ghi chú xanh.
  final Color primaryInk;

  /// Chữ và biểu tượng của thông báo ngắn "thành công".
  final Color successText;

  /// Chữ phụ trên nền xanh.
  final Color onPrimaryMuted;
  final Color statusDot;

  /// Thẻ ảnh chợ ở màn Đăng nhập, giữ nguyên ở giao diện tối.
  final Color heroDark;

  /// Cột doanh thu của ca đang mở.
  final Color barOpen;

  /// Cột tiền chi của biểu đồ báo cáo (cam), và của ca đang mở (cam nhạt, số tạm tính).
  final Color barSpent;
  final Color barSpentOpen;
  // Huy hiệu số và báo lỗi. danger là chữ và biểu tượng đỏ; dangerFill là nền nút đỏ có chữ trắng.
  final Color badge;
  final Color danger;
  final Color dangerFill;
  final Color dangerBorder;
  // Ô cần chú ý (viền cam)
  final Color attentionBorder;
  final Color attentionBg;
  final Color attentionRow;

  /// Khối "Kết quả" ở thanh toán.
  final Color resultBg;
  // Cặp nền và chữ của nhãn trạng thái, hộp ghi chú, thông báo ngắn
  final Color warnBg;
  final Color warnText;
  final Color orangeBg;
  final Color orangeText;
  final Color blueBg;
  final Color blueText;

  /// Chữ của hộp ghi chú xanh dương.
  final Color blueInk;

  /// Viền thẻ dòng vừa sửa.
  final Color blueBorder;
  final Color tealBg;
  final Color tealText;
  final Color purpleBg;
  final Color purpleText;
  final Color dangerBg;

  /// Chữ của hộp ghi chú đỏ.
  final Color dangerInk;

  /// Hộp ghi chú và thông báo ngắn màu vàng cam.
  final Color cautionBg;
  final Color cautionText;
  final Color cautionStrong;
  // Khung xương lúc tải
  final Color skeleton;
  final Color skeletonHighlight;
  // Nền mờ phía sau hộp thoại và bóng đổ
  /// Rgba(16,41,31,.5).
  final Color scrim;

  /// Rgba(16,41,31,.16).
  final Color shadow;

  /// Rgba(16,41,31,.24).
  final Color shadowMid;

  /// Rgba(16,41,31,.32), hộp thoại.
  final Color shadowStrong;

  static const light = AppPalette(
    bg: Color(0xFFF3F6F4),
    surface: Color(0xFFFFFFFF),
    subtle: Color(0xFFF7F9F8),
    rowHover: Color(0xFFF7FAF8),
    avatarBg: Color(0xFFEEF2F0),
    segmentBg: Color(0xFFE6ECE8),
    segmentOn: Color(0xFFFFFFFF),
    selectedTint: Color(0xFFF7FBF9),
    inOrderRow: Color(0xFFF5FBF8),
    unreadPhone: Color(0xFFF7FBF9),
    unreadTablet: Color(0xFFFBFDFC),
    text: Color(0xFF14201A),
    textSecondary: Color(0xFF55635C),
    textLabel: Color(0xFF3A4741),
    textMuted: Color(0xFF6B7872),
    placeholder: Color(0xFF757575),
    border: Color(0xFFDFE6E2),
    borderStrong: Color(0xFFCBD6D0),
    borderHover: Color(0xFF8FA89C),
    divider: Color(0xFFEDF1EF),
    radioBorder: Color(0xFFAEBDB5),
    primary: Color(0xFF0D8558),
    primaryText: Color(0xFF0B6B47),
    primarySoft: Color(0xFFE6F4EC),
    primaryTint: Color(0xFFF1F8F4),
    primaryRing: Color(0xFFD5EFE2),
    primaryInk: Color(0xFF2F4A3D),
    successText: Color(0xFF0D8558),
    onPrimaryMuted: Color(0xFFD7EFE3),
    statusDot: Color(0xFF19A06C),
    heroDark: Color(0xFF0B3B29),
    barOpen: Color(0xFF8FCDB1),
    barSpent: Color(0xFFEA7A2E),
    barSpentOpen: Color(0xFFF6C49C),
    badge: Color(0xFFC2410C),
    danger: Color(0xFFB42318),
    dangerFill: Color(0xFFB42318),
    dangerBorder: Color(0xFFE8B4AE),
    attentionBorder: Color(0xFFF0B48A),
    attentionBg: Color(0xFFFFFBF7),
    attentionRow: Color(0xFFFFF9F2),
    resultBg: Color(0xFFFFF8E6),
    warnBg: Color(0xFFFEF3C7),
    warnText: Color(0xFF92400E),
    orangeBg: Color(0xFFFFEFE2),
    orangeText: Color(0xFF9A3412),
    blueBg: Color(0xFFE7EFFE),
    blueText: Color(0xFF1D4ED8),
    blueInk: Color(0xFF1E3A8A),
    blueBorder: Color(0xFF93B4F5),
    tealBg: Color(0xFFDDF4F1),
    tealText: Color(0xFF0F766E),
    purpleBg: Color(0xFFEFEAFD),
    purpleText: Color(0xFF5B34B8),
    dangerBg: Color(0xFFFDECEC),
    dangerInk: Color(0xFF8F1D14),
    cautionBg: Color(0xFFFFF4E0),
    cautionText: Color(0xFF7A4A00),
    cautionStrong: Color(0xFFB45309),
    skeleton: Color(0xFFE9EEEB),
    skeletonHighlight: Color(0xFFF6F8F7),
    scrim: Color(0x8010291F),
    shadow: Color(0x2910291F),
    shadowMid: Color(0x3D10291F),
    shadowStrong: Color(0x5210291F),
  );

  static const dark = AppPalette(
    bg: Color(0xFF0E1412),
    surface: Color(0xFF151C19),
    subtle: Color(0xFF1A221F),
    rowHover: Color(0xFF1A2420),
    avatarBg: Color(0xFF232D29),
    segmentBg: Color(0xFF253029),
    segmentOn: Color(0xFF2F3B36),
    selectedTint: Color(0xFF15261F),
    inOrderRow: Color(0xFF15261F),
    unreadPhone: Color(0xFF1A2420),
    unreadTablet: Color(0xFF1A2420),
    text: Color(0xFFE3EBE7),
    textSecondary: Color(0xFFA3B0AA),
    textLabel: Color(0xFFC4CFC9),
    textMuted: Color(0xFF8D9A94),
    placeholder: Color(0xFF8A9590),
    border: Color(0xFF2B3732),
    borderStrong: Color(0xFF3D4B45),
    borderHover: Color(0xFF5B6D65),
    divider: Color(0xFF232D29),
    radioBorder: Color(0xFF5B6A63),
    primary: Color(0xFF0D8558),
    primaryText: Color(0xFF5FD0A0),
    primarySoft: Color(0xFF143326),
    primaryTint: Color(0xFF15261F),
    primaryRing: Color(0xFF1C4A37),
    primaryInk: Color(0xFFB7D6C6),
    successText: Color(0xFF5FD0A0),
    onPrimaryMuted: Color(0xFFD7EFE3),
    statusDot: Color(0xFF3CC78C),
    heroDark: Color(0xFF0B3B29),
    barOpen: Color(0xFF2F7A5A),
    barSpent: Color(0xFFE0782F),
    barSpentOpen: Color(0xFF7D4624),
    badge: Color(0xFFC2410C),
    danger: Color(0xFFFF9B91),
    dangerFill: Color(0xFFC0392B),
    dangerBorder: Color(0xFF6B2F2A),
    attentionBorder: Color(0xFF7A4A2A),
    attentionBg: Color(0xFF1E1914),
    attentionRow: Color(0xFF211B14),
    resultBg: Color(0xFF2A2412),
    warnBg: Color(0xFF332A0F),
    warnText: Color(0xFFF2C46A),
    orangeBg: Color(0xFF3A2415),
    orangeText: Color(0xFFFDB488),
    blueBg: Color(0xFF182742),
    blueText: Color(0xFF9AB6FF),
    blueInk: Color(0xFFBCCDFF),
    blueBorder: Color(0xFF3A5BA8),
    tealBg: Color(0xFF10302C),
    tealText: Color(0xFF5FD6C6),
    purpleBg: Color(0xFF261F40),
    purpleText: Color(0xFFC3B0FF),
    dangerBg: Color(0xFF3A1A18),
    dangerInk: Color(0xFFFFB3AA),
    cautionBg: Color(0xFF2E2413),
    cautionText: Color(0xFFF0CD8E),
    cautionStrong: Color(0xFFEFB04F),
    skeleton: Color(0xFF1F2925),
    skeletonHighlight: Color(0xFF29342F),
    scrim: Color(0x99000000),
    shadow: Color(0x52000000),
    shadowMid: Color(0x66000000),
    shadowStrong: Color(0x80000000),
  );
}

/// Màu đang dùng, theo giao diện sáng hoặc tối mà người dùng chọn ở màn Tài khoản.
///
/// Là getter chứ không phải hằng số: đổi giao diện thì [AppColors.use] thay bảng màu rồi `AppSap`
/// cho cả cây widget vẽ lại (xem `rebuildAllElements`), các màn giữ nguyên dữ liệu đang nhập.
abstract final class AppColors {
  static AppPalette _palette = AppPalette.light;

  static AppPalette get palette => _palette;
  static bool get isDark => identical(_palette, AppPalette.dark);

  /// Đổi bảng màu. Trả về `true` nếu bảng màu thật sự đổi.
  static bool use(AppPalette palette) {
    if (identical(palette, _palette)) return false;
    _palette = palette;
    return true;
  }

  // Nền và bề mặt
  static Color get bg => _palette.bg;
  static Color get surface => _palette.surface;
  static Color get subtle => _palette.subtle;
  static Color get rowHover => _palette.rowHover;
  static Color get avatarBg => _palette.avatarBg;
  static Color get segmentBg => _palette.segmentBg;
  static Color get segmentOn => _palette.segmentOn;
  static Color get selectedTint => _palette.selectedTint;
  static Color get inOrderRow => _palette.inOrderRow;
  static Color get unreadPhone => _palette.unreadPhone;
  static Color get unreadTablet => _palette.unreadTablet;
  // Chữ
  static Color get text => _palette.text;
  static Color get textSecondary => _palette.textSecondary;
  static Color get textLabel => _palette.textLabel;
  static Color get textMuted => _palette.textMuted;
  static Color get placeholder => _palette.placeholder;
  // Viền
  static Color get border => _palette.border;
  static Color get borderStrong => _palette.borderStrong;
  static Color get borderHover => _palette.borderHover;
  static Color get divider => _palette.divider;
  static Color get radioBorder => _palette.radioBorder;
  // Màu chính (xanh lá). primary là nền nút có chữ trắng; primaryText là chữ và biểu tượng xanh.
  static Color get primary => _palette.primary;
  static Color get primaryText => _palette.primaryText;
  static Color get primarySoft => _palette.primarySoft;
  static Color get primaryTint => _palette.primaryTint;
  static Color get primaryRing => _palette.primaryRing;
  static Color get primaryInk => _palette.primaryInk;
  static Color get successText => _palette.successText;
  static Color get onPrimaryMuted => _palette.onPrimaryMuted;
  static Color get statusDot => _palette.statusDot;
  static Color get heroDark => _palette.heroDark;
  static Color get barOpen => _palette.barOpen;
  static Color get barSpent => _palette.barSpent;
  static Color get barSpentOpen => _palette.barSpentOpen;
  // Huy hiệu số và báo lỗi. danger là chữ và biểu tượng đỏ; dangerFill là nền nút đỏ có chữ trắng.
  static Color get badge => _palette.badge;
  static Color get danger => _palette.danger;
  static Color get dangerFill => _palette.dangerFill;
  static Color get dangerBorder => _palette.dangerBorder;
  // Ô cần chú ý (viền cam)
  static Color get attentionBorder => _palette.attentionBorder;
  static Color get attentionBg => _palette.attentionBg;
  static Color get attentionRow => _palette.attentionRow;
  static Color get resultBg => _palette.resultBg;
  // Cặp nền và chữ của nhãn trạng thái, hộp ghi chú, thông báo ngắn
  static Color get warnBg => _palette.warnBg;
  static Color get warnText => _palette.warnText;
  static Color get orangeBg => _palette.orangeBg;
  static Color get orangeText => _palette.orangeText;
  static Color get blueBg => _palette.blueBg;
  static Color get blueText => _palette.blueText;
  static Color get blueInk => _palette.blueInk;
  static Color get blueBorder => _palette.blueBorder;
  static Color get tealBg => _palette.tealBg;
  static Color get tealText => _palette.tealText;
  static Color get purpleBg => _palette.purpleBg;
  static Color get purpleText => _palette.purpleText;
  static Color get dangerBg => _palette.dangerBg;
  static Color get dangerInk => _palette.dangerInk;
  static Color get cautionBg => _palette.cautionBg;
  static Color get cautionText => _palette.cautionText;
  static Color get cautionStrong => _palette.cautionStrong;
  // Khung xương lúc tải
  static Color get skeleton => _palette.skeleton;
  static Color get skeletonHighlight => _palette.skeletonHighlight;
  // Nền mờ phía sau hộp thoại và bóng đổ
  static Color get scrim => _palette.scrim;
  static Color get shadow => _palette.shadow;
  static Color get shadowMid => _palette.shadowMid;
  static Color get shadowStrong => _palette.shadowStrong;
}

/// Kiểu chữ Inter. `lh` là chiều cao dòng tính bằng px như trong Figma.
/// Chữ số giữ bề rộng tự nhiên như Figma (không bật số đều bề rộng `tnum`,
/// vốn làm mã đơn, số tiền rộng thêm khoảng 15% và bị cắt trong bảng).
abstract final class AppText {
  static TextStyle s(
    double size, {
    FontWeight w = FontWeight.w400,
    Color? c,
    double? lh,
    double? ls,
  }) {
    return GoogleFonts.inter(
      fontSize: size,
      fontWeight: w,
      color: c ?? AppColors.text,
      height: lh == null ? null : lh / size,
      letterSpacing: ls,
    );
  }

  static const regular = FontWeight.w400;
  static const medium = FontWeight.w500;
  static const semibold = FontWeight.w600;
  static const bold = FontWeight.w700;
}

abstract final class AppRadius {
  static const sm = 7.0; // nhãn trạng thái
  static const md = 10.0;
  static const lg = 12.0; // ô nhập, nút
  static const card = 14.0;
  static const dialog = 18.0;
  static const sheet = 22.0;
}

/// Viền của thẻ bo góc có `clipBehavior`, dùng làm `foregroundDecoration` của Container.
///
/// Viền để trong `decoration` thì nằm dưới nội dung: các dòng có nền (dòng trắng có
/// InkWell, ô thống kê) vẽ đè lên và làm mất viền ở bốn góc bo. Vẽ viền ở lớp trên
/// thì viền luôn hiện đủ.
BoxDecoration cardBorder({double radius = AppRadius.card, Color? color}) =>
    BoxDecoration(
      borderRadius: BorderRadius.circular(radius),
      border: Border.all(color: color ?? AppColors.border),
    );

/// Theme của MaterialApp theo bảng màu đang dùng ([AppColors.palette]).
ThemeData buildAppTheme() {
  final brightness = AppColors.isDark ? Brightness.dark : Brightness.light;
  final base = ThemeData(
    useMaterial3: true,
    brightness: brightness,
    colorScheme: ColorScheme.fromSeed(
      seedColor: AppColors.primary,
      brightness: brightness,
      primary: AppColors.primary,
      onPrimary: Colors.white,
      surface: AppColors.surface,
      onSurface: AppColors.text,
      error: AppColors.danger,
    ),
    scaffoldBackgroundColor: AppColors.bg,
    canvasColor: AppColors.surface,
    splashFactory: InkSparkle.splashFactory,
  );
  return base.copyWith(
    textTheme: GoogleFonts.interTextTheme(
      base.textTheme,
    ).apply(bodyColor: AppColors.text, displayColor: AppColors.text),
    textSelectionTheme: TextSelectionThemeData(
      cursorColor: AppColors.primary,
      selectionColor: AppColors.primaryRing,
      selectionHandleColor: AppColors.primary,
    ),
    dividerColor: AppColors.divider,
    // Lịch chọn ngày (lọc theo khoảng ngày): cùng nền với các hộp khác của app.
    datePickerTheme: DatePickerThemeData(
      backgroundColor: AppColors.surface,
      surfaceTintColor: Colors.transparent,
      headerForegroundColor: AppColors.text,
      dividerColor: AppColors.divider,
    ),
  );
}

/// Cho mọi widget dưới [context] vẽ lại, giữ nguyên state (chữ đang nhập, vị trí cuộn).
///
/// Dùng khi đổi giao diện sáng, tối: màu đọc thẳng từ [AppColors] nên widget không tự biết
/// bảng màu đã đổi. Gọi trong `build` của widget gốc là hợp lệ, vì chỉ đánh dấu các con
/// của widget đang dựng.
void rebuildAllElements(BuildContext context) {
  void mark(Element element) {
    element.markNeedsBuild();
    element.visitChildren(mark);
  }

  (context as Element).visitChildren(mark);
}
