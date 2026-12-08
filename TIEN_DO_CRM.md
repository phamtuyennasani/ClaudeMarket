# Tiến độ dựng CRM chợ đầu mối

- **Cập nhật:** 08/12/2026, lúc dừng giữa chừng để làm tiếp sau.
- **Căn cứ:** `ClaudeMarket-thiet-ke-081226/PLAN_CRM_FLUTTER_V2.md` (plan), `THIET_KE_GIAO_DIEN_CRM.md` (73 màn hình), `crm-design/project/*.dc.html` (bộ mẫu, là chuẩn khi lệch với tài liệu).
- **Mã nguồn:** `backend/` (Laravel 13, Inertia 3, Vue 3, TypeScript, Tailwind 4).

## 1. Tóm tắt

| Phần | Tình trạng |
|---|---|
| API cho app sạp (44 đường dẫn `/api/v1`) | Xong, có test |
| CRM, tầng dữ liệu và quy tắc nghiệp vụ | Xong khoảng một nửa: có bảng, mô hình, phân quyền, 3 dịch vụ chính. Chưa có test riêng |
| CRM, controller và đường dẫn web | Chưa làm |
| CRM, giao diện Vue (28 trang, 20 hộp thoại, 6 ngăn kéo) | Chưa làm |
| App Flutter | Chưa làm |

Kết quả test lúc dừng: **91 trên 92 đạt**. Test hỏng là `EmailVerificationTest::test_unverified_users_are_redirected_to_the_email_verification_prompt` của bộ khởi tạo. Nó hỏng vì đã bỏ xác minh email khỏi `User`, và sẽ bị xóa cùng các trang đăng ký, quên mật khẩu ở bước 3.2.

Pint và PHPStan chưa chạy lại sau các thay đổi hôm nay.

## 2. Đã làm xong

### 2.1 API app sạp (làm từ trước)

- Đăng nhập bằng số điện thoại, bán hàng, sửa đơn, trả hàng, nhận hàng, giá báo, tồn, khách sỉ và công nợ, ca và chốt ca, báo cáo, thông báo.
- Tài liệu bàn giao cho Flutter: `backend/docs/api-app-sap.md`. **Chưa cập nhật** các thay đổi ở mục 2.3.

### 2.2 Tầng dữ liệu cho CRM (hôm nay)

Sửa thẳng vào các migration có sẵn, vì chưa có dữ liệu thật:

| Bảng | Thêm |
|---|---|
| `stalls` | `note` |
| `users` | `crm_permissions`, `permission_template`, `can_view_cost`, `stall_scope`, `last_login_at`, `last_login_device`, `password_changed_at` |
| `crm_user_stalls` (mới) | Sạp được gán cho nhân viên đầu mối |
| `suppliers` (mới) | Mã `NCC-001`, tên, điện thoại, địa chỉ, ghi chú |
| `products` | `note` |
| `receipts` | Trạng thái mặc định `draft`, `receipt_date`, `revision`, `received_on_behalf`, `receive_note`, các cột xác nhận thiếu, hoàn tất, hủy |
| `receipt_lines` | `supplier_id`, `bao_price`, `cost_price`, `note`, `stall_note`; mỗi cặp sản phẩm và nhà cung cấp một dòng |
| `lots` | `code` (dạng `L071226-03-02`), `supplier_id`, `adjusted_qty`, `cost_price` |
| `activity_logs` | `target`, `before_text`, `after_text` để trang Nhật ký hiện thẳng |
| Migration mới `2026_12_08_100400_create_market_crm_tables.php` | `stock_adjustments`, `supplier_payments`, `announcements`, `settings` |

Mô hình mới: `Supplier`, `StockAdjustment`, `SupplierPayment`, `Announcement`, `Setting`. Đã bổ sung quan hệ cho `Receipt`, `ReceiptLine`, `Lot`, `Stall`, `User`.

### 2.3 Quy tắc nghiệp vụ đã chỉnh theo plan V2

| Điểm lệch báo trước đó | Đã sửa | Có test |
|---|---|---|
| Sạp chốt ca nhiều lần một ngày | Ca mang ngày hôm nay thì hôm sau mới chốt (`SHIFT_NOT_DUE`) | Có |
| Hao hụt không bắt ghi chú | Lô có hao hụt phải có ghi chú (`SHRINK_NOTE_REQUIRED`) | Có |
| Giá báo khóa cứng | Sạp sửa được tới khi dòng có giá vốn; chưa có giá báo thì vẫn nhập lần đầu | Có |
| Ca rỗng không đổi ngày | Ca rỗng lấy ngày của giao dịch đầu tiên, theo giờ chuyển ngày 06:00 | Chưa |
| Sạp thấy phiếu đã hủy | Sạp không thấy phiếu nháp và phiếu hủy; mở phiếu hủy trả `RECEIPT_CANCELLED` | Chưa |
| Không kiểm phiếu đã đổi lúc sạp nhận | App gửi `revision`, lệch thì trả `RECEIPT_CHANGED` | Chưa |

Còn lệch, chưa sửa:

- Sửa đơn chưa thêm được dòng mới.
- Giảm đơn mới chỉ trừ nợ của chính đơn đó, chưa cấn vào tổng nợ của khách như trả hàng.
- Chưa giới hạn một video mỗi dòng và chưa tự xóa ảnh, video sau 2 tháng.
- `MarketDemoSeeder` còn tạo nợ đầu kỳ, trong khi plan quy định mọi số bắt đầu từ 0.

### 2.4 Dịch vụ CRM đã viết (mới qua kiểm cú pháp, chưa có test)

| Tệp | Việc |
|---|---|
| `app/Services/Crm/CrmAccess.php` | 15 chức năng, ba mức quyền, quyền giá vốn, phạm vi sạp, ba mẫu Thủ kho, Kế toán, Chỉ xem |
| `app/Services/Crm/ReceiptAdminService.php` | Lưu nháp, sửa, gửi, hủy, nhận thay, xác nhận thiếu, xóa dòng không về, nhập ba giá tại chỗ, hoàn tất; ghi lịch sử và báo cho sạp |
| `app/Services/Crm/PayableService.php` | Khoản phải trả theo phiếu và nhà cung cấp, đánh dấu trả nhiều khoản, bỏ đánh dấu kèm lý do |
| `app/Services/Crm/AdjustmentService.php` | Điều chỉnh tồn theo lô; chặn khi phiếu đã hoàn tất hoặc khoản đã trả |
| `app/Services/Notifier.php` | Gửi thông báo tới đầu mối (theo phạm vi sạp) và tới nhân viên một sạp |
| `app/Support/MarketSettings.php` | Bảy cài đặt của trang Cài đặt, có giá trị mặc định |
| `app/Http/Middleware/EnsureCrmUser.php`, `EnsureCrmAccess.php` | Chặn tài khoản không dùng CRM; kiểm quyền theo chức năng. **Chưa đăng ký** trong `bootstrap/app.php` |
| `app/Exceptions/DomainException.php` | Với form Inertia thì quay lại trang kèm câu báo lỗi, không trả JSON |

## 3. Chưa làm

Thứ tự dưới đây là thứ tự nên làm.

### 3.1 Hoàn thiện tầng dịch vụ

- [ ] `TodoService`: bốn nhóm phiếu đang chờ và sạp chưa chốt ca; dùng cho Tổng quan, số đếm ở thanh bên và thông báo.
- [ ] Truy vấn lợi nhuận đầu mối theo lô: (giá báo − giá vốn) × số thực nhận sau điều chỉnh; thiếu giá thì ghi "thiếu giá", không coi bằng 0.
- [ ] Lệnh chạy theo lịch: nhắc sạp chốt ca 07:00, báo Admin 09:00, nhắc giá báo, báo quá hạn giá báo, xóa ảnh và video quá 2 tháng.
- [ ] Ghi `last_login_at` khi đăng nhập CRM và app.
- [ ] Viết lại `MarketDemoSeeder`: thêm nhà cung cấp, giá vốn, nhân viên đầu mối, phiếu ở đủ sáu trạng thái; bỏ nợ đầu kỳ.
- [ ] Test cho bốn dịch vụ ở mục 2.4 và ba quy tắc chưa có test ở mục 2.3.

### 3.2 Đăng nhập và khung web

- [ ] Fortify: đăng nhập bằng `phone`, chỉ nhận chủ đầu mối và nhân viên đầu mối đang hoạt động; tắt đăng ký, quên mật khẩu, xác minh email, 2FA, passkey.
- [ ] Xóa trang và test của bộ khởi tạo không còn dùng: `Welcome`, `Dashboard`, `auth/Register`, `ForgotPassword`, `ResetPassword`, `VerifyEmail`, `TwoFactorChallenge`, `ConfirmPassword`, `settings/*`.
- [ ] Đăng ký middleware `crm` và `crm.can:<chức năng>[,act]`.
- [ ] `HandleInertiaRequests` chia sẻ: người dùng, bảng quyền, danh sách sạp trong phạm vi, số đếm thanh bên, thông báo chưa đọc, câu báo thành công và lỗi.

### 3.3 Controller và đường dẫn

Đường dẫn dự kiến, tên route `crm.*`, trang Vue đặt ở `resources/js/pages/crm/`:

| Nhóm | Đường dẫn | Màn hình |
|---|---|---|
| Tổng quan | `/` | T02 |
| Phiếu nhập | `/receipts`, `/receipts/create`, `/receipts/{id}`, `/receipts/{id}/edit` | T03, T04, T05, H06, H07, H08, H13, H14, N04 |
| Kho | `/stock`, `/stock/closed`, `/adjustments` | T06, T07, N01, H05 |
| Hoạt động của sạp | `/sales`, `/returns`, `/shifts`, `/shifts/{id}` | T08, T09, T10, T11, N02, H11 |
| Công nợ | `/customers`, `/customers/{id}`, `/payables` | T12, T13, T14, H09, H10, H18 |
| Báo cáo | `/reports/hub-profit`, `/reports/stall-revenue`, `/reports/lot-profit`, `/reports/shrinkage` | T15 đến T18 |
| Danh mục | `/catalog/stalls`, `/catalog/staff`, `/catalog/products`, `/catalog/suppliers` | T19 đến T22, H01 đến H04, H15, H16, N03 |
| Hệ thống | `/notifications`, `/activity`, `/settings`, `/team`, `/team/{id}/permissions` | T23 đến T27, H12, H17, H19 đến H21 |

- [ ] Viết controller cho từng nhóm, kèm test quyền: không quyền, chỉ xem, ngoài phạm vi sạp, không có quyền giá vốn.
- [ ] Người không có quyền giá vốn: máy chủ không trả giá vốn và lợi nhuận đầu mối, không chỉ ẩn cột.

### 3.4 Giao diện Vue

- [ ] Biến màu và kiểu chữ theo mục 5 của `THIET_KE_GIAO_DIEN_CRM.md` (xanh `#0D8558`, nền `#F3F6F4`, Inter, số cùng bề rộng).
- [ ] Khung: thanh bên 240px, thanh trên 56px có tìm chức năng (Ctrl K), menu Tạo mới, bảng thông báo.
- [ ] Thành phần dùng chung: bảng, phân trang, thẻ tab có số đếm, hàng bộ lọc, dải chỉ số, nhãn trạng thái, ô mã sạp, ô chọn có tìm kiếm, ô chọn khoảng ngày, ô nhập tiền, hộp thoại, ngăn kéo, hộp xác nhận ba mức, thông báo ngắn, trạng thái trống, đang tải, lỗi, không có quyền.
- [ ] Trang Đăng nhập (T01), Tổng quan (T02).
- [ ] Phiếu nhập: danh sách, form tạo và sửa (đi bằng bàn phím, Tab và Enter), chi tiết theo năm trạng thái.
- [ ] Các trang còn lại theo bảng ở mục 3.3.
- [ ] 23 hộp xác nhận X01 đến X23.
- [ ] Chuyển động theo mục 6 của tài liệu thiết kế; tắt khi máy bật giảm chuyển động.

### 3.5 Kiểm tra cuối

- [ ] `php artisan test`, `vendor/bin/pint`, `vendor/bin/phpstan analyse`.
- [ ] `npm run types:check`, `npm run build`.
- [ ] Mở từng trang trên trình duyệt, so với bộ mẫu.
- [ ] Chạy migration trên MySQL. Tới giờ mới chạy trên SQLite, vì tài khoản `root` không mật khẩu trong `.env.example` bị MySQL trên máy này từ chối.
- [ ] Cập nhật `backend/docs/api-app-sap.md`: `revision` khi nhận hàng, các mã lỗi `RECEIPT_CHANGED`, `RECEIPT_CANCELLED`, `SHIFT_NOT_DUE`, `SHRINK_NOTE_REQUIRED`, và quy tắc khóa giá báo mới.

## 4. Quyết định đã chọn trong lúc làm

Ghi lại để phần làm tiếp giữ đúng hướng. Mục nào chưa hợp ý thì đổi trước khi làm tiếp.

- **Vai trò:** `admin` là chủ đầu mối, `wholesale_staff` là nhân viên đầu mối, `stall_staff` là nhân viên sạp.
- **Khóa quyền (15 mục):** `receipts`, `stock`, `adjustments`, `sales`, `shifts`, `customers`, `payables`, `reports_stall`, `reports_hub`, `cat_stalls`, `cat_staff`, `cat_products`, `cat_suppliers`, `notifications`, `activity`. Bốn mục chỉ có mức xem: `sales`, `reports_stall`, `reports_hub`, `activity`. Hai mục cần quyền giá vốn: `payables`, `reports_hub`.
- **Giá nằm ở đâu:** dòng phiếu giữ giá báo và giá vốn, lô giữ bản sao. Sửa giá thì ghi cả hai nơi.
- **Khoản đã trả nhà cung cấp:** có dòng trong `supplier_payments` là đã trả. Bỏ đánh dấu thì xóa dòng và ghi nhật ký.
- **Hoàn tất phiếu:** phiếu phải ở Đã nhận hàng, mọi dòng đủ giá báo và giá vốn. Dòng không về hàng phải xóa trước.
- **Điều chỉnh tồn:** nhập số chênh theo quy cách của lô (thùng, bịch), hệ thống đổi ra đơn vị gốc.
- **Mã phiếu:** `PN-ddmmyy-nn`, đánh số theo ngày nhập. Mã lô lấy từ mã phiếu và thứ tự dòng.
- **Quy tắc chốt ca chặt hơn plan một điểm:** plan ghi "mỗi ngày chốt một lần" và "ca mang ngày lúc nó mở". Tôi suy ra ca mang ngày hôm nay thì chưa chốt được trong hôm nay. Nếu app cần cho chốt ca ngay trong ngày đầu dùng thì phải nới quy tắc này.

## 5. Cách làm tiếp

Mã nguồn nằm ở kho https://github.com/phamtuyennasani/ClaudeMarket, nhánh `main`. Ở máy khác: `git clone` kho này, rồi tạo `backend/.env` từ `.env.example` (tệp `.env` không nằm trong kho).

Cài và chạy:

```bash
cd backend && composer install && npm install
```

```bash
php artisan test
```

Dựng lại cơ sở dữ liệu sau khi đổi migration:

```bash
php artisan migrate:fresh --seed
```

Mở phiên Claude Code mới trong thư mục `ClaudeMarket` rồi gõ: "đọc TIEN_DO_CRM.md và làm tiếp từ mục 3.1".

## 6. Lưu ý

- Hai tệp `PLAN_CRM_FLUTTER.md` và `PLAN_CRM_FLUTTER_V2.md` không còn ở thư mục gốc `ClaudeMarket`. Bản V2 đang nằm trong `ClaudeMarket-thiet-ke-081226/`. Tôi không xóa hay di chuyển hai tệp này.
- Mật khẩu tài khoản mẫu lấy từ biến `MARKET_DEMO_PASSWORD` trong `.env`, để trống thì seeder tạo mật khẩu ngẫu nhiên và in ra một lần. Mã nguồn không ghi sẵn mật khẩu.
