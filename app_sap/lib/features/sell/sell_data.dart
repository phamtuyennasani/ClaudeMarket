import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/format.dart';
import '../../core/paged.dart';
import '../../data/order_draft.dart';
import '../../data/session.dart';
import '../../widgets/display.dart';
import 'sell_api.dart';

/// Màu nền dải "Mất kết nối mạng" (Figma A07: #8F1D14). Chưa có trong AppColors.
const kOfflineBannerBg = Color(0xFF8F1D14);

/// Viền nút "Thử lại" trên dải mất mạng: trắng 60%.
const kOfflineButtonBorder = Color(0x99FFFFFF);

/// Chế độ xem mẫu riêng của nhóm Bán hàng (ngoài [DemoState] chung).
const kDemoEmptyStock = 'empty-stock';

/// Từ khóa mẫu ở khung I02 "Tìm sản phẩm, không có kết quả".
const kDemoNoResultQuery = 'dua leo';

/// Dòng phụ đầu trang: "Sạp A1, đơn thứ 7 của ca". [nextOrderNo] là số của đơn sắp lưu
/// trong ca đang mở (`shift.next_order_no` của `GET /me`); chưa mở ca thì chỉ có tên sạp.
String sellSubtitle({required String stallName, required int? nextOrderNo}) =>
    nextOrderNo == null ? stallName : '$stallName, đơn thứ $nextOrderNo của ca';

/// "Lô nhận 05/12, 2 thùng × 340.000đ"; bịch sửa hệ số thì kèm "(12 kg)".
String lineCaption(DraftLine l) {
  final factor = l.factorChanged ? ' (${qty(l.factor)} ${l.baseUnit})' : '';
  return 'Lô nhận ${dayMonth(l.lotReceivedAt)}, ${qty(l.quantity)} ${l.unitName}$factor × ${money(l.unitPrice)}';
}

/// Dòng phụ dưới tên khách ở ô chọn khách.
String customerCaption(DraftCustomer c) {
  if (c.isRetail) return 'Bấm để chọn khách sỉ';
  return c.debt > 0
      ? 'Khách sỉ, đang nợ ${money(c.debt)}'
      : 'Khách sỉ, không nợ';
}

/// Chữ viết tắt trên ô tròn: máy chủ gửi thì dùng, không thì lấy từ tên.
String customerInitials(DraftCustomer c) =>
    c.initials ?? InitialsAvatar.initialsOf(c.name);

/// Màu nhãn theo `payment_status`.
TagTone paymentTone(String status) => switch (status) {
  'paid' => TagTone.success,
  'partial' => TagTone.warn,
  _ => TagTone.orange,
};

/// Các dòng của khối "Kết quả" ở Thanh toán và của hộp "Đã lưu đơn".
List<(String, int)> paymentResultLines({
  required bool retail,
  required String status,
  required int debtAmount,
  required int debtPayment,
  required int change,
  int? debtAfter,
  String debtAfterLabel = 'Nợ của khách sau đơn',
}) => [
  if (status != 'paid') ('Ghi nợ từ đơn này', debtAmount),
  if (debtPayment > 0) ('Trừ vào nợ cũ', debtPayment),
  if (change > 0 || (retail && status == 'paid')) ('Trả lại khách', change),
  if (!retail && debtAfter != null) (debtAfterLabel, debtAfter),
];

/// Gợi ý số tiền tròn cho chip ở màn thanh toán.
/// Khách sỉ: số tròn nhỏ hơn tổng (trả trước một phần). Khách lẻ: số tròn lớn hơn (để thối lại).
List<int> roundSuggestions(int total, {required bool retail}) {
  if (total <= 0) return const [];
  final out = <int>{};
  if (retail) {
    for (final step in const [100000, 500000, 1000000]) {
      final up = (total / step).ceil() * step;
      if (up > total) out.add(up);
      if (out.length == 2) break;
    }
  } else {
    var magnitude = 1;
    while (magnitude * 10 <= total) {
      magnitude *= 10;
    }
    final down = total ~/ magnitude * magnitude;
    for (final v in [down, down ~/ 2, magnitude ~/ 2]) {
      if (v > 0 && v < total) out.add(v);
      if (out.length == 2) break;
    }
  }
  return out.toList();
}

/// Danh mục còn hàng của sạp (`GET /sell/products`), giữ bởi [SellCatalogNotifier].
@immutable
class SellCatalog {
  const SellCatalog({this.products, this.error, this.loading = false});

  /// `null` khi chưa tải lần nào (hiện khung xương).
  final List<SellProduct>? products;

  /// Lỗi của lần tải gần nhất khi chưa có [products].
  final Object? error;
  final bool loading;
}

/// Danh mục còn hàng của sạp. Giữ lại giữa các lần mở màn Bán hàng để không phải hiện khung
/// xương mỗi lần quay lại; tải cả danh mục một lần (ô tìm lọc tại chỗ). Đổi tài khoản thì bỏ
/// danh mục của người trước (xem [accountProvider]).
///
/// Provider không tự tải: màn Bán hàng gọi [SellCatalogNotifier.load] mỗi lần mở.
final sellCatalogProvider = NotifierProvider<SellCatalogNotifier, SellCatalog>(
  SellCatalogNotifier.new,
);

class SellCatalogNotifier extends Notifier<SellCatalog> {
  int? _stallId;

  /// Tăng mỗi lần tải và mỗi lần đổi tài khoản: kết quả của lần tải cũ về muộn thì bỏ.
  int _seq = 0;

  @override
  SellCatalog build() {
    ref.watch(accountProvider);
    _seq++;
    _stallId = null;
    return const SellCatalog();
  }

  /// Tải lại danh mục. Lỗi khi chưa có danh mục thì giữ ở [SellCatalog.error] (màn hiện
  /// "Không tải được"); đã có danh mục cũ thì giữ danh mục cũ và trả lỗi về để báo.
  Future<Object?> load() async {
    var products = state.products;
    final stallId = ref.read(sessionProvider).stallId;
    if (stallId != _stallId) {
      _stallId = stallId;
      products = null;
    }
    final seq = ++_seq;
    state = SellCatalog(products: products, loading: true);
    try {
      final list = await fetchSellProducts();
      if (ref.mounted && seq == _seq) state = SellCatalog(products: list);
      return null;
    } on Object catch (e) {
      if (ref.mounted && seq == _seq) {
        state = products == null
            ? SellCatalog(error: e)
            : SellCatalog(products: products);
      }
      return e;
    }
  }
}

/// Khách sỉ của sạp cho màn Chọn khách, tải theo trang: cuộn gần tới cuối thì tải trang sau.
/// Khóa là từ tìm gửi máy chủ (`q`, đã bỏ khoảng trắng hai đầu); rỗng là mọi khách.
/// Sống theo hộp chọn khách đang mở, nên mỗi lần mở là danh sách mới (nợ của khách luôn mới).
final sellCustomersProvider = NotifierProvider.autoDispose
    .family<SellCustomersNotifier, Paged<CustomerPage>, String>(
      SellCustomersNotifier.new,
    );

class SellCustomersNotifier extends Notifier<Paged<CustomerPage>>
    with PagedLoader<CustomerPage> {
  SellCustomersNotifier(this.query);

  final String query;

  @override
  Paged<CustomerPage> build() => firstLoad();

  @override
  Future<CustomerPage> fetchPage(int page) =>
      fetchSellCustomers(q: query, page: page);
}

/// Đơn vừa lưu ở máy này, để `/ban-hang/da-luu` hiện đúng đơn đó (một lần, xem [take]).
final lastSavedSaleProvider = NotifierProvider<LastSavedSale, SavedSale?>(
  LastSavedSale.new,
);

class LastSavedSale extends Notifier<SavedSale?> {
  @override
  SavedSale? build() {
    ref.watch(accountProvider);
    return null;
  }

  void set(SavedSale sale) => state = sale;

  /// Lấy đơn vừa lưu ra và quên luôn: mở lại đường dẫn thì hiện đơn mới nhất của ca.
  SavedSale? take() {
    final sale = state;
    state = null;
    return sale;
  }
}
