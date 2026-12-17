# Mầm 3.0 trong CRM

Mầm chạy trong Laravel cùng CRM. Khi đổi VPS, dùng lại ứng dụng, database và cấu hình AI. Không cần cài thêm dịch vụ AI trên máy chủ, mở cổng database ra Internet hay cài một worker riêng cho chat.

## Mầm 3.0 dùng Laravel AI SDK

- [Agent Mầm](../app/Ai/Agents/Mam.php) dùng [Laravel AI SDK](https://laravel.com/php/docs/ai-sdk) và trình kết nối OpenAI Compatible. Agent nhận Base URL, API key và model hiện tại của CRM theo từng lượt. Khóa thử trong Cài đặt chỉ có hiệu lực cho lần thử đó.
- `Conversational` nhận tối đa ba lượt hội thoại từ [ngữ cảnh đã mã hóa](../app/Services/Crm/AssistantConversation.php) của đúng tài khoản và cấu hình. Báo cáo giữ bộ lọc ở CRM. Hai bảng trí nhớ lâu dài vẫn dùng dữ liệu cũ. Khi nâng từ 2.1, không cần nhập lại trí nhớ, tạo bảng lịch sử SDK hay thay APP_KEY.
- [Công cụ SDK](../app/Ai/Tools/CrmTool.php) được tạo từ danh sách CRM cấp cho tài khoản hiện tại. [Middleware](../app/Ai/Middleware/MamPlan.php) kiểm tra toàn bộ đề xuất và dừng vòng gọi tiếp mặc định của SDK. CRM kiểm tra quyền rồi mới đọc dữ liệu hoặc lập bản soạn. Bộ điều phối phân tích mở lượt tiếp theo với tín hiệu rút gọn. Không cấp cho AI công cụ xác nhận, mã duyệt hoặc quyền chạy SQL.
- Chat gửi `X-Mam-Stream: 1` để nhận tiến độ từng bước từ CRM và câu trả lời sau kiểm tra. [Luồng phản hồi](../app/Http/Responses/MamStream.php) không phát văn bản hay suy luận thô của nhà cung cấp. Tab cũ vẫn nhận JSON. Mặc định `MARKET_MAM_STREAM=true` yêu cầu dịch vụ AI trả luồng Chat Completions. Nếu dịch vụ chỉ hỗ trợ JSON và từ chối yêu cầu này, đặt `MARKET_MAM_STREAM=false` rồi chạy `php artisan config:cache`. Chat vẫn hiển thị tiến độ của các bước truy vấn.

## Lời nhận xét trên số liệu thật

Khi hỏi trong chat, bạn nhận được câu trả lời ngắn trước bảng. Chọn **Xem số liệu** hoặc **Xem các bảng** để đối chiếu. **Sao chép** chỉ sao chép đoạn nhận xét. Nếu có gợi ý đọc tiếp, bạn có thể bấm gợi ý hoặc trả lời “xem đi”. Các thay đổi dữ liệu vẫn cần một bản xem trước riêng và xác nhận của chủ CRM.

- Sau khi CRM tính xong, [bộ tổng hợp](../app/Services/Crm/AssistantBrief.php) lấy tối đa bốn dòng mỗi bảng, tối đa 20 dòng một câu. Báo cáo bán hàng, phân tích, tồn kho, công nợ và một số bảng tổng quan có thể phát sinh thêm **một lượt gọi AI**. Không gọi thêm khi soạn phiếu, xác nhận, chào hỏi hoặc bấm xem nhanh tại CRM.
- Lượt viết nhận kỳ báo cáo, nhóm, thứ tự và các số cần thiết như doanh thu, lượng bán, tiền ghi nợ, tỷ trọng, tồn và biến động. Các tên trong bảng và đơn vị tự đặt ở lại CRM. AI chỉ có công cụ `write_brief` để soạn lời, không có công cụ đọc hoặc ghi ở bước này. Lượt viết không nhận lại tin nhắn gốc, ảnh, lịch sử, ghi chú hay mã duyệt.
- CRM thay mã bằng số và tên trong bảng gốc, kiểm tra lại quyền sau khi chờ. Nếu AI trả mã lạ, tự gõ số, quá hạn hoặc không trả lời, CRM giữ kết quả và hiển thị tóm tắt cục bộ khi có. Nhận định của AI có thể sai, nhất là về nguyên nhân. Kiểm tra bảng gốc trước khi quyết định.
- Để tắt lượt viết, đặt `MARKET_MAM_BRIEF=false` và chạy `php artisan config:cache`. Mặc định bật khi có phân tích nhiều bước và chat gửi `X-Mam-Brief: 1`. Tab cũ chỉ nhận bảng. [Kiểm thử](../tests/Feature/Crm/AssistantBriefTest.php) bao gồm dữ liệu gửi ra, quyền truy cập và cách xử lý khi AI gặp lỗi.

## Thử trong chat

| Yêu cầu | Kết quả cần kiểm tra |
| --- | --- |
| Có bao nhiêu ca đang mở? | Đối chiếu với tổng ca đang mở ở **Ca và chốt ca**. Mặc định tính cả ca từ ngày trước và ca chưa có đơn trong các vựa được xem. Có thể hỏi riêng theo vựa, ngày bán, ca sáng hoặc ca tối. Mầm đếm đủ rồi hiển thị tối đa 20 ca, không gửi kết quả cho AI. Mở nhanh bằng **Công cụ → Ca đang mở**. |
| Có mấy ca trễ hạn và mấy ca chờ xác nhận? | Hai số riêng. Ca trễ theo điều kiện nhắc chốt của CRM. Ca chờ xác nhận đã chốt. |
| Vì sao doanh thu 7 ngày qua giảm? Kiểm tra theo vựa, sản phẩm và tồn kho. | Mầm đọc biến động tổng, chọn các bảng tiếp theo và giải thích bằng số liệu CRM. Bấm từng dòng trong **Phân tích nguyên nhân** để xem bảng tương ứng. |
| Mầm nhớ giúp mình hàng sắp hết khi còn dưới 3 ngày. | Bấm **Xem đề xuất**, kiểm tra con số, chọn **Xem trước** và **Xác nhận ghi nhớ**. Sau khi bắt đầu chat mới, hỏi “Ở A1, hàng nào sắp hết theo lượng bán tuần này?”. |
| Nhớ báo cáo này với tên Hàng cần nhập. | Mở bảng phân tích, lưu bộ lọc và xác nhận. Lần sau nhắn “Mở báo cáo Hàng cần nhập” hoặc bấm **Xem báo cáo** trong trí nhớ. |
| Doanh thu hôm nay và các việc cần xử lý | Hai kết quả riêng. Dùng nút đầu câu trả lời để chuyển bảng. |
| Vựa A1 có sản phẩm nào bán 7 ngày qua tăng trên 30% so với 7 ngày liền trước và tồn đủ bán dưới 2 ngày? | Từng mặt hàng kèm đơn vị, hai kỳ bán, phần trăm thay đổi, tồn kho và số ngày ước tính. Thay A1 bằng mã vựa đang dùng. |
| Soạn phiếu nhập đủ bán 5 ngày cho các mặt hàng đó | Đọc lại tồn của một vựa, tính lượng còn thiếu theo các dòng đã trả về. Bổ sung nhà vườn và ngày nhập, xem trước rồi chủ CRM xác nhận lưu nháp. Gửi phiếu cần duyệt riêng. |
| Khách nào mua tháng này và còn nợ hơn 2 triệu? | Ghép doanh thu tháng với dư nợ hiện tại theo khách trong các vựa được xem. |
| So sánh doanh thu từng vựa tuần này với tuần trước | Tuần này từ thứ Hai đến hôm nay. Tuần trước tính trọn tuần. Nếu muốn cùng độ dài, hãy hỏi hai kỳ 7 ngày liền nhau. |

Số ngày đủ bán bằng tồn hiện tại chia cho lượng bán trung bình mỗi ngày trong kỳ, kể cả ngày không có đơn. Lượng bán đã trừ hàng trả. Lượng cần nhập bằng nhu cầu dự kiến trừ tồn, tối thiểu bằng 0, làm tròn lên theo 0,001 đơn vị gốc. Đây là ước tính chưa tính hàng đang về. Mầm để trống dự báo khi lượng bán không dương, bỏ tỷ lệ tăng khi kỳ gốc không dương và tách hạng số lượng theo đơn vị. Danh sách cần nhập thay đổi thì phải xem lại. Nếu chưa xác định đúng vựa hoặc quy cách tương ứng một đơn vị gốc, Mầm yêu cầu làm rõ.

## Vì sao một chỉ số thay đổi

Mô hình chọn `crm_investigate` cho câu hỏi tìm nguyên nhân. [Bộ điều phối](../app/Services/Crm/AssistantInvestigation.php) chạy một bảng so sánh trước, mặc định đối chiếu với kỳ liền trước cùng số ngày. Sau mỗi bảng, CRM gửi [tín hiệu đã rút gọn](../app/Services/Crm/AssistantEvidence.php) để mô hình chọn công cụ đọc tiếp theo hoặc dừng. Mầm có thể xem theo vựa, mặt hàng, khách, ngày và loại ca, kiểm tra tồn kho, công nợ khách hoặc chi phí khi phù hợp. Sau khi xem bảng vựa, mô hình có thể dùng mã tạm như `S1` để khoanh vùng. Bảng sau giữ nguyên hai khoảng ngày. Mỗi bước mở giao dịch đọc riêng, nên số liệu của ca đang bán có thể thay đổi giữa các bước.

Mỗi lần điều tra có tối đa **5 bảng và 5 lượt gọi AI để chọn công cụ**. Tính cả nhận xét cuối, tối đa 6 lượt AI. Mỗi bảng xếp theo chênh lệch, lấy tối đa 5 dòng mỗi nhóm đơn vị. AI đọc tối đa 5 tín hiệu đầu bảng. Mỗi bước kiểm tra lại quyền và phạm vi. Nếu mô hình chọn công cụ sai, lặp truy vấn hoặc hết thời gian chờ, Mầm hiện những phần đã đọc kèm thông báo. Nếu quyền bị thu hồi, CRM chặn kết quả. Thời gian dành cho việc gọi tiếp AI được tính trong ngân sách 48 giây từ đầu lượt. Số lượt có thể ảnh hưởng chi phí dịch vụ.

CRM tính biến động doanh thu từ số đơn và giá trị bình quân mỗi đơn. Với sản phẩm, dùng lượng bán và đơn giá bình quân. Khi cả hai cùng đổi, phần do lượng bằng chênh lệch lượng nhân trung bình hai đơn giá, phần còn lại do giá. Không cộng các góc nhìn trùng nhau như vựa và mặt hàng. Tồn kho và dư nợ là số hiện tại. Tồn thấp hôm nay chưa đủ chứng minh mất doanh thu trong quá khứ.

## Trí nhớ nghiệp vụ

Chủ CRM vào **Công cụ → Trí nhớ nghiệp vụ** để xem, thêm, sửa hoặc quên từng mục. Mỗi lần thay đổi đều cần bản xem trước và xác nhận. Bộ nhớ tồn tại sau khi bấm dấu **+**, hết phiên và chuyển VPS nếu đã khôi phục database cùng khóa gốc. Mỗi chủ CRM có tối đa 100 mục riêng.

- **Vựa mặc định** dùng mã của một vựa đang hoạt động. **Kỳ báo cáo mặc định** nhận 1 đến 367 ngày. Hai mục này áp dụng cho câu hỏi báo cáo mới khi bạn chưa nêu bộ lọc tương ứng. Nếu hỏi mọi vựa, Mầm bỏ vựa mặc định.
- **Hàng sắp hết** lọc số ngày còn đủ bán nhỏ hơn ngưỡng đã lưu. **Nợ cao** lọc dư nợ hiện tại lớn hơn ngưỡng bằng đồng. **Nhập đủ bán** xác định số ngày dự tính hàng cần nhập. Các ngưỡng ngày cho tồn và nhập nhận 1 đến 90. Số bạn nêu trong câu hỏi được ưu tiên. Quy tắc đã dùng hiện ngay trong chat.
- **Nhớ bộ lọc này** lưu cách tra bảng bán hàng hoặc phân tích vừa xem. Khi có nhiều bảng, lưu bộ lọc bảng cuối có dữ liệu báo cáo. Kỳ như hôm nay hay 7 ngày gần nhất tự dịch theo ngày mở lại. Khoảng ngày cố định giữ nguyên. CRM đọc lại dữ liệu và kiểm tra vựa mỗi lần mở. Nút **Xem báo cáo** trong danh sách chạy trực tiếp tại CRM.
- **Ghi chú nghiệp vụ** dùng để tra lại theo chủ đề, ví dụ quy định nhận hàng. Văn bản ghi chú không được thực thi. Cách gọi sản phẩm, nhà vườn và quy cách khi lập phiếu vẫn nằm trong **Trí nhớ của Mầm**. Để bỏ một cách gọi, chọn **Quên**, kiểm tra tên gốc và mục được gán rồi bấm **Xác nhận quên**. Nếu mục đổi tên hoặc đã quá 10 phút kể từ lúc tải danh sách, hãy xem lại trước khi xác nhận.

## Khi chuyển VPS

Giữ bản sao riêng tư của database CRM, `.env` với **APP_KEY gốc** và thư mục `storage/app`. Tệp `storage/app/private/crm/assistant.enc` chứa cấu hình mã hóa khi đã lưu trong giao diện. Trí nhớ về sản phẩm, nhà vườn và quy cách nằm trong bảng `assistant_receipt_memories`. Quy tắc, ghi chú và bộ lọc báo cáo được mã hóa trong `assistant_business_memories`. Nếu tài khoản đọc riêng được cấp quyền theo từng bảng, cấp thêm SELECT cho bảng mới. Không đưa khóa, tệp sao lưu hay bản xuất database vào Git hoặc thư mục web.

1. Khôi phục CRM, database và tệp lưu trữ trên máy mới. Giữ nguyên APP_KEY. Chỉnh thông tin DB và APP_URL nếu cần. Dùng thư mục web `public_html`. Dùng `composer install --no-dev --optimize-autoloader` theo `composer.lock`, dựng giao diện và chạy migrate của CRM như thường lệ. Trên hệ thống hiện tại, GitHub Actions dựng giao diện và `deploy/vps/app-clawfree-deploy post` xử lý phần máy chủ. Khi đổi địa chỉ VPS, cập nhật VPS_HOST và VPS_HOST_KEY đã xác minh trong workflow CRM và APK, cài lại khóa triển khai giới hạn theo hướng dẫn trong thư mục deploy/vps.
2. Đặt `MARKET_REPORT_ASSISTANT=true`. `MARKET_MAM_V2=true` và `MARKET_MAM_V21=true` là mặc định. Nếu đã khôi phục toàn bộ `storage/app`, chạy hai lệnh sau tại thư mục chứa `artisan` bằng tài khoản web.

```bash
php artisan config:cache
php artisan mam:check
```

3. Nếu tách riêng tệp AI khi sao lưu, dùng lệnh sau thay cho `mam:check`. Lệnh xác minh bản sao với APP_KEY, cài tệp riêng tư và tự chạy kiểm tra. Chạy lại với đúng tệp cũ được phép. Lệnh từ chối ghi đè tệp đang dùng khác nội dung.

```bash
php artisan mam:restore /srv/backup/assistant.enc
```

4. Nếu cấu hình bằng biến môi trường, khôi phục `AI_BASE_URL`, `AI_API_KEY` và `AI_MODEL`. Tệp đã lưu trong CRM được ưu tiên. Mất khóa gốc hoặc tệp hỏng thì chủ CRM cần kết nối lại trong **Cài đặt → Mầm**. Không tạo lại APP_KEY để thử giải mã.
5. Mở chat bằng tài khoản có quyền **Doanh thu vựa**. Thử một câu đối chiếu theo ngày với báo cáo gốc. Nếu muốn kiểm tra API từ dòng lệnh, `php artisan mam:check --test-ai` gửi một câu mẫu so sánh doanh thu hai tuần, có thể phát sinh phí. Lệnh mặc định hiện phiên bản Laravel AI SDK và chế độ kết nối, kiểm tra cấu hình, chủ CRM và quyền đọc các bảng chính. Lệnh này không gọi API.

## Quyền và dữ liệu

- Với các câu tra cứu thông thường, một lượt AI có thể chọn tối đa 4 công cụ đọc. CRM chấp nhận nhiều lời gọi trong một phản hồi hoặc danh sách bước qua `crm_read_plan`. Bước sau có thể dùng thứ hạng của bảng trước. `crm_analyze` nhận nhóm, kỳ, chỉ số và tối đa 5 điều kiện, lọc trước khi xếp hạng, trả tối đa 100 dòng. Mỗi kỳ phân tích tối đa 367 ngày và 5.000 ca.
- Nhà cung cấp nhận tin nhắn, ảnh nếu đính kèm, ngữ cảnh hội thoại giới hạn và mô tả công cụ được phép. Khi có trí nhớ nghiệp vụ, nhà cung cấp nhận tên các loại quy tắc đã lưu. Lượt phân tích tiếp theo chỉ gửi loại chỉ số, chiều và mức biến động, tín hiệu đơn hàng, tồn và nợ, mã tạm cùng phạm vi cần xem. Nếu bật nhận xét, lượt viết cuối nhận thêm số liệu chọn lọc đã ẩn tên như mô tả ở trên. Tên khách, mặt hàng, mã vựa thật trong bảng, nội dung ghi chú đã lưu, tham chiếu nội bộ và mã xác nhận ở lại CRM. Nội dung bạn tự gõ vào tin nhắn vẫn được gửi đến dịch vụ AI. Không gửi khóa database cho AI. Không có công cụ nhận SQL tự do.
- CRM kiểm tra lại tài khoản, quyền và phạm vi vựa sau khi model phản hồi. Truy vấn dùng giao dịch chỉ đọc. Với MySQL hoặc MariaDB có thể cấp một tài khoản riêng chỉ có SELECT trên database CRM rồi đặt `MAM_DB_USERNAME` và `MAM_DB_PASSWORD`. Cùng địa chỉ và database với ứng dụng. Sau khi đổi cấu hình, dựng lại config:cache và chạy mam:check. Nếu chưa cấp tài khoản riêng, kết nối đọc dùng tài khoản hiện có của CRM. SQLite dùng query_only.
- Tách việc thay đổi khỏi kế hoạch đọc. Mầm chỉ soạn. Nhân viên có quyền có thể xem trước, chỉ chủ CRM được xác nhận trên bản đã soát của chính mình. Không chuyển bản nháp giữa tài khoản. Bản xem trước có hiệu lực 10 phút, gắn với dữ liệu đã kiểm tra. Đổi dữ liệu phải xem lại, xác nhận lặp bị chặn. Quyền ở các màn hình CRM khác vẫn giữ nguyên.
- Nhật ký `mam.read` ghi mã tài khoản, tên công cụ, trạng thái và thời gian thực hiện. Để tắt phân tích nhiều bước và trí nhớ nghiệp vụ, đặt `MARKET_MAM_V21=false`. Để giới hạn một công cụ mỗi lần, đặt `MARKET_MAM_V2=false`. Cả hai cách đều giữ lại dữ liệu, Laravel AI SDK và yêu cầu chủ CRM xem trước rồi xác nhận mọi thay đổi trong chat. Muốn tắt toàn bộ Mầm, đặt `MARKET_REPORT_ASSISTANT=false`. Chạy `php artisan config:cache` sau khi thay đổi cấu hình.
