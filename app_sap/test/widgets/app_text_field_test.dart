import 'package:app_sap/widgets/inputs.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/test_app.dart';

void main() {
  setUpAppTests();

  Widget field(FocusNode focus, String key) => MaterialApp(
    home: Scaffold(
      body: AppTextField(key: ValueKey(key), focusNode: focus),
    ),
  );

  testWidgets('ô đã đóng thì thôi theo dõi con trỏ của màn chứa nó', (
    tester,
  ) async {
    final focus = FocusNode();
    addTearDown(focus.dispose);

    // Màn đổi bố cục thì ô cũ đóng, ô mới dùng lại con trỏ của màn.
    await tester.pumpWidget(field(focus, 'cũ'));
    await tester.pumpWidget(field(focus, 'mới'));

    focus.requestFocus();
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    expect(focus.hasFocus, isTrue);

    focus.unfocus();
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  });
}
