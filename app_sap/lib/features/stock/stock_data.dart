import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/format.dart';
import '../../core/riverpod.dart';
import '../../data/session.dart';
import 'stock_api.dart';

/// Tăng sau khi đổi giá bán mặc định của một lô; màn tồn kho nghe để tải lại.
final stockRevisionProvider = NotifierProvider<Revision, int>(Revision.new);

/// Tồn kho của vựa đang hiện ở D01, giữ bởi [StockNotifier].
///
/// - Chưa có [data], không có [error]: đang tải lần đầu (màn hiện khung xương).
/// - Chưa có [data], có [error]: tải lần đầu lỗi (màn hiện "Không tải được" và nút Thử lại).
/// - Có [data]: số đang hiện; lần tải lại lỗi thì vẫn giữ số cũ.
@immutable
class StockState {
  const StockState({this.data, this.error});

  final StockData? data;
  final Object? error;
}

/// Tồn kho của màn D01 (`GET /stock`). Tải cả vựa trong một lệnh: đây là hàng đang bán của
/// vựa, gom theo sản phẩm kèm số tổng, nên không chia trang. Rời màn là bỏ.
final stockProvider = NotifierProvider.autoDispose<StockNotifier, StockState>(
  StockNotifier.new,
);

class StockNotifier extends Notifier<StockState> {
  /// Tăng mỗi lần tải: kết quả của lần tải cũ về muộn thì bỏ.
  int _ticket = 0;

  @override
  StockState build() {
    // Đổi tài khoản thì tải lại từ đầu.
    ref.watch(accountProvider);
    // Vừa đổi giá bán mặc định của một lô: tải lại, vẫn giữ số đang hiện.
    ref.listen(stockRevisionProvider, (_, _) => load());
    _ticket++;
    unawaited(Future.microtask(load));
    return const StockState();
  }

  /// Tải (lại) tồn kho. Lỗi nằm ở [StockState.error], số đang hiện vẫn giữ.
  Future<void> load() async {
    if (!ref.mounted) return;
    final ticket = ++_ticket;
    try {
      final data = await fetchStock();
      if (!ref.mounted || ticket != _ticket) return;
      state = StockState(data: data);
    } catch (e) {
      if (!ref.mounted || ticket != _ticket) return;
      state = StockState(data: state.data, error: e);
    }
  }

  /// Bấm "Thử lại" ở màn lỗi: hiện lại khung đang tải rồi tải.
  Future<void> retry() {
    state = StockState(data: state.data);
    return load();
  }
}

/// "Lô nhận 05/12"
String lotRowTitle(StockLot l) => 'Lô nhận ${dayMonth(l.receivedAt)}';

/// "Nhà cung cấp: Vườn rau Đà Lạt"; null khi lô không có nhà cung cấp.
String? lotSupplierText(StockLot l) =>
    l.supplierName == null ? null : 'Nhà cung cấp: ${l.supplierName}';

/// "4 thùng", "142 kg", "300 bó"
String lotUnits(StockLot l, double n) => '${qty(n)} ${l.unitName}';

/// Số còn lại theo quy cách đang bày bán: "4 thùng", lô đã phân lại thì "30 bịch".
String lotRemaining(StockLot l) => '${qty(l.saleUnits)} ${l.saleUnitName}';

/// "22 thùng, 440 kg"; quy cách trùng đơn vị gốc (ký, bó) chỉ ghi một số.
String productQtyText(StockProduct p) {
  final base = '${qty(p.remainingQty)} ${p.baseUnit}';
  if (p.unitName == p.baseUnit) return base;
  return '${qty(p.remainingUnits)} ${p.unitName}, $base';
}

/// "Cà tím, lô nhận 05/12"
String lotTitle(StockLot l) =>
    '${l.productName}, lô nhận ${dayMonth(l.receivedAt)}';

/// "PN-051226-01, thùng 20 kg"
String lotSubtitle(StockLot l) {
  final packaging = l.packagingLabel.toLowerCase();
  final code = l.receiptCode;
  return code == null ? packaging : '$code, $packaging';
}
