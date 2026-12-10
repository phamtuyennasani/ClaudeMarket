import 'package:app_sap/widgets/product_photo.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('chữ cái đầu viết hoa, kể cả chữ có dấu', () {
    expect(ProductPhoto.letterOf('Cà tím'), 'C');
    expect(ProductPhoto.letterOf('  ớt hiểm'), 'Ớ');
    expect(ProductPhoto.letterOf(''), '');
  });

  test('màu chọn theo tổng mã chữ của tên, cùng cách với CRM', () {
    // "Su su": 83 + 117 + 32 + 115 + 117 = 464, 464 % 6 = 2 (xanh dương).
    expect(ProductPhoto.toneOf('Su su'), (
      const Color(0xFFE7EFFE),
      const Color(0xFF1D4ED8),
    ));
    expect(ProductPhoto.toneOf(' Su su '), ProductPhoto.toneOf('Su su'));
  });
}
