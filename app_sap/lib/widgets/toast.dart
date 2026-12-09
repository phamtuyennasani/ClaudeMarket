import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../core/layout.dart';
import '../core/theme.dart';
import 'app_icon.dart';

/// Loại thông báo nhanh: quyết định biểu tượng và màu.
enum ToastTone {
  /// Đã làm xong việc ("Đã lưu giá báo...").
  success,

  /// Nhắc nhẹ, không phải lỗi ("Giá báo chưa đổi.").
  info,

  /// Cần sửa trước khi làm tiếp ("Còn Su su chưa kiểm...").
  warn,

  /// Không làm được ("Không đọc được tệp đã chọn.", lỗi từ máy chủ).
  error,
}

/// Thông báo nhanh: thẻ trắng trượt xuống từ đầu màn, tự ẩn sau vài giây.
///
/// Đặt ở đầu màn để không che nút dưới cùng và bàn phím. Điện thoại rộng hết màn
/// (cách lề 16), tablet ở giữa, rộng tối đa 460. Chạm hoặc vuốt lên để ẩn sớm.
/// Mỗi lúc chỉ có một thông báo: thông báo mới thay thông báo cũ.
///
/// Không truyền [tone] thì đoán theo câu: "Đã ..." là [ToastTone.success],
/// "Không ..." là [ToastTone.error], còn lại là [ToastTone.info].
void showToast(BuildContext context, String message, {ToastTone? tone}) {
  final overlay = Overlay.maybeOf(context, rootOverlay: true);
  if (overlay == null) return;
  _current?.remove();

  final toast = _ShownToast();
  toast.entry = OverlayEntry(
    builder: (_) => _ToastHost(
      message: message,
      tone: tone ?? _guessTone(message),
      onClosed: toast.remove,
    ),
  );
  _current = toast;
  overlay.insert(toast.entry);
}

/// Thông báo đang hiện. Gỡ được ngay cả khi lớp phủ chưa kịp dựng nó
/// (hai lần gọi liền nhau), và không gỡ hai lần.
class _ShownToast {
  late final OverlayEntry entry;
  bool _removed = false;

  void remove() {
    if (identical(_current, this)) _current = null;
    if (_removed) return;
    _removed = true;
    entry.remove();
  }
}

_ShownToast? _current;

ToastTone _guessTone(String message) {
  if (message.startsWith('Đã ')) return ToastTone.success;
  if (message.startsWith('Không ')) return ToastTone.error;
  return ToastTone.info;
}

/// Thời gian hiện: đủ để đọc hết câu, từ 2,5 tới 6 giây.
Duration _visibleFor(String message) => Duration(
  milliseconds: math.min(6000, math.max(2500, 1200 + message.length * 45)),
);

class _ToastHost extends StatefulWidget {
  const _ToastHost({
    required this.message,
    required this.tone,
    required this.onClosed,
  });

  final String message;
  final ToastTone tone;
  final VoidCallback onClosed;

  @override
  State<_ToastHost> createState() => _ToastHostState();
}

class _ToastHostState extends State<_ToastHost>
    with SingleTickerProviderStateMixin {
  late final AnimationController _anim = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 240),
    reverseDuration: const Duration(milliseconds: 180),
  )..forward();
  late final _curve = CurvedAnimation(
    parent: _anim,
    curve: Curves.easeOutCubic,
    reverseCurve: Curves.easeInCubic,
  );
  Timer? _timer;
  bool _closing = false;

  @override
  void initState() {
    super.initState();
    _timer = Timer(_visibleFor(widget.message), _close);
  }

  Future<void> _close() async {
    if (_closing) return;
    _closing = true;
    _timer?.cancel();
    await _anim.reverse();
    if (mounted) widget.onClosed();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _curve.dispose();
    _anim.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final top = MediaQuery.paddingOf(context).top + (tablet ? 16 : 8);
    return Positioned(
      top: top,
      left: 16,
      right: 16,
      child: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: BoxConstraints(maxWidth: tablet ? 460 : double.infinity),
          child: FadeTransition(
            opacity: _curve,
            child: SlideTransition(
              position: Tween(
                begin: const Offset(0, -0.4),
                end: Offset.zero,
              ).animate(_curve),
              child: GestureDetector(
                onTap: _close,
                onVerticalDragEnd: (d) {
                  if ((d.primaryVelocity ?? 0) < 0) _close();
                },
                child: _ToastCard(message: widget.message, tone: widget.tone),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _ToastCard extends StatelessWidget {
  const _ToastCard({required this.message, required this.tone});

  final String message;
  final ToastTone tone;

  @override
  Widget build(BuildContext context) {
    final (bg, fg, icon) = switch (tone) {
      ToastTone.success => (
        AppColors.primarySoft,
        AppColors.primary,
        AppIcons.check,
      ),
      ToastTone.info => (
        AppColors.avatarBg,
        AppColors.textLabel,
        AppIcons.info,
      ),
      ToastTone.warn => (
        const Color(0xFFFFF4E0),
        const Color(0xFFB45309),
        AppIcons.alert,
      ),
      ToastTone.error => (
        const Color(0xFFFDECEC),
        AppColors.danger,
        AppIcons.alert,
      ),
    };
    return Semantics(
      liveRegion: true,
      container: true,
      child: Material(
        type: MaterialType.transparency,
        child: Container(
          padding: const EdgeInsets.fromLTRB(12, 12, 16, 12),
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
            boxShadow: const [
              BoxShadow(
                color: AppColors.shadow,
                blurRadius: 24,
                offset: Offset(0, 8),
              ),
            ],
          ),
          child: Row(
            children: [
              Container(
                width: 32,
                height: 32,
                alignment: Alignment.center,
                decoration: BoxDecoration(color: bg, shape: BoxShape.circle),
                child: AppIcon(icon, size: 18, color: fg),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  message,
                  maxLines: 4,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.s(14.5, w: AppText.medium, lh: 20.5),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
