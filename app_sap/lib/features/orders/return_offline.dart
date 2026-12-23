/// Khách trả hàng khi mất mạng. Chỉ với đơn không ghi nợ (khách lẻ, hoặc khách sỉ đã trả đủ):
/// khi đó máy chủ không trừ nợ mà trả lại đủ bằng tiền mặt, nên số tiền vựa trả khách lúc mất
/// mạng không phụ thuộc nợ của khách lúc gửi. Xem phần "Bán và thu nợ khi mất mạng" ở
/// `README.md`.
library;

import '../../api/api_client.dart';
import '../../data/offline/outbox.dart';
import '../../data/offline/snapshot.dart';
import 'orders_api.dart';

/// Lần trả hàng của đơn này ghi được khi mất mạng: đơn không có phần ghi nợ.
bool returnableOffline(Sale sale) => sale.debt == 0;

/// Phần đã trả của từng dòng đơn [saleId] trong các lần trả hàng trên máy mà bản đơn đang xem
/// chưa có, theo id dòng: lượng (phần nghìn, theo quy cách của dòng) và tiền. Gồm lần trả còn
/// nằm trên máy (chờ gửi, cần xem lại) và lần đã gửi sau [since] (giờ tải bản đơn giữ trên
/// máy; `null` khi bản đơn vừa tải từ máy chủ).
Map<int, ({int milli, int amount})> queuedReturns(
  Iterable<OutboxOp> ops,
  int saleId, {
  DateTime? since,
}) {
  final out = <int, ({int milli, int amount})>{};
  for (final o in ops) {
    if (!o.isReturn || o.info.integerOrNull('sale_id') != saleId) continue;
    final fresh =
        o.isOpen || (since != null && (o.sentAt?.isAfter(since) ?? false));
    if (!fresh) continue;
    for (final l in o.info.objList('lines')) {
      final id = l.integer('sale_line_id');
      final prev = out[id] ?? (milli: 0, amount: 0);
      out[id] = (
        milli: prev.milli + milli(l['quantity']),
        amount: prev.amount + (l.integerOrNull('amount') ?? 0),
      );
    }
  }
  return out;
}

/// Tính trên máy một lần trả hàng của đơn không ghi nợ, cùng quy tắc với máy chủ
/// (`ReturnService::compute`): trả nốt phần còn lại của dòng thì lấy đúng số tiền còn lại, không
/// thì số lượng nhân đơn giá; không trừ nợ, trả lại đủ bằng tiền mặt. [queued] là phần đã trả
/// trên máy mà [sale] chưa có ([queuedReturns]).
ReturnQuote localReturnQuote(
  Sale sale,
  List<Json> body,
  Map<int, ({int milli, int amount})> queued,
) {
  final amounts = <int, int>{};
  var total = 0;
  for (final b in body) {
    final id = b.integer('sale_line_id');
    final line = sale.lines.where((l) => l.id == id).firstOrNull;
    final q = milli(b['quantity']);
    if (line == null || q <= 0) continue;
    final done = queued[id];
    final left =
        milli(line.quantity) -
        milli(line.returnedQuantity) -
        (done?.milli ?? 0);
    final amount = q == left
        ? line.amount - line.returnedAmount - (done?.amount ?? 0)
        : (q * line.unitPrice / 1000).round();
    amounts[id] = amount;
    total += amount;
  }
  return ReturnQuote(
    total: total,
    debtOffset: 0,
    cashRefund: total,
    debtAfter: sale.customer?.debtBalance,
    lineAmounts: amounts,
  );
}

/// Lần trả hàng thành một giao dịch của hàng chờ gửi (`POST /sales/{id}/returns`).
/// `expected_refund` là tiền mặt vựa trả lại khách theo [quote]: máy chủ tính ra khác (máy khác
/// vừa sửa đơn, trả một phần đơn) thì không lưu (`REFUND_AMOUNT_DIFFERS`). Hàng trả nhập lại
/// đúng lô cũ nên tồn trên máy cộng lại ([OutboxOp.lotMilli] âm).
OutboxOp returnOp({
  required Sale sale,
  required List<Json> body,
  required ReturnQuote quote,
  required int userId,
  String? userName,
  required int? stallId,
  String note = '',
  DateTime? now,
}) {
  final lots = <int, int>{};
  final lines = <Json>[];
  for (final b in body) {
    final id = b.integer('sale_line_id');
    final line = sale.lines.where((l) => l.id == id).firstOrNull;
    if (line == null) continue;
    final q = b['quantity'] as num;
    lots[line.lotId] =
        (lots[line.lotId] ?? 0) - toBaseMilli(q, line.unitBaseQty);
    lines.add({
      'sale_line_id': id,
      'product_name': line.productName,
      'supplier_name': line.supplierName,
      'unit_name': line.unitName,
      'quantity': q,
      'amount': quote.lineAmounts[id] ?? 0,
    });
  }
  return OutboxOp(
    id: newOutboxId(),
    kind: OutboxKind.saleReturn,
    userId: userId,
    userName: userName,
    stallId: stallId,
    createdAt: now ?? DateTime.now(),
    path: ApiPaths.saleReturns(sale.id),
    body: {
      'lines': body,
      if (note.isNotEmpty) 'note': note,
      'expected_refund': quote.cashRefund,
    },
    info: {
      'sale_id': sale.id,
      'sale_code': sale.code,
      'customer_name': sale.customerLabel,
      'amount': quote.cashRefund,
      'total': quote.total,
      if (note.isNotEmpty) 'note': note,
      'lines': lines,
    },
    lotMilli: lots,
  );
}

/// Bản mới (mã [id]) của lần trả hàng máy chủ không nhận vì tiền trả lại khác: ghi theo số
/// [refund] máy chủ tính, giữ giờ lưu cũ.
OutboxOp returnWithRefund(OutboxOp o, String id, int refund) => OutboxOp(
  id: id,
  kind: o.kind,
  userId: o.userId,
  userName: o.userName,
  stallId: o.stallId,
  createdAt: o.createdAt,
  path: o.path,
  body: {...o.body, 'expected_refund': refund},
  info: {...o.info, 'amount': refund},
  lotMilli: o.lotMilli,
);
