import 'dart:async';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../api/api_client.dart';
import '../api/api_config.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../data/payment_proofs.dart';
import '../data/transfer_qr.dart';
import 'app_icon.dart';
import 'buttons.dart';
import 'display.dart';
import 'load_states.dart';
import 'modals.dart';

/// Khối "Ảnh chứng minh thanh toán" của một đơn hoặc một lần thu nợ: các ảnh đã lưu, ảnh đang
/// gửi, và ô "Thêm ảnh" (chụp hoặc chọn ảnh có sẵn). Bấm ảnh để xem lớn, xóa ảnh chọn nhầm.
///
/// [saved] là ảnh máy chủ trả kèm chứng từ; ảnh vừa thêm ở máy này lấy từ [paymentProofsProvider]
/// nên đóng hộp giữa chừng thì ảnh vẫn gửi tiếp.
class PaymentProofsBlock extends ConsumerStatefulWidget {
  const PaymentProofsBlock({
    super.key,
    required this.target,
    this.saved = const [],
    this.canAdd = true,
    this.titled = true,
  });

  final TransferTarget target;
  final List<PaymentProof> saved;

  /// Mất mạng (bản giữ trên máy) hoặc lần thu đã đảo thì chỉ xem.
  final bool canAdd;

  /// Hộp đã có tiêu đề "Ảnh chứng minh thanh toán" thì khối không ghi lại.
  final bool titled;

  @override
  ConsumerState<PaymentProofsBlock> createState() => _PaymentProofsBlockState();
}

class _PaymentProofsBlockState extends ConsumerState<PaymentProofsBlock> {
  static const _tile = 72.0;

  /// Lỗi lúc chọn ảnh trên máy (không mở được máy ảnh, ảnh quá lớn).
  String? _error;

  int get _count {
    final state = ref.read(paymentProofsProvider);
    return state.of(widget.target, widget.saved).length +
        state.uploadsOf(widget.target).length;
  }

  Future<void> _add() async {
    final source = await showAppModal<ImageSource>(
      context,
      title: 'Thêm ảnh thanh toán',
      subtitle: 'Màn hình chuyển khoản, biên nhận, tiền mặt khách đưa',
      tabletWidth: 480,
      builder: (context) => AppCard(
        child: Column(
          children: [
            NavRow(
              title: 'Chụp ảnh',
              subtitle: 'Chụp màn hình điện thoại của khách, biên nhận',
              leading: const IconTile(AppIcons.camera),
              onTap: () => Navigator.of(context).pop(ImageSource.camera),
            ),
            const HDivider(indent: 14),
            NavRow(
              title: 'Chọn ảnh có sẵn',
              subtitle: 'Chọn được nhiều ảnh một lần',
              leading: const IconTile(AppIcons.camera),
              onTap: () => Navigator.of(context).pop(ImageSource.gallery),
            ),
          ],
        ),
      ),
    );
    if (source == null || !mounted) return;

    final room = kMaxPaymentProofs - _count;
    if (room <= 0) return;
    // Lấy trước khi chờ: hộp có thể đã đóng lúc máy trả ảnh về, ảnh vẫn phải được gửi.
    final notifier = ref.read(paymentProofsProvider.notifier);
    final files = <(Uint8List, String)>[];
    String? error;
    try {
      final picked = await ref.read(proofPickerProvider)(source, room);
      // Có máy không theo giới hạn số ảnh lúc chọn.
      if (picked.length > room) {
        error =
            'Mỗi chứng từ tối đa $kMaxPaymentProofs ảnh, chỉ lấy $room ảnh đầu.';
      }
      for (final file in picked.take(room)) {
        final bytes = await file.readAsBytes();
        if (bytes.length > kPaymentProofMaxBytes) {
          error = 'Ảnh tối đa 10 MB. Chọn ảnh khác.';
        } else {
          files.add((bytes, file.name));
        }
      }
    } on Exception {
      error =
          'Không mở được máy ảnh hoặc thư viện ảnh. Kiểm tra quyền của app trong Cài đặt.';
    }
    if (mounted) setState(() => _error = error);
    if (files.isNotEmpty) unawaited(notifier.add(widget.target, files));
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(paymentProofsProvider);
    final proofs = state.of(widget.target, widget.saved);
    final uploads = state.uploadsOf(widget.target);
    final count = proofs.length + uploads.length;
    final canAdd = widget.canAdd && count < kMaxPaymentProofs;
    final failed = uploads.where((u) => u.failed).toList();
    final notifier = ref.read(paymentProofsProvider.notifier);
    if (count == 0 && !canAdd) return const SizedBox.shrink();
    final sub = AppText.s(13, c: AppColors.textSecondary, lh: 18.5);

    return Container(
      key: const Key('payment-proofs'),
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.lg),
        border: Border.all(color: AppColors.divider),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (widget.titled)
            Text(
              'Ảnh chứng minh thanh toán',
              style: AppText.s(14.5, w: AppText.semibold, lh: 21),
            ),
          Text(
            count == 0
                ? 'Không bắt buộc. Lưu lại để đối chiếu với thương lái.'
                : '$count trên $kMaxPaymentProofs ảnh. Bấm ảnh để xem lớn.',
            style: sub,
          ),
          const SizedBox(height: 10),
          Wrap(
            spacing: 10,
            runSpacing: 10,
            children: [
              for (final (i, p) in proofs.indexed)
                _Tile(
                  key: Key('proof-${p.id}'),
                  label: 'Xem ảnh thanh toán ${i + 1}',
                  onTap: () => showProofViewer(
                    context,
                    target: widget.target,
                    saved: widget.saved,
                    index: i,
                  ),
                  child: ProofImage(p, fit: BoxFit.cover, width: _tile),
                ),
              for (final u in uploads)
                _Tile(
                  key: Key('proof-upload-${u.key}'),
                  label: u.failed ? 'Gửi lại ảnh' : 'Đang gửi ảnh',
                  onTap: u.failed ? () => notifier.retry(u.key) : null,
                  child: _UploadImage(u),
                ),
              if (canAdd)
                _Tile(
                  key: const Key('proof-add'),
                  label: 'Thêm ảnh thanh toán',
                  onTap: _add,
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      AppIcon(
                        AppIcons.camera,
                        size: 22,
                        color: AppColors.primaryText,
                      ),
                      const SizedBox(height: 3),
                      Text(
                        'Thêm ảnh',
                        maxLines: 1,
                        style: AppText.s(
                          12,
                          w: AppText.medium,
                          c: AppColors.primaryText,
                          lh: 16,
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          ),
          if (failed.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text(
              '${failed.length} ảnh chưa gửi được: ${failed.first.error}',
              key: const Key('proof-failed'),
              style: AppText.s(13, c: AppColors.danger, lh: 18.5),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                AppButton(
                  key: const Key('proof-retry'),
                  label: 'Gửi lại',
                  variant: ButtonVariant.secondary,
                  height: 40,
                  fontSize: 14.5,
                  onPressed: () {
                    for (final u in failed) {
                      unawaited(notifier.retry(u.key));
                    }
                  },
                ),
                AppButton(
                  key: const Key('proof-discard'),
                  label: 'Bỏ ảnh',
                  variant: ButtonVariant.ghost,
                  height: 40,
                  fontSize: 14.5,
                  onPressed: () {
                    for (final u in failed) {
                      notifier.discard(u.key);
                    }
                  },
                ),
              ],
            ),
          ],
          if (_error case final error?) ...[
            const SizedBox(height: 8),
            Text(
              error,
              key: const Key('proof-error'),
              style: AppText.s(13, c: AppColors.danger, lh: 18.5),
            ),
          ],
        ],
      ),
    );
  }
}

/// Ô vuông 72 bo góc, có viền.
class _Tile extends StatelessWidget {
  const _Tile({
    super.key,
    required this.label,
    required this.child,
    this.onTap,
  });

  final String label;
  final Widget child;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: onTap != null,
    label: label,
    child: SizedBox.square(
      dimension: _PaymentProofsBlockState._tile,
      child: Material(
        color: AppColors.avatarBg,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.md),
          side: BorderSide(color: AppColors.borderStrong),
        ),
        clipBehavior: Clip.antiAlias,
        child: Stack(
          fit: StackFit.expand,
          children: [
            child,
            Material(
              color: Colors.transparent,
              child: InkWell(onTap: onTap),
            ),
          ],
        ),
      ),
    ),
  );
}

/// Ảnh vừa chọn: mờ đi và có vòng quay lúc đang gửi, có dấu cảnh báo khi gửi lỗi.
class _UploadImage extends StatelessWidget {
  const _UploadImage(this.upload);
  final ProofUpload upload;

  @override
  Widget build(BuildContext context) => Stack(
    fit: StackFit.expand,
    children: [
      Opacity(
        opacity: 0.45,
        child: Image.memory(
          upload.bytes,
          fit: BoxFit.cover,
          cacheWidth:
              (_PaymentProofsBlockState._tile *
                      MediaQuery.devicePixelRatioOf(context))
                  .round(),
          errorBuilder: (_, _, _) => const SizedBox.shrink(),
        ),
      ),
      Center(
        child: upload.failed
            ? AppIcon(AppIcons.alert, size: 24, color: AppColors.danger)
            : const AppSpinner(size: 22),
      ),
    ],
  );
}

/// Ảnh đã lưu, tải từ API kèm token. Lỗi (mất mạng) thì hiện biểu tượng máy ảnh.
class ProofImage extends StatelessWidget {
  const ProofImage(this.proof, {super.key, required this.fit, this.width});

  final PaymentProof proof;
  final BoxFit fit;

  /// Bề ngang ô, để giải mã ảnh vừa đủ cỡ; `null` là xem lớn, giải mã đủ.
  final double? width;

  @override
  Widget build(BuildContext context) {
    // Token chỉ đi kèm khi ảnh nằm trên đúng máy chủ API.
    final api = ApiClient.instance;
    final token = isApiOrigin(proof.url, api.baseUrl) ? api.token : null;
    final w = width;
    return Image.network(
      proof.url,
      fit: fit,
      cacheWidth: w == null
          ? null
          : (w * MediaQuery.devicePixelRatioOf(context)).round(),
      headers: token == null ? null : {'Authorization': 'Bearer $token'},
      loadingBuilder: (_, child, progress) =>
          progress == null ? child : const Center(child: AppSpinner(size: 20)),
      errorBuilder: (_, _, _) => Center(
        child: w == null
            ? Text(
                'Chưa tải được ảnh. Kiểm tra mạng rồi mở lại.',
                textAlign: TextAlign.center,
                style: AppText.s(14.5, c: Colors.white, lh: 21),
              )
            : AppIcon(
                AppIcons.camera,
                size: 22,
                color: AppColors.textSecondary,
              ),
      ),
    );
  }
}

/// Xem ảnh thanh toán toàn màn hình: vuốt sang ảnh khác, chụm để phóng to. Ảnh thêm trong ca
/// đang mở thì có nút xóa.
Future<void> showProofViewer(
  BuildContext context, {
  required TransferTarget target,
  required List<PaymentProof> saved,
  required int index,
}) => showGeneralDialog<void>(
  context: context,
  barrierDismissible: true,
  barrierLabel: 'Đóng',
  barrierColor: Colors.black,
  transitionDuration: const Duration(milliseconds: 180),
  pageBuilder: (_, _, _) =>
      _ProofViewer(target: target, saved: saved, index: index),
  transitionBuilder: (_, animation, _, child) =>
      FadeTransition(opacity: animation, child: child),
);

class _ProofViewer extends ConsumerStatefulWidget {
  const _ProofViewer({
    required this.target,
    required this.saved,
    required this.index,
  });

  final TransferTarget target;
  final List<PaymentProof> saved;
  final int index;

  @override
  ConsumerState<_ProofViewer> createState() => _ProofViewerState();
}

class _ProofViewerState extends ConsumerState<_ProofViewer> {
  late final _pages = PageController(initialPage: widget.index);
  late int _index = widget.index;
  bool _deleting = false;

  @override
  void dispose() {
    _pages.dispose();
    super.dispose();
  }

  Future<void> _delete(PaymentProof proof) async {
    final ok = await showConfirm(
      context,
      title: 'Xóa ảnh này?',
      message:
          'Ảnh bị xóa khỏi ${widget.target.isCollection ? 'lần thu' : 'đơn'}, không lấy lại được.',
      confirmLabel: 'Xóa',
      danger: true,
      confirmIcon: AppIcons.trash,
    );
    if (!ok || !mounted) return;
    setState(() => _deleting = true);
    try {
      await ref.read(paymentProofsProvider.notifier).remove(proof);
      if (!mounted) return;
      Navigator.of(context).pop();
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _deleting = false);
      showApiError(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final proofs = ref
        .watch(paymentProofsProvider)
        .of(widget.target, widget.saved);
    // Ảnh cuối vừa bị xóa: hộp đang đóng, không còn gì để vẽ.
    if (proofs.isEmpty) return const SizedBox.shrink();
    final index = _index.clamp(0, proofs.length - 1);
    final proof = proofs[index];
    final by = proof.uploadedBy;
    return Material(
      color: Colors.black,
      child: SafeArea(
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Ảnh ${index + 1} trên ${proofs.length}',
                          style: AppText.s(
                            15.5,
                            w: AppText.semibold,
                            c: Colors.white,
                            lh: 22,
                          ),
                        ),
                        Text(
                          '${time(proof.createdAt)} ${dayMonth(proof.createdAt)}${by == null ? '' : ', $by thêm'}',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: AppText.s(13, c: Colors.white70, lh: 18.5),
                        ),
                      ],
                    ),
                  ),
                  if (proof.canDelete)
                    _deleting
                        ? const SizedBox.square(
                            dimension: 44,
                            child: Center(child: AppSpinner(size: 20)),
                          )
                        : IconSquareButton(
                            key: const Key('proof-delete'),
                            icon: AppIcons.trash,
                            bordered: false,
                            color: Colors.white,
                            tooltip: 'Xóa ảnh',
                            onPressed: () => _delete(proof),
                          ),
                  IconSquareButton(
                    key: const Key('proof-close'),
                    icon: AppIcons.x,
                    bordered: false,
                    iconSize: 22,
                    color: Colors.white,
                    tooltip: 'Đóng',
                    onPressed: () => Navigator.of(context).pop(),
                  ),
                ],
              ),
            ),
            Expanded(
              child: PageView(
                controller: _pages,
                onPageChanged: (i) => setState(() => _index = i),
                children: [
                  for (final p in proofs)
                    InteractiveViewer(
                      key: ValueKey(p.id),
                      maxScale: 5,
                      child: ProofImage(p, fit: BoxFit.contain),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Hộp xem và thêm ảnh của một chứng từ đã lưu từ trước (bấm một lần thu trong sổ nợ).
Future<void> showPaymentProofs(
  BuildContext context, {
  required TransferTarget target,
  required List<PaymentProof> saved,
  required bool canAdd,
  String? subtitle,
}) => showAppModal<void>(
  context,
  title: 'Ảnh chứng minh thanh toán',
  subtitle: subtitle,
  tabletWidth: 520,
  builder: (_) => PaymentProofsBlock(
    target: target,
    saved: saved,
    canAdd: canAdd,
    titled: false,
  ),
  footer: (context) => ModalFooter(
    actions: [
      AppButton(label: 'Xong', onPressed: () => Navigator.of(context).pop()),
    ],
  ),
);

/// Dấu ảnh của một lần thu trong sổ nợ: "2 ảnh", hoặc "Thêm ảnh" khi chưa có và còn thêm được.
class ProofMark extends ConsumerWidget {
  const ProofMark({
    super.key,
    required this.target,
    required this.saved,
    required this.canAdd,
  });

  final TransferTarget target;
  final List<PaymentProof> saved;
  final bool canAdd;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final count = ref.watch(
      paymentProofsProvider.select((s) => s.of(target, saved).length),
    );
    if (count == 0 && !canAdd) return const SizedBox.shrink();
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        AppIcon(AppIcons.camera, size: 15, color: AppColors.primaryText),
        const SizedBox(width: 5),
        Text(
          count == 0 ? 'Thêm ảnh' : '$count ảnh',
          maxLines: 1,
          style: AppText.s(
            13,
            w: AppText.medium,
            c: AppColors.primaryText,
            lh: 18,
          ),
        ),
      ],
    );
  }
}
