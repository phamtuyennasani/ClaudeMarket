import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../core/layout.dart';
import '../core/theme.dart';
import '../widgets/app_icon.dart';
import '../widgets/display.dart';

/// Một khung trong Figma và đường dẫn mở nó trong app.
class _Frame {
  const _Frame(this.code, this.name, this.path, {this.phoneOnly = false});
  final String code;
  final String name;
  final String path;
  final bool phoneOnly;
}

const _groups = <(String, List<_Frame>)>[
  (
    'Đăng nhập',
    [
      _Frame('A01', 'Đăng nhập', '/dang-nhap'),
      _Frame('A01', 'Xác nhận vân tay hoặc khuôn mặt', '/dang-nhap?demo=bio'),
      _Frame('A01', 'Sinh trắc học không khớp', '/dang-nhap?demo=bio-fail'),
      _Frame(
        'A01',
        'Mời bật vân tay hoặc khuôn mặt',
        '/dang-nhap?demo=bio-offer',
      ),
    ],
  ),
  (
    'Bán hàng',
    [
      _Frame('A02', 'Bán hàng', '/ban-hang'),
      _Frame('A02', 'Bán hàng, đơn trống', '/ban-hang?demo=empty'),
      _Frame('A03', 'Chọn lô và số lượng (bấm một sản phẩm)', '/ban-hang'),
      _Frame('A02', 'Đơn đang tạo', '/ban-hang/don-dang-tao', phoneOnly: true),
      _Frame('A04', 'Chọn khách', '/ban-hang/chon-khach'),
      _Frame('A05', 'Thanh toán', '/ban-hang/thanh-toan'),
      _Frame('A06', 'Đã lưu đơn', '/ban-hang/da-luu'),
      _Frame('A07', 'Mất kết nối mạng', '/ban-hang?demo=offline'),
    ],
  ),
  (
    'Đơn và trả hàng',
    [
      _Frame('B01', 'Đơn hàng', '/don'),
      _Frame('B02', 'Chi tiết đơn', '/don/9'),
      _Frame('B03', 'Sửa đơn trong ca', '/don/9/sua'),
      _Frame('B04', 'Khách trả hàng', '/don/10/tra-hang'),
      _Frame('B05', 'Chọn thời gian, lọc đơn', '/don/loc'),
      _Frame('B06', 'Đơn các ca trước của một khách', '/don?ky=7d&khach=1'),
      _Frame('B07', 'Đơn của ca đã chốt, chỉ xem', '/don/1'),
    ],
  ),
  (
    'Nhận hàng và giá báo',
    [
      _Frame('C01', 'Phiếu nhập hàng của sạp', '/nhan-hang'),
      _Frame('C02', 'Kiểm và nhận hàng', '/nhan-hang/6'),
      _Frame('C03', 'Xác nhận đã nhận hàng', '/nhan-hang/6/xac-nhan'),
      _Frame('C04', 'Nhập giá báo', '/nhan-hang/5/gia-bao'),
    ],
  ),
  (
    'Tồn kho',
    [
      _Frame('D01', 'Tồn kho của sạp', '/ton-kho'),
      _Frame('D02', 'Chi tiết lô và đổi giá bán mặc định', '/ton-kho/1'),
    ],
  ),
  (
    'Khách sỉ và công nợ',
    [
      _Frame('E01', 'Khách sỉ và công nợ', '/khach'),
      _Frame('E02', 'Sổ nợ một khách', '/khach/1'),
      _Frame('E03', 'Thu nợ', '/khach/1/thu-no'),
      _Frame('E04', 'Đảo thu nợ', '/khach/1/dao-thu-no'),
      _Frame('E05', 'Thêm khách sỉ', '/khach/them'),
    ],
  ),
  (
    'Ca và chốt ca',
    [
      _Frame('F01', 'Ca làm việc', '/ca'),
      _Frame('F02', 'Chốt ca, đếm tồn', '/ca/chot'),
      _Frame('F03', 'Xác nhận chốt ca', '/ca/chot/xac-nhan'),
    ],
  ),
  (
    'Thêm, báo cáo, thông báo, tài khoản',
    [
      _Frame('G00', 'Thêm', '/them', phoneOnly: true),
      _Frame('G01', 'Báo cáo của sạp', '/bao-cao'),
      _Frame('G01', 'Báo cáo theo sản phẩm', '/bao-cao?xem=san-pham'),
      _Frame('G01', 'Báo cáo theo khách', '/bao-cao?xem=khach'),
      _Frame('G01', 'Lọc báo cáo', '/bao-cao/loc'),
      _Frame('G01', 'Báo cáo lọc Cà tím, khách sỉ', '/bao-cao?sp=1&khach=si'),
      _Frame('G02', 'Thông báo', '/thong-bao'),
      _Frame('G03', 'Tài khoản', '/tai-khoan'),
    ],
  ),
  (
    'Trạng thái đang tải',
    [
      _Frame('H01', 'Bán hàng, đang tải', '/ban-hang?demo=loading'),
      _Frame('H02', 'Danh sách, đang tải', '/don?demo=loading'),
      _Frame(
        'H03',
        'Thanh toán, đang lưu đơn',
        '/ban-hang/thanh-toan?demo=saving',
      ),
    ],
  ),
  (
    'Trạng thái trống',
    [
      _Frame('I01', 'Bán hàng, chưa có hàng', '/ban-hang?demo=empty-stock'),
      _Frame(
        'I02',
        'Tìm sản phẩm, không có kết quả',
        '/ban-hang?demo=no-result',
      ),
      _Frame('I03', 'Đơn hàng, chưa có đơn', '/don?demo=empty'),
      _Frame(
        'I04',
        'Nhận hàng, không có phiếu cần làm',
        '/nhan-hang?demo=empty',
      ),
      _Frame('I05', 'Tồn kho, chưa có lô còn hàng', '/ton-kho?demo=empty'),
      _Frame('I06', 'Khách sỉ, chưa có khách', '/khach?demo=empty'),
      _Frame('I07', 'Thông báo, chưa có thông báo', '/thong-bao?demo=empty'),
      _Frame('I08', 'Báo cáo, chưa có số liệu', '/bao-cao?demo=empty'),
      _Frame('I09', 'Đơn hàng, không có đơn khớp', '/don?demo=no-result'),
    ],
  ),
];

/// Danh mục mọi khung trong Figma, để mở nhanh từng màn khi soát giao diện.
class GalleryScreen extends StatelessWidget {
  const GalleryScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    return Scaffold(
      backgroundColor: AppColors.bg,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        title: Text(
          'Danh mục màn theo Figma',
          style: AppText.s(19, w: AppText.semibold),
        ),
        bottom: const PreferredSize(
          preferredSize: Size.fromHeight(1),
          child: HDivider(color: AppColors.border),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text(
            tablet ? 'Đang xem bố cục tablet' : 'Đang xem bố cục điện thoại',
            style: AppText.s(13, c: AppColors.textSecondary, lh: 19),
          ),
          const SizedBox(height: 12),
          for (final (title, frames) in _groups) ...[
            Padding(
              padding: const EdgeInsets.only(top: 8, bottom: 8),
              child: SectionTitle(title, size: 15.5),
            ),
            AppCard(
              child: Column(
                children: [
                  for (var i = 0; i < frames.length; i++) ...[
                    if (i > 0) const HDivider(),
                    NavRow(
                      title: '${frames[i].code}  ${frames[i].name}',
                      subtitle: frames[i].path,
                      trailing: frames[i].phoneOnly
                          ? const StatusTag(
                              'Chỉ điện thoại',
                              tone: TagTone.neutral,
                            )
                          : null,
                      onTap: () => context.push(frames[i].path),
                    ),
                  ],
                ],
              ),
            ),
          ],
          const SizedBox(height: 24),
          Row(
            children: [
              const AppIcon(
                AppIcons.info,
                size: 16,
                color: AppColors.textSecondary,
              ),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  'Đổi bề rộng cửa sổ qua 900 điểm để chuyển giữa bố cục điện thoại và tablet. '
                  'Số của đơn, phiếu, lô, khách trong đường dẫn theo dữ liệu mẫu của backend '
                  '(php artisan migrate:fresh --seed).',
                  style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
