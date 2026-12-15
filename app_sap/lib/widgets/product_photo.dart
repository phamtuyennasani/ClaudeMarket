import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../api/api_config.dart';
import '../core/theme.dart';
import 'app_icon.dart';

/// Ảnh sản phẩm thương lái tải lên ở CRM, lấp đầy khung (cắt mép nếu khác tỉ lệ).
///
/// Ảnh tải từ API kèm token như các lệnh khác. Chưa có ảnh, đang tải hoặc tải lỗi (mất mạng,
/// ảnh đã bị xóa) thì hiện ô màu có chữ cái đầu của tên sản phẩm, như ghi chú ở ngăn Thêm sản phẩm
/// (N03) của CRM. Không có tên thì hiện nền nhạt có hình lá.
class ProductPhoto extends StatelessWidget {
  const ProductPhoto({
    super.key,
    required this.url,
    this.name,
    this.iconSize = 26,
  });

  /// `image_url` máy chủ trả; `null` khi sản phẩm chưa có ảnh.
  final String? url;

  /// Tên sản phẩm, để vẽ ô chữ cái khi chưa có ảnh.
  final String? name;
  final double iconSize;

  /// Cặp nền và chữ của ô chữ cái, cùng bộ với CRM (`ProductThumb.vue`), bỏ màu đỏ để không lẫn
  /// với báo lỗi.
  /// Lấy từ bảng màu đang dùng nên giao diện tối có cặp màu tối.
  static List<(Color, Color)> get _tones => [
    (AppColors.primarySoft, AppColors.primaryText),
    (AppColors.tealBg, AppColors.tealText),
    (AppColors.blueBg, AppColors.blueText),
    (AppColors.orangeBg, AppColors.orangeText),
    (AppColors.warnBg, AppColors.warnText),
    (AppColors.purpleBg, AppColors.purpleText),
  ];

  /// Màu chọn theo tổng mã các chữ của tên, như CRM, nên một sản phẩm cùng màu ở hai nơi.
  static (Color, Color) toneOf(String name) {
    var sum = 0;
    for (final rune in name.trim().runes) {
      sum += rune;
    }
    return _tones[sum % _tones.length];
  }

  /// Chữ cái đầu của tên, viết hoa: "Cà tím" thành "C".
  static String letterOf(String name) {
    final runes = name.trim().runes;
    return runes.isEmpty ? '' : String.fromCharCode(runes.first).toUpperCase();
  }

  Widget _placeholder(double side) {
    final text = name?.trim() ?? '';
    if (text.isEmpty) {
      return ColoredBox(
        color: AppColors.primaryTint,
        child: Center(
          child: AppIcon(
            AppIcons.leaf,
            size: iconSize,
            color: AppColors.primaryRing,
          ),
        ),
      );
    }
    final (bg, fg) = toneOf(text);
    return ColoredBox(
      color: bg,
      child: Center(
        child: Text(
          letterOf(text),
          textScaler: TextScaler.noScaling,
          style: AppText.s(
            (side * 0.4).roundToDouble(),
            w: AppText.semibold,
            c: fg,
            lh: (side * 0.4).roundToDouble(),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, box) {
        final side = box.biggest.shortestSide.isFinite
            ? box.biggest.shortestSide
            : iconSize / 0.45;
        final placeholder = _placeholder(side);
        final src = url;
        if (src == null) return placeholder;

        // Giải mã ảnh vừa đủ cỡ khung để không giữ ảnh lớn trong bộ nhớ.
        // Token chỉ đi kèm khi ảnh nằm trên đúng máy chủ API.
        final api = ApiClient.instance;
        final token = isApiOrigin(src, api.baseUrl) ? api.token : null;
        final ratio = MediaQuery.devicePixelRatioOf(context);
        final width = box.maxWidth.isFinite
            ? (box.maxWidth * ratio).round()
            : null;
        return Image.network(
          src,
          fit: BoxFit.cover,
          width: double.infinity,
          height: double.infinity,
          cacheWidth: width,
          headers: token == null ? null : {'Authorization': 'Bearer $token'},
          frameBuilder: (context, child, frame, sync) => Stack(
            fit: StackFit.expand,
            children: [
              placeholder,
              AnimatedOpacity(
                opacity: frame == null ? 0 : 1,
                duration: sync
                    ? Duration.zero
                    : const Duration(milliseconds: 180),
                child: child,
              ),
            ],
          ),
          errorBuilder: (context, error, stack) => placeholder,
        );
      },
    );
  }
}

/// Ảnh vuông nhỏ đứng đầu dòng sản phẩm: 40 ở đơn, phiếu nhập, tồn kho, chốt ca và báo cáo,
/// lớn hơn ở màn Bán hàng. Chưa có ảnh thì hiện ô màu có chữ cái đầu của tên để các dòng thẳng hàng.
class ProductThumb extends StatelessWidget {
  const ProductThumb({
    super.key,
    required this.name,
    required this.url,
    this.size = 40,
    this.radius = 10,
  });

  final String name;
  final String? url;
  final double size;
  final double radius;

  @override
  Widget build(BuildContext context) {
    return SizedBox.square(
      dimension: size,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(radius),
        child: ProductPhoto(
          url: url,
          name: name,
          iconSize: (size * 0.45).roundToDouble(),
        ),
      ),
    );
  }
}

/// Ảnh sản phẩm đầu dòng và phần chữ bên phải (tên, dòng phụ), căn giữa theo chiều dọc.
/// Đặt trong chỗ có bề rộng giới hạn (ô bảng, `Expanded`).
class ThumbRow extends StatelessWidget {
  const ThumbRow({
    super.key,
    required this.name,
    required this.url,
    required this.child,
    this.size = 40,
    this.radius = 10,
    this.gap = 12,
  });

  final String name;
  final String? url;
  final Widget child;
  final double size;
  final double radius;
  final double gap;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        ProductThumb(name: name, url: url, size: size, radius: radius),
        SizedBox(width: gap),
        Expanded(child: child),
      ],
    );
  }
}
