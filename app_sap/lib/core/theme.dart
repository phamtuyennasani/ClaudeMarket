import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

/// Bảng màu lấy từ file Figma "ClaudeMarket - App sạp (tablet và điện thoại)".
abstract final class AppColors {
  // Nền và bề mặt
  static const bg = Color(0xFFF3F6F4);
  static const surface = Color(0xFFFFFFFF);
  static const subtle = Color(0xFFF7F9F8); // ô tổng, đầu bảng
  static const rowHover = Color(0xFFF7FAF8);
  static const avatarBg = Color(0xFFEEF2F0);
  static const segmentBg = Color(0xFFE6ECE8);

  // Chữ
  static const text = Color(0xFF14201A);
  static const textSecondary = Color(0xFF55635C);
  static const textLabel = Color(0xFF3A4741);
  static const textMuted = Color(0xFF6B7872);
  static const placeholder = Color(0xFF757575);

  // Viền
  static const border = Color(0xFFDFE6E2);
  static const borderStrong = Color(0xFFCBD6D0); // ô nhập, nút phụ
  static const borderHover = Color(0xFF8FA89C);
  static const divider = Color(0xFFEDF1EF);
  static const radioBorder = Color(0xFFAEBDB5);

  // Màu chính (xanh lá)
  static const primary = Color(0xFF0D8558);
  static const primaryText = Color(0xFF0B6B47);
  static const primarySoft = Color(0xFFE6F4EC);
  static const primaryTint = Color(0xFFF1F8F4);
  static const primaryRing = Color(0xFFD5EFE2);
  static const onPrimaryMuted = Color(0xFFD7EFE3);
  static const statusDot = Color(0xFF19A06C);
  static const heroDark = Color(0xFF0B3B29);

  // Huy hiệu số và cảnh báo
  static const badge = Color(0xFFC2410C);
  static const danger = Color(0xFFB42318);
  static const dangerBorder = Color(0xFFE8B4AE);

  // Ô cần chú ý (viền cam)
  static const attentionBorder = Color(0xFFF0B48A);
  static const attentionBg = Color(0xFFFFFBF7);
  static const attentionRow = Color(0xFFFFF9F2);
  static const resultBg = Color(0xFFFFF8E6); // khối "Kết quả" ở thanh toán

  // Khung xương lúc tải
  static const skeleton = Color(0xFFE9EEEB);
  static const skeletonHighlight = Color(0xFFF6F8F7);

  static const scrim = Color(0x8010291F); // rgba(16,41,31,.5)
  static const shadow = Color(0x2910291F); // rgba(16,41,31,.16)
}

/// Kiểu chữ Inter. `lh` là chiều cao dòng tính bằng px như trong Figma.
/// Chữ số giữ bề rộng tự nhiên như Figma (không bật số đều bề rộng `tnum`,
/// vốn làm mã đơn, số tiền rộng thêm khoảng 15% và bị cắt trong bảng).
abstract final class AppText {
  static TextStyle s(
    double size, {
    FontWeight w = FontWeight.w400,
    Color c = AppColors.text,
    double? lh,
    double? ls,
  }) {
    return GoogleFonts.inter(
      fontSize: size,
      fontWeight: w,
      color: c,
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
BoxDecoration cardBorder({
  double radius = AppRadius.card,
  Color color = AppColors.border,
}) => BoxDecoration(
  borderRadius: BorderRadius.circular(radius),
  border: Border.all(color: color),
);

ThemeData buildAppTheme() {
  final base = ThemeData(
    useMaterial3: true,
    colorScheme: ColorScheme.fromSeed(
      seedColor: AppColors.primary,
      primary: AppColors.primary,
      surface: AppColors.surface,
      error: AppColors.danger,
    ),
    scaffoldBackgroundColor: AppColors.bg,
    splashFactory: InkSparkle.splashFactory,
  );
  return base.copyWith(
    textTheme: GoogleFonts.interTextTheme(
      base.textTheme,
    ).apply(bodyColor: AppColors.text, displayColor: AppColors.text),
    textSelectionTheme: const TextSelectionThemeData(
      cursorColor: AppColors.primary,
      selectionColor: AppColors.primaryRing,
      selectionHandleColor: AppColors.primary,
    ),
    dividerColor: AppColors.divider,
    // Lịch chọn ngày (lọc theo khoảng ngày): nền trắng như các hộp khác của app.
    datePickerTheme: const DatePickerThemeData(
      backgroundColor: Colors.white,
      surfaceTintColor: Colors.transparent,
      headerForegroundColor: AppColors.text,
      dividerColor: AppColors.divider,
    ),
  );
}
