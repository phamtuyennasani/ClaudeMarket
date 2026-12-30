# API cho app sạp (điện thoại và tablet)

Tài liệu này dành cho người lập trình app Flutter. Mọi đường dẫn bắt đầu bằng `/api/v1`.
Các mã màn hình (A01, B02...) là mã trên canvas "Mẫu giao diện app sạp".

## Quy ước chung

- Gửi và nhận JSON. Luôn gửi header `Accept: application/json`.
- Sau khi đăng nhập, gửi `Authorization: Bearer <token>` ở mọi lệnh.
- App không gửi `stall_id` hay `shift_id` khi ghi. Sạp lấy từ tài khoản, ca là ca đang mở của sạp.
- Tiền là số nguyên, đơn vị đồng. Số lượng là số thập phân tối đa 3 chữ số lẻ.
- Thời gian là ISO 8601 theo giờ Việt Nam, ví dụ `2026-12-08T13:42:00+07:00`.
- Tồn của lô giữ theo đơn vị gốc của sản phẩm (`base_unit`, thường là `kg`). Trường tên `*_qty` là đơn vị gốc, `*_units` là số quy cách của lô (thùng, bịch).
- Danh sách có phân trang trả `meta` gồm `current_page`, `last_page`, `per_page`, `total`. Tham số: `page`, `per_page` (tối đa 100).
- Ảnh sản phẩm: mọi dòng có sản phẩm mà app hiện ảnh đều kèm `image_url` (`null` khi đầu mối chưa tải ảnh): sản phẩm ở Bán hàng và Tồn kho, dòng đơn (`lines` của `GET /sales/{id}`), dòng phiếu nhập (`GET /receipts/{id}`), `lines` của `GET /shifts/current/count-sheet`, `profit_by_lot` và `by_product` của `GET /reports/summary`. Tải ảnh bằng `GET /products/{id}/image?v=` (xem mục Bán hàng).
- Nhà cung cấp (23/12/2026): mọi chỗ có sản phẩm đều kèm tên nhà cung cấp. Theo lô hay theo dòng thì có `supplier_name` (`null` khi không ghi nhà cung cấp): lô ở Bán hàng, Tồn kho và `GET /lots/{id}`, dòng đơn, dòng phiếu nhập (kể cả `bao-prices` và bản chụp offline), `lines` của `count-sheet`, `profit_by_lot`. Theo sản phẩm (gộp nhiều lô) thì có mảng `supplier_names`: `GET /sell/products`, `GET /stock`, `products` của bản chụp offline (lô cũ trước), `by_product` và `product_options` của báo cáo (bán nhiều tiền nhất trước). Câu lỗi và thông báo có tên hàng ghi dạng "Cà tím (Vườn rau Đà Lạt)".

### Lỗi

| HTTP | Ý nghĩa | Dạng trả về |
|---|---|---|
| 401 | Chưa đăng nhập hoặc token hết hạn, bị thu hồi | `{"message": "Unauthenticated."}` |
| 403 | Tài khoản bị khóa hoặc chưa gán sạp | `{"message", "code"}` |
| 404 | Không có, hoặc thuộc sạp khác | `{"message", "code"}` |
| 409 | Trạng thái đã đổi, cần tải lại rồi làm lại | `{"message", "code", "meta"}` |
| 422 | Dữ liệu sai | Lỗi nghiệp vụ: `{"message", "code", "meta"}`. Lỗi nhập liệu: `{"message", "errors": {"trường": ["..."]}}` |
| 429 | Đăng nhập sai quá nhiều lần (`TOO_MANY_ATTEMPTS`, xem mục Đăng nhập và tài khoản), hoặc gửi quá nhanh (`TOO_MANY_REQUESTS`, xem dưới) | `{"message", "code", "meta"}` |

`message` của lỗi nghiệp vụ là câu tiếng Việt hiện được cho người dùng. App nên rẽ nhánh theo `code`.

### Giới hạn tần suất

Máy chủ chặn gửi dồn dập để một máy hay một tài khoản không làm nghẽn cả hệ thống. Mức đặt rộng
hơn nhiều so với lúc dùng thật:

- Mọi lệnh khi đã đăng nhập: 600 lệnh một phút cho mỗi tài khoản. Chưa đăng nhập: 60 lệnh một phút cho mỗi địa chỉ mạng.
- Tải ảnh, video nhận hàng: 30 tệp một phút và 300 tệp một giờ cho mỗi tài khoản.
- Lệnh nặng (`GET /offline/snapshot`, `GET /reports/summary`): 60 lệnh một phút cho mỗi tài khoản.
- Lệnh không kèm header `Authorization: Bearer` (chỉ đăng nhập là gọi kiểu này): 120 lệnh một phút cho
  mỗi địa chỉ mạng, tính trước mọi bước khác. Lệnh có token không bị tính, nên nhiều máy đã đăng nhập
  chung một mạng không chặn nhau.

Vượt mức thì trả 429 `TOO_MANY_REQUESTS`, header `Retry-After` và `meta.retry_after` là số giây phải
chờ. Đây không phải lỗi của dữ liệu: hàng chờ gửi bù để giao dịch ở trạng thái chờ rồi gửi lại, không
chuyển sang "cần xem lại".

### Gửi lại khi mất phản hồi

Mỗi lần người dùng bấm lưu, app tạo một mã (ví dụ UUID) và gửi ở header `Idempotency-Key`.
Mất mạng giữa chừng thì gửi lại đúng lệnh đó với đúng mã đó: máy chủ trả lại kết quả lần đầu,
kèm header `Idempotent-Replayed: true`, không tạo thêm đơn hay lần thu.

- Cùng mã nhưng nội dung khác: 422 `IDEMPOTENCY_KEY_REUSED`.
- Lệnh đầu còn đang chạy: 409 `REQUEST_IN_PROGRESS`, chờ rồi gửi lại.
- Lệnh bị từ chối (4xx) không giữ mã, sửa xong gửi lại bằng mã cũ được.

## Đăng nhập và tài khoản (A01, G03)

| Lệnh | Việc |
|---|---|
| `POST /auth/login` | `phone`, `password`, tùy chọn `device_name`, `device_type` (`phone`/`tablet`), `platform` (`android`/`ios`/`ipados`/`web`), `remember`. Trả `token`, `expires_at` và toàn bộ ngữ cảnh như `GET /me`. Không tích `remember` thì token hết hạn sau 16 giờ; có tích thì hết hạn sau 30 ngày không dùng app (`MARKET_REMEMBER_DAYS`), mỗi lần gọi API thì hạn lùi ra. |
| `POST /auth/logout` | Đăng xuất khỏi máy này. |
| `PUT /auth/remember` | `remember` (bool). Đổi hạn phiên của máy này: `true` thì thành phiên ghi nhớ (hết hạn sau 30 ngày không dùng app), `false` thì hết hạn sau 16 giờ kể từ lúc gọi. Trả `expires_at`. App gọi khi bật vân tay/khuôn mặt mà lúc đăng nhập không tích "Ghi nhớ đăng nhập", và khi tắt lại. |
| `GET /me` | `user`, `stall`, `shift` (ca đang mở), `device`, `other_devices`, `badges`. Gọi khi mở app và khi quay lại foreground. `stall.bank` (16/12/2026) là tài khoản nhận chuyển khoản thương lái nhập ở CRM: `{bin, code, short_name, name, account_no, account_name}`, chưa có thì `null`. |
| `GET /me/badges` | `receipts_todo` (số trên nút Nhận hàng), `notifications_unread` (số trên nút Thêm). |
| `PUT /me/password` | `current_password`, `password`, `password_confirmation`. Các máy khác bị đăng xuất. App phải tắt vân tay/khuôn mặt và mời bật lại. |
| `DELETE /me/devices/{id}` | Đăng xuất một máy khác. |
| `PUT /me/push-installations/{uuid}` | `platform`, `fid` (Firebase Installation ID, từ `FirebaseMessaging.onRegistered`), `permission_status` (`authorized`/`provisional`/`denied`/`not_determined`). `uuid` là mã cài đặt app tự tạo một lần cho mỗi máy. Gọi sau đăng nhập, mỗi lần mở app khi đang đăng nhập và mỗi khi Firebase cấp mã mới; mã hết hiệu lực thì gửi `fid: null`. Mỗi tài khoản giữ tối đa 10 máy; đăng ký máy thứ 11 thì máy lâu không thấy nhất bị gỡ. |
| `DELETE /me/push-installations/{uuid}` | Thôi nhận thông báo đẩy trên máy này: app gọi khi người dùng tắt công tắc "Nhận thông báo đẩy" ở màn Tài khoản (và mỗi lần mở app, đăng nhập khi đang tắt). Máy chủ không có máy này thì vẫn trả 200. Không cần gọi khi đăng xuất: máy chủ tự gỡ các máy của phiên đó. |

Thông báo đẩy (Android, xem `docs/thong-bao-day-firebase.md`): mọi thông báo vào hộp thư của nhân viên sạp được đẩy
tới các máy có `fid` và `permission_status` là `authorized` hoặc `provisional`. Tin gửi có `notification`
(tiêu đề, nội dung như trong hộp thư; nội dung quá 400 ký tự thì cắt), kênh Android `market_notices`, và `data`:
`notification_id` (mã trong `GET /notifications/{id}`) và `kind` (như `kind` của hộp thư). App bấm vào thì mở
`/thong-bao?id=<notification_id>`. Lệnh thử `php artisan market:push-test` gửi `kind: test`, không có
`notification_id` và không ghi vào hộp thư.

Vân tay và khuôn mặt do máy giữ, máy chủ không biết tới. Bật vân tay thì app giữ token trong kho
bảo mật của máy và chỉ dùng lại sau khi máy xác nhận đúng vân tay hoặc khuôn mặt; token đó phải
là phiên ghi nhớ (`remember: true` lúc đăng nhập, hoặc `PUT /auth/remember`). Bỏ app quá 30 ngày thì
token hết hạn, lệnh kế tiếp trả 401 và người dùng đăng nhập lại bằng mật khẩu.

Đăng nhập sai bị giới hạn ba lớp: 5 lần một phút cho mỗi số điện thoại trên mỗi địa chỉ mạng,
20 lần trong 15 phút cho mỗi số điện thoại trên mọi địa chỉ, và 30 lần một phút cho mỗi địa chỉ mạng
trên mọi số điện thoại (hai lớp sau chung với CRM). Vượt thì 429 `TOO_MANY_ATTEMPTS`. Tài khoản CRM (chủ, nhân viên đầu mối) đăng nhập ở app nhận `INVALID_CREDENTIALS`
như sai mật khẩu. Mật khẩu mới cần ít nhất 8 ký tự, có cả chữ và số.

Mã lỗi: `INVALID_CREDENTIALS`, `TOO_MANY_ATTEMPTS`, `ACCOUNT_LOCKED`, `NO_STALL`, `CURRENT_PASSWORD_INVALID`.

## Bán hàng (A02 đến A06)

| Lệnh | Việc |
|---|---|
| `GET /sell/products?q=` | Sản phẩm còn hàng tại sạp. `q` tìm không dấu. Mỗi dòng có `remaining_units` + `unit_name` (các lô khác quy cách thì `unit_name` là đơn vị gốc và `remaining_units` bằng `remaining_qty`; `GET /stock` và bản chụp offline cũng vậy), `lots_count`, `default_sale_price` của lô cũ nhất và `image_url` (ảnh đầu mối tải lên ở CRM, `null` khi chưa có ảnh). |
| `GET /sell/products/{id}` | Màn chọn lô. `product` có `image_url` như trên. `lots` xếp cũ trước. Sản phẩm có từ hai lô thì lô đầu có `is_oldest: true` (chỉ một lô thì không đánh dấu). Mỗi lô có `sale_options`: từng cách bán với `base_qty` (hệ số), `suggested_price` và `max_quantity`. Mỗi lô có `supplier_name` (16/12/2026): tên nhà cung cấp hàng của lô, hiện dưới mã phiếu; lô không có nhà cung cấp thì `null`. Lô trong bản chụp mất mạng cũng có trường này. |
| `GET /products/{id}/image?v=` | Ảnh sản phẩm (WebP, cạnh dài tối đa 800). Gọi đúng `image_url` máy chủ trả, kèm token như các lệnh khác. `v` đổi theo mỗi lần đổi ảnh nên app giữ ảnh trong bộ nhớ đệm được (`Cache-Control: private, max-age=31536000, immutable`). Chưa có ảnh: 404 `PRODUCT_IMAGE_NOT_FOUND`. |
| `POST /sales/quote` | Tính thử màn Thanh toán, không lưu. Cùng nội dung với `POST /sales`. |
| `POST /sales` | Lưu đơn. Trả 201 với đơn đầy đủ (như `GET /sales/{id}`) và `debt_after`. |

Nội dung `POST /sales`:

```json
{
  "customer_id": 1,
  "cash_given": 1000000,
  "payment_method": "cash",
  "lines": [
    {"lot_id": 12, "packaging_id": 3, "quantity": 2, "unit_price": 340000}
  ]
}
```

- `customer_id` để `null` là khách lẻ. Khách lẻ phải trả đủ, thiếu thì 422 `RETAIL_MUST_PAY_FULL`.
- `unit_price` từ 0đ (30/12/2026, trước đó tối thiểu 1đ). 0đ nghĩa là chưa chốt giá: vựa giao hàng trước, nhập giá sau bằng `PUT /sales/{id}`, chậm nhất là trước khi chốt ca. Bỏ trống `unit_price` vẫn là 422. Đơn trả về có `unpriced_lines_count` (cả ở `GET /sales`): số dòng 0đ mà khách chưa trả lại hết. Lớn hơn 0 thì app làm nổi đơn và không ghi "Trả đủ", vì `payment_status` của đơn 0đ vẫn là `paid`.
- `payment_method` là hình thức của `cash_given`: `cash` (tiền mặt, mặc định khi không gửi) hoặc `transfer` (chuyển khoản). Chuyển khoản không có tiền thối: `cash_given` tối đa bằng tiền đơn cộng nợ cũ, dư thì 422 `TRANSFER_OVERPAID` (`meta.max_amount`). Phần dư trừ vào nợ cũ ghi thành lần thu nợ cùng hình thức với đơn. `POST /sales/quote` trả lại `payment_method`.
- Mỗi dòng bán theo một trong ba cách, ứng với một mục trong `sale_options` của lô:

  | Cách bán | Mục trong `sale_options` | Gửi lên | Hệ số |
  |---|---|---|---|
  | Quy cách nhập của lô | `is_lot_packaging: true` | Bỏ trống `packaging_id`, hoặc gửi `packaging_id` của lô | Hệ số của lần nhập đó, không sửa được |
  | Đơn vị gốc (ký, bó) | `is_base_unit: true` | `by_base_unit: true` | Luôn là 1 |
  | Quy cách khác của sản phẩm | `factor_editable: true` | `packaging_id` | Hệ số mặc định của sản phẩm; bịch, thùng thực tế khác thì gửi thêm `unit_base_qty` |

- Lô nào cũng có lựa chọn đơn vị gốc, kể cả khi đầu mối không khai quy cách hệ số 1. Khi đó mục này có `packaging_id` là `null` và `label` là tên đơn vị gốc.
- Lô nhập theo đơn vị gốc thì một mục vừa là `is_lot_packaging` vừa là `is_base_unit`.
- `unit_base_qty` chỉ nhận ở cách bán thứ ba. Gửi hệ số khác hệ số đang có ở hai cách còn lại thì 422 `FACTOR_NOT_EDITABLE` (`meta.unit_base_qty` là hệ số đúng).
- Tồn trừ theo `quantity` × hệ số. Dòng trả về có `unit_base_qty` (hệ số đã dùng) và `base_qty` (lượng đã trừ theo đơn vị gốc); `POST /sales/quote` cũng trả hai số này.
- Chỉ nhận tiền mặt. Tiền khách đưa trả cho đơn này trước (`paid_amount`), phần thiếu thành `debt_amount`. Phần dư của khách sỉ trừ vào nợ cũ (sinh một lần thu nợ gắn với đơn, số tiền ở `debt_payment_amount`), còn dư nữa là `change_amount` trả lại khách. Tiền khách đưa = `paid_amount` + `debt_payment_amount` + `change_amount`.
- `payment_status`: `paid` (Trả đủ), `partial` (Trả một phần), `debt` (Ghi nợ).
- Mã đơn dạng `DB-A1-081226-015`: mã sạp, ngày của ca, số thứ tự trong ca.
- `expected_change` (tùy chọn): tiền trả lại khách mà màn Thanh toán đang hiện. Máy chủ tính ra số khác (nợ của khách vừa đổi ở máy khác) thì không lưu, trả 409 `CHANGE_AMOUNT_DIFFERS` với `meta.change_amount` (số đúng), `meta.expected_change`, `meta.debt_payment_amount`, `meta.debt_before`. App gửi kèm mọi đơn, để người bán không trả lại khách số tiền máy chủ không ghi.
- `note` (tùy chọn, 23/12/2026): ghi chú của đơn, tối đa 500 ký tự. Đơn trả về có `note` (cả ở `GET /sales`), `null` khi không ghi. Sửa đơn không đổi ghi chú.
- `offline_at` (tùy chọn): giờ máy lúc bấm lưu khi đang mất mạng (xem mục "Bán và thu nợ khi mất mạng"). Đơn trả về có `offline_at`, `null` khi lưu lúc có mạng.

Mã lỗi: `LOT_INSUFFICIENT` (409, `meta.lot_id`, `meta.remaining_qty`), `CHANGE_AMOUNT_DIFFERS` (409), `LOT_NOT_FOUND`, `PACKAGING_INVALID`, `FACTOR_NOT_EDITABLE`, `FACTOR_INVALID`, `QUANTITY_INVALID`, `CUSTOMER_NOT_FOUND`, `CUSTOMER_INACTIVE`.

## Đơn và trả hàng (B01 đến B04)

| Lệnh | Việc |
|---|---|
| `GET /sales` | Đơn trong khoảng đang xem (mặc định ca đang mở), mới nhất trước, kèm `shift`, `period`, `filtered`, `summary`. |
| `GET /sales/{id}` | Chi tiết, có `can_edit`, `can_return`, `debt_payment_amount`, `shift`, `lines`, `returns`, `proofs` (xem "Ảnh chứng minh thanh toán"). |
| `PUT /sales/{id}` | Sửa đơn. `lines` gồm dòng đang có `{id, quantity, unit_price?}` và dòng thêm mới (không có `id`), `extra_cash?`; hoặc `paid_amount?`, `payment_method?` để ghi lại số khách sỉ đã trả. `revision?` là bản của đơn app đang hiện. |
| `POST /sales/{id}/quote` | Tính thử một lần sửa đơn, không lưu. Cùng nội dung với `PUT /sales/{id}`. |
| `POST /sales/{id}/returns/quote` | Tính thử màn Khách trả hàng. |
| `POST /sales/{id}/returns` | Ghi nhận trả hàng. `lines: [{sale_line_id, quantity}]`, `note?`, `expected_refund?` (tiền mặt sạp đã trả lại khách, xem mục "Bán và thu nợ khi mất mạng"). |

### Xem lại đơn (`GET /sales`)

Khoảng thời gian: `shift_id`, `from` và `to`, hoặc `range`, như mục "Khoảng thời gian" ở phần Báo cáo. Không gửi gì là ca đang mở.

Lọc thêm:

- `q`: mã đơn, khớp một phần, không phân biệt hoa thường, bỏ dấu cách hai đầu. `071226-099` khớp `DB-A1-071226-099`.
- `customer`: `retail` (khách lẻ) | `wholesale` (mọi khách sỉ) | id khách sỉ của sạp. Khách của sạp khác: 404 `CUSTOMER_NOT_FOUND`.
- `payment`: `paid` | `partial` | `debt`.
- `method`: `cash` (tiền mặt) | `transfer` (chuyển khoản). Chỉ lấy đơn khách có đưa tiền (`cash_given` > 0); đơn ghi nợ hết không thuộc hình thức nào.
- Giữ `page`, `per_page`.

```json
{
  "shift": { "...": "như GET /shifts/current, null khi khoảng nhiều ca" },
  "period": { "kind": "shift", "shift_id": 12, "range": "shift", "from": "2026-12-08", "to": "2026-12-08", "shifts_count": 1 },
  "filtered": false,
  "summary": {
    "orders_count": 15, "debt_orders_count": 3, "revenue": 10640000, "collected": 9830000,
    "cash_collected": 8530000, "transfer_collected": 1300000, "debt_collected": 500000, "new_debt": 2810000, "debt_customers_count": 3, "paid_amount": 9330000
  },
  "data": [ { "id": 41, "code": "DB-A1-081226-015", "...": "...", "shift": { "id": 12, "work_date": "2026-12-08", "label": "Ca 08/12", "is_open": true } } ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 30, "total": 15 }
}
```

- `shift` có khi đang xem đúng một ca (`period.kind = shift`), khoảng nhiều ca thì `null`.
- `filtered` là `true` khi có `q`, `customer`, `payment` hoặc `method`.
- Mỗi đơn có `payment_method` (`cash` | `transfer`) và `payment_method_label` ("Tiền mặt", "Chuyển khoản"): hình thức khách trả phần `cash_given`. Đơn cũ và đơn lưu từ app hiện nay đều là `cash` (app mới nhận tiền mặt).
- Không lọc: `summary` là số của các ca trong khoảng cộng lại (một ca thì đúng bằng số của ca). Hàng trả tính vào ca ghi trả. `paid_amount` là tiền khách trả lúc mua. `debt_customers_count` đếm mỗi khách một lần dù nợ ở nhiều ca. `cash_collected` và `transfer_collected` (16/12/2026) chia `collected` theo hình thức thu như `GET /reports/summary`: tiền mặt đã trừ tiền trả lại khách.
- Có lọc: `summary` tính trên mọi đơn khớp lọc (mọi trang). `revenue` = Σ(`total_amount` − `returned_amount`), `new_debt` = Σ `debt_amount`, `debt_orders_count` và `debt_customers_count` tính đơn có `debt_amount` > 0. `collected`, `cash_collected`, `transfer_collected` và `debt_collected` là `null` vì tiền thu không chia được theo đơn.
- Mỗi đơn có `shift` gọn để hiện "Ca 07/12" khi xem nhiều ca.

`GET /sales/{id}` (và kết quả của tạo, sửa, trả hàng) có thêm `shift`: `{id, work_date, label, is_open, closed_at, closer: {id, name} | null}`. Ca đã chốt thì `can_edit` là `false`; trả hàng vẫn được.

### Sửa đơn và trả hàng

Sửa đơn chỉ được khi ca của đơn còn mở và đơn chưa có trả hàng. Không đổi khách, không xóa hết dòng.

Đơn có dòng chưa chốt giá (0đ): trả hàng mà dòng đó vẫn còn phần khách giữ thì 409 `SALE_UNPRICED`, vì có trả hàng rồi thì không sửa đơn để nhập giá được. Nhập giá trước rồi ghi trả hàng, hoặc trả hết dòng đó.

- Dòng đang có (gửi kèm `id`): sửa trên đúng lô đã bán, đổi được `quantity` và `unit_price`. Dòng không gửi lên hoặc gửi `quantity` bằng 0 là bỏ dòng đó. Không đổi lô, cách bán và hệ số của dòng đang có.
- Dòng thêm mới (không có `id`): gửi như một dòng của `POST /sales`, tức `lot_id`, `quantity`, `unit_price` và cách bán (`packaging_id`, `by_base_unit`, `unit_base_qty`). Dòng mới lấy hàng sau khi các dòng cũ đã trả phần giảm về lô.

Ví dụ giữ một dòng, bỏ các dòng khác và thêm một dòng bán theo ký:

```json
{
  "lines": [
    {"id": 41, "quantity": 2},
    {"lot_id": 12, "by_base_unit": true, "quantity": 5, "unit_price": 17000}
  ]
}
```

Tiền và nợ sau khi sửa:

- Đơn tăng: khách sỉ thì phần tăng ghi thêm vào nợ, trừ phần `extra_cash`. Khách lẻ phải gửi `extra_cash` ít nhất bằng phần tăng, thiếu thì 422 `RETAIL_MUST_PAY_FULL` (`meta.missing_amount`); đưa dư thì phần dư là `change_amount`.
- Đơn giảm xử lý như một lần trả hàng. Đơn có ghi nợ thì phần giảm cấn vào **tổng nợ hiện tại của khách** trước (`debt_offset_amount`), khách hết nợ mới trả lại tiền (`cash_refund_amount`). Đơn đã trả đủ thì trả lại tiền, nợ khác để nguyên.
- Phần cấn vượt quá nợ của chính đơn này là tiền khách đã trả cho đơn, nay chuyển sang trả nợ cũ: hệ thống sinh một lần thu nợ gắn với đơn, giống tiền dư lúc thanh toán.
- Kết quả trả về có `cash_refund_amount`, `debt_offset_amount`, `change_amount`, `debt_change` (nợ của khách thay đổi bao nhiêu, âm là giảm) và `debt_after`.

Ví dụ đơn 1.515.000đ, khách trả 1.000.000đ, ghi nợ 515.000đ, sửa còn 340.000đ (giảm 1.175.000đ):

| Nợ của khách trước khi sửa | Cấn nợ | Trả lại tiền | Đơn sau khi sửa |
|---:|---:|---:|---|
| 515.000đ (chỉ có nợ của đơn này) | 515.000đ | 660.000đ | Trả đủ 340.000đ |
| 18.915.000đ (còn nợ cũ 18.400.000đ) | 1.175.000đ | 0đ | Trả đủ 340.000đ, kèm lần thu nợ 660.000đ |
| 0đ (đã trả hết bằng lần thu nợ riêng) | 0đ | 1.175.000đ, nhiều hơn 1.000.000đ đã trả cho đơn | Bị từ chối `DEBT_WOULD_BE_NEGATIVE`, xem bên dưới |

`DEBT_WOULD_BE_NEGATIVE` khi sửa giảm: khách đã trả nợ của đơn bằng một lần thu nợ riêng, và phần phải trả lại lớn hơn số tiền đã trả cho chính đơn này, hoặc sổ nợ sẽ bị âm ở một thời điểm trước đó. Sạp sửa hoặc đảo lần thu nợ đó trước, hoặc ghi khách trả hàng.

Ghi lại số khách đã trả khi lúc bán bấm nhầm (thêm ngày 23/12/2026), chỉ với khách sỉ: gửi `paid_amount` là **tổng** số khách đã trả cho đơn (0 là ghi nợ cả đơn, bằng tổng đơn là trả đủ) và `payment_method` (`cash`, `transfer`; không gửi thì giữ hình thức cũ). Không gửi chung với `extra_cash` (422). Có `paid_amount` thì:

- Đơn về đúng số đó, phần thiếu là nợ của đơn. Không tính trừ nợ hay trả lại tiền như khi đơn giảm, nên `cash_refund_amount`, `debt_offset_amount`, `change_amount` đều là 0. `cash_given` của đơn cũng đổi theo.
- `paid_amount` bằng 0 thì `payment_method` về `cash`, giống đơn ghi nợ lúc bán.
- Lúc bán khách đưa dư và phần dư đã trừ nợ cũ (lần thu nợ gắn với đơn): đổi hình thức thì lần thu đó đổi theo; bớt số đã trả thì phải đảo lần thu đó trước, nếu không 409 `SALE_HAS_DEBT_PAYMENT` (`meta.debt_payment_amount`).
- Ngân hàng đã báo tiền về cho đơn: không đổi sang tiền mặt, ghi nợ hay ít hơn số đã về, 409 `SALE_TRANSFER_RECEIVED` (`meta.received_amount`).
- Lớn hơn tổng đơn: 422 `PAID_EXCEEDS_TOTAL` (`meta.max_amount`). Khách lẻ: 422 `RETAIL_MUST_PAY_FULL`. Nợ của đơn đã thu ở Thu nợ rồi: 422 `DEBT_WOULD_BE_NEGATIVE`.

Khách trả nợ sau khi mua thì ghi ở `POST /customers/{id}/collections`, không sửa đơn.

Chống ghi đè (24/12/2026): đơn có `revision`, bắt đầu từ 0, tăng 1 mỗi lần sửa. Gửi lại số đang hiện khi sửa và khi tính thử. Đơn đã được sửa ở nơi khác (máy khác của vựa, hoặc thương lái trên CRM) thì 409 `SALE_CHANGED`, `meta.revision` là bản mới: tải lại đơn rồi sửa trên số mới. Không gửi `revision` (app bản cũ) thì không kiểm.

Thương lái sửa đơn và ghi khách trả hàng trên CRM (24/12/2026), dùng chung phép tính với app:

- Sửa đơn chỉ khi ca của đơn còn mở và đơn chưa có trả hàng; khách trả hàng thì đơn của ca đã chốt cũng ghi được.
- Tiền thu thêm hay trả lại khách tính vào ca đang mở của vựa, tức là vào tiền vựa phải nộp.
- Thông báo cho người của vựa: `sale.updated` (sửa đơn), `sale.returned` (khách trả hàng), kèm `sale_id`, nội dung ghi món nào đổi, tiền và lý do. Vựa tự sửa trên app thì không có thông báo.

Tính thử trước khi lưu (`POST /sales/{id}/quote`): gửi đúng nội dung sẽ gửi cho `PUT /sales/{id}`. Máy chủ chạy đúng phép sửa rồi hủy, không ghi đơn, tồn, nợ hay nhật ký, nên số trả về và lỗi báo ra giống hệt lúc lưu thật (hết hàng `LOT_INSUFFICIENT`, `EXTRA_CASH_TOO_MUCH`, `RETAIL_MUST_PAY_FULL`, `DEBT_WOULD_BE_NEGATIVE`, `SALE_SHIFT_CLOSED`...). Trả 200:

```json
{
  "total_before": 1515000, "total_amount": 340000, "paid_amount": 340000, "debt_amount": 0,
  "payment_status": "paid", "payment_status_label": "Trả đủ",
  "cash_refund_amount": 0, "debt_offset_amount": 1175000, "change_amount": 0,
  "debt_change": -1175000, "debt_before": 18915000, "debt_after": 17740000
}
```

`debt_before` và `debt_after` là nợ của khách sỉ trước và sau lần sửa, khách lẻ thì `null`. App gọi lệnh này mỗi khi người bán đổi số lượng, giá, thêm bớt dòng hoặc đổi số khách đã trả, để khối tổng hiện đúng số cấn nợ và tiền trả lại trước khi bấm lưu.

Trả hàng nhập lại đúng lô cũ và tính vào ca đang mở, kể cả khi đơn thuộc ca đã chốt.

- Đơn trả một phần hoặc ghi nợ: trừ vào nợ hiện tại của khách trước (`debt_offset_amount`), phần còn lại trả tiền mặt (`cash_refund_amount`).
- Đơn đã trả đủ: trả lại tiền mặt, nợ để nguyên.
- Trả hàng không đổi `total_amount`, `paid_amount`, `debt_amount`, `payment_status` của đơn. Tiền hàng trả cộng vào `returned_amount` của đơn và của từng dòng; từng lần trả nằm trong `returns`. Đơn còn phải thu = `total_amount` − `returned_amount`.
- `note` của lần trả được lưu và trả lại trong `returns[].note`.

Mã lỗi: `SHIFT_NOT_FOUND`, `CUSTOMER_NOT_FOUND` (khi xem đơn), `SALE_NOT_FOUND`, `SALE_CHANGED` (409, `meta.revision`), `SALE_SHIFT_CLOSED`, `SALE_HAS_RETURNS`, `SALE_NEEDS_LINE`, `SALE_LINE_NOT_FOUND`, `EXTRA_CASH_TOO_MUCH`, `RETAIL_MUST_PAY_FULL`, `PAID_EXCEEDS_TOTAL`, `SALE_HAS_DEBT_PAYMENT`, `SALE_TRANSFER_RECEIVED`, `DEBT_WOULD_BE_NEGATIVE`, `RETURN_EXCEEDS_SOLD`, `RETURN_EMPTY`, `REFUND_AMOUNT_DIFFERS`.

## Nhận hàng và giá báo (C01 đến C04)

| Lệnh | Việc |
|---|---|
| `GET /receipts?tab=todo\|done` | Danh sách phiếu và `counts`. `app_state`: `needs_receive`, `needs_bao_price`, `done`, `cancelled`. |
| `GET /receipts/{id}` | Chi tiết, có `revision`. `default_sale_price` của dòng là giá đầu mối nhập sẵn trên phiếu, không nhập thì `null` (máy chủ không lấy giá của lần nhập trước). |
| `POST /receipts/{id}/receive` | `revision`, `lines: [{line_id, received_qty, default_sale_price?, note?}]`, đủ mọi dòng của phiếu. `note` (tùy chọn, 23/12/2026): ghi chú của sạp cho cả phiếu. |
| `POST /receipts/{id}/lines/{lineId}/media` | Gửi `file` dạng multipart. Mỗi dòng tối đa 30 ảnh (`MARKET_MAX_IMAGES_PER_LINE`) và một video: dòng đã đủ ảnh thì trả 409 `MEDIA_IMAGE_LIMIT` (`meta.max_images`), dòng đã có video thì trả 409 `MEDIA_VIDEO_LIMIT`; xóa tệp cũ rồi tải lại. Gửi quá 30 tệp một phút hay 300 tệp một giờ thì trả 429 `TOO_MANY_REQUESTS`. Ảnh tối đa 15 MB. Video mặc định tối đa 200 MB, chủ đầu mối đổi được ở trang Cài đặt của CRM; quá cỡ thì trả 422 `MEDIA_TOO_LARGE` kèm `meta.max_mb` là giới hạn đang áp dụng. |
| `GET /receipt-media/{id}`, `DELETE /receipt-media/{id}` | Xem và xóa tệp. |
| `GET /receipts/{id}/bao-prices` | Màn giá báo. Mỗi dòng có `stats` (đã bán, giá bán bình quân) và `bao_price_locked`. |
| `PUT /receipts/{id}/bao-prices` | `lines: [{line_id, bao_price}]`. Gửi dòng nào lưu dòng đó. |

- Hàng không về thì gửi `received_qty` bằng 0. Nhận nhiều hơn phiếu thì gửi đúng số đã đếm: `received_qty` của dòng và tồn chỉ tính tới số trên phiếu, phần dư nằm riêng ở `over_qty`.
- Phần nhận dư (23/12/2026): dòng trả `over_qty` (0 là không dư, `null` khi chưa nhận) và `over_state`: `pending` chờ thương lái, `receipted` đã lập phiếu riêng, `dismissed` thương lái bỏ qua, `null` khi không dư. Phiếu trả `over_lines_count`. Phần dư không đổi `status`: phiếu vẫn là `received`, hoặc `short` khi có dòng khác thiếu.
- Thương lái lập phiếu cho phần dư trên CRM thì sạp có thêm một phiếu đã ở trạng thái `received` (không qua `needs_receive`), mang ngày nhận của phiếu gốc, tồn tăng ngay, `app_state` là `needs_bao_price` vì sạp phải tự về giá. Ghi chú của phiếu là "Phần hàng nhận dư của phiếu ...".
- `default_sale_price` không bắt buộc: gửi thì thành giá bán mặc định của lô mới, không gửi thì giữ giá đầu mối nhập sẵn trên phiếu. Cả hai đều trống thì lô chưa có giá bán mặc định, lúc bán sạp nhập giá tay.
- Ghi chú của đầu mối: phiếu trả `note` (ghi chú cho cả phiếu) và mỗi dòng trả `lines[].note` (ghi chú riêng cho sản phẩm đó), đều nhập lúc tạo phiếu trên CRM, không có thì `null`. App hiện cả hai trên màn kiểm hàng và màn xem lại phiếu.
- Ghi chú của sạp cho cả phiếu: `note` ở ngoài cùng của `POST receive` (tối đa 500 ký tự), lưu vào `receive_note`, tách khỏi `note` của đầu mối. Danh sách và chi tiết phiếu trả `receive_note`, `null` khi không ghi; đầu mối nhận thay trên CRM cũng ghi vào trường này. Sạp ghi thì thông báo nhận hàng gửi đầu mối kèm ghi chú này.
- `lines[].note` gửi lên ở `POST receive` (tối đa 500 ký tự) là ghi chú của sạp cho dòng, dòng nào cũng gửi được: thiếu, dư hay đủ (app bản cũ chỉ gửi ở dòng thiếu hoặc dư). Lưu vào `stall_note` của dòng, tách khỏi `note` của đầu mối và không ghi đè lên nhau: chi tiết phiếu trả `lines[].stall_note`, CRM hiện cả hai ở cột Ghi chú, thông báo nhận hàng gửi đầu mối kèm các ghi chú này, dòng thiếu và dư đứng trước.
- Cập nhật xong tồn tăng ngay và sạp không sửa lại được. Có dòng thiếu thì phiếu ở trạng thái `short`, chờ đầu mối xác nhận.
- Hạn giá báo (`bao_price_due_at`) là hết ngày thứ hai sau ngày nhận.
- Giá báo nhập được khi phiếu đã nhận (`short` hoặc `received`). Phiếu chưa nhận hoặc đã hoàn tất: 409 `RECEIPT_BAO_PRICE_CLOSED` (`meta.status`).
- Khóa giá báo theo từng dòng: sạp nhập và sửa giá báo được cho tới khi đầu mối nhập giá vốn cho dòng đó. Dòng đã có cả giá vốn và giá báo thì `bao_price_locked` là `true`, sạp gửi lên trả 409 `BAO_PRICE_LOCKED` (`meta.line_id`) và chỉ đầu mối sửa được. Dòng đã có giá vốn mà chưa có giá báo thì sạp vẫn nhập được lần đầu.
- Phiếu nháp (đầu mối chưa gửi) với sạp coi như chưa có: không nằm trong danh sách, mọi lệnh trên phiếu trả 404 `RECEIPT_NOT_FOUND`.
- `revision` tăng mỗi lần đầu mối sửa phiếu. Gửi `revision` của phiếu app đang hiện; đầu mối đã sửa sau đó thì 409 `RECEIPT_CHANGED` (`meta.revision` là số mới): tải lại phiếu, xem các dòng đã đổi rồi gửi lại. Không gửi `revision` thì máy chủ không kiểm.
- Phiếu đầu mối đã hủy: xem phiếu, màn giá báo và tải tệp trả 410 `RECEIPT_CANCELLED`; `POST receive` trả 409 cùng mã.
- Phiếu đã hoàn tất hoặc đã hủy thì không thêm, không xóa ảnh và video: 409 `RECEIPT_CLOSED`.
- `RECEIPT_LINE_NOT_FOUND`: `POST receive` gửi dòng không thuộc phiếu (422), `PUT bao-prices` gửi dòng không thuộc phiếu hoặc dòng hàng không về (422, `meta.line_id`), tải tệp lên dòng không thuộc phiếu (404).

Mã lỗi: `RECEIPT_NOT_FOUND`, `RECEIPT_NOT_WAITING`, `RECEIPT_CHANGED`, `RECEIPT_CANCELLED`, `RECEIPT_CLOSED`, `RECEIPT_LINE_NOT_FOUND`, `RECEIPT_LINES_INCOMPLETE`, `RECEIPT_BAO_PRICE_CLOSED`, `BAO_PRICE_LOCKED`, `MEDIA_TOO_LARGE`, `MEDIA_VIDEO_LIMIT`, `MEDIA_IMAGE_LIMIT`, `MEDIA_NOT_FOUND`.

## Tồn kho (D01, D02)

| Lệnh | Việc |
|---|---|
| `GET /stock` | `summary` (số lô còn hàng, số sản phẩm, lô tồn quá 2 ngày, lô chưa có giá bán) và sản phẩm kèm các lô. `summary.aging_lots` chỉ liệt kê tối đa 5 lô cũ nhất để hiện ở hộp cảnh báo; đủ số ở `aging_lots_count`, đủ danh sách là các lô có `is_aging` trong `data`. Mỗi lô có `supplier_name` (22/12/2026): tên nhà cung cấp hàng của lô, hiện dưới ngày nhận; lô không có nhà cung cấp thì `null`. |
| `GET /lots/{id}` | Thực nhận, đã bán, còn lại, hao hụt, giá báo, giá bán bình quân, lợi nhuận trên lô, và `adjustments` (lịch sử điều chỉnh tồn). |
| `PUT /lots/{id}/default-price` | `default_sale_price`, `packaging_id?`. Chỉ khi lô còn hàng. Có `packaging_id` thì đổi giá của quy cách riêng của lô (xem Phân lại hàng), bỏ trống thì đổi giá của quy cách nhập. Trả `below_bao_price` để app cảnh báo bán lỗ, so với giá báo quy theo quy cách đó. |
| `POST /lots/{id}/repack` | Phân lại hàng (D03, 25/12/2026): `spoiled_qty?`, `note?`, `packaging?` (`unit_name`, `base_qty`, `sale_price`), `whole?` (mặc định `true`). Trả 201, `data` là chi tiết lô như `GET /lots/{id}`. |

Điều chỉnh tồn của đầu mối trên lô:

- Mọi lô có `adjusted_qty`: tổng các lần điều chỉnh số thực nhận theo đơn vị gốc, âm là giảm, 0 là chưa điều chỉnh.
- Từ 24/12/2026 mỗi lần điều chỉnh có `mode`: `supplier` (sửa số thực nhận, tính lại tiền nhà cung cấp) hoặc `stock` (chỉ đổi tồn). Lần `stock` không nằm trong `adjusted_qty` và số thực nhận; chi tiết lô có tổng riêng ở `stock_only_units`. App chưa dùng hai trường này: lịch sử điều chỉnh vẫn hiện đủ cả hai loại.
- Chi tiết lô có thêm `net_received_qty` và `net_received_units` (thực nhận sau điều chỉnh), `adjusted_units`, và `adjustments` xếp mới nhất trước. Mỗi lần có `created_at`, `before_qty`, `delta_qty`, `after_qty` (đơn vị gốc), `before_units`, `delta_units`, `after_units` (theo quy cách nhập), `note` và `user` (người điều chỉnh).
- `shrink_qty` = thực nhận sau điều chỉnh + các lần chỉ đổi tồn − đã bán − còn lại. Phần đầu mối điều chỉnh không tính là hao hụt.

Phân lại hàng (25/12/2026): lô để vài ngày có hàng hư, sạp bỏ phần hư rồi đóng phần còn lại sang quy cách khác cho riêng lô đó.

- `spoiled_qty` theo đơn vị gốc (kg), lớn hơn 0 thì phải có `note`. Trừ tồn ngay, ghi một dòng `shrinkage` ở lịch sử lô, tính vào hao hụt của ca đang mở và trừ giá báo của phần hư khỏi lợi nhuận sạp.
- `packaging` là quy cách mới, chỉ có ở lô này: không thêm vào sản phẩm, lô khác và phiếu nhập sau không thấy. `whole: true` là phân hết, lô bày bán theo quy cách mới; `false` là lô bán cả hai. Trùng tên và hệ số với quy cách riêng đã có thì đổi giá; trùng quy cách nhập thì lô bán lại theo quy cách nhập với giá mới. Phải có `spoiled_qty` lớn hơn 0 hoặc `packaging`.
- Quy cách nhập, số nhận, giá báo của lô và tiền nhà cung cấp giữ nguyên. Không có lệnh hoàn tác.
- Mọi lô có `sale_packaging`: quy cách đang bày bán (`id`, `label`, `unit_name`, `base_qty`, `sale_price`, `remaining_units`), `null` là vẫn bán theo `packaging`. `remaining_units` và `default_sale_price` của lô vẫn theo quy cách nhập để app cũ chạy được. Riêng các số gộp theo sản phẩm (`remaining_units`, `unit_name`, `default_sale_price`, `price_unit_name`) theo quy cách đang bày bán.
- Chi tiết lô có thêm `can_repack`, `own_packagings` (mọi quy cách riêng của lô) và `repacks` (lịch sử, mới nhất trước).
- `sale_options` của `GET /sell/products/{id}` có thêm quy cách riêng của lô kèm giá riêng, và `is_default`: cách bán chọn sẵn.
- Mã lỗi: `LOT_NOT_FOUND` (404), `LOT_EMPTY`, `LOT_INSUFFICIENT` (409), `REPACK_EMPTY`, `PACKAGING_TOO_BIG`, `PACKAGING_INVALID`, `SHRINK_NOTE_REQUIRED` (422). Thương lái phân lại thay trên CRM thì sạp nhận thông báo `lot.repacked`.

## Khách sỉ và công nợ (E01 đến E05, A04)

| Lệnh | Việc |
|---|---|
| `GET /customers?filter=owing\|all&q=` | Khách đang hoạt động của sạp và `summary` (số khách đang nợ, tổng nợ). `q` tìm theo tên không dấu hoặc số điện thoại. Mỗi khách có thêm `last_debt_sale` và `last_collection`. Thêm `include_inactive=1` thì lấy cả khách đã ngừng (`is_active: false`), xếp sau khách đang hoạt động; app gửi ở tab "Tất cả" của màn Khách sỉ, không gửi ở màn Chọn khách lúc bán. `summary.all_count` vẫn chỉ đếm khách đang hoạt động. |
| `POST /customers` | `name`, `phone?`, `note?`, `opening_debt?` (17/12/2026). `opening_debt` là nợ ban đầu: số khách đã nợ trước khi dùng CRM, số nguyên 0 đến 999.999.999.999, bỏ trống hoặc `null` là 0. Khách mới có nợ bằng nợ ban đầu; số lớn hơn 0 thành dòng sổ `opening` ("Nợ ban đầu") không thuộc ca nào, nên không tính vào nợ phát sinh hay số thu của ca. Khách trả về có thêm `opening_debt`. |
| `GET /customers/{id}` | Sổ nợ: số dư, số liệu trong ca đang mở, các dòng sổ mới nhất trước. |
| `PATCH /customers/{id}` | Chỉ ô nào gửi lên mới được ghi: `name`, `phone`, `note`, `is_active`, `opening_debt`. Nợ ban đầu chỉ sửa được khi khách chưa có dòng sổ nào khác (đơn ghi nợ, lần thu, trả hàng); có rồi thì đổi số là 409 `CUSTOMER_HAS_TRANSACTIONS` (`meta.opening_debt`), gửi lại đúng số cũ vẫn được. App không gửi ô này khi sửa khách. Ngừng khách bằng `is_active: false`, mở lại bằng `true`. Còn nợ thì không ngừng được: 409 `CUSTOMER_HAS_DEBT` (`meta.debt_balance`). Khách đã ngừng không chọn được khi bán (`CUSTOMER_INACTIVE`), sổ nợ và đơn cũ vẫn xem được. |
| `POST /customers/{id}/image` | Đặt hoặc thay ảnh khách (15/12/2026): multipart, ô `image` (JPG, PNG, WebP, tối đa 5 MB). Máy chủ thu nhỏ còn cạnh dài 800 điểm ảnh rồi lưu WebP, xóa ảnh cũ. Trả `data` là khách như `GET /customers`. Giới hạn tần suất như tải ảnh phiếu nhập. |
| `DELETE /customers/{id}/image` | Bỏ ảnh khách, trả `data` là khách. |
| `GET /customers/{id}/image` | Tệp ảnh khách, tải kèm token. Chưa có ảnh: 404 `CUSTOMER_IMAGE_NOT_FOUND`. |
| `POST /customers/{id}/collections` | Thu nợ: `amount`, `note?`, `payment_method?` (`cash` mặc định, `transfer`), `offline_at?` (như ở `POST /sales`). Không thu quá nợ hiện tại. Lần thu trả về có `offline_at`. |
| `PUT /collections/{id}` | Sửa số tiền lần thu khi ca của nó còn mở; gửi `payment_method` thì đổi cả hình thức, không gửi thì giữ. `note` cũng vậy: không gửi thì giữ, gửi để trống thì bỏ ghi chú (23/12/2026). |
| `POST /collections/{id}/reverse` | Đảo thu nợ: `reason` bắt buộc. Bút toán đảo ghi vào ca đang mở. |

Hai cột "Đơn ghi nợ gần nhất" và "Lần thu gần nhất" của bảng khách (chỉ có trong `GET /customers`, khách chưa có thì `null`):

- `last_debt_sale`: `{id, code, created_at, debt_amount}`, đơn mới nhất của khách còn phần ghi nợ. `debt_amount` là phần ghi nợ của đơn đó, không phải tổng đơn.
- `last_collection`: `{id, created_at, amount}`, lần thu nợ mới nhất chưa bị đảo, kể cả phần tiền dư lúc thanh toán đơn.

Mỗi khách có `image_url` (15/12/2026): đường dẫn `GET /customers/{id}/image?v=...`, `v` đổi theo từng lần tải ảnh nên app giữ ảnh trong bộ nhớ đệm được; khách chưa có ảnh thì `null`. Khách trong bản chụp mất mạng (`GET /offline/snapshot`) cũng có trường này.

`last_collected_at` là giờ của lần thu nợ còn hiệu lực gần nhất: đảo lần thu đó thì lùi về lần thu trước, không còn lần nào thì `null`.

Mỗi dòng sổ có `type`: `opening`, `sale` (Đơn ghi nợ), `collection` (Thu nợ), `collection_reversal` (Đảo thu nợ), `sale_return` (Trả hàng trừ nợ), `adjustment` (Điều chỉnh nợ, 23/12/2026). Dòng thu nợ kèm `collection.can_edit` và `collection.can_reverse` để app hiện nút Sửa hoặc Đảo.

Thương lái ghi vào sổ nợ trên CRM (23/12/2026), app chỉ hiện:

- `adjustment`: thương lái tăng (`amount` dương) hoặc giảm nợ (âm), lý do ở `note`, người ghi ở `user`. Không phải tiền thu, không thuộc ca nào.
- `collection` có `by_wholesaler: true`: thương lái thu và giữ tiền. `shift_id` là `null`, không tính vào số thu của ca và tiền phải nộp; `can_edit`, `can_reverse` luôn `false`. Gọi `PUT /collections/{id}` hoặc `/reverse` cho lần thu này: 409 `COLLECTION_BY_WHOLESALER`. Mã dạng `TL-<mã vựa>-<ngày thu ddmmyy>-<số thứ tự 3 chữ số>`.
- Thông báo cho người của vựa: `debt.collected`, `debt.adjusted`, `debt.collection_reversed` (thương lái đảo một lần thu), kèm `customer_id`.

Mỗi lần thu nợ có `code` (16/12/2026), đánh số theo ca như mã đơn: `TN-<mã vựa>-<ngày của ca ddmmyy>-<số thứ tự 3 chữ số>`, ví dụ `TN-A1-111226-001`. Phần tiền dư lúc thanh toán đơn cũng là một lần thu nên cũng có mã. Lần thu ghi trước ngày này được đánh mã theo thứ tự ghi trong từng ca.

### Ảnh chứng minh thanh toán (24/12/2026)

Sau khi bán hoặc thu nợ thành công, vựa thêm ảnh màn hình chuyển khoản, biên nhận... để đối chiếu về sau. Ảnh không đổi tiền, nợ hay ca.

| Lệnh | Việc |
|---|---|
| `POST /sales/{id}/proofs` | Thêm một ảnh cho đơn: multipart, ô `image` (JPG, PNG, WebP, tối đa 10 MB). Trả 201, `data` là ảnh. Nên gửi kèm `Idempotency-Key`. |
| `POST /collections/{id}/proofs` | Như trên cho một lần thu nợ. |
| `GET /payment-proofs/{id}` | Tệp ảnh, tải kèm token. |
| `DELETE /payment-proofs/{id}` | Xóa ảnh chọn nhầm. Chỉ khi ca đã thêm ảnh còn mở. |

- Mỗi ảnh: `{id, url, width, height, created_at, uploaded_by, can_delete}`. Chi tiết đơn, lần thu trả về và lần thu trong sổ nợ có `proofs` (cũ trước); danh sách `GET /sales` chỉ có `proofs_count`.
- Mỗi đơn, mỗi lần thu tối đa 5 ảnh. Máy chủ thu nhỏ còn cạnh dài 1600 điểm ảnh rồi lưu WebP, giữ mãi: thời gian lưu ảnh ở trang Cài đặt của CRM chỉ áp dụng cho ảnh, video nhận hàng.
- Thêm được cả khi ca của đơn hoặc lần thu đã chốt. Ảnh thuộc ca đang mở lúc thêm; ca đó chốt rồi thì ảnh không xóa được nữa.
- Không thêm được cho lần thu đã đảo (`COLLECTION_REVERSED`), lần thu của thương lái (`COLLECTION_BY_WHOLESALER`), phần tiền dư của đơn (`COLLECTION_FROM_SALE`, thêm ở đơn đó).
- Giới hạn tần suất như tải ảnh phiếu nhập.

Mã lỗi: `PROOF_LIMIT` (`meta.max_images`), `PROOF_LOCKED`, `PROOF_NOT_FOUND`.

### Chuyển khoản bằng mã QR và webhook SePay

Khách trả bằng chuyển khoản (bán hàng, thu nợ) thì app **lưu trước**, rồi mới hiện mã QR, để nội dung chuyển khoản là mã thật của chứng từ:

1. Người bán chọn Chuyển khoản, bấm Lưu đơn (hoặc Lưu lần thu). Form chỉ nhắc mã QR hiện sau khi lưu.
2. Lưu xong, app hiện mã QR VietQR do SePay dựng: `https://vietqr.app/img?acc=<account_no>&bank=<bin>&amount=<số tiền>&des=<mã đơn hoặc mã thu nợ>&template=qronly` (ảnh nhỏ trong màn; bấm phóng to thì dùng `template=compact`, có thêm biểu tượng VietQR, Napas và ngân hàng). Số tiền là `cash_given` của đơn, `amount` của lần thu.
3. Khách quét, chuyển. SePay gọi webhook `POST /api/webhooks/sepay` của máy chủ (ngoài `/api/v1`, xem dưới). Máy chủ tìm mã `DB-...` hoặc `TN-...` trong nội dung, ghi giao dịch vào bảng `bank_transfers` và gửi thông báo cho người của vựa (`transfer.received` khi đủ, `transfer.mismatch` khi thiếu hoặc dư, kèm `sale_id`, hoặc `collection_id` và `customer_id`).
4. Trong lúc hiện mã QR, app hỏi trạng thái mỗi 3 giây (sau khoảng 20 phút thì 30 giây một lần) cho tới khi đủ tiền, rồi đổi sang màn "Đã nhận chuyển khoản".

Vựa chưa có `stall.bank` thì app không hiện mã QR. Đơn lưu lúc mất mạng chưa có mã nên chưa có mã QR; có mạng rồi thì mở chi tiết đơn, bấm "Hiện mã QR". Sổ tiền (đã trả, ghi nợ) của đơn và lần thu vẫn theo số người bán ghi lúc lưu; trạng thái tiền về chỉ để đối chiếu, không tự sửa sổ.

| Lệnh | Việc |
|---|---|
| `GET /sales/{id}/transfer` | Tiền chuyển khoản về của đơn: `data` là `{code, status, expected_amount, received_amount, remaining_amount, received_at, gateway, transfers_count}`, hoặc `null` khi đơn không trả bằng chuyển khoản (tiền mặt, ghi nợ hết) và chưa có giao dịch nào khớp. `status`: `waiting` (chưa thấy tiền), `partial` (thiếu), `received` (đủ), `over` (dư). `expected_amount` là `cash_given`. Đơn của vựa khác: 404 `SALE_NOT_FOUND`. |
| `GET /collections/{id}/transfer` | Như trên cho một lần thu nợ; `expected_amount` là `amount`. Lần thu sinh từ tiền dư lúc thanh toán đơn thì `null` (tiền đó nằm trong đơn). Lần thu của vựa khác: 404 `COLLECTION_NOT_FOUND`. |

`GET /sales/{id}` (và đơn trả về sau khi lưu, sửa) có thêm `transfer` cùng dạng `data` ở trên.

**Webhook SePay** (`POST /api/webhooks/sepay`, không cần token của app): CRM, mục Hệ thống, trang Chuyển khoản tạo khóa bí mật và hiện địa chỉ webhook. Trên SePay (Tích hợp webhook) chọn sự kiện tiền vào, kiểu JSON, xác thực bằng HMAC-SHA256 (khuyên dùng: SePay gửi `X-SePay-Signature: sha256=<hex>` ký trên `<X-SePay-Timestamp>.<thân yêu cầu>`, lệch quá 5 phút thì bỏ) hoặc API Key (`Authorization: Apikey <khóa>`), rồi dán khóa đó. Bật "Tự động gửi lại khi server trả lỗi" (máy chủ trả 503 lúc đang cập nhật, 429 khi quá giới hạn; không bật thì SePay bỏ giao dịch đó) và để tắt "Chỉ gửi khi có mã thanh toán", "Lọc theo mã thanh toán" (mã QR mang nội dung `DBA1081226001`, vietqr.app bỏ dấu gạch, SePay không coi đó là mã thanh toán). Webhook có giới hạn tần suất riêng: 600 lệnh một phút cho mỗi địa chỉ mạng, không tính chung với 60 lệnh một phút của API chưa đăng nhập. Sai khóa hoặc chưa bật: 401. Đúng khóa thì luôn trả 200 `{"success": true}` để SePay không gửi lại, kể cả khi không khớp mã nào (giao dịch vẫn ghi, trang Chuyển khoản liệt kê ở thẻ "Chưa khớp mã"); SePay gửi lại cùng `id` thì máy chủ bỏ qua. Nút gửi thử và chế độ thử của SePay (`id` bằng 0, hoặc User-Agent bắt đầu bằng `SePay-Testmode`) cũng trả 200 và hiện ở CRM với nhãn "Giao dịch thử", nhưng không gắn vào đơn hay lần thu nợ dù nội dung có mã. Ngân hàng hay bỏ dấu gạch hoặc chèn chữ vào nội dung (`MBVCB.123.DBA1081226001.CT tu ...`), máy chủ vẫn nhận ra mã.

Mã lỗi: `COLLECTION_EXCEEDS_DEBT`, `COLLECTION_SHIFT_CLOSED`, `COLLECTION_REVERSED`, `COLLECTION_FROM_SALE`, `CUSTOMER_PHONE_TAKEN`, `CUSTOMER_HAS_DEBT`, `CUSTOMER_IMAGE_NOT_FOUND`.

## Bán và thu nợ khi mất mạng

App vẫn bán, thu nợ, thêm khách, nhận hàng và ghi khách trả hàng (đơn không ghi nợ) khi mất mạng: ghi giao dịch
xuống máy rồi gửi khi có mạng. Máy chủ chỉ thêm một lệnh đọc và vài trường tùy chọn, mọi kiểm tra vẫn chạy lúc nhận
như khi có mạng.

| Lệnh | Việc |
|---|---|
| `GET /offline/snapshot` | Bản chụp để bán khi mất mạng: `server_time`, `stall_id`, `products`, `customers`, `receipts`. Mỗi sản phẩm như một dòng `GET /sell/products`, thêm `packagings` (quy cách đang dùng: `id`, `label`, `unit_name`, `base_qty`) và `lots` đúng như `lots` của `GET /sell/products/{id}`. `customers` là khách đang hoạt động như `GET /customers?filter=all` (không phân trang), nợ nhiều trước. `receipts` là các phiếu chờ nhận của sạp như `GET /receipts/{id}`; mỗi dòng thêm `product` (`id`, `name`, `base_unit`, `image_url`, `packagings`) và `lot_preview`: lô sẽ sinh ra khi nhận đủ số trên phiếu với giá bán đầu mối nhập sẵn (không có thì `null`), cùng dạng một lô của `products.*.lots`, `id` là số âm của mã dòng. |

Cách app dùng:

- Tải bản chụp mỗi khi danh mục Bán hàng tải được (màn đầu tiên sau đăng nhập; cách nhau ít nhất 2 phút) và ngay sau khi gửi xong giao dịch chờ. Giữ bản chụp trên máy theo sạp.
- Mất mạng: danh mục, hộp chọn lô, danh sách khách và nợ lấy từ bản chụp, trừ các giao dịch trên máy chưa có trong bản chụp (tồn từng lô, nợ từng khách). Màn Thanh toán tính trên máy theo cùng quy tắc với `POST /sales/quote`.
- Mỗi đơn, lần thu tạo một mã `Idempotency-Key` lúc bấm lưu và giữ nguyên nội dung tới khi gửi xong. Gửi lại bao nhiêu lần máy chủ cũng chỉ ghi một lần (mục "Gửi lại khi mất phản hồi"). Lỗi `IDEMPOTENCY_KEY_REUSED` lúc gửi bù nghĩa là máy chủ đã nhận mã đó.
- `offline_at`: giờ máy lúc bấm lưu, ISO 8601 có múi giờ (thiếu múi giờ thì hiểu là giờ Việt Nam), chỉ gửi khi app đang biết là mất mạng. Giờ tương lai (đồng hồ máy chạy nhanh) thì máy chủ lấy giờ của nó. Trường này chỉ để ghi nhận: đơn, lần thu vẫn mang giờ và vào ca đang mở lúc máy chủ nhận. Đơn (`GET /sales`, `GET /sales/{id}`), lần thu và dòng sổ nợ (`sale.offline_at`, `collection.offline_at` trong `ledger` của `GET /customers/{id}`) trả lại giờ này để app và CRM ghi "bán lúc mất mạng", "thu lúc mất mạng".
- Gửi bù theo thứ tự lưu, từng cái một. Mất mạng, lỗi 5xx, `REQUEST_IN_PROGRESS`: dừng và thử lại sau. Lỗi nghiệp vụ (`LOT_INSUFFICIENT`, `CHANGE_AMOUNT_DIFFERS`, `COLLECTION_EXCEEDS_DEBT`, khách đã ngừng...): giữ trên máy cho người bán xem lại, gửi tiếp giao dịch sau. 401: dừng tới khi đúng người đó đăng nhập lại.
- Ca đã chốt trước khi gửi bù thì giao dịch vào ca mở kế tiếp. App không cho chốt ca khi máy còn giao dịch chưa gửi.
- Nhận hàng lúc mất mạng: app gửi bù `POST /receipts/{id}/receive` y như lúc có mạng, kèm `revision` của phiếu lúc kiểm (theo bản chụp). Đầu mối sửa phiếu trong lúc đó thì `RECEIPT_CHANGED`, đã nhận ở nơi khác thì `RECEIPT_NOT_WAITING`, đã hủy thì `RECEIPT_CANCELLED`. Trên máy, lô của dòng có hàng về mang mã tạm (số âm của mã dòng) và bán được ngay; đơn bán lô đó gửi sau lần nhận, với `lot_id` thật lấy từ `data.lines[].lot_id` của kết quả nhận hàng. Lô và phiếu mang giờ máy chủ nhận.
- Khách trả hàng lúc mất mạng: chỉ với đơn có `debt_amount` là 0 (khách lẻ, hoặc khách sỉ đã trả đủ), khi đó máy chủ không trừ nợ mà trả lại đủ bằng tiền mặt. App gửi kèm `expected_refund`: tiền mặt sạp đã trả lại khách. Máy chủ tính ra số khác thì không lưu, trả 409 `REFUND_AMOUNT_DIFFERS` với `meta.cash_refund_amount`, `meta.debt_offset_amount` (số đúng) và `meta.expected_refund`.
- Đếm hàng trước khi chốt ca: app dựng bảng đếm từ bản chụp và lưu số đếm trên máy; chốt ca vẫn cần mạng và dùng `GET /shifts/current/count-sheet` như thường.

## Ca và chốt ca (F01 đến F03)

| Lệnh | Việc |
|---|---|
| `GET /shifts/current` | Ca đang mở và `stats`: số đơn, doanh thu, tiền đã thu, thu nợ, ghi nợ mới, lợi nhuận. |
| `GET /shifts` | Các ca đã chốt, mới nhất trước. |
| `GET /shifts/current/count-sheet` | Bảng đếm: mọi lô còn hàng kèm `book_qty` (số trên sổ, đơn vị gốc). |
| `PUT /shifts/current/expense-draft` | Lưu nháp khoản chi của ca đang mở (thêm ngày 14/12/2026): `expenses: [{kind, name?, amount, note?}]` như lệnh chốt, gửi đủ các khoản đang nhập, lần sau thay cả bản nháp. `note?` là ghi chú chốt ca đang nhập (thêm ngày 23/12/2026), không gửi thì giữ ghi chú đã lưu. Trả `data` dạng `expense_draft`. |
| `POST /shifts/current/close` | `lines: [{lot_id, book_qty, counted_qty, note?}]`, `expenses?: [{kind, name?, amount, note?}]`, `shift_id?` (ca app đang đếm, thêm ngày 15/12/2026), `note?` (ghi chú của sạp cho cả ca, tối đa 500 ký tự, thêm ngày 23/12/2026). Trả `closed` và `current` (ca mới). |

Loại ca và giờ ca (thêm ngày 15/12/2026). Vựa bán 1 ca hoặc 2 ca mỗi ngày, thương lái đặt trên máy chủ theo từng vựa. Tên ca luôn gồm loại ca, không chỉ ngày: vựa 2 ca có hai ca cùng `work_date`. App ghép tên từ `work_date` và `slot` ở một chỗ (`app_sap/lib/data/shift_name.dart`), cùng chữ với `label`.

| Trường | Ý nghĩa |
|---|---|
| `label` | "Ca ngày 15/12", "Ca sáng 15/12", "Ca tối 15/12". Trong đơn, lần thu và `GET /periods` thì ca cả ngày ghi gọn "Ca 15/12". |
| `slot` | `full` (cả ngày, vựa 1 ca), `morning`, `night`. Máy chủ cũ không trả thì hiểu là `full`. Ca tối mang ngày nó bắt đầu. |
| `starts_at`, `ends_at` | Giờ bắt đầu, kết thúc theo lịch (mặc định 06:00, 18:00). `null` với ca `full`. Chỉ để hiển thị: đơn luôn vào ca đang mở. |
| `due_at` | Từ lúc này thì chốt được: `full` là 00:00 hôm sau, ca sáng và ca tối là 30 phút trước `ends_at` (thương lái chỉnh được). |

Mỗi ca trả thêm phần đầu mối xác nhận (thêm ngày 09/12/2026). Sạp không gửi gì: sau khi chốt, sạp nộp tiền đã thu của ca về đầu mối, đầu mối nhận tiền rồi xác nhận trên CRM.

| Trường | Ý nghĩa |
|---|---|
| `confirm_status` | `null` khi ca còn mở, `pending` khi đã chốt và chờ đầu mối xác nhận, `confirmed` khi đã xác nhận. |
| `due_amount` | Tiền phải nộp về đầu mối (tiền báo cáo): tiền đã thu của ca (tiền bán cộng thu nợ, trừ tiền trả lại khách) trừ `expenses_total`, chụp lúc chốt. Âm khi sạp chi nhiều hơn tiền thu. `null` khi ca còn mở. |
| `expenses_total` | Tổng các khoản sạp chi trong ca, ghi lúc chốt. Ca đang mở là 0. |
| `expenses` | Các khoản chi `[{id, kind, name, amount, note}]` theo thứ tự sạp nhập. Có ở `GET /shifts` và `closed` của lệnh chốt ca; chỗ khác là `null`. |
| `close_note` | Ghi chú của sạp cho cả ca, gửi lúc chốt (thêm ngày 23/12/2026). `null` khi sạp không ghi hoặc ca còn mở. Đầu mối thấy ở CRM và trong thông báo `shift.closed`. |
| `received_amount`, `confirm_diff` | Tiền đầu mối thực nhận và phần chênh so với `due_amount` (âm là thiếu). `null` khi chưa xác nhận. |
| `confirm_note`, `confirmed_at` | Ghi chú của đầu mối (bắt buộc khi có chênh lệch) và thời điểm xác nhận. |

`stats` của `GET /shifts/current/count-sheet` có `collected` là số tiền sẽ phải nộp nếu chốt ngay lúc đó, tách thành `sales_paid` (tiền bán hàng trong ca), `debt_collected` (tiền thu nợ cũ) và `cash_refunded` (tiền mặt trả lại khách, đã trừ trong `collected`). Cùng số `collected` đó tách theo hình thức: `transfer_collected` (đơn trả bằng chuyển khoản cộng lần thu nợ chuyển khoản, trừ lần thu chuyển khoản bị đảo trong ca) và `cash_collected` (phần còn lại, đã trừ tiền trả lại khách). Khi đầu mối xác nhận, sạp nhận thông báo loại `shift.confirmed`; `data.diff` là tiền thực nhận trừ tiền phải nộp (âm là thiếu, 0 là khớp).

`GET /shifts/current/count-sheet` có thêm `unpriced_sales` (thêm ngày 30/12/2026): các đơn của ca còn dòng 0đ chưa chốt giá, cũ trước, dạng `[{id, code, created_at, customer_label, lines: [{id, product_name, unit_name, quantity}]}]`. Còn đơn nào thì `POST /shifts/current/close` trả 409 `SALES_UNPRICED`, `meta.sales` cùng dạng này, vì ca đã chốt thì không sửa đơn được nữa.

`GET /shifts/current/count-sheet` có thêm `next_shift` (thêm ngày 15/12/2026): `{work_date, slot, label}` của ca sẽ tự mở nếu chốt lúc này, để app ghi ở hộp xác nhận chốt ca. Ca mở thật là `current` trong kết quả chốt.

`GET /shifts/current/count-sheet` có thêm `expense_draft` (thêm ngày 14/12/2026): khoản chi đã lưu nháp của ca, `null` khi chưa lưu lần nào; dạng `{expenses: [{kind, name, amount, note}], total, note, saved_at, saved_by}` (`note` là ghi chú chốt ca lưu cùng nháp, `saved_by` là tên người lưu gần nhất). Nháp chưa phải khoản chi của ca: không vào `expenses_total` hay tiền phải nộp; báo cáo của sạp chỉ hiện tạm ở `spent` của ca đang mở. Nháp không bắt đủ: khoản cố định để 0 thì bỏ, khoản khác chỉ bỏ khi trống cả tên, số tiền và ghi chú. Lúc chốt, app vẫn gửi đủ `expenses` và `note` trong lệnh chốt (gửi `note` rỗng là bỏ ghi chú; không gửi `note`, như app bản cũ, thì giữ ghi chú đã lưu nháp); chốt xong máy chủ bỏ nháp.

- Mỗi ca chốt một lần, từ `due_at`. Ca cả ngày của ngày D chốt được từ ngày D+1. Chốt sớm hơn thì 409 `SHIFT_NOT_DUE` (`meta.work_date`, `meta.due_at`).
- Có gửi `shift_id` mà ca đó không còn là ca đang mở (máy khác vừa chốt) thì 409 `SHIFT_ALREADY_CLOSED` (`meta.current_shift_id`). App nên luôn gửi: ca vừa mở có khi đã tới hạn chốt, thiếu `shift_id` thì máy thứ hai chốt nhầm ca đó.
- Mã đơn và mã thu nợ đếm theo ngày: ca tối đếm tiếp số của ca sáng cùng ngày. `next_order_no` và `seq` vẫn đếm riêng từng ca.
- Gửi đủ mọi lô trong bảng đếm. `book_qty` là số trên sổ app đã thấy lúc đếm.
- Số trên sổ đã đổi (có đơn hoặc phiếu mới trong lúc đếm) hay thiếu lô: 409 `STOCK_CHANGED`. Mỗi mục của `meta.lots` có `lot_id`, `product_name`, `book_qty` (số trên sổ lúc này) và `seen_book_qty` (số app đã gửi, `null` nếu app thiếu lô đó). Máy chủ kiểm `STOCK_CHANGED` trên mọi lô trước, rồi mới kiểm số đếm.
- `counted_qty` từ 0 tới `book_qty`. Phần chênh ghi là hao hụt. Lớn hơn sổ thì 422 `COUNT_OUT_OF_RANGE` (`meta.lot_id`, `meta.book_qty`). Lô có hao hụt phải có `note`, thiếu thì 422 `SHRINK_NOTE_REQUIRED` (`meta.lot_id`).
- Chốt xong ca kế tiếp tự mở. Đơn và lần thu nợ của ca đã chốt không sửa được nữa.

Khoản chi của ca (thêm ngày 10/12/2026), gửi trong `expenses` lúc chốt:

- `kind`: `loading` (Bốc xếp), `freight` (Cước xe), `wage` (Lương) là ba khoản cố định, máy chủ tự đặt tên; `other` là khoản khác, phải có `name` (tối đa 100 ký tự).
- `amount`: số tiền đồng, số nguyên từ 0. Khoản cố định bằng 0 thì bỏ qua, không ghi. Khoản khác bằng 0 thì 422 `EXPENSE_AMOUNT_REQUIRED` (`meta.index` là vị trí trong `expenses`).
- `note` tùy chọn, tối đa 500 ký tự. Không gửi `expenses` là ca không có khoản chi nào.
- Tiền báo cáo hiện ở app là tiền đã thu (`collected` của bảng đếm) trừ tổng chi đang nhập; sau khi chốt chính là `due_amount`.

Số liệu của ca (`shift` trong mọi kết quả):

- Ca đang mở có `orders_count`, `revenue`, `collected` tính tới lúc xem. Ca vừa mở sau khi chốt có `orders_count` bằng 0.
- Ca đã chốt có thêm `shrink_by_unit`: hao hụt của ca (đếm thiếu lúc chốt cộng hàng hư khi phân lại hàng) theo đơn vị gốc, ví dụ `[{"unit": "bó", "qty": 2}, {"unit": "kg", "qty": 4}]`. App hiện số hao hụt từ trường này. `shrink_qty` cộng chung mọi đơn vị nên chỉ dùng để biết ca có hao hụt hay không. Ca đang mở có `shrink_by_unit` là `null`.

Mã lỗi: `SHIFT_NOT_DUE`, `SHIFT_ALREADY_CLOSED`, `STOCK_CHANGED`, `LOT_NOT_FOUND`, `COUNT_OUT_OF_RANGE`, `SHRINK_NOTE_REQUIRED`, `EXPENSE_NAME_REQUIRED`, `EXPENSE_AMOUNT_REQUIRED`, `EXPENSE_INVALID`.

## Báo cáo và thông báo (G01, G02)

| Lệnh | Việc |
|---|---|
| `GET /periods?limit=3` | Lựa chọn của hộp "Chọn thời gian": ca đang mở và các ca gần nhất, các khoảng đặt sẵn. App gửi `limit=6` khi ca đang mở là ca sáng hoặc ca tối. |
| `GET /reports/summary` | `summary`, `revenue_by_shift` (cột theo ca), `profit_by_lot` (mọi lô có bán trong khoảng, lợi nhuận cao nhất trước), `by_product`, `by_customer`, `product_options`. Lọc được theo sản phẩm và khách. |
| `GET /notifications?unread=1\|read=1` | Hộp thư của tài khoản, mới nhất trước, kèm `unread_count` và `read_count`. `unread=1` chỉ lấy thông báo chưa xem, `read=1` chỉ lấy thông báo đã xem (hai thẻ Chưa xem, Đã xem của màn Thông báo); không gửi thì lấy hết. |
| `GET /notifications/{id}` | Tải nội dung một thông báo khi bấm vào thông báo đẩy (`data.notification_id`). |
| `POST /notifications/{id}/read`, `POST /notifications/read-all` | Đánh dấu đã đọc. |

### Khoảng thời gian (dùng chung cho `GET /sales` và `GET /reports/summary`)

- `shift_id`: một ca của sạp, đang mở hoặc đã chốt. Ca của sạp khác: 404 `SHIFT_NOT_FOUND`.
- `from`, `to` (`YYYY-MM-DD`): các ca có ngày làm việc trong khoảng, tính cả hai đầu. Phải gửi cả hai, `from` ≤ `to`, tối đa 366 ngày; sai thì 422 lỗi nhập liệu.
- `range`: `shift` (ca đang mở) | `7d` (hôm nay và 6 ngày trước) | `30d` (hôm nay và 29 ngày trước). `7d`, `30d` luôn có ca đang mở; ca đang mở mang ngày cũ hơn đầu khoảng thì `from` lùi về ngày của ca đó.
- Ưu tiên `shift_id`, rồi `from` và `to`, rồi `range`. Không gửi gì là `range=shift`.
- Kết quả có `period`: `{kind, shift_id, range, from, to, shifts_count}`. `kind` là `shift` khi xem đúng một ca (`shift_id` hoặc `range=shift`), còn lại là `range`. `range` là `null` khi xem theo `shift_id` hoặc `from`, `to`.

`GET /periods`:

```json
{
  "shifts": [
    { "id": 12, "work_date": "2026-12-08", "label": "Ca 08/12", "is_open": true, "closed_at": null, "closer": null,
      "status": "open", "opened_at": "...", "orders_count": 15, "revenue": 10640000 },
    { "id": 11, "work_date": "2026-12-07", "label": "Ca 07/12", "is_open": false, "closed_at": "...",
      "closer": { "id": 3, "name": "Nguyễn Văn Hùng" }, "status": "closed", "opened_at": "...", "orders_count": 42, "revenue": 24870000 }
  ],
  "presets": [
    { "key": "7d", "label": "7 ngày gần nhất", "from": "2026-12-02", "to": "2026-12-08", "shifts_count": 7, "orders_count": 300, "revenue": 163400000 },
    { "key": "30d", "label": "30 ngày gần nhất", "from": "2026-11-09", "to": "2026-12-08", "shifts_count": 30, "orders_count": 1284, "revenue": 702600000 },
    { "key": "last_month", "label": "Tháng 11/2026", "from": "2026-11-01", "to": "2026-11-30", "shifts_count": 30, "orders_count": 1200, "revenue": 650000000 }
  ]
}
```

- `shifts`: ca đang mở trước, rồi các ca gần nhất theo ngày giảm dần; tổng `limit` ca (mặc định 3, tối đa 10). Số của ca đang mở tính tới lúc xem.
- `presets`: `7d`, `30d` tính như `range`; `last_month` là tháng dương lịch trước tháng hiện tại, gửi lại bằng `from`, `to`.

### Báo cáo (`GET /reports/summary`)

Khoảng thời gian như trên. Lọc thêm:

- `products[]`: id sản phẩm, nhiều giá trị. Sản phẩm chưa từng có lô ở sạp thì bỏ qua (không còn sản phẩm nào thì coi như không lọc).
- `customers[]`: `retail` | `wholesale` | id khách sỉ của sạp, nhiều giá trị hợp lại bằng OR. Khách của sạp khác: 404 `CUSTOMER_NOT_FOUND`.

Kết quả giữ mọi khóa cũ (`range`, `from`, `to`, `shifts_count`, `summary`, `revenue_by_shift`, `profit_by_lot`, `profit_by_lot_truncated_at`), thêm `period`, `filtered`, `filters` (`{products: [{id, name}], customers: [{key, label}]}`), `by_product`, `by_customer`, `by_customer_total`, `product_options`.

- `from`, `to`: đầu và cuối khoảng đang xem. `shifts_count` là số ca có trong khoảng.
- Lợi nhuận của sạp = doanh thu trừ giá báo của phần hàng đã bán. Lô chưa có giá báo chưa được tính vào tổng; `lots_missing_bao_price` là số lô như vậy có bán trong khoảng, mỗi lô tính một lần dù bán qua nhiều ca.
- Doanh thu = tiền dòng bán của các đơn trong khoảng trừ tiền dòng trả của các lần trả ghi trong khoảng. Hàng trả lọc theo sản phẩm và khách của đơn gốc.

`summary` (không lọc thì đúng như trước, là số của cả sạp):

- `orders_count`, `revenue`, `profit`, `profit_margin`, `lots_missing_bao_price` theo lọc. Có lọc sản phẩm thì `orders_count` là số đơn có ít nhất một dòng của sản phẩm được chọn.
- `paid_at_sale` (tiền khách trả lúc mua), `new_debt`, `debt_collected` (thu nợ trừ đảo thu nợ trong khoảng, kể cả nợ của đơn cũ) chỉ theo lọc khách, không theo lọc sản phẩm.
- `collected` = `paid_at_sale` + `debt_collected` − tiền trả lại khi khách trả hàng. Có lọc sản phẩm thì `collected` và `collected_ratio` là `null`.
- `cash_collected`, `transfer_collected` (thêm ngày 15/12/2026): `collected` tách theo hình thức. Chuyển khoản là tiền đơn trả bằng chuyển khoản cộng thu nợ bằng chuyển khoản (đảo thu nợ trừ theo hình thức của lần thu bị đảo); tiền mặt là phần còn lại, đã trừ tiền trả lại khách. Có lọc sản phẩm thì cả hai là `null` như `collected`. Sửa giảm đơn chuyển khoản mà trả lại khách tiền mặt (sửa ngày 24/12/2026): phần trả lại trừ vào `cash_collected`, `transfer_collected` giữ đủ số ngân hàng đã nhận.
- `revenue_share`: doanh thu sau lọc ÷ doanh thu cả sạp trong khoảng. `null` khi không lọc hoặc doanh thu sạp bằng 0.
- `spent` (thêm ngày 15/12/2026): tiền sạp đã chi trong khoảng. Ca đã chốt lấy `expenses_total` ghi lúc chốt, ca đang mở lấy tổng khoản chi đã lưu nháp (tạm tính, như doanh thu của ca đang mở); `spent_draft` là phần của ca đang mở. Khoản chi là của cả ca nên không đổi theo lọc sản phẩm hay khách.
- `sold`: chỉ khi lọc sản phẩm, còn lại `null`. `{units: [{unit: "thùng", qty: 62}], base: [{unit: "kg", qty: 1240}]}`: `units` đổi lượng bán của từng lô ra quy cách của lô rồi cộng theo tên đơn vị, `base` cộng theo đơn vị gốc.
- Các tỷ lệ là số thập phân 4 chữ số lẻ; tròn 0 hoặc 1 thì JSON trả `0`, `1`.

`revenue_by_shift`, `profit_by_lot` áp cùng lọc như `summary`. Mỗi cột của `revenue_by_shift` có thêm `spent` (thêm ngày 15/12/2026): tiền sạp đã chi trong ca, tính như `summary.spent` và không theo lọc.

Mỗi dòng của `profit_by_lot`:

- `sold_base_qty`, `sold_units`, `sold_amount`, `profit`: phần bán trong khoảng đang xem, đã trừ hàng khách trả.
- Lô chưa có giá báo vẫn nằm trong danh sách, xếp cuối, với `profit` là `null` và `missing_bao_price: true`. App ghi "thiếu giá", không ghi 0.
- `remaining_qty`, `remaining_units`, `shrink_qty`: số còn lại và hao hụt của lô tính tới lúc xem, không riêng khoảng đang xem.
- `spoiled_qty` (25/12/2026): hàng hư khi phân lại hàng trong khoảng đang xem; giá báo của phần này đã trừ vào `profit`. Lọc theo khách thì không tính.
- `profit_by_lot_truncated_at` khác `null` khi số lô vượt giới hạn tải (mặc định 2.000): danh sách chưa đủ.

`by_product` (sau mọi lọc, doanh thu cao nhất trước):

```json
{ "product_id": 1, "name": "Cà tím", "base_unit": "kg", "sold_units": [{"unit": "thùng", "qty": 98}], "sold_base_qty": 1960,
  "revenue": 33320000, "revenue_share": 0.204, "profit": 4165000, "margin": 0.125, "lots_missing_bao_price": 0 }
```

- `revenue_share` so với tổng doanh thu của `by_product`. `profit` cộng phần đã có giá báo; mọi lô của sản phẩm đều thiếu giá báo thì `profit` và `margin` là `null`.

`by_customer` (sau lọc khách): khách lẻ gộp một dòng đứng đầu, rồi khách sỉ doanh thu cao nhất trước. Có khách có đơn, có thu nợ hoặc có hàng trả trong khoảng.

```json
{ "key": "5", "customer_id": 5, "name": "Quán cơm Út Mười", "kind": "wholesale", "phone": "0908555214",
  "orders_count": 6, "revenue": 13655000, "paid_at_sale": 7120000, "new_debt": 6535000, "debt_collected": 7500000,
  "collected": 14620000, "cash_collected": 9620000, "transfer_collected": 5000000,
  "sold_units": [{"unit": "thùng", "qty": 12}] }
```

- Khách lẻ có `key: "retail"`, `customer_id` và `phone` là `null`.
- `orders_count`, `revenue`, `sold_units` theo lọc sản phẩm; `sold_units` là `null` khi không lọc sản phẩm. `paid_at_sale`, `new_debt`, `debt_collected` là số của khách, không theo lọc sản phẩm.
- `collected`, `cash_collected`, `transfer_collected` (thêm ngày 15/12/2026): tiền đã thu của khách (trả lúc mua cộng thu nợ, trừ tiền trả lại khi khách trả hàng) và hai phần tiền mặt, chuyển khoản, tính như `summary`. Là số của khách, không theo lọc sản phẩm.
- `by_customer_total` cộng các dòng: `{orders_count, revenue, paid_at_sale, new_debt, debt_collected, collected, cash_collected, transfer_collected}`.

`product_options`: mọi sản phẩm có bán trong khoảng, không áp lọc nào, doanh thu cao nhất trước, để ô chọn sản phẩm hiện "Cà tím 98 thùng": `{id, name, base_unit, sold_units, sold_base_qty, revenue}`.

Mã lỗi: `SHIFT_NOT_FOUND`, `CUSTOMER_NOT_FOUND`.

Thông báo có `kind` (ví dụ `receipt.new`, `receipt.over_created`, `receipt.bao_price_changed`, `announcement`) và `data` để mở đúng chứng từ (ví dụ `receipt_id`).

## Chạy thử ở máy phát triển

```bash
php artisan migrate:fresh --seed
```

Lệnh này tạo Sạp A1 với ba ngày dữ liệu bám theo mẫu giao diện. Tài khoản nhân viên mẫu đăng nhập bằng số `0935555447`;
mật khẩu đặt ở `MARKET_DEMO_PASSWORD` trong `.env`, để trống thì seeder tạo mật khẩu ngẫu nhiên và in ra màn hình một lần.

```bash
php artisan test --filter=Api
```
