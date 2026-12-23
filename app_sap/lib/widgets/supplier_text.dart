import 'package:flutter/material.dart';

import '../api/json.dart';
import '../core/theme.dart';

/// Nhà cung cấp hàng trong kết quả API. Một sản phẩm có thể lấy của nhiều nhà cung cấp nên app hiện
/// tên nhà cung cấp ở mọi chỗ có sản phẩm. Máy chủ cũ chưa gửi thì coi như không có.
extension SupplierJson on Json {
  /// Của một lô, một dòng đơn hay một dòng phiếu (`supplier_name`); `null` khi không ghi.
  String? get supplierName => switch (strOrNull('supplier_name')?.trim()) {
    final name? when name.isNotEmpty => name,
    _ => null,
  };

  /// Của một sản phẩm gộp nhiều lô (`supplier_names`), không lặp.
  List<String> get supplierNames => [
    for (final name in this['supplier_names'] as List? ?? const [])
      if (name != null && '$name'.trim().isNotEmpty) '$name'.trim(),
  ];
}

/// "Cà tím (Vườn rau Đà Lạt)" cho câu báo và danh sách viết liền; không có nhà cung cấp thì chỉ
/// tên sản phẩm. Cùng cách ghi với máy chủ (`HasProductLabel`).
String productLabel(String product, String? supplier) =>
    supplier == null || supplier.isEmpty ? product : '$product ($supplier)';

/// Dòng tên nhà cung cấp ngay dưới tên sản phẩm; không có nhà cung cấp thì không chiếm chỗ.
class SupplierText extends StatelessWidget {
  const SupplierText(this.name, {super.key, this.size = 12.5, this.lh = 16.5});

  /// Sản phẩm gộp nhiều lô: "Vườn rau Đà Lạt, Hợp tác xã Lâm Đồng".
  SupplierText.all(
    List<String> names, {
    super.key,
    this.size = 12.5,
    this.lh = 16.5,
  }) : name = names.join(', ');

  final String? name;
  final double size;
  final double lh;

  @override
  Widget build(BuildContext context) {
    final text = name;
    if (text == null || text.isEmpty) return const SizedBox.shrink();
    return Text(
      text,
      // Cột hẹp trên điện thoại vẫn đọc đủ tên.
      maxLines: 2,
      overflow: TextOverflow.ellipsis,
      style: AppText.s(size, w: AppText.medium, c: AppColors.textLabel, lh: lh),
    );
  }
}
