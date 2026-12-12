# Plan chức năng hệ thống CRM chợ đầu mối (bản đã thống nhất ngày 08/12/2026)

- **Ngày viết:** 08/12/2026.
- **Cập nhật 08/12/2026, lúc thiết kế giao diện:** Admin làm thay sạp được thêm ba việc: đổi giá bán mặc định, tạo và sửa khách sỉ, nhập hao hụt khi chốt ca thay. Phần bán hàng và tiền của sạp Admin vẫn chỉ xem.
- **Cập nhật 08/12/2026, thêm nhân viên đầu mối:** CRM không còn chỉ một tài khoản. Chủ đầu mối tạo thêm nhân viên đầu mối và cấp quyền theo từng chức năng, kèm quyền riêng về giá vốn và phạm vi sạp. Chi tiết ở mục 2.5; mục này có vài điểm suy ra đang chờ xác nhận.
- **Thay cho:** các phần nghiệp vụ tương ứng trong `PLAN_CRM_FLUTTER.md` (bản 04/12/2026).
- **Nguồn:** buổi phân tích từng chức năng với chủ dự án ngày 08/12/2026. Chi tiết từng quyết định nằm trong `CHUC_NANG_HE_THONG_CRM.md`.

**Tài liệu này gồm gì**

- Mọi chức năng đã phân tích xong: tài khoản, sạp, sản phẩm và đơn vị bán, nhà cung cấp và công nợ nhà cung cấp, phiếu nhập hàng, lô và tồn kho, bán hàng, thanh toán, công nợ khách của sạp và khách trả lại hàng, ca và chốt ca, điều chỉnh tồn, báo cáo, thông báo, nhật ký, nền tảng app.
- Mọi điểm trong tài liệu đã được chủ dự án nói rõ hoặc duyệt. Không còn điểm chờ xác nhận.
- Phụ lục so sánh với plan cũ, dành cho người đã làm theo plan cũ.

**Tài liệu này chưa gồm gì**

- **Kiến trúc kỹ thuật, mô hình dữ liệu và API.** Buổi phân tích chỉ bàn nghiệp vụ.

**Mã nguồn và dữ liệu cũ**

- Chủ dự án quyết định ngày 08/12/2026: bỏ dữ liệu và mã nguồn đã làm theo plan cũ, bắt đầu lại theo plan này.

---

## 1. Tổng quan

### 1.1 Mô hình kinh doanh

- Hệ thống phục vụ **một đầu mối**. Chủ đầu mối là Admin.
- Các **sạp là đại lý**: nhận hàng của đầu mối về bán cho khách của sạp. Mỗi sạp hoạt động riêng biệt.
- **Nhà cung cấp** giao hàng cho đầu mối; hàng đi thẳng về sạp.

Có ba mức giá:

| Giá | Giữa ai với ai | Ai nhập | Ai thấy |
|---|---|---|---|
| Giá vốn | Đầu mối trả nhà cung cấp | Admin | Chỉ Admin |
| Giá báo | Đầu mối bán cho sạp. Sạp báo về sau khi bán | Sạp. Admin nhập thay được | Admin và sạp |
| Giá bán cho khách | Sạp bán cho khách của sạp. Nhập trên từng đơn | Sạp | Admin và sạp |

Thông thường ở chợ đầu mối, sạp nhận hàng về bán, bán xong mới báo giá từng sản phẩm của đợt nhập đó về đầu mối. Sau đó đầu mối mới chốt giá vốn với nhà cung cấp.

Hai loại lợi nhuận:

- **Lợi nhuận của đầu mối** = (giá báo − giá vốn) × số lượng sạp thực nhận.
- **Lợi nhuận của sạp** = tiền bán cho khách − giá mua của đúng phần hàng đã bán, với giá mua tính theo giá báo.

### 1.2 Ba phần của hệ thống

| Phần | Người dùng | Việc chính |
|---|---|---|
| CRM (web văn phòng) | Admin | Danh mục, phiếu nhập hàng, giá vốn, điều chỉnh tồn, công nợ nhà cung cấp, báo cáo, chốt ca thay, xem doanh thu và công nợ khách của từng sạp |
| App (iPad và điện thoại) | Nhân viên sạp | Nhận hàng, đặt giá bán mặc định, bán hàng, ghi nợ và thu nợ khách, chốt ca, nhập giá báo, xem doanh thu và lợi nhuận của sạp |
| Máy chủ | Dùng chung | Kiểm quyền, trừ tồn theo lô, tính lợi nhuận, lưu lịch sử |

### 1.3 Nguyên tắc chung

- **Chỉ tính trên sổ.** Hàng không vào sổ, ví dụ hàng nhà cung cấp cho thêm, là việc riêng của sạp.
- **Mỗi sạp riêng biệt.** Sạp không thấy bất kỳ dữ liệu nào của sạp khác. Không có chuyển hàng giữa sạp.
- **Sạp bán hết hay không là việc của sạp.** Hàng không bán được hoặc hao hụt không trừ vào lợi nhuận sạp trên hệ thống.
- **CRM không quản lý tiền sạp phải trả đầu mối.** CRM chỉ cần biết lợi nhuận.
- **Mọi thao tác cần có mạng.** Chế độ mất mạng tạm thời chưa làm.
- **Quyền được kiểm trên máy chủ**, không chỉ ẩn nút trên giao diện.

### 1.4 Thuật ngữ

| Thuật ngữ | Nghĩa |
|---|---|
| Đầu mối | Bên phân phối hàng cho các sạp. Admin là chủ đầu mối |
| Sạp | Đại lý nhận hàng của đầu mối về bán |
| Phiếu nhập hàng | Phiếu Admin lập cho một sạp, liệt kê hàng giao trong một lần |
| Lô | Một dòng của phiếu nhập hàng sau khi sạp đã nhận. Tồn và giá gắn với lô |
| Giá bán mặc định | Giá dự kiến sạp bán cho khách, gắn với lô. App nạp sẵn giá này khi tạo đơn |
| Đơn vị gốc | Đơn vị dùng để tính tồn của một sản phẩm, thường là kg |
| Quy cách | Cách đóng gói có hệ số quy đổi ra đơn vị gốc, ví dụ bịch 10 kg, thùng 20 kg |
| Ca | Khoảng làm việc của một sạp, mang tên một ngày. Xem mục 8 |
| Hao hụt | Phần hàng hư, mất, được ghi khi sạp kiểm tồn lúc chốt ca |
| Khách lẻ | Khách mua không cần ghi tên, bắt buộc trả đủ |
| Khách sỉ | Khách có tên trong danh sách của sạp, được mua nợ |

---

## 2. Tài khoản và phân quyền

### 2.1 Hai loại tài khoản

| Loại | Số lượng | Dùng | Quyền |
|---|---|---|---|
| Admin (chủ đầu mối) | Một tài khoản | CRM | Toàn quyền |
| Nhân viên đầu mối | Nhiều, do chủ đầu mối tạo | CRM | Theo từng chức năng, theo quyền giá vốn và theo phạm vi sạp được cấp (mục 2.5) |
| Nhân viên sạp | Mỗi sạp có thể có nhiều nhân viên | App | Mọi nhân viên trong một sạp có cùng chức năng |

Ở sạp không có vai trò trung gian như trưởng điểm, và nhân viên sạp không có quyền cấp riêng cho từng người. Quyền cấp riêng chỉ áp dụng cho nhân viên đầu mối trên CRM.

### 2.2 Nhân viên sạp làm được

- Xem phiếu nhập hàng gửi tới sạp, nhận hàng, đặt lại giá bán mặc định, nhập giá báo.
- Tạo đơn bán, sửa đơn khi ca còn mở.
- Tạo khách sỉ của sạp, ghi nợ, thu nợ và đảo thu nợ.
- Kiểm tồn, ghi hao hụt, chốt ca.
- Nhận hàng khách trả lại.
- Xem tồn, doanh thu, công nợ khách và lợi nhuận của sạp mình.

### 2.3 Nhân viên sạp không thấy

- Giá vốn, lợi nhuận của đầu mối, công nợ nhà cung cấp.
- Bất kỳ dữ liệu nào của sạp khác, kể cả tồn.

### 2.4 Admin

- Admin tạo và khóa tài khoản nhân viên, gán nhân viên vào sạp.
- Nhân viên đăng nhập bằng số điện thoại và mật khẩu. Nhân viên quên mật khẩu thì Admin đặt lại trên CRM.
- Một tài khoản đăng nhập được cùng lúc trên iPad và điện thoại.
- Hai nhân viên cùng sạp dùng chung một iPad thì thao tác ghi theo tài khoản đang đăng nhập trên máy. App không có nút đổi nhanh người dùng.
- App của sạp không hiện tên nhà cung cấp trên phiếu và lô, chỉ hiện mã phiếu và ngày nhận.
- App của sạp cho đăng nhập bằng vân tay hoặc khuôn mặt trên máy có hỗ trợ. Lần đầu trên mỗi máy vẫn đăng nhập bằng mật khẩu, sau đó app mời bật; bật và tắt lại trong mục Tài khoản. Vân tay và khuôn mặt do máy giữ, hệ thống không lưu. Không xác nhận được thì đăng nhập bằng mật khẩu. Sau khi đổi mật khẩu, Admin đặt lại mật khẩu hoặc khóa tài khoản thì phải đăng nhập lại bằng mật khẩu và bật lại. CRM web của Admin không dùng cách này.
- Mỗi nhân viên thuộc đúng một sạp. Không có chức năng chuyển nhân viên sang sạp khác; khi cần thì khóa tài khoản cũ và tạo tài khoản mới.
- Admin không bán hàng.
- Những việc Admin làm thay sạp đều thực hiện trên CRM: nhận hàng thay, nhập giá báo thay, đổi giá bán mặc định thay, tạo và sửa khách sỉ thay, chốt ca thay (có thể nhập hao hụt). Phần bán hàng và tiền của sạp, gồm đơn bán, thu nợ, đảo thu nợ và khách trả hàng, Admin chỉ xem.

### 2.5 Nhân viên đầu mối trên CRM

**Tài khoản**

- Chỉ chủ đầu mối tạo, sửa, khóa, mở khóa, đặt lại mật khẩu và cấp quyền cho nhân viên đầu mối. Tài khoản chủ không khóa và không xóa được.
- Nhân viên đầu mối đăng nhập CRM bằng số điện thoại và mật khẩu, cùng trang đăng nhập với chủ. Họ không dùng app của sạp.
- Quyền mới áp dụng ngay sau khi lưu, kể cả khi nhân viên đang đăng nhập. Tài khoản bị khóa thì bị đăng xuất, quyền đã cấp và lịch sử thao tác vẫn giữ.

**Quyền theo từng chức năng**

Mỗi chức năng có ba mức: Không, Chỉ xem, Được thao tác.

| Nhóm | Chức năng | Được thao tác gồm |
|---|---|---|
| Nhập hàng và kho | Phiếu nhập hàng | Tạo, sửa, hủy phiếu; nhận hàng thay; nhập giá báo thay; xác nhận thiếu hàng; hoàn tất |
| | Tồn kho | Đổi giá bán mặc định thay sạp |
| | Điều chỉnh tồn | Tạo điều chỉnh tồn |
| Hoạt động của sạp | Đơn bán và khách trả hàng | Chỉ có mức xem |
| | Ca và chốt ca | Chốt ca thay sạp, nhập hao hụt |
| Công nợ | Khách của sạp | Tạo và sửa khách sỉ thay sạp |
| | Nhà cung cấp | Đánh dấu và bỏ đánh dấu đã trả |
| Báo cáo | Doanh thu sạp, lợi nhuận theo lô, hao hụt | Chỉ có mức xem |
| | Lợi nhuận đầu mối | Chỉ có mức xem |
| Danh mục | Sạp, Nhân viên sạp, Sản phẩm, Nhà cung cấp | Thêm, sửa, ngừng hoặc khóa; cấp riêng cho từng danh mục |
| Hệ thống | Thông báo | Soạn thông báo chung |
| | Nhật ký | Chỉ có mức xem |

- Có sẵn ba mẫu quyền để chọn nhanh: Thủ kho, Kế toán, Chỉ xem. Chọn mẫu xong vẫn chỉnh được từng mục.
- Mục Nhân viên đầu mối và mục Cài đặt chỉ chủ đầu mối dùng, không cấp cho ai.

**Giá vốn và lợi nhuận đầu mối**

- Là một quyền riêng, mặc định tắt, chủ đầu mối bật cho từng người.
- Khi tắt: không thấy giá vốn và lợi nhuận đầu mối ở mọi trang, và không nhập được giá vốn.

**Phạm vi sạp**

- Mỗi nhân viên đầu mối được gán tất cả sạp, hoặc một số sạp do chủ đầu mối chọn.
- Nhân viên chỉ thấy và thao tác trên phiếu nhập, tồn kho, đơn bán, ca, công nợ khách, báo cáo và thông báo của các sạp trong phạm vi. Sản phẩm và nhà cung cấp là danh mục chung.

**Cách đọc các mục khác của plan**

- Chỗ nào ghi "Admin" làm một việc trên CRM thì hiểu là chủ đầu mối, hoặc nhân viên đầu mối có quyền thao tác ở chức năng đó và có sạp liên quan trong phạm vi.

**Điểm suy ra, chờ xác nhận**

- Hai mục Công nợ nhà cung cấp và Báo cáo lợi nhuận đầu mối chỉ cấp được cho người đã có quyền giá vốn, vì số liệu ở đó tính từ giá vốn.
- Nhập giá vốn cần đồng thời quyền giá vốn và quyền thao tác Phiếu nhập hàng.
- Người bị giới hạn sạp xem Công nợ nhà cung cấp thì chỉ thấy phần nợ từ phiếu của các sạp trong phạm vi.
- Tổng quan luôn hiện, nhưng chỉ gồm các khối thuộc chức năng được xem và sạp trong phạm vi.
- Nội dung ba mẫu quyền: Thủ kho được thao tác Phiếu nhập hàng và Tồn kho; Kế toán được thao tác Phiếu nhập hàng, Công nợ nhà cung cấp, Khách của sạp và có quyền giá vốn; Chỉ xem không thao tác mục nào.
- Một số điện thoại chỉ dùng cho một tài khoản trong toàn hệ thống.
- Sạp tạo sau này tự vào phạm vi của người được gán "tất cả sạp", không tự vào phạm vi của người được chọn sạp.

---

## 3. Danh mục

### 3.1 Sạp

- Admin tạo, sửa và ngừng sạp.
- Sạp đã ngừng vẫn giữ nguyên lịch sử.
- Ngừng một sạp đang còn tồn hoặc còn khách nợ thì sạp tự xử lý phần còn lại. Hệ thống không có bước xử lý riêng.

### 3.2 Sản phẩm và đơn vị bán

- Admin tạo, sửa và ngừng sản phẩm. Sản phẩm đã có giao dịch thì chỉ ngừng, không xóa.
- Danh mục sản phẩm dùng chung cho mọi sạp.

Thực tế có sản phẩm bán theo ký, có sản phẩm bán theo bịch hoặc theo thùng, và có lúc sạp tách thùng ra bịch để bán. Cách xử lý:

- Mỗi sản phẩm có một **đơn vị gốc** để tính tồn, thường là kg. Sản phẩm không tính theo kg, ví dụ bán theo bó, thì đơn vị gốc là bó.
- Mỗi sản phẩm có các **quy cách** kèm hệ số mặc định, ví dụ cà tím: bịch = 10 kg, thùng = 20 kg.
- Trọng lượng của bịch, thùng có thể khác nhau ở mỗi lần nhập. Vì vậy trên mỗi dòng phiếu nhập hàng, Admin chọn quy cách nhập và sửa được hệ số của lần nhập đó. Hệ số này gắn với lô.
- Tồn của lô luôn tính theo đơn vị gốc.
- Khi nhận hàng và khi bán, người dùng chọn quy cách rồi nhập số lượng và giá theo quy cách đó. Hệ thống tự quy đổi ra đơn vị gốc để trừ tồn và tính lợi nhuận.
- Tách thùng ra bịch không cần thao tác nào, vì tồn tính theo đơn vị gốc.
- Bịch, thùng không cân đều thì phần lệch dồn vào hao hụt lúc chốt ca. Chủ dự án chấp nhận.

Ví dụ với cà tím, thùng = 20 kg, bịch = 10 kg:

| Việc | Người dùng nhập | Tồn của lô (kg) |
|---|---|---:|
| Nhận hàng | 100 thùng | 2.000 |
| Bán | 3 thùng | 1.940 |
| Tách thùng ra bán | 2 bịch | 1.920 |
| Bán theo ký | 15 kg | 1.905 |

**Bán theo quy cách khác quy cách nhập (chủ dự án duyệt ngày 08/12/2026)**

Vấn đề: lô nhập theo thùng, giá báo và giá vốn cũng theo thùng, nhưng sạp có lúc bán theo bịch hoặc theo ký. Hệ thống vẫn phải trừ đúng tồn và tính đúng lợi nhuận.

Cách giải quyết: mọi phép tính bên trong đều quy về đơn vị gốc; quy cách chỉ là cách nhập và cách hiển thị.

1. **Khi nhận hàng, hệ thống tính sẵn cho lô:** số lượng theo đơn vị gốc (số lượng nhập × hệ số của lần nhập) và giá theo đơn vị gốc (giá theo quy cách nhập ÷ hệ số). Ví dụ 100 thùng × 20 kg, giá báo 300.000đ một thùng, thì lô có 2.000 kg và giá báo 15.000đ một kg.
2. **Khi bán, sạp chọn một trong ba cách nhập số lượng:** theo quy cách nhập của lô (dùng hệ số của lô), theo đơn vị gốc, hoặc theo quy cách khác của sản phẩm (dùng hệ số mặc định của sản phẩm, sạp sửa được trên dòng bán nếu thực tế khác).
3. **Trừ tồn** bằng số lượng bán × hệ số, theo đơn vị gốc.
4. **Giá bán mặc định** của dòng bằng giá mặc định theo đơn vị gốc × hệ số của quy cách bán. Sạp sửa được như bình thường.
5. **Giá mua của dòng bán** (để tính lợi nhuận sạp) bằng số lượng theo đơn vị gốc × giá báo theo đơn vị gốc của lô.
6. **Lợi nhuận của đầu mối** tính theo quy cách nhập, nên không phụ thuộc cách sạp bán.
7. **Báo cáo số lượng** dùng đơn vị gốc, kèm quy đổi ra quy cách nhập để dễ đọc. Ví dụ tồn 1.905 kg, tương đương 95 thùng và 5 kg.
8. **Kiểm tồn lúc chốt ca:** sạp nhập số thực còn theo đơn vị gốc hoặc theo quy cách nhập, app tự quy đổi.
9. **Chọn đơn vị gốc** là đơn vị nhỏ nhất mà sạp có thể bán. Sản phẩm có cân thì là kg. Sản phẩm không cân, chỉ đếm, thì là bịch hoặc bó, và thùng là quy cách gồm nhiều bịch.

Ví dụ một lô cà tím: nhập 100 thùng × 20 kg, giá báo 300.000đ một thùng, giá bán mặc định 340.000đ một thùng.

| Sạp bán | Giá nạp sẵn | Thành tiền | Trừ tồn | Giá mua | Lợi nhuận |
|---|---:|---:|---:|---:|---:|
| 3 thùng | 340.000đ một thùng | 1.020.000đ | 60 kg | 900.000đ | 120.000đ |
| 2 bịch 10 kg | 170.000đ một bịch | 340.000đ | 20 kg | 300.000đ | 40.000đ |
| 15 kg | 17.000đ một kg | 255.000đ | 15 kg | 225.000đ | 30.000đ |

Sau ba lần bán, lô còn 1.905 kg trên sổ.

Hai giới hạn cần biết:

- Hệ số chỉ là con số khai báo. Thùng thực tế nặng nhẹ khác hệ số thì tồn sổ lệch với hàng thật; phần lệch được xử lý lúc chốt ca như đã chốt.
- Tiền được làm tròn đến đồng ở từng dòng, nên tổng giá mua khi bán hết một lô có thể lệch vài đồng so với số lượng nhập × giá báo.

### 3.3 Nhà cung cấp

- Admin tạo và sửa nhà cung cấp: tên, điện thoại, địa chỉ, ghi chú.
- Nhà cung cấp được chọn trên từng dòng của phiếu nhập hàng.
- Công nợ nhà cung cấp xem mục 10.

---

## 4. Phiếu nhập hàng

Mỗi ngày Admin lập phiếu nhập hàng cho từng sạp, mỗi chuyến hàng một phiếu. Sạp đối chiếu khi nhận hàng. Giá được bổ sung sau.

### 4.1 Nội dung phiếu

- Đầu phiếu: sạp, ngày, ghi chú, trạng thái.
- Một phiếu thuộc một sạp và có nhiều dòng.
- Mỗi dòng gồm: sản phẩm, nhà cung cấp, quy cách nhập và hệ số, số lượng nhập, số lượng thực nhận, giá bán mặc định, giá báo, giá vốn, ghi chú, ảnh và video.
- Mỗi dòng thuộc một nhà cung cấp, nên một phiếu có thể có nhiều nhà cung cấp.
- Trong một phiếu, cùng một sản phẩm của cùng một nhà cung cấp chỉ xuất hiện một dòng.
- Một sạp có thể có nhiều phiếu nhập hàng trong một ngày, ví dụ khi hàng về hai chuyến.
- Số lượng và ba giá trên dòng đều tính theo quy cách nhập, ví dụ theo thùng.

### 4.2 Ba giá trên mỗi dòng

| Giá | Ai nhập | Khi nào | Cần để Hoàn tất |
|---|---|---|---|
| Giá bán mặc định | Admin khi tạo phiếu. Sau khi sạp đã nhận hàng thì sạp đổi, Admin đổi thay được | Lúc tạo phiếu; lúc nhận hàng; bất cứ lúc nào khi lô còn hàng | Không |
| Giá báo | Sạp. Admin nhập thay được | Sau khi bán, thường cuối ca; trong vòng 2 ngày từ ngày nhận hàng | Có |
| Giá vốn | Admin | Thường sau khi sạp đã báo giá | Có |

### 4.3 Trạng thái

| Trạng thái | Ý nghĩa | Admin được làm | Sạp được làm |
|---|---|---|---|
| Lưu nháp | Admin đang soạn | Sửa toàn bộ, gửi, hủy | Chưa thấy phiếu |
| Chờ sạp nhận hàng | Đã gửi, chưa sản phẩm nào được nhận | Sửa toàn bộ, nhận thay, hủy | Kiểm từng dòng rồi cập nhật đã nhận hàng |
| Nhận thiếu hàng | Sạp đã nhận, có ít nhất một dòng thiếu | Xác nhận; nhập giá; đổi giá bán mặc định thay sạp; xóa dòng hàng không về | Nhập giá báo; đổi giá bán mặc định |
| Đã nhận hàng | Sạp đã nhận đủ, hoặc Admin đã xác nhận phần thiếu | Nhập giá báo và giá vốn; đổi giá bán mặc định thay sạp; xóa dòng hàng không về; bấm Hoàn tất khi đủ giá | Nhập giá báo; đổi giá bán mặc định |
| Hoàn tất | Admin đã bấm Hoàn tất | Chỉ xem | Chỉ xem |
| Hủy | Phiếu không dùng nữa | Chỉ xem | Không thấy phiếu |

Chuyển trạng thái:

- `Lưu nháp → Chờ sạp nhận hàng → Đã nhận hàng → Hoàn tất`
- `Chờ sạp nhận hàng → Nhận thiếu hàng → Đã nhận hàng`, bước sau do Admin xác nhận.
- `Lưu nháp hoặc Chờ sạp nhận hàng → Hủy`

### 4.4 Luồng hằng ngày

1. Admin lập phiếu cho từng sạp và nhập giá bán mặc định cho từng dòng. Giá báo và giá vốn thường để trống.
2. Admin gửi phiếu. Phiếu sang Chờ sạp nhận hàng và sạp thấy phiếu.
3. Hàng của một phiếu về một lần. Sạp kiểm từng dòng: dòng đủ thì tích Đủ; dòng thiếu thì nhập số lượng thực nhận; hàng không về thì nhập 0. Sạp đặt lại giá bán mặc định nếu muốn.
4. Sạp cập nhật đã nhận hàng cho phiếu. Tồn của sạp tăng ngay tại thời điểm này, theo số thực nhận của từng dòng. Mỗi dòng có số thực nhận lớn hơn 0 tạo một lô.
5. Phiếu sang Đã nhận hàng nếu không dòng nào thiếu, sang Nhận thiếu hàng nếu có dòng thiếu.
6. Với phiếu thiếu hàng, Admin và sạp trao đổi bên ngoài hệ thống. Admin bấm xác nhận, phiếu sang Đã nhận hàng.
7. Bán xong, thường là cuối ca, sạp nhập giá báo cho từng dòng.
8. Admin nhập giá vốn.
9. Khi mọi dòng có đủ giá báo và giá vốn, Admin bấm Hoàn tất.

### 4.5 Quy tắc nhận hàng

- Sạp kiểm từng dòng rồi cập nhật đã nhận hàng một lần cho cả phiếu. Không có trạng thái nhận dở.
- Tồn tăng khi sạp nhận hàng, không chờ Admin xác nhận.
- Nhận thừa thì quy về nhận đúng số lượng trên phiếu. Phần thừa thường là hàng được cho, không ghi vào phiếu và không vào sổ.
- Khi xác nhận phiếu thiếu hàng, Admin không sửa số lượng thực nhận.
- Hàng giao bù cho phần thiếu thì Admin lập phiếu mới.
- Dòng hàng không về (số thực nhận bằng 0) thì Admin có quyền xóa khỏi phiếu. Nhờ vậy dòng đó không chặn việc Hoàn tất phiếu vì thiếu giá.
- Sạp tích nhầm hoặc nhập sai số thì không sửa trên phiếu. Admin dùng điều chỉnh tồn (mục 9), và phải làm trước khi bấm Hoàn tất.
- Admin nhận hàng thay sạp được.
- Chỉ hủy được phiếu ở Lưu nháp hoặc Chờ sạp nhận hàng.
- Admin có thể sửa phiếu đúng lúc sạp đang kiểm hàng. Khi sạp bấm cập nhật đã nhận hàng, nếu phiếu đã thay đổi kể từ lúc sạp mở thì hệ thống không ghi nhận và app tải lại phiếu.
- Khi tải lại, app đánh dấu các dòng đã thay đổi để sạp xem lại. Số sạp đã nhập ở các dòng không đổi được giữ nguyên.
- Nếu phiếu đã bị hủy trong lúc sạp đang kiểm, app báo phiếu đã hủy.

### 4.6 Quy tắc về giá

- Sạp không thấy giá vốn.
- Giá bán mặc định do Admin nhập khi tạo phiếu. Khi sạp đã nhận hàng thì sạp đổi giá này. Admin đổi thay sạp được trên CRM khi lô còn hàng; sạp nhận thông báo và lần đổi có lưu lịch sử.
- Hạn nhập giá báo là 2 ngày, tính từ ngày sạp nhận hàng. Quá hạn thì CRM cảnh báo để Admin liên hệ sạp hoặc nhập thay.
- Sạp nhập và sửa giá báo của một dòng được cho tới khi dòng đó có giá vốn. Sau đó sạp không sửa nữa. Nếu lúc đó dòng chưa có giá báo thì sạp vẫn nhập được lần đầu.
- Admin sửa được giá báo bất cứ lúc nào trước khi phiếu Hoàn tất. Khi Admin sửa giá báo mà sạp đã nhập, sạp nhận thông báo.
- Mọi lần nhập và sửa giá báo đều lưu lịch sử: ai, lúc nào, giá cũ, giá mới. Admin và sạp cùng xem được.
- Trên CRM, cạnh giá báo của mỗi dòng có giá bán bình quân thực tế của lô để Admin đối chiếu.
- Khoản phải trả nhà cung cấp đã đánh dấu trả thì giá vốn của các dòng liên quan bị khóa (mục 10).
- Giá vốn không có hạn riêng. Hệ thống không chặn nhập giá vốn khi chưa có giá báo.
- Giá vốn cao hơn giá báo thì dòng đó lỗ. Hệ thống không chặn.
- Được nhập giá khi phiếu đang ở trạng thái Nhận thiếu hàng.
- Hoàn tất do Admin bấm. Hoàn tất là kết thúc phiếu: sau đó không sửa giá và không điều chỉnh tồn của các lô thuộc phiếu.
- Hoàn tất không cần giá bán mặc định và không cần đã trả tiền nhà cung cấp.

### 4.7 Ảnh và video

- Mỗi dòng tải lên được nhiều ảnh và tối đa một video. Video không quá 200 MB.
- Đính kèm là tùy chọn, kể cả khi thiếu hàng.
- Ảnh và video được lưu 2 tháng, sau đó hệ thống tự xóa.
- Việc tải lên không được chặn bước cập nhật đã nhận hàng, vì video lớn tải bằng mạng di động sẽ chậm.

---

## 5. Lô và tồn kho

### 5.1 Lô

- Mỗi dòng phiếu đã nhận tạo một lô tại sạp.
- Lô mang: sản phẩm, nhà cung cấp, ngày nhận, quy cách nhập và hệ số, số lượng nhận, số còn lại, và ba giá của dòng phiếu.
- Số còn lại của lô tính theo đơn vị gốc.

### 5.2 Tồn

Tồn của sạp là tổng số còn lại của các lô. Tồn chỉ thay đổi do năm việc:

| Việc | Tăng hay giảm | Ai làm | Mục |
|---|---|---|---|
| Nhận hàng | Tăng | Sạp, hoặc Admin nhận thay | 4 |
| Bán hàng | Giảm | Sạp | 6 |
| Khách trả lại hàng | Tăng | Sạp | 7 |
| Hao hụt lúc chốt ca | Giảm | Sạp | 8 |
| Điều chỉnh tồn | Tăng hoặc giảm | Admin | 9 |

Hàng trên sổ chỉ có một trạng thái là còn hàng. Không có trạng thái tạm giữ.

### 5.3 Xem tồn

- **Sạp:** xem tồn của sạp mình theo sản phẩm. Mở một sản phẩm thấy từng lô: ngày nhận, số còn lại, giá bán mặc định, giá báo.
- **Admin:** xem tồn của mọi sạp theo cùng cách, thêm giá vốn.

### 5.4 Khi bắt đầu dùng hệ thống

- Mọi số liệu bắt đầu từ 0: tồn kho, công nợ khách, công nợ nhà cung cấp, doanh thu và lợi nhuận.
- Hàng đang có ở sạp và các khoản nợ có từ trước không đưa vào hệ thống. Sạp tự xử lý phần đó bên ngoài.
- Không có chức năng tồn đầu kỳ và không có phiếu nhập riêng cho hàng có sẵn.

---

## 6. Bán hàng

### 6.1 Nội dung đơn

- Đầu đơn: khách lẻ hoặc một khách sỉ của sạp, tổng tiền, tiền khách đưa (mục 7).
- Mỗi dòng gồm: sản phẩm, mã lô, quy cách bán, số lượng, giá bán, thành tiền.
- Mỗi dòng thuộc đúng một lô.
- Một sản phẩm lấy từ hai lô thì thành hai dòng. Hai dòng đó có thể khác số lượng và khác giá.
- Số lượng và giá trên dòng tính theo quy cách bán mà sạp chọn: ký, bịch hoặc thùng.

### 6.2 Luồng tạo đơn

1. Sạp chọn sản phẩm.
2. Sạp chọn lô, chọn quy cách bán và nhập số lượng.
3. Dòng nạp sẵn giá bán mặc định của lô. Sạp sửa giá được trước khi lưu.
4. Nếu khách mua nhiều hơn số còn lại của lô, sạp thêm một dòng nữa cho lô kế tiếp.
5. Sạp chọn khách lẻ hoặc khách sỉ và nhập số tiền khách đưa (mục 7).
6. Sạp lưu đơn. Tồn của từng lô giảm theo số lượng trên dòng.

Ví dụ: ngày 07/12 sạp nhận 100 kg su su và bán 50 kg trong ca. Ngày 08/12 sạp nhận thêm 120 kg. Lúc này lô 07/12 còn 50 kg, lô 08/12 còn 120 kg.

| Khách mua | Dòng trên đơn |
|---|---|
| 40 kg | Một dòng: lô 07/12, 40 kg |
| 50 kg | Một dòng: lô 07/12, 50 kg |
| 70 kg | Hai dòng: lô 07/12, 50 kg và lô 08/12, 20 kg |

### 6.3 Quy tắc

- Sạp tự chọn lô cho từng dòng.
- App xếp lô cũ lên đầu để ưu tiên bán trước, nhưng không chặn: sạp vẫn chọn được lô khác.
- Lô đã bán hết không hiện trong danh sách chọn.
- Số lượng trên một dòng không vượt số còn lại của lô trên sổ.
- Thành tiền mỗi dòng bằng số lượng nhân giá, làm tròn đến đồng. Tổng đơn bằng tổng các dòng.
- Giá trên dòng mặc định lấy từ giá bán mặc định của lô. Mục đích là thao tác nhanh, không phải nhập giá mỗi lần.
- Lô chưa có giá bán mặc định thì sạp nhập giá tay.
- Sạp đổi được giá bán mặc định của lô bất cứ lúc nào khi lô còn hàng. Đổi giá mặc định không ảnh hưởng đơn đã lưu. Admin đổi thay sạp được trên CRM.
- Sạp bán thấp hơn giá báo của lô thì dòng đó lỗ. Hệ thống không chặn.
- Giá bán cho khách dùng để tính doanh thu, lợi nhuận và công nợ khách của sạp. Giá này không ảnh hưởng tới lợi nhuận của đầu mối.

### 6.4 Sửa đơn và không hủy đơn

- Đơn đã thanh toán thì không bị hủy. Đây là nguyên tắc ở chợ đầu mối. Khách muốn bỏ hàng đã mua thì làm trả hàng (mục 7.6).
- Đơn đã lưu mà nhập sai thì sạp sửa trực tiếp khi ca còn mở. Sạp không được xóa hết các dòng của đơn, vì như vậy là hủy đơn.
- Sửa đơn là sửa từng dòng: đổi số lượng, đổi giá, thêm dòng, xóa dòng. Tăng số lượng thì lấy thêm từ đúng lô của dòng đó; giảm hoặc xóa dòng thì trả về đúng lô đó. App không tự chia lại sang lô khác.
- Ca đã chốt thì không sửa được đơn của ca đó.
- Đơn đã có trả hàng thì không sửa nữa, kể cả khi ca còn mở.
- Không đổi khách của đơn.
- Mỗi lần sửa đơn được lưu lịch sử: ai sửa, lúc nào, giá trị trước và sau.

**Tiền và nợ khi sửa đơn**

- Sửa làm tổng đơn **giảm**: phần giảm xử lý tiền như một lần trả hàng (mục 7.6). Đơn trả đủ thì sạp trả lại tiền, nợ khác để nguyên. Đơn có ghi nợ thì cấn nợ trước, không còn nợ mới trả lại tiền.
- Sửa làm tổng đơn **tăng**: phần tăng xử lý như mua thêm. Khách lẻ bắt buộc trả đủ phần tăng. Khách sỉ thì phần tăng được ghi nợ, trừ khi sạp nhập thêm tiền khách đưa.
- Sau khi sửa, hệ thống xác định lại cách thanh toán của đơn: trả đủ, trả một phần, hoặc ghi nợ.

| Đơn trước khi sửa | Sửa thành | Kết quả |
|---|---|---|
| Khách lẻ, 10.000.000đ, trả đủ | 11.000.000đ | Thu thêm 1.000.000đ |
| Khách lẻ, 10.000.000đ, trả đủ | 9.000.000đ | Trả lại khách 1.000.000đ |
| Khách sỉ, 10.000.000đ, tiền mặt 3.000.000đ, ghi nợ 7.000.000đ | 9.000.000đ | Ghi nợ còn 6.000.000đ, nợ của khách giảm 1.000.000đ |
| Khách sỉ, 10.000.000đ, tiền mặt 3.000.000đ, ghi nợ 7.000.000đ, không có nợ khác | 2.000.000đ | Hết ghi nợ, trả lại khách 1.000.000đ |
| Khách sỉ, 10.000.000đ, trả đủ | 11.000.000đ | Ghi nợ 1.000.000đ, hoặc thu thêm 1.000.000đ |

**Sai sót không sửa trực tiếp được**

- Đơn sai về số lượng, giá, lô hoặc số tiền khách đưa, phát hiện sau khi ca đã chốt: sạp làm trả hàng cho phần sai rồi tạo đơn mới ở ca đang mở.
- Đơn ghi nhầm khách, kể cả khi ca còn mở: sạp làm trả hàng nguyên đơn rồi tạo đơn mới cho đúng khách.
- Lần thu nợ sai phát hiện sau khi ca đã chốt: dùng đảo thu nợ (mục 7.3).

---

## 7. Thanh toán và công nợ khách của sạp

### 7.1 Khách lẻ và khách sỉ

- Doanh thu của sạp đến từ các đơn bán cho khách lẻ và khách sỉ.
- **Khách lẻ:** không cần chọn khách trên đơn. Khách lẻ bắt buộc trả đủ khi mua.
- **Khách sỉ:** khách có tên trong danh sách khách của sạp. Khách sỉ được mua nợ, trả một phần hoặc trả đủ.
- Muốn ghi nợ thì đơn phải chọn một khách sỉ.
- Danh sách khách sỉ riêng cho từng sạp, do nhân viên sạp tạo trên app. Admin tạo và sửa thay sạp được trên CRM.
- Thông tin khách sỉ gồm tên, điện thoại, ghi chú. Khách đã có giao dịch thì chỉ ngừng, không xóa.

### 7.2 Thanh toán khi bán

- Hệ thống chỉ ghi nhận một hình thức là tiền mặt. Khách đưa tiền cho sạp bằng cách nào thì hệ thống không quan tâm.
- Khi lưu đơn, sạp nhập số tiền khách đưa.
- Tiền khách đưa ưu tiên trả cho đơn đang mua. Phần dư mới trừ vào nợ cũ của khách.
- Phần của đơn chưa trả bằng tiền mặt được ghi nợ cho khách.
- Đơn trả một phần hoặc ghi nợ đều được ghi nhận là đã thanh toán.
- Hệ thống vẫn ghi rõ cách thanh toán của từng đơn để phân biệt:

| Cách thanh toán | Nghĩa |
|---|---|
| Trả đủ | Toàn bộ đơn trả bằng tiền mặt |
| Trả một phần | Một phần tiền mặt, phần còn lại ghi nợ |
| Ghi nợ | Toàn bộ đơn ghi nợ |

- Khách đưa nhiều hơn cả tiền đơn mới lẫn nợ cũ thì sạp trả lại phần thừa. Hệ thống không giữ tiền trả trước và số nợ không xuống dưới 0.

Ví dụ: khách sỉ đang nợ 7.000.000đ, mua đơn mới 5.000.000đ.

| Khách đưa | Trả đơn mới | Ghi nợ của đơn | Trừ nợ cũ | Nợ sau đó |
|---:|---:|---:|---:|---:|
| 0đ | 0đ | 5.000.000đ | 0đ | 12.000.000đ |
| 3.000.000đ | 3.000.000đ | 2.000.000đ | 0đ | 9.000.000đ |
| 5.000.000đ | 5.000.000đ | 0đ | 0đ | 7.000.000đ |
| 8.000.000đ | 5.000.000đ | 0đ | 3.000.000đ | 4.000.000đ |

### 7.3 Công nợ khách sỉ

- Mỗi khách sỉ có một số nợ tại sạp, cộng dồn qua các lần mua. Hệ thống không theo dõi nợ của từng đơn.
- Nợ tăng khi khách mua nợ. Nợ giảm khi khách trả.
- Khách trả nợ theo hai cách: đưa dư tiền lúc mua đơn mới, hoặc đến trả mà không mua hàng. Trường hợp sau sạp ghi một lần thu nợ.
- Mỗi lần thu nợ có thể trả một phần hoặc trả hết. Số tiền của một lần thu nợ không vượt số nợ hiện tại của khách.
- Lần thu nợ nhập sai thì sạp sửa được khi ca còn mở, giống sửa đơn. Có lưu lịch sử.
- Lần thu nợ sai phát hiện sau khi ca đã chốt thì sạp làm **đảo thu nợ**: chọn lần thu sai và nhập ghi chú. Nợ của khách tăng lại đúng số đã thu, tiền đã thu của ngày đảo giảm tương ứng. Sau đó sạp ghi lần thu đúng.
- Đảo thu nợ cũng áp dụng cho phần "trừ nợ cũ" đi kèm một đơn. Ví dụ đơn 5.000.000đ, khách đưa 8.000.000đ nhưng sạp gõ nhầm 18.000.000đ, hệ thống trừ nhầm 13.000.000đ nợ cũ: sạp đảo phần trừ nợ đó rồi ghi lại số đúng.
- Đảo thu nợ được ghi vào ca đang mở và có lưu lịch sử. Admin xem được.
- Chưa làm: xóa nợ hoặc giảm nợ theo thỏa thuận với khách.
- Khách trả nợ thì chỉ số nợ của khách giảm. Các đơn cũ không đổi.
- Nợ cũ của khách trước khi dùng hệ thống không đưa vào hệ thống. Mọi khách bắt đầu với số nợ 0.
- Sạp xem được sổ nợ của từng khách: các đơn có ghi nợ, các lần trả và các lần trả hàng.

### 7.4 Doanh thu và tiền đã thu

- **Doanh thu** của sạp là tổng tiền các đơn bán, kể cả phần ghi nợ.
- **Tiền đã thu** là tiền mặt nhận lúc bán cộng với các lần thu nợ.
- Thu nợ không làm tăng doanh thu.
- Lợi nhuận của sạp tính theo doanh thu, không theo tiền đã thu.

### 7.5 Admin

- Admin xem công nợ của các sạp trên CRM: tổng nợ của từng sạp và nợ của từng khách.
- Admin chỉ xem công nợ, các lần thu nợ và đơn bán, không sửa. Riêng danh sách khách sỉ thì Admin tạo và sửa thay sạp được.

### 7.6 Khách trả lại hàng

Đơn đã thanh toán không bị hủy, nhưng khách được trả lại hàng. Khách trả nguyên đơn hoặc chỉ trả một sản phẩm trong đơn; cả hai áp dụng cùng một cách xử lý.

Trong mọi trường hợp, sạp nhận lại hàng và số tồn kho tăng lên.

- Khách trả được một phần số lượng của một dòng, không buộc trả cả dòng. Giá trị hàng trả bằng số lượng trả nhân giá của dòng đó trên đơn.
- Hàng trả về đúng lô của dòng bán. Hàng trả về bị hư thì ghi hao hụt lúc chốt ca như hàng khác.
- Trả hàng được ghi vào ca đang mở tại thời điểm trả. Doanh thu và lợi nhuận của ngày trả giảm tương ứng; số liệu của ca cũ không đổi.
- Không giới hạn số ngày được trả hàng. Ở chợ, hàng thường được trả trong vòng vài tiếng sau khi mua.
- Tổng số lượng trả của một dòng không vượt số đã bán của dòng đó.
- Khách lẻ trả hàng thì sạp trả lại tiền, vì khách lẻ không có nợ.
- Mỗi lần trả hàng được lưu lịch sử. Admin xem được trên CRM, không sửa.

Cách xử lý tiền theo cách thanh toán của đơn gốc:

| Đơn gốc | Xử lý tiền |
|---|---|
| Trả đủ | Sạp trả lại tiền cho khách. Nợ của khách từ các đơn khác để nguyên |
| Ghi nợ | Cấn trừ vào dư nợ của khách. Nếu khách đã trả hết nợ thì sạp trả lại tiền, vì không còn nợ để cấn |
| Trả một phần | Cấn trừ vào dư nợ trước: lấy phần tiền khách đã trả để cấn nợ. Khách không còn nợ thì mới trả lại tiền |

Ví dụ đơn trả đủ: khách sỉ đang nợ 5.000.000đ từ đơn cũ, mua đơn mới 4.000.000đ và trả đủ bằng tiền, rồi trả lại hàng của đơn mới. Sạp trả lại 4.000.000đ; nợ của khách vẫn là 5.000.000đ.

Ví dụ trả nguyên đơn 10.000.000đ đã trả một phần (tiền mặt 3.000.000đ, ghi nợ 7.000.000đ):

| Nợ của khách lúc trả hàng | Cấn nợ | Trả lại tiền | Nợ sau đó |
|---:|---:|---:|---:|
| 7.000.000đ (chỉ có nợ của đơn này) | 7.000.000đ | 3.000.000đ | 0đ |
| 12.000.000đ (còn nợ 5.000.000đ từ đơn khác) | 10.000.000đ | 0đ | 2.000.000đ |

### 7.7 Không làm

- Không đếm tiền quỹ cuối ca và không bàn giao tiền.
- Không nhập nợ cũ.
- Không phân biệt tiền mặt và chuyển khoản.
- Không gửi và không in đơn cho khách.

---

## 8. Ca và chốt ca

### 8.1 Cách tính ca

- Không có thao tác mở ca.
- Các đơn bán từ hôm nay tới lúc chốt sổ, thường là sáng hôm sau, được tính là một ca của ngày hôm nay.
- Sạp chốt ca vào buổi sáng. Đây là quy ước chốt sổ đã thống nhất ở chợ, nên plan không xử lý trường hợp chốt vào giờ khác.
- Khi ca được chốt, ca tiếp theo tự mở. Ca mang ngày theo lịch của lúc nó tự mở.
- Ca đầu tiên của một sạp mở khi Admin tạo sạp.
- Mỗi sạp luôn có đúng một ca đang mở. Nhận hàng và bán hàng không cần kiểm tra "sạp đã mở ca chưa".
- Hệ thống có một **giờ chuyển ngày**, mặc định 6 giờ sáng, cấu hình được. Giờ này chỉ dùng để đặt ngày cho ca rỗng khi sạp bán lại sau thời gian nghỉ (mục 8.3): giao dịch trước giờ này tính cho ngày hôm trước.

Ví dụ: sạp chốt lúc 6 giờ sáng 08/12. Ca ngày 07/12 đóng và ca ngày 08/12 tự mở. Mọi đơn từ lúc đó tới lần chốt sáng 09/12 thuộc ca ngày 08/12.

### 8.2 Luồng chốt ca

1. Buổi sáng, sạp mở màn chốt ca. App hiện sẵn số tồn trên sổ của từng lô còn hàng.
2. Sạp kiểm hàng thực tế và chỉ sửa số ở những lô bị lệch. Phần chênh giữa số trên sổ và số sạp nhập là hao hụt của lô đó.
3. Với mỗi lô có hao hụt, sạp nhập ghi chú.
4. Sạp chốt ca. Tồn của các lô giảm theo hao hụt, dữ liệu gửi về CRM và ca mới tự mở.
5. Nếu sạp không chốt, CRM hiển thị sạp đó chưa chốt ca. Admin chốt thay trên CRM.

### 8.3 Quy tắc

Ca:

- Mỗi sạp mỗi ngày chỉ chốt một lần.
- Ca được chốt trong ngày: thường sạp chốt vào buổi sáng hôm sau; nếu sạp không chốt thì Admin chốt thay.
- Hệ thống không tự chốt theo giờ.
- Ca đã có giao dịch mà cả sạp và Admin đều không chốt trong một ngày thì kéo dài sang ngày sau, và ngày bị bỏ lỡ không có ca riêng.
- **Sạp nghỉ bán:** ca không có giao dịch nào thì không cần chốt và CRM không cảnh báo. Giao dịch gồm nhận hàng, đơn bán, thu nợ, trả hàng.
- Khi sạp bán lại, ca rỗng đó được dùng tiếp và lấy ngày theo giao dịch đầu tiên của nó, tính theo giờ chuyển ngày.
- Chốt ca không cần đủ giá báo. Giá báo nhập được lúc chốt hoặc sau đó 1 đến 2 ngày.
- "Theo ngày" trong mọi báo cáo nghĩa là theo ca của ngày đó, không cắt lúc nửa đêm.

Kiểm tồn và hao hụt:

- Số sạp nhập không được lớn hơn số trên sổ. Không ghi tăng tồn lúc chốt ca.
- Hao hụt chỉ cần ghi chú. Không cần ảnh và không cần chọn lý do từ danh mục.
- Hàng hư, mất chỉ được ghi nhận lúc chốt ca, không ghi giữa ca.
- Hao hụt không trừ vào lợi nhuận sạp trên hệ thống.
- Trong lúc sạp kiểm tồn, hệ thống không chặn bán hàng.
- Không có bước duyệt hao hụt. Sạp tự chốt.

Admin chốt thay:

- Mặc định tồn trên sổ được lấy làm tồn chốt, không ghi hao hụt.
- Admin nhập được tồn đếm thực tế của từng lô để ghi hao hụt, theo cùng quy tắc như sạp: hao hụt không vượt tồn trên sổ và lô có hao hụt phải có ghi chú.

### 8.4 Lưu ý kỹ thuật

Vì không chặn bán lúc kiểm tồn, tồn trên sổ của một lô có thể đổi sau khi sạp đã mở màn chốt ca. Khi sạp bấm chốt, nếu số trên sổ của lô nào khác với số app đã hiện, app phải báo để sạp xem lại lô đó. Nếu không, phần vừa bán sẽ bị tính nhầm thành hao hụt.

---

## 9. Điều chỉnh tồn

Admin dùng chức năng này để sửa số tồn trên sổ khi có sai sót, ví dụ sạp tích nhầm số lượng lúc nhận hàng.

- Chỉ Admin lập điều chỉnh, trên CRM.
- Điều chỉnh theo từng lô của một sạp, ghi tăng hoặc giảm.
- Bắt buộc ghi chú.
- Có lưu lịch sử: số trước, số chênh, số sau, người thực hiện, thời gian.
- Điều chỉnh giảm không làm tồn của lô xuống dưới 0.
- Sạp thấy tồn sau điều chỉnh và xem được lịch sử điều chỉnh của lô.
- Lợi nhuận của đầu mối tính theo số lượng nhận sau điều chỉnh. Ví dụ sạp nhận 90 kg nhưng tích đủ 100 kg, Admin điều chỉnh giảm 10 kg thì lợi nhuận tính trên 90 kg.
- Không điều chỉnh lô thuộc phiếu đã Hoàn tất. Vì vậy Admin cần kiểm tra số lượng nhận trước khi bấm Hoàn tất.
- Không điều chỉnh lô có khoản nhà cung cấp đã đánh dấu trả, cho tới khi Admin bỏ đánh dấu (mục 10).

---

## 10. Công nợ nhà cung cấp

- CRM theo dõi tiền đầu mối phải trả nhà cung cấp. Sạp không thấy phần này.
- **Một khoản phải trả** là tất cả sản phẩm của một nhà cung cấp trên một phiếu nhập hàng.
- Số tiền của một khoản bằng tổng giá vốn nhân số lượng thực nhận của các dòng thuộc nhà cung cấp đó trên phiếu. Lô có điều chỉnh của Admin thì dùng số lượng sau điều chỉnh.
- Không gom nhiều phiếu lại thành một số dư. Một nhà cung cấp giao cho 4 sạp trong một ngày là 4 phiếu, tức 4 khoản phải trả riêng.
- Admin đánh dấu đã trả cho từng khoản. Chỉ trả đủ, không trả một phần.
- Chỉ đánh dấu đã trả khi mọi dòng của nhà cung cấp đó trên phiếu đã có giá vốn.
- Khi đánh dấu, hệ thống lưu số tiền tại thời điểm đó, ngày và người đánh dấu.
- Sau khi đánh dấu, giá vốn và điều chỉnh tồn của các dòng đó bị khóa.
- Muốn sửa thì Admin bỏ đánh dấu, bắt buộc ghi chú, rồi sửa và đánh dấu lại. Bỏ đánh dấu có lưu lịch sử.
- Admin đánh dấu được nhiều khoản của cùng một nhà cung cấp trong một lần.
- Việc trả tiền không liên quan tới trạng thái Hoàn tất của phiếu.
- Trả hàng nhà cung cấp nằm ngoài phạm vi.

---

## 11. Báo cáo

### 11.1 Lợi nhuận và bán hàng

| Báo cáo | Cách tính | Ai xem |
|---|---|---|
| Lợi nhuận của đầu mối | (giá báo − giá vốn) × số lượng thực nhận, cộng các dòng phiếu. Lô có điều chỉnh của Admin thì dùng số lượng sau điều chỉnh | Admin |
| Số đơn và doanh thu của từng sạp | Đếm đơn và cộng tiền các đơn, kể cả phần ghi nợ, trừ giá trị hàng khách trả lại. Mỗi lần bán có giá riêng nên phải cộng từ đơn | Admin; sạp xem của mình |
| Tiền đã thu của từng sạp | Tiền mặt nhận lúc bán cộng các lần thu nợ, trừ tiền trả lại khi khách trả hàng | Admin; sạp xem của mình |
| Công nợ khách của từng sạp | Tổng nợ của sạp và nợ của từng khách sỉ | Admin; sạp xem của mình |
| Lợi nhuận của từng sạp, theo ngày | Tổng tiền các dòng bán trong ngày − giá mua của phần hàng đã bán. Giá mua của một dòng bán = số lượng × giá báo của lô | Admin; sạp xem của mình |
| Lợi nhuận theo từng lô | Tổng tiền các dòng đã bán từ lô − số lượng đã bán × giá báo. Kèm số đã bán, còn lại, hao hụt | Admin; sạp xem của mình |

Ví dụ lợi nhuận sạp theo ngày:

| Ngày | Nhận | Bán | Lấy từ lô | Doanh thu | Giá mua phần đã bán | Lợi nhuận |
|---|---|---|---|---:|---:|---:|
| 1 | Lô A: 100 kg, giá báo 10.000đ | 50 kg giá 15.000đ | A: 50 kg | 750.000đ | 500.000đ | 250.000đ |
| 2 | Lô B: 100 kg, giá báo 12.000đ | 80 kg giá 16.000đ | A: 50 kg, B: 30 kg | 1.280.000đ | 860.000đ | 420.000đ |

Quy tắc:

- Giá báo là một giá cho mỗi sản phẩm trong mỗi lần nhận hàng.
- Lợi nhuận sạp chỉ tính trên phần hàng đã bán.
- Hàng tồn bán rẻ hơn giá báo thì dòng bán đó lỗ, và lô đó có thể lỗ.
- Lô chưa có giá báo hoặc giá vốn thì báo cáo lợi nhuận ghi rõ "thiếu giá" và tự cập nhật khi giá được nhập. Không coi giá thiếu bằng 0.
- Lợi nhuận của đầu mối xem theo ngày nhận hàng của phiếu.
- Doanh thu của sạp xem theo ngày, theo sản phẩm và theo khách.

### 11.2 Theo dõi hằng ngày trên CRM

| Báo cáo | Nội dung |
|---|---|
| Phiếu nhập hàng đang chờ | Bốn nhóm: chờ sạp nhận; nhận thiếu chờ Admin xác nhận; quá 2 ngày chưa có giá báo; đã có giá báo nhưng chưa có giá vốn |
| Sạp chưa chốt ca | Danh sách sạp có ca đã phát sinh giao dịch mà chưa chốt, để Admin chốt thay. Hiện từ 9 giờ sáng. Ca rỗng không hiện |
| Tồn hiện tại | Tồn của từng sạp theo sản phẩm và theo lô |
| Tồn đã chốt | Tồn của từng sạp tại lần chốt ca của một ngày trong quá khứ |
| Hao hụt | Hao hụt của từng sạp theo ngày, kèm ghi chú |
| Khoản phải trả nhà cung cấp | Các khoản chưa trả và đã trả |

### 11.3 Trên app

- Sạp xem doanh thu, tiền đã thu và lợi nhuận của sạp mình theo ngày; lợi nhuận theo lô.
- Sạp xem danh sách khách còn nợ và số nợ của từng khách.
- Sạp không thấy giá vốn và lợi nhuận của đầu mối.

### 11.4 Không làm

- Không xuất báo cáo ra file.

---

## 12. Thông báo

| Gửi tới | Khi nào |
|---|---|
| Sạp | Có phiếu nhập hàng mới chờ nhận |
| Sạp | Nhắc nhập giá báo: 7 giờ sáng ngày thứ hai sau khi nhận hàng |
| Sạp | Nhắc chốt ca: 7 giờ sáng |
| Sạp | Admin sửa giá báo mà sạp đã nhập |
| Sạp | Admin đổi giá bán mặc định thay sạp |
| Các sạp | Thông báo chung do Admin soạn và gửi |
| Admin | Sạp nhận thiếu hàng |
| Admin | Phiếu quá 2 ngày chưa có giá báo |
| Admin | Sạp chưa chốt ca: từ 9 giờ sáng, sau khi sạp đã được nhắc lúc 7 giờ |

Sạp nhận thông báo trên app. Admin nhận thông báo trên CRM.

Để thiết kế sau: email nhắc Admin khi có sạp chưa chốt ca mà Admin chưa chốt thay.

---

## 13. Nhật ký thao tác

- Hệ thống lưu lịch sử cho: nhận hàng, nhập và đổi giá, sửa đơn, thu nợ và đảo thu nợ, khách trả lại hàng, hao hụt, điều chỉnh tồn, chốt ca, đánh dấu và bỏ đánh dấu đã trả nhà cung cấp.
- Mỗi thao tác ghi theo tài khoản đã đăng nhập.
- Admin xem lịch sử trên CRM. Nhân viên đầu mối có quyền xem Nhật ký thì chỉ thấy thao tác thuộc các sạp trong phạm vi.
- Nhật ký ghi thêm: tạo, khóa, mở khóa, đặt lại mật khẩu và thay đổi quyền của nhân viên đầu mối.

---

## 14. App và những phần chưa làm

### 14.1 App

- Dùng trên iPad và điện thoại, cả Android và iPhone.
- Mọi thao tác cần có mạng.

### 14.2 Để sau

- Chế độ mất mạng, kể cả lưu đơn nháp.
- Email nhắc Admin chốt ca thay.

### 14.3 Ngoài phạm vi

- Chuyển hàng giữa sạp.
- Tiền sạp phải trả đầu mối.
- Quỹ tiền mặt của sạp: đếm tiền cuối ca, bàn giao tiền.
- Nợ cũ của khách trước khi dùng hệ thống.
- Phân biệt tiền mặt và chuyển khoản.
- Trả hàng nhà cung cấp.
- Xuất báo cáo ra file.
- Gửi hoặc in đơn cho khách.
- Tích hợp cân, máy in; hóa đơn điện tử; khuyến mại.

### 14.4 Đề xuất nâng cấp (chưa duyệt)

Các mục dưới đây là đề xuất, chưa được chủ dự án duyệt và không thuộc phạm vi đã thống nhất của tài liệu này.

- Áp dụng AI (viết ngày 12/12/2026): điền sẵn phiếu nhập từ ảnh hoặc tin nhắn, cảnh báo giá báo và hao hụt bất thường, bản tóm tắt hằng ngày, hỏi số liệu bằng câu thường, nói để lên đơn. Chi tiết, rủi ro và các điểm cần quyết ở `DE_XUAT_NANG_CAP_AI.md`.

---

## Phụ lục. Khác với plan cũ

Dành cho người đã đọc hoặc đã làm theo `PLAN_CRM_FLUTTER.md`.

| Nội dung | Plan cũ | Bản này |
|---|---|---|
| Mô hình | 4 sạp là điểm bán của cùng một chủ | Đầu mối và các sạp đại lý |
| Số mức giá | Hai: giá nhập, giá bán cho khách | Ba: giá vốn, giá báo, giá bán cho khách |
| Lợi nhuận | Lãi gộp bằng doanh thu trừ giá vốn | Tách lợi nhuận đầu mối và lợi nhuận sạp |
| Vai trò | Chủ, trưởng điểm, nhân viên, nhiều quyền cấp riêng | Admin và nhân viên sạp |
| Xem tồn sạp khác | Có màn tra cứu toàn chợ | Không |
| Chứng từ nhập | Phiếu dự kiến và phiếu thực nhận riêng, nhận nhiều đợt | Một phiếu nhập hàng, nhận một lần |
| Nhà cung cấp trên phiếu | Một nhà cung cấp mỗi phiếu | Theo từng dòng |
| Nhận thừa | Ghi số thừa, cảnh báo | Quy về nhận đúng |
| Admin nhập kho | Đường riêng, chống trùng bằng mã lần giao | Nhận thay trên chính phiếu đó |
| Hạn 2 ngày | Cho giá nhập | Cho giá báo của sạp |
| Sửa giá sau khi chốt | Được, lưu phiên bản | Không. Hoàn tất là kết thúc |
| Đơn vị | Chỉ kg tịnh | Đơn vị gốc và quy cách, hệ số theo từng lần nhập. Bán được theo quy cách khác quy cách nhập, hệ thống quy về đơn vị gốc |
| Chọn lô khi bán | App tự chia theo FIFO | Sạp tự chọn, app gợi ý lô cũ trước |
| Giá khi lấy nhiều lô | Một giá cho cả lượt | Mỗi dòng lô một giá |
| Sửa đơn | Không sửa, chỉ đảo cả đơn | Sửa trực tiếp khi ca còn mở |
| Trạng thái hàng | Bán được và tạm giữ | Một trạng thái |
| Tồn đầu kỳ | Chứng từ riêng, sạp có trạng thái khởi tạo | Không có. Mọi số liệu bắt đầu từ 0 |
| Kỳ ca | Cặp ngày toàn chợ, quản lý tạo và kích hoạt | Bỏ |
| Mở ca | Nhân viên mở ca | Không có. Ca tự mở sau khi chốt |
| Hao hụt | Ghi bất cứ lúc nào, có danh mục lý do, ảnh | Chỉ ghi lúc chốt ca, chỉ cần ghi chú |
| Kiểm kê | Chặn giao dịch, có người duyệt chênh lệch | Không chặn bán, không duyệt |
| Đếm thừa | Ghi điều chỉnh tăng | Không ghi tăng |
| Sạp không chốt ca | Không mở được ca sau | Admin chốt thay |
| Công nợ nhà cung cấp | Ngoài phạm vi | Có, theo từng phiếu và nhà cung cấp |
| Khách hàng | Một hồ sơ khách sỉ dùng chung, nợ theo từng sạp | Khách sỉ riêng từng sạp |
| Thu tiền khi bán | Phiếu thu hai cấu phần, kiểm phiên bản số nợ, tiền thừa | Nhập tiền khách đưa; ưu tiên trả đơn, dư trừ nợ cũ |
| Trạng thái thu của đơn | Đã thu đủ, thu một phần, chưa thu | Không có. Đơn ghi nợ vẫn là đã thanh toán |
| Nợ đầu kỳ | Admin nhập và xác nhận cho từng khách, từng sạp | Không nhập |
| Quỹ tiền mặt, kiểm đếm, bàn giao | Đặc tả chi tiết | Bỏ |
| Sửa sai phiếu thu | Chứng từ sửa có người duyệt | Sạp sửa đơn khi ca còn mở |
| Admin với công nợ của sạp | Nhập nợ đầu, duyệt sửa sai, điều chỉnh | Chỉ xem |
| Hủy đơn | Đảo cả đơn trong ca | Đơn đã thanh toán không bị hủy; dùng trả hàng |
| Khách trả hàng | Luôn cấn nợ trước, hoàn tiền mặt phần dư; có khoản phải hoàn, phiếu chi, chờ chi | Theo cách thanh toán của đơn gốc: đơn trả đủ thì trả lại tiền, nợ để nguyên; đơn có ghi nợ thì cấn nợ trước. Xử lý ngay tại sạp |
| Mất mạng | Lưu đơn nháp trên máy | Tạm thời chưa làm |
| Báo cáo | Hai chế độ xem, giá vốn theo mốc thời gian | Không có |
| Xuất file | CSV | Không |
