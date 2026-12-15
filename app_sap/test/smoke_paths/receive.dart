/// C01 đến C04 (id phiếu của API). Phiếu 6 chờ nhận hàng, phiếu 5 cần về giá cho lái,
/// phiếu 3 đã hoàn tất.
const receiveSmokePaths = [
  '/nhan-hang',
  '/nhan-hang?demo=empty',
  '/nhan-hang?demo=loading',
  '/nhan-hang/6',
  '/nhan-hang/6/xac-nhan',
  '/nhan-hang/5',
  '/nhan-hang/3',
  '/nhan-hang/5/gia-bao',
];

const receiveAutoOpenPaths = <String>[];
