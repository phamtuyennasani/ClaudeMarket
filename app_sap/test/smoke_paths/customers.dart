/// E01 đến E05. Id là id khách của API: 1 Quán cơm Út Mười (có thu, đảo thu, đơn ghi nợ),
/// 2 Quán phở Hồng (một đơn ghi nợ trong ca), 3 Bếp cơm Bảy Thu (sổ trống).
const customerSmokePaths = [
  '/khach',
  '/khach?demo=empty',
  '/khach?demo=loading',
  '/khach?demo=no-result',
  '/khach/them',
  '/khach/1',
  '/khach/1?demo=loading',
  '/khach/2',
  '/khach/3',
  '/khach/1/thu-no',
  '/khach/1/dao-thu-no',
  '/khach/1/dao-thu-no?thu=1',
];

const customerAutoOpenPaths = [
  '/khach/them',
  '/khach/1/thu-no',
  '/khach/1/dao-thu-no',
];
