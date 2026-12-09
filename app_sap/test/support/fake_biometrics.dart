import 'package:app_sap/data/biometrics.dart';

/// Vân tay giả cho bài thử: mặc định máy có vân tay và lần nào cũng khớp.
///
/// Muốn lần hỏi tiếp theo ra kết quả khác thì thêm vào [outcomes], ví dụ
/// `FakeApi.biometrics.outcomes.add(BiometricOutcome.failed)`.
class FakeBiometrics implements Biometrics {
  /// Máy có vân tay hoặc khuôn mặt đã cài.
  bool isAvailable = true;

  /// Kết quả các lần hỏi tới, lấy lần lượt; hết thì là [BiometricOutcome.success].
  final outcomes = <BiometricOutcome>[];

  /// Lời nhắc của từng lần hỏi, theo thứ tự.
  final reasons = <String>[];

  @override
  Future<bool> available() async => isAvailable;

  @override
  Future<BiometricOutcome> authenticate(String reason) async {
    reasons.add(reason);
    if (!isAvailable) return BiometricOutcome.notAvailable;
    return outcomes.isEmpty ? BiometricOutcome.success : outcomes.removeAt(0);
  }
}
