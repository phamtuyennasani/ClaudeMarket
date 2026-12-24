import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../data/offline/network.dart';
import '../data/session.dart';
import '../data/transfer_qr.dart';
import 'app_icon.dart';
import 'buttons.dart';
import 'display.dart';
import 'modals.dart';

/// Khối mã QR chuyển khoản sau khi lưu đơn hoặc lần thu nợ trả bằng chuyển khoản: ảnh VietQR
/// của SePay chứa ngân hàng, số tài khoản của vựa, [amount] và nội dung [content] (mã đơn,
/// mã thu nợ), kèm các số đó bằng chữ để đọc cho khách khi ảnh không tải được.
///
/// Vựa chưa có tài khoản nhận tiền (`stall.bank`) thì chỉ báo một dòng. Số tiền theo ô nhập,
/// nhưng ảnh chỉ đổi khi người bán ngừng gõ [debounce] để không tải ảnh theo từng phím.
///
/// Bấm ảnh thì mở hộp mã QR phóng to. Có [target] thì hộp đó theo dõi tiền về như khối này: về
/// đủ là tự đóng, để khung "Đã nhận chuyển khoản" bên dưới không bị mã QR che.
class TransferQrBlock extends ConsumerStatefulWidget {
  const TransferQrBlock({
    super.key,
    required this.amount,
    required this.content,
    this.target,
    this.debounce = const Duration(milliseconds: 500),
  });

  final int amount;
  final String? content;

  /// Chứng từ đang chờ tiền; `null` khi mã QR không gắn với đơn hay lần thu đã lưu.
  final TransferTarget? target;
  final Duration debounce;

  @override
  ConsumerState<TransferQrBlock> createState() => _TransferQrBlockState();
}

class _TransferQrBlockState extends ConsumerState<TransferQrBlock> {
  late int _amount = widget.amount;
  Timer? _timer;

  @override
  void didUpdateWidget(TransferQrBlock old) {
    super.didUpdateWidget(old);
    if (widget.amount == old.amount) return;
    _timer?.cancel();
    _timer = Timer(widget.debounce, () {
      if (mounted) setState(() => _amount = widget.amount);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final bank = ref.watch(sessionProvider.select((s) => s.bank));
    if (bank == null) return const _MissingBank();
    // Ảnh nhỏ trong màn chỉ lấy phần mã (ô vuông to nhất có thể); phóng to thì có thêm
    // biểu tượng VietQR, Napas và ngân hàng cho khách yên tâm.
    Uri uri(String template) => transferQrUri(
      bank,
      amount: _amount,
      content: widget.content,
      template: template,
    );
    return Container(
      key: const Key('transfer-qr'),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: AppColors.divider),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Semantics(
            button: true,
            label: 'Phóng to mã QR',
            child: GestureDetector(
              key: const Key('transfer-qr-image'),
              behavior: HitTestBehavior.opaque,
              onTap: () => _enlarge(bank),
              child: Column(
                children: [
                  _QrImage(uri: uri('qronly'), size: 140),
                  const SizedBox(height: 6),
                  Text(
                    'Bấm mã để phóng to',
                    style: AppText.s(12, c: AppColors.textSecondary, lh: 16),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: _QrDetails(
              bank: bank,
              amount: _amount,
              content: widget.content,
              compact: true,
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _enlarge(StallBank bank) => showAppModal<void>(
    context,
    title: 'Mã QR chuyển khoản',
    subtitle: 'Đưa khách quét bằng app ngân hàng',
    tabletWidth: 480,
    builder: (context) => _EnlargedQr(
      bank: bank,
      amount: _amount,
      content: widget.content,
      target: widget.target,
    ),
    footer: (context) => ModalFooter(
      actions: [
        AppButton(
          label: 'Đóng',
          variant: ButtonVariant.secondary,
          onPressed: () => Navigator.of(context).pop(),
        ),
      ],
    ),
  );
}

/// Nội dung hộp mã QR phóng to: ảnh lớn có biểu tượng VietQR, Napas và ngân hàng, dưới là các
/// số bằng chữ. Có [target] thì theo dõi tiền về ([transferWatchProvider], cùng nguồn với khối
/// mã QR bên dưới): về thiếu thì mã đổi sang số còn thiếu; về đủ thì hộp tự đóng, vì khung
/// "Đã nhận chuyển khoản" hiện ở màn bên dưới và hộp này đang che nó.
class _EnlargedQr extends ConsumerWidget {
  const _EnlargedQr({
    required this.bank,
    required this.amount,
    required this.content,
    required this.target,
  });

  final StallBank bank;

  /// Số tiền lúc mở hộp.
  final int amount;
  final String? content;
  final TransferTarget? target;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    var amount = this.amount;
    TransferStatus? partial;
    final target = this.target;
    if (target != null) {
      final provider = transferWatchProvider(target);
      final route = ModalRoute.of(context);
      ref.listen(provider, (before, now) {
        if ((before?.done ?? false) || !(now?.done ?? false)) return;
        if (route == null || !route.isActive) return;
        // Thường hộp này nằm trên cùng; có màn khác chồng lên thì gỡ đúng hộp này.
        if (route.isCurrent) {
          route.navigator?.pop();
        } else {
          route.navigator?.removeRoute(route);
        }
      });
      final status = ref.watch(provider);
      if (status != null && status.state == TransferState.partial) {
        partial = status;
        amount = status.remaining;
      }
    }
    final side = math.min(MediaQuery.sizeOf(context).width - 64, 320.0);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Center(
          child: _QrImage(
            key: const Key('transfer-qr-large'),
            uri: transferQrUri(bank, amount: amount, content: content),
            size: side,
          ),
        ),
        const SizedBox(height: 14),
        _QrDetails(
          bank: bank,
          amount: amount,
          content: content,
          compact: false,
        ),
        if (partial != null) ...[
          const SizedBox(height: 12),
          Callout(
            'Mới nhận ${money(partial.received)} trên ${money(partial.expected)}. Mã này là số còn thiếu ${money(partial.remaining)}.',
            key: const Key('transfer-qr-large-partial'),
            tone: CalloutTone.warn,
          ),
        ],
      ],
    );
  }
}

/// Ảnh QR trên nền trắng (đọc được cả khi app để giao diện tối). Lần đầu đang tải thì hiện
/// khung chờ; đổi số tiền thì giữ ảnh cũ tới khi ảnh mới về. Lỗi (mất mạng) thì có nút tải
/// lại, và tự tải lại khi app có mạng trở lại.
class _QrImage extends ConsumerStatefulWidget {
  const _QrImage({super.key, required this.uri, required this.size});

  final Uri uri;
  final double size;

  @override
  ConsumerState<_QrImage> createState() => _QrImageState();
}

class _QrImageState extends ConsumerState<_QrImage> {
  /// Tăng mỗi lần tải lại sau lỗi: ảnh mới, không dùng lại lỗi cũ.
  int _attempt = 0;

  /// Đã có một ảnh hiện lên: từ đó đổi số tiền chỉ thay ảnh, không hiện khung chờ.
  bool _seen = false;

  /// Lần tải gần nhất bị lỗi.
  bool _failed = false;

  void _retry() => setState(() {
    _attempt++;
    _seen = false;
    _failed = false;
  });

  @override
  Widget build(BuildContext context) {
    ref.listen(networkProvider, (before, online) {
      if (online && before == false && _failed) _retry();
    });
    return Container(
      width: widget.size,
      height: widget.size,
      padding: const EdgeInsets.all(6),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(AppRadius.md),
        border: Border.all(color: AppColors.divider),
      ),
      clipBehavior: Clip.antiAlias,
      child: Image.network(
        widget.uri.toString(),
        key: ValueKey(_attempt),
        fit: BoxFit.contain,
        gaplessPlayback: true,
        semanticLabel: 'Mã QR chuyển khoản',
        frameBuilder: (context, child, frame, sync) {
          if (frame != null || sync) _seen = true;
          if (_seen) return child;
          return Stack(
            fit: StackFit.expand,
            children: [
              const Skeleton(radius: AppRadius.sm),
              child,
            ],
          );
        },
        errorBuilder: (context, error, stack) {
          _failed = true;
          return Center(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                AppIcon(
                  AppIcons.wifiOff,
                  size: 20,
                  color: AppPalette.light.textMuted,
                ),
                const SizedBox(height: 4),
                Text(
                  'Chưa tải được mã QR',
                  key: const Key('transfer-qr-error'),
                  textAlign: TextAlign.center,
                  style: AppText.s(
                    12,
                    c: AppPalette.light.textSecondary,
                    lh: 16,
                  ),
                ),
                TextButton(
                  onPressed: _retry,
                  style: TextButton.styleFrom(
                    minimumSize: const Size(0, 32),
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                    tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  ),
                  child: Text(
                    'Tải lại',
                    style: AppText.s(
                      13,
                      w: AppText.semibold,
                      c: AppPalette.light.primaryText,
                    ),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

/// Ngân hàng, số tài khoản, chủ tài khoản, số tiền và nội dung chuyển khoản bằng chữ.
class _QrDetails extends StatelessWidget {
  const _QrDetails({
    required this.bank,
    required this.amount,
    required this.content,
    required this.compact,
  });

  final StallBank bank;
  final int amount;
  final String? content;

  /// Đặt cạnh ảnh nhỏ (khối trong màn) hay dưới ảnh lớn (hộp phóng to).
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final label = AppText.s(13, c: AppColors.textSecondary, lh: 18.5);
    final holder = bank.accountName;
    final code = content;
    Widget pair(String name, String value, {Key? key}) => Text.rich(
      key: key,
      TextSpan(
        children: [
          TextSpan(text: '$name ', style: label),
          TextSpan(
            text: value,
            style: AppText.s(
              compact ? 14 : 15.5,
              w: AppText.semibold,
              c: AppColors.text,
              lh: compact ? 20 : 22,
            ),
          ),
        ],
      ),
    );
    return Column(
      crossAxisAlignment: compact
          ? CrossAxisAlignment.start
          : CrossAxisAlignment.center,
      children: [
        Text(bank.shortName, style: AppText.s(14, w: AppText.semibold, lh: 20)),
        Text(
          bank.accountNo,
          key: const Key('transfer-qr-account'),
          style: AppText.s(
            compact ? 17 : 20,
            w: AppText.semibold,
            lh: compact ? 24 : 28,
            ls: 0.3,
          ),
        ),
        if (holder != null && holder.isNotEmpty) Text(holder, style: label),
        const SizedBox(height: 6),
        pair('Số tiền', money(amount), key: const Key('transfer-qr-amount')),
        if (code != null) ...[
          Text(compact ? 'Nội dung' : 'Nội dung chuyển khoản', style: label),
          // Mã luôn trên một dòng (không ngắt ở dấu gạch), thiếu chỗ thì thu nhỏ chữ.
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: compact ? Alignment.centerLeft : Alignment.center,
            child: Text(
              code,
              key: const Key('transfer-qr-content'),
              maxLines: 1,
              style: AppText.s(
                compact ? 15 : 17,
                w: AppText.semibold,
                c: AppColors.primaryInk,
                lh: compact ? 21 : 24,
              ),
            ),
          ),
        ],
      ],
    );
  }
}

/// Vựa chưa có tài khoản nhận tiền (`stall.bank`): không dựng được mã QR.
class _MissingBank extends StatelessWidget {
  const _MissingBank();

  @override
  Widget build(BuildContext context) => const Callout(
    'Vựa chưa có số tài khoản nhận tiền nên app chưa hiện được mã QR. Nhờ quản lý nhập ở CRM, mục Sạp.',
    key: Key('transfer-qr-missing'),
    tone: CalloutTone.info,
  );
}

/// Dòng nhắc ở form Thanh toán, Thu nợ khi chọn chuyển khoản: mã QR hiện sau khi lưu, vì nội
/// dung chuyển khoản phải là mã thật của đơn ([document] "mã đơn") hay lần thu ("mã thu nợ")
/// để máy chủ đối chiếu tiền về.
class TransferQrHint extends ConsumerWidget {
  const TransferQrHint({
    super.key,
    required this.saveLabel,
    required this.document,
  });

  /// Nhãn nút lưu ("Lưu đơn").
  final String saveLabel;
  final String document;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final hasBank = ref.watch(sessionProvider.select((s) => s.bank != null));
    if (!hasBank) return const _MissingBank();
    return Callout(
      'Bấm $saveLabel, app hiện mã QR có $document cho khách quét. Tiền về tài khoản vựa là app báo ngay.',
      key: const Key('transfer-qr-hint'),
      tone: CalloutTone.info,
      icon: AppIcons.info,
    );
  }
}

/// Mã QR của một đơn hay lần thu đã lưu, kèm trạng thái tiền về: máy chủ nhận webhook SePay,
/// app hỏi lại mỗi vài giây ([transferWatchProvider]). Tiền về đủ thì đổi sang khung "Đã nhận"
/// (máy rung nhẹ, hộp mã QR phóng to nếu đang mở thì tự đóng); về thiếu thì mã QR đổi sang số
/// còn thiếu.
class TransferWaitPanel extends ConsumerWidget {
  const TransferWaitPanel({
    super.key,
    required this.target,
    required this.code,
    required this.amount,
    this.onStatus,
  });

  final TransferTarget target;

  /// Mã đơn hoặc mã thu nợ: nội dung chuyển khoản.
  final String code;

  /// Số cần nhận.
  final int amount;

  /// Mỗi lần máy chủ trả trạng thái mới.
  final ValueChanged<TransferStatus>? onStatus;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final provider = transferWatchProvider(target);
    ref.listen(provider, (before, now) {
      if (now != null) onStatus?.call(now);
      if (!(before?.done ?? false) && (now?.done ?? false)) {
        unawaited(HapticFeedback.mediumImpact());
      }
    });
    final status = ref.watch(provider);
    return AnimatedSwitcher(
      duration: const Duration(milliseconds: 250),
      child: status != null && status.done
          ? _TransferReceived(
              key: const Key('transfer-received'),
              status: status,
            )
          : _TransferWaiting(
              key: const Key('transfer-waiting'),
              target: target,
              status: status,
              code: code,
              amount: amount,
              onRefresh: () => ref.read(provider.notifier).refresh(),
            ),
    );
  }
}

class _TransferWaiting extends StatelessWidget {
  const _TransferWaiting({
    super.key,
    required this.target,
    required this.status,
    required this.code,
    required this.amount,
    required this.onRefresh,
  });

  final TransferTarget target;
  final TransferStatus? status;
  final String code;
  final int amount;
  final VoidCallback onRefresh;

  @override
  Widget build(BuildContext context) {
    final s = status;
    final partial = s != null && s.state == TransferState.partial;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TransferQrBlock(
          amount: partial ? s.remaining : amount,
          content: code,
          target: target,
        ),
        const SizedBox(height: 10),
        if (partial)
          Callout(
            'Mới nhận ${money(s.received)} trên ${money(s.expected)}. Khách chuyển thêm ${money(s.remaining)}, nội dung vẫn ghi $code.',
            key: const Key('transfer-partial'),
            tone: CalloutTone.warn,
          )
        else
          Row(
            children: [
              const AppSpinner(size: 16),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Đang chờ tiền về tài khoản vựa. Khách chuyển xong, app tự báo.',
                  key: const Key('transfer-wait-line'),
                  style: AppText.s(13.5, c: AppColors.textSecondary, lh: 19),
                ),
              ),
              TextButton(
                onPressed: onRefresh,
                style: TextButton.styleFrom(
                  minimumSize: const Size(0, 36),
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                ),
                child: Text(
                  'Kiểm tra lại',
                  style: AppText.s(
                    13.5,
                    w: AppText.semibold,
                    c: AppColors.primaryText,
                  ),
                ),
              ),
            ],
          ),
      ],
    );
  }
}

class _TransferReceived extends StatelessWidget {
  const _TransferReceived({super.key, required this.status});

  final TransferStatus status;

  @override
  Widget build(BuildContext context) {
    final at = status.receivedAt;
    final where = [
      if (status.gateway case final g? when g.isNotEmpty) g,
      if (at != null) 'lúc ${time(at)}',
    ].join(' ');
    return Column(
      children: [
        const SizedBox(height: 4),
        Container(
          width: 60,
          height: 60,
          decoration: BoxDecoration(
            color: AppColors.primarySoft,
            shape: BoxShape.circle,
          ),
          alignment: Alignment.center,
          child: AppIcon(
            AppIcons.check,
            size: 30,
            color: AppColors.primaryText,
          ),
        ),
        const SizedBox(height: 8),
        Text(
          'Đã nhận chuyển khoản',
          style: AppText.s(15, w: AppText.semibold, c: AppColors.primaryInk),
        ),
        Text(
          money(status.received),
          key: const Key('transfer-received-amount'),
          style: AppText.s(25, w: AppText.semibold, lh: 36.5),
        ),
        if (where.isNotEmpty)
          Text(
            where,
            textAlign: TextAlign.center,
            style: AppText.s(13, c: AppColors.textSecondary, lh: 18.5),
          ),
        if (status.state == TransferState.over) ...[
          const SizedBox(height: 10),
          Callout(
            'Khách chuyển dư ${money(status.excess)} so với ${money(status.expected)}. Trả lại khách phần dư.',
            key: const Key('transfer-over'),
            tone: CalloutTone.warn,
          ),
        ],
      ],
    );
  }
}

/// Hộp mã QR chờ tiền về của đơn hay lần thu đã lưu (sau khi lưu lần thu, nút "Hiện mã QR"
/// ở chi tiết đơn). Đóng lúc nào cũng được: tiền về sau thì máy chủ vẫn ghi và báo về app.
/// [extra] là phần thêm dưới mã QR (khối ảnh chứng minh thanh toán của lần thu vừa ghi).
/// Trả về trạng thái mới nhất máy chủ báo trong lúc hộp mở (`null` khi chưa hỏi được lần nào).
Future<TransferStatus?> showTransferWait(
  BuildContext context, {
  required String title,
  String? subtitle,
  required TransferTarget target,
  required String code,
  required int amount,
  Widget? extra,
}) async {
  TransferStatus? latest;
  await showAppModal<void>(
    context,
    title: title,
    subtitle: subtitle,
    tabletWidth: 520,
    builder: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TransferWaitPanel(
          target: target,
          code: code,
          amount: amount,
          onStatus: (s) => latest = s,
        ),
        if (extra != null) ...[const SizedBox(height: 14), extra],
      ],
    ),
    footer: (context) => _TransferWaitFooter(target: target),
  );
  return latest;
}

class _TransferWaitFooter extends ConsumerWidget {
  const _TransferWaitFooter({required this.target});

  final TransferTarget target;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final done = ref.watch(
      transferWatchProvider(target).select((s) => s?.done ?? false),
    );
    return ModalFooter(
      actions: [
        AppButton(
          key: const Key('transfer-wait-close'),
          label: done ? 'Xong' : 'Đóng',
          variant: done ? ButtonVariant.primary : ButtonVariant.secondary,
          onPressed: () => Navigator.of(context).pop(),
        ),
      ],
    );
  }
}

/// Dòng trạng thái tiền chuyển khoản của một đơn đã lưu (chi tiết đơn): đã nhận, thiếu, dư,
/// hay chưa thấy tiền; chưa đủ thì có nút "Hiện mã QR" mở lại hộp chờ tiền.
class TransferStatusNote extends ConsumerStatefulWidget {
  const TransferStatusNote({
    super.key,
    required this.status,
    required this.target,
    required this.code,
    required this.subtitle,
    this.canShowQr = true,
  });

  /// Trạng thái lúc tải chứng từ.
  final TransferStatus status;
  final TransferTarget target;
  final String code;

  /// Dòng phụ của hộp mã QR ("Khách lẻ").
  final String subtitle;

  /// Mất mạng (bản giữ trên máy) thì không mở mã QR.
  final bool canShowQr;

  @override
  ConsumerState<TransferStatusNote> createState() => _TransferStatusNoteState();
}

class _TransferStatusNoteState extends ConsumerState<TransferStatusNote> {
  /// Trạng thái mới hơn, hỏi được trong lúc mở hộp mã QR.
  TransferStatus? _latest;

  @override
  void didUpdateWidget(TransferStatusNote old) {
    super.didUpdateWidget(old);
    if (old.status != widget.status) _latest = null;
  }

  Future<void> _open(TransferStatus t) async {
    final next = await showTransferWait(
      context,
      title: 'Mã QR chuyển khoản',
      subtitle: '${widget.code}, ${widget.subtitle}',
      target: widget.target,
      code: widget.code,
      amount: t.expected,
    );
    if (next != null && mounted) setState(() => _latest = next);
  }

  @override
  Widget build(BuildContext context) {
    final t = _latest ?? widget.status;
    final at = t.receivedAt;
    final where = [
      if (t.gateway case final g? when g.isNotEmpty) g,
      if (at != null) 'lúc ${time(at)} ${dayMonth(at)}',
    ].join(' ');
    final suffix = where.isEmpty ? '' : ', $where';
    final (text, tone) = switch (t.state) {
      TransferState.received => (
        'Đã nhận chuyển khoản ${money(t.received)}$suffix.',
        CalloutTone.success,
      ),
      TransferState.over => (
        'Đã nhận chuyển khoản ${money(t.received)}$suffix, dư ${money(t.excess)} so với ${money(t.expected)}.',
        CalloutTone.warn,
      ),
      TransferState.partial => (
        'Mới nhận chuyển khoản ${money(t.received)} trên ${money(t.expected)}, còn thiếu ${money(t.remaining)}.',
        CalloutTone.warn,
      ),
      TransferState.waiting => (
        'Chưa thấy tiền chuyển khoản ${money(t.expected)} về tài khoản vựa.',
        CalloutTone.info,
      ),
    };
    final hasBank = ref.watch(sessionProvider.select((s) => s.bank != null));
    final button = !t.done && hasBank && widget.canShowQr;
    return Callout(
      text,
      key: const Key('transfer-status-note'),
      tone: tone,
      icon: t.state == TransferState.received ? AppIcons.check : null,
      child: button
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(text),
                const SizedBox(height: 8),
                AppButton(
                  key: const Key('transfer-show-qr'),
                  label: 'Hiện mã QR',
                  variant: ButtonVariant.secondary,
                  height: 40,
                  fontSize: 14.5,
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                  onPressed: () => _open(t),
                ),
              ],
            )
          : null,
    );
  }
}
