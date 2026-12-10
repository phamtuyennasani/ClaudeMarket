/// Hình thức khách trả tiền (`payment_method`): lúc mua (đơn bán) và lúc trả nợ (lần thu nợ).
/// Giá trị gửi API là tên ([name]): `cash`, `transfer`.
enum SalePaymentMethod {
  cash,
  transfer;

  /// Bản API cũ chưa gửi thì coi là tiền mặt (trước đây sạp chỉ nhận tiền mặt).
  static SalePaymentMethod parse(String? v) =>
      v == 'transfer' ? SalePaymentMethod.transfer : SalePaymentMethod.cash;

  /// "Tiền mặt", "Chuyển khoản".
  String get label => switch (this) {
    SalePaymentMethod.cash => 'Tiền mặt',
    SalePaymentMethod.transfer => 'Chuyển khoản',
  };
}
