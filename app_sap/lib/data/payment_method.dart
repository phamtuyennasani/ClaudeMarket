/// Hình thức khách trả tiền (`payment_method`): lúc mua (đơn bán) và lúc trả nợ (lần thu nợ).
/// Giá trị gửi API là tên ([name]): `cash`, `transfer`.
enum SalePaymentMethod {
  cash,
  transfer;

  /// Bản API cũ chưa gửi thì coi là tiền mặt (trước đây vựa chỉ nhận tiền mặt).
  static SalePaymentMethod parse(String? v) =>
      v == 'transfer' ? SalePaymentMethod.transfer : SalePaymentMethod.cash;

  /// "Tiền mặt", "Chuyển khoản".
  String get label => switch (this) {
    SalePaymentMethod.cash => 'Tiền mặt',
    SalePaymentMethod.transfer => 'Chuyển khoản',
  };
}

/// Thẻ chọn ở "Hình thức trả". Khách lẻ phải trả đủ nên không có [debt].
enum PayTab {
  /// Khách chưa trả đồng nào, ghi nợ nguyên đơn.
  debt('Ghi nợ', 4),
  cash('Tiền mặt', 5),
  transfer('Chuyển khoản', 7);

  const PayTab(this.label, this.flex);
  final String label;

  /// Phần bề rộng khi đủ ba thẻ, để chữ "Chuyển khoản" không sát mép trên máy 360.
  final int flex;

  /// Thẻ đúng với tiền khách đã trả [paid] bằng [method].
  static PayTab ofPaid(int paid, SalePaymentMethod method) => paid <= 0
      ? debt
      : (method == SalePaymentMethod.transfer ? transfer : cash);

  /// Hình thức gửi máy chủ; ghi nợ gửi như đơn tiền mặt chưa trả đồng nào.
  SalePaymentMethod get method =>
      this == transfer ? SalePaymentMethod.transfer : SalePaymentMethod.cash;

  static List<PayTab> of({required bool retail}) =>
      retail ? const [cash, transfer] : values;
}
