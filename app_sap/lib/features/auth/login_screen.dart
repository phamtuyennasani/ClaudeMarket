import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';

import '../../api/api_client.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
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
/// Đăng nhập bằng `POST /auth/login`. Vân tay hoặc khuôn mặt vẫn là giả lập
/// (xem [showBiometricConfirm]): máy chưa giữ token nào thì phải dùng mật khẩu.
/// Nút vân tay chỉ hiện khi số trong ô là tài khoản đã bật vân tay trên máy này
/// ([AppSession.biometricPhone]); các chế độ `?demo=bio...` luôn hiện để soát Figma.
class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, this.demo = LoginDemo.normal});

  final LoginDemo demo;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _phone = TextEditingController(text: _initialPhone());
  final _password = TextEditingController();
  final _phoneFocus = FocusNode();
  final _passwordFocus = FocusNode();

  bool _remember = true;
  bool _loading = false;

  /// Vừa xác nhận vân tay hoặc khuôn mặt không khớp.
  bool _bioFailed = false;

  String? _phoneError;
  String? _passwordError;

  /// Lỗi không thuộc ô nào: tài khoản bị khóa, chưa gán sạp, mất mạng...
  String? _formError;

  /// Số của lần đăng nhập trước; mở app mới (chưa có) thì lấy số đã bật vân tay.
  static String _initialPhone() {
    final s = AppSession.instance;
    if (s.phone.isNotEmpty) return s.phone;
    final bio = s.biometricPhone;
    return bio == null ? '' : formatPhone(bio);
  }

  /// Hiện nút vân tay: số đang nhập đã bật vân tay trên máy này.
  bool get _showBiometric {
    if (widget.demo != LoginDemo.normal) return true;
    final bio = AppSession.instance.biometricPhone;
    return bio != null && phoneDigits(_phone.text) == bio;
  }

  @override
  void initState() {
    super.initState();
    _bioFailed = widget.demo == LoginDemo.bioFail;
    if (widget.demo == LoginDemo.bio || widget.demo == LoginDemo.bioOffer) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        if (widget.demo == LoginDemo.bio) {
          _useBiometric();
        } else if (AppSession.instance.loggedIn) {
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
      await AppSession.instance.signIn(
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
    if (!mounted) return;
    setState(() => _loading = false);

    final offer =
        !AppSession.instance.biometricEnabled && !AuthDemo.biometricOffered;
    _goHome(offerBiometric: offer);
  }

  /// Sang Bán hàng; nếu cần thì mời bật vân tay ngay trên màn Bán hàng (như Figma).
  void _goHome({required bool offerBiometric}) {
    final navigator = Navigator.of(context, rootNavigator: true);
    context.go(NavTab.sell.path);
    if (!offerBiometric) return;
    AuthDemo.biometricOffered = true;
    Future<void>.delayed(AuthDemo.offerDelay, () {
      final ctx = navigator.context;
      if (ctx.mounted) showBiometricOffer(ctx);
    });
  }

  Future<void> _useBiometric() async {
    FocusScope.of(context).unfocus();
    final result = await showBiometricConfirm(context);
    if (!mounted) return;
    switch (result) {
      case BiometricResult.matched:
        // Máy chưa giữ phiên nào để mở bằng vân tay (có phiên đã lưu thì app vào thẳng).
        if (AppSession.instance.loggedIn) {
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
  Widget build(BuildContext context) =>
      Adaptive(phone: _phoneLayout, tablet: _tabletLayout);

  Widget _phoneLayout(BuildContext context) {
    final insets = MediaQuery.paddingOf(context);
    final heroHeight = insets.top + 183.5;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        backgroundColor: Colors.white,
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
                  decoration: const BoxDecoration(
                    color: Colors.white,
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
      backgroundColor: Colors.white,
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
          onPressed: _submit,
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
        const Expanded(child: HDivider(color: AppColors.border)),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12),
          child: Text(
            'hoặc',
            style: AppText.s(13, c: AppColors.textMuted, lh: 19),
          ),
        ),
        const Expanded(child: HDivider(color: AppColors.border)),
      ],
    );
  }
}
