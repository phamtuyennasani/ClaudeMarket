import 'package:flutter/material.dart';

import '../core/theme.dart';
import 'display.dart';

/// Hàng bán trước với giá 0đ khi chưa chốt giá. Giá nhập sau ở Sửa đơn, chậm nhất là lúc chốt ca:
/// ca đã chốt thì không sửa đơn được nữa, nên máy chủ không cho chốt khi còn món chưa có giá.
///
/// Nhãn cam trên đơn và dòng hàng chưa chốt giá.
class UnpricedTag extends StatelessWidget {
  const UnpricedTag({super.key, this.fontSize = 12.5});

  final double fontSize;

  @override
  Widget build(BuildContext context) => StatusTag(
    'Chưa chốt giá',
    tone: TagTone.orange,
    dot: true,
    fontSize: fontSize,
  );
}

/// Dòng nhắc dưới ô giá đang là 0đ.
class UnpricedHint extends StatelessWidget {
  const UnpricedHint({super.key});

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 6),
    child: Text(
      'Chưa chốt giá, nhập giá trước khi chốt ca',
      style: AppText.s(
        12.5,
        w: AppText.medium,
        c: AppColors.orangeText,
        lh: 18,
      ),
    ),
  );
}

/// Khung nhắc ở màn Thanh toán, hộp "Đã lưu đơn" và chi tiết đơn: đơn còn [count] món 0đ.
class UnpricedNote extends StatelessWidget {
  const UnpricedNote({super.key, required this.count});

  final int count;

  @override
  Widget build(BuildContext context) => Callout(
    '$count món chưa chốt giá (0đ). Có giá thì mở đơn, bấm Sửa đơn để nhập, chậm nhất là lúc chốt ca.',
    key: const Key('unpriced-note'),
    tone: CalloutTone.warn,
  );
}
