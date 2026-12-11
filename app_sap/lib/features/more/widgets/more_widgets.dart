import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../../../core/riverpod.dart';
import '../../../core/theme.dart';
import '../../../data/offline/outbox.dart';
import '../../../data/session.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/modals.dart';
import '../more_data.dart';

/// Màu riêng của nhóm, lấy từ bảng màu đang dùng (sáng hoặc tối).
abstract final class MoreColors {
  /// Cột doanh thu của ca đang mở (#8FCDB1).
  static Color get barOpen => AppColors.barOpen;

  /// Nền dòng thông báo chưa đọc trên điện thoại (#F7FBF9).
  static Color get unreadPhone => AppColors.unreadPhone;

  /// Nền dòng thông báo chưa đọc trên tablet (#FBFDFC).
  static Color get unreadTablet => AppColors.unreadTablet;

  /// Bóng núm công tắc: rgba(16,41,31,.3).
  static const knobShadow = Color(0x4D10291F);
}

/// Hỏi lại rồi đăng xuất, về màn đăng nhập.
Future<void> confirmLogout(BuildContext context) async {
  // Lấy trước khi mở hộp: lúc bấm xong, màn gọi hàm này có thể đã đóng.
  final providers = context.providers;
  final waiting = providers.read(outboxCountsProvider);
  final open = waiting.pending + waiting.failed;
  if (providers.read(sessionProvider).biometricEnabled) {
    final lock = await _askLockOrSignOut(context, open: open);
    if (lock == null || !context.mounted) return;
    final session = providers.read(sessionProvider.notifier);
    if (lock) {
      session.lock();
    } else {
      await session.signOut();
    }
    return;
  }
  final ok = await showConfirm(
    context,
    title: 'Đăng xuất khỏi máy này?',
    message:
        'Lần sau mở app phải nhập lại số điện thoại và mật khẩu. '
        'Đơn đã lưu và ca đang mở không bị ảnh hưởng.'
        '${open > 0 ? ' Máy còn $open giao dịch lưu lúc mất mạng chưa gửi: chúng vẫn nằm trên máy và chỉ gửi khi bạn đăng nhập lại trên máy này.' : ''}',
    confirmLabel: 'Đăng xuất',
    confirmIcon: AppIcons.logout,
    danger: true,
  );
  if (!ok || !context.mounted) return;
  // Router tự đưa về màn đăng nhập khi phiên kết thúc.
  await providers.read(sessionProvider.notifier).signOut();
}

/// Đã bật vân tay: hỏi "Khóa app" (true, mở lại bằng vân tay) hay "Đăng xuất hẳn" (false).
/// Đóng hộp thì trả về null. [open]: số giao dịch lưu lúc mất mạng chưa gửi, để nhắc.
Future<bool?> _askLockOrSignOut(BuildContext context, {int open = 0}) {
  return showAppModal<bool>(
    context,
    title: 'Đăng xuất khỏi máy này?',
    tabletWidth: 520,
    builder: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Vân tay hoặc khuôn mặt đang bật trên máy này.',
          style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
        ),
        const SizedBox(height: 14),
        const _LogoutChoice(
          title: 'Khóa app',
          text:
              'Lần sau mở bằng vân tay hoặc khuôn mặt, không cần gõ mật khẩu.',
        ),
        const SizedBox(height: 10),
        const _LogoutChoice(
          title: 'Đăng xuất hẳn',
          text:
              'Lần sau phải nhập mật khẩu. Chọn khi đưa máy cho người khác dùng.',
        ),
        const SizedBox(height: 14),
        Text(
          'Đơn đã lưu và ca đang mở không bị ảnh hưởng.'
          '${open > 0 ? ' Máy còn $open giao dịch lưu lúc mất mạng chưa gửi: chúng vẫn nằm trên máy và chỉ gửi khi bạn mở lại hoặc đăng nhập lại trên máy này.' : ''}',
          style: AppText.s(13.5, c: AppColors.textMuted, lh: 20),
        ),
      ],
    ),
    footer: (context) => ModalFooter(
      actions: [
        AppButton(
          label: 'Đăng xuất hẳn',
          icon: AppIcons.logout,
          variant: ButtonVariant.danger,
          onPressed: () => Navigator.of(context).pop(false),
        ),
        AppButton(
          label: 'Khóa app',
          icon: AppIcons.lock,
          onPressed: () => Navigator.of(context).pop(true),
        ),
      ],
    ),
  );
}

/// Một lựa chọn trong hộp "Đăng xuất khỏi máy này?": tên in đậm, giải thích bên dưới.
class _LogoutChoice extends StatelessWidget {
  const _LogoutChoice({required this.title, required this.text});
  final String title;
  final String text;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(title, style: AppText.s(15, w: AppText.semibold, lh: 21)),
      Text(text, style: AppText.s(14, c: AppColors.textSecondary, lh: 20)),
    ],
  );
}

/// Nút viền đỏ "Đăng xuất khỏi máy này".
class LogoutButton extends StatelessWidget {
  const LogoutButton({super.key});

  @override
  Widget build(BuildContext context) => AppButton(
    label: 'Đăng xuất khỏi máy này',
    icon: AppIcons.logout,
    variant: ButtonVariant.danger,
    expand: true,
    onPressed: () => confirmLogout(context),
  );
}

/// Khung trống I07, I08: vòng tròn xám, tiêu đề, mô tả.
/// Cỡ chữ theo Figma khác [EmptyState] chung nên dựng riêng.
class MoreEmptyState extends StatelessWidget {
  const MoreEmptyState({
    super.key,
    required this.icon,
    required this.title,
    required this.message,
    required this.tablet,
    this.messageWidth,
  });

  final AppIcons icon;
  final String title;
  final String message;
  final bool tablet;
  final double? messageWidth;

  @override
  Widget build(BuildContext context) {
    final circle = tablet ? 72.0 : 68.0;
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: circle,
              height: circle,
              decoration: BoxDecoration(
                color: AppColors.avatarBg,
                shape: BoxShape.circle,
              ),
              alignment: Alignment.center,
              child: AppIcon(
                icon,
                size: tablet ? 32 : 30,
                color: AppColors.textLabel,
              ),
            ),
            const SizedBox(height: 16),
            Text(
              title,
              textAlign: TextAlign.center,
              style: tablet
                  ? AppText.s(19, w: AppText.semibold, lh: 27.5)
                  : AppText.s(18, w: AppText.semibold, lh: 23.5),
            ),
            const SizedBox(height: 7.5),
            ConstrainedBox(
              constraints: BoxConstraints(
                maxWidth: messageWidth ?? (tablet ? 440 : 290),
              ),
              child: Text(
                message,
                textAlign: TextAlign.center,
                style: tablet
                    ? AppText.s(15, c: AppColors.textSecondary, lh: 22.5)
                    : AppText.s(14.5, c: AppColors.textSecondary, lh: 22),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Công tắc bật/tắt 54 × 32 (vân tay hoặc khuôn mặt).
class MoreSwitch extends StatelessWidget {
  const MoreSwitch({
    super.key,
    required this.value,
    required this.onChanged,
    this.semanticLabel,
  });

  final bool value;

  /// `null`: công tắc mờ đi, không bấm được (ví dụ bản cài chưa có thông báo đẩy, đang lưu).
  final ValueChanged<bool>? onChanged;
  final String? semanticLabel;

  @override
  Widget build(BuildContext context) {
    final onChanged = this.onChanged;
    return Semantics(
      toggled: value,
      label: semanticLabel,
      button: true,
      enabled: onChanged != null,
      child: GestureDetector(
        onTap: onChanged == null ? null : () => onChanged(!value),
        behavior: HitTestBehavior.opaque,
        child: AnimatedOpacity(
          duration: const Duration(milliseconds: 160),
          opacity: onChanged == null ? 0.5 : 1,
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 160),
            width: 54,
            height: 32,
            padding: const EdgeInsets.all(3),
            decoration: BoxDecoration(
              color: value ? AppColors.primary : AppColors.radioBorder,
              borderRadius: BorderRadius.circular(16),
            ),
            child: AnimatedAlign(
              duration: const Duration(milliseconds: 160),
              curve: Curves.easeOut,
              alignment: value ? Alignment.centerRight : Alignment.centerLeft,
              child: Container(
                width: 26,
                height: 26,
                decoration: const BoxDecoration(
                  color: Colors.white,
                  shape: BoxShape.circle,
                  boxShadow: [
                    BoxShadow(
                      color: MoreColors.knobShadow,
                      offset: Offset(0, 1),
                      blurRadius: 2,
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Biểu đồ cột "Doanh thu theo ca" (triệu đồng), dựng bằng widget.
///
/// Ít cột (≤ 12) thì ghi số trên đầu cột và ngày dưới mọi cột;
/// nhiều cột (30 ngày) thì bỏ số và chỉ ghi ngày cách 7 cột một lần.
class ReportBarChart extends StatelessWidget {
  const ReportBarChart({
    super.key,
    required this.bars,
    required this.tablet,
    this.maxValue,
    this.plotHeight,
  });

  final List<ReportBar> bars;
  final bool tablet;

  /// Chiều cao vùng cột; mặc định 150 (tablet) hoặc 140 (điện thoại).
  final double? plotHeight;

  /// Đỉnh thang (đồng); mặc định là cột cao nhất.
  final int? maxValue;

  @override
  Widget build(BuildContext context) {
    final plotHeight = this.plotHeight ?? (tablet ? 150.0 : 140.0);
    final valueStyle = AppText.s(
      tablet ? 12.5 : 11.5,
      w: AppText.semibold,
      lh: tablet ? 18 : 16.5,
    );
    final axisStyle = AppText.s(
      tablet ? 12.5 : 11.5,
      c: AppColors.textSecondary,
      lh: tablet ? 18 : 16.5,
    );
    final labelHeight = tablet ? 18.0 : 16.5;
    final maxBarWidth = tablet ? 40.5 : 27.5;
    final showValues = bars.length <= 12;
    // Cột cao nhất chiếm khoảng 78% vùng cột (Figma), chừa chỗ ghi số trên đầu.
    final topRoom = showValues
        ? math.max(labelHeight + 4.5 + 10, plotHeight * 0.22)
        : 8.0;
    final top = bars.isEmpty ? 0 : bars.map((b) => b.revenue).reduce(math.max);
    // Thang tối thiểu 1 để không chia cho 0 khi mọi ca chưa có doanh thu.
    final scaleMax = math.max(math.max(maxValue ?? top, top), 1);

    return LayoutBuilder(
      builder: (context, box) {
        final n = math.max(bars.length, 1);
        final colWidth = box.maxWidth / n;
        final barWidth = math.min(
          colWidth * (showValues ? 0.58 : 0.66),
          maxBarWidth,
        );
        final barMaxHeight = plotHeight - topRoom;

        bool showAxis(int i) => showValues || (bars.length - 1 - i) % 7 == 0;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Container(
              height: plotHeight + 1,
              decoration: BoxDecoration(
                border: Border(
                  bottom: BorderSide(color: AppColors.borderStrong),
                ),
              ),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  for (final b in bars)
                    SizedBox(
                      width: colWidth,
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.end,
                        children: [
                          if (showValues) ...[
                            Text(b.value, maxLines: 1, style: valueStyle),
                            const SizedBox(height: 4.5),
                          ],
                          Container(
                            width: barWidth,
                            height: math.max(
                              2,
                              b.revenue / scaleMax * barMaxHeight,
                            ),
                            decoration: BoxDecoration(
                              color: b.open
                                  ? MoreColors.barOpen
                                  : AppColors.primary,
                              borderRadius: BorderRadius.vertical(
                                top: Radius.circular(math.min(5, barWidth / 2)),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(height: 5.5),
            SizedBox(
              height: labelHeight,
              child: Stack(
                clipBehavior: Clip.none,
                children: [
                  for (var i = 0; i < bars.length; i++)
                    if (showAxis(i))
                      Positioned(
                        left: colWidth * i + colWidth / 2 - 30,
                        width: 60,
                        top: 0,
                        child: Text(
                          bars[i].date,
                          textAlign: TextAlign.center,
                          maxLines: 1,
                          style: axisStyle,
                        ),
                      ),
                ],
              ),
            ),
          ],
        );
      },
    );
  }
}
