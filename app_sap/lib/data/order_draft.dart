import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../api/api_client.dart';
import 'payment_method.dart';
import 'session.dart';

/// Khách của đơn đang tạo. [id] là `null` thì là khách lẻ (gửi `customer_id: null`).
@immutable
class DraftCustomer {
  const DraftCustomer({
    this.id,
    required this.name,
    this.initials,
    this.phone,
    this.debt = 0,
    this.imageUrl,
  });

  /// Một khách trong `GET /customers` (màn Chọn khách).
  factory DraftCustomer.fromJson(Json j) => DraftCustomer(
    id: j.integer('id'),
    name: j.str('name'),
    initials: j.strOrNull('initials'),
    phone: j.strOrNull('phone'),
    debt: j.integerOrNull('debt_balance') ?? 0,
    imageUrl: j.strOrNull('image_url'),
  );

  final int? id;
  final String name;

  /// Chữ viết tắt máy chủ gửi ("ÚM"); khách lẻ thì tự lấy từ tên.
  final String? initials;
  final String? phone;

  /// Nợ của khách sỉ lúc chọn, để hiện "đang nợ ...". Màn Thanh toán lấy nợ thật từ `POST /sales/quote`.
  final int debt;

  /// Ảnh vựa chụp cho khách (`image_url`), `null` khi chưa có ảnh hoặc là khách lẻ.
  final String? imageUrl;

  bool get isRetail => id == null;

  /// Khách thêm lúc mất mạng, chưa lên máy chủ: [id] là mã tạm (số âm). Đơn của khách này
  /// xếp hàng sau lệnh thêm khách.
  bool get isLocal => (id ?? 0) < 0;

  static const retail = DraftCustomer(name: 'Khách lẻ');

  /// Lưu trên máy cùng đơn chờ gửi, để mở lại đơn.
  Json toStorage() => {
    'id': id,
    'name': name,
    'initials': initials,
    'phone': phone,
    'debt_balance': debt,
    'image_url': imageUrl,
  };

  factory DraftCustomer.fromStorage(Json j) =>
      j['id'] == null ? DraftCustomer.retail : DraftCustomer.fromJson(j);
}

/// Một dòng của đơn đang tạo: lô, cách bán, số lượng và giá.
///
/// Cách bán theo bảng "Cách bán" của `POST /sales` (`backend/docs/api-app-sap.md`):
/// - quy cách nhập của lô: gửi [packagingId] của lô;
/// - đơn vị gốc (ký, bó): gửi `by_base_unit: true`;
/// - quy cách khác của sản phẩm: gửi [packagingId], bịch, thùng thực tế khác hệ số
///   mặc định thì gửi thêm `unit_base_qty`.
@immutable
class DraftLine {
  const DraftLine({
    required this.productId,
    required this.productName,
    this.supplierName,
    this.imageUrl,
    required this.lotId,
    required this.lotReceivedAt,
    required this.packagingId,
    required this.byBaseUnit,
    required this.factorEditable,
    required this.defaultFactor,
    required this.factor,
    required this.optionLabel,
    required this.unitName,
    required this.baseUnit,
    required this.quantity,
    required this.unitPrice,
  });

  final int productId;
  final String productName;

  /// Nhà cung cấp hàng của lô, null khi lô không ghi.
  final String? supplierName;

  /// Ảnh sản phẩm (`image_url`), null khi thương lái chưa tải ảnh.
  final String? imageUrl;
  final int lotId;
  final DateTime lotReceivedAt;

  /// Quy cách đã chọn; `null` khi bán theo đơn vị gốc mà sản phẩm không khai quy cách hệ số 1.
  final int? packagingId;
  final bool byBaseUnit;

  /// Cách bán thứ ba (quy cách khác của sản phẩm): hệ số sửa được.
  final bool factorEditable;

  /// Hệ số mặc định của cách bán ("Bịch 10 kg" là 10).
  final double defaultFactor;

  /// Hệ số dùng cho dòng này (bằng [defaultFactor] trừ khi người bán sửa).
  final double factor;

  /// "Thùng 20 kg", "Ký".
  final String optionLabel;

  /// Đơn vị đi sau số lượng: "thùng", "kg", "bó".
  final String unitName;

  /// Đơn vị gốc của sản phẩm ("kg", "bó").
  final String baseUnit;
  final num quantity;
  final int unitPrice;

  /// Thành tiền, làm tròn tới đồng như máy chủ.
  int get total => (quantity * unitPrice).round();

  /// Bán với giá 0đ: chưa chốt giá, nhập sau.
  bool get unpriced => unitPrice == 0;

  /// Người bán đã sửa hệ số (chỉ có ở cách bán thứ ba).
  bool get factorChanged => factorEditable && factor != defaultFactor;

  /// Cùng lô, cùng cách bán và cùng hệ số.
  bool sameSaleAs(DraftLine other) =>
      lotId == other.lotId &&
      packagingId == other.packagingId &&
      byBaseUnit == other.byBaseUnit &&
      factor == other.factor;

  /// Một dòng trong `lines` của `POST /sales`.
  Json toJson() => {
    'lot_id': lotId,
    if (byBaseUnit)
      'by_base_unit': true
    else if (packagingId != null)
      'packaging_id': packagingId,
    if (factorChanged) 'unit_base_qty': _jsonNum(factor),
    'quantity': _jsonNum(quantity),
    'unit_price': unitPrice,
  };

  /// Lưu trên máy cùng đơn chờ gửi, để hiện ở màn Chờ gửi và mở lại đơn.
  Json toStorage() => {
    'product_id': productId,
    'product_name': productName,
    'supplier_name': supplierName,
    'image_url': imageUrl,
    'lot_id': lotId,
    'lot_received_at': lotReceivedAt.toIso8601String(),
    'packaging_id': packagingId,
    'by_base_unit': byBaseUnit,
    'factor_editable': factorEditable,
    'default_factor': defaultFactor,
    'factor': factor,
    'option_label': optionLabel,
    'unit_name': unitName,
    'base_unit': baseUnit,
    'quantity': quantity,
    'unit_price': unitPrice,
  };

  factory DraftLine.fromStorage(Json j) => DraftLine(
    productId: j.integer('product_id'),
    productName: j.str('product_name'),
    supplierName: j.strOrNull('supplier_name'),
    imageUrl: j.strOrNull('image_url'),
    lotId: j.integer('lot_id'),
    lotReceivedAt: DateTime.parse(j.str('lot_received_at')),
    packagingId: j.integerOrNull('packaging_id'),
    byBaseUnit: j.flag('by_base_unit'),
    factorEditable: j.flag('factor_editable'),
    defaultFactor: j.number('default_factor'),
    factor: j.number('factor'),
    optionLabel: j.str('option_label'),
    unitName: j.str('unit_name'),
    baseUnit: j.str('base_unit'),
    quantity: j['quantity'] as num,
    unitPrice: j.integer('unit_price'),
  );

  DraftLine copyWith({num? quantity, int? unitPrice, int? lotId}) => DraftLine(
    productId: productId,
    productName: productName,
    supplierName: supplierName,
    imageUrl: imageUrl,
    lotId: lotId ?? this.lotId,
    lotReceivedAt: lotReceivedAt,
    packagingId: packagingId,
    byBaseUnit: byBaseUnit,
    factorEditable: factorEditable,
    defaultFactor: defaultFactor,
    factor: factor,
    optionLabel: optionLabel,
    unitName: unitName,
    baseUnit: baseUnit,
    quantity: quantity ?? this.quantity,
    unitPrice: unitPrice ?? this.unitPrice,
  );

  /// 2.0 gửi thành 2, 2.5 giữ nguyên.
  static num _jsonNum(num v) => v == v.roundToDouble() ? v.toInt() : v;
}

/// Đơn đang tạo ở màn Bán hàng (A02 đến A06). Dùng chung cho điện thoại và tablet.
/// Bắt đầu rỗng, khách mặc định là khách lẻ.
///
/// Không đổi tại chỗ: đọc bằng `ref.watch(orderDraftProvider)`, sửa qua [OrderDraftNotifier]
/// (`ref.read(orderDraftProvider.notifier)`). `const OrderDraft()` là một đơn trống, dùng
/// cho chế độ xem mẫu "đơn trống" để không đụng tới đơn thật.
@immutable
class OrderDraft {
  const OrderDraft({
    this.customer = DraftCustomer.retail,
    this.lines = const [],
    this.replaces,
    this.note = '',
  });

  final DraftCustomer customer;

  /// Các dòng của đơn, theo thứ tự thêm. Không sửa được tại chỗ.
  final List<DraftLine> lines;

  /// Đơn này là bản đang sửa của một đơn "cần xem lại" trong hàng chờ gửi (mã của đơn đó).
  /// Bản cũ vẫn nằm trên máy tới khi đơn này lưu xong (`SyncNotifier.submit`); bỏ hết dòng thì
  /// thôi không thay nữa.
  final String? replaces;

  /// Ghi chú của đơn, nhập ở Thanh toán; trống là không ghi. Nằm ở đơn nên quay lại thêm hàng
  /// rồi mở lại Thanh toán vẫn còn; bỏ hết dòng thì bỏ theo.
  final String note;

  int get total => lines.fold(0, (sum, l) => sum + l.total);
  bool get isEmpty => lines.isEmpty;
  int get lineCount => lines.length;

  bool containsProduct(int productId) =>
      lines.any((l) => l.productId == productId);

  /// Nội dung `POST /sales/quote` và `POST /sales`.
  /// Thân `POST /sales` và `POST /sales/quote`. [method] là hình thức của tiền khách đưa.
  Json saleBody({
    required int cashGiven,
    SalePaymentMethod method = SalePaymentMethod.cash,
  }) => {
    'customer_id': customer.id,
    'cash_given': cashGiven,
    'payment_method': method.name,
    'lines': [for (final l in lines) l.toJson()],
  };

  OrderDraft _withLines(List<DraftLine> lines) => OrderDraft(
    customer: customer,
    lines: List.unmodifiable(lines),
    replaces: lines.isEmpty ? null : replaces,
    note: lines.isEmpty ? '' : note,
  );
}

/// Đơn đang tạo của app. Đổi tài khoản thì làm trống (xem [accountProvider]), để người sau
/// không thấy đơn dở của người trước.
final orderDraftProvider = NotifierProvider<OrderDraftNotifier, OrderDraft>(
  OrderDraftNotifier.new,
);

class OrderDraftNotifier extends Notifier<OrderDraft> {
  @override
  OrderDraft build() {
    ref.watch(accountProvider);
    return const OrderDraft();
  }

  void setCustomer(DraftCustomer value) => state = OrderDraft(
    customer: value,
    lines: state.lines,
    replaces: state.replaces,
    note: state.note,
  );

  void setNote(String value) => state = OrderDraft(
    customer: state.customer,
    lines: state.lines,
    replaces: state.replaces,
    note: value.trim(),
  );

  /// Khách của đơn đang tạo được thêm lúc mất mạng (mã tạm [temp]) vừa có mã thật [real]
  /// trên máy chủ: đơn lưu sau đó gửi thẳng cho khách thật.
  void remapCustomer(int temp, int real) {
    final c = state.customer;
    if (c.id != temp) return;
    setCustomer(
      DraftCustomer(
        id: real,
        name: c.name,
        initials: c.initials,
        phone: c.phone,
        debt: c.debt,
        imageUrl: c.imageUrl,
      ),
    );
  }

  /// Lô nhận lúc mất mạng của các dòng đang tạo vừa có mã thật trên máy chủ ([lots]: mã tạm
  /// sang mã thật): đơn lưu sau đó gửi thẳng đúng lô.
  void remapLots(Map<int, int> lots) {
    if (!state.lines.any((l) => lots.containsKey(l.lotId))) return;
    state = state._withLines([
      for (final l in state.lines)
        lots[l.lotId] == null ? l : l.copyWith(lotId: lots[l.lotId]),
    ]);
  }

  /// Thêm dòng; trùng lô, cách bán và giá với một dòng có sẵn thì cộng dồn số lượng.
  void addLine(DraftLine line) {
    final lines = [...state.lines];
    final i = lines.indexWhere(
      (l) => l.sameSaleAs(line) && l.unitPrice == line.unitPrice,
    );
    if (i >= 0) {
      lines[i] = lines[i].copyWith(quantity: lines[i].quantity + line.quantity);
    } else {
      lines.add(line);
    }
    state = state._withLines(lines);
  }

  void updateLine(int index, DraftLine line) =>
      state = state._withLines([...state.lines]..[index] = line);

  void removeLine(int index) =>
      state = state._withLines([...state.lines]..removeAt(index));

  /// Sau khi lưu đơn: làm trống để bán đơn tiếp theo.
  void clear() => state = const OrderDraft();

  /// Mở lại một đơn máy chủ không nhận lúc gửi bù (lô đã hết, nợ đã đổi): đơn đang tạo thành
  /// đơn đó để sửa rồi lưu lại. Lần lưu này là lệnh mới, mã mới; [replaces] là mã của đơn cũ
  /// trong hàng chờ, bị thay khi lần lưu này xong.
  void restore(
    DraftCustomer customer,
    List<DraftLine> lines, {
    String? replaces,
    String note = '',
  }) => state = OrderDraft(
    customer: customer,
    lines: List.unmodifiable(lines),
    replaces: lines.isEmpty ? null : replaces,
    note: lines.isEmpty ? '' : note,
  );
}
