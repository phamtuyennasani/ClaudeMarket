// Mở mọi màn (mọi khung Figma) ở khổ điện thoại 390 × 844, tablet 1180 × 820 (như Figma)
// và tablet hẹp 1024 × 768 trên API giả (dữ liệu mẫu chụp từ backend),
// bắt lỗi tràn bố cục và lỗi khi dựng.
//
// Danh sách đường dẫn của từng nhóm màn nằm ở `test/smoke_paths/<nhóm>.dart`.
import 'package:flutter_test/flutter_test.dart';

import 'smoke_paths/app.dart';
import 'smoke_paths/customers.dart';
import 'smoke_paths/more.dart';
import 'smoke_paths/orders.dart';
import 'smoke_paths/receive.dart';
import 'smoke_paths/sell.dart';
import 'smoke_paths/shift.dart';
import 'smoke_paths/stock.dart';
import 'support/test_app.dart';

const _paths = [
  ...appSmokePaths,
  ...sellSmokePaths,
  ...orderSmokePaths,
  ...receiveSmokePaths,
  ...stockSmokePaths,
  ...customerSmokePaths,
  ...shiftSmokePaths,
  ...moreSmokePaths,
];

const _autoOpenPaths = [
  ...sellAutoOpenPaths,
  ...orderAutoOpenPaths,
  ...receiveAutoOpenPaths,
  ...stockAutoOpenPaths,
  ...customerAutoOpenPaths,
  ...shiftAutoOpenPaths,
  ...moreAutoOpenPaths,
];

void main() {
  setUpAppTests();

  // Hộp/ngăn tự mở từ đường dẫn: khi người dùng chuyển trang, hộp đóng
  // nhưng không được kéo người dùng quay về trang cha của hộp.
  for (final path in _autoOpenPaths) {
    testWidgets('tablet: rời $path sang /nhan-hang không bị kéo lại', (
      tester,
    ) async {
      setScreenSize(tester, tabletSize);
      final router = await pumpApp(tester, path);

      router.go('/nhan-hang');
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));

      expect(router.routerDelegate.currentConfiguration.uri.path, '/nhan-hang');
      await unmountApp(tester);
    });
  }

  for (final (name, size) in [
    ('điện thoại', phoneSize),
    ('tablet', tabletSize),
    ('tablet hẹp', narrowTabletSize),
  ]) {
    for (final path in _paths) {
      testWidgets('$name $path', (tester) async {
        setScreenSize(tester, size);
        final errors = captureFlutterErrors();

        await pumpApp(tester, path);
        await tester.pump(const Duration(seconds: 2));
        await unmountApp(tester);

        expect(errors, isEmpty, reason: errors.join('\n\n'));
      });
    }
  }

  testWidgets('chưa đăng nhập thì mọi đường dẫn về màn Đăng nhập', (
    tester,
  ) async {
    FakeApi.install(signedIn: false);
    setScreenSize(tester, phoneSize);
    final router = await pumpApp(tester, '/don');
    expect(router.routerDelegate.currentConfiguration.uri.path, '/dang-nhap');
    await unmountApp(tester);
  });
}
