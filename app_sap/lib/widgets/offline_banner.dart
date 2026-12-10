import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/theme.dart';
import '../data/offline/network.dart';
import '../data/offline/outbox.dart';
import '../data/offline/sync.dart';
import '../data/session.dart';
import 'app_icon.dart';

/// Màu nền dải "Mất kết nối mạng" (Figma A07: #8F1D14).
const kOfflineBannerBg = Color(0xFF8F1D14);

/// Viền nút trên dải mất mạng: trắng 60%.
const kOfflineButtonBorder = Color(0x99FFFFFF);

/// Đường dẫn màn Chờ gửi.
const kPendingPath = '/cho-gui';

/// Dải đỏ "Mất kết nối mạng" (A07). Điện thoại: hai dòng dưới đầu trang; tablet: một dòng.
class OfflineBanner extends StatelessWidget {
  const OfflineBanner({
    super.key,
    required this.message,
    this.onRetry,
    this.actionLabel = 'Thử lại',
  });

  final String message;
  final VoidCallback? onRetry;
  final String actionLabel;

  @override
  Widget build(BuildContext context) => _Strip(
    bg: kOfflineBannerBg,
    fg: Colors.white,
    border: kOfflineButtonBorder,
    icon: AppIcons.wifiOff,
    message: message,
    actionLabel: actionLabel,
    onAction: onRetry,
  );
}

/// Dải báo dưới đầu trang của mọi màn sau đăng nhập (đặt trong `AppPage`):
///
/// - mất mạng: dải đỏ, vẫn bán và thu nợ được, có mạng app tự gửi;
/// - có giao dịch máy chủ không nhận: dải vàng "cần xem lại";
/// - có mạng mà còn giao dịch chờ: dải xanh "đang gửi".
///
/// Mọi thứ bình thường thì không hiện gì. Bấm nút trên dải để mở màn Chờ gửi.
class SyncBanner extends ConsumerWidget {
  const SyncBanner({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!ref.watch(sessionProvider.select((s) => s.loggedIn))) {
      return const SizedBox.shrink();
    }
    final online = ref.watch(networkProvider);
    final counts = ref.watch(outboxCountsProvider);
    final sending = ref.watch(syncProvider.select((s) => s.sending));
    final open = counts.pending + counts.failed;
    void view() => context.push(kPendingPath);

    if (!online) {
      // Không có gì chờ gửi thì không có nút: màn đang mở có nút "Thử lại" của nó, và app tự
      // hỏi lại máy chủ mỗi 15 giây.
      return open > 0
          ? OfflineBanner(
              message:
                  'Mất kết nối mạng. $open giao dịch đang lưu trên máy, có mạng app tự gửi.',
              actionLabel: 'Xem',
              onRetry: view,
            )
          : const _Strip(
              bg: kOfflineBannerBg,
              fg: Colors.white,
              border: kOfflineButtonBorder,
              icon: AppIcons.wifiOff,
              message:
                  'Mất kết nối mạng. Vẫn bán và thu nợ được, có mạng app tự gửi.',
            );
    }
    if (counts.failed > 0) {
      return _Strip(
        bg: AppColors.cautionBg,
        fg: AppColors.cautionText,
        border: AppColors.cautionText.withValues(alpha: 0.5),
        icon: AppIcons.alert,
        message:
            '${counts.failed} giao dịch lúc mất mạng chưa gửi được, cần xem lại.',
        actionLabel: 'Xem',
        onAction: view,
      );
    }
    if (counts.pending > 0) {
      return _Strip(
        bg: AppColors.blueBg,
        fg: AppColors.blueInk,
        border: AppColors.blueInk.withValues(alpha: 0.5),
        icon: AppIcons.history,
        message: sending
            ? 'Đang gửi ${counts.pending} giao dịch lúc mất mạng...'
            : '${counts.pending} giao dịch đang chờ gửi.',
        actionLabel: 'Xem',
        onAction: view,
      );
    }
    // Người dùng máy trước đó còn giao dịch chưa gửi: app không gửi thay được, nhưng người
    // đang dùng máy phải biết để nhắc người kia đăng nhập lại.
    final others = ref.watch(outboxDeviceProvider).others.length;
    if (others > 0) {
      return _Strip(
        bg: AppColors.cautionBg,
        fg: AppColors.cautionText,
        border: AppColors.cautionText.withValues(alpha: 0.5),
        icon: AppIcons.alert,
        message: 'Máy còn $others giao dịch chưa gửi của tài khoản khác.',
        actionLabel: 'Xem',
        onAction: view,
      );
    }
    return const SizedBox.shrink();
  }
}

/// "Trần Thị Mai" hoặc "Trần Thị Mai, Lê Văn Tâm": tên những người còn giao dịch chưa gửi
/// trên máy. Giao dịch lưu bằng bản app cũ không có tên thì bỏ qua.
String outboxOwners(Iterable<OutboxOp> ops) =>
    {for (final o in ops) ?o.userName}.where((n) => n.isNotEmpty).join(', ');

class _Strip extends StatelessWidget {
  const _Strip({
    required this.bg,
    required this.fg,
    required this.border,
    required this.icon,
    required this.message,
    this.actionLabel,
    this.onAction,
  });

  final Color bg;
  final Color fg;
  final Color border;
  final AppIcons icon;
  final String message;

  /// Nút bên phải; `null` là không có nút.
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Container(
      color: bg,
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 10.5),
      child: Row(
        children: [
          AppIcon(icon, size: 18, color: fg),
          const SizedBox(width: 10),
          Expanded(
            child: Text(message, style: AppText.s(13.5, c: fg, lh: 18)),
          ),
          if (actionLabel case final label?) ...[
            const SizedBox(width: 10),
            SizedBox(
              height: 36,
              child: Material(
                color: Colors.transparent,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(9),
                  side: BorderSide(color: border),
                ),
                clipBehavior: Clip.antiAlias,
                child: InkWell(
                  onTap: onAction,
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 13),
                    child: Center(
                      widthFactor: 1,
                      child: Text(
                        label,
                        style: AppText.s(
                          13.5,
                          w: AppText.semibold,
                          c: fg,
                          lh: 18,
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}
