import 'package:flutter/material.dart';

import '../../../core/theme.dart';
import '../../../widgets/display.dart';

/// Khung xương của danh sách đang tải (H02). Dùng được cho mọi danh sách thẻ hoặc bảng:
/// - điện thoại: [ListSkeleton] gồm các thẻ xương [SkeletonListCard];
/// - tablet: [TableSkeleton] dựng trên `AppTable`, mỗi cột một khối xương [SkeletonCell].
///
/// Đề xuất đưa lên `lib/widgets` để các nhóm khác dùng chung.
class ListSkeleton extends StatelessWidget {
  const ListSkeleton({super.key, this.count = 4, this.gap = 12});

  final int count;
  final double gap;

  static const _subtitleWidths = [190.0, 150.0, 170.0, 140.0];
  static const _captionWidths = [160.0, 120.0, 140.0, 110.0];

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (var i = 0; i < count; i++) ...[
          if (i > 0) SizedBox(height: gap),
          SkeletonListCard(
            subtitleWidth: _subtitleWidths[i % _subtitleWidths.length],
            captionWidth: _captionWidths[i % _captionWidths.length],
          ),
        ],
      ],
    );
  }
}

/// Một thẻ xương cao 92: tiêu đề + nhãn bên phải, dòng phụ + số tiền bên phải, dòng chú thích.
class SkeletonListCard extends StatelessWidget {
  const SkeletonListCard({
    super.key,
    this.subtitleWidth = 190,
    this.captionWidth = 160,
  });

  final double subtitleWidth;
  final double captionWidth;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 92,
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      padding: const EdgeInsets.fromLTRB(14, 11, 14, 11),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Skeleton(width: 150, height: 14, radius: 6),
              Spacer(),
              Skeleton(width: 84, height: 22, radius: 7),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(
                child: Align(
                  alignment: Alignment.centerLeft,
                  child: Skeleton(width: subtitleWidth, height: 12, radius: 6),
                ),
              ),
              const SizedBox(width: 12),
              const Skeleton(width: 78, height: 14, radius: 6),
            ],
          ),
          const SizedBox(height: 10),
          Skeleton(width: captionWidth, height: 10, radius: 5),
        ],
      ),
    );
  }
}

/// Khối xương trong một ô bảng. [widths] (nếu có) đổi độ rộng theo từng dòng cho tự nhiên.
class SkeletonCell {
  const SkeletonCell(
    this.width, {
    this.height = 14,
    this.radius = 6,
    this.widths,
  });

  final double width;
  final double height;
  final double radius;
  final List<double>? widths;

  double widthAt(int row) {
    final w = widths;
    return w == null || w.isEmpty ? width : w[row % w.length];
  }
}

/// Bảng xương trên tablet: giữ đầu bảng thật, các ô là khối xương.
class TableSkeleton extends StatelessWidget {
  const TableSkeleton({
    super.key,
    required this.columns,
    required this.cells,
    this.rowCount = 7,
    this.rowHeight = 50,
  });

  final List<TableCol> columns;
  final List<SkeletonCell> cells;
  final int rowCount;
  final double rowHeight;

  @override
  Widget build(BuildContext context) {
    assert(columns.length == cells.length, 'Mỗi cột cần một SkeletonCell');
    return AppTable(
      columns: columns,
      rowHeight: rowHeight,
      rows: [
        for (var r = 0; r < rowCount; r++)
          [
            for (final c in cells)
              Skeleton(width: c.widthAt(r), height: c.height, radius: c.radius),
          ],
      ],
    );
  }
}
