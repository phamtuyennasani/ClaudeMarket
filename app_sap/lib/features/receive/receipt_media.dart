import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../api/api_client.dart';
import '../../core/riverpod.dart';
import '../../core/theme.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import 'receive_api.dart';
import 'receive_data.dart';

/// Nguồn chọn ảnh, video cho một dòng.
enum _Source { cameraPhoto, galleryPhotos, cameraVideo, galleryVideo }

/// Hộp ảnh, video của một dòng khi kiểm hàng (C02): chụp hoặc chọn rồi tải lên ngay,
/// xem số đã tải và xóa. Mỗi dòng nhiều ảnh và tối đa một video.
///
/// Số tệp của dòng nằm trong bản kiểm của [receipt] ([receiptChecksProvider]).
void showLineMediaSheet(
  BuildContext context,
  Receipt receipt,
  ReceiptLine line,
) {
  // Tải lên còn chạy sau khi hộp (và có thể cả màn C02) đã đóng: giữ kho provider từ đầu.
  final providers = context.providers;

  void pick(BuildContext sheet, _Source source) {
    Navigator.of(sheet).pop();
    _pickAndUpload(context, providers, receipt, line, source);
  }

  showAppModal<void>(
    context,
    title: 'Ảnh, video: ${line.productName}',
    subtitle:
        'Không bắt buộc. Ảnh tối đa $kImageMaxMb MB, '
        'video tối đa ${providers.read(videoMaxMbProvider)} MB.',
    tabletWidth: 480,
    builder: (sheet) => _MediaSheetBody(
      receipt: receipt,
      line: line,
      onPick: (source) => pick(sheet, source),
    ),
  );
}

class _MediaSheetBody extends ConsumerStatefulWidget {
  const _MediaSheetBody({
    required this.receipt,
    required this.line,
    required this.onPick,
  });

  final Receipt receipt;
  final ReceiptLine line;
  final ValueChanged<_Source> onPick;

  @override
  ConsumerState<_MediaSheetBody> createState() => _MediaSheetBodyState();
}

class _MediaSheetBodyState extends ConsumerState<_MediaSheetBody> {
  /// Phần kiểm của dòng đang hiện; giữ lại để hộp không trống khi bản kiểm vừa bị bỏ
  /// (phiếu đã nhận ở máy khác).
  LineCheck? _last;

  Future<void> _delete(ReceiptMedia media) async {
    // Lấy trước khi chờ: hộp có thể đã đóng lúc máy chủ trả lời.
    final checks = ref.read(receiptChecksProvider.notifier);
    final revision = ref.read(receiptsRevisionProvider.notifier);
    final ok = await showConfirm(
      context,
      title: media.isVideo ? 'Xóa video này?' : 'Xóa ảnh này?',
      message:
          'Tệp bị xóa khỏi phiếu ${widget.receipt.code}, không lấy lại được.',
      confirmLabel: 'Xóa',
      danger: true,
      confirmIcon: AppIcons.trash,
    );
    if (!ok) return;
    try {
      await deleteLineMedia(media.id);
      checks.removeMedia(widget.receipt.id, widget.line.id, media.id);
      // Phiếu đã nhận (không còn bản kiểm): tải lại phiếu để bớt tệp vừa xóa.
      if (ref.read(receiptChecksProvider)[widget.receipt.id] == null) {
        revision.bump();
        if (mounted) Navigator.of(context).pop();
      }
    } on ApiException catch (e) {
      if (mounted) showApiError(context, e);
      // Tệp đã bị xóa ở máy khác (404) hoặc phiếu đã đóng (409): tải lại phiếu.
      if (e.isNotFound || e.isConflict) revision.bump();
    }
  }

  @override
  Widget build(BuildContext context) {
    final current = ref.watch(
      receiptChecksProvider.select(
        (checks) => checks[widget.receipt.id]?.byLine(widget.line.id),
      ),
    );
    final line = _last = current ?? _last ?? LineCheck.of(widget.line);
    final videoMaxMb = ref.watch(videoMaxMbProvider);
    final videoNote = line.hasVideo
        ? 'Đã có 1 video. Xóa video cũ để tải video khác.'
        : null;
    Widget option(
      String title,
      String subtitle,
      _Source source, {
      bool enabled = true,
    }) => Opacity(
      opacity: enabled ? 1 : 0.45,
      child: NavRow(
        title: title,
        subtitle: subtitle,
        leading: const IconTile(AppIcons.camera),
        onTap: enabled ? () => widget.onPick(source) : null,
      ),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AppCard(
          child: Column(
            children: [
              option('Chụp ảnh', 'Chụp hàng lúc nhận', _Source.cameraPhoto),
              const HDivider(indent: 14),
              option(
                'Chọn ảnh có sẵn',
                'Chọn được nhiều ảnh một lần',
                _Source.galleryPhotos,
              ),
              const HDivider(indent: 14),
              option(
                'Quay video',
                videoNote ?? 'Mỗi dòng một video',
                _Source.cameraVideo,
                enabled: !line.hasVideo,
              ),
              const HDivider(indent: 14),
              option(
                'Chọn video có sẵn',
                videoNote ?? 'Tối đa $videoMaxMb MB',
                _Source.galleryVideo,
                enabled: !line.hasVideo,
              ),
            ],
          ),
        ),
        if (line.uploading > 0) ...[
          const SizedBox(height: 14),
          Row(
            children: [
              const AppSpinner(size: 18),
              const SizedBox(width: 10),
              Text(
                'Đang tải lên ${line.uploading} tệp',
                style: AppText.s(14, c: AppColors.textSecondary, lh: 20),
              ),
            ],
          ),
        ],
        if (line.media.isNotEmpty) ...[
          const SizedBox(height: 16),
          Text('Đã tải lên', style: AppText.s(14, w: AppText.semibold, lh: 20)),
          const SizedBox(height: 8),
          AppCard(
            child: Column(
              children: [
                for (var i = 0; i < line.media.length; i++) ...[
                  if (i > 0) const HDivider(indent: 14),
                  _MediaRow(
                    media: line.media[i],
                    index: line.media
                        .take(i + 1)
                        .where((m) => !m.isVideo)
                        .length,
                    onDelete: () => _delete(line.media[i]),
                  ),
                ],
              ],
            ),
          ),
        ],
      ],
    );
  }
}

class _MediaRow extends StatelessWidget {
  const _MediaRow({
    required this.media,
    required this.index,
    required this.onDelete,
  });

  final ReceiptMedia media;

  /// Thứ tự của ảnh trong các ảnh của dòng.
  final int index;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    final name = media.originalName;
    return NavRow(
      title: media.isVideo ? 'Video' : 'Ảnh $index',
      subtitle: [
        _sizeText(media.size),
        if (name != null && name.isNotEmpty) name,
      ].join(', '),
      leading: const IconTile(AppIcons.camera, size: 40, iconSize: 20),
      showChevron: false,
      trailing: IconSquareButton(
        icon: AppIcons.trash,
        color: AppColors.danger,
        size: 40,
        tooltip: media.isVideo ? 'Xóa video' : 'Xóa ảnh',
        onPressed: onDelete,
      ),
    );
  }
}

/// "1,2 MB", "350 KB".
String _sizeText(int bytes) {
  if (bytes >= 1024 * 1024) {
    final mb = bytes / (1024 * 1024);
    return '${mb.toStringAsFixed(1).replaceAll('.', ',')} MB';
  }
  return '${(bytes / 1024).ceil()} KB';
}

Future<void> _pickAndUpload(
  BuildContext context,
  ProviderContainer providers,
  Receipt receipt,
  ReceiptLine line,
  _Source source,
) async {
  final checks = providers.read(receiptChecksProvider.notifier);
  final picker = ImagePicker();
  final List<XFile> files;
  try {
    files = switch (source) {
      _Source.cameraPhoto => [
        ?await picker.pickImage(
          source: ImageSource.camera,
          maxWidth: 2560,
          imageQuality: 85,
        ),
      ],
      _Source.galleryPhotos => await picker.pickMultiImage(
        maxWidth: 2560,
        imageQuality: 85,
      ),
      _Source.cameraVideo => [
        ?await picker.pickVideo(source: ImageSource.camera),
      ],
      _Source.galleryVideo => [
        ?await picker.pickVideo(source: ImageSource.gallery),
      ],
    };
  } on Exception {
    if (context.mounted) {
      showToast(
        context,
        'Không mở được máy ảnh hoặc thư viện ảnh. Kiểm tra quyền của app trong Cài đặt.',
      );
    }
    return;
  }
  if (files.isEmpty) return;

  final video = source == _Source.cameraVideo || source == _Source.galleryVideo;
  var added = 0;
  // Số tệp chưa xử lý xong, để trả lại số "đang tải" khi dừng giữa chừng.
  var left = files.length;
  checks.addUploading(receipt.id, line.id, files.length);
  try {
    for (final file in files) {
      try {
        final maxMb = video ? providers.read(videoMaxMbProvider) : kImageMaxMb;
        final size = await file.length();
        if (size > maxMb * 1024 * 1024) {
          if (context.mounted) {
            showToast(
              context,
              video ? 'Video tối đa $maxMb MB.' : 'Ảnh tối đa $maxMb MB.',
              tone: ToastTone.error,
            );
          }
          continue;
        }
        final media = await uploadLineMedia(
          receipt.id,
          line.id,
          data: file.openRead(),
          length: size,
          filename: file.name.isEmpty
              ? (video ? 'video.mp4' : 'anh.jpg')
              : file.name,
        );
        checks.addMedia(receipt.id, line.id, media);
        added++;
      } on ApiException catch (e) {
        if (e.code == 'MEDIA_TOO_LARGE') {
          final max = (e.meta['max_mb'] as num?)?.toInt();
          if (video && max != null) {
            providers.read(videoMaxMbProvider.notifier).setFromServer(max);
          }
        }
        if (context.mounted) showApiError(context, e);
        // Dòng đã có video (tải ở máy khác) hoặc phiếu đã đóng: tải lại phiếu.
        if (e.isConflict) {
          providers.read(receiptsRevisionProvider.notifier).bump();
        }
        // Gửi quá nhanh (429): các tệp sau cũng bị chặn, dừng để người dùng chờ rồi chọn lại.
        if (e.isNetwork || e.isConflict || e.isTooMany) break;
      } on Exception {
        if (context.mounted) showToast(context, 'Không đọc được tệp đã chọn.');
      } finally {
        left--;
        checks.addUploading(receipt.id, line.id, -1);
      }
    }
  } finally {
    // Dừng giữa chừng (mất mạng, phiếu đã đóng): các tệp chưa gửi không còn "đang tải".
    if (left > 0) checks.addUploading(receipt.id, line.id, -left);
  }
  // Phiếu đã nhận (không còn bản kiểm để ghi số tệp): tải lại phiếu để thấy tệp mới.
  if (added > 0 && providers.read(receiptChecksProvider)[receipt.id] == null) {
    providers.read(receiptsRevisionProvider.notifier).bump();
  }
  if (added > 0 && context.mounted) {
    showToast(
      context,
      video
          ? 'Đã thêm video cho ${line.productName}'
          : 'Đã thêm $added ảnh cho ${line.productName}',
    );
  }
}
