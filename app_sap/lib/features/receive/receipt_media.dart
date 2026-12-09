import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../../api/api_client.dart';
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
void showLineMediaSheet(
  BuildContext context,
  ReceiptCheck check,
  LineCheck line,
) {
  void pick(BuildContext sheet, _Source source) {
    Navigator.of(sheet).pop();
    _pickAndUpload(context, check, line, source);
  }

  showAppModal<void>(
    context,
    title: 'Ảnh, video: ${line.line.productName}',
    subtitle:
        'Không bắt buộc. Ảnh tối đa $kImageMaxMb MB, video tối đa $videoMaxMb MB.',
    tabletWidth: 480,
    builder: (sheet) => ListenableBuilder(
      listenable: check,
      builder: (sheet, _) {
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
            onTap: enabled ? () => pick(sheet, source) : null,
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
              Text(
                'Đã tải lên',
                style: AppText.s(14, w: AppText.semibold, lh: 20),
              ),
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
                        onDelete: () =>
                            _delete(sheet, check, line, line.media[i]),
                      ),
                    ],
                  ],
                ),
              ),
            ],
          ],
        );
      },
    ),
  );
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

Future<void> _delete(
  BuildContext sheet,
  ReceiptCheck check,
  LineCheck line,
  ReceiptMedia media,
) async {
  final ok = await showConfirm(
    sheet,
    title: media.isVideo ? 'Xóa video này?' : 'Xóa ảnh này?',
    message: 'Tệp bị xóa khỏi phiếu ${check.receipt.code}, không lấy lại được.',
    confirmLabel: 'Xóa',
    danger: true,
    confirmIcon: AppIcons.trash,
  );
  if (!ok) return;
  try {
    await deleteLineMedia(media.id);
    line.media = line.media.where((m) => m.id != media.id).toList();
    check.touch();
  } on ApiException catch (e) {
    if (sheet.mounted) showApiError(sheet, e);
    // Tệp đã bị xóa ở máy khác (404) hoặc phiếu đã đóng (409): tải lại phiếu.
    if (e.isNotFound || e.isConflict) receiptsChanged();
  }
}

Future<void> _pickAndUpload(
  BuildContext context,
  ReceiptCheck check,
  LineCheck line,
  _Source source,
) async {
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
  line.uploading += files.length;
  check.touch();
  try {
    for (final file in files) {
      try {
        final maxMb = video ? videoMaxMb : kImageMaxMb;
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
          check.receipt.id,
          line.line.id,
          data: file.openRead(),
          length: size,
          filename: file.name.isEmpty
              ? (video ? 'video.mp4' : 'anh.jpg')
              : file.name,
        );
        line.media = [...line.media, media];
        added++;
      } on ApiException catch (e) {
        if (e.code == 'MEDIA_TOO_LARGE') {
          final max = (e.meta['max_mb'] as num?)?.toInt();
          if (video && max != null) videoMaxMb = max;
        }
        if (context.mounted) showApiError(context, e);
        // Dòng đã có video (tải ở máy khác) hoặc phiếu đã đóng: tải lại phiếu.
        if (e.isConflict) receiptsChanged();
        if (e.isNetwork || e.isConflict) break;
      } on Exception {
        if (context.mounted) showToast(context, 'Không đọc được tệp đã chọn.');
      } finally {
        line.uploading--;
        check.touch();
      }
    }
  } finally {
    line.uploading = 0;
    check.touch();
  }
  if (added > 0 && context.mounted) {
    showToast(
      context,
      video
          ? 'Đã thêm video cho ${line.line.productName}'
          : 'Đã thêm $added ảnh cho ${line.line.productName}',
    );
  }
}
