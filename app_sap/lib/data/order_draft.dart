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
  });

  /// Một khách trong `GET /customers` (màn Chọn khách).
  factory DraftCustomer.fromJson(Json j) => DraftCustomer(
    id: j.integer('id'),
    name: j.str('name'),
    initials: j.strOrNull('initials'),
    phone: j.strOrNull('phone'),
    debt: j.integerOrNull('debt_balance') ?? 0,
  );

  final int? id;
  final String name;

  /// Chữ viết tắt máy chủ gửi ("ÚM"); khách lẻ thì tự lấy từ tên.
  final String? initials;
  final String? phone;

  /// Nợ của khách sỉ lúc chọn, để hiện "đang nợ ...". Màn Thanh toán lấy nợ thật từ `POST /sales/quote`.
  final int debt;

  bool get isRetail => id == null;

  static const retail = DraftCustomer(name: 'Khách lẻ');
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

  /// Ảnh sản phẩm (`image_url`), null khi đầu mối chưa tải ảnh.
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

  DraftLine copyWith({num? quantity, int? unitPrice}) => DraftLine(
    productId: productId,
    productName: productName,
    imageUrl: imageUrl,
    lotId: lotId,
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
  });

  final DraftCustomer customer;

  /// Các dòng của đơn, theo thứ tự thêm. Không sửa được tại chỗ.
  final List<DraftLine> lines;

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

  OrderDraft _withLines(List<DraftLine> lines) =>
      OrderDraft(customer: customer, lines: List.unmodifiable(lines));
}

/// Đơn đang tạo của app. Đổi tài khoản thì làm trống (xem [accountProvider]), để người sau
/// không thấy đơn dở của người trước.
final orderDraftProvider = NotifierProvider<OrderDraftNotifier, OrderDraft>(
  OrderDraftNotifier.new,
);

class OrderDraftNotifier extends Notifier<OrderDraft> {
  /// Mã `Idempotency-Key` của lần lưu đang dở. Tạo khi bấm "Lưu đơn" lần đầu,
  /// giữ tới khi lưu xong để mất mạng thì gửi lại đúng mã đó.
  String? _saveKey;

  @override
  OrderDraft build() {
    ref.watch(accountProvider);
    _saveKey = null;
    return const OrderDraft();
  }

  void setCustomer(DraftCustomer value) =>
      state = OrderDraft(customer: value, lines: state.lines);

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
  void clear() {
    _saveKey = null;
    state = const OrderDraft();
  }

  /// Mã cho header `Idempotency-Key` của lần lưu này.
  String get saveKey => _saveKey ??= ApiClient.newIdempotencyKey();

  /// Bỏ mã đang giữ (máy chủ báo mã đã dùng cho một lệnh khác).
  void dropSaveKey() => _saveKey = null;
}
