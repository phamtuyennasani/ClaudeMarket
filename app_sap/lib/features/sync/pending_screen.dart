import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../api/json.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/offline/network.dart';
import '../../data/offline/outbox.dart';
import '../../data/offline/sync.dart';
import '../../data/order_draft.dart';
import '../../data/payment_method.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/modals.dart';
import '../../widgets/offline_banner.dart';
import '../sell/sell_offline.dart';

/// Chờ gửi (`/cho-gui`): các đơn bán và lần thu nợ lưu trên máy lúc mất mạng.
///
/// - Cần xem lại: máy chủ không nhận (lô đã hết, nợ đã đổi...). Đơn bán thì mở lại để sửa
///   rồi lưu lại; lần thu thì thu bằng số nợ hiện tại; cả hai gửi lại được hoặc bỏ hẳn.
/// - Chờ gửi: app tự gửi theo thứ tự khi có mạng; nút "Gửi ngay" để thử lại liền.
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
        if (o.status == OutboxStatus.sent) o,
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
          'App giữ nguyên chúng trên máy, chưa gửi. Đừng xóa dữ liệu app; hãy báo đầu mối.',
          tone: CalloutTone.warn,
        ),
      ],
      if (failed.isNotEmpty) ...[
        const SizedBox(height: 18),
        SectionTitle('Cần xem lại (${failed.length})'),
        const SizedBox(height: 8),
        for (final o in failed) ...[
          _OpCard(op: o, actions: _failedActions(context, ref, o)),
          const SizedBox(height: 10),
        ],
      ],
      if (pending.isNotEmpty) ...[
        const SizedBox(height: 18),
        SectionTitle('Chờ gửi (${pending.length})'),
        const SizedBox(height: 8),
        for (final o in pending) ...[
          _OpCard(op: o, sending: sync.sendingId == o.id),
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
          message: 'Mọi đơn và lần thu nợ trên máy này đã gửi lên máy chủ.',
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
    if (failed == 0 && pending == 0) return 'Đơn, lần thu lưu lúc mất mạng';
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

  List<Widget> _failedActions(BuildContext context, WidgetRef ref, OutboxOp o) {
    final debt = o.errorMeta.integerOrNull('debt_balance');
    // Đơn này đang mở lại ở đơn đang tạo: không cho gửi lại bản cũ, kẻo lưu xong bản sửa thì
    // máy chủ có cả hai.
    if (ref.watch(orderDraftProvider.select((d) => d.replaces)) == o.id) {
      return [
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
    }
    return [
      if (o.isSale)
        _ActionButton(
          label: 'Mở lại đơn',
          primary: true,
          onPressed: () => _reopen(context, ref, o),
        ),
      if (!o.isSale &&
          o.errorCode == 'COLLECTION_EXCEEDS_DEBT' &&
          debt != null &&
          debt > 0)
        _ActionButton(
          label: 'Thu ${money(debt)}',
          primary: true,
          onPressed: () => _collectLess(context, ref, o, debt),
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

  /// Đơn máy chủ không nhận: đưa vào đơn đang tạo để sửa (đổi lô, đổi tiền) rồi lưu lại.
  Future<void> _reopen(BuildContext context, WidgetRef ref, OutboxOp o) async {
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
    }
    // Bản cũ vẫn nằm ở "Cần xem lại" tới khi đơn sửa xong được lưu (xem [OrderDraft.replaces]):
    // tắt app hay đổi tài khoản giữa chừng thì đơn không mất.
    final (customer, lines) = draftOf(o);
    ref
        .read(orderDraftProvider.notifier)
        .restore(customer, lines, replaces: o.id);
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

  /// Nợ của khách đã giảm ở máy khác: thu bằng số nợ hiện tại thay cho số cũ.
  Future<void> _collectLess(
    BuildContext context,
    WidgetRef ref,
    OutboxOp o,
    int amount,
  ) async {
    final ok = await showConfirm(
      context,
      title: 'Thu ${money(amount)}?',
      message:
          'Khách ${o.customerName} chỉ còn nợ ${money(amount)}. Lần thu ${money(o.amount)} lúc ${time(o.createdAt)} sẽ đổi thành ${money(amount)}; phần dư ${money(o.amount - amount)} sạp trả lại khách.',
      confirmLabel: 'Thu ${money(amount)}',
    );
    if (!ok) return;
    final customerId = o.debtDelta.keys.firstOrNull;
    final next = OutboxOp(
      id: newOutboxId(),
      kind: o.kind,
      userId: o.userId,
      userName: o.userName,
      stallId: o.stallId,
      createdAt: o.createdAt,
      path: o.path,
      body: {...o.body, 'amount': amount},
      info: {...o.info, 'amount': amount},
      debtDelta: {?customerId: -amount},
    );
    await ref.read(outboxProvider.notifier).replace(o.id, next);
    ref.read(syncProvider.notifier).kick();
  }

  Future<void> _discard(BuildContext context, WidgetRef ref, OutboxOp o) async {
    final what = o.isSale
        ? 'Đơn ${money(o.amount)} của ${o.customerName}'
        : 'Lần thu ${money(o.amount)} của ${o.customerName}';
    final ok = await showConfirm(
      context,
      title: o.isSale ? 'Bỏ đơn này?' : 'Bỏ lần thu này?',
      message:
          '$what lưu lúc ${time(o.createdAt)} sẽ bị xóa khỏi máy và không gửi lên máy chủ. Chỉ bỏ khi ${o.isSale ? 'hàng đã lấy lại và tiền đã trả lại khách' : 'tiền đã trả lại khách'}.',
      confirmLabel: 'Bỏ hẳn',
      danger: true,
    );
    if (!ok) return;
    await ref.read(outboxProvider.notifier).remove(o.id);
  }

  void _openSent(BuildContext context, OutboxOp o) {
    final ref = o.serverRef;
    if (o.isSale && ref != null) {
      context.push('/don/$ref');
    } else if (!o.isSale) {
      final id = o.debtDelta.keys.firstOrNull;
      if (id != null) context.push('/khach/$id');
    }
  }
}

/// Một giao dịch: loại, khách, số tiền, giờ lưu, tình trạng và lỗi của máy chủ.
class _OpCard extends StatelessWidget {
  const _OpCard({
    required this.op,
    this.actions = const [],
    this.sending = false,
    this.onTap,
    this.owner,
  });

  final OutboxOp op;
  final List<Widget> actions;
  final bool sending;
  final VoidCallback? onTap;

  /// Tên người đã lưu, khi giao dịch là của tài khoản khác.
  final String? owner;

  @override
  Widget build(BuildContext context) {
    final o = op;
    final (tag, tone) = switch (o.status) {
      OutboxStatus.failed => ('Cần xem lại', TagTone.orange),
      OutboxStatus.pending => (sending ? 'Đang gửi' : 'Chờ gửi', TagTone.blue),
      OutboxStatus.sent => (o.serverCode ?? 'Đã gửi', TagTone.success),
    };
    final lines = o.info.objList('lines');
    final detail = o.isSale
        ? [
            '${lines.length} dòng',
            if ((o.info.integerOrNull('debt') ?? 0) > 0)
              'ghi nợ ${money(o.info.integer('debt'))}'
            else
              o.info.strOrNull('status_label') ?? '',
          ].join(', ')
        : SalePaymentMethod.parse(o.info.strOrNull('method')).label;
    final error = switch (o.status) {
      OutboxStatus.failed => o.errorMessage,
      OutboxStatus.pending when o.attempts > 0 =>
        'Đã thử ${o.attempts} lần: ${o.errorMessage ?? 'chưa gửi được'}',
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
                  '${o.isSale ? 'Đơn bán' : 'Thu nợ'}, ${o.customerName}',
                  style: AppText.s(15.5, w: AppText.semibold, lh: 22),
                ),
              ),
              const SizedBox(width: 10),
              Text(
                money(o.amount),
                style: AppText.s(15.5, w: AppText.semibold, lh: 22),
              ),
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
          if (o.isSale && lines.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(
              [
                for (final l in lines)
                  '${l['product_name']} ${qty(l['quantity'] as num)} ${l['unit_name']}',
              ].join(', '),
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: AppText.s(13.5, c: AppColors.textSecondary, lh: 19.5),
            ),
          ],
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
