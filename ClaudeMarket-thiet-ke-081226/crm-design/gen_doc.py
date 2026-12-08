# -*- coding: utf-8 -*-
import io, contextlib
with contextlib.redirect_stdout(io.StringIO()):
    exec(io.open('screens4.py', encoding='utf-8').read())
    exec(io.open('layout5.py', encoding='utf-8').read())
old = io.open('/home/claude/THIET_KE_GIAO_DIEN_CRM.before.md', encoding='utf-8').read()
sec2 = old[old.index('## 2. Thêm và sửa'):old.index('## 3. Danh sách màn hình')]
sec7 = old[old.index('## 7. Vue hay React'):old.index('## 8. Việc tiếp theo')]
src = old[old.index('## Nguồn tham khảo cho mục 7'):]
def sw(s, a, b):
    assert s.count(a) == 1, a[:50]
    return s.replace(a, b)
sec2 = sw(sec2, 'Chi tiết lô; chi tiết đơn bán; thêm và sửa sản phẩm (có bảng quy cách); lịch sử thay đổi', 'Chi tiết lô; chi tiết đơn bán; thêm và sửa sản phẩm (có bảng quy cách); lịch sử thay đổi; nhận hàng thay; chốt ca thay có nhập hao hụt')
sec2 = sw(sec2, 'Sạp, nhân viên, nhà cung cấp, điều chỉnh tồn; các bước xác nhận', 'Sạp, nhân viên, nhà cung cấp, khách sỉ, điều chỉnh tồn; các bước xác nhận (mục 3.10)')
sec2 = sw(sec2, 'Giá báo và giá vốn trên chi tiết phiếu', 'Giá bán mặc định, giá báo và giá vốn trên chi tiết phiếu')
sec2 = sw(sec2, '- Không mở hộp thoại chồng lên hộp thoại.', '- Không mở hộp thoại chồng lên hộp thoại, trừ hộp xác nhận ngắn hiện trên form đang mở.\n- Thêm mới và lưu nháp không hỏi lại. Xóa, sửa dữ liệu đã có, ngừng, khóa, gửi đi thì hỏi lại bằng hộp xác nhận (mục 3.10).')
DRAW = set(['N01-ChiTietLo', 'N02-ChiTietDon', 'N03-SuaSanPham', 'N04-LichSuThayDoi', 'H11-ChotCaThay', 'H14-NhanHangThay'])
VAR = ('-ChoNhan', '-NhanThieu', '-HoanTat', '-Huy', '-DaChot', '-DaTra', '-DaGui')
def kind(stem):
    if stem.startswith('TT-'): return 'Trạng thái chung'
    if stem.startswith('Main-'): return 'Bảng thả xuống'
    if stem.startswith('XacNhan'): return 'Danh mục'
    if stem in DRAW: return 'Ngăn kéo'
    if stem[0] == 'H' and stem[1].isdigit(): return 'Hộp thoại'
    if stem.endswith(VAR): return 'Trạng thái của trang'
    return 'Trang'
NOTE = {
 'DangNhap': 'Số điện thoại, mật khẩu, ghi nhớ đăng nhập. Nửa trái là ảnh chợ rau củ bo góc, có tên hệ thống và câu giới thiệu đặt trên ảnh; nửa phải là form',
 'Main': 'Lọc theo kỳ, khoảng ngày và sạp. Năm chỉ số, biểu đồ kỳ này so với kỳ trước, việc cần xử lý, hiệu quả theo sạp, doanh thu theo sản phẩm, phiếu theo trạng thái, khách nợ nhiều nhất, hoạt động gần đây',
 'Main-TimKiem': 'Tìm chức năng, gõ không dấu vẫn tìm được. Chọn bằng phím mũi tên, Enter để mở, Esc để đóng',
 'Main-ThongBao': 'Thông báo chưa đọc mới nhất, đánh dấu đã đọc hết, mở trang Thông báo',
 'Main-TaoMoi': 'Tám loại: phiếu nhập hàng, điều chỉnh tồn, sản phẩm, nhà cung cấp, khách sỉ, sạp, nhân viên, thông báo chung',
 'PhieuNhap-DanhSach': 'Thẻ theo sáu trạng thái có số đếm. Lọc theo mã, nhà cung cấp, khoảng ngày, quá hạn giá báo. Bấm mã phiếu mở chi tiết đúng trạng thái',
 'PhieuNhap-Tao': 'Sạp nhận, ngày nhập, ghi chú. Bảng dòng: sản phẩm, nhà cung cấp, quy cách, hệ số, số lượng, giá mặc định, giá báo, giá vốn, ghi chú. Lưu nháp, gửi cho sạp',
 'PhieuNhap-Sua': 'Cùng form với tạo phiếu, dùng khi phiếu còn nháp hoặc đang chờ sạp nhận. Có dải nhắc ứng dụng của sạp sẽ tải lại phiếu',
 'PhieuNhap-ChiTiet-ChoNhan': 'Chờ sạp nhận hàng: sửa phiếu, hủy phiếu, nhận hàng thay',
 'PhieuNhap-ChiTiet-NhanThieu': 'Nhận thiếu hàng: dải cảnh báo, dòng thiếu tô nền, xác nhận phiếu thiếu, xóa dòng không về, nhập giá báo và giá vốn',
 'PhieuNhap-ChiTiet': 'Đã nhận hàng: các bước của phiếu, nhập tại chỗ giá bán mặc định, giá báo, giá vốn; giá bán bình quân thực tế; khoản phải trả nhà cung cấp; lịch sử; nút Hoàn tất',
 'PhieuNhap-ChiTiet-HoanTat': 'Hoàn tất: chỉ xem, lợi nhuận đầu mối của phiếu, khoản nhà cung cấp',
 'PhieuNhap-ChiTiet-Huy': 'Hủy: chỉ xem, người hủy, thời điểm, lý do',
 'H07-HoanTatPhieu': 'Điều kiện đủ giá báo và giá vốn, lợi nhuận của phiếu, cảnh báo không sửa được sau khi hoàn tất',
 'H08-HuyPhieu': 'Lý do hủy, chỉ hủy được phiếu nháp hoặc chờ nhận',
 'H14-NhanHangThay': 'Tích Đủ hoặc nhập số thực nhận từng dòng, ghi chú nhận hàng',
 'H06-XacNhanThieuHang': 'Các dòng thiếu, ô tích xóa dòng không về hàng, chuyển phiếu sang Đã nhận hàng',
 'N04-LichSuThayDoi': 'Các lần nhập và sửa giá, đổi trạng thái, kèm giá trị trước và sau',
 'H13-XemAnhVideo': 'Xem ảnh và video sạp chụp khi nhận hàng',
 'TonKho': 'Tồn hiện tại theo sạp và sản phẩm, mở rộng ra từng lô kèm ba giá; lô tồn quá 2 ngày',
 'TonKho-DaChot': 'Thẻ Tồn đã chốt theo ngày: tồn trên sổ, tồn chốt, hao hụt, người chốt của một ca đã qua',
 'N01-ChiTietLo': 'Thực nhận, đã bán, còn lại, ba giá, lịch sử biến động; đổi giá bán mặc định thay sạp, điều chỉnh tồn',
 'DieuChinhTon': 'Lịch sử điều chỉnh: lô, số trước, số chênh, số sau, ghi chú',
 'H05-TaoDieuChinhTon': 'Chọn sạp và lô, hướng tăng hoặc giảm, số chênh, ghi chú bắt buộc',
 'DonBan': 'Đơn của các sạp, chỉ xem. Thẻ theo cách thanh toán, lọc theo sạp, khách, ngày',
 'N02-ChiTietDon': 'Các dòng đơn kèm lô, tiền khách đưa, ghi nợ, lịch sử sửa',
 'TraHang': 'Các lần khách trả hàng: đơn gốc, hàng trả, số cấn nợ, số trả lại tiền',
 'Ca': 'Ca theo sạp và ngày, trạng thái, người chốt, số đơn, doanh thu, hao hụt; nút Chốt thay',
 'H11-ChotCaThay': 'Chọn lấy tồn trên sổ hoặc nhập tồn đếm thực tế từng lô để ghi hao hụt kèm ghi chú',
 'Ca-ChiTiet': 'Số đơn, doanh thu, tiền đã thu, lợi nhuận của ca; tồn chốt và hao hụt theo lô',
 'CongNoKhach': 'Tổng nợ từng sạp, bảng khách sỉ, thêm và sửa khách sỉ thay sạp, mở sổ nợ',
 'H18-KhachSi': 'Sạp, tên, điện thoại, ghi chú',
 'H18-KhachSi-Sua': 'Sửa thông tin, hiện nợ hiện tại, nút Ngừng khách',
 'SoNoKhach': 'Đơn ghi nợ, thu nợ, đảo thu nợ, trả hàng cấn nợ, số nợ sau mỗi dòng. Chỉ xem',
 'CongNoNCC': 'Khoản chưa trả theo phiếu và nhà cung cấp, chọn nhiều khoản để đánh dấu đã trả',
 'H09-DanhDauDaTra': 'Danh sách khoản chọn, tổng tiền, ngày trả, ghi chú',
 'CongNoNCC-DaTra': 'Thẻ Đã trả: ngày trả, người đánh dấu, nút Bỏ đánh dấu',
 'H10-BoDanhDauDaTra': 'Lý do bắt buộc',
 'BC-LoiNhuanDauMoi': 'Theo ngày nhận hàng, kèm biểu đồ cột; theo sạp, nhà cung cấp, sản phẩm; ghi rõ dòng thiếu giá',
 'BC-DoanhThuSap': 'Số đơn, doanh thu, tiền đã thu, lợi nhuận theo ca, theo sạp, theo sản phẩm, theo khách',
 'BC-LoiNhuanLo': 'Từng lô: thực nhận, đã bán, còn lại, hao hụt, lợi nhuận của sạp và của đầu mối',
 'BC-HaoHut': 'Hao hụt theo sạp và ca, kèm ghi chú và người chốt',
 'DM-Sap': 'Bảng sạp, trạng thái, số nhân viên, ca hiện tại; thêm, sửa, ngừng, mở lại',
 'H01-ThemSap': 'Mã sạp, tên sạp, ghi chú', 'H15-NgungSap': 'Nêu tồn, khách nợ, ca còn dở trước khi ngừng',
 'DM-NhanVien': 'Bảng nhân viên theo sạp; thêm, sửa, đặt lại mật khẩu, khóa, mở khóa',
 'H02-ThemNhanVien': 'Họ tên, số điện thoại đăng nhập, sạp, mật khẩu ban đầu', 'H03-DatLaiMatKhau': 'Mật khẩu mới, nhập lại', 'H16-KhoaNhanVien': 'Xác nhận khóa tài khoản',
 'DM-SanPham': 'Bảng sản phẩm, đơn vị gốc, các quy cách; thêm, sửa, ngừng',
 'N03-SuaSanPham': 'Tên, đơn vị gốc, bảng quy cách và hệ số mặc định',
 'DM-NhaCungCap': 'Bảng nhà cung cấp kèm số chưa trả; thêm, sửa', 'H04-ThemNhaCungCap': 'Tên, điện thoại, địa chỉ, ghi chú',
 'ThongBao': 'Thông báo gửi tới Admin: sạp nhận thiếu, quá hạn giá báo, sạp chưa chốt ca',
 'H12-SoanThongBao': 'Gửi tới tất cả hoặc chọn sạp, tiêu đề, nội dung',
 'ThongBao-DaGui': 'Thẻ Thông báo chung đã gửi: nơi nhận, thời gian, số người đã xem',
 'NhatKy': 'Ai làm gì, lúc nào, giá trị trước và sau. Lọc theo sạp, người, loại thao tác, ngày',
 'CaiDat': 'Giờ chuyển ngày, giờ nhắc, hạn giá báo, thời hạn lưu ảnh và video, tài khoản Admin',
 'H17-DoiMatKhauAdmin': 'Mật khẩu hiện tại, mật khẩu mới, nhập lại',
 'XacNhan-DanhSach': 'Toàn bộ hộp xác nhận xếp theo ba mức độ, xem mục 3.10',
 'TT-KhongCoKetQua': 'Bộ lọc không ra kết quả, có nút Xóa bộ lọc', 'TT-ChuaCoDuLieu': 'Hệ thống mới bắt đầu, tồn bằng 0, có nút tạo phiếu đầu tiên',
 'TT-DangTai': 'Khung xám chạy sáng thay cho số liệu và dòng bảng', 'TT-LoiTaiDuLieu': 'Dải báo mất mạng, nút Thử lại, giữ dữ liệu đang nhập',
 'TT-LoiNhapLieu': 'Dải tóm tắt lỗi, ô lỗi viền đỏ, câu báo lỗi ngay dưới dòng', 'TT-LoiHopThoai': 'Ô lỗi viền đỏ và câu báo lỗi trong hộp thoại',
}
count, sec3, n = {}, [], 0
for gi, (pid, pname, cols) in enumerate(PAGES):
    rows = []
    for fn, code, kids in cols:
        for f, parent in [(fn, None)] + [(k, fn) for k in kids]:
            stem = f.replace('.dc.html', '')
            k = kind(stem); count[k] = count.get(k, 0) + 1; n += 1
            name = boards[f]['title'].split(', mở từ')[0]
            frm = boards[parent]['title'].split(' ')[0] if parent else ''
            rows.append('| %s | %s | %s | %s |' % (name, k, frm, NOTE[stem]))
    sec3.append('### 3.%d %s\n\n| Màn hình | Loại | Mở từ | Nội dung chính |\n|---|---|---|---|\n%s\n' % (gi + 1, pname, '\n'.join(rows)))
assert n == 66, n
KN = {'danger': 'Đỏ, không hoàn tác', 'warn': 'Vàng, sửa dữ liệu đã có', 'ok': 'Xanh, xác nhận thường'}
xrows = '\n'.join('| %s | %s | %s | %s |' % (c['id'], c['title'], c['at'].replace('"', ''), KN[c['kind']]) for c in sorted(CONFIRMS, key=lambda c: c['id']))
orows = '\n'.join('| %s | %s | %s |' % (a, b, c.replace('"', '')) for a, b, c, d in OLD)
order = ['Trang', 'Trạng thái của trang', 'Ngăn kéo', 'Hộp thoại', 'Bảng thả xuống', 'Trạng thái chung', 'Danh mục']
use = {'Trang': 'Màn hình có đường dẫn riêng, mở từ thanh bên hoặc từ trang khác', 'Trạng thái của trang': 'Cùng một trang ở trạng thái hoặc thẻ khác (ví dụ chi tiết phiếu khi nhận thiếu)', 'Ngăn kéo': 'Bảng trượt từ bên phải, xem hoặc nhập mà không rời trang',
       'Hộp thoại': 'Form ngắn và bước xác nhận có ô nhập', 'Bảng thả xuống': 'Ba bảng ở thanh trên: tìm chức năng, thông báo, tạo mới', 'Trạng thái chung': 'Trống, đang tải, lỗi mạng, lỗi nhập liệu; áp dụng cho mọi trang', 'Danh mục': 'Danh sách hộp thoại xác nhận'}
doc = u'''# Phương án thiết kế giao diện CRM

- **Ngày lập:** 08/12/2026. **Cập nhật:** 08/12/2026, sau khi dựng xong bộ mẫu.
- **Căn cứ:** `PLAN_CRM_FLUTTER_V2.md`.
- **Phạm vi:** CRM web dành cho Admin. Chưa gồm app của sạp.
- **Thiết bị:** màn hình máy tính rộng từ 1280 trở lên, giãn hết bề ngang. Chưa làm giao diện điện thoại và giao diện tối.
- **Đã chốt:** dùng Vue; màu chủ đạo xanh lá nhẹ kết hợp trắng; thanh bên nền sáng; checkbox và radio tự thiết kế; có hiệu ứng chuyển động.
- **Bản mẫu:** bảng thiết kế "Mẫu giao diện CRM chợ đầu mối" (https://claude.ai/artifact/WJF5uUvcBG7w5EthoX2QWU) và tệp `Mau-giao-dien-CRM-cho-dau-moi.html` để gửi khách hàng duyệt. Tài liệu này mô tả đúng bộ mẫu đó; khi hai bên khác nhau thì bộ mẫu là chuẩn.

---

## 1. Số lượng màn hình

Bộ mẫu có **%d màn hình**. Ngoài ra có %d hộp xác nhận ngắn dùng chung (mục 3.10), không tính vào số này.

| Loại | Số lượng | Dùng cho |
|---|---:|---|
%s
| **Tổng** | **%d** | |

---

%s## 3. Danh sách màn hình theo nhóm

Thứ tự nhóm theo đúng thanh bên. Cột "Mở từ" ghi mã trang mà ngăn kéo hoặc hộp thoại mở ra.

%s
### 3.10 Hộp thoại xác nhận

Mẫu chung: biểu tượng tròn theo mức độ, câu hỏi nêu rõ đối tượng, một dòng nói hậu quả, khung giá trị trước và sau nếu có, nút Hủy bên trái nút thực hiện. Hộp mức đỏ có thêm ô tích "Tôi hiểu thao tác này không hoàn tác được". Sau khi đồng ý, hiện thông báo ngắn ở cuối màn hình.

| Mã | Câu hỏi mẫu | Hiện khi | Mức độ |
|---|---|---|---|
%s

Tám hộp xác nhận có thêm ô nhập hoặc bảng nên đã vẽ thành màn hình riêng:

| Mã | Hộp thoại | Hiện khi |
|---|---|---|
%s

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

%s## 8. Việc tiếp theo

1. Đã xong: chọn Vue, chọn màu và phong cách, dựng đủ %d màn hình mẫu, rà đối chiếu với plan.
2. Đang chờ: khách hàng duyệt bộ mẫu qua tệp `Mau-giao-dien-CRM-cho-dau-moi.html`.
3. Hai điểm suy ra từ plan cần khách xác nhận: khách sỉ đã ngừng thì không chọn được khi tạo đơn mới nhưng vẫn giữ số nợ; khi mất mạng thì giữ dữ liệu đang nhập trên form.
4. Kế tiếp: thiết kế giao diện app cho nhân viên sạp trên iPad và điện thoại.
5. Sau khi chốt giao diện: mô hình dữ liệu, API, lộ trình làm.

---

%s''' % (n, len(CONFIRMS), '\n'.join('| %s | %d | %s |' % (k, count[k], use[k]) for k in order if k in count), n, sec2, '\n'.join(sec3), xrows, orows, sec7, n, src)
io.open('/home/claude/THIET_KE_GIAO_DIEN_CRM.md', 'w', encoding='utf-8').write(doc)
print(n, count, len(CONFIRMS), len(doc.splitlines()))
