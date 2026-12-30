# Tiến độ dựng CRM chợ đầu mối

- **Cập nhật:** 19/12/2026, CRM có nút "App vựa" tải bản APK mới nhất và báo thương lái khi có bản dựng mới; thư mục tải trên máy chủ chỉ giữ bản mới nhất (mục 2.63; commit `2a4f0b9`, đã lên VPS, APK bản dựng số 10 đang phát; VPS đã có timer systemd chạy `schedule:run` mỗi phút, xem cuối mục 2.63). Trước đó: 18/12/2026, app sạp: đang phóng to mã QR chuyển khoản mà tiền về thì hộp phóng to tự đóng để thấy ngay khung đã nhận tiền (mục 2.62; commit `c003d2f`, đã có trong APK bản dựng số 10 trên VPS). Trước đó: 18/12/2026, chọn vựa ở Tổng quan vựa và Tổng quan thương lái đổi từ hàng nút sang ô chọn gõ tìm được (mục 2.61; đã lên VPS qua deploy-crm, commit `8908e48`). Trước đó: 18/12/2026, mục Công nợ có thêm trang Phiếu chi (mã chi tự sinh, loại chi chọn hoặc thêm mới, số tiền, ghi chú, một ảnh chứng từ, có bộ lọc) và Tổng quan thương lái có ô Tổng chi (mục 2.60; đã lên VPS qua deploy-crm, commit `77a8eb7`, migrate đã chạy). Trước đó: 18/12/2026, app sạp hiện ghi chú của phiếu nhập và ghi chú thương lái ghi cho từng dòng, CRM hiện đủ ghi chú của thương lái và của vựa ở mọi trạng thái phiếu (mục 2.59; chưa lên VPS, chưa dựng APK). Trước đó: 18/12/2026, bật, tắt chatbot Mầm bằng `MARKET_CHATBOT` trong `.env` (mục 2.58; chưa lên VPS). Trước đó: 17/12/2026, thêm khách sỉ nhập được nợ ban đầu ở CRM và app sạp (mục 2.57; chưa lên VPS, chưa dựng APK). Trước đó: 12/12/2026, hướng dẫn từng bước cho người mới dùng CRM: phần giới thiệu tự mở lần đầu đăng nhập, mỗi trang có hướng dẫn riêng ở lần đầu mở, xem lại ở menu Trợ giúp (mục 2.45; commit `c378d52`, đã lên VPS); cùng ngày thông báo đẩy tới trình duyệt cho người dùng CRM: đã cài CRM thành ứng dụng, chưa mở vẫn nhận thông báo sạp nhận hàng, chốt ca (mục 2.44; đã khai Web app "CRM" trong Firebase CrmMarket, nhận thông báo thật trên Chrome ở máy phát triển, VPS đã có mã và cấu hình, chờ người dùng bật thử); cùng ngày tạm tắt chức năng Nhân viên đầu mối, bật lại bằng `MARKET_WHOLESALE_STAFF=true` trong `.env` (mục 2.43); cùng ngày trang lỗi riêng cho 403, 404, 429, 500, 502, 503; gõ đường dẫn vào mục không có quyền thì hiện trang 403 kèm lý do (mục 2.42); cùng ngày sửa lỗi 502 khi tải lại trang CRM do header `Link` quá lớn, rà cả 60 đường dẫn GET trên VPS (mục 2.41); cùng ngày nâng giới hạn tải lên của nginx trên VPS từ 20 MB lên 256M để nhận video 200 MB, PHP đã sẵn 256M (mục 3.6). Trước đó: 11/12/2026, tự dọn phiên và cache trong storage theo lịch để đỡ tốn inode của hosting (mục 2.40); cùng ngày rà lại chống DDoS lượt hai: chặn lệnh chưa đăng nhập trước khi mở phiên, giới hạn trang CRM chạy trước bước kiểm đăng nhập, lỗi nghiệp vụ không ghi log, dọn bảng cache, giới hạn đăng nhập theo địa chỉ mạng, giới hạn lệnh nặng (mục 2.39); cùng ngày rà và vá chống DDoS, tấn công: giới hạn tần suất cho API, trang CRM và tải tệp, header bảo vệ trình duyệt, đọc đúng địa chỉ người dùng sau proxy, giới hạn ảnh mỗi dòng phiếu nhận, dọn bảng phình (mục 2.38); cùng ngày CRM và app sạp ghi "bán lúc mất mạng", "thu lúc mất mạng" cho đơn và lần thu gửi bù (mục 2.37); cùng ngày báo cáo Doanh thu sạp hiện chi phí phát sinh, tiền thực tế và lợi nhuận sau phát sinh như Tổng quan (mục 2.36); cùng ngày đổi tên hiển thị ClaudeMarket thành Sạp Rau Củ (mục 2.35); cùng ngày favicon lá xanh và cài CRM thành ứng dụng (PWA) (mục 2.34); cùng ngày Tổng quan trừ chi phí phát sinh của sạp vào tiền thực tế và lợi nhuận sạp (mục 2.32), biểu đồ Dòng tiền nhiều đường (mục 2.33); cùng ngày phím tắt theo nhóm cho các chức năng CRM: G rồi phím để mở trang, Ctrl hoặc ⌘ + chữ để tạo mới, Ctrl+Shift+S thu gọn thanh bên (mục 2.31); cùng ngày công tắc bật, tắt thông báo đẩy ở màn Tài khoản của app (mục 2.30); cùng ngày sửa lỗi CRM không gửi được phiếu nhập cho sạp (mục 2.29); cùng ngày thông báo đẩy qua Firebase cho app Android: CRM gửi, app nhận, mọi thông báo trong hộp thư của nhân viên sạp hiện lên máy (mục 2.28), đã cài dự án Firebase CrmMarket và thử thật trên máy ảo; cùng ngày mọi ô chọn của CRM gõ tìm được, bỏ hết `<select>` của trình duyệt (mục 2.27); cùng ngày phím tắt CRM hiển thị theo máy, Mac là ⌘K và Return (mục 2.26); cùng ngày thanh bên CRM thu gọn có tooltip tên mục (mục 2.25); cùng ngày CRM có thẻ báo mất mạng và có mạng lại ở góc dưới bên trái (mục 2.24); trước đó cùng ngày app sạp làm được thêm khi mất mạng: thêm khách, sửa và bỏ giao dịch chưa gửi, xem đơn trong ca và sổ nợ, làm mới bản chụp định kỳ (mục 2.21); trước đó cùng ngày mã hóa dữ liệu app lưu trên máy (mục 2.20), cùng ngày vá bảo mật, gom đường dẫn API của app và làm xong các mục còn dở trước khi làm thông báo đẩy (mục 2.19). Trước đó: thêm đầu mối xác nhận ca (mục 2.11), sau khi xong mục 3.4 (giao diện Vue, đã soát với bộ mẫu trên trình duyệt), sửa ba điểm tester báo ở CRM (mục 2.9) và chín điểm ở API app sạp (mục 2.10).
- **Căn cứ:** `ClaudeMarket-thiet-ke-081226/PLAN_CRM_FLUTTER_V2.md` (plan), `THIET_KE_GIAO_DIEN_CRM.md` (73 màn hình), `crm-design/project/*.dc.html` và bản xuất một tệp `crm-design/Mau-giao-dien-CRM-cho-dau-moi.html` (bộ mẫu, là chuẩn khi lệch với tài liệu).
- **Mã nguồn:** `backend/` (Laravel 13, Inertia 3, Vue 3, TypeScript, Tailwind 4).

## 1. Tóm tắt

| Phần | Tình trạng |
|---|---|
| API cho app sạp (49 đường dẫn `/api/v1`) | Xong, có test |
| CRM, tầng dữ liệu, dịch vụ và quy tắc nghiệp vụ | Xong, có test (mục 2.2 đến 2.5) |
| CRM, đăng nhập và khung web | Xong, có test (mục 2.6) |
| CRM, controller và đường dẫn web (74 đường dẫn `crm.*`) | Xong, có test (mục 2.7) |
| CRM, giao diện Vue (29 trang, hộp thoại, ngăn kéo, 23 hộp xác nhận) | Xong, đã mở từng trang trên trình duyệt và so với bộ mẫu (mục 2.8) |
| App Flutter (`app_sap/`) | Giao diện điện thoại và tablet xong theo Figma (45 + 43 khung), đã nối API `/api/v1` cho mọi màn. Vân tay và khuôn mặt dùng `local_auth` thật, bán, thu nợ và thêm khách được khi mất mạng. Thông báo đẩy trên Android chạy thật với dự án Firebase CrmMarket (mục 2.28); iOS chưa có |

Kết quả kiểm tra lúc dừng:

- `php artisan test`: bộ test có **384 bài**. Lần chạy sáng 12/12/2026 trên máy này (sau mục 2.43): **384 bài đạt** (6.892 phép kiểm). Lần chạy tối 11/12/2026 trên máy này (sau mục 2.40): **354 bài đạt** (6.828 phép kiểm); 11 bài còn lại (`PushNotificationTest` và một bài ở `SystemPagesTest`) dừng ở `openssl_pkey_export(): Cannot get key from parameter 1` vì PHP của máy không tạo được khóa OpenSSL lúc đó, không do thay đổi mới. Lần chạy trước cùng ngày: 339 trên 339 đạt (6.008 phép kiểm).
- `vendor/bin/pint --test`: sạch.
- `vendor/bin/phpstan analyse --memory-limit=1G`: 0 lỗi. Chạy không kèm `--memory-limit` thì phpstan hết bộ nhớ ở 128M (lệnh `composer types:check` cũng vậy).
- `npm run types:check`: sạch. `npx vp lint resources/js`: sạch. `npm run build`: dựng được.
- App sạp: `flutter analyze` sạch, `flutter test` **874 bài đạt**, gồm bài mới "máy chủ báo gửi quá nhanh (429)" ở `test/features/offline_test.dart` (11/12/2026, mục 2.38).
- `npm run check`: còn báo định dạng của `docs/api-app-sap.md` (có từ trước, chưa đụng tới vì tệp này sẽ viết lại ở mục 3.5).

Các thay đổi của mục 3.1 đến 3.4 đã commit lên main.

## 2. Đã làm xong

### 2.1 API app sạp (làm từ trước)

- Đăng nhập bằng số điện thoại, bán hàng, sửa đơn, trả hàng, nhận hàng, giá báo, tồn, khách sỉ và công nợ, ca và chốt ca, báo cáo, thông báo.
- Tài liệu bàn giao cho Flutter: `backend/docs/api-app-sap.md`. Đã có các thay đổi ở mục 2.3, 2.10 và 2.19.

### 2.2 Tầng dữ liệu cho CRM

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
| Migration mới `2026_12_08_100500_create_market_notification_dispatches_table.php` | `market_notification_dispatches`: mỗi cặp loại nhắc và đối tượng (ca, phiếu) một dòng, để lệnh chạy theo lịch không gửi trùng |

Mô hình mới: `Supplier`, `StockAdjustment`, `SupplierPayment`, `Announcement`, `Setting`. Đã bổ sung quan hệ cho `Receipt`, `ReceiptLine`, `Lot`, `Stall`, `User`.

### 2.3 Quy tắc nghiệp vụ đã chỉnh theo plan V2

| Điểm lệch báo trước đó | Đã sửa | Có test |
|---|---|---|
| Sạp chốt ca nhiều lần một ngày | Ca mang ngày hôm nay thì hôm sau mới chốt (`SHIFT_NOT_DUE`) | Có |
| Hao hụt không bắt ghi chú | Lô có hao hụt phải có ghi chú (`SHRINK_NOTE_REQUIRED`) | Có |
| Giá báo khóa cứng | Sạp sửa được tới khi dòng có giá vốn; chưa có giá báo thì vẫn nhập lần đầu | Có |
| Ca tự nhảy ngày khi có đơn | Từ 25/12/2026: ca mở ngày nào mang ngày đó tới khi chốt, chốt xong mới sinh ca kế tiếp | Có |
| Sạp thấy phiếu đã hủy | Sạp không thấy phiếu nháp và phiếu hủy; mở phiếu hủy trả `RECEIPT_CANCELLED` | Có |
| Không kiểm phiếu đã đổi lúc sạp nhận | App gửi `revision`, lệch thì trả `RECEIPT_CHANGED` | Có |
| Chưa tự xóa ảnh, video sau 2 tháng | Lệnh `market:prune-receipt-media` chạy 02:00 mỗi ngày, xóa cả tệp lẫn dòng dữ liệu | Có |
| `MarketDemoSeeder` tạo nợ đầu kỳ | Viết lại, mọi số bắt đầu từ 0 (mục 2.5) | Có |

Lưu ý về ca rỗng (đổi ngày 25/12/2026 theo yêu cầu người dùng): ca không còn lấy ngày của giao dịch đầu tiên. Vựa bán đêm, sáng hôm sau mới nhận hàng và nhập đơn, nên quy tắc cũ làm ca 24/12 của G21 nhảy sang 25/12 và không chốt được. Vựa nghỉ nhiều ngày thì ca vẫn mang ngày cũ, chốt ca đó trước khi bán lại. Giờ chuyển ngày chỉ còn dùng cho vựa 2 ca.

Hai điểm còn lệch ghi ở đây trước kia (sửa đơn chưa thêm được dòng mới, giảm đơn chưa cấn vào tổng nợ của khách) đã sửa ở mục 2.10.

### 2.4 Dịch vụ CRM (đã có test)

| Tệp | Việc |
|---|---|
| `app/Services/Crm/CrmAccess.php` | 15 chức năng, ba mức quyền, quyền giá vốn, phạm vi sạp, ba mẫu Thủ kho, Kế toán, Chỉ xem |
| `app/Services/Crm/ReceiptAdminService.php` | Lưu nháp, sửa, gửi, hủy, nhận thay, xác nhận thiếu, xóa dòng không về, nhập ba giá tại chỗ, hoàn tất; ghi lịch sử và báo cho sạp |
| `app/Services/Crm/PayableService.php` | Khoản phải trả theo phiếu và nhà cung cấp, đánh dấu trả nhiều khoản, bỏ đánh dấu kèm lý do |
| `app/Services/Crm/AdjustmentService.php` | Điều chỉnh tồn theo lô; chặn khi phiếu đã hoàn tất hoặc khoản đã trả |
| `app/Services/Notifier.php` | Gửi thông báo tới đầu mối (theo phạm vi sạp) và tới nhân viên một sạp |
| `app/Support/MarketSettings.php` | Bảy cài đặt của trang Cài đặt, có giá trị mặc định |
| `app/Http/Middleware/EnsureCrmUser.php`, `EnsureCrmAccess.php` | Chặn tài khoản không dùng CRM; kiểm quyền theo chức năng. Đã đăng ký thành `crm` và `crm.can` (mục 2.6) |
| `app/Exceptions/DomainException.php` | Với form Inertia thì quay lại trang kèm câu báo lỗi, không trả JSON |

Ba lỗi thật tìm ra lúc viết test, đã sửa:

- `ReceiptAdminService::save`: sửa phiếu có sẵn mà không kiểm phạm vi sạp của chính phiếu đó. Nhân viên ngoài phạm vi có thể sửa phiếu của sạp khác bằng cách gửi mã sạp mình được gán. Giờ kiểm cả sạp cũ lẫn sạp mới.
- `ReceiptAdminService::save`: sửa phiếu đang chờ sạp nhận thì chỉ kiểm lỏng như phiếu nháp, nên phiếu đã gửi có thể bị lưu thiếu dữ liệu. Giờ kiểm chặt như lúc gửi.
- `ReceiptService`: sạp gọi nhận hàng hoặc nhập giá báo trên phiếu nháp thì nhận `RECEIPT_NOT_WAITING`, tức để lộ là phiếu có tồn tại. Giờ trả `RECEIPT_NOT_FOUND` 404, giống lúc xem phiếu. Đầu mối nhận thay thì không bị ảnh hưởng.

Điểm cần nhớ khi làm 3.3: các dịch vụ chỉ tự kiểm **phạm vi sạp**. Mức quyền theo chức năng (xem hay thao tác) là việc của middleware `crm.can` và controller.

### 2.5 Phần làm ở mục 3.1

| Tệp | Việc |
|---|---|
| `app/Services/Crm/TodoService.php` | Số đếm và danh sách năm nhóm việc: phiếu chờ sạp nhận, phiếu nhận thiếu chờ xác nhận, quá hạn giá báo, thiếu giá vốn, sạp chưa chốt ca. Theo phạm vi sạp; nhóm nào không có quyền thì ẩn; nhóm thiếu giá vốn cần quyền giá vốn. Dùng cho Tổng quan, thanh bên, thông báo |
| `app/Services/Crm/HubProfitService.php` | Lợi nhuận đầu mối theo lô: (giá báo − giá vốn) × số thực nhận sau điều chỉnh. Lô thiếu một trong hai giá thì lợi nhuận là `null` ("thiếu giá") và không cộng vào tổng. Có tổng theo sạp, theo ngày, bộ lọc; không có quyền thì `HUB_PROFIT_FORBIDDEN` |
| `app/Services/Crm/ScheduledNotificationService.php` | Bốn loại nhắc, mỗi đối tượng chỉ gửi một lần |
| `app/Console/Commands/*.php` | `market:remind-shift-close`, `market:alert-unclosed-shifts`, `market:remind-bao-prices`, `market:alert-overdue-bao-prices`, `market:prune-receipt-media` |
| `routes/console.php` | Bốn lệnh nhắc chạy mỗi phút và tự kiểm giờ theo trang Cài đặt (đổi giờ không phải sửa lịch); lệnh xóa ảnh, video chạy 02:00 |
| `app/Listeners/RecordCrmLogin.php` | Ghi `last_login_at`, `last_login_device = web` khi chủ hoặc nhân viên đầu mối đăng nhập CRM |
| `app/Http/Controllers/Api/V1/AuthController.php` | Ghi `last_login_at` và tên thiết bị (cắt còn 30 ký tự) khi app sạp đăng nhập thành công |
| `database/seeders/MarketDemoSeeder.php` | Viết lại: nhà cung cấp, giá vốn, chủ đầu mối và ba nhân viên theo ba mẫu quyền, phiếu ở đủ sáu trạng thái, một khoản đã trả nhà cung cấp, một lần điều chỉnh tồn; bỏ nợ đầu kỳ và tồn đầu kỳ tạo tay |

Test mới (78 test): thư mục `tests/Feature/Crm/` có `CrmAccessTest`, `ReceiptAdminServiceTest`, `PayableServiceTest`, `AdjustmentServiceTest`, `TodoServiceTest`, `HubProfitServiceTest`, `ScheduledCommandsTest`, `LoginTrackingTest`, dùng chung `CrmTestCase`. Bổ sung vào `Api/ShiftTest`, `Api/ReceiptTest`, `Api/DemoSeederTest`.

Để lệnh theo lịch chạy thật trên máy chủ, cần một dòng cron gọi `php artisan schedule:run` mỗi phút.

### 2.6 Phần làm ở mục 3.2

| Tệp | Việc |
|---|---|
| `config/fortify.php` | Tên đăng nhập là `phone`; trang sau đăng nhập là `/`; đăng xuất về `/login`; danh sách tính năng để rỗng (không đăng ký, quên mật khẩu, xác minh email, 2FA, passkey) |
| `app/Providers/FortifyServiceProvider.php` | Tra tài khoản theo số điện thoại đã chuẩn hóa (`0901 555 001`, `+84 901 555 001` đều ra một số). Chỉ nhận chủ đầu mối và nhân viên đầu mối đang hoạt động. Giới hạn 5 lần thử một phút cho mỗi số trên mỗi địa chỉ mạng |
| `routes/web.php` | Nhóm `auth` + `crm`, tên route `crm.*`. Mới có `/` (`crm.dashboard`) là trang khung của Tổng quan |
| `bootstrap/app.php` | Đăng ký `crm` (`EnsureCrmUser`) và `crm.can` (`EnsureCrmAccess`) |
| `app/Http/Middleware/HandleInertiaRequests.php` | Chia sẻ `auth.user` (mã, tên, số điện thoại, vai trò, tên vai trò, có phải chủ), `auth.can` (mức 0, 1, 2 của 15 chức năng), `auth.sees_cost`, `auth.stalls`, `nav.todo` (số việc chờ theo nhóm), `nav.unread_notifications`, `flash.success`, `flash.error`. Trang đăng nhập nhận các mục này là `null` |
| `resources/js/pages/auth/Login.vue` | Form số điện thoại, mật khẩu, ghi nhớ đăng nhập, chữ tiếng Việt. Bố cục theo mẫu T01 làm ở mục 3.4 |
| `resources/js/pages/crm/Dashboard.vue`, `crm/Forbidden.vue` | Trang khung Tổng quan và trang "chưa được cấp quyền" (middleware `crm.can` trả trang này kèm mã 403) |
| `resources/js/types/auth.ts`, `types/global.d.ts`, `lib/flashToast.ts` | Kiểu của dữ liệu chia sẻ; câu báo `success` và `error` hiện thành thông báo ngắn sau mỗi lần chuyển trang |

Câu báo lỗi khi đăng nhập:

| Trường hợp | Câu báo |
|---|---|
| Sai số điện thoại hoặc mật khẩu | "Số điện thoại hoặc mật khẩu không đúng." |
| Nhân viên sạp, mật khẩu đúng | "Tài khoản này dùng cho app của sạp, không đăng nhập CRM được." |
| Tài khoản bị khóa, mật khẩu đúng | "Tài khoản đã bị khóa. Hãy báo chủ đầu mối." |
| Quá 5 lần một phút | "Nhập sai nhiều lần. Chờ 60 giây rồi thử lại." |

Lý do bị từ chối chỉ nói ra khi mật khẩu đã đúng, để người lạ không dò được số nào có tài khoản.

Đã xóa của bộ khởi tạo: trang `Welcome`, `Dashboard`, `auth/Register`, `ForgotPassword`, `ResetPassword`, `VerifyEmail`, `TwoFactorChallenge`, `ConfirmPassword`, `settings/*`; các thành phần 2FA, passkey, xóa tài khoản, đổi giao diện; `Settings\ProfileController`, `Settings\SecurityController`, bốn form request, `Actions/Fortify`, `app/Concerns`, `routes/settings.php`; test tương ứng.

Phần 2FA và passkey còn giữ lại của bộ khởi tạo (hai migration, hai trait trên `User`, hai gói npm) đã gỡ ngày 11/12/2026, xem mục 2.19.

Test mới (34 test): `tests/Feature/Auth/AuthenticationTest` (14), `tests/Feature/Crm/CrmMiddlewareTest` (11), `tests/Feature/Crm/SharedPropsTest` (9), dùng chung `CrmWebTestCase`. Test controller ở mục 3.3 nên kế thừa `CrmWebTestCase` và gọi `signIn($user)`.

### 2.7 Phần làm ở mục 3.3

Mọi controller của CRM nằm ở `app/Http/Controllers/Crm/`, kế thừa `CrmController` (lấy người dùng, phân trang, ô lọc sạp và ngày trên thanh địa chỉ, ô chọn sản phẩm và nhà cung cấp). Quyền theo chức năng gắn ở `routes/web.php` bằng `crm.can`; phạm vi sạp và quyền giá vốn kiểm trong controller và tầng dịch vụ trên từng chứng từ.

| Tệp | Việc |
|---|---|
| `Crm/DashboardController` | T02: lọc khoảng ngày và sạp, so với kỳ trước dài bằng kỳ này. Mỗi khối (bán hàng, lợi nhuận đầu mối, phiếu, khách nợ, nợ nhà cung cấp, nhật ký) là `null` khi người xem không có quyền ở mục đó |
| `Crm/ReceiptController` | T03 danh sách có số đếm theo trạng thái; T04 tạo và sửa; T05 chi tiết kèm lịch sử, khoản nhà cung cấp, bảng `can` cho biết nút nào được bấm; hủy, nhận thay (H14), xác nhận thiếu (H06), xóa dòng không về, nhập giá tại chỗ, hoàn tất (H07); xem ảnh và video (H13) |
| `Crm/StockController`, `AdjustmentController` | T06 tồn theo sạp và sản phẩm, N01 chi tiết lô qua `?lot=`, thẻ Tồn đã chốt, đổi giá bán mặc định thay sạp (có báo sạp); T07 và H05 điều chỉnh tồn |
| `Crm/SaleController`, `ShiftController` | T08, T09 chỉ xem, N02 qua `?sale=`; T10, T11, H11 chốt ca thay qua `?close=` (không gửi dòng nào thì lấy tồn trên sổ) |
| `Crm/CustomerController`, `PayableController` | T12, T13, H18; T14, H09, H10 |
| `Crm/ReportController` | T15 đến T18 |
| `Crm/Catalog/*` | T19 sạp (H01, H15), T20 nhân viên sạp (H02, H03, H16), T21 sản phẩm và quy cách (N03), T22 nhà cung cấp (H04) |
| `Crm/System/*` | T23 thông báo và soạn thông báo chung (H12), T24 nhật ký, T25 cài đặt và đổi mật khẩu chủ (H17), T26 nhân viên đầu mối (H19 đến H21), T27 phân quyền |
| `app/Http/Presenters/CrmPresent.php` | Dựng dữ liệu cho trang CRM. Giá vốn và lợi nhuận đầu mối chỉ có khi nơi gọi truyền `$cost` bật |
| `app/Services/Crm/StallReportService.php` | Số liệu bán hàng theo kỳ: tổng, theo ngày, theo sạp, theo ca, theo sản phẩm, theo khách. Tổng quan và báo cáo Doanh thu sạp dùng chung |
| `app/Services/Crm/AccountService.php` | Số điện thoại đăng nhập không trùng trên toàn hệ thống, đặt lại mật khẩu, khóa và mở khóa; thu hồi token của app, máy nhận thông báo đẩy và phiên web |
| `app/Services/CustomerService.php` | Thêm và sửa khách sỉ, tách từ `Api/V1/CustomerController` để app và CRM dùng chung một luật |
| `lang/vi/validation.php`, `config/app.php` | Câu báo lỗi nhập liệu bằng tiếng Việt; ngôn ngữ đặt cứng là `vi` |
| `resources/js/pages/crm/**` | 26 trang tạm (chỉ có tiêu đề) để test chạy được; giao diện thật đã viết ở mục 3.4 (mục 2.8) |

Tên dữ liệu mỗi trang nhận (để viết giao diện ở mục 3.4) xem trong lời gọi `Inertia::render` của từng controller.

Những điểm cần nhớ khi viết giao diện:

- **Ngăn kéo mở bằng tham số trên thanh địa chỉ:** `/stock?lot=ID` trả thêm `lot`, `/sales?sale=ID` trả thêm `sale`, `/shifts?close=ID` trả thêm `closing` (bảng đếm). Đóng ngăn kéo thì bỏ tham số.
- **Dữ liệu chỉ tải khi hỏi:** `products` ở `/stock` và `lots` ở `/adjustments` là `Inertia::optional`, gọi `router.reload({ only: [...] })` khi mở ô chọn.
- **Lỗi nghiệp vụ** (ví dụ phiếu chưa đủ giá) quay về trang trước với `flash.error` và `errors.domain`; lỗi nhập liệu nằm ở `errors.<tên ô>`.
- **Thanh trên:** `GET /notifications/recent` trả JSON năm thông báo chưa đọc mới nhất cho bảng thả xuống.
- **Phân trang:** các danh sách dài trả `{ data, meta: { current_page, last_page, per_page, total } }`.

Quyền giá vốn được kiểm ở máy chủ, có test cho từng nơi: chi tiết phiếu, form sửa phiếu, tồn kho, chi tiết lô, lợi nhuận theo lô, danh mục nhà cung cấp, Tổng quan, lịch sử phiếu và Nhật ký (dòng "nhập giá vốn", "đánh dấu đã trả" không trả về cho người không có quyền). Người không có quyền giá vốn gửi giá vốn lên thì bị từ chối; sửa phiếu thì giá vốn đang có được giữ nguyên.

Test mới (71 test) trong `tests/Feature/Crm/`: `DashboardPageTest` (5), `ReceiptPagesTest` (14), `StockPagesTest` (9), `StallActivityPagesTest` (8), `DebtPagesTest` (6), `ReportPagesTest` (5), `CatalogPagesTest` (11), `SystemPagesTest` (11), `PageFiltersTest` (2). `CrmWebTestCase` có thêm `act($method, $uri, $data)` để gửi thao tác ghi như trình duyệt chạy Inertia, và `sell()` để tạo đơn mẫu.

### 2.8 Phần làm ở mục 3.4

Giao diện viết theo bộ mẫu và đã so từng màn hình với bản xuất `ClaudeMarket-thiet-ke-081226/crm-design/Mau-giao-dien-CRM-cho-dau-moi.html` bằng ảnh chụp rộng 1440px: 37 trang và trạng thái của ứng dụng, 21 hộp thoại và ngăn kéo, trang không có quyền, trạng thái lỗi trong hộp thoại. Riêng H13 Xem ảnh và video chưa mở được trên trình duyệt vì dữ liệu mẫu không có ảnh. Liên kết bản thiết kế trên claude.ai không mở được từ phiên làm việc (bị từ chối truy cập), nên bản xuất này là chuẩn đối chiếu.

Các luồng ghi dữ liệu đã chạy thử trên trình duyệt với cơ sở dữ liệu tạm: thêm sạp, thêm nhân viên sạp, khóa và mở khóa, sửa sản phẩm và quy cách, thêm nhà cung cấp, gửi thông báo chung, đánh dấu và bỏ đánh dấu đã trả, lưu cài đặt, thêm nhân viên đầu mối và lưu quyền, sửa khách sỉ, nhập giá tại chỗ trên phiếu, nhận hàng thay có dòng thiếu, xác nhận phiếu thiếu, hoàn tất phiếu, hủy phiếu, điều chỉnh tồn, chốt ca thay.

| Tệp (trong `resources/`) | Việc |
|---|---|
| `css/app.css` | Biến màu, chữ Inter, số cùng bề rộng; các lớp dùng chung `crm-panel`, `crm-btn-*`, `crm-input`, `crm-field`, `crm-filters`, `crm-table`, `crm-stats`, `crm-details`, `crm-note-*`, `crm-seg`, `crm-skeleton`; chuyển động tắt khi máy bật giảm chuyển động |
| `js/layouts/app/CrmLayout.vue`, `js/components/crm/shell/*` | Khung: thanh bên 240px có số việc chờ, thanh trên 56px có tìm chức năng (Ctrl K), menu Tạo mới, chuông thông báo, trợ giúp, đăng xuất (X16) |
| `js/components/crm/*` | 26 thành phần dùng chung: `PageHeader`, `StatStrip`, `TabBar`, `FilterField`, `SearchInput`, `Segmented`, `StallSelect`, `Combobox`, `DateField`, `DateRange`, `MoneyInput`, `PasswordField`, `Field`, `Modal`, `Drawer`, `ConfirmHost`, `DetailList`, `StatusBadge`, `StallCode`, `Pagination`, `EmptyState`, `Banner`, `BarChart`, `LineChart`, `ActivityFeed`, `ReportFilters` |
| `js/components/crm/dialogs/*` | Hộp dùng ở nhiều trang: `CustomerDialog` (H18), `PasswordDialog` (H03, H20), `LockDialog` (H16, H21), `PayDialog` (H09) |
| `js/composables/*` | `useAction` (gửi thao tác rồi ở lại trang, lỗi theo từng ô), `useConfirm` (hộp xác nhận ba mức, đủ X01 đến X23), `useFilters` (ô lọc ghi lên thanh địa chỉ), `useCrumbs` (đường dẫn có tên động), `usePasswordGuard` |
| `js/lib/*` | `format.ts` (tiền, số lượng, ngày, số điện thoại), `icons.ts`, `nav.ts` (cây thanh bên), `status.ts`, `notifications.ts`, `flashToast.ts` |
| `js/pages/auth/Login.vue`, `js/pages/crm/**` | 29 trang theo bảng ở mục 3.3 |

Controller được bổ sung dữ liệu để trang có đủ số như bộ mẫu (đều có test): dải chỉ số của Tồn kho, Ca, Công nợ nhà cung cấp, Sổ nợ khách; thẻ Chưa trả, Đã trả, Tất cả và ô tìm phiếu ở Công nợ nhà cung cấp; hao hụt của ca cộng theo đơn vị gốc (`shrink_units`) và giờ báo sạp chưa chốt (`alert_time`); `created_at` của sạp, `lots_count` của sản phẩm, `next_code` của nhà cung cấp, `sent_count` của thông báo, ô tìm `q` ở Nhật ký, lọc sản phẩm ở báo cáo Hao hụt. Bốn báo cáo mặc định xem 7 ngày gần nhất (trước là 30). Câu báo lỗi nhập liệu viết hoa chữ đầu ("Mã đã được dùng.") và gọi đúng tên ô nằm trong dòng của bảng ("Giá vốn tối đa ...", khai ở mục `attributes` của `lang/vi/validation.php`).

Quy ước khi sửa giao diện:

- Mỗi trang gồm `PageHeader`, một `section.crm-panel`, hàng lọc `div.crm-filters` với `FilterField`, bảng `crm-table`, `Pagination`.
- Màu nhãn trạng thái lấy từ `StatusBadge` (ok, teal, info, warn, amber, danger, violet, idle), không đặt màu riêng trong trang.
- Thao tác ghi đi qua `useAction().run(...)`; thao tác cần hỏi lại thì gọi `confirm({...})`.
- Hộp thoại biểu mẫu truyền `:errors` cho `Modal` để cuối hộp hiện dòng "Sửa N ô báo đỏ rồi bấm lại ..." như màn hình TT-LoiHopThoai.
- Tải lại một phần (`router.reload({ only })`) không hiện lại câu báo của lần trước.

Những chỗ cố ý khác bộ mẫu, cần đổi thì báo:

- **Khung:** tên ở đầu thanh bên lấy từ `APP_NAME`; chữ "Admin" của mẫu ghi là "đầu mối" hoặc "Chủ đầu mối". Hộp thoại cách mép trên `min(150px, 14vh)` thay vì 150px cố định, để vừa màn hình thấp.
- **Tổng quan:** các nút chọn kỳ tính lùi từ hôm nay.
- **Phiếu nhập:** ô lọc sạp ở danh sách chỉ hiện khi địa chỉ có `stall_id`; form ghi "lưu lúc HH:mm" và phiếu mới chưa có mã cho tới khi lưu; thanh các bước bỏ bước "Nhận thiếu hàng" khi phiếu không có dòng thiếu; ô giá tự lưu từng ô khi rời ô.
- **Đơn bán, khách trả hàng, ca:** danh sách đơn không có thẻ "Có trả hàng" và ô chọn "Khách"; trang trả hàng ghi tổng thành một dòng chữ; chi tiết ca giữ bảng "Bán theo lô trong ca" và thiếu vài cột của mẫu; danh sách ca để khoảng ngày "Tất cả".
- **Công nợ:** danh sách khách không có ô "Sắp xếp" và cột "Đơn ghi nợ gần nhất"; sổ nợ giữ hai nút "Xem đơn của khách", "Sửa khách".
- **Báo cáo:** bảng doanh thu theo ca chỉ liệt kê ngày có phát sinh, cột "Chưa thu" là nợ mới ghi trong kỳ; Lợi nhuận theo lô không có dải chỉ số và ô lọc sản phẩm; Hao hụt ghi "N ca có hao hụt" dưới mỗi sạp.
- **Danh mục:** trang Sạp không có ô tìm và vẫn hỏi lại khi sửa; trang Sản phẩm ẩn cột "Đơn vị bán" (suy từ tên quy cách), đơn vị gốc là ô gõ chữ, sản phẩm chưa dùng có nút thùng rác; ngừng và mở lại nhà cung cấp nằm trong hộp Sửa.
- **Hệ thống:** thẻ hộp thư tên "Gửi tới đầu mối", không có ô "chỉ chưa đọc" và cột người gửi; giờ ở Cài đặt chọn theo bước 30 phút, số điện thoại chủ chỉ đọc; trang Phân quyền lưu tên và số điện thoại cùng nút "Lưu quyền".

### 2.9 Sửa theo góp ý của tester (09/12/2026)

| Điểm | Đã sửa | Có test |
|---|---|---|
| Ô "Dung lượng video tối đa" ở Cài đặt không có tác dụng | Chỗ tải lên của app đọc `video_max_mb` từ `MarketSettings`; bỏ `market.media.video_max_kb` trong `config/market.php`. Lỗi `MEDIA_TOO_LARGE` kèm `meta.max_mb` | Có |
| Chưa giới hạn một video mỗi dòng | Dòng đã có video thì trả 409 `MEDIA_VIDEO_LIMIT`; ảnh không giới hạn | Có |
| Báo cáo cắt ở 2.000 dòng mà không báo | Lợi nhuận theo lô và Hao hụt gửi `truncated_at`, trang hiện dải vàng "Báo cáo chưa đủ". Giới hạn nằm ở `market.report_row_limit` (biến `MARKET_REPORT_ROW_LIMIT`, mặc định 2.000) | Có |

`docs/api-app-sap.md` đã thêm hai mã lỗi trên. Cùng ngày có hai chỉnh giao diện: ô chọn sạp dùng chung `Combobox` có ô tìm (bảng chọn đặt theo màn hình để không bị hộp thoại cắt), và thanh bên rộng 280px thay cho 240px của bộ mẫu theo yêu cầu.

Ba điểm tester báo thêm (thông báo khi Admin sửa giá báo lần hai, lịch sử sửa đơn trên CRM, chủ đầu mối quên mật khẩu) đã sửa ngày 11/12/2026, xem mục 2.19.

### 2.10 Sửa API app sạp theo góp ý của tester (09/12/2026)

Bảy điểm tester báo và hai lỗi tìm ra lúc dựng lại. Chỉ sửa API; CRM và cơ sở dữ liệu không đổi.

| Điểm | Đã sửa | Có test |
|---|---|---|
| Sản phẩm không khai quy cách hệ số 1 thì không bán theo đơn vị gốc được (plan 3.2) | `sale_options` của mọi lô luôn có một mục `is_base_unit`. Sản phẩm có quy cách hệ số 1 thì dùng quy cách đó, không có thì mục này có `packaging_id` là `null` và tên là đơn vị gốc. App gửi `by_base_unit: true` trên dòng bán | Có |
| Không sửa được hệ số trên dòng bán | Dòng bán nhận `unit_base_qty` khi bán theo quy cách khác quy cách nhập của lô (mục có `factor_editable`). Quy cách nhập của lô và đơn vị gốc không sửa hệ số, gửi số khác thì 422 `FACTOR_NOT_EDITABLE` | Có |
| Lựa chọn bán hiện sai khi hệ số của lô khác hệ số mặc định (tìm ra lúc dựng lại) | Mục quy cách nhập của lô lấy hệ số, giá gợi ý và số tối đa theo hệ số của lần nhập | Có |
| Hao hụt của lô tính cả phần đầu mối điều chỉnh | `GET /lots/{id}` tính trên số thực nhận sau điều chỉnh, như CRM | Có |
| Sạp không xem được lịch sử điều chỉnh của lô (plan 9) | Mọi lô có `adjusted_qty`; chi tiết lô có `net_received_qty` và `adjustments` (số trước, số chênh, số sau, ghi chú, người điều chỉnh, thời gian) | Có |
| Lợi nhuận theo lô trên app chưa đúng plan 11.1 | `profit_by_lot` trả mọi lô có bán trong khoảng (tới `market.report_row_limit`, vượt thì có `profit_by_lot_truncated_at`). Lô thiếu giá báo vẫn hiện với `profit` là `null` và `missing_bao_price`. Mỗi dòng có số còn lại và hao hụt của lô | Có |
| Sửa đơn chưa thêm được dòng mới | `PUT /sales/{id}`: dòng không có `id` là dòng thêm mới, gửi như dòng của `POST /sales`. Dòng mới lấy hàng sau khi dòng cũ trả phần giảm về lô | Có |
| Giảm đơn chỉ trừ nợ của chính đơn đó | Xử lý như trả hàng: đơn có ghi nợ thì cấn vào tổng nợ của khách, hết nợ mới trả tiền; đơn trả đủ thì trả tiền, nợ khác để nguyên. Kết quả có thêm `debt_offset_amount`; `debt_change` giờ là thay đổi nợ của khách | Có |
| Khách đã trả hết nợ thì sửa giảm đơn bị chặn (tìm ra lúc dựng lại) | Không còn nợ để cấn thì trả lại tiền mặt | Có |

Cách ghi sổ khi giảm đơn có ghi nợ, cần nhớ khi đọc `SaleService::update`:

- Dòng "Đơn ghi nợ" của đơn vẫn được viết lại theo nợ mới của đơn, như trước.
- Phần cấn vượt quá nợ của chính đơn là tiền khách đã trả cho đơn, nay chuyển sang trả nợ cũ: `paid_amount` của đơn giảm và hệ thống ghi một lần thu nợ gắn với đơn (như tiền dư lúc thanh toán). Tiền đã thu của ca không đổi.
- Còn hai trường hợp bị từ chối với `DEBT_WOULD_BE_NEGATIVE`, đều do khách đã trả nợ của đơn bằng một lần thu nợ riêng: phần phải trả lại lớn hơn số tiền đã trả cho chính đơn đó, hoặc sổ nợ bị âm ở một thời điểm trước đó (khách trả hết rồi mua nợ tiếp). Sạp sửa hoặc đảo lần thu nợ, hoặc ghi khách trả hàng.
- Đơn đã sửa về hết nợ thì lần giảm sau, và lần trả hàng sau, coi là đơn trả đủ: trả lại tiền, không cấn nợ khác.

Tính thử trước khi lưu cho màn sửa đơn có từ 11/12/2026 (`POST /sales/{id}/quote`, mục 2.19). CRM vẫn không bắt sản phẩm phải có quy cách hệ số 1, vì app đã luôn bán được theo đơn vị gốc.

### 2.11 Đầu mối xác nhận ca (09/12/2026)

Yêu cầu của khách hàng: mỗi ngày sạp chốt ca thì nộp tiền doanh thu của ca (tiền bán cộng tiền thu nợ) về đầu mối, có người đi thu. Admin nhận tiền, đối chiếu với số trên CRM; khớp thì bấm xác nhận, không khớp thì làm việc với sạp rồi xác nhận kèm ghi chú. Giá báo chỉ cần báo về CRM, đã có sẵn.

| Phần | Đã làm |
|---|---|
| Migration `2026_12_09_100000_add_confirmation_to_shifts_table.php` | Bảng `shifts` thêm `confirmed_at`, `confirmed_by`, `received_amount`, `confirm_note`. Ca đã chốt mà `confirmed_at` trống là ca chờ xác nhận. Đã chạy trên MySQL của máy này |
| `ShiftService::confirm` | Chỉ xác nhận ca đã chốt và chưa xác nhận (`SHIFT_NOT_CLOSED`, `SHIFT_ALREADY_CONFIRMED`). Tiền phải nộp là `collected` chụp lúc chốt. Thực nhận khác số đó thì bắt buộc ghi chú (`CONFIRM_NOTE_REQUIRED`). Ghi nhật ký `shift.confirmed` và báo cho sạp |
| `ShiftService::close` | Sạp tự chốt thì đầu mối nhận thông báo `shift.closed` kèm tiền phải nộp; bấm vào mở thẳng ca đó. Đầu mối chốt thay thì không báo |
| `TodoService` | Nhóm việc mới `unconfirmed_shifts`: hiện ở Tổng quan và cộng vào số đếm của mục Ca và chốt ca ở thanh bên |
| `Crm/ShiftController` | `POST /shifts/{shift}/confirm` (cần quyền Ca mức thao tác); ô lọc trạng thái thêm `pending`, `confirmed`; dải chỉ số thêm ô Chờ xác nhận |
| Giao diện CRM | Chi tiết ca có khối "Đối chiếu và xác nhận" và hộp "Xác nhận ca"; danh sách ca có nhãn Chờ xác nhận, Đã xác nhận, cột Tiền nộp và nút Xác nhận; báo cáo Doanh thu sạp có bảng "Tiền nộp về đầu mối theo ca" |
| API và app sạp | Mỗi ca trả thêm `confirm_status`, `due_amount`, `received_amount`, `confirm_diff`, `confirm_note`, `confirmed_at`. App ghi "Tiền nộp về đầu mối" ở hộp chốt ca và trạng thái xác nhận ở các ca trước |
| Tách tiền bán hàng và thu nợ | `StallReportService` cộng thêm `sales_paid`, `debt_collected`, `cash_refunded`. Báo cáo Doanh thu sạp có cột Tiền bán hàng và Thu nợ ở bảng theo ca, theo sạp và bảng tiền nộp; khối đối chiếu và hộp xác nhận ca cũng ghi rõ hai khoản |
| App sạp, chỉnh thêm | Hộp chốt ca tách tiền nộp thành Tiền bán hàng và Tiền thu nợ (API bảng đếm trả thêm `sales_paid`, `debt_collected`, `cash_refunded`). Thông báo `shift.confirmed` mang `data.diff`: nhận đủ thì biểu tượng dấu kiểm màu xanh, lệch thì biểu tượng cảnh báo màu cam. Chưa xem bằng mắt trên máy ảo; bản web của app không đăng nhập được vì API từ chối `platform` web |
| Test | `tests/Feature/Crm/ShiftConfirmTest.php` (8 test) và 4 test mới trong `app_sap/test/features/shift_test.dart` |

Đã thử trên trình duyệt với dữ liệu mẫu: mở hộp xác nhận từ danh sách ca, nhập tiền thiếu 20.000đ thì bắt ghi chú, xác nhận xong trang chi tiết, báo cáo và Tổng quan đều cập nhật.

### 2.12 Ảnh sản phẩm (10/12/2026)

Mỗi sản phẩm một ảnh. Đầu mối tải lên ở CRM, app sạp hiện ở mọi dòng sản phẩm Figma có ảnh: Bán hàng, hộp chọn lô, đơn đang tạo, chi tiết, sửa và trả hàng của đơn, nhận hàng, giá báo, tồn kho, chốt ca và báo cáo.

| Phần | Đã làm |
|---|---|
| Migration `2026_12_10_090000_add_image_to_products_table.php` | Bảng `products` thêm `image_disk`, `image_path` (trống khi chưa có ảnh). Đã chạy trên MySQL của máy này |
| `App\Services\ProductImage` | Nhận JPG, PNG, WebP tối đa `market.media.image_max_kb`. Thu nhỏ bằng GD còn cạnh dài 800, xoay theo EXIF với JPEG, lưu WebP vào ổ `market.media.disk` (riêng tư) ở `products/{id}/`. Đường dẫn ảnh kèm `?v=` đổi theo mỗi lần đổi ảnh, trả `Cache-Control: private, max-age=31536000, immutable` |
| `Crm/Catalog/ProductController` | Thêm và sửa sản phẩm nhận `image` (tệp) và `remove_image`. Ảnh hỏng báo lỗi ngay ở ô ảnh trước khi ghi gì. Giao dịch lỗi thì xóa tệp vừa ghi; ảnh cũ chỉ xóa sau khi lưu xong; xóa sản phẩm thì xóa ảnh. Danh sách trả `image_url` |
| Đường dẫn | Web `GET /product-images/{product}` (ai vào CRM cũng xem được); API `GET /api/v1/products/{id}/image` (nhân viên sạp, kèm token) |
| Giao diện CRM | Trang Sản phẩm có ảnh nhỏ ở cột Sản phẩm (chưa có ảnh thì biểu tượng nhạt); hộp sửa có ô ảnh: chọn, xem trước, đổi, bỏ ảnh; hộp xác nhận ghi thay đổi ảnh. Có tệp thì gửi POST kèm `_method: put` |
| API và app sạp | `GET /sell/products` và `GET /sell/products/{id}` trả `image_url`. Thẻ ở màn Bán hàng có dải ảnh trên đầu khi danh mục có ít nhất một sản phẩm có ảnh (mọi thẻ cùng cỡ, thẻ chưa có ảnh hiện nền nhạt có hình lá); chưa sản phẩm nào có ảnh thì thẻ giữ cỡ Figma. Ảnh tải kèm token, giải mã vừa cỡ khung (`lib/widgets/product_photo.dart`) |
| Test | `tests/Feature/Crm/ProductImagePagesTest.php` (5 test), `tests/Feature/Api/ProductImageTest.php`, 3 test mới trong `app_sap/test/features/sell_test.dart` |

Đã thử trên trình duyệt (thêm ảnh cho Bắp cải, Cà tím, Cà rốt) và trên iPhone 17 mô phỏng. Thẻ có ảnh cao gần gấp đôi nên mỗi màn điện thoại thấy khoảng một nửa số sản phẩm so với trước; Figma chưa có thiết kế thẻ có ảnh.

Cập nhật 10/12 theo Figma mới (Figma đã vẽ ảnh sản phẩm):

- Bán hàng: tablet hai cột thẻ 325 × 98, ảnh 76 bên trái; điện thoại đổi từ lưới hai cột sang danh sách trong một khung, ảnh 56, giá bên phải, dòng có trong đơn nền xanh nhạt và vạch xanh bên trái. Khung xương lúc tải (H01) theo bố cục mới. Mọi thẻ luôn có ô ảnh (chưa có ảnh thì nền nhạt), bỏ cách "chỉ thêm dải ảnh khi danh mục có ảnh".
- Hộp chọn lô có khối đầu: ảnh và "Còn 22 thùng ở 2 lô, tổng 440 kg / Bán lô cũ trước để hàng không bị tồn". Dòng của đơn đang tạo có ảnh 44 (tablet) hoặc 42 (điện thoại).
- Ảnh 40 đầu dòng ở chi tiết đơn, sửa đơn, trả hàng, kiểm nhận hàng, giá báo, tồn kho (sau mũi tên mở lô), đếm chốt ca, lợi nhuận theo lô và báo cáo theo sản phẩm (điện thoại). Bảng tablet nới cột sản phẩm theo bề rộng cột mới của Figma.
- API thêm `image_url` vào dòng đơn (`lines` của `GET /sales/{id}`), dòng phiếu nhập, `lines` của `GET /shifts/current/count-sheet`, `profit_by_lot` và `by_product` của `GET /reports/summary` (`ProductImage::urlFor` chọn đường dẫn API hay web theo nơi gọi, vì `Present` dùng chung cho CRM). Test: `ProductImageTest` thêm một test, `app_sap/test/features/product_images_test.dart` (8 màn, điện thoại và tablet); các test ảnh trong `sell_test.dart` viết lại theo bố cục mới, thêm test khối đầu hộp chọn lô.

Cập nhật 10/12 theo Figma CRM (trang Sản phẩm T21 và ngăn N03):

- Danh sách: ảnh 44 bo 9, dòng cao 72. Sản phẩm chưa có ảnh hiện ô màu có chữ cái đầu của tên (`resources/js/components/crm/ProductThumb.vue`); app sạp dùng cùng ô đó và cùng cách chọn màu theo tên thay cho hình lá.
- Ngăn Thêm: khối ảnh đứng đầu, ô kéo thả viền nét đứt "Kéo ảnh vào đây hoặc bấm để chọn ảnh" kèm nút "Chọn ảnh từ máy".
- Ngăn Sửa: khối ảnh 106 kèm tên tệp, cỡ và dung lượng ("ca-tim.jpg 800 × 600 px, 32 KB"), nút "Đổi ảnh" và "Xóa ảnh"; kéo thả lên khối cũng đổi được ảnh. Xóa ảnh rồi thì câu dưới ghi "Ảnh cũ bị xóa khi lưu".
- Ảnh sản phẩm tối đa 5 MB như Figma (`market.media.product_image_max_kb`); ảnh nhận hàng vẫn 15 MB. Bảng `products` thêm `image_name`, `image_width`, `image_height`, `image_bytes` (migration `2026_12_10_140000`, đọc lại cỡ và dung lượng của ảnh đã có; tên tệp của ảnh cũ không còn nên ngăn Sửa ghi "Ảnh đang dùng").
- Hộp X08 trong Figma chưa có dòng Ảnh; CRM vẫn giữ dòng này (Thêm ảnh, Đổi ảnh mới, Xóa ảnh, Không đổi).

### 2.13 Chi của sạp trong ca (10/12/2026)

Yêu cầu: khi chốt ca, sạp ghi các khoản đã chi trong ca. Ba khoản cố định là Bốc xếp, Cước xe, Lương (chỉ nhập số tiền); thêm được các khoản khác gồm tên, số tiền, ghi chú tùy chọn. Báo cáo ca có thêm Tổng chi và Tiền báo cáo (tổng doanh thu trừ tổng chi). CRM hiện các khoản chi để đầu mối nắm.

| Phần | Đã làm |
|---|---|
| Migration `2026_12_10_160000_create_shift_expenses_table.php` | Bảng `shift_expenses` (`shift_id`, `kind`, `name`, `amount`, `note`, `sort_order`); bảng `shifts` thêm `expenses_total`. Đã chạy trên MySQL của máy này |
| `ShiftExpenseKind`, `ShiftExpense`, `Shift::dueAmount()` | `kind`: `loading`, `freight`, `wage`, `other`. Tiền phải nộp (tiền báo cáo) = `collected` trừ `expenses_total`, dùng ở xác nhận ca, việc cần làm, báo cáo Doanh thu sạp và mọi chỗ trả `due_amount` |
| `ShiftService::close` | Nhận thêm `expenses`. Khoản cố định bằng 0 thì bỏ qua; khoản khác phải có tên (`EXPENSE_NAME_REQUIRED`) và số tiền lớn hơn 0 (`EXPENSE_AMOUNT_REQUIRED`). Nhật ký `shift.closed` và thông báo cho đầu mối ghi tổng chi và tiền nộp đã trừ chi |
| API | `POST /shifts/current/close` nhận `expenses: [{kind, name?, amount, note?}]`. Ca trả thêm `expenses_total`, `expenses` (ở `GET /shifts` và kết quả chốt ca). Đã ghi vào `docs/api-app-sap.md` |
| App sạp | Màn chốt ca: đầu màn thêm Tổng chi và Tiền báo cáo (tablet thành 7 ô một hàng); khối "Chi trong ca" ở cuối danh sách lô (điện thoại) hoặc dưới bảng lô (tablet), có ba ô cố định, nút "Thêm khoản chi khác", dòng khác có tên, số tiền, ghi chú và nút bỏ dòng. Hộp xác nhận ghi Tổng chi và Tiền báo cáo. Các ca trước ghi "chi ..." (điện thoại) và cột Tổng chi (tablet) |
| CRM | Chi tiết ca: khối Đối chiếu có Tiền đã thu, Sạp chi trong ca, Tiền phải nộp; bảng "Chi của sạp trong ca". Danh sách ca có cột Sạp chi. Ngăn Chốt ca thay có phần nhập chi giống app. Báo cáo Doanh thu sạp, bảng tiền nộp theo ca có cột Chi của sạp |
| Dữ liệu mẫu | Hai lần chốt ca trong `MarketDemoSeeder` có khoản chi (lần sau có "Bốc xếp 745.000đ, 2 lượt: 380 + 365" và khoản khác "Đá lạnh") |
| Test | `tests/Feature/Api/ShiftExpenseTest.php` (3 test), `tests/Feature/Crm/ShiftExpenseTest.php` (3 test), 5 test mới trong `app_sap/test/features/shift_test.dart` |

Còn để ngỏ: tiền phải nộp có thể âm khi sạp chi nhiều hơn tiền thu được; hộp xác nhận ca của CRM chưa nhận số âm (thực nhận tối thiểu 0), nên trường hợp đó đầu mối ghi chú chênh lệch.

### 2.14 Thẻ lô gọn ở màn chốt ca trên điện thoại (10/12/2026)

Người dùng thấy mỗi lô là một thẻ cao (khoảng 160 điểm), lô cùng sản phẩm lặp ảnh và tên nên màn đếm quá dài. Thiết kế lại trên canvas Claude Design "Thẻ lô gọn ở màn chốt ca" (https://claude.ai/artifact/RcCo6yuf8yybcUkUjrxBFm), ba phương án: A mỗi lô một thẻ dòng, B gộp các lô theo sản phẩm, C danh sách liền một khối. Chọn C vì thấp nhất (khoảng 58 điểm một lô). B chỉ gọn hơn khi một sản phẩm có từ 5 lô trở lên, vì mỗi nhóm tốn thêm một dòng đầu.

| Phần | Đã làm |
|---|---|
| `close_shift_screen.dart` | Điện thoại: thay `_phoneLotCard` bằng `_phoneLotList` và `_phoneLotRow`. Một khối trắng có dòng đầu "Sản phẩm, lô / Tồn đếm được", mỗi lô một dòng: ảnh 32, tên, "Lô 05/12, sổ 80 kg", ô đếm rộng 104 có đơn vị ở cuối. Lô khớp sổ không ghi chữ "Khớp sổ" nữa; lô lệch có nền kem và dòng báo ngay dưới (Hao hụt kèm ô ghi lý do, Quá số trên sổ, Đếm lại, Chưa đếm, Đã đếm lại). Tablet giữ nguyên bảng |
| `count_field.dart` | Thêm `unit`: chữ đơn vị mờ ở cuối ô số lượng |
| Test | Sửa 3 test theo chữ mới, thêm test "các lô là dòng gọn trong một khối" (hai lô liền nhau cách nhau không quá 60 điểm) |

### 2.15 Vẽ lại khối Chi trong ca (10/12/2026)

Thiết kế ở hai artboard "Chi trong ca, điện thoại" và "Chi trong ca, tablet" trên cùng canvas với mục 2.14.

| Phần | Đã làm |
|---|---|
| Điện thoại | Các khoản khác có dòng tiêu đề "Khoản chi khác, N khoản". Mỗi khoản là một khối nền nhạt: tên và số tiền trên một hàng, ghi chú (ô thấp 40) và nút thùng rác có viền ở hàng dưới, thay nút × trơ trọi. Nút "Thêm khoản chi khác" nền xanh nhạt, chữ xanh |
| Tablet | Một bảng chung cột Khoản chi, Số tiền, Ghi chú: ba khoản cố định ghi "Khoản cố định" ở cột ghi chú, khoản khác cùng cột nên ô số tiền thẳng hàng. Nút thêm nằm dưới các dòng (trước đây nằm cuối hàng khoản cố định, trên các dòng nó thêm ra) |
| `count_field.dart` | Thêm `compact`: ô cao 40, chữ 14.5, bo 10 |
| Test | Chữ gợi ý ghi chú đổi thành "Ghi chú, không bắt buộc"; thêm test tablet (ô tiền khoản khác thẳng cột với ô Lương, nút thêm ở dưới dòng mới) |
| Ô tiền đầu màn (tablet) | Bảy ô một hàng bị cắt chữ ("Thu chuyển kho...") nên xếp lại thành 2 hàng 4 cột: Tổng doanh thu, Tiền đơn mới, Tiền thu nợ, Thu tiền mặt; rồi Thu chuyển khoản, Tổng chi, Tiền báo cáo (rộng 2 cột, số màu xanh, chú thích "tổng doanh thu trừ tổng chi, nộp về đầu mối"). `ShiftStat` có thêm `span` và `valueColor` |

### 2.16 Giao diện tối cho CRM (10/12/2026)

Yêu cầu: CRM có giao diện tối và nút chuyển Sáng, Tối, Tự động (theo hệ điều hành) trên thanh trên; nhớ lựa chọn, tải trang không nháy trắng; mọi trang đọc được, chữ đạt tương phản 4,5:1; giữ xanh nhận diện `#0D8558`. Chỉ CRM web, không đụng `app_sap/`.

| Phần | Đã làm |
|---|---|
| `resources/css/app.css` | Màu riêng của CRM chuyển sang khối `@theme static` (giá trị sáng) và được đổi một chỗ trong khối `.dark` (giá trị tối), cùng các biến kiểu shadcn. Thêm biến cho mọi màu trước đây viết cứng trong trang: `row-hover`, `brand-tint`, `brand-ink`, `brand-hover`, `brand-deep`, cặp nền và chữ `teal`, `info`, `warn`, `amber`, `caution`, `danger`, `violet`, nền dòng `warn-row`, `danger-row`, màu biểu đồ `chart-green`, `chart-blue`... Các lớp dùng chung (nút, ô nhập, checkbox, bảng, ghi chú, khung đang tải) dùng biến. Biến thể `dark:` theo lớp `.dark`. Lúc đổi chế độ tắt chuyển động màu một khung (`crm-theme-switch`) để cả trang đổi cùng lúc |
| 37 tệp trang và thành phần | Thay khoảng 180 mã màu `bg-[#...]`, `text-[#...]` và 43 chỗ `bg-white` bằng tên biến (`bg-card`, `bg-warn-bg`, `text-amber-strong`...). Biểu đồ (Tổng quan, `LineChart`, `BarChart`), ảnh chữ cái sản phẩm (`ProductThumb`) dùng `var(--color-...)`. Giữ nguyên màu cố định ở chỗ vốn tối: thẻ ảnh chợ ở trang Đăng nhập, hộp xem ảnh và video của phiếu |
| `composables/useAppearance.ts` | Lấy lại từ bộ khởi tạo (đã bị xóa ở commit c0d5200), sửa cho CRM: lưu localStorage và cookie `appearance`, `cycleAppearance` đổi lần lượt Sáng, Tối, Tự động; Tự động đổi theo hệ điều hành ngay khi hệ điều hành đổi; tab khác đổi thì tab này theo. `initializeTheme()` gọi ở `app.ts` trước khi dựng trang |
| `HandleAppearance`, `app.blade.php` | Dùng lại middleware có sẵn; thêm lọc giá trị cookie (chỉ `light`, `dark`, `system`). Chọn Tối thì máy chủ gắn sẵn `class="dark"` vào `<html>`; chọn Tự động thì đoạn mã nhỏ trong `<head>` hỏi hệ điều hành trước khi vẽ. Nền `html` đặt sẵn cho cả hai chế độ nên không nháy trắng |
| `shell/ThemeToggle.vue` | Nút trên thanh trên, cuối hàng nút: ô vuông 40px bo 11, nền xanh xám nhạt, viền mảnh, biểu tượng xanh đậm; mặt trời (Sáng), mặt trăng (Tối), màn hình (Tự động). `aria-label` và `title`: "Giao diện: Sáng. Bấm để chuyển sang Tối" |
| Thông báo ngắn | `Toaster` nhận `theme` theo chế độ đang dùng (ở khung CRM và trang Đăng nhập) |
| Test | `tests/Feature/AppearanceTest.php` (4 test): không có cookie thì theo hệ điều hành, cookie `dark` gắn sẵn lớp `.dark`, cookie `light`, giá trị lạ thì về `system` và không in ra trang |

Bảng màu tối: nền trang `#0E1412`, khối `#151C19`, viền `#2B3732`, chữ `#E3EBE7` / `#C4CFC9` / `#A3B0AA` / `#8D9A94`, chữ và liên kết xanh `#5FD0A0`. Nền nút chính vẫn là `#0D8558` (chữ trắng 4,65:1); nút nguy hiểm `#C0392B`.

Đã xem trên trình duyệt (dev server riêng ở cổng 8010 vì cổng 8000 đang do phiên khác dùng): Tổng quan, Phiếu nhập và chi tiết phiếu, Tồn kho, Ca, Khách và Nhà cung cấp, hai báo cáo, Sản phẩm, ngăn kéo Sửa sản phẩm, hộp Thêm khách sỉ, ô chọn có tìm kiếm, lịch khoảng ngày, bảng thông báo, menu Tạo mới, trang Đăng nhập; ở cả hai chế độ. Quét tương phản bằng script trên 28 trang ở chế độ tối (đọc màu chữ và màu nền thật của từng chữ đang hiện): không chỗ nào dưới 4,5:1, trừ dấu "/" ngăn đường dẫn vị trí (cố ý mờ, đã ẩn khỏi trình đọc màn hình). Tải lại trang vẫn giữ chế độ; Tự động đổi theo hệ điều hành khi giả lập đổi sáng, tối. Thanh trên vẫn cao 56px (lề dọc giảm từ 8 xuống 6px để nút 40px vừa).

Kiểm tra: `npx vp check --fix` (42 tệp), `npx vp lint resources/js`, `npx vue-tsc --noEmit`, `npm run build`, `vendor/bin/pint --test`, phpstan cho middleware đều sạch; `php artisan test` **311 trên 311 đạt**.

Còn để ngỏ:

- Chế độ sáng giữ màu cũ. Vài màu gần nhau được gộp làm một biến nên lệch rất ít so với trước: nền dòng nhận thiếu `#FFF7ED` thành `#FFF9F2`, nền thông báo chưa đọc `#FBFDFC` thành `#F7FAF8`, nền nhãn số chưa đọc `#FDE3E0` thành `#FDECEC`.
- Có từ trước, chưa sửa: ở chế độ sáng, hai dòng chữ nhỏ ở đầu thanh bên ("2 sạp đang hoạt động", "Chủ đầu mối") màu `ink-4` trên nền `canvas` chỉ đạt 4,24:1.
- Bóng đổ của bảng thả xuống, hộp thoại vẫn là màu xanh đen của bản sáng, trên nền tối gần như không thấy; các khối này có viền nên vẫn tách khỏi nền.

### 2.17 Giao diện tối cho app sạp (10/12/2026)

Yêu cầu: app Flutter (`app_sap/`) có giao diện tối như CRM, chọn trong phần cài đặt. Chỗ cài đặt là màn Tài khoản (điện thoại vào từ Thêm, tablet ở thanh bên).

| Phần | Đã làm |
|---|---|
| `lib/core/theme.dart` | `AppPalette` có hai bảng `light` (màu Figma, giữ nguyên) và `dark` (cùng bộ với CRM mục 2.16). `AppColors.x` thành getter đọc bảng đang dùng, `AppColors.use()` đổi bảng. Thêm màu cho mọi mã màu trước đây viết cứng trong màn: cặp nền và chữ của nhãn (`warnBg`, `orangeText`, `blueBg`, `tealText`, `purpleBg`...), hộp ghi chú (`cautionBg`, `dangerInk`, `blueInk`, `primaryInk`), `segmentOn`, `selectedTint`, `dangerFill` (nền nút đỏ), `successText`, bóng đổ. `buildAppTheme()` theo bảng đang dùng (độ sáng, lịch chọn ngày). `rebuildAllElements()` cho cả cây widget vẽ lại mà giữ state |
| Các màn và widget (60 tệp) | Bỏ `const` ở 90 biểu thức có màu; 17 tham số mặc định là màu (`AppCard`, `IconTile`, `AppIcon`, `HDivider`...) nhận `Color?` rồi lấy màu mặc định trong getter; 123 chỗ `Colors.white` làm nền thành `AppColors.surface` (21 chỗ còn lại là chữ, biểu tượng trên nền xanh hoặc đỏ đặc, núm công tắc, thẻ ảnh chợ ở màn Đăng nhập) |
| `lib/data/appearance.dart` | `AppAppearance` (Sáng, Tối, Tự động) và `appearanceProvider`; lưu trong kho của máy (`TokenStore.readAppearance`, `writeAppearance`), đăng xuất không xóa |
| `lib/main.dart` | Đọc lựa chọn và đặt bảng màu trước `runApp` (không nháy sai màu lúc mở). `AppSap` theo dõi lựa chọn và chế độ sáng, tối của máy (`didChangePlatformBrightness`); đổi thì dựng lại theme, cho cả app vẽ lại, đổi màu chữ thanh trạng thái |
| Màn Tài khoản | Khối "Giao diện": biểu tượng theo chế độ (mặt trời, mặt trăng, màn hình; thêm 3 SVG vào `assets/icons/`), dòng giải thích, thanh ba nút Sáng, Tối, Tự động có nhãn cho trình đọc màn hình. Điện thoại là một thẻ riêng dưới vân tay; tablet nằm trong thẻ bên trái. Dòng Tài khoản ở màn Thêm ghi "Mật khẩu, vân tay, giao diện sáng hoặc tối" |
| Test | `test/features/appearance_test.dart` (4 bài): chọn Tối thì thẻ đổi sang nền tối và lưu `dark`, Tự động theo chế độ của máy, đổi giao diện không mất chữ đang gõ, đọc lựa chọn đã lưu. `FakeApi.install` trả bảng màu về bản sáng trước mỗi bài |
| Màn khởi động iOS | Trước đây nền trắng viết cứng, máy để tối thì mở app thấy trắng 1 đến 3 giây. Thêm màu `LaunchBackground` (sáng `#F3F6F4` như nền app, tối `#0E1412`) vào `ios/Runner/Assets.xcassets`, `LaunchScreen.storyboard` dùng màu này. Màn khởi động theo chế độ của máy, không đọc được lựa chọn trong app |
| `app_sap/README.md` | Mục "Giao diện tối" và quy ước không dùng `Colors.white` làm nền |

Đã xem bản web release (cổng 5312 vì 5310 đang do phiên khác dùng), đăng nhập bằng nhân viên sạp mẫu: tablet (Bán hàng, Đơn hàng, Nhận hàng, Tồn kho, Khách nợ, Ca, Báo cáo, Thông báo, Tài khoản) và điện thoại (Bán hàng, ngăn chọn lô, Thêm, hộp hỏi đăng xuất, Chốt ca) ở chế độ tối; đổi Sáng, Tối có hiệu lực ngay, giữ vị trí cuộn; tải lại vẫn giữ lựa chọn; Tự động theo chế độ của trình duyệt. Không lưu đơn, không chốt ca. Các cặp chữ và nền của bảng tối đạt từ 4,6:1 (tính theo mã màu, vì Flutter web vẽ lên canvas nên không quét được như CRM).

Đã xem trên máy ảo iOS (bản debug): iPad Pro 11 chọn Tối thì đổi ngay, tắt hẳn app mở lại vẫn Tối; iPhone 17 Pro Max để Tự động theo máy, màn khởi động đo được `#0E1412` khi máy tối và `#F3F6F4` khi máy sáng. Máy ảo iPhone đã trả về chế độ tối như trước.

Kiểm tra: `flutter analyze` sạch, `dart format` không đổi gì thêm, `flutter test` đạt hết (752 bài cũ và 4 bài mới).

Còn để ngỏ: chữ phụ trên nền nút xanh (`onPrimaryMuted` trên `#0D8558`) chỉ đạt 3,84:1, có từ trước và như nhau ở hai giao diện.

### 2.18 Bán và thu nợ khi mất mạng ở app sạp (10/12/2026)

Yêu cầu: app Flutter mất kết nối mạng vẫn bán hàng và thu nợ được, có mạng thì đồng bộ. Cách làm: giao dịch ghi xuống máy trước (hàng chờ), gửi lên bằng chính `Idempotency-Key` đã có nên gửi lại bao nhiêu lần cũng chỉ ghi một lần; máy chủ vẫn kiểm tra mọi thứ lúc nhận như khi có mạng. Chi tiết cho người làm app ở mục "Bán và thu nợ khi mất mạng" của `app_sap/README.md`, API ở mục cùng tên của `backend/docs/api-app-sap.md`.

| Phần | Đã làm |
|---|---|
| Migration `2026_12_11_090000_add_offline_at_to_sales_and_debt_collections` | Cột `offline_at` (có thể trống) ở `sales` và `debt_collections`: giờ máy lúc bấm lưu khi mất mạng. **Đã chạy trên MySQL `claude_market` của máy phát triển** |
| `GET /offline/snapshot` (`OfflineController`) | Sản phẩm còn hàng (như `GET /sell/products`, thêm `packagings` và `lots` đúng như `GET /sell/products/{id}`), khách đang hoạt động và nợ, `server_time`. `SellController::lotEntries` tách ra để hai lệnh dùng chung |
| `POST /sales` | Nhận `offline_at` (`MarketTime::fromClient`: đổi về múi giờ của app, giờ tương lai lấy giờ máy chủ) và `expected_change`: tiền trả lại máy chủ tính ra khác số app đang hiện (nợ khách vừa đổi ở máy khác) thì không lưu, 409 `CHANGE_AMOUNT_DIFFERS`. Lần thu nợ sinh từ tiền dư của đơn cũng mang `offline_at` |
| `POST /customers/{id}/collections` | Nhận `offline_at`. Đơn và lần thu trả về có `offline_at` |
| Test máy chủ | `tests/Feature/Api/OfflineSyncTest.php` (6 bài): bản chụp khớp `/sell/products/{id}`, bỏ sản phẩm ngừng và sạp khác; `offline_at` theo UTC và +07:00, giờ tương lai; cùng mã gửi hai lần chỉ ghi một đơn; `CHANGE_AMOUNT_DIFFERS`; lô đã bị máy khác bán; lần thu kèm `offline_at` và thu quá nợ |
| App: `lib/data/offline/` | `network.dart` (mạng theo kết quả gọi API, mất mạng thì 15 giây thử một lần), `snapshot.dart` (bản chụp trên máy và bản đã trừ giao dịch chờ), `outbox.dart` (hàng chờ lưu bằng `shared_preferences`), `sync.dart` (lưu rồi gửi thẳng hoặc xếp hàng; gửi bù theo thứ tự, thử lại 5 đến 60 giây; máy chủ từ chối thì "Cần xem lại"), `local_store.dart` |
| App: Bán hàng | Danh mục, hộp chọn lô, chọn khách lấy từ bản chụp khi mất mạng; Thanh toán tính trên máy (`sell_offline.dart`); hộp "Đã lưu đơn trên máy"; số "đơn thứ N" đếm cả đơn chờ gửi |
| App: Khách nợ | Danh sách và số dư từ bản chụp; thu nợ ghi xuống máy, nợ trên máy giảm ngay |
| App: màn Chờ gửi (`/cho-gui`) | Cần xem lại (Mở lại đơn, Thu đúng số nợ hiện tại, Gửi lại, Bỏ), Chờ gửi (Gửi ngay), Đã gửi hôm nay |
| App: dải báo, chặn | `SyncBanner` dưới đầu trang mọi màn (`AppPage`); không cho chốt ca khi còn giao dịch chưa gửi; hộp đăng xuất nhắc số giao dịch còn trên máy |
| Test app | `test/features/offline_test.dart` (11 bài); sửa hai bài mất mạng cũ ở `sell_test.dart`, `customers_test.dart` theo cách mới; các bài lưu đơn gửi thêm `expected_change` |

Đã xem bản web release (cổng 5310, máy chủ cổng 8000 của máy phát triển), tablet, giao diện tối: chặn lệnh tới API ngay trong trình duyệt để giả mất mạng, bán 1 thùng cà tím cho khách lẻ, khách đưa 400.000đ. Dải đỏ hiện, hộp chọn lô lấy từ bản chụp, Thanh toán tính trả lại 60.000đ trên máy, hộp "Đã lưu đơn trên máy", thẻ cà tím trừ còn 50 thùng, màn Chờ gửi có đơn. Bỏ chặn: trong 15 giây app tự gửi đúng một lần với mã của đơn, nhận mã `DB-A1-101226-002`, đơn sang "Đã gửi hôm nay". **Đơn này nằm trong cơ sở dữ liệu máy phát triển** (`offline_at` 15:21:59, máy chủ nhận 15:22:31).

Lúc xem trên web gặp lỗi: bản build dùng lại tệp đăng ký plugin cũ nên `shared_preferences` không chạy, đơn vào hàng chờ trong bộ nhớ nhưng màn báo "Có lỗi xảy ra", bấm lưu lại sẽ thành hai đơn. Đã sửa cả hai phía: build lại sạch; và hàng chờ ghi không được xuống máy thì bỏ giao dịch khỏi bộ nhớ, mất mạng thì báo rõ đơn chưa lưu (`DEVICE_STORAGE_FAILED`), có mạng thì gửi thẳng như trước (bài thử mới).

Kiểm tra: `php artisan test` 317 bài đạt, Pint, PHPStan sạch; `flutter analyze` sạch, `flutter test` đạt hết.

Còn để ngỏ:

- Mất mạng chưa làm được: sửa đơn, trả hàng, thêm khách, sửa hoặc đảo lần thu, nhận hàng, chốt ca. Sổ nợ lúc mất mạng chỉ có số dư, không có các dòng sổ.
- Đơn lưu lúc mất mạng mang giờ và vào ca đang mở lúc máy chủ nhận; `offline_at` giữ giờ bấm lưu trên máy; CRM và app hiện giờ này từ mục 2.37 ("Bán lúc mất mạng 15:21").
- Đơn đầu tiên sau khi rớt mạng không có `offline_at`: app chỉ biết mất mạng khi lệnh đó không tới máy chủ (chờ tối đa 10 giây), đơn vẫn nằm lại trên máy và gửi bù bình thường.
- Câu trên dải báo mất mạng và hộp "Đã lưu đơn trên máy" khác bản Figma A07 (Figma vẽ "chưa lưu được đơn"), cần cập nhật Figma.

### 2.19 Vá bảo mật, gom đường dẫn API, các mục còn dở (10 và 11/12/2026)

**Vá sau đợt rà bảo mật và rà luồng mất mạng** (commit `6df56af`, chi tiết từng điểm ở thông điệp commit):

| Phần | Đã làm |
|---|---|
| Máy chủ | Giá vốn kiểm quyền trước khi so giá. Phiên ghi nhớ của app hết hạn sau 30 ngày không dùng, mỗi lần dùng thì lùi hạn (`MARKET_REMEMBER_DAYS`, `EnsureStallStaff`); migration `2026_12_11_100000_expire_remembered_app_tokens` gán hạn cho token cũ. Mật khẩu mới ít nhất 8 ký tự, có cả chữ và số (`Password::defaults()`). Giới hạn đăng nhập theo số điện thoại trên mọi địa chỉ mạng, 20 lần sai trong 15 phút (`App\Support\LoginThrottle`), chung cho CRM và app. Đổi mật khẩu CRM thì các phiên khác bị đăng xuất. Nhật ký ẩn dòng về tài khoản đầu mối, cài đặt, số điện thoại với người không phải chủ. Ảnh sản phẩm quá 50 triệu điểm ảnh bị từ chối trước khi giải nén. Trang Sạp và báo cáo doanh thu không đưa công nợ khách cho người thiếu quyền; thông báo đầu mối lọc theo quyền chức năng. Laravel lên 13.46.0 |
| App sạp | Bản release Android ký bằng khóa trong `android/key.properties`, thiếu khóa thì dừng; tắt sao lưu dữ liệu app. Bản release chỉ nhận `API_BASE_URL` https. Lúc app khóa bằng vân tay thì token không nằm trong bộ nhớ, chỉ lấy khỏi kho bảo mật sau khi máy xác nhận. Token chỉ gửi kèm ảnh nằm trên đúng máy chủ API. Hàng chờ kiểm đường dẫn trước khi gửi; phiên kết thúc thì xóa bản chụp trên máy, giữ hàng chờ |
| Mất mạng | Một bản ghi hỏng không làm mất các giao dịch khác của hàng chờ. Sửa lại đơn "cần xem lại" thay bản cũ trong một lần ghi. Máy chủ trả lời sai dạng thì chưa coi là đã gửi; giao dịch làm máy chủ lỗi mãi thì sang "cần xem lại". Giao dịch chưa gửi của tài khoản khác trên cùng máy có nhóm riêng ở Chờ gửi |

**Gom đường dẫn API của app** (commit `5ad9372`): mọi đường dẫn `/api/v1` nằm ở `app_sap/lib/api/api_paths.dart` (lớp `ApiPaths`, `api_client.dart` xuất kèm). Nơi gọi không viết chuỗi đường dẫn.

**Các mục còn dở, làm ngày 11/12/2026:**

| Mục | Đã làm | Có test |
|---|---|---|
| Thông báo khi Admin sửa giá báo lần hai | Cách hiểu đã chọn: sạp đã từng tự nhập giá báo cho dòng nào thì mọi lần đầu mối sửa giá báo của dòng đó sạp đều được báo, kể cả khi lần sửa gần nhất là của đầu mối. `ReceiptAdminService` đọc các dòng `receipt.bao_prices_saved` của Nhật ký để biết dòng nào sạp đã nhập | Có |
| Lịch sử sửa đơn trên CRM | `sale.updated` ghi mã đơn, cột Trước và Sau ("Tổng ..., đã trả ..., nợ ...") nên hiện ở trang Nhật ký. Chi tiết đơn ở trang Đơn bán trả thêm `edits`: mỗi lần sửa có người sửa, giờ, ba số tiền trước và sau, số dòng thêm, bỏ, tiền đưa thêm, trả lại, cấn nợ; dòng thời gian của đơn hiện từng lần. `sale.created` và `sale.returned` cũng ghi mã đơn | Có |
| Chủ đầu mối quên mật khẩu | Lệnh `php artisan market:reset-owner-password {phone?} {--generate}` chạy trên máy chủ: chỉ nhận tài khoản chủ đầu mối, hỏi mật khẩu mới hai lần (hoặc `--generate` tạo ngẫu nhiên, in một lần), thu hồi phiên và token như đặt lại ở CRM, gỡ khóa đăng nhập của số đó, ghi Nhật ký `auth.password_reset`. Hệ thống không có email hay SMS nên không làm trang quên mật khẩu | Có |
| Tính thử trước khi lưu ở màn sửa đơn | `POST /sales/{id}/quote`: `SaleService::quoteUpdate` chạy đúng `update()` trong một giao dịch rồi luôn hủy, nên số và lỗi giống hệt lúc lưu, không ghi gì. App (B03) gọi sau mỗi lần đổi, chờ 300 ms: khối tổng dùng số cấn nợ, tiền trả lại, nợ sau khi sửa của máy chủ; lỗi 422, 409 hiện ngay dưới ô | Có |
| Ngừng khách trên app | Hộp Sửa thông tin khách có "Ngừng khách này" (hỏi lại; còn nợ thì nút tắt kèm lý do) và "Mở lại khách này". Tab "Tất cả" gửi `include_inactive=1`, khách đã ngừng nằm cuối và ghi "Đã ngừng"; màn Chọn khách lúc bán không đổi. Máy chủ không phải sửa | Có |
| Gỡ 2FA và passkey của bộ khởi tạo | Bỏ hai trait và các cột `two_factor_*` khỏi `User`, `UserFactory`; bỏ khối `passkeys` ở `config/fortify.php`; xóa hai migration cũ, thư mục `components/ui/input-otp`, hai gói `@laravel/passkeys`, `vue-input-otp`. Migration mới `2026_12_11_110000_drop_two_factor_and_passkeys` xóa bảng `passkeys` và ba cột `two_factor_*` nếu còn. **Máy đã có dữ liệu cần chạy `php artisan migrate`** | Bộ test chạy trên lược đồ mới |
| Tài liệu API | `docs/api-app-sap.md`: thêm `POST /sales/{id}/quote`, `include_inactive`, mở lại khách, quy tắc khóa giá báo theo giá vốn, `RECEIPT_BAO_PRICE_CLOSED`, phiếu nháp trả `RECEIPT_NOT_FOUND`. Các phần `revision`, `RECEIPT_CHANGED`, `RECEIPT_CANCELLED`, `SHIFT_NOT_DUE`, `SHRINK_NOTE_REQUIRED` đã có từ trước | |

PHPStan lần này báo một lỗi ở `EnsureStallStaff` (phép `instanceof` trên kiểu Sanctum ghi sẵn), có từ đợt vá bảo mật vì đợt đó chưa chạy PHPStan; đã sửa bằng hàm `storedToken()`.

Kiểm tra: `php artisan test` 326 bài đạt, Pint và PHPStan sạch, `npm run types:check` và `npx vp lint resources/js` sạch; `flutter analyze` sạch, `flutter test` 787 bài đạt.

Còn để ngỏ sau đợt này, xem mục 3.6.

### 2.20 Mã hóa dữ liệu app lưu trên máy (11/12/2026)

Hàng chờ gửi và bản chụp lúc mất mạng (đơn bán, tên khách, công nợ) trước đây nằm dạng thường trong bộ nhớ riêng của app. Giờ xuống máy đã mã hóa. Chỉ sửa app, máy chủ không đổi.

| Phần | Đã làm |
|---|---|
| `lib/data/offline/encrypted_store.dart` | `EncryptedLocalStore` bọc `PrefsLocalStore`: AES-256-GCM (gói `cryptography` 2.9, chạy bằng Dart, không thêm plugin). Bản lưu dạng `enc1:` + base64; tên khóa lưu được xác thực kèm. Khóa 32 byte tạo ở lần ghi đầu, cất trong kho bảo mật của máy (`offline_data_key`, cùng chỗ với token), cất xong đọc lại rồi mới dùng. Là khóa của máy, đăng xuất không xóa |
| Bản lưu của app đời trước | Đọc như cũ và mã hóa lại ngay trong lần đọc đó. Đọc và ghi cùng một khóa lưu chạy lần lượt, nên bản cũ không đè lên lần ghi mới hơn |
| Khi không đọc được | Kho bảo mật lỗi lúc đọc khóa: coi như máy chưa đọc được, không ghi đè. Mất khóa hoặc bản lưu bị sửa: hàng chờ chép nguyên văn sang `offline.outbox.corrupt.<giờ>` rồi chạy tiếp, bản chụp tải lại. Kho bảo mật không cất được khóa: lần ghi báo lỗi, không ghi bản chưa mã hóa |
| Test | `test/core/encrypted_store_test.dart` (17 bài): ghi, đọc, hai lần ghi đầu cùng lúc, bản đời trước, bản mã bị sửa, tráo khóa lưu, mất khóa, kho bảo mật lỗi, và hàng chờ chạy trên kho mã hóa |

Đã chạy thử bản web với máy chủ xem thử: bản chụp chưa mã hóa có sẵn trong trình duyệt được mã hóa lại khi mở app; tắt máy chủ, bán 1 thùng cà tím, hàng chờ xuống máy ở dạng `enc1:`; tải lại trang, đơn vẫn nằm ở Chờ gửi; bật máy chủ, app tự gửi và nhận mã đơn.

Giới hạn:

- Bản web giữ khóa ngay cạnh dữ liệu trong localStorage nên không che được gì; web chỉ để xem thử.
- Chưa thử trên máy Android, iOS thật. Mã hóa chạy bằng Dart trên luồng giao diện: bản chụp 500 KB mất khoảng 90 ms trên máy tính, bản chụp mẫu chỉ 21 KB. Danh mục lớn mà thấy khựng thì chuyển sang `cryptography_flutter` (mã hóa của hệ điều hành).
- Mất khóa (xóa dữ liệu kho bảo mật mà còn bộ nhớ app) thì giao dịch chưa gửi trong hàng chờ không lấy lại được.

Kiểm tra: `flutter analyze` sạch, `flutter test` 804 bài đạt.

### 2.21 App sạp làm thêm được khi mất mạng (11/12/2026)

Nhóm 1 của đề xuất "mất mạng cho các thao tác còn lại": những việc sạp cần ngay trong lúc bán mà xử lý được khi máy chủ từ chối lúc gửi bù. Chỉ sửa app, máy chủ không đổi (dùng `POST /customers` có `Idempotency-Key` sẵn có).

| Phần | Đã làm |
|---|---|
| Thêm khách lúc mất mạng | Khách thành giao dịch loại `customer` trong hàng chờ, mã tạm là số âm. Cùng mã `Idempotency-Key` và cùng nội dung với lần gọi thẳng, nên gọi thẳng mà mất phản hồi rồi gửi bù vẫn chỉ ra một khách. Kiểm tên, số điện thoại tại máy, trùng số với khách trong bản chụp thì báo ngay. Khách mã tạm có ở danh sách khách, màn Chọn khách, sổ nợ (khách và nợ trên máy) cả khi đã có mạng mà chưa gửi xong |
| Đơn, lần thu của khách mã tạm | Mang `waits_customer`, đứng chờ tới khi khách lưu xong; lúc đó mã thật thay vào trong cùng một lần ghi, đơn đang tạo cũng đổi theo. Máy chủ báo trùng số (`CUSTOMER_PHONE_TAKEN`): thẻ "Cần xem lại" có "Dùng khách đã có" (đơn, lần thu chờ chuyển sang khách `meta.customer_id`) và "Sửa khách". Khách còn giao dịch chờ thì không bỏ được |
| Sửa, bỏ giao dịch chưa gửi | Chỉ giao dịch chưa gửi lần nào (chắc chắn chưa tới máy chủ): "Sửa đơn", "Sửa số tiền", "Sửa khách", "Bỏ" ở màn Chờ gửi. Trong lúc sửa, bỏ, bộ gửi giữ giao dịch lại; đang gửi thì báo không sửa được. Đã thử gửi mà mất phản hồi thì không cho sửa, bỏ |
| Xem lại lúc mất mạng | Bản giữ trên máy (`offline_cache.dart`, mã hóa, theo tài khoản, tối đa 40 bản): trang đầu đơn của ca, chi tiết đơn đã mở, trang đầu sổ nợ đã xem. Màn Đơn hàng, chi tiết đơn, sổ nợ hiện bản đó kèm giờ tải; nút sửa đơn, trả hàng, sửa và đảo lần thu tắt. Màn Đơn hàng nhắc số đơn chờ gửi kèm nút mở Chờ gửi |
| Làm mới bản chụp | Cứ 5 phút khi app mở và có mạng, và khi app quay lại từ nền: tải lại bản chụp (vẫn cách nhau ít nhất 2 phút) và đơn của ca |
| Sửa thêm | Hai lần gọi gửi bù liền nhau (có mạng lại cùng lúc app quay lại) có thể chạy hai vòng gửi song song; giờ chỉ một vòng |
| Test | `test/features/offline_more_test.dart` (15 bài) |

Đã chạy thử bản web với máy chủ xem thử: mở sổ nợ và danh sách đơn lúc có mạng, tắt máy chủ; sổ nợ và danh sách đơn hiện bản giữ kèm giờ, không còn nút sửa, đảo lần thu. Thêm khách "Quán chè Bà Tư", bán ghi nợ 1 thùng cà tím cho khách đó; màn Chờ gửi có thẻ "Thêm khách" và đơn "Chờ khách". Bật máy chủ, app tự gửi khách trước rồi tới đơn (`DB-A1-081226-008`), sổ nợ của khách mới có đúng đơn đó, nợ 340.000đ.

Giới hạn:

- Bản giữ để xem là số lúc tải; mất mạng lâu thì danh sách đơn không có đơn máy khác vừa bán. Bộ lọc khác mặc định, trang sau của danh sách và sổ nợ chưa từng mở thì vẫn báo mất mạng.
- Bản giữ không bị xóa khi đăng xuất (người đăng nhập sau không đọc được và lần ghi đầu của họ xóa hết); dữ liệu đã mã hóa như hàng chờ.
- Nhóm 2 (nhận hàng, trả hàng đơn đã trả đủ, đếm trước khi chốt ca) làm ở mục 2.22; nhóm 3 (sửa đơn đã gửi, sửa hoặc đảo lần thu đã gửi, chốt ca) giữ cần mạng.

Kiểm tra: `flutter analyze` sạch, `flutter test` 819 bài đạt.

### 2.22 App sạp nhận hàng, trả hàng, đếm hàng khi mất mạng (11/12/2026)

Nhóm 2 của đề xuất "mất mạng cho các thao tác còn lại". Nhóm 3 (sửa đơn đã gửi, sửa hoặc đảo lần thu đã gửi, chốt ca, giá báo) vẫn cần mạng.

| Phần | Đã làm |
|---|---|
| Máy chủ | Bản chụp `GET /offline/snapshot` thêm `receipts`: phiếu chờ nhận của sạp như `GET /receipts/{id}` (kèm giá gợi ý), mỗi dòng có `product` và `lot_preview` (lô sẽ sinh ra khi nhận đủ, mã là số âm của mã dòng). `POST /sales/{id}/returns` nhận thêm `expected_refund`; tính ra tiền mặt trả lại khác thì không lưu, báo `REFUND_AMOUNT_DIFFERS` kèm số đúng. Phần giá gợi ý của `GET /receipts/{id}` tách thành `ReceiptController::withSuggestedPrices` để bản chụp dùng chung |
| Nhận hàng lúc mất mạng | Danh sách và chi tiết phiếu chờ nhận lấy từ bản chụp (phiếu đã nhận trên máy còn chờ gửi hiện nhãn "Đã nhận, chờ gửi"); danh sách Nhận hàng lúc có mạng thấy phiếu chờ nhận mà bản chụp chưa có thì tải lại bản chụp ngay. Kiểm và xác nhận như lúc có mạng; lần nhận thành giao dịch loại `receipt` trong hàng chờ (kèm `revision`). Lô của dòng có hàng về mang mã tạm (số âm của mã dòng), có ngay ở màn Bán hàng với số nhận thật và giá bán đã đặt. Đơn bán lô mã tạm đứng chờ lần nhận; lần nhận lưu xong thì mã lô thật (từ kết quả nhận) thay vào trong cùng một lần ghi, đơn đang tạo cũng đổi theo. Phiếu đến sau lần chụp cuối thì không nhận được lúc mất mạng |
| Khi máy chủ không nhận | Đầu mối sửa phiếu (`RECEIPT_CHANGED`): thẻ "Cần xem lại" có "Kiểm lại phiếu", kiểm lại thì lần nhận mới thay lần cũ, đơn chờ đi theo. Phiếu đã nhận ở máy khác (`RECEIPT_NOT_WAITING`): "Dùng lô đã nhận", đơn chờ chuyển sang lô thật của phiếu. Phiếu bị hủy (`RECEIPT_CANCELLED`): sửa từng đơn chờ sang lô khác (hoặc bỏ đơn) rồi bỏ lần nhận. Lần nhận còn đơn chờ thì không bỏ được; đơn bán lô của lần nhận không còn trên máy thì báo `LOT_GONE` |
| Ảnh, video phiếu | Lúc mất mạng không chụp được (báo ngay). Phiếu đã nhận chờ giá báo vẫn thêm được ảnh, video khi có mạng |
| Trả hàng lúc mất mạng | Chỉ với đơn không ghi nợ (khách lẻ, hoặc khách sỉ đã trả đủ), từ chi tiết đơn giữ trên máy. Tính tiền trả trên máy theo cùng quy tắc máy chủ, trừ phần đã trả trong các lần trả còn trên máy; hàng trả cộng lại vào lô cũ trên máy. Gửi kèm `expected_refund`; máy chủ tính khác thì thẻ "Cần xem lại" có "Ghi theo {số máy chủ tính}" |
| Đếm trước khi chốt ca | Màn Chốt ca lúc mất mạng dựng bảng đếm từ bản chụp (cả lô nhận trên máy), số đếm lưu trên máy (mã hóa, theo tài khoản, sạp, ca) và giữ lại khi có mạng. Có mạng mà số trên sổ đã khác lúc đếm thì báo đếm lại dòng đó. Chốt ca vẫn cần mạng; màn Ca lúc mất mạng có nút "Đếm hàng trước" |
| Test | Máy chủ: 2 bài trong `OfflineSyncTest`. App: `test/features/offline_group2_test.dart` (17 bài), sửa hai bài của `receive_test.dart` (mất mạng giữa chừng thì lần nhận vào hàng chờ; kéo xuống tải lại lỗi khi máy chưa có bản chụp) |

Giới hạn:

- Lô nhận trên máy chưa có trong báo cáo, sổ kho của CRM cho tới khi gửi; máy khác của cùng sạp chưa thấy lô đó.
- Trả hàng của đơn có ghi nợ, trả hàng của đơn chưa từng mở lúc có mạng vẫn cần mạng.
- Bảng đếm lúc mất mạng dùng số trên sổ theo bản chụp cộng giao dịch trên máy; đơn máy khác bán trong lúc đó chỉ hiện khi có mạng lại.

Đã chạy thử bản web với máy chủ xem thử (sqlite tạm): tạo phiếu chờ nhận PN-111226-01 (su su 8 bịch, cà rốt 5 bịch), tắt máy chủ; nhận su su đủ, cà rốt 4 bịch giá 165.000đ; màn Bán hàng có ngay lô nhận 11/12 (còn 4 bịch, giá 165.000đ), bán khách lẻ 2 bịch từ lô đó, màn Chờ gửi hiện đơn "Chờ phiếu". Đếm trước khi chốt ca (su su lô 07/12 đếm 205 kg, ghi chú, chi bốc xếp 50.000đ), rời màn rồi vào lại vẫn còn; bấm Chốt ca báo cần mạng. Bật máy chủ, bấm "Thử tải lại": bảng đếm của máy chủ giữ số đã đếm và khoản chi; lần nhận gửi trước (phiếu thành thiếu hàng, lô 20 và 21), đơn `DB-A1-081226-009` gửi sau với lô thật 21. Tắt máy chủ, trả 1 bịch của đơn đó: app tính 165.000đ trả tiền mặt; bật lại, lần trả lưu đúng 165.000đ, lô 21 cộng lại 1 bịch. Phiếu thứ hai PN-111226-02: danh sách Nhận hàng tự tải lại bản chụp, mất mạng vẫn mở được phiếu, nhận xong phiếu hiện "Đã nhận, chờ gửi"; có mạng thì gửi lên đúng.

Kiểm tra: `php artisan test` 328 bài đạt, `pint`, `phpstan` sạch; `flutter analyze` sạch, `flutter test` 836 bài đạt.

### 2.23 Rà lỗi phần mất mạng nhóm 1 và nhóm 2 (11/12/2026)

Đọc lại toàn bộ mã của mục 2.21 và 2.22 (hàng chờ, gửi bù, bản chụp, các màn và phần máy chủ) để tìm lỗi. Chỉ sửa app, máy chủ không đổi.

| Lỗi | Sửa |
|---|---|
| Nhận hàng lúc mất mạng mà gõ nhiều hơn số trên phiếu: lô trên máy hiện số đã gõ, máy chủ chỉ tính bằng số trên phiếu, bán quá phần đó thì đơn bị từ chối lúc gửi | Lô trên máy và dòng ở màn Chờ gửi tính bằng số trên phiếu; nội dung gửi giữ số đã gõ |
| Có mạng lại lúc đang đếm hàng: lô còn để nguyên số app điền sẵn mà số trên sổ đã đổi thì lặng lẽ lấy số mới, ô đếm vẫn hiện số cũ, chốt ca gửi số khác số trên màn | Tải lại bảng đang hiện thì mọi lô có số trên sổ đổi đều ghi "Đếm lại" và xóa ô đếm |
| "Sửa số tiền" một lần thu chờ gửi đúng lúc khách thêm lúc mất mạng của nó vừa lưu xong: bản sửa lấy lại mã khách tạm, lần thu đứng "Chờ khách" mãi, không chốt ca được | Bản sửa dựng từ bản đang có trên máy lúc bấm lưu; "Thu {nợ}", "Ghi theo", "Mở lại đơn" cũng vậy |
| Đơn vừa sửa hoặc vừa có trả hàng, mất mạng mở lại thì hiện bản giữ trước khi sửa; trả hàng lúc đó tính tiền theo số lượng, giá cũ | `saleChanged` bỏ bản giữ cũ; mất mạng thì hiện bản trong bộ nhớ kèm giờ đổi |
| Bấm "Ẩn" ở mục Đã gửi rồi mất mạng trước lần chụp sau: tồn và nợ trên máy hiện dư đúng bằng các đơn vừa bán | "Ẩn" chỉ đánh dấu ẩn (`OutboxOp.hidden`), giao dịch vẫn nằm trên máy đủ 24 giờ |
| Hộp trả hàng: số còn trả được trừ bằng số thực (2,3 − 1,1 ra 1,1999...), gõ đúng phần còn lại bị báo vượt | Cộng trừ theo phần nghìn |
| Lần nhận vừa gửi xong mà màn kiểm hàng còn giữ phiếu chờ nhận: màn bật lại ô kiểm, nhận lần nữa lúc mất mạng sinh thêm một lô trên máy | Màn hiện lần nhận đã gửi, không cho kiểm lại, và tải lại phiếu mỗi khi gửi bù xong |
| Bản chụp còn bản sửa cũ của phiếu mà phiếu trên màn đã là bản mới: lô trên máy dựng theo quy cách, số lượng cũ | Bản sửa không khớp thì không dựng lô trên máy |
| Lệnh tải lại bản chụp sau khi gửi xong tới lúc đang tải dở thì bị bỏ qua; bản tải dở có thể đã gồm giao dịch vừa gửi nên tồn, nợ trên máy bị tính hai lần, lô vừa nhận hiện hai lần | Tải thêm một lần ngay sau lần đang dở; lô bản chụp đã có thì không ghép lần hai |
| Máy chưa đọc được bảng kê các bản xem lại (một lần lỗi đọc) thì coi như chưa giữ gì cho tới khi tắt app, lần ghi sau còn đè mất bảng kê | Lỗi đọc thì lần sau đọc lại |
| Màn Chờ gửi dùng `ref` sau khi chờ hộp hỏi (màn đã đóng thì lỗi) | Lấy sẵn trước khi chờ |

Chưa sửa, cần thử trên máy Android thật: gói `flutter_secure_storage` 11.2.0 mặc định `resetOnError: true`, tức Keystore lỗi lúc đọc thì gói tự xóa hết kho bảo mật (cả khóa mã hóa dữ liệu) thay vì báo lỗi; khi đó hàng chờ gửi đang có không giải mã lại được. Đặt `resetOnError: false` thì ngược lại, Keystore hỏng hẳn sẽ khóa luôn phần mất mạng trên máy đó. Phải thử trên máy thật rồi mới chọn (cùng việc với mục 3.6 về Keystore).

Test: thêm 12 bài (`offline_more_test.dart` 20 bài, `offline_group2_test.dart` 24 bài). Kiểm tra: `flutter analyze` sạch, `flutter test` 848 bài đạt; `php artisan test` 328 bài đạt.

### 2.24 Thẻ báo mất mạng ở CRM (11/12/2026)

Theo yêu cầu "giống Facebook": thẻ nhỏ ở góc dưới bên trái, hiện trên cả trang đăng nhập và mọi trang CRM.

- Mất mạng: biểu tượng wifi gạch chéo, "Bạn đang mất kết nối mạng." và "Dữ liệu đang nhập vẫn được giữ nguyên.". Thẻ giữ tới khi có mạng lại, bấm X để ẩn. Đã ẩn mà vẫn bấm chuyển trang hay lưu lúc mất mạng thì thẻ hiện lại.
- Có mạng lại: biểu tượng wifi xanh, "Đã kết nối mạng trở lại." kèm nút "Tải lại" (tải lại dữ liệu trang, giữ dữ liệu đang nhập), tự ẩn sau 5 giây.
- Dải đỏ dưới thanh trên giờ chỉ báo trường hợp còn mạng mà không tới được máy chủ. Câu "Mất kết nối mạng..." của dải đó bỏ, vì thẻ đã báo; có mạng lại thì dải lỗi của lần bấm hỏng lúc mất mạng tự tắt.
- Nhận biết mất mạng theo sự kiện `online`/`offline` của trình duyệt (`useOnline` của VueUse): tắt wifi, rút cáp, chế độ máy bay. Bắt được wifi mà wifi không ra Internet thì trình duyệt vẫn coi là có mạng; lúc đó bấm gì hỏng sẽ hiện dải đỏ như trước.

Tệp: `resources/js/components/crm/ConnectionToast.vue` (mới), `layouts/app/CrmLayout.vue`, `layouts/auth/AuthSimpleLayout.vue`, `lib/icons.ts` (thêm `IconWifi`, `IconWifiOff`).

Đã thử trên trình duyệt (giả lập sự kiện mất mạng): thẻ hiện, bấm X ẩn, bấm hỏng lúc mất mạng thì hiện lại, có mạng lại thì đổi sang thẻ xanh, "Tải lại" tải lại trang và đóng thẻ, tự ẩn sau 5 giây; dải đỏ chỉ hiện khi còn mạng mà máy chủ không trả lời. Xem cả giao diện tối và màn hẹp 375px. Kiểm tra: `npm run types:check` sạch, `npx vp lint resources/js` sạch, `npm run build` dựng được.

### 2.25 Tooltip ở thanh bên thu gọn (11/12/2026)

Thanh bên thu gọn chỉ còn biểu tượng; trước đây chỉ có `title` của trình duyệt (hiện chậm, dễ không thấy). Giờ rê chuột hay dùng phím Tab tới biểu tượng thì hiện tooltip tối ở bên phải sau 0,15 giây, đi từ mục này sang mục khác thì hiện ngay.

- Mục điều hướng: tên mục, có việc chờ thì kèm số (ví dụ "Phiếu nhập hàng 3"). Link có `aria-label` là tên mục khi thu gọn.
- Biểu tượng đầu mối ở trên cùng: tên đầu mối và số sạp đang hoạt động. Ô tài khoản: "Tài khoản của tôi" và tên người dùng.
- Nút Đăng xuất chỉ có biểu tượng nên luôn có tooltip, cả khi thanh bên mở rộng. Các mục khác chỉ có tooltip khi thu gọn.

Tệp: `resources/js/components/crm/shell/Sidebar.vue` (dùng `components/ui/tooltip` có sẵn, bọc cả thanh bên trong `TooltipProvider`).

Đã thử trên trình duyệt: thu gọn thì rê vào "Phiếu nhập hàng" và "Đăng xuất" đều hiện tooltip đúng chỗ; mở rộng thì rê vào mục không hiện. Kiểm tra: `npm run types:check` sạch, `npx vp lint resources/js` sạch, `npm run build` dựng được.

### 2.26 Phím tắt hiển thị theo máy (11/12/2026)

Trước đây mọi máy đều thấy "Ctrl K" và "Enter". Giờ tên phím theo máy đang mở CRM:

| Chỗ hiện | Windows, Linux | Mac, iPad có bàn phím |
|---|---|---|
| Ô tìm chức năng trên thanh trên và bảng Trợ giúp | Ctrl K | ⌘K |
| Bảng Trợ giúp, dòng gợi ý ở màn tạo phiếu (Form) và ô Giá vốn ở màn phiếu (Show) | Enter | Return |

`↑ ↓`, `Esc`, `Tab` giữ nguyên. Phím tắt vẫn bắt cả Ctrl K lẫn ⌘K như trước, chỉ đổi chữ hiển thị. Ô tìm có thêm `aria-keyshortcuts`.

Nhận biết máy Apple qua `navigator.userAgentData.platform`, không có thì `navigator.platform`, cuối cùng là `userAgent` (iPad đời mới báo "MacIntel" nên vẫn khớp). CRM không dựng sẵn trên máy chủ (không có bản SSR), nên đọc lúc tải trang không lệch.

Tệp: `resources/js/lib/keys.ts` (mới), `components/crm/shell/CommandSearch.vue`, `components/crm/shell/HelpMenu.vue`, `pages/crm/receipts/Form.vue`, `pages/crm/receipts/Show.vue`.

Đã thử: trên trình duyệt máy Mac, ô tìm hiện ⌘K, bảng Trợ giúp hiện ⌘K, Return, ↑ ↓, Esc. Chạy riêng `keys.ts` với các giá trị của Windows, Linux, Mac, iPhone ra đúng tên phím. Kiểm tra: `npm run types:check` sạch, `npx vp lint resources/js` sạch, `npm run build` dựng được.

### 2.27 Mọi ô chọn đều có ô tìm (11/12/2026)

Rà toàn bộ ô chọn của CRM. Phần lớn đã dùng `Combobox` (có ô tìm, gõ không dấu vẫn tìm được) hoặc `StallSelect` (dựng trên `Combobox`). Còn 7 ô là `<select>` của trình duyệt, không tìm được; đã đổi hết sang `Combobox`:

| Trang | Ô chọn |
|---|---|
| Cài đặt | Ba ô giờ: Giờ chuyển ngày, Giờ nhắc sạp chốt ca, Giờ báo đầu mối sạp chưa chốt (48 mốc nửa tiếng; gõ "6" ra 06:00, 06:30, 16:00, 16:30) |
| Nhật ký | Loại thao tác |
| Nhân viên sạp | Trạng thái |
| Sản phẩm | Trạng thái |
| Ca và chốt ca | Trạng thái |
| Nhân viên đầu mối | Trạng thái (bộ lọc) và Mẫu quyền (hộp Thêm nhân viên) |

Sửa ở `Combobox`:

- Giá trị là số hoặc chuỗi (`generic="T extends string | number = number"`), trước chỉ nhận số. Các chỗ dùng cũ không phải sửa.
- Thêm prop `id` gắn lên nút của ô, để `<label for>` ở trang Cài đặt vẫn trỏ đúng.
- Mở ra thì cuộn tới mục đang chọn (danh sách giờ dài 48 dòng); cuộn bằng `scrollTop` của danh sách, không kéo trang.

Bỏ khối CSS `select.crm-input` trong `app.css` vì không còn `<select>` nào. Quy ước từ giờ: ô chọn mới dùng `Combobox`, không dùng `<select>`.

Tệp: `components/crm/Combobox.vue`, `pages/crm/settings/Index.vue`, `pages/crm/activity/Index.vue`, `pages/crm/catalog/Staff.vue`, `pages/crm/catalog/Products.vue`, `pages/crm/shifts/Index.vue`, `pages/crm/team/Index.vue`, `resources/css/app.css`.

Đã thử trên trình duyệt từng ô: gõ không dấu ra đúng mục ("cho xac" ra Chờ xác nhận, "ngung" ra Đã ngừng, "gia von" ra "Kế toán, thấy giá vốn"), Enter chọn, đường dẫn đổi `?status=...`, `?group=...`, chọn lại "Tất cả" thì bỏ lọc; ô giờ đổi được rồi bấm Hoàn lại (không lưu); ô Mẫu quyền mở đúng chỗ trong hộp thoại. Thử lại ô Sạp ở Đơn bán (ô cũ) vẫn chạy. Không có lỗi trong console. Kiểm tra: `npm run types:check` sạch, `npx vp lint resources/js` sạch, `npm run build` dựng được. Không đổi máy chủ nên không chạy lại `php artisan test`.

### 2.28 Thông báo đẩy qua Firebase, Android (11/12/2026)

Người dùng chọn: CRM gửi, app nhận. Mọi thông báo vào hộp thư của nhân viên sạp (phiếu nhập mới, nhắc giá báo, đổi giá báo, đổi giá bán mặc định, nhắc chốt ca, đầu mối xác nhận ca, thông báo chung soạn ở CRM) đều đẩy ra máy Android, màn khóa hiện tiêu đề và nội dung thật. Đầu mối vẫn dùng chuông trên CRM, không có đẩy tới trình duyệt. Chưa có dự án Firebase: cấu hình đọc từ `.env` (máy chủ) và `google-services.json` (app), thiếu thì mọi thứ chạy như cũ, chỉ không có thông báo đẩy. Hướng dẫn tạo dự án Firebase cho chủ dự án: `backend/docs/thong-bao-day-firebase.md`.

Máy chủ:

| Tệp | Việc |
|---|---|
| `app/Support/Push/FcmClient.php` | Gửi bằng API HTTP v1 của FCM, không dùng thư viện ngoài. Mã truy cập OAuth lấy bằng JWT ký RS256 (`openssl_sign`) bằng khóa trong tệp service account, giữ trong cache tới 5 phút trước khi hết hạn; 401 thì bỏ mã đang giữ. Nhắm máy bằng `message.fid` (Firebase Installation ID; trường `token` Google đã thôi khuyên dùng). Gửi song song mọi máy của một người (`Http::pool`). Kênh Android `market_notices`, biểu tượng `ic_notification`, màu `#0D8558`. Nội dung quá 400 ký tự thì cắt. 404, `UNREGISTERED`, `SENDER_ID_MISMATCH` hoặc `INVALID_ARGUMENT` nói về mã máy thì coi là mã hết hiệu lực |
| `app/Jobs/SendPushNotification.php` | Gửi cho mọi máy của một người có `fid` và quyền `authorized`/`provisional`; xóa máy có mã hết hiệu lực. Thông báo đã bị hoàn tác (giao dịch lỗi) thì không gửi |
| `app/Notifications/Channels/PushChannel.php` | Kênh thứ hai của `MarketNotification` (sau `database`). Chỉ nhân viên sạp, chỉ khi đã cấu hình FCM và người đó có máy nhận được. Hẹn việc gửi chạy sau khi đã trả lời (`dispatchAfterResponse`): người bấm Gửi không phải chờ Google, không cần tiến trình hàng đợi. Dữ liệu kèm: `notification_id`, `kind` |
| `app/Console/Commands/PushTest.php` | `php artisan market:push-test {số điện thoại}`: gửi thử tới mọi máy của một nhân viên sạp, không ghi vào hộp thư, in kết quả từng máy |
| `config/services.php`, `.env.example` | `FCM_CREDENTIALS`: đường dẫn tệp khóa service account (gợi ý `storage/app/private/firebase-service-account.json`, không lên git) |
| CRM, trang Thông báo | Hộp xác nhận gửi thông báo chung ghi "N máy hiện ngay trên màn hình" hoặc "Chưa bật, nhân viên thấy khi mở ứng dụng". Chưa cấu hình FCM thì hộp soạn có dòng báo chưa có thông báo đẩy |

App (`app_sap/`):

| Tệp | Việc |
|---|---|
| `pubspec.yaml` | Thêm `firebase_core` 5.2, `firebase_messaging` 17.1, `flutter_local_notifications` 23.0 |
| `lib/data/push/push_platform.dart` | `PushMessage` (tiêu đề, nội dung, `data`, màn cần mở `/thong-bao?id=...`), `PushPermission`, giao diện `PushPlatform` để bài thử thay bằng bản giả |
| `lib/data/push/firebase_push_platform.dart` | Bản thật: `Firebase.initializeApp()` lỗi (bản dựng không có `google-services.json`) thì tắt thông báo đẩy. Lấy mã máy bằng `register()` và `onRegistered` (API mới của `firebase_messaging` 17; `getToken` và `onTokenRefresh` đã bị đánh dấu bỏ). Tạo kênh `market_notices`; thông báo tới lúc app đang mở thì tự hiện bằng `flutter_local_notifications` |
| `lib/data/push/push_controller.dart` | Đăng nhập, đổi tài khoản, mở khóa vân tay, mở app khi đang đăng nhập: xin quyền thông báo rồi `PUT /me/push-installations/{mã cài đặt}`. Mã cài đặt là UUID tạo một lần, giữ ở SharedPreferences. Firebase cấp mã mới thì gửi lại, mã hết hiệu lực thì gửi `fid: null`; Firebase chậm trả mã thì dùng mã đã gửi lần trước; cùng mã trong một phiên đăng nhập thì không gửi trùng. Thông báo tới lúc đang mở thì hiện lên và tải lại số chưa đọc. Bấm vào thông báo (app đang chạy, ở nền, hay đã tắt hẳn) thì mở `/thong-bao?id=<mã>`; chưa đăng nhập thì giữ lại, màn Đăng nhập mở nó sau khi đăng nhập xong |
| `lib/main.dart`, `features/auth/login_screen.dart`, `api/api_paths.dart` | Khởi động thông báo đẩy cùng app; đăng nhập xong mở thông báo đang chờ thay cho Bán hàng; `ApiPaths.pushInstallation` |
| Android | Quyền `POST_NOTIFICATIONS`; kênh, biểu tượng (`res/drawable/ic_notification.xml`, chiếc lá một màu) và màu mặc định trong `AndroidManifest.xml` cho thông báo hệ thống tự hiện khi app ở nền. Plugin `com.google.gms.google-services` 4.4.4 chỉ áp dụng khi có `android/app/google-services.json` (tệp đã thêm vào `.gitignore`). Bật core library desugaring (`desugar_jdk_libs` 2.1.4) cho `flutter_local_notifications`. Nâng AGP 9.0.1 lên 9.1.1 (theo hướng dẫn của `flutter_local_notifications` 23; AGP 9.0.1 không tìm ra nền tảng `android-37.0` đã cài) và Gradle 9.1.0 lên 9.3.1. `compileSdk = 37` vì `flutter_local_notifications` 23 và `androidx.core` 1.19 đòi; `targetSdk`, `minSdk` vẫn theo Flutter |

Bài thử: máy chủ thêm `tests/Feature/Api/PushNotificationTest.php` (10 bài: JWT ký đúng và dùng lại mã truy cập, nội dung gửi đi, xóa máy có mã hết hiệu lực, lỗi `INVALID_ARGUMENT` ở phần nội dung thì giữ máy, lỗi máy chủ Google thì giữ máy, chưa cấu hình thì không gọi mạng, đầu mối không nhận, thông báo bị hoàn tác thì không gửi, cắt nội dung dài, lệnh `market:push-test`) và một bài ở `SystemPagesTest` (hộp soạn báo số máy). App thêm `test/features/push_test.dart` (13 bài) và một bài ở `auth_test.dart` (bấm thông báo lúc chưa đăng nhập, đăng nhập xong mở đúng thông báo).

Kiểm tra: `php artisan test` 339 bài đạt (6.008 phép kiểm), Pint và PHPStan sạch, `npm run types:check`, `npx vp lint resources/js` sạch, `npm run build` dựng được; `flutter analyze` sạch, `flutter test` 862 bài đạt, `flutter build apk --debug` dựng được cả khi không có và khi có `google-services.json` (thử bằng một tệp giả rồi xóa). Cài bản debug lên máy ảo Pixel 8 (Android API 37) không có cấu hình Firebase: app mở bình thường tới màn Đăng nhập, nhật ký ghi "Thông báo đẩy tắt: chưa cấu hình Firebase", không lỗi.

Cài Firebase (cùng ngày): người dùng tạo dự án **CrmMarket** (`crmmarket-cc943`). Tạo khóa service account ở Firebase console, lưu ở `backend/storage/app/private/firebase-service-account.json`, `backend/.env` có `FCM_CREDENTIALS`. Đăng ký app Android bằng FlutterFire CLI 1.5 theo lựa chọn "Flutter" của Firebase; Firebase CLI trên máy đăng nhập tài khoản khác nên chạy bằng khóa service account (cách làm ghi trong `backend/docs/thong-bao-day-firebase.md`). FlutterFire tải `google-services.json` và sinh `lib/firebase_options.dart`, `firebase.json`; cả ba không lên git vì kho mã để công khai, app vẫn đọc cấu hình Android từ `google-services.json`.

Thử thật trên máy ảo Pixel 8 (Android API 37, có Google Play) với một tài khoản nhân viên sạp tạm tạo rồi xóa, nối CRM ở máy này:

- Lần đầu app không lấy được mã máy: `firebase_messaging` 17 tắt cách nhận theo Firebase Installation ID nếu `AndroidManifest.xml` thiếu `firebase_messaging_installation_id_enabled = true`. Đã thêm; sau đó máy chủ nhận được mã máy.
- App ở nền: `market:push-test` báo Đã gửi, thông báo hiện trên thanh trạng thái với biểu tượng chiếc lá, kênh `market_notices`, màu `#0D8558`.
- App đang mở: thông báo do app tự hiện (kênh `market_notices`).
- App không chạy, bấm thông báo: app mở thẳng màn Thông báo, thông báo đó được đánh dấu đã đọc trên máy chủ.
- Thấy một lỗi: bấm thông báo lúc danh sách còn đang tải thì máy chủ đã ghi đã đọc nhưng danh sách vẫn hiện "2 thông báo chưa đọc" (danh sách gửi đi trước lệnh đánh dấu). Sửa ở `NoticesNotifier` (`lib/features/more/more_providers.dart`): nhớ các thông báo đã đọc trên máy, danh sách về sau còn ghi chưa đọc thì sửa lại. Thêm bài thử ở `more_test.dart` (bỏ phần sửa thì bài này hỏng).
- Android không giao thông báo đẩy cho app đã bị "Buộc dừng" tới khi mở lại app; đã ghi vào tài liệu.

Kiểm tra sau đợt này: `flutter analyze` sạch, `flutter test` 863 bài đạt, `php artisan test` 339 bài đạt (máy chủ không đổi code).

### 2.29 Sửa lỗi không gửi được phiếu nhập cho sạp (11/12/2026)

Người dùng báo CRM không gửi được phiếu nhập. Làm lại trên trình duyệt: tạo phiếu, bấm Gửi cho sạp, xác nhận "Gửi phiếu" thì hiện hộp "Rời trang mà chưa lưu?" và phiếu không được gửi. Lưu nháp, Lưu thay đổi phiếu đang chờ sạp nhận và Hủy phiếu cũng bị chặn như vậy mỗi khi biểu mẫu có thay đổi.

Nguyên nhân: `pages/crm/receipts/Form.vue` chặn rời trang bằng `router.on('before')`, và chỉ bỏ qua chặn khi cờ `passing` bật. Cờ này được bật trong `onStart` của lệnh lưu, nhưng Inertia phát sự kiện `before` trước `onStart`, nên chính lệnh lưu bị coi là rời trang. Sửa: bật `passing` ngay trước khi gọi `router.post`/`router.put` (lưu, gửi, hủy phiếu), tắt lại ở `onFinish` để sửa tiếp rồi rời trang vẫn được hỏi.

Đã thử trên trình duyệt: tạo phiếu PN-111226-01 cho Sạp A1 và gửi được; máy ảo Android đăng nhập nhân viên Sạp A1 nhận thông báo đẩy "Có phiếu nhập hàng mới", phiếu hiện ở Nhận hàng, Cần làm. Sửa số lượng 50 thành 60 rồi Lưu thay đổi được. Sửa rồi bấm sang Tồn kho vẫn hỏi "Rời trang mà chưa lưu?". Kiểm tra: `npm run types:check`, `npx vp lint resources/js`, Prettier sạch, `npm run build` dựng được.

### 2.30 Công tắc bật, tắt thông báo đẩy trong app (11/12/2026)

Màn Tài khoản của app sạp (Thêm, Tài khoản) có thêm khối "Nhận thông báo đẩy" với công tắc, nằm giữa vân tay và Giao diện, cả điện thoại lẫn tablet. Mặc định bật.

- Tắt: app gọi `DELETE /me/push-installations/{mã cài đặt}` (API đã có), máy chủ thôi gửi tới máy này; thông báo tới lúc app đang mở cũng không hiện; Firebase cấp mã mới cũng không gửi. Thông báo vẫn vào hộp thư. Lựa chọn lưu trên máy (`push.wanted`), giữ qua đăng xuất, đăng nhập.
- Bật lại: xin quyền thông báo nếu máy chưa cho phép, gửi mã máy như lúc đăng nhập.
- Máy chặn quyền thông báo của app: dòng mô tả đổi màu cam, chỉ đường vào Cài đặt của máy. Quay lại app (hoặc mở màn Tài khoản) thì app đọc lại quyền, không hỏi lại, và báo máy chủ nếu quyền đã đổi.
- Tắt lúc mất mạng: báo "Đã lưu trên máy này, chưa báo được máy chủ", lần quay lại app hoặc mở app sau gọi lại.
- Bản cài chưa có Firebase: công tắc mờ, ghi "Bản cài này chưa có thông báo đẩy".

Tệp: `lib/data/push/push_controller.dart` (`PushSettings`, `pushSettingsProvider`, `setWanted`, `sync`, hàng đợi gửi và gỡ chạy lần lượt), `push_platform.dart` và `firebase_push_platform.dart` (thêm `permission()` đọc quyền không hỏi), `features/more/account_screen.dart` (khối `_PushBox`), `widgets/more_widgets.dart` (`MoreSwitch` nhận `onChanged: null` thì mờ đi), `main.dart` (quay lại app thì `sync()`), dòng mô tả mục Tài khoản ở màn Thêm. Bài thử: `FakePushPlatform` chuyển sang `test/support/fake_push.dart` và có sẵn trong `FakeApi`; thêm 5 bài ở `push_test.dart`, 2 bài ở `more_test.dart`.

Kiểm tra: `flutter analyze` sạch, `flutter test` 870 bài đạt. Thử trên máy ảo: tắt thì máy chủ không còn máy này (`market:push-test` báo chưa có máy nào bật thông báo), thoát ra vào lại app vẫn tắt; bật lại thì máy chủ có lại mã máy, gửi thử tới nơi.

### 2.31 Phím tắt theo nhóm cho các chức năng CRM (11/12/2026)

Mỗi chức năng trong ô tìm chức năng và menu Tạo mới có phím tắt, ghi ngay bên phải dòng đó. Phím của từng mục khai báo trong `lib/nav.ts` (trường `shortcut`), bộ bắt phím ở `lib/shortcuts.ts`, gắn một lần trong `CrmLayout.vue`. Chỉ ghi và chỉ chạy các mục người dùng có quyền.

- **Đi tới trang: G rồi phím** (bấm G, nhả ra rồi bấm phím, chờ tối đa 2 giây). T Tổng quan vựa, F Tổng quan thương lái, J Tổng quan NCC, P Phiếu nhập hàng, K Tồn kho, D Điều chỉnh tồn, B Đơn bán, R Khách trả hàng, C Ca và chốt ca, N Khách của sạp, E Nhà cung cấp (công nợ), L Lợi nhuận đầu mối, U Doanh thu sạp, O Lợi nhuận theo lô, H Hao hụt, S Sạp, V Nhân viên sạp, M Sản phẩm, A Nhà cung cấp (danh mục), I Thông báo, Y Nhật ký, Q Nhân viên đầu mối, X Cài đặt. Không chạy khi đang gõ trong ô nhập hay đang mở hộp thoại. Bấm G thì cuối màn hình hiện dòng nhắc.
- **Tạo mới: Ctrl + chữ** (⌘ + chữ trên máy Mac), theo yêu cầu dùng tổ hợp phím. Ctrl+I Phiếu nhập hàng, Ctrl+D Điều chỉnh tồn, Ctrl+G Sản phẩm, Ctrl+U Nhà cung cấp, Ctrl+J Khách sỉ, Ctrl+O Sạp, Ctrl+E Nhân viên sạp, Ctrl+B Thông báo chung. Chỉ dùng chữ trình duyệt nhường cho trang web và không đụng việc gõ chữ; không dùng T, W, N (trình duyệt không nhường), R, P, F, L, S, A, C, V, X, Z (tải lại, in, tìm, thanh địa chỉ, lưu, sao chép, dán), Y (làm lại trên Windows), H, M, Q (máy Mac). Chạy được cả khi đang gõ trong ô nhập; biểu mẫu đang sửa dở thì vẫn hỏi "Rời trang mà chưa lưu?". Trên máy Mac chỉ nhận ⌘, vì Control + chữ là phím sửa chữ của macOS. Đang mở hộp thoại thì không mở trang mới, phím vẫn bị giữ lại để trình duyệt không làm việc riêng (Ctrl+D đánh dấu trang).
- Menu Tạo mới đang mở: bấm riêng chữ là đủ, mũi tên lên xuống để chọn. Bấm phím tắt mở trang khác thì menu và bảng Trợ giúp tự đóng.
- Bảng Trợ giúp (nút ? hoặc bấm phím ?) liệt kê đủ ba nhóm: phím chung, Đi tới trang theo nhóm của thanh bên, Tạo mới. Bổ sung sau: **Ctrl+Shift+S** (⌘+Shift+S trên Mac) thu gọn, mở thanh bên, chạy cả khi đang gõ trong ô nhập, có trong Phím chung và trên nút thu gọn. Không dùng riêng Ctrl+Shift như ý ban đầu vì trùng phím chuyển kiểu gõ của Unikey, EVKey và phím đổi bàn phím của Windows.
- Sửa kèm một lỗi cũ lộ ra khi thử: gõ vào ô lọc rồi chuyển trang ngay (bấm thanh bên, phím tắt) trong vòng 350 ms thì lần lọc đang chờ chạy ở trang sau (Danh mục sản phẩm bị lọc theo chữ gõ ở trang Tồn kho) hoặc chặn mất lần chuyển trang. `useFilters` giờ bỏ lần lọc đang chờ khi đang rời trang hoặc trang đã đóng.

Tệp mới: `lib/shortcuts.ts`, `components/crm/shell/ShortcutKeys.vue` (phím hiện trên dòng), `ShortcutHint.vue` (dòng nhắc sau khi bấm G). Sửa: `lib/nav.ts`, `lib/keys.ts` (thêm `mod`), `CommandSearch.vue`, `CreateMenu.vue`, `HelpMenu.vue`, `CrmLayout.vue`, `composables/useFilters.ts`.

Kiểm tra: `npm run types:check`, `vp lint`, `vp fmt --check`, `npm run build` đạt. Thử trên trình duyệt (máy Mac): G rồi R mở Khách trả hàng, G rồi K mở Tồn kho; ⌘I mở Tạo phiếu nhập hàng; ⌘G lúc đang gõ trong ô lọc mở Thêm sản phẩm, trang sau không bị lọc nhầm; ⌘D lúc hộp thoại đang mở không làm gì; gõ "gk" trong ô nhập không nhảy trang; ⌘J lúc phiếu đang sửa dở thì hỏi trước khi rời trang; phím ? mở bảng Trợ giúp. Chưa thử Ctrl trên máy Windows.

### 2.32 Chi phí phát sinh trên Tổng quan (11/12/2026)

Trước đây Tổng quan bỏ qua chi phí phát sinh sạp ghi lúc chốt ca (bốc xếp, cước xe, lương, khoản khác, mục 2.13): ô "Tiền các sạp đã thu" chưa trừ khoản này trong khi tiền sạp nộp về đầu mối đã trừ, và "Lợi nhuận các sạp" chỉ là doanh thu trừ giá báo.

- **Tiền thực tế = tiền đã thu − phát sinh**, đúng bằng tiền sạp nộp về đầu mối (`Shift::dueAmount`). Không lấy doanh thu − phát sinh như ý ban đầu vì doanh thu gồm cả phần khách ghi nợ, sạp chưa cầm tiền; sạp không bán nợ thì hai cách ra cùng một số.
- **Lợi nhuận các sạp** trừ thêm phát sinh (`net_profit`). Trên dữ liệu mẫu 7 ngày: 2,9 triệu thành 441 nghìn.
- Ô "Tiền các sạp đã thu" đổi thành **"Tiền thực tế các sạp"**; thêm ô **"Chi phí phát sinh"** (tăng so với kỳ trước thì tô đỏ); thêm khung **"Chi phí phát sinh"** chia theo loại kèm dòng đối chiếu đã thu − phát sinh = tiền thực tế; bảng "Hiệu quả theo sạp" thêm cột "Phát sinh" và "Tiền thực tế".
- Ca chưa chốt đã có doanh thu nhưng chưa có phát sinh: ô Chi phí phát sinh ghi "thiếu N ca chưa chốt".
- `StallReportService::summarize` thêm `expenses_total`, `net_collected`, `net_profit` vào tổng, theo ngày, theo sạp; thêm `expensesByKind`. Báo cáo Doanh thu sạp làm theo ở mục 2.36.

Tệp: `StallReportService.php`, `DashboardController.php` (thêm `expenses_by_kind`, `open_shifts_count`), `pages/crm/Dashboard.vue`. Test: `ShiftExpenseTest::test_dashboard_subtracts_expenses_from_cash_and_stall_profit`.

### 2.33 Biểu đồ Dòng tiền nhiều đường (11/12/2026)

Biểu đồ "Diễn biến theo ngày" của Tổng quan:

- Nút **Dòng tiền** (mặc định) vẽ chung ba đường cùng đơn vị tiền: Doanh thu (xanh lá), Tiền thực tế (xanh ngọc), Phát sinh (cam). Ba ô chú thích ghi tổng của kỳ và phần trăm so với kỳ trước; bấm để ẩn, hiện từng đường, luôn giữ ít nhất một đường. Trục dọc tự co theo các đường đang hiện. Rê chuột hiện số của cả ba đường trong ngày.
- Lợi nhuận đầu mối, Lợi nhuận sạp, Số đơn vẫn vẽ một đường so với đường nét đứt của kỳ trước: lợi nhuận có thể âm và lợi nhuận đầu mối tính theo ngày nhận hàng, số đơn khác đơn vị, nên không vẽ chung với dòng tiền.
- `components/crm/LineChart.vue` nhận thêm `series` để vẽ nhiều đường; cách vẽ cũ giữ nguyên.

### 2.34 Favicon và cài CRM thành ứng dụng (PWA) (11/12/2026)

- Favicon và biểu tượng vẽ lại từ logo lá ở thanh bên (nền `#0d8558`, lá trắng), thay favicon của Laravel: `favicon.svg`, `favicon.ico` (16, 32, 48), `apple-touch-icon.png` (180), `public_html/icons/` cỡ 192 và 512, bản thường (bo góc) và bản maskable (nền phủ kín). Ảnh PNG dựng bằng Chrome chạy ẩn vì máy không có công cụ đổi SVG sang PNG; script dựng đã xóa.
- `/manifest.webmanifest` (`PwaManifestController`): tên theo `APP_NAME`, mở được khi chưa đăng nhập. `app.blade.php` gắn manifest, `theme-color` và các thẻ cho iOS.
- `public_html/sw.js`: trang luôn lấy mới từ máy chủ, mất mạng thì hiện `offline.html` (nút Thử lại, có mạng lại tự tải lại); chỉ lưu tệp dựng `/build/assets/*`, giữ tối đa 120 tệp; yêu cầu Inertia, API, ảnh chứng từ đi thẳng tới máy chủ. Chỉ đăng ký ở bản dựng. Sửa `sw.js` hay `offline.html` thì đổi `VERSION` trong `sw.js`.
- Nút **Cài ứng dụng** trên thanh trên (`lib/pwa.ts`, `components/crm/shell/InstallApp.vue`): Chrome, Edge, Android mở hộp cài của trình duyệt; Safari trên iPhone, iPad hiện cách thêm vào màn hình chính; đã cài hoặc trình duyệt không hỗ trợ thì ẩn.
- `.htaccess` bắt `sw.js` không lưu đệm khi Apache có `mod_headers`. Máy chủ thật phải chạy HTTPS thì trình duyệt mới cho cài.

Kiểm tra: `PwaManifestTest` (2 bài). Trong khung trình duyệt của app: service worker chạy, manifest trả `application/manifest+json`, các biểu tượng và trang offline tải được; giả lập sự kiện `beforeinstallprompt` thì nút hiện, bấm gọi hộp cài rồi ẩn. Chưa thử cài thật trên Chrome, Edge, iPhone, chưa thử trang offline khi mất mạng thật.

### 2.35 Đổi tên hiển thị thành Sạp Rau Củ (11/12/2026)

- `APP_NAME="Sạp Rau Củ"` trong `.env.example` (và `.env` của máy đang làm): logo thanh bên, trang đăng nhập, tiêu đề tab, tên ứng dụng khi cài đều lấy theo. Đổi thêm tên dự phòng trong `app.ts`, `app.blade.php`, `PwaManifestController` và câu gửi thử của `market:push-test`. Tên trên tiêu đề tab gắn lúc dựng nên phải `npm run build` lại.
- Giữ nguyên mã gói `vn.claudemarket.app_sap` (Firebase đăng ký theo mã này), tên cơ sở dữ liệu `claude_market`, tên kho và tên dự án trong tài liệu. Tên app sạp trên điện thoại vốn đã là "Sạp Rau Củ".
- Máy chủ đang chạy phải sửa `APP_NAME` trong `.env` của nó, dựng lại giao diện và khởi động lại. Máy đã cài CRM thành ứng dụng có thể hiện tên cũ một thời gian.
- **Cập nhật 21/12/2026:** tên hiển thị trong mã nguồn đã đổi tiếp thành **Nông Sản Số** từ commit `731ddcc` (15/12/2026), ở cả CRM (`.env.example`, tên dự phòng, trang lỗi, lời của Mầm) lẫn app sạp (tên dưới biểu tượng, tiêu đề, các câu nhắc). Mã nguồn `backend/` và `app_sap/` không còn chỗ nào ghi "Sạp Rau Củ". `.env` trên VPS cũng đã đổi ngày 21/12/2026 (xem mục 3). Máy đã cài CRM thành ứng dụng có thể còn hiện tên cũ cho tới khi cài lại.

### 2.36 Báo cáo Doanh thu sạp trừ chi phí phát sinh (11/12/2026)

Báo cáo Doanh thu sạp (`/reports/stall-revenue`) tính cùng cách với Tổng quan (mục 2.32):

- Dải chỉ số thêm **Chi phí phát sinh** (ghi số ca chưa chốt chưa gồm) và **Tiền thực tế** (tiền đã thu − phát sinh, bằng tiền sạp nộp về). **Lợi nhuận các sạp** là sau phát sinh, dòng phụ ghi số trước phát sinh.
- Bảng theo ca ngày và bảng theo sạp thêm cột **Phát sinh** và **Tiền thực tế**; cột Lợi nhuận sạp và Biên tính sau phát sinh, nên ngày chi nhiều có thể âm. Ngày chỉ có phát sinh mà không bán cũng hiện trong bảng.
- Thêm khung **Chi phí phát sinh** theo loại, kèm dòng đối chiếu đã thu − phát sinh = tiền thực tế.
- Bảng theo sản phẩm đổi tên cột thành "Lợi nhuận trước phát sinh", vì phát sinh không chia theo sản phẩm.
- `ReportController::stallRevenue` thêm `expenses_by_kind` và `open_shifts_count`; các số còn lại có sẵn từ `StallReportService::summarize`.

Kiểm tra: `ShiftExpenseTest::test_stall_revenue_page_subtracts_expenses_like_the_dashboard`. Trên dữ liệu mẫu, tiền thực tế từng ca khớp cột Phải nộp ở bảng Tiền nộp về đầu mối (ca 08/12: 1.590.000đ, ca 10/12: 3.025.000đ).

### 2.37 Hiện "bán lúc mất mạng" (11/12/2026)

Đơn bán, lần thu nợ sạp ghi trên máy lúc mất mạng rồi gửi bù có `offline_at` (giờ bấm lưu, mục 2.21). Trước đây chỉ lưu, nay CRM và app sạp đều hiện. Đơn, lần thu vẫn mang giờ và thuộc ca đang mở lúc máy chủ nhận; nhãn ghi giờ bán trên máy, thêm ngày khi khác ngày máy chủ nhận (bán 23:50, sáng hôm sau mới có mạng).

- **Máy chủ:** `Present::sale`, `Present::collection` đã trả `offline_at`; thêm `offline_at` vào `sale` của dòng sổ nợ (`Present::debtEntry`), dùng chung cho API app và CRM. `docs/api-app-sap.md` ghi các chỗ trả trường này.
- **CRM:** thành phần `OfflineMark.vue` (nhãn cam "Bán lúc mất mạng, 11:36", rê chuột xem giờ máy chủ nhận và ca tính vào). Trang Đơn bán: nhãn dưới cột Thời gian và ở đầu chi tiết đơn; Lịch sử của đơn tách hai bước "Bán lúc mất mạng" và "Máy chủ nhận đơn gửi bù". Sổ nợ của khách: nhãn ở dòng đơn ghi nợ ("Bán") và dòng thu nợ ("Thu").
- **App sạp:** `Sale.offlineAt`, `DebtCollection.offlineAt`, `LedgerSale.offlineAt`, hàm `offlineStamp` ở `core/format.dart`. Thẻ đơn trên điện thoại: biểu tượng mất mạng và chữ "Bán lúc mất mạng 15:21." ở dòng cuối; bảng đơn trên tablet: biểu tượng trước giờ, bấm giữ xem giờ bán; chi tiết đơn: hộp ghi chú giờ bán trên máy, giờ máy chủ nhận. Sổ nợ: cột Chứng từ thêm ", bán lúc mất mạng 15:21" hoặc ", thu lúc mất mạng 15:30".

Kiểm tra: `tests/Feature/Crm/OfflineMarkTest.php` (danh sách đơn, chi tiết đơn, sổ nợ mang `offline_at`, đơn gửi ngay là `null`); `test/features/offline_mark_test.dart` (3 bài: đọc `offline_at`, ghi thêm ngày khi qua nửa đêm, chữ ở sổ nợ). Trên CRM xem thử: gắn `offline_at` cho một đơn ghi nợ trong cơ sở dữ liệu xem thử, nhãn hiện đúng ở danh sách, chi tiết, lịch sử đơn và sổ nợ. Chưa xem trên app chạy thật.

### 2.38 Chống DDoS và tấn công (11/12/2026)

Rà toàn hệ thống. Đã có từ trước: đăng nhập giới hạn 5 lần một phút theo số điện thoại và địa chỉ, 20 lần sai mỗi 15 phút theo số trên mọi địa chỉ, so mật khẩu giả để không dò được số nào có tài khoản; token app có hạn; danh sách tối đa 100 dòng một trang, báo cáo tối đa 366 ngày và 2.000 dòng; tệp tải lên kiểm loại và cỡ, lưu ở ổ riêng tư; chống gửi trùng bằng `Idempotency-Key`. Chỗ hở đã vá:

- **Giới hạn tần suất chung** (`AppServiceProvider::configureRateLimiting`): API app 600 lệnh một phút mỗi tài khoản, 60 lệnh một phút mỗi địa chỉ khi chưa đăng nhập (`throttleApi`); trang CRM 1.000 lệnh một phút mỗi tài khoản, 120 mỗi địa chỉ khi chưa đăng nhập (`ThrottleRequests::using('web')`); tải ảnh, video nhận hàng 30 tệp một phút và 300 tệp một giờ mỗi tài khoản (`throttle:uploads`). Mức đặt rộng để app gửi bù cả trăm đơn hay trang tải vài trăm ảnh sản phẩm không chạm ngưỡng. API vượt mức trả 429 `TOO_MANY_REQUESTS` kèm `Retry-After` và `meta.retry_after`.
- **App sạp gặp 429:** hàng chờ gửi bù coi là lỗi chờ được (như mất mạng), giao dịch ở trạng thái chờ rồi gửi lại theo nhịp 5 đến 60 giây, không sang "Cần xem lại" (`sync.dart`, `ApiException.isTooMany`). Tải ảnh gặp 429 thì dừng loạt tệp còn lại.
- **Header bảo vệ trình duyệt** (`SecurityHeaders`, áp cho mọi câu trả lời): `X-Frame-Options: SAMEORIGIN` và `frame-ancestors 'self'` chống nhúng trang để lừa bấm, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy` tắt camera, micro, vị trí, `Cross-Origin-Opener-Policy`; HSTS khi chạy https ở production. `public_html/.htaccess` thêm ba header cho tệp tĩnh và chặn tệp ẩn (`.env`, `.git`), chừa `.well-known`.
- **Địa chỉ thật sau proxy:** `config/trustedproxy.php` đọc `TRUSTED_PROXIES`. Để trống thì không tin header `X-Forwarded-For` (ai cũng tự gửi được để né giới hạn đăng nhập); chạy sau Cloudflare hay bộ cân bằng tải thì khai dải IP của proxy, không thì mọi người dùng chung một địa chỉ và cùng bị chặn.
- **Giới hạn ảnh mỗi dòng phiếu nhận:** tối đa 30 ảnh (`MARKET_MAX_IMAGES_PER_LINE`), quá thì 409 `MEDIA_IMAGE_LIMIT` (`meta.max_images`). Trước đây ảnh không giới hạn, một tài khoản bị lộ lấp đầy được ổ đĩa.
- **Dọn bảng phình:** `IdempotencyKey` xóa bản ghi quá 60 ngày (`model:prune`, 02:30); `sanctum:prune-expired` xóa token app hết hạn quá 24 giờ (02:40).
- `docs/api-app-sap.md`: mục "Giới hạn tần suất", mã `TOO_MANY_REQUESTS`, `MEDIA_IMAGE_LIMIT`.

Kiểm tra: `tests/Feature/SecurityHardeningTest.php` (header trên trang và API, khách gọi API quá 60 lần bị 429 còn địa chỉ khác vẫn gọi được, mức giới hạn trang CRM, địa chỉ sau proxy chỉ đọc khi proxy được tin, dọn mã chống gửi trùng cũ); `ReceiptTest` thêm giới hạn ảnh mỗi dòng và giới hạn tải tệp; `offline_test.dart` thêm bài 429. Trên CRM xem thử: trang và API trả đủ header, `X-RateLimit-Limit` là 1000 khi đã đăng nhập, 60 với API chưa đăng nhập.

Việc ở tầng máy chủ, không làm được trong mã (ghi ở mục 3.6): đặt CRM sau Cloudflare hay WAF để chặn DDoS lớn (tầng ứng dụng chỉ chặn được một máy hay một tài khoản gửi dồn dập), `APP_DEBUG=false`, https và `SESSION_SECURE_COOKIE=true`, giới hạn `post_max_size`, `upload_max_filesize` của PHP vừa với video tối đa, cache bằng Redis thay cho cơ sở dữ liệu khi lượng gọi lớn.

### 2.39 Rà lại chống DDoS và tấn công, lượt hai (11/12/2026)

Rà lại sau mục 2.38, tìm chỗ lớp giới hạn không với tới và chỗ kẻ chưa đăng nhập làm đầy ổ đĩa hay cơ sở dữ liệu được. Đã vá:

- **Người chưa đăng nhập gọi trang bên trong CRM không bị giới hạn.** Laravel xếp `ThrottleRequests` sau bước xác thực, nên lệnh chưa đăng nhập bị chuyển về `/login` trước khi tới lớp giới hạn "web" (đã thử: bỏ bản sửa thì 121 lệnh liên tiếp vẫn nhận 302). `ThrottleWebPages` bọc lớp giới hạn "web" và `bootstrap/app.php` xếp nó ngay trước bước xác thực (`prependToPriorityList`); phiên đã mở nên vẫn tính theo tài khoản khi đã đăng nhập, theo địa chỉ mạng khi chưa.
- **Mỗi lệnh không cookie mở một phiên mới, bảng `sessions` phình mãi.** `GuestFloodGuard` chạy trước khi mở phiên: lệnh không kèm token (API) hay không kèm cookie phiên do máy chủ cấp (CRM) được 120 lần một phút mỗi địa chỉ mạng, quá thì 429 mà không mở phiên, không cấp cookie. Cookie tự bịa không giải mã được nên vẫn bị đếm. Lệnh đã mang dấu đăng nhập không bị đếm, nên nhiều máy chung một mạng (chợ, 4G) không chặn nhau.
- **Lỗi nghiệp vụ ghi cả vết gọi hàm vào log.** `DomainException` (sai mật khẩu, hết hàng, phiếu đã đóng...) bị ghi như lỗi thật: `storage/logs/laravel.log` trên máy phát triển đã 45 MB sau ba ngày, 5.701 lần ghi. Trên máy chủ thật, ai cũng gửi sai mật khẩu liên tục được để làm đầy ổ đĩa. Giờ `dontReport(DomainException::class)`; lỗi thật mỗi loại ghi tối đa 60 lần một phút (`$exceptions->throttle`). `.env.example` ghi thêm `LOG_STACK=daily`, `LOG_LEVEL=warning` cho máy chủ thật.
- **Bảng `cache` không tự xóa dòng hết hạn.** Bộ đếm giới hạn tần suất tạo khóa theo từng địa chỉ mạng, từng số điện thoại thử đăng nhập; cache lưu trong cơ sở dữ liệu chỉ xóa khi đúng khóa đó được đọc lại. Lệnh mới `market:prune-cache` xóa dòng và khóa hết hạn, chạy mỗi giờ.
- **Thử mật khẩu với mỗi lần một số điện thoại khác.** Giới hạn cũ tính theo số điện thoại nên không chặn được; mỗi lần thử tốn một phép băm mật khẩu, gọi dồn dập là làm nghẽn bộ xử lý. `LoginThrottle` thêm lớp theo địa chỉ mạng: 30 lần sai một phút trên mọi số, chung cho CRM và app, quá thì 429.
- **Lệnh nặng** (`throttle:heavy`, 60 lần một phút mỗi tài khoản): bốn trang báo cáo của CRM, `GET /offline/snapshot` và `GET /reports/summary` của app.
- **Máy nhận thông báo đẩy:** mỗi tài khoản giữ tối đa 10 máy (`PushInstallationController::MAX_PER_USER`), đăng ký thêm thì gỡ máy lâu không thấy nhất. Trước đây một tài khoản bị lộ đăng ký được vô số mã máy giả, mỗi thông báo phải gửi tới từng mã.
- **`public_html/.htaccess`:** chỉ `index.php` được chạy, tệp `.php` khác và các đường dẫn máy quét hay dò (`wp-admin`, `wp-content`, `wp-includes`, `cgi-bin`) bị từ chối ngay ở máy chủ web, không khởi động Laravel. Chưa thử trên Apache (máy này không có): sau khi đưa lên hosting cần mở thử trang đăng nhập và đăng nhập app một lần.
- **`APP_DEBUG=true` lỡ để trên máy chủ thật:** `AppServiceProvider` tự tắt khi `APP_ENV=production`, vì trang lỗi chi tiết lộ biến môi trường và mật khẩu cơ sở dữ liệu.
- `TeamController::updatePermissions`: mảng `levels`, `stall_ids` có giới hạn số phần tử.

Đã soát và không thấy lỗi: mọi lệnh API lấy dữ liệu theo sạp của tài khoản (không đọc được chứng từ sạp khác bằng cách đổi số trong đường dẫn); không có câu SQL ghép chuỗi từ dữ liệu người dùng; tệp tải lên kiểm loại thật của tệp, lưu ở ổ riêng tư, tên tệp do máy chủ đặt; ảnh sản phẩm kiểm kích thước trước khi giải nén; không có `v-html` với dữ liệu người dùng; đăng ký, quên mật khẩu của Fortify đều tắt; `composer audit` không có cảnh báo. `npm audit` không chạy được vì `.npmrc` trỏ tới kho npmmirror không hỗ trợ lệnh này.

Kiểm tra: `SecurityHardeningTest` thêm 7 bài (lệnh không đăng nhập bị chặn trước khi mở phiên và bảng `sessions` không thêm dòng, khách có cookie thật bị giới hạn trước bước kiểm đăng nhập, một địa chỉ thử nhiều số bị chặn ở cả hai cửa đăng nhập, lỗi nghiệp vụ không ghi log, lệnh nặng có giới hạn riêng, dọn bảng cache, tắt debug ở production); chạy lại cả tệp với `SESSION_DRIVER=database CACHE_STORE=database` cũng đạt. `PushInstallationLimitTest` 2 bài. Trên CRM xem thử (phiên và cache lưu trong sqlite): đăng nhập sai nhận 422, đăng nhập đúng vào được Tổng quan với `X-RateLimit-Limit: 1000`, trang báo cáo mở được. Máy phát triển chỉ trả khoảng 1,5 lệnh một giây nên không đẩy được quá 120 lệnh một phút để thấy 429 trên máy chủ chạy thật; phần này chỉ có test.

Chỗ còn hở, mã không vá được: lệnh API kèm token bịa vẫn tốn một câu truy vấn mỗi lần và không bị đếm (đếm thì chặn nhầm người dùng thật chung địa chỉ mạng); tấn công từ rất nhiều địa chỉ cùng lúc thì mỗi địa chỉ vẫn nằm dưới ngưỡng. Hai kiểu này phải chặn ở Cloudflare hay WAF của hosting (mục 3.6).

### 2.40 Tự dọn phiên và cache trong storage để đỡ tốn inode (11/12/2026)

Hosting dùng chung tính mỗi tệp, mỗi thư mục là một inode. Hai chỗ trong `storage` sinh tệp theo lượng truy cập:

- **Phiên** khi `SESSION_DRIVER=file`: mỗi phiên một tệp ở `storage/framework/sessions`. Laravel chỉ dọn phiên hết hạn theo kiểu rút thăm (2 trên 100 lệnh), lúc vắng thì tệp cũ nằm lại lâu; bot và máy quét gọi không kèm cookie nên mỗi lệnh mở một phiên chỉ dùng một lần.
- **Cache** khi `CACHE_STORE=file`: mỗi khóa một tệp nằm trong hai tầng thư mục riêng (tới ba inode một khóa) và Laravel không bao giờ tự xóa. Bộ đếm giới hạn tần suất của mục 2.38, 2.39 tạo khóa theo từng địa chỉ mạng, nên với cache dạng tệp thì đây là chỗ phình nhanh nhất.

Đã làm:

- Lệnh mới `market:prune-sessions`, chạy 10 phút một lần: xóa phiên quá `SESSION_LIFETIME` phút không dùng, và xóa sớm phiên của khách chưa đăng nhập sau 30 phút không dùng (`MARKET_GUEST_SESSION_MINUTES`, để 0 thì tắt). Chạy được với phiên dạng tệp (đọc tệp, phiên không có khóa `login_web_` là của khách) lẫn phiên trong bảng `sessions` (`user_id` trống là khách). Phiên đã đăng nhập không bị đụng tới trước hạn. Bật `SESSION_ENCRYPT=true` thì không đọc được nội dung tệp, chỉ dọn theo hạn chung.
- `market:prune-cache` (mục 2.39) giờ dọn cả cache dạng tệp: xóa tệp có 10 chữ số đầu (giây hết hạn) đã qua, chừa tệp giữ mãi, `.gitignore` và tệp không phải của cache; thư mục rỗng được gỡ ở lần chạy sau, khi đã rỗng hơn 10 phút, để không gỡ đúng lúc một lệnh sắp ghi vào.
- **Trang để lâu rồi mới gửi form** (phiên đã bị dọn nên sai mã chống giả mạo, mã 419): thay cho trang lỗi, `bootstrap/app.php` cho quay lại đúng trang đó kèm câu "Trang để lâu nên đã hết hạn. Hãy thử lại."; trang tải lại với mã mới, bấm gửi lần nữa là được. Lệnh chờ JSON vẫn nhận 419.
- `.env.example` ghi rõ nên để phiên và cache là `database` (không tạo tệp nào), và biến `MARKET_GUEST_SESSION_MINUTES`.

Cả hai lệnh chạy theo lịch nên máy chủ phải có cron `schedule:run` mỗi phút. Không có cron thì phiên vẫn được Laravel dọn kiểu rút thăm, còn cache dạng tệp không ai dọn.

Kiểm tra: `tests/Feature/StoragePruneTest.php` 5 bài (tệp phiên do chính Laravel ghi: phiên khách mất sau 30 phút, phiên đăng nhập thật còn tới 120 phút, `.gitignore` được chừa; tắt hạn sớm của khách; phiên trong cơ sở dữ liệu; tệp cache do chính Laravel ghi và thư mục rỗng; form gửi sau khi phiên bị dọn). Chạy hai lệnh trên cơ sở dữ liệu xem thử: xóa 8 phiên khách quá 30 phút và 18 dòng cache hết hạn, 5 phiên đã đăng nhập còn nguyên. Trên CRM xem thử, gửi đăng nhập với mã chống giả mạo sai nhận 303 về `/login` và trang nhận đúng câu báo. Chưa chạy trên hosting thật với phiên dạng tệp.

### 2.41 Sửa lỗi 502 khi tải lại trang CRM (12/12/2026)

Trên `app.clawfree.io.vn`, tải lại `/catalog/staff` nhận "502 Bad Gateway". Log nginx: `upstream sent too big header while reading response header from upstream` (39 lần, 01:18 đến 01:22). Laravel không lỗi gì, log trống.

- **Nguyên nhân:** middleware `AddLinkHeadersForPreloadedAssets` ghi vào header `Link` mọi tệp Vite tách ra cho trang. `/catalog/staff` có 31 tệp nên `Link` dài 3.253 byte, cộng hai cookie (914 byte) và các header khác thì tổng khoảng 4.720 byte, vượt bộ đệm 4 KB mặc định của nginx (`fastcgi_buffer_size`). Bấm chuyển trang trong CRM thì không lỗi: Inertia chỉ lấy dữ liệu trang, không có `Link`, header khoảng 1.474 byte. Vì vậy chỉ tải lại trang, mở link trực tiếp hay mở tab mới mới gặp.
- **Sửa mã:** `bootstrap/app.php` dùng `AddLinkHeadersForPreloadedAssets::using(8)`, header `Link` chỉ giữ 8 tệp đầu (khoảng 946 byte, không đổi theo số tệp của trang). Thẻ `<link rel="modulepreload">` trong HTML vẫn tải đủ các tệp còn lại. Test mới `tests/Feature/PreloadLinkHeaderTest.php`: giả 25 tệp tải trước thì `Link` chỉ có 8; bỏ giới hạn thì bài báo lỗi (25 thay vì 8).
- **Sửa nginx trên VPS** (cấu hình không nằm trong kho): khối `location = /index.php` của `/etc/nginx/sites-available/app.clawfree.io.vn` thêm `fastcgi_buffer_size 32k; fastcgi_buffers 16 16k;`. Bản cũ lưu ở `/root/app.clawfree.io.vn.nginx.bak-20261212012416`.
- **Rà cả 60 đường dẫn GET** trên VPS (đo header Laravel trả, đăng nhập bằng tài khoản Admin cho CRM và nhân viên sạp cho API, phiên và cache trong bộ nhớ nên không ghi gì vào cơ sở dữ liệu). Trước bản sửa, khi tải lại trang: 13 trang vượt 4 KB và sẽ 502 giống vậy (`/payables` 4.802 byte, `/catalog/staff`, `/sales`, `/team`, `/customers`, `/adjustments`, `/stock`, `/shifts`, `/customers/{id}`, `/receipts/{id}`, `/catalog/products`, `/receipts/create`, `/receipts`); 13 trang khác sát ngưỡng (3.806 đến 4.026 byte: các trang báo cáo, `/stock/closed`, `/catalog/suppliers`, `/catalog/stalls`, `/settings`, `/shifts/{id}`, `/returns`, `/activity`, `/account`, `/notifications`). Sau bản sửa mọi trang tải đủ đều 2.413 byte. API của app sạp khoảng 550 byte, không có `Link` và cookie.
- **Chỗ duy nhất header còn đổi theo dữ liệu:** tải ảnh, video chứng từ (`/receipt-media/{id}` và `GET /api/v1/receipt-media/{id}`) đưa tên tệp gốc vào `Content-Disposition`. Tên thường (56 ký tự có dấu) thêm khoảng 260 byte; tên dài nhất cột cho phép (255 ký tự toàn chữ có dấu) khoảng 2.575 byte, tổng khoảng 4,1 KB. Với bộ đệm 4 KB cũ sẽ 502, với 32 KB thì không sao. Lúc rà chưa có tệp chứng từ nào trong cơ sở dữ liệu nên chỉ tính bằng mã.

Kiểm tra: `php artisan test` 366 bài đạt, `pint` sạch. Commit `8afd79c`, GitHub Actions triển khai xong lúc 01:26; đo lại trên VPS `/catalog/staff` còn 2.413 byte, log nginx không còn `too big header` sau 01:22:10.

### 2.42 Trang lỗi 403, 404, 429, 500, 502, 503 (12/12/2026)

Trước đây gõ đường dẫn vào mục không có quyền thì hiện trang `crm/Forbidden` nằm trong khung CRM (vẫn có thanh bên), còn 404, 500 là trang tiếng Anh mặc định của Laravel. Giờ mọi lỗi có trang riêng, cùng một kiểu:

- **Khung chung** `resources/views/errors/layout.blade.php`: logo lá và tên ở góc trên, thẻ giữa trang có thẻ giá treo như ở sạp ghi mã lỗi (lắc nhẹ, tắt khi máy bật giảm chuyển động), nhãn loại lỗi, tiêu đề, lời giải thích, nút, chân trang ghi mã lỗi và thời điểm để báo lại. Màu theo biến của `app.css`, có giao diện tối theo cookie hay lựa chọn `appearance`. Tự đứng một mình: CSS, hình và mã nằm cả trong tệp, không dùng Vite, cơ sở dữ liệu hay phiên, nên vẫn hiện được khi lỗi nằm ở chính các phần đó hay lúc đang triển khai.
- **403** (vàng): "Bạn chưa được cấp quyền vào trang này" kèm lý do theo từng mục do `EnsureCrmAccess::reason()` soạn: chưa có quyền ở mục nào, chỉ được xem chưa được thao tác (mở trang tạo khi chỉ có quyền xem), cần quyền giá vốn, mục chỉ chủ đầu mối dùng. Nút Về Tổng quan và Quay lại. Lệnh JSON nhận cùng lý do ở `message`.
- **404** (xanh): đường dẫn sai, chứng từ đã xóa hay thuộc sạp ngoài phạm vi. **429** (vàng): đếm ngược theo `Retry-After` rồi tự tải lại. **500** (đỏ): không lộ chi tiết lỗi, nhắc báo đơn vị cài đặt kèm mã lỗi và thời điểm; máy phát triển (`APP_DEBUG=true`) vẫn thấy trang lỗi chi tiết của Laravel. **503** (xanh dương, lúc `artisan down --retry=15` khi triển khai): đếm ngược rồi tự tải lại. Các mã 4xx, 5xx khác dùng `4xx.blade.php`, `5xx.blade.php`.
- **502** (đỏ): Laravel không chạy được khi PHP-FPM ngừng, nên lệnh mới `php artisan market:error-pages` dựng `resources/views/errors/502.blade.php` thành tệp tĩnh `public_html/errors/502.html` cho nginx trả (`error_page 502 504 /errors/502.html;`), đếm ngược 20 giây rồi tự thử lại. Sửa khung hay trang 502 thì chạy lại lệnh; test báo lỗi nếu tệp tĩnh cũ.
- **Bấm chuyển trang trong CRM** (lệnh Inertia GET) mà gặp 403, 404, 429 hay 500: `bootstrap/app.php` báo Inertia tải lại cả trang (409 kèm `X-Inertia-Location`) để hiện đúng trang lỗi, thay vì hiện trang HTML trong khung nổi. Gửi form bị chặn vẫn trả 403 như cũ.
- Bỏ `resources/js/pages/crm/Forbidden.vue`.

Kiểm tra: `tests/Feature/Crm/ErrorPagesTest.php` 11 bài (404 cho đường dẫn lạ, 403 kèm lý do khi gõ đường dẫn, lý do "chỉ được xem" ở trang tạo phiếu, chuyển trang trong CRM nhận 409 tải lại, 500 không lộ chi tiết khi tắt debug, 503 và 429 đếm ngược theo `Retry-After`, mã 4xx khác, API vẫn trả JSON, giao diện tối theo cookie, tệp 502 tĩnh khớp bản Blade); 6 tệp test cũ đổi từ kiểm `crm/Forbidden` sang kiểm nội dung trang 403. `php artisan test` 377 bài đạt, `pint` sạch, `phpstan` 0 lỗi, `npm run types:check` sạch. Đã mở cả sáu trang trên trình duyệt ở cỡ máy tính và điện thoại, giao diện sáng và tối.

Trên VPS sau khi triển khai (commit `6987675`): đường dẫn lạ trả trang 404 mới; tài khoản số 5 (đã tắt Điều chỉnh tồn) mở `/adjustments`, `/team`, `/payables` nhận trang 403 với đúng lý do từng mục, `/stock` vẫn mở được; API vẫn trả JSON. Nginx thêm `error_page 502 504 /errors/502.html;`; thử bằng một đường dẫn tạm trỏ tới ổ cắm PHP không tồn tại thì nhận mã 502 và đúng trang 502 (giống hệt tệp trong kho), rồi gỡ đường dẫn tạm. Chưa xem trang 500 và 503 chạy thật trên VPS (cần gây lỗi hay bật bảo trì); trang 503 sẽ hiện ở lần triển khai kế tiếp.

### 2.43 Tạm tắt chức năng Nhân viên đầu mối, bật lại bằng .env (12/12/2026)

Chưa dùng nhân viên đầu mối nên tạm tắt. Công tắc `MARKET_WHOLESALE_STAFF` (`config/market.php`, khóa `wholesale_staff`), **mặc định tắt**; đặt `true` trong `.env` rồi dựng lại cache cấu hình (bước `config:cache` của lần triển khai) để bật. Tài khoản và bảng quyền đã có vẫn giữ nguyên trong cơ sở dữ liệu.

Khi tắt:

- Trang Nhân viên đầu mối (`/team`, `/team/{id}/permissions` và các lệnh thêm, sửa, khóa, đặt lại mật khẩu, lưu quyền) trả 404 (middleware `crm.staff`, `EnsureWholesaleStaffEnabled`).
- Mục "Nhân viên đầu mối" biến khỏi thanh bên, ô tìm chức năng (Ctrl K), danh sách phím tắt và phím G rồi Q: máy chủ chia sẻ `auth.features.wholesale_staff`, `lib/nav.ts` dùng khóa `team` thay cho `owner`.
- Tài khoản nhân viên đầu mối không đăng nhập CRM được, nhận câu "Tài khoản nhân viên đầu mối đang tạm tắt. Hãy báo chủ đầu mối." (chỉ báo sau khi đúng mật khẩu, sai mật khẩu vẫn báo sai như mọi tài khoản). Phiên đang mở bị đăng xuất ở lần bấm kế tiếp với cùng câu báo. Lý do chặn luôn đăng nhập: trang quản lý bị ẩn thì chủ đầu mối không khóa hay đổi quyền các tài khoản này được, để chúng dùng tiếp là hở.
- Nhân viên đầu mối không nhận thông báo của CRM (`Notifier::wholesaler`).
- Cách làm: `User::usesCrm()` chỉ nhận nhân viên đầu mối khi công tắc bật, nên mọi chỗ kiểm quyền CRM (`EnsureCrmUser`, `CrmAccess::level`, chia sẻ props) theo cùng một chỗ; `User::isWholesaleStaff()` nhận ra loại tài khoản cả khi đang tắt.

Kiểm tra: `tests/Feature/Crm/WholesaleStaffFeatureTest.php` 7 bài (trang 404 với chủ đầu mối khi tắt và quyền không bị đổi, trang mở được khi bật, cờ chia sẻ cho thanh bên, nhân viên không đăng nhập được, phiên đang mở bị đăng xuất, không nhận thông báo, bật lại thì tài khoản và quyền dùng tiếp). Bỏ middleware chặn thì bài trang 404 báo lỗi. `phpunit.xml` đặt `MARKET_WHOLESALE_STAFF=true` để các bài cũ về nhân viên đầu mối chạy như trước. `php artisan test` 384 bài đạt, `pint` sạch, `phpstan` 0 lỗi, `types:check` và `vp lint` sạch. Chưa xem thanh bên trên trình duyệt vì MySQL của máy phát triển đang tắt.

Trên VPS sau khi triển khai (commit `2458f4e`, `.env` không có biến nên công tắc tắt): chủ đầu mối mở `/team` và `/team/5/permissions` nhận 404, Tổng quan và Cài đặt vẫn mở, props có `"features":{"wholesale_staff":false}` nên thanh bên ẩn mục; tài khoản số 5 mở `/stock` bị đưa về `/login` với câu "Tài khoản nhân viên đầu mối đang tạm tắt. Hãy báo chủ đầu mối." Ba tài khoản nhân viên đầu mối số 5, 6, 7 không vào CRM được cho tới khi bật lại.

### 2.44 Thông báo đẩy tới trình duyệt cho người dùng CRM (12/12/2026)

Người dùng muốn: đã cài CRM thành ứng dụng (PWA) trên Windows, Mac, chưa mở lên, sạp báo đã nhận hàng hoặc đã chốt ca thì máy vẫn hiện thông báo. Làm bằng Web Push qua Firebase, dùng lại hộp thư, bảng `push_installations` và `FcmClient` của mục 2.28; trình duyệt là một nền tảng nữa (`web`) bên cạnh Android. Mọi thông báo vào chuông của người dùng CRM (`Notifier::wholesaler`) đều được đẩy, không riêng hai loại trên. Ngày 12/12/2026 đã khai Web app tên "CRM" trong dự án Firebase CrmMarket và điền `FCM_WEB_*` vào `.env` của máy phát triển (không dùng khóa VAPID riêng); VPS chưa điền. Thiếu `FCM_WEB_*` thì CRM không hiện nút bật, mọi thứ chạy như cũ. Hướng dẫn: `backend/docs/thong-bao-day-firebase.md`, phần "Trình duyệt của người dùng CRM".

Máy chủ:

| Tệp | Việc |
|---|---|
| `config/services.php`, `.env.example` | `FCM_WEB_API_KEY`, `FCM_WEB_APP_ID`, `FCM_WEB_SENDER_ID` (bắt buộc), `FCM_WEB_VAPID_KEY` (để trống thì Firebase dùng khóa Web Push mặc định). Mã dự án lấy từ tệp service account |
| `app/Support/Push/WebPush.php` | Cấu hình giao cho trình duyệt (`config()`, null khi thiếu), đường dẫn mở khi bấm (`openPath`), bảng chứng từ của từng loại thông báo (`target`, phải khớp `notificationTarget()` ở `lib/notifications.ts`), tên cookie nhận ra trình duyệt |
| `app/Services/PushInstallations.php` | Phần ghi, gỡ máy và giới hạn 10 máy mỗi tài khoản, tách từ controller của app để CRM dùng chung. `Api\V1\PushInstallationController` gọi sang đây, cách chạy không đổi |
| `Crm\System\BrowserPushController`, `routes/web.php` | `PUT`, `DELETE /push-installations/{mã cài đặt}` (phiên CRM, giới hạn 30 lần mỗi phút). `PUT` ghi máy nền tảng `web` và đặt cookie `crm_push_device` (HttpOnly, một năm); chưa khai Web app thì 404 |
| `NotificationController::open` | `GET /notifications/{mã}/open`: đánh dấu đã đọc rồi chuyển tới chứng từ; thông báo của người khác hoặc không còn thì về trang Thông báo. Chưa đăng nhập thì qua trang đăng nhập rồi quay lại |
| `app/Notifications/Channels/PushChannel.php` | Đẩy cho cả người dùng CRM (`usesCrm()`), kèm `data.url` là đường dẫn `open` ở trên. Nhân viên sạp như cũ |
| `app/Support/Push/FcmClient.php` | Thêm khối `webpush` (`Urgency: high`, `TTL` 3 ngày: máy tắt quá 3 ngày thì thông báo cũ không dội lên, vẫn nằm ở chuông). Một tin dùng chung cho Android và web |
| `app/Listeners/ReleaseBrowserPush.php` | Đăng xuất: gỡ trình duyệt này (theo cookie). Người khác đăng nhập trên cùng trình duyệt: gỡ đăng ký của người trước, để không thấy thông báo của nhau |
| `Crm\AccountController::password` | Đổi mật khẩu: gỡ các trình duyệt khác của mình, giữ trình duyệt đang dùng. Khóa tài khoản, đặt lại mật khẩu thì `AccountService::revokeAccess` vốn đã gỡ hết |
| `HandleInertiaRequests` | Chia sẻ `push` (cấu hình Firebase hoặc null) cho trang CRM |
| `market:push-test {số điện thoại}` | Nhận cả số của người dùng CRM, gửi thử tới các trình duyệt đã bật |

Giao diện:

| Tệp | Việc |
|---|---|
| `package.json` | Thêm `firebase` 13.5. Chỉ tải khi người dùng bật hoặc đang bật thông báo (hai tệp tách riêng, khoảng 18 kB sau nén) |
| `resources/js/lib/push.ts` | Trạng thái `unavailable`, `off`, `on`, `blocked`. Bật: xin quyền thông báo, `register()` của Firebase với service worker của CRM (không cần `firebase-messaging-sw.js`), nhận Firebase Installation ID ở `onRegistered` rồi `PUT` lên máy chủ. Lựa chọn lưu ở localStorage theo từng tài khoản. Mỗi lần mở CRM mà đang bật thì đăng ký lại ngầm. Nghe tin của service worker: `crm-push` tải lại số chưa đọc, `crm-open` mở trang của thông báo |
| `components/crm/shell/PushToggle.vue` | Dải trong bảng của chuông: nút **Bật thông báo**, **Tắt**, câu chỉ đường khi trình duyệt đang chặn quyền, câu nhắc thêm vào màn hình chính trên iPhone, iPad. Máy chủ chưa cài hoặc trình duyệt không hỗ trợ thì ẩn |
| `public_html/sw.js` (`crm-v2`) | Sự kiện `push`: hiện thông báo (tiêu đề, nội dung, biểu tượng lá), báo các cửa sổ CRM đang mở. Sự kiện `notificationclick`: có cửa sổ CRM thì đưa lên và mở trang trong đó, chưa mở thì mở cửa sổ mới; đường dẫn ngoài CRM thì về trang Thông báo |

Quyết định: thông báo đẩy sống lâu hơn phiên đăng nhập (phiên CRM hết hạn sau 2 giờ không dùng, trình duyệt vẫn nhận tới khi đăng xuất, đổi tài khoản, đổi mật khẩu ở máy khác hoặc bị khóa), vì mục đích là nhận khi chưa mở CRM. Service worker chỉ đăng ký ở bản dựng nên `vp dev` không có thông báo đẩy.

Kiểm tra: `tests/Feature/Crm/BrowserPushTest.php` 15 bài (cấu hình chia sẻ, đăng ký, cập nhật, gỡ, không gỡ được máy của người khác, sạp chốt ca thì đẩy tới trình duyệt kèm đường dẫn và khối `webpush`, nhân viên ngoài phạm vi không nhận, bấm thì đánh dấu đã đọc và mở chứng từ, đăng xuất, đổi tài khoản, đăng nhập lại, đổi mật khẩu, giới hạn số máy, lệnh gửi thử); `PushNotificationTest` đổi bài "đầu mối không được đẩy" thành hai bài mới. `php artisan test` 400 bài đạt, `pint` sạch, `phpstan` 0 lỗi, `types:check` sạch, `vp check` sạch với các tệp của mục này. Trong khung trình duyệt của app, bản dựng chạy ở `localhost` với cấu hình Web app giả: service worker `crm-v2` chạy, dải ở chuông hiện câu "trình duyệt đang chặn" (khung này chặn quyền thông báo); giả tin `crm-open` thì CRM mở đúng phiếu `PN-111226-01` và thông báo thành đã đọc; giả tin `crm-push` thì số trên chuông tăng mà không tải lại trang. `sw.js` chạy trong môi trường giả của Node: hiện đúng tiêu đề, nội dung, tin hỏng vẫn hiện một dòng, bấm thì chọn đúng cửa sổ hoặc mở mới. 

Thử thật ngày 12/12/2026 trên máy phát triển, Chrome đã cài trên máy chạy bằng hồ sơ tạm (Playwright, đã cho phép thông báo cho `localhost:8000`), với Web app thật: bấm chuông rồi **Bật thông báo** thì Firebase Installations và FCM Registration đều trả 200, máy chủ ghi một dòng `web` có FID, dải đổi sang "Đang bật trên máy này"; `php artisan market:push-test 0901555001` báo "Đã gửi", service worker nhận sự kiện `push` với đúng dạng tin `{ notification: { title, body }, data: { kind, url } }` và thông báo "Thử thông báo đẩy" hiện trên máy. Trên hồ sơ Chrome mới tinh, thông báo đầu tiên tới chậm hơn 40 giây (Chrome còn đang nối với máy chủ đẩy của Google), các lần sau tới trong vài giây. Các dòng `web` của lần thử đã xóa khỏi cơ sở dữ liệu. **Chưa thử**: bấm vào thông báo thật của hệ điều hành, nhận khi cửa sổ CRM đã đóng, Edge và Safari, và trên VPS.

Trên VPS sau khi triển khai (commit `1d82b28`, 12/12/2026): quy trình "Triển khai CRM lên VPS" chạy xong, `https://app.clawfree.io.vn/login` trả 200, `/sw.js` là bản `crm-v2`. Cùng ngày đã thêm ba dòng `FCM_WEB_API_KEY`, `FCM_WEB_APP_ID`, `FCM_WEB_SENDER_ID` vào `.env` của VPS (sau dòng `FCM_CREDENTIALS`, khóa service account trên VPS cùng dự án `crmmarket-cc943`), chạy `php artisan config:cache` và nạp lại `php8.5-fpm`; `WebPush::config()` trên VPS trả đủ cấu hình, trang đăng nhập vẫn 200. Bản `.env` trước lưu ở `/root/app.clawfree.io.vn.env.bak-20261212031543`. Chưa bật và nhận thử trên VPS vì cần đăng nhập CRM thật trên máy người dùng.

### 2.45 Hướng dẫn từng bước cho người mới dùng CRM (12/12/2026)

Người dùng muốn: người mới vào CRM có các bước hướng dẫn chỉ vào từng vùng trên màn hình để nắm hết chức năng (kiểu product tour). Dùng thư viện Driver.js (giấy phép MIT), khung hướng dẫn tô theo màu của CRM, có giao diện tối.

Cách chạy:

- **Phần giới thiệu** (khóa `main`): tự mở ở lần đầu đăng nhập. Đi qua thanh bên theo từng nhóm (mỗi mục có một câu giải thích và phím tắt G rồi phím), ô tìm chức năng, Tạo mới, chuông, cài ứng dụng, Trợ giúp, giao diện sáng tối, ô tài khoản. Chỉ hiện mục người dùng có quyền. Bước đầu có nút "Tôi đã quen CRM, tắt hướng dẫn". Đi hết thì nối luôn hướng dẫn của trang đang mở.
- **Hướng dẫn từng trang**: 28 trang có hướng dẫn riêng 2 đến 6 bước (dải chỉ số, thẻ trạng thái, hàng lọc, bảng, nút của trang...), tự mở ở lần đầu mở trang. Bước nào không thấy vùng tương ứng (không có quyền, chưa có dữ liệu, màn hình hẹp) thì bỏ qua; riêng các bước của thanh bên trên màn hình hẹp thì đặt khung ở giữa.
- Đóng giữa chừng hay đi hết đều tính là đã xem. Chuyển trang thì hướng dẫn đang mở tự đóng. Không tự mở khi trang đang mở sẵn hộp thoại (`?new=1`) hay ở trang lỗi.
- **Menu Trợ giúp** (nút ?): mục Hướng dẫn có nút "Hướng dẫn trang …", "Giới thiệu các chức năng CRM" và công tắc "Tự mở hướng dẫn khi vào một trang lần đầu".

| Tệp | Việc |
|---|---|
| Migration `2026_12_12_090000_add_tour_state_to_users_table.php` | `users.tours_seen` (JSON, các hướng dẫn đã xem: `main` và tên trang như `crm/receipts/Index`), `users.tours_auto` (mặc định bật). Lưu trên máy chủ để đổi máy vẫn giữ |
| `Crm\System\TourController`, `routes/web.php` | `POST /tours/seen` (khóa dạng tên trang, giữ tối đa 100 khóa, 60 lần mỗi phút), `PUT /tours/auto` (30 lần mỗi phút). Ai dùng CRM cũng tự ghi của mình |
| `HandleInertiaRequests` | Chia sẻ `tour: { seen, auto }`, null ở trang đăng nhập |
| `resources/js/lib/tours.ts` | Toàn bộ nội dung: phần giới thiệu dựng từ `lib/nav.ts` theo quyền, `PAGE_TOURS` cho từng trang |
| `resources/js/lib/nav.ts` | Mỗi nhóm có `key` (cho `data-tour="nav-<key>"`), mỗi mục có `guide` (câu giới thiệu trong phần giới thiệu) |
| `resources/js/lib/tourRunner.ts` | Bộ chạy trên Driver.js: lọc bước theo phần tử đang hiện, ghi đã xem, bật tắt tự mở; nút Tiếp, Quay lại, Xong tiếng Việt |
| `components/crm/shell/TourHost.vue`, `CrmLayout.vue` | Tự mở theo trang; gắn `data-tour` cho ô tìm, Tạo mới, chuông, cài ứng dụng, Trợ giúp, giao diện |
| `components/crm/shell/HelpMenu.vue` | Mục Hướng dẫn ở đầu bảng Trợ giúp |
| `PageHeader.vue`, `TabBar.vue`, `Sidebar.vue` và 10 trang | Thuộc tính `data-tour` làm mốc cho các bước (`page-actions`, `tabs`, `filters`, `dash-*`, `receipt-*`, `shift-confirm`, `perm-*`, `settings-*`, `account-*`, `list`) |
| `resources/css/app.css` | Kiểu của khung hướng dẫn (`.crm-tour`), viết ngoài `@layer` để thắng `driver.css` |

Kiểm tra: `tests/Feature/Crm/TourTest.php` 8 bài (người mới chưa xem gì và đang bật tự mở, trang đăng nhập không chia sẻ, ghi một lần và chia sẻ ở trang sau, nhân viên chỉ xem cũng tự ghi được của mình, bật tắt tự mở, khóa sai dạng bị từ chối, chỉ giữ 100 khóa mới nhất, khách và nhân viên sạp không ghi được). `php artisan test` 408 bài đạt, `pint` sạch, `phpstan` 0 lỗi, `types:check` sạch, `vp lint` sạch, `vp check` sạch với các tệp của mục này. Trên khung trình duyệt của app, bản dựng ở `localhost:8000` với một tài khoản chủ đầu mối tạm (đã xóa sau khi thử): phần giới thiệu 17 bước tự mở, đi hết thì nối hướng dẫn Tổng quan; mở 26 trang đều tự mở đúng hướng dẫn với số bước như dự kiến (Khách trả hàng chỉ còn 1 bước vì dữ liệu mẫu chưa có lần trả nào, hộp thư Thông báo trống thì bỏ bước danh sách); chưa mở được hai trang Nhân viên đầu mối và Phân quyền vì chức năng đang tắt (mục 2.43); nút ở menu Trợ giúp, "Tôi đã quen CRM" và công tắc tự mở đều ghi đúng xuống cơ sở dữ liệu; giao diện tối hiển thị đúng. Cơ sở dữ liệu của máy phát triển đã chạy migration này (kèm hai migration 11/12 còn thiếu ở máy). Người dùng đang có tài khoản cũng sẽ thấy phần giới thiệu một lần sau khi triển khai; bấm "Tôi đã quen CRM" là tắt.

Trên VPS sau khi triển khai (commit `c378d52`, 12/12/2026): quy trình "Triển khai CRM lên VPS" chạy xong mọi bước, gồm `php artisan migrate --force` (thêm hai cột `tours_seen`, `tours_auto`). `https://app.clawfree.io.vn/login` trả 200, `GET /tours/seen` trả 405 (đường dẫn đã có, chỉ nhận POST), tệp JS và CSS của bản dựng có mã hướng dẫn. Chưa đăng nhập CRM thật trên VPS để xem hướng dẫn chạy.

### 2.46 Nhóm Tổng quan: Tổng quan vựa, Tổng quan thương lái, Tổng quan NCC (15/12/2026)

Thanh bên có nhóm **Tổng quan** đứng đầu với ba trang, cùng bộ lọc kỳ và vựa, so với kỳ trước dài bằng kỳ này:

| Trang | Đường dẫn, phím | Quyền | Nội dung |
|---|---|---|---|
| Tổng quan vựa | `/` (`crm.dashboard`), G rồi T | Ai dùng CRM cũng mở | Trang Tổng quan cũ, đổi tên. Doanh thu, lợi nhuận, tiền thực tế, phát sinh, khách nợ của các vựa, việc cần xử lý, hiệu quả theo vựa, doanh thu theo sản phẩm, khách nợ nhiều nhất, hoạt động gần đây. Bỏ ba khối đã chuyển đi: ô và đường Lợi nhuận thương lái, khối Phiếu nhập hàng, dòng Nợ nhà cung cấp |
| Tổng quan thương lái | `/overview/hub` (`crm.overview.hub`), G rồi F | Xem Lợi nhuận thương lái hoặc Phiếu nhập hàng (controller kiểm, không có cả hai thì 403); khối nào không có quyền thì ẩn | Lợi nhuận thương lái theo ngày vựa nhận hàng so với kỳ trước, tiền hàng đã giao vựa (theo giá cho lái), giá vốn (chỉ dòng đủ hai giá), số dòng thiếu giá; lợi nhuận theo vựa, 5 nhà cung cấp và 5 sản phẩm lãi nhiều nhất (bấm mở báo cáo lọc sẵn); phiếu nhập theo trạng thái và số phiếu nhận trong kỳ. Mặc định 7 ngày |
| Tổng quan NCC | `/overview/suppliers` (`crm.overview.suppliers`), G rồi J | Công nợ nhà cung cấp (`crm.can:payables`, cần quyền giá vốn) | Còn nợ (số hiện tại), tiền hàng nhập theo giá vốn (theo ngày vựa nhận, chỉ khoản đủ giá vốn), đã trả (theo ngày trả), khoản chờ giá vốn, khoản nợ lâu nhất; biểu đồ nhập và trả theo ngày; bảng theo nhà cung cấp, nợ nhiều trước, bấm tên mở trang Nhà cung cấp (công nợ) lọc sẵn. Mặc định 30 ngày |

- Máy chủ: `OverviewController` (mới), `DashboardController` bỏ `hub`, `receipts`, `payables`; `CrmController::comparedRange()` và `overviewFilters()` dùng chung cho ba trang. `HubProfitService::report()` khai kiểu trả về đầy đủ.
- Giao diện: `components/crm/overview/OverviewTop.vue` (tên trang, kỳ, tải lại, bộ lọc), `KpiStrip.vue` (hàng ô chỉ số), `lib/overview.ts` (so với kỳ trước, đường nhỏ, trục ngày); `pages/crm/overview/Hub.vue`, `Suppliers.vue`; `Dashboard.vue` dùng phần chung. `lib/nav.ts`: nhóm `overview`, mục có thể khai nhiều quyền (`feature: ['reports_hub', 'receipts']`, có một là mở được); biểu tượng mới `IconFactory`. Hướng dẫn từng bước có thêm hai trang mới.
- Test: `OverviewPagesTest` 4 bài (số liệu và lọc vựa của hai trang, ẩn khối theo quyền, 403, ngoài phạm vi); `DashboardPageTest` sửa theo các khối đã chuyển. `php artisan test` 440 bài đạt.


### 2.47 Chi phí phát sinh của phiếu nhập (15/12/2026)

- Chi tiết phiếu nhập có khối **Chi phí phát sinh**: thương lái ghi từng khoản gồm loại chi (gõ tự do, có gợi ý các loại đã dùng), số tiền, ghi chú; sửa, xóa từng khoản (xóa có hộp xác nhận đỏ). Dòng tổng ở chân bảng.
- Quyền: xem cần quyền giá vốn (người không có thì máy chủ trả `expenses: null`); ghi cần thêm quyền thao tác Phiếu nhập hàng (`crm.can:receipts,act`). Phiếu đã hủy thì chỉ xem, không ghi được nữa (409 `RECEIPT_CANCELLED`).
- Mỗi lần thêm, sửa, xóa ghi Nhật ký và Lịch sử phiếu (`receipt.expense_added|updated|deleted`, kind `expense`, ẩn với người không xem giá vốn); Lịch sử phiếu có thêm bộ lọc "Chi phí".
- Tổng quan thương lái: ô **Chi phí phát sinh** (so với kỳ trước, đường nhỏ theo ngày) thay ô "Phiếu đang theo dõi" khi người xem có khối lợi nhuận (số phiếu vẫn ở khối Phiếu nhập hàng), và khối **Chi phí phát sinh theo loại** (6 loại tốn nhất, gộp loại chi không phân biệt hoa thường). Tính theo **ngày phiếu**, không tính phiếu đã hủy, theo vựa đang lọc và phạm vi người xem. Chưa trừ vào lợi nhuận thương lái vì lợi nhuận tính theo ngày vựa nhận hàng.
- Máy chủ: bảng `receipt_expenses` (migration `2026_12_18_090000`), model `ReceiptExpense`, `ReceiptExpenseService`, `ReceiptExpenseController` (route `crm.receipts.expenses.store|update|destroy`), `OverviewController::receiptExpenses()`.
- Test: `ReceiptExpenseTest` 4 bài (thêm, sửa, xóa và lịch sử; kiểm dữ liệu và khoản của phiếu khác; quyền, phạm vi, phiếu hủy; số liệu ở Tổng quan thương lái). `php artisan test` 444 bài đạt.

### 2.48 Chi tiết dòng tiền ở Tổng quan vựa (15/12/2026)

- Khối **Chi tiết dòng tiền** (`data-tour="dash-cashflow"`) ngay trên bảng Hiệu quả theo vựa: bảng nguồn tiền × hình thức. Dòng: Bán mới (khách trả lúc mua), Thu nợ (nợ cũ, đã trừ các lần đảo), Trả lại khách (tiền mặt, chỉ hiện khi có); cột: Tiền mặt, Chuyển khoản, Cộng. Dưới là Tổng đã thu, trừ chi phí phát sinh, Tiền thực tế. Thanh màu chia 4 phần (bán mới / thu nợ × tiền mặt / chuyển khoản) và tỷ lệ tiền mặt, chuyển khoản. Dòng chú thích: doanh thu = khách trả ngay + bán nợ chưa thu.
- Cùng bộ lọc kỳ và vựa, cùng quyền với khối doanh thu (`reports_stall`).
- Máy chủ: `StallReportService` cộng thêm `cash_collected`, `transfer_collected`, `sales_paid_transfer`, `debt_collected_transfer` (tiền bán mới khách chuyển khoản lấy từ `sales.payment_method`, phần chuyển khoản còn lại là thu nợ). `MetricsService::perShift()` không đổi nên API app sạp giữ nguyên.
- Test: `DashboardPageTest::test_cash_flow_splits_new_sales_and_debt_collections_by_payment_method`.

### 2.49 Hình thức trả nhà cung cấp (15/12/2026)

- Hộp **Đánh dấu đã trả** (H09, `components/crm/dialogs/PayDialog.vue`, dùng ở Công nợ nhà cung cấp và chi tiết phiếu nhập) có thêm ô **Hình thức trả**: Tiền mặt (mặc định) hoặc Chuyển khoản.
- Bảng `supplier_payments` thêm cột `payment_method` (migration `2026_12_18_100000`, các lần trả cũ coi là tiền mặt). Máy chủ nhận `payment_method` (`cash|transfer`), bỏ trống thì là tiền mặt; Nhật ký ghi kèm hình thức.
- Hiện hình thức ở: cột **Hình thức** trong thẻ Đã trả và Tất cả của Công nợ nhà cung cấp, hộp Bỏ đánh dấu, cột "Ngày trả, hình thức" trong khối Khoản phải trả nhà cung cấp ở chi tiết phiếu, dòng phụ ô "Đã trả nhà cung cấp" ở Tổng quan NCC (tiền mặt bao nhiêu, chuyển khoản bao nhiêu).
- Test: `DebtPagesTest` (hình thức sai bị từ chối, lưu và hiện chuyển khoản), `OverviewPagesTest` (`paid_transfer_amount`).

### 2.50 Tổng quan NCC lọc theo nhà cung cấp (15/12/2026)

- Tổng quan NCC bỏ nút chọn vựa (Tất cả vựa / từng vựa), thay bằng ô chọn **nhà cung cấp** có tìm kiếm (`Combobox`, dòng đầu "Tất cả nhà cung cấp"). Chọn một nhà cung cấp thì mọi số trên trang (còn nợ, nhập, đã trả, chờ giá vốn, biểu đồ, bảng) chỉ tính các khoản của nhà cung cấp đó; vẫn trong phạm vi vựa của người xem.
- Máy chủ: `OverviewController::suppliers()` nhận `supplier_id` (không tồn tại thì 404), bỏ `stall_id`; trả thêm `supplier_options`. `OverviewTop.vue` có prop `suppliers`: có thì ô cuối là chọn nhà cung cấp, không thì vẫn là chọn vựa như hai trang Tổng quan kia. Liên kết sang Công nợ nhà cung cấp giữ nhà cung cấp đang chọn.

### 2.51 Sản phẩm đã giao trong kỳ ở Tổng quan NCC (15/12/2026)

- Khối **Sản phẩm đã giao trong kỳ** (`data-tour="ncc-products"`) cuối trang Tổng quan NCC: tên sản phẩm, số lượng (số thực nhận sau điều chỉnh, theo đơn vị gốc), số lô, số nhà cung cấp (chỉ khi xem tất cả), tổng tiền nhập theo giá vốn; dòng tổng ở chân bảng. Lô chưa có giá vốn không cộng tiền, ghi "chưa tính n lô thiếu giá vốn".
- Theo ngày vựa nhận hàng trong kỳ, theo nhà cung cấp đang chọn, trong phạm vi vựa của người xem. Tiền nhiều trước.
- Máy chủ: `OverviewController::deliveredProducts()`, prop `products`. Test trong `OverviewPagesTest`.

### 2.52 Bán 2 ca mỗi ngày, bước 1: máy chủ (15/12/2026)

Theo `ClaudeMarket-thiet-ke-081226/KE_HOACH_2_CA_MOI_NGAY.md`. Mọi vựa vẫn 1 ca; chưa có nút bật trên CRM (bước 2).

| Phần | Đã làm |
|---|---|
| Migration `2026_12_19_090000_add_slots_to_shifts_table` | `shifts.slot` (`full`, `morning`, `night`), khóa duy nhất theo vựa, ngày, loại ca. `stalls.shift_mode` (`one`, `two`) và `shift_mode_from`. **Đã chạy trên MySQL `claude_market` của máy phát triển.** Không lùi được khi đã có ngày hai ca |
| `ShiftSlot`, `ShiftMode`, `Shift` | Tên ca, giờ bắt đầu, kết thúc, giờ được chốt (`label`, `dueAt`, `isDue`) nằm một chỗ. Nơi khác không tự so ngày với hôm nay |
| `ShiftService` | Mở ca kế theo giờ lúc mở; ca giữ nguyên ngày và loại ca tới khi chốt; chốt được từ `dueAt`; `changeMode` đổi số ca mỗi ngày, có hiệu lực từ ngày bán sau ca đang mở, đổi lại trước ngày đó là hủy |
| Mã đơn, mã thu nợ | Ca tối đếm tiếp số của ca sáng cùng ngày (`Shift::codeNumber`), dạng mã không đổi nên SePay vẫn nhận ra |
| Nhắc và báo chưa chốt | Ca sáng nhắc 18:30, báo 20:00 trong ngày; ca tối dùng hai giờ của ca cả ngày, sáng hôm sau |
| Cài đặt | Bốn khóa mới: `night_start_time`, `close_early_minutes`, `morning_remind_time`, `morning_alert_time`. Trang Cài đặt chưa có ô, lưu trang vẫn giữ giá trị đang dùng |
| API | Ca trả thêm `slot`, `starts_at`, `ends_at`, `due_at`; lệnh chốt nhận `shift_id`, lệch thì 409 `SHIFT_ALREADY_CLOSED` |
| Test | `tests/Feature/Crm/TwoShiftsTest.php` (12 bài) |

Kiểm tra: `php artisan test` 457 bài đạt; các bài về ca chạy đạt cả trên MySQL tạm; Pint, `npm run types:check` sạch. PHPStan báo 10 lỗi, đều ở tệp không thuộc đợt này (`TransferController`, `BankTransferService`, `ReportBuilder`, `DebtCollection`, `Sale`, migration 16/12).

### 2.53 Bán 2 ca mỗi ngày, bước 2: giao diện CRM (15/12/2026)

Nút bật nằm ở Danh mục, Vựa. Ô lọc, cột và bảng riêng cho 2 ca chỉ hiện khi có vựa bán 2 ca hoặc đã từng có ca sáng, ca tối (`CrmController::usesTwoShifts`, prop `two_shifts`).

| Trang | Đã làm |
|---|---|
| Vựa | Chọn 1 hoặc 2 ca mỗi ngày khi thêm, sửa; ghi ngày bắt đầu áp dụng ở hộp sửa, hộp xác nhận và cột Ca hiện tại; chọn lại trước ngày đó là hủy. Vựa mới áp dụng ngay |
| Cài đặt | Nhóm "Vựa bán 2 ca mỗi ngày": giờ bắt đầu ca tối, số phút chốt sớm, giờ nhắc và giờ báo ca sáng |
| Ca và chốt ca | Tên ca, lọc loại ca, dải chỉ số đếm theo ca. "Đã chốt sáng nay" thành "Đã chốt hôm nay", đếm số ca thay cho số vựa |
| Chi tiết ca | Khoảng giờ của ca, giờ được chốt, báo đơn bán và lần thu nợ làm lúc mất mạng trước khi ca mở (`ShiftController::offlineBefore`) |
| Tổng quan vựa | Cột "Ca gần nhất": ca mới nhất đã chốt hoặc đã tới lúc chốt, kèm tên ca. Việc cần xử lý ghi tên ca |
| Doanh thu vựa | Lọc loại ca, bảng "Ca sáng và ca tối" (`by_slot`), biểu đồ và bảng ngày cộng cả hai ca |
| Tồn đã chốt | Cột và lọc loại ca. Tổng tồn chốt lấy lần chốt sau cùng của mỗi vựa trong ngày, hao hụt cộng cả hai ca |
| Hao hụt, Đơn bán, Trả hàng, hướng dẫn từng bước | Hiện tên ca, sửa câu chữ |

Dữ liệu trang đổi tên: `summary.open_by_day` thành `open_by_label`; `summary.due[].work_date` thành `label`; `summary.closed_today.work_date` thành `by_label`; `summary.pending.oldest` nay là tên ca.

Kiểm tra: `php artisan test` 460 bài đạt (thêm 3 bài ở `TwoShiftsTest`); Pint, `types:check`, `vp lint` sạch; PHPStan vẫn 10 lỗi cũ ở mục 2.52. Đã mở trên trình duyệt bằng cơ sở dữ liệu SQLite tạm, cả khi có vựa 2 ca lẫn khi mọi vựa 1 ca. Chưa xem tận mắt: ngăn chi tiết đơn bán và dòng trả hàng (dữ liệu mẫu không có lần trả nào).

### 2.54 Bán 2 ca mỗi ngày, bước 3: app sạp (15/12/2026)

| Phần | Đã làm |
|---|---|
| Tên ca | `lib/data/shift_name.dart` (`ShiftName`, `ShiftSlot`) là chỗ duy nhất ghép tên ca, từ `work_date` và `slot`. Máy chủ cũ không trả `slot` thì là ca cả ngày, chữ như trước |
| Màn Ca | Ca sáng, ca tối ghi giờ được chốt theo `due_at`. Chưa tới giờ thì nút ghi "Chốt ca từ 17:30", vẫn bấm được để đếm hàng trước và lưu nháp khoản chi; máy chủ mới là nơi chặn chốt sớm |
| Chốt ca | Gửi `shift_id`. Hộp xác nhận ghi ca sẽ mở theo `next_shift` (API thêm ở `count-sheet`, `ShiftService::upcoming`). Ca đã chốt ở máy khác (409 `SHIFT_ALREADY_CLOSED`, hoặc bảng đếm tải lại là của ca khác) thì báo, về màn Ca và lấy lại ca đang mở |
| Đơn hàng | Tên ca ở bộ lọc, bảng và thẻ đơn. Hộp chọn thời gian lấy 6 ca với vựa 2 ca, 3 ca với vựa 1 ca |
| Báo cáo | Khoảng nhiều ngày có ca sáng, ca tối thì mỗi ngày một cột, tiêu đề "theo ngày". Chọn đúng một ngày thì hai cột "Ca sáng", "Ca tối" |

Kiểm tra: `flutter analyze` sạch, `flutter test` 929 bài đạt (14 bài mới ở `test/features/two_shifts_test.dart`), `php artisan test` 461 bài đạt. Đã chạy bản web của app với máy chủ và dữ liệu 2 ca tạm: đăng nhập, màn Ca, chốt ca sáng, chốt khi máy khác vừa chốt, Đơn hàng, Báo cáo, khổ điện thoại và tablet. Chưa dựng APK, chưa chạy trên máy Android hay iPhone thật.

### 2.55 Lệnh xóa dữ liệu chạy thử (15/12/2026)

Người dùng muốn xóa sạch dữ liệu mẫu trên VPS để bắt đầu dùng thật. Chạy trên máy chủ, trong `/var/www/app.clawfree.io.vn`:

- `sudo -u www-data php artisan market:clear-data --dry-run`: chỉ in những gì sẽ xóa.
- `sudo -u www-data php artisan market:clear-data`: in ra, bắt gõ `XOA`, sao lưu cơ sở dữ liệu vào `storage/backups/truoc-khi-xoa-<giờ>/` rồi mới xóa. Sao lưu lỗi thì không xóa gì.

Xóa: danh mục sản phẩm, nhà cung cấp, phiếu nhập, lô, tồn, ca, đơn, trả hàng, khách, công nợ, giao dịch SePay đã ghi, thông báo, nhật ký, tài khoản nhân viên vựa và nhân viên thương lái. Giữ: tài khoản thương lái, các vựa (cả tài khoản ngân hàng, số ca mỗi ngày), Cài đặt, khóa webhook SePay. Ảnh và video được chuyển vào thư mục sao lưu. Số id không quay về 1 vì app còn giữ id cũ trong bộ nhớ.

Bảng mới thêm sau này phải khai ở `CLEARED` hoặc `KEPT` của `ClearBusinessData`, test sẽ báo nếu quên. Đã chạy thử trên bản sao MySQL của máy phát triển: xóa đúng phần cần xóa, phục hồi từ tệp sao lưu thì số dòng của mọi bảng khớp như trước.

Cùng ngày: khóa ký APK cũ đã mất, đã tạo khóa mới và APK trên trang tải ký bằng khóa này. Máy cài bản cũ phải gửi hết giao dịch đang chờ, gỡ app rồi cài lại.

### 2.56 Webhook SePay nhận giao dịch thử (15/12/2026)

Gửi thử từ SePay bị trả 422 "Id tối thiểu 1.": chế độ thử gửi `id` không dương (suy từ độ dài câu trả lời trong log nginx), máy chủ bắt từ 1 trở lên. Nay nhận, ghi với `provider` là `sepay_test`, CRM hiện nhãn "Giao dịch thử" và không gắn vào đơn hay lần thu nợ dù nội dung có mã. Chống trùng theo nội dung vì `id` luôn như nhau. Lệnh bị từ chối vì sai dữ liệu nay ghi tên trường sai vào log.

### 2.57 Nợ ban đầu khi thêm khách sỉ (17/12/2026)

Thêm khách sỉ ở CRM (hộp "Thêm khách sỉ thay vựa") và ở app sạp (hộp E05) có ô **Nợ ban đầu**: số khách đã nợ vựa trước khi có CRM. Bỏ trống là 0.

- Máy chủ: cột `customers.opening_debt` (migration `2026_12_20_090000`, chép sẵn số từ các dòng sổ `opening` cũ nếu có). `CustomerService` nhận `opening_debt` (0 đến 999.999.999.999). Số lớn hơn 0 thành dòng sổ `opening` không thuộc ca nào, nên không tính vào nợ phát sinh hay số thu của ca và báo cáo bán hàng. Nhãn dòng sổ đổi từ "Nợ đầu kỳ" thành "Nợ ban đầu".
- Sửa: CRM sửa được nợ ban đầu khi khách chưa có đơn ghi nợ, lần thu hay trả hàng (để sửa gõ nhầm). Có giao dịch rồi thì ô khóa, máy chủ trả 409 `CUSTOMER_HAS_TRANSACTIONS` nếu cố đổi. App không sửa nợ ban đầu của khách đã lên máy chủ.
- App: thêm khách lúc mất mạng cũng nhập được, khách chờ gửi bắt đầu từ số đó và gửi bù kèm `opening_debt`. Sửa khách chờ gửi đổi được nợ ban đầu, không cho nhỏ hơn số đã thu đang chờ.
- Trợ lý Mầm (`customer_create`) dùng chung `CustomerService::validate()` nên nhận `opening_debt` nếu có, nhưng khai báo công cụ của Mầm chưa có ô này.

Kiểm tra: `php artisan test` 525 bài đạt, `flutter test` 932 bài đạt, `flutter analyze` và `vue-tsc` sạch. Đã thêm, sửa nợ ban đầu và xem ô khóa trên CRM chạy ở máy phát triển, khách thử đã xóa. Chưa chạy migration trên VPS, chưa dựng APK.

### 2.58 Bật, tắt chatbot Mầm bằng .env (18/12/2026)

Công tắc `MARKET_CHATBOT` (`config/market.php`, khóa vẫn là `report_assistant` để không phải đổi mã đang đọc nó). Đặt `true` hoặc `false` trong `.env` rồi dựng lại cache cấu hình (bước `config:cache` của lần triển khai). Chưa đặt `MARKET_CHATBOT` thì đọc tên cũ `MARKET_REPORT_ASSISTANT`, chưa đặt cả hai thì chỉ bật khi `APP_ENV=local`, như trước. Nhờ vậy VPS giữ nguyên trạng thái hiện tại cho tới khi đặt biến mới. `.env.example` có sẵn dòng `MARKET_CHATBOT=true` kèm giải thích; `.env` máy phát triển cũng đã có dòng này.

Khi tắt:

- Nút Mầm biến khỏi CRM và mục "Mầm · Trợ lý AI" ở Cài đặt ẩn (như trước, theo `auth.features.report_assistant`).
- Mọi đường dẫn của Mầm trả 404: `/reports/ask` và 18 đường dẫn `/reports/assistant/*` nằm trong nhóm middleware `crm.chatbot` (`EnsureChatbotEnabled`). Trước đây chỉ 9 đường dẫn tự kiểm công tắc, 10 đường dẫn còn lại (Excel, lịch sử, thư viện, lịch báo cáo, bảng điều khiển, chạy lại báo cáo đã lưu...) vẫn mở khi tắt.
- Lịch báo cáo (`mam:deliver`) thôi gửi như trước; thẻ hiểu biết (`mam:cards`) mỗi đêm thôi tính lại.
- Dữ liệu của Mầm (lịch sử, ghi nhớ, lịch, thẻ) vẫn giữ nguyên, bật lại là dùng tiếp.

`phpunit.xml` đặt `MARKET_CHATBOT=false` để bộ test không đổi theo `.env` của máy chạy test; các bài của Mầm vẫn tự bật bằng `config()` như trước.

Kiểm tra: `tests/Feature/Crm/ChatbotSwitchTest.php` 5 bài (mọi đường dẫn `crm.reports.assistant.*` nằm sau công tắc, chủ CRM nhận 404 ở từng đường dẫn khi tắt, cờ chia sẻ và mục Cài đặt ẩn, mở được khi bật, `mam:cards` bỏ qua khi tắt). Cả bộ test 672 bài đạt (13.466 phép kiểm), chạy bằng `php -d memory_limit=1G vendor/bin/phpunit`: `php artisan test` dừng ở `ProductImagePagesTest` vì PHP của máy chỉ cho 128M, không do thay đổi này. `pint` và `phpstan` sạch ở các tệp đã sửa. Chưa lên VPS.

### 2.59 Ghi chú phiếu nhập: app hiện ghi chú của thương lái, CRM hiện đủ hai ghi chú (18/12/2026)

Mỗi dòng phiếu nhập có hai ghi chú lưu ở hai cột riêng của `receipt_lines`, không đường nào ghi đè lên nhau: `note` do thương lái ghi cho sản phẩm lúc tạo, sửa phiếu trên CRM; `stall_note` do vựa ghi lúc nhận thiếu. Phần lưu đã đúng từ trước, lần này chỉ sửa phần hiển thị.

- API app sạp: dòng phiếu trả thêm `lines[].note` (`Present::receiptLine`), có cả trong bản chụp ngoại tuyến. Trước đây app chỉ nhận `stall_note` nên vựa không thấy ghi chú thương lái ghi cho từng sản phẩm. App bản cũ bỏ qua trường mới.
- App sạp, màn C02 (`receipt_check_screen.dart`): ghi chú của cả phiếu hiện ở đầu màn ("Ghi chú của thương lái cho cả phiếu: ...") lúc kiểm hàng, lúc xem lại và ở màn chờ gửi; trước đây chỉ có trên thẻ phiếu chờ nhận ở danh sách. Ghi chú của từng dòng hiện dưới tên sản phẩm ("Ghi chú của thương lái: ..."), dòng có cả hai ghi chú thì hiện hai dòng chữ, của thương lái trước, của vựa sau. Trên tablet, dòng nhận thiếu giữ ghi chú của thương lái bên trên ô ghi chú phần thiếu.
- CRM, chi tiết phiếu (`receipts/Show.vue`): cột Ghi chú ghi rõ "Thương lái: ..." và "Vựa: ...". Phiếu thiếu hàng trước đây đổi cột thành "Ghi chú của vựa" và ẩn ghi chú của thương lái, giờ hiện cả hai. Phiếu đã nhận và hoàn tất không có cột Ghi chú (bảng đã kín bề ngang) nên ghi chú nằm ở một dòng phụ trải hết bề ngang ngay dưới dòng hàng (`tr.crm-table-sub` trong `app.css`), thay cho chữ nổi khi rê chuột.
- `docs/api-app-sap.md` ghi rõ `note` của đầu mối và `stall_note` của sạp là hai trường riêng.

Kiểm tra: `ReceiptTest` thêm 1 bài (ghi chú của thương lái tới được vựa và còn nguyên sau khi vựa ghi lý do thiếu), 96 bài về phiếu nhập, bản ngoại tuyến và công tắc chatbot đạt, chưa chạy cả bộ backend. `flutter test` 935 bài đạt (thêm 3 bài ở `receive_test.dart`), `flutter analyze` và `vue-tsc` sạch. Đã xem trên CRM và app web chạy ở máy phát triển với ghi chú đặt tạm, xem xong đã gỡ. Chưa lên VPS, chưa dựng APK.

### 2.60 Phiếu chi ở mục Công nợ và ô Tổng chi ở Tổng quan thương lái (18/12/2026)

Thương lái ghi lại từng khoản đã chi ở trang mới **Công nợ, Phiếu chi** (`/expenses`, phím tắt G rồi Z). Khác với chi phí phát sinh của phiếu nhập (`receipt_expenses`, ghi trên chi tiết phiếu), phiếu chi không gắn với phiếu nhập hay vựa nào.

- Bảng mới `expense_vouchers` (mã chi, loại chi, số tiền, ghi chú, `search_text` để tìm không dấu, người tạo), `expense_voucher_images` (ảnh chứng từ) và `expense_kinds` (loại chi đã thêm). Hai migration `2026_12_21_090000` và `2026_12_21_090100`.
- Mã chi tự sinh theo ngày làm phiếu: `PC-ddmmyy-NN` (`ExpenseVoucherService::nextCode`). Ngày tạo là `created_at`, không sửa được.
- Loại chi là ô chọn gõ tìm được. Cạnh ô có nút **Thêm**: gõ tên loại mới, bấm Lưu loại chi là loại đó vào danh sách ngay (`POST /expense-kinds`) và được chọn cho phiếu đang nhập; gõ tên chưa có ngay trong ô tìm cũng ra dòng "Thêm loại chi ...". Danh sách gồm loại đã có trên phiếu (dùng nhiều đứng trước) rồi tới loại đã thêm mà chưa dùng. Trùng tên khác hoa thường thì lấy cách viết đã có. `Combobox.vue` có thêm `creatable`, `create-label` và sự kiện `create`.
- Ảnh chứng từ không bắt buộc, mỗi phiếu một ảnh (`ExpenseVoucherService::MAX_IMAGES`), JPG, PNG, WebP tối đa 5 MB (`market.media.expense_image_max_kb`), thu về cạnh dài 1600 px, lưu ở đĩa riêng `expenses/{id}/...` và xem qua `/expense-images/{id}` (cần đăng nhập và quyền Phiếu chi). Chọn ảnh khác là thay ảnh đang có. `ProductImage::prepare` nhận thêm cạnh tối đa và tên ô báo lỗi.
- Trang danh sách: ba ô tóm tắt (tổng chi theo bộ lọc, hôm nay, tháng này), bộ lọc tìm theo mã chi, loại chi, ghi chú (gõ không dấu được), lọc loại chi và khoảng ngày tạo; bảng có ảnh chứng từ bấm xem lớn; sửa và xóa phiếu. Tạo, sửa, xóa phiếu và thêm loại chi đều ghi Nhật ký (nhóm "Phiếu chi", chỉ người có quyền giá vốn thấy).
- Quyền mới `expenses` ("Phiếu chi", nhóm Công nợ, cần quyền giá vốn như các mục chi phí khác): mẫu Kế toán được thao tác, Thủ kho và Chỉ xem không có. Thương lái thấy đủ.
- Tổng quan thương lái: sau ô "Chi phí phát sinh" có ô **Tổng chi**, cộng các phiếu chi tạo trong kỳ, so với kỳ trước, kèm số phiếu. Phiếu chi không gắn vựa nên lọc vựa không đổi số này (dòng phụ ghi "tính chung mọi vựa"). Hàng đủ sáu ô mà không vừa một hàng thì chia hai hàng ba ô (`KpiStrip.vue`).
- `market:clear-business-data` xóa cả phiếu chi, ảnh chứng từ và loại chi. Trang có hướng dẫn từng bước (`tours.ts`).

Kiểm tra: `tests/Feature/Crm/ExpenseVoucherTest.php` 9 bài (mã tự sinh, thêm loại chi, kiểm đầu vào, danh sách và bộ lọc, ảnh chứng từ, sửa và đổi ảnh, xóa, quyền, ô Tổng chi). Cả bộ backend 655 bài đạt (không tính các bài thông báo đẩy cần khóa riêng trên máy). `pint`, `phpstan`, `vue-tsc`, `vp check` sạch. Đã xem trên CRM chạy ở máy phát triển: tạo phiếu, thêm loại chi, kèm ảnh, lọc, xem ảnh và ô Tổng chi. Đã lên VPS ngày 18/12/2026 (deploy-crm tự chạy khi push, commit `77a8eb7`); ba bảng mới đã có trên VPS.

### 2.61 Chọn vựa ở các trang Tổng quan là ô chọn (18/12/2026)

Đầu trang Tổng quan vựa và Tổng quan thương lái trước đây chọn vựa bằng một hàng nút ("Tất cả vựa", rồi mỗi vựa một nút). Có năm, sáu vựa là hàng nút tràn bề ngang. Giờ là ô chọn gõ tìm được (`StallSelect`, chỉ vựa đang hoạt động, dòng đầu "Tất cả vựa"), cùng kiểu với ô chọn nhà cung cấp ở Tổng quan NCC. Chỉ sửa `components/crm/overview/OverviewTop.vue`; đường dẫn và tham số `stall_id` giữ nguyên.

Kiểm tra: `vue-tsc`, `vp check` sạch; đã bấm thử trên CRM chạy ở máy phát triển ở cả hai trang (mở ô, chọn Sạp A2, số liệu tải lại theo vựa). Đã lên VPS ngày 18/12/2026 (deploy-crm tự chạy khi push, commit `8908e48`).

### 2.62 App sạp: mã QR phóng to không còn che khung "Đã nhận chuyển khoản" (18/12/2026)

Sau khi lưu đơn hoặc lần thu nợ trả bằng chuyển khoản, app hiện khối mã QR và hỏi máy chủ mỗi 3 giây xem tiền về chưa; về đủ thì khối đổi sang khung "Đã nhận chuyển khoản". Bấm vào ảnh mã thì mở hộp "Mã QR chuyển khoản" phóng to cho khách quét. Hộp này trước đây đứng yên: tiền về, khung đã nhận hiện ở màn bên dưới nhưng bị hộp phóng to che, người bán không thấy cho tới khi tự bấm Đóng. Về thiếu thì hộp vẫn giữ mã của số tiền cũ.

- `widgets/transfer_qr.dart`: hộp phóng to (`_EnlargedQr`) theo dõi cùng `transferWatchProvider` với khối bên dưới. Tiền về đủ (hoặc dư) thì hộp tự đóng, lộ khung "Đã nhận chuyển khoản"; hộp "Đã lưu đơn" hay hộp thu nợ bên dưới giữ nguyên. Tiền về thiếu thì hộp vẫn mở, mã đổi sang số còn thiếu kèm dòng "Mới nhận ... Mã này là số còn thiếu ...".
- `TransferQrBlock` nhận thêm `target` (đơn hay lần thu đang chờ tiền), `TransferWaitPanel` truyền xuống. Áp dụng cho cả hộp sau khi lưu đơn, hộp thu nợ và nút "Hiện mã QR" ở chi tiết đơn.

Kiểm tra: `sell_test.dart` thêm 1 bài (đang phóng to mà tiền về thiếu rồi về đủ), `flutter test` 936 bài đạt, `flutter analyze` sạch. Chưa thử trên máy thật với tiền chuyển thật. Commit `c003d2f`: GitHub dựng APK xong nhưng bước đưa lên VPS hỏng (kết nối tới VPS rớt), lượt dựng kế tiếp (commit `2a4f0b9`, bản dựng số 10) đã đưa lên, bản đang phát trên VPS đã có sửa này.

### 2.63 CRM có nút tải APK app vựa mới nhất, báo khi có bản mới (19/12/2026)

Trước đây mỗi lần dựng APK, thương lái phải tự biết là có bản mới rồi gửi file cho vựa qua Zalo. Giờ CRM tự hiện bản đang có trên máy chủ và báo khi có bản mới.

- `.github/workflows/build-apk.yml`: dựng xong ghi thêm `app-sap.json` (phiên bản trong pubspec, số bản dựng là số lượt chạy, mã commit, giờ dựng, dung lượng, sha256) cạnh `app-sap.apk`, rồi `rsync --delete` cả thư mục `dist/` lên `public_html/downloads/`: thư mục trên máy chủ chỉ còn hai tệp của bản mới nhất, tệp cũ (như `app-sap-v2.apk`) bị bỏ ở lượt chép đầu tiên. Hai tệp đổi tên cùng lúc (`--delay-updates`). Bước chép thử lại tối đa 4 lần, kết nối SSH có giới hạn thời gian chờ, vì lượt dựng ngày 18/12 hỏng đúng ở bước này.
- `App\Support\AppRelease`: đọc hai tệp đó (thư mục đổi được bằng `MARKET_APP_RELEASE_DIR`, mặc định `public_html/downloads`). Thiếu tệp thông tin (APK chép tay) thì vẫn cho tải, lấy giờ sửa và dung lượng của tệp. Mọi trang CRM nhận `app_release` trong dữ liệu khung.
- Thanh trên của CRM có nút **App vựa** (`shell/AppDownload.vue`): bảng nhỏ ghi phiên bản, số bản dựng, giờ dựng, dung lượng, nút **Tải APK** (tải thẳng `/downloads/app-sap.apk`, nginx trả) và nút **Chép đường dẫn tải** để gửi đường dẫn cho vựa thay vì gửi file. Có bản chưa xem thì nút có chấm đỏ, mở bảng là hết (nhớ theo trình duyệt). Chưa có APK trên máy chủ thì nút ẩn.
- Lệnh `market:announce-app-release` chạy 5 phút một lần: thấy số bản dựng mới thì gửi thương lái (tài khoản chủ) thông báo "Có bản app vựa mới" vào chuông CRM, kèm thông báo đẩy trên trình duyệt đã bật. Mỗi bản dựng báo một lần (bảng `market_notification_dispatches`). Bấm thông báo thì mở trang Thông báo kèm `?app_release=1`, bảng tải app tự mở.
- `backend/.gitignore` thêm `/public_html/downloads`.

Kiểm tra: `tests/Feature/Crm/AppReleaseTest.php` 4 bài (dữ liệu khung, APK chép tay, báo một lần cho mỗi bản, mở thông báo). Cả bộ backend 659 bài đạt, `pint`, `phpstan`, `vue-tsc`, `vp check` sạch. Đã xem trên CRM chạy ở máy phát triển với một tệp APK giả đặt tạm (nút, chấm đỏ, bảng, đường dẫn tải, tự mở qua `?app_release=1`), xem xong đã gỡ. Phần workflow chưa chạy thật: lượt dựng đầu tiên sau khi push mới cho biết `rsync --delete` và tệp thông tin lên đúng.

Sau khi push (commit `2a4f0b9`, 19/12/2026): deploy-crm và build-apk đều đạt. `public_html/downloads/` trên VPS chỉ còn `app-sap.apk` (bản 0.1.0, bản dựng số 10, sha256 khớp tệp thông tin) và `app-sap.json`, tệp cũ `app-sap-v2.apk` đã bị bỏ; đường dẫn tải công khai trả 200.

**Lịch chạy lệnh trên VPS (đã sửa 19/12/2026):** VPS không cài cron, tệp `/etc/cron.d/app-clawfree` nằm đó mà không có gì chạy. Trước đó chỉ có timer systemd `app-clawfree-mam.timer` chạy riêng `mam:deliver` mỗi phút và ba timer `app-clawfree-mam-retention-*`, nên các lệnh theo lịch khác của CRM (nhắc chốt ca, báo ca chưa chốt, nhắc và báo quá hạn báo giá, dọn ảnh phiếu, dọn phiên, dọn cache, `mam:cards`, `market:announce-app-release`) không tự chạy; thông báo cho bản dựng số 10 được gửi bằng cách chạy lệnh tay. Đã thêm `app-clawfree-schedule.service` và `app-clawfree-schedule.timer` (mã ở `deploy/vps/`, cài vào `/etc/systemd/system`): chạy `php artisan schedule:run` mỗi phút bằng www-data, bỏ lượt khi đang bảo trì, tự nghỉ nếu sau này cài cron. Bốn timer Mầm riêng đã tắt (`systemctl disable --now`, tệp unit còn nguyên) vì `schedule:run` đã gồm `mam:deliver` và ba lệnh dọn Mầm. Đã xem nhật ký hai lượt 17:48 và 17:50 UTC: các lệnh mỗi phút, `market:prune-sessions` và `market:announce-app-release` đều chạy xong, không lượt nào lỗi. Xem nhật ký: `journalctl -u app-clawfree-schedule.service -n 50`.

### 2.64 CRM trên điện thoại: sửa thanh trên, bảng thả xuống và ô chú thích biểu đồ (21/12/2026)

Rà CRM ở ba cỡ màn hình (375, 768, 1024) trên 31 trang, thấy ba lỗi chặn thao tác trên điện thoại, đã sửa cả ba. Chỉ sửa giao diện, không đổi máy chủ.

- **Thanh trên** (`layouts/app/CrmLayout.vue`, `shell/CommandSearch.vue`, `shell/CreateMenu.vue`, `shell/ThemeToggle.vue`): trước đây nút Tạo mới và chuông đè lên tên trang, ô tìm co về 0px. Giờ thanh trên luôn một hàng. Dưới 640px chỉ ghi tên trang đang mở (cắt bằng dấu ba chấm, còn dưới 56px thì ẩn), ô tìm thu thành nút kính lúp, bấm vào mở thành thanh tìm phủ thanh trên (chữ 16px để iPhone không tự phóng to, có nút X để đóng), nút Tạo mới chỉ còn dấu cộng. Từ 640px trở lên ô tìm co từ 340px về 160px trước, hết mức đó tên trang mới bị cắt.
- **Bảng thả xuống** (Tìm, Tạo mới, Thông báo, Trợ giúp, App vựa, Cài ứng dụng): trước đây neo theo mép phải của nút nên tràn ra ngoài mép trái màn hình hẹp. Dưới 768px (ô tìm: dưới 1024px) bảng neo theo màn hình, cách mép 12px; dưới 640px bảng rộng hết bề ngang.
- **Ô chú thích biểu đồ đường** (`components/crm/LineChart.vue`): đo bề rộng khung vẽ và ô chú thích, bên định đặt không đủ chỗ thì đổi bên, khung hẹp hơn cả hai bên thì ép sát mép khung. Trước đây ở Tổng quan NCC trên điện thoại ô tràn 81px khỏi màn hình, mất cột số tiền.

Kiểm tra: `vue-tsc` sạch, `vp check` không thêm tệp lệch định dạng. Đã xem trên CRM chạy ở máy phát triển: thanh trên không còn chồng ở 360 (kể cả khi hiện đủ nút App vựa và Cài ứng dụng), 375, 640, 768, 1024, 1280, 1440; mở, gõ, đóng ô tìm trên 375; ba bảng thả xuống và ô chú thích nằm trọn trong màn hình; cỡ máy tính giữ như cũ. Chưa thử trên điện thoại thật. Đã lên VPS ngày 21/12/2026 (deploy-crm tự chạy khi push, commit `9966da8`): tệp CSS đang phát ở `app.clawfree.io.vn` đã có phần sửa. Chưa đăng nhập bản trên VPS để bấm thử.

Còn lại sau lần rà (chưa làm): 22 trang có bảng phải kéo ngang trên điện thoại (rộng nhất Tồn kho, 1353px), bảng nhập dòng hàng của phiếu nhập rộng tối thiểu 1124px, ô nhập chữ 14px làm iPhone tự phóng to, vùng chạm nhỏ (nút 36px, ô tích 18px), dải số liệu và bộ lọc xếp mỗi ô một hàng, ảnh trang đăng nhập đẩy form xuống dưới, chữ hướng dẫn phím tắt và "Rê chuột" vẫn hiện trên máy cảm ứng. Hai trang Nhân sự thương lái chưa rà vì `MARKET_WHOLESALE_STAFF` đang tắt ở máy phát triển.

### 2.65 CRM trên điện thoại: gom bốn nút của thanh trên vào nút Tiện ích (21/12/2026)

Sau mục 2.64, thanh trên trên điện thoại vẫn có tới tám nút khi hiện đủ App vựa và Cài ứng dụng, tên trang không còn chỗ. Giờ dưới 640px bốn nút App vựa, Cài ứng dụng, Trợ giúp và Giao diện sáng, tối gom vào một nút ba chấm **Tiện ích**; thanh trên còn nút thanh bên, tên trang, kính lúp, dấu cộng, chuông và nút Tiện ích. Từ 640px trở lên giữ nguyên bốn nút riêng.

- `shell/MoreMenu.vue` (mới, chỉ hiện dưới 640px): bảng có các dòng App vựa (kèm nhãn "Bản mới" và chấm đỏ trên nút khi có bản chưa xem), Cài ứng dụng, Trợ giúp, và hàng chọn Giao diện ba nút Sáng, Tối, Tự động. Dòng nào nút gốc không hiện (chưa có APK, trình duyệt không cho cài) thì ở đây cũng không hiện.
- `AppDownload`, `InstallApp`, `HelpMenu` vẫn nằm trong trang, trên điện thoại chỉ ẩn nút bấm; mỗi cái mở ra một hàm (`show`, `install`) để `CrmLayout` gọi khi chọn dòng tương ứng, bảng của chúng mở như cũ. `ThemeToggle` ẩn trên điện thoại. Mở qua `?app_release=1` vẫn chạy.
- Hướng dẫn từng bước (`lib/tourRunner.ts`, `lib/tours.ts`): bộ chọn của một bước ghi được nhiều nút đích, lấy nút đầu tiên đang hiện; ba bước Cài ứng dụng, Trợ giúp, Giao diện trên điện thoại trỏ sang nút Tiện ích.
- `lib/icons.ts` thêm `IconMore`.

Kiểm tra: `vue-tsc` sạch, `vp check` không thêm tệp lệch định dạng. Đã bấm thử trên CRM chạy ở máy phát triển ở 375px với một tệp APK giả đặt tạm (xem xong đã gỡ) và sự kiện cài giả: mở bảng Tiện ích, dòng App vựa mở bảng tải và chấm đỏ tắt, dòng Cài ứng dụng gọi hộp cài rồi tự ẩn, dòng Trợ giúp mở bảng trợ giúp, đổi Tối rồi trả về Tự động. Ở 768px và cỡ máy tính bốn nút riêng vẫn hiện, không có nút Tiện ích. Chưa chạy trọn hướng dẫn từng bước trên điện thoại, chưa thử trên điện thoại thật.

### 2.66 App sạp: danh sách Tồn kho ghi nhà cung cấp của từng lô (22/12/2026)

Theo yêu cầu của chủ CRM, mỗi lô trong danh sách Tồn kho của app (D01, cả điện thoại và tablet) ghi nhà cung cấp ngay dưới ngày nhận. Lô không có nhà cung cấp thì không có dòng này. Trước đây app chỉ ghi nhà cung cấp ở hộp Chọn lô lúc bán; quyết định 08/12/2026 "app không hiện nhà cung cấp" không còn đúng cho hai chỗ này.

- Máy chủ: `GET /stock` nạp thêm `supplier` nên mỗi lô có `supplier_name` (`StockController::index`, `Present::lot`). Chi tiết lô `GET /lots/{id}` giữ nguyên.
- App: `StockLot.supplierName`, `lotSupplierText` (`features/stock/stock_data.dart`), hiện ở `stock_screen.dart`. Dòng lô trên điện thoại sắp lại còn ba dòng: "Lô nhận 05/12", nhãn "Tồn 4 ngày" và số còn trên một hàng; "Nhà cung cấp: ..."; "Giá bán" và "Giá cho lái" trên một hàng. Trên tablet cột đầu đổi tên thành "Sản phẩm, lô, nhà cung cấp" và chỉ ghi tên. App mới gặp máy chủ cũ thì không có dòng nhà cung cấp, không lỗi.

### 2.67 Nhắc chốt ca mỗi ngày cho tới khi chốt (23/12/2026)

Vựa quên chốt ca thì đơn bán các ngày sau vẫn vào ca đang mở và tính doanh thu cho ngày của ca đó; chốt muộn thì ca mới mang ngày hôm nay, các ngày ở giữa không có ca. Trước đây mỗi ca chỉ nhắc vựa một lần và báo thương lái một lần, bỏ lỡ là thôi.

- `market:remind-shift-close` (nhắc vựa) và `market:alert-unclosed-shifts` (báo thương lái): ca vẫn chưa chốt thì mỗi ngày gửi lại một lần, từ giờ nhắc (07:00) và giờ báo (09:00) trong Cài đặt. Ca sáng của vựa 2 ca vẫn nhắc lần đầu lúc 18:30 trong ngày, từ hôm sau nhắc lại theo hai giờ buổi sáng. Chốt ca là thôi; ca không có giao dịch không nhắc.
- Từ lần thứ hai, nội dung ghi số ngày đã trễ (`Shift::lateDays`): "Sạp A1: ca ngày 08/12 chưa chốt, đã trễ 2 ngày. Đơn bán các ngày sau vẫn đang tính vào ca này. Hãy kiểm tồn và chốt ca."
- Chống gửi trùng vẫn dùng bảng `market_notification_dispatches`, không có migration: `ScheduledNotificationService::sendDaily` ghi lại `sent_at` khi lần gửi gần nhất là từ hôm qua trở về trước. Đổi giờ nhắc trong Cài đặt cũng không làm một ngày nhắc hai lần. Nhắc giá cho lái giữ như cũ, mỗi phiếu một lần.
- Chữ giải thích hai ô giờ ở Cài đặt có thêm ý nhắc lại mỗi ngày.

Kiểm tra: cả bộ backend 662 bài đạt (loại các bài thông báo đẩy vì PHP trên máy này không tạo được khóa OpenSSL).

### 2.68 App sạp: thẻ Ghi nợ ở bước thanh toán của khách sỉ (23/12/2026)

- Khách sỉ: "Hình thức trả" có ba thẻ **Ghi nợ**, **Tiền mặt**, **Chuyển khoản**; mở màn ở **Ghi nợ**. Ghi nợ là ghi nợ nguyên đơn: ẩn ô tiền, chip và bàn phím số (tablet), khối Kết quả hiện số ghi nợ và nợ sau đơn. Đổi lại Tiền mặt hoặc Chuyển khoản thì tiền về đủ đơn. Bỏ chip "Ghi nợ cả đơn" vì đã có thẻ này; trả một phần vẫn nhập số tiền ở hai thẻ kia, phần thiếu ghi nợ như cũ.
- Khách lẻ vẫn hai thẻ, mở ở Tiền mặt đủ đơn, không ghi nợ được.
- Đơn mở lại từ "Cần xem lại" (`PaymentNotifier._start`) mở đúng thẻ và số tiền của lần bán trước, để đơn khách đã trả tiền không bị lưu lại thành ghi nợ.
- Chỉ sửa app (`PayTab`, `PaymentNotifier.setTab` trong `features/sell/widgets/payment_form.dart`). Gửi máy chủ như trước: `cash_given: 0`, `payment_method: cash`; đơn ghi nợ hết không hiện hình thức trả. Bán lúc mất mạng cũng dùng được.
- Ba thẻ chia bề rộng theo độ dài chữ (`SegmentedTabs.flexOf`) để "Chuyển khoản" không sát mép trên máy 360. Cả bộ kiểm tra app: 941 đạt; đã xem trên LDPlayer.

### 2.69 Sửa đơn: ghi lại số khách sỉ đã trả khi bấm nhầm (23/12/2026)

- App, màn Sửa đơn của khách sỉ có ba thẻ **Ghi nợ**, **Tiền mặt**, **Chuyển khoản** và ô **Khách đã trả cho đơn này** (thay ô "Tiền khách đưa thêm"). Đổi được cả ba chiều: đã trả thành ghi nợ, ghi nợ thành đã trả, trả một phần thành số khác. Chọn trả đủ thì tiền đi theo tổng đơn khi sửa hàng. Chưa đụng tới phần này thì sửa hàng vẫn tính nợ như trước. Khách lẻ không đổi.
- Vẫn theo luật sửa đơn: ca còn mở, đơn chưa có trả hàng. Khách trả nợ sau khi mua thì ghi ở Thu nợ.
- Máy chủ: `PUT /sales/{id}` và `/quote` nhận `paid_amount`, `payment_method` (`SaleService::correctPayment`). Chặn khi ngân hàng đã báo tiền về cho đơn, khi tiền dư của đơn đã trừ nợ cũ mà chưa đảo, và khi nợ của đơn đã thu ở Thu nợ.
- CRM: Nhật ký và dòng thời gian của đơn ghi rõ số đã trả, hình thức trước và sau. Dòng "Tạo đơn" giữ đúng số lúc bán.
- Không có migration. App mới cần máy chủ mới: máy chủ cũ bỏ qua hai trường này.
- Kiểm tra: máy chủ 671 đạt (không tính các bài thông báo đẩy máy này không chạy được), app 951 đạt; đã xem màn Sửa đơn trên LDPlayer và dòng thời gian đơn trên CRM.

### 2.70 Ghi chú khi khách trả hàng (23/12/2026)

- App, màn Khách trả hàng có ô **Ghi chú trả hàng**, không bắt buộc, tối đa 500 ký tự. Ghi chú hiện lại ở phần Khách trả hàng của chi tiết đơn và ở màn Chờ gửi (trả hàng lúc mất mạng cũng gửi kèm).
- CRM: trang Khách trả hàng hiện ghi chú ngay dưới tên hàng (trước đây chỉ hiện khi rê chuột). Lịch sử đơn đã có sẵn.
- Máy chủ không đổi: `POST /sales/{id}/returns` vốn đã nhận `note`.

### 2.71 Ghi chú khi tạo đơn và khi thu nợ (23/12/2026)

- App, màn Thanh toán có ô **Ghi chú đơn hàng**, hộp Thu nợ có ô **Ghi chú thu nợ**, không bắt buộc, tối đa 500 ký tự. Ghi chú đơn hiện lại ở chi tiết đơn; ghi chú thu nợ hiện ở sổ nợ và sửa được khi sửa lần thu trong ca. Lúc mất mạng cũng gửi kèm, hiện ở màn Chờ gửi, mở lại đơn từ "Cần xem lại" thì còn nguyên.
- CRM: trang Đơn bán hiện ghi chú dưới tên khách và ở chi tiết đơn; Sổ nợ của khách hiện dòng "Ghi chú: ..." cho đơn ghi nợ và lần thu.
- Máy chủ: cột `sales.note` (migration `2026_12_30_090000_add_note_to_sales_table`), `POST /sales` nhận `note`. `PUT /collections/{id}` gửi `note` để trống thì bỏ ghi chú, và dòng sổ nợ đổi ghi chú theo (trước đây dòng sổ giữ ghi chú cũ).
- Chưa làm: sửa ghi chú của đơn đã lưu.
- Đưa lên bằng lần push 23/12/2026 cùng mục 2.72 và 2.73: deploy-crm tự chạy migrate, build-apk dựng APK. Máy chủ phải lên trước app: máy chủ cũ bỏ qua ghi chú của đơn mà không báo.
- Kiểm tra: máy chủ 702 đạt, app 957 đạt; đã tạo đơn và thu nợ có ghi chú trên bản web của app với dữ liệu mẫu, xem lại ở Đơn bán và Sổ nợ của CRM.
- Máy Mac: Flutter ở đây đã lên 3.50.1. `pubspec.lock`, `analysis_options.yaml` và `ios/Podfile.lock` đã đổi theo bản này khi app được dựng cho iOS trên máy (23/12/2026), chưa commit.

### 2.72 Ghi chú của vựa cho cả phiếu khi nhận hàng (23/12/2026)

- App, màn kiểm và nhận hàng có ô **Ghi chú phiếu nhập** dưới các dòng hàng, không bắt buộc, tối đa 500 ký tự. Khác ô "Ghi chú phần thiếu" của từng dòng (mục 2.59). Ghi chú hiện ở hộp xác nhận và khi xem lại phiếu ("Ghi chú lúc nhận hàng: ..."). Lúc mất mạng cũng gửi kèm và hiện ở màn Chờ gửi.
- CRM, chi tiết phiếu nhập: ghi chú của cả phiếu nằm ở khối riêng giữa dải chỉ số và bảng hàng, hai ô cạnh nhau "Ghi chú của thương lái cho vựa" và "Ghi chú của vựa lúc nhận hàng" (nhận thay thì "Ghi chú của thương lái lúc nhận thay"). Có một ghi chú thì một ô trải hết bề ngang, không có thì ẩn khối; trên điện thoại hai ô xếp dọc. Dài quá 3 dòng thì cắt bớt, có nút Xem hết (`components/crm/ClampText.vue`). Trước đây ghi chú chen ở góc phải đầu bảng hàng nên dài là vỡ bố cục.
- Thông báo nhận hàng gửi thương lái kèm ghi chú của vựa.
- Máy chủ: `POST /receipts/{id}/receive` nhận `note`, lưu vào cột `receipts.receive_note` có sẵn (trước đây chỉ CRM ghi khi nhận thay), nên phần này không cần migration. Phiếu trả thêm `receive_note`.
- Vựa nhận xong thì không sửa ghi chú, giống số thực nhận.
- Đưa lên cùng mục 2.71. Máy chủ lên trước app: máy chủ cũ bỏ qua ghi chú này mà không báo.
- Kiểm tra: máy chủ 704 đạt, app 960 đạt; đã nhận một phiếu có ghi chú trên bản web của app với dữ liệu mẫu, xem lại ở chi tiết phiếu trên app và CRM.

### 2.73 Thương lái thu nợ và điều chỉnh sổ nợ trên CRM (23/12/2026)

Yêu cầu: admin điều chỉnh được sổ nợ của khách và thu nợ ngay trên CRM. Trước đây CRM chỉ xem sổ.

- **Ai làm được:** chỉ thương lái (`crm.can:owner`). Nhân viên thương lái có quyền ở mục Khách của vựa vẫn chỉ xem sổ.
- **Thu nợ:** nút ở Sổ nợ của khách và ở từng dòng của trang Khách của vựa. Nhập số tiền (có nút Thu hết), tiền mặt hoặc chuyển khoản, ghi chú không bắt buộc; không thu quá nợ.
- **Tiền thương lái giữ:** lần thu này không thuộc ca nào (`debt_collections.shift_id` để trống), nên không cộng vào tiền đã thu và tiền phải nộp của vựa, và không mở ca. Mã riêng `TL-<vựa>-<ngày>-<số>`, đánh theo vựa và ngày.
- **Điều chỉnh nợ:** chọn giảm hoặc tăng, số tiền, lý do bắt buộc; không giảm quá nợ. Sổ có thêm một dòng "Điều chỉnh nợ" (`DebtEntryType::Adjustment`), các dòng cũ giữ nguyên, không tính là tiền thu. Ghi nhầm thì điều chỉnh ngược lại.
- **Đảo lần thu** ở từng dòng thu nợ, lý do bắt buộc. Lần thương lái thu thì ca của vựa không đổi; lần vựa thu thì trừ vào ca đang mở, như khi vựa tự đảo trên app.
- Khách đã ngừng thì không thu, không điều chỉnh. Sổ nợ có thêm ô "Điều chỉnh từ 01/12" khi trong tháng có điều chỉnh.
- **Tổng quan vựa:** khối Chi tiết dòng tiền có thêm dòng cuối "Thương lái tự thu nợ trên CRM ...", tính theo ngày thu và ngày đảo, không cộng vào bảng tiền các vựa đã thu (`StallReportService::wholesalerCollected`).
- **App vựa:** sổ nợ hiện "Cô Sáu (thương lái) thu tiền mặt", nhãn "Điều chỉnh nợ" kèm lý do, không có nút Sửa, Đảo. Gọi thẳng API thì bị từ chối với `COLLECTION_BY_WHOLESALER`. Vựa nhận thông báo `debt.collected`, `debt.adjusted`, `debt.collection_reversed`, bấm vào mở sổ nợ của khách. APK cũ vẫn dùng được: dòng điều chỉnh hiện theo nhãn máy chủ, không báo lỗi.
- Nhật ký ghi "Thương lái thu nợ", "Điều chỉnh nợ" và "Đảo thu nợ" kèm nợ trước và sau.
- **Còn khác nhau:** thu nợ qua chatbot Mầm vẫn ghi vào ca đang mở của vựa như trước (mục Mầm 4.5), tức là tính vào tiền vựa phải nộp.
- Đưa lên cùng mục 2.71. Máy phát triển phải chạy `php artisan migrate` (`2026_12_30_100000_make_shift_optional_on_debt_collections_table`); chưa chạy thì bấm Thu nợ trên CRM báo lỗi.
- Kiểm tra: máy chủ 710 đạt, app 962 đạt; đã thu nợ, điều chỉnh nợ và đảo lần thu trên CRM với dữ liệu mẫu, xem ở nền tối, nền sáng và cỡ điện thoại. Migration đã chạy thử lên, lùi trên một cơ sở dữ liệu MySQL 8.4 nháp.

### 2.74 Trả hàng cho đơn của ca đã chốt (23/12/2026)

Yêu cầu: khách mang hàng trả lại sau 1 đến 2 ngày, lúc đó ca bán đã chốt.

- App: chi tiết đơn của ca đã chốt có nút **Khách trả hàng** (điện thoại và tablet). Sửa đơn vẫn khóa sau khi chốt ca, màn ghi rõ lý do. Hết hàng để trả thì ẩn nút.
- Máy chủ không đổi: `ReturnService` vốn đã nhận trả hàng ở mọi ca. Hàng về đúng lô cũ, trừ nợ trước rồi mới trả tiền mặt, tính vào **ca đang mở**; số đã chốt của ca cũ giữ nguyên.
- Lưu ý: chưa giới hạn số ngày được trả. Ca đang mở bán ít mà trả nhiều thì tiền phải nộp của ca đó có thể âm.

### 2.75 Nhận dư hàng so với phiếu nhập (23/12/2026)

Trước đây vựa nhập số thực nhận lớn hơn phiếu thì phần dư bị bỏ, không ai thấy.

- **Vựa nhận:** nhập đúng số đếm được. Kho chỉ tăng bằng số trên phiếu, phần dư ghi ở `receipt_lines.over_qty`. App tô cam dòng dư, có ô ghi chú phần dư. APK cũ cũng được, vì app vốn đã gửi số chưa cắt.
- **CRM:** phiếu có nhãn **Nhận dư hàng** đi kèm trạng thái đang có (phiếu vừa thiếu vừa dư thì hiện cả hai), thẻ lọc riêng ở danh sách, nhóm việc "Nhận dư, chờ lập phiếu cho phần dư" ở Tổng quan, thông báo `receipt.over`.
- **Tạo phiếu mới:** nút ở từng dòng nhận dư, hoặc gom nhiều dòng từ dải báo đầu trang. Phiếu mới gửi về đúng vựa, mang ngày phiếu và ngày nhận của phiếu gốc (`receipts.parent_id`), trạng thái Đã nhận hàng luôn, tồn tăng ngay trong ca đang mở. Giá cho lái để trống cho vựa tự về, hạn tính từ lúc lập phiếu; giá vốn để trống, thương lái nhập sau. Hai phiếu có liên kết qua lại.
- **Bỏ qua:** khi vựa gõ nhầm số hoặc đã trả lại hàng dư; bắt buộc lý do, vựa nhận thông báo.
- Còn phần dư chưa xử lý thì chưa hoàn tất phiếu gốc được (`RECEIPT_OVER_UNRESOLVED`).
- Khi chưa lập phiếu cho phần dư, vựa không bán và không đếm phần đó lúc chốt ca được (đếm nhiều hơn sổ thì bị từ chối), nên cần xử lý sớm.
- Nhận hàng thay trên CRM cũng nhập được số lớn hơn phiếu. Mầm tra được "phiếu nhận dư hàng".
- Migration `2026_12_31_090000_add_over_received_to_receipts`, đã chạy thử lên, lùi trên một cơ sở dữ liệu MySQL nháp. Phiếu nhận trước bản này không có phần dư vì số dư lúc đó không được lưu.
- Đưa lên: máy chủ trước, app sau; APK cũ vẫn dùng được. Máy phát triển phải chạy `php artisan migrate`, chưa chạy thì nhận hàng báo lỗi.
- Kiểm tra (mục 2.74 và 2.75): máy chủ 691 đạt (không tính các bài thông báo đẩy máy này không chạy được), app 970 đạt; đã nhận dư, tạo phiếu cho phần dư và bỏ qua phần dư trên CRM với dữ liệu mẫu.

### 2.76 Admin sửa đơn trên CRM: đã làm ở mục 2.83

Chủ CRM hỏi hệ lụy ngày 23/12/2026. Đề nghị: chỉ cho sửa khi ca còn mở và đơn chưa có trả hàng (đi qua `SaleService::update`), bắt buộc lý do và báo vựa. Ca đã chốt thì không sửa đơn, dùng Khách trả hàng (mục 2.74) hoặc Điều chỉnh nợ (mục 2.73).

### 2.77 Ghi chú của vựa khi chốt ca (23/12/2026)

- **App:** cuối màn đếm chốt ca có ô "Ghi chú chốt ca", không bắt buộc, tối đa 500 ký tự. Có ghi thì hộp xác nhận nhắc lại trước khi chốt. "Lưu nháp" lưu cả ghi chú, mất mạng hay rời màn thì ghi chú còn trên máy. Bảng "Các ca trước" hiện ghi chú đã gửi.
- **CRM:** ghi chú hiện ở trang chi tiết ca (trên khối Đối chiếu và xác nhận), trong hộp Xác nhận ca, dưới tên người chốt ở danh sách ca, và kèm trong thông báo "Vựa đã chốt ca". Ghi chú này tách với ghi chú xác nhận của thương lái.
- **Chốt thay trên CRM:** ngăn chốt thay hiện ghi chú vựa đã lưu nháp và giữ nguyên khi chốt; CRM không sửa ghi chú của vựa.
- Chốt xong thì ghi chú không sửa được, như khoản chi.
- API: `note` ở lệnh chốt ca và lưu nháp, `close_note` ở ca trả về, `note` trong `expense_draft`. APK cũ không gửi `note` vẫn chốt như trước.
- Migration `2026_12_31_100000_add_close_note_to_shifts_table`, đã chạy thử lên, lùi trên một cơ sở dữ liệu MySQL nháp. Đưa lên: máy chủ trước, app sau.
- Kiểm tra: máy chủ 698 đạt (không tính các bài thông báo đẩy máy này không chạy được), app 976 đạt; đã ghi chú, lưu nháp và chốt ca trên app web rồi đọc lại ở CRM với dữ liệu mẫu.

### 2.78 Nhà cung cấp bớt tiền lúc trả (23/12/2026)

- **Đánh dấu đã trả** (Công nợ nhà cung cấp và chi tiết phiếu) có ô Số thực trả cho từng khoản, điền sẵn bằng số phải trả. Sửa nhỏ lại thì phần chênh ghi là nhà cung cấp bớt: phải trả 10.281.600đ, trả 10.000.000đ, được bớt 281.600đ. Khoản coi như trả xong, không còn nợ phần bớt.
- Không cho nhập 0đ hay lớn hơn số phải trả. Giá vốn hoặc tồn vừa đổi làm số phải trả khác số đang thấy thì không ghi, báo tải lại trang, để phần chênh không bị hiểu nhầm là được bớt.
- Phần bớt hiện ở bảng Công nợ nhà cung cấp, chi tiết phiếu, hộp Bỏ đánh dấu, nhật ký, Tổng quan NCC và câu trả lời của Mầm. Số "Đã trả" chỉ là tiền thực trả.
- **Lợi nhuận không đổi:** bớt trên cả khoản chứ không theo từng lô nên giá vốn và lợi nhuận theo lô giữ nguyên. Tổng quan thương lái có dòng riêng dưới biểu đồ lợi nhuận: "Nhà cung cấp bớt … khi trả tiền trong kỳ, chưa cộng vào lợi nhuận."
- Bỏ đánh dấu thì nợ lại đủ số ban đầu. Chưa có trả nhiều lần cho một khoản: mới trả một phần mà còn nợ thì chưa đánh dấu.
- Migration `2026_12_31_110000_add_discount_to_supplier_payments_table`, đã chạy thử lên, lùi trên một cơ sở dữ liệu MySQL nháp. Các lần trả cũ có phần bớt bằng 0.
- Kiểm tra: máy chủ 701 đạt (không tính các bài thông báo đẩy máy này không chạy được); đã đánh dấu hai khoản một lần, xem lại ở các trang trên rồi bỏ đánh dấu trên CRM xem thử.

### 2.79 App sạp: tên nhà cung cấp ở mọi chỗ có sản phẩm (23/12/2026)

- Tên nhà cung cấp nằm ngay dưới tên sản phẩm ở: Bán hàng, chọn lô, đơn đang tạo, chi tiết đơn, sửa đơn (cả lúc thêm dòng), khách trả hàng, nhận hàng, về giá cho lái, tồn kho và chi tiết lô, chốt ca, báo cáo (theo sản phẩm, lợi nhuận theo lô, bộ lọc sản phẩm), đơn chờ gửi lúc mất mạng.
- Sản phẩm gộp nhiều lô của nhiều nhà cung cấp thì ghi đủ các tên, cách nhau bằng dấu phẩy. Tên dài xuống tối đa hai dòng; thẻ sản phẩm trên tablet cao thêm từ 98 lên 128. Lô không ghi nhà cung cấp thì không có dòng này.
- Câu báo có tên sản phẩm (không đủ hàng, lô đã khóa giá, nhận dư…) ghi kèm nhà cung cấp trong ngoặc: "Cà tím (Vườn rau Đà Lạt)". Trong bộ lọc báo cáo gõ tên nhà cung cấp cũng tìm ra sản phẩm.
- API thêm `supplier_name` cho lô, dòng đơn, dòng phiếu, dòng kiểm ca và `supplier_names` cho sản phẩm (`docs/api-app-sap.md`). App bản cũ bỏ qua trường mới; app bản mới gặp máy chủ cũ thì không hiện tên. Không có migration.
- Chưa thêm ở dòng tóm tắt "Tồn quá 2 ngày" đầu màn Tồn kho vì chỉ có một dòng ngắn; bảng lô bên dưới đã có tên.
- Kiểm tra: máy chủ 705 đạt (không tính các bài thông báo đẩy), app 1040 đạt; đã xem trên app web ở cỡ điện thoại và tablet.

### 2.80 App sạp: thẻ sản phẩm ở màn Nhận hàng gọn lại (23/12/2026)

- Thẻ kiểm hàng trên điện thoại còn hai tầng. Trên: ảnh, tên, nhà cung cấp, số trên phiếu đổi luôn ra kg ("Phiếu 12 thùng × 10 kg = 120 kg"), nút ảnh vuông ở góc. Dưới: ô Thực nhận có đơn vị và nút Đủ gắn liền, ô Giá bán ghi rõ giá của một thùng hay một ký. Nhãn nằm trong ô nên bớt một hàng, thẻ thấp hơn mà chữ gợi ý không còn bị cắt.
- Dòng thiếu, dư ghi kèm số kg: "Thiếu 2 bịch (20 kg) so với phiếu".
- Thẻ xem lại phiếu đã nhận trên điện thoại cùng kiểu: thêm giá cho lái, nút ảnh không còn đè lên chữ "Giá bán mặc định". Bảng trên tablet giữ nguyên.
- Chỉ sửa app; hệ số quy đổi và đơn vị gốc máy chủ đã gửi sẵn (`packaging.base_qty`, `base_unit`).
- Kiểm tra: app 1042 đạt; đã xem ở cỡ 360 và 375, giao diện sáng và tối.

### 2.81 Nhận hàng: dòng nào cũng ghi chú được (24/12/2026)

- Ô ghi chú của từng sản phẩm hiện sẵn ở mọi dòng, không đợi thiếu hay dư. Tên ô chỉ còn "Ghi chú", nằm ngay trong ô; ô cao một hàng, ghi dài thì tự cao thêm, tối đa ba hàng. Điện thoại và tablet như nhau.
- Hộp xác nhận nhận hàng nhắc lại ghi chú của cả dòng đủ; ghi chú cho cả phiếu ở hộp này đổi tên thành "Ghi chú phiếu" cho khỏi lẫn.
- Máy chủ vốn đã lưu ghi chú của mọi dòng (`stall_note`), chi tiết phiếu trên CRM hiện đủ. Thông báo nhận hàng gửi thương lái nay kèm cả ghi chú của dòng đủ, dòng thiếu và dư đứng trước, tên hàng có kèm nhà cung cấp.
- Kiểm tra: máy chủ 707 đạt (không tính các bài thông báo đẩy), app 1042 đạt; đã xem ở cỡ điện thoại và tablet.

### 2.82 App sạp trên iPad: ba bảng nhận hàng trải đều (24/12/2026)

- Bảng kiểm hàng, bảng xem lại phiếu và bảng về giá cho lái dùng chung một khung: cột nào cũng canh trái, khoảng cách bằng nhau, ô nhập lấp hết cột và ra tới mép bảng. Trước đây ô có bề rộng cố định, chỗ canh phải chỗ canh trái nên hở lỗ chỗ.
- Bảng kiểm hàng: ghi chú thành một cột cùng hàng với các ô khác, nút Đủ gắn liền ô Thực nhận, ô có ghi đơn vị (thùng, đ/thùng). "Trên phiếu" ghi cả số kg. Dòng thiếu cũng có câu "Thiếu 2 bịch (20 kg) so với phiếu" như điện thoại.
- Ô ghi chú phiếu nhập rộng bằng bảng.
- Kiểm tra: app 1046 đạt, có bài đo khoảng cách các ô ở bốn bề rộng 900, 1024, 1180, 1366; đã xem ở 1024, 1180 và 1366, giao diện sáng và tối.

### 2.83 Thương lái sửa đơn và ghi khách trả hàng trên CRM (24/12/2026)

Phạm vi chủ CRM đã chọn: sửa đơn khi ca còn mở, trả hàng cho đơn của mọi ca, tiền vào ca của vựa. Không có lựa chọn "thương lái giữ tiền" như ở Thu nợ (mục 2.73).

- **Sửa đơn:** Đơn bán, mở một đơn, bấm Sửa đơn. Đổi số lượng, đổi giá, bỏ món, thêm món từ lô còn hàng của vựa. Chỉ khi ca còn mở và đơn chưa có trả hàng, như app. Vừa gõ vừa thấy tổng mới, tiền thu thêm hay trả lại, nợ của khách. Khách lẻ mà đơn tăng thì ghi thu đủ phần tăng, khách sỉ thì ghi vào nợ. Sửa số khách đã trả lúc bán vẫn chỉ làm trên app.
- **Khách trả hàng:** ghi được cả đơn của ca đã chốt. Trước khi lưu ngăn ghi rõ trừ nợ bao nhiêu, trả tiền mặt bao nhiêu và tính vào ca nào đang mở. Số đã chốt của ca cũ giữ nguyên.
- **Quyền:** chỉ thương lái; nhân viên thương lái vẫn chỉ xem. Vựa đã ngừng thì không ghi được. Lý do bắt buộc.
- **Báo vựa:** người của vựa nhận thông báo `sale.updated`, `sale.returned` ghi món nào đổi, tiền và lý do; bấm vào mở đơn.
- **Lịch sử đơn:** ghi từng món đổi số lượng, giá, lý do, ai ghi lần trả và tính vào ca nào. Lần sửa trước bản này chỉ có số dòng thêm, bỏ.
- **Chống ghi đè:** đơn có `revision`. Đơn vừa được sửa ở nơi khác thì CRM và app báo rồi tải lại đơn mới, không lưu đè. APK cũ không gửi `revision` nên chưa được bảo vệ cho tới khi cập nhật.
- **Sửa lỗi chia tiền mặt, chuyển khoản:** bớt hàng của đơn chuyển khoản rồi trả lại khách tiền mặt thì nay trừ vào tiền mặt, chuyển khoản giữ đủ số ngân hàng đã nhận (cột `sales.cash_refund_amount`). Tổng thu và tiền phải nộp trước nay vẫn đúng. Đơn chuyển khoản đã sửa giảm trước bản này không được tính lại.
- Migration `2026_12_31_120000_add_revision_and_cash_refund_to_sales_table`, đã chạy thử lên, lùi trên một cơ sở dữ liệu MySQL nháp. Máy phát triển phải chạy `php artisan migrate`, chưa chạy thì tổng quan, ca, báo cáo và sửa đơn báo lỗi. Đưa lên: máy chủ trước, app sau.
- Kiểm tra: máy chủ 744 đạt, app 1047 đạt; đã sửa đơn, gặp đơn vừa bị sửa ở nơi khác, và ghi trả hàng cho đơn của ca đã chốt trên CRM với dữ liệu mẫu, cỡ máy tính và điện thoại, giao diện sáng và tối.

### 2.84 Điều chỉnh tồn cho phiếu đã hoàn tất, chọn cách tính (24/12/2026)

Trước đây lô của phiếu đã hoàn tất hoặc khoản đã trả nhà cung cấp không điều chỉnh tồn được. Chủ CRM chọn mở ra như sau:

- **Chưa trả nhà cung cấp:** chọn một trong hai cách, phiếu đã hoàn tất hay chưa đều như nhau.
  - **Giảm (Tăng) tiền nhà cung cấp:** số thực nhận đổi theo, tiền phải trả và lợi nhuận thương lái tính lại. Đây là cách duy nhất trước bản này và vẫn là cách chọn sẵn.
  - **Chỉ đổi tồn:** tiền phải trả và lợi nhuận thương lái giữ nguyên.
- **Đã trả nhà cung cấp:** chỉ đổi tồn. Muốn tính lại tiền thì bỏ đánh dấu trả trước.
- Hộp tạo điều chỉnh và hộp xác nhận báo trước tiền phải trả, lợi nhuận tăng giảm bao nhiêu (người không có quyền giá vốn thì không thấy tiền). Danh sách ghi mỗi lần tính theo cách nào.
- Lịch sử của phiếu nhập có thêm các lần điều chỉnh tồn, kèm lý do. Bảng hàng trong phiếu ghi "điều chỉnh −1" dưới số thực nhận.
- Lần chỉ đổi tồn không tính là hao hụt của vựa, không vào báo cáo Hao hụt; chi tiết lô ghi riêng ở ô Còn lại (cột `lots.stock_only_qty`).
- Không giảm tiền nhà cung cấp quá số thực nhận của lô (`ADJUSTMENT_ABOVE_RECEIVED`).
- App sạp không đổi, không cần APK mới: lịch sử điều chỉnh ở chi tiết lô hiện cả hai loại.
- Migration `2026_12_31_130000_add_mode_to_stock_adjustments_table`, đã chạy thử lên, lùi trên một cơ sở dữ liệu MySQL nháp. Các lần điều chỉnh cũ đều là tính lại tiền nhà cung cấp.
- Kiểm tra: máy chủ 748 đạt; đã điều chỉnh cả hai cách trên phiếu hoàn tất với dữ liệu mẫu, xem ở cỡ máy tính và điện thoại, giao diện sáng và tối.

Đã commit `3ac7219` và lên VPS ngày 24/12/2026 (deploy-crm chạy cả hai migration), APK bản dựng số 14.

### 2.85 Ảnh chứng minh thanh toán của đơn và lần thu nợ (24/12/2026)

Vựa thêm ảnh màn hình chuyển khoản, biên nhận... ngay sau khi bán hoặc thu nợ thành công, để đối chiếu về sau.

- **App sạp:**
  - Hộp "Đã lưu đơn" có khối Ảnh chứng minh thanh toán: chụp hoặc chọn nhiều ảnh có sẵn, tối đa 5 ảnh. Đơn ghi nợ hết (khách không đưa tiền) thì không có khối này.
  - Thu nợ xong mở hộp "Đã ghi lần thu" (trước đây chỉ chuyển khoản mới có hộp này, tiền mặt chỉ hiện thông báo) có cùng khối ảnh.
  - Thêm và xem lại sau ở chi tiết đơn, hoặc bấm lần thu trong sổ nợ (dòng có dấu "Thêm ảnh", "2 ảnh"). Ca đã chốt vẫn thêm được.
  - Đóng hộp lúc đang gửi thì ảnh vẫn gửi tiếp. Gửi lỗi thì giữ ảnh, có nút Gửi lại; mất mạng thì có mạng tự gửi. Ảnh chưa gửi chỉ nằm trong bộ nhớ: tắt hẳn app thì phải chọn lại.
  - Đơn, lần thu lưu lúc mất mạng chưa có trên máy chủ nên chưa thêm ảnh được; gửi xong thì thêm ở chi tiết đơn, sổ nợ.
- **CRM chỉ xem:** Đơn bán ghi số ảnh ở cột Khách trả, chi tiết đơn hiện ảnh nhỏ; Sổ nợ có nút "1 ảnh thanh toán" ở lần thu. Hộp xem ảnh ghi giờ và người thêm. Ảnh của đơn theo quyền Đơn bán, ảnh của lần thu theo quyền Khách của vựa.
- **Xóa ảnh:** chỉ ở app, khi ca đã thêm ảnh còn mở. Chốt ca rồi thì giữ lại. Thêm, xóa đều ghi vào Nhật ký hoạt động.
- Ảnh thu nhỏ còn cạnh dài 1600 điểm ảnh (WebP), nằm ở ổ riêng tư, giữ mãi, không theo thời gian lưu ảnh ở trang Cài đặt. `market:clear-business-data` xóa cả ảnh này.
- Migration `2026_12_31_140000_create_payment_proofs_table`, đã chạy thử lên, lùi trên một cơ sở dữ liệu MySQL nháp. API ở `docs/api-app-sap.md`, mục "Ảnh chứng minh thanh toán".
- Kiểm tra: máy chủ 756 đạt, app 1.063 đạt; đã thu nợ, bán hàng và gửi ảnh thật từ bản web của app vào máy chủ nháp, xem ở điện thoại, tablet và trên CRM, giao diện sáng và tối. Chưa thử máy ảnh trên máy Android thật.
- Vựa cần cài APK mới (từ bản dựng số 15) mới thêm được ảnh.

### 2.86 Phân lại hàng của một lô (25/12/2026)

Lô cà tím 20 thùng, qua ngày thứ ba có trái hư: vựa lựa bỏ phần hư, đóng phần còn lại thành bịch để bán. Trước đây phải thêm quy cách vào sản phẩm nên mọi lô cùng sản phẩm đều có quy cách đó; chủ CRM muốn chỉ một lô có.

- **App sạp:** Tồn kho, mở lô, bấm Phân lại hàng. Nhập số kg hư và lý do, tên quy cách, số kg một bịch, giá một bịch; chọn quy cách bày bán là chính ("Bán theo bịch là chính" hay "Bán theo thùng là chính"); chọn nút nào thì lô vẫn bán được cả hai. Hỏi lại trước khi lưu vì không hoàn tác được. Cần có mạng. Ô đổi giá ở chi tiết lô chọn được giá bịch hay giá thùng.
- **CRM:** chi tiết lô có nút Phân lại hàng (quyền Điều chỉnh tồn), vựa nhận thông báo.
- **Quy cách mới chỉ thuộc lô đó** (`product_packagings.lot_id`); `Product::packagings()` chỉ trả quy cách chung. Không tạo lô mới; quy cách nhập, số nhận, giá cho lái và tiền nhà cung cấp giữ nguyên.
- **Hàng hư** trừ tồn ngay, cộng vào hao hụt của ca, có ở báo cáo Hao hụt (cột Ghi lúc: Phân lại hàng) và chi tiết ca, trừ vào lợi nhuận vựa theo giá cho lái. Phần đếm thiếu lúc chốt ca vẫn không trừ lợi nhuận, như cũ.
- Phân nhầm quy cách thì phân lại lần nữa, chọn đúng quy cách nhập là lô bán lại như cũ. Số kg hư ghi nhầm thì thương lái điều chỉnh tồn (Chỉ đổi tồn) để đưa số tồn về đúng; hao hụt của ca và tiền đã trừ vào lợi nhuận không đổi lại.
- Migration `2027_01_01_090000_create_lot_repacks_table`, đã chạy thử lên, lùi trên một cơ sở dữ liệu MySQL nháp. API ở `docs/api-app-sap.md`, mục "Phân lại hàng".
- Đã thử trên máy ảo iPhone (phân hết sang bịch 5 kg, lô kia cùng sản phẩm không đổi) và trên CRM (phân một phần) với dữ liệu mẫu.
- Vựa cần cài APK mới mới có nút này; app cũ vẫn bán được lô đã phân lại.

### 2.87 Phiếu nhập hàng: lọc vựa và cột Thanh toán (29/12/2026)

- **Ô lọc Vựa** luôn hiện ở danh sách phiếu (trước đây chỉ hiện khi trang mở kèm sẵn một vựa).
- **Cột Thanh toán**, sau cột Lợi nhuận thương lái: thương lái xác nhận vựa đã trả tiền lấy hàng của phiếu. Chỉ là dấu xác nhận, không ghi số tiền, không đổi sổ hay lợi nhuận nào.
  - Nút Xác nhận chỉ hiện khi vựa đã nhận hàng và mọi lô của phiếu đã có giá cho lái. Phiếu chưa đủ giá hiện dấu gạch.
  - Xác nhận rồi thì hiện Đã thanh toán kèm ngày, rê chuột thấy người xác nhận và giờ. Bấm nhầm thì bỏ xác nhận được. Cả hai việc ghi vào lịch sử phiếu và Nhật ký.
  - Chỉ thương lái xác nhận được; nhân viên thương lái thấy trạng thái, không có nút.
- Bảng thu gọn khi màn hẹp: tiêu đề Lợi nhuận thương lái, nhãn Quá hạn và dòng "Phần dư của" tự xuống dòng.
- Migration `2027_01_01_100000_add_stall_paid_to_receipts_table`, đã chạy thử lên, lùi trên một cơ sở dữ liệu MySQL nháp.

### 2.88 Bán khi chưa chốt giá: giá 0đ, nhập lại trước khi chốt ca (30/12/2026)

- **Giá bán 0đ nghĩa là chưa chốt giá.** Trước đây tối thiểu 1đ. Phải gõ số 0; để trống ô giá vẫn báo thiếu giá. Tạo đơn, tính thử, đơn bán lúc mất mạng và sửa đơn (app, CRM) đều nhận.
- **Không chốt ca được khi còn đơn chưa chốt giá**, vì ca đã chốt thì không sửa đơn được nữa. App và CRM (chốt ca thay) liệt kê các đơn còn thiếu giá; máy chủ chặn bằng `SALES_UNPRICED`.
  - Màn Chốt ca của app có nút Nhập giá ở từng đơn, mở thẳng Sửa đơn, lưu xong về lại màn chốt ca, số đã đếm giữ nguyên.
  - Hệ quả: hàng cho không cũng phải ghi ít nhất 1đ thì mới chốt ca được.
- **Trả hàng**: đơn có trả hàng thì khóa sửa, nên không cho trả khi món 0đ vẫn còn phần khách giữ (`SALE_UNPRICED`). Trả hết món đó thì được.
- **Làm nổi đơn 0đ** bằng nền cam và nhãn "Chưa chốt giá", thay cho nhãn "Trả đủ": danh sách đơn, chi tiết đơn, đơn đang tạo, màn Thanh toán và hộp Đã lưu đơn trên app; danh sách và chi tiết Đơn bán trên CRM.
- Không có migration. Vựa phải cài bản APK dựng sau ngày này mới nhập được giá 0đ.

### 2.89 Phiếu nhập hàng: số tiền vựa cần trả ở cột Thanh toán (30/12/2026)

- Cột **Thanh toán** hiện số tiền vựa cần trả ngay cạnh nút Xác nhận, và cạnh nhãn Đã thanh toán sau khi xác nhận. Hộp xác nhận cũng ghi số này.
- Số tiền bằng giá cho lái nhân số thực nhận sau điều chỉnh, cộng mọi lô của phiếu (`Receipt::stallDueAmount()`, trả về trang là `stall_due_amount`). Vựa nhận thiếu thì tính theo số nhận được, không theo số ghi trên phiếu.
- Phiếu còn lô chưa có giá cho lái vẫn hiện dấu gạch, vì cộng thiếu lô thì ra số sai.
- Số tiền tính lúc mở trang, không lưu lại khi xác nhận: sửa giá cho lái hay điều chỉnh tồn sau đó thì số đổi theo. Không có migration.

## 3. Chưa làm

Thứ tự dưới đây là thứ tự nên làm.

### 3.1 Hoàn thiện tầng dịch vụ (xong)

- [x] `TodoService`: bốn nhóm phiếu đang chờ và sạp chưa chốt ca; dùng cho Tổng quan, số đếm ở thanh bên và thông báo.
- [x] Truy vấn lợi nhuận đầu mối theo lô: (giá báo − giá vốn) × số thực nhận sau điều chỉnh; thiếu giá thì ghi "thiếu giá", không coi bằng 0.
- [x] Lệnh chạy theo lịch: nhắc sạp chốt ca 07:00, báo Admin 09:00, nhắc giá báo, báo quá hạn giá báo, xóa ảnh và video quá 2 tháng.
- [x] Ghi `last_login_at` khi đăng nhập CRM và app.
- [x] Viết lại `MarketDemoSeeder`: thêm nhà cung cấp, giá vốn, nhân viên đầu mối, phiếu ở đủ sáu trạng thái; bỏ nợ đầu kỳ.
- [x] Test cho bốn dịch vụ ở mục 2.4 và ba quy tắc chưa có test ở mục 2.3.

### 3.2 Đăng nhập và khung web (xong)

- [x] Fortify: đăng nhập bằng `phone`, chỉ nhận chủ đầu mối và nhân viên đầu mối đang hoạt động; tắt đăng ký, quên mật khẩu, xác minh email, 2FA, passkey.
- [x] Xóa trang và test của bộ khởi tạo không còn dùng: `Welcome`, `Dashboard`, `auth/Register`, `ForgotPassword`, `ResetPassword`, `VerifyEmail`, `TwoFactorChallenge`, `ConfirmPassword`, `settings/*`.
- [x] Đăng ký middleware `crm` và `crm.can:<chức năng>[,act]`.
- [x] `HandleInertiaRequests` chia sẻ: người dùng, bảng quyền, danh sách sạp trong phạm vi, số đếm thanh bên, thông báo chưa đọc, câu báo thành công và lỗi.

### 3.3 Controller và đường dẫn (xong)

Đường dẫn, tên route `crm.*`, trang Vue đặt ở `resources/js/pages/crm/`. Danh sách đầy đủ: `php artisan route:list --name=crm`.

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

- [x] Viết controller cho từng nhóm, kèm test quyền: không quyền, chỉ xem, ngoài phạm vi sạp, không có quyền giá vốn.
- [x] Người không có quyền giá vốn: máy chủ không trả giá vốn và lợi nhuận đầu mối, không chỉ ẩn cột.

### 3.4 Giao diện Vue (xong)

- [x] Biến màu và kiểu chữ theo mục 5 của `THIET_KE_GIAO_DIEN_CRM.md` (xanh `#0D8558`, nền `#F3F6F4`, Inter, số cùng bề rộng).
- [x] Khung: thanh bên 240px, thanh trên 56px có tìm chức năng (Ctrl K), menu Tạo mới, bảng thông báo.
- [x] Thành phần dùng chung: bảng, phân trang, thẻ tab có số đếm, hàng bộ lọc, dải chỉ số, nhãn trạng thái, ô mã sạp, ô chọn có tìm kiếm, ô chọn khoảng ngày, ô nhập tiền, hộp thoại, ngăn kéo, hộp xác nhận ba mức, thông báo ngắn, trạng thái trống, đang tải, lỗi, không có quyền.
- [x] Trang Đăng nhập (T01), Tổng quan (T02).
- [x] Phiếu nhập: danh sách, form tạo và sửa (đi bằng bàn phím, Tab và Enter), chi tiết theo năm trạng thái.
- [x] Các trang còn lại theo bảng ở mục 3.3.
- [x] 23 hộp xác nhận X01 đến X23.
- [x] Chuyển động theo mục 6 của tài liệu thiết kế; tắt khi máy bật giảm chuyển động.

### 3.5 Kiểm tra cuối

- [x] `php artisan test`, `vendor/bin/pint`, `vendor/bin/phpstan analyse` (chạy lại sau khi xong các việc còn lại bên dưới).
- [x] `npm run types:check`, `npm run build`.
- [x] Mở từng trang trên trình duyệt, so với bộ mẫu (mục 2.8).
- [x] Chạy migration trên MySQL. Kiểm ngày 09/12 bằng `php artisan migrate:status`: cả 12 migration đã chạy trên MySQL 8.4, cơ sở dữ liệu `claude_market`, và CRM ở `localhost:8000` đang chạy trên đó. Bộ test vẫn chạy trên SQLite trong bộ nhớ.
- [x] Cập nhật `backend/docs/api-app-sap.md` (phần của mục 2.10 đã có): `revision` khi nhận hàng, các mã lỗi `RECEIPT_CHANGED`, `RECEIPT_CANCELLED`, `SHIFT_NOT_DUE`, `SHRINK_NOTE_REQUIRED`, phiếu nháp trả `RECEIPT_NOT_FOUND`, và quy tắc khóa giá báo mới (11/12/2026, mục 2.19).
- [x] Gỡ phần 2FA và passkey còn giữ lại của bộ khởi tạo (11/12/2026, mục 2.19).

### 3.6 Việc còn lại

- [x] Thông báo đẩy qua Firebase (FCM) cho Android (11/12/2026, mục 2.28). Đã cài dự án Firebase CrmMarket và thử trên máy ảo; còn nên thử thêm trên một máy Android thật.
- [ ] Thông báo đẩy tới trình duyệt cho CRM (mục 2.44): mã đã xong, Web app "CRM" đã khai và máy phát triển đã nhận thông báo thật trên Chrome. VPS đã có mã (commit `1d82b28`) và ba dòng `FCM_WEB_*` trong `.env`. Còn thử trên máy thật của người dùng với CRM trên VPS: bật ở chuông, `php artisan market:push-test <số của chủ đầu mối>`, rồi để sạp chốt ca khi CRM đang đóng và bấm vào thông báo, trên Chrome, Edge (Windows, Mac) và Safari (Mac, "Add to Dock").
- [ ] Thông báo đẩy trên iOS: khóa APNs của tài khoản Apple Developer, `GoogleService-Info.plist`, bật Push Notifications trong Xcode, bỏ điều kiện chỉ Android ở `firebase_push_platform.dart`.
- [x] Mất mạng, nhóm 1: thêm khách, sửa và bỏ giao dịch chưa gửi, xem đơn trong ca và sổ nợ, làm mới bản chụp định kỳ (11/12/2026, mục 2.21).
- [x] Mất mạng, nhóm 2: nhận hàng, trả hàng của đơn đã trả đủ, đếm hàng trước khi chốt ca (11/12/2026, mục 2.22). Nhóm 3 (sửa đơn đã gửi, sửa hoặc đảo lần thu đã gửi, chốt ca, giá báo) giữ cần mạng.
- [ ] Gắn token của app với vân tay ở tầng Keystore (Android) và Keychain (iOS). Hiện là khóa ở tầng app. Phải thử trên máy thật.
- [x] Mã hóa hàng chờ gửi và bản chụp lúc mất mạng trên máy (11/12/2026, mục 2.20).
- [ ] Tạo khóa ký bản phát hành Android (`android/key.properties`). Việc của chủ dự án, khóa không nằm trong kho mã.
- [x] CRM và app hiện "bán lúc mất mạng" từ `offline_at` (11/12/2026, mục 2.37).
- [x] Báo cáo Doanh thu sạp hiện tiền thực tế và lợi nhuận sạp sau phát sinh như Tổng quan (11/12/2026, mục 2.36).
- [ ] Thử cài CRM thành ứng dụng thật trên Chrome, Edge, Android và iPhone, thử trang offline khi mất mạng thật (mục 2.34).
- [x] Máy chủ thật: đã sửa `APP_NAME="Nông Sản Số"` trong `.env` trên VPS ngày 21/12/2026, chạy `config:cache` bằng `www-data` và nạp lại `php8.5-fpm` (mục 2.35). Tiêu đề trang đăng nhập, tên ứng dụng khi cài (`manifest.webmanifest`) và trang lỗi 404 ở `app.clawfree.io.vn` đều đã hiện "Nông Sản Số". Bản sao `.env` trước khi sửa: `/root/env-app-clawfree-truoc-doi-ten-20261221`.
- [x] Giới hạn tần suất, header bảo vệ, địa chỉ sau proxy, giới hạn ảnh, dọn bảng phình (11/12/2026, mục 2.38).
- [x] Rà lại lượt hai: lệnh chưa đăng nhập, log, bảng cache, đăng nhập theo địa chỉ mạng, lệnh nặng (11/12/2026, mục 2.39).
- [x] Tự dọn phiên và cache trong storage theo lịch (11/12/2026, mục 2.40).
- [ ] Máy chủ thật: xem `.env` đang để `SESSION_DRIVER`, `CACHE_STORE` là gì; nên là `database` để không tạo tệp trong storage. Sau một ngày chạy, đếm tệp ở `storage/framework/sessions` và `storage/framework/cache/data` để xác nhận lệnh dọn có chạy (mục 2.40).
- [ ] Máy chủ thật sau khi đưa mã mục 2.39 lên: mở thử trang đăng nhập CRM và đăng nhập app một lần (xác nhận `.htaccess` mới chạy được trên máy chủ web của hosting), đặt `LOG_STACK=daily` và `LOG_LEVEL=warning`, kiểm cron `schedule:run` đang chạy để `market:prune-cache` dọn bảng cache mỗi giờ.
- [ ] Máy chủ thật, chống DDoS ở tầng mạng: đặt sau Cloudflare (hay WAF của hosting), khai `TRUSTED_PROXIES` theo dải IP của proxy, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, chỉnh `post_max_size` và `upload_max_filesize` của PHP, cân nhắc `CACHE_STORE=redis` (mục 2.38). Kiểm ngày 12/12/2026 trên VPS: `APP_DEBUG=false` và PHP đã để 256M (xem mục dưới).
- [x] Sửa lỗi 502 khi tải lại trang CRM do header `Link` quá lớn, rà cả 60 đường dẫn GET (12/12/2026, mục 2.41).
- [x] **VPS nhận video 200 MB** (12/12/2026). Kiểm từng tầng:
  - nginx (`/etc/nginx/sites-available/app.clawfree.io.vn`): trước để `client_max_body_size 20M`, là chỗ chặn (gửi thử không đăng nhập: 19 MB tới được Laravel và nhận 401, 21 MB bị nginx trả 413 ngay). Đã đổi thành `client_max_body_size 256M` (để 200M thì video vừa đúng 200 MB cộng phần bọc multipart vẫn bị chặn) và thêm `client_body_timeout 300s` như hai trang `demo.clawfree.io.vn`, `9free.online` trên cùng máy; bản cũ lưu ở `/root/app.clawfree.io.vn.nginx.bak-20261212014029`. Thử lại: 21 MB từ máy ngoài và tệp video 210 MB gửi dạng multipart ngay trên VPS đều tới được Laravel (401 vì không kèm token), PHP không báo lỗi; 257 MB bị nginx trả 413 như mong muốn. Chưa thử tải video thật bằng app sạp qua 4G.
  - PHP-FPM 8.5: đã đủ. `upload_max_filesize` và `post_max_size` 256M, `max_execution_time` 1200, `max_input_time` 600, lấy từ `/etc/php/8.5/fpm/conf.d/99-tools-hub.ini` (tệp này dùng chung với trang khác trên máy, `php.ini` gốc vẫn 2M và 8M). Pool không đặt `request_terminate_timeout`.
  - Laravel: giới hạn video theo ô "Dung lượng video tối đa" ở trang Cài đặt, trên VPS đang 200 MB; quá thì 422 `MEDIA_TOO_LARGE` kèm `meta.max_mb`, app sạp đọc được. Ô này cho đặt tới 1.000 MB nhưng PHP chỉ nhận tới 256M, nên đặt quá khoảng 250 MB thì video lớn bị chặn ở PHP chứ không nhận câu báo `MEDIA_TOO_LARGE`.
  - Chỗ khác: tên miền trỏ thẳng về VPS, không qua Cloudflare (Cloudflare gói miễn phí chặn ở 100 MB). `/tmp` là tmpfs 2 GB nằm trong RAM (máy có 3,8 GB) nên vài video 200 MB tải cùng lúc sẽ chiếm RAM trong lúc PHP nhận tệp.
  - App sạp (`api_client.dart`, `uploadTimeout` 5 phút): cả lần tải phải xong trong 5 phút, tức video 200 MB cần mạng gửi lên ổn định khoảng 5,5 Mbps trở lên. 4G yếu ở chợ có thể hết giờ chờ.
- [x] VPS: nginx của `app.clawfree.io.vn` có `error_page 502 504 /errors/502.html;` (12/12/2026, mục 2.42). Bản cấu hình trước lưu ở `/root/app.clawfree.io.vn.nginx.bak-20261212020932`.
- [x] **17/12/2026 · H4 và H1 trên máy phát triển.** [Mầm, trợ lý AI trong CRM](ClaudeMarket-thiet-ke-081226/THIET_KE_AI_H4_H1.md) hỗ trợ hỏi đáp trong CRM, báo cáo, tra cứu theo quyền, thêm sản phẩm, nhà cung cấp và khách, lập phiếu nhập từ ảnh hoặc tin nhắn, soạn thông báo. Mầm tách loại hàng thành từng sản phẩm riêng khi lập phiếu từ Zalo. Nếu thiếu thông tin, Mầm hỏi từng mục ngay trong chat. Trả lời bằng lời hoặc bấm chọn từ danh mục để bổ sung đúng dòng đang hỏi. Mầm giữ lại các dòng khác và yêu cầu xác nhận ngày nhập nếu nguồn chưa ghi ngày. Có thể thêm loại còn thiếu trong chat, giữ màu sơn và xe theo từng phần, gộp các phần cùng mã hàng, nhà cung cấp, quy cách và giá hoặc tách phiếu. Đã kiểm tra 3 ảnh được duyệt trên API thật. Xem trước rồi xác nhận từng thao tác, phiếu được lưu nháp. Bổ sung 51 thao tác ngay trong chat cho phiếu, chi phí, kho, chốt ca, công nợ nhà cung cấp, danh mục, nhân sự, tài khoản và hệ thống. Mầm gợi ý bước tiếp theo theo quyền. Có thể mở nhóm việc đang chờ, tra phiếu và ca, sao chép tin nhắn soạn sẵn ngay trong chat. Đơn bán, trả hàng và thu nợ khách chỉ tra cứu. Chủ CRM chọn Base URL, API key và model tương thích OpenAI. Đã thử dịch vụ thật bằng nguồn mẫu cho nhóm ban đầu. Các nghiệp vụ mở rộng được kiểm thử bằng mô hình giả lập trên cơ sở dữ liệu riêng. Chưa triển khai lên VPS.
- [x] **17/12/2026 · Trí nhớ của Mầm trên máy phát triển.** Khi chủ CRM xác nhận lưu nháp phiếu nhập, Mầm học cách gọi sản phẩm, nhà vườn và quy cách từ câu trả lời hoặc chỉnh sửa. Lần sau Mầm tự điền, nêu rõ từng mục đã dùng và hỏi lại khi có nhiều cách hiểu. Có thể bỏ ghi nhớ cho từng phiếu hoặc quên từng mục trong chat. Đã tạo bảng `assistant_receipt_memories` trên máy phát triển. Đã thử hai tin mẫu trên API thật và kiểm tra luồng xác nhận, sửa, dùng lại và quên trên CRM thử nghiệm riêng. Chưa triển khai lên VPS.
- [x] **17/12/2026 · Phân biệt sản phẩm và nhà cung cấp trên máy phát triển.** Mầm tách “Su + tên nhà vườn” thành hai trường, hỏi khi chưa rõ và tóm tắt riêng theo nhà cung cấp. Thiếu sản phẩm thì cho chọn hàng có sẵn hoặc mở bản thêm mới theo quyền. Đã kiểm tra ảnh Zalo, tin nhắn, trùng tên vườn và hai lựa chọn xử lý hàng chưa có trên CRM thử nghiệm.
- [x] **17/12/2026 · [Mầm 2.0](backend/docs/mam-v2.md).** H4 và H1 đã được duyệt. Trợ lý phối hợp tối đa bốn truy vấn đọc, so sánh hai kỳ, ghép bán hàng với tồn kho hoặc công nợ và soạn phiếu theo lượng thiếu. Chủ CRM duyệt từng thay đổi trong chat. Khi chuyển VPS có `mam:restore` và `mam:check`.
- [x] **17/12/2026 · [Mầm 2.1](backend/docs/mam-v2.md).** Mầm đọc tín hiệu sau mỗi truy vấn, tự chọn bước tiếp theo để phân tích biến động, tối đa 5 bảng. Chủ CRM xem và xác nhận từng thay đổi, kể cả quy tắc, ghi chú và báo cáo đã lưu. Trí nhớ theo tài khoản được mã hóa trong database CRM.
- [x] **17/12/2026 · [Mầm 3.0](backend/docs/mam-v2.md).** Chuyển sang Laravel AI SDK với OpenAI Compatible. Chat hiện tiến độ từng bước. Giữ công cụ theo quyền, ngữ cảnh mã hóa và cả hai loại trí nhớ. Mọi thao tác thêm, sửa, xóa trong chat đều cần chủ CRM xem trước và xác nhận, kể cả khi tắt phân tích nhiều bước.
- [x] **17/12/2026 · Lời nhận xét của Mầm.** AI đọc chỉ số đã ẩn tên để trả lời trước bảng, điều tra biến động và gợi ý tra cứu tiếp. CRM điền tên, định dạng số, kiểm tra lại quyền và giữ bảng gốc nếu AI không trả lời được. Có thể tắt lượt viết bằng `MARKET_MAM_BRIEF=false`.
- [x] **17/12/2026 · [Đếm ca trong chat](backend/docs/mam-v2.md).** Mầm đếm ca đang mở theo quyền xem vựa và tách riêng ca đến hạn chưa chốt, ca đã chốt chờ xác nhận. Có thể giới hạn theo ngày bán hoặc loại ca. Tổng số tính trên tất cả ca khớp bộ lọc.
- [x] **17/12/2026 · [Mầm 4.0 và 4.1](backend/docs/mam-v2.md).** Thống kê linh hoạt trên năm nhóm dữ liệu, 11 hướng dẫn nghiệp vụ, lọc tiếp theo hội thoại, tra cứu theo trang, lịch sử cá nhân mã hóa và chat riêng tư. Giữ Laravel AI SDK, OpenAI Compatible, công cụ, trí nhớ cũ và bước chủ CRM xem lại rồi xác nhận thay đổi.
- [x] **17/12/2026 · Mầm 4.2.** Thẻ chỉ số, bảng và biểu đồ trong chat. Tải Excel theo quyền trong 10 phút, in hoặc lưu PDF.
- [x] **17/12/2026 · Mầm 4.3.** Thư viện quy trình có phân quyền, dẫn đoạn gốc và phiên bản tài liệu. Chủ CRM duyệt thay đổi trước khi lưu.
- [x] **17/12/2026 · Mầm 4.4.** Bản tin ngày, tuần và cảnh báo theo ngưỡng đã duyệt, chỉ gửi chủ CRM. Thống kê 30 ngày về lượt dùng, lỗi, thời gian và chi phí khi đủ dữ liệu.
- [x] **17/12/2026 · Mầm 4.5.** Bản soạn đơn bán, sửa đơn, hàng trả và thu, sửa, đảo thu nợ theo vựa. Chủ CRM xem lại và xác nhận từng giao dịch.
- [x] **17/12/2026 · Mầm 4.6.** Xếp hạng người bán và dự báo doanh thu, tồn dựa trên ngày đã chốt.
- [x] **17/12/2026 · Mầm 4.7.** Phát hiện bất thường theo lịch sử tám tuần. Chia sẻ bản tin theo danh sách và quyền của người nhận đã duyệt.
- [x] **17/12/2026 · Mầm 4.8.** Nhập thêm PDF có lớp chữ và DOCX. Tìm quy trình và ghi chú đã duyệt theo các cách diễn đạt tương đương.
- [x] **17/12/2026 · Mầm 4.9.** Quản lý phê duyệt, hủy yêu cầu, xem chuỗi công cụ và nhận phản hồi.
- [x] **17/12/2026 · [Mầm 5.0](backend/docs/mam-v2.md).** 100 câu đánh giá công cụ và tham số. Đối chiếu số liệu bằng bộ kiểm thử CRM, tối ưu lọc vựa và chuỗi doanh thu ngày.
- [x] **17/12/2026 · [Mầm 5.1](backend/docs/mam-v2.md).** Tìm tên khách và mặt hàng gần đúng: bỏ từ xưng hô, khớp trọn từ, sai một ký tự, trùng tên thì liệt kê kèm vựa. Giữ câu hỏi của 6 lượt gần nhất sau bảng số, không giữ số liệu. AI trả sai tham số thì gọi lại một lần, tắt bằng `MARKET_MAM_RETRY=false`. Bộ đánh giá lên 138 câu, mỗi lần chạy `--live` ghi vào `storage/app/mam-evaluate.jsonl`. **Chưa có điểm gốc với AI thật** vì máy này chưa có khóa AI. 608 bài PHPUnit đạt khi bỏ `PushNotificationTest` và `BrowserPushTest` (máy không tạo được khóa OpenSSL). Sửa `ClearBusinessDataTest`: bản cũ xóa cả `backend/storage` thật khi `setUp` hỏng, đã xảy ra tối 17/12 và làm mất `preview.sqlite`, mật khẩu mẫu, ảnh mẫu, nhật ký; các tệp kịch bản ở `storage/app/preview` và `storage/app/deploy` đã khôi phục từ bản lưu của Claude.
- [x] **17/12/2026 · [Mầm 5.2](backend/docs/mam-v2.md).** Chủ CRM đồng ý cho dịch vụ AI đọc số liệu thật. Sau lượt tra, AI nhận bảng kết quả (tên, số trong quyền người hỏi), tra tiếp tối đa 3 vòng rồi tự viết câu trả lời, bảng vẫn nằm bên dưới. Lượt đọc kết quả chỉ có công cụ đọc. Số AI tự tính được ghi chú. Câu trả lời được nhớ cho lượt sau. Tắt bằng `MARKET_MAM_REASON=false`. Chưa thử với AI thật vì máy phát triển chưa có khóa AI. 618 bài kiểm thử qua khi bỏ nhóm thông báo đẩy.
- [x] **17/12/2026 · [Mầm 5.3](backend/docs/mam-v2.md).** Bộ chấm đầu-cuối `mam:evaluate --answers`: 21 tình huống trên dữ liệu mẫu trong bộ nhớ, so lời đáp với số chuẩn tính lại lúc chấm, có 5 tình huống ngoài quyền, ghi lượt gọi AI và token. Lệnh tự hỏi khóa AI khi máy chưa có. Sổ `mam_misses` ghi câu Mầm chưa trả lời được (mã hóa, không gắn tài khoản, 30 ngày), xem bằng `mam:misses`. Có migration mới. Đã chấm với AI thật (mô hình `jpt/gpt-6.2-sol`): chọn công cụ 135/138, đầu-cuối 20/21, không lộ số ngoài quyền, khoảng 30.000 token cho một câu có đọc kết quả. Đã sửa 6 điểm lần chấm tìm ra: nhận “Kho A1” là vựa A1, mốc mặc định 2 ngày khi chưa lưu quy tắc hàng sắp hết, nói rõ khi tài khoản thiếu quyền, không nói thay vựa ngoài phạm vi, tỷ lệ phần trăm một số lẻ, giữ kỳ khi hỏi “vì sao”. Chấm lại 18/12/2026: 3/3 câu chọn công cụ và 4/5 tình huống đầu-cuối đạt; tình huống hỏi nên nhập gì đã sửa tiếp ở phía CRM, chưa chấm lại với AI thật. 627 bài kiểm thử qua khi bỏ nhóm thông báo đẩy.
- [x] **18/12/2026 · [Mầm 5.6](backend/docs/mam-v2.md) đã lên VPS, chưa chấm với AI thật.** Giai đoạn 2 của kho hiểu biết: đoạn tài liệu nội bộ và ghi chú nghiệp vụ liên quan đi kèm câu hỏi (sổ tay của vựa, từ nay được gửi cho AI, tắt bằng `MARKET_MAM_HANDBOOK=false`), câu hỏi được bấm Hữu ích thành mẫu riêng của từng người (bảng `mam_examples`, tắt bằng `MARKET_MAM_EXAMPLES=false`), đánh giá sai thì quên cách gọi vừa học, và tìm theo ngữ nghĩa bằng embedding khi đặt `MAM_EMBED_MODEL` (bảng `mam_vectors`, mặc định tắt). Kiểm thử tự động đạt, chưa chấm với AI thật, chưa biết dịch vụ AI đang dùng có mô hình embedding không (`php artisan mam:cards --probe`).
- [x] **18/12/2026 · [Mầm 5.5](backend/docs/mam-v2.md) đã lên VPS.** Giai đoạn 1 của kho hiểu biết cho Mầm: mỗi đêm CRM tự tính thẻ về từng mặt hàng, khách, nhà cung cấp từ 60 ngày lịch sử (`php artisan mam:cards`), mỗi câu hỏi chỉ kèm vài thẻ khớp tên hoặc cách gọi sau khi lọc theo quyền và vựa, và Mầm nhớ cách gọi đã dò đúng (bảng `mam_cards`, `mam_aliases`). Con số trả lời vẫn tra bằng công cụ. Tắt bằng `MARKET_MAM_CARDS=false`.
- [x] **18/12/2026 · [Mầm 5.4](backend/docs/mam-v2.md) đã lên VPS.** Điều tra nguyên nhân, dự báo và bản tin định kỳ dùng chung lượt đọc số thật của bản 5.2: AI đọc các bảng CRM đã tra rồi mới viết kết luận điều tra, đọc bảng ước tính rồi mới trả lời dự báo, và viết thêm khối “Nhận định của Mầm” cho bản tin từ chính các dòng CRM đã tính (bỏ cả đoạn nếu có số ngoài bản tin, tắt bằng `MARKET_MAM_DIGEST_AI=false`). Sửa lỗi gặp khi dùng thật: hỏi “có bao nhiêu loại susu” không ra vì danh mục tìm theo chuỗi con và không có số đếm; nay nhận tên gõ liền, lấy cả nhóm hàng và trả sẵn số sản phẩm khớp. Hạn chờ một lượt đọc kết quả tăng lên 36 giây, cả câu hỏi 85 giây. AI nay được biết tên mặt hàng và vựa thật để tự hiểu cách gõ tắt, gõ liền, sai chính tả; tên chưa khớp thì AI được xem các tên gần giống rồi tự tra lại thay vì bắt người dùng gõ lại. Bộ chấm đầu-cuối thêm 6 tình huống, tổng 27; 5 tình huống mới đã đạt với AI thật, phần dò lại tên và bản tin chưa chấm. 633 bài kiểm thử qua khi bỏ nhóm thông báo đẩy.
- [ ] **Bán 2 ca mỗi ngày** (đã duyệt 15/12/2026, tài liệu `ClaudeMarket-thiet-ke-081226/KE_HOACH_2_CA_MOI_NGAY.md`). Bước 1 máy chủ (mục 2.52), bước 2 CRM (mục 2.53) và bước 3 app (mục 2.54) xong. Còn bước 4 tài liệu và bật thử một vựa. **Chưa bật 2 ca cho vựa nào khi các máy của vựa đó chưa cài app mới.**
- [ ] Khi bắt đầu dùng nhân viên đầu mối: đặt `MARKET_WHOLESALE_STAFF=true` trong `.env` của VPS rồi chạy `php artisan config:cache` (mục 2.43).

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
- **Nhắc theo lịch chỉ gửi một lần cho mỗi đối tượng:** mỗi ca nhận một lần nhắc chốt và một lần báo Admin; mỗi phiếu nhận một lần nhắc giá báo và một lần báo quá hạn. Việc chưa xử lý không bị nhắc lại hằng ngày, nhưng vẫn nằm ở Tổng quan và số đếm thanh bên cho tới khi xong. Muốn nhắc lại mỗi ngày thì đổi khóa chống trùng trong `ScheduledNotificationService`.
- **Sạp chưa chốt ca:** chỉ tính ca đã có giao dịch. Ca của hôm qua hiện ở Tổng quan từ giờ báo Admin (mặc định 09:00); ca cũ hơn hôm qua thì hiện ngay.
- **Hạn giá báo:** hết ngày thứ hai sau ngày nhận hàng. Lệnh nhắc gửi cho sạp trong ngày tới hạn, lệnh báo quá hạn gửi cho đầu mối sau khi ngày đó kết thúc. Dòng không về hàng thì không cần giá.
- **Test trang web không cần dựng giao diện:** `tests/TestCase.php` gọi `withoutVite()`, nên `php artisan test` chạy được khi chưa có `npm run build`.
- **Trang chủ CRM là `/`** (route `crm.dashboard`). Đăng nhập xong về đây, đăng xuất về `/login`.
- **Không có trang quên mật khẩu:** nhân viên quên thì chủ đầu mối đặt lại ở trang Nhân viên đầu mối. Chủ đầu mối quên thì người quản trị máy chủ chạy `php artisan market:reset-owner-password` (mục 2.19); trên web không có cách tự đặt lại.
- **Giới hạn đăng nhập đếm mọi lần thử**, cả lần đúng, theo số điện thoại đã chuẩn hóa cộng địa chỉ mạng: 5 lần một phút.
- **Câu báo sau thao tác:** controller trả `back()->with('success', '...')` hoặc `->with('error', '...')`; giao diện hiện thành thông báo ngắn.
- **Trang không có quyền:** yêu cầu mở trang (GET) nhận trang `crm/Forbidden` với mã 403; yêu cầu ghi hoặc JSON nhận 403 kèm câu báo.
- **Câu báo lỗi nhập liệu bằng tiếng Việt:** nằm ở `lang/vi/validation.php`. Ngôn ngữ đặt cứng là `vi` trong `config/app.php` vì `.env` đang ghi `APP_LOCALE=en`. Thêm ô nhập mới thì thêm tên ô vào mục `attributes` của tệp này.
- **Người không có quyền ở một mục vẫn mở được Tổng quan:** khối tương ứng để trống. Hộp thư thông báo của chính mình cũng không cần quyền riêng; quyền Thông báo chỉ chi phối thẻ "đã gửi" và việc soạn thông báo chung.
- **Người bị giới hạn sạp:** không thêm được sạp mới (sạp mới sẽ nằm ngoài phạm vi của chính họ); "gửi tất cả sạp" nghĩa là mọi sạp trong phạm vi; Nhật ký chỉ có dòng gắn với sạp của họ, không có dòng chung như danh mục hay cài đặt. Sản phẩm và nhà cung cấp là danh mục dùng chung nên họ vẫn thấy đủ.
- **Hủy phiếu đã gửi cho sạp phải có lý do;** hủy phiếu nháp thì không bắt buộc.
- **Ngừng sạp không bị chặn** dù sạp còn tồn, còn khách nợ hay ca đang dở: trang Sạp trả ba số này để hộp H15 nêu rõ trước khi bấm. Muốn chặn hẳn thì thêm điều kiện ở `StallController::setActive`.
- **Nhân viên sạp không chuyển sạp:** trang sửa chỉ đổi tên và số điện thoại.
- **Quy cách bị bỏ khỏi sản phẩm:** chưa có chứng từ dùng thì xóa, đã dùng thì chỉ ngừng. Tên sản phẩm và nhà cung cấp so trùng sau khi bỏ dấu và viết thường.
- **Chốt ca thay:** chỉ chốt đúng ca đang mở của sạp và ca đó phải tới hạn, cùng luật với app. Chốt thay chưa gửi thông báo cho sạp.
- **Đặt lại mật khẩu hoặc khóa tài khoản:** thu hồi token của app và máy nhận thông báo đẩy; phiên web bị xóa ngay nếu phiên lưu ở cơ sở dữ liệu (mặc định), kiểu lưu khác thì tài khoản bị khóa bị đăng xuất ở lần bấm kế tiếp.
- **Tài khoản chủ đầu mối** không sửa, không khóa, không đổi quyền ở trang Nhân viên đầu mối; chủ tự đổi mật khẩu ở Cài đặt.
- **Bộ mẫu là chuẩn của giao diện:** tài liệu và bộ mẫu lệch nhau thì theo bộ mẫu. Chỗ nào giao diện cố ý khác bộ mẫu thì ghi ở cuối mục 2.8.
- **Hao hụt không cộng lẫn đơn vị:** danh sách ca và báo cáo Hao hụt ghi tổng theo từng đơn vị gốc (kg, bó).
- **Xác nhận ca:** tiền phải nộp bằng tiền đã thu của ca, tức tiền bán cộng thu nợ, trừ tiền mặt trả lại khách. Sạp không nhập số nộp trên app; admin nhập số thực nhận, điền sẵn bằng số phải nộp. Tiền thiếu chỉ ghi chênh lệch và ghi chú, không lập sổ nợ cho sạp. Đã xác nhận thì không bỏ xác nhận được. Quyền xác nhận dùng chung mức thao tác của mục Ca và chốt ca.
- **Xác nhận ca không chặn sạp và không đổi số của ca:** hao hụt vẫn trừ tồn ngay lúc chốt; tồn lệch thì admin lập phiếu điều chỉnh tồn rồi ghi chú khi xác nhận. Không có "từ chối, mở lại ca".
- **Ca đã chốt trước khi có tính năng này** đều ở trạng thái chờ xác nhận.

## 5. Cách làm tiếp

Mã nguồn nằm ở kho https://github.com/phamtuyennasani/ClaudeMarket, nhánh `main`. Ở máy khác: `git clone` kho này, rồi tạo `backend/.env` từ `.env.example` (tệp `.env` không nằm trong kho).

Cài và chạy:

```bash
cd backend && composer install && npm install
```

```bash
php artisan key:generate
```

```bash
php artisan test
```

Dựng lại cơ sở dữ liệu sau khi đổi migration:

```bash
php artisan migrate:fresh --seed
```

Xem giao diện với dữ liệu mẫu: đặt `MARKET_DEMO_PASSWORD` trong `.env`, chạy `php artisan migrate:fresh --seed`, `npm run build`, `php artisan serve`, rồi đăng nhập bằng số của chủ đầu mối trong `MarketDemoSeeder`.

Danh mục mẫu có 29 sản phẩm, đều có ảnh lấy từ trang "Ảnh sản phẩm" của Figma (`database/seeders/images/products/*.jpg`, 336 × 336):

- 9 sản phẩm gốc của `MarketDemoSeeder`, có lô hàng, phiếu nhập, đơn bán.
- 20 sản phẩm thêm của `DemoMoreProductsSeeder` (Dưa leo, Bí xanh, Mướp, Đậu cô ve, Đậu bắp, Ớt, Hành tây, Tỏi, Gừng, Khoai tây, Khoai lang, Củ cải trắng, Su hào, Cải thìa, Rau muống, Cải ngọt, Bông cải xanh, Súp lơ trắng, Chanh, Ngò rí).
- `DemoMoreReceiptsSeeder` nhập hàng cho 20 sản phẩm đó: hai phiếu cho Sạp A1 ("Củ quả, gia vị về sớm" và "Củ, rau lá về sớm"), sạp nhận đủ, có giá báo và giá vốn (85% giá báo), phiếu hoàn tất. Mỗi sản phẩm có một lô nên hiện ở màn Bán hàng của app. Trong kịch bản mẫu, hai phiếu về lúc 06:30 hôm nay, vào ca đang mở.

`MarketDemoSeeder` gọi các seeder này. Máy đã có dữ liệu thì chạy riêng theo thứ tự, không xóa dữ liệu khác (chạy lại không tạo trùng sản phẩm hay phiếu; ảnh thì được thay). Phiếu nhập chạy riêng lấy giờ lúc chạy và vào ca đang mở của Sạp A1:

```bash
php artisan db:seed --class=DemoMoreProductsSeeder
php artisan db:seed --class=DemoProductImagesSeeder
php artisan db:seed --class=DemoMoreReceiptsSeeder
```

Mở phiên Claude Code mới trong thư mục `ClaudeMarket` rồi gõ: "đọc TIEN_DO_CRM.md và làm tiếp từ mục 3.6".

## 6. Lưu ý

- Hai tệp `PLAN_CRM_FLUTTER.md` và `PLAN_CRM_FLUTTER_V2.md` không còn ở thư mục gốc `ClaudeMarket`. Bản V2 đang nằm trong `ClaudeMarket-thiet-ke-081226/`. Tôi không xóa hay di chuyển hai tệp này.
- Mật khẩu tài khoản mẫu lấy từ biến `MARKET_DEMO_PASSWORD` trong `.env`, để trống thì seeder tạo mật khẩu ngẫu nhiên và in ra một lần. Mã nguồn không ghi sẵn mật khẩu.
- `backend/.env` trên máy đang làm để trống `APP_KEY`. Test cần `APP_KEY`: chạy `php artisan key:generate` một lần. Trong các phiên vừa rồi tôi không sửa `APP_KEY` trong `.env` mà đặt khóa tạm qua biến môi trường mỗi lần chạy test; dòng duy nhất đã sửa trong `.env` là `APP_NAME` (mục 2.35). `node_modules` đã cài bằng `npm ci`.
- Ba thư mục `resources/js/routes`, `resources/js/actions`, `resources/js/wayfinder` do Wayfinder sinh ra và không nằm trong kho. `npm run build` và `npm run dev` tự sinh lại; muốn sinh riêng thì chạy `php artisan wayfinder:generate --with-form`. Thêm route mới mà `npm run types:check` báo thiếu thì chạy lệnh này trước.
- Giao diện đã soát trên trình duyệt bằng cơ sở dữ liệu SQLite tạm và dữ liệu mẫu của `MarketDemoSeeder` (2 sạp). Bộ mẫu vẽ 4 sạp với số liệu khác, nên phần so là bố cục, màu, chữ và cách hiện số, không so từng con số. Cơ sở dữ liệu tạm và công cụ chụp ảnh đã xóa sau khi soát; **chưa chạy trên MySQL**.
- Liên kết bản thiết kế trên claude.ai không mở được từ phiên làm việc (bị từ chối truy cập). Nếu bản trên đó có thay đổi sau lần xuất ra `crm-design/Mau-giao-dien-CRM-cho-dau-moi.html` thì cần xuất lại rồi so lại.
