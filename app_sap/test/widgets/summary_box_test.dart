import 'package:app_sap/widgets/display.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/test_app.dart';

void main() {
  setUpAppTests();

  Future<void> pumpBox(WidgetTester tester, List<SummaryLine> lines) =>
      tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: Center(
              child: SizedBox(
                width: 340, // thẻ trên điện thoại
                child: SummaryBox(lines: lines),
              ),
            ),
          ),
        ),
      );

  testWidgets('nhãn dài, giá trị ngắn: nhãn nằm trên một dòng', (tester) async {
    await pumpBox(tester, const [
      SummaryLine('Tổng tiền', '8.540.000đ', emphasis: true),
      SummaryLine('Ghi nợ từ đơn này', '2.790.000đ'),
      SummaryLine('Nợ của khách sau đơn', '12.345.000đ'),
    ]);
    expect(tester.getSize(find.text('Ghi nợ từ đơn này')).height, 22);
    expect(tester.getSize(find.text('2.790.000đ')).height, 22);
    expect(tester.getSize(find.text('Nợ của khách sau đơn')).height, 22);
    expect(tester.getSize(find.text('12.345.000đ')).height, 22);
  });

  testWidgets('giá trị dài xuống dòng, không tràn', (tester) async {
    const name =
        'Cô Ba Hạnh, vựa rau Chợ thương lái Bình Điền, vựa số 12 dãy B, quận 8';
    await pumpBox(tester, const [SummaryLine('Khách', name)]);
    expect(tester.takeException(), isNull);
    expect(tester.getSize(find.text('Khách')).height, 22);
    expect(tester.getSize(find.text(name)).height, greaterThan(22));
  });
}
