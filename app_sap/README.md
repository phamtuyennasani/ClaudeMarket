# App sạp (Flutter, điện thoại và tablet)

Giao diện dựng theo file Figma **ClaudeMarket - App sạp (tablet và điện thoại)**
(`ny7GEVAPKqYW8XSg3t5cGS`): trang "Điện thoại (390 × 844)" có 45 khung, trang "Tablet (1180 × 820)" có 43 khung,
trang "Biểu tượng" có 35 biểu tượng (đã tải về `assets/icons/`).

App lấy dữ liệu từ API `/api/v1` của `backend/` (tài liệu: `backend/docs/api-app-sap.md`).

## Chạy backend

App cần backend Laravel chạy trên máy phát triển, mặc định ở cổng 8000:

```bash
cd backend
php artisan migrate:fresh --seed   # chỉ lần đầu: tạo Sạp A1 và dữ liệu mẫu (xóa sạch dữ liệu cũ)
php artisan db:seed --class=DemoMoreProductsSeeder    # thêm 20 sản phẩm mẫu khi đã có dữ liệu
php artisan db:seed --class=DemoProductImagesSeeder   # gắn ảnh mẫu cho sản phẩm khi đã có dữ liệu
php artisan db:seed --class=DemoMoreReceiptsSeeder    # nhập hàng cho 20 sản phẩm đó vào Sạp A1 (để bán được trên app)
php artisan serve
```

Đăng nhập app bằng tài khoản nhân viên mẫu: số `0935 555 447`, mật khẩu là giá trị `MARKET_DEMO_PASSWORD`
trong `backend/.env` (để trống thì seeder tạo mật khẩu ngẫu nhiên và in ra một lần).
Tích "Ghi nhớ đăng nhập" thì token lưu trong kho bảo mật của máy, lần sau mở app vào thẳng Bán hàng
(đã bật vân tay hoặc khuôn mặt thì hỏi vân tay trước, xem "Vân tay và khuôn mặt").

Địa chỉ API mặc định (`lib/api/api_config.dart`): máy ảo iOS, macOS và web gọi `http://127.0.0.1:8000/api/v1`,
máy ảo Android gọi `http://10.0.2.2:8000/api/v1`. Máy thật hoặc backend khác thì truyền địa chỉ khi chạy:

```bash
flutter run --dart-define=API_BASE_URL=http://192.168.1.10:8000/api/v1
```

Máy thật cần backend nghe trên mạng LAN (`php artisan serve --host=0.0.0.0`). iOS và Android chỉ cho gọi `http://`
tới mạng nội bộ ở bản phát triển (`NSAllowsLocalNetworking`, `usesCleartextTraffic` của bản debug); bản phát hành phải dùng `https://`.

Bản phát hành (`--release`) kiểm địa chỉ này lúc mở app (`apiConfigError`): thiếu `API_BASE_URL` hoặc không phải
`https://` thì app dừng ở màn "App chưa dùng được", không gửi mật khẩu hay token đi đâu. Cần thử bản phát hành với
backend trong mạng nội bộ thì thêm `--dart-define=ALLOW_HTTP_API=true`; không dùng cờ này cho bản giao cho sạp.

### Ký bản Android

Bản phát hành Android phải ký bằng khóa riêng. Chưa có `android/key.properties` thì `flutter build apk --release`
và `flutter build appbundle` dừng ngay với câu báo thiếu khóa, không âm thầm ký bằng khóa debug (khóa debug ai
cũng có, ký bằng nó thì người khác đóng được bản giả đè lên app thật).

Tạo khóa một lần, cất tệp `.jks` và mật khẩu ở nơi an toàn (mất khóa là không cập nhật được app đã cài):

```bash
keytool -genkey -v -keystore android/app-sap-release.jks -keyalg RSA -keysize 2048 -validity 10000 -alias app-sap
```

Rồi tạo `android/key.properties` (đã nằm trong `.gitignore`, cùng với `*.jks`):

```properties
storeFile=app-sap-release.jks
storePassword=...
keyAlias=app-sap
keyPassword=...
```

`storeFile` tính từ thư mục `android/`. Chỉ chạy thử `flutter run --release` trên máy phát triển khi chưa có
khóa thì đặt biến môi trường `APP_SAP_ALLOW_DEBUG_SIGNING=1`.

App tắt sao lưu của Android (`allowBackup="false"`, `res/xml/data_extraction_rules.xml`): bản chụp công nợ khách,
hàng chờ gửi và token không theo bản sao lưu đám mây hay chuyển máy.

## Chạy thử

```bash
cd app_sap
flutter pub get
flutter run -d chrome        # hoặc máy ảo điện thoại / tablet
```

### Trên máy ảo iOS (Simulator)

```bash
open -a Simulator                       # mở Simulator; chọn máy ở menu File > Open Simulator
cd app_sap
flutter devices                         # xem tên máy ảo đang bật
flutter run -d "iPhone 15 Pro"          # bố cục điện thoại
flutter run -d "iPad Pro (11-inch) (4th generation)"   # bố cục tablet, xoay ngang bằng Cmd + →
```

iPad để dọc (834 điểm) vẫn hiện bố cục điện thoại; xoay ngang (1194 điểm) mới ra bố cục tablet như Figma.
Lúc `flutter run` đang chạy: gõ `r` để nạp lại nhanh sau khi sửa mã, `R` để khởi động lại app, `q` để thoát.

Chỉ dựng rồi cài thủ công (không cần giữ `flutter run`):

```bash
flutter build ios --simulator --debug
xcrun simctl install booted build/ios/iphonesimulator/Runner.app
xcrun simctl launch booted vn.claudemarket.appSap
```

### Trên máy ảo Android

```bash
flutter emulators                       # máy này có sẵn Pixel_8
flutter emulators --launch Pixel_8
flutter run -d emulator-5554            # tên máy lấy từ `flutter devices`
```

Muốn mở thẳng một màn để soát, vào `/mau` (cần đăng nhập trước) bằng cách tạm đổi `initialLocation`
trong `lib/app/router.dart`. Số của đơn, phiếu, lô, khách trong các đường dẫn ở `/mau` theo dữ liệu mẫu của seeder.

### Bố cục

Từ 900 điểm chiều ngang trở lên app dùng bố cục tablet (`lib/core/layout.dart`). Figma vẽ tablet ở khổ 1180 × 820;
ở tablet hẹp hơn (1024 × 768) lưới sản phẩm tự xuống 2 cột, bảng Đơn hàng ẩn cột "Khách đưa"
và nút lọc của Báo cáo bỏ chữ "tất cả".

Bản web dùng để soát giao diện nên chạy bản release (`flutter build web --release`, rồi phục vụ thư mục `build/web`);
bản debug trên `web-server` hiện đang trắng màn vì lỗi của công cụ gỡ lỗi Flutter web.

## Kiểm thử

```bash
flutter test
```

Bài thử không gọi backend: `test/support/fake_api.dart` trả các tệp JSON trong `test/fixtures/`, chụp từ backend
vừa seed (lệnh `GET /receipts?tab=todo` đọc `test/fixtures/GET/receipts@tab=todo.json`). Khi API đổi trường,
chụp lại tệp mẫu tương ứng.

- `test/screens_smoke_test.dart` mở mọi đường dẫn (danh sách theo nhóm ở `test/smoke_paths/`) ở khổ điện thoại
  390 × 844, tablet 1180 × 820 và tablet hẹp 1024 × 768, bắt lỗi tràn bố cục và lỗi khi dựng; thêm các ca kiểm tra
  hộp tự mở từ đường dẫn không kéo người dùng quay lại khi họ chuyển trang.
- `test/features/<nhóm>_test.dart` thử luồng chính của từng nhóm: dữ liệu API hiện lên màn, lệnh ghi gửi đúng nội dung,
  lỗi nghiệp vụ hiện đúng câu.

Máy thử không có phông Inter nên bài thử nạp Arial (macOS) thay thế.

Xem các trạng thái phụ của một màn bằng tham số `demo` trên đường dẫn, ví dụ `/ban-hang?demo=loading`,
`/ban-hang?demo=empty`, `/don?demo=empty`. Danh sách đủ ở màn `/mau`.

## Cấu trúc

| Thư mục | Nội dung |
|---|---|
| `lib/api/` | `api_client.dart` (gọi API, lỗi `ApiException`, `Idempotency-Key`), `api_paths.dart` (mọi đường dẫn API, `ApiPaths`), `json.dart` (đọc JSON), `api_config.dart` (địa chỉ gốc), `token_store.dart` (lưu token) |
| `lib/core/` | `theme.dart` (màu, chữ Inter, bo góc), `format.dart` (tiền `1.515.000đ`, ngày giờ, bỏ dấu), `layout.dart` (điểm chuyển tablet, `Adaptive`, `DemoState`), `riverpod.dart` và `paged.dart` (xem "Quản lý state") |
| `lib/widgets/` | Thành phần dùng chung: `AppPage` (khung màn, thanh điều hướng dưới / thanh bên), nút, ô nhập, thẻ, nhãn trạng thái, hộp ghi chú, bảng, hộp thoại, `load_more.dart` (tự tải thêm khi cuộn) |
| `lib/data/` | Phiên đăng nhập (`session.dart`: tài khoản, sạp, ca đang mở, số trên thanh điều hướng), đơn đang tạo (`order_draft.dart`), khoảng thời gian và khách để lọc (`period.dart`) |
| `lib/app/` | `router.dart` gộp đường dẫn của mọi nhóm màn, `gallery_screen.dart` là màn `/mau` (danh mục khung Figma) |
| `lib/features/<nhóm>/` | Màn của từng nhóm, `<nhóm>_api.dart` (mô hình và lệnh gọi API của nhóm), `routes.dart` |
| `assets/app_icon/`, `tool/app_icon.py` | Ảnh nguồn của icon app và script tạo icon cho iOS, Android (xem "Icon và tên app") |

## Quy ước khi dựng một màn

- Mỗi màn bọc trong `AppPage(tab: NavTab.x, title:, subtitle:, body:)`. `AppPage` tự vẽ đầu trang,
  thanh điều hướng dưới (điện thoại) hoặc thanh bên 92 điểm (tablet).
- Màn con trên điện thoại truyền `onBack` để có nút quay lại và ẩn thanh điều hướng dưới;
  nút hành động dưới cùng dùng `PhoneActionBar`.
- Bố cục khác nhau giữa điện thoại và tablet dùng `Adaptive(phone: ..., tablet: ...)` hoặc `isTablet(context)`.
- Máy tính bảng (cạnh ngắn từ 600 điểm) chỉ chạy ngang, để luôn đủ 900 điểm cho bố cục tablet: khóa trong
  `lockOrientationForDevice()` (`lib/core/layout.dart`), `ios/Runner/Info.plist` (`~ipad`) và
  `android/app/src/main/AndroidManifest.xml`. Điện thoại chỉ dựng dọc (cùng hàm, và
  `UISupportedInterfaceOrientations` trong `Info.plist`).
- Trên tablet, chi tiết mở bằng `showSideSheet` (ngăn phải 520) và hộp nhập bằng `showAppModal` (hộp giữa 660);
  trên điện thoại `showAppModal` là ngăn trượt từ dưới.
- Không viết mã màu hay cỡ chữ rời: dùng `AppColors`, `AppText.s(cỡ, w:, c:, lh:)`, `AppRadius`. Không dùng
  `Colors.white` cho nền: nền thẻ, ô nhập, hộp là `AppColors.surface` (đổi theo giao diện tối); trắng chỉ để
  cho chữ, biểu tượng trên nền xanh hoặc đỏ đặc. Màu mới thì thêm vào cả hai bảng `AppPalette.light` và
  `AppPalette.dark` (xem "Giao diện tối").
- Biểu tượng: `AppIcon(AppIcons.tên)`. Khung "Biểu tượng/<tên>" trong Figma ứng với `AppIcons.<tên>`
  (`check-box` → `checkBox`, `wifi-off` → `wifiOff`).
- Thanh trạng thái (13:42, sóng, pin) và vạch home ở đáy khung điện thoại là của máy, không dựng.
- Dữ liệu lấy qua `<nhóm>_api.dart` bằng `ApiClient.instance`; hàm API chỉ gọi máy chủ và đọc kết quả, không
  đụng tới state. State nằm trong provider của Riverpod (xem "Quản lý state"). Đang tải dùng khung xương của
  màn, lỗi dùng `LoadErrorView` (tự đổi sang "Mất kết nối" khi mất mạng), lỗi khi ghi dùng `showApiError` hoặc
  hiện dưới ô nhập.
- Không viết chuỗi đường dẫn API tại nơi gọi: dùng `ApiPaths` (`lib/api/api_paths.dart`, đi kèm khi import
  `api_client.dart`), ví dụ `_api.get(ApiPaths.sale(id))`. Lệnh mới thì thêm hằng hoặc hàm vào tệp đó trước.
  Bài thử vẫn viết đường dẫn dạng chuỗi (`'GET /sales'`) để bắt được khi `ApiPaths` gõ sai.
- Lệnh ghi (lưu đơn, thu nợ, nhận hàng, chốt ca...) tạo `ApiClient.newIdempotencyKey()` một lần khi bấm và giữ
  tới khi thành công, để mất mạng bấm lại không ghi hai lần.
- Tham số `?demo=` chỉ ép giao diện để soát khung Figma, không đổi dữ liệu.

## Quản lý state

Dùng Riverpod 3 (`flutter_riverpod`). Cả app có một kho provider (`ProviderContainer` tạo trong `lib/main.dart`,
mỗi bài thử một kho mới trong `test/support/fake_api.dart`).

- Phiên đăng nhập: `sessionProvider` (`lib/data/session.dart`). Màn đọc `ref.watch(sessionProvider.select((s) => s.shiftDate))`,
  ra lệnh qua `ref.read(sessionProvider.notifier)` (`signIn`, `signOut`, `refreshMe`, `setBadges`...).
- Dữ liệu dùng chung giữa nhiều màn (đơn đang tạo, kho đơn, danh mục bán, bản kiểm hàng dở, các khoảng thời gian)
  là provider sống suốt phiên. `build()` của chúng gọi `ref.watch(accountProvider)` trước tiên: đăng xuất hẳn,
  phiên hết hạn, hoặc người khác (sạp khác) đăng nhập thì tự làm lại từ đầu, người sau không thấy dữ liệu của
  người trước. "Khóa app" rồi mở bằng vân tay thì giữ nguyên. Bài thử ở `test/features/account_change_test.dart`.
- Dữ liệu của riêng một màn hay một hộp (sổ nợ một khách, bản nháp trả hàng, hộp chọn lô...) là provider
  `autoDispose`, thường kèm `.family` theo id: đóng màn là bỏ.
- Sau một lệnh ghi, nhóm màn liên quan tải lại qua một provider `Revision` (`customersRevisionProvider`,
  `receiptsRevisionProvider`, `stockRevisionProvider`): lệnh ghi gọi `.bump()`, provider giữ danh sách nghe
  `ref.listen(...Revision..., (_, _) => load())`.
- Hàm trong `<nhóm>_api.dart` chỉ gọi máy chủ và đọc kết quả. Ô nhập (`TextEditingController`), tab đang chọn,
  giá trị tạm trong một hộp vẫn để ở widget.
- Riverpod không tự gọi lại khi tải lỗi (`noRetry` trong `lib/core/riverpod.dart`): màn hiện "Thử lại".

### Danh sách dài: tự tải thêm khi cuộn

Danh sách máy chủ trả theo trang (đơn hàng, khách sỉ, sổ nợ, phiếu nhập, thông báo, các ca trước, chọn khách)
tải trang đầu khi mở, cuộn còn cách cuối khoảng 400 điểm thì tự tải trang sau, không có nút "Xem thêm".

- Dữ liệu: lớp mô hình cài `PagedData` (`page`, `hasMore`, `append`), provider là
  `Notifier<Paged<T>> with PagedLoader<T>` (`lib/core/paged.dart`), chỉ cần viết `fetchPage(page)`.
- Giao diện: bọc khung cuộn dọc trong `LoadMoreOnScroll.paged(...)` và đặt `LoadMoreFooter.paged(...)` cuối danh sách
  (`lib/widgets/load_more.dart`). Trang đầu chưa kín màn thì tải tiếp cho kín.
- Tải trang sau lỗi: cuối danh sách hiện câu lỗi và nút "Thử lại", không tự gọi lại tới khi người dùng bấm.
- Tồn kho, bảng đếm chốt ca, danh mục bán và các bảng báo cáo vẫn tải một lần: đó là số liệu đang dùng của sạp,
  cần đủ để cộng tổng, lọc tại chỗ hoặc gửi chốt ca.

## Icon và tên app

Tên hiện dưới icon là **Nông Sản Số**: `CFBundleDisplayName` trong `ios/Runner/Info.plist`,
`android:label` trong `android/app/src/main/AndroidManifest.xml`, `title` trong `lib/main.dart`
và `web/manifest.json`. Mã gói (`app_sap`) giữ nguyên.

Icon là logo lá trắng trên nền xanh của app. Ảnh nguồn ở `assets/app_icon/`:
`icon.png` (1024 × 1024, tràn viền, dùng cho iOS và icon Android cũ) và `foreground.png`
(chỉ có lá trên nền trong, cho icon thích ứng Android). Đổi icon thì thay hai ảnh này rồi chạy:

```bash
python3 tool/app_icon.py
```

Script cần Pillow (`pip install Pillow`), ghi vào `ios/Runner/Assets.xcassets/AppIcon.appiconset/`
và `android/app/src/main/res/`. Máy ảo iOS hay giữ icon cũ: xóa app trên máy ảo rồi cài lại.

## Đường dẫn

| Nhóm | Đường dẫn |
|---|---|
| Đăng nhập | `/dang-nhap` |
| Bán hàng | `/ban-hang`, `/ban-hang/don-dang-tao` (chỉ điện thoại), `/ban-hang/chon-khach`, `/ban-hang/thanh-toan`, `/ban-hang/da-luu` |
| Đơn và trả hàng | `/don`, `/don/loc` (mở sẵn hộp chọn thời gian hoặc ngăn "Lọc đơn"), `/don/:id`, `/don/:id/sua`, `/don/:id/tra-hang` |
| Nhận hàng và giá báo | `/nhan-hang`, `/nhan-hang/:id`, `/nhan-hang/:id/xac-nhan`, `/nhan-hang/:id/gia-bao` |
| Tồn kho | `/ton-kho`, `/ton-kho/:lotId` |
| Khách sỉ và công nợ | `/khach`, `/khach/them`, `/khach/:id`, `/khach/:id/thu-no`, `/khach/:id/dao-thu-no?thu=<id lần thu>` |
| Ca và chốt ca | `/ca`, `/ca/chot`, `/ca/chot/xac-nhan` |
| Thêm, báo cáo, thông báo, tài khoản | `/them`, `/bao-cao`, `/bao-cao/loc` (mở sẵn hộp "Lọc báo cáo"), `/thong-bao`, `/thong-bao?id=<id thông báo>`, `/tai-khoan` |

`:id` là id của đơn, phiếu, lô, khách trong API.

Bộ lọc đọc được từ đường dẫn (để mở thẳng một khung khi soát giao diện):

- Đơn hàng: `ky=7d|30d`, hoặc `ca=<id ca>&ngay=<yyyy-mm-dd>`, hoặc `tu=<yyyy-mm-dd>&den=<yyyy-mm-dd>`;
  `khach=le|si|<id khách sỉ>`; `tt=paid|partial|debt`; `ht=cash|transfer` (hình thức trả); `q=<mã đơn>`.
  Ví dụ `/don?ky=7d&khach=1`.
- Báo cáo: `xem=san-pham|khach` (thẻ), `ky=shift|30d` (mặc định 7 ngày), `sp=<id sản phẩm>` (lặp được),
  `khach=le|si|<id khách sỉ>`. Ví dụ `/bao-cao?sp=1&khach=si`.

## Chỗ khác Figma

Số liệu trên màn là số thật từ API nên khác số ví dụ trong Figma. Ngoài ra:

- Thanh toán của khách sỉ có ba thẻ "Ghi nợ | Tiền mặt | Chuyển khoản", mở màn ở Ghi nợ (ghi nợ nguyên đơn, không
  có ô tiền). Khách lẻ hai thẻ, mở ở Tiền mặt. Ô "Tiền khách đưa" mặc định bằng tổng đơn (Figma điền 1.000.000 làm
  ví dụ). Sửa đơn (B03) của khách sỉ cũng có ba thẻ này và ô "Khách đã trả cho đơn này", thay ô "Tiền khách đưa
  thêm" của Figma, để sửa khi lúc bán bấm nhầm. Đơn mở lại từ "Cần xem lại" thì theo thẻ và số tiền của lần bán trước.
- Khách trả hàng (B04) có thêm ô "Ghi chú trả hàng" không bắt buộc (`note`), hiện lại ở chi tiết đơn, màn Chờ gửi và
  CRM.
- Thanh toán (A05) có thêm ô "Ghi chú đơn hàng", hộp Thu nợ (E03) có thêm ô "Ghi chú thu nợ", đều không bắt buộc.
  Ghi chú đơn nằm ở đơn đang tạo (`OrderDraft.note`): quay lại thêm hàng thì vẫn còn, bỏ hết dòng thì bỏ theo; hiện
  lại ở chi tiết đơn. Ghi chú thu nợ hiện ở sổ nợ, sửa được trong ca. Cả hai gửi bù được lúc mất mạng.
- Nhận hàng (C02) có thêm ô "Ghi chú phiếu nhập" dưới các dòng hàng, không bắt buộc: ghi chú của vựa cho cả phiếu
  (`ReceiptCheck.note`), khác ô Ghi chú nằm sẵn ở từng dòng (`LineNoteField`, `LineCheck.note`; dòng đủ cũng ghi
  được). Hiện ở hộp xác nhận (C03), màn Chờ gửi và khi xem lại phiếu (`Receipt.receiveNote`); gửi bù được lúc mất
  mạng, nhận xong thì không sửa.
- Nhận hàng (C02): số thực nhận lớn hơn phiếu thì dòng tô cam, ghi "Dư 5 bịch so với phiếu, chờ thương lái lập phiếu
  riêng" (`LineCheck.isOver`, `surplus`). App gửi đúng số đã đếm; kho chỉ tăng theo số trên phiếu. Xem lại phiếu thì dòng có nhãn "Dư ..." và câu phần dư đang ở đâu (`ReceiptLine.overState`). Phiếu thương lái
  lập cho phần dư về thẳng thẻ Cần làm ở dạng cần về giá cho lái.
- Thẻ kiểm hàng trên điện thoại (C02) khác Figma cho gọn: số trên phiếu đổi ra đơn vị gốc nằm dưới tên
  (`ReceiptLine.inBaseUnit`), nhãn và đơn vị nằm trong ô nhập (`CompactNumberField` có `label`, `suffix`), nút Đủ gắn
  liền ô Thực nhận (`FullSegment`), nút ảnh vuông ở góc thẻ (`MediaSquareButton`).
- Ba bảng nhận hàng trên tablet (C02 kiểm, C02 xem lại, C04) khác Figma cho đều: `FlexTable` với `gap: 16`, `edge: 16`,
  cột nào cũng canh trái, ô nhập không đặt bề rộng cố định mà lấp hết cột. Số lượng, giá dùng `TwoLineCell`.
- Mọi chỗ có tên sản phẩm có thêm dòng nhà cung cấp ngay bên dưới (`lib/widgets/supplier_text.dart`), Figma chưa vẽ.
  Một lô, một dòng đơn hay một dòng phiếu đọc `supplier_name`; sản phẩm gộp nhiều lô đọc `supplier_names`, ghi cách
  nhau bằng dấu phẩy, tối đa hai dòng. Không có nhà cung cấp thì không chiếm chỗ. Chữ viết liền dùng `productLabel`:
  "Cà tím (Vườn rau Đà Lạt)". Thẻ sản phẩm trên tablet cao 128 thay vì 98. Làm màn mới có sản phẩm thì thêm dòng này.
- Sổ nợ có thêm hai loại dòng thương lái ghi trên CRM: "Điều chỉnh nợ" (`LedgerKind.adjustment`) kèm lý do, và lần thu
  có `DebtCollection.byWholesaler` ghi "(thương lái) thu ...". Hai loại này chỉ xem, không có nút Sửa, Đảo.
- Đăng nhập (A01): nút vân tay hoặc khuôn mặt và dòng "hoặc" chỉ hiện khi máy giữ phiên khóa của đúng số
  trong ô (xem "Vân tay và khuôn mặt"). Hộp "Xác nhận để đăng nhập" trong Figma được thay bằng hộp Face ID
  hoặc vân tay của máy; các khung `?demo=bio...` ở `/mau` vẫn dùng hộp giả lập theo Figma.
- Đăng xuất khi đã bật vân tay hỏi thêm "Khóa app" hay "Đăng xuất hẳn" (Figma chỉ có hộp đăng xuất).
- Hộp chọn lô: bấm vào ô số lượng để gõ số lẻ (bán 2,5 kg); quy cách khác có thêm ô hệ số thực tế
  (một bịch thực tế bao nhiêu kg).
- Sửa đơn (B03) có thêm nút "Thêm dòng"; chi tiết đơn (B02) có thêm khối các lần trả hàng.
- Sửa đơn (B03) hỏi máy chủ tính thử sau mỗi lần đổi (`POST /sales/{id}/quote`, chờ 300 ms sau lần gõ cuối):
  khối tổng lấy số cấn nợ, tiền trả lại và "Nợ của khách sau khi sửa" của máy chủ; lỗi nghiệp vụ (hết hàng,
  đưa thêm quá số, nợ bị âm) hiện ngay dưới ô, chưa cần bấm lưu. Mất mạng thì khối tổng tính trên máy như cũ.
- Sửa thông tin khách (E05) có thêm nút "Ngừng khách này" (hỏi lại trước khi gửi; khách còn nợ thì nút tắt
  kèm câu giải thích) và "Mở lại khách này" với khách đã ngừng. Tab "Tất cả" của màn Khách sỉ hiện cả khách
  đã ngừng ở cuối, ghi "Đã ngừng", để còn tìm và mở lại; màn Chọn khách lúc bán không có khách đã ngừng.
- Sổ nợ có nút sửa thông tin khách.
- Bảng đếm chốt ca dùng đơn vị gốc của từng lô (kg hoặc bó), đánh dấu "Đếm lại" khi sổ đổi trong lúc đếm.
- Đầu màn đếm chốt ca (F02) có thêm các số tiền: Tổng doanh thu (số nộp về đầu mối), Tiền đơn mới (khách trả
  cho đơn trong ca), Tiền thu nợ (khách trả nợ cũ), rồi cùng tổng đó tách thành Thu tiền mặt và Thu chuyển
  khoản. Tablet là năm ô một hàng, điện thoại là một khối nhiều dòng. Hộp xác nhận chốt ca (F03) ghi cùng các
  số đó, bỏ dòng "Doanh thu" gồm ghi nợ và dòng "Tiền nộp về đầu mối". "Tổng doanh thu" ở đây khác "Doanh thu"
  ở màn Ca và Đơn hàng, vốn tính cả phần khách ghi nợ.
- Cuối màn đếm chốt ca (F02) có ô "Ghi chú chốt ca", không bắt buộc, gửi về đầu mối cùng lệnh chốt (`note`). Có ghi
  thì hộp xác nhận (F03) nhắc lại, "Lưu nháp" lưu cả ghi chú, và bảng "Các ca trước" hiện `close_note` của ca.
- Màn Thanh toán (A05, H03) và hộp Thu nợ (E03) có thêm thanh "Hình thức trả: Tiền mặt | Chuyển khoản"
  (khách sỉ ở Thanh toán có thêm Ghi nợ); phụ đề bỏ chữ "chỉ nhận tiền mặt" của Figma. Chọn chuyển khoản thì ô tiền đổi tên thành
  "Tiền khách chuyển", bỏ các chip làm tròn, và không cho chuyển dư quá tiền đơn cộng nợ cũ vì chuyển khoản
  không có tiền thối. Tiền trả lại khách khi trả hàng hoặc sửa giảm đơn vẫn tính là tiền mặt.
- Tài khoản có danh sách máy khác đang đăng nhập và hộp đổi mật khẩu.
- Đơn hàng có bộ lọc "Hình thức" (tiền mặt, chuyển khoản) và cột "Khách trả" ghi hình thức như Figma. Đơn lưu
  trước khi màn Thanh toán có chọn hình thức đều là tiền mặt. Đơn ghi nợ hết
  (khách không đưa tiền) không thuộc hình thức nào: cột "Khách trả" là "–", chi tiết không có dòng "Hình thức trả".
- Ô ngày "Từ ngày / Đến ngày" (B05, nút "Chọn ngày" ở hộp lọc đơn và báo cáo) trông như ô nhập "dd/mm/yyyy"
  trong Figma nhưng không gõ tay: bấm ô nào cũng mở lịch của gói `calendar_date_picker2` (bản 3.x, vì bản 4
  đòi Flutter 3.47) để chọn ngày đầu rồi ngày cuối trên cùng một lịch. Lịch không cho chọn ngày sau hôm nay;
  khoảng dài hơn một năm thì ô báo lỗi.
- Khung chờ của bảng đơn (H02) giữ bề rộng cột như bảng thật (Figma vẽ hơi khác) để cột không nhảy khi tải xong.
- Đơn của ca đã chốt (B07) không sửa được nhưng vẫn có nút Khách trả hàng khi hàng chưa trả hết (`can_return`),
  khác Figma (chỉ xem): khách hay trả hàng sau một, hai ngày. Hàng về đúng lô cũ, tiền trả lại và phần trừ nợ
  tính vào ca đang mở nên số của ca đã chốt không đổi.
- Báo cáo: ô chọn Khách (Figma chưa vẽ riêng) làm giống ô chọn sản phẩm: ô tìm, chọn nhiều bằng ô tích,
  gồm Khách lẻ, Tất cả khách sỉ và từng khách sỉ. Chọn "Tất cả khách sỉ" thì bỏ các khách sỉ lẻ đã chọn.
- Báo cáo, thẻ Theo khách khi đang lọc sản phẩm: số đơn và doanh thu chỉ tính sản phẩm đã chọn, còn trả lúc mua,
  ghi nợ mới và thu nợ là số của cả đơn (API không chia tiền theo sản phẩm); dưới bảng có câu ghi rõ.
- Báo cáo trên điện thoại: hộp lọc chỉ hiện hai ca gần nhất như Figma (tablet hiện ba).
- Ảnh sản phẩm: mọi dòng có ảnh trong Figma đều hiện ảnh thật đầu mối tải lên ở CRM (`ProductThumb`,
  `ThumbRow` trong `lib/widgets/product_photo.dart`); sản phẩm chưa có ảnh (hoặc ảnh tải lỗi) hiện ô màu có
  chữ cái đầu của tên như ghi chú ở ngăn Thêm sản phẩm (N03) của CRM. Màu chọn theo tên, cùng cách với CRM
  (`ProductThumb.vue`), nên một sản phẩm cùng màu ở hai nơi. Hộp chọn lô ghi tồn của mọi lô ("Còn 22 thùng ở 2 lô, tổng 440 kg"); khi các lô khác quy cách
  hoặc bán theo ký thì ghi theo đơn vị gốc ("Còn 306 kg ở 2 lô"), có một lô thì bỏ dòng "Bán lô cũ trước".
  Bảng "Theo sản phẩm" của báo cáo trên tablet chưa có ảnh vì Figma chưa vẽ (điện thoại có).

## Giao diện tối

Màn Tài khoản có mục "Giao diện": Sáng, Tối hoặc Tự động (theo chế độ sáng, tối của máy). Lựa chọn lưu trong
kho của máy (`TokenStore.writeAppearance`), đăng xuất không mất; mở app đọc trước khi vẽ màn đầu tiên nên không
nháy sai màu.

- Hai bảng màu `AppPalette.light` (màu Figma) và `AppPalette.dark` (cùng bộ với giao diện tối của CRM) ở
  `lib/core/theme.dart`. `AppColors.x` là getter đọc bảng đang dùng, nên không đặt trong biểu thức `const`, và
  tham số mặc định là màu thì nhận `Color?` rồi lấy màu mặc định trong getter (xem `AppCard`, `IconTile`).
- `AppSap` (`lib/main.dart`) theo dõi `appearanceProvider` và chế độ của máy; bảng màu đổi thì gọi
  `rebuildAllElements` cho cả cây widget vẽ lại, state giữ nguyên (chữ đang gõ, vị trí cuộn, ngăn đang mở).
- Màn khởi động gốc (trước khi Flutter vẽ khung đầu) theo chế độ của máy, không theo lựa chọn trong app: iOS dùng
  màu `LaunchBackground` (`ios/Runner/Assets.xcassets`, sáng `#F3F6F4`, tối `#0E1412`) trong `LaunchScreen.storyboard`;
  Android dùng `?android:colorBackground` của theme sáng hoặc tối (`values`, `values-night`). Máy ảo iOS giữ ảnh
  khởi động cũ: sau khi sửa, xóa thư mục `Library/SplashBoard` trong thư mục dữ liệu của app
  (`xcrun simctl get_app_container booted vn.claudemarket.appSap data`) hoặc gỡ app rồi cài lại.
- Giữ nguyên ở cả hai giao diện: thẻ ảnh chợ ở màn Đăng nhập, dải báo mất mạng đỏ đậm, núm công tắc trắng,
  vòng trắng đếm số dòng trên thanh "Xem đơn".
- Bài thử: `test/features/appearance_test.dart`. `FakeApi.install` trả bảng màu về bản sáng trước mỗi bài.

## Vân tay và khuôn mặt

Dùng gói `local_auth` (Face ID, Touch ID; cảm biến vân tay hoặc khuôn mặt trên Android), chỉ nhận sinh
trắc học, không nhận mã khóa máy. Vân tay không thay mật khẩu trên máy chủ: nó mở khóa token đã lưu trong
kho bảo mật của máy (`lib/data/session.dart`, `lib/data/biometrics.dart`).

- Bật: hộp mời sau lần đăng nhập bằng mật khẩu đầu tiên (chỉ khi máy có vân tay hoặc khuôn mặt đã cài),
  hoặc công tắc ở Tài khoản. Máy hỏi vân tay một lần cho chắc; lúc đăng nhập không tích "Ghi nhớ đăng nhập"
  thì app gọi `PUT /auth/remember` để phiên không hết hạn sau 16 giờ. Phiên ghi nhớ vẫn có hạn: bỏ app 30 ngày
  không dùng thì máy chủ hủy, phải nhập mật khẩu lại (`MARKET_REMEMBER_DAYS` ở backend).
- Mở app khi đã bật: không vào thẳng, dừng ở màn Đăng nhập và tự hỏi vân tay một lần. Khớp thì dùng lại
  phiên cũ; máy chủ không còn nhận phiên (bị đăng xuất từ máy khác) thì báo nhập mật khẩu.
- Trong lúc khóa, token không nằm trong bộ nhớ app: app chỉ hỏi kho bảo mật "có token không" (`hasToken`) và
  lấy token ra sau khi máy xác nhận đúng vân tay. Đây vẫn là khóa ở tầng app; token chưa được gắn với vân tay
  ở tầng Keystore/Keychain, nên máy đã root hoặc jailbreak vẫn đọc được kho.
- Đăng xuất: "Khóa app" giữ phiên, lần sau mở bằng vân tay; "Đăng xuất hẳn" hủy phiên trên máy chủ.
  Cài đặt vân tay vẫn giữ cho số đó: lần đăng nhập bằng mật khẩu sau lại lưu phiên để mở bằng vân tay.
  Tài khoản khác đăng nhập trên máy thì vân tay của tài khoản trước tắt.
- Tắt ở Tài khoản, hoặc đổi mật khẩu: bỏ token khỏi kho (nếu không ghi nhớ) và phiên lại hết hạn sau 16 giờ.
- Cài đặt máy: `NSFaceIDUsageDescription` trong `ios/Runner/Info.plist`; Android dùng `FlutterFragmentActivity`,
  quyền `USE_BIOMETRIC` và theme AppCompat (hộp vân tay cần, Android 8 trở xuống không có thì văng app).
- Thử trên máy ảo iOS: menu Features > Face ID > Enrolled, rồi Matching Face hoặc Non-matching Face khi hộp hiện.
  Máy ảo Android: đặt mã khóa máy, thêm vân tay trong Cài đặt, chạm cảm biến bằng `adb -e emu finger touch 1`.

## Bán và thu nợ khi mất mạng

Mất mạng vẫn bán hàng, thu nợ, thêm khách sỉ, nhận hàng theo phiếu, ghi khách trả hàng (đơn không ghi nợ) và đếm
hàng trước khi chốt ca được: giao dịch ghi xuống máy, có mạng app tự gửi. API ở mục "Bán và thu nợ khi mất mạng" của
`backend/docs/api-app-sap.md`. Mã ở `lib/data/offline/`.

- **Trạng thái mạng** (`network.dart`): theo kết quả gọi API, không theo wifi của máy. Lệnh nào không tới máy
  chủ (hết giờ chờ, không kết nối) thì chuyển sang mất mạng, có phản hồi bất kỳ là có mạng. Đang mất mạng thì
  cứ 15 giây gọi `GET /me/badges` một lần để biết khi nào có lại.
- **Bản chụp** (`snapshot.dart`): `GET /offline/snapshot` (sản phẩm, lô, cách bán, khách và nợ, phiếu chờ nhận
  kèm lô sẽ sinh ra từ từng dòng), tải mỗi khi
  danh mục Bán hàng tải được (màn đầu tiên sau đăng nhập; cách nhau ít nhất 2 phút), ngay sau khi gửi xong
  giao dịch chờ, cứ 5 phút một lần khi app đang mở và có mạng, khi app quay lại từ nền
  (`app/offline_refresh.dart`, gọi từ `main.dart`; lần làm mới này tải luôn đơn của ca đang mở), và khi danh
  sách Nhận hàng có phiếu chờ nhận mà bản chụp chưa có hoặc có bản sửa cũ (`refreshForReceipts`, mỗi phiếu
  theo một bản sửa một lần, không chờ 2 phút), giữ trên
  máy theo sạp. Phiên kết thúc (đăng xuất hẳn, phiên hết hạn) thì bản chụp bị xóa
  khỏi máy; "Khóa app" giữ lại trên máy để mở bằng vân tay lúc mất mạng vẫn bán được. Hàng chờ thì không xóa.
  `offlineViewProvider` tính các giao dịch trên máy chưa có trong bản chụp (tồn từng lô sau đơn và lần trả hàng,
  lô của phiếu nhận trên máy, nợ từng khách), nên bán liền mấy đơn lúc mất mạng thì số còn trên thẻ vẫn đúng.
  Giao dịch gửi xong sau giờ bắt đầu tải bản chụp thì được tính thêm lên bản chụp. Lệnh tải lại sau khi gửi xong
  tới đúng lúc đang tải dở thì app tải thêm một lần ngay sau đó (`refresh(force: true)`): bản đang tải dở có thể
  đã gồm giao dịch vừa gửi, tính thêm lần nữa thì tồn và nợ trên máy lệch. Lô vừa gửi xong mà bản chụp đã có
  (cùng mã) thì không ghép lần hai.
- **Hàng chờ** (`outbox.dart`): mỗi đơn, lần thu là một `OutboxOp` có mã riêng, gửi lên ở `Idempotency-Key`;
  nội dung giữ nguyên tới khi gửi xong. Trước khi gửi, app kiểm đường dẫn đúng với loại giao dịch
  (`OutboxOp.pathValid`: `/sales`, `/customers/{id}/collections`, `/customers`, `/receipts/{id}/receive` của
  đúng phiếu, `/sales/{id}/returns` của đúng đơn); bản ghi trỏ sang lệnh khác thì không gửi,
  chuyển sang "cần xem lại". Lưu bằng `shared_preferences` (`local_store.dart`, localStorage trên
  web), đã mã hóa (xem "Mã hóa trên máy" bên dưới), giữ của mọi tài khoản nhưng chỉ hiện của người đang đăng nhập. Đã gửi thì giữ thêm 24 giờ cho mục
  "Đã gửi hôm nay"; nút "Ẩn" chỉ ẩn khỏi mục đó (`OutboxOp.hidden`), giao dịch vẫn nằm trên máy đủ 24 giờ vì
  tồn và nợ trên máy còn tính nó tới khi bản chụp mới về. Máy không ghi được xuống bộ nhớ thì không giữ giao dịch trong bộ nhớ (bấm lưu lại sẽ thành
  hai đơn): mất mạng thì báo `DEVICE_STORAGE_FAILED`, có mạng thì gửi thẳng như trước.
  Bản lưu đọc từng phần tử: phần tử không đọc được (thiếu trường, loại lạ sau khi hạ phiên bản app) được giữ
  nguyên văn và ghi lại y như cũ, các giao dịch khác vẫn dùng được. Bản lưu hỏng cả khối thì chép sang khóa
  `offline.outbox.corrupt.<giờ>` trước khi ghi hàng chờ mới. Lúc mở app máy chưa đọc được bản lưu thì lần ghi
  sau đọc lại trước, không ghi đè.
- **Gửi** (`sync.dart`): `SyncNotifier.submit` ghi xuống máy trước rồi gửi thẳng nếu có mạng và không có gì
  chờ trước (chờ 10 giây). Không tới máy chủ thì giao dịch nằm lại, màn báo đã lưu trên máy. Vòng gửi bù chạy
  khi có mạng lại, khi app quay lại từ nền, khi đăng nhập lại và theo lịch 5, 10, 20, 40, 60 giây; gửi từng cái
  theo thứ tự lưu. Máy chủ từ chối thì giao dịch sang "Cần xem lại", các cái sau vẫn gửi tiếp.
  Chỉ coi là đã gửi khi kết quả có `data.id`: máy chủ trả 2xx mà không đúng dạng (trang bảo trì của hosting,
  cổng đăng nhập wifi) thì giao dịch vẫn chờ (`BAD_RESPONSE`). Máy chủ lỗi 5xx ba lần liền với cùng một giao
  dịch trong khi `GET /me/badges` vẫn trả lời đúng thì giao dịch đó sang "Cần xem lại" (`SERVER_ERROR`), không
  chặn cả hàng chờ; máy chủ lỗi với mọi lệnh thì cả hàng vẫn chờ.
- **Bán hàng** (`features/sell/sell_offline.dart`): mất mạng thì danh mục, hộp chọn lô, danh sách khách lấy
  từ bản chụp; Thanh toán tính trên máy (`localQuote`, cùng quy tắc với `POST /sales/quote`). Mọi đơn gửi kèm
  `expected_change`; đơn lưu lúc mất mạng gửi thêm `offline_at`. Hộp "Đã lưu đơn trên máy" thay cho "Đã lưu đơn"
  (chưa có mã đơn), số "đơn thứ N của ca" đếm cả đơn chờ gửi.
- **Thu nợ** (`features/customers/customers_data.dart`): mất mạng thì danh sách khách và nợ lấy từ bản chụp;
  lần thu ghi xuống máy, nợ trên máy giảm ngay.
- **Thêm khách lúc mất mạng** (`CustomerActions.createCustomer`): mất mạng, hoặc gọi `POST /customers` mà mất
  phản hồi, thì khách thành một giao dịch `OutboxKind.customer` với mã tạm (số âm, `WholesaleCustomer.isLocal`).
  Mã `Idempotency-Key` và nội dung giống hệt lần gọi thẳng, nên lần trước đã tới máy chủ thì gửi bù vẫn chỉ có
  một khách. Trước khi ghi, app kiểm tên, số điện thoại như máy chủ và báo trùng số với khách trong bản chụp
  (`CUSTOMER_PHONE_TAKEN`). Khách mã tạm có trong danh sách khách, màn Chọn khách và sổ nợ (chỉ khách và nợ trên
  máy) cả lúc có mạng, tới khi gửi xong. Đơn, lần thu của khách đó mang `waitsCustomer`: đứng chờ, không gửi
  trước khách; khách lưu xong thì mã thật được thay vào các giao dịch đó trong cùng một lần ghi
  (`OutboxNotifier.markSent`), cả đơn đang tạo (`OrderDraftNotifier.remapCustomer`). Máy chủ báo trùng số điện
  thoại thì thẻ khách ở "Cần xem lại" có "Dùng khách đã có" (`adoptCustomer`: bỏ khách mới, đơn và lần thu đang
  chờ ghi cho khách `meta.customer_id`) và "Sửa khách". Khách còn đơn, lần thu chờ thì không bỏ được.
- **Nhận hàng lúc mất mạng** (`features/receive/receive_offline.dart`): mất mạng thì Nhận hàng hiện các phiếu chờ
  nhận của bản chụp (phiếu đã nhận trên máy còn chờ gửi hiện nhãn "Đã nhận, chờ gửi") và chi tiết phiếu từ bản
  chụp; kiểm, nhập giá như khi có mạng. Thẻ Đã xong và phiếu cần nhập giá báo hiện lại khi có mạng.
  Lần nhận luôn đi qua hàng chờ (`ReceiveNotifier.confirm` gọi `SyncNotifier.submit`): có mạng thì gửi ngay như
  trước; mất mạng, hoặc mất giữa chừng, thì thành giao dịch `OutboxKind.receipt` (gửi kèm `revision` của phiếu lúc
  kiểm) và hộp báo "Đã ghi nhận hàng ... trên máy". Mỗi dòng có hàng về mang theo lô sẽ sinh ra (từ `lot_preview`
  của bản chụp, số còn và giá theo số sạp nhận thật, `receivedLot`; nhập nhiều hơn phiếu thì tính bằng số trên
  phiếu như máy chủ; bản chụp còn bản sửa cũ của phiếu thì không dựng lô, lô đó bán được sau khi gửi), mã tạm
  là số âm của mã dòng: danh mục Bán
  hàng, hộp chọn lô, bảng đếm hàng có lô đó ngay (sản phẩm đang hết hàng thì thêm vào danh mục). Đơn bán lô mã
  tạm (`OutboxOp.tempLots`) đứng chờ, Thanh toán tính trên máy cả lúc có mạng; lần nhận lưu xong thì mã lô thật
  (`data.lines[].lot_id`) được thay vào các đơn đó trong cùng một lần ghi (`markSent`, giữ ở `lot_map`), cả đơn
  đang tạo (`OrderDraftNotifier.remapLots`). Máy chủ không nhận thì ở "Cần xem lại": phiếu đã nhận ở nơi khác
  (`RECEIPT_NOT_WAITING`) có "Dùng lô đã nhận" (`adoptReceipt`: tải phiếu, bỏ lần nhận trên máy, các đơn ghi vào
  lô đã có); đầu mối vừa sửa phiếu (`RECEIPT_CHANGED`) có "Kiểm lại phiếu" (cần mạng): lần nhận mới thay chỗ lần
  cũ, các đơn gửi theo lần mới. Lần nhận còn đơn bán lô của nó thì không bỏ được; đơn có lô mà lần nhận không còn
  trên máy thì lưu báo `LOT_GONE`, thẻ đơn báo sửa đơn chọn lô khác. Phiếu đã nhận trên máy, chờ gửi thì màn kiểm
  hàng chỉ hiện lần nhận đó; lần nhận vừa gửi xong mà phiếu trên màn còn là bản chờ nhận thì cũng vậy, và màn tải
  lại phiếu mỗi khi gửi bù xong. Ảnh, video cần mạng; phiếu đã nhận mà đầu mối chưa hoàn tất vẫn thêm được sau.
- **Khách trả hàng lúc mất mạng** (`features/orders/return_offline.dart`): chỉ với đơn không ghi nợ (khách lẻ,
  hoặc khách sỉ đã trả đủ), vì khi đó máy chủ trả lại đủ bằng tiền mặt, không trừ nợ. Chi tiết đơn giữ trên máy
  bật "Khách trả hàng" cho các đơn đó; hộp trả hàng tính trên máy (`localReturnQuote`, cùng quy tắc với máy
  chủ: trả nốt phần còn lại của dòng thì lấy đúng số tiền còn lại). Lần trả của đơn không ghi nợ luôn đi qua hàng
  chờ (`OutboxKind.saleReturn`) kèm `expected_refund`; máy chủ tính ra khác (máy khác vừa sửa đơn) thì không lưu
  (`REFUND_AMOUNT_DIFFERS`) và thẻ ở "Cần xem lại" có "Ghi theo {số máy chủ}" (`returnWithRefund`). Hàng trả cộng
  lại vào lô trên máy (`lotMilli` âm); số còn trả được của từng dòng đã trừ các lần trả trên máy chưa có ở bản
  đơn (`queuedReturns`). Đơn có ghi nợ vẫn cần mạng.
- **Đếm hàng trước khi chốt ca** (`features/shift/shift_data.dart`): mất mạng thì màn Ca có "Đếm hàng trước";
  bảng đếm dựng trên máy từ bản chụp (`CountSheetModel.offlineAt`, số trên sổ đã trừ các đơn chờ gửi, có lô nhận
  trên máy), chưa có số tiền của ca. Số đếm, ghi chú hao hụt, khoản chi và ghi chú chốt ca lưu nháp trên máy mỗi lần đổi
  (`offline.count_draft.v1`, đã mã hóa, theo tài khoản, sạp và ca), nên rời màn hay tắt app vẫn còn, cả lúc có
  mạng. Mở lại màn, hoặc có mạng lại trong lúc đang đếm, thì bảng của máy chủ về và số đã đếm được điền lại; lô
  nào số trên sổ đã đổi so với lúc đếm thì phải đếm lại (như `STOCK_CHANGED`). Tải lại bảng đang hiện thì xét
  mọi lô, kể cả lô còn để nguyên số app điền sẵn; mở lại màn thì chỉ xét các lô đã sửa (nháp chỉ giữ các lô đó). Bấm Chốt ca lúc mất mạng thì báo
  cần có mạng; chốt xong thì bỏ nháp.
- **Sửa, bỏ giao dịch chưa gửi**: giao dịch chờ gửi mà chưa gửi lần nào (`OutboxOp.neverSent`) chắc chắn chưa
  tới máy chủ nên có "Sửa đơn" (mở vào đơn đang tạo như "Mở lại đơn"), "Sửa số tiền" (lần thu), "Sửa khách" và
  "Bỏ". Đã thử gửi mà mất phản hồi thì không: máy chủ có thể đã nhận, sửa xong gửi lại sẽ thành hai giao dịch.
  Trong lúc sửa, bỏ, app giữ giao dịch đó lại không gửi (`SyncNotifier.hold`, `release`); đang gửi thì báo
  không sửa được nữa. Bản sửa là giao dịch mới (mã mới) thay đúng chỗ bản cũ, dựng từ bản đang có trên máy lúc
  bấm lưu (trong lúc hộp sửa mở, khách thêm lúc mất mạng của lần thu có thể vừa lưu xong và lần thu đã đổi sang
  mã khách thật).
- **Xem lại lúc mất mạng** (`offline_cache.dart`): trang đầu đơn của ca đang mở, chi tiết các đơn đã mở và trang
  đầu sổ nợ các khách đã xem được giữ trên máy (đã mã hóa, theo tài khoản, tối đa 40 bản). Mất mạng thì màn Đơn
  hàng (bộ lọc mặc định), chi tiết đơn và sổ nợ hiện bản đó kèm giờ tải; sửa đơn, sửa và đảo lần thu tắt, trả
  hàng chỉ còn với đơn không ghi nợ. Đơn vừa sửa hoặc vừa có trả hàng trên máy này (`saleChanged`) thì bản giữ
  cũ bị bỏ; mất mạng mở lại đơn đó thì hiện bản máy chủ trả lúc sửa, không lùi về bản trước khi sửa. Máy chưa
  đọc được bảng kê các bản giữ thì lần sau đọc lại, không coi là chưa giữ gì. Sổ nợ lấy nợ tính trên máy (đã gồm giao dịch chờ gửi) và báo số giao dịch chưa có trong các dòng sổ.
  Màn Đơn hàng nhắc số đơn đang chờ gửi (chưa có ở danh sách của máy chủ) kèm nút mở Chờ gửi.
- **Màn Chờ gửi** (`/cho-gui`, `features/sync/`): mở từ dải báo đầu trang. Các nhóm: Cần xem lại (đơn: "Mở lại
  đơn" đưa vào đơn đang tạo để sửa; lần thu quá nợ: "Thu {nợ hiện tại}"; khách trùng số: "Dùng khách đã có";
  phiếu đã nhận ở nơi khác: "Dùng lô đã nhận"; phiếu vừa sửa: "Kiểm lại phiếu"; trả hàng khác số tiền: "Ghi theo
  {số máy chủ}"; "Gửi lại"; "Bỏ"), Chờ gửi ("Gửi ngay"; giao dịch chưa gửi lần nào có "Sửa" (đơn, lần thu, khách)
  và "Bỏ"; đơn, lần thu của khách chưa lưu xong ghi "Chờ khách", đơn bán lô của phiếu chưa lưu xong ghi "Chờ
  phiếu"), Đã gửi hôm nay, Của tài khoản khác (chỉ xem).
- **Mở lại đơn**: bản cũ vẫn nằm ở "Cần xem lại" tới khi bản sửa lưu xong (`OrderDraft.replaces`,
  `SyncNotifier.submit(replaces:)`), nên tắt app hay đổi tài khoản giữa chừng không mất đơn. Lưu bản sửa thì
  bản cũ bị thay trong cùng một lần ghi; gửi thẳng mà máy chủ từ chối thì bản cũ trở lại. Trong lúc đang sửa,
  thẻ của bản cũ chỉ còn "Sửa tiếp" và "Bỏ", và hàng của nó không bị trừ vào số còn trên máy.
- **Giao dịch của tài khoản khác**: app chỉ gửi giao dịch bằng phiên của đúng người đã lưu. Người khác đăng
  nhập trên cùng máy thì thấy dải báo "Máy còn N giao dịch chưa gửi của tài khoản khác" và nhóm riêng ở màn
  Chờ gửi (kèm tên người lưu); tồn và nợ tính trên máy đã trừ các giao dịch đó nếu cùng sạp; chốt ca thì được
  hỏi lại trước.
- **Dải báo** (`widgets/offline_banner.dart`, trong `AppPage`): đỏ khi mất mạng, cam khi có giao dịch cần xem
  lại hoặc còn giao dịch của tài khoản khác, xanh khi đang gửi hoặc chờ gửi.
- **Mã hóa trên máy** (`encrypted_store.dart`): hàng chờ và bản chụp xuống bộ nhớ máy đã mã hóa bằng
  AES-256-GCM (gói `cryptography`, chạy bằng Dart, không thêm plugin). Khóa 32 byte tạo ngẫu nhiên ở lần ghi
  đầu, cất trong kho bảo mật của máy cùng chỗ với token (`offline_data_key`); là khóa của máy nên đăng xuất
  không xóa, hàng chờ của người vừa đăng xuất vẫn đọc được khi họ đăng nhập lại. Bản lưu có dạng `enc1:` +
  base64; tên khóa lưu được xác thực kèm nên không tráo bản mã giữa hàng chờ và bản chụp được.
  - Bản lưu chưa mã hóa của app đời trước: đọc như cũ rồi mã hóa lại ngay trong lần đọc đó.
  - Kho bảo mật lỗi lúc đọc khóa: coi như máy chưa đọc được bản lưu, lần ghi sau đọc lại trước, không ghi đè.
  - Máy mất khóa hoặc bản lưu bị sửa: không giải được, hàng chờ coi là bản lưu hỏng cả khối và chép nguyên
    văn sang `offline.outbox.corrupt.<giờ>` (giao dịch trong đó không lấy lại được); bản chụp thì tải lại.
  - Kho bảo mật không cất được khóa mới: lần ghi báo lỗi như máy không ghi được (`DEVICE_STORAGE_FAILED` khi
    mất mạng), app không ghi bản chưa mã hóa.
  - Bản web: kho bảo mật của trình duyệt giữ khóa ngay cạnh dữ liệu trong localStorage, nên mã hóa ở web
    không che được gì với người mở được trình duyệt đó. Web chỉ dùng để xem thử.
  - Bài thử `test/core/encrypted_store_test.dart`. Các bài thử khác vẫn dùng `MemoryLocalStore` không mã hóa
    để đọc thẳng bản lưu.
- **Chặn**: còn giao dịch chưa gửi thì không cho chốt ca (hộp mời mở Chờ gửi); hộp hỏi đăng xuất (cả khi đang
  bật vân tay) nhắc số giao dịch còn trên máy.
- **Chưa làm được khi mất mạng**: sửa đơn đã gửi, trả hàng của đơn có ghi nợ, sửa hoặc đảo lần thu đã gửi, nhập
  giá báo, chốt ca (đếm trước thì được). Lần nhận hàng gửi bù mang giờ máy chủ nhận (lô có giờ nhận lúc gửi).
  Đơn lưu lúc mất mạng vào ca đang mở lúc máy chủ nhận, mang giờ lúc nhận (`offline_at` giữ giờ bấm lưu).
  Đơn đầu tiên sau khi rớt mạng (app chưa biết là mất mạng) không có `offline_at`.
- Bài thử: `test/features/offline_test.dart`, `test/features/offline_more_test.dart` (thêm khách, sửa và bỏ
  giao dịch chưa gửi, xem lại lúc mất mạng, làm mới định kỳ), `test/features/offline_group2_test.dart` (nhận
  hàng, trả hàng, đếm hàng trước khi chốt ca lúc mất mạng). `FakeApi.offline = true` cho mọi lệnh lỗi như mất mạng;
  `MemoryLocalStore.failWrites` giả máy không ghi được, `failReads` giả máy chưa đọc được. Bài thử màn hình
  nạp Arial của máy (macOS hoặc Windows) thay cho Inter; thiếu Arial thì chữ rộng hơn và báo tràn giả.
- Bản web build sau khi thêm plugin (như `shared_preferences`) có thể dùng lại tệp đăng ký plugin cũ trong
  `.dart_tool/flutter_build/<mã>/web_plugin_registrant.dart` (gặp khi build kèm `--no-pub`), plugin không chạy:
  mọi lần ghi xuống máy đều lỗi. Gặp thì xóa thư mục đó rồi build lại không kèm `--no-pub`.

## Chưa làm
- Chưa nhận thông báo đẩy (FCM): chưa gọi `PUT /me/push-installations/{uuid}`. Mở một thông báo từ ngoài app
  dùng được đường dẫn `/thong-bao?id=`.
- Token chưa gắn với vân tay ở tầng Keystore, Keychain (xem "Vân tay và khuôn mặt").
