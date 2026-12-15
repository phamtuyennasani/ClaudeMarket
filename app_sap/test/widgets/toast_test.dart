import 'package:app_sap/core/theme.dart';
import 'package:app_sap/widgets/app_icon.dart';
import 'package:app_sap/widgets/toast.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/test_app.dart';

void main() {
  setUpAppTests();

  /// Màn có nút đáy giống `PhoneActionBar`; bấm "Báo" thì gọi [show].
  Future<void> pumpScreen(
    WidgetTester tester,
    void Function(BuildContext) show,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Builder(
            builder: (context) => Column(
              children: [
                const Spacer(),
                TextButton(
                  onPressed: () => show(context),
                  child: const Text('Báo'),
                ),
                const SizedBox(height: 56, child: Text('Nút đáy')),
              ],
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.text('Báo'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
  }

  Color iconColor(WidgetTester tester) =>
      tester.widget<AppIcon>(find.byType(AppIcon)).color;

  testWidgets('hiện ở đầu màn, không che nút dưới cùng', (tester) async {
    setScreenSize(tester, phoneSize);
    await pumpScreen(tester, (c) => showToast(c, 'Giá cho lái chưa đổi.'));

    final toast = tester.getRect(find.text('Giá cho lái chưa đổi.'));
    final bottom = tester.getRect(find.text('Nút đáy'));
    expect(toast.bottom, lessThan(phoneSize.height / 3));
    expect(toast.overlaps(bottom), isFalse);
  });

  testWidgets('đoán loại theo câu: "Đã ..." là xong việc, "Không ..." là lỗi', (
    tester,
  ) async {
    await pumpScreen(tester, (c) => showToast(c, 'Đã lưu giá cho lái.'));
    expect(iconColor(tester), AppColors.primary);

    await pumpScreen(
      tester,
      (c) => showToast(c, 'Không đọc được tệp đã chọn.'),
    );
    expect(iconColor(tester), AppColors.danger);

    await pumpScreen(
      tester,
      (c) => showToast(
        c,
        'Đã đổi giá, thấp hơn giá cho lái.',
        tone: ToastTone.warn,
      ),
    );
    expect(iconColor(tester), const Color(0xFFB45309));
  });

  testWidgets('thông báo mới thay thông báo cũ', (tester) async {
    await pumpScreen(tester, (c) {
      showToast(c, 'Thứ nhất');
      showToast(c, 'Thứ hai');
    });
    expect(find.text('Thứ nhất'), findsNothing);
    expect(find.text('Thứ hai'), findsOneWidget);
  });

  testWidgets('tự ẩn sau vài giây, chạm thì ẩn ngay', (tester) async {
    await pumpScreen(tester, (c) => showToast(c, 'Khách này đang không nợ'));
    await tester.pump(const Duration(seconds: 3));
    await tester.pump(const Duration(milliseconds: 300));
    await tester.pump();
    expect(find.text('Khách này đang không nợ'), findsNothing);

    await tester.tap(find.text('Báo'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    await tester.tap(find.text('Khách này đang không nợ'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    await tester.pump();
    expect(find.text('Khách này đang không nợ'), findsNothing);
  });
}
