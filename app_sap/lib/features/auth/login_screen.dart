import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../api/api_client.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/push/push_controller.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import 'auth_data.dart';
import 'widgets/biometric_dialogs.dart';
import 'widgets/login_hero.dart';

/// A01 Đăng nhập. Không có thanh điều hướng.
///
/// - Điện thoại: khối ảnh trên cùng, phần đăng nhập là tấm trắng bo 24 đè lên ảnh 22 điểm.
/// - Tablet: khối ảnh bên trái rộng 500, phần đăng nhập rộng 400 ở giữa phần còn lại.
///
/// Đăng nhập bằng `POST /auth/login`, hoặc mở phiên đã khóa bằng vân tay, khuôn mặt
/// ([SessionNotifier.unlockWithBiometric], máy hiện hộp Face ID hoặc vân tay của nó).
/// Nút vân tay chỉ hiện khi máy giữ phiên khóa của đúng số trong ô ([Session.canUnlock]);
/// mở app vào phiên khóa thì tự hỏi vân tay một lần. Các chế độ `?demo=bio...` luôn hiện nút
/// và dùng hộp giả lập theo Figma ([showBiometricConfirm]) để soát giao diện.
class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key, this.demo = LoginDemo.normal});

  final LoginDemo demo;

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  late final _phone = TextEditingController(text: _initialPhone());
  final _password = TextEditingController();
  final _phoneFocus = FocusNode();
  final _passwordFocus = FocusNode();

  bool _remember = true;
  bool _loading = false;

  /// Máy đang hỏi vân tay hoặc đang mở phiên.
  bool _unlocking = false;

  /// Vừa xác nhận vân tay hoặc khuôn mặt không khớp.
  bool _bioFailed = false;

  String? _phoneError;
  String? _passwordError;

  /// Lỗi không thuộc ô nào: tài khoản bị khóa, chưa gán sạp, mất mạng...
  String? _formError;

  /// Số của lần đăng nhập trước; mở app mới (chưa có) thì lấy số đã bật vân tay.
  String _initialPhone() {
    final s = ref.read(sessionProvider);
    if (s.phone.isNotEmpty) return s.phone;
    final bio = s.biometricPhone;
    return bio == null ? '' : formatPhone(bio);
  }

  /// Hiện nút vân tay: máy giữ phiên khóa của số đang nhập.
  bool get _showBiometric {
    if (widget.demo != LoginDemo.normal) return true;
    return ref.read(sessionProvider).canUnlock(_phone.text);
  }

  @override
  void initState() {
    super.initState();
    _bioFailed = widget.demo == LoginDemo.bioFail;
    if (widget.demo == LoginDemo.normal &&
        ref.read(sessionProvider).promptOnLogin) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        ref.read(sessionProvider.notifier).consumeLoginPrompt();
        if (_showBiometric) _useBiometric();
      });
    }
    if (widget.demo == LoginDemo.bio || widget.demo == LoginDemo.bioOffer) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        if (widget.demo == LoginDemo.bio) {
          _useBiometric();
        } else if (ref.read(sessionProvider).loggedIn) {
          _goHome(offerBiometric: true);
        }
      });
    }
  }

  @override
  void dispose() {
    _phone.dispose();
    _password.dispose();
    _phoneFocus.dispose();
    _passwordFocus.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final phoneEmpty = _phone.text.trim().isEmpty;
    final passwordEmpty = _password.text.isEmpty;
    setState(() {
      _phoneError = phoneEmpty ? 'Nhập số điện thoại.' : null;
      _passwordError = passwordEmpty ? 'Nhập mật khẩu.' : null;
      _formError = null;
    });
    if (phoneEmpty) {
      _phoneFocus.requestFocus();
      return;
    }
    if (passwordEmpty) {
      _passwordFocus.requestFocus();
      return;
    }

    FocusScope.of(context).unfocus();
    setState(() => _loading = true);
    try {
      await ref
          .read(sessionProvider.notifier)
          .signIn(
            phone: _phone.text,
            password: _password.text,
            remember: _remember,
            tablet: isTablet(context),
          );
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (e.code == 'INVALID_CREDENTIALS') {
          _passwordError = e.message;
          _password.clear();
        } else if (e.errors.isNotEmpty) {
          _phoneError = e.fieldError('phone');
          _passwordError = e.fieldError('password');
          _formError = _phoneError == null && _passwordError == null
              ? e.message
              : null;
        } else {
          _formError = e.message;
        }
      });
      if (_passwordError != null) _passwordFocus.requestFocus();
      return;
    }
    // Chỉ mời bật vân tay khi máy có vân tay hoặc khuôn mặt đã cài.
    if (!mounted) return;
    final offer =
        !ref.read(sessionProvider).biometricEnabled &&
        !AuthDemo.biometricOffered &&
        await ref.read(biometricsProvider).available();
    if (!mounted) return;
    setState(() => _loading = false);
    _goHome(offerBiometric: offer);
  }

  /// Sang Bán hàng; nếu cần thì mời bật vân tay ngay trên màn Bán hàng (như Figma).
  /// Đã bấm vào một thông báo đẩy lúc chưa đăng nhập thì mở thông báo đó thay cho Bán hàng.
  void _goHome({required bool offerBiometric}) {
    final navigator = Navigator.of(context, rootNavigator: true);
    context.go(
      ref.read(pushControllerProvider).takePendingRoute() ?? NavTab.sell.path,
    );
    if (!offerBiometric) return;
    AuthDemo.biometricOffered = true;
    Future<void>.delayed(AuthDemo.offerDelay, () {
      final ctx = navigator.context;
      if (ctx.mounted) showBiometricOffer(ctx);
    });
  }

  /// Mở phiên đã khóa bằng vân tay hoặc khuôn mặt của máy.
  Future<void> _useBiometric() async {
    if (widget.demo != LoginDemo.normal) return _useDemoBiometric();
    if (_unlocking || _loading) return;
    FocusScope.of(context).unfocus();
    setState(() {
      _unlocking = true;
      _formError = null;
    });
    final outcome = await ref
        .read(sessionProvider.notifier)
        .unlockWithBiometric();
    if (!mounted) return;
    setState(() => _unlocking = false);
    String? error;
    switch (outcome) {
      case BiometricOutcome.success:
        _goHome(offerBiometric: false);
        return;
      case BiometricOutcome.failed:
        setState(() {
          _bioFailed = true;
          _password.clear();
          _passwordError = null;
        });
      case BiometricOutcome.cancelled || BiometricOutcome.usePassword:
        break;
      case BiometricOutcome.notAvailable:
        error =
            'Máy không đọc được vân tay hoặc khuôn mặt (chưa cài, hoặc đã tắt cho '
            'Sạp Rau Củ). Nhập mật khẩu để đăng nhập.';
      case BiometricOutcome.lockedOut:
        error =
            'Máy tạm khóa vân tay vì thử sai nhiều lần. Nhập mật khẩu để đăng nhập.';
      case BiometricOutcome.error:
        error =
            'Máy báo lỗi khi đọc vân tay hoặc khuôn mặt. Nhập mật khẩu để đăng nhập.';
      case BiometricOutcome.sessionEnded:
        error =
            'Phiên đăng nhập trên máy này đã kết thúc. '
            'Nhập mật khẩu để đăng nhập lại.';
    }
    if (error != null) setState(() => _formError = error);
    _passwordFocus.requestFocus();
  }

  /// Các chế độ xem mẫu: hộp giả lập theo Figma, không gọi vân tay của máy.
  Future<void> _useDemoBiometric() async {
    FocusScope.of(context).unfocus();
    final result = await showBiometricConfirm(context);
    if (!mounted) return;
    switch (result) {
      case BiometricResult.matched:
        // Máy chưa giữ phiên nào để mở bằng vân tay (có phiên đã lưu thì app vào thẳng).
        if (ref.read(sessionProvider).loggedIn) {
          _goHome(offerBiometric: false);
        } else {
          setState(
            () => _formError =
                'Phiên đăng nhập trên máy này đã kết thúc. '
                'Nhập mật khẩu để đăng nhập lại.',
          );
          _passwordFocus.requestFocus();
        }
      case BiometricResult.mismatch:
        setState(() {
          _bioFailed = true;
          _password.clear();
          _passwordError = null;
        });
        _passwordFocus.requestFocus();
      case BiometricResult.usePassword:
        _passwordFocus.requestFocus();
      case null:
        break;
    }
  }

  @override
  Widget build(BuildContext context) {
    // Nút vân tay hiện theo phiên khóa của máy ([_showBiometric]).
    ref.watch(sessionProvider.select((s) => (s.locked, s.biometricPhone)));
    return Adaptive(phone: _phoneLayout, tablet: _tabletLayout);
  }

  Widget _phoneLayout(BuildContext context) {
    final insets = MediaQuery.paddingOf(context);
    final heroHeight = insets.top + 183.5;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        backgroundColor: AppColors.surface,
        body: SingleChildScrollView(
          child: Stack(
            children: [
              Positioned(
                top: 0,
                left: 0,
                right: 0,
                height: heroHeight,
                child: LoginHeroPhone(topInset: insets.top),
              ),
              Padding(
                padding: EdgeInsets.only(top: heroHeight - 22),
                child: Container(
                  decoration: BoxDecoration(
                    color: AppColors.surface,
                    borderRadius: BorderRadius.vertical(
                      top: Radius.circular(24),
                    ),
                  ),
                  padding: EdgeInsets.fromLTRB(24, 22, 24, 24 + insets.bottom),
                  child: _form(tablet: false),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _tabletLayout(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.surface,
      body: SafeArea(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(14, 14, 0, 14),
              child: SizedBox(width: 500, child: LoginHeroTablet()),
            ),
            Expanded(
              child: Center(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 24,
                    vertical: 24,
                  ),
                  child: SizedBox(width: 400, child: _form(tablet: true)),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _form({required bool tablet}) {
    final fieldHeight = tablet ? 54.0 : 52.0;
    final buttonHeight = tablet ? 56.0 : 54.0;
    final bioLabel = _bioFailed
        ? (tablet
              ? 'Thử lại bằng vân tay hoặc khuôn mặt'
              : 'Thử lại vân tay hoặc khuôn mặt')
        : (tablet
              ? 'Đăng nhập bằng vân tay hoặc khuôn mặt'
              : 'Dùng vân tay hoặc khuôn mặt');

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          'Đăng nhập',
          style: AppText.s(
            tablet ? 32 : 25,
            w: AppText.semibold,
            lh: tablet ? 38.5 : 36.5,
            ls: tablet ? -0.64 : -0.5,
          ),
        ),
        if (tablet) ...[
          const SizedBox(height: 6),
          Text(
            'Dành cho nhân viên sạp',
            style: AppText.s(15, c: AppColors.textSecondary, lh: 22),
          ),
        ],
        if (_bioFailed && _formError == null) ...[
          SizedBox(height: tablet ? 16 : 13),
          const Callout(
            'Không xác nhận được vân tay hoặc khuôn mặt. Nhập mật khẩu để đăng nhập.',
            tone: CalloutTone.danger,
          ),
        ],
        if (_formError != null) ...[
          SizedBox(height: tablet ? 16 : 13),
          Callout(_formError!, tone: CalloutTone.danger),
        ],
        SizedBox(height: tablet ? 15.5 : 12),
        const FieldLabel('Số điện thoại'),
        AppTextField(
          controller: _phone,
          focusNode: _phoneFocus,
          hint: 'Nhập số điện thoại',
          height: fieldHeight,
          keyboardType: TextInputType.phone,
          textInputAction: TextInputAction.next,
          error: _phoneError != null,
          // Dựng lại để ẩn, hiện nút vân tay theo số đang nhập.
          onChanged: (_) => setState(() => _phoneError = null),
          onSubmitted: (_) => _passwordFocus.requestFocus(),
        ),
        if (_phoneError != null) FieldHint(_phoneError!, error: true),
        SizedBox(height: tablet ? 15 : 12),
        const FieldLabel('Mật khẩu'),
        AppTextField(
          controller: _password,
          focusNode: _passwordFocus,
          hint: 'Nhập mật khẩu',
          obscure: true,
          height: fieldHeight,
          textInputAction: TextInputAction.done,
          error: _passwordError != null,
          // Khung "không khớp" trong Figma vẽ ô mật khẩu đang chọn.
          forceFocusStyle:
              widget.demo == LoginDemo.bioFail && _password.text.isEmpty,
          onChanged: (_) => setState(() => _passwordError = null),
          onSubmitted: (_) => _submit(),
        ),
        if (_passwordError != null) FieldHint(_passwordError!, error: true),
        SizedBox(height: tablet ? 12 : 9),
        CheckboxRow(
          value: _remember,
          label: 'Ghi nhớ đăng nhập trên máy này',
          onChanged: (v) => setState(() => _remember = v),
        ),
        SizedBox(height: tablet ? 12 : 9),
        AppButton(
          label: 'Đăng nhập',
          height: buttonHeight,
          expand: true,
          loading: _loading,
          onPressed: _unlocking ? null : _submit,
        ),
        if (_showBiometric) ...[
          SizedBox(height: tablet ? 15.5 : 12.5),
          const _OrDivider(),
          SizedBox(height: tablet ? 16.5 : 13),
          AppButton(
            label: bioLabel,
            icon: AppIcons.finger,
            variant: ButtonVariant.secondary,
            height: buttonHeight,
            expand: true,
            loading: _unlocking,
            onPressed: _loading ? null : _useBiometric,
          ),
        ],
        SizedBox(height: tablet ? 15.5 : 12.5),
        Text(
          tablet
              ? 'Quên mật khẩu thì báo chủ đầu mối để đặt lại. '
                    'Một tài khoản đăng nhập được trên nhiều máy.'
              : 'Quên mật khẩu thì báo chủ đầu mối để đặt lại.',
          style: AppText.s(
            tablet ? 13.5 : 13,
            c: AppColors.textSecondary,
            lh: tablet ? 20.5 : 19.5,
          ),
        ),
      ],
    );
  }
}

/// Đường kẻ "──── hoặc ────".
class _OrDivider extends StatelessWidget {
  const _OrDivider();

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(child: HDivider(color: AppColors.border)),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12),
          child: Text(
            'hoặc',
            style: AppText.s(13, c: AppColors.textMuted, lh: 19),
          ),
        ),
        Expanded(child: HDivider(color: AppColors.border)),
      ],
    );
  }
}
