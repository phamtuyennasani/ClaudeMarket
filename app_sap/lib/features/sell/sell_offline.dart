/// Bán hàng khi mất mạng: tính tiền trên máy và ghi đơn vào hàng chờ gửi.
/// Xem phần "Bán và thu nợ khi mất mạng" ở `README.md`.
library;

import 'dart:math' as math;

import '../../api/api_client.dart';
import '../../data/offline/outbox.dart';
import '../../data/offline/snapshot.dart';
import '../../data/order_draft.dart';
import '../../data/payment_method.dart';
import 'sell_api.dart';

/// Tính thử trên máy, cùng quy tắc với máy chủ (`PaymentCalculator`): tiền khách đưa trả cho
/// đơn trước, phần dư trừ vào nợ cũ của khách sỉ, còn dư nữa thì trả lại khách.
///
/// [debt] là nợ cũ của khách sỉ; `null` là khách lẻ. Khách lẻ trả thiếu và chuyển khoản dư
/// thì màn Thanh toán đã chặn trước khi gọi.
SaleQuote localQuote({required int total, required int given, int? debt}) {
  final paid = math.min(given, total);
  final surplus = math.max(0, given - paid);
  final debtPayment = debt == null ? 0 : math.min(surplus, math.max(debt, 0));
  final change = surplus - debtPayment;
  final status = paid >= total
      ? 'paid'
      : paid <= 0
      ? 'debt'
      : 'partial';
  return SaleQuote(
    totalAmount: total,
    cashGiven: given,
    paidAmount: paid,
    debtAmount: total - paid,
    debtPaymentAmount: debtPayment,
    changeAmount: change,
    paymentStatus: status,
    paymentStatusLabel: switch (status) {
      'paid' => 'Trả đủ',
      'partial' => 'Trả một phần',
      _ => 'Ghi nợ',
    },
    debtBefore: debt,
    debtAfter: debt == null ? null : debt + (total - paid) - debtPayment,
  );
}

/// Đơn bán thành một giao dịch của hàng chờ gửi.
///
/// [quote] là cách chia tiền vựa đã thấy trên màn Thanh toán: tiền trả lại khách gửi kèm ở
/// `expected_change`, nợ khách đổi đi để tính nợ trên máy. [offline]: app đang mất mạng, gửi
/// kèm giờ máy (`offline_at`).
OutboxOp saleOp({
  required OrderDraft draft,
  required int given,
  required SalePaymentMethod method,
  required SaleQuote quote,
  required int userId,
  String? userName,
  required int? stallId,
  required bool offline,
  DateTime? now,
}) {
  final at = now ?? DateTime.now();
  final lots = <int, int>{};
  for (final l in draft.lines) {
    lots[l.lotId] = (lots[l.lotId] ?? 0) + toBaseMilli(l.quantity, l.factor);
  }
  final customer = draft.customer;
  final debtChange = quote.debtAmount - quote.debtPaymentAmount;
  return OutboxOp(
    id: newOutboxId(),
    kind: OutboxKind.sale,
    userId: userId,
    userName: userName,
    stallId: stallId,
    createdAt: at,
    path: ApiPaths.sales,
    body: {
      ...draft.saleBody(cashGiven: given, method: method),
      'expected_change': quote.changeAmount,
      if (draft.note.isNotEmpty) 'note': draft.note,
      if (offline) 'offline_at': apiTime(at),
    },
    info: {
      'customer': customer.toStorage(),
      'customer_name': customer.name,
      'lines': [for (final l in draft.lines) l.toStorage()],
      'amount': quote.totalAmount,
      'cash_given': given,
      'method': method.name,
      'paid': quote.paidAmount,
      'debt': quote.debtAmount,
      'debt_payment': quote.debtPaymentAmount,
      'change': quote.changeAmount,
      'status': quote.paymentStatus,
      'status_label': quote.paymentStatusLabel,
      'debt_after': quote.debtAfter,
      if (draft.note.isNotEmpty) 'note': draft.note,
    },
    lotMilli: lots,
    debtDelta: {
      if (customer.id != null && debtChange != 0) customer.id!: debtChange,
    },
    // Khách thêm lúc mất mạng: đơn xếp hàng sau lệnh thêm khách.
    waitsCustomer: customer.isLocal ? customer.id : null,
  );
}

/// Đơn đang chờ gửi, cho hộp "Đã lưu đơn".
SavedSale savedFromOp(OutboxOp op) {
  final i = op.info;
  final customer = i.objOrNull('customer');
  return SavedSale(
    id: op.serverRef ?? 0,
    code: op.serverCode ?? '',
    createdAt: op.createdAt,
    customerId: customer?.integerOrNull('id'),
    customerName: op.customerName,
    totalAmount: op.amount,
    paidAmount: i.integerOrNull('paid') ?? 0,
    debtAmount: i.integerOrNull('debt') ?? 0,
    cashGiven: i.integerOrNull('cash_given') ?? 0,
    changeAmount: i.integerOrNull('change') ?? 0,
    paymentStatus: i.strOrNull('status') ?? 'paid',
    paymentStatusLabel: i.strOrNull('status_label') ?? 'Trả đủ',
    debtAfter: i.integerOrNull('debt_after'),
    justSaved: true,
    debtPaymentFromServer: i.integerOrNull('debt_payment'),
    method: SalePaymentMethod.parse(i.strOrNull('method')),
    pendingId: op.status == OutboxStatus.sent ? null : op.id,
    unpricedCount: i
        .listOf('lines', DraftLine.fromStorage)
        .where((l) => l.unpriced)
        .length,
  );
}

/// Khách và các dòng của đơn chờ gửi, để mở lại vào đơn đang tạo.
(DraftCustomer, List<DraftLine>) draftOf(OutboxOp op) => (
  DraftCustomer.fromStorage(op.info.objOrNull('customer') ?? const {}),
  op.info.listOf('lines', DraftLine.fromStorage),
);
