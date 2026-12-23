import 'package:app_sap/features/customers/customers_api.dart';
import 'package:app_sap/features/customers/widgets/customer_widgets.dart';
import 'package:app_sap/features/orders/orders_api.dart';
import 'package:app_sap/features/orders/orders_data.dart';
import 'package:flutter_test/flutter_test.dart';

/// Đơn bán, lần thu nợ ghi trên máy lúc mất mạng rồi gửi bù mang `offline_at`:
/// app đọc giờ đó và ghi "bán lúc mất mạng" ở danh sách đơn, chi tiết đơn và sổ nợ.
void main() {
  Map<String, Object?> sale({
    String? offlineAt,
    String createdAt = '2026-12-08T15:40:00+07:00',
  }) => {
    'id': 7,
    'code': 'DB-A1-081226-007',
    'created_at': createdAt,
    'offline_at': offlineAt,
    'customer_label': 'Khách lẻ',
    'lines_count': 2,
    'total_amount': 430000,
    'paid_amount': 430000,
    'debt_amount': 0,
    'cash_given': 430000,
    'change_amount': 0,
    'payment_status': 'paid',
    'payment_status_label': 'Trả đủ',
    'payment_method': 'cash',
    'returned_amount': 0,
    'has_returns': false,
  };

  test('đơn gửi bù ghi giờ bán trên máy, đơn gửi ngay thì không', () {
    final offline = Sale.fromJson(sale(offlineAt: '2026-12-08T15:21:00+07:00'));
    expect(offline.offlineAt, isNotNull);
    expect(offline.offlineLabel, 'Bán lúc mất mạng 15:21');
    expect(offline.offlineDetail, contains('Máy chủ nhận lúc 08/12 15:40'));

    final online = Sale.fromJson(sale());
    expect(online.offlineAt, isNull);
    expect(online.offlineLabel, isNull);
    expect(online.offlineDetail, isNull);
  });

  test('bán trước nửa đêm, máy chủ nhận hôm sau thì ghi thêm ngày', () {
    final s = Sale.fromJson(
      sale(
        offlineAt: '2026-12-08T23:50:00+07:00',
        createdAt: '2026-12-09T05:10:00+07:00',
      ),
    );
    expect(s.offlineLabel, 'Bán lúc mất mạng 23:50 08/12');
  });

  test('sổ nợ ghi lần thu và đơn ghi nợ lúc mất mạng', () {
    final collection = LedgerEntry.fromJson({
      'id': 1,
      'type': 'collection',
      'label': 'Thu nợ',
      'amount': -100000,
      'balance_after': 415000,
      'occurred_at': '2026-12-08T15:42:00+07:00',
      'user': 'Trần Thị Mai',
      'collection': {
        'id': 3,
        'customer_id': 2,
        'amount': 100000,
        'collected_by': 'Trần Thị Mai',
        'created_at': '2026-12-08T15:42:00+07:00',
        'offline_at': '2026-12-08T15:30:00+07:00',
      },
    });
    expect(collection.offlineAt, isNotNull);
    expect(
      ledgerDocument(collection),
      'Trần Thị Mai thu tiền mặt, thu lúc mất mạng 15:30',
    );

    final debt = LedgerEntry.fromJson({
      'id': 2,
      'type': 'sale',
      'label': 'Ghi nợ',
      'amount': 515000,
      'balance_after': 515000,
      'occurred_at': '2026-12-08T15:40:00+07:00',
      'sale': {
        'id': 7,
        'code': 'DB-A1-081226-007',
        'payment_status_label': 'Trả một phần',
        'offline_at': '2026-12-08T15:21:00+07:00',
      },
    });
    expect(
      ledgerDocument(debt),
      'DB-A1-081226-007, trả một phần, bán lúc mất mạng 15:21',
    );

    final online = LedgerEntry.fromJson({
      'id': 3,
      'type': 'sale',
      'label': 'Ghi nợ',
      'amount': 515000,
      'balance_after': 1030000,
      'occurred_at': '2026-12-08T16:00:00+07:00',
      'sale': {
        'id': 8,
        'code': 'DB-A1-081226-008',
        'payment_status_label': 'Ghi nợ',
        'offline_at': null,
      },
    });
    expect(online.offlineAt, isNull);
    expect(ledgerDocument(online), 'DB-A1-081226-008, ghi nợ');
  });

  test(
    'Dòng điều chỉnh nợ: tên tài khoản là "Thương lái" thì không lặp lại',
    () {
      LedgerEntry entry(String? user, int amount) => LedgerEntry.fromJson({
        'id': 1,
        'type': 'adjustment',
        'label': 'Điều chỉnh nợ',
        'amount': amount,
        'balance_after': 500000,
        'occurred_at': '2026-12-08T15:42:00+07:00',
        'user': user,
        'note': 'Bớt số lẻ',
      });

      expect(
        ledgerDocument(entry('Thương lái', -1000)),
        'Thương lái giảm nợ, Bớt số lẻ',
      );
      expect(
        ledgerDocument(entry(null, 1000)),
        'Thương lái tăng nợ, Bớt số lẻ',
      );
      expect(
        ledgerDocument(entry('Cô Sáu', -1000)),
        'Cô Sáu (thương lái) giảm nợ, Bớt số lẻ',
      );
    },
  );
}
