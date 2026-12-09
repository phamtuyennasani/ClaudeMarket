import 'package:flutter/material.dart';

import '../../../core/theme.dart';
import '../../../widgets/app_icon.dart';

/// Màu riêng của khối ảnh đăng nhập (không có trong AppColors).
abstract final class _HeroColors {
  /// Dòng "Ứng dụng của sạp" trên tablet.
  static const subtitleTablet = Color(0xFFE3F4EB);

  /// Đoạn mô tả và dòng ghi chú có khiên trên tablet.
  static const body = Color(0xFFE9F5EF);

  /// Viền trên của dòng ghi chú: trắng 30%.
  static const rule = Color(0x4DFFFFFF);

  /// Lớp phủ tối điện thoại: rgba(6,26,18,.66) → .42 (45%) → .74.
  static const phoneGradient = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [Color(0xA8061A12), Color(0x6B061A12), Color(0xBD061A12)],
    stops: [0, 0.45, 1],
  );

  /// Lớp phủ tối tablet: rgba(6,26,18,.64) → .14 (26%) → .2 (50%) → .88.
  static const tabletGradient = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [
      Color(0xA3061A12),
      Color(0x24061A12),
      Color(0x33061A12),
      Color(0xE0061A12),
    ],
    stops: [0, 0.26, 0.5, 1],
  );
}

const _imageAsset = 'assets/images/auth_market.png';

/// Ảnh chợ (lớp "auth-market 1", 1024 × 1536) đặt nguyên cỡ như Figma, cắt theo khung.
/// [alignment] tính từ vị trí lớp ảnh trong khung Figma để giữ đúng phần ảnh được thấy.
class _MarketPhoto extends StatelessWidget {
  const _MarketPhoto({required this.alignment});
  final Alignment alignment;

  @override
  Widget build(BuildContext context) {
    return ClipRect(
      child: OverflowBox(
        minWidth: 1024,
        maxWidth: 1024,
        minHeight: 1536,
        maxHeight: 1536,
        alignment: alignment,
        child: Opacity(
          opacity: 0.8,
          child: Image.asset(
            _imageAsset,
            width: 1024,
            height: 1536,
            fit: BoxFit.cover,
          ),
        ),
      ),
    );
  }
}

/// Khối nền: màu #0B3B29, lớp phủ gradient, rồi ảnh mờ 0.8 (thứ tự lớp như Figma).
class _HeroBackground extends StatelessWidget {
  const _HeroBackground({required this.gradient, required this.photoAlignment});
  final Gradient gradient;
  final Alignment photoAlignment;

  @override
  Widget build(BuildContext context) {
    return Stack(
      fit: StackFit.expand,
      children: [
        const ColoredBox(color: AppColors.heroDark),
        DecoratedBox(decoration: BoxDecoration(gradient: gradient)),
        _MarketPhoto(alignment: photoAlignment),
      ],
    );
  }
}

/// Ô lá trắng 46 × 46 và tên "Đầu mối rau củ / Ứng dụng của sạp".
class _Brand extends StatelessWidget {
  const _Brand({required this.tablet});
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Container(
          width: 46,
          height: 46,
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(13),
          ),
          alignment: Alignment.center,
          child: const AppIcon(
            AppIcons.leaf,
            size: 24,
            color: AppColors.primary,
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                'Đầu mối rau củ',
                style: AppText.s(
                  tablet ? 18 : 17,
                  w: AppText.semibold,
                  c: Colors.white,
                  lh: tablet ? 22.5 : 21.5,
                ),
              ),
              Text(
                'Ứng dụng của sạp',
                style: AppText.s(
                  tablet ? 13.5 : 13,
                  c: tablet
                      ? _HeroColors.subtitleTablet
                      : AppColors.onPrimaryMuted,
                  lh: tablet ? 17 : 16.5,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Khối ảnh trên cùng của màn đăng nhập điện thoại (cao 227.5 kể cả thanh trạng thái).
class LoginHeroPhone extends StatelessWidget {
  const LoginHeroPhone({super.key, required this.topInset});

  /// Chiều cao thanh trạng thái của máy; ảnh tràn lên dưới thanh này.
  final double topInset;

  @override
  Widget build(BuildContext context) {
    return Stack(
      fit: StackFit.expand,
      children: [
        // Lớp ảnh ở left -251, top -637 trong khung 390 × 227.5.
        const _HeroBackground(
          gradient: _HeroColors.phoneGradient,
          photoAlignment: Alignment(-0.208, -0.026),
        ),
        Padding(
          padding: EdgeInsets.fromLTRB(24, topInset + 18, 24, 0),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const _Brand(tablet: false),
              const SizedBox(height: 22),
              Text(
                'Bán hàng, nhận hàng và chốt ca ngay tại sạp',
                style: AppText.s(
                  19,
                  w: AppText.semibold,
                  c: Colors.white,
                  lh: 25.5,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Khối ảnh bên trái của màn đăng nhập tablet (rộng 500, bo 22).
class LoginHeroTablet extends StatelessWidget {
  const LoginHeroTablet({super.key});

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(AppRadius.sheet),
      child: Stack(
        fit: StackFit.expand,
        children: [
          // Lớp ảnh ở left -318, top -378 trong khung 500 × 792.
          const _HeroBackground(
            gradient: _HeroColors.tabletGradient,
            photoAlignment: Alignment(0.214, 0.016),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(34, 30, 34, 28),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const _Brand(tablet: true),
                const Spacer(),
                Text(
                  'Bán hàng, nhận hàng và chốt ca ngay tại sạp',
                  style: AppText.s(
                    30,
                    w: AppText.semibold,
                    c: Colors.white,
                    lh: 36.5,
                    ls: -0.6,
                  ),
                ),
                const SizedBox(height: 12),
                Text(
                  'Mọi thao tác cần có mạng. Số liệu của sạp được gửi về đầu mối sau mỗi lần lưu.',
                  style: AppText.s(15, c: _HeroColors.body, lh: 24),
                ),
                const SizedBox(height: 22.5),
                Container(
                  decoration: const BoxDecoration(
                    border: Border(top: BorderSide(color: _HeroColors.rule)),
                  ),
                  padding: const EdgeInsets.only(top: 15.5),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Padding(
                        padding: EdgeInsets.only(top: 0.5),
                        child: AppIcon(
                          AppIcons.shield,
                          size: 20,
                          color: _HeroColors.body,
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(
                          'Mỗi thao tác ghi theo tài khoản đang đăng nhập trên máy.',
                          style: AppText.s(13.5, c: _HeroColors.body, lh: 19.5),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
