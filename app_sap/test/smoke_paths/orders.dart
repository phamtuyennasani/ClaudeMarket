/// B01 đến B04. `:id` là id đơn trong tệp mẫu `test/fixtures/GET/sales/`:
/// 10 khách lẻ trả đủ, 9 Quán phở Hồng ghi nợ, 1 đơn của ca đã chốt (không sửa được).
const orderSmokePaths = [
  '/don',
  '/don?demo=loading',
  '/don?demo=empty',
  '/don/10',
  '/don/9',
  '/don/1',
  '/don/10/sua',
  '/don/9/sua',
  '/don/1/sua',
  '/don/9/tra-hang',
  '/don/10/tra-hang',
];

const orderAutoOpenPaths = ['/don/10', '/don/9/tra-hang'];
