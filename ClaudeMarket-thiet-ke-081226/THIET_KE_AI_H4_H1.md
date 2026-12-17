# Mầm, trợ lý AI của Nông Sản Số

**Ngày 17/12/2026 · [Mầm 3.0](../backend/docs/mam-v2.md) dùng Laravel AI SDK với API tương thích OpenAI và truy vấn chỉ đọc trong CRM.**

## Cấu hình trợ lý AI

Đăng nhập bằng tài khoản chủ CRM, vào **Cài đặt → Mầm · Trợ lý AI**. Nhập **Base URL** của API Chat Completions, **API key** và **Model** có khả năng gọi công cụ. CRM ghép thêm `/chat/completions`. Khi dùng Beeknoee, [tài liệu API](https://platform.beeknoee.com/docs/chat-completions) hướng dẫn dùng `https://platform.beeknoee.com/v1`. Có thể thay địa chỉ và model của một dịch vụ tương thích khác. Nếu đổi địa chỉ, cần nhập lại khóa.

- **Thử kết nối** gửi một câu kiểm tra về doanh thu hôm nay và kiểm tra lời gọi hàm do mô hình chọn. Bước này không tra số liệu hay thay đổi cấu hình.
- **Kiểm tra và lưu** cũng chạy phép thử. Nếu thành công, CRM lưu cấu hình đã mã hóa và kích hoạt bong bóng. Nếu lỗi, cấu hình đang dùng được giữ nguyên. Cả hai nút có thể phát sinh phí của nhà cung cấp.
- **Ngắt kết nối** xóa khóa đã lưu, giữ tên model và địa chỉ để cấu hình lại sau.
- Mặc định `MARKET_REPORT_ASSISTANT` chỉ bật tại `APP_ENV=local`. Khi chưa có cấu hình lưu trong CRM, máy chủ đọc `AI_BASE_URL`, `AI_API_KEY` và `AI_MODEL`. Cấu hình lưu từ giao diện được ưu tiên và được mã hóa bằng `APP_KEY` tại `storage/app/private/crm/assistant.enc`. Cần giữ tệp và khóa ứng dụng khi di chuyển máy chủ.
- Dịch vụ từ xa cần HTTPS và địa chỉ IPv4 công khai. Trong môi trường local có thể dùng HTTP với `localhost` hoặc `127.0.0.1`. API nhận [lời gọi công cụ theo chuẩn Chat Completions](https://developers.openai.com/api/docs/guides/function-calling/), với `tool_choice=required`. Mầm 3.0 có thể đọc tối đa bốn bảng độc lập trong một lượt hoặc phân tích nguyên nhân qua tối đa năm lượt chọn công cụ, sau đó có thêm tối đa một lượt viết lời nhận xét. Mỗi thay đổi cần bản xem trước riêng và xác nhận của chủ CRM. Mô hình cần hỗ trợ ảnh trong tin nhắn cùng với gọi công cụ để đọc phiếu chụp.

[Bộ kiểm thử tích hợp SDK](../backend/tests/Feature/Crm/AssistantSdkTest.php) đối chiếu danh sách và tham số các công cụ theo quyền, kiểm tra tiến độ, ngữ cảnh, giới hạn kết nối, phản hồi không đầy đủ và xác nhận thay đổi.

## Dùng trợ lý trong CRM

Mở bong bóng **Mầm** bằng tài khoản có quyền **Doanh thu vựa**. Mầm xưng “mình”, gọi bạn là “bạn” và gợi ý một bước tiếp theo khi cần. [Lời nhắc cho mô hình](../backend/app/Services/Crm/AssistantVoice.php) tách chế độ trò chuyện, trích phiếu và thử kết nối. [Danh sách nút gợi ý](../backend/app/Services/Crm/AssistantTools.php) do CRM giới hạn theo quyền. Nút chỉ mở danh sách hoặc bản soạn để bạn kiểm tra. Mô hình chọn chủ đề cho `crm_reply`. Với chủ đề ngoài CRM, máy chủ bỏ câu trả lời do mô hình đề xuất, nhắc phạm vi hỗ trợ và không đưa nội dung đó vào lịch sử. Mô hình vẫn có thể phân loại sai.

| Bạn muốn làm gì | Cách thực hiện |
| --- | --- |
| Bắt đầu ngày làm việc | Bấm **Xem việc cần xử lý**. Chọn nhóm phiếu hoặc ca còn việc để xem danh sách ngay trong chat. Các nút tra danh sách này không gọi thêm AI. |
| Nhờ hướng dẫn | Hỏi “Mầm ơi, chốt ca thay vựa cần kiểm tra gì?”. Với tài khoản có quyền, Mầm có thể gợi ý mở **Kiểm kê và chốt ca thay vựa**. Bạn chọn ca, đối chiếu từng lô và khoản chi rồi xem trước. |
| Viết tin nhắn | Nhờ Mầm soạn lời nhắc thanh toán hoặc hỏi hàng để dán sang Zalo. Bấm **Sao chép nội dung** rồi tự chọn người nhận. Thao tác này không gửi tin. |
| Lập phiếu nhập | Chọn **Lập phiếu** rồi dán tin nhắn Zalo, Telegram hoặc chọn, dán hay thả một ảnh. Có thể ghi thêm vựa nhận. Ứng dụng không đăng nhập hoặc đọc lịch sử các dịch vụ chat. |
| Soát phiếu | Mở **Đối chiếu** để xem nguồn. Kiểm tra ngày, vựa, từng mặt hàng, quy cách, số lượng và giá. Trường không khớp duy nhất cần chọn lại. Có thể chọn một nhà cung cấp cho các dòng không ghi tên, áp dụng cho các dòng ghi cùng tên hoặc tạo sản phẩm, nhà cung cấp mới ngay tại dòng. |
| Lưu phiếu | Chọn **Xem trước**. CRM kiểm tra dữ liệu, hiện tổng lượng quy đổi từng dòng và người nhận. Có thể sửa và xem lại. **Xác nhận lưu nháp** chỉ lưu nháp. Chọn **Gửi cho vựa** ngay dưới kết quả rồi duyệt riêng bước gửi. |
| Thêm sản phẩm, nhà cung cấp, khách | Nhắn yêu cầu hoặc chọn **Công cụ**. Soát các trường, kiểm tra quy cách và hệ số nếu là sản phẩm, sau đó xem trước và xác nhận lưu. |
| Gửi thông báo | Soạn cho các vựa cụ thể, kiểm tra tiêu đề, nội dung, danh sách vựa và số nhân viên. Chỉ **Xác nhận gửi** mới phát thông báo qua CRM. |
| Tra nhanh | Hỏi về sản phẩm, nhà cung cấp, khách, vựa, nhân viên, phiếu, đơn bán, hàng trả, công nợ nhà cung cấp, hộp thư, việc cần xử lý hoặc ca và phiếu quá hạn. Danh sách hiển thị tối đa 20 dòng. |
| Xử lý phiếu nhập | Tìm theo mã phiếu hoặc vựa. Sửa từng dòng, gửi, hủy, nhận hàng, xác nhận nhận thiếu, xóa dòng không về, nhập giá, ghi chi phí hoặc hoàn tất. Từng bước có bản xem trước riêng. |
| Kho và ca | Xem lô còn hàng, tồn lâu, tồn đã chốt và lịch sử điều chỉnh. Có thể đổi giá bán, điều chỉnh lượng theo quy cách lô, kiểm kê và chốt ca, xác nhận tiền bàn giao. |
| Công nợ | Xem sổ nợ của từng khách. Chọn phiếu và các nhà cung cấp đã trả đủ, soát số tiền CRM tính, ngày và hình thức trả. Muốn bỏ đánh dấu cần ghi lý do. Thao tác chỉ cập nhật sổ, không chuyển tiền. |
| Danh mục và nhân sự | Cập nhật sản phẩm, quy cách, nhà cung cấp, khách và vựa. Thêm, sửa, khóa, mở khóa, đặt lại mật khẩu cho nhân viên theo quyền. Phân quyền nhân viên thương lái khi chức năng này được bật. |
| Hệ thống | Xem hoặc đánh dấu thông báo đã đọc, xem lịch sử gửi, nhật ký và giao dịch. Quản lý tài khoản, hướng dẫn và thiết bị nhận thông báo. Chủ CRM có thể cấu hình AI, cài đặt chung và webhook SePay. |
| Báo cáo khác | Hỏi lợi nhuận thương lái, lãi theo lô, hao hụt hoặc tổng quan. Các báo cáo theo kỳ mặc định hiển thị rõ khoảng 7 ngày gần nhất nếu không chỉ định ngày. |

### Đọc tin Zalo có nhiều phần hàng

Chọn **Lập phiếu**, dán nội dung hoặc chọn ảnh chụp rồi gửi. Tên người nhắn và giờ trên bong bóng không dùng làm thông tin phiếu. Mầm đọc cả tin bổ sung và tách từng lượng đứng hai bên dấu cộng. Loại hàng là một phần của tên sản phẩm. Màu sơn và xe đi theo từng phần hàng. Tên sau mặt hàng được hiểu là nhà cung cấp nếu phù hợp với ngữ cảnh. Cách viết tắt đang dùng cho phiếu là “Su” cho su su và “b” cho bịch. Các dòng chưa xác định được nhà vườn, quy cách hoặc đơn vị cần được người lập phiếu bổ sung.

**Tách tên hàng và nhà cung cấp**

“Su”, “susu” và “su su” đều chỉ sản phẩm Su su. Với “Su Liên = 68b” và “Su Mai Cường = 76b”, Mầm lập hai dòng Su su với hai nhà cung cấp Liên và Mai Cường. “Su Liên = 12b VIP” là Su su VIP của Liên. “Su hào” vẫn là tên một sản phẩm khác.

Mầm giữ dấu tiếng Việt và đối chiếu tên hoặc mã với nhà cung cấp đang hoạt động. Tên “Liên” có thể khớp “Nhà vườn Liên” khi chỉ có một kết quả. Nếu có nhiều vườn trùng tên, chọn theo mã. Nếu tên hàng và tên vườn dễ nhầm, Mầm hỏi từng mục trước khi cho xem trước. Tên vườn, dấu sơn và xe không tự trở thành loại hàng.

**Khi Mầm cần hỏi lại**

Nếu yêu cầu có nhiều cách hiểu, Mầm hỏi một câu để chọn đúng nghiệp vụ. Chẳng hạn, khi bạn nhắn “xem nợ”, Mầm sẽ hỏi bạn muốn xem tiền khách còn nợ hay khoản phải trả cho nhà cung cấp.

Với phiếu từ ảnh hoặc tin nhắn, Mầm giữ những dòng đã đọc được và hỏi từng mục còn thiếu ngay trong chat. Bạn có thể bấm lựa chọn, trả lời vào ô chat hoặc bấm **Mở bản soạn** để chỉnh nhiều dòng. Câu trả lời áp dụng cho mục đang hỏi trên đúng dòng. Muốn tạm dừng, bấm **Hỏi việc khác**. Bản soạn vẫn mở lại được từ tin nhắn cũ trong tab này.

| Tin nhắn gốc | Cách bổ sung |
|---|---|
| “10 bịch su bói của vườn mới, xe P” | Mầm hỏi tên nhà vườn. Bạn nhắn “Vườn mới là Vườn E” hoặc chọn mã nhà cung cấp. Tên xe vẫn ở ghi chú. |
| “20 kết lớn + 30 kế trung” | Mầm giữ 20 kết lớn và hỏi quy cách cho phần 30. Bạn chọn đúng quy cách của sản phẩm trong danh mục. |
| “3 thùng giá 150k” | Nếu chưa rõ loại giá, nhắn “Giá bán 150 nghìn mỗi thùng” hoặc chọn **Bổ sung giá sau**. Không có giá trong nguồn thì Mầm bỏ qua. |
| Số lượng bị mờ hoặc khác phần trích | Đối chiếu ảnh hoặc tin gốc rồi nhập số lượng cho riêng phần đang hỏi. |

Khi bạn chọn từ danh mục, CRM xử lý tại chỗ. Nếu cần AI hiểu câu trả lời tự nhiên, CRM chỉ gửi câu trả lời đó kèm hướng dẫn cho mục đang hỏi. Ảnh, các dòng còn lại và danh mục ở lại CRM. Nếu có nhiều khả năng hoặc chưa khớp, mục đó vẫn để trống. Tên mới có thể dùng để mở bản thêm sản phẩm hoặc nhà cung cấp nếu có quyền. Vẫn cần xem trước và xác nhận riêng.

**Trí nhớ của Mầm**

Khi lập phiếu nhập từ ảnh hoặc tin nhắn, chủ CRM có thể trả lời câu hỏi trong chat hoặc sửa trực tiếp trên bản soạn. Mặc định **Ghi nhớ cách gọi sau khi xác nhận lưu nháp** được bật. Bỏ chọn nếu chỉ muốn sửa cho phiếu này. Ở bước **Xem trước**, kiểm tra các mục Mầm sẽ ghi nhớ. Chỉ khi **Xác nhận lưu nháp** thành công, CRM mới lưu những lựa chọn đó cho riêng tài khoản của bạn. Hủy hoặc để sau không làm thay đổi trí nhớ.

Ví dụ, lần đầu bạn chọn “CTĐ” là Cà chua đỏ, “An B” là Nhà vườn An Bình và “kế trung” là Kết trung. Lần sau, với tin “CTĐ An B = 17 kế trung”, Mầm điền lại ba mục, lấy số lượng 17 từ tin mới và chỉ rõ những gì đã điền. Bạn có thể sửa và xác nhận để cập nhật cách hiểu cho lần sau.

- Mầm so khớp theo ngữ cảnh sản phẩm, nhà vườn và quy cách. Nếu tin bỏ trống quy cách, Mầm chỉ dùng quy cách đã xác nhận cho đúng cặp sản phẩm và nhà vườn. Cụm “vườn mới” cần khớp cả loại hàng và tên xe đã ghi nhận.
- Mầm sẽ hỏi lại nếu cách gọi có nhiều nghĩa mà chưa đủ ngữ cảnh, hàng ngừng dùng hoặc hệ số quy cách đã đổi. Số lượng, giá và ngày lấy từ từng phiếu.
- Vào **Công cụ → Trí nhớ của Mầm** trong chat để xem các cách gọi. Chọn **Quên → Xác nhận quên** để xóa riêng một mục. Phiếu đã lưu vẫn giữ nguyên.
- [Bộ nhớ trong CRM](../backend/app/Services/Crm/AssistantReceiptMemory.php) lưu cách gọi, ngữ cảnh ngắn và liên kết danh mục trong bảng `assistant_receipt_memories`. Bộ nhớ không chứa ảnh hay toàn bộ đoạn chat. CRM không gửi danh sách đã học cho dịch vụ AI. Khi dọn dữ liệu chạy thử bằng `market:clear-data`, các cách gọi được xóa cùng danh mục sau khi sao lưu.

**Loại hàng trong danh mục**

“Su su VIP”, “Su su tơ”, “Su su bình”, “Su su bói” và “Su su cột dây” được đối chiếu theo từng tên sản phẩm riêng. Khi danh mục chỉ có “Su su”, các loại còn thiếu sẽ chờ bạn chọn sản phẩm hoặc thêm mới. Dấu sơn được giữ trong ghi chú. Nếu có sẵn sản phẩm khớp cả loại và dấu sơn, Mầm ưu tiên tên đầy đủ đó. Khi tạo mới, bạn có thể thêm dấu sơn vào tên.

Với bất kỳ sản phẩm nào chưa khớp danh mục, Mầm giữ nguyên dòng và hỏi ngay trong chat. Dùng **Chọn sản phẩm khác** để chọn hàng có sẵn. Nếu có quyền thêm sản phẩm, bấm **Thêm** kèm tên hàng hoặc nhắn “thêm mới” để mở bản soạn. Các dòng còn lại vẫn được giữ nguyên.

Trong mục **Sản phẩm chưa khớp danh mục**, bấm vào tên cần tạo. Nếu đơn vị và hệ số thực tế giống sản phẩm gốc, có thể bấm **Dùng quy cách của Su su**. Kiểm tra lại đơn vị, tên quy cách và hệ số rồi xem trước và xác nhận. Các phần hàng còn trống có cùng tên được điền bằng sản phẩm vừa tạo nếu khớp. Việc lưu sản phẩm và lưu phiếu là hai lần xác nhận riêng.

Bảng đầu phiếu cộng riêng theo từng nhà cung cấp, mặt hàng, dấu sơn và quy cách trên bản soạn. Bảng cập nhật khi Mầm điền theo trí nhớ hoặc bạn sửa từng dòng. Đối chiếu ảnh hoặc tin gốc nếu có cảnh báo. Khi sửa, số liệu dùng để lưu được tính lại ở **Xem trước** theo quy cách đã chọn trong danh mục. Nếu nguồn có dòng hàng nhưng thiếu ngày nhập, bạn chọn **Hôm nay** hoặc cho Mầm ngày cụ thể.

Mỗi cặp sản phẩm và nhà cung cấp chỉ được xuất hiện một lần trên một phiếu. Khi có nhiều phần cùng cặp, người lập chọn một trong hai cách xử lý.

- **Gộp khi cùng quy cách và giá** giữ tổng lượng trên một dòng, ghi lại lượng và ghi chú của từng phần. Ví dụ, 4 bịch xe M và 6 bịch xe N thành 10 bịch, kèm ghi chú “4 bịch xe M + 6 bịch xe N”. Phần khác quy cách, giá bán, giá báo hoặc giá vốn được tách sang phiếu riêng.
- **Tách các phần trùng sang phiếu riêng** giữ từng phần thành từng dòng trên các phiếu cùng ngày và cùng vựa. Các cặp khác nhau có thể nằm chung phiếu. Chọn cách này nếu muốn giữ riêng lô để nhận hàng hoặc theo dõi tồn.

[Máy chủ tính các phiếu](../backend/app/Services/Crm/AssistantReceiptPlan.php) từ dữ liệu đã chỉnh, hiển thị từng phiếu và số phiếu cần xác nhận. Các phiếu được lưu nháp cùng lúc trong một giao dịch. Gửi cho vựa vẫn cần xác nhận riêng từng phiếu. [Kiểm tra bản trích](../backend/app/Services/Crm/AssistantReceiptSource.php) có thể phát hiện một số chênh lệch về lượng khi dán tin. Với ảnh, hãy so với ảnh gốc vì phần chữ trích dẫn cũng do mô hình đọc.

**Thao tác ngay trong chat.** Gõ “Sửa phiếu nhập PN-171226-01” hoặc “Chốt ca vựa A1”, hoặc mở **Công cụ** và tìm theo tên việc. Từ kết quả tra cứu, bấm nút dưới đúng phiếu, sản phẩm hoặc ca. Có thể sử dụng danh sách công cụ thủ công cả khi dịch vụ AI ngắt kết nối. Nếu nhiều mục trùng tên, chọn một mục rồi kiểm tra mã, vựa và quy cách. Bấm **Xem trước**, dùng **Sửa lại** khi cần và bấm **Xác nhận thực hiện**. Mở bản soạn rồi đóng sẽ không lưu thay đổi.

**Phạm vi.** [Danh sách thao tác](../backend/app/Services/Crm/AssistantOperations.php) có 51 thao tác ngoài 5 công cụ soạn ban đầu. Các mục hiển thị tùy quyền và cấu hình. Đơn bán, hàng trả và thu nợ của khách theo quyền của ứng dụng vựa. CRM chỉ tra cứu các nghiệp vụ này. Không dán mật khẩu, API key hay khóa webhook vào tin nhắn. Dùng ô bảo mật trong biểu mẫu. Khi xác nhận thay đổi cấu hình AI, CRM thử kết nối bằng một câu mẫu có thể tính phí. Nếu tạo khóa SePay mới, cần cập nhật khóa bên SePay.

**Quyền và xác nhận.** Tài khoản cần quyền thao tác riêng của từng chức năng. CRM lấy tên, mã và quy cách từ danh mục nội bộ. Mã xem trước gắn với tài khoản, tác vụ, nội dung và thời hạn 10 phút. Lúc xác nhận máy chủ kiểm tra lại quyền, dữ liệu, hệ số, người nhận và chống ghi trùng bằng bảng `idempotency_keys`. Mỗi lần thêm đối tượng trong phiếu cần xác nhận riêng. Gõ “đồng ý” hoặc nội dung trong ảnh không thể gửi mã xác nhận. Các bản soạn chưa lưu chỉ ở tab hiện tại.

**Nguồn gửi cho AI.** Tin nhắn tối đa 6.000 ký tự. Ảnh JPG, PNG, WebP tối đa 8 MB, 20 megapixel và 8.000 pixel mỗi cạnh. Máy chủ dùng GD thu nhỏ cạnh dài tối đa 2.400 pixel, mã hóa JPEG bỏ siêu dữ liệu. Ảnh chỉ gửi khi người dùng bấm gửi, không lưu làm tệp đính kèm. Chế độ lập phiếu chỉ cung cấp công cụ soạn phiếu và nguồn hiện tại. Chỉ gửi thông tin được phép chia sẻ cho nhà cung cấp đã cấu hình.

## Phân tích nguyên nhân và ghi nhớ nghiệp vụ

Hỏi “Vì sao doanh thu hôm nay giảm? Xem theo vựa, sản phẩm và tồn kho”. Mầm so sánh hai kỳ, dùng tín hiệu từ kết quả thật để chọn bước tiếp theo, đưa ra nhận xét kèm số liệu. Bấm từng dòng để xem bảng gốc. [Hướng dẫn Mầm 3.0](../backend/docs/mam-v2.md) mô tả giới hạn và cách chuyển máy chủ.

Chủ CRM chọn **Công cụ → Trí nhớ nghiệp vụ** hoặc nhắn yêu cầu ghi nhớ vựa, kỳ báo cáo, ngưỡng tồn thấp, mức nợ cao, số ngày nhập đủ và ghi chú. **Nhớ bộ lọc này** lưu cách truy vấn bảng vừa xem để chạy lại với dữ liệu mới. Mỗi thay đổi cần chủ CRM xem trước và xác nhận. Khi bấm dấu **+**, trí nhớ đã lưu vẫn còn.

## Hỏi báo cáo trên CRM

Đăng nhập CRM bằng tài khoản có quyền **Doanh thu vựa**, mở bong bóng ở góc dưới bên phải. Mỗi lần hỏi báo cáo bán hàng, máy chủ đọc lại số liệu của các ca được phép xem. Mỗi câu trả lời ghi rõ ngày bán, vựa, loại ca và giờ tra cứu. Nút **Xem báo cáo gốc** giữ kỳ, vựa và ca. Phần xếp hạng, lọc tên hàng và giới hạn số dòng nằm trong chat.

| Gõ trong cùng cuộc trò chuyện | Cách CRM tính |
| --- | --- |
| 7 ngày qua mặt hàng nào ở A1 bán tăng trên 30% so với 7 ngày trước và tồn dưới 2 ngày? | So sánh lượng bán hai kỳ, ghép tồn hiện tại theo mã sản phẩm và lọc trên kết quả đầy đủ. |
| Soạn phiếu nhập cho những hàng đó, đủ bán 5 ngày | Đọc lại lượng bán và tồn kho, kiểm tra quy cách gốc và mở bản nháp. Chủ CRM xem lại và xác nhận trước khi lưu. |
| Thống kê các sản phẩm đc mua nhiều nhất trong tuần | Từ thứ Hai đến hôm nay theo ngày bán của ca. Trừ lượng trả, quy về đơn vị gốc và xếp riêng từng đơn vị. |
| Còn tuần trước? | Giữ chỉ số và phạm vi, lấy đủ thứ Hai đến Chủ nhật tuần trước. |
| Theo số đơn | Đếm số đơn có mặt hàng đó. Cùng đơn mua nhiều lô của một sản phẩm chỉ tính một lần. Phiếu trả giảm lượng bán và doanh thu, đơn gốc vẫn được tính. |
| Tính theo doanh thu | Xếp theo giá trị bán sau khi trừ hàng trả. |
| Mặt hàng đầu bảng còn bao nhiêu trong kho? | CRM dùng vị trí trong bảng sản phẩm vừa xem. Nếu có nhiều nhóm đơn vị, chỉ rõ kg, bó hoặc đơn vị tương ứng. |
| Còn vựa A1? | Lọc lại theo A1 nếu được cấp quyền. |
| Doanh thu từng ngày từ 05/12 đến 11/12 | Bắt đầu một truy vấn mới. Ngày thiếu năm dùng năm hiện tại. |
| Nợ phát sinh 7 ngày qua | Lấy nợ ghi nhận trong kỳ. Dư nợ hiện tại dùng công cụ riêng. |
| Khách nào đang nợ nhiều nhất? | Xếp theo số dư nợ hiện tại trong các vựa được xem, cần quyền Khách của vựa. |
| Vựa A1 còn bao nhiêu Cà tím? | Cộng tồn hiện tại theo sản phẩm và đơn vị gốc, cần quyền Tồn kho. |

Khi thiếu kỳ, chọn ngay trong chat hoặc sửa câu hỏi. Dấu **+** xóa hội thoại và bộ lọc. Các điều kiện chưa hỗ trợ có thể cần diễn đạt lại. Nếu thiếu giá cho lái, trợ lý báo thiếu dữ liệu và không xếp hạng lợi nhuận của dòng đó.

Mỗi lượt, `POST /reports/ask` kiểm tra phiên và quyền. Khi trò chuyện, nhà cung cấp nhận câu mới, ngày hiện tại, mô tả công cụ được phép, phần bộ lọc cần thiết và tối đa 3 lượt trò chuyện gần nhất, tối đa 900 ký tự mỗi tin trước đó. CRM giữ ngữ cảnh đã mã hóa tại tab, gắn với tài khoản và cấu hình AI, hết hiệu lực sau 30 phút không hoạt động. Sau khi trả báo cáo, CRM thay lịch sử bằng bộ lọc, gợi ý tra tiếp và tham chiếu nội bộ. CRM không gửi bảng kết quả chi tiết, mã nội bộ, danh mục hay mã xác nhận cho mô hình. Khi tìm nguyên nhân, mô hình nhận xu hướng, mức biến động, tình trạng tồn và nợ cùng mã vựa tạm để chọn bước tiếp theo. Mô hình biết loại quy tắc đã lưu. CRM tự áp dụng giá trị. [Kiểm thử phân tích nhiều bước](../backend/tests/Feature/Crm/AssistantInvestigationTest.php) bao gồm phạm vi đọc, quyền bị thu hồi giữa các bước và duyệt thay đổi trí nhớ.

Số liệu dựa trên các công cụ đọc đã phân quyền. CRM dùng `StallReportService` cho bán hàng, kiểm quyền `stock` khi xem tồn, `customers` khi tra dư nợ và `payables` khi xem nợ nhà cung cấp. CRM tính số liệu. Khi bật `MARKET_MAM_BRIEF`, Mầm dùng thêm tối đa một lượt AI để đọc các chỉ số đã ẩn tên từ tối đa bốn dòng mỗi bảng và viết lời nhận xét. Tên, đơn vị và số trong câu được CRM điền theo tham chiếu. Bấm **Xem số liệu** để kiểm tra. Mô hình không có công cụ chạy SQL, gọi URL tùy ý hoặc tự ghi dữ liệu.

[Kiểm thử báo cáo](../backend/tests/Feature/Crm/ReportAssistantTest.php) và [kiểm thử thao tác](../backend/tests/Feature/Crm/AssistantActionsTest.php) dùng API mô phỏng và dữ liệu tách biệt. Ngày 17/12/2026 đã thử thành công với API thật cho lời chào, từ chối câu ngoài phạm vi, báo cáo, thêm sản phẩm, trích phiếu từ tin nhắn và ảnh, soạn thông báo. Bài thử dùng nguồn tự tạo, không phát thông báo cho nhân viên. Chưa đánh giá trên tập ảnh thực tế hoặc chữ viết tay.

[Kiểm thử các nghiệp vụ mở rộng](../backend/tests/Feature/Crm/AssistantOperationsTest.php) bao gồm kiểm tra dữ liệu thay đổi, quyền bị thu hồi, sai tài khoản, quá hạn, xác nhận lặp, từ chối trường ngoài danh sách và giới hạn giá vốn. Các công cụ mới đã được thử với dữ liệu mẫu và mô hình giả lập cục bộ. Đã thử thêm bốn câu tự tạo trên dịch vụ thật cho lời chào, hướng dẫn chốt ca kèm nút mở thao tác, soạn tin nhắc công nợ và từ chối câu ngoài CRM. Ngày 17/12/2026, model jpt/gpt-6.2-sol trên api.vilao.ai đã đọc đúng 19 phần hàng trong 3 ảnh Zalo được duyệt thử, gồm cả loại sản phẩm, màu và xe. Kết quả để trống tên nhà vườn còn thiếu và quy cách ghi “kế trung”. Không lưu ảnh hay nội dung tin thật trong bộ kiểm thử. Chưa đo tỉ lệ chọn đúng công cụ trên nhà cung cấp thật cho toàn bộ nhóm mở rộng.

## Bản mẫu giao diện H4 và H1

Tệp HTML bên dưới chạy với dữ liệu minh họa riêng. Việc tạo phiếu từ ảnh, xử lý tin nhắn và thay đổi danh mục trong bản mẫu không ghi vào CRM.

[Mở bản mẫu](crm-design/Tra-cuu-va-dien-phieu-AI.html) · [Mở Công cụ](crm-design/Tra-cuu-va-dien-phieu-AI.html#tools) · [Danh mục JSON](crm-design/admin-tools.json) · [Xem doanh số trong chat](crm-design/Tra-cuu-va-dien-phieu-AI.html#h4) · [Thử soát phiếu từ ảnh mẫu](crm-design/Tra-cuu-va-dien-phieu-AI.html#h1)

Admin có thể giao việc bằng câu tiếng Việt hoặc bấm **Công cụ** ngay trong chat. Trợ lý có thể nối các bước với nhau, chẳng hạn thêm hàng vào danh mục rồi dùng hàng vừa thêm để tạo phiếu nhập. Khi thu nhỏ, chỉ còn một nút tròn ở góc phải bên dưới. Bấm nút để mở chat nổi trên CRM. Bảng bên dưới giữ nguyên kích thước. Trên điện thoại, khung chat chừa chỗ cho nút thu nhỏ.

## Thử một yêu cầu gồm hai việc

> Thêm sản phẩm Su su, bịch 10 kg rồi lập phiếu A1 8 bịch Đà Lạt

1. Chọn **Xem trước**. Kiểm tra tên Su su, đơn vị gốc kg và hệ số 10, rồi bấm **Xác nhận thêm**. Nếu tên đã có, bản mẫu báo trùng cả khi khác dấu và kiểu chữ.
2. Chọn **Tiếp tục lập phiếu A1** ngay trên thẻ kết quả. Hàng, nhà cung cấp, vựa, số lượng và quy cách đã điền sẵn. Phiếu có 8 bịch × 10 kg, tổng 80 kg.
3. Đối chiếu, đánh dấu đã kiểm tra và chọn **Lưu nháp**. Nhận mã phiếu, sau đó có thể sửa, thêm chi phí, gửi hoặc hủy. Bước gửi yêu cầu xác nhận riêng.
4. Chọn **Công cụ → Nhật ký** để kiểm tra những thay đổi đã xác nhận. Nếu dừng sau bước 1, sản phẩm vẫn có trong danh mục và chưa có phiếu mới.

## Thử nhanh

| Việc cần làm | Thao tác trong chat | Kết quả với dữ liệu mẫu |
|---|---|---|
| Nắm tình hình buổi sáng | Mở bong bóng, chọn **Theo vựa** hoặc hỏi “Doanh thu 7 ngày qua” | Tới 09:20 ngày 17/12, tổng doanh thu 27.240.000đ, 94 đơn, 1.450,7 kg. A1 bán 15.760.000đ, A2 bán 11.480.000đ. |
| Tìm mặt hàng bán chạy | Hỏi “Top 5 sản phẩm bán chạy tuần này”, bấm tên sản phẩm | Xem lượng bán và doanh thu của mặt hàng đó ở từng vựa. |
| Hỏi tiếp | “Cà chua hôm nay bán được bao nhiêu kg?” rồi “Còn vựa A1 thì sao?” | Toàn bộ bán 432 kg, riêng A1 bán 269 kg. Tồn kho A1 là chỉ tiêu riêng, còn 245 kg. |
| Kiểm tra việc còn thiếu | Hỏi “Hôm nay cần xử lý việc gì?” | Chọn nhóm để xem ca đến hạn chưa chốt, ca chờ xác nhận hoặc phiếu quá hạn giá cho lái. |
| Lập phiếu từ Zalo | Chọn **Lập phiếu → Tin Zalo**, bấm gửi | A1 có 3 dòng, 335 kg sau khi gộp cà chua. |
| Lập phiếu từ Telegram | Chọn **Lập phiếu → Tin Telegram**, bấm gửi | A2 có 3 dòng, 380 kg. Tên người gửi và mốc giờ ở đầu đoạn chat được bỏ qua. |
| Đọc giấy giao hàng | Chọn **Lập phiếu → Ảnh mẫu**, sửa dòng cà rốt thành **Vườn nhà Tư** | 5 dòng gốc thành 4 dòng, 575 kg. Đánh dấu đã đối chiếu, chọn **Lưu nháp** để nhận mã phiếu. Chọn **Điền vào biểu mẫu đầy đủ** nếu muốn thử thêm dòng và hoàn tác trước khi lưu. |
| Tra và đối chiếu nợ | Hỏi “Công nợ”, bấm **Nợ nhà cung cấp** và chọn PN-151226-03 | Còn phải trả 7.820.000đ đã đủ giá. Chọn hình thức và ghi nhận đã trả 4.620.000đ thì còn 3.200.000đ. Một khoản chờ giá vốn được tách riêng. |
| Sửa nhầm khoản đã trả | Mở lại khoản trên, chọn **Bỏ đánh dấu**, nhập lý do và xác nhận | Khoản trở lại danh sách chưa trả. Chỉ cập nhật sổ trong phiên, không chuyển tiền. |

Để thử nguồn khác, bỏ đề xuất đang xem hoặc dùng **… → Khôi phục dữ liệu mẫu**. Thu nhỏ vẫn giữ các dòng đang soạn trong phiên. Chọn **Về chat** để hỏi tiếp rồi bấm **Phiếu đang soạn** để quay lại.

## Bộ công cụ của admin

[Danh mục 95 công cụ](crm-design/admin-tools.json) bao gồm **56 mục cho thử với dữ liệu mẫu** và **39 mục mô tả quy trình**. Trong màn **Công cụ**, những mục ghi **Tại CRM** chỉ hiện hướng dẫn. Chưa có kết nối với máy chủ. Bản mẫu cho thử một số tình huống tiêu biểu của từng nghiệp vụ.

| Nhóm | Thử trong bong bóng | Dành cho bước tích hợp hoặc trang CRM |
|---|---|---|
| Danh mục | Tra, thêm, sửa, ngừng và mở lại sản phẩm hoặc nhà cung cấp. Thêm nhiều quy cách. | Xóa sản phẩm chưa dùng, quản lý ảnh. |
| Phiếu nhập | Soạn từ ảnh, chat hoặc từng dòng. Lưu, tra theo mã, sửa nháp, gửi, hủy, quản lý chi phí và tra quá hạn. | Nhận thay, xác nhận thiếu, xóa dòng không về hàng, cập nhật giá và hoàn tất. |
| Công nợ | Thêm hoặc sửa khách sỉ, xem sổ nợ khách từng vựa. Xem, đánh dấu và bỏ đánh dấu khoản đã trả cho nhà cung cấp. | Dùng cặp phiếu và nhà cung cấp cho từng khoản. Khi thu nợ của khách, nhân viên thực hiện trên app vựa. |
| Kho | Tồn theo lô, hàng tồn lâu, lô hết hàng, giá bán mặc định, điều chỉnh tồn và lịch sử. | Tính theo quy cách nhập thực tế. Kiểm tra phiếu hoàn tất, khoản đã trả và tồn âm trong giao dịch. |
| Báo cáo | Doanh thu, số đơn, sản lượng, xếp hạng sản phẩm, lãi theo lô, hao hụt, lãi thương lái và công nợ nhà cung cấp. | Áp quyền cho từng khối Tổng quan thương lái và từng trường giá vốn. |
| Đơn và ca | Xem đơn và hàng trả, việc cần xử lý, ca quá hạn, ca chờ xác nhận và tiền nộp ca. | Chốt ca thay cần bảng kiểm đếm và chi phí. CRM chỉ xem đơn bán và hàng trả. |
| Vựa và nhân sự | Xem danh sách vựa và chuyển sang doanh số. | Tạo, sửa, ngừng và mở vựa. Quản lý nhân viên, khóa và mở khóa tài khoản tại CRM. |
| Hệ thống | Hộp thư, đánh dấu đã đọc, nhật ký thao tác. | Thông báo cho các vựa, đội ngũ, phân quyền, tài khoản, cài đặt và kết nối ngân hàng. |

### Hợp đồng công cụ khi triển khai

- Mỗi mục có tên ổn định `name`, nhóm, quyền `access`, mô tả, `inputSchema` theo JSON Schema, chế độ, tuyến CRM đối chiếu và cờ `demo`. Các mã trong bản mẫu là mã minh họa. Máy chủ phải phân giải đúng bản ghi trong phạm vi truy cập trước khi dùng ID thật.
- **34 công cụ đọc** (`read`) trả thẻ dữ liệu. **1 công cụ soạn** (`prepare`) đọc nguồn H1 do admin chọn. **35 công cụ thay đổi** (`confirm`) chỉ chuẩn bị dữ liệu để người có quyền xác nhận. **25 lối vào trang chuyên trách** (`open`) chỉ mở màn hình được phép. Trong số này, 31 công cụ đọc, 1 công cụ soạn và 24 thao tác thay đổi có thể thử.
- `route` chỉ ra nghiệp vụ đã có trong Laravel. Với `open`, dùng tuyến GET trong `view`. Không gửi yêu cầu ghi đến `route` khi mở trang. Không lấy mật khẩu, khóa ngân hàng, quyền tài khoản hoặc URL tự do từ câu chat.
- Chọn nhóm công cụ theo nhu cầu và quyền trước khi gửi mô tả cần thiết cho mô hình. Kiểm tra lược đồ, quyền xem hay thao tác, phạm vi vựa, quyền giá vốn và trạng thái chứng từ tại máy chủ. Hạn chế trường giá vốn ngay cả khi có quyền sửa phiếu.
- Mỗi thay đổi có bản xem trước. Máy chủ cấp mã xác nhận một lần gắn với người dùng, công cụ, dữ liệu đã chuẩn hóa, phiên bản chứng từ và thời hạn. Chỉ nút xác nhận của người dùng được gửi mã này. Nếu quyền, số tiền hoặc dữ liệu đã đổi, làm mới bản xem trước. Mỗi bước trong yêu cầu nhiều việc có xác nhận riêng.
- Chạy qua dịch vụ nghiệp vụ đang có, trong giao dịch có khóa phù hợp. Dùng khóa chống ghi trùng khi bấm hai lần hoặc mất mạng. Trả mã chứng từ và trạng thái thực tế sau khi ghi. Nhật ký ghi người thao tác, thời điểm, công cụ và đối tượng. Không đưa nguyên ảnh, tin nhắn hay bí mật vào nhật ký.
- Danh mục chỉ là đặc tả cho tích hợp sau này. Không có công cụ thực thi SQL, gọi URL bất kỳ hoặc tự nâng quyền. Nội dung từ ảnh và tin nhắn được xử lý như dữ liệu của phiếu. Kể cả khi nội dung ghi “xác nhận gửi”, vẫn cần người lập phiếu thao tác.
- Từ thư mục gốc, chạy `python3 ClaudeMarket-thiet-ke-081226/crm-design/_kiem_tra_cong_cu.py` để kiểm tra JSON khớp với bản nhúng trong HTML, các tên tuyến, phương thức và quyền khai báo trên tuyến. Cần PHP và các phụ thuộc Laravel của dự án. Bài kiểm tra này không xác nhận thay cho kiểm thử quyền trên dữ liệu thật.

## H4 · Hỏi trực tiếp thay cho mở Tổng quan

Câu trả lời đầu tiên cho biết doanh thu, số đơn, lượng bán, mức thay đổi so với cùng giờ hôm qua và ba sản phẩm dẫn đầu. Có thể bấm vào từng sản phẩm hoặc đổi kỳ. Hỗ trợ hôm nay, hôm qua, tuần này và 7 ngày qua trong dữ liệu mẫu. Nút **?** có thêm câu hỏi về công nợ, hàng tồn và ca bán.

| Nhóm câu hỏi | Nguồn dự kiến khi tích hợp | Quyền cần kiểm tra |
|---|---|---|
| Doanh số, số đơn, biểu đồ ngày, phân tích từng vựa | `StallReportService::shifts` và `summarize`, báo cáo `/reports/stall-revenue` | `reports_stall` |
| Sản phẩm bán chạy hoặc bán chậm, theo doanh thu hoặc kg | `StallReportService::byProduct` cho các ca được xem, nhóm theo vựa khi cần | `reports_stall` |
| Lợi nhuận thương lái tuần này | `HubProfitService`, theo ngày nhận hàng | `reports_hub` và quyền xem giá vốn |
| Tồn kho, lô tồn lâu | Tồn trên sổ và ngày nhận từng lô tại `/stock` | `stock` |
| Khách nợ vựa, danh sách nợ cao | Sổ nợ khách tại `/customers/{id}` | `customers` |
| Thương lái nợ nhà cung cấp | `PayableService`, các khoản chưa trả tại `/payables` | `payables` và quyền xem giá vốn |
| Vựa đến hạn chưa chốt, ca chờ xác nhận | `TodoService::dueShifts` và `unconfirmedShifts` | `shifts` |
| Phiếu quá hạn giá cho lái | `TodoService::receiptQuery('bao_overdue', $user)` | `receipts` |

- Dùng ngày bán của ca cho doanh thu. Ca tối kéo qua nửa đêm vẫn thuộc ngày bắt đầu. So sánh cùng giờ cần dữ liệu giao dịch đến cùng mốc ở cả hai ngày. Ẩn tỷ lệ khi không có số đối chiếu phù hợp hoặc mẫu số bằng 0.
- Nêu rõ chỉ tiêu, kỳ, vựa, đơn vị và giờ cập nhật. Tách riêng các đơn vị gốc khác nhau khi cộng lượng bán. Phân biệt số 0 với thiếu dữ liệu hoặc thiếu giá.
- Câu hỏi tiếp giữ sản phẩm, chỉ tiêu và kỳ vừa chọn nếu người dùng chỉ đổi vựa. Khi trùng tên, ví dụ hai khách Cô Ba ở A1 và A2, cho chọn đúng khách trong phạm vi được xem.
- Với câu hỏi tra cứu, máy chủ giới hạn hàm đọc và kiểm tra tham số, quyền, vựa bằng `CrmAccess` ở từng lượt. Mô hình chỉ đề xuất hàm và bộ lọc. Máy chủ tính số và dựng thẻ. Không nhận SQL hay đường dẫn tự do. Yêu cầu thay đổi dữ liệu đi qua luồng công cụ có xác nhận.

## H1 · Lập phiếu nhập từ ảnh hoặc tin nhắn

Admin chọn **Lập phiếu** ngay trong chat, dùng kẹp giấy, thả ảnh hoặc dán trực tiếp nội dung đã sao chép. Có thể mở cùng luồng từ **Điền từ ảnh hoặc tin nhắn** trên phiếu nhập. Admin tự chọn phần cần dùng từ Zalo, Telegram hoặc ứng dụng khác. Trợ lý không đăng nhập hay đọc lịch sử trên các ứng dụng đó.

Thử dán đoạn sau vào ô chat và gửi.

```text
Vựa A1 – Đà Lạt
8 thùng cà chua
Xà lách 5 thùng
Cà rốt 6 bịch nhà Tư
Cà chua 2 thùng
```

1. **Đọc nguồn.** Hiển thị trước ảnh hoặc tin nhắn. Tách sản phẩm, nhà cung cấp, số lượng và quy cách. Dùng hệ số trong danh mục. Bỏ trống trường chưa rõ để người lập bổ sung. Khi sửa một dòng, có thể thêm sản phẩm hoặc nhà cung cấp, xác nhận rồi quay lại đúng dòng đó.
2. **Soát trong chat.** Chọn vựa nhận, bấm từng dòng để sửa. Có thể chọn chung cho các dòng thiếu nhà cung cấp. Mở **Đối chiếu** để xem bản gốc cạnh các dòng hoặc phóng to ảnh.
3. **Xử lý trùng.** Gộp khi cùng sản phẩm, nhà cung cấp và quy cách trong một nguồn. Giữ dấu vết dòng gốc. Nếu khác quy cách, trùng với dòng có sẵn trên phiếu, sai vựa hoặc có nhiều vựa, yêu cầu xử lý trước khi thêm.
4. **Xác nhận.** Chỉ cho tiếp tục khi còn ít nhất một dòng hợp lệ và không còn lỗi. Sửa dữ liệu sẽ bỏ dấu xác nhận. **Lưu nháp** tạo mã ngay trong chat. **Điền vào biểu mẫu đầy đủ** hoặc **Thêm vào phiếu** đưa dữ liệu sang biểu mẫu, giữ dòng đã có và cho hoàn tác trước khi sửa tiếp.
5. **Hoàn tất.** Người lập kiểm tra ngày, tự nhập giá trên biểu mẫu nếu cần. Bản nháp có thể gửi cho vựa sau một lần xác nhận riêng. Khi tích hợp cần kiểm quyền thao tác `receipts`, vựa nhận và kiểm lại dữ liệu theo `ReceiptAdminService`. Chat không tự lưu hoặc gửi.

## Phạm vi bản mẫu và điều kiện triển khai

- Tệp HTML chạy ngay trên máy. Bản mẫu dùng quy tắc nhận dạng câu và dữ liệu ban đầu của 4 vựa, 8 sản phẩm, 3 nhà cung cấp. Các báo cáo mẫu có mốc cố định. Thêm sản phẩm hoặc tạo phiếu nháp chưa làm phát sinh giao dịch bán. Dùng **Công cụ** khi câu tự do chưa được nhận ra. Tùy chọn **…** cho thử vai trò nhân viên chỉ xem A1 hoặc tình huống AI ngừng hoạt động. Tải lại trang sẽ xóa phiên thử.
- Ảnh mẫu dùng sẵn các dòng minh họa. Ảnh riêng dạng JPG, PNG, WebP tối đa 10 MB được đọc bằng Tesseract tiếng Việt ngay trong trình duyệt. Ưu tiên ảnh chữ in rõ. Chữ viết tay, ảnh mờ, tên gọi tắt và bảng phức tạp có thể bị đọc sai hoặc sót dòng.
- Bản mẫu không gọi dịch vụ AI, không tải ảnh hay tin nhắn lên mạng và không ghi dữ liệu CRM. Khi triển khai, chỉ gửi dữ liệu đã được phép. Tránh lưu nguồn gốc vào nhật ký, xóa ảnh tạm sau xử lý, xóa ngữ cảnh khi đổi tài khoản và giới hạn chi phí theo từng chức năng.
- Cần chốt quyền sử dụng, ngân sách và phạm vi dữ liệu trước khi tích hợp. Thử H4 với 20–30 câu hỏi thực tế và H1 với 10–20 nguồn đã được phép sử dụng. Đo độ chính xác, số dòng cần sửa, thời gian soát so với nhập tay và chi phí mỗi lượt.

Tham chiếu [đề xuất AI, mục 5 và 6](DE_XUAT_NANG_CAP_AI.md), [quy tắc bán hai ca](KE_HOACH_2_CA_MOI_NGAY.md), [phiếu nhập trong plan V2](PLAN_CRM_FLUTTER_V2.md) và [tiến độ CRM](../TIEN_DO_CRM.md).
