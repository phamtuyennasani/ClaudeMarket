# ================= Bo sung de khach hang chot: sua phieu, phieu huy, sua khach si, cac trang thai chung
def errtxt(t):
    return '<span style="display:flex;align-items:center;gap:6px;font-size:12.5px;font-weight:500;color:#B42318">' + ic('alert', 14) + '<span>' + t + '</span></span>'
RED = lambda s: s.replace('#CBD6D0', '#B42318')
# --- T04 Sua phieu dang cho sap nhan
EDIT = rp(CREATE, 'Tạo phiếu nhập hàng</h1><span style="font-size:12px;font-weight:600;border-radius:6px;padding:2px 8px;background:#EEF2F0;color:#3A4741">Lưu nháp</span>', 'Sửa phiếu nhập hàng</h1>' + bdg('Chờ sạp nhận hàng', 'blue', True))
EDIT = rp(EDIT, 'PN-081226-04, tự lưu lúc 13:52', 'PN-081226-03, đã gửi cho Sạp A1 lúc 13:05, sạp chưa nhận hàng')
EDIT = rp(EDIT, '">Lưu nháp</button>', '">Bỏ thay đổi</button>')
EDIT = rp(EDIT, 'font-weight:600">Gửi cho sạp</button>', 'font-weight:600">Lưu thay đổi</button>')
EDIT = rp(EDIT, 'justify-content:center">C3</span>Sạp C3</span>', 'justify-content:center">A1</span>Sạp A1</span>')
EDIT = EDIT.replace('<section style="', banner('info', '#E7EFFE', '#1E3A8A', 'Phiếu đã gửi cho sạp.', 'Ở trạng thái chờ sạp nhận, Admin còn sửa được toàn bộ phiếu. Nếu sạp đang kiểm hàng, ứng dụng của sạp sẽ tải lại phiếu và đánh dấu các dòng đã đổi.') + '<section style="', 1)
mk('PhieuNhap-Sua.dc.html', 'Sửa phiếu nhập hàng', 'phieu', crumb('Nhập hàng', PHIEU, 'Sửa PN-081226-03'), EDIT, 1160, toggle % 'false', '12px', '10px')
# --- Phieu da huy
T05H = page('PN-051226-04', 'Sạp A2, tạo 05/12/2026 08:40, hủy 05/12/2026 09:12 bởi Admin', btn('Lịch sử thay đổi', 'sec', 'history', 'N04-LichSuThayDoi.dc.html'),
 banner('lock', '#EEF2F0', '#3A4741', 'Phiếu đã hủy, chỉ xem.', 'Sạp không còn thấy phiếu này. Phiếu vẫn nằm trong danh sách ở thẻ Hủy và không khôi phục được; cần giao hàng thì tạo phiếu mới.'),
 kstrip([('Sạp nhận', 'Sạp A2', 'chưa nhận dòng nào'), ('Trạng thái trước khi hủy', 'Chờ sạp nhận hàng', 'gửi lúc 05/12/2026 08:45'), ('Người hủy', 'Admin', '05/12/2026 09:12'), ('Lý do hủy', 'Nhà cung cấp hết hàng', 'ghi khi hủy phiếu')]),
 panel(phead('Hàng trong phiếu', sub='4 dòng, chưa nhận'),
  table(['Sản phẩm', 'Nhà cung cấp', 'Quy cách và hệ số', '>SL nhập', '>Thực nhận', '>Giá bán mặc định', 'Ghi chú'], [
   [B('Xà lách'), 'Vựa Hai Lúa', 'Thùng, 15 kg', '20', mu('–'), '280.000đ', ''], [B('Hành lá'), 'Vựa Hai Lúa', 'Bó', '150', mu('–'), '6.000đ', ''],
   [B('Cà chua'), 'Vựa Hai Lúa', 'Thùng, 25 kg', '10', mu('–'), '410.000đ', 'Hàng loại 1'], [B('Cà tím'), 'Vựa Hai Lúa', 'Thùng, 20 kg', '8', mu('–'), '340.000đ', '']]), css=';overflow:hidden'),
 badge=bdg('Hủy', 'gray', True))
mk('PhieuNhap-ChiTiet-Huy.dc.html', 'Chi tiết phiếu đã hủy', 'phieu', crumb('Nhập hàng', PHIEU, 'PN-051226-04'), T05H, padx='12px')
# --- Sua va ngung khach si
H18E = modal('Sửa khách sỉ', frow(fld('Sạp', '<div style="height:34px;display:flex;align-items:center">' + st('A1') + '</div>', 'Không đổi được sạp của khách', basis='160px'), fld('Tên khách', tin('Tên khách', 'Quán cơm Út Mười'), req=True, basis='240px'))
 + frow(fld('Điện thoại', tin('Điện thoại', '0908 555 290'), basis='180px'), fld('Ghi chú', tin('Ghi chú', 'Lấy hàng buổi tối'), basis='220px'))
 + kv([('Nợ hiện tại', '18.400.000đ'), ('Đơn gần nhất', '07/12/2026, 6.100.000đ')])
 + note('Khách đã có giao dịch thì chỉ ngừng, không xóa. Khách đã ngừng không còn chọn được khi tạo đơn mới.'),
 '<span style="margin-right:auto">' + btn('Ngừng khách', 'dout') + '</span>' + foot('Lưu thay đổi'), 520, 'Khách của Sạp A1, tạo ngày 01/12/2026')
mk('H18-KhachSi-Sua.dc.html', 'Sửa và ngừng khách sỉ', 'nokhach', crumb('Công nợ', 'Khách của sạp'), T12, overlay=H18E)
# --- Trang thai chung
def empty(icon, title, desc, action=''):
    return ('<div style="display:flex;flex-direction:column;align-items:center;text-align:center;gap:10px;padding:64px 24px 72px"><span style="width:56px;height:56px;border-radius:28px;background:#EEF2F0;color:#55635C;display:flex;align-items:center;justify-content:center">%s</span>'
            '<div style="font-size:16px;font-weight:600;color:#14201A">%s</div><div style="font-size:13.5px;color:#55635C;max-width:460px;line-height:1.5">%s</div><div style="margin-top:6px">%s</div></div>\n') % (ic(icon, 24), title, desc, action)
def sk(w, h=12):
    return '<span class="sk" style="display:inline-block;width:%s;height:%dpx;border-radius:6px;vertical-align:middle"></span>' % (w, h)
PTABS = [('Tất cả', '24', True), ('Lưu nháp', '2', False), ('Chờ sạp nhận hàng', '3', False), ('Nhận thiếu hàng', '1', False), ('Đã nhận hàng', '6', False), ('Hoàn tất', '11', False), ('Hủy', '1', False)]
S1 = page('Phiếu nhập hàng', 'Không có phiếu nào khớp bộ lọc đang chọn', '',
 panel(tabsbar(PTABS), filt(fsearch('Tìm phiếu', 'Mã phiếu'), fsel('Sạp', 'Sạp C3'), fsel('Nhà cung cấp', 'Vựa Hai Lúa'), fdate('Khoảng ngày', '01/11 – 05/11/2026')),
  empty('search', 'Không có phiếu nào khớp bộ lọc', 'Thử đổi khoảng ngày, bỏ bớt điều kiện lọc hoặc kiểm tra lại mã phiếu.', btn('Xóa bộ lọc', 'sec', href='PhieuNhap-DanhSach.dc.html'))))
mk('TT-KhongCoKetQua.dc.html', 'Trạng thái: danh sách không có kết quả', 'phieu', crumb('Nhập hàng', 'Phiếu nhập hàng'), S1)
S2 = page('Tồn kho', 'Số trên sổ của các sạp', '',
 kstrip([('Lô còn hàng', '0 lô', 'ở 4 sạp'), ('Lô tồn quá 2 ngày', '0 lô', 'chưa có'), ('Tổng tồn quy đổi', '0 kg', 'chưa có sản phẩm nào'), ('Giá trị theo giá vốn', '0đ', 'chưa có')]),
 panel(tabsbar([('Tồn hiện tại', '', True), ('Tồn đã chốt theo ngày', '', False)]),
  empty('package', 'Chưa có lô hàng nào', 'Hệ thống bắt đầu với tồn bằng 0. Tồn kho xuất hiện ngay khi sạp nhận hàng của phiếu nhập đầu tiên.', btn('Tạo phiếu nhập', 'pri', 'plus', 'PhieuNhap-Tao.dc.html'))))
mk('TT-ChuaCoDuLieu.dc.html', 'Trạng thái: chưa có dữ liệu', 'tonkho', crumb('Kho', 'Tồn kho'), S2)
S3 = page('Đơn bán', 'Đang tải dữ liệu', '',
 kstrip([(l, sk('130px', 20), sk('100px', 10)) for l in ['Số đơn', 'Doanh thu', 'Khách đã trả lúc mua', 'Ghi nợ mới']]),
 panel(filt(fsearch('Tìm đơn', 'Mã đơn'), fsel('Sạp', 'Tất cả sạp'), fsel('Khách', 'Tất cả khách'), fdate('Khoảng ngày', '02/12 – 08/12/2026')),
  table(['Mã đơn', 'Thời gian', 'Sạp', 'Khách', '>Số dòng', '>Tổng tiền', '>Khách đưa', '>Ghi nợ', 'Thanh toán'],
        [[sk('130px'), sk('80px'), sk('70px'), sk('%dpx' % (90 + 25 * (i % 3))), sk('20px'), sk('80px'), sk('80px'), sk('70px'), sk('70px', 20)] for i in range(8)]), css=';overflow:hidden'))
mk('TT-DangTai.dc.html', 'Trạng thái: đang tải', 'donban', crumb('Hoạt động của sạp', 'Đơn bán'), S3, padx='12px', pady='14px')
S4 = page('Đơn bán', 'Chưa tải được dữ liệu', '',
 banner('alert', '#FDECEC', '#8F1D14', 'Mất kết nối mạng.', 'Mọi thao tác cần có mạng. Các nút lưu và gửi tạm khóa cho tới khi có mạng lại; dữ liệu đã nhập trên form vẫn được giữ.', btn('Thử lại', 'sec', 'refresh')),
 panel(empty('alert', 'Không tải được danh sách đơn bán', 'Kiểm tra kết nối mạng rồi bấm Thử lại. Nếu vẫn lỗi, báo đơn vị cài đặt hệ thống kèm thời điểm gặp lỗi.', btn('Thử lại', 'pri', 'refresh'))))
mk('TT-LoiTaiDuLieu.dc.html', 'Trạng thái: mất mạng, lỗi tải dữ liệu', 'donban', crumb('Hoạt động của sạp', 'Đơn bán'), S4)
def tint(row):
    return rp(row, ';border-top:1px solid #EDF1EF">', ';border-top:1px solid #EDF1EF;background:#FFF6F5">')
def lerr(msg):
    return '<div style="padding:0 20px 10px 56px;background:#FFF6F5">' + errtxt(msg) + '</div>\n'
L2 = tint(line(2, 'Su su', 'Vườn rau Lạc Dương', 'Bịch 10 kg', '10', '20', '95.000', '', ''))
L2 = rp(L2, 'aria-label="Sản phẩm dòng 2" style="' + SELB, 'aria-label="Sản phẩm dòng 2" style="' + RED(SELB))
L2 = rp(L2, 'aria-label="Nhà cung cấp dòng 2" style="' + SELB, 'aria-label="Nhà cung cấp dòng 2" style="' + RED(SELB))
L3 = tint(line(3, 'Bắp cải', 'HTX Đơn Dương', 'Ký', '1', '', '12.000', '', ''))
L3 = rp(L3, 'aria-label="Số lượng nhập dòng 3" style="' + INP, 'aria-label="Số lượng nhập dòng 3" style="' + RED(INP))
S5 = page('Tạo phiếu nhập hàng', 'PN-081226-05, chưa gửi được', '<a href="PhieuNhap-DanhSach.dc.html" style="height:36px;display:flex;align-items:center;padding:0 12px;font-size:13.5px;font-weight:500;color:#3A4741">Hủy phiếu</a>' + btn('Lưu nháp', 'sec') + btn('Gửi cho sạp', 'pri'),
 banner('alert', '#FDECEC', '#8F1D14', 'Chưa gửi được phiếu, còn 3 chỗ cần sửa.', 'Chưa chọn sạp nhận. Dòng 2 trùng sản phẩm và nhà cung cấp với dòng 1. Dòng 3 chưa có số lượng nhập.'),
 '<section style="' + PANEL + ';padding:16px 20px;display:flex;flex-wrap:wrap;gap:16px">'
 + '<div style="' + LBL + ';flex:1 1 220px;max-width:300px"><span>Sạp nhận <span style="color:#B42318">*</span></span>' + RED(sel('Chọn sạp nhận', 'Chọn sạp', True)) + errtxt('Chưa chọn sạp nhận') + '</div>'
 + '<div style="' + LBL + ';flex:1 1 180px;max-width:220px"><span>Ngày nhập <span style="color:#B42318">*</span></span>' + sel('Chọn ngày nhập', '08/12/2026') + '</div>'
 + '<label style="' + LBL + ';flex:2 1 320px">Ghi chú cho sạp<input type="text" style="' + INP + ';font-weight:400"></label></section>\n',
 '<section style="' + PANEL + '">' + phead('Hàng trong phiếu', sub='3 dòng, 2 dòng có lỗi')
 + '<div style="' + GRID + ';padding-top:9px;padding-bottom:9px;background:#F7F9F8;border-top:1px solid #EDF1EF;font-size:12px;font-weight:500;color:#55635C">' + HEAD + '</div>\n'
 + line(1, 'Su su', 'Vườn rau Lạc Dương', 'Bịch 10 kg', '10', '60', '95.000', '70.000', '')
 + L2 + lerr('Su su của Vườn rau Lạc Dương đã có ở dòng 1. Mỗi cặp sản phẩm và nhà cung cấp chỉ nhập một dòng: gộp số lượng vào dòng 1 hoặc đổi nhà cung cấp.')
 + L3 + lerr('Nhập số lượng nhập, lớn hơn 0.')
 + '<div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:12px 20px;border-top:1px solid #EDF1EF">' + btn('Thêm dòng', 'sec', 'plus', small=True) + '</div></section>\n',
 badge=bdg('Lưu nháp'))
mk('TT-LoiNhapLieu.dc.html', 'Trạng thái: lỗi nhập liệu trên form', 'phieu', crumb('Nhập hàng', PHIEU, 'Tạo phiếu'), S5, padx='12px', pady='10px')
S6 = modal('Thêm nhân viên', frow(fld('Họ tên', tin('Họ tên', 'Ngô Thị Thu'), req=True, basis='220px'), fld('Số điện thoại', RED(tin('Số điện thoại', '0935 555 447')) + errtxt('Số này đã dùng cho Trần Thị Mai, Sạp A1'), req=True, basis='200px'))
 + frow(fld('Sạp', sel('Sạp', 'Sạp C3'), req=True, basis='180px'), fld('Mật khẩu ban đầu', RED(tin('Mật khẩu ban đầu', 'thu45')) + errtxt('Mật khẩu cần ít nhất 8 ký tự'), req=True, basis='200px'))
 + note('Sửa 2 ô báo đỏ rồi bấm lại Thêm nhân viên.', 'red'), foot('Thêm nhân viên'), 540)
mk('TT-LoiHopThoai.dc.html', 'Trạng thái: lỗi nhập liệu trong hộp thoại', 'nhanvien', crumb('Danh mục', 'Nhân viên sạp'), T20, overlay=S6)
