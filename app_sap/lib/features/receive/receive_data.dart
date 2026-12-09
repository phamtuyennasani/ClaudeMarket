import 'package:flutter/foundation.dart';

import '../../core/format.dart';
import '../../data/session.dart';
import 'receive_api.dart';

/// Tăng mỗi khi một phiếu đổi trên máy chủ (nhận hàng, lưu giá báo, tải ảnh lỗi 409).
/// Các màn nhận hàng đang mở nghe cái này để tải lại.
final receiptsRevision = ValueNotifier<int>(0);

void receiptsChanged() => receiptsRevision.value++;

/// Ảnh tối đa 15 MB (theo `config/market.php` của backend).
const kImageMaxMb = 15;

/// Video tối đa bao nhiêu MB. Mặc định 200; chủ đầu mối đổi ở CRM. Gặp `MEDIA_TOO_LARGE`
/// thì cập nhật theo `meta.max_mb` máy chủ trả về.
int videoMaxMb = 200;

/// "Bịch 10 kg, trên phiếu 50"
String lineSubtitle(ReceiptLine l) =>
    '${l.packaging.label}, trên phiếu ${qty(l.expectedQty)}';

/// Số lượng để điền vào ô nhập: "50", "380,5" (không có dấu chấm nghìn).
String qtyInput(double? v) {
  if (v == null) return '';
  if (v == v.roundToDouble()) return v.toInt().toString();
  return v.toString().replaceAll('.', ',');
}

/// Đọc số lượng người dùng gõ ("380,5"); trống là `null`.
double? parseQtyInput(String text) {
  final t = text.trim().replaceAll(',', '.');
  return t.isEmpty ? null : double.tryParse(t);
}

/// Dòng thứ nhất trên thẻ phiếu ở màn C01.
String receiptSummaryLine(Receipt r) {
  final rec = r.receivedAt;
  switch (r.state) {
    case ReceiptState.needsReceive:
      final today = AppSession.instance.shiftDate ?? r.sentAt;
      final sameDay =
          r.sentAt.year == today.year &&
          r.sentAt.month == today.month &&
          r.sentAt.day == today.day;
      return '${r.linesCount} dòng hàng, gửi lúc ${time(r.sentAt)}'
          '${sameDay ? ' hôm nay' : ' ${dayMonth(r.sentAt)}'}';
    case ReceiptState.needsBaoPrice:
      return '${rec == null ? 'Đã nhận' : 'Đã nhận ${dayMonth(rec)} ${time(rec)}'}, '
          'còn ${r.baoMissingCount} trên ${r.linesCount} dòng chưa có giá báo';
    case ReceiptState.done:
    case ReceiptState.cancelled:
      return rec == null
          ? '${r.linesCount} dòng hàng'
          : '${r.linesCount} dòng hàng, nhận ${dayMonth(rec)} ${time(rec)}';
  }
}

/// Dòng thứ hai (chữ nhỏ) trên thẻ phiếu.
String receiptDetailLine(Receipt r) {
  switch (r.state) {
    case ReceiptState.needsReceive:
      final note = r.note?.trim();
      return note == null || note.isEmpty
          ? 'Đầu mối chưa ghi chú'
          : 'Ghi chú của đầu mối: $note';
    case ReceiptState.needsBaoPrice:
      final due = r.baoPriceDueAt;
      if (due == null) return 'Chưa có hạn nhập giá báo';
      return r.baoPriceOverdue
          ? 'Đã quá hạn nhập giá báo, hạn là hết ngày ${dayMonth(due)}'
          : 'Hạn nhập giá báo: hết ngày ${dayMonth(due)}';
    case ReceiptState.done:
      if (r.isCompleted) return 'Đủ giá báo, đầu mối đã hoàn tất';
      return r.isShort
          ? 'Đủ giá báo, chờ đầu mối xác nhận phần thiếu'
          : 'Đủ giá báo, chờ đầu mối hoàn tất';
    case ReceiptState.cancelled:
      return 'Đầu mối đã hủy phiếu này';
  }
}

/// Phần kiểm của một dòng ở C02, chưa gửi máy chủ.
class LineCheck {
  LineCheck(this.line, {this.received, this.price})
    : media = List.of(line.media);

  ReceiptLine line;

  /// Số thực nhận; `null` là chưa kiểm.
  double? received;

  /// Giá bán mặc định của lô sẽ tạo.
  int? price;

  /// Ảnh, video đã tải lên máy chủ.
  List<ReceiptMedia> media;

  /// Số tệp đang tải lên.
  int uploading = 0;

  bool get isPending => received == null;
  bool get isFull => received != null && received! >= line.expectedQty;
  bool get isShort => received != null && received! < line.expectedQty;
  double get shortage => isShort ? line.expectedQty - received! : 0;

  /// Có hàng về mà chưa có giá bán mặc định.
  bool get missingPrice =>
      received != null && received! > 0 && (price == null || price! <= 0);

  int get photos => media.where((m) => !m.isVideo).length;
  int get videos => media.where((m) => m.isVideo).length;
  bool get hasVideo => videos > 0;

  /// "2 ảnh", "1 video", "2 ảnh, 1 video" hoặc "Thêm".
  String get mediaLabel {
    if (uploading > 0) return 'Đang tải';
    final parts = [
      if (photos > 0) '$photos ảnh',
      if (videos > 0) '$videos video',
    ];
    return parts.isEmpty ? 'Thêm' : parts.join(', ');
  }
}

/// Bản kiểm hàng đang làm dở của một phiếu (C02), dùng chung với hộp xác nhận C03.
/// Giữ lại khi người dùng rời màn rồi quay lại, bỏ khi nhận hàng xong.
class ReceiptCheck extends ChangeNotifier {
  ReceiptCheck(this.receipt)
    : lines = [
        for (final l in receipt.lines)
          LineCheck(l, price: l.defaultSalePrice ?? l.suggestedSalePrice),
      ];

  Receipt receipt;
  final List<LineCheck> lines;

  /// Dòng máy chủ báo thiếu giá bán mặc định (`DEFAULT_PRICE_REQUIRED`).
  int? priceErrorLineId;

  List<LineCheck> get pending => lines.where((l) => l.isPending).toList();
  List<LineCheck> get full => lines.where((l) => l.isFull).toList();
  List<LineCheck> get short => lines.where((l) => l.isShort).toList();
  int get checkedCount => lines.length - pending.length;

  LineCheck? byLine(int lineId) {
    for (final l in lines) {
      if (l.line.id == lineId) return l;
    }
    return null;
  }

  void setReceived(LineCheck l, double? value) {
    l.received = value;
    notifyListeners();
  }

  void setPrice(LineCheck l, int? value) {
    l.price = value;
    if (priceErrorLineId == l.line.id) priceErrorLineId = null;
    notifyListeners();
  }

  void touch() => notifyListeners();

  /// Nhận bản mới từ máy chủ: giữ số đã kiểm của các dòng còn trên phiếu, lấy lại ảnh, video.
  void update(Receipt fresh) {
    final old = {for (final l in lines) l.line.id: l};
    receipt = fresh;
    lines
      ..clear()
      ..addAll([
        for (final l in fresh.lines)
          if (old[l.id] case final prev?)
            (prev
              ..line = l
              ..media = List.of(l.media))
          else
            LineCheck(l, price: l.defaultSalePrice ?? l.suggestedSalePrice),
      ]);
    notifyListeners();
  }

  /// Nội dung gửi `POST /receipts/{id}/receive`: đủ mọi dòng.
  List<ReceiveLineInput> payload() => [
    for (final l in lines)
      ReceiveLineInput(
        lineId: l.line.id,
        receivedQty: l.received ?? 0,
        defaultSalePrice: l.price != null && l.price! > 0 ? l.price : null,
      ),
  ];
}

/// Các bản kiểm đang làm dở, theo id phiếu.
class ReceiptChecks extends ChangeNotifier {
  ReceiptChecks._();
  static final instance = ReceiptChecks._();

  final _checks = <int, ReceiptCheck>{};

  ReceiptCheck? of(int receiptId) => _checks[receiptId];

  /// Gắn phiếu vừa tải: tạo bản kiểm mới, hoặc cập nhật bản đang làm dở.
  ReceiptCheck attach(Receipt receipt) {
    final existing = _checks[receipt.id];
    if (existing != null) {
      existing.update(receipt);
      return existing;
    }
    final check = ReceiptCheck(receipt);
    _checks[receipt.id] = check;
    notifyListeners();
    return check;
  }

  /// Bỏ bản kiểm (đã nhận hàng xong, hoặc phiếu không còn chờ nhận).
  void discard(int receiptId) {
    if (_checks.remove(receiptId) != null) notifyListeners();
  }

  @visibleForTesting
  void clear() => _checks.clear();
}
