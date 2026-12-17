# Mầm 5.0 trong CRM

Mầm chạy trong Laravel cùng CRM. Khi đổi VPS, dùng lại ứng dụng, database và cấu hình AI. Không cần cài thêm dịch vụ AI trên máy chủ, mở cổng database ra Internet hay cài một worker riêng cho chat.

## Mầm 5.0 · Kiểm tra chất lượng và hiệu năng

Giữ cấu hình OpenAI Compatible, Laravel AI SDK, các công cụ cũ, lịch sử trò chuyện và trí nhớ. Mọi thao tác thêm, sửa, xóa và gửi đều cần chủ CRM xem lại và xác nhận. Khi đã duyệt một lịch, Mầm chạy tự động trong phạm vi lịch đó. Mầm không được cấp quyền tự duyệt.

[Bộ 100 câu hỏi](../app/Ai/Evaluation/questions.txt) gồm lời chào, câu ngoài CRM, từ viết tắt, báo cáo, ca làm, kho, giao dịch, công nợ, bản tin và câu hỏi nối tiếp. Mỗi dòng ghi câu mẫu, công cụ được chấp nhận, các tham số trọng yếu và ngữ cảnh giả lập nếu có. Các cột cách nhau bằng dấu `|`. Cặp `resource/state=shifts_open/open` chấp nhận tên tài nguyên hoặc trạng thái tương ứng.

Chạy trong `backend` trên môi trường local hoặc testing đã bật đầy đủ tính năng Mầm.

```sh
php artisan mam:evaluate
php artisan mam:evaluate --live
php artisan mam:evaluate --live --ids=21,37,55,79,98
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= vendor/bin/phpunit --filter Assistant
```

- Lệnh mặc định kiểm tra danh mục câu hỏi ngoại tuyến. `--live` gọi model đã cấu hình, dùng ngữ cảnh giả lập và kết nối SQLite trống. Lệnh chỉ kiểm tra kế hoạch do AI trả về, không gọi bộ thực thi, ghi giao dịch, gửi thông báo hay đọc kết quả CRM. Có thể chia theo khoảng bằng `--from=1 --to=25`.
- Kết quả JSON từng dòng chứa số thứ tự, công cụ, tên tham số thiếu hoặc sai và thời gian mili giây. Dòng cuối ghi tổng số, số chọn đúng công cụ, số khớp cả các tham số được kiểm tra và độ trễ p95. Nếu có câu không đạt thì lệnh trả mã khác 0. Kết quả có thể thay đổi giữa các lượt gọi.
- PHPUnit kiểm tra riêng báo cáo trên dữ liệu mẫu, phân quyền, bản duyệt quá hạn, thay đổi giữa lúc xem và xác nhận, chống ghi lặp và hoàn tác khi lỗi. Cần kiểm tra số liệu, quyền và xác nhận kể cả khi AI chọn đúng hết công cụ.
- [Báo cáo theo ngày](../app/Services/Crm/StallReportService.php) dùng hai truy vấn tổng hợp đơn và hàng trả cho các ca đã chọn. Ngày có ca và doanh số bằng 0 vẫn là dữ liệu. Ngày thiếu ca bị loại khỏi chuỗi lịch sử. Danh sách chọn đối tượng áp dụng phạm vi vựa trước khi tải chi tiết.

## Mầm 4.9 · Quản trị và phản hồi

Chủ CRM mở **Công cụ → Quản trị Mầm** để xem 100 yêu cầu gần nhất của mình trong 90 ngày, lọc theo tình trạng, duyệt hoặc hủy. Bản duyệt có hiệu lực 10 phút, gắn với tài khoản và nội dung đã xem. Khi xác nhận, máy chủ kiểm tra lại quyền, phiên bản và dữ liệu. Hủy hoặc thay bản duyệt sẽ vô hiệu hóa mã cũ. Khi đã lưu, việc sửa hoặc đảo giao dịch cần bản duyệt mới.

Chi tiết duyệt chỉ ở bộ nhớ của trang đang mở. Sau khi tải lại trang, khi bắt đầu cuộc trò chuyện mới, với phiếu nhập hoặc biểu mẫu nhạy cảm, hãy dùng biểu mẫu gốc để xem lại. Nhật ký duyệt lưu loại thao tác, người duyệt, thời gian và trạng thái, không lưu nội dung bản soạn hoặc mã xác nhận dùng được.

Hai thẻ **Lượt hỏi** và **Phản hồi** cho biết chuỗi công cụ, thời gian, kết quả và ý kiến về câu trả lời. Người dùng có thể đánh giá một lần trong một giờ. Không dùng phản hồi này để tự thay đổi trí nhớ hay quyền. Không giới hạn lượt hỏi theo chi phí.

## Mầm 4.8 · Đọc tài liệu và tìm theo cách diễn đạt tương đương

Mở **Công cụ → Tài liệu của Mầm**. Trình duyệt trích chữ từ PDF có lớp văn bản (tối đa 80 trang), DOCX, TXT hoặc Markdown, tối đa 10 MB và 16.000 ký tự. Hãy kiểm tra lại tên, số và bảng sau khi trích. PDF chỉ có ảnh cần nhận dạng chữ trước. Tệp gốc không được tải lên CRM hoặc chuyển tới AI.

Khi tra cứu, AI có thể đề xuất tối đa ba cách diễn đạt khác. CRM tìm theo từ khóa đã chuẩn hóa trong nội dung được phép xem và ghi chú nghiệp vụ đã duyệt của chính chủ. Các đoạn trích nội bộ được hiển thị trực tiếp cùng nguồn. Không cần dịch vụ vector riêng.

## Mầm 4.7 · Bất thường và chia sẻ bản tin

Trong **Bản tin và cảnh báo**, có thể bật so sánh lịch sử và chọn tối đa 20 nhân viên thương lái đủ quyền. Lịch đã có vẫn chỉ gửi chủ CRM cho đến khi chủ xác nhận thay đổi. Hệ thống kiểm tra lại quyền theo nội dung và vựa khi duyệt, khi gửi và khi mở. Thông báo chỉ nhắc mở CRM. Người nhận không xem được cài đặt riêng hoặc danh sách người cùng nhận.

[So sánh lịch sử](../app/Services/Crm/MamWatch.php) dùng doanh thu và số đơn của các kỳ cùng thứ trong tám tuần trước. Cần kỳ hiện tại đủ ngày đã chốt và ít nhất bốn kỳ tham chiếu đầy đủ có trung vị dương. Cảnh báo khi độ lệch đạt cả 25% trung vị và 3 lần độ lệch tuyệt đối trung vị đã chuẩn hóa. Kiểm tra thêm hàng trả, vựa và mặt hàng trước khi điều chỉnh kế hoạch.

## Mầm 4.6 · Người bán và dự báo

- “Xếp hạng nhân viên theo doanh thu tháng này” tính doanh thu sau hàng trả. Hàng trả trừ cho người bán ban đầu vào ngày trả. Giá trị trung bình đơn tính trước khi trả. Cần quyền xem nhân viên.
- “Dự báo doanh thu tuần sau” hoặc “Tồn su su 5 ngày tới còn bao nhiêu?” dùng ít nhất 7 ngày đủ dữ liệu trong 28 ngày trước hôm nay. Loại ngày còn ca mở. Có thể dự báo từ 1 đến 31 ngày. Doanh thu dùng trung bình cùng thứ nếu có ít nhất 2 mẫu, còn lại lấy trung bình chung. Tồn dự kiến dựa trên tồn hiện tại và tốc độ bán bình quân. Các ước tính chưa tính sự kiện đặc biệt, thay đổi giá hoặc hàng sắp nhập.

## Mầm 4.5 · Giao dịch tại vựa

Chủ CRM có thể yêu cầu tạo hoặc sửa đơn bán, nhận hàng khách trả, thu nợ, sửa hoặc đảo khoản thu. Mầm dùng [dịch vụ giao dịch của CRM](../app/Services/Crm/MamTrade.php) để đối chiếu vựa, ca, lô, quy cách, số tiền và dư nợ. Mở bản soạn, kiểm tra khách, lô và cách thanh toán, bấm xem trước rồi xác nhận khi số liệu khớp. Đây là thao tác ghi sổ. CRM không chuyển tiền qua ngân hàng. Ca mới chỉ mở khi ghi giao dịch nếu cần.

## Mầm 4.4 · Bản tin và cảnh báo

Chủ CRM có thể hỏi “Mỗi sáng lúc 7 giờ báo doanh thu hôm qua của vựa A1 và nhắc khi khách nợ từ 5 triệu” hoặc mở **Công cụ → Bản tin và cảnh báo**. Chọn giờ theo múi giờ của chợ, hằng ngày hoặc một thứ trong tuần, phạm vi vựa và nội dung. **Xem lại** hiển thị người nhận, điều kiện và bản tin mẫu khi bật lịch. Tạo, sửa, bật, tạm dừng hoặc xóa đều cần chủ CRM xác nhận trong 10 phút. Mặc định chưa có lịch. Mỗi chủ CRM có tối đa 12 lịch.

- **Bản tin định kỳ** gửi cả khi không có cảnh báo. **Chỉ cảnh báo** gửi khi có ít nhất một điều kiện trong các mục đã chọn. Lịch chạy sau khi chủ CRM duyệt, sớm nhất vào giờ hẹn tiếp theo. Mỗi lịch chỉ gửi một lần trong ngày đến hạn. Nếu máy chủ chạy trễ, CRM có thể gửi bù trong cùng ngày.
- [Bộ lập báo cáo](../app/Services/Crm/MamDigest.php) lấy doanh thu, tiền thu và chi trong ca theo ngày bán hôm qua hoặc bảy ngày đến hết hôm qua. So sánh khi hai kỳ có ca, các ca đều đã chốt và doanh thu kỳ trước dương. Cảnh báo mặc định khi giảm từ 20%, khi chi từ 10% doanh thu hoặc khi có chi nhưng doanh thu chưa dương. Có hao hụt cũng được nhắc. Có thể đổi hai ngưỡng phần trăm.
- Dư nợ, ca mở và phiếu chờ lấy tại lúc chạy. Mặc định nhắc khi một khách nợ từ 5 triệu đồng, có thể đổi ngưỡng. Các điều kiện khác gồm đảo thu nợ trong kỳ, ca đến hạn, phiếu nhận thiếu chờ xác nhận và quá hạn báo giá. Cảnh báo dựa trên điều kiện đã duyệt.
- [Lệnh gửi](../app/Console/Commands/DeliverMamReports.php) tự đọc lại quyền và số liệu trong CRM, không gọi AI. Mặc định chủ lịch nhận thông báo chung trong hộp thư và trên thiết bị đã bật thông báo. Mở thông báo để xem bản tin gần nhất của lịch. Cấu hình lịch và bản tin gần nhất được mã hóa bằng `APP_KEY`. Nếu tài khoản mất quyền hoặc vựa đã chọn ngừng hoạt động, lịch được bỏ qua.
- Xem thống kê 30 ngày trong **Quản trị Mầm**. [Bộ đo](../app/Services/Crm/MamUsage.php) ghi ngày, công cụ, số lượt gọi AI, lỗi, thời gian và lượng token nếu có. Nhật ký lượt hỏi không ghi tài khoản, câu hỏi, tham số hay kết quả. Scheduler dọn số liệu cũ lúc 02:50 giờ chợ.

### Khi nâng cấp hoặc đổi VPS

Giữ `APP_KEY`, cơ sở dữ liệu và tệp cấu hình AI như hướng dẫn bên dưới. Bản 4.9 thêm `mam_decisions` và các cột theo dõi trên `mam_usage`. Khi triển khai thủ công, dựng lại giao diện bằng `npm ci` và `npm run build`, chuyển cả thư mục `public_html/build` gồm các tệp đọc PDF và DOCX. Chạy `php artisan migrate --force` trong thư mục Laravel. Nếu phân quyền đọc theo bảng, cấp thêm SELECT cho `mam_documents`, `mam_schedules` và `mam_usage`. Dùng một lịch hệ thống gọi `php artisan schedule:run` mỗi phút tại thư mục Laravel bằng tài khoản chạy ứng dụng. Nếu CRM đã chạy Scheduler thì dùng lại. CLI và web cần dùng chung cache để hiển thị đúng trạng thái lịch.

Chạy `php artisan mam:check` và `php artisan mam:deliver --dry-run` để kiểm tra. Chạy thử chỉ đếm lịch đến hạn. Nếu đã bật lịch nhưng không ghi nhận lần chạy thành công trong 5 phút, màn hình quản lý lịch nhắc kiểm tra máy chủ. Có thể tắt lịch bằng `MARKET_MAM_SCHEDULES=false` hoặc tắt thống kê bằng `MARKET_MAM_USAGE=false`. Dựng lại `php artisan config:cache` sau khi thay đổi.

## Mầm 4.3 · Tài liệu có dẫn nguồn

Trong **Công cụ → Tài liệu của Mầm**, người dùng có thể tìm hướng dẫn và xem nội dung theo quyền. Chủ CRM có thể thêm, sửa hoặc xóa sau khi xem lại và xác nhận. Có thể nhập văn bản, tệp Markdown hoặc TXT mã hóa UTF-8, PDF có lớp chữ và DOCX. Giới hạn 60 tài liệu nội bộ, 16.000 ký tự mỗi tài liệu. Đặt tiêu đề bằng dấu # và tách các đoạn bằng dòng mới. Mỗi lần thay đổi tăng số phiên bản, chỉ giữ nội dung hiện hành. Mặc định chỉ chủ CRM thấy tài liệu. Khi chia sẻ theo chức năng, mọi tài khoản có quyền đó và quyền xem Doanh thu vựa đều có thể đọc toàn văn. Chỉ chia sẻ quy trình chung.

Khi có câu hỏi hướng dẫn, AI chọn công cụ `crm_guide` và từ khóa. [Bộ tra cứu](../app/Services/Crm/AssistantKnowledge.php) lọc quyền, tìm trong tiêu đề và nội dung không phân biệt dấu, xếp hạng và trả tối đa ba đoạn. Nguồn hiển thị tên tài liệu, phiên bản, đề mục và đoạn gốc. Không đủ căn cứ thì Mầm hỏi thêm. Với hướng dẫn chuẩn đi cùng mã nguồn, Mầm có thể dùng thêm một lượt AI chỉ để diễn giải. Nếu lượt này lỗi, CRM hiển thị đoạn gốc. Với tài liệu nội bộ, CRM trích trực tiếp, không gửi đoạn trích sang AI hay lưu vào lịch sử trò chuyện. Câu hỏi do bạn nhập vẫn được gửi đến nhà cung cấp AI.

Bảng `mam_documents` mã hóa tên và nội dung bằng APP_KEY. CRM đọc phiên bản đang hiệu lực mỗi lần tra, không phải chạy dịch vụ lập chỉ mục khác. Nếu có tài khoản chỉ đọc theo bảng, cấp thêm SELECT trên bảng này. Tắt thư viện bằng `MARKET_MAM_KNOWLEDGE=false`.

## Mầm 4.2 · Xem bảng và tải báo cáo

Chọn **Xem số liệu và biểu đồ** bên dưới nhận xét. Mầm dựng các chỉ số và biểu đồ từ đúng số liệu CRM trả trong lượt tra cứu. Có thể chuyển chỉ số, lọc đơn vị của biểu đồ, xem bảng hoặc so sánh bằng thanh. Biểu đồ đường áp dụng cho chuỗi ngày hoặc tháng không âm và có đủ dữ liệu. Biểu đồ tỷ lệ chỉ dùng với 2 đến 6 nhóm của chỉ số phù hợp, tính trên các dòng đang xem. Dòng thiếu số không được vẽ thành 0.

**Excel** xuất toàn bộ dòng CRM đã trả trong bảng đó, kể cả các đơn vị khác, kèm thời điểm và ghi chú giới hạn. CRM kiểm tra lại quyền và phạm vi trước khi xuất, mã tải được mã hóa và hết hạn sau 10 phút. Tệp được dựng bằng Phar ngay trên máy chủ và xóa khỏi thư mục tạm sau khi đọc. **In / PDF** mở hộp thoại in của trình duyệt để lưu PDF. Hãy hỏi lại để xuất số liệu mới nhất. Không có lượt gọi AI bổ sung khi đổi biểu đồ hay tải tệp.

## Mầm 4.0 · Tra cứu bằng ngôn ngữ nghiệp vụ

AI chọn dữ liệu, chỉ số và điều kiện. CRM kiểm tra quyền, tính số liệu và trả kết quả. Dịch vụ AI không có tài khoản database và không gửi SQL vào CRM. Các công cụ tạo phiếu từ ảnh hoặc tin nhắn, quản lý sản phẩm, báo cáo, phân tích, thông báo và hai loại trí nhớ vẫn hoạt động như trước. Thêm, sửa, xóa và gửi thông báo đều phải qua bước xem trước và xác nhận của chủ CRM.

- [Từ điển dữ liệu](../app/Services/Crm/Analytics/DatasetRegistry.php) có năm nhóm gồm ca bán, bán hàng, phiếu nhập, công nợ khách và tồn kho. [Danh mục chỉ số](../app/Services/Crm/Analytics/MetricRegistry.php) xác định cách đếm, tính tiền, quy đổi và hiển thị. Mầm vẫn dùng công cụ chuyên biệt cho doanh số sản phẩm, so sánh kỳ và điều tra nguyên nhân.
- [Bộ truy vấn](../app/Services/Crm/Analytics/SemanticQueryEngine.php) nhận `query_analytics`, lọc từng bản ghi, nhóm theo tối đa ba chiều, tính tối đa năm chỉ số, lọc lại từng nhóm rồi xếp hạng. Trả 20 nhóm mặc định, tối đa 50. Nếu vượt 5.000 bản ghi đầu vào, Mầm đề nghị thu hẹp truy vấn. Kỳ báo cáo tối đa 367 ngày. Tồn kho và dư nợ là số hiện tại.
- Ca mở bao gồm cả ca chưa có đơn và ca của ngày trước. Doanh số theo ca áp dụng cách tính của báo cáo Doanh thu vựa. Số lượng khác đơn vị được tách nhóm. Khi xếp hạng tồn có cả kg và bó, Mầm hỏi lại đơn vị. Trả lời “kg” sẽ giữ các nhóm và giới hạn đã yêu cầu. Phiếu chỉ tính một lần trong từng nhóm theo các dòng còn trên phiếu. Nếu một phiếu có nhiều nhà vườn, tổng số phiếu của các nhóm có thể cao hơn số phiếu toàn vựa.
- [Danh mục hướng dẫn](../app/Ai/Skills/SkillRegistry.php) gồm bán hàng, kho, tài chính, công nợ, ca, phiếu nhập, nhà vườn, sản phẩm, nhân viên, thông báo và điều hành. Khi cần làm rõ nghiệp vụ, AI có thể yêu cầu `load_skills` một lần, tối đa ba hướng dẫn được cấp quyền, rồi chọn công cụ trong một lượt AI bổ sung có thể tính phí. Để thêm hướng dẫn cần cập nhật mã đăng ký và tệp `SKILL.md` trong cùng thư mục nghiệp vụ.

## Mầm 4.1 · Hỏi theo màn hình và mở lại cuộc trò chuyện

1. Mở chi tiết khách và hỏi “Khách này còn nợ bao nhiêu, lần gần nhất trả tiền khi nào?”. Mầm kiểm tra đúng mã khách, kể cả khi trùng tên. Trang chi tiết ca và phiếu cũng hỗ trợ “ca này” và “phiếu này”. AI chỉ biết loại trang, tên bộ lọc và trang là danh sách hay chi tiết. [CRM kiểm tra lại mã bản ghi](../app/Services/Crm/AssistantPage.php) theo quyền và vựa.
2. Tại danh sách ca, phiếu nhập hoặc Doanh thu vựa, yêu cầu “Dùng bộ lọc trên màn hình”. CRM hỗ trợ vựa, trạng thái, kỳ và loại ca tùy trang. Nếu có ô tìm kiếm hoặc điều kiện chưa hỗ trợ, nêu rõ phạm vi cần tra. Câu độc lập không tự lấy bộ lọc của trang.
3. Thử “Có bao nhiêu ca đang mở?”, “Tách theo từng vựa, chỉ tính ca chưa có đơn”, rồi “Còn riêng vựa A1?”. Có thể hỏi tiếp sau khi bấm một mục tra nhanh. Biểu tượng đồng hồ cho phép tìm theo tiêu đề và lời đáp cuối trong 50 cuộc gần nhất. Lúc mở lại, các câu cũ có thời điểm ghi nhận. Khi hỏi tiếp, Mầm đọc lại số liệu từ CRM.
4. [Lịch sử](../app/Services/Crm/AssistantHistory.php) lưu tối đa 40 lượt mỗi cuộc trong bảng `mam_conversations`, gồm câu hỏi, lời đáp ngắn và ngữ cảnh để hỏi tiếp. Nội dung được mã hóa bằng APP_KEY. Cuộc trò chuyện chỉ hiện với đúng tài khoản, quyền, phạm vi vựa và cấu hình AI tương ứng. Sau 90 ngày không cập nhật, cuộc trò chuyện hết hiệu lực. Laravel Scheduler dọn hằng ngày lúc 02:45 theo giờ chợ.
5. Chọn **Chat riêng tư** trước khi gửi để bỏ lưu lịch sử. Chế độ này vẫn dùng nhà cung cấp AI hiện tại và các quy tắc nghiệp vụ đã duyệt. Ảnh, biểu mẫu, mã xác nhận và bảng chi tiết không nằm trong lịch sử trò chuyện. Câu hỏi văn bản và lời đáp ngắn có thể chứa tên hoặc số tiền. Nút tra nhanh không tự tạo cuộc trò chuyện trong lịch sử.

Khi nâng cấp, chạy `php artisan migrate --force` và `php artisan mam:check` trong `backend`. Giữ nguyên APP_KEY và cấu hình OpenAI Compatible. Đặt `MARKET_MAM_HISTORY=false` để tắt lưu và mở lịch sử, hoặc `MARKET_MAM_V4=false` để quay về bộ công cụ 3.0. Chạy `php artisan config:cache` sau khi đổi cấu hình. Không cần xóa bảng hoặc đặt lại trí nhớ.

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
