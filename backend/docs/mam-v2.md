# Mầm 2.0 trong CRM

Mầm chạy trong Laravel cùng CRM. Khi đổi VPS, dùng lại ứng dụng, database và cấu hình AI. Không cần cài thêm dịch vụ AI trên máy chủ, mở cổng database ra Internet hay cài một worker riêng cho chat.

## Thử trong chat

| Yêu cầu | Kết quả cần kiểm tra |
| --- | --- |
| Doanh thu hôm nay và các việc cần xử lý | Hai kết quả riêng. Dùng nút đầu câu trả lời để chuyển bảng. |
| Vựa A1 có sản phẩm nào bán 7 ngày qua tăng trên 30% so với 7 ngày liền trước và tồn đủ bán dưới 2 ngày? | Từng mặt hàng kèm đơn vị, hai kỳ bán, phần trăm thay đổi, tồn kho và số ngày ước tính. Thay A1 bằng mã vựa đang dùng. |
| Soạn phiếu nhập đủ bán 5 ngày cho các mặt hàng đó | Đọc lại tồn của một vựa, tính lượng còn thiếu theo các dòng đã trả về. Bổ sung nhà vườn và ngày nhập, xem trước rồi chủ CRM xác nhận lưu nháp. Gửi phiếu cần duyệt riêng. |
| Khách nào mua tháng này và còn nợ hơn 2 triệu? | Ghép doanh thu tháng với dư nợ hiện tại theo khách trong các vựa được xem. |
| So sánh doanh thu từng vựa tuần này với tuần trước | Tuần này từ thứ Hai đến hôm nay. Tuần trước tính trọn tuần. Nếu muốn cùng độ dài, hãy hỏi hai kỳ 7 ngày liền nhau. |

Số ngày đủ bán bằng tồn hiện tại chia cho lượng bán trung bình mỗi ngày trong kỳ, kể cả ngày không có đơn. Lượng bán đã trừ hàng trả. Lượng cần nhập bằng nhu cầu dự kiến trừ tồn, tối thiểu bằng 0, làm tròn lên theo 0,001 đơn vị gốc. Đây là ước tính chưa tính hàng đang về. Mầm để trống dự báo khi lượng bán không dương, bỏ tỷ lệ tăng khi kỳ gốc không dương và tách hạng số lượng theo đơn vị. Danh sách cần nhập thay đổi thì phải xem lại. Nếu chưa xác định đúng vựa hoặc quy cách tương ứng một đơn vị gốc, Mầm yêu cầu làm rõ.

## Khi chuyển VPS

Giữ bản sao riêng tư của database CRM, `.env` với **APP_KEY gốc** và thư mục `storage/app`. Tệp `storage/app/private/crm/assistant.enc` chứa cấu hình mã hóa khi đã lưu trong giao diện. Trí nhớ về sản phẩm, nhà vườn và quy cách nằm trong bảng `assistant_receipt_memories`. Không đưa khóa, tệp sao lưu hay bản xuất database vào Git hoặc thư mục web.

1. Khôi phục CRM, database và tệp lưu trữ trên máy mới. Giữ nguyên APP_KEY. Chỉnh thông tin DB và APP_URL nếu cần. Dùng thư mục web `public_html`. Thực hiện các bước cài thư viện, dựng giao diện và migrate của CRM như thường lệ. Trên hệ thống hiện tại, GitHub Actions dựng giao diện và `deploy/vps/app-clawfree-deploy post` xử lý phần máy chủ. Khi đổi địa chỉ VPS, cập nhật VPS_HOST và VPS_HOST_KEY đã xác minh trong workflow CRM và APK, cài lại khóa triển khai giới hạn theo hướng dẫn trong thư mục deploy/vps.
2. Đặt `MARKET_REPORT_ASSISTANT=true`. `MARKET_MAM_V2=true` là mặc định. Nếu đã khôi phục toàn bộ `storage/app`, chạy hai lệnh sau tại thư mục chứa `artisan` bằng tài khoản web.

```bash
php artisan config:cache
php artisan mam:check
```

3. Nếu tách riêng tệp AI khi sao lưu, dùng lệnh sau thay cho `mam:check`. Lệnh xác minh bản sao với APP_KEY, cài tệp riêng tư và tự chạy kiểm tra. Chạy lại với đúng tệp cũ được phép. Lệnh từ chối ghi đè tệp đang dùng khác nội dung.

```bash
php artisan mam:restore /srv/backup/assistant.enc
```

4. Nếu cấu hình bằng biến môi trường, khôi phục `AI_BASE_URL`, `AI_API_KEY` và `AI_MODEL`. Tệp đã lưu trong CRM được ưu tiên. Mất khóa gốc hoặc tệp hỏng thì chủ CRM cần kết nối lại trong **Cài đặt → Mầm**. Không tạo lại APP_KEY để thử giải mã.
5. Mở chat bằng tài khoản có quyền **Doanh thu vựa**. Thử một câu đối chiếu theo ngày với báo cáo gốc. Nếu muốn kiểm tra API từ dòng lệnh, `php artisan mam:check --test-ai` gửi một câu mẫu so sánh doanh thu hai tuần, có thể phát sinh phí. Lệnh mặc định chỉ kiểm tra cấu hình, chủ CRM và truy cập các bảng chính, không gọi API.

## Quyền và dữ liệu

- Mỗi tin có thể gọi tối đa 4 công cụ đọc. CRM chấp nhận nhiều lời gọi trong một phản hồi hoặc danh sách bước qua `crm_read_plan`. Bước sau có thể dùng thứ hạng của bảng trước. `crm_analyze` nhận nhóm, kỳ, chỉ số và tối đa 5 điều kiện, lọc trước khi xếp hạng, trả tối đa 100 dòng. Mỗi kỳ phân tích tối đa 367 ngày và 5.000 ca.
- Nhà cung cấp nhận tin nhắn, ảnh nếu đính kèm, ngữ cảnh hội thoại giới hạn và mô tả công cụ được phép. CRM giữ kết quả truy vấn, tham chiếu nội bộ và mã xác nhận trên hệ thống của mình. Không gửi khóa database cho AI. Không có công cụ nhận SQL tự do.
- CRM kiểm tra lại tài khoản, quyền và phạm vi vựa sau khi model phản hồi. Truy vấn dùng giao dịch chỉ đọc. Với MySQL hoặc MariaDB có thể cấp một tài khoản riêng chỉ có SELECT trên database CRM rồi đặt `MAM_DB_USERNAME` và `MAM_DB_PASSWORD`. Cùng địa chỉ và database với ứng dụng. Sau khi đổi cấu hình, dựng lại config:cache và chạy mam:check. Nếu chưa cấp tài khoản riêng, kết nối đọc dùng tài khoản hiện có của CRM. SQLite dùng query_only.
- Tách việc thay đổi khỏi kế hoạch đọc. Mầm chỉ soạn. Trong bản 2.0 nhân viên có quyền có thể xem trước, chỉ chủ CRM được xác nhận trên bản đã soát của chính mình. Không chuyển bản nháp giữa tài khoản. Bản xem trước có hiệu lực 10 phút, gắn với dữ liệu đã kiểm tra. Đổi dữ liệu phải xem lại, xác nhận lặp bị chặn. Quyền ở các màn hình CRM khác vẫn giữ nguyên.
- Nhật ký `mam.read` ghi mã tài khoản, tên công cụ, trạng thái và thời gian thực hiện. Nếu cần quay về bản một công cụ, đặt `MARKET_MAM_V2=false` rồi chạy `php artisan config:cache`. Khi đó quyền xác nhận trở lại theo phân quyền cũ. Muốn tắt toàn bộ Mầm, đặt `MARKET_REPORT_ASSISTANT=false` và cập nhật cache.
