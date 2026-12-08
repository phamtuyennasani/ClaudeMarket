# Phương án thiết kế giao diện CRM

- **Ngày lập:** 08/12/2026. **Cập nhật:** 08/12/2026, sau khi dựng xong bộ mẫu.
- **Căn cứ:** `PLAN_CRM_FLUTTER_V2.md`.
- **Phạm vi:** CRM web dành cho Admin. Chưa gồm app của sạp.
- **Thiết bị:** màn hình máy tính rộng từ 1280 trở lên, giãn hết bề ngang. Chưa làm giao diện điện thoại và giao diện tối.
- **Đã chốt:** dùng Vue; màu chủ đạo xanh lá nhẹ kết hợp trắng; thanh bên nền sáng; checkbox và radio tự thiết kế; có hiệu ứng chuyển động.
- **Bản mẫu:** bảng thiết kế "Mẫu giao diện CRM chợ đầu mối" (https://claude.ai/artifact/WJF5uUvcBG7w5EthoX2QWU) và tệp `Mau-giao-dien-CRM-cho-dau-moi.html` để gửi khách hàng duyệt. Tài liệu này mô tả đúng bộ mẫu đó; khi hai bên khác nhau thì bộ mẫu là chuẩn.

---

## 1. Số lượng màn hình

Bộ mẫu có **73 màn hình**. Ngoài ra có 23 hộp xác nhận ngắn dùng chung (mục 3.10), không tính vào số này.

| Loại | Số lượng | Dùng cho |
|---|---:|---|
| Trang | 28 | Màn hình có đường dẫn riêng, mở từ thanh bên hoặc từ trang khác |
| Trạng thái của trang | 8 | Cùng một trang ở trạng thái hoặc thẻ khác (ví dụ chi tiết phiếu khi nhận thiếu) |
| Ngăn kéo | 6 | Bảng trượt từ bên phải, xem hoặc nhập mà không rời trang |
| Hộp thoại | 20 | Form ngắn và bước xác nhận có ô nhập |
| Bảng thả xuống | 3 | Ba bảng ở thanh trên: tìm chức năng, thông báo, tạo mới |
| Trạng thái chung | 7 | Trống, đang tải, lỗi mạng, lỗi nhập liệu, không có quyền; áp dụng cho mọi trang |
| Danh mục | 1 | Danh sách hộp thoại xác nhận |
| **Tổng** | **73** | |

---

## 2. Thêm và sửa: dùng hộp thoại hay trang riêng

Không dùng một kiểu cho tất cả. Chọn theo độ lớn của việc cần làm.

| Kiểu | Dùng khi | Áp dụng cho |
|---|---|---|
| Trang riêng | Chứng từ có nhiều dòng, cần hết bề ngang, cần mở lại bằng đường dẫn | Tạo và sửa phiếu nhập hàng; chi tiết phiếu; chi tiết ca; sổ nợ một khách |
| Ngăn kéo bên phải | Xem nhanh chi tiết mà không mất vị trí trong danh sách; form cỡ vừa | Chi tiết lô; chi tiết đơn bán; thêm và sửa sản phẩm (có bảng quy cách); lịch sử thay đổi; nhận hàng thay; chốt ca thay có nhập hao hụt |
| Hộp thoại | Form từ 6 ô trở xuống; xác nhận một hành động | Sạp, nhân viên, nhà cung cấp, khách sỉ, điều chỉnh tồn; các bước xác nhận (mục 3.10) |
| Sửa tại chỗ trong bảng | Nhập cùng một loại số cho nhiều dòng liên tiếp | Giá bán mặc định, giá báo và giá vốn trên chi tiết phiếu |

Quy tắc chung:

- Không mở hộp thoại chồng lên hộp thoại, trừ hộp xác nhận ngắn hiện trên form đang mở.
- Thêm mới và lưu nháp không hỏi lại. Xóa, sửa dữ liệu đã có, ngừng, khóa, gửi đi thì hỏi lại bằng hộp xác nhận (mục 3.10).
- Hành động không hoàn tác được (Hoàn tất phiếu, Hủy phiếu) luôn có hộp xác nhận ghi rõ hậu quả. Ví dụ: "Sau khi Hoàn tất, không sửa được giá và không điều chỉnh được tồn của các lô thuộc phiếu."
- Form đang có thay đổi chưa lưu thì hỏi trước khi rời trang hoặc đóng.
- Bấm ra ngoài không làm đóng hộp thoại đang nhập dở.
- Ô nhập giá tại chỗ đi bằng bàn phím: Tab sang ô kế, Enter xuống dòng dưới.

---

## 3. Danh sách màn hình theo nhóm

Thứ tự nhóm theo đúng thanh bên. Cột "Mở từ" ghi mã trang mà ngăn kéo hoặc hộp thoại mở ra.

### 3.1 Tổng quan và đăng nhập

| Màn hình | Loại | Mở từ | Nội dung chính |
|---|---|---|---|
| T01 Đăng nhập | Trang |  | Số điện thoại, mật khẩu, ghi nhớ đăng nhập. Nửa trái là ảnh chợ rau củ bo góc, có tên hệ thống và câu giới thiệu đặt trên ảnh; nửa phải là form |
| T02 Tổng quan | Trang |  | Lọc theo kỳ, khoảng ngày và sạp. Năm chỉ số, biểu đồ kỳ này so với kỳ trước, việc cần xử lý, hiệu quả theo sạp, doanh thu theo sản phẩm, phiếu theo trạng thái, khách nợ nhiều nhất, hoạt động gần đây |
| Thanh trên: ô tìm kiếm chức năng | Bảng thả xuống | T02 | Tìm chức năng, gõ không dấu vẫn tìm được. Chọn bằng phím mũi tên, Enter để mở, Esc để đóng |
| Thanh trên: bảng thông báo | Bảng thả xuống | T02 | Thông báo chưa đọc mới nhất, đánh dấu đã đọc hết, mở trang Thông báo |
| Thanh trên: menu Tạo mới | Bảng thả xuống | T02 | Tám loại: phiếu nhập hàng, điều chỉnh tồn, sản phẩm, nhà cung cấp, khách sỉ, sạp, nhân viên, thông báo chung |

### 3.2 Nhập hàng

| Màn hình | Loại | Mở từ | Nội dung chính |
|---|---|---|---|
| T03 Danh sách phiếu nhập hàng | Trang |  | Thẻ theo sáu trạng thái có số đếm. Lọc theo mã, nhà cung cấp, khoảng ngày, quá hạn giá báo. Bấm mã phiếu mở chi tiết đúng trạng thái |
| H07 Hoàn tất phiếu | Hộp thoại | T03 | Điều kiện đủ giá báo và giá vốn, lợi nhuận của phiếu, cảnh báo không sửa được sau khi hoàn tất |
| H08 Hủy phiếu | Hộp thoại | T03 | Lý do hủy, chỉ hủy được phiếu nháp hoặc chờ nhận |
| T04 Tạo phiếu nhập hàng | Trang |  | Sạp nhận, ngày nhập, ghi chú. Bảng dòng: sản phẩm, nhà cung cấp, quy cách, hệ số, số lượng, giá mặc định, giá báo, giá vốn, ghi chú. Lưu nháp, gửi cho sạp |
| T04 Sửa phiếu nhập hàng | Trang |  | Cùng form với tạo phiếu, dùng khi phiếu còn nháp hoặc đang chờ sạp nhận. Có dải nhắc ứng dụng của sạp sẽ tải lại phiếu |
| T05 Chi tiết phiếu, khi chờ sạp nhận hàng | Trạng thái của trang |  | Chờ sạp nhận hàng: sửa phiếu, hủy phiếu, nhận hàng thay |
| H14 Nhận hàng thay sạp | Ngăn kéo | T05 | Tích Đủ hoặc nhập số thực nhận từng dòng, ghi chú nhận hàng |
| T05 Chi tiết phiếu, khi sạp nhận thiếu hàng | Trạng thái của trang |  | Nhận thiếu hàng: dải cảnh báo, dòng thiếu tô nền, xác nhận phiếu thiếu, xóa dòng không về, nhập giá báo và giá vốn |
| H06 Xác nhận phiếu thiếu hàng | Hộp thoại | T05 | Các dòng thiếu, ô tích xóa dòng không về hàng, chuyển phiếu sang Đã nhận hàng |
| T05 Chi tiết phiếu nhập hàng | Trang |  | Đã nhận hàng: các bước của phiếu, nhập tại chỗ giá bán mặc định, giá báo, giá vốn; giá bán bình quân thực tế; khoản phải trả nhà cung cấp; lịch sử; nút Hoàn tất |
| N04 Lịch sử thay đổi | Ngăn kéo | T05 | Các lần nhập và sửa giá, đổi trạng thái, kèm giá trị trước và sau |
| H13 Xem ảnh và video | Hộp thoại | T05 | Xem ảnh và video sạp chụp khi nhận hàng |
| T05 Chi tiết phiếu, khi đã hoàn tất | Trạng thái của trang |  | Hoàn tất: chỉ xem, lợi nhuận đầu mối của phiếu, khoản nhà cung cấp |
| T05 Chi tiết phiếu, khi đã hủy | Trạng thái của trang |  | Hủy: chỉ xem, người hủy, thời điểm, lý do |

### 3.3 Kho

| Màn hình | Loại | Mở từ | Nội dung chính |
|---|---|---|---|
| T06 Tồn kho | Trang |  | Tồn hiện tại theo sạp và sản phẩm, mở rộng ra từng lô kèm ba giá; lô tồn quá 2 ngày |
| N01 Chi tiết lô | Ngăn kéo | T06 | Thực nhận, đã bán, còn lại, ba giá, lịch sử biến động; đổi giá bán mặc định thay sạp, điều chỉnh tồn |
| T06 Tồn kho, thẻ Tồn đã chốt theo ngày | Trạng thái của trang |  | Thẻ Tồn đã chốt theo ngày: tồn trên sổ, tồn chốt, hao hụt, người chốt của một ca đã qua |
| T07 Điều chỉnh tồn | Trang |  | Lịch sử điều chỉnh: lô, số trước, số chênh, số sau, ghi chú |
| H05 Tạo điều chỉnh tồn | Hộp thoại | T07 | Chọn sạp và lô, hướng tăng hoặc giảm, số chênh, ghi chú bắt buộc |

### 3.4 Hoạt động của sạp

| Màn hình | Loại | Mở từ | Nội dung chính |
|---|---|---|---|
| T08 Đơn bán | Trang |  | Đơn của các sạp, chỉ xem. Thẻ theo cách thanh toán, lọc theo sạp, khách, ngày |
| N02 Chi tiết đơn bán | Ngăn kéo | T08 | Các dòng đơn kèm lô, tiền khách đưa, ghi nợ, lịch sử sửa |
| T09 Khách trả hàng | Trang |  | Các lần khách trả hàng: đơn gốc, hàng trả, số cấn nợ, số trả lại tiền |
| T10 Ca và chốt ca | Trang |  | Ca theo sạp và ngày, trạng thái, người chốt, số đơn, doanh thu, hao hụt; nút Chốt thay |
| H11 Chốt ca thay | Ngăn kéo | T10 | Chọn lấy tồn trên sổ hoặc nhập tồn đếm thực tế từng lô để ghi hao hụt kèm ghi chú |
| T11 Chi tiết ca | Trang |  | Số đơn, doanh thu, tiền đã thu, lợi nhuận của ca; tồn chốt và hao hụt theo lô |

### 3.5 Công nợ

| Màn hình | Loại | Mở từ | Nội dung chính |
|---|---|---|---|
| T12 Công nợ khách của sạp | Trang |  | Tổng nợ từng sạp, bảng khách sỉ, thêm và sửa khách sỉ thay sạp, mở sổ nợ |
| H18 Thêm khách sỉ | Hộp thoại | T12 | Sạp, tên, điện thoại, ghi chú |
| H18 Sửa và ngừng khách sỉ | Hộp thoại | T12 | Sửa thông tin, hiện nợ hiện tại, nút Ngừng khách |
| T13 Sổ nợ một khách | Trang |  | Đơn ghi nợ, thu nợ, đảo thu nợ, trả hàng cấn nợ, số nợ sau mỗi dòng. Chỉ xem |
| T14 Công nợ nhà cung cấp | Trang |  | Khoản chưa trả theo phiếu và nhà cung cấp, chọn nhiều khoản để đánh dấu đã trả |
| H09 Đánh dấu đã trả nhà cung cấp | Hộp thoại | T14 | Danh sách khoản chọn, tổng tiền, ngày trả, ghi chú |
| T14 Công nợ nhà cung cấp, thẻ Đã trả | Trạng thái của trang |  | Thẻ Đã trả: ngày trả, người đánh dấu, nút Bỏ đánh dấu |
| H10 Bỏ đánh dấu đã trả | Hộp thoại | T14 | Lý do bắt buộc |

### 3.6 Báo cáo

| Màn hình | Loại | Mở từ | Nội dung chính |
|---|---|---|---|
| T15 Lợi nhuận đầu mối | Trang |  | Theo ngày nhận hàng, kèm biểu đồ cột; theo sạp, nhà cung cấp, sản phẩm; ghi rõ dòng thiếu giá |
| T16 Doanh thu và lợi nhuận sạp | Trang |  | Số đơn, doanh thu, tiền đã thu, lợi nhuận theo ca, theo sạp, theo sản phẩm, theo khách |
| T17 Lợi nhuận theo lô | Trang |  | Từng lô: thực nhận, đã bán, còn lại, hao hụt, lợi nhuận của sạp và của đầu mối |
| T18 Hao hụt | Trang |  | Hao hụt theo sạp và ca, kèm ghi chú và người chốt |

### 3.7 Danh mục

| Màn hình | Loại | Mở từ | Nội dung chính |
|---|---|---|---|
| T19 Sạp | Trang |  | Bảng sạp, trạng thái, số nhân viên, ca hiện tại; thêm, sửa, ngừng, mở lại |
| H01 Thêm và sửa sạp | Hộp thoại | T19 | Mã sạp, tên sạp, ghi chú |
| H15 Ngừng sạp | Hộp thoại | T19 | Nêu tồn, khách nợ, ca còn dở trước khi ngừng |
| T20 Nhân viên sạp | Trang |  | Bảng nhân viên dùng ứng dụng, theo sạp; thêm, sửa, đặt lại mật khẩu, khóa, mở khóa |
| H02 Thêm và sửa nhân viên sạp | Hộp thoại | T20 | Họ tên, số điện thoại đăng nhập, sạp, mật khẩu ban đầu |
| H03 Đặt lại mật khẩu nhân viên sạp | Hộp thoại | T20 | Mật khẩu mới, nhập lại |
| H16 Khóa nhân viên sạp | Hộp thoại | T20 | Xác nhận khóa tài khoản |
| T21 Sản phẩm | Trang |  | Bảng sản phẩm, đơn vị gốc, các quy cách; thêm, sửa, ngừng |
| N03 Thêm và sửa sản phẩm | Ngăn kéo | T21 | Tên, đơn vị gốc, bảng quy cách và hệ số mặc định |
| T22 Nhà cung cấp | Trang |  | Bảng nhà cung cấp kèm số chưa trả; thêm, sửa |
| H04 Thêm và sửa nhà cung cấp | Hộp thoại | T22 | Tên, điện thoại, địa chỉ, ghi chú |

### 3.8 Hệ thống

| Màn hình | Loại | Mở từ | Nội dung chính |
|---|---|---|---|
| T23 Thông báo | Trang |  | Thông báo gửi tới Admin: sạp nhận thiếu, quá hạn giá báo, sạp chưa chốt ca |
| H12 Soạn thông báo chung | Hộp thoại | T23 | Gửi tới tất cả hoặc chọn sạp, tiêu đề, nội dung |
| T23 Thông báo, thẻ Thông báo chung đã gửi | Trạng thái của trang |  | Thẻ Thông báo chung đã gửi: nơi nhận, thời gian, số người đã xem |
| T24 Nhật ký thao tác | Trang |  | Ai làm gì, lúc nào, giá trị trước và sau. Lọc theo sạp, người, loại thao tác, ngày |
| T25 Cài đặt | Trang |  | Giờ chuyển ngày, giờ nhắc, hạn giá báo, thời hạn lưu ảnh và video, tài khoản Admin |
| H17 Đổi mật khẩu Admin | Hộp thoại | T25 | Mật khẩu hiện tại, mật khẩu mới, nhập lại |
| Danh sách hộp thoại xác nhận | Danh mục | T25 | Toàn bộ hộp xác nhận xếp theo ba mức độ, xem mục 3.10 |
| T26 Nhân viên đầu mối | Trang |  | Tài khoản dùng CRM ngoài chủ đầu mối: quyền, phạm vi sạp, trạng thái; thêm, phân quyền, đặt lại mật khẩu, khóa. Chỉ chủ đầu mối thấy mục này |
| H19 Thêm nhân viên đầu mối | Hộp thoại | T26 | Họ tên, số điện thoại, mật khẩu ban đầu, mẫu quyền; lưu xong chuyển sang T27 |
| H20 Đặt lại mật khẩu nhân viên đầu mối | Hộp thoại | T26 | Mật khẩu mới, nhập lại |
| H21 Khóa nhân viên đầu mối | Hộp thoại | T26 | Nêu quyền và phạm vi đang có, hậu quả khi khóa |
| T27 Phân quyền nhân viên đầu mối | Trang | T26 | Bảng quyền theo chức năng với ba mức Không, Chỉ xem, Được thao tác; mẫu quyền chọn nhanh; phạm vi sạp; công tắc giá vốn |
| T28 Phiếu nhập hàng khi nhân viên bị giới hạn quyền | Trạng thái của trang |  | Minh họa góc nhìn của nhân viên đầu mối: thanh bên chỉ còn mục được cấp, danh sách chỉ gồm sạp được gán, không có cột lợi nhuận đầu mối |

### 3.9 Trạng thái chung của mọi trang

| Màn hình | Loại | Mở từ | Nội dung chính |
|---|---|---|---|
| Danh sách không có kết quả | Trạng thái chung |  | Bộ lọc không ra kết quả, có nút Xóa bộ lọc |
| Chưa có dữ liệu | Trạng thái chung |  | Hệ thống mới bắt đầu, tồn bằng 0, có nút tạo phiếu đầu tiên |
| Đang tải | Trạng thái chung |  | Khung xám chạy sáng thay cho số liệu và dòng bảng |
| Mất mạng, lỗi tải dữ liệu | Trạng thái chung |  | Dải báo mất mạng, nút Thử lại, giữ dữ liệu đang nhập |
| Lỗi nhập liệu trên form | Trạng thái chung |  | Dải tóm tắt lỗi, ô lỗi viền đỏ, câu báo lỗi ngay dưới dòng |
| Lỗi nhập liệu trong hộp thoại | Trạng thái chung |  | Ô lỗi viền đỏ và câu báo lỗi trong hộp thoại |
| Không có quyền xem | Trạng thái chung |  | Nhân viên đầu mối mở một mục chưa được cấp: nêu lý do và người cần báo, có nút về Tổng quan |

### 3.10 Hộp thoại xác nhận

Mẫu chung: biểu tượng tròn theo mức độ, câu hỏi nêu rõ đối tượng, một dòng nói hậu quả, khung giá trị trước và sau nếu có, nút Hủy bên trái nút thực hiện. Hộp mức đỏ có thêm ô tích "Tôi hiểu thao tác này không hoàn tác được". Sau khi đồng ý, hiện thông báo ngắn ở cuối màn hình.

| Mã | Câu hỏi mẫu | Hiện khi | Mức độ |
|---|---|---|---|
| X01 | Gửi phiếu PN-081226-04 cho Sạp C3? | Bấm Gửi cho sạp ở T04 Tạo phiếu | Xanh, xác nhận thường |
| X02 | Lưu thay đổi phiếu PN-081226-02? | Bấm Lưu khi sửa phiếu đang chờ sạp nhận | Vàng, sửa dữ liệu đã có |
| X03 | Rời trang mà chưa lưu? | Rời trang tạo hoặc sửa khi chưa lưu | Vàng, sửa dữ liệu đã có |
| X04 | Xóa dòng Xà lách khỏi phiếu? | Bấm Xóa dòng ở T05 khi dòng không về hàng | Đỏ, không hoàn tác |
| X05 | Sửa giá báo sạp đã nhập? | Sửa ô giá báo mà sạp đã nhập ở T05 | Vàng, sửa dữ liệu đã có |
| X06 | Xác nhận nhận hàng thay Sạp B5? | Bấm Cập nhật đã nhận hàng ở H14 Nhận hàng thay | Vàng, sửa dữ liệu đã có |
| X07 | Lưu điều chỉnh tồn? | Bấm Lưu điều chỉnh ở H05 | Vàng, sửa dữ liệu đã có |
| X08 | Lưu thay đổi sản phẩm Cà tím? | Bấm Lưu thay đổi khi sửa sạp, nhân viên, sản phẩm, nhà cung cấp | Xanh, xác nhận thường |
| X09 | Ngừng sản phẩm Cà chua? | Bấm Ngừng ở T21 Sản phẩm | Vàng, sửa dữ liệu đã có |
| X10 | Xóa sản phẩm Bí đỏ? | Bấm Xóa với sản phẩm chưa có giao dịch | Đỏ, không hoàn tác |
| X11 | Xóa quy cách Bịch 10 kg của Cà tím? | Bấm biểu tượng thùng rác ở N03 Sửa sản phẩm | Đỏ, không hoàn tác |
| X12 | Mở khóa tài khoản Lê Văn Tài? | Bấm Mở khóa ở T20 Nhân viên | Xanh, xác nhận thường |
| X13 | Đặt lại mật khẩu của Trần Thị Mai? | Bấm Đặt lại mật khẩu ở H03 | Vàng, sửa dữ liệu đã có |
| X14 | Gửi thông báo tới 2 sạp? | Bấm Gửi thông báo ở H12 | Xanh, xác nhận thường |
| X15 | Lưu cài đặt? | Bấm Lưu cài đặt ở T25 | Vàng, sửa dữ liệu đã có |
| X16 | Đăng xuất khỏi CRM? | Bấm nút đăng xuất ở cuối thanh bên | Xanh, xác nhận thường |
| X17 | Mở lại Sạp D2? | Bấm Mở lại ở T19 Sạp | Xanh, xác nhận thường |
| X18 | Đổi giá bán mặc định thay sạp? | Sửa ô giá bán mặc định ở T05 sau khi sạp đã nhận | Vàng, sửa dữ liệu đã có |
| X19 | Ngừng khách sỉ Quán cơm Út Mười? | Bấm Ngừng khách ở hộp Sửa khách sỉ | Vàng, sửa dữ liệu đã có |
| X20 | Lưu thay đổi khách sỉ? | Bấm Lưu thay đổi ở hộp Sửa khách sỉ | Xanh, xác nhận thường |
| X21 | Lưu quyền của Trương Văn Bình? | Bấm Lưu quyền ở T27 | Vàng, sửa dữ liệu đã có |
| X22 | Mở khóa tài khoản Nguyễn Hữu Phát? | Bấm Mở khóa ở T26 | Xanh, xác nhận thường |
| X23 | Đặt lại mật khẩu của Trương Văn Bình? | Bấm Đặt lại mật khẩu ở H20 | Vàng, sửa dữ liệu đã có |

Chín hộp xác nhận có thêm ô nhập hoặc bảng nên đã vẽ thành màn hình riêng:

| Mã | Hộp thoại | Hiện khi |
|---|---|---|
| H06 | Xác nhận phiếu thiếu hàng | Bấm Xác nhận phiếu thiếu hàng ở T05 |
| H07 | Hoàn tất phiếu | Bấm Hoàn tất ở T05 khi đủ giá |
| H08 | Hủy phiếu | Bấm Hủy phiếu ở phiếu nháp hoặc chờ nhận |
| H09 | Đánh dấu đã trả nhà cung cấp | Bấm Đánh dấu đã trả ở T14 |
| H10 | Bỏ đánh dấu đã trả | Bấm Bỏ đánh dấu ở T14, thẻ Đã trả |
| H11 | Chốt ca thay | Bấm Chốt thay ở T10 |
| H15 | Ngừng sạp | Bấm Ngừng ở T19 |
| H16 | Khóa nhân viên sạp | Bấm Khóa ở T20 |
| H21 | Khóa nhân viên đầu mối | Bấm Khóa ở T26 |

Thêm mới (sạp, nhân viên, nhà cung cấp, khách sỉ) và lưu nháp phiếu không hỏi lại.

---

## 4. Khung giao diện

- **Thanh bên, rộng 240px, nền trắng:** ô tên đầu mối ở trên cùng; các mục xếp theo nhóm (Nhập hàng, Kho, Hoạt động của sạp, Công nợ, Báo cáo, Danh mục, Hệ thống), mỗi mục có biểu tượng; mục đang mở có nền xanh nhạt; số việc chờ hiện bên phải mục; ô tài khoản Admin và nút đăng xuất ở dưới cùng.
- **Thanh trên, cao 56px, nền trắng:** nút thu gọn thanh bên; đường dẫn vị trí; ô tìm chức năng có phím tắt Ctrl K; nút "Tạo mới" mở menu tám loại; chuông mở bảng thông báo; nút trợ giúp.
- **Vùng nội dung:** nền xám xanh rất nhạt, lề 20px trên và 24px hai bên, các khối cách nhau 16px. Tiêu đề trang cỡ 20px kèm một dòng mô tả; nút hành động của trang nằm bên phải tiêu đề.
- **Thứ tự trong một trang danh sách:** tiêu đề, dải chỉ số (nếu có), rồi một khối trắng gồm thẻ tab, hàng bộ lọc, bảng, phân trang.
- **Ngăn kéo** rộng 540 đến 800px, trượt từ bên phải, nền phía sau tối đi. **Hộp thoại** rộng 440 đến 580px, nằm giữa, cách mép trên 150px.

---

## 5. Phong cách

| Thành phần | Giá trị |
|---|---|
| Font | Inter cho toàn bộ giao diện; chữ số cùng bề rộng để các cột số thẳng hàng |
| Cỡ chữ | Tiêu đề trang 20; số lớn 22 đến 26; tiêu đề khối 15; nội dung 14; thanh bên và nút 13,5; chữ phụ 12 đến 13 |
| Màu chính | Xanh `#0D8558`; xanh đậm cho chữ và liên kết `#0B6B47`; nền xanh nhạt `#E6F4EC` |
| Nền và viền | Nền trang `#F3F6F4`; khối trắng `#FFFFFF`; viền `#DFE6E2`; đường kẻ trong bảng `#EDF1EF` |
| Chữ | Chính `#14201A`; phụ `#55635C`; mờ `#6B7872` |
| Trạng thái | Xanh lá: tốt, hoàn tất. Xanh dương: đang chờ. Cam: cần chú ý. Đỏ `#B42318`: lỗi, xóa. Vàng: thiếu giá. Xám: nháp, đã ngừng |
| Bo góc | Khối 12; nút và ô nhập 8; nhãn 6; hộp thoại 14 |
| Bóng | Khối trong trang không đổ bóng, chỉ có viền. Bóng chỉ dùng cho bảng thả xuống, hộp thoại, ngăn kéo |
| Kích thước | Nút và ô nhập cao 36 (bản nhỏ 32 đến 34); dòng bảng khoảng 44 đến 56 |
| Biểu đồ | Một trục; kỳ này nét liền xanh, kỳ trước nét đứt xám; màu phân loại: xanh lá, xanh dương, cam, tím, xám cho phần còn lại |

---

## 6. Thành phần dùng chung

- **Nút:** chính (nền xanh), phụ (viền), chữ (không viền), nguy hiểm (nền đỏ), nguy hiểm viền. Có trạng thái rê chuột, đang bấm, bị khóa.
- **Ô nhập:** viền đổi màu khi rê chuột; viền xanh kèm quầng sáng khi đang nhập; viền đỏ và câu báo lỗi ngay dưới khi sai.
- **Ô chọn có tìm kiếm:** gõ để lọc, không dấu vẫn tìm được, có dòng mô tả phụ; danh sách dài thì tìm phía máy chủ.
- **Checkbox và radio:** tự thiết kế, không dùng kiểu mặc định của trình duyệt; có trạng thái rê chuột, đang chọn bằng bàn phím, bị khóa.
- **Nhóm nút chọn một** (kỳ, sạp, chỉ số biểu đồ) và **thẻ tab có số đếm**.
- **Ô chọn khoảng ngày:** danh sách kỳ có sẵn bên trái, lịch hai tháng bên phải.
- **Bảng:** tiêu đề cột nền nhạt, số canh phải, dòng đổi nền khi rê chuột, bảng rộng thì cuộn ngang trong khối; phân trang ở chân bảng.
- **Nhãn trạng thái** có chấm màu; **ô mã sạp** (A1, B5) dùng thống nhất ở mọi bảng.
- **Dải chỉ số:** các ô liền nhau trong một khối, ngăn bằng đường kẻ.
- **Dải thông báo trong trang:** xanh dương (thông tin), vàng (cảnh báo), đỏ (lỗi), xám (đã khóa).
- **Hộp thoại, ngăn kéo, hộp xác nhận, thông báo ngắn cuối màn hình.**
- **Trạng thái trống, đang tải, lỗi** theo mục 3.9.

### Chuyển động

- Chuyển trang: các khối trượt nhẹ lên và hiện dần, lần lượt từ trên xuống.
- Biểu đồ vẽ dần từ trái sang phải; thanh tỷ trọng và cột báo cáo mọc ra từ gốc.
- Hộp thoại phóng nhẹ ra, ngăn kéo trượt vào từ phải, bảng thả xuống bật ra; nền tối mờ dần.
- Nút, dòng bảng, mục thanh bên đổi màu mượt khi rê chuột.
- Máy bật chế độ giảm chuyển động của hệ điều hành thì tắt toàn bộ hiệu ứng.

---

## 7. Vue hay React

**Đã chốt ngày 08/12/2026: dùng Vue.** Phần so sánh dưới đây giữ lại để tham khảo.

Tình hình tại ngày 08/12/2026:

- Vue: bản ổn định là dòng 3.5. Bản 3.6 chưa phát hành chính thức.
- React: bản hiện tại là 19.3, phát hành tháng 9/2026.
- Laravel có bộ khởi tạo chính thức cho cả hai: React dùng shadcn/ui, Vue dùng shadcn-vue. Cả hai đều kèm TypeScript và Inertia.

| Tiêu chí | Vue 3 | React 19 |
|---|---|---|
| Độ khó khi bắt đầu | Thấp hơn. Cú pháp gần HTML, ít khái niệm phải học | Cao hơn. Phải nắm JSX và cách quản lý trạng thái |
| Viết form nhập liệu | Gọn. Ràng buộc hai chiều có sẵn | Dài hơn, thường cần thêm thư viện form |
| Bộ thành phần cho trang quản trị | Đủ dùng: shadcn-vue, PrimeVue, Element Plus | Nhiều và đầy đủ nhất. Ant Design 6 có sẵn gần hết những gì CRM này cần |
| Thư viện và tài liệu | Ít hơn React | Nhiều nhất |
| Tìm người làm | Ít hơn | Nhiều hơn |
| Hợp với Laravel | Bộ khởi tạo chính thức | Bộ khởi tạo chính thức |
| Liên quan tới app Flutter | Không dùng chung mã | Không dùng chung mã |
| Giao diện đạt được | Như nhau. Phong cách ở mục 5 làm được trên cả hai | Như nhau |

**Đề xuất: Vue 3 với TypeScript, bộ thành phần shadcn-vue trên Tailwind.**

Lý do:

- CRM này phần lớn là form và bảng. Vue viết hai loại màn hình này gọn hơn.
- Plan cũ đã chọn Vue, nên nhiều khả năng người làm đã quen Vue.
- shadcn-vue là bộ đi kèm bộ khởi tạo chính thức của Laravel. Mã của từng thành phần nằm trong dự án, nên chỉnh được đúng theo quy định ở mục 5 và 6, giữ giao diện đồng nhất.

Nên chọn React nếu rơi vào một trong hai trường hợp:

- Người viết mã quen React hơn Vue.
- Muốn dùng nguyên bộ Ant Design để dựng nhanh, chấp nhận giao diện mang dáng Ant Design.

Điều quyết định là người viết mã quen bộ nào hơn. Chất lượng giao diện cuối cùng không phụ thuộc vào lựa chọn này.

---

## 8. Việc tiếp theo

1. Đã xong: chọn Vue, chọn màu và phong cách, dựng đủ 66 màn hình mẫu, rà đối chiếu với plan.
2. Đang chờ: khách hàng duyệt bộ mẫu qua tệp `Mau-giao-dien-CRM-cho-dau-moi.html`.
3. Hai điểm suy ra từ plan cần khách xác nhận: khách sỉ đã ngừng thì không chọn được khi tạo đơn mới nhưng vẫn giữ số nợ; khi mất mạng thì giữ dữ liệu đang nhập trên form.
4. Kế tiếp: thiết kế giao diện app cho nhân viên sạp trên iPad và điện thoại.
5. Sau khi chốt giao diện: mô hình dữ liệu, API, lộ trình làm.

---

## Nguồn tham khảo cho mục 7

- Vue, tình hình phát hành tháng 11/2026: https://dev.to/aloisseckar/new-in-vue-november-2026-4l2m
- React 19.3: https://react.dev/blog/2026/09/09/react-19-3
- Ant Design 6: https://ant.design/docs/react/migration-v6
- Bộ khởi tạo của Laravel: https://laravel.com/starter-kits
