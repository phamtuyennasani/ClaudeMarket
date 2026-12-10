import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../api/api_client.dart';
import '../../../core/layout.dart';
import '../../../core/riverpod.dart';
import '../../../core/theme.dart';
import '../../../data/session.dart';
import '../../../widgets/app_icon.dart';
import '../../../widgets/buttons.dart';
import '../../../widgets/display.dart';
import '../../../widgets/load_states.dart';
import '../../../widgets/modals.dart';
import '../auth_data.dart';
import 'icon_dialog.dart';

/// Kết quả hộp "Xác nhận để đăng nhập".
enum BiometricResult { matched, mismatch, usePassword }

/// A01 "Xác nhận để đăng nhập", hộp dựng theo Figma. Chỉ dùng ở các chế độ xem mẫu
/// `/dang-nhap?demo=bio...`: đăng nhập thật thì máy hiện hộp Face ID hoặc vân tay của nó.
///
/// Chạm vào ô vân tay = máy nhận đúng; giữ lâu ô vân tay = không khớp.
/// Trả về null nếu đóng hộp bằng cách bấm ra ngoài.
Future<BiometricResult?> showBiometricConfirm(BuildContext context) {
  return showCenterDialog<BiometricResult>(
    context,
    builder: (context) => const _BiometricConfirmDialog(),
  );
}

class _BiometricConfirmDialog extends ConsumerStatefulWidget {
  const _BiometricConfirmDialog();

  @override
  ConsumerState<_BiometricConfirmDialog> createState() =>
      _BiometricConfirmDialogState();
}

class _BiometricConfirmDialogState
    extends ConsumerState<_BiometricConfirmDialog> {
  bool _scanning = false;

  Future<void> _scan(BiometricResult result) async {
    if (_scanning) return;
    setState(() => _scanning = true);
    await Future<void>.delayed(AuthDemo.scanDelay);
    if (!mounted) return;
    Navigator.of(context).pop(result);
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    final s = ref.watch(sessionProvider);
    final circle = tablet ? 96.0 : 92.0;

    return Dialog(
      backgroundColor: Colors.transparent,
      elevation: 0,
      insetPadding: EdgeInsets.symmetric(
        horizontal: tablet ? 40 : 28,
        vertical: 24,
      ),
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: tablet ? 420 : 334),
        child: Container(
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(22),
            boxShadow: const [kDialogShadow],
          ),
          clipBehavior: Clip.antiAlias,
          child: SingleChildScrollView(
            padding: tablet
                ? const EdgeInsets.fromLTRB(26, 34, 26, 24)
                : const EdgeInsets.fromLTRB(20, 32, 20, 20),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Center(
                  child: Semantics(
                    button: true,
                    label: 'Chạm vào cảm biến',
                    child: Material(
                      color: AppColors.primarySoft,
                      shape: const CircleBorder(),
                      clipBehavior: Clip.antiAlias,
                      child: InkWell(
                        // Giả lập: chạm = khớp, giữ lâu = không khớp.
                        onTap: () => _scan(BiometricResult.matched),
                        onLongPress: () => _scan(BiometricResult.mismatch),
                        child: SizedBox.square(
                          dimension: circle,
                          child: Center(
                            child: _scanning
                                ? const AppSpinner(
                                    color: AppColors.primaryText,
                                    size: 34,
                                  )
                                : AppIcon(
                                    AppIcons.finger,
                                    size: tablet ? 46 : 44,
                                    color: AppColors.primaryText,
                                  ),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 21.5),
                Text(
                  'Xác nhận để đăng nhập',
                  textAlign: TextAlign.center,
                  style: AppText.s(
                    tablet ? 21 : 20,
                    w: AppText.semibold,
                    lh: tablet ? 30.5 : 29,
                  ),
                ),
                const SizedBox(height: 4),
                Padding(
                  padding: EdgeInsets.symmetric(horizontal: tablet ? 0 : 13),
                  child: Text(
                    _scanning
                        ? 'Đang xác nhận...'
                        : 'Chạm vào cảm biến vân tay hoặc nhìn vào máy.',
                    textAlign: TextAlign.center,
                    style: AppText.s(15, c: AppColors.textLabel, lh: 22),
                  ),
                ),
                const SizedBox(height: 16),
                SummaryBox(
                  emphasisSize: 15,
                  lines: [
                    SummaryLine('Tài khoản', s.staffName),
                    SummaryLine('Số điện thoại', s.phone),
                    SummaryLine('Sạp', s.stallName),
                  ],
                ),
                const SizedBox(height: 16),
                AppButton(
                  label: 'Dùng mật khẩu',
                  variant: ButtonVariant.secondary,
                  expand: true,
                  onPressed: _scanning
                      ? null
                      : () => Navigator.of(
                          context,
                        ).pop(BiometricResult.usePassword),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// A01 "Lần sau đăng nhập bằng vân tay hoặc khuôn mặt?": mời bật sau lần đăng nhập
/// bằng mật khẩu đầu tiên. Trả về true nếu bấm "Bật".
Future<bool> showBiometricOffer(BuildContext context) async {
  final tablet = isTablet(context);
  final s = context.providers.read(sessionProvider);
  final device = !tablet
      ? 'Điện thoại này'
      : defaultTargetPlatform == TargetPlatform.iOS
      ? 'iPad này'
      : 'Máy tính bảng này';

  final enable = await showCenterDialog<bool>(
    context,
    builder: (context) => IconDialog(
      icon: AppIcons.finger,
      title: 'Lần sau đăng nhập bằng vân tay hoặc khuôn mặt?',
      message:
          'Bật rồi thì trên máy này không cần gõ mật khẩu nữa. '
          'Vân tay và khuôn mặt do máy giữ, ứng dụng không lưu.',
      lines: [
        SummaryLine(
          'Tài khoản',
          tablet ? '${s.staffName}, ${s.phone}' : s.staffName,
        ),
        SummaryLine('Máy', device),
        const SummaryLine('Muốn tắt', 'Vào mục Tài khoản'),
      ],
      actions: [
        AppButton(
          label: 'Để sau',
          variant: ButtonVariant.secondary,
          onPressed: () => Navigator.of(context).pop(false),
        ),
        AppButton(
          label: 'Bật',
          onPressed: () => Navigator.of(context).pop(true),
        ),
      ],
    ),
  );

  if (enable != true || !context.mounted) return false;
  return enableBiometricWithFeedback(context);
}

/// Bật vân tay hoặc khuôn mặt cho tài khoản đang đăng nhập (máy hỏi vân tay một lần)
/// rồi báo kết quả. Trả về true nếu đã bật.
Future<bool> enableBiometricWithFeedback(BuildContext context) async {
  final BiometricOutcome outcome;
  try {
    outcome = await context.providers
        .read(sessionProvider.notifier)
        .enableBiometric();
  } on ApiException catch (e) {
    if (context.mounted) showApiError(context, e);
    return false;
  }
  if (!context.mounted) return outcome == BiometricOutcome.success;
  final (message, tone) = switch (outcome) {
    BiometricOutcome.success => (
      'Đã bật đăng nhập bằng vân tay hoặc khuôn mặt trên máy này.',
      ToastTone.success,
    ),
    BiometricOutcome.notAvailable => (
      'Máy này chưa cài vân tay hoặc khuôn mặt, hoặc chưa cho Sạp Rau Củ dùng. '
          'Vào Cài đặt của máy để bật rồi thử lại.',
      ToastTone.warn,
    ),
    BiometricOutcome.lockedOut => (
      'Máy tạm khóa vân tay vì thử sai nhiều lần. Mở khóa máy rồi thử lại.',
      ToastTone.warn,
    ),
    BiometricOutcome.failed => (
      'Không xác nhận được vân tay hoặc khuôn mặt. Chưa bật.',
      ToastTone.error,
    ),
    BiometricOutcome.error || BiometricOutcome.sessionEnded => (
      'Máy báo lỗi khi đọc vân tay hoặc khuôn mặt. Thử lại sau.',
      ToastTone.error,
    ),
    // Người dùng tự hủy: không báo gì.
    BiometricOutcome.cancelled || BiometricOutcome.usePassword => (null, null),
  };
  if (message != null) showToast(context, message, tone: tone);
  return outcome == BiometricOutcome.success;
}
