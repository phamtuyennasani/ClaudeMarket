import 'dart:async';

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
import '../../data/offline/snapshot.dart';
import '../../data/offline/sync.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'receive_api.dart';
import 'receive_data.dart';
import 'receive_offline.dart';
import 'widgets/receive_widgets.dart';

/// Bóng hộp thoại C03: 0 24 32 rgba(16,41,31,.32).
BoxShadow get _dialogShadow => BoxShadow(
  color: AppColors.shadowStrong,
  offset: Offset(0, 24),
  blurRadius: 32,
);

/// Trang trong suốt của `/nhan-hang/:id/xac-nhan`: hộp xác nhận nổi trên màn C02.
Page<void> confirmReceiptPage(GoRouterState state) =>
    CustomTransitionPage<void>(
      key: state.pageKey,
      opaque: false,
      barrierDismissible: true,
      barrierColor: AppColors.scrim,
      barrierLabel: 'Đóng',
      transitionDuration: const Duration(milliseconds: 180),
      reverseTransitionDuration: const Duration(milliseconds: 140),
      child: ConfirmReceiptDialog(id: state.pathParameters['id']!),
      transitionsBuilder: (context, animation, _, child) {
        final curved = CurvedAnimation(
          parent: animation,
          curve: Curves.easeOutCubic,
        );
        return FadeTransition(
          opacity: curved,
          child: ScaleTransition(
            scale: Tween(begin: 0.96, end: 1.0).animate(curved),
            child: child,
          ),
        );
      },
    );

/// Việc gửi lệnh nhận hàng của hộp C03.
@immutable
class ReceiveState {
  const ReceiveState({this.sending = false, this.error});

  final bool sending;

  /// Lỗi của lần gửi gần nhất mà hộp còn mở để gửi lại (mất mạng, máy chủ lỗi).
  final Object? error;
}

/// Kết quả một lần bấm Cập nhật có câu trả lời dứt khoát của máy chủ.
sealed class ReceiveOutcome {
  const ReceiveOutcome();
}

/// Đã nhận hàng; [receipt] là phiếu sau khi nhận.
final class ReceiveDone extends ReceiveOutcome {
  const ReceiveDone(this.receipt);
  final Receipt receipt;
}

/// Chưa gửi được (mất mạng, hoặc đang xếp sau giao dịch khác): lần nhận đã ghi trên máy (hàng
/// chờ gửi), lô mới bán được ngay; app tự gửi. [code] là mã phiếu.
final class ReceiveQueued extends ReceiveOutcome {
  const ReceiveQueued(this.code);
  final String code;
}

/// Máy chủ không nhận và người dùng phải quay lại C02: thiếu dòng, phiếu đã nhận ở máy khác,
/// thương lái vừa sửa hoặc hủy phiếu. [message] là câu báo.
final class ReceiveRejected extends ReceiveOutcome {
  const ReceiveRejected(this.message);
  final String message;
}

/// Gửi `POST /receipts/{id}/receive` cho phiếu [ReceiveNotifier.receiptId], sống theo hộp C03.
final receiveProvider = NotifierProvider.autoDispose
    .family<ReceiveNotifier, ReceiveState, int>(ReceiveNotifier.new);

/// Lần nhận đi qua hàng chờ gửi ([SyncNotifier.submit]): có mạng thì gửi ngay như trước; mất
/// mạng (hoặc mất giữa chừng) thì ghi trên máy, lô mới bán được ngay và app tự gửi khi có
/// mạng. Mỗi lần nhận một mã `Idempotency-Key`, gửi lại bao nhiêu lần máy chủ cũng chỉ nhận một.
class ReceiveNotifier extends Notifier<ReceiveState> {
  ReceiveNotifier(this.receiptId);

  final int receiptId;

  @override
  ReceiveState build() => const ReceiveState();

  /// Gửi số đã kiểm [c]. Trả `null` khi chưa gửi được và hộp nên ở lại để gửi tiếp
  /// (lỗi nằm ở [ReceiveState.error]).
  ///
  /// Lần nhận trước của phiếu này bị máy chủ từ chối (thương lái vừa sửa phiếu) thì lần này thay
  /// chỗ nó trong hàng chờ: các đơn đã bán lô của lần trước gửi theo lần này.
  Future<ReceiveOutcome?> confirm(ReceiptCheck c) async {
    if (state.sending) return null;
    // Lấy trước khi chờ: hộp có thể đã đóng lúc máy chủ trả lời.
    final checks = ref.read(receiptChecksProvider.notifier);
    final revision = ref.read(receiptsRevisionProvider.notifier);
    final session = ref.read(sessionProvider.notifier);
    final sync = ref.read(syncProvider.notifier);
    final who = ref.read(sessionProvider);
    // Bản chụp còn giữ bản sửa cũ của phiếu (thương lái vừa sửa) thì không dựng lô trên máy từ
    // nó: quy cách, số trên phiếu có thể đã khác. Lô đó bán được sau khi lần nhận gửi xong.
    final snapshot = switch (ref
        .read(offlineSnapshotProvider)
        ?.receipt(receiptId)) {
      final s? when s.integerOrNull('revision') == c.receipt.revision => s,
      _ => null,
    };
    final old = ref.read(outboxProvider.notifier).receiptOpFor(receiptId);
    state = const ReceiveState(sending: true);
    try {
      final result = await sync.submit(
        (_) => receiptOp(
          check: c,
          snapshot: snapshot,
          userId: who.userId ?? 0,
          userName: who.staffName,
          stallId: who.stallId,
        ),
        replaces: old?.status == OutboxStatus.failed ? old?.id : null,
      );
      checks.discard(receiptId);
      _end();
      switch (result) {
        case SubmitSent(:final response):
          unawaited(refreshReceiveBadges(session));
          return ReceiveDone(Receipt.fromJson(response.obj('data')));
        case SubmitQueued():
          return ReceiveQueued(c.receipt.code);
      }
    } on ApiException catch (e) {
      if (e.isNetwork) {
        // Máy không ghi được lần nhận xuống bộ nhớ mà mạng rớt giữa chừng: chưa có gì được
        // ghi, bấm lại để gửi.
        _end(e);
        return null;
      }
      if (e.code == 'RECEIPT_LINES_INCOMPLETE' ||
          e.isConflict ||
          e.status == 410) {
        // Phiếu đã nhận ở máy khác, thương lái vừa sửa hoặc hủy phiếu: tải lại C02.
        revision.bump();
        _end();
        return ReceiveRejected(e.message);
      }
      _end(e);
      return null;
    } on Object catch (e) {
      _end(e);
      return null;
    }
  }

  void _end([Object? error]) {
    if (ref.mounted) state = ReceiveState(error: error);
  }
}

/// C03 Xác nhận đã nhận hàng: gửi `POST /receipts/{id}/receive` với số đã kiểm ở C02.
/// Điện thoại: hộp giữa rộng 346, biểu tượng trên tiêu đề. Tablet: hộp 500, biểu tượng bên trái.
class ConfirmReceiptDialog extends ConsumerStatefulWidget {
  const ConfirmReceiptDialog({super.key, required this.id});

  /// Id phiếu trên đường dẫn.
  final String id;

  @override
  ConsumerState<ConfirmReceiptDialog> createState() =>
      _ConfirmReceiptDialogState();
}

class _ConfirmReceiptDialogState extends ConsumerState<ConfirmReceiptDialog> {
  late final int? _id = int.tryParse(widget.id);

  /// Bản kiểm đang hiện; giữ lại để hộp không trống lúc đóng sau khi nhận xong.
  ReceiptCheck? _last;

  void _close() => goBack(context, '/nhan-hang/${widget.id}');

  Future<void> _confirm(ReceiptCheck c) async {
    // Lấy trước khi chờ: hộp có thể đã đóng lúc máy chủ trả lời.
    final revision = ref.read(receiptsRevisionProvider.notifier);
    final outcome = await ref
        .read(receiveProvider(c.receipt.id).notifier)
        .confirm(c);
    switch (outcome) {
      case ReceiveDone(receipt: final r):
        if (!mounted) {
          revision.bump();
          return;
        }
        showToast(
          context,
          'Đã cập nhật nhận hàng ${r.code}. ${switch ((r.shortLinesCount > 0, r.overLinesCount > 0)) {
            (true, true) => 'Tồn kho đã tăng, phần thiếu và phần dư chờ thương lái xử lý.',
            (true, false) => 'Tồn kho đã tăng, phần thiếu chờ thương lái xác nhận.',
            (false, true) => 'Tồn kho tăng theo số trên phiếu, phần dư chờ thương lái lập phiếu.',
            (false, false) => 'Tồn kho của vựa đã tăng.',
          }}',
        );
        context.go(
          r.state == ReceiptState.needsBaoPrice
              ? '/nhan-hang/${r.id}/gia-bao'
              : '/nhan-hang',
        );
        // Báo danh sách tải lại sau khi đổi trang: lúc đó C02 đã đóng, không tải lại
        // rồi tạo lại bản kiểm của phiếu vừa nhận.
        WidgetsBinding.instance.addPostFrameCallback((_) => revision.bump());
      case ReceiveQueued(:final code):
        if (!mounted) {
          revision.bump();
          return;
        }
        showToast(
          context,
          'Đã ghi nhận hàng $code trên máy, hàng bán được ngay. App tự gửi lên máy chủ khi có mạng.',
        );
        context.go('/nhan-hang');
        WidgetsBinding.instance.addPostFrameCallback((_) => revision.bump());
      case ReceiveRejected(:final message):
        if (!mounted) return;
        showToast(context, message);
        _close();
      case null:
        // Lỗi đã hiện trong hộp, chờ người dùng bấm Thử lại.
        break;
    }
  }

  @override
  Widget build(BuildContext context) {
    final id = _id;
    if (id == null) {
      return _frame(context, _placeholder(context, const ReceiptDetailState()));
    }
    // Mở thẳng đường dẫn: bản kiểm có khi màn C02 bên dưới (cùng provider) tải xong phiếu.
    final detail = ref.watch(receiptDetailProvider(id));
    final current = ref.watch(
      receiptChecksProvider.select((checks) => checks[id]),
    );
    if (current != null) _last = current;
    final c = current ?? _last;
    if (c == null) return _frame(context, _placeholder(context, detail));
    return _frame(
      context,
      _content(context, c, ref.watch(receiveProvider(id))),
    );
  }

  /// Chưa có bản kiểm: đang tải, lỗi tải, hoặc phiếu không còn chờ nhận.
  List<Widget> _placeholder(BuildContext context, ReceiptDetailState detail) {
    final tablet = isTablet(context);
    final receipt = detail.receipt;
    final (String title, String message) = switch (detail.error) {
      _ when _id == null => (
        'Không tìm thấy phiếu',
        'Phiếu này không có trong danh sách phiếu nhập của vựa.',
      ),
      final Object e when receipt == null => (
        'Không tải được phiếu',
        errorText(e),
      ),
      _ when receipt != null && receipt.state != ReceiptState.needsReceive => (
        'Phiếu đã cập nhật',
        'Phiếu không còn chờ nhận hàng nên không cập nhật lại được.',
      ),
      _ => ('', ''),
    };
    if (title.isEmpty) {
      return const [
        SizedBox(height: 24),
        Center(child: AppSpinner(size: 28)),
        SizedBox(height: 24),
      ];
    }
    return [
      _header(tablet, title, message),
      SizedBox(height: tablet ? 16 : 14),
      AppButton(
        label: 'Đóng',
        variant: ButtonVariant.secondary,
        onPressed: _close,
      ),
    ];
  }

  List<Widget> _content(
    BuildContext context,
    ReceiptCheck c,
    ReceiveState send,
  ) {
    final tablet = isTablet(context);
    final error = send.error;
    final pending = c.pending;
    if (pending.isNotEmpty) {
      return [
        _header(
          tablet,
          'Còn dòng chưa kiểm',
          'Tích Đủ hoặc nhập số thực nhận cho ${pending.map((l) => l.line.label).join(', ')} '
              'rồi mới cập nhật. Hàng không về thì nhập 0.',
        ),
        SizedBox(height: tablet ? 16 : 14),
        AppButton(label: 'Kiểm tiếp', onPressed: _close),
      ];
    }
    final online = ref.watch(networkProvider);
    return [
      _header(
        tablet,
        'Cập nhật đã nhận hàng?',
        online
            ? 'Tồn kho của vựa tăng ngay theo số thực nhận${c.over.isEmpty ? '' : ', dòng dư thì theo số trên phiếu'}. Sau khi cập nhật, vựa không sửa lại số nhận trên phiếu được.'
            : 'Mất mạng: lần nhận được ghi trên máy, hàng bán được ngay và app tự gửi khi có mạng. '
                  'Thương lái sửa hoặc hủy phiếu trước lúc đó thì máy chủ không nhận, app báo để kiểm lại.',
      ),
      SizedBox(height: tablet ? 16 : 14),
      KeyValueBox(rows: _rows(c, tablet), labelMaxWidth: tablet ? 200 : 96),
      if (error != null) ...[
        SizedBox(height: tablet ? 14 : 12),
        Callout(errorText(error), tone: CalloutTone.danger),
      ],
      SizedBox(height: tablet ? 16 : 14),
      Row(
        children: [
          Expanded(
            child: AppButton(
              label: 'Hủy',
              variant: ButtonVariant.secondary,
              onPressed: send.sending ? null : _close,
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: AppButton(
              label: error != null ? 'Thử lại' : 'Cập nhật',
              loading: send.sending,
              onPressed: () => _confirm(c),
            ),
          ),
        ],
      ),
    ];
  }

  Widget _header(bool tablet, String titleText, String messageText) {
    final title = Text(
      titleText,
      style: AppText.s(
        tablet ? 19 : 18.5,
        w: AppText.semibold,
        lh: tablet ? 24.5 : 24,
      ),
    );
    final message = Text(
      messageText,
      style: AppText.s(15, c: AppColors.textLabel, lh: 22.5),
    );
    const icon = _AlertCircle();
    if (tablet) {
      return Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          icon,
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [title, const SizedBox(height: 4), message],
            ),
          ),
        ],
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Align(alignment: Alignment.centerLeft, child: icon),
        const SizedBox(height: 14),
        title,
        const SizedBox(height: 5.5),
        message,
      ],
    );
  }

  Widget _frame(BuildContext context, List<Widget> children) {
    final tablet = isTablet(context);
    return SafeArea(
      child: Center(
        child: Padding(
          padding: EdgeInsets.all(tablet ? 24 : 22),
          child: ConstrainedBox(
            constraints: BoxConstraints(maxWidth: tablet ? 500 : 346),
            child: DecoratedBox(
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(
                  tablet ? AppRadius.dialog : 20,
                ),
                boxShadow: [_dialogShadow],
              ),
              child: Material(
                color: AppColors.surface,
                borderRadius: BorderRadius.circular(
                  tablet ? AppRadius.dialog : 20,
                ),
                clipBehavior: Clip.antiAlias,
                child: SingleChildScrollView(
                  padding: tablet
                      ? const EdgeInsets.all(22)
                      : const EdgeInsets.fromLTRB(18, 20, 18, 18),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: children,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  List<(String, String)> _rows(ReceiptCheck c, bool tablet) {
    final short = c.short;
    final over = c.over;
    final noPrice = c.lines.where((l) => l.noPrice).toList();
    String unit(LineCheck l) => l.line.unit;
    String note(LineCheck l) =>
        l.sentNote == null ? '' : '\nGhi chú: ${l.sentNote}';
    return [
      (
        'Dòng đủ',
        [
          '${c.full.length} dòng',
          for (final l in c.full)
            if (l.sentNote case final text?) '${l.line.label}: $text',
        ].join('\n'),
      ),
      (
        'Dòng thiếu',
        short.isEmpty
            ? 'Không có'
            : short
                  .map(
                    (l) =>
                        (l.received == 0
                            ? '${l.line.label}, không về (0 trên ${qty(l.line.expectedQty)} ${unit(l)})'
                            : tablet
                            ? '${l.line.label}, nhận ${qty(l.received!)} trên ${qty(l.line.expectedQty)} ${unit(l)}'
                            : '${l.line.label}, ${qty(l.received!)} trên ${qty(l.line.expectedQty)} ${unit(l)}') +
                        note(l),
                  )
                  .join('\n'),
      ),
      if (over.isNotEmpty)
        (
          'Dòng dư',
          over
              .map(
                (l) =>
                    '${l.line.label}, dư ${qty(l.surplus)} ${unit(l)}${note(l)}',
              )
              .join('\n'),
        ),
      if (noPrice.isNotEmpty)
        (
          'Chưa có giá bán',
          '${noPrice.map((l) => l.line.label).join(', ')}. Lúc bán nhập giá tay.',
        ),
      if (c.sentNote case final note?) ('Ghi chú phiếu', note),
      (
        'Sau khi cập nhật',
        short.isNotEmpty && over.isNotEmpty
            ? 'Chờ thương lái xử lý phần thiếu và phần dư'
            : over.isNotEmpty
            ? 'Chờ về giá cho lái, phần dư chờ thương lái lập phiếu'
            : short.isEmpty
            ? (tablet
                  ? 'Phiếu chuyển sang chờ về giá cho lái'
                  : 'Chờ về giá cho lái')
            : (tablet
                  ? 'Phiếu chờ thương lái xác nhận phần thiếu'
                  : 'Chờ thương lái xác nhận phần thiếu'),
      ),
    ];
  }
}

/// Vòng vàng 48 có dấu cảnh báo (màu nhãn "warn").
class _AlertCircle extends StatelessWidget {
  const _AlertCircle();

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = StatusTag.colors(TagTone.warn);
    return Container(
      width: 48,
      height: 48,
      decoration: BoxDecoration(color: bg, shape: BoxShape.circle),
      alignment: Alignment.center,
      child: AppIcon(AppIcons.alert, size: 22, color: fg),
    );
  }
}
