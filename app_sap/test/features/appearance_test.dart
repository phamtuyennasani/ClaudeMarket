import 'package:app_sap/app/router.dart';
import 'package:app_sap/core/theme.dart';
import 'package:app_sap/data/appearance.dart';
import 'package:app_sap/main.dart';
import 'package:app_sap/widgets/display.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/test_app.dart';

/// Dựng cả app (`AppSap`, nơi đổi bảng màu) ở màn Tài khoản.
Future<void> _pumpAppSap(WidgetTester tester) async {
  await tester.pumpWidget(
    UncontrolledProviderScope(
      container: FakeApi.container,
      child: AppSap(
        router: createAppRouter(
          FakeApi.container,
          initialLocation: '/tai-khoan',
        ),
      ),
    ),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
}

/// Nền của thẻ đầu tiên trên màn (thẻ thông tin tài khoản).
Color _firstCardColor(WidgetTester tester) => tester
    .widget<Material>(
      find
          .descendant(
            of: find.byType(AppCard).first,
            matching: find.byType(Material),
          )
          .first,
    )
    .color!;

void main() {
  setUpAppTests();

  testWidgets('Tài khoản: chọn Tối thì cả app đổi màu ngay và lưu vào máy', (
    tester,
  ) async {
    setScreenSize(tester, phoneSize);
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.light;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);
    await _pumpAppSap(tester);

    expect(find.text('Giao diện'), findsOneWidget);
    expect(
      tester.getSemantics(find.bySemanticsLabel('Giao diện Tự động')),
      isSemantics(isSelected: true, isButton: true),
    );
    expect(_firstCardColor(tester), AppPalette.light.surface);

    await tester.tap(find.bySemanticsLabel('Giao diện Tối'));
    await tester.pump();

    expect(FakeApi.container.read(appearanceProvider), AppAppearance.dark);
    expect(FakeApi.tokenStore.appearance, 'dark');
    expect(AppColors.isDark, isTrue);
    expect(_firstCardColor(tester), AppPalette.dark.surface);
    expect(
      find.text('Nền tối, đỡ chói khi trời tối hoặc trong sạp.'),
      findsOneWidget,
    );

    await tester.tap(find.bySemanticsLabel('Giao diện Sáng'));
    await tester.pump();
    expect(FakeApi.tokenStore.appearance, 'light');
    expect(_firstCardColor(tester), AppPalette.light.surface);
    await unmountApp(tester);
  });

  testWidgets('Tự động: đổi theo chế độ sáng, tối của máy', (tester) async {
    setScreenSize(tester, tabletSize);
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.light;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);
    await _pumpAppSap(tester);
    expect(AppColors.isDark, isFalse);
    expect(find.textContaining('đang sáng'), findsOneWidget);

    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    await tester.pump();

    expect(AppColors.isDark, isTrue);
    expect(_firstCardColor(tester), AppPalette.dark.surface);
    expect(find.textContaining('đang tối'), findsOneWidget);
    await unmountApp(tester);
  });

  testWidgets('Đổi giao diện không làm mất chữ đang gõ', (tester) async {
    setScreenSize(tester, phoneSize);
    await _pumpAppSap(tester);
    final field = find.byType(TextField).first;
    await tester.ensureVisible(field);
    await tester.enterText(field, 'mat-khau-dang-go');

    await tester.ensureVisible(find.bySemanticsLabel('Giao diện Tối'));
    await tester.tap(find.bySemanticsLabel('Giao diện Tối'));
    await tester.pump();

    expect(AppColors.isDark, isTrue);
    expect(find.text('mat-khau-dang-go'), findsOneWidget);
    await unmountApp(tester);
  });

  test('Mở app: đọc lựa chọn đã lưu, giá trị lạ thì theo máy', () async {
    FakeApi.tokenStore.appearance = 'dark';
    await FakeApi.container.read(appearanceProvider.notifier).restore();
    expect(FakeApi.container.read(appearanceProvider), AppAppearance.dark);

    FakeApi.tokenStore.appearance = 'xanh';
    await FakeApi.container.read(appearanceProvider.notifier).restore();
    expect(FakeApi.container.read(appearanceProvider), AppAppearance.system);

    expect(
      AppAppearance.system.paletteFor(Brightness.dark),
      same(AppPalette.dark),
    );
    expect(
      AppAppearance.light.paletteFor(Brightness.dark),
      same(AppPalette.light),
    );
  });
}
