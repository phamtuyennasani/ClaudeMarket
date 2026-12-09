import 'package:app_sap/core/layout.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  const landscape = [
    DeviceOrientation.landscapeLeft,
    DeviceOrientation.landscapeRight,
  ];

  group('allowedOrientations', () {
    test(
      'máy tính bảng chỉ xoay ngang, cầm dọc hay ngang lúc mở app cũng vậy',
      () {
        // iPad Pro 11 inch, iPad mini, máy tính bảng Android 7 inch.
        expect(allowedOrientations(const Size(834, 1194)), landscape);
        expect(allowedOrientations(const Size(1194, 834)), landscape);
        expect(allowedOrientations(const Size(744, 1133)), landscape);
        expect(allowedOrientations(const Size(600, 960)), landscape);
      },
    );

    test('máy tính bảng xoay ngang luôn đủ bề rộng cho bố cục tablet', () {
      for (final s in const [
        Size(834, 1194),
        Size(744, 1133),
        Size(600, 960),
      ]) {
        expect(s.longestSide, greaterThanOrEqualTo(kTabletBreakpoint));
      }
    });

    test('điện thoại chỉ dựng dọc, cầm dọc hay ngang lúc mở app cũng vậy', () {
      const portrait = [DeviceOrientation.portraitUp];
      // iPhone 15 Pro, iPhone 15 Pro xoay ngang, Pixel 8.
      expect(allowedOrientations(const Size(393, 852)), portrait);
      expect(allowedOrientations(const Size(852, 393)), portrait);
      expect(allowedOrientations(const Size(412, 915)), portrait);
    });
  });
}
