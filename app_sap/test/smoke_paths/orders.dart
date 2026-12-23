/// B01 đến B07, I03, I09. `:id` là id đơn trong tệp mẫu `test/fixtures/GET/sales/`:
/// 10 khách lẻ trả đủ, 9 Quán phở Hồng ghi nợ, 1 đơn của ca đã chốt (còn ghi trả hàng).
const orderSmokePaths = [
  '/don',
  '/don?demo=loading',
  '/don?demo=empty',
  '/don?demo=no-result',
  '/don/loc',
  '/don?ky=7d',
  '/don?ky=7d&khach=1',
  '/don?tt=debt',
  '/don?q=999',
  '/don/10',
  '/don/9',
  '/don/1',
  '/don/10/sua',
  '/don/9/sua',
  '/don/1/sua',
  '/don/9/tra-hang',
  '/don/10/tra-hang',
];

const orderAutoOpenPaths = ['/don/10', '/don/9/tra-hang', '/don/loc'];
