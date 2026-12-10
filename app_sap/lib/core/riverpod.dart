import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// App tự hiện "Không tải được" kèm nút "Thử lại" khi một lần tải lỗi, nên không để
/// Riverpod tự gọi lại ngầm (mặc định của Riverpod 3 là thử lại tới 10 lần).
Duration? noRetry(int retryCount, Object error) => null;

extension ProviderContext on BuildContext {
  /// Kho provider của app, cho hàm chỉ có [BuildContext] trong tay (hàm mở hộp thoại, hàm
  /// chạy sau khi màn gọi nó đã đóng): `context.providers.read(sessionProvider)`.
  ///
  /// Chỉ để đọc một lần hoặc ra lệnh. Trong `build` thì dùng `ref.watch` để màn tự vẽ lại.
  ProviderContainer get providers =>
      ProviderScope.containerOf(this, listen: false);
}

/// Số đếm "dữ liệu trên máy chủ đã đổi" của một nhóm màn: tăng ([bump]) sau mỗi lệnh ghi.
/// Provider đang giữ danh sách của nhóm đó nghe để tải lại mà vẫn giữ dữ liệu đang hiện:
///
/// ```dart
/// final receiptsRevisionProvider = NotifierProvider<Revision, int>(Revision.new);
///
/// // trong build() của provider giữ danh sách:
/// ref.listen(receiptsRevisionProvider, (_, _) => load());
/// ```
class Revision extends Notifier<int> {
  @override
  int build() => 0;

  void bump() => state++;
}
