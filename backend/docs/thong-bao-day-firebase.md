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

Làm bằng tài khoản Google của chủ dự án, một lần.

1. Vào [Firebase console](https://console.firebase.google.com), tạo dự án (ví dụ `claudemarket`). Không cần bật
   Google Analytics.
2. Thêm ứng dụng Android, tên gói **`vn.claudemarket.app_sap`**. Tải tệp `google-services.json` và đặt vào
   `app_sap/android/app/google-services.json`. Tệp này không đưa lên git (đã có trong `.gitignore`); máy nào dựng
   app thì đặt tệp ở máy đó.
3. Trong dự án: Project settings, thẻ **Service accounts**, bấm **Generate new private key**. Lưu tệp JSON tải về
   vào `backend/storage/app/private/firebase-service-account.json` (thư mục này không lên git), rồi thêm vào
   `backend/.env`:

   ```
   FCM_CREDENTIALS=storage/app/private/firebase-service-account.json
   ```

   Đường dẫn tương đối tính từ thư mục `backend`, hoặc ghi đường dẫn tuyệt đối. Tệp khóa này cho phép gửi thông báo
   thay dự án: giữ như mật khẩu, không gửi qua chat hay email, không để trong `public_html`.
4. Kiểm tra trong Google Cloud console của dự án rằng **Firebase Cloud Messaging API** đang bật (dự án mới thường
   bật sẵn).
5. Dựng lại app (`flutter build apk` hoặc `flutter run`) để app đọc `google-services.json`.

## Thử

1. Cài app lên máy Android thật hoặc máy ảo có Google Play, đăng nhập bằng một nhân viên sạp. Android 13 trở lên
   hỏi "Cho phép gửi thông báo": chọn Cho phép.
2. Trên máy chủ:

   ```
   php artisan market:push-test 0935555447
   ```

   Lệnh in tên dự án Firebase và kết quả từng máy của nhân viên đó (Đã gửi, mã máy hết hiệu lực, gửi lỗi). Lệnh thử
   không ghi vào hộp thư.
3. Thử thật: soạn một thông báo chung ở CRM. Hộp xác nhận ghi số máy sẽ hiện thông báo ngay.

## Cách chạy

- **App** (`app_sap/lib/data/push/`): khởi động Firebase lúc mở app; đăng nhập xong thì xin quyền thông báo và gửi
  mã nhận thông báo của máy (Firebase Installation ID, lấy từ `FirebaseMessaging.onRegistered`) bằng
  `PUT /api/v1/me/push-installations/{mã cài đặt}`. Mã cài đặt là UUID app tạo một lần cho mỗi máy. Firebase cấp mã
  mới thì app gửi lại; mã hết hiệu lực thì gửi `fid: null`. Thông báo tới lúc app đang mở thì app tự hiện lên thanh
  trạng thái (kênh `market_notices`). Bấm vào thông báo thì mở `/thong-bao?id=<mã thông báo>`; chưa đăng nhập thì
  mở sau khi đăng nhập xong.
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
