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
| `GET /me` | `user`, `stall`, `shift` (ca đang mở), `device`, `other_devices`, `badges`. Gọi khi mở app và khi quay lại foreground. |
| `GET /me/badges` | `receipts_todo` (số trên nút Nhận hàng), `notifications_unread` (số trên nút Thêm). |
| `PUT /me/password` | `current_password`, `password`, `password_confirmation`. Các máy khác bị đăng xuất. App phải tắt vân tay/khuôn mặt và mời bật lại. |
| `DELETE /me/devices/{id}` | Đăng xuất một máy khác. |
| `PUT /me/push-installations/{uuid}` | `platform`, `fid` (token FCM), `permission_status`. Gọi sau đăng nhập và mỗi khi token FCM đổi. |
| `DELETE /me/push-installations/{uuid}` | Gọi trước khi đăng xuất. |

Vân tay và khuôn mặt do máy giữ. App dùng nó để mở token đã lưu trong kho bảo mật của máy, máy chủ không có lệnh riêng.

Mã lỗi: `INVALID_CREDENTIALS`, `ACCOUNT_LOCKED`, `NO_STALL`, `CURRENT_PASSWORD_INVALID`.

## Bán hàng (A02 đến A06)

| Lệnh | Việc |
|---|---|
| `GET /sell/products?q=` | Sản phẩm còn hàng tại sạp. `q` tìm không dấu. Mỗi dòng có `remaining_units` + `unit_name`, `lots_count`, `default_sale_price` của lô cũ nhất. |
| `GET /sell/products/{id}` | Màn chọn lô. `lots` xếp cũ trước, lô đầu có `is_oldest`. Mỗi lô có `sale_options`: từng quy cách bán với `suggested_price` và `max_quantity`. |
| `POST /sales/quote` | Tính thử màn Thanh toán, không lưu. Cùng nội dung với `POST /sales`. |
| `POST /sales` | Lưu đơn. Trả 201 với đơn đầy đủ và `debt_after`. |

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
- `packaging_id` bỏ trống thì bán theo quy cách nhập của lô.
- Chỉ nhận tiền mặt. Tiền khách đưa trả cho đơn này trước (`paid_amount`), phần thiếu thành `debt_amount`. Phần dư của khách sỉ trừ vào nợ cũ (sinh một lần thu nợ gắn với đơn), còn dư nữa là `change_amount` trả lại khách.
- `payment_status`: `paid` (Trả đủ), `partial` (Trả một phần), `debt` (Ghi nợ).
- Mã đơn dạng `DB-A1-081226-015`: mã sạp, ngày của ca, số thứ tự trong ca.

Mã lỗi: `LOT_INSUFFICIENT` (409, `meta.lot_id`, `meta.remaining_qty`), `LOT_NOT_FOUND`, `PACKAGING_INVALID`, `CUSTOMER_NOT_FOUND`, `CUSTOMER_INACTIVE`.

## Đơn và trả hàng (B01 đến B04)

| Lệnh | Việc |
|---|---|
| `GET /sales` | Đơn của ca đang mở, mới nhất trước, kèm `summary`. Thêm `shift_id` để xem ca trước. |
| `GET /sales/{id}` | Chi tiết, có `can_edit`, `can_return`, `lines`, `returns`. |
| `PUT /sales/{id}` | Sửa đơn. `lines: [{id, quantity, unit_price?}]`, `extra_cash?`. |
| `POST /sales/{id}/returns/quote` | Tính thử màn Khách trả hàng. |
| `POST /sales/{id}/returns` | Ghi nhận trả hàng. `lines: [{sale_line_id, quantity}]`, `note?`. |

Sửa đơn chỉ được khi ca của đơn còn mở và đơn chưa có trả hàng. Sửa trên đúng lô đã bán: dòng không gửi lên hoặc gửi `quantity` bằng 0 là bỏ dòng đó, không thêm được sản phẩm mới, không đổi khách.

- Đơn tăng: khách sỉ thì phần tăng ghi thêm vào nợ, trừ phần `extra_cash`. Khách lẻ phải đưa đủ phần tăng.
- Đơn giảm: trừ vào nợ của chính đơn này trước, hết nợ mới trả lại tiền (`cash_refund_amount`).

Trả hàng nhập lại đúng lô cũ và tính vào ca đang mở, kể cả khi đơn thuộc ca đã chốt.

- Đơn trả một phần hoặc ghi nợ: trừ vào nợ hiện tại của khách trước (`debt_offset_amount`), phần còn lại trả tiền mặt (`cash_refund_amount`).
- Đơn đã trả đủ: trả lại tiền mặt, nợ để nguyên.

Mã lỗi: `SALE_SHIFT_CLOSED`, `SALE_HAS_RETURNS`, `SALE_NEEDS_LINE`, `SALE_LINE_NOT_FOUND`, `EXTRA_CASH_TOO_MUCH`, `DEBT_WOULD_BE_NEGATIVE`, `RETURN_EXCEEDS_SOLD`, `RETURN_EMPTY`.

## Nhận hàng và giá báo (C01 đến C04)

| Lệnh | Việc |
|---|---|
| `GET /receipts?tab=todo\|done` | Danh sách phiếu và `counts`. `app_state`: `needs_receive`, `needs_bao_price`, `done`, `cancelled`. |
| `GET /receipts/{id}` | Chi tiết. Phiếu chờ nhận có `suggested_default_sale_price` cho từng dòng. |
| `POST /receipts/{id}/receive` | `lines: [{line_id, received_qty, default_sale_price}]`, đủ mọi dòng của phiếu. |
| `POST /receipts/{id}/lines/{lineId}/media` | Gửi `file` dạng multipart. Mỗi dòng nhiều ảnh và tối đa một video: dòng đã có video thì trả 409 `MEDIA_VIDEO_LIMIT`, xóa video cũ rồi tải lại. Ảnh tối đa 15 MB. Video mặc định tối đa 200 MB, chủ đầu mối đổi được ở trang Cài đặt của CRM; quá cỡ thì trả 422 `MEDIA_TOO_LARGE` kèm `meta.max_mb` là giới hạn đang áp dụng. |
| `GET /receipt-media/{id}`, `DELETE /receipt-media/{id}` | Xem và xóa tệp. |
| `GET /receipts/{id}/bao-prices` | Màn giá báo. Mỗi dòng có `stats` (đã bán, giá bán bình quân) và `bao_price_locked`. |
| `PUT /receipts/{id}/bao-prices` | `lines: [{line_id, bao_price}]`. Gửi dòng nào lưu dòng đó. |

- Hàng không về thì gửi `received_qty` bằng 0. Nhận nhiều hơn phiếu vẫn tính bằng số trên phiếu.
- Cập nhật xong tồn tăng ngay và sạp không sửa lại được. Có dòng thiếu thì phiếu ở trạng thái `short`, chờ đầu mối xác nhận.
- Hạn giá báo (`bao_price_due_at`) là hết ngày thứ hai sau ngày nhận.
- Dòng đầu mối đã chốt thì 409 `BAO_PRICE_LOCKED`.

Mã lỗi: `RECEIPT_NOT_WAITING`, `RECEIPT_LINES_INCOMPLETE`, `DEFAULT_PRICE_REQUIRED`, `RECEIPT_BAO_PRICE_CLOSED`, `MEDIA_TOO_LARGE`, `MEDIA_VIDEO_LIMIT`.

## Tồn kho (D01, D02)

| Lệnh | Việc |
|---|---|
| `GET /stock` | `summary` (số lô còn hàng, số sản phẩm, lô tồn quá 2 ngày, lô chưa có giá bán) và sản phẩm kèm các lô. |
| `GET /lots/{id}` | Thực nhận, đã bán, còn lại, giá báo, giá bán bình quân, lợi nhuận trên lô. |
| `PUT /lots/{id}/default-price` | `default_sale_price`. Chỉ khi lô còn hàng. Trả `below_bao_price` để app cảnh báo bán lỗ. |

## Khách sỉ và công nợ (E01 đến E05, A04)

| Lệnh | Việc |
|---|---|
| `GET /customers?filter=owing\|all&q=` | Khách của sạp và `summary` (số khách đang nợ, tổng nợ). `q` tìm theo tên không dấu hoặc số điện thoại. |
| `POST /customers` | `name`, `phone?`, `note?`. Khách mới có nợ bằng 0. |
| `GET /customers/{id}` | Sổ nợ: số dư, số liệu trong ca đang mở, các dòng sổ mới nhất trước. |
| `PATCH /customers/{id}` | Sửa `name`, `phone`, `note`, hoặc ngừng bằng `is_active: false`. Còn nợ thì không ngừng được. |
| `POST /customers/{id}/collections` | Thu nợ: `amount`, `note?`. Không thu quá nợ hiện tại. |
| `PUT /collections/{id}` | Sửa số tiền lần thu khi ca của nó còn mở. |
| `POST /collections/{id}/reverse` | Đảo thu nợ: `reason` bắt buộc. Bút toán đảo ghi vào ca đang mở. |

Mỗi dòng sổ có `type`: `opening`, `sale` (Đơn ghi nợ), `collection` (Thu nợ), `collection_reversal` (Đảo thu nợ), `sale_return` (Trả hàng trừ nợ). Dòng thu nợ kèm `collection.can_edit` và `collection.can_reverse` để app hiện nút Sửa hoặc Đảo.

Mã lỗi: `COLLECTION_EXCEEDS_DEBT`, `COLLECTION_SHIFT_CLOSED`, `COLLECTION_REVERSED`, `COLLECTION_FROM_SALE`, `CUSTOMER_PHONE_TAKEN`, `CUSTOMER_HAS_DEBT`.

## Ca và chốt ca (F01 đến F03)

| Lệnh | Việc |
|---|---|
| `GET /shifts/current` | Ca đang mở và `stats`: số đơn, doanh thu, tiền đã thu, thu nợ, ghi nợ mới, lợi nhuận. |
| `GET /shifts` | Các ca đã chốt, mới nhất trước. |
| `GET /shifts/current/count-sheet` | Bảng đếm: mọi lô còn hàng kèm `book_qty` (số trên sổ, đơn vị gốc). |
| `POST /shifts/current/close` | `lines: [{lot_id, book_qty, counted_qty, note?}]`. Trả `closed` và `current` (ca mới). |

- Gửi đủ mọi lô trong bảng đếm. `book_qty` là số trên sổ app đã thấy lúc đếm.
- Số trên sổ đã đổi (có đơn hoặc phiếu mới trong lúc đếm) hay thiếu lô: 409 `STOCK_CHANGED`, `meta.lots` liệt kê các lô phải đếm lại kèm `book_qty` mới.
- `counted_qty` từ 0 tới `book_qty`. Phần chênh ghi là hao hụt. Lớn hơn sổ thì 422 `COUNT_OUT_OF_RANGE`.
- Chốt xong ca kế tiếp tự mở. Đơn và lần thu nợ của ca đã chốt không sửa được nữa.

## Báo cáo và thông báo (G01, G02)

| Lệnh | Việc |
|---|---|
| `GET /reports/summary?range=shift\|7d\|30d` | `summary`, `revenue_by_shift` (cột theo ca), `profit_by_lot` (10 lô lợi nhuận cao nhất). |
| `GET /notifications?unread=1` | Hộp thư của tài khoản và `unread_count`. |
| `GET /notifications/{id}` | Tải nội dung một thông báo khi mở từ push. |
| `POST /notifications/{id}/read`, `POST /notifications/read-all` | Đánh dấu đã đọc. |

Lợi nhuận của sạp = doanh thu trừ giá báo của phần hàng đã bán. Lô chưa có giá báo chưa được tính; `lots_missing_bao_price` cho biết còn bao nhiêu lô như vậy.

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
