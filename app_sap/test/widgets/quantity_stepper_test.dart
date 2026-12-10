import 'package:app_sap/widgets/app_icon.dart';
import 'package:app_sap/widgets/inputs.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/test_app.dart';

void main() {
  setUpAppTests();

  Future<List<num>> pumpStepper(WidgetTester tester, {int decimals = 3}) async {
    final changes = <num>[];
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: QuantityStepper(
            value: 2,
            max: 80,
            min: 0.001,
            decimals: decimals,
            onChanged: changes.add,
          ),
        ),
      ),
    );
    await tester.tap(find.text('2'));
    await tester.pumpAndSettle();
    return changes;
  }

  testWidgets('bấm ô số gõ được số lẻ bằng dấu phẩy', (tester) async {
    final changes = await pumpStepper(tester);
    await tester.enterText(find.byType(TextField), '2,5');
    await tester.tap(find.text('Xong'));
    await tester.pumpAndSettle();
    expect(changes, [2.5]);
  });

  testWidgets('vượt số tối đa thì báo, không đổi', (tester) async {
    final changes = await pumpStepper(tester);
    await tester.enterText(find.byType(TextField), '120');
    await tester.tap(find.text('Xong'));
    await tester.pumpAndSettle();
    expect(find.text('Nhiều nhất 80.'), findsOneWidget);
    expect(changes, isEmpty);
  });

  testWidgets('làm tròn theo số chữ số lẻ cho phép', (tester) async {
    final changes = await pumpStepper(tester, decimals: 1);
    await tester.enterText(find.byType(TextField), '3.27');
    await tester.tap(find.text('Xong'));
    await tester.pumpAndSettle();
    expect(changes, [3.3]);
  });

  group('nút + và −', () {
    test('+ lên bội kế tiếp, vượt tồn thì dừng ở tồn tối đa', () {
      expect(QuantityStepper.stepUp(2, max: 80), 3);
      expect(QuantityStepper.stepUp(2.5, max: 80), 3);
      expect(QuantityStepper.stepUp(1, max: 1.866), 1.866);
      expect(QuantityStepper.stepUp(1.866, max: 1.866), isNull);
      expect(QuantityStepper.stepUp(7), 8);
    });

    test('− về bội liền trước, không xuống dưới số nhỏ nhất', () {
      expect(QuantityStepper.stepDown(3, min: 0.001), 2);
      expect(QuantityStepper.stepDown(2.5, min: 0.001), 2);
      expect(QuantityStepper.stepDown(1.866, min: 0.001), 1);
      expect(QuantityStepper.stepDown(1, min: 0.001), isNull);
      expect(QuantityStepper.stepDown(0.5, min: 0.001), isNull);
    });

    Future<List<num>> pumpAt(WidgetTester tester, num value) async {
      final changes = <num>[];
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: QuantityStepper(
              value: value,
              min: 0.001,
              max: 1.866,
              onChanged: changes.add,
            ),
          ),
        ),
      );
      return changes;
    }

    Finder button(AppIcons icon) => find.ancestor(
      of: find.byWidgetPredicate((w) => w is AppIcon && w.icon == icon),
      matching: find.byType(InkWell),
    );

    testWidgets('lô còn 1,866 thùng: đang 1 thì + bấm được, lên 1,866', (
      tester,
    ) async {
      final changes = await pumpAt(tester, 1);
      await tester.tap(button(AppIcons.plus));
      await tester.tap(button(AppIcons.minus));
      expect(changes, [1.866]);
    });

    testWidgets('đang 1,866 (hết lô) thì − về 1, + khóa', (tester) async {
      final changes = await pumpAt(tester, 1.866);
      await tester.tap(button(AppIcons.plus));
      await tester.tap(button(AppIcons.minus));
      expect(changes, [1]);
    });
  });
}
