/// Mọi đường dẫn của API `/api/v1` mà app gọi, gom về một chỗ.
///
/// Đường dẫn nối sau địa chỉ gốc ([apiBaseUrl] ở `api_config.dart`); `ApiClient` ghép hai phần
/// thành URL đầy đủ. Nơi gọi không viết chuỗi đường dẫn mà dùng hằng hoặc hàm ở đây, ví dụ
/// `_api.get(ApiPaths.sale(id))`. Máy chủ đổi một đường dẫn thì chỉ sửa ở tệp này.
///
/// Thứ tự và tên mục theo `backend/docs/api-app-sap.md` và `backend/routes/api.php`.
abstract final class ApiPaths {
  // --- Đăng nhập và tài khoản ---------------------------------------------

  /// `POST`: đăng nhập bằng số điện thoại và mật khẩu.
  static const login = '/auth/login';

  /// `POST`: đăng xuất khỏi máy này.
  static const logout = '/auth/logout';

  /// `PUT`: đổi hạn phiên của máy này (ghi nhớ, bật hoặc tắt vân tay).
  static const remember = '/auth/remember';

  /// `GET`: tài khoản, vựa, ca đang mở, các máy đang đăng nhập.
  static const me = '/me';

  /// `GET`: số trên nút Nhận hàng và nút Thêm. Cũng dùng để hỏi thử máy chủ còn chạy không.
  static const badges = '/me/badges';

  /// `PUT`: đổi mật khẩu của chính mình.
  static const password = '/me/password';

  /// `DELETE`: đăng xuất một máy khác.
  static String device(int id) => '/me/devices/$id';

  // --- Bán hàng ------------------------------------------------------------

  /// `GET`: sản phẩm còn hàng tại vựa.
  static const sellProducts = '/sell/products';

  /// `GET`: các lô còn hàng và cách bán của một sản phẩm.
  static String sellProduct(int id) => '/sell/products/$id';

  /// `POST`: tính thử một đơn, không lưu.
  static const saleQuote = '/sales/quote';

  /// `GET`: danh sách đơn. `POST`: lưu đơn (cũng là lệnh của đơn bán nằm trong hàng chờ gửi).
  static const sales = '/sales';

  /// `GET`: bản chụp sản phẩm, lô, khách và nợ để bán khi mất mạng.
  static const offlineSnapshot = '/offline/snapshot';

  // --- Đơn và trả hàng -----------------------------------------------------

  /// `GET`: chi tiết đơn. `PUT`: sửa đơn.
  static String sale(int id) => '/sales/$id';

  /// `POST`: tính thử một lần sửa đơn, không lưu.
  static String saleEditQuote(int id) => '/sales/$id/quote';

  /// Tiền chuyển khoản về của đơn (SePay báo qua webhook).
  static String saleTransfer(int id) => '/sales/$id/transfer';

  /// `POST`: tính thử một lần khách trả hàng.
  static String saleReturnQuote(int id) => '/sales/$id/returns/quote';

  /// `POST`: ghi nhận khách trả hàng.
  static String saleReturns(int id) => '/sales/$id/returns';

  // --- Nhận hàng và giá cho lái ------------------------------------------------

  /// `GET`: danh sách phiếu nhập.
  static const receipts = '/receipts';

  /// `GET`: chi tiết phiếu nhập.
  static String receipt(int id) => '/receipts/$id';

  /// `POST`: xác nhận đã nhận hàng.
  static String receiptReceive(int id) => '/receipts/$id/receive';

  /// `GET`: các dòng cần giá cho lái. `PUT`: lưu giá cho lái.
  static String receiptBaoPrices(int id) => '/receipts/$id/bao-prices';

  /// `POST`: tải ảnh hoặc video kiểm hàng của một dòng phiếu.
  static String receiptLineMedia(int receiptId, int lineId) =>
      '/receipts/$receiptId/lines/$lineId/media';

  /// `DELETE`: xóa một ảnh hoặc video kiểm hàng.
  static String receiptMedia(int id) => '/receipt-media/$id';

  // --- Tồn kho -------------------------------------------------------------

  /// `GET`: tồn kho của vựa theo lô.
  static const stock = '/stock';

  /// `GET`: chi tiết một lô.
  static String lot(int id) => '/lots/$id';

  /// `PUT`: đổi giá bán mặc định của lô.
  static String lotDefaultPrice(int id) => '/lots/$id/default-price';

  /// `POST`: bỏ hàng hư, đóng phần còn lại sang quy cách riêng của lô (D03).
  static String lotRepack(int id) => '/lots/$id/repack';

  // --- Khách sỉ và công nợ -------------------------------------------------

  /// `GET`: danh sách khách. `POST`: thêm khách.
  static const customers = '/customers';

  /// `GET`: sổ nợ của khách. `PATCH`: sửa khách.
  static String customer(int id) => '/customers/$id';

  /// `POST` (multipart, ô `image`): đặt hoặc thay ảnh khách. `DELETE`: bỏ ảnh. `GET`: tệp ảnh.
  static String customerImage(int id) => '/customers/$id/image';

  /// `POST`: thu nợ (cũng là lệnh của lần thu nằm trong hàng chờ gửi).
  static String customerCollections(int id) => '/customers/$id/collections';

  /// Khớp đúng dạng của [customerCollections]. Hàng chờ gửi dùng để kiểm một bản ghi đọc lại
  /// từ bộ nhớ máy vẫn là lệnh thu nợ (`OutboxOp.pathValid`).
  static final customerCollectionsPattern = RegExp(
    r'^/customers/\d+/collections$',
  );

  /// `PUT`: sửa một lần thu nợ.
  static String collection(int id) => '/collections/$id';

  /// `POST`: hủy một lần thu nợ.
  static String collectionReverse(int id) => '/collections/$id/reverse';

  /// Tiền chuyển khoản về của lần thu nợ (SePay báo qua webhook).
  static String collectionTransfer(int id) => '/collections/$id/transfer';

  // --- Ảnh chứng minh thanh toán -------------------------------------------

  /// `POST` (multipart, ô `image`): thêm một ảnh cho đơn bán.
  static String saleProofs(int id) => '/sales/$id/proofs';

  /// `POST` (multipart, ô `image`): thêm một ảnh cho lần thu nợ.
  static String collectionProofs(int id) => '/collections/$id/proofs';

  /// `GET`: tệp ảnh. `DELETE`: xóa ảnh chọn nhầm (ca đã thêm ảnh còn mở).
  static String paymentProof(int id) => '/payment-proofs/$id';

  // --- Ca và chốt ca -------------------------------------------------------

  /// `GET`: các ca đã chốt.
  static const shifts = '/shifts';

  /// `GET`: ca đang mở.
  static const currentShift = '/shifts/current';

  /// `GET`: bảng đếm tồn để chốt ca.
  static const countSheet = '/shifts/current/count-sheet';

  /// `PUT`: lưu nháp khoản chi của ca đang mở.
  static const expenseDraft = '/shifts/current/expense-draft';

  /// `POST`: chốt ca.
  static const closeShift = '/shifts/current/close';

  // --- Báo cáo và thông báo ------------------------------------------------

  /// `GET`: các kỳ chọn được ở bộ lọc.
  static const periods = '/periods';

  /// `GET`: báo cáo của vựa.
  static const reportSummary = '/reports/summary';

  /// `GET`: hộp thư thông báo.
  static const notifications = '/notifications';

  /// `GET`: một thông báo. Mã thông báo là chuỗi, không phải số.
  static String notification(String id) => '/notifications/$id';

  /// `POST`: đánh dấu đã đọc một thông báo.
  static String notificationRead(String id) => '/notifications/$id/read';

  /// `POST`: đánh dấu đã đọc tất cả.
  static const notificationsReadAll = '/notifications/read-all';

  /// `PUT`: đăng ký máy nhận thông báo đẩy (token FCM, quyền hiện thông báo). Mã là UUID của máy.
  static String pushInstallation(String id) => '/me/push-installations/$id';
}
