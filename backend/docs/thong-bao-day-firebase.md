# Thông báo đẩy qua Firebase (Android và trình duyệt của CRM)

Mọi thông báo vào hộp thư của nhân viên sạp đều được đẩy ra máy Android đã đăng nhập app, kể cả thông báo chung soạn
ở CRM. Thông báo hiện trên màn khóa với tiêu đề và nội dung như trong hộp thư; bấm vào thì app mở đúng thông báo đó
(đánh dấu đã đọc, mở chứng từ liên quan).

Người dùng CRM (chủ và nhân viên đầu mối) nhận thông báo đẩy trên trình duyệt đã bật thông báo, kể cả khi chưa mở
CRM: xem phần "Trình duyệt của người dùng CRM" bên dưới.

Chưa cài Firebase thì mọi thứ vẫn chạy: thông báo vẫn vào hộp thư, app không hỏi quyền thông báo, CRM ghi rõ "chưa
có thông báo đẩy" trong hộp soạn thông báo chung.

## Thông báo nào được đẩy

| Loại (`kind`) | Khi nào |
|---|---|
| `receipt.new` | Đầu mối gửi phiếu nhập hàng cho sạp |
| `receipt.over_created` | Thương lái lập phiếu cho phần hàng sạp nhận dư, hàng đã vào kho, chờ sạp về giá |
| `receipt.over_dismissed` | Thương lái bỏ qua phần hàng nhận dư, kèm lý do |
| `receipt.bao_price_reminder` | Nhắc nhập giá báo trong ngày tới hạn |
| `receipt.bao_price_changed` | Đầu mối sửa giá báo sạp đã nhập |
| `lot.default_price_changed` | Đầu mối đổi giá bán mặc định của lô |
| `shift.close_reminder` | Nhắc chốt ca buổi sáng, nhắc lại mỗi sáng tới khi ca được chốt |
| `shift.confirmed` | Đầu mối xác nhận ca đã chốt |
| `debt.collected`, `debt.adjusted`, `debt.collection_reversed` | Thương lái thu nợ, điều chỉnh nợ, đảo lần thu của khách trên CRM |
| `sale.updated`, `sale.returned` | Thương lái sửa đơn, ghi khách trả hàng trên CRM, kèm lý do |
| `announcement` | Thông báo chung soạn ở CRM (Thông báo, Soạn thông báo chung) |

Thêm loại mới chỉ cần gửi qua `Notifier::stall(...)`: kênh đẩy đi kèm hộp thư, không phải sửa gì ở đây.

## Cài đặt lần đầu

Đã làm ngày 11/12/2026: dự án Firebase **CrmMarket** (mã `crmmarket-cc943`), app Android
`vn.claudemarket.app_sap` đăng ký bằng FlutterFire CLI. Máy dựng mới (hoặc làm lại từ đầu) thì làm như sau.

1. Vào [Firebase console](https://console.firebase.google.com), tạo dự án (không cần Google Analytics).
2. Project settings, thẻ **Service accounts**, bấm **Generate new private key**. Lưu tệp JSON vào
   `backend/storage/app/private/firebase-service-account.json` (thư mục này không lên git), rồi thêm vào
   `backend/.env`:

   ```
   FCM_CREDENTIALS=storage/app/private/firebase-service-account.json
   ```

   Đường dẫn tương đối tính từ thư mục `backend`, hoặc ghi đường dẫn tuyệt đối. Tệp khóa này cho phép gửi thông báo
   thay dự án: giữ như mật khẩu, không gửi qua chat hay email, không để trong `public_html`.
3. Đăng ký app bằng FlutterFire CLI (cách Firebase hướng dẫn cho app Flutter), chạy trong thư mục `app_sap`:

   ```
   dart pub global activate flutterfire_cli
   flutterfire configure --project=<mã dự án> --platforms=android --android-package-name=vn.claudemarket.app_sap --service-account=../backend/storage/app/private/firebase-service-account.json --yes
   ```

   Lệnh này đăng ký app Android trong dự án, tải `android/app/google-services.json` và sinh
   `lib/firebase_options.dart`, `firebase.json`. Cả ba tệp không lên git (kho mã để công khai). App đọc cấu hình
   Android từ `google-services.json`; `firebase_options.dart` chưa dùng tới.

   Nếu Firebase CLI trên máy đang đăng nhập một tài khoản không thấy dự án, lệnh báo "could not be found on this
   Firebase account" dù đã có `--service-account`. Khi đó chạy kèm biến môi trường để CLI chỉ dùng khóa:
   `XDG_CONFIG_HOME=$(mktemp -d) GOOGLE_APPLICATION_CREDENTIALS=<đường dẫn khóa> flutterfire configure ...`.
4. Firebase Cloud Messaging API thường đã bật sẵn ở dự án mới; gửi thử báo lỗi 403 thì bật trong Google Cloud console.
5. Dựng lại app (`flutter build apk` hoặc `flutter run`).

## Thử

1. Cài app lên máy Android thật hoặc máy ảo có Google Play, đăng nhập bằng một nhân viên sạp. Android 13 trở lên
   hỏi "Cho phép gửi thông báo": chọn Cho phép.
2. Trên máy chủ:

   ```
   php artisan market:push-test 0935555447
   ```

   Lệnh in tên dự án Firebase và kết quả từng máy của nhân viên đó (Đã gửi, mã máy hết hiệu lực, gửi lỗi). Lệnh thử
   không ghi vào hộp thư.

   Máy đã "Buộc dừng" app (Cài đặt, Ứng dụng, Buộc dừng) thì Android không giao thông báo đẩy cho app tới khi người
   dùng mở lại app. Vuốt tắt app khỏi danh sách đa nhiệm thì vẫn nhận bình thường.
3. Thử thật: soạn một thông báo chung ở CRM. Hộp xác nhận ghi số máy sẽ hiện thông báo ngay.

## Cách chạy

- **App** (`app_sap/lib/data/push/`): khởi động Firebase lúc mở app; đăng nhập xong thì xin quyền thông báo và gửi
  mã nhận thông báo của máy (Firebase Installation ID, lấy từ `FirebaseMessaging.onRegistered`; cần dòng
  `firebase_messaging_installation_id_enabled` trong `AndroidManifest.xml`, thiếu thì Firebase báo "API disabled") bằng
  `PUT /api/v1/me/push-installations/{mã cài đặt}`. Mã cài đặt là UUID app tạo một lần cho mỗi máy. Firebase cấp mã
  mới thì app gửi lại; mã hết hiệu lực thì gửi `fid: null`. Thông báo tới lúc app đang mở thì app tự hiện lên thanh
  trạng thái (kênh `market_notices`). Bấm vào thông báo thì mở `/thong-bao?id=<mã thông báo>`; chưa đăng nhập thì
  mở sau khi đăng nhập xong.
- **Bật, tắt trên từng máy**: màn Tài khoản của app có công tắc "Nhận thông báo đẩy" (mặc định bật). Tắt thì app gọi
  `DELETE /api/v1/me/push-installations/{mã cài đặt}` để máy chủ thôi gửi tới máy này, và không hiện thông báo tới lúc
  app đang mở; thông báo vẫn vào hộp thư. Lựa chọn lưu trên máy, giữ qua các lần đăng nhập. Tắt lúc mất mạng thì lần
  mở app hoặc quay lại app sau gọi lại. Bật lại thì app xin quyền (nếu máy chưa cho phép) và gửi mã máy như lúc đăng
  nhập. Máy chặn quyền thông báo của app thì màn Tài khoản ghi rõ, chỉ đường vào Cài đặt của máy.
- **Máy chủ**: `MarketNotification` gửi qua hai kênh, hộp thư (`database`) rồi `PushChannel`. `PushChannel` chỉ làm
  việc với nhân viên sạp có máy đã cho phép thông báo, và hẹn việc gửi chạy **sau khi đã trả lời** yêu cầu
  (`SendPushNotification::dispatchAfterResponse`): người bấm Gửi trên CRM không phải chờ Google, máy chủ không cần
  tiến trình hàng đợi chạy nền. Lệnh nhắc theo lịch (`schedule:run`) cũng gửi được như vậy.
- **Gửi tới Google** (`App\Support\Push\FcmClient`): API HTTP v1 `messages:send`, nhắm máy bằng trường
  `message.fid`, gửi song song mọi máy của một người. Mã truy cập OAuth lấy bằng JWT ký RS256 bằng khóa trong tệp
  service account, giữ trong cache tới gần lúc hết hạn. Không dùng thư viện ngoài.
- **Mã máy hết hiệu lực** (gỡ app, xóa dữ liệu app, mã của dự án khác): Google trả `UNREGISTERED` hoặc 404, máy chủ
  xóa máy đó khỏi danh sách. Lỗi tạm thời (Google bận, mất mạng) thì bỏ qua lần đó và ghi `storage/logs`; thông báo
  vẫn nằm trong hộp thư.
- **Đăng xuất, khóa tài khoản, đặt lại mật khẩu, đổi tài khoản trên cùng máy**: máy chủ gỡ máy khỏi danh sách theo
  phiên đăng nhập (đã có từ trước), hoặc gắn máy sang người mới đăng nhập.

## Trình duyệt của người dùng CRM

Mọi thông báo vào chuông của người dùng CRM (sạp nhận hàng, nhận thiếu, chốt ca, nhắc việc...) được đẩy ra các trình
duyệt mà người đó đã bật thông báo. Đã cài CRM thành ứng dụng (PWA) thì thông báo hiện cả khi chưa mở CRM; bấm vào thì
CRM mở đúng phiếu nhập hoặc ca đó và đánh dấu đã đọc.

### Cài đặt (một lần cho mỗi dự án Firebase)

Đã làm ngày 12/12/2026 với dự án CrmMarket: Web app tên "CRM", ba giá trị nằm trong `.env` của máy phát triển.
Máy chủ khác (VPS) chỉ cần chép ba dòng `FCM_WEB_*` đó sang rồi làm bước 4. Dự án mới thì làm từ bước 1.

1. Firebase console, dự án đang dùng cho app (CrmMarket), **Project settings**, thẻ **General**, mục **Your apps**,
   bấm **Add app** rồi chọn **Web** (biểu tượng `</>`). Đặt tên, ví dụ "CRM". Không cần bật Firebase Hosting.
2. Firebase hiện đoạn `firebaseConfig`. Chép ba giá trị vào `backend/.env`:

   ```
   FCM_WEB_API_KEY=<apiKey>
   FCM_WEB_APP_ID=<appId>
   FCM_WEB_SENDER_ID=<messagingSenderId>
   ```

   Ba giá trị này vốn công khai (nằm trong mã trang web), không phải khóa bí mật. `projectId` máy chủ tự lấy từ tệp
   service account (`FCM_CREDENTIALS`), nên Web app phải thuộc cùng dự án với tệp khóa đó.
3. Không bắt buộc: thẻ **Cloud Messaging**, mục **Web Push certificates**, bấm **Generate key pair** rồi chép khóa vào
   `FCM_WEB_VAPID_KEY`. Để trống thì Firebase dùng khóa mặc định của họ. Đổi khóa sau khi đã có người bật thông báo thì
   các trình duyệt đó phải tắt rồi bật lại.
4. Máy chủ thật: `php artisan config:cache`, dựng lại giao diện (`npm run build`), khởi động lại. CRM phải chạy HTTPS
   (ở máy phát triển thì `localhost` cũng được).
5. Gửi thử báo "API disabled" thì bật **FCM Registration API** của dự án trong Google Cloud console (dự án mới thường
   đã bật sẵn).

### Bật trên từng máy

Mở CRM bằng bản dựng (không phải `vp dev`), bấm chuông trên thanh trên, bấm **Bật thông báo** rồi cho phép khi trình
duyệt hỏi. Mỗi người bật riêng trên từng trình duyệt; tắt bằng nút **Tắt** ở cùng chỗ.

| Máy | Chưa mở CRM có nhận không |
|---|---|
| Windows, Chrome hoặc Edge | Có, khi trình duyệt còn chạy nền (mục "tiếp tục chạy ứng dụng nền khi đã đóng" trong cài đặt trình duyệt) |
| Mac, Chrome hoặc Edge | Có, khi trình duyệt còn đang chạy (đóng hết cửa sổ vẫn tính); thoát hẳn bằng ⌘Q thì nhận khi mở lại |
| Mac, Safari, cài bằng "Add to Dock" | Có, kể cả khi không mở gì |
| iPhone, iPad | Chỉ khi đã thêm CRM vào màn hình chính và mở từ biểu tượng đó (iOS 16.4 trở lên) |

Máy tắt hoặc trình duyệt không chạy quá 3 ngày thì các thông báo trong lúc đó không dội lên nữa (`FcmClient::WEB_TTL`);
chúng vẫn nằm ở chuông của CRM.

### Thử

```
php artisan market:push-test <số điện thoại đăng nhập CRM>
```

Lệnh gửi một thông báo thử tới mọi trình duyệt đã bật của người đó và in kết quả từng máy. Thử thật: đóng CRM, dùng app
sạp chốt một ca; máy của đầu mối hiện "Sạp đã chốt ca", bấm vào thì mở ca đó.

### Cách chạy

- **Trình duyệt** (`resources/js/lib/push.ts`): bấm Bật thì xin quyền thông báo, đăng ký với Firebase bằng service
  worker của CRM (`public_html/sw.js`, không cần `firebase-messaging-sw.js`), nhận Firebase Installation ID ở
  `onRegistered` rồi gửi `PUT /push-installations/{mã cài đặt}`. Mã cài đặt là UUID tạo một lần cho mỗi trình duyệt,
  lưu ở localStorage; lựa chọn bật, tắt lưu theo từng tài khoản. Mỗi lần mở CRM mà đang bật thì đăng ký lại ngầm.
- **Service worker** (`public_html/sw.js`): sự kiện `push` hiện thông báo và báo các cửa sổ CRM đang mở cập nhật số trên
  chuông; `notificationclick` mở `data.url` (`/notifications/{mã}/open`) trong cửa sổ CRM đang mở, hoặc mở cửa sổ mới.
  Sửa tệp này thì đổi `VERSION`.
- **Máy chủ**: cùng `PushChannel`, `SendPushNotification` và `FcmClient` với app; trình duyệt ghi ở
  `push_installations` với nền tảng `web`. `GET /notifications/{mã}/open` đánh dấu đã đọc rồi chuyển tới chứng từ
  (`WebPush::target`, phải khớp `notificationTarget()` ở `resources/js/lib/notifications.ts`).
- **Khi nào trình duyệt thôi nhận**: bấm Tắt; đăng xuất CRM trên trình duyệt đó; người khác đăng nhập CRM trên cùng
  trình duyệt; đổi mật khẩu ở máy khác; tài khoản bị khóa hoặc bị đặt lại mật khẩu; Firebase báo mã hết hiệu lực
  (xóa dữ liệu trang, gỡ ứng dụng). Phiên CRM hết hạn thì **vẫn nhận**, vì mục đích là nhận khi chưa mở CRM.

## Chưa làm

- iOS: cần khóa APNs của tài khoản Apple Developer tải lên Firebase, thêm `GoogleService-Info.plist` và bật
  Push Notifications trong Xcode. App hiện chỉ bật thông báo đẩy trên Android.
- Thông báo đẩy tới trình duyệt: đã nhận thông báo thật trên Chrome ở máy phát triển; chưa cài trên VPS, chưa thử Edge,
  Safari và việc bấm vào thông báo của hệ điều hành.
