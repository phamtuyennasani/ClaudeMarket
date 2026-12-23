import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/offline/network.dart';
import '../../data/offline/outbox.dart';
import '../../data/offline/sync.dart';
import '../../data/order_draft.dart';
import '../../data/payment_method.dart';
import '../../data/session.dart' show formatPhone;
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../../widgets/offline_banner.dart';
import '../customers/add_customer_sheet.dart';
import '../orders/return_offline.dart';
import '../receive/receive_api.dart';
import '../receive/receive_offline.dart';
import '../sell/sell_offline.dart';
import '../../widgets/supplier_text.dart';

/// Chờ gửi (`/cho-gui`): các đơn bán, lần thu nợ, khách sỉ, lần nhận hàng và lần khách trả
/// hàng lưu trên máy lúc mất mạng.
///
/// - Cần xem lại: máy chủ không nhận (lô đã hết, nợ đã đổi, trùng số điện thoại, thương lái vừa
///   sửa phiếu...). Đơn bán thì mở lại để sửa rồi lưu lại; lần thu thì thu bằng số nợ hiện
///   tại; khách trùng số điện thoại thì dùng khách đã có hoặc sửa số; phiếu đã nhận ở nơi khác
///   thì dùng lô đã nhận, phiếu vừa sửa thì kiểm lại; lần trả hàng khác số tiền thì ghi theo số
///   máy chủ; đều gửi lại được hoặc bỏ hẳn.
/// - Chờ gửi: app tự gửi theo thứ tự khi có mạng; nút "Gửi ngay" để thử lại liền. Giao dịch
///   chưa gửi lần nào (chắc chắn chưa tới máy chủ) thì còn sửa, bỏ được. Đơn và lần thu của
///   một khách thêm lúc mất mạng, đơn bán lô của phiếu nhận lúc mất mạng đứng chờ tới khi
///   khách, phiếu đó lưu xong.
/// - Đã gửi: trong một ngày, kèm mã đơn của máy chủ.
/// - Của tài khoản khác: giao dịch người dùng máy trước đó chưa gửi; chỉ xem, app gửi khi
///   đúng người đó đăng nhập lại.
class PendingScreen extends ConsumerWidget {
  const PendingScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final ops = ref.watch(outboxProvider);
    final online = ref.watch(networkProvider);
    final sync = ref.watch(syncProvider);
    final failed = [
      for (final o in ops)
        if (o.status == OutboxStatus.failed) o,
    ];
    final pending = [
      for (final o in ops)
        if (o.status == OutboxStatus.pending) o,
    ];
    final sent = [
      for (final o in ops.reversed)
        if (o.status == OutboxStatus.sent && !o.hidden) o,
    ];
    final device = ref.watch(outboxDeviceProvider);
    final others = device.others;
    final owners = outboxOwners(others);
    final tablet = isTablet(context);
    final pad = tablet ? 20.0 : 16.0;

    final children = <Widget>[
      _status(context, ref, online, sync, pending.length),
      if (device.unreadable > 0) ...[
        const SizedBox(height: 12),
        Callout(
          'Máy còn ${device.unreadable} giao dịch lưu lúc mất mạng mà bản app này không đọc được. '
          'App giữ nguyên chúng trên máy, chưa gửi. Đừng xóa dữ liệu app; hãy báo thương lái.',
          tone: CalloutTone.warn,
        ),
      ],
      if (failed.isNotEmpty) ...[
        const SizedBox(height: 18),
        SectionTitle('Cần xem lại (${failed.length})'),
        const SizedBox(height: 8),
        for (final o in failed) ...[
          _OpCard(
            op: o,
            actions: _failedActions(context, ref, o, online),
            waitsFor: _waitNote(ops, o),
          ),
          const SizedBox(height: 10),
        ],
      ],
      if (pending.isNotEmpty) ...[
        const SizedBox(height: 18),
        SectionTitle('Chờ gửi (${pending.length})'),
        const SizedBox(height: 8),
        for (final o in pending) ...[
          _OpCard(
            op: o,
            sending: sync.sendingId == o.id,
            waitsFor: _waitNote(ops, o),
            actions: _pendingActions(context, ref, o, sync),
          ),
          const SizedBox(height: 10),
        ],
      ],
      if (sent.isNotEmpty) ...[
        const SizedBox(height: 18),
        SectionTitle(
          'Đã gửi hôm nay',
          trailing: AppButton(
            label: 'Ẩn',
            variant: ButtonVariant.ghost,
            height: 36,
            fontSize: 14,
            padding: const EdgeInsets.symmetric(horizontal: 8),
            onPressed: () => ref.read(outboxProvider.notifier).clearSent(),
          ),
        ),
        const SizedBox(height: 8),
        for (final o in sent) ...[
          _OpCard(op: o, onTap: () => _openSent(context, o)),
          const SizedBox(height: 10),
        ],
      ],
      if (others.isNotEmpty) ...[
        const SizedBox(height: 18),
        SectionTitle('Của tài khoản khác (${others.length})'),
        const SizedBox(height: 8),
        Callout(
          'Các giao dịch này do ${owners.isEmpty ? 'tài khoản khác' : owners} lưu trên máy lúc mất mạng và chưa gửi. '
          'App chỉ gửi khi đúng người đó đăng nhập lại trên máy này.',
          tone: CalloutTone.warn,
        ),
        const SizedBox(height: 10),
        for (final o in others) ...[
          _OpCard(op: o, owner: o.userName),
          const SizedBox(height: 10),
        ],
      ],
      if (ops.isEmpty && others.isEmpty && device.unreadable == 0) ...[
        const SizedBox(height: 40),
        const EmptyState(
          icon: AppIcons.check,
          title: 'Không có gì chờ gửi',
          message:
              'Mọi đơn, lần thu nợ và khách sỉ trên máy này đã gửi lên máy chủ.',
        ),
      ],
    ];

    return AppPage(
      tab: NavTab.sell,
      title: 'Chờ gửi',
      subtitle: _subtitle(failed.length, pending.length),
      onBack: () => goBack(context, '/ban-hang'),
      tabletShowsBack: true,
      showSyncBanner: false,
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 760),
          child: ListView(
            padding: EdgeInsets.fromLTRB(pad, 14, pad, 24),
            children: children,
          ),
        ),
      ),
    );
  }

  static String _subtitle(int failed, int pending) {
    if (failed == 0 && pending == 0) {
      return 'Đơn, lần thu, khách, nhận hàng lưu lúc mất mạng';
    }
    return [
      if (pending > 0) '$pending chờ gửi',
      if (failed > 0) '$failed cần xem lại',
    ].join(', ');
  }

  Widget _status(
    BuildContext context,
    WidgetRef ref,
    bool online,
    SyncStatus sync,
    int pending,
  ) {
    final send = AppButton(
      label: 'Gửi ngay',
      variant: ButtonVariant.secondary,
      height: 36,
      fontSize: 14,
      padding: const EdgeInsets.symmetric(horizontal: 12),
      onPressed: sync.sending
          ? null
          : () async {
              if (!online) await ref.read(networkProvider.notifier).check();
              ref.read(syncProvider.notifier).kick();
            },
    );
    if (!online) {
      return Callout(
        '',
        tone: CalloutTone.danger,
        icon: AppIcons.wifiOff,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              'Mất kết nối mạng. Các giao dịch dưới đây nằm trên máy này, có mạng app tự gửi theo thứ tự lúc lưu.',
            ),
            if (pending > 0) ...[const SizedBox(height: 8), send],
          ],
        ),
      );
    }
    if (pending > 0) {
      return Callout(
        '',
        tone: CalloutTone.info,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              sync.sending
                  ? 'Đang gửi lên máy chủ...'
                  : sync.nextRetryAt != null
                  ? 'Chưa gửi được, app thử lại lúc ${time(sync.nextRetryAt!)}.'
                  : 'Đang chờ gửi.',
            ),
            const SizedBox(height: 8),
            send,
          ],
        ),
      );
    }
    return const Callout(
      'Máy chủ không nhận giao dịch nào thì nó nằm ở "Cần xem lại". Mỗi giao dịch chỉ được ghi một lần, gửi lại bao nhiêu lần cũng không trùng.',
      tone: CalloutTone.info,
    );
  }

  static const _busy =
      'Giao dịch này đang gửi hoặc đã gửi lên máy chủ nên không sửa, bỏ ở đây được nữa.';

  /// Câu "chờ khách ... lưu xong" của đơn, lần thu thuộc một khách thêm lúc mất mạng, và câu
  /// "chờ phiếu ... gửi xong" của đơn bán lô nhận lúc mất mạng.
  static String? _waitNote(List<OutboxOp> ops, OutboxOp o) {
    final temp = o.waitsCustomer;
    if (temp != null) {
      final customer = ops
          .where((c) => c.isOpen && c.tempCustomerId == temp)
          .firstOrNull;
      return customer?.status == OutboxStatus.failed
          ? 'Khách ${o.customerName} chưa lưu được (xem mục Cần xem lại) nên giao dịch này chưa gửi.'
          : 'Gửi sau khi khách ${o.customerName} lưu xong.';
    }
    final lots = o.tempLots;
    if (lots.isEmpty) return null;
    final receipts = [
      for (final r in ops)
        if (r.isOpen && r.receiptTempLots.any(lots.contains)) r,
    ];
    if (lots.any((t) => !receipts.any((r) => r.receiptTempLots.contains(t)))) {
      return 'Đơn có hàng của lần nhận lúc mất mạng không còn trên máy. Sửa đơn, chọn lô khác rồi lưu lại.';
    }
    final codes = receipts.map(receiptCodeOf).toSet().join(', ');
    return receipts.any((r) => r.status == OutboxStatus.failed)
        ? 'Phiếu $codes nhận lúc mất mạng chưa lưu được (xem mục Cần xem lại) nên đơn này chưa gửi.'
        : 'Gửi sau khi lần nhận phiếu $codes lưu xong.';
  }

  List<Widget> _failedActions(
    BuildContext context,
    WidgetRef ref,
    OutboxOp o,
    bool online,
  ) {
    final debt = o.errorMeta.integerOrNull('debt_balance');
    final existing = o.errorMeta.integerOrNull('customer_id');
    final refund = o.errorMeta.integerOrNull('cash_refund_amount');
    // Đơn này đang mở lại ở đơn đang tạo: không cho gửi lại bản cũ, kẻo lưu xong bản sửa thì
    // máy chủ có cả hai.
    if (ref.watch(orderDraftProvider.select((d) => d.replaces)) == o.id) {
      return _editingActions(context, ref, o);
    }
    return [
      if (o.isSale)
        _ActionButton(
          label: 'Mở lại đơn',
          primary: true,
          onPressed: () => _reopen(context, ref, o),
        ),
      if (o.isCollection &&
          o.errorCode == 'COLLECTION_EXCEEDS_DEBT' &&
          debt != null &&
          debt > 0)
        _ActionButton(
          label: 'Thu ${money(debt)}',
          primary: true,
          onPressed: () => _collectLess(context, ref, o, debt),
        ),
      if (o.isCustomer &&
          o.errorCode == 'CUSTOMER_PHONE_TAKEN' &&
          existing != null)
        _ActionButton(
          label: 'Dùng khách đã có',
          primary: true,
          onPressed: () => _useExisting(context, ref, o, existing),
        ),
      if (o.isCustomer)
        _ActionButton(
          label: 'Sửa khách',
          onPressed: () => _editCustomer(context, ref, o),
        ),
      if (o.isReceipt && o.errorCode == 'RECEIPT_NOT_WAITING')
        _ActionButton(
          label: 'Dùng lô đã nhận',
          primary: true,
          onPressed: () => _useReceived(context, ref, o, online),
        ),
      if (o.isReceipt &&
          o.errorCode != 'RECEIPT_NOT_WAITING' &&
          o.errorCode != 'RECEIPT_CANCELLED')
        _ActionButton(
          label: 'Kiểm lại phiếu',
          primary: true,
          onPressed: () => _recheck(context, o, online),
        ),
      if (o.isReturn &&
          o.errorCode == 'REFUND_AMOUNT_DIFFERS' &&
          refund != null)
        _ActionButton(
          label: 'Ghi theo ${money(refund)}',
          primary: true,
          onPressed: () => _refundAsServer(context, ref, o, refund),
        ),
      _ActionButton(
        label: 'Gửi lại',
        onPressed: () => ref.read(syncProvider.notifier).retry(o.id),
      ),
      _ActionButton(
        label: 'Bỏ',
        danger: true,
        onPressed: () => _discard(context, ref, o),
      ),
    ];
  }

  List<Widget> _editingActions(
    BuildContext context,
    WidgetRef ref,
    OutboxOp o,
  ) => [
    _ActionButton(
      label: 'Sửa tiếp',
      primary: true,
      onPressed: () => _continueEditing(context),
    ),
    _ActionButton(
      label: 'Bỏ',
      danger: true,
      onPressed: () => _discard(context, ref, o),
    ),
  ];

  /// Giao dịch chờ gửi chưa gửi lần nào: chắc chắn chưa tới máy chủ nên còn sửa, bỏ được.
  /// Đã thử gửi (mất phản hồi) thì không: máy chủ có thể đã nhận.
  List<Widget> _pendingActions(
    BuildContext context,
    WidgetRef ref,
    OutboxOp o,
    SyncStatus sync,
  ) {
    if (!o.neverSent || sync.sendingId == o.id) return const [];
    if (ref.watch(orderDraftProvider.select((d) => d.replaces)) == o.id) {
      return _editingActions(context, ref, o);
    }
    // Lần nhận hàng, lần trả hàng chưa gửi: không sửa ở đây, chỉ bỏ (rồi ghi lại nếu cần).
    final (String, VoidCallback)? edit = switch (o.kind) {
      OutboxKind.sale => ('Sửa đơn', () => _reopen(context, ref, o)),
      OutboxKind.collection => (
        'Sửa số tiền',
        () => _editAmount(context, ref, o),
      ),
      OutboxKind.customer => (
        'Sửa khách',
        () => _editCustomer(context, ref, o),
      ),
      OutboxKind.receipt || OutboxKind.saleReturn => null,
    };
    return [
      if (edit != null) _ActionButton(label: edit.$1, onPressed: edit.$2),
      _ActionButton(
        label: 'Bỏ',
        danger: true,
        onPressed: () => _discard(context, ref, o),
      ),
    ];
  }

  /// Đơn máy chủ không nhận, hoặc đơn chờ gửi chưa gửi lần nào: đưa vào đơn đang tạo để sửa
  /// (đổi lô, đổi tiền) rồi lưu lại.
  Future<void> _reopen(BuildContext context, WidgetRef ref, OutboxOp o) async {
    final sync = ref.read(syncProvider.notifier);
    if (!sync.editable(o.id)) return showToast(context, _busy);
    final draft = ref.read(orderDraftProvider);
    if (!draft.isEmpty) {
      final ok = await showConfirm(
        context,
        title: 'Thay đơn đang tạo?',
        message:
            'Đơn đang tạo có ${draft.lineCount} dòng sẽ bị thay bằng đơn lưu lúc ${time(o.createdAt)}.',
        confirmLabel: 'Thay đơn',
      );
      if (!ok || !context.mounted) return;
      // Trong lúc hỏi, có mạng lại thì đơn có thể đã được gửi đi.
      if (!sync.editable(o.id)) return showToast(context, _busy);
    }
    // Bản cũ vẫn nằm trên máy tới khi đơn sửa xong được lưu (xem [OrderDraft.replaces]): tắt
    // app hay đổi tài khoản giữa chừng thì đơn không mất. Trong lúc sửa app không gửi bản cũ.
    // Lấy bản đang có trên máy: trong lúc hỏi, khách hoặc phiếu mà đơn này chờ có thể vừa lưu
    // xong, đơn đã đổi sang mã thật.
    o = ref.read(outboxProvider.notifier).byId(o.id) ?? o;
    final (customer, lines) = draftOf(o);
    ref
        .read(orderDraftProvider.notifier)
        .restore(
          customer,
          lines,
          replaces: o.id,
          note: o.info.strOrNull('note') ?? '',
        );
    if (!context.mounted) return;
    _continueEditing(context);
    final given = o.info.integerOrNull('cash_given') ?? 0;
    final method = SalePaymentMethod.parse(o.info.strOrNull('method'));
    showToast(
      context,
      'Đã mở lại đơn. Lúc bán khách ${method == SalePaymentMethod.transfer ? 'chuyển' : 'đưa'} ${money(given)}. Sửa xong bấm Thanh toán để lưu lại.',
    );
  }

  /// Về đơn đang tạo (đơn vừa mở lại để sửa).
  void _continueEditing(BuildContext context) =>
      context.go(isTablet(context) ? '/ban-hang' : '/ban-hang/don-dang-tao');

  /// Phiếu đã được nhận ở nơi khác (máy khác, thương lái nhận hộ): bỏ lần nhận trên máy, các đơn
  /// bán lô của nó ghi vào lô đã có trên máy chủ.
  Future<void> _useReceived(
    BuildContext context,
    WidgetRef ref,
    OutboxOp o,
    bool online,
  ) async {
    final id = o.receiptId;
    if (id == null) return;
    if (!online) {
      return showToast(context, 'Cần có mạng để xem phiếu đã nhận ở đâu.');
    }
    await _whileHeld(context, ref, o, () async {
      // Lấy trước khi chờ: màn có thể đã đóng lúc người bán trả lời hộp hỏi.
      final outbox = ref.read(outboxProvider.notifier);
      final draft = ref.read(orderDraftProvider.notifier);
      final Receipt receipt;
      try {
        receipt = await fetchReceipt(id);
      } on ApiException catch (e) {
        if (context.mounted) showApiError(context, e);
        return;
      }
      if (!context.mounted) return;
      if (receipt.state == ReceiptState.needsReceive) {
        return showToast(
          context,
          'Phiếu ${receipt.code} vẫn đang chờ nhận. Bấm Gửi lại để gửi lần nhận trên máy.',
        );
      }
      final lots = <int, int>{for (final l in receipt.lines) -l.id: ?l.lotId};
      final waiting = outbox.waitingForLots(o.receiptTempLots).length;
      final ok = await showConfirm(
        context,
        title: 'Dùng lô đã nhận?',
        message:
            '${o.errorMessage ?? 'Phiếu này đã được nhận ở nơi khác.'} '
            'Lần nhận lúc ${time(o.createdAt)} trên máy này sẽ bỏ'
            '${waiting > 0 ? '; $waiting đơn bán hàng của phiếu này sẽ ghi vào lô đã nhận' : ''}.',
        confirmLabel: 'Dùng lô đã nhận',
      );
      if (!ok) return;
      await outbox.adoptReceipt(o.id, lots);
      draft.remapLots(lots);
    });
  }

  /// Thương lái vừa sửa phiếu (hoặc lần nhận thiếu giá, thiếu dòng): mở phiếu mới để kiểm lại.
  /// Lần nhận mới thay chỗ lần cũ, các đơn bán lô của lần cũ gửi theo lần mới.
  void _recheck(BuildContext context, OutboxOp o, bool online) {
    final id = o.receiptId;
    if (id == null) return;
    if (!online) {
      return showToast(
        context,
        'Cần có mạng để tải lại phiếu thương lái vừa sửa.',
      );
    }
    context.push('/nhan-hang/$id');
  }

  /// Máy chủ tính tiền trả lại khách khác số vựa đã trả lúc mất mạng: ghi lần trả theo số của
  /// máy chủ, phần chênh vựa tự xử lý với khách.
  Future<void> _refundAsServer(
    BuildContext context,
    WidgetRef ref,
    OutboxOp o,
    int refund,
  ) {
    final outbox = ref.read(outboxProvider.notifier);
    return _whileHeld(context, ref, o, () async {
      final paid = o.amount;
      final diff = paid - refund;
      final ok = await showConfirm(
        context,
        title: 'Ghi theo ${money(refund)}?',
        message:
            'Máy chủ tính tiền trả lại khách là ${money(refund)}, lúc mất mạng vựa đã trả ${money(paid)}. '
            'Lần trả hàng sẽ ghi theo ${money(refund)}; '
            '${diff > 0 ? 'vựa đã trả dư ${money(diff)}, thu lại của khách nếu được.' : 'vựa còn phải trả khách ${money(-diff)}.'}',
        confirmLabel: 'Ghi theo ${money(refund)}',
      );
      if (!ok) return;
      final now = outbox.byId(o.id);
      if (now == null || !now.isOpen) return;
      await outbox.replace(o.id, returnWithRefund(now, newOutboxId(), refund));
    });
  }

  /// Nợ của khách đã giảm ở máy khác: thu bằng số nợ hiện tại thay cho số cũ.
  Future<void> _collectLess(
    BuildContext context,
    WidgetRef ref,
    OutboxOp o,
    int amount,
  ) async {
    // Lấy trước khi chờ: màn có thể đã đóng lúc người bán trả lời hộp hỏi.
    final outbox = ref.read(outboxProvider.notifier);
    final sync = ref.read(syncProvider.notifier);
    final ok = await showConfirm(
      context,
      title: 'Thu ${money(amount)}?',
      message:
          'Khách ${o.customerName} chỉ còn nợ ${money(amount)}. Lần thu ${money(o.amount)} lúc ${time(o.createdAt)} sẽ đổi thành ${money(amount)}; phần dư ${money(o.amount - amount)} vựa trả lại khách.',
      confirmLabel: 'Thu ${money(amount)}',
    );
    if (!ok) return;
    final now = outbox.byId(o.id);
    if (now == null || !now.isOpen) return;
    await outbox.replace(o.id, now.withCollectionAmount(newOutboxId(), amount));
    sync.kick();
  }

  /// Giữ giao dịch [o] lại (app không gửi nó) trong lúc chạy [body], xong thì thôi giữ.
  /// Giao dịch đang gửi hoặc đã gửi thì báo và không chạy [body].
  Future<void> _whileHeld(
    BuildContext context,
    WidgetRef ref,
    OutboxOp o,
    Future<void> Function() body,
  ) async {
    final sync = ref.read(syncProvider.notifier);
    if (!sync.hold(o.id)) return showToast(context, _busy);
    try {
      await body();
    } finally {
      sync.release(o.id);
    }
  }

  /// Lần thu chờ gửi chưa gửi lần nào: sửa số tiền. Lần thu được thay bằng bản mới (mã mới).
  ///
  /// Sửa từ bản đang có trên máy lúc bấm lưu, không từ bản lúc mở hộp: trong lúc hộp mở, khách
  /// thêm lúc mất mạng của lần thu này có thể vừa lưu xong, lần thu đã đổi sang mã khách thật.
  /// Lấy bản cũ thì lần thu lại mang mã tạm của một khách không còn chờ, đứng "Chờ khách" mãi.
  Future<void> _editAmount(BuildContext context, WidgetRef ref, OutboxOp o) {
    final outbox = ref.read(outboxProvider.notifier);
    return _whileHeld(context, ref, o, () async {
      final amount = await _askAmount(context, o);
      if (amount == null) return;
      final now = outbox.byId(o.id);
      if (now == null || !now.isOpen || amount == now.amount) return;
      await outbox.replace(
        o.id,
        now.withCollectionAmount(newOutboxId(), amount),
      );
    });
  }

  /// Khách thêm lúc mất mạng chưa tới máy chủ: sửa tên, điện thoại, ghi chú.
  Future<void> _editCustomer(
    BuildContext context,
    WidgetRef ref,
    OutboxOp o,
  ) async {
    if (!ref.read(syncProvider.notifier).editable(o.id)) {
      return showToast(context, _busy);
    }
    final saved = await showAddCustomer(context, pending: o);
    if (saved != null && context.mounted) {
      showToast(context, 'Đã sửa khách ${saved.name}, app sẽ gửi bản mới.');
    }
  }

  /// Máy chủ báo số điện thoại đã có ở khách [existing] của vựa: thôi thêm khách mới, các đơn
  /// và lần thu đang chờ ghi cho khách đã có.
  Future<void> _useExisting(
    BuildContext context,
    WidgetRef ref,
    OutboxOp o,
    int existing,
  ) => _whileHeld(context, ref, o, () async {
    final outbox = ref.read(outboxProvider.notifier);
    final waiting = outbox.waitingFor(o.tempCustomerId ?? 0).length;
    final ok = await showConfirm(
      context,
      title: 'Dùng khách đã có?',
      message:
          '${o.errorMessage ?? 'Số điện thoại này đã có ở một khách của vựa.'} '
          'Khách ${o.customerName} thêm lúc mất mạng sẽ không được tạo'
          '${waiting > 0 ? '; $waiting đơn, lần thu đang chờ sẽ ghi cho khách đã có' : ''}.',
      confirmLabel: 'Dùng khách đã có',
    );
    if (!ok) return;
    await outbox.adoptCustomer(o.id, existing);
    // Đơn đang tạo còn cầm khách thêm lúc mất mạng: chuyển sang khách đã có.
    final temp = o.tempCustomerId;
    if (temp != null && context.mounted) {
      ref.read(orderDraftProvider.notifier).remapCustomer(temp, existing);
    }
  });

  Future<void> _discard(BuildContext context, WidgetRef ref, OutboxOp o) async {
    final outbox = ref.read(outboxProvider.notifier);
    if (o.isCustomer) {
      final waiting = outbox.waitingFor(o.tempCustomerId ?? 0).length;
      if (waiting > 0) {
        return showToast(
          context,
          'Khách này còn $waiting đơn, lần thu trên máy. Bỏ các giao dịch đó trước, hoặc sửa khách rồi gửi lại.',
        );
      }
    }
    if (o.isReceipt) {
      final waiting = outbox.waitingForLots(o.receiptTempLots).length;
      if (waiting > 0) {
        return showToast(
          context,
          'Còn $waiting đơn bán hàng của phiếu này trên máy. Sửa từng đơn, chọn lô khác (hoặc bỏ đơn) rồi mới bỏ lần nhận này.',
        );
      }
    }
    final (title, what, rule) = switch (o.kind) {
      OutboxKind.sale => (
        'Bỏ đơn này?',
        'Đơn ${money(o.amount)} của ${o.customerName}',
        ' Chỉ bỏ khi hàng đã lấy lại và tiền đã trả lại khách.',
      ),
      OutboxKind.collection => (
        'Bỏ lần thu này?',
        'Lần thu ${money(o.amount)} của ${o.customerName}',
        ' Chỉ bỏ khi tiền đã trả lại khách.',
      ),
      OutboxKind.customer => ('Bỏ khách này?', 'Khách ${o.customerName}', ''),
      OutboxKind.receipt => (
        'Bỏ lần nhận hàng này?',
        'Lần nhận phiếu ${receiptCodeOf(o)}',
        ' Phiếu vẫn chờ nhận, có mạng thì nhận lại.',
      ),
      OutboxKind.saleReturn => (
        'Bỏ lần trả hàng này?',
        'Lần trả hàng ${money(o.info.integerOrNull('total') ?? o.amount)} của ${o.customerName}',
        ' Chỉ bỏ khi hàng đã giao lại khách và tiền đã thu lại.',
      ),
    };
    await _whileHeld(context, ref, o, () async {
      final ok = await showConfirm(
        context,
        title: title,
        message:
            '$what lưu lúc ${time(o.createdAt)} sẽ bị xóa khỏi máy và không gửi lên máy chủ.$rule',
        confirmLabel: 'Bỏ hẳn',
        danger: true,
      );
      if (!ok) return;
      await outbox.remove(o.id);
    });
  }

  void _openSent(BuildContext context, OutboxOp o) {
    final ref = o.serverRef;
    switch (o.kind) {
      case OutboxKind.sale:
        if (ref != null) context.push('/don/$ref');
      case OutboxKind.collection:
        final id = o.debtDelta.keys.firstOrNull;
        if (id != null) context.push('/khach/$id');
      case OutboxKind.customer:
        if (ref != null) context.push('/khach/$ref');
      case OutboxKind.receipt:
        if (o.receiptId case final id?) context.push('/nhan-hang/$id');
      case OutboxKind.saleReturn:
        if (o.info.integerOrNull('sale_id') case final id?) {
          context.push('/don/$id');
        }
    }
  }
}

/// Hỏi số tiền mới của một lần thu chờ gửi. Trả `null` khi hủy.
Future<int?> _askAmount(BuildContext context, OutboxOp o) {
  final key = GlobalKey<_AmountBodyState>();
  return showAppModal<int>(
    context,
    title: 'Sửa lần thu chờ gửi',
    subtitle: o.customerName,
    tabletWidth: 480,
    builder: (_) => _AmountBody(key: key, op: o),
    footer: (ctx) => ModalFooter(
      actions: [
        AppButton(
          label: 'Hủy',
          variant: ButtonVariant.secondary,
          onPressed: () => Navigator.of(ctx).pop(),
        ),
        AppButton(
          label: 'Lưu thay đổi',
          onPressed: () => key.currentState?.submit(),
        ),
      ],
    ),
  );
}

class _AmountBody extends StatefulWidget {
  const _AmountBody({super.key, required this.op});
  final OutboxOp op;

  @override
  State<_AmountBody> createState() => _AmountBodyState();
}

class _AmountBodyState extends State<_AmountBody> {
  late final _amount = TextEditingController(text: number(widget.op.amount));
  String? _error;

  /// Nợ của khách lúc ghi lần thu (theo máy): không thu quá số này.
  int? get _max => widget.op.info.integerOrNull('debt_before');

  @override
  void dispose() {
    _amount.dispose();
    super.dispose();
  }

  void submit() {
    final value = parseMoney(_amount.text);
    final max = _max;
    final error = value <= 0
        ? 'Nhập số tiền thu'
        : max != null && value > max
        ? 'Không thu quá số nợ lúc ghi (${money(max)})'
        : null;
    if (error != null) return setState(() => _error = error);
    Navigator.of(context).pop(value);
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    mainAxisSize: MainAxisSize.min,
    children: [
      const FieldLabel('Số tiền thu'),
      AppTextField(
        controller: _amount,
        height: 56,
        fontSize: 22,
        fontWeight: AppText.semibold,
        textAlign: TextAlign.right,
        keyboardType: TextInputType.number,
        inputFormatters: [MoneyInputFormatter()],
        error: _error != null,
        onChanged: (_) {
          if (_error != null) setState(() => _error = null);
        },
        onSubmitted: (_) => submit(),
      ),
      FieldHint(
        _error ??
            'Lần thu lưu lúc ${time(widget.op.createdAt)} chưa gửi lên máy chủ nên còn sửa được.',
        error: _error != null,
      ),
    ],
  );
}

/// Một giao dịch: loại, khách, số tiền, giờ lưu, tình trạng và lỗi của máy chủ.
class _OpCard extends StatelessWidget {
  const _OpCard({
    required this.op,
    this.actions = const [],
    this.sending = false,
    this.onTap,
    this.owner,
    this.waitsFor,
  });

  final OutboxOp op;
  final List<Widget> actions;
  final bool sending;
  final VoidCallback? onTap;

  /// Câu báo giao dịch còn chờ khách của nó lưu xong ([OutboxOp.waitsCustomer]).
  final String? waitsFor;

  /// Tên người đã lưu, khi giao dịch là của tài khoản khác.
  final String? owner;

  @override
  Widget build(BuildContext context) {
    final o = op;
    final (tag, tone) = switch (o.status) {
      OutboxStatus.failed => ('Cần xem lại', TagTone.orange),
      OutboxStatus.pending => (
        sending
            ? 'Đang gửi'
            : o.waitsCustomer != null
            ? 'Chờ khách'
            : o.tempLots.isNotEmpty
            ? 'Chờ phiếu'
            : 'Chờ gửi',
        TagTone.blue,
      ),
      OutboxStatus.sent => (o.serverCode ?? 'Đã gửi', TagTone.success),
    };
    final lines = o.info.objList('lines');
    final phone = o.info.objOrNull('customer')?.strOrNull('phone');
    final detail = switch (o.kind) {
      OutboxKind.sale => [
        '${lines.length} dòng',
        if ((o.info.integerOrNull('debt') ?? 0) > 0)
          'ghi nợ ${money(o.info.integer('debt'))}'
        else
          o.info.strOrNull('status_label') ?? '',
      ].join(', '),
      OutboxKind.collection => SalePaymentMethod.parse(
        o.info.strOrNull('method'),
      ).label,
      OutboxKind.customer =>
        phone == null ? 'chưa có số điện thoại' : formatPhone(phone),
      OutboxKind.receipt => '${lines.length} dòng',
      OutboxKind.saleReturn =>
        'đơn ${o.info.strOrNull('sale_code') ?? ''}, trả lại tiền mặt',
    };
    final kind = switch (o.kind) {
      OutboxKind.sale => 'Đơn bán',
      OutboxKind.collection => 'Thu nợ',
      OutboxKind.customer => 'Thêm khách',
      OutboxKind.receipt => 'Nhận hàng',
      OutboxKind.saleReturn => 'Trả hàng',
    };
    final who = o.isReceipt ? receiptCodeOf(o) : o.customerName;
    final goods = switch (o.kind) {
      OutboxKind.sale || OutboxKind.saleReturn => [
        for (final l in lines)
          '${productLabel(l.str('product_name'), l.supplierName)} ${qty(l['quantity'] as num)} ${l['unit_name']}',
      ].join(', '),
      OutboxKind.receipt => receiptLinesText(o),
      _ => '',
    };
    final note = o.isCustomer ? null : o.info.strOrNull('note');
    final error = switch (o.status) {
      OutboxStatus.failed when waitsFor != null =>
        '${o.errorMessage ?? ''} $waitsFor'.trim(),
      OutboxStatus.failed => o.errorMessage,
      OutboxStatus.pending when o.attempts > 0 =>
        'Đã thử ${o.attempts} lần: ${o.errorMessage ?? 'chưa gửi được'}',
      OutboxStatus.pending => waitsFor,
      _ => null,
    };
    return AppCard(
      onTap: onTap,
      attention: o.status == OutboxStatus.failed,
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Text(
                  '$kind, $who',
                  style: AppText.s(15.5, w: AppText.semibold, lh: 22),
                ),
              ),
              if (!o.isCustomer && !o.isReceipt) ...[
                const SizedBox(width: 10),
                Text(
                  money(o.amount),
                  style: AppText.s(15.5, w: AppText.semibold, lh: 22),
                ),
              ],
            ],
          ),
          const SizedBox(height: 4),
          Row(
            children: [
              Expanded(
                child: Text(
                  '${owner == null || owner!.isEmpty ? 'Lưu' : '$owner lưu'} lúc ${time(o.createdAt)} ${dayMonth(o.createdAt)}, $detail',
                  style: AppText.s(13.5, c: AppColors.textSecondary, lh: 19.5),
                ),
              ),
              const SizedBox(width: 8),
              StatusTag(tag, tone: tone),
            ],
          ),
          if (goods.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(
              goods,
              maxLines: 4,
              overflow: TextOverflow.ellipsis,
              style: AppText.s(13.5, c: AppColors.textSecondary, lh: 19.5),
            ),
          ],
          if (note != null)
            Text(
              'Ghi chú: $note',
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: AppText.s(13.5, c: AppColors.textSecondary, lh: 19.5),
            ),
          if (error != null) ...[
            const SizedBox(height: 8),
            Text(
              error,
              style: AppText.s(
                13.5,
                c: o.status == OutboxStatus.failed
                    ? AppColors.dangerInk
                    : AppColors.textSecondary,
                lh: 19.5,
              ),
            ),
          ],
          if (actions.isNotEmpty) ...[
            const SizedBox(height: 10),
            Wrap(spacing: 8, runSpacing: 8, children: actions),
          ],
        ],
      ),
    );
  }
}

class _ActionButton extends StatelessWidget {
  const _ActionButton({
    required this.label,
    required this.onPressed,
    this.primary = false,
    this.danger = false,
  });

  final String label;
  final VoidCallback onPressed;
  final bool primary;
  final bool danger;

  @override
  Widget build(BuildContext context) => AppButton(
    label: label,
    variant: primary
        ? ButtonVariant.primary
        : danger
        ? ButtonVariant.danger
        : ButtonVariant.secondary,
    height: 38,
    fontSize: 14,
    padding: const EdgeInsets.symmetric(horizontal: 12),
    onPressed: onPressed,
  );
}
