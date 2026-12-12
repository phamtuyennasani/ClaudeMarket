# Đề xuất nâng cấp: áp dụng AI vào hệ thống CRM chợ đầu mối

- **Ngày viết:** 12/12/2026.
- **Cập nhật 12/12/2026:** viết lại H4 thành chatbot tra cứu trên CRM theo đề xuất của chủ dự án; đưa H4 lên nhóm làm trước.
- **Tình trạng:** đề xuất, **chưa duyệt**, chưa viết dòng mã nào. Không thuộc phạm vi đã thống nhất trong `PLAN_CRM_FLUTTER_V2.md`.
- **Căn cứ:** plan V2, `TIEN_DO_CRM.md` và cấu trúc mã ở `backend/`, `app_sap/` ngày 12/12/2026. Chưa thử mô hình AI nào với dữ liệu thật, nên mọi nhận định về độ chính xác và chi phí dưới đây là dự đoán cần kiểm ở bước thử (mục 5).
- **Hiện trạng:** hệ thống chưa dùng AI ở đâu. `composer.json`, `package.json`, `pubspec.yaml` không có thư viện AI, nhận giọng nói hay đọc chữ trong ảnh.

---

## 1. Tóm tắt

Có bảy hướng. Ba nhóm đáng làm trước là **H4** (chatbot tra cứu, đỡ phải vào từng trang rồi lọc; do chủ dự án đề xuất), **H1** (đỡ công nhập liệu hằng ngày của Admin) và **H2 + H3** (soi đúng chỗ đầu mối dễ mất tiền là giá báo và hao hụt).

| Mã | Việc AI làm | Ai lợi | Cỡ việc | Dùng được ngay? | Đề nghị |
|---|---|---|---|---|---|
| H1 | Điền sẵn phiếu nhập từ ảnh giấy giao hàng hoặc tin nhắn dán vào | Admin | Vừa | Có | Làm trước |
| H2 | Cảnh báo giá báo, hao hụt, chi trong ca, đảo thu nợ bất thường | Admin | Vừa | Cần vài tuần dữ liệu thật | Làm trước, cùng H3 |
| H3 | Bản tóm tắt hằng ngày bằng tiếng Việt, gửi qua thông báo đẩy | Admin | Nhỏ | Có | Làm trước, cùng H2 |
| H4 | Chatbot tra cứu trên CRM: "sạp nào chưa chốt hôm nay?", "cô Ba nợ bao nhiêu?" | Admin | Vừa (mức 1) | Có | Làm trước |
| H5 | Sạp nói để lên đơn | Sạp | Lớn | Phải thử ở chợ thật | Để sau |
| H6 | Gợi ý lượng nhập, giá bán mặc định, chấm rủi ro nợ khách sỉ | Admin, sạp | Lớn | Chưa, cần vài tháng dữ liệu | Để sau |
| H7 | Đọc ảnh, video nhận hàng để đếm thùng, chấm chất lượng | Admin | Lớn | Không | Không nên làm |

---

## 2. Nguyên tắc chung cho mọi hướng

1. **AI không ghi sổ.** AI chỉ soạn nháp hoặc diễn giải. Tiền, tồn, lợi nhuận vẫn do máy chủ tính như hiện nay; thao tác vào sổ phải có người bấm xác nhận.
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

**Việc AI làm.** Ở trang lập phiếu nhập, Admin chụp giấy giao hàng của nhà cung cấp hoặc dán tin nhắn (ví dụ "A1: cải thảo 50 bịch, cà chua 30 thùng anh Tư"). AI đọc và điền sẵn các dòng: sản phẩm, nhà cung cấp, quy cách nhập, số lượng. Admin soát, sửa, nhập giá bán mặc định rồi lưu nháp hoặc gửi như bình thường.

**Vì sao đáng làm.** Theo plan mục 4, mỗi ngày Admin lập phiếu cho từng sạp, mỗi chuyến một phiếu, mỗi phiếu nhiều dòng. Đây là việc nhập liệu lặp lại nhiều nhất của Admin.

**Chạm vào đâu.**

- CRM: `resources/js/pages/crm/receipts/Form.vue` thêm nút "Điền từ ảnh hoặc tin nhắn" và trạng thái "dòng do AI điền, chưa soát".
- Máy chủ: một đường dẫn `crm.*` mới nhận ảnh hoặc chữ, trả về danh sách dòng nháp. Không tạo phiếu, không ghi cơ sở dữ liệu.
- Danh mục gửi kèm cho AI để khớp tên: tên sản phẩm, quy cách và hệ số, tên nhà cung cấp, tên sạp.

**Quy tắc.**

- Tên không khớp chắc với danh mục thì để trống ô đó và đánh dấu, không tự tạo sản phẩm hay nhà cung cấp mới.
- Giữ luật của plan 4.1: trong một phiếu, cùng sản phẩm cùng nhà cung cấp chỉ một dòng. AI đọc ra hai dòng trùng thì gộp và báo cho Admin.
- AI không điền giá báo và giá vốn. Giá bán mặc định: không điền ở bản đầu (xem câu hỏi 3 bên dưới).
- Ảnh gửi đi không lưu lại trên máy chủ sau khi đọc xong.

**Dữ liệu rời máy chủ.** Ảnh hoặc đoạn chữ Admin đưa vào, cùng danh mục tên sản phẩm, quy cách, nhà cung cấp, sạp. Không có giá vốn, không có dữ liệu khách.

**Rủi ro.**

- Chữ viết tay, tên gọi tắt, tiếng lóng ở chợ có thể đọc sai. Chặn bằng bước soát bắt buộc và đánh dấu dòng không chắc.
- Nếu đọc sai nhiều thì sửa còn lâu hơn gõ tay. Vì vậy phải thử với giấy thật trước khi viết mã (mục 5, bước 0).

**Cần chủ dự án trả lời.**

1. Hiện Admin biết hàng về qua đâu: giấy viết tay, tin nhắn chữ, ảnh gửi qua Zalo, hay gọi điện? Nếu chủ yếu là gọi điện thì H1 không giúp được nhiều.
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

### H4. Chatbot tra cứu trên CRM

Viết lại ngày 12/12/2026 theo đề xuất của chủ dự án: một chatbot ngay trong CRM để hỏi thông tin đang có trong CRM, đỡ phải vào từng trang chi tiết rồi lọc.

**Việc chatbot làm.** Người dùng CRM gõ một câu, chatbot trả ngay con số kèm liên kết tới trang chi tiết đã lọc sẵn. Chatbot chỉ tra cứu, không thao tác: không chốt ca thay, không đánh dấu đã trả, không sửa gì.

| Câu hỏi mẫu | Lấy từ đâu | Quyền cần có |
|---|---|---|
| "Sạp nào chưa chốt hôm nay?" | `TodoService` (ca đến hạn chưa chốt) | Ca và chốt ca |
| "Ca nào chưa xác nhận?" | `TodoService` (ca chưa xác nhận) | Ca và chốt ca |
| "Cô Ba nợ bao nhiêu?" | Sổ nợ khách sỉ của sạp | Khách của sạp |
| "Chú Tư thiếu bao nhiêu tiền?" | Sổ nợ khách sỉ, hoặc công nợ nhà cung cấp nếu chú Tư là nhà cung cấp | Khách của sạp; Nhà cung cấp (cần quyền giá vốn) |
| "Mình còn nợ anh Năm bao nhiêu?" | `PayableService` | Nhà cung cấp, quyền giá vốn |
| "Phiếu nào chưa có giá báo?" | `TodoService` (phiếu thiếu giá báo) | Phiếu nhập hàng |
| "Sạp A1 còn bao nhiêu cà chua?" | Tồn kho theo sạp và sản phẩm | Tồn kho |
| "Hôm nay sạp A2 bán được bao nhiêu?" | `StallReportService` | Báo cáo doanh thu sạp |
| "Tuần này đầu mối lời bao nhiêu?" | `HubProfitService` | Lợi nhuận đầu mối, quyền giá vốn |

**Cách chạy đề nghị (mức 1): AI chỉ hiểu câu hỏi, máy chủ trả số.**

1. Người dùng gõ câu hỏi.
2. Máy chủ gửi cho AI: câu hỏi, tên các sạp, và danh sách hàm tra cứu mà người này được phép dùng. AI trả về tên hàm và tham số (tên người, sạp, sản phẩm, khoảng ngày). AI không viết SQL và không thấy dữ liệu.
3. Máy chủ kiểm quyền theo `CrmAccess`, tìm tên bằng cột `search_name` sẵn có (đã bỏ dấu), chạy hàm rồi tự vẽ kết quả thành thẻ hoặc bảng trong khung chat, kèm nút "Mở trang chi tiết".

Hệ quả của cách này:

- Số nợ, doanh thu, giá vốn **không rời máy chủ**. Thứ gửi ra ngoài chỉ là câu người dùng gõ.
- AI **không thể bịa số**, vì AI không viết ra con số nào; số do máy chủ tính như các trang hiện có.
- Mỗi lượt hỏi gửi đi rất ngắn nên rẻ và nhanh.
- Giới hạn: chatbot không viết được nhận xét, không trả lời được câu cần ghép nhiều báo cáo ("vì sao tuần này sạp A1 lời ít hơn?"). Câu ngoài bộ hàm thì chatbot nói rõ là chưa tra được và gợi ý các câu hỏi mẫu, không đoán.

**Mức 2, để sau và cần quyết riêng.** Gửi cả kết quả tra cứu cho AI để trả lời tự do, so sánh, nhận xét. Đổi lại giá vốn, tên khách và số nợ rời máy chủ, và có rủi ro AI diễn giải sai con số.

**Quy tắc.**

- **Trùng tên.** Khách sỉ là riêng của từng sạp, nên "chú Tư" có thể là nhiều người ở nhiều sạp, và có thể trùng tên một nhà cung cấp. Chatbot liệt kê mọi kết quả khớp (tên, sạp, là khách của sạp hay nhà cung cấp, số nợ) để người dùng chọn, không tự đoán.
- **Từ xưng hô.** Tên lưu trong CRM có thể là "Tư" hoặc "Chú Tư". Tìm theo cả cụm trước, không ra thì bỏ từ xưng hô (chú, cô, anh, chị, bà, ông) rồi tìm lại.
- **Thẻ kết quả ghi rõ đang trả lời cái gì**, ví dụ "Nợ của khách Cô Ba, sạp A1, tính đến 12/12/2026". Nhờ vậy AI hiểu sai câu hỏi thì người dùng thấy ngay.
- **Phân quyền.** Chatbot chỉ được gọi hàm của những chức năng người dùng có quyền xem; hàm có giá vốn chỉ dành cho người có quyền giá vốn; nhân viên đầu mối chỉ thấy sạp trong phạm vi của mình.
- **Hỏi nối tiếp** ("còn sạp A2 thì sao?"): gửi kèm vài câu hỏi trước và hàm đã chọn, không gửi kết quả.
- **Khi AI tắt hoặc lỗi:** ô này vẫn tìm được theo tên khách, nhà cung cấp, sạp, sản phẩm và hiện thẻ tóm tắt. Phần tìm theo tên không cần AI.

**Chạm vào đâu.**

- CRM: một nút ở khung trang (`resources/js/components/crm/shell`), mở ngăn kéo chat dùng `Drawer.vue`. CRM đã cài được thành ứng dụng nên dùng được trên điện thoại; muốn nói thay gõ thì dùng nút micro của bàn phím điện thoại, không cần làm thêm.
- Máy chủ: một đường dẫn `crm.*` mới và bộ hàm tra cứu, mỗi hàm bọc quanh một dịch vụ sẵn có (`TodoService`, `PayableService`, `StallReportService`, `HubProfitService`, tồn kho, sổ nợ khách). Bản đầu khoảng 8 đến 10 hàm.

**Dữ liệu rời máy chủ (mức 1).** Câu người dùng gõ (có thể chứa tên người), tên các sạp, tên và mô tả các hàm tra cứu. Không có số tiền, không có giá.

**Rủi ro.**

- AI chọn nhầm hàm hoặc nhầm người. Chặn bằng thẻ kết quả ghi rõ đối tượng và bằng bước chọn khi trùng tên.
- Người dùng hỏi câu ngoài bộ hàm nhiều lần sẽ thấy chatbot kém. Vì vậy bộ hàm đầu tiên phải lấy từ câu hỏi thật (câu 1 bên dưới).

**Cần chủ dự án trả lời.**

1. Liệt kê 20 đến 30 câu thật sự hay hỏi nhất trong ngày. Bộ hàm đầu tiên làm theo danh sách này.
2. "Chú Tư thiếu bao nhiêu tiền" là khách nợ sạp, hay nhà cung cấp mà đầu mối còn nợ, hay cả hai tùy người?
3. Mức 1 (chỉ tra cứu, trả thẻ số) đã đủ chưa, hay cần mức 2 (trả lời tự do, có nhận xét)?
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
| 1 | H4 mức 1 trên CRM, bộ hàm theo danh sách câu hỏi ở bước 0 | Sau một tuần: số câu chatbot trả được trên tổng số câu đã hỏi |
| 2 | H1 trên CRM | Admin lập phiếu nhanh hơn hay không, sau một tuần dùng |
| 3 | H2 bằng quy tắc, chưa cần AI; song song gom dữ liệu thật để đặt ngưỡng | Số cảnh báo đúng trên tổng số cảnh báo |
| 4 | H3 | Chủ đầu mối có đọc bản tóm tắt hằng ngày không |
| Sau | H4 mức 2, H5, H6 | Xem lại khi có dữ liệu và ý kiến của người dùng |

H4 đứng trước H1 vì giá trị của H4 đã được chủ dự án nêu trực tiếp, còn giá trị của H1 phụ thuộc vào câu hỏi 1 của H1 (Admin hiện biết hàng về qua đâu). Hai hướng không phụ thuộc nhau nên đổi thứ tự được.

---

## 6. Các điểm chủ dự án cần quyết

1. Có làm hay không, và bắt đầu từ hướng nào.
2. Dữ liệu nào được phép gửi tới dịch vụ AI bên ngoài: câu hỏi người dùng gõ, có thể chứa tên người (H4 mức 1); danh mục và ảnh giấy giao hàng (H1); số tổng hợp có lợi nhuận đầu mối (H3); giá vốn, tên khách, số nợ theo từng câu hỏi (H4 mức 2).
3. Ngân sách mỗi tháng cho AI, để đặt trần số lượt gọi.
4. Các câu hỏi riêng của H1, H2, H3, H4, H5 ở mục 3.
