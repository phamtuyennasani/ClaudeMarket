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

### Lỗi

| HTTP | Ý nghĩa | Dạng trả về |
|---|---|---|
| 401 | Chưa đăng nhập hoặc token hết hạn, bị thu hồi | `{"message": "Unauthenticated."}` |
| 403 | Tài khoản bị khóa hoặc chưa gán sạp | `{"message", "code"}` |
| 404 | Không có, hoặc thuộc sạp khác | `{"message", "code"}` |
| 409 | Trạng thái đã đổi, cần tải lại rồi làm lại | `{"message", "code", "meta"}` |
| 422 | Dữ liệu sai | Lỗi nghiệp vụ: `{"message", "code", "meta"}`. Lỗi nhập liệu: `{"message", "errors": {"trường": ["..."]}}` |
| 429 | Đăng nhập sai quá 5 lần trong một phút | `{"message", "code": "TOO_MANY_ATTEMPTS"}` |

`message` của lỗi nghiệp vụ là câu tiếng Việt hiện được cho người dùng. App nên rẽ nhánh theo `code`.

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
| `POST /auth/login` | `phone`, `password`, tùy chọn `device_name`, `device_type` (`phone`/`tablet`), `platform`, `remember`. Trả `token` và toàn bộ ngữ cảnh như `GET /me`. Không tích `remember` thì token hết hạn sau 16 giờ. |
| `POST /auth/logout` | Đăng xuất khỏi máy này. |
| `PUT /auth/remember` | `remember` (bool). Đổi hạn phiên của máy này: `true` thì không hết hạn, `false` thì hết hạn sau 16 giờ kể từ lúc gọi. Trả `expires_at`. App gọi khi bật vân tay/khuôn mặt mà lúc đăng nhập không tích "Ghi nhớ đăng nhập", và khi tắt lại. |
| `GET /me` | `user`, `stall`, `shift` (ca đang mở), `device`, `other_devices`, `badges`. Gọi khi mở app và khi quay lại foreground. |
| `GET /me/badges` | `receipts_todo` (số trên nút Nhận hàng), `notifications_unread` (số trên nút Thêm). |
| `PUT /me/password` | `current_password`, `password`, `password_confirmation`. Các máy khác bị đăng xuất. App phải tắt vân tay/khuôn mặt và mời bật lại. |
| `DELETE /me/devices/{id}` | Đăng xuất một máy khác. |
| `PUT /me/push-installations/{uuid}` | `platform`, `fid` (token FCM), `permission_status`. Gọi sau đăng nhập và mỗi khi token FCM đổi. |
| `DELETE /me/push-installations/{uuid}` | Gọi trước khi đăng xuất. |

Vân tay và khuôn mặt do máy giữ, máy chủ không biết tới. Bật vân tay thì app giữ token trong kho
bảo mật của máy và chỉ dùng lại sau khi máy xác nhận đúng vân tay hoặc khuôn mặt; token đó phải
không hết hạn (`remember: true` lúc đăng nhập, hoặc `PUT /auth/remember`).

Mã lỗi: `INVALID_CREDENTIALS`, `ACCOUNT_LOCKED`, `NO_STALL`, `CURRENT_PASSWORD_INVALID`.

## Bán hàng (A02 đến A06)

| Lệnh | Việc |
|---|---|
| `GET /sell/products?q=` | Sản phẩm còn hàng tại sạp. `q` tìm không dấu. Mỗi dòng có `remaining_units` + `unit_name`, `lots_count`, `default_sale_price` của lô cũ nhất. |
| `GET /sell/products/{id}` | Màn chọn lô. `lots` xếp cũ trước. Sản phẩm có từ hai lô thì lô đầu có `is_oldest: true` (chỉ một lô thì không đánh dấu). Mỗi lô có `sale_options`: từng cách bán với `base_qty` (hệ số), `suggested_price` và `max_quantity`. |
| `POST /sales/quote` | Tính thử màn Thanh toán, không lưu. Cùng nội dung với `POST /sales`. |
| `POST /sales` | Lưu đơn. Trả 201 với đơn đầy đủ (như `GET /sales/{id}`) và `debt_after`. |

Nội dung `POST /sales`:

```json
{
  "customer_id": 1,
  "cash_given": 1000000,
  "lines": [
    {"lot_id": 12, "packaging_id": 3, "quantity": 2, "unit_price": 340000}
  ]
}
```

- `customer_id` để `null` là khách lẻ. Khách lẻ phải trả đủ, thiếu thì 422 `RETAIL_MUST_PAY_FULL`.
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

Mã lỗi: `LOT_INSUFFICIENT` (409, `meta.lot_id`, `meta.remaining_qty`), `LOT_NOT_FOUND`, `PACKAGING_INVALID`, `FACTOR_NOT_EDITABLE`, `FACTOR_INVALID`, `QUANTITY_INVALID`, `CUSTOMER_NOT_FOUND`, `CUSTOMER_INACTIVE`.

## Đơn và trả hàng (B01 đến B04)

| Lệnh | Việc |
|---|---|
| `GET /sales` | Đơn của ca đang mở, mới nhất trước, kèm `shift` và `summary`. Thêm `shift_id` để xem ca trước. |
| `GET /sales/{id}` | Chi tiết, có `can_edit`, `can_return`, `debt_payment_amount`, `lines`, `returns`. |
| `PUT /sales/{id}` | Sửa đơn. `lines` gồm dòng đang có `{id, quantity, unit_price?}` và dòng thêm mới (không có `id`), `extra_cash?`. |
| `POST /sales/{id}/returns/quote` | Tính thử màn Khách trả hàng. |
| `POST /sales/{id}/returns` | Ghi nhận trả hàng. `lines: [{sale_line_id, quantity}]`, `note?`. |

Sửa đơn chỉ được khi ca của đơn còn mở và đơn chưa có trả hàng. Không đổi khách, không xóa hết dòng.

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

Trả hàng nhập lại đúng lô cũ và tính vào ca đang mở, kể cả khi đơn thuộc ca đã chốt.

- Đơn trả một phần hoặc ghi nợ: trừ vào nợ hiện tại của khách trước (`debt_offset_amount`), phần còn lại trả tiền mặt (`cash_refund_amount`).
- Đơn đã trả đủ: trả lại tiền mặt, nợ để nguyên.
- Trả hàng không đổi `total_amount`, `paid_amount`, `debt_amount`, `payment_status` của đơn. Tiền hàng trả cộng vào `returned_amount` của đơn và của từng dòng; từng lần trả nằm trong `returns`. Đơn còn phải thu = `total_amount` − `returned_amount`.
- `note` của lần trả được lưu và trả lại trong `returns[].note`.

Mã lỗi: `SALE_SHIFT_CLOSED`, `SALE_HAS_RETURNS`, `SALE_NEEDS_LINE`, `SALE_LINE_NOT_FOUND`, `EXTRA_CASH_TOO_MUCH`, `RETAIL_MUST_PAY_FULL`, `DEBT_WOULD_BE_NEGATIVE`, `RETURN_EXCEEDS_SOLD`, `RETURN_EMPTY`.

## Nhận hàng và giá báo (C01 đến C04)

| Lệnh | Việc |
|---|---|
| `GET /receipts?tab=todo\|done` | Danh sách phiếu và `counts`. `app_state`: `needs_receive`, `needs_bao_price`, `done`, `cancelled`. |
| `GET /receipts/{id}` | Chi tiết, có `revision`. Phiếu chờ nhận có `suggested_default_sale_price` cho từng dòng. |
| `POST /receipts/{id}/receive` | `revision`, `lines: [{line_id, received_qty, default_sale_price, note?}]`, đủ mọi dòng của phiếu. |
| `POST /receipts/{id}/lines/{lineId}/media` | Gửi `file` dạng multipart. Mỗi dòng nhiều ảnh và tối đa một video: dòng đã có video thì trả 409 `MEDIA_VIDEO_LIMIT`, xóa video cũ rồi tải lại. Ảnh tối đa 15 MB. Video mặc định tối đa 200 MB, chủ đầu mối đổi được ở trang Cài đặt của CRM; quá cỡ thì trả 422 `MEDIA_TOO_LARGE` kèm `meta.max_mb` là giới hạn đang áp dụng. |
| `GET /receipt-media/{id}`, `DELETE /receipt-media/{id}` | Xem và xóa tệp. |
| `GET /receipts/{id}/bao-prices` | Màn giá báo. Mỗi dòng có `stats` (đã bán, giá bán bình quân) và `bao_price_locked`. |
| `PUT /receipts/{id}/bao-prices` | `lines: [{line_id, bao_price}]`. Gửi dòng nào lưu dòng đó. |

- Hàng không về thì gửi `received_qty` bằng 0. Nhận nhiều hơn phiếu vẫn tính bằng số trên phiếu.
- Cập nhật xong tồn tăng ngay và sạp không sửa lại được. Có dòng thiếu thì phiếu ở trạng thái `short`, chờ đầu mối xác nhận.
- Hạn giá báo (`bao_price_due_at`) là hết ngày thứ hai sau ngày nhận.
- Dòng đầu mối đã chốt thì 409 `BAO_PRICE_LOCKED`.
- `revision` tăng mỗi lần đầu mối sửa phiếu. Gửi `revision` của phiếu app đang hiện; đầu mối đã sửa sau đó thì 409 `RECEIPT_CHANGED` (`meta.revision` là số mới): tải lại phiếu, xem các dòng đã đổi rồi gửi lại. Không gửi `revision` thì máy chủ không kiểm.
- Phiếu đầu mối đã hủy: xem phiếu, màn giá báo và tải tệp trả 410 `RECEIPT_CANCELLED`; `POST receive` trả 409 cùng mã.
- Phiếu đã hoàn tất hoặc đã hủy thì không thêm, không xóa ảnh và video: 409 `RECEIPT_CLOSED`.
- `RECEIPT_LINE_NOT_FOUND`: `POST receive` gửi dòng không thuộc phiếu (422), `PUT bao-prices` gửi dòng không thuộc phiếu hoặc dòng hàng không về (422, `meta.line_id`), tải tệp lên dòng không thuộc phiếu (404).

Mã lỗi: `RECEIPT_NOT_FOUND`, `RECEIPT_NOT_WAITING`, `RECEIPT_CHANGED`, `RECEIPT_CANCELLED`, `RECEIPT_CLOSED`, `RECEIPT_LINE_NOT_FOUND`, `RECEIPT_LINES_INCOMPLETE`, `DEFAULT_PRICE_REQUIRED`, `RECEIPT_BAO_PRICE_CLOSED`, `BAO_PRICE_LOCKED`, `MEDIA_TOO_LARGE`, `MEDIA_VIDEO_LIMIT`, `MEDIA_NOT_FOUND`.

## Tồn kho (D01, D02)

| Lệnh | Việc |
|---|---|
| `GET /stock` | `summary` (số lô còn hàng, số sản phẩm, lô tồn quá 2 ngày, lô chưa có giá bán) và sản phẩm kèm các lô. `summary.aging_lots` chỉ liệt kê tối đa 5 lô cũ nhất để hiện ở hộp cảnh báo; đủ số ở `aging_lots_count`, đủ danh sách là các lô có `is_aging` trong `data`. |
| `GET /lots/{id}` | Thực nhận, đã bán, còn lại, hao hụt, giá báo, giá bán bình quân, lợi nhuận trên lô, và `adjustments` (lịch sử điều chỉnh tồn). |
| `PUT /lots/{id}/default-price` | `default_sale_price`. Chỉ khi lô còn hàng. Trả `below_bao_price` để app cảnh báo bán lỗ. |

Điều chỉnh tồn của đầu mối trên lô:

- Mọi lô có `adjusted_qty`: tổng các lần điều chỉnh theo đơn vị gốc, âm là giảm, 0 là chưa điều chỉnh.
- Chi tiết lô có thêm `net_received_qty` và `net_received_units` (thực nhận sau điều chỉnh), `adjusted_units`, và `adjustments` xếp mới nhất trước. Mỗi lần có `created_at`, `before_qty`, `delta_qty`, `after_qty` (đơn vị gốc), `before_units`, `delta_units`, `after_units` (theo quy cách nhập), `note` và `user` (người điều chỉnh).
- `shrink_qty` = thực nhận sau điều chỉnh − đã bán − còn lại. Phần đầu mối điều chỉnh không tính là hao hụt.

## Khách sỉ và công nợ (E01 đến E05, A04)

| Lệnh | Việc |
|---|---|
| `GET /customers?filter=owing\|all&q=` | Khách của sạp và `summary` (số khách đang nợ, tổng nợ). `q` tìm theo tên không dấu hoặc số điện thoại. Mỗi khách có thêm `last_debt_sale` và `last_collection`. |
| `POST /customers` | `name`, `phone?`, `note?`. Khách mới có nợ bằng 0. |
| `GET /customers/{id}` | Sổ nợ: số dư, số liệu trong ca đang mở, các dòng sổ mới nhất trước. |
| `PATCH /customers/{id}` | Sửa `name`, `phone`, `note`, hoặc ngừng bằng `is_active: false`. Còn nợ thì không ngừng được. |
| `POST /customers/{id}/collections` | Thu nợ: `amount`, `note?`. Không thu quá nợ hiện tại. |
| `PUT /collections/{id}` | Sửa số tiền lần thu khi ca của nó còn mở. |
| `POST /collections/{id}/reverse` | Đảo thu nợ: `reason` bắt buộc. Bút toán đảo ghi vào ca đang mở. |

Hai cột "Đơn ghi nợ gần nhất" và "Lần thu gần nhất" của bảng khách (chỉ có trong `GET /customers`, khách chưa có thì `null`):

- `last_debt_sale`: `{id, code, created_at, debt_amount}`, đơn mới nhất của khách còn phần ghi nợ. `debt_amount` là phần ghi nợ của đơn đó, không phải tổng đơn.
- `last_collection`: `{id, created_at, amount}`, lần thu nợ mới nhất chưa bị đảo, kể cả phần tiền dư lúc thanh toán đơn.

`last_collected_at` là giờ của lần thu nợ còn hiệu lực gần nhất: đảo lần thu đó thì lùi về lần thu trước, không còn lần nào thì `null`.

Mỗi dòng sổ có `type`: `opening`, `sale` (Đơn ghi nợ), `collection` (Thu nợ), `collection_reversal` (Đảo thu nợ), `sale_return` (Trả hàng trừ nợ). Dòng thu nợ kèm `collection.can_edit` và `collection.can_reverse` để app hiện nút Sửa hoặc Đảo.

Mã lỗi: `COLLECTION_EXCEEDS_DEBT`, `COLLECTION_SHIFT_CLOSED`, `COLLECTION_REVERSED`, `COLLECTION_FROM_SALE`, `CUSTOMER_PHONE_TAKEN`, `CUSTOMER_HAS_DEBT`.

## Ca và chốt ca (F01 đến F03)

| Lệnh | Việc |
|---|---|
| `GET /shifts/current` | Ca đang mở và `stats`: số đơn, doanh thu, tiền đã thu, thu nợ, ghi nợ mới, lợi nhuận. |
| `GET /shifts` | Các ca đã chốt, mới nhất trước. |
| `GET /shifts/current/count-sheet` | Bảng đếm: mọi lô còn hàng kèm `book_qty` (số trên sổ, đơn vị gốc). |
| `POST /shifts/current/close` | `lines: [{lot_id, book_qty, counted_qty, note?}]`. Trả `closed` và `current` (ca mới). |

- Mỗi sạp mỗi ngày chốt một lần: ca của ngày D chốt được từ ngày D+1. Chốt sớm hơn thì 409 `SHIFT_NOT_DUE` (`meta.work_date`).
- Gửi đủ mọi lô trong bảng đếm. `book_qty` là số trên sổ app đã thấy lúc đếm.
- Số trên sổ đã đổi (có đơn hoặc phiếu mới trong lúc đếm) hay thiếu lô: 409 `STOCK_CHANGED`. Mỗi mục của `meta.lots` có `lot_id`, `product_name`, `book_qty` (số trên sổ lúc này) và `seen_book_qty` (số app đã gửi, `null` nếu app thiếu lô đó). Máy chủ kiểm `STOCK_CHANGED` trên mọi lô trước, rồi mới kiểm số đếm.
- `counted_qty` từ 0 tới `book_qty`. Phần chênh ghi là hao hụt. Lớn hơn sổ thì 422 `COUNT_OUT_OF_RANGE` (`meta.lot_id`, `meta.book_qty`). Lô có hao hụt phải có `note`, thiếu thì 422 `SHRINK_NOTE_REQUIRED` (`meta.lot_id`).
- Chốt xong ca kế tiếp tự mở. Đơn và lần thu nợ của ca đã chốt không sửa được nữa.

Số liệu của ca (`shift` trong mọi kết quả):

- Ca đang mở có `orders_count`, `revenue`, `collected` tính tới lúc xem. Ca vừa mở sau khi chốt có `orders_count` bằng 0.
- Ca đã chốt có thêm `shrink_by_unit`: hao hụt lúc chốt cộng theo đơn vị gốc, ví dụ `[{"unit": "bó", "qty": 2}, {"unit": "kg", "qty": 4}]`. App hiện số hao hụt từ trường này. `shrink_qty` cộng chung mọi đơn vị nên chỉ dùng để biết ca có hao hụt hay không. Ca đang mở có `shrink_by_unit` là `null`.

Mã lỗi: `SHIFT_NOT_DUE`, `STOCK_CHANGED`, `LOT_NOT_FOUND`, `COUNT_OUT_OF_RANGE`, `SHRINK_NOTE_REQUIRED`.

## Báo cáo và thông báo (G01, G02)

| Lệnh | Việc |
|---|---|
| `GET /reports/summary?range=shift\|7d\|30d` | `summary`, `revenue_by_shift` (cột theo ca), `profit_by_lot` (mọi lô có bán trong khoảng, lợi nhuận cao nhất trước). |
| `GET /notifications?unread=1` | Hộp thư của tài khoản và `unread_count`. |
| `GET /notifications/{id}` | Tải nội dung một thông báo khi mở từ push. |
| `POST /notifications/{id}/read`, `POST /notifications/read-all` | Đánh dấu đã đọc. |

- `from`, `to`: đầu và cuối khoảng đang xem (`7d` là 7 ngày tính cả hôm nay). Ca đang mở mang ngày cũ hơn đầu khoảng thì `from` lùi về ngày của ca đó. `shifts_count` là số ca có trong khoảng.
- Lợi nhuận của sạp = doanh thu trừ giá báo của phần hàng đã bán. Lô chưa có giá báo chưa được tính vào tổng; `lots_missing_bao_price` là số lô như vậy có bán trong khoảng, mỗi lô tính một lần dù bán qua nhiều ca.

Mỗi dòng của `profit_by_lot`:

- `sold_base_qty`, `sold_units`, `sold_amount`, `profit`: phần bán trong khoảng đang xem, đã trừ hàng khách trả.
- Lô chưa có giá báo vẫn nằm trong danh sách, xếp cuối, với `profit` là `null` và `missing_bao_price: true`. App ghi "thiếu giá", không ghi 0.
- `remaining_qty`, `remaining_units`, `shrink_qty`: số còn lại và hao hụt của lô tính tới lúc xem, không riêng khoảng đang xem.
- `profit_by_lot_truncated_at` khác `null` khi số lô vượt giới hạn tải (mặc định 2.000): danh sách chưa đủ.

Thông báo có `kind` (ví dụ `receipt.sent`, `receipt.bao_price_changed`, `announcement`) và `data` để mở đúng chứng từ (ví dụ `receipt_id`).

## Chạy thử ở máy phát triển

```bash
php artisan migrate:fresh --seed
```

Lệnh này tạo Sạp A1 với ba ngày dữ liệu bám theo mẫu giao diện. Tài khoản nhân viên mẫu đăng nhập bằng số `0935555447`;
mật khẩu đặt ở `MARKET_DEMO_PASSWORD` trong `.env`, để trống thì seeder tạo mật khẩu ngẫu nhiên và in ra màn hình một lần.

```bash
php artisan test --filter=Api
```
