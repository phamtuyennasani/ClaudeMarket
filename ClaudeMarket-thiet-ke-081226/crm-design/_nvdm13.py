# ================= T26..T28 Nhan vien dau moi va phan quyen, H19..H21, trang thai khong co quyen
KEY_NV = 'nvdm'
CR_NV = ('Nhân viên đầu mối', 'NV-DauMoi.dc.html')
def qsum(mau, tt, xem, gv):
    return '<span style="display:flex;flex-direction:column;gap:3px;line-height:1.3"><span style="font-weight:500">%s</span><span style="font-size:12px;color:#55635C">%s được thao tác, %s chỉ xem</span>%s</span>' % (mau, tt, xem, ('<span>%s</span>' % bdg('Thấy giá vốn', 'violet')) if gv else '')
def nvd(ini, name, phone, quyen, sap, stt, last, locked=False):
    a = acts(btn('Phân quyền', 'sec', None, 'NV-PhanQuyen.dc.html', True), btn('Đặt lại mật khẩu', 'sec', None, 'H20-DatLaiMatKhauNVDauMoi.dc.html', True),
             btn('Mở khóa', 'dout', small=True) if locked else btn('Khóa', 'dout', None, 'H21-KhoaNVDauMoi.dc.html', True))
    return [av(ini, name, phone), quyen, sap, stt, last, a]
T26 = page('Nhân viên đầu mối', '4 nhân viên dùng CRM cùng chủ đầu mối. Chỉ chủ đầu mối tạo tài khoản và cấp quyền.', btn('Thêm nhân viên', 'pri', 'plus', 'H19-ThemNVDauMoi.dc.html'),
 panel(filt(fsearch('Tìm nhân viên', 'Tên hoặc số điện thoại'), fsel('Phạm vi sạp', 'Tất cả'), fsel('Trạng thái', 'Tất cả')),
  table(['Họ tên', 'Quyền', 'Phạm vi sạp', 'Trạng thái', 'Đăng nhập gần nhất', ''], [
   [av('AD', 'Admin', '0903 555 001'), two('Toàn quyền', 'Mọi chức năng, kể cả giá vốn'), 'Tất cả sạp', NVOK, 'Hôm nay 05:40', mu('Tài khoản chủ, không khóa được')],
   nvd('KA', 'Đỗ Thị Kim Anh', '0918 555 204', qsum('Kế toán', '3 mục', '8 mục', True), 'Tất cả sạp', NVOK, 'Hôm nay 07:55'),
   nvd('TB', 'Trương Văn Bình', '0987 555 316', qsum('Thủ kho', '2 mục', '7 mục', False), 'Sạp A1, Sạp A2', NVOK, 'Hôm nay 05:52'),
   nvd('LY', 'Lâm Thị Yến', '0933 555 470', qsum('Tùy chỉnh', '4 mục', '5 mục', False), 'Sạp B5, Sạp C3', NVOK, 'Hôm qua 20:14'),
   nvd('HP', 'Nguyễn Hữu Phát', '0977 555 128', qsum('Chỉ xem', '0 mục', '9 mục', False), 'Tất cả sạp', NVLOCK, '21/11/2026', True),
  ]),
  '<div style="padding:12px 20px;border-top:1px solid #EDF1EF;font-size:13px;color:#55635C">Nhân viên bán hàng ở sạp dùng ứng dụng và quản lý ở mục %s.</div>' % lk('Danh mục, Nhân viên sạp', 'DM-NhanVien.dc.html'), css=';overflow:hidden'))
mk('NV-DauMoi.dc.html', 'Nhân viên đầu mối', KEY_NV, crumb('Hệ thống', 'Nhân viên đầu mối'), T26)
H19 = modal('Thêm nhân viên đầu mối', frow(fld('Họ tên', tin('Họ tên', 'Phan Thị Diệu'), req=True, basis='220px'), fld('Số điện thoại', tin('Số điện thoại', '0902 555 663'), 'Dùng để đăng nhập CRM', True, '180px'))
 + frow(fld('Mật khẩu ban đầu', tin('Mật khẩu ban đầu', 'Dieu@7731'), 'Ít nhất 8 ký tự', True, '180px'), fld('Mẫu quyền', sel('Mẫu quyền', 'Chỉ xem'), 'Chỉnh từng mục ở bước sau', True, '180px'))
 + note('Tài khoản mới chưa được gán sạp nào. Bước tiếp theo là chọn sạp và chỉnh quyền theo từng chức năng.'), btn(SEC, 'sec') + btn('Thêm và phân quyền', 'pri', None, 'NV-PhanQuyen.dc.html'), 520)
mk('H19-ThemNVDauMoi.dc.html', 'Thêm nhân viên đầu mối', KEY_NV, crumb('Hệ thống', 'Nhân viên đầu mối'), T26, overlay=H19)
H20 = modal('Đặt lại mật khẩu', kv([('Nhân viên đầu mối', 'Trương Văn Bình'), ('Số điện thoại', '0987 555 316')])
 + fld('Mật khẩu mới', tin('Mật khẩu mới', '', 'Ít nhất 8 ký tự', typ='password'), req=True) + fld('Nhập lại mật khẩu mới', tin('Nhập lại mật khẩu mới', '', '', typ='password'), req=True)
 + note('Tài khoản này sẽ bị đăng xuất khỏi CRM trên mọi máy và phải đăng nhập lại.'), foot('Đặt lại mật khẩu'), 460)
mk('H20-DatLaiMatKhauNVDauMoi.dc.html', 'Đặt lại mật khẩu nhân viên đầu mối', KEY_NV, crumb('Hệ thống', 'Nhân viên đầu mối'), T26, overlay=H20)
H21 = modal('Khóa tài khoản Lâm Thị Yến?', kv([('Quyền', 'Tùy chỉnh, 4 mục được thao tác'), ('Phạm vi sạp', 'Sạp B5, Sạp C3'), ('Đăng nhập gần nhất', 'Hôm qua 20:14')])
 + note('Tài khoản bị đăng xuất khỏi CRM và không đăng nhập lại được. Quyền đã cấp và lịch sử thao tác vẫn giữ. Mở khóa lại được bất cứ lúc nào.', 'warn'), foot('Khóa tài khoản', 'danger'), 480)
mk('H21-KhoaNVDauMoi.dc.html', 'Khóa nhân viên đầu mối', KEY_NV, crumb('Hệ thống', 'Nhân viên đầu mối'), T26, overlay=H21)

# --- T27 phan quyen
LV = ['Không', 'Chỉ xem', 'Được thao tác']
CEN = 'text-align:center;width:104px;white-space:nowrap'
NEEDGV = bdg('Cần quyền giá vốn', 'violet')
def qgroup(t):
    return '<tr><td colspan="4" style="background:#F7F9F8;font-size:12px;font-weight:600;color:#55635C;padding-top:8px;padding-bottom:8px">%s</td></tr>' % t
def qrow(slug, name, does, lvl, only_view=False, lock=False):
    def r(i):
        if i == 2 and only_view:
            return '<td style="%s">%s</td>' % (CEN, mu('–'))
        return '<td style="%s"><input type="radio" name="q-%s" aria-label="%s: %s"%s%s></td>' % (CEN, slug, name, LV[i], ' checked="checked"' if i == lvl else '', ' disabled="disabled" style="opacity:.45"' if lock else '')
    return '<tr><td style="white-space:normal;min-width:240px"><span style="display:flex;flex-wrap:wrap;align-items:center;gap:6px 12px">%s%s</span></td>%s%s%s</tr>' % (two(name, does), NEEDGV if lock else '', r(0), r(1), r(2))
QT = ('<div style="overflow-x:auto"><table><thead><tr><th>Chức năng</th><th style="%s">Không</th><th style="%s">Chỉ xem</th><th style="%s">Được thao tác</th></tr></thead><tbody>\n' % (CEN, CEN, CEN)
 + qgroup('Nhập hàng và kho')
 + qrow('phieu', 'Phiếu nhập hàng', 'Tạo, sửa, hủy phiếu; nhận hàng thay; nhập giá báo thay; xác nhận thiếu hàng; hoàn tất', 2)
 + qrow('ton', 'Tồn kho', 'Đổi giá bán mặc định thay sạp', 2)
 + qrow('dc', 'Điều chỉnh tồn', 'Tạo điều chỉnh tồn', 1)
 + qgroup('Hoạt động của sạp')
 + qrow('don', 'Đơn bán và khách trả hàng', 'CRM chỉ xem, không sửa đơn và tiền của sạp', 1, only_view=True)
 + qrow('ca', 'Ca và chốt ca', 'Chốt ca thay sạp, nhập hao hụt', 1)
 + qgroup('Công nợ')
 + qrow('nokhach', 'Khách của sạp', 'Tạo và sửa khách sỉ thay sạp', 0)
 + qrow('noncc', 'Nhà cung cấp', 'Đánh dấu và bỏ đánh dấu đã trả', 0, lock=True)
 + qgroup('Báo cáo')
 + qrow('bcsap', 'Doanh thu sạp, lợi nhuận theo lô, hao hụt', 'Báo cáo chỉ có mức xem', 1, only_view=True)
 + qrow('bcdm', 'Lợi nhuận đầu mối', 'Báo cáo chỉ có mức xem', 0, only_view=True, lock=True)
 + qgroup('Danh mục')
 + qrow('sap', 'Sạp', 'Thêm, sửa, ngừng sạp', 0)
 + qrow('nvsap', 'Nhân viên sạp', 'Thêm, sửa, khóa, đặt lại mật khẩu', 0)
 + qrow('sp', 'Sản phẩm', 'Thêm, sửa, ngừng sản phẩm và quy cách', 1)
 + qrow('ncc', 'Nhà cung cấp', 'Thêm, sửa, ngừng nhà cung cấp', 1)
 + qgroup('Hệ thống')
 + qrow('tb', 'Thông báo', 'Soạn thông báo chung gửi các sạp trong phạm vi', 1)
 + qrow('nk', 'Nhật ký', 'Nhật ký chỉ có mức xem', 0, only_view=True)
 + '</tbody></table></div>\n')
SW = '<button role="switch" aria-checked="%s" aria-label="%s" style="position:relative;flex:none;width:44px;height:26px;border:0;border-radius:13px;background:%s"><span style="position:absolute;top:3px;left:%dpx;width:20px;height:20px;border-radius:10px;background:#fff;box-shadow:0 1px 2px rgba(16,41,31,.3)"></span></button>'
def sapck(code, on):
    return '<label style="display:flex;align-items:center;gap:10px;height:38px;font-size:13.5px">%s%s</label>' % (chk('Sạp ' + code, on), st(code))
PB = 'padding:0 20px 18px;display:flex;flex-direction:column;gap:12px'
T27 = page('Phân quyền: Trương Văn Bình', 'Nhân viên đầu mối, đăng nhập bằng số 0987 555 316. Quyền mới áp dụng ngay sau khi lưu.', btn('Hủy', 'sec', None, 'NV-DauMoi.dc.html') + btn('Lưu quyền', 'pri', 'check'),
 '<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">'
 '<div style="flex:1 1 320px;min-width:0;display:flex;flex-direction:column;gap:16px">'
 + panel(phead('Tài khoản'), '<div style="%s">' % PB + fld('Họ tên', tin('Họ tên', 'Trương Văn Bình'), req=True) + fld('Số điện thoại đăng nhập', tin('Số điện thoại', '0987 555 316'), req=True)
    + kv([('Trạng thái', 'Hoạt động'), ('Đăng nhập gần nhất', 'Hôm nay 05:52')]) + '</div>')
 + panel(phead('Phạm vi sạp', sub='chỉ thấy số liệu của sạp được chọn'), '<div style="%s;gap:4px">' % PB + rad('pv', 'Tất cả sạp, kể cả sạp tạo sau này') + rad('pv', 'Chỉ các sạp được chọn', True)
    + '<div style="display:flex;flex-direction:column;padding:4px 0 0 26px">' + sapck('A1', True) + sapck('A2', True) + sapck('B5', False) + sapck('C3', False) + '</div>'
    + '<div style="font-size:12.5px;color:#55635C;line-height:1.5;margin-top:6px">Phiếu nhập, tồn kho, đơn bán, ca, công nợ và báo cáo chỉ gồm 2 sạp này. Sản phẩm và nhà cung cấp là danh mục chung.</div></div>')
 + panel(phead('Giá vốn và lợi nhuận đầu mối'), '<div style="%s">' % PB + '<div style="display:flex;align-items:center;gap:12px"><span style="flex:1;font-size:13.5px;font-weight:500">Được xem và nhập giá vốn</span>' + SW % ('false', 'Được xem và nhập giá vốn', '#B8C5BE', 3) + '</div>'
    + '<div style="font-size:12.5px;color:#55635C;line-height:1.5">Đang tắt: không thấy cột giá vốn và lợi nhuận đầu mối ở mọi trang, không nhập được giá vốn, và không cấp được hai mục Công nợ nhà cung cấp, Lợi nhuận đầu mối.</div></div>')
 + '</div><div style="flex:2.2 1 600px;min-width:0">'
 + panel(phead('Quyền theo chức năng', '<div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px"><span style="font-size:13px;color:#55635C">Mẫu quyền</span>' + segc(['Thủ kho', 'Kế toán', 'Chỉ xem', 'Tùy chỉnh'], 0) + '</div>'), QT,
    '<div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px 16px;padding:12px 20px;border-top:1px solid #EDF1EF;font-size:13px"><span><span style="font-weight:600">2 mục được thao tác, 7 mục chỉ xem, 6 mục không.</span></span><span style="color:#55635C">Tổng quan luôn hiện, chỉ gồm các khối thuộc mục được xem. Nhân viên đầu mối và Cài đặt chỉ chủ đầu mối dùng.</span></div>', css=';overflow:hidden')
 + '</div></div>')
mk('NV-PhanQuyen.dc.html', 'Phân quyền nhân viên đầu mối', KEY_NV, crumb('Hệ thống', CR_NV, 'Trương Văn Bình'), T27, 1480)

# --- T28 goc nhin cua nhan vien bi gioi han, va trang thai khong co quyen
ALLOW = set(['Main.dc.html', 'PhieuNhap-DanhSach.dc.html', 'TonKho.dc.html', 'DieuChinhTon.dc.html', 'DonBan.dc.html', 'TraHang.dc.html', 'Ca.dc.html', 'BC-DoanhThuSap.dc.html', 'BC-LoiNhuanLo.dc.html', 'BC-HaoHut.dc.html', 'DM-SanPham.dc.html', 'DM-NhaCungCap.dc.html', 'ThongBao.dc.html'])
LIMIT = dict(allow=sorted(ALLOW), ini='TB', name='Trương Văn Bình', role='Thủ kho, 2 sạp')
def mk_limited(fn, title, active, crumbs, main, **kw):
    full = NAV[:]
    NAV[:] = [g for g in [(lab, [it for it in items if it[2] in ALLOW]) for lab, items in full] if g[1]]
    mk(fn, title, active, crumbs, main, **kw)
    NAV[:] = full
    o, h, t = OUT[fn]
    for a, b in (('>AD</span>', '>%s</span>' % LIMIT['ini']), ('>Admin</span>', '>%s</span>' % LIMIT['name']), ('>Chủ đầu mối</span>', '>%s</span>' % LIMIT['role'])):
        assert o.count(a) == 1, (fn, a, o.count(a))
        o = o.replace(a, b)
    OUT[fn] = (o, h, t)
    SRC[fn]['limit'] = LIMIT
def pnr(code, sap, ngay, dong, stt, tone, gb, href='PhieuNhap-ChiTiet.dc.html'):
    return [lk(code, href), st(sap), ngay, dong, bdg(stt, tone, True), gb, btn('Xem', 'sec', None, href, True)]
T28 = page('Phiếu nhập hàng', 'Chỉ gồm phiếu của các sạp bạn được gán.', btn('Tạo phiếu', 'pri', 'plus', 'PhieuNhap-Tao.dc.html'),
 panel(tabsbar([('Tất cả', '11', True), ('Chờ sạp nhận hàng', '2', False), ('Nhận thiếu hàng', '1', False), ('Đã nhận hàng', '3', False), ('Hoàn tất', '5', False)]),
  filt(fsearch('Tìm phiếu', 'Mã phiếu'), fsel('Sạp', 'Sạp A1, Sạp A2'), fdate('Khoảng ngày', '02/12 – 08/12/2026')),
  table(['Mã phiếu', 'Sạp', 'Ngày tạo', '>Dòng hàng', 'Trạng thái', 'Giá báo của sạp', ''], [
   pnr('PN-081226-03', 'A1', '08/12/2026 13:05', '6', 'Chờ sạp nhận hàng', 'blue', mu('Chưa nhận hàng'), 'PhieuNhap-ChiTiet-ChoNhan.dc.html'),
   pnr('PN-081226-01', 'A2', '08/12/2026 12:40', '5', 'Chờ sạp nhận hàng', 'blue', mu('Chưa nhận hàng'), 'PhieuNhap-ChiTiet-ChoNhan.dc.html'),
   pnr('PN-071226-04', 'A2', '07/12/2026 13:20', '5', 'Nhận thiếu hàng', 'amber', mu('Chờ xác nhận thiếu'), 'PhieuNhap-ChiTiet-NhanThieu.dc.html'),
   pnr('PN-071226-03', 'A1', '07/12/2026 13:02', '6', 'Đã nhận hàng', 'teal', '4 trên 6 dòng'),
   pnr('PN-061226-04', 'A1', '06/12/2026 12:55', '5', 'Đã nhận hàng', 'teal', 'Đủ 5 dòng'),
   pnr('PN-051226-01', 'A1', '05/12/2026 13:10', '4', 'Hoàn tất', 'green', 'Đủ 4 dòng', 'PhieuNhap-ChiTiet-HoanTat.dc.html'),
  ]), pager('Hiện 1–6 trong 11 phiếu', 2), css=';overflow:hidden'))
mk_limited('NV-GocNhin.dc.html', 'Phiếu nhập hàng khi nhân viên bị giới hạn quyền', 'phieu', crumb('Nhập hàng', 'Phiếu nhập hàng'), T28, h=960)
S7 = page('Công nợ nhà cung cấp', 'Mục này chưa được cấp cho tài khoản của bạn', '',
 panel(empty('lock', 'Bạn không có quyền xem mục này', 'Công nợ nhà cung cấp cần quyền xem giá vốn và lợi nhuận đầu mối. Nếu cần dùng, báo chủ đầu mối cấp thêm quyền.', btn('Về Tổng quan', 'sec', None, 'Main.dc.html'))))
mk_limited('TT-KhongCoQuyen.dc.html', 'Trạng thái: không có quyền xem', '', crumb('Công nợ', 'Nhà cung cấp'), S7, h=960)
