import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/appearance.dart';
import '../../data/push/push_controller.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../auth/widgets/biometric_dialogs.dart';
import 'more_api.dart';
import 'more_data.dart';
import 'widgets/more_widgets.dart';

/// G03 Tài khoản: thông tin nhân viên và các máy đang đăng nhập (từ phiên, `GET /me`),
/// vân tay hoặc khuôn mặt (máy hỏi vân tay khi bật), bật, tắt nhận thông báo đẩy trên máy này,
/// giao diện sáng, tối hoặc tự động (lưu trong máy), đổi mật khẩu (`PUT /me/password`), đăng xuất
/// máy khác (`DELETE /me/devices/{id}`), đăng xuất máy này.
class AccountScreen extends ConsumerStatefulWidget {
  const AccountScreen({super.key});

  @override
  ConsumerState<AccountScreen> createState() => _AccountScreenState();
}

class _AccountScreenState extends ConsumerState<AccountScreen> {
  SessionNotifier get _session => ref.read(sessionProvider.notifier);

  /// Máy khác đang được đăng xuất (nút đang quay).
  int? _signingOut;

  /// Đang bật hoặc tắt vân tay (máy đang hỏi vân tay, đang gọi máy chủ).
  bool _biometricBusy = false;

  /// Đang bật hoặc tắt thông báo đẩy (máy đang hỏi quyền, đang gọi máy chủ).
  bool _pushBusy = false;

  @override
  void initState() {
    super.initState();
    // Người dùng có thể vừa đổi quyền thông báo trong Cài đặt của máy: đọc lại để dòng mô tả đúng.
    unawaited(ref.read(pushControllerProvider).sync());
  }

  Future<void> _setPush(bool value) async {
    if (_pushBusy) return;
    setState(() => _pushBusy = true);
    try {
      final result = await ref.read(pushControllerProvider).setWanted(value);
      if (!mounted) return;
      switch (result) {
        case PushToggleResult.on:
          showToast(context, 'Đã bật thông báo đẩy trên máy này.');
        case PushToggleResult.off:
          showToast(
            context,
            'Đã tắt thông báo đẩy. Thông báo vẫn có trong mục Thông báo.',
          );
        case PushToggleResult.blocked:
          showToast(
            context,
            'Máy đang chặn thông báo của app. Vào Cài đặt của máy, Ứng dụng, '
            'Nông Sản Số, Thông báo để cho phép.',
            tone: ToastTone.info,
          );
        case PushToggleResult.notSaved:
          showToast(
            context,
            'Đã lưu trên máy này. Chưa báo được máy chủ vì mất mạng, '
            'app sẽ báo lại khi mở lại.',
            tone: ToastTone.info,
          );
      }
    } finally {
      if (mounted) setState(() => _pushBusy = false);
    }
  }

  Future<void> _setBiometric(bool value) async {
    if (_biometricBusy) return;
    setState(() => _biometricBusy = true);
    try {
      if (value) {
        await enableBiometricWithFeedback(context);
      } else {
        await _session.disableBiometric();
        if (mounted) {
          showToast(context, 'Đã tắt đăng nhập bằng vân tay hoặc khuôn mặt.');
        }
      }
    } finally {
      if (mounted) setState(() => _biometricBusy = false);
    }
  }

  /// Đổi mật khẩu xong: máy chủ đã đăng xuất các máy khác, vân tay/khuôn mặt phải bật lại.
  Future<void> _onPasswordChanged(int revoked) async {
    final session = _session;
    unawaited(session.disableBiometric());
    showToast(
      context,
      revoked > 0
          ? 'Đã đổi mật khẩu. $revoked máy khác đã bị đăng xuất. '
                'Muốn đăng nhập bằng vân tay thì bật lại.'
          : 'Đã đổi mật khẩu. Các máy khác đã bị đăng xuất. '
                'Muốn đăng nhập bằng vân tay thì bật lại.',
    );
    await _refreshMe(session);
  }

  /// Tải lại danh sách máy đang đăng nhập; lỗi thì giữ bản cũ.
  /// Nhận [session] lấy từ trước khi chờ máy chủ: màn có thể đã đóng lúc gọi hàm này.
  static Future<void> _refreshMe(SessionNotifier session) async {
    try {
      await session.refreshMe();
    } on ApiException {
      // Mất mạng: lần mở app sau sẽ tải lại.
    }
  }

  Future<void> _signOutDevice(SessionDevice d) async {
    final ok = await showConfirm(
      context,
      title: 'Đăng xuất ${d.name}?',
      message:
          'Máy đó phải nhập lại số điện thoại và mật khẩu mới dùng được app.',
      confirmLabel: 'Đăng xuất',
      confirmIcon: AppIcons.logout,
      danger: true,
    );
    if (!ok || !mounted) return;
    final session = _session;
    setState(() => _signingOut = d.id);
    try {
      await signOutDevice(d.id);
      await _refreshMe(session);
      if (mounted) showToast(context, 'Đã đăng xuất ${d.name}.');
    } on ApiException catch (e) {
      // Máy đó đã tự đăng xuất (DEVICE_NOT_FOUND): tải lại danh sách.
      if (e.isNotFound) await _refreshMe(session);
      if (mounted) showApiError(context, e);
    } finally {
      if (mounted) setState(() => _signingOut = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = ref.watch(sessionProvider);
    final tablet = isTablet(context);

    final profile = _ProfileCard(
      tablet: tablet,
      signingOut: _signingOut,
      onSignOut: _signOutDevice,
    );
    final biometric = _BiometricBox(
      tablet: tablet,
      value: s.biometricEnabled,
      onChanged: _setBiometric,
    );
    final push = _PushBox(tablet: tablet, busy: _pushBusy, onChanged: _setPush);
    final appearance = _AppearanceBox(tablet: tablet);
    final password = _PasswordCard(
      tablet: tablet,
      onChanged: _onPasswordChanged,
    );
    return AppPage(
      tab: NavTab.account,
      title: 'Tài khoản',
      subtitle: '${s.staffName}, nhân viên ${s.stallName}',
      onBack: () => goBack(context, NavTab.more.path),
      showPhoneNav: true,
      background: tablet ? AppColors.bg : AppColors.surface,
      body: tablet
          ? SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: AppCard(
                      padding: const EdgeInsets.fromLTRB(20, 18, 20, 20),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          profile,
                          const SizedBox(height: 14),
                          biometric,
                          const SizedBox(height: 14),
                          push,
                          const SizedBox(height: 14),
                          appearance,
                          const SizedBox(height: 14),
                          const LogoutButton(),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(width: 14),
                  Expanded(child: password),
                ],
              ),
            )
          : ListView(
              padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
              children: [
                AppCard(padding: const EdgeInsets.all(14), child: profile),
                const SizedBox(height: 12),
                AppCard(padding: const EdgeInsets.all(14), child: biometric),
                const SizedBox(height: 12),
                AppCard(padding: const EdgeInsets.all(14), child: push),
                const SizedBox(height: 12),
                AppCard(padding: const EdgeInsets.all(14), child: appearance),
                const SizedBox(height: 12),
                password,
                const SizedBox(height: 12),
                const LogoutButton(),
              ],
            ),
    );
  }
}

/// Ảnh đại diện chữ "TM" tròn nền xanh nhạt.
class _Avatar extends ConsumerWidget {
  const _Avatar({required this.tablet});
  final bool tablet;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final staffName = ref.watch(sessionProvider.select((s) => s.staffName));
    final size = tablet ? 56.0 : 52.0;
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: AppColors.primarySoft,
        shape: BoxShape.circle,
      ),
      alignment: Alignment.center,
      child: Text(
        InitialsAvatar.initialsOf(staffName),
        style: tablet
            ? AppText.s(
                18,
                w: AppText.semibold,
                c: AppColors.primaryText,
                lh: 26,
              )
            : AppText.s(
                12,
                w: AppText.semibold,
                c: AppColors.primaryText,
                lh: 17.5,
              ),
      ),
    );
  }
}

/// Tên, số đăng nhập và bảng Vựa / Máy này / Máy khác, mỗi máy khác có nút đăng xuất.
class _ProfileCard extends ConsumerWidget {
  const _ProfileCard({
    required this.tablet,
    required this.signingOut,
    required this.onSignOut,
  });
  final bool tablet;

  /// Mã máy khác đang được đăng xuất.
  final int? signingOut;
  final ValueChanged<SessionDevice> onSignOut;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(sessionProvider);
    final others = s.otherDevices;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            _Avatar(tablet: tablet),
            SizedBox(width: tablet ? 14 : 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    s.staffName,
                    style: AppText.s(15, w: AppText.semibold, lh: 19.5),
                  ),
                  Text(
                    'Đăng nhập bằng số ${s.phone}',
                    style: AppText.s(
                      12.5,
                      c: AppColors.textSecondary,
                      lh: 16.5,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
        SizedBox(height: tablet ? 14 : 12),
        Container(
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadius.lg),
            border: Border.all(color: AppColors.divider),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _InfoLine('Vựa', s.stallName),
              const HDivider(),
              _InfoLine(
                'Máy này',
                MoreAccount.thisDevice(s.device, tablet: tablet),
              ),
              const HDivider(),
              _InfoLine(
                'Máy khác đang đăng nhập',
                MoreAccount.otherDevices(others),
              ),
              for (final d in others) ...[
                const HDivider(),
                _OtherDeviceRow(
                  device: d,
                  busy: signingOut == d.id,
                  onSignOut: signingOut == null ? () => onSignOut(d) : null,
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }
}

/// Một dòng nhãn và giá trị của bảng thông tin (giá trị dài thì xuống dòng).
class _InfoLine extends StatelessWidget {
  const _InfoLine(this.label, this.value);
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11.5),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: AppText.s(15, c: AppColors.textSecondary, lh: 22)),
          const SizedBox(width: 12),
          Expanded(
            child: Text(
              value,
              textAlign: TextAlign.right,
              style: AppText.s(15, w: AppText.semibold, lh: 22),
            ),
          ),
        ],
      ),
    );
  }
}

/// Một máy khác đang đăng nhập: tên, lúc đăng nhập, nút "Đăng xuất".
class _OtherDeviceRow extends StatelessWidget {
  const _OtherDeviceRow({
    required this.device,
    required this.busy,
    required this.onSignOut,
  });
  final SessionDevice device;
  final bool busy;
  final VoidCallback? onSignOut;

  @override
  Widget build(BuildContext context) {
    final at = device.loggedInAt;
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 10, 10, 10),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  device.name,
                  style: AppText.s(15, w: AppText.medium, lh: 21),
                ),
                if (at != null)
                  Text(
                    'Đăng nhập từ ${MoreAccount.since(at)}',
                    style: AppText.s(
                      12.5,
                      c: AppColors.textSecondary,
                      lh: 16.5,
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(width: 10),
          AppButton(
            label: 'Đăng xuất',
            variant: ButtonVariant.danger,
            height: 38,
            fontSize: 14,
            padding: const EdgeInsets.symmetric(horizontal: 12),
            loading: busy,
            onPressed: onSignOut,
          ),
        ],
      ),
    );
  }
}

/// "Đăng nhập bằng vân tay hoặc khuôn mặt" với công tắc.
/// Điện thoại: thẻ riêng. Tablet: khối viền nhạt trong thẻ thông tin.
class _BiometricBox extends StatelessWidget {
  const _BiometricBox({
    required this.tablet,
    required this.value,
    required this.onChanged,
  });
  final bool tablet;
  final bool value;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) {
    final device = MoreAccount.deviceWord(tablet: tablet);
    final row = Row(
      children: [
        IconTile(
          AppIcons.finger,
          size: 44,
          bg: AppColors.primarySoft,
          fg: AppColors.primaryText,
        ),
        SizedBox(width: tablet ? 14 : 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Đăng nhập bằng vân tay hoặc khuôn mặt',
                style: AppText.s(15, w: AppText.semibold, lh: 19.5),
              ),
              Text(
                value
                    ? 'Đang bật trên $device này. Đổi mật khẩu thì phải bật lại.'
                    : 'Đang tắt. Bật để mở app không cần gõ mật khẩu.',
                style: AppText.s(12.5, c: AppColors.textSecondary, lh: 16.5),
              ),
            ],
          ),
        ),
        const SizedBox(width: 12),
        MoreSwitch(
          value: value,
          onChanged: onChanged,
          semanticLabel: 'Đăng nhập bằng vân tay hoặc khuôn mặt',
        ),
      ],
    );
    if (!tablet) return row;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: AppColors.divider),
      ),
      child: row,
    );
  }
}

/// "Nhận thông báo đẩy" với công tắc: bật thì phiếu nhập mới, giá cho lái, chốt ca... hiện lên màn
/// hình máy ngay cả lúc app đang tắt; tắt thì chỉ xem trong mục Thông báo.
/// Điện thoại: thẻ riêng. Tablet: khối viền nhạt trong thẻ thông tin.
class _PushBox extends ConsumerWidget {
  const _PushBox({
    required this.tablet,
    required this.busy,
    required this.onChanged,
  });
  final bool tablet;
  final bool busy;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final push = ref.watch(pushSettingsProvider);
    final device = MoreAccount.deviceWord(tablet: tablet);
    final on = push.available && push.wanted;
    final row = Row(
      children: [
        IconTile(
          AppIcons.bell,
          size: 44,
          bg: AppColors.primarySoft,
          fg: AppColors.primaryText,
        ),
        SizedBox(width: tablet ? 14 : 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Nhận thông báo đẩy',
                style: AppText.s(15, w: AppText.semibold, lh: 19.5),
              ),
              Text(
                !push.available
                    ? 'Bản cài này chưa có thông báo đẩy. Thông báo vẫn xem được '
                          'trong mục Thông báo.'
                    : !push.wanted
                    ? 'Đang tắt. Thông báo vẫn có trong mục Thông báo, chỉ không '
                          'hiện lên màn hình.'
                    : push.blocked
                    ? 'Máy đang chặn thông báo của app. Cho phép trong Cài đặt của '
                          'máy, Ứng dụng, Nông Sản Số, Thông báo.'
                    : 'Đang bật. Phiếu nhập mới, giá cho lái, chốt ca hiện ngay trên '
                          '$device này.',
                style: AppText.s(
                  12.5,
                  c: on && push.blocked
                      ? AppColors.warnText
                      : AppColors.textSecondary,
                  lh: 16.5,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(width: 12),
        MoreSwitch(
          value: on,
          onChanged: push.available && !busy ? onChanged : null,
          semanticLabel: 'Nhận thông báo đẩy',
        ),
      ],
    );
    if (!tablet) return row;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: AppColors.divider),
      ),
      child: row,
    );
  }
}

/// Khối "Giao diện": chọn Sáng, Tối hoặc Tự động (theo chế độ sáng, tối của máy). Đổi là áp
/// dụng ngay cho cả app và lưu trong máy; đăng xuất không làm mất lựa chọn.
class _AppearanceBox extends ConsumerWidget {
  const _AppearanceBox({required this.tablet});
  final bool tablet;

  static const _icons = {
    AppAppearance.light: AppIcons.sun,
    AppAppearance.dark: AppIcons.moon,
    AppAppearance.system: AppIcons.monitor,
  };

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(appearanceProvider);
    final hint = switch (value) {
      AppAppearance.light => 'Nền sáng, dễ đọc ngoài trời.',
      AppAppearance.dark => 'Nền tối, đỡ chói khi trời tối hoặc trong vựa.',
      AppAppearance.system =>
        'Theo chế độ sáng, tối của máy, đang '
            '${AppColors.isDark ? 'tối' : 'sáng'}.',
    };
    final content = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            IconTile(
              _icons[value]!,
              size: 44,
              bg: AppColors.primarySoft,
              fg: AppColors.primaryText,
            ),
            SizedBox(width: tablet ? 14 : 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Giao diện',
                    style: AppText.s(15, w: AppText.semibold, lh: 19.5),
                  ),
                  Text(
                    hint,
                    style: AppText.s(
                      12.5,
                      c: AppColors.textSecondary,
                      lh: 16.5,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),
        _AppearancePicker(
          value: value,
          icons: _icons,
          onChanged: (a) => ref.read(appearanceProvider.notifier).change(a),
        ),
      ],
    );
    if (!tablet) return content;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: AppColors.divider),
      ),
      child: content,
    );
  }
}

/// Ba nút liền nhau "Sáng | Tối | Tự động" cùng kiểu thanh phân đoạn của app, mỗi nút có
/// biểu tượng; nút đang chọn nền nổi.
class _AppearancePicker extends StatelessWidget {
  const _AppearancePicker({
    required this.value,
    required this.icons,
    required this.onChanged,
  });

  final AppAppearance value;
  final Map<AppAppearance, AppIcons> icons;
  final ValueChanged<AppAppearance> onChanged;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 48,
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: AppColors.segmentBg,
        borderRadius: BorderRadius.circular(AppRadius.lg),
      ),
      child: Row(
        children: [
          for (final a in AppAppearance.values) ...[
            if (a != AppAppearance.values.first) const SizedBox(width: 3),
            Expanded(child: _option(a)),
          ],
        ],
      ),
    );
  }

  Widget _option(AppAppearance a) {
    final selected = a == value;
    final fg = selected ? AppColors.text : AppColors.textSecondary;
    return Semantics(
      button: true,
      selected: selected,
      label: 'Giao diện ${a.label}',
      excludeSemantics: true,
      child: GestureDetector(
        onTap: () => onChanged(a),
        behavior: HitTestBehavior.opaque,
        child: Container(
          decoration: BoxDecoration(
            color: selected ? AppColors.segmentOn : Colors.transparent,
            borderRadius: BorderRadius.circular(9),
            boxShadow: selected
                ? [
                    BoxShadow(
                      color: AppColors.shadow,
                      offset: const Offset(0, 1),
                      blurRadius: 1,
                    ),
                  ]
                : null,
          ),
          alignment: Alignment.center,
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              AppIcon(icons[a]!, size: 17, color: fg),
              const SizedBox(width: 6),
              Flexible(
                child: Text(
                  a.label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.s(14.5, w: AppText.medium, c: fg, lh: 21),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Khối "Đổi mật khẩu": ba ô mật khẩu, nút đổi, dòng nhắc quên mật khẩu.
/// Sai mật khẩu đang dùng (`CURRENT_PASSWORD_INVALID`) báo dưới ô mật khẩu hiện tại.
class _PasswordCard extends StatefulWidget {
  const _PasswordCard({required this.tablet, required this.onChanged});
  final bool tablet;

  /// Đổi xong; số máy khác đã bị đăng xuất.
  final ValueChanged<int> onChanged;

  @override
  State<_PasswordCard> createState() => _PasswordCardState();
}

class _PasswordCardState extends State<_PasswordCard> {
  final _current = TextEditingController();
  final _next = TextEditingController();
  final _confirm = TextEditingController();
  String? _currentError;
  String? _nextError;
  String? _confirmError;
  bool _saving = false;

  /// Mã `Idempotency-Key`, giữ tới khi đổi xong (mất mạng bấm lại không đổi hai lần).
  String? _key;

  @override
  void dispose() {
    _current.dispose();
    _next.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_saving) return;
    FocusScope.of(context).unfocus();
    final current = _current.text;
    final next = _next.text;
    final confirm = _confirm.text;
    setState(() {
      _currentError = current.isEmpty ? 'Nhập mật khẩu đang dùng.' : null;
      _nextError = next.length < MoreAccount.minPasswordLength
          ? 'Mật khẩu mới cần ít nhất ${MoreAccount.minPasswordLength} ký tự.'
          : !MoreAccount.hasLetterAndDigit(next)
          ? 'Mật khẩu mới cần có cả chữ và số.'
          : next == current
          ? 'Mật khẩu mới phải khác mật khẩu hiện tại.'
          : null;
      _confirmError = _nextError == null && confirm != next
          ? 'Hai lần nhập mật khẩu mới chưa giống nhau.'
          : null;
    });
    final hasError =
        _currentError != null || _nextError != null || _confirmError != null;
    if (hasError) return;

    setState(() => _saving = true);
    final key = _key ??= ApiClient.newIdempotencyKey();
    try {
      final revoked = await changePassword(
        current: current,
        password: next,
        confirmation: confirm,
        idempotencyKey: key,
      );
      _key = null;
      if (!mounted) return;
      _current.clear();
      _next.clear();
      _confirm.clear();
      setState(() => _saving = false);
      widget.onChanged(revoked);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        if (e.code == 'CURRENT_PASSWORD_INVALID') {
          _currentError = e.message;
        } else if (e.errors.isNotEmpty) {
          _currentError = e.fieldError('current_password');
          _nextError = e.fieldError('password');
          _confirmError = e.fieldError('password_confirmation');
        }
      });
      final shown =
          _currentError != null || _nextError != null || _confirmError != null;
      if (!shown) showApiError(context, e);
    }
  }

  Widget _field({
    required String label,
    required TextEditingController controller,
    required String? error,
    String? hint,
    TextInputAction action = TextInputAction.next,
  }) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FieldLabel(label),
        AppTextField(
          controller: controller,
          hint: hint,
          obscure: true,
          height: 48,
          error: error != null,
          textInputAction: action,
          onSubmitted: action == TextInputAction.done ? (_) => _submit() : null,
          onChanged: (_) {
            if (error != null) {
              setState(() {
                if (controller == _current) _currentError = null;
                if (controller == _next) _nextError = null;
                if (controller == _confirm) _confirmError = null;
              });
            }
          },
        ),
        if (error != null) FieldHint(error, error: true),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final tablet = widget.tablet;
    final gap = SizedBox(height: tablet ? 13 : 11);
    return AppCard(
      padding: tablet
          ? const EdgeInsets.fromLTRB(20, 17, 20, 20)
          : const EdgeInsets.fromLTRB(14, 13.5, 14, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            'Đổi mật khẩu',
            style: tablet
                ? AppText.s(16.5, w: AppText.semibold, lh: 24)
                : AppText.s(16, w: AppText.semibold, lh: 23),
          ),
          SizedBox(height: tablet ? 14 : 12),
          _field(
            label: 'Mật khẩu hiện tại',
            controller: _current,
            error: _currentError,
          ),
          gap,
          _field(
            label: 'Mật khẩu mới',
            controller: _next,
            error: _nextError,
            hint:
                'Ít nhất ${MoreAccount.minPasswordLength} ký tự, có cả chữ và số',
          ),
          gap,
          _field(
            label: 'Nhập lại mật khẩu mới',
            controller: _confirm,
            error: _confirmError,
            action: TextInputAction.done,
          ),
          SizedBox(height: tablet ? 14 : 12),
          AppButton(
            label: 'Đổi mật khẩu',
            expand: true,
            loading: _saving,
            onPressed: _submit,
          ),
          SizedBox(height: tablet ? 13.5 : 12),
          Text(
            'Quên mật khẩu thì báo thương lái để đặt lại.',
            style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
          ),
        ],
      ),
    );
  }
}
