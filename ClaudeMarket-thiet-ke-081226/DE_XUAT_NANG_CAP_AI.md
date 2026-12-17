# Đề xuất nâng cấp: áp dụng AI vào hệ thống CRM chợ đầu mối

- **Ngày viết:** 12/12/2026.
- **Tích hợp cục bộ ngày 17/12/2026.** [Trợ lý CRM](THIET_KE_AI_H4_H1.md) trò chuyện trong phạm vi CRM, tra báo cáo, tồn, nợ, danh mục và công việc. Có thể soạn sản phẩm, khách, nhà cung cấp, phiếu nhập từ ảnh hoặc tin nhắn và thông báo cho vựa. Admin kiểm tra, sửa và xác nhận riêng từng lần lưu hoặc gửi. Đã thử API thật với dữ liệu mẫu. Chưa đánh giá độ chính xác đại diện hoặc bật trên VPS.
- **Bổ sung ngày 17/12/2026.** [Trợ lý admin H4 và H1](THIET_KE_AI_H4_H1.md) có [bộ công cụ trong bong bóng chat](crm-design/Tra-cuu-va-dien-phieu-AI.html#tools). [Danh mục của bản mẫu HTML](crm-design/admin-tools.json) gồm 95 mục. Có thể thử 56 mục với dữ liệu mẫu. Các mục còn lại mô tả luồng cần kết nối CRM.
- **Cập nhật 12/12/2026:** viết lại H4 thành chatbot tra cứu trên CRM theo đề xuất của chủ dự án; đưa H4 lên nhóm làm trước.
- **Cập nhật H4 và H1 trên máy phát triển.** Đã bổ sung 51 thao tác trong chat cho phiếu, chi phí, kho, ca, công nợ, danh mục, nhân sự và hệ thống. CRM kiểm tra quyền và yêu cầu xác nhận trước khi ghi. Nhóm mở rộng đã được kiểm thử nội bộ. Bản triển khai lên máy chủ thật còn chờ quyết định ở mục 6.
- **Căn cứ:** plan V2, `TIEN_DO_CRM.md` và cấu trúc mã ở `backend/`, `app_sap/` ngày 12/12/2026. Chưa thử mô hình AI nào với dữ liệu thật, nên mọi nhận định về độ chính xác và chi phí dưới đây là dự đoán cần kiểm ở bước thử (mục 5).
- **Hiện trạng ngày 17/12/2026.** CRM dùng HTTP client của Laravel để gọi Chat Completions khi có cấu hình. Ứng dụng vựa chưa tích hợp AI.

---

## 1. Tóm tắt

Có bảy hướng. Ưu tiên **H4** để admin xem báo cáo và giao việc ngay trong chat, **H1** để soạn phiếu nhập, sau đó **H2 và H3** để phát hiện giá báo hoặc hao hụt bất thường.

| Mã | Việc AI làm | Ai lợi | Cỡ việc | Dùng được ngay? | Đề nghị |
|---|---|---|---|---|---|
| H1 | Soạn phiếu nhập trong chat từ ảnh hoặc tin nhắn dán từ Zalo, Telegram | Admin | Vừa | Có | Làm trước |
| H2 | Cảnh báo giá báo, hao hụt, chi trong ca, đảo thu nợ bất thường | Admin | Vừa | Cần vài tuần dữ liệu thật | Làm trước, cùng H3 |
| H3 | Bản tóm tắt hằng ngày bằng tiếng Việt, gửi qua thông báo đẩy | Admin | Nhỏ | Có | Làm trước, cùng H2 |
| H4 | Trợ lý admin tra cứu, quản lý danh mục, phiếu nhập, kho, công nợ và ca bán theo quyền | Admin | Lớn, chia theo nhóm công cụ | Có | Làm trước |
| H5 | Sạp nói để lên đơn | Sạp | Lớn | Phải thử ở chợ thật | Để sau |
| H6 | Gợi ý lượng nhập, giá bán mặc định, chấm rủi ro nợ khách sỉ | Admin, sạp | Lớn | Chưa, cần vài tháng dữ liệu | Để sau |
| H7 | Đọc ảnh, video nhận hàng để đếm thùng, chấm chất lượng | Admin | Lớn | Không | Không nên làm |

---

## 2. Nguyên tắc chung cho mọi hướng

1. **Người dùng quyết định thay đổi.** Mô hình đề xuất công cụ và dữ liệu. Máy chủ tính số, kiểm quyền và chuẩn bị bản xem trước. Chỉ ghi khi người có quyền bấm xác nhận đúng nội dung. Lưu nháp và gửi phiếu là hai quyết định riêng.
2. **Không có AI thì hệ thống vẫn chạy đủ.** Gọi AI lỗi, chậm hay hết tiền thì người dùng làm tay như bây giờ. Không màn nào bị chặn vì AI.
3. **Giữ nguyên phân quyền.** AI chỉ nhận đúng dữ liệu mà người đang dùng được xem. Tính năng cho sạp không bao giờ nhận giá vốn. Trên CRM, nhân viên đầu mối không có quyền giá vốn hoặc bị giới hạn sạp thì AI cũng bị giới hạn y như vậy (theo `CrmAccess`).
4. **Gửi ra ngoài ít nhất có thể.** Mỗi hướng ghi rõ dữ liệu nào rời máy chủ. Mặc định không gửi số nợ của từng khách; tên khách chỉ rời máy chủ khi người dùng tự gõ vào câu hỏi của chatbot (H4).
5. **Khóa API chỉ nằm trên máy chủ** (`.env` của VPS). App sạp và trình duyệt gọi máy chủ, không gọi thẳng dịch vụ AI.
6. **Bật tắt được.** Mỗi hướng một công tắc trong `.env`, mặc định tắt, theo cách đang làm với `MARKET_WHOLESALE_STAFF`.
7. **Có trần chi phí.** Giới hạn số lượt gọi AI theo người dùng và theo ngày, bên cạnh giới hạn tần suất sẵn có.
8. **Ghi nhật ký.** Phiếu hay đơn được điền sẵn bằng AI thì ghi vào nhật ký thao tác, để sau này truy được nguồn của một dòng sai.
9. **Test không gọi AI thật.** Bộ `php artisan test` và `flutter test` dùng bản giả của dịch vụ AI.

---

## 3. Từng hướng

### H1. Điền sẵn phiếu nhập từ ảnh hoặc tin nhắn

Admin chọn **Lập phiếu** từ bất kỳ trang CRM nào rồi đưa vào ảnh giấy giao hàng, ảnh chụp màn hình hoặc đoạn tin nhắn đã sao chép từ Zalo, Telegram. Trợ lý tách sản phẩm, nhà cung cấp, quy cách và số lượng. Nếu thiếu danh mục, người lập có thể mở công cụ thêm sản phẩm hoặc nhà cung cấp ngay trên dòng, xác nhận rồi quay lại. Soát xong có thể lưu nháp trong chat hoặc mở biểu mẫu đầy đủ. Bước gửi cho vựa cần xác nhận riêng.

**Vì sao đáng làm.** Theo plan mục 4, mỗi ngày Admin lập phiếu cho từng sạp, mỗi chuyến một phiếu, mỗi phiếu nhiều dòng. Đây là việc nhập liệu lặp lại nhiều nhất của Admin.

**Chạm vào đâu.**

- Tại `resources/js/pages/crm/receipts/Form.vue`, nút **Điền từ ảnh hoặc tin nhắn** mở cùng luồng trong chat. Cho phép quay về phiếu, giữ các dòng đã có và hoàn tác lượt thêm trước khi sửa tiếp.
- Máy chủ: một đường dẫn `crm.*` mới nhận ảnh hoặc chữ, trả về danh sách dòng nháp. Không tạo phiếu, không ghi cơ sở dữ liệu.
- Danh mục gửi kèm cho AI để khớp tên: tên sản phẩm, quy cách và hệ số, tên nhà cung cấp, tên sạp.

**Quy tắc.**

- Tên không khớp chắc với danh mục thì để trống ô đó và đánh dấu, không tự tạo sản phẩm hay nhà cung cấp mới.
- Giữ luật của plan 4.1. Mỗi cặp sản phẩm và nhà cung cấp chỉ có một dòng. Chỉ tự gộp các dòng cùng quy cách trong một nguồn và báo rõ cho Admin. Chặn khi trùng dòng đã có trên phiếu, sai vựa hoặc nguồn nhắc đến nhiều vựa.
- AI không điền giá báo và giá vốn. Giá bán mặc định: không điền ở bản đầu (xem câu hỏi 3 bên dưới).
- Ảnh gửi đi không lưu lại trên máy chủ sau khi đọc xong.

**Quyền riêng tư khi đọc phiếu.** Bản mẫu đọc chữ tiếng Việt từ ảnh ngay trên thiết bị. Nếu sau này dùng dịch vụ AI bên ngoài, phải xác định trước phần ảnh, văn bản và danh mục được phép gửi. Ảnh hoặc tin nhắn gốc có thể chứa giá và thông tin cá nhân. Cho Admin loại bỏ phần thừa trước khi gửi.

**Rủi ro.**

- Chữ viết tay, tên gọi tắt, tiếng lóng ở chợ có thể đọc sai. Chặn bằng bước soát bắt buộc và đánh dấu dòng không chắc.
- Nếu đọc sai nhiều thì sửa còn lâu hơn gõ tay. Vì vậy phải thử với giấy thật trước khi viết mã (mục 5, bước 0).

**Cần chủ dự án trả lời.**

1. Với hai nguồn đã đề xuất là ảnh và tin nhắn sao chép, những mẫu giấy, ảnh chụp màn hình và cách viết tắt nào thường gặp nhất?
2. Mỗi ngày khoảng bao nhiêu phiếu, mỗi phiếu bao nhiêu dòng?
3. Có muốn AI gợi ý giá bán mặc định theo giá của lần nhập gần nhất không? (Phần này thật ra không cần AI, chỉ cần tra lần nhập trước.)

### H2. Cảnh báo bất thường

**Việc hệ thống làm.** Mỗi khi sạp nhập giá báo hoặc chốt ca, máy chủ so với mức thường lệ và báo cho Admin những điểm lạ:

| Điểm soi | So với gì | Dữ liệu sẵn có |
|---|---|---|
| Giá báo thấp | Giá bán thực tế bình quân của chính lô đó; giá báo cùng sản phẩm của sạp khác trong ngày; giá báo các lần trước của sạp | `Lot`, `SaleLine`, `ReceiptLine` |
| Hao hụt cao | Tỷ lệ hao hụt thường lệ của sạp và của sản phẩm | `ShiftCount`, báo cáo Hao hụt |
| Chi trong ca lạ | Mức chi thường lệ theo loại chi của sạp | `ShiftExpense` |
| Sửa đơn, đảo thu nợ nhiều | Số lần thường lệ trong một ca | `Sale`, `DebtCollection`, nhật ký thao tác |

**Vì sao đáng làm.** Lợi nhuận đầu mối = (giá báo − giá vốn) × số lượng thực nhận, mà giá báo do sạp tự nhập sau khi bán. Sạp báo giá thấp thì đầu mối mất tiền trực tiếp, và hiện Admin phải tự nhìn từng dòng mới thấy.

**Phần nào là AI.** Phần phát hiện là quy tắc và thống kê thường, không cần mô hình ngôn ngữ, chạy được không tốn tiền gọi AI. AI chỉ dùng để viết lời giải thích gọn bằng tiếng Việt trong bản tóm tắt H3. Có thể làm H2 mà không bật AI.

**Chạm vào đâu.** Một dịch vụ mới cạnh `TodoService`; thêm nhóm "Cần xem" ở trang Tổng quan; thông báo qua `Notifier::wholesaler`. Sạp không thấy các cảnh báo này.

**Rủi ro.**

- Báo nhầm nhiều thì Admin sẽ bỏ qua. Cần ngưỡng chỉnh được ở trang Cài đặt và vài tuần dữ liệu thật để đặt ngưỡng.
- Cảnh báo là gợi ý để xem lại, không phải kết luận sạp gian lận. Sạp được quyền có lãi; lời văn phải trung tính.

**Cần chủ dự án trả lời.**

1. Sạp báo giá thấp có phải mối lo thật không, hay hai bên đã có cách thống nhất giá ngoài hệ thống?
2. Chênh bao nhiêu thì coi là lạ: theo phần trăm, hay theo số tiền mỗi đơn vị?
3. Ngoài chủ đầu mối, nhân viên đầu mối nào được thấy cảnh báo?

### H3. Bản tóm tắt hằng ngày

**Việc AI làm.** Mỗi ngày một lần, máy chủ gom số liệu đã tính sẵn rồi nhờ AI viết một đoạn ngắn bằng tiếng Việt cho chủ đầu mối: doanh thu và lợi nhuận từng sạp so với hôm trước, phiếu thiếu giá báo, lô tồn quá hạn, các cảnh báo của H2. Gửi qua thông báo đẩy của CRM (mục 2.44 trong tệp tiến độ) và lưu để xem lại.

**Chạm vào đâu.**

- Số liệu lấy từ `MetricsService`, `ReportBuilder`, `HubProfitService`, `TodoService`. Không viết câu truy vấn mới cho AI.
- Một lệnh `market:*` mới trong `routes/console.php`, tự kiểm giờ theo trang Cài đặt như các lệnh nhắc hiện có.
- Bảng `market_notification_dispatches` hiện chỉ chống gửi trùng cho phiếu và ca; bản tóm tắt cần thêm loại chủ thể "ngày".

**Quy tắc.** Mọi con số trong bản tóm tắt do máy chủ đưa vào, AI chỉ sắp câu. Bản tóm tắt kèm liên kết tới trang báo cáo gốc để đối chiếu. AI lỗi thì gửi bản dạng bảng số không có lời văn.

**Dữ liệu rời máy chủ.** Tên sạp, tên sản phẩm, số tổng hợp theo sạp và sản phẩm, gồm cả lợi nhuận đầu mối (tức có giá vốn ở dạng tổng). Không gửi tên khách.

**Cần chủ dự án trả lời.**

1. Gửi lúc mấy giờ? Ca mang tên một ngày và sạp thường chốt ca buổi sáng, nên có hai lựa chọn: một giờ cố định, hoặc ngay khi sạp cuối cùng chốt ca.
2. Chấp nhận để số lợi nhuận đầu mối rời máy chủ không? Nếu không, bản tóm tắt chỉ nói về doanh thu sạp và các việc cần làm.

### H4. Trợ lý kinh doanh trong bong bóng chat

Admin mở bong bóng ở góc phải bên dưới để xem nhanh tình hình kinh doanh ngay trên trang đang làm. Câu trả lời có thể gồm số tiền, số đơn, lượng bán, biểu đồ theo ngày và xếp hạng sản phẩm. Bấm một mặt hàng để xem doanh số theo vựa hoặc hỏi tiếp “Còn vựa A2 thì sao?”.

H4 nhận câu hỏi và yêu cầu thao tác. Người dùng cũng có thể bấm **Công cụ** để tìm theo nghiệp vụ. Mỗi kết quả thống kê cần ghi kỳ, vựa, đơn vị và thời điểm cập nhật. Một yêu cầu có thể gồm nhiều việc, ví dụ “Thêm sản phẩm Su su, bịch 10 kg rồi lập phiếu A1 8 bịch Đà Lạt”. Chỉ dùng sản phẩm mới sau khi tạo thành công. Nếu dừng ở bước tiếp theo thì giữ sản phẩm và báo đúng trạng thái phiếu.

| Loại công cụ | Cách dùng |
|---|---|
| Tra cứu | Máy chủ trả ngay số liệu hoặc danh sách đã lọc theo quyền. |
| Soạn phiếu | H1 đọc phần nguồn do admin cung cấp. Các dòng chưa tạo chứng từ cho đến khi xác nhận lưu. |
| Thay đổi có xác nhận | Thêm, sửa danh mục, quản lý phiếu, đổi giá, điều chỉnh kho, xác nhận tiền nộp ca hoặc đánh dấu khoản nhà cung cấp đã trả. Máy chủ kiểm lại trước khi ghi. |
| Mở trang chuyên trách | Đưa người có quyền đến trang tài khoản, nhân viên, phân quyền hoặc ngân hàng. Giữ mật khẩu, khóa và thao tác bảo mật ở trang đó. |

CRM chỉ xem phần giao dịch bán, trả hàng và thu nợ khách của vựa. Đánh dấu nhà cung cấp đã được trả là thao tác ghi nhận theo phiếu, không chuyển tiền. Xem [quy tắc xác nhận và danh sách các nhóm](THIET_KE_AI_H4_H1.md).

| Câu hỏi mẫu | Lấy từ đâu | Quyền cần có |
|---|---|---|
| "Doanh số hôm nay thế nào? Có bao nhiêu đơn?" | `StallReportService::summarize`, tổng và chi tiết từng vựa | Báo cáo doanh thu sạp |
| "Top 5 sản phẩm bán chạy tuần này" | `StallReportService::byProduct`, xếp theo doanh thu hoặc lượng bán cùng đơn vị | Báo cáo doanh thu sạp |
| "Cà chua bán được bao nhiêu kg ở A1?" | `StallReportService::byProduct` cho các ca của A1 trong kỳ | Báo cáo doanh thu sạp |
| "Doanh số 7 ngày qua" | `StallReportService::summarize` theo ngày bán | Báo cáo doanh thu sạp |
| "Hôm nay cần xử lý việc gì?" | `TodoService`, nhóm ca và phiếu đến hạn theo quyền | Ca và chốt ca, phiếu nhập hàng |
| "Lô nào tồn lâu?" | Tồn trên sổ và ngày nhận của từng lô | Tồn kho |
| "Sạp nào chưa chốt hôm nay?" | `TodoService` (ca đến hạn chưa chốt) | Ca và chốt ca |
| "Ca nào chưa xác nhận?" | `TodoService` (ca chưa xác nhận) | Ca và chốt ca |
| "Cô Ba nợ bao nhiêu?" | Sổ nợ khách sỉ của sạp | Khách của sạp |
| "Chú Tư thiếu bao nhiêu tiền?" | Sổ nợ khách sỉ, hoặc công nợ nhà cung cấp nếu chú Tư là nhà cung cấp | Khách của sạp; Nhà cung cấp (cần quyền giá vốn) |
| "Mình còn nợ anh Năm bao nhiêu?" | `PayableService` | Nhà cung cấp, quyền giá vốn |
| "Phiếu nào chưa có giá báo?" | `TodoService` (phiếu thiếu giá báo) | Phiếu nhập hàng |
| "Sạp A1 còn bao nhiêu cà chua?" | Tồn kho theo sạp và sản phẩm | Tồn kho |
| "Hôm nay sạp A2 bán được bao nhiêu?" | `StallReportService` | Báo cáo doanh thu sạp |
| "Tuần này đầu mối lời bao nhiêu?" | `HubProfitService` | Lợi nhuận đầu mối, quyền giá vốn |

**Cách chạy đề nghị ở mức 1 cho báo cáo và thao tác có cấu trúc**

1. Người dùng gõ câu hỏi.
2. Máy chủ chọn nhóm công cụ phù hợp với câu hỏi, quyền và vựa. Mô hình đề xuất tên công cụ và tham số. Không chấp nhận SQL hoặc URL do mô hình tạo.
3. Máy chủ phân giải tên và mã, kiểm tra dữ liệu theo đặc tả và `CrmAccess`. Công cụ đọc trả số trực tiếp vào giao diện. Công cụ thay đổi trả bản xem trước kèm tác động và đối tượng.
4. Nếu người dùng xác nhận, kiểm tra lại quyền và trạng thái chứng từ, chống ghi trùng và dùng dịch vụ nghiệp vụ hiện có. Chỉ báo thành công khi đã nhận kết quả ghi. Lưu nhật ký cho mỗi bước đã thực hiện.

Hệ quả của cách này:

- Máy chủ không gửi kết quả báo cáo cho mô hình. Câu người dùng gõ vẫn có thể chứa tên hoặc số tiền.
- Máy chủ tính và hiển thị số theo cùng quy tắc với báo cáo. Khi so sánh cùng giờ, cần lọc giao dịch đến đúng mốc ở cả hai ngày. Ẩn tỷ lệ nếu thiếu dữ liệu đối chiếu hoặc mẫu số bằng 0.
- Chỉ gửi mô tả những công cụ cần cho lượt hiện tại. Cần đo số lượt, độ trễ và chi phí của cả chuỗi công việc.
- Giới hạn: chatbot không viết được nhận xét, không trả lời được câu cần ghép nhiều báo cáo ("vì sao tuần này sạp A1 lời ít hơn?"). Câu ngoài bộ hàm thì chatbot nói rõ là chưa tra được và gợi ý các câu hỏi mẫu, không đoán.

**Mức 2, để sau và cần quyết riêng.** Gửi cả kết quả tra cứu cho AI để trả lời tự do, so sánh, nhận xét. Đổi lại giá vốn, tên khách và số nợ rời máy chủ, và có rủi ro AI diễn giải sai con số.

**Quy tắc.**

- **Trùng tên.** Khách sỉ là riêng của từng sạp, nên "chú Tư" có thể là nhiều người ở nhiều sạp, và có thể trùng tên một nhà cung cấp. Chatbot liệt kê mọi kết quả khớp (tên, sạp, là khách của sạp hay nhà cung cấp, số nợ) để người dùng chọn, không tự đoán.
- **Từ xưng hô.** Tên lưu trong CRM có thể là "Tư" hoặc "Chú Tư". Tìm theo cả cụm trước, không ra thì bỏ từ xưng hô (chú, cô, anh, chị, bà, ông) rồi tìm lại.
- **Thẻ kết quả ghi rõ đang trả lời cái gì**, ví dụ "Nợ của khách Cô Ba, sạp A1, tính đến 12/12/2026". Nhờ vậy AI hiểu sai câu hỏi thì người dùng thấy ngay.
- **Phân quyền.** Tách quyền xem và quyền thao tác. Kiểm quyền giá vốn trên từng trường, phạm vi vựa trên từng bản ghi. Chỉ cung cấp công cụ phù hợp với tài khoản hiện tại.
- **Hỏi nối tiếp** ("còn sạp A2 thì sao?"): gửi kèm vài câu hỏi trước và hàm đã chọn, không gửi kết quả.
- **Khi AI tắt hoặc lỗi:** ô này vẫn tìm được theo tên khách, nhà cung cấp, sạp, sản phẩm và hiện thẻ tóm tắt. Phần tìm theo tên không cần AI.

**Chạm vào đâu.**

- Đặt bong bóng chat trong `resources/js/components/crm/shell`. Khung chat nổi phía trên nút, giữ nguyên chiều rộng trang và vị trí cuộn. Thu nhỏ vẫn giữ hội thoại và phiếu đang soạn trong phiên.
- Máy chủ chọn công cụ từ danh sách cố định, dùng lại các quy tắc và dịch vụ CRM. Tách việc soạn đề xuất khỏi việc xác nhận. Kiểm tra đầu vào, quyền, phiên bản chứng từ và nhật ký theo từng công cụ.

**Dữ liệu dự kiến gửi ở mức 1.** Chỉ gửi câu hỏi, thông tin ngữ cảnh cần thiết, tên các sạp được xem và mô tả hàm đã cho phép. Nội dung do người dùng gõ có thể chứa thông tin riêng. Ảnh và tin nhắn lập phiếu đi theo luồng H1.

**Rủi ro.**

- AI chọn nhầm hàm hoặc nhầm người. Chặn bằng thẻ kết quả ghi rõ đối tượng và bằng bước chọn khi trùng tên.
- Người dùng hỏi câu ngoài bộ hàm nhiều lần sẽ thấy chatbot kém. Vì vậy bộ hàm đầu tiên phải lấy từ câu hỏi thật (câu 1 bên dưới).

**Cần chủ dự án trả lời.**

1. Liệt kê 20 đến 30 câu thật sự hay hỏi nhất trong ngày. Bộ hàm đầu tiên làm theo danh sách này.
2. "Chú Tư thiếu bao nhiêu tiền" là khách nợ sạp, hay nhà cung cấp mà đầu mối còn nợ, hay cả hai tùy người?
3. Những thao tác nào được phép xác nhận ngay trong chat và những thao tác nào cần chuyển sang màn hình CRM? Có cần nhận xét tự do ở mức 2 không?
4. Nhân viên đầu mối có được dùng chatbot không, hay chỉ chủ đầu mối?
5. Có cần lưu lại lịch sử hỏi đáp không? Đề nghị: không lưu nội dung, chỉ đếm số lượt để đặt trần chi phí.

### H5. Sạp nói để lên đơn

**Việc AI làm.** Ở màn Bán hàng, nhân viên sạp bấm nút rồi nói "chị Lan ba bịch cải thảo giá một trăm hai, hai thùng cà chua giá hai trăm rưỡi, ghi nợ". Điện thoại chuyển giọng nói thành chữ, máy chủ nhờ AI đổi chữ thành đơn nháp (khách, sản phẩm, quy cách, số lượng, giá, cách trả). Sạp soát ở màn xem lại đơn rồi mới bấm bán.

**Chạm vào đâu.** `app_sap/lib/features/sell/`, thêm thư viện nhận giọng nói; một đường dẫn mới ở `/api/v1`. Lô vẫn theo luật hiện tại: app gợi ý lô cũ trước, sạp đổi được.

**Rủi ro.**

- Chợ ồn, giọng vùng miền, cách đọc giá tắt ("trăm hai", "hai rưỡi"): chưa biết độ chính xác, phải thử tại sạp.
- Cần mạng, trong khi app đang bán được khi mất mạng. Lúc mất mạng nút này phải ẩn.
- Việc lớn: động tới cả app lẫn máy chủ, và phải qua vòng phát hành APK.

**Cần chủ dự án trả lời.** Sạp có thấy bấm chọn hiện nay là chậm không? Nếu bấm đã đủ nhanh thì bỏ hướng này.

### H6. Gợi ý lượng nhập, giá bán, rủi ro nợ

Gợi ý lượng nhập ngày mai cho từng sạp, giá bán mặc định, và chấm mức rủi ro nợ của khách sỉ. Đây là bài toán dự báo trên số liệu lịch sử, không phải việc của mô hình ngôn ngữ. Hệ thống mới chạy từ tháng 12/2026 nên chưa có dữ liệu; rau củ lại theo mùa và theo dịp Tết. Xem lại sau khi có ít nhất vài tháng số liệu thật.

### H7. Đọc ảnh, video nhận hàng

Đếm thùng hoặc chấm chất lượng rau từ ảnh sạp chụp lúc nhận hàng. Không nên làm: đếm hàng xếp chồng qua ảnh không đáng tin, chất lượng rau khó chấm qua ảnh, video tới 200 MB thì tốn kém khi phân tích, mà sai ở đây dẫn tới tranh cãi giữa đầu mối và sạp.

---

## 4. Chi phí và hạ tầng

- **Trả theo lượt gọi.** Tiền tính theo độ dài nội dung gửi đi và nhận về; lượt có ảnh tốn hơn lượt chỉ có chữ. Chưa có con số: phải đo ở bước 0 rồi nhân với số phiếu mỗi ngày (H1), số câu hỏi mỗi ngày (H4) và số lần tóm tắt (H3, một lần mỗi ngày). H4 mức 1 là loại rẻ nhất vì mỗi lượt chỉ gửi một câu hỏi ngắn.
- **Không chạy mô hình trên VPS.** Máy có 3,8 GB RAM và dùng chung với trang khác, nên chỉ gọi dịch vụ AI qua API.
- **Hàng đợi.** Lượt gọi AI chậm (vài giây đến vài chục giây) nên chạy qua hàng đợi `database` sẵn có đối với H3; H1 và H4 gọi trực tiếp và hiện trạng thái đang xử lý.
- **Nhà cung cấp AI.** Chưa chọn. Cần mô hình đọc được ảnh và tiếng Việt cho H1; H4 mức 1 chỉ cần hiểu câu hỏi tiếng Việt ngắn nên mô hình nhỏ có thể đủ. Chọn sau bước 0, dựa trên tỷ lệ đọc đúng và giá.

---

## 5. Thứ tự đề nghị

| Bước | Nội dung | Kết quả để quyết định |
|---|---|---|
| 0 | Thử ngoài hệ thống, hai việc: (a) chủ dự án liệt kê 20 đến 30 câu hay hỏi, cho AI chọn hàm tra cứu cho từng câu, đếm số câu chọn đúng; (b) lấy 10 đến 20 giấy giao hàng và tin nhắn thật, cho AI đọc cùng danh mục thật, đếm số dòng đúng | Tỷ lệ đúng và giá mỗi lượt của H4 và H1. Thấp ở hướng nào thì bỏ hướng đó |
| 1 | H4 tra cứu, báo cáo và công nợ theo quyền | So khớp với báo cáo, kiểm tra phạm vi vựa và trường giá vốn |
| 2 | H4 quản lý danh mục và H1 lập phiếu trong chat | Đo thời gian soạn phiếu và kiểm tra tên trùng, sửa sai, hủy trước xác nhận, gửi lặp |
| 2b | Mở lần lượt công cụ kho, công nợ nhà cung cấp và ca bán | Kiểm tra quyền, số tiền, tác động lên tồn, nhật ký, tình huống dữ liệu đã đổi |
| 3 | H2 bằng quy tắc, chưa cần AI; song song gom dữ liệu thật để đặt ngưỡng | Số cảnh báo đúng trên tổng số cảnh báo |
| 4 | H3 | Chủ đầu mối có đọc bản tóm tắt hằng ngày không |
| Sau | H4 mức 2, H5, H6 | Xem lại khi có dữ liệu và ý kiến của người dùng |

Đề xuất thử H4 trước để kiểm tra số liệu trả về có khớp báo cáo và giúp Admin giảm số lần mở Tổng quan. Đo riêng thời gian lập phiếu H1 từ ảnh và tin nhắn đã sao chép. Hai chức năng dùng chung giao diện chat và có thể bật riêng.

---

## 6. Các điểm chủ dự án cần quyết

1. Có làm hay không, và bắt đầu từ hướng nào.
2. Dữ liệu nào được phép gửi tới dịch vụ AI bên ngoài: câu hỏi người dùng gõ, có thể chứa tên người (H4 mức 1); danh mục và ảnh giấy giao hàng (H1); số tổng hợp có lợi nhuận đầu mối (H3); giá vốn, tên khách, số nợ theo từng câu hỏi (H4 mức 2).
3. Ngân sách mỗi tháng cho AI, để đặt trần số lượt gọi.
4. Các câu hỏi riêng của H1, H2, H3, H4, H5 ở mục 3.
