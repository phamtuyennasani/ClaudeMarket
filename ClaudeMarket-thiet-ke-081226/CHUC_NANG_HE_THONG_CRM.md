# Danh mục chức năng hệ thống CRM chợ đầu mối

- **Nguồn:** `PLAN_CRM_FLUTTER.md` (bản cập nhật 04/12/2026).
- **Ngày lập:** 08/12/2026.
- **Mục đích:** liệt kê và làm rõ từng chức năng chính để phân tích lần lượt.
- **Vai trò hiện tại:** tài liệu này là nhật ký phân tích. Bản plan đã thống nhất, dùng để làm việc, là `PLAN_CRM_FLUTTER_V2.md`. Khi hai tài liệu khác nhau thì theo `PLAN_CRM_FLUTTER_V2.md`.
- **Phạm vi áp dụng:** chỉ ghi phạm vi hiện hành, tức đã áp ba quyết định mới nhất trong plan:
  1. Sạp độc lập, bỏ điều chuyển hàng giữa sạp.
  2. Admin được nhập kho trực tiếp và điều chỉnh tồn trên CRM.
  3. Khách trả hàng thì cấn nợ trước, phần dư hoàn tiền mặt, không cần Admin duyệt thường lệ.
- **Các chức năng đã phân tích lại với chủ dự án** thì ghi theo kết quả phân tích, không theo plan. Xem mục Nhật ký phân tích ở cuối tài liệu.

## Cách đọc tài liệu

**Ba kênh của hệ thống**

| Kênh | Người dùng | Vai trò chính |
|---|---|---|
| CRM (web văn phòng, Vue) | Admin: chủ hoặc quản lý hệ thống | Quản trị, nhập kho, giá, điều chỉnh tồn, công nợ, đối soát, báo cáo. Không bán hàng, không thu tiền khách |
| Flutter (app tại sạp, iPad và điện thoại) | Nhân viên sạp | Nhận hàng, bán, thu tiền, thu nợ, nhận trả, hao hụt, kiểm kê, chốt ca, bàn giao quỹ |
| Backend (Laravel) | Dùng chung cho hai kênh | Kiểm quyền, FIFO, tính tiền, ghi sổ kho, sổ nợ, sổ quỹ, chống ghi trùng |

**Khuôn mô tả mỗi chức năng**

- **Mục đích:** chức năng giải quyết việc gì.
- **CRM / Flutter:** mỗi kênh làm được gì.
- **Quy tắc chính:** các luật nghiệp vụ plan đã ghi.
- **Mức rõ:** đánh giá của người lập tài liệu này, không phải của plan.
  - *Rõ:* đủ để giao lập trình.
  - *Một phần:* luật chính đã có, còn thiếu vài quyết định.
  - *Còn mở:* plan tự ghi là cần thiết kế, hoặc còn mâu thuẫn.
- **Điểm cần làm rõ:** câu hỏi dùng cho buổi phân tích chức năng đó.
- **Tham chiếu:** số mục trong plan.

**Thuật ngữ dùng lặp lại**

| Thuật ngữ | Nghĩa |
|---|---|
| Sạp, điểm bán | Một trong 4 điểm bán trong chợ. Plan dùng lẫn hai từ |
| Chủ sạp, sạp | Đại lý nhận hàng của đầu mối. Một sạp có thể có nhiều nhân viên, tất cả có cùng chức năng |
| Giá vốn | Giá Admin trả cho nhà cung cấp. Chủ sạp không thấy |
| Giá báo | Giá đầu mối bán cho sạp, do sạp báo về sau khi bán. Một giá cho mỗi sản phẩm mỗi lần nhận |
| Giá bán mặc định | Giá dự kiến sạp bán cho khách, gắn với lô. App nạp sẵn khi tạo đơn, sạp sửa được |
| Lô | Một sản phẩm trong một lần thực nhận từ nhà cung cấp |
| Đơn vị gốc, quy cách | Tồn tính theo đơn vị gốc (thường là kg). Bịch, thùng là quy cách có hệ số quy đổi; hệ số có thể khác nhau ở mỗi lần nhập. Xem F04 |
| SELLABLE / HOLD | Theo plan: hàng bán được và hàng tạm giữ. Đã bỏ ngày 08/12/2026 |
| Ưu tiên lô cũ | App xếp lô nhận trước lên đầu khi bán. Sạp vẫn chọn được lô khác |
| Ca | Ca của một ngày gồm các đơn bán từ hôm đó tới lúc sạp chốt sổ, thường là sáng hôm sau. Không có thao tác mở ca; chốt xong thì ca mới tự mở |
| Phần 1 / Phần 2 | Phần 1 là kho và bán hàng. Phần 2 thêm tiền mặt, công nợ, quỹ |
| R, D, C, F | Giá trị hàng trả, nợ hiện tại, phần cấn nợ, phần hoàn tiền mặt |

---

## Mô hình kinh doanh (chốt ngày 08/12/2026)

- Hệ thống CRM là **một đầu mối**. Chủ đầu mối chính là Admin.
- Các **sạp là đại lý**: nhận hàng của đầu mối về bán.
- Có ba mức giá:

| Giá | Giữa ai với ai | Dùng để |
|---|---|---|
| Giá vốn | Đầu mối trả nhà cung cấp | Tính lợi nhuận của đầu mối |
| Giá báo | Đầu mối bán cho sạp. Sạp báo về sau khi bán | Tính lợi nhuận của đầu mối và của sạp |
| Giá sạp bán cho khách | Sạp bán cho khách của sạp. Nhập trên từng đơn, nạp sẵn từ giá bán mặc định của lô | Thống kê doanh thu và lợi nhuận từng sạp |

- **Lợi nhuận của đầu mối** = (giá báo − giá vốn) × số lượng sạp thực nhận, cộng từ các phiếu nhập hàng. Nếu Admin có điều chỉnh tồn của lô (F13) thì tính theo số lượng sau điều chỉnh.
- **Lợi nhuận của từng sạp**, xem theo ngày = tổng tiền các đơn sạp đã bán trong ngày − giá mua của đúng phần hàng đã bán (số kg bán từ mỗi lô × giá báo của lô đó). Hàng không bán được là việc của sạp, không trừ vào lợi nhuận trên hệ thống.
- **Hàng quản lý theo lô.** Mỗi lần nhận hàng là một lô. Khi bán, sạp chọn lô cho từng dòng; app gợi ý lô cũ trước nhưng không chặn.
- **CRM không quản lý tiền sạp phải trả đầu mối.** CRM chỉ cần biết lợi nhuận.
- **CRM có theo dõi công nợ nhà cung cấp**, theo từng lần nhập hàng, không gom nhiều lần nhập (F05).
- **Hệ thống chỉ tính trên sổ.** Hàng không vào sổ, ví dụ hàng nhà cung cấp cho thêm, là việc riêng của sạp.
- Plan gốc coi 4 sạp là điểm bán của cùng một chủ và chỉ có hai giá. Các chức năng chưa phân tích lại bên dưới vẫn ghi theo plan gốc, cần đọc với mô hình này trong đầu.

---

## Bảng tổng hợp

| Mã | Chức năng | CRM (Admin) | Flutter (tại sạp) | Mức rõ |
|---|---|---|---|---|
| **A** | **Nền tảng và danh mục** | | | |
| F01 | Tài khoản và phân quyền | Một Admin toàn quyền; tạo, khóa tài khoản nhân viên | Nhân viên sạp, cùng chức năng | Rõ (đã phân tích 08/12) |
| F02 | Quản lý sạp | Tạo, sửa, ngừng | Không | Rõ (đã duyệt 08/12) |
| F03 | Nhân viên và phân công sạp | Đã gộp vào F01 | | |
| F04 | Sản phẩm và đơn vị bán | Tạo, sửa, ngừng; khai báo đơn vị gốc và quy cách | Chọn sản phẩm và quy cách | Rõ (đã phân tích 08/12) |
| F05 | Nhà cung cấp và công nợ nhà cung cấp | Danh mục; khoản phải trả theo từng phiếu và nhà cung cấp, đánh dấu đã trả | Không | Rõ (đã phân tích 08/12) |
| F06 | Khách hàng | Xem khách của từng sạp | Tạo khách sỉ của sạp | Rõ (đã phân tích 08/12) |
| **B** | **Kho** | | | |
| F07 | Tồn đầu kỳ | Đã bỏ, mọi số liệu bắt đầu từ 0 | | |
| F08 | Phiếu nhập hàng | Lập, gửi, nhận thay, xác nhận thiếu, nhập giá | Kiểm từng dòng và nhận hàng, đặt giá bán mặc định, nhập giá báo | Rõ (đã phân tích 08/12) |
| F09 | Nhập kho (thực nhận) | Đã gộp vào F08 | | |
| F10 | Lô, giá nhập, giá bán đề xuất | Đã gộp vào F08 | | |
| F11 | Tồn kho | Tồn mọi sạp theo sản phẩm và lô, có giá vốn | Tồn sạp mình theo sản phẩm và lô | Rõ (đã phân tích 08/12) |
| F12 | Tạm giữ và giải tỏa hàng | Đã bỏ | | |
| F13 | Điều chỉnh tồn | Ghi tăng, giảm theo lô, bắt buộc ghi chú | Xem | Rõ (đã phân tích 08/12) |
| F14 | Hao hụt | Đã gộp vào F19 | | |
| **C** | **Bán hàng** | | | |
| F15 | Bán hàng | Xem đơn, số đơn, tổng tiền | Tạo đơn (tự chọn lô), sửa đơn trong ca, đổi giá mặc định | Rõ về hàng và giá (đã phân tích 08/12) |
| F16 | Đảo đơn nhập sai | Đã gộp vào F15 | | |
| F17 | Khách trả hàng | Xem | Nhận hàng trả, cấn nợ hoặc trả lại tiền | Rõ (đã phân tích 08/12) |
| **D** | **Ca** | | | |
| F18 | Kỳ ca toàn chợ | Đã bỏ, xem F19 | | |
| F19 | Ca và chốt ca | Xem sạp chưa chốt, chốt thay | Kiểm tồn, cập nhật hao hụt, chốt ca | Rõ (đã phân tích 08/12) |
| **E** | **Thanh toán và công nợ khách của sạp** | | | |
| F20 | Thanh toán khi bán | Xem | Nhập tiền khách đưa; ghi nợ khách sỉ | Rõ (đã phân tích 08/12) |
| F21 | Công nợ khách sỉ và thu nợ | Xem tổng nợ từng sạp, nợ từng khách | Xem khách còn nợ, ghi thu nợ | Rõ (đã phân tích 08/12) |
| F22 | Nợ đầu kỳ và chuyển sổ cũ | Đã bỏ | | |
| F23 | Sửa sai phiếu thu và điều chỉnh nợ | Đã bỏ | | |
| F24 | Quỹ tiền mặt, kiểm đếm, bàn giao | Đã bỏ | | |
| **F** | **Báo cáo và hỗ trợ** | | | |
| F25 | Báo cáo | Lợi nhuận đầu mối và từng sạp, số đơn, tổng tiền, việc đang chờ, tồn, hao hụt | Lợi nhuận của sạp mình | Rõ (đã phân tích 08/12) |
| F26 | Thông báo | Nhận thiếu, quá hạn giá báo, sạp chưa chốt ca; gửi thông báo chung | Phiếu mới, nhắc giá báo, nhắc chốt ca | Một phần (đã phân tích 08/12) |
| F27 | Nhật ký thao tác | Xem lịch sử nhận hàng, giá, sửa đơn, hao hụt, điều chỉnh, chốt ca | Không | Rõ (đã duyệt 08/12) |
| F28 | Nền tảng app Flutter | Không | iPad và điện thoại; cần mạng | Rõ (đã phân tích 08/12) |

---

## A. Nền tảng và danh mục

### F01. Tài khoản và phân quyền

> **Đã phân tích ngày 08/12/2026.** Chức năng này gộp F03 Nhân viên và phân công sạp. Nội dung dưới đây thay cho mục 3 của plan.

- **Mục đích:** xác định ai dùng hệ thống và mỗi người thấy gì, làm gì.
- **CRM (Admin):** đăng nhập; tạo, khóa tài khoản nhân viên và gán nhân viên vào sạp.
- **Flutter (nhân viên sạp):** đăng nhập trên iPad hoặc điện thoại, làm việc trong đúng sạp của mình.

**Hai loại tài khoản**

| Loại | Số lượng | Kênh | Quyền |
|---|---|---|---|
| Admin | Hiện tại một tài khoản | CRM | Toàn quyền |
| Nhân viên sạp | Mỗi sạp có thể có nhiều nhân viên | Flutter | Mọi nhân viên trong một sạp có cùng chức năng |

**Nhân viên sạp làm được**

- Xem phiếu nhập hàng gửi tới sạp, nhận hàng, đặt lại giá bán mặc định, nhập giá báo (F08).
- Tạo đơn bán, sửa đơn khi ca còn mở (F15).
- Kiểm tồn, cập nhật hao hụt, chốt ca (F19).
- Xem tồn của sạp mình (F11).

**Nhân viên sạp không thấy**

- Giá vốn và lợi nhuận của đầu mối.
- Bất kỳ dữ liệu nào của sạp khác, kể cả tồn. Mỗi sạp hoạt động riêng biệt.

**Quy tắc đã chốt**

- Chỉ có hai loại tài khoản: Admin và nhân viên sạp. Không còn phân biệt Trưởng điểm và Nhân viên, không còn các quyền cấp riêng của plan.
- Admin không bán hàng. Những việc Admin làm thay sạp (nhận hàng, nhập giá báo, chốt ca) đều thực hiện trên CRM.
- Sạp không xem được tồn của sạp khác. Màn "tra cứu toàn chợ" của plan bỏ.

**Suy ra từ các quyết định trên (đã được duyệt ngày 08/12/2026)**

- Admin tạo tài khoản nhân viên. Mỗi nhân viên thuộc đúng một sạp.
- Mỗi thao tác được ghi theo tài khoản đã đăng nhập, để lịch sử biết ai làm.
- Quyền được kiểm trên máy chủ, không chỉ ẩn nút. API không trả giá vốn cho tài khoản sạp.
- Khóa tài khoản thì tài khoản đó bị đăng xuất trên mọi thiết bị.

**Mức rõ:** Rõ.

**Điểm còn mở**

- Nhân viên sạp có được xem lợi nhuận của sạp mình trên app không?
- Chuyển một nhân viên sang sạp khác có cần không, hay chỉ cần khóa tài khoản cũ và tạo tài khoản mới?

**Khác với plan**

| Nội dung | Plan | Đã chốt |
|---|---|---|
| Vai trò | Chủ hoặc quản lý, Trưởng điểm, Nhân viên, cùng nhiều quyền cấp riêng | Admin và nhân viên sạp |
| Quyền trong một sạp | Khác nhau theo vai trò, có bước người này gửi, người kia duyệt | Như nhau |
| Xem tồn sạp khác | Có màn tra cứu toàn chợ | Không |
| Tài khoản Admin | Nhiều người, phân quyền theo sạp quản lý | Một tài khoản toàn quyền |

- **Tham chiếu:** thay mục 3 của plan; liên quan mục 14, 18.

### F02. Quản lý sạp

> **Đã duyệt ngày 08/12/2026:** Admin tạo, sửa, ngừng sạp. Phần trạng thái khởi tạo sạp bên dưới là của plan cũ và không còn dùng.

> **Ghi nhận 08/12/2026, chưa phân tích đầy đủ:** không còn tồn đầu kỳ, nên các trạng thái khởi tạo sạp của plan (chưa sẵn sàng, đang nhập tồn đầu, sẵn sàng) không còn cần.

- **Mục đích:** khai báo các điểm bán và trạng thái sẵn sàng vận hành.
- **CRM:** tạo, sửa, ngừng sạp. Trường chính: mã, tên, vị trí trong chợ, trạng thái. Xem nhân viên được phân công và ca hiện tại.
- **Flutter:** không có.
- **Quy tắc chính:**
  - Bốn sạp là dữ liệu ban đầu, không giới hạn cứng số sạp.
  - Trạng thái khởi tạo: `NOT_READY → OPENING_IN_PROGRESS → READY_TO_OPERATE`. Chỉ sạp đã sẵn sàng mới mở được ca đầu tiên.
  - Mỗi sạp độc lập về nhập, tồn, bán, công nợ và quỹ.
  - Ngừng sạp thì giữ nguyên lịch sử chứng từ.
- **Mức rõ:** Rõ.
- **Điểm cần làm rõ:**
  - Ngừng một sạp đang còn tồn, còn nợ khách hoặc còn tiền quỹ thì xử lý thế nào?
- **Tham chiếu:** mục 1.2, 4, 8.

### F03. Nhân viên và phân công sạp

Đã gộp vào F01 ngày 08/12/2026.

### F04. Sản phẩm và đơn vị bán

> **Đã phân tích ngày 08/12/2026.** Chủ dự án đã trả lời ba câu hỏi về đơn vị bán; cách làm dưới đây ghi theo các câu trả lời đó.

- **Mục đích:** danh mục mặt hàng dùng chung cho mọi sạp, kèm cách tính số lượng.
- **CRM (Admin):** tạo, sửa, ngừng sản phẩm; khai báo đơn vị gốc và các quy cách.
- **Flutter (nhân viên sạp):** chọn sản phẩm và quy cách khi nhận hàng, bán hàng.

**Thực tế cần giải quyết**

- Có sản phẩm bán theo ký, có sản phẩm bán theo bịch hoặc theo thùng. Ví dụ su su một bịch 10 kg, cà tím một thùng 20 kg.
- Chợ đầu mối chỉ bán sỉ.
- Có lúc sạp tách hàng từ thùng ra bịch để bán.

**Cách làm: đơn vị gốc và quy cách**

- Mỗi sản phẩm có một **đơn vị gốc** dùng để tính tồn, thường là kg.
- Mỗi sản phẩm có thêm các **quy cách** kèm hệ số quy đổi ra đơn vị gốc. Ví dụ cà tím: bịch = 10 kg, thùng = 20 kg.
- Tồn và lô luôn được tính theo đơn vị gốc.
- Trên phiếu nhập hàng và trên đơn bán, người dùng chọn quy cách rồi nhập số lượng và giá theo quy cách đó. Hệ thống tự quy đổi ra đơn vị gốc để trừ tồn và tính lợi nhuận.
- Tách thùng ra bịch không cần thao tác nào, vì tồn tính theo kg.
- Sản phẩm không tính theo kg, ví dụ bán theo bó, thì đơn vị gốc là bó.

Ví dụ với cà tím, thùng = 20 kg, bịch = 10 kg:

| Việc | Người dùng nhập | Tồn của lô (kg) |
|---|---|---:|
| Nhận hàng | 100 thùng | 2.000 |
| Bán | 3 thùng | 1.940 |
| Tách thùng ra bán | 2 bịch | 1.920 |
| Bán lẻ theo ký | 15 kg | 1.905 |

Khi kiểm tồn lúc chốt ca, app hiện số tồn theo đơn vị gốc và kèm quy đổi, ví dụ 1.905 kg, tương đương 95 thùng và 5 kg.

**Quy tắc đã chốt**

- Admin tạo và sửa sản phẩm. Sản phẩm đã có giao dịch thì chỉ ngừng, không xóa.
- Không chỉ có đơn vị kg như plan. Có sản phẩm bán theo ký, theo bịch, theo thùng.
- Trọng lượng của bịch, thùng có thể khác nhau ở mỗi lần nhập.
- Giá báo và giá vốn nhập theo quy cách nhập hàng, ví dụ theo thùng, không theo kg.
- Bịch, thùng không cân đều thì phần lệch dồn vào hao hụt lúc chốt ca. Chấp nhận.

**Bán theo quy cách khác quy cách nhập (duyệt ngày 08/12/2026)**

- Mọi phép tính bên trong quy về đơn vị gốc. Quy cách chỉ là cách nhập và cách hiển thị.
- Lúc nhận hàng, hệ thống tính sẵn cho lô số lượng và giá theo đơn vị gốc.
- Lúc bán, sạp nhập số lượng theo quy cách nhập của lô, theo đơn vị gốc, hoặc theo quy cách khác của sản phẩm.
- Trừ tồn, giá nạp sẵn và giá mua của dòng bán đều tính qua đơn vị gốc.
- Lợi nhuận của đầu mối tính theo quy cách nhập.
- Chi tiết và ví dụ ở mục 3.2 của `PLAN_CRM_FLUTTER_V2.md`.

**Mức rõ:** Rõ.

- **Tham chiếu:** thay phần sản phẩm của mục 2 và 4 trong plan.

### F05. Nhà cung cấp và công nợ nhà cung cấp

> **Đã phân tích ngày 08/12/2026.** Plan để công nợ nhà cung cấp ngoài phạm vi. Chủ dự án xác nhận có theo dõi.

- **Mục đích:** lưu nguồn hàng để chọn trên phiếu nhập hàng, và theo dõi tiền đầu mối phải trả nhà cung cấp.
- **CRM (Admin):** tạo, sửa nhà cung cấp; xem và cập nhật công nợ theo từng lần nhập hàng.
- **Flutter (nhân viên sạp):** không thấy công nợ nhà cung cấp.

**Quy tắc đã chốt**

- Có theo dõi công nợ nhà cung cấp.
- Một khoản phải trả là tất cả sản phẩm của một nhà cung cấp trên một phiếu nhập hàng. Không gom nhiều phiếu lại thành một số dư.
- Admin đánh dấu đã trả cho từng khoản. Chỉ trả đủ, không trả một phần.
- Phiếu Hoàn tất không cần đã trả nhà cung cấp. Chỉ cần đủ giá báo và giá vốn.
- Nhà cung cấp gắn theo từng dòng của phiếu nhập hàng (F08).

**Suy ra (đã được duyệt ngày 08/12/2026)**

- Số tiền của một khoản bằng tổng các dòng của nhà cung cấp đó trên phiếu: giá vốn nhân số lượng thực nhận. Lô có điều chỉnh của Admin thì dùng số lượng sau điều chỉnh.
- Khoản phải trả chỉ có số tiền đầy đủ khi mọi dòng của nhà cung cấp đó trên phiếu đã có giá vốn. Chỉ đánh dấu đã trả được khi đã đủ giá vốn.
- Khi đánh dấu đã trả, hệ thống lưu ngày và người đánh dấu.
- CRM có danh sách các khoản phải trả, lọc theo nhà cung cấp, sạp, ngày và trạng thái chưa trả hoặc đã trả.
- Một nhà cung cấp giao cho 4 sạp trong một ngày là 4 phiếu, tức 4 khoản phải trả riêng.
- Trả hàng nhà cung cấp vẫn ngoài phạm vi.

**Mức rõ:** Rõ.

- **Tham chiếu:** mục 4, 12 của plan.

### F06. Khách hàng (khách sỉ và khách lẻ)

> **Đã phân tích ngày 08/12/2026.**

- Khách lẻ không cần chọn khách trên đơn và bắt buộc trả đủ.
- Khách sỉ có tên trong danh sách khách của sạp và được mua nợ.
- Danh sách khách sỉ riêng cho từng sạp, do nhân viên sạp tạo trên app. Plan cũ dùng một hồ sơ khách chung cho mọi sạp.
- Admin xem được khách và công nợ của từng sạp trên CRM.

**Mức rõ:** Rõ.

---

## B. Kho

### F07. Tồn đầu kỳ

Đã bỏ ngày 08/12/2026. Khi bắt đầu dùng hệ thống, mọi số liệu bắt đầu từ 0. Hàng và nợ có từ trước không đưa vào hệ thống.

### F08. Phiếu nhập hàng

> **Đã phân tích ngày 08/12/2026** theo mô tả của chủ dự án. Chức năng này gộp ba chức năng cũ: F08 Phiếu nhập dự kiến, F09 Nhập kho và F10 Lô, giá nhập, giá báo đề xuất. Nội dung dưới đây thay cho mục 5 và mục 6 của plan.

- **Mục đích:** mỗi ngày Admin lập một phiếu giao hàng cho từng sạp. Chủ sạp đối chiếu khi nhận hàng. Hai bên bổ sung giá sau.
- **CRM (Admin):** lập, sửa, gửi, hủy phiếu; nhận hàng thay chủ sạp; xác nhận phiếu thiếu hàng; nhập giá vốn; nhập giá báo thay chủ sạp; xem cảnh báo quá hạn giá.
- **Flutter (sạp):** xem phiếu được gửi tới sạp; kiểm từng dòng kèm ảnh hoặc video rồi cập nhật đã nhận hàng; nhập giá báo.

**Ba giá trên mỗi dòng của phiếu**

| Giá | Ý nghĩa | Ai nhập | Ai thấy | Cần để Hoàn tất |
|---|---|---|---|---|
| Giá vốn | Giá đầu mối trả cho nhà cung cấp | Admin | Chỉ Admin | Có |
| Giá báo | Giá sạp báo về sau khi bán. Đây là giá đầu mối bán cho sạp | Sạp. Admin nhập thay được | Admin và sạp | Có |
| Giá bán mặc định | Giá dự kiến sạp bán cho khách. App nạp sẵn giá này khi sạp tạo đơn từ lô đó (F15) | Admin khi tạo phiếu. Sạp đặt lại lúc nhận hàng hoặc khi lô còn hàng | Admin và sạp | Không |

Thông thường ở chợ đầu mối, sạp nhận hàng về bán, bán xong mới báo giá từng sản phẩm của đợt nhập đó về đầu mối.

**Nội dung phiếu**

- Đầu phiếu: sạp, ngày, ghi chú, trạng thái.
- Mỗi dòng: sản phẩm, nhà cung cấp, quy cách nhập và hệ số quy đổi (F04), số lượng nhập, số lượng thực nhận, giá bán mặc định, giá báo, giá vốn, ghi chú, ảnh hoặc video.
- Số lượng và ba giá trên dòng đều tính theo quy cách nhập, ví dụ theo thùng.
- Một phiếu thuộc một sạp và có nhiều dòng. Mỗi dòng thuộc một nhà cung cấp, nên một phiếu có thể có nhiều nhà cung cấp.

**Trạng thái phiếu**

| Trạng thái | Ý nghĩa | Admin được làm | Chủ sạp được làm |
|---|---|---|---|
| Lưu nháp | Admin đang soạn | Sửa toàn bộ, gửi, hủy | Chưa thấy phiếu |
| Chờ sạp nhận hàng | Đã gửi tới sạp, chưa sản phẩm nào được nhận | Sửa toàn bộ, nhận thay, hủy | Kiểm từng dòng rồi cập nhật đã nhận hàng |
| Nhận thiếu hàng | Sạp đã cập nhật nhận hàng, có ít nhất một dòng thiếu | Xác nhận; nhập giá | Nhập giá báo |
| Đã nhận hàng | Sạp đã nhận đủ các sản phẩm trong phiếu, hoặc Admin đã xác nhận phần thiếu | Chỉ nhập giá báo và giá vốn; bấm Hoàn tất khi đủ giá | Nhập giá báo |
| Hoàn tất | Admin đã bấm Hoàn tất sau khi mọi dòng có đủ hai giá | Chỉ xem | Chỉ xem |
| Hủy | Phiếu không dùng nữa | Chỉ xem | Không thấy hoặc chỉ xem |

Chuyển trạng thái:

`Lưu nháp → Chờ sạp nhận hàng → Đã nhận hàng → Hoàn tất`

`Chờ sạp nhận hàng → Nhận thiếu hàng → (Admin xác nhận) → Đã nhận hàng`

`Lưu nháp hoặc Chờ sạp nhận hàng → Hủy`

**Luồng hằng ngày**

1. Admin lập phiếu cho từng sạp và nhập giá bán mặc định cho từng dòng. Giá báo và giá vốn thường để trống.
2. Admin gửi phiếu. Phiếu chuyển sang Chờ sạp nhận hàng và chủ sạp thấy phiếu.
3. Hàng về, sạp kiểm từng dòng trên phiếu. Dòng đủ thì tích Đủ. Dòng thiếu thì nhập số lượng thực nhận. Hàng không về thì nhập 0. Mỗi dòng đính kèm được nhiều ảnh và tối đa một video. Sạp đặt lại giá bán mặc định của từng dòng nếu muốn.
4. Sạp cập nhật đã nhận hàng cho phiếu. Tồn của sạp tăng tại thời điểm này theo số thực nhận của từng dòng.
5. Phiếu sang Đã nhận hàng nếu không dòng nào thiếu, sang Nhận thiếu hàng nếu có dòng thiếu.
6. Với phiếu thiếu hàng, Admin và chủ sạp trao đổi bên ngoài hệ thống. Admin bấm xác nhận, phiếu sang Đã nhận hàng.
7. Bán xong, thường là cuối ca, sạp nhập giá báo cho từng dòng. Có thể nhập ngay hoặc trong vòng 2 ngày.
8. Admin nhập giá vốn, thường là sau khi sạp đã báo giá báo.
9. Khi mọi dòng có đủ giá báo và giá vốn, Admin bấm Hoàn tất.

**Quy tắc đã chốt**

Nhận hàng:

- Hàng của một phiếu về một lần. Sạp kiểm từng dòng rồi cập nhật đã nhận hàng một lần cho cả phiếu. Không có trạng thái nhận dở.
- Tồn tăng theo số lượng thực nhận, tại thời điểm sạp nhận hàng. Không chờ Admin xác nhận.
- Nhận thừa thì quy về nhận đúng số lượng trên phiếu. Phần thừa thường là hàng được cho và không ghi vào phiếu.
- Hệ thống chỉ tính trên sổ. Hàng được cho không vào sổ là việc riêng của sạp.
- Mỗi dòng đã nhận tạo một lô tại sạp. Lô mang ba giá của dòng đó. Khi bán, sạp chọn lô; app gợi ý lô cũ trước (F15).
- Dòng hàng không về thì sạp nhập 0. Dòng đó tính là thiếu và không tăng tồn.
- Khi xác nhận phiếu thiếu hàng, Admin không sửa số lượng thực nhận.
- Sạp tích nhầm hoặc nhập sai số thì không sửa trên phiếu. Admin dùng phiếu điều chỉnh tồn (F13), và phải làm trước khi bấm Hoàn tất.
- Admin nhận hàng thay sạp được.
- Mỗi dòng tải lên được nhiều ảnh và tối đa một video, video không quá 200 MB. Đính kèm là tùy chọn, kể cả khi thiếu hàng.

Giá:

- Sạp không thấy giá vốn.
- Hạn 2 ngày áp cho giá báo, tính từ ngày sạp nhận hàng. Quá hạn thì cảnh báo trên CRM để Admin liên hệ hoặc nhập thay.
- Giá vốn không có hạn riêng. Hệ thống không chặn nhập giá vốn khi chưa có giá báo.
- Giá vốn cao hơn giá báo thì dòng đó lỗ. Hệ thống không chặn.
- Được nhập giá khi phiếu đang ở trạng thái Nhận thiếu hàng.
- Admin nhập giá báo thay sạp được.
- Giá bán mặc định do Admin nhập khi tạo phiếu. Sạp đặt lại được lúc nhận hàng, và đổi được bất cứ lúc nào khi lô còn hàng.
- Phiếu Hoàn tất không cần giá bán mặc định, và không cần đã trả tiền nhà cung cấp (F05).

Trạng thái:

- Chờ sạp nhận hàng nghĩa là chưa sản phẩm nào được nhận.
- Chỉ hủy được phiếu ở Lưu nháp hoặc Chờ sạp nhận hàng.
- Hoàn tất do Admin bấm khi mọi dòng đã đủ hai giá. Hoàn tất là kết thúc phiếu, sau đó không sửa giá.

Quyền tại sạp:

- Mọi người trong cùng một sạp có quyền như nhau với phiếu nhập hàng. Mỗi sạp thường dùng chung một tài khoản trên iPad.

**Giả định, chưa xác nhận**

- Hàng giao bù cho phần thiếu thì Admin lập phiếu mới.

**Mức rõ:** Rõ. Không còn điểm mở, còn một giả định ở trên. Nhận hàng không cần kiểm tra ca, vì sạp luôn có một ca đang mở (F19).

**Lưu ý kỹ thuật**

- Video 200 MB tải lên bằng mạng di động sẽ chậm. Việc tải lên không được chặn bước cập nhật đã nhận hàng.

**Ảnh hưởng tới chức năng khác**

- Giá sạp bán cho khách chỉ dùng để thống kê doanh thu sạp. Cần xem lại phạm vi của thu tiền, công nợ khách của sạp, quỹ và bàn giao (F20 đến F24): đầu mối có cần quản lý các phần này của đại lý không?
- CRM không quản lý tiền sạp phải trả đầu mối. CRM có theo dõi tiền đầu mối phải trả nhà cung cấp theo từng lần nhập hàng (F05).
- Báo cáo lợi nhuận đầu mối (F25) tính theo giá báo trừ giá vốn trên phiếu này.
- Sạp dùng chung một tài khoản ảnh hưởng tới phân quyền (F01, F03) và các bước duyệt tại sạp (F19).

**Khác với plan**

| Nội dung | Plan | Đã chốt |
|---|---|---|
| Số chứng từ | Phiếu dự kiến và phiếu thực nhận riêng | Một phiếu |
| Nhà cung cấp | Một nhà cung cấp mỗi phiếu | Theo từng dòng |
| Nhận nhiều đợt | Mỗi đợt một phiếu thực nhận | Không có. Giao bù thì lập phiếu mới |
| Nhận thừa | Ghi số thừa kèm lý do, cảnh báo | Quy về nhận đúng |
| Admin nhập kho | Đường riêng, chống trùng bằng mã lần giao | Nhận thay trên chính phiếu đó |
| Giá trên phiếu | Giá nhập và giá bán đề xuất | Ba giá: giá vốn, giá báo, giá bán mặc định |
| Hạn 2 ngày | Cho giá nhập | Cho giá báo của sạp |
| Sửa giá sau khi chốt | Được, lưu phiên bản | Không, Hoàn tất là kết thúc |
| Đính kèm | Ảnh | Ảnh hoặc video, tối đa 200 MB mỗi video |

- **Tham chiếu:** thay mục 5 và 6 của plan; liên quan mục 9, 12, 15.

### F09. Nhập kho (thực nhận)

Đã gộp vào F08 ngày 08/12/2026.

### F10. Lô hàng, giá nhập và giá bán đề xuất

Đã gộp vào F08 ngày 08/12/2026.

### F11. Tồn kho

> **Đã phân tích ngày 08/12/2026.**

- **Mục đích:** biết mỗi sạp còn bao nhiêu hàng, theo lô nào.
- **CRM (Admin):** xem tồn của mọi sạp theo sản phẩm. Mở một sản phẩm thấy từng lô: ngày nhận, số còn lại, giá bán mặc định, giá báo, giá vốn.
- **Flutter (nhân viên sạp):** xem tồn của sạp mình theo sản phẩm. Mở một sản phẩm thấy từng lô: ngày nhận, số còn lại, giá bán mặc định, giá báo. Không thấy giá vốn.

**Quy tắc đã chốt**

- Tồn là số còn lại trên sổ của từng lô. Không còn trạng thái tạm giữ.
- Tồn thay đổi do bốn việc: nhận hàng (F08), bán hàng (F15), hao hụt lúc chốt ca (F19), điều chỉnh của Admin (F13).
- Sạp chỉ xem tồn của sạp mình. Màn "tra cứu toàn chợ" bỏ.
- Hệ thống chỉ tính trên sổ.

**Suy ra (đã được duyệt ngày 08/12/2026)**

- Không cho tồn của lô xuống dưới 0.
- Mỗi lô có lịch sử biến động: nhận, bán, hao hụt, điều chỉnh, kèm người thực hiện và thời gian.
- Tồn hiển thị theo đơn vị gốc của sản phẩm, kèm quy đổi ra quy cách (F04).

**Mức rõ:** Rõ.

- **Tham chiếu:** thay mục 9 của plan.

### F12. Tạm giữ và giải tỏa hàng

Đã bỏ ngày 08/12/2026. Hàng hư được ghi lúc chốt ca (F19) và sạp tự chọn lô khi bán (F15), nên không cần trạng thái tạm giữ. Hàng trên sổ chỉ có một trạng thái là còn hàng.

### F13. Điều chỉnh tồn (Admin)

> **Đã phân tích ngày 08/12/2026.**

- **Mục đích:** cho Admin sửa số tồn trên sổ khi có sai sót, ví dụ sạp tích nhầm số lượng lúc nhận hàng.
- **CRM (Admin):** lập phiếu điều chỉnh cho một lô của một sạp, ghi tăng hoặc giảm. Xem lịch sử điều chỉnh.
- **Flutter (sạp):** không lập điều chỉnh.

**Quy tắc đã chốt**

- Admin ghi được cả tăng lẫn giảm.
- Điều chỉnh theo từng lô.
- Bắt buộc ghi chú.
- Có lưu lịch sử: số trước, số chênh, số sau, người thực hiện, thời gian.

- Lợi nhuận của đầu mối tính theo số lượng nhận sau điều chỉnh. Ví dụ sạp nhận 90 kg nhưng tích đủ 100 kg, Admin điều chỉnh giảm 10 kg thì lợi nhuận tính trên 90 kg.
- Không điều chỉnh lô thuộc phiếu đã Hoàn tất.

**Suy ra từ các quyết định trên (đã được duyệt ngày 08/12/2026)**

- Điều chỉnh giảm không làm tồn của lô xuống dưới 0.
- Điều chỉnh có hiệu lực ngay và độc lập với chốt ca.
- Sạp thấy tồn sau điều chỉnh và xem được lịch sử điều chỉnh của lô.
- Admin cần kiểm tra số lượng nhận trước khi bấm Hoàn tất phiếu, vì sau đó không điều chỉnh được nữa.

**Mức rõ:** Rõ. Không còn điểm mở.

**Khác với plan**

| Nội dung | Plan | Đã chốt |
|---|---|---|
| Trạng thái hàng | Điều chỉnh theo lô và trạng thái bán được hoặc tạm giữ | Chỉ theo lô, không còn trạng thái tạm giữ |
| Nguồn cho điều chỉnh tăng | Phải có nguồn hợp lệ | Chỉ cần ghi chú |

- **Tham chiếu:** mục 9, 15 của plan.

### F14. Hao hụt

Đã gộp vào F19 ngày 08/12/2026. Hàng hư, mất được cập nhật khi sạp kiểm tồn lúc chốt ca.

---

## C. Bán hàng

### F15. Bán hàng

> **Đã phân tích ngày 08/12/2026** theo mô tả của chủ dự án. Chức năng này gộp cả F16 Đảo đơn nhập sai. Nội dung dưới đây thay cho mục 7 của plan.

- **Mục đích:** sạp ghi từng lần bán cho khách để hệ thống trừ tồn theo lô, tính doanh thu và lợi nhuận của sạp.
- **CRM (Admin):** xem đơn của từng sạp, số đơn và tổng tiền bán. Không tạo đơn.
- **Flutter (sạp):** tạo đơn, sửa đơn khi ca còn mở, đổi giá bán mặc định của lô.

**Nội dung đơn**

- Mỗi dòng gồm: sản phẩm, mã lô, quy cách bán, số lượng, giá bán, thành tiền.
- Số lượng và giá trên dòng tính theo quy cách bán mà sạp chọn: ký, bịch hoặc thùng (F04). Hệ thống quy đổi ra đơn vị gốc để trừ tồn.
- Mỗi dòng thuộc đúng một lô. Một sản phẩm lấy từ hai lô thì thành hai dòng, mỗi dòng có số lượng và giá riêng.

**Luồng tạo đơn**

1. Sạp chọn sản phẩm.
2. Sạp tự chọn lô của sản phẩm đó, chọn quy cách bán và nhập số lượng. Ưu tiên lô cũ trước.
3. Dòng nạp sẵn giá bán mặc định của lô. Sạp sửa giá được trước khi lưu.
4. Nếu khách mua nhiều hơn số còn lại của lô, sạp thêm một dòng nữa cho lô kế tiếp.
5. Sạp lưu đơn. Tồn của từng lô giảm theo số lượng trên dòng.

**Ví dụ**

Ngày 07/12 sạp nhận 100 kg su su, trong ca bán 50 kg. Ngày 08/12 sạp nhận thêm 120 kg. Lúc này lô 07/12 còn 50 kg, lô 08/12 còn 120 kg.

| Khách mua | Dòng trên đơn |
|---|---|
| 40 kg | Một dòng: lô 07/12, 40 kg |
| 50 kg | Một dòng: lô 07/12, 50 kg |
| 70 kg | Hai dòng: lô 07/12, 50 kg và lô 08/12, 20 kg |

**Quy tắc đã chốt**

- Sạp tự chọn lô cho từng dòng và nhập số kg.
- App xếp lô cũ lên đầu để ưu tiên bán trước, nhưng không chặn: sạp vẫn chọn được lô khác. Lô đã bán hết thì không hiện trong danh sách.
- Hai dòng của cùng một sản phẩm có thể mang hai giá khác nhau, vì mỗi lô có giá mặc định riêng.
- Giá trên mỗi dòng mặc định lấy từ giá bán mặc định của lô, và sửa được lúc tạo đơn. Mục đích là thao tác nhanh, không phải nhập giá mỗi lần.
- Lô chưa có giá bán mặc định thì sạp nhập giá tay trên đơn.
- Giá bán mặc định do Admin nhập khi tạo phiếu nhập hàng. Sạp đặt lại được lúc nhận hàng, và đổi được bất cứ lúc nào khi lô còn hàng. Đổi giá mặc định không ảnh hưởng đơn đã lưu.
- Đơn đã lưu mà nhập sai thì sạp sửa trực tiếp khi ca còn mở. Ca đã đóng thì không sửa được đơn của ca đó.
- Mỗi lần sửa đơn được lưu lịch sử: ai sửa, lúc nào, giá trị trước và sau.
- Giá bán cho khách chỉ dùng để thống kê doanh thu và tính lợi nhuận của sạp (F25).
- Sạp bán thấp hơn giá báo của lô thì dòng đó lỗ. Hệ thống không chặn.

**Suy ra từ các quyết định trên (đã được duyệt ngày 08/12/2026)**

- Sửa đơn là sửa từng dòng, vì mỗi dòng gắn với một lô: đổi số lượng, đổi giá, thêm dòng, xóa dòng. Tăng số lượng thì lấy thêm từ đúng lô của dòng đó. Giảm số lượng hoặc xóa dòng thì trả hàng về đúng lô đó. App không tự chia lại sang lô khác.
- Số lượng trên một dòng không vượt số còn lại của lô đó trên sổ.
- Thành tiền mỗi dòng bằng số lượng nhân giá bán, làm tròn đến đồng. Tổng đơn bằng tổng các dòng.
- Đơn thuộc ca đang mở của sạp. Sạp luôn có một ca đang mở (F19) nên không cần kiểm tra thêm.
- Tạo đơn cần có mạng. Giữ từ plan, sẽ chốt khi phân tích F28.

**Mức rõ:** Rõ về hàng và giá. Phần khách hàng và tiền để sau.

**Điểm còn mở**

- Đơn có ghi khách hàng, tiền đã thu, tiền khách còn nợ không? Thuộc phần công nợ của sạp, sẽ phân tích sau.
- Khách trả hàng sau khi đơn đã lưu và ca đã đóng thì xử lý thế nào?

**Khác với plan**

| Nội dung | Plan | Đã chốt |
|---|---|---|
| Chọn lô | App tự chia theo FIFO, sạp không chọn | Sạp tự chọn lô cho từng dòng. App gợi ý lô cũ trước, không chặn |
| Giá khi một sản phẩm lấy từ nhiều lô | Một giá cho cả lượt, chia tiền xuống các dòng lô | Mỗi dòng lô có giá riêng, mặc định theo lô |
| Giá đề xuất | Admin đặt theo lô và sạp | Admin nhập, sạp đổi được khi lô còn hàng |
| Sửa đơn đã lưu | Không sửa. Chỉ đảo cả đơn trong ca, có người xác minh | Sạp sửa trực tiếp khi ca còn mở |
| Mục đích giá bán cho khách | Doanh thu, tiền thu, công nợ, lãi gộp | Thống kê doanh thu và lợi nhuận sạp |

- **Tham chiếu:** thay mục 7 của plan; liên quan mục 13.2, 16, 17.

### F16. Đảo đơn nhập sai

Đã gộp vào F15 ngày 08/12/2026. Sạp sửa đơn trực tiếp khi ca còn mở, không dùng đảo đơn.

### F17. Khách trả hàng

> **Đã phân tích ngày 08/12/2026.** Bản viết đầy đủ nằm ở mục 7.6 của `PLAN_CRM_FLUTTER_V2.md`.

- Đơn đã thanh toán thì không bị hủy. Đây là nguyên tắc ở chợ đầu mối. Khách được phép trả lại hàng.
- Khách trả nguyên đơn hoặc chỉ trả một sản phẩm trong đơn. Cả hai áp dụng cùng một cách xử lý.
- Trong mọi trường hợp, sạp nhận lại hàng và số tồn kho tăng lên.
- Đơn gốc trả đủ: sạp trả lại tiền. Nợ của khách từ các đơn khác để nguyên.
- Đơn gốc ghi nợ: cấn trừ vào dư nợ của khách.
- Đơn gốc trả một phần: cấn trừ vào dư nợ trước, lấy phần tiền khách đã trả để cấn nợ. Khách không còn nợ thì mới trả lại tiền.

- Khách trả được một phần số lượng của một dòng.
- Hàng trả về đúng lô của dòng bán.
- Trả hàng ghi vào ca đang mở lúc trả; số liệu ca cũ không đổi.
- Không giới hạn số ngày được trả hàng.

**Mức rõ:** Rõ.

---

## D. Ca

### F18. Kỳ ca toàn chợ

Đã bỏ ngày 08/12/2026. Không còn kỳ ca do quản lý tạo và kích hoạt cho cả chợ. Mỗi sạp tự có ca theo ngày, xem F19.

### F19. Ca và chốt ca

> **Đã phân tích ngày 08/12/2026** theo mô tả của chủ dự án. Chức năng này thay F18 Kỳ ca toàn chợ và gộp F14 Hao hụt. Nội dung dưới đây thay cho mục 10 của plan.

- **Mục đích:** chia số liệu của mỗi sạp theo ngày làm việc của chợ đầu mối, và chốt tồn mỗi sáng.
- **CRM (Admin):** xem sạp nào chưa chốt ca; chốt ca thay sạp.
- **Flutter (sạp):** chốt ca vào buổi sáng: kiểm tồn, cập nhật hao hụt nếu có, gửi dữ liệu về CRM.

**Cách tính ca**

- Không có thao tác mở ca.
- Các đơn bán từ hôm nay tới lúc chốt sổ, thường là sáng hôm sau, được tính là một ca của ngày hôm nay.
- Khi sạp chốt ca, ca tiếp theo tự mở.

Ví dụ: sạp chốt lúc 6 giờ sáng 08/12. Ca ngày 07/12 đóng và ca ngày 08/12 tự mở. Mọi đơn từ lúc đó tới lần chốt sáng 09/12 thuộc ca ngày 08/12.

**Luồng chốt ca**

1. Buổi sáng, sạp mở màn chốt ca. App hiện sẵn số tồn trên sổ của từng lô còn hàng.
2. Sạp kiểm hàng thực tế và chỉ sửa số ở những lô bị lệch. Phần chênh giữa số trên sổ và số sạp nhập được tính là hao hụt của lô đó.
3. Với mỗi lô có hao hụt, sạp nhập ghi chú.
4. Sạp chốt ca. Tồn của các lô giảm theo hao hụt, dữ liệu gửi về CRM và ca mới tự mở.
5. Giá báo của các phiếu nhập hàng có thể nhập lúc chốt, hoặc sau đó 1 đến 2 ngày (F08). Chốt ca không cần đủ giá báo.
6. Nếu sạp không chốt, CRM hiển thị sạp đó chưa chốt ca. Admin chốt thay trên CRM.

**Quy tắc đã chốt**

Ca:

- Sạp không phải mở ca. Ca mới tự mở ngay sau khi ca trước được chốt.
- Mỗi sạp mỗi ngày chỉ chốt một lần.
- Ca được chốt trong ngày: thường sạp chốt vào buổi sáng hôm sau, nếu sạp không chốt thì Admin chốt thay. Hệ thống không tự chốt theo giờ.
- Nếu Admin quên chốt thay, sẽ có tính năng gửi email nhắc Admin. Tính năng này thiết kế sau.
- Đơn của ca đã chốt thì không sửa được (F15).

Kiểm tồn và hao hụt:

- App hiện sẵn số trên sổ của từng lô. Sạp chỉ sửa lô bị lệch. Phần chênh là hao hụt.
- Số sạp nhập không được lớn hơn số trên sổ. Hệ thống chỉ tính trên sổ và không ghi tăng tồn lúc chốt ca.
- Hao hụt chỉ cần ghi chú. Không cần ảnh và không cần chọn lý do từ danh mục.
- Hàng hư, mất chỉ được ghi nhận lúc chốt ca, không ghi giữa ca.
- Trong lúc sạp kiểm tồn, hệ thống không chặn bán hàng.

Admin chốt thay:

- Admin thấy trên CRM sạp nào chưa chốt và chốt thay được.
- Khi Admin chốt thay, tồn trên sổ được lấy làm tồn chốt. Không ghi hao hụt.

**Suy ra từ các quyết định trên (đã được duyệt ngày 08/12/2026)**

- Ca mang ngày mà nó tự mở.
- Mỗi sạp luôn có đúng một ca đang mở. Vì vậy nhận hàng và bán hàng không cần kiểm tra "sạp đã mở ca chưa".
- Hao hụt ghi giảm tồn của đúng lô. Hao hụt không trừ vào lợi nhuận sạp trên hệ thống (F25).
- Số liệu "theo ngày" trong báo cáo là theo ca của ngày đó, không cắt lúc nửa đêm.
- Nếu cả sạp và Admin đều không chốt trong một ngày, ca kéo dài sang ngày sau và ngày bị bỏ lỡ không có ca riêng.

**Mức rõ:** Rõ. Không còn điểm mở.

**Lưu ý kỹ thuật**

- Vì không chặn bán lúc kiểm tồn, tồn trên sổ của một lô có thể đổi sau khi sạp đã mở màn chốt ca. Khi sạp bấm chốt, nếu số trên sổ của lô nào khác với số app đã hiện, app phải báo để sạp xem lại lô đó trước khi chốt. Nếu không, phần vừa bán sẽ bị tính nhầm thành hao hụt hoặc ngược lại.

**Khác với plan**

| Nội dung | Plan | Đã chốt |
|---|---|---|
| Kỳ ca | Cặp ngày dùng chung toàn chợ, quản lý tạo và kích hoạt | Bỏ. Mỗi sạp tự có ca theo ngày |
| Mở ca | Nhân viên mở ca, chỉ khi kỳ đang kích hoạt | Không có. Ca tự mở sau khi chốt |
| Hao hụt | Ghi bất cứ lúc nào trong ca, tách khỏi chênh lệch kiểm kê | Chỉ ghi lúc chốt ca, bằng chênh lệch giữa sổ và số sạp nhập |
| Đếm thừa so với sổ | Ghi điều chỉnh tăng sau xác minh | Không ghi tăng |
| Bán hàng lúc kiểm tồn | Chặn mọi giao dịch kho | Không chặn |
| Số lần chốt | Một ca mỗi sạp mỗi kỳ | Mỗi sạp mỗi ngày chốt một lần |
| Duyệt chênh lệch | Trưởng điểm hoặc quản lý duyệt trước khi đóng | Không có bước duyệt. Sạp tự chốt, kèm ghi chú |
| Sạp không chốt | Sạp không mở được ca sau | Admin chốt thay trên CRM |
| Hai chế độ ca | Chỉ kho, hoặc kho kèm tiền | Chưa xét. Phần tiền phân tích sau |

- **Tham chiếu:** thay mục 10 của plan; liên quan mục 2, 15, 16.

---

## E. Thanh toán và công nợ khách của sạp

> **Đã phân tích ngày 08/12/2026.** Nội dung dưới đây thay cho toàn bộ mục 24 của plan. Bản viết đầy đủ nằm ở mục 7 của `PLAN_CRM_FLUTTER_V2.md`.

### F20. Thanh toán khi bán

- **CRM (Admin):** chỉ xem.
- **Flutter (nhân viên sạp):** khi lưu đơn, chọn khách lẻ hoặc khách sỉ và nhập số tiền khách đưa.

**Quy tắc đã chốt**

- Doanh thu của sạp đến từ các đơn bán cho khách lẻ và khách sỉ.
- Khách lẻ bắt buộc trả đủ. Muốn ghi nợ thì đơn phải chọn một khách sỉ có tên.
- Khách sỉ thường mua nợ, có lúc trả một phần, có lúc trả đủ. Ví dụ đơn 10.000.000đ, trả 3.000.000đ, nợ 7.000.000đ.
- Hệ thống chỉ ghi nhận một hình thức là tiền mặt.
- Tiền khách đưa ưu tiên trả cho đơn đang mua. Phần dư mới trừ vào nợ cũ.
- Đơn thanh toán bằng ghi nợ vẫn là đơn đã thanh toán. Phần chưa trả tiền mặt chuyển thành nợ của khách, không nằm lại trên đơn.
- Hệ thống ghi rõ cách thanh toán của từng đơn: trả đủ, trả một phần, hoặc ghi nợ.
- Khách đưa thừa cả tiền đơn lẫn nợ cũ thì sạp trả lại phần thừa.
- Sửa đơn khi ca còn mở làm nợ của khách đổi theo. Không đổi khách của đơn.
- Lần thu nợ nhập sai thì sạp sửa được khi ca còn mở.

**Mức rõ:** Rõ.

### F21. Công nợ khách sỉ và thu nợ

- **CRM (Admin):** xem tổng nợ của từng sạp và nợ của từng khách. Không sửa.
- **Flutter (nhân viên sạp):** tạo khách sỉ, xem khách còn nợ, ghi lần thu nợ.

**Quy tắc đã chốt**

- Khách sỉ riêng cho từng sạp, do nhân viên sạp tạo trên app.
- Mỗi khách sỉ có một số nợ tại sạp, cộng dồn. Không theo dõi nợ của từng đơn.
- Khách trả nợ bằng cách đưa dư tiền lúc mua, hoặc đến trả mà không mua hàng.
- Nợ cũ trước khi dùng hệ thống không đưa vào hệ thống.
- Admin chỉ xem công nợ của sạp.

**Mức rõ:** Rõ.

### F22. Nợ đầu kỳ và chuyển sổ cũ

Đã bỏ ngày 08/12/2026. Nợ cũ không tính vào hệ thống.

### F23. Sửa sai phiếu thu và điều chỉnh nợ

Đã bỏ ngày 08/12/2026. Sạp sửa đơn khi ca còn mở; Admin không sửa công nợ của sạp.

### F24. Quỹ tiền mặt, kiểm đếm và bàn giao

Đã bỏ ngày 08/12/2026. Không đếm tiền quỹ cuối ca và không bàn giao tiền.

---

## F. Báo cáo và hỗ trợ

### F25. Báo cáo

> **Đã phân tích ngày 08/12/2026.** Nội dung dưới đây thay cho mục 11 và 24.6 của plan. Các báo cáo về tiền, công nợ và quỹ để sau, cùng phần công nợ của sạp.

- **Mục đích:** Admin biết lợi nhuận của đầu mối, tình hình bán của từng sạp và những việc đang chờ xử lý. Sạp biết lợi nhuận của chính mình.
- **CRM (Admin):** xem toàn bộ các báo cáo dưới đây, cho mọi sạp.
- **Flutter (nhân viên sạp):** xem lợi nhuận của sạp mình. Không thấy giá vốn và lợi nhuận của đầu mối.

**Báo cáo lợi nhuận và bán hàng**

| Báo cáo | Cách tính | Ai xem |
|---|---|---|
| Lợi nhuận của đầu mối | (giá báo − giá vốn) × số lượng thực nhận, cộng các dòng phiếu. Lô có điều chỉnh của Admin thì dùng số lượng sau điều chỉnh | Admin |
| Số đơn và tổng tiền bán của từng sạp | Đếm đơn và cộng tiền các đơn. Mỗi lần bán có giá riêng nên phải cộng từ đơn | Admin |
| Lợi nhuận của từng sạp, theo ngày | Tổng tiền các dòng bán trong ngày − giá mua của phần hàng đã bán. Giá mua của một dòng = số kg × giá báo của lô | Admin; sạp xem của mình |
| Lợi nhuận theo từng lô nhập hàng | Với sạp: tổng tiền các dòng đã bán từ lô − (số kg đã bán × giá báo). Kèm số đã bán, còn lại, hao hụt của lô | Admin; sạp xem của mình |

Ví dụ lợi nhuận sạp theo ngày:

| Ngày | Nhận | Bán | Xuất từ lô | Doanh thu | Giá mua phần đã bán | Lợi nhuận |
|---|---|---|---|---:|---:|---:|
| 1 | Lô A: 100 kg, giá báo 10.000đ | 50 kg giá 15.000đ | A: 50 kg | 750.000đ | 500.000đ | 250.000đ |
| 2 | Lô B: 100 kg, giá báo 12.000đ | 80 kg giá 16.000đ | A: 50 kg, B: 30 kg | 1.280.000đ | 860.000đ | 420.000đ |

**Báo cáo theo dõi hằng ngày trên CRM**

| Báo cáo | Nội dung |
|---|---|
| Phiếu nhập hàng đang chờ | Bốn nhóm: chờ sạp nhận; nhận thiếu chờ Admin xác nhận; quá 2 ngày chưa có giá báo; đã có giá báo nhưng chưa có giá vốn |
| Sạp chưa chốt ca | Danh sách sạp chưa chốt, để Admin chốt thay |
| Tồn hiện tại | Tồn của từng sạp theo sản phẩm và theo lô |
| Hao hụt | Hao hụt của từng sạp theo ngày, kèm ghi chú |

**Quy tắc đã chốt**

- "Theo ngày" nghĩa là theo ca của ngày đó (F19), không cắt lúc nửa đêm.
- Giá báo là một giá cho mỗi sản phẩm trong mỗi lần nhận hàng.
- Lợi nhuận sạp chỉ tính trên phần hàng đã bán. Sạp bán thấp hơn giá báo thì dòng bán đó lỗ.
- Hàng không bán được hoặc hao hụt không trừ vào lợi nhuận sạp trên hệ thống.
- Nhân viên sạp xem được lợi nhuận của sạp mình trên app.
- Có báo cáo lợi nhuận theo từng lô nhập hàng.
- Không cần xuất báo cáo ra file.

**Suy ra từ các quyết định trên (đã được duyệt ngày 08/12/2026)**

- Lô chưa có giá báo thì lợi nhuận sạp của các ngày đã bán lô đó chưa đủ. Báo cáo ghi rõ "thiếu giá" và tự cập nhật khi giá được nhập. Dòng phiếu chưa có giá vốn thì lợi nhuận đầu mối cũng ghi "thiếu giá". Không coi giá thiếu bằng 0.
- Lợi nhuận đầu mối xem theo ngày nhận hàng của phiếu.
- Các báo cáo lọc được theo sạp, sản phẩm, nhà cung cấp và khoảng ngày.
- Từ mỗi con số mở được danh sách phiếu hoặc đơn tạo nên con số đó.

**Mức rõ:** Rõ.

**Điểm còn mở**

- Có cần xem lại tồn đã chốt của một ngày trong quá khứ không?

**Khác với plan**

| Nội dung | Plan | Đã chốt |
|---|---|---|
| Lãi gộp | Doanh thu bán cho khách trừ giá vốn | Tách hai lợi nhuận: của đầu mối và của sạp |
| Kỳ báo cáo | Kỳ ca cặp ngày toàn chợ | Ca theo ngày của từng sạp |
| Hai chế độ xem | Biên bản đã chốt và sau đối soát | Không có |
| Giá vốn theo mốc thời gian | Chọn phiên bản giá theo mốc đọc | Không có. Giá khóa khi phiếu Hoàn tất |
| Báo cáo cho sạp | Không | Sạp xem lợi nhuận của mình trên app |

- **Tham chiếu:** thay mục 11 và 24.6 của plan.

### F26. Thông báo

> **Đã phân tích ngày 08/12/2026.** Nội dung dưới đây thay cho mục 13.3 của plan.

- **Mục đích:** báo đúng bên khi có việc cần làm.

**Danh sách thông báo đã chốt**

| Gửi tới | Khi nào |
|---|---|
| Sạp | Có phiếu nhập hàng mới chờ nhận |
| Sạp | Nhắc nhập giá báo khi sắp quá 2 ngày |
| Admin | Sạp nhận thiếu hàng |
| Admin | Phiếu quá 2 ngày chưa có giá báo |
| Admin | Sạp chưa chốt ca |
| Sạp | Nhắc chốt ca vào buổi sáng |
| Các sạp | Thông báo chung do Admin soạn và gửi |

**Để thiết kế sau**

- Email nhắc Admin khi có sạp chưa chốt ca mà Admin chưa chốt thay.

**Suy ra (đã được duyệt ngày 08/12/2026)**

- Sạp nhận thông báo trên app: thông báo đẩy và danh sách thông báo trong app.
- Admin nhận thông báo trên CRM.
- Thông báo chỉ để nhắc. Đọc thông báo không tự xác nhận việc gì.
- Thông báo đẩy lỗi hoặc đến chậm không ảnh hưởng tới nghiệp vụ.

**Mức rõ:** Một phần.

**Điểm còn mở**

- "Sắp quá 2 ngày" là nhắc vào lúc nào? Ví dụ sáng ngày thứ hai sau khi nhận hàng.
- Nhắc sạp chốt ca lúc mấy giờ sáng?

- **Tham chiếu:** thay mục 13.3 của plan.

### F27. Nhật ký thao tác và ảnh chứng từ

> **Đã duyệt ngày 08/12/2026:** hệ thống lưu lịch sử cho nhận hàng, nhập giá, sửa đơn, hao hụt, điều chỉnh tồn và chốt ca. Admin xem lịch sử trên CRM.

- **Mục đích:** truy được ai làm gì, lúc nào, và có bằng chứng kèm theo.
- **CRM:** màn nhật ký truy vết thao tác. Xem ảnh đính kèm theo quyền của chứng từ.
- **Flutter:** chụp hoặc chọn ảnh khi nhận hàng, ghi hao hụt.
- **Quy tắc chính:**
  - Ghi nhật ký cho: tạo và sửa giá, xác nhận nhập, bán, hao hụt, điều chỉnh, chốt ca.
  - Lưu giá trị trước và sau, người thực hiện, chứng từ tham chiếu.
  - Ảnh có giới hạn dung lượng và định dạng. Ảnh không thay cho số cân và xác nhận.
  - Không ghi mật khẩu hoặc token vào log.
- **Mức rõ:** Rõ.
- **Điểm cần làm rõ:**
  - Lưu ảnh và nhật ký trong bao lâu?
- **Tham chiếu:** mục 12, 15, 18.

### F28. Nền tảng app Flutter

> **Đã phân tích ngày 08/12/2026.**

- **Mục đích:** nhân viên sạp dùng app trên thiết bị của sạp.

**Quy tắc đã chốt**

- App dùng trên iPad và điện thoại.
- Tạm thời chưa làm chế độ mất mạng. Mọi thao tác đều cần có mạng. Phần lưu đơn nháp khi mất mạng của plan để sau.

**Suy ra (đã được duyệt ngày 08/12/2026)**

- Bố cục đổi theo chiều rộng màn hình để dùng được trên cả iPad và điện thoại.
- Nếu gửi lệnh rồi mất phản hồi, app kiểm tra kết quả trước khi gửi lại, để không tạo hai đơn hoặc nhận hàng hai lần.

**Mức rõ:** Rõ.

**Điểm còn mở**

- Điện thoại gồm cả Android và iPhone, hay chỉ một loại?

- **Tham chiếu:** thay mục 13.1 và 13.2 của plan.

---

## Ngoài phạm vi hiện hành

Các mục dưới đây plan đã ghi rõ là không làm, liệt kê để tránh nhầm khi phân tích.

- Điều chuyển hàng giữa sạp, kho trung tâm.
- Trả hàng nhà cung cấp.
- Tiền sạp phải trả đầu mối. CRM chỉ cần biết lợi nhuận (chốt 08/12/2026).
- Chuyển khoản, thanh toán hỗn hợp, xác nhận ngân hàng tự động.
- Giữ tiền khách trả trước; hạn mức, lãi và phí nợ.
- Thu hộ hoặc chuyển công nợ giữa sạp.
- Trả hàng không có đơn nguồn.
- Bán hàng hoặc thu tiền trên CRM.
- Mọi thao tác khi mất mạng, kể cả lưu đơn nháp. Tạm thời chưa làm (chốt 08/12/2026).
- Xuất báo cáo ra file (chốt 08/12/2026).
- Tích hợp cân, máy in; hóa đơn điện tử; khuyến mại.
- Quản lý chi phí và kế toán tổng hợp.

## Thứ tự phân tích đề xuất

Thứ tự này đi từ chức năng quyết định cách các chức năng khác vận hành, tới chức năng phụ thuộc.

1. **F01, F03** – quyền và kênh. Phải chốt ai làm gì ở đâu trước, vì nhiều câu hỏi mở ở các chức năng khác đều quy về đây.
2. **F18, F19** – kỳ ca và ca. Mọi giao dịch tại sạp đều gắn với ca.
3. **F08** – phiếu nhập hàng. Đã phân tích ngày 08/12/2026.
4. **F15, F16** – bán hàng và đảo đơn.
5. **F20, F21, F22** – thu tiền, công nợ, nợ đầu kỳ.
6. **F17** – khách trả hàng, vì phụ thuộc cả kho lẫn công nợ.
7. **F24, F23** – quỹ và sửa sai.
8. **F07, F11–F14** – các chức năng kho còn lại.
9. **F25–F28, F02, F04–F06** – báo cáo, thông báo, danh mục.

Đã phân tích: F08 Phiếu nhập hàng, F15 Bán hàng, F19 Ca và chốt ca, ba chỉ số chính của F25.

Để sau theo yêu cầu của chủ dự án: phần công nợ của sạp (F17, F20 đến F24, và phần khách hàng của F06).

Các chức năng đã phân tích được viết lại thành một bản sạch trong `PLAN_CRM_FLUTTER_V2.md`.

Phần nghiệp vụ đã chốt xong ngày 08/12/2026. Không còn điểm chờ xác nhận. Bước tiếp theo là phần kỹ thuật: danh sách màn hình, mô hình dữ liệu, API.

## Nhật ký phân tích

| Ngày | Chức năng | Kết quả |
|---|---|---|
| 08/12/2026 | F08 Phiếu nhập hàng | Gộp F08, F09, F10 thành một phiếu duy nhất. Chốt trạng thái, quyền theo trạng thái, nhận từng dòng, tồn tăng khi nhận, nhận thừa quy về đúng, hai giá và người nhập, hạn 2 ngày cho giá báo, Hoàn tất là kết thúc, thêm Hủy, ảnh hoặc video tối đa 200 MB. |
| 08/12/2026 | F08, bổ sung | Chờ sạp nhận hàng là chưa sản phẩm nào được nhận. Hủy chỉ ở Lưu nháp hoặc Chờ sạp nhận hàng. Admin bấm Hoàn tất. Không chặn giá vốn trước giá bán. Mỗi dòng nhiều ảnh, tối đa một video |
| 08/12/2026 | Mô hình kinh doanh | Đầu mối và đại lý. Ba mức giá. Lợi nhuận đầu mối bằng giá báo trừ giá vốn. Giá sạp bán cho khách chỉ để thống kê doanh thu sạp |
| 08/12/2026 | Ghi nhận cho F01, F03, F18, F19, F25 | Sạp dùng chung một tài khoản, quyền như nhau. Ca mở ngày nào tính ngày đó. Chưa phân tích đầy đủ |
| 08/12/2026 | F08, hoàn tất | Hàng của một phiếu về một lần, sạp cập nhật nhận hàng một lần cho cả phiếu. Hệ thống chỉ tính trên sổ, hàng được cho là việc của sạp. F08 không còn điểm mở |
| 08/12/2026 | F25, ba chỉ số chính | Lợi nhuận đầu mối, số đơn và tổng tiền bán của từng sạp, lợi nhuận từng sạp. Công thức ghi trong F25 |
| 08/12/2026 | Lô và FIFO, lợi nhuận sạp | Giữ lô và FIFO. Một sản phẩm có thể xuất hiện hai lần trong một đơn khi lấy từ hai lần nhận hàng. Lợi nhuận sạp xem theo ngày, giá mua tính theo lô của từng dòng bán |
| 08/12/2026 | Lợi nhuận sạp, bổ sung | Giá báo là một giá cho mỗi sản phẩm mỗi lần nhận. Lợi nhuận sạp chỉ tính trên hàng đã bán; bán thấp hơn giá báo thì lỗ. Hàng không bán được là việc của sạp |
| 08/12/2026 | F15 Bán hàng | Gộp F16. Mỗi dòng đơn thuộc một lô và có giá riêng, nạp sẵn từ giá bán mặc định của lô. Luôn bán lô cũ trước. Sạp sửa đơn trực tiếp khi ca còn mở. Phần khách hàng và tiền chưa có trả lời |
| 08/12/2026 | F08, thêm giá thứ ba | Phiếu có ba giá: giá vốn, giá báo, giá bán mặc định. Admin nhập giá bán mặc định khi tạo phiếu; sạp đổi được lúc nhận hàng và khi lô còn hàng. Đổi tên "giá bán" trên phiếu thành "giá báo" để khỏi nhầm |
| 08/12/2026 | Phạm vi công nợ | CRM không quản lý tiền sạp phải trả đầu mối và tiền đầu mối phải trả nhà cung cấp |
| 08/12/2026 | Ghi nhận cho F14, F19 | Hàng hư, mất được chốt khi kết ca: sạp kiểm tồn và cập nhật hao hụt |
| 08/12/2026 | F15, bổ sung | Sạp tự chọn lô cho từng dòng và nhập số kg, ưu tiên lô cũ. Sửa đơn là sửa từng dòng trên đúng lô của dòng đó, app không tự chia lại. Xác nhận: hai dòng cùng sản phẩm có thể khác giá; lô chưa có giá mặc định thì nhập tay; ca đóng thì không sửa; có lưu lịch sử sửa |
| 08/12/2026 | F15, chọn lô | App gợi ý lô cũ trước nhưng không chặn. Lô đã bán hết không hiện |
| 08/12/2026 | F19 Ca và chốt ca | Bỏ kỳ ca toàn chợ (F18) và thao tác mở ca. Ca của một ngày tính tới lúc chốt sổ sáng hôm sau; chốt xong ca mới tự mở. Hao hụt cập nhật lúc chốt ca (gộp F14). Sạp không chốt thì Admin chốt thay trên CRM |
| 08/12/2026 | Phần công nợ của sạp | Khách hàng, tiền đã thu, tiền khách nợ, quỹ: để phân tích sau |
| 08/12/2026 | F19, hoàn tất | App hiện sẵn tồn sổ từng lô, sạp chỉ sửa lô lệch, phần chênh là hao hụt. Không ghi tăng. Hao hụt chỉ cần ghi chú. Mỗi sạp mỗi ngày chốt một lần. Không chặn bán lúc kiểm tồn. Admin chốt thay thì lấy tồn sổ, không ghi hao hụt. Không tự chốt theo giờ; email nhắc Admin khi quên chốt sẽ thiết kế sau |
| 08/12/2026 | F13, F12, F07 | F13: Admin điều chỉnh tăng và giảm theo lô, bắt buộc ghi chú, có lịch sử. F12 Tạm giữ hàng: bỏ. F07 Tồn đầu kỳ: bỏ, dùng phiếu nhập hàng cho hàng có sẵn |
| 08/12/2026 | F13, hoàn tất | Lợi nhuận đầu mối tính theo số lượng nhận sau điều chỉnh. Không điều chỉnh lô thuộc phiếu đã Hoàn tất |
| 08/12/2026 | F01 Tài khoản và phân quyền | Gộp F03. Hai loại tài khoản: một Admin toàn quyền, và nhân viên sạp có cùng chức năng. App dùng trên iPad và điện thoại. Sạp không xem dữ liệu sạp khác, bỏ tra cứu toàn chợ |
| 08/12/2026 | F25 Báo cáo | Chốt bốn báo cáo lợi nhuận và bán hàng (thêm lợi nhuận theo lô) và bốn báo cáo theo dõi hằng ngày. Sạp xem được lợi nhuận của mình trên app |
| 08/12/2026 | F26 Thông báo | Chốt năm thông báo: hai tới sạp, ba tới Admin |
| 08/12/2026 | F11, F28, F25, F26 | F11 Tồn kho: xác nhận. F28: tạm thời chưa làm mất mạng. F25: không cần xuất file. F26: giữ thông báo chung của Admin, thêm nhắc sạp chốt ca |
| 08/12/2026 | F05, sửa quyết định trước | Có theo dõi công nợ nhà cung cấp, theo từng lần nhập hàng, không gom. Dòng "Phạm vi công nợ" ở trên chỉ còn đúng cho tiền sạp phải trả đầu mối |
| 08/12/2026 | F04 Đơn vị bán | Có sản phẩm bán theo ký, theo bịch, theo thùng; sạp có lúc tách thùng ra bịch. Đề xuất đơn vị gốc và quy cách, chờ xác nhận |
| 08/12/2026 | F04 Đơn vị bán, chốt | Dùng đơn vị gốc và quy cách. Trọng lượng bịch, thùng có thể khác nhau mỗi lần nhập, nên hệ số gắn theo dòng phiếu. Giá báo và giá vốn nhập theo quy cách nhập. Chấp nhận phần lệch do cân không đều dồn vào hao hụt |
| 08/12/2026 | F05 Công nợ nhà cung cấp, chốt | Một khoản phải trả là tất cả sản phẩm của một nhà cung cấp trên một phiếu. Admin đánh dấu đã trả, chỉ trả đủ. Hoàn tất phiếu không cần đã trả |
| 08/12/2026 | F02, F27 | Duyệt đề xuất. Viết lại các phần đã phân tích thành `PLAN_CRM_FLUTTER_V2.md` |
| 08/12/2026 | Doanh thu sạp và công nợ khách, bắt đầu | Doanh thu từ đơn bán khách lẻ và khách sỉ. Khách lẻ thường trả hết. Khách sỉ thường mua nợ, trả một phần hoặc trả đủ. Chỉ ghi nhận tiền mặt |
| 08/12/2026 | Công nợ khách, thứ tự dùng tiền | Tiền khách đưa lúc mua ưu tiên trả đơn đang mua, phần dư trừ vào nợ cũ |
| 08/12/2026 | Công nợ khách, trạng thái đơn | Đơn thanh toán bằng ghi nợ vẫn tính là đã thanh toán. Nợ cộng dồn theo khách tại sạp |
| 08/12/2026 | Thanh toán và công nợ khách của sạp, chốt | Khách lẻ bắt buộc trả đủ. Khách sỉ riêng từng sạp. Nợ cộng dồn theo khách. Bỏ quỹ tiền mặt và bàn giao (F24), bỏ nợ đầu kỳ (F22), bỏ sửa sai phiếu thu (F23). Admin chỉ xem. Khách trả hàng phân tích sau |
| 08/12/2026 | Thanh toán, bổ sung | Khách đưa thừa thì trả lại. Sửa đơn làm nợ đổi theo. Lần thu nợ sai sửa được trong ca. Không đổi khách của đơn. Ghi rõ cách thanh toán của đơn: trả đủ, trả một phần, ghi nợ |
| 08/12/2026 | F17 Khách trả hàng | Đơn đã thanh toán không bị hủy; được trả hàng nguyên đơn hoặc một sản phẩm. Ba trường hợp theo cách thanh toán của đơn gốc. Tồn tăng khi nhận lại hàng |
| 08/12/2026 | F17, bổ sung | Đơn trả đủ bằng tiền: khi trả hàng thì trả lại tiền, nợ của khách để nguyên |
| 08/12/2026 | F17, hoàn tất | Sửa đơn trong ca không được xóa hết dòng. Trả được một phần số lượng của dòng. Hàng trả về đúng lô. Trả hàng ghi vào ca đang mở. Không giới hạn số ngày trả |
| 08/12/2026 | Xác nhận thêm | Đơn ghi nợ mà khách đã trả hết nợ rồi mới trả hàng thì sạp trả lại tiền. Sau khi sạp đã nhận hàng, chỉ sạp đổi giá bán mặc định |
| 08/12/2026 | F04, đề xuất quy đổi đơn vị | Đề xuất cách bán theo quy cách khác quy cách nhập: mọi phép tính quy về đơn vị gốc. Ghi ở mục 3.2 của `PLAN_CRM_FLUTTER_V2.md`, chờ duyệt |
| 08/12/2026 | F04, chốt quy đổi đơn vị | Áp dụng phương án đầy đủ: bán được theo quy cách nhập, theo đơn vị gốc hoặc theo quy cách khác; mọi phép tính quy về đơn vị gốc |
| 08/12/2026 | Rà lại plan | Phát hiện 7 lỗ hổng và 5 điểm chưa rõ. Đề xuất xử lý 7 lỗ hổng ghi ở mục 16 của `PLAN_CRM_FLUTTER_V2.md`, chờ duyệt. 5 điểm chưa rõ phân tích sau: nhiều phiếu một ngày; trùng sản phẩm và nhà cung cấp trong một phiếu; gửi hoặc in đơn cho khách sỉ; ngừng sạp còn tồn hoặc còn nợ; dữ liệu và mã nguồn theo plan cũ |
| 08/12/2026 | Lỗ hổng 5, nợ cũ | Không cần quan tâm nợ cũ. Giữ nguyên quyết định không nhập |
| 08/12/2026 | Duyệt xử lý lỗ hổng | Duyệt năm đề xuất: tiền và nợ khi sửa đơn; sai sót sau khi chốt ca và đảo thu nợ; luật sửa giá báo; khóa khoản nhà cung cấp đã đánh dấu trả; sạp nghỉ bán và giờ chuyển ngày. Đã chuyển vào các mục 4.6, 6.4, 7.3, 8, 9, 10 của `PLAN_CRM_FLUTTER_V2.md`. |
| 08/12/2026 | Duyệt xử lý lỗ hổng, hoàn tất | Duyệt nốt: sạp nghỉ bán, và Admin sửa phiếu lúc sạp đang kiểm hàng (app báo và tải lại phiếu). Cả 7 lỗ hổng đã có quyết định |
| 08/12/2026 | Năm điểm chưa rõ, chốt | Một sạp có nhiều phiếu trong một ngày. Cùng sản phẩm và nhà cung cấp không lặp dòng trong một phiếu. Không gửi, không in đơn cho khách. Ngừng sạp còn tồn hoặc còn nợ thì sạp tự xử lý. Bỏ dữ liệu và mã nguồn theo plan cũ, bắt đầu lại |
| 08/12/2026 | Duyệt 24 điểm suy ra | Duyệt toàn bộ. Riêng: nhắc chốt ca lúc 7 giờ sáng; xem được tồn đã chốt của ngày trong quá khứ; không cần chuyển nhân viên giữa các sạp; app chạy cả Android và iPhone. Đã chuyển hết vào phần chính của `PLAN_CRM_FLUTTER_V2.md`, bỏ mục 15 |
| 08/12/2026 | Rà lần hai, 6 trên 7 điểm | Sạp chốt ca buổi sáng theo quy ước của chợ, không xử lý giờ khác. Admin xóa được dòng hàng không về. Đảo thu nợ áp dụng cả phần trừ nợ cũ đi kèm đơn. Ảnh và video lưu 2 tháng. Đăng nhập bằng số điện thoại và mật khẩu, Admin đặt lại mật khẩu, một tài khoản dùng được nhiều thiết bị. CRM báo sạp chưa chốt ca từ 9 giờ sáng. Còn chờ: phiếu nhập cho hàng có sẵn lúc bắt đầu |
| 08/12/2026 | Bắt đầu dùng hệ thống | Mọi số liệu mặc định về 0. Không nhập hàng có sẵn và nợ cũ. Thay cho quyết định trước đó là dùng phiếu nhập hàng cho hàng có sẵn |
| 08/12/2026 | Admin làm thay sạp | Ngoài nhận hàng thay, nhập giá báo thay và chốt ca thay, Admin làm thay được thêm: đổi giá bán mặc định sau khi sạp đã nhận, tạo và sửa khách sỉ, nhập hao hụt khi chốt ca thay. Đơn bán, thu nợ, đảo thu nợ và khách trả hàng Admin vẫn chỉ xem |
| 08/12/2026 | Đăng nhập sinh trắc học trên app sạp | Thêm đăng nhập bằng vân tay hoặc khuôn mặt trên tablet. Mật khẩu vẫn là cách đăng nhập lần đầu và cách dự phòng. Bật tắt theo từng máy trong mục Tài khoản |
| 08/12/2026 | App sạp, ba điểm chốt | Sạp không cần biết nhà cung cấp, app không hiện. Hai nhân viên dùng chung iPad thì lấy tài khoản đang đăng nhập, không có đổi nhanh người dùng. Làm tiếp bản điện thoại |
| 08/12/2026 | Nhân viên đầu mối và phân quyền CRM | Chủ đầu mối tạo thêm nhân viên dùng CRM. Cấp quyền theo từng chức năng với ba mức Không, Chỉ xem, Được thao tác, có mẫu quyền chọn nhanh. Giá vốn và lợi nhuận đầu mối là quyền riêng, mặc định tắt. Chỉ chủ đầu mối tạo nhân viên và cấp quyền. Mỗi nhân viên được gán sạp, chỉ thấy số liệu của sạp được gán |
