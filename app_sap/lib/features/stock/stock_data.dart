import 'package:flutter/foundation.dart';

import '../../core/format.dart';
import 'stock_api.dart';

/// Tăng sau khi đổi giá bán mặc định của một lô; màn tồn kho nghe để tải lại.
final stockRevision = ValueNotifier<int>(0);

void stockChanged() => stockRevision.value++;

/// "Lô nhận 05/12"
String lotRowTitle(StockLot l) => 'Lô nhận ${dayMonth(l.receivedAt)}';

/// "4 thùng", "142 kg", "300 bó"
String lotUnits(StockLot l, double n) => '${qty(n)} ${l.unitName}';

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
