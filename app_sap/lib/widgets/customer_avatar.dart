import 'dart:typed_data';

import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../api/api_config.dart';
import 'display.dart';

/// Ô tròn đầu dòng khách: ảnh vựa chụp cho khách nếu có, không thì chữ viết tắt tên ("ÚM").
///
/// Ảnh tải từ API kèm token như ảnh sản phẩm. Đang tải hoặc tải lỗi (mất mạng, ảnh đã bị bỏ)
/// thì vẫn hiện chữ viết tắt. [bytes] là ảnh vừa chọn trên máy, chưa gửi (hộp Thêm khách).
class CustomerAvatar extends StatelessWidget {
  const CustomerAvatar({
    super.key,
    required this.initials,
    this.url,
    this.bytes,
    this.size = 38,
  });

  final String initials;

  /// `image_url` máy chủ trả; `null` khi khách chưa có ảnh.
  final String? url;
  final Uint8List? bytes;
  final double size;

  @override
  Widget build(BuildContext context) {
    final fallback = InitialsAvatar(initials, size: size);
    final local = bytes;
    final src = url;
    if (local == null && src == null) return fallback;

    // Giải mã ảnh vừa đủ cỡ ô để không giữ ảnh lớn trong bộ nhớ.
    final cache = (size * MediaQuery.devicePixelRatioOf(context)).round();
    Widget frame(BuildContext context, Widget child, int? frame, bool sync) =>
        Stack(
          fit: StackFit.expand,
          children: [
            fallback,
            AnimatedOpacity(
              opacity: frame == null ? 0 : 1,
              duration: sync
                  ? Duration.zero
                  : const Duration(milliseconds: 180),
              child: child,
            ),
          ],
        );
    Widget error(BuildContext context, Object error, StackTrace? stack) =>
        fallback;

    final Widget image;
    if (local != null) {
      image = Image.memory(
        local,
        fit: BoxFit.cover,
        cacheWidth: cache,
        frameBuilder: frame,
        errorBuilder: error,
      );
    } else {
      // Token chỉ đi kèm khi ảnh nằm trên đúng máy chủ API.
      final api = ApiClient.instance;
      final token = isApiOrigin(src!, api.baseUrl) ? api.token : null;
      image = Image.network(
        src,
        fit: BoxFit.cover,
        cacheWidth: cache,
        headers: token == null ? null : {'Authorization': 'Bearer $token'},
        frameBuilder: frame,
        errorBuilder: error,
      );
    }
    return SizedBox.square(
      dimension: size,
      child: ClipOval(child: image),
    );
  }
}
