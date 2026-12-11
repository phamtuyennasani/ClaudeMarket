# Thông báo đẩy qua Firebase (Android)

Mọi thông báo vào hộp thư của nhân viên sạp đều được đẩy ra máy Android đã đăng nhập app, kể cả thông báo chung soạn
ở CRM. Thông báo hiện trên màn khóa với tiêu đề và nội dung như trong hộp thư; bấm vào thì app mở đúng thông báo đó
(đánh dấu đã đọc, mở chứng từ liên quan). Đầu mối đọc thông báo trên CRM nên không có thông báo đẩy.

Chưa cài Firebase thì mọi thứ vẫn chạy: thông báo vẫn vào hộp thư, app không hỏi quyền thông báo, CRM ghi rõ "chưa
có thông báo đẩy" trong hộp soạn thông báo chung.

## Thông báo nào được đẩy

| Loại (`kind`) | Khi nào |
|---|---|
| `receipt.new` | Đầu mối gửi phiếu nhập hàng cho sạp |
| `receipt.bao_price_reminder` | Nhắc nhập giá báo trong ngày tới hạn |
| `receipt.bao_price_changed` | Đầu mối sửa giá báo sạp đã nhập |
| `lot.default_price_changed` | Đầu mối đổi giá bán mặc định của lô |
| `shift.close_reminder` | Nhắc chốt ca buổi sáng |
| `shift.confirmed` | Đầu mối xác nhận ca đã chốt |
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

## Chưa làm

- iOS: cần khóa APNs của tài khoản Apple Developer tải lên Firebase, thêm `GoogleService-Info.plist` và bật
  Push Notifications trong Xcode. App hiện chỉ bật thông báo đẩy trên Android.
- Thông báo đẩy tới trình duyệt cho người dùng CRM.
