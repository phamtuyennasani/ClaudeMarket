import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/theme.dart';
import 'session.dart';

/// Giao diện người dùng chọn ở màn Tài khoản. [system] đổi theo chế độ sáng, tối của máy.
enum AppAppearance {
  light('Sáng'),
  dark('Tối'),
  system('Tự động');

  const AppAppearance(this.label);

  final String label;

  /// Giá trị đã lưu trong máy; lạ hoặc chưa có thì theo máy.
  static AppAppearance parse(String? value) => AppAppearance.values.firstWhere(
    (a) => a.name == value,
    orElse: () => AppAppearance.system,
  );

  /// Bảng màu dùng khi máy đang ở chế độ [platform].
  AppPalette paletteFor(Brightness platform) => switch (this) {
    AppAppearance.light => AppPalette.light,
    AppAppearance.dark => AppPalette.dark,
    AppAppearance.system =>
      platform == Brightness.dark ? AppPalette.dark : AppPalette.light,
  };
}

/// Giao diện đang chọn. Đọc: `ref.watch(appearanceProvider)`; đổi:
/// `ref.read(appearanceProvider.notifier).change(...)`. `AppSap` đổi bảng màu theo giá trị này.
final appearanceProvider = NotifierProvider<AppearanceNotifier, AppAppearance>(
  AppearanceNotifier.new,
);

class AppearanceNotifier extends Notifier<AppAppearance> {
  @override
  AppAppearance build() => AppAppearance.system;

  /// Đọc lựa chọn đã lưu, gọi một lần lúc mở app (trước khi vẽ màn đầu tiên).
  Future<void> restore() async {
    state = AppAppearance.parse(
      await ref.read(tokenStoreProvider).readAppearance(),
    );
  }

  /// Đổi giao diện và lưu vào máy.
  Future<void> change(AppAppearance value) async {
    state = value;
    await ref.read(tokenStoreProvider).writeAppearance(value.name);
  }
}
