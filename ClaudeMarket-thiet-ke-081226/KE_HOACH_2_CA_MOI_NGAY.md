# Kế hoạch nâng cấp: bán 2 ca mỗi ngày

- **Ngày viết:** 15/12/2026.
- **Tình trạng:** đã duyệt cả sáu điểm ở mục 2 ngày 15/12/2026. Bước 1 (máy chủ), bước 2 (CRM) và bước 3 (app) xong, xem mục 2.52 đến 2.54 của `TIEN_DO_CRM.md`. Bước 4 chưa làm.
- **Yêu cầu:** Ca sáng từ 06:00 đến 18:00. Ca tối từ 18:00 đến 06:00 sáng hôm sau.
- **Căn cứ:** đọc mã `backend/` và `app_sap/` ở commit `0c7c477`, plan V2 mục 8. Lúc viết chưa chạy thử gì.

## 1. Tóm tắt

Mọi đơn bán, lần thu nợ, trả hàng, hao hụt và khoản chi đều đã gắn với một ca (`shift_id`), nên số liệu theo ca dùng lại được. Phần phải sửa là những chỗ đang ngầm hiểu **một ngày có đúng một ca**: ngày mở ca kế tiếp, điều kiện được chốt, mã đơn, giờ nhắc, tên ca và các biểu đồ theo ngày.

Cách làm đề xuất:

1. Mỗi ca có thêm **loại ca**: cả ngày, sáng hoặc tối.
2. Số ca mỗi ngày là lựa chọn **của từng vựa**, mặc định vẫn 1 ca. Đưa mã mới lên thì chưa vựa nào thay đổi. Vựa nào cần thì bật 2 ca trên CRM.
3. Giữ nguyên tắc hiện có: mỗi vựa luôn có đúng một ca đang mở, chốt ca này thì ca sau tự mở, hệ thống không tự chốt.

Thứ tự: máy chủ, CRM, app, rồi bật thử ở một vựa.

## 2. Sáu điểm đã duyệt

| # | Câu hỏi | Đã chọn | Nếu chọn khác |
|---|---|---|---|
| 1 | 18:00 mà ca sáng chưa chốt, đơn bán tiếp tính vào ca nào? | Vẫn vào ca sáng cho tới lúc chốt, giống cách chạy hiện nay | Tự chuyển đúng 18:00 thì một vựa có hai ca cùng chưa chốt. Phải làm lại cách đếm tồn và chốt ca, việc lớn hơn nhiều |
| 2 | Được chốt sớm bao lâu? | 30 phút, sửa được ở Cài đặt. Từ 17:30 chốt được ca sáng, từ 05:30 chốt được ca tối. Đơn sau lúc chốt vào ca sau | Để 0 thì phải đợi đúng 18:00 mới bàn giao được |
| 3 | Ca tối 18:00 ngày 15 đến 06:00 ngày 16 mang ngày nào? | Ngày 15, ngày bắt đầu ca. Báo cáo ngày 15 gồm ca sáng 15 và ca tối 15 | Tính ngày 16 thì lệch với giờ chuyển ngày 06:00 đang dùng |
| 4 | Có kiểm tồn ở cả hai lần chốt không? | Có, để biết hao hụt thuộc ca nào. App đã điền sẵn số trên sổ, chỉ sửa lô lệch | Chỉ kiểm ở ca tối thì hao hụt cả ngày dồn vào ca tối |
| 5 | Nộp tiền về thương lái mấy lần một ngày? | Xác nhận riêng từng ca như hiện nay, tức hai lần. Một người đi thu một lần vẫn xác nhận được hai ca liền nhau | Gộp theo ngày thì cần thêm màn xác nhận chung |
| 6 | Hai ca áp dụng cho mọi vựa hay từng vựa? | Từng vựa | Bật chung thì vựa chỉ bán ban ngày phải chốt thêm một lần |

## 3. Quy tắc sau khi nâng cấp

### 3.1 Giờ của từng loại ca

| Loại ca | Khoảng giờ | Chốt được từ | Nhắc vựa | Báo thương lái |
|---|---|---|---|---|
| Cả ngày (vựa 1 ca) | như hiện nay | 00:00 hôm sau, như hiện nay | 07:00 hôm sau | 09:00 hôm sau |
| Sáng | 06:00 đến 18:00 | 17:30 cùng ngày | 18:30 cùng ngày | 20:00 cùng ngày |
| Tối | 18:00 đến 06:00 hôm sau | 05:30 hôm sau | 07:00 hôm sau | 09:00 hôm sau |

Mốc 06:00 là ô "Giờ chuyển ngày" đã có. Cài đặt thêm bốn ô: giờ bắt đầu ca tối, số phút được chốt sớm, giờ nhắc chốt ca sáng, giờ báo ca sáng chưa chốt. Ca tối dùng chung hai giờ 07:00 và 09:00 đang có.

### 3.2 Mở ca kế tiếp

- Ca mới lấy loại ca ứng với giờ lúc mở. Loại đó đã có ca rồi thì lấy loại kế tiếp.
- Chốt ca sáng 15/12 lúc 17:45 hoặc 18:20: mở ca tối 15/12.
- Chốt ca sáng 15/12 mãi tới 07:00 ngày 16/12: mở ca sáng 16/12. Ngày 15 không có ca tối, vì đơn buổi tối đã nằm trong ca sáng (điểm 1).
- Ca chưa có giao dịch thì không cần chốt. Vựa nghỉ buổi tối thì ca tối rỗng tự đổi thành ca sáng hôm sau khi có giao dịch đầu tiên. Đây là cách xử lý ca rỗng đang có, mở rộng thêm loại ca.

### 3.3 Đổi giữa 1 ca và 2 ca

Đổi trên CRM có hiệu lực **từ ngày bán kế tiếp**, để không có ngày vừa ca cả ngày vừa ca sáng, tối. Trước lúc đó vẫn hủy được. Ca cũ và số liệu cũ giữ nguyên.

### 3.4 Tên ca

- Vựa 1 ca: "Ca ngày 15/12", không đổi.
- Vựa 2 ca: "Ca sáng 15/12", "Ca tối 15/12". Trang chi tiết ghi thêm "18:00 15/12 đến 06:00 16/12".

## 4. Những chỗ sẽ hỏng nếu chỉ thêm ca mà không sửa

1. **Trùng mã đơn và mã thu nợ.** Mã là `DB-A1-151226-001`, số thứ tự đếm lại từ 1 ở mỗi ca, và cột mã không cho trùng. Đơn đầu tiên của ca tối sẽ báo lỗi, không lưu được.
   - Cách sửa: số trong mã đếm tiếp trong ngày. Ca sáng có 42 đơn thì đơn đầu ca tối là `-043`. Dòng "đơn thứ N của ca" trên app vẫn đếm riêng từng ca.
   - Không thêm chữ S hay T vào mã, vì webhook SePay đang tìm mã theo mẫu 6 số ngày rồi tới số thứ tự.
2. **Cơ sở dữ liệu chặn ca thứ hai.** Bảng `shifts` có khóa duy nhất theo vựa và ngày.
3. **Ca sáng không chốt được trong ngày.** Máy chủ đang đòi ngày của ca phải trước hôm nay (`SHIFT_NOT_DUE`). Ngược lại, ca tối lại chốt được ngay từ 00:00.
4. **Chốt nhầm ca.** Lệnh chốt của app không gửi mã ca, chỉ chốt "ca đang mở". Hai máy cùng mở màn chốt thì máy sau có thể chốt nhầm ca vừa mở. Cần gửi kèm `shift_id`, lệch thì báo tải lại.
5. **Sai thứ tự ca.** Nhiều danh sách chỉ xếp theo ngày, nên hai ca cùng ngày có thể đảo chỗ. Cần xếp thêm theo thứ tự mở.

## 5. Việc cần làm

### Bước 1. Máy chủ

| Phần | Việc |
|---|---|
| Migration | `shifts.slot` (`full`, `morning`, `night`), ca cũ là `full`. Đổi khóa duy nhất thành vựa, ngày, loại ca. `stalls` thêm `shift_mode` (mặc định 1 ca) và `shift_mode_from` (ngày có hiệu lực) |
| `Shift` | Thêm tên ca, giờ bắt đầu, giờ kết thúc, giờ được chốt. Thay các chỗ tự ghép chữ "Ca ngày …" và tự so ngày với hôm nay |
| `ShiftService` | Sửa mở ca, đổi ca rỗng, điều kiện chốt theo mục 3. Nhánh 1 ca giữ nguyên cách tính cũ |
| `SaleService`, `DebtService` | Số thứ tự trong mã đếm tiếp theo ngày |
| `TodoService` và hai lệnh nhắc | Ca sáng theo giờ nhắc riêng. Mỗi ca vẫn chỉ nhắc một lần |
| `MarketSettings` | Bốn ô mới ở mục 3.1. Giờ ca tối phải sau giờ chuyển ngày |
| API | Ca trả thêm `slot`, `starts_at`, `ends_at`, `due_at`. Lệnh chốt nhận thêm `shift_id`, không bắt buộc để app cũ vẫn chạy. `GET /periods` trả đủ ca cho vựa 2 ca |
| Sắp xếp | `PeriodService`, danh sách ca, Tổng quan, Tồn đã chốt, báo cáo: xếp theo ngày rồi tới thứ tự mở |

Test cần có: toàn bộ test cũ vẫn đạt với vựa 1 ca; các mốc 17:29, 17:30, 18:00, 00:30, 05:29, 05:30, 06:00; mã đơn và mã thu nợ ca tối không trùng ca sáng và SePay vẫn nhận ra; bỏ ca tối; chốt trễ qua ngày; bật và tắt 2 ca giữa chừng; hai máy cùng chốt; chạy migration trên MySQL có dữ liệu.

### Bước 2. CRM

| Trang | Việc |
|---|---|
| Vựa | Chọn "1 ca" hoặc "2 ca mỗi ngày", ghi rõ ngày bắt đầu áp dụng, hủy được khi chưa tới ngày |
| Cài đặt | Bốn ô giờ mới trong nhóm "Ca và ngày" |
| Ca và chốt ca | Tên ca mới, lọc theo loại ca, dải chỉ số tách ca sáng và ca tối |
| Chi tiết ca | Khoảng giờ của ca. Báo khi có đơn bán lúc mất mạng trước giờ mở ca (mục 6) |
| Tổng quan vựa | Cột "Ca hôm qua" thành "Ca gần nhất". Việc cần xử lý ghi rõ ca sáng hay ca tối |
| Báo cáo Doanh thu vựa | Biểu đồ theo ngày cộng cả hai ca. Thêm lọc loại ca và bảng so ca sáng với ca tối |
| Hao hụt, Tồn đã chốt, Đơn bán, Trả hàng | Hiện tên ca thay cho chỉ ngày. Tồn đã chốt tách hai ca trong cùng ngày |
| Thông báo, Nhật ký, hướng dẫn từng bước | Sửa câu chữ theo tên ca mới |

### Bước 3. App sạp

| Màn | Việc |
|---|---|
| Dùng chung | Lấy tên ca từ máy chủ thay cho tự ghép từ ngày (khoảng 40 dòng liên quan) |
| Ca | Câu "Chốt ca này vào sáng mai, trước 7 giờ" đổi theo `due_at`. Chưa tới giờ thì nút Chốt ca ghi giờ được chốt |
| Chốt ca | Gửi `shift_id`. Hộp xác nhận ghi đúng ca sẽ mở tiếp. Ca đã chốt ở máy khác thì báo và tải lại |
| Đơn hàng, chọn thời gian | Hiện ca sáng, ca tối. Danh sách ca gần nhất tăng từ 3 lên 6 với vựa 2 ca |
| Báo cáo | Xem 7 ngày, 30 ngày thì gộp cột theo ngày, nếu không 30 ngày sẽ có 60 cột |
| Máy chủ cũ | Không thấy `slot` thì hiểu là ca cả ngày |

### Bước 4. Tài liệu và bật thử

1. Sửa `backend/docs/api-app-sap.md`, mục 8 của `PLAN_CRM_FLUTTER_V2.md`, `CHUC_NANG_HE_THONG_CRM.md`, `TIEN_DO_CRM.md`. Dữ liệu mẫu thêm một vựa 2 ca.
2. Đưa máy chủ và CRM lên, mọi vựa vẫn 1 ca. Sao lưu cơ sở dữ liệu trước, vì đẩy lên `main` là VPS tự chạy migration.
3. Phát hành APK mới, cài cho mọi máy của vựa thử.
4. Bật 2 ca cho một vựa, theo dõi ít nhất ba ngày gồm cả lần chốt 18:00 và 06:00, rồi bật tiếp vựa khác.

## 6. Rủi ro

- **Đơn bán lúc mất mạng.** Đơn vào ca đang mở lúc máy chủ nhận. Máy mất mạng từ 17:50, ca sáng chốt ở máy khác lúc 18:05, có mạng lại lúc 18:10 thì đơn vào ca tối, trong khi tiền do người ca sáng giữ. Hiện nay cũng có thể xảy ra, nhưng hai ca thì dễ gặp hơn. Đề xuất: không đổi cách ghi, chi tiết ca báo số đơn và số tiền loại này để hai bên đối chiếu.
- **App chưa cập nhật.** App cũ vẫn bán và chốt được, nhưng chỉ ghi "Ca 15/12" và nhắc sai giờ chốt. App hiện không báo phiên bản về máy chủ, nên phải tự kiểm từng máy trước khi bật.
- **Quay lại bản cũ.** Khi đã có ngày hai ca thì không khôi phục được khóa duy nhất cũ. Muốn ngừng thì chuyển vựa về 1 ca, không hạ mã.

## 7. Không nằm trong đợt này

- Phân nhân viên theo ca và biên bản bàn giao giữa hai ca. Hiện chỉ biết ai bấm chốt.
- Hơn hai ca một ngày, hoặc giờ ca riêng cho từng vựa.
- Hạn báo giá cho lái, tuổi lô và lợi nhuận thương lái vẫn tính theo ngày lịch như hiện nay. Hàng về lúc 02:00 ngày 16 vẫn là hàng nhận ngày 16, dù thuộc ca tối 15.
