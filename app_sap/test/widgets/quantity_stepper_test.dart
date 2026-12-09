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
}
