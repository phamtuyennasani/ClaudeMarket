import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:local_auth/local_auth.dart';
import 'package:local_auth_android/local_auth_android.dart';
import 'package:local_auth_darwin/local_auth_darwin.dart';

/// Kết quả một lần hỏi vân tay hoặc khuôn mặt.
enum BiometricOutcome {
  /// Máy xác nhận đúng người.
  success,

  /// Không khớp (máy trả lời "sai" mà không báo lỗi riêng).
  failed,

  /// Người dùng bấm Hủy, hoặc máy tự đóng hộp (sang app khác, hết giờ).
  cancelled,

  /// Người dùng bấm "Nhập mật khẩu" trên hộp của máy.
  usePassword,

  /// Máy không có, chưa cài, hoặc đã tắt vân tay và khuôn mặt cho app.
  notAvailable,

  /// Máy tạm khóa vân tay hoặc khuôn mặt vì thử sai nhiều lần.
  lockedOut,

  /// Lỗi khác của máy.
  error,

  /// Máy xác nhận đúng người nhưng máy chủ không còn nhận phiên đã lưu
  /// (bị đăng xuất từ máy khác, đổi mật khẩu ở máy khác). Phải nhập mật khẩu.
  sessionEnded,
}

/// Vân tay hoặc khuôn mặt của máy. Bài thử thay bằng bản giả.
abstract class Biometrics {
  /// Máy có vân tay hoặc khuôn mặt đã cài và app được phép dùng.
  Future<bool> available();

  /// Hỏi vân tay hoặc khuôn mặt; [reason] hiện trên hộp của máy.
  Future<BiometricOutcome> authenticate(String reason);
}

/// Dùng gói `local_auth`: Face ID, Touch ID trên iPhone, iPad; cảm biến vân tay,
/// khuôn mặt trên Android. Chỉ nhận sinh trắc học, không nhận mã khóa máy: mã khóa
/// máy thì người khác trong vựa có thể biết, quên vân tay thì dùng mật khẩu app.
class DeviceBiometrics implements Biometrics {
  final _auth = LocalAuthentication();

  @override
  Future<bool> available() async {
    if (kIsWeb) return false;
    try {
      if (!await _auth.canCheckBiometrics) return false;
      return (await _auth.getAvailableBiometrics()).isNotEmpty;
    } on LocalAuthException {
      return false;
    } on PlatformException {
      return false;
    } on MissingPluginException {
      return false;
    }
  }

  @override
  Future<BiometricOutcome> authenticate(String reason) async {
    if (kIsWeb) return BiometricOutcome.notAvailable;
    try {
      final ok = await _auth.authenticate(
        localizedReason: reason,
        biometricOnly: true,
        authMessages: const [
          IOSAuthMessages(
            cancelButton: 'Hủy',
            localizedFallbackTitle: 'Nhập mật khẩu',
          ),
          AndroidAuthMessages(
            signInTitle: 'Nông Sản Số',
            signInHint: 'Chạm cảm biến vân tay hoặc nhìn vào máy',
            cancelButton: 'Dùng mật khẩu',
          ),
        ],
      );
      return ok ? BiometricOutcome.success : BiometricOutcome.failed;
    } on LocalAuthException catch (e) {
      return outcomeOf(e.code);
    } on PlatformException {
      return BiometricOutcome.error;
    } on MissingPluginException {
      return BiometricOutcome.notAvailable;
    }
  }

  @visibleForTesting
  static BiometricOutcome outcomeOf(LocalAuthExceptionCode code) =>
      switch (code) {
        LocalAuthExceptionCode.userCanceled ||
        LocalAuthExceptionCode.systemCanceled ||
        LocalAuthExceptionCode.timeout ||
        LocalAuthExceptionCode.authInProgress => BiometricOutcome.cancelled,
        LocalAuthExceptionCode.userRequestedFallback =>
          BiometricOutcome.usePassword,
        LocalAuthExceptionCode.noCredentialsSet ||
        LocalAuthExceptionCode.noBiometricsEnrolled ||
        LocalAuthExceptionCode.noBiometricHardware ||
        LocalAuthExceptionCode.biometricHardwareTemporarilyUnavailable =>
          BiometricOutcome.notAvailable,
        LocalAuthExceptionCode.temporaryLockout ||
        LocalAuthExceptionCode.biometricLockout => BiometricOutcome.lockedOut,
        LocalAuthExceptionCode.uiUnavailable ||
        LocalAuthExceptionCode.deviceError ||
        LocalAuthExceptionCode.unknownError => BiometricOutcome.error,
      };
}
