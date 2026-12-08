# ================= Bo sung sau khi ra soat plan
def pin(label, val=''):
    return '<label style="display:inline-flex;align-items:center;gap:4px"><input type="text" aria-label="%s"%s style="width:92px;height:32px;box-sizing:border-box;text-align:right;border:1px solid #CBD6D0;border-radius:8px;padding:0 8px">đ</label>' % (label, (' value="%s"' % val) if val else ' placeholder="Nhập giá"')
def banner(icon, bg, fg, strong, text, action=''):
    return '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;border-radius:12px;background:%s;color:%s"><span style="display:flex;gap:10px;flex:1 1 480px;line-height:1.45"><span style="display:flex;padding-top:2px">%s</span><span><span style="font-weight:600">%s</span> %s</span></span>%s</div>\n' % (bg, fg, ic(icon, 18), strong, text, action)
STEPS = ['Lưu nháp', 'Chờ sạp nhận hàng', 'Nhận thiếu hàng', 'Đã nhận hàng', 'Hoàn tất']
# --- T05 khi cho sap nhan hang + H14 nhan hang thay
CN = 'PhieuNhap-ChiTiet-ChoNhan.dc.html'
T05C = page('PN-081226-02', 'Sạp B5, gửi 08/12/2026 05:10, 4 dòng hàng của HTX Đơn Dương', btn('Hủy phiếu', 'dout', href='H08-HuyPhieu.dc.html') + btn('Sửa phiếu', 'sec', 'edit', 'PhieuNhap-Tao.dc.html') + btn('Nhận hàng thay', 'pri', 'check', 'H14-NhanHangThay.dc.html'),
 banner('info', '#E7EFFE', '#1E3A8A', 'Sạp chưa nhận hàng.', 'Ở trạng thái này Admin còn sửa được toàn bộ phiếu, hủy phiếu, hoặc nhận hàng thay khi sạp không tự nhận được.', btn('Nhận hàng thay', 'pri', 'check', 'H14-NhanHangThay.dc.html')),
 stepper(STEPS, 1, '#1D4ED8'),
 kstrip([('Sạp nhận', 'Sạp B5', 'ca đang mở: ngày 07/12, chưa chốt'), ('Số dòng hàng', '4 dòng', '1 nhà cung cấp'), ('Giá bán mặc định', 'Đủ 4 dòng', 'sạp đổi được sau khi nhận'), ('Giá báo và giá vốn', 'Chưa nhập', 'nhập sau khi sạp nhận hàng')]),
 panel(phead('Hàng trong phiếu'),
  table(['Sản phẩm', 'Nhà cung cấp', 'Quy cách và hệ số', '>SL nhập', '>Giá bán mặc định', '>Giá báo', '>Giá vốn', 'Ghi chú'], [
   [B('Bắp cải'), 'HTX Đơn Dương', 'Ký, 1 kg', '300', '12.000đ', mu('Chưa có'), mu('Chưa có'), ''],
   [B('Su su'), 'HTX Đơn Dương', 'Bịch, 10 kg', '30', '95.000đ', mu('Chưa có'), mu('Chưa có'), ''],
   [B('Cà rốt'), 'HTX Đơn Dương', 'Bịch, 10 kg', '25', '160.000đ', mu('Chưa có'), mu('Chưa có'), 'Hàng loại 1'],
   [B('Cà chua'), 'HTX Đơn Dương', 'Thùng, 25 kg', '16', '410.000đ', mu('Chưa có'), mu('Chưa có'), ''],
  ]), css=';overflow:hidden'), badge=bdg('Chờ sạp nhận hàng', 'blue', True))
CCR = crumb('Nhập hàng', PHIEU, 'PN-081226-02')
mk(CN, 'Chi tiết phiếu khi chờ sạp nhận hàng', 'phieu', CCR, T05C, padx='12px')
def rcv(sp, qc, nhap, nhan, du=True):
    r = [two(sp, qc), nhap, chk('Đủ ' + sp, du), '<input type="text" aria-label="Thực nhận %s" value="%s" style="width:84px;height:32px;box-sizing:border-box;text-align:right;border:1px solid %s;border-radius:8px;padding:0 8px">' % (sp, nhan, '#CBD6D0' if du else '#C2410C'), OKL if du else bdg('Thiếu %d' % (int(nhap) - int(nhan)), 'orange')]
    return r if du else (r, SHORT)
H14 = drawer('Nhận hàng thay sạp', 'PN-081226-02, Sạp B5. Ghi nhận như sạp tự nhận: tồn kho tăng ngay theo số thực nhận.',
 table(['Sản phẩm', '>SL nhập', 'Đủ', '>Thực nhận', 'Kết quả'], [rcv('Bắp cải', 'Ký', '300', '300'), rcv('Su su', 'Bịch 10 kg', '30', '30'), rcv('Cà rốt', 'Bịch 10 kg', '25', '22', False), rcv('Cà chua', 'Thùng 25 kg', '16', '16')])
 + note('Tích Đủ khi nhận đúng số nhập. Dòng không về hàng thì nhập 0. Số nhận nhiều hơn số nhập được tính bằng số nhập.')
 + fld('Ghi chú nhận hàng', tarea('Ghi chú nhận hàng', 'Sạp bận bán, nhờ Admin nhận thay. Cà rốt thiếu 3 bịch.', '', 60))
 + note('Có 1 dòng thiếu nên phiếu sẽ sang Nhận thiếu hàng và chờ Admin xác nhận.', 'warn'), foot('Cập nhật đã nhận hàng'), 640)
mk('H14-NhanHangThay.dc.html', 'Nhận hàng thay sạp', 'phieu', CCR, T05C, padx='12px', overlay=H14)
# --- T05 khi da hoan tat
HT = 'PhieuNhap-ChiTiet-HoanTat.dc.html'
def done(sp, qc, n, gmd, bq, gb, gv):
    return [two(sp, qc), str(n), str(n), vnd(gmd), vnd(bq), vnd(gb), vnd(gv), B(vnd(n * (gb - gv)))]
DL = [('Cà rốt', 'Bịch 10 kg', 30, 160000, 151000, 135000, 118000), ('Su su', 'Bịch 10 kg', 20, 95000, 91500, 80000, 70000), ('Xà lách', 'Thùng 15 kg', 4, 280000, 266000, 240000, 205000), ('Hành lá', 'Bó', 60, 6000, 5800, 5000, 4000), ('Cà tím', 'Thùng 20 kg', 5, 360000, 349000, 326000, 260000)]
assert sum(x[2] * (x[5] - x[6]) for x in DL) == 1240000 and sum(x[2] * x[6] for x in DL) == 7300000
T05D = page('PN-061226-01', 'Sạp A2, nhận hàng 06/12/2026 20:50, hoàn tất 07/12/2026 16:30', btn('Lịch sử thay đổi', 'sec', 'history', 'N04-LichSuThayDoi.dc.html'),
 banner('lock', '#EEF2F0', '#3A4741', 'Phiếu đã hoàn tất, chỉ xem.', 'Không sửa giá báo, giá vốn và không điều chỉnh tồn các lô của phiếu này.'),
 stepper(STEPS, 5),
 kstrip([('Sạp nhận', 'Sạp A2', 'nhận đủ 5 dòng'), ('Giá báo', 'Đủ 5 dòng', 'sạp nhập 07/12, Admin sửa 1 dòng'), ('Giá vốn', 'Đủ 5 dòng', 'Admin nhập 07/12'), ('Lợi nhuận đầu mối', '1.240.000đ', 'giá báo trừ giá vốn, theo số thực nhận')]),
 panel(phead('Hàng trong phiếu', sub='Vườn rau Lạc Dương'),
  table(['Sản phẩm', '>SL nhập', '>Thực nhận', '>Giá bán mặc định', '>Bán bình quân', '>Giá báo', '>Giá vốn', '>Lợi nhuận đầu mối'], [done(*x) for x in DL] + [([B('Cộng'), '', '', '', '', '', B('7.300.000đ'), B('1.240.000đ')], 'background:#F7F9F8')]), css=';overflow:hidden'),
 panel(phead('Khoản phải trả nhà cung cấp'), table(['Nhà cung cấp', '>Số dòng', '>Số tiền', 'Trạng thái', 'Ngày trả'], [[B('Vườn rau Lạc Dương'), '5', '7.300.000đ', bdg('Đã trả', 'green'), '07/12/2026']]), css=';overflow:hidden'),
 badge=bdg('Hoàn tất', 'green', True))
mk(HT, 'Chi tiết phiếu khi đã hoàn tất', 'phieu', crumb('Nhập hàng', PHIEU, 'PN-061226-01'), T05D, padx='12px')
# --- T06 the Ton da chot theo ngay
T06B = page('Tồn kho', 'Tồn của từng sạp tại lần chốt ca của một ngày đã qua', '',
 kstrip([('Ca ngày 07/12', '3 trên 4 sạp đã chốt', 'Sạp B5 chưa chốt'), ('Lô có tồn chốt', '49 lô', 'của 3 sạp đã chốt'), ('Tổng tồn chốt', '4.615 kg', 'sau khi trừ hao hụt'), ('Hao hụt lúc chốt', '13 kg', '5 lô có hao hụt')]),
 panel(tabsbar([('Tồn hiện tại', '', False), ('Tồn đã chốt theo ngày', '', True)]),
  filt(fsel('Ca ngày', '07/12/2026', 200, 'calendar'), fsel('Sạp', 'Tất cả sạp'), fsearch('Tìm sản phẩm', 'Tên sản phẩm'), fcheck('Chỉ lô có hao hụt')),
  table(['Sạp', 'Sản phẩm', 'Lô', '>Tồn trên sổ', '>Tồn chốt', '>Hao hụt', 'Chốt lúc', 'Người chốt'], [
   [st('A1'), 'Bắp cải', lk('L061226-03-02', LOT), '142 kg', B('138 kg'), neg('4 kg'), '08/12 06:12', 'Nguyễn Văn Hùng'],
   [st('A1'), 'Cà tím', lk('L071226-03-02', LOT), '260 kg', B('260 kg'), mu('0'), '08/12 06:12', 'Nguyễn Văn Hùng'],
   [st('A2'), 'Cà rốt', lk('L071226-02-01', LOT), '150 kg', B('150 kg'), mu('0'), '08/12 06:40', 'Phạm Thị Hoa'],
   [st('A2'), 'Xà lách', lk('L061226-01-03', LOT), '64 kg', B('60 kg'), neg('4 kg'), '08/12 06:40', 'Phạm Thị Hoa'],
   [st('A2'), 'Cà chua', lk('L051226-03-04', LOT), '87 kg', B('85 kg'), neg('2 kg'), '08/12 06:40', 'Phạm Thị Hoa'],
   [st('C3'), 'Su su', lk('L051226-03-01', LOT), '73 kg', B('70 kg'), neg('3 kg'), '08/12 05:58', 'Bùi Thanh Sơn'],
   [st('C3'), 'Cà chua', lk('L061226-04-02', LOT), '225 kg', B('225 kg'), mu('0'), '08/12 05:58', 'Bùi Thanh Sơn'],
   ([st('B5'), mu('Chưa chốt ca ngày 07/12'), '', '', '', '', mu('–'), btn('Chốt thay', 'sec', small=True, href='H11-ChotCaThay.dc.html')], 'background:#FFF9F2'),
  ]), pager('Hiện 1–8 trong 50 dòng', 5)))
mk('TonKho-DaChot.dc.html', 'Tồn kho đã chốt theo ngày', 'tonkho', crumb('Kho', 'Tồn kho'), T06B, padx='12px')
# --- T14 the Da tra, H10 mo tu day
def paid(pn, ngay, s, ncc, dong, tien, tra, gc='', hl=False):
    r = [lk(pn, HT), ngay, st(s), ncc, dong, B(tien), tra, 'Admin', gc, btn('Bỏ đánh dấu', 'dout', small=True, href='H10-BoDanhDauDaTra.dc.html')]
    return (r, 'background:#F1F8F4') if hl else r
T14B = page('Công nợ nhà cung cấp', 'Các khoản đã đánh dấu trả. Muốn sửa giá vốn hoặc điều chỉnh tồn của khoản đã trả thì bỏ đánh dấu trước.', '',
 kstrip([('Đã trả từ 01/12', '112.300.000đ', '18 khoản'), ('Vườn rau Lạc Dương', '46.900.000đ', '7 khoản'), ('HTX Đơn Dương', '38.200.000đ', '6 khoản'), ('Vựa Hai Lúa', '27.200.000đ', '5 khoản')]),
 panel(tabsbar([('Chưa trả', '8', False), ('Đã trả', '18', True), ('Tất cả', '26', False)]),
  filt(fsearch('Tìm phiếu', 'Mã phiếu'), fsel('Nhà cung cấp', 'Tất cả'), fsel('Sạp', 'Tất cả sạp'), fdate('Ngày trả', '01/12 – 08/12/2026')),
  table(['Phiếu', 'Ngày nhận', 'Sạp', 'Nhà cung cấp', '>Số dòng', '>Số tiền', 'Ngày trả', 'Người đánh dấu', 'Ghi chú', ''], [
   paid('PN-061226-01', '06/12/2026', 'A2', 'Vườn rau Lạc Dương', '5', '7.300.000đ', '07/12/2026', '', True),
   paid('PN-051226-01', '05/12/2026', 'A1', 'HTX Đơn Dương', '4', '9.150.000đ', '07/12/2026', 'Chuyển khoản'),
   paid('PN-041226-03', '04/12/2026', 'C3', 'Vựa Hai Lúa', '3', '5.600.000đ', '06/12/2026'),
   paid('PN-031226-02', '03/12/2026', 'B5', 'Vườn rau Lạc Dương', '6', '10.450.000đ', '05/12/2026'),
   paid('PN-031226-01', '03/12/2026', 'A2', 'HTX Đơn Dương', '2', '4.200.000đ', '05/12/2026', 'Trả cùng PN-021226-03'),
   paid('PN-021226-03', '02/12/2026', 'A1', 'HTX Đơn Dương', '5', '8.900.000đ', '05/12/2026'),
  ]), pager('Hiện 1–6 trong 18 khoản', 3)))
mk('CongNoNCC-DaTra.dc.html', 'Công nợ nhà cung cấp, đã trả', 'noncc', crumb('Công nợ', 'Nhà cung cấp'), T14B, padx='12px')
OUT.pop('H10-BoDanhDauDaTra.dc.html')
mk('H10-BoDanhDauDaTra.dc.html', 'Bỏ đánh dấu đã trả', 'noncc', crumb('Công nợ', 'Nhà cung cấp'), T14B, padx='12px', overlay=H10)
# --- T23 the Thong bao chung da gui
T23B = page('Thông báo', 'Các thông báo chung Admin đã gửi cho sạp', btn('Soạn thông báo chung', 'pri', 'send', 'H12-SoanThongBao.dc.html'),
 panel(tabsbar([('Gửi tới Admin', '3', False), ('Thông báo chung đã gửi', '5', True)]),
  table(['Tiêu đề và nội dung', 'Gửi tới', 'Thời gian gửi', 'Đã xem'], [
   [two('Đổi giờ giao hàng từ ngày 10/12', 'Từ 10/12 hàng về sớm hơn một tiếng, khoảng 20 giờ.'), 'Tất cả sạp', '06/12/2026 15:20', '7 trên 8 nhân viên'],
   [two('Nhắc nhập giá báo đúng hạn', 'Giá báo cần nhập trong 2 ngày kể từ ngày nhận hàng.'), 'Sạp B5, Sạp C3', '05/12/2026 08:05', '3 trên 3 nhân viên'],
   [two('Cà chua tuần này về ít', 'Mỗi sạp nhận tối đa 20 thùng một chuyến.'), 'Tất cả sạp', '03/12/2026 17:40', '8 trên 8 nhân viên'],
   [two('Chốt ca trước 7 giờ sáng', 'Sạp chưa chốt trước 9 giờ sẽ được Admin chốt thay, không ghi hao hụt.'), 'Tất cả sạp', '02/12/2026 09:10', '8 trên 8 nhân viên'],
   [two('Bắt đầu dùng hệ thống mới', 'Từ 01/12 mọi phiếu nhập và đơn bán làm trên ứng dụng.'), 'Tất cả sạp', '01/12/2026 06:00', '8 trên 8 nhân viên'],
  ]), css=';overflow:hidden'))
mk('ThongBao-DaGui.dc.html', 'Thông báo chung đã gửi', 'thongbao', crumb('Hệ thống', 'Thông báo'), T23B)
# --- hop thoai xac nhan va doi mat khau
H15 = modal('Ngừng Sạp B5?', kv([('Lô còn hàng', '21 lô'), ('Khách còn nợ', '11 khách, 49,6 triệu'), ('Ca hiện tại', 'Ngày 07/12, chưa chốt'), ('Nhân viên', '2 tài khoản')])
 + note('Sau khi ngừng, nhân viên của sạp không đăng nhập được và không lập được phiếu nhập cho sạp. Tồn và công nợ còn lại do sạp tự xử lý ngoài hệ thống. Số liệu cũ vẫn xem được và sạp mở lại được sau.', 'warn'), btn('Giữ sạp hoạt động', 'sec') + btn('Ngừng sạp', 'danger'), 500)
mk('H15-NgungSap.dc.html', 'Ngừng sạp', 'sap', crumb('Danh mục', 'Sạp'), T19, overlay=H15)
H16 = modal('Khóa tài khoản Võ Minh Đức?', kv([('Sạp', 'Sạp A2'), ('Số điện thoại', '0961 555 794'), ('Đăng nhập gần nhất', 'Hôm qua 21:05, điện thoại')])
 + note('Tài khoản bị đăng xuất khỏi mọi thiết bị và không đăng nhập lại được. Lịch sử thao tác của nhân viên vẫn giữ. Mở khóa lại được bất cứ lúc nào.', 'warn'), foot('Khóa tài khoản', 'danger'), 480)
mk('H16-KhoaNhanVien.dc.html', 'Khóa nhân viên', 'nhanvien', crumb('Danh mục', 'Nhân viên'), T20, overlay=H16)
H17 = modal('Đổi mật khẩu Admin', fld('Mật khẩu hiện tại', tin('Mật khẩu hiện tại', '', '', typ='password'), req=True) + fld('Mật khẩu mới', tin('Mật khẩu mới', '', 'Ít nhất 8 ký tự', typ='password'), req=True) + fld('Nhập lại mật khẩu mới', tin('Nhập lại mật khẩu mới', '', '', typ='password'), req=True)
 + note('Sau khi đổi, các máy khác đang đăng nhập tài khoản Admin phải đăng nhập lại.'), foot('Đổi mật khẩu'), 460)
mk('H17-DoiMatKhauAdmin.dc.html', 'Đổi mật khẩu Admin', 'caidat', crumb('Hệ thống', 'Cài đặt'), T25, overlay=H17)

