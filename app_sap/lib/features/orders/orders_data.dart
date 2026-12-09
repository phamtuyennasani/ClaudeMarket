import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/painting.dart';

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../data/session.dart';
import '../../widgets/display.dart';
import 'orders_api.dart';

/// Màu riêng của nhóm Đơn và trả hàng (chưa có trong `AppColors`).
abstract final class OrderColors {
  /// Nền thẻ đơn đang chọn trên điện thoại (B01): #F7FBF9.
  static const selectedCardBg = Color(0xFFF7FBF9);

  /// Viền thẻ dòng vừa sửa (B03, thẻ "Su su"): #93B4F5.
  static const editedBorder = Color(0xFF93B4F5);

  /// Chữ "Đã trả 2 bịch" dưới dòng hàng, cùng màu nhãn "Có trả hàng": #0F766E.
  static const returned = Color(0xFF0F766E);
}

/// Nhãn và màu trạng thái thanh toán của một đơn.
extension SaleLabels on Sale {
  TagTone get statusTone => switch (payment) {
    SalePayment.paid => TagTone.success,
    SalePayment.partial => TagTone.warn,
    SalePayment.debt => TagTone.orange,
  };

  /// "Khách đưa 1.000.000đ, ghi nợ 515.000đ" (dòng dưới cùng của thẻ đơn B01).
  String get paymentNote {
    final parts = <String>[
      if (cashGiven > 0 || debt == 0) 'Khách đưa ${money(cashGiven)}',
      if (debt > 0)
        cashGiven > 0 ? 'ghi nợ ${money(debt)}' : 'Ghi nợ ${money(debt)}',
      if (change > 0) 'thối ${money(change)}',
    ];
    return parts.join(', ');
  }

  /// "Khách sỉ, 0908 555 214"; khách lẻ không có dòng này.
  String? get customerNote {
    final c = customer;
    if (c == null) return null;
    final phone = c.phone;
    return phone == null || phone.isEmpty
        ? 'Khách sỉ'
        : 'Khách sỉ, ${formatPhone(phone)}';
  }

  /// "08/12/2026 13:42, Trần Thị Mai bán"
  String get soldNote {
    final when = '${date(createdAt)} ${time(createdAt)}';
    return sellerName == null ? when : '$when, $sellerName bán';
  }
}

extension SaleLineLabels on SaleLine {
  /// "Lô nhận 05/12", thêm quy cách khi một đơn vị không phải 1 kg ("Lô nhận 05/12, Thùng 20 kg").
  String get lotLabel {
    final at = lotReceivedAt;
    final lot = at == null ? 'Lô #$lotId' : 'Lô nhận ${dayMonth(at)}';
    final pack = packagingLabel;
    return unitBaseQty != 1 && pack != null && pack.isNotEmpty
        ? '$lot, $pack'
        : lot;
  }

  /// "2 thùng", "30 kg"
  String get qtyLabel => '${qty(quantity)} $unitName';
}

/// Đọc số lượng người dùng gõ ("2", "2,5"). Ô trống là 0, gõ sai trả về null.
num? parseQty(String text) {
  final s = text.trim().replaceAll(',', '.');
  if (s.isEmpty) return 0;
  final v = double.tryParse(s);
  if (v == null) return null;
  return v == v.roundToDouble() ? v.toInt() : v;
}

/// Đơn trong ca đang mở (`GET /sales`) và chi tiết các đơn đã mở (`GET /sales/{id}`).
///
/// Màn danh sách, ngăn chi tiết, màn sửa đơn và hộp trả hàng cùng đọc ở đây, nên sửa đơn
/// hay trả hàng xong thì mọi chỗ đang hiện đơn đó đổi theo.
class OrdersStore extends ChangeNotifier {
  OrdersStore._();
  static final instance = OrdersStore._();

  /// Lần tải danh sách gần nhất; `null` khi chưa tải xong lần nào.
  ShiftSales? page;

  /// Lỗi của lần tải danh sách gần nhất.
  Object? error;
  bool loading = false;
  int _ticket = 0;

  /// Đơn vừa sửa hoặc vừa trả hàng: tô sáng trong danh sách.
  int? highlightId;

  final _details = <int, Sale>{};
  final _detailErrors = <int, Object>{};

  /// Tải lại đơn của ca. Lỗi giữ ở [error], danh sách cũ (nếu có) vẫn hiện.
  Future<void> load() async {
    final ticket = ++_ticket;
    loading = true;
    notifyListeners();
    try {
      final res = await fetchShiftSales();
      if (ticket != _ticket) return;
      page = res;
      error = null;
    } on Exception catch (e) {
      if (ticket != _ticket) return;
      error = e;
    } finally {
      if (ticket == _ticket) {
        loading = false;
        notifyListeners();
      }
    }
  }

  /// Chi tiết đã tải của đơn [id].
  Sale? detail(int id) => _details[id];

  /// Lỗi của lần tải chi tiết gần nhất (khi chưa có bản nào).
  Object? detailError(int id) => _detailErrors[id];

  /// Tải chi tiết đơn. Trả về đơn, hoặc `null` khi lỗi (lỗi ở [detailError]).
  /// Không gọi trong lúc dựng màn (hàm báo đổi ngay khi bắt đầu).
  Future<Sale?> loadDetail(int id) async {
    if (_detailErrors.remove(id) != null) notifyListeners();
    try {
      final sale = await fetchSale(id);
      _details[id] = sale;
      notifyListeners();
      return sale;
    } on Exception catch (e) {
      _detailErrors[id] = e;
      notifyListeners();
      return null;
    }
  }

  /// Sau khi sửa đơn hoặc trả hàng: giữ bản mới của đơn (máy chủ trả kèm), tô sáng đơn,
  /// tải lại danh sách và ca (chip ca, số đơn trên đầu trang).
  void saleChanged(Sale sale) {
    _details[sale.id] = sale;
    highlightId = sale.id;
    notifyListeners();
    unawaited(load());
    unawaited(_quietly(AppSession.instance.refreshMe));
  }

  static Future<void> _quietly(Future<void> Function() call) async {
    try {
      await call();
    } on ApiException {
      // Mất mạng: chip ca cập nhật ở lần tải sau.
    }
  }
}

/// Đơn có [id] không tìm thấy (đường dẫn sai, đơn của sạp khác).
bool isNotFoundError(Object? e) => e is ApiException && e.isNotFound;
