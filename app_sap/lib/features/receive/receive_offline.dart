/// Nhận hàng khi mất mạng: lần nhận ghi vào hàng chờ gửi, lô mới bán được ngay trên máy.
/// Xem phần "Bán và thu nợ khi mất mạng" ở `README.md`.
library;

import 'dart:math' as math;

import '../../api/api_client.dart';
import '../../core/format.dart';
import '../../data/offline/outbox.dart';
import '../../data/offline/snapshot.dart';
import 'receive_data.dart';
import '../../widgets/supplier_text.dart';

/// Lần nhận hàng [check] thành một giao dịch của hàng chờ gửi (`POST /receipts/{id}/receive`
/// kèm `revision` của phiếu lúc kiểm: thương lái sửa phiếu sau đó thì máy chủ không nhận).
///
/// [snapshot] là phiếu này trong bản chụp ([OfflineSnapshot.receipt]). Có nó thì mỗi dòng có
/// hàng về mang theo lô sẽ sinh ra (`lot`, mã tạm là số âm của mã dòng, số còn và giá theo số
/// vựa nhận thật) và sản phẩm (`product`), để màn Bán hàng lúc mất mạng bán được lô đó ngay.
/// Không có (phiếu đến sau lần chụp cuối) thì vẫn ghi được, nhưng lô chỉ bán được sau khi gửi.
///
/// Nhập nhiều hơn số trên phiếu thì kho chỉ tăng theo số trên phiếu (`ReceiptService::receive`),
/// nên lô trên máy và dòng hiện ở màn Chờ gửi cũng tính bằng số đó; nội dung gửi giữ số đã nhập
/// để thương lái lập phiếu cho phần dư.
OutboxOp receiptOp({
  required ReceiptCheck check,
  Json? snapshot,
  required int userId,
  String? userName,
  required int? stallId,
  DateTime? now,
}) {
  final at = now ?? DateTime.now();
  final r = check.receipt;
  final previews = {
    for (final l in snapshot?.objList('lines') ?? const <Json>[])
      l.integer('id'): l,
  };
  num counted(LineCheck l) => math.min(l.received ?? 0, l.line.expectedQty);
  return OutboxOp(
    id: newOutboxId(),
    kind: OutboxKind.receipt,
    userId: userId,
    userName: userName,
    stallId: stallId,
    createdAt: at,
    path: ApiPaths.receiptReceive(r.id),
    body: {
      'lines': [for (final l in check.payload()) l.toJson()],
      'revision': r.revision,
      'note': ?check.sentNote,
    },
    info: {
      'receipt_id': r.id,
      'code': r.code,
      'revision': r.revision,
      'note': ?check.sentNote,
      'lines': [
        for (final l in check.lines)
          {
            'line_id': l.line.id,
            'product_name': l.line.productName,
            'supplier_name': l.line.supplierName,
            'unit_name': l.line.unit,
            'expected': l.line.expectedQty,
            'received': counted(l),
            'price': l.price,
            if (previews[l.line.id] case final p?)
              if (receivedLot(p, received: counted(l), price: l.price, at: at)
                  case final lot?) ...{
                'lot': lot,
                'product': p.obj('product'),
              },
          },
      ],
    },
  );
}

/// Lô sinh ra khi vựa nhận [received] (theo quy cách của dòng) với giá bán mặc định [price],
/// từ `lot_preview` của dòng [line] trong bản chụp. `null` khi hàng không về hoặc bản chụp
/// không có lô xem trước. Cùng cách tính với máy chủ (`SellController::saleOptions`).
Json? receivedLot(
  Json line, {
  required num received,
  required int? price,
  required DateTime at,
}) {
  final preview = line.objOrNull('lot_preview');
  if (preview == null || received <= 0) return null;
  final unitBase = milli(preview.obj('packaging')['base_qty']);
  final base = toBaseMilli(received, qtyNum(unitBase));
  final units = qtyNum(toUnits(base, unitBase));
  return {
    ...preview,
    'id': -line.integer('id'),
    // Giờ máy lúc nhận, đọc như giờ ở chợ (`parseApiDate` bỏ múi giờ).
    'received_at': at.toIso8601String(),
    'age_days': 0,
    'is_aging': false,
    'is_oldest': false,
    'received_qty': qtyNum(base),
    'received_units': units,
    'adjusted_qty': 0,
    'remaining_qty': qtyNum(base),
    'remaining_units': units,
    'default_sale_price': price,
    'sale_options': [
      for (final o in preview.objList('sale_options'))
        {
          ...o,
          'suggested_price': price == null || unitBase <= 0
              ? null
              : (price * milli(o['base_qty']) / unitBase).round(),
          'max_quantity': qtyNum(toUnits(base, milli(o['base_qty']))),
        },
    ],
  };
}

/// "PN-081226-03" của một lần nhận hàng trong hàng chờ.
String receiptCodeOf(OutboxOp op) => op.info.strOrNull('code') ?? 'phiếu';

/// "Su su 8 bịch, Cà tím 0 (không về)" của một lần nhận hàng trong hàng chờ.
String receiptLinesText(OutboxOp op) => [
  for (final l in op.info.objList('lines'))
    (l['received'] as num? ?? 0) <= 0
        ? '${productLabel(l.str('product_name'), l.supplierName)} không về'
        : '${productLabel(l.str('product_name'), l.supplierName)} ${qty(l['received'] as num)} ${l['unit_name']}',
].join(', ');
