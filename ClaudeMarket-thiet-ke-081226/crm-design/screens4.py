import io
exec(io.open('build3.py', encoding='utf-8').read())
exec(io.open('lib4.py', encoding='utf-8').read())

def rp(s, old, new):
    assert s.count(old) == 1, (old[:60], s.count(old))
    return s.replace(old, new)
DASH = rp(DASH, '<a href="#" style="font-size:13px;font-weight:500">Mở báo cáo doanh thu sạp', '<a href="BC-DoanhThuSap.dc.html" style="font-size:13px;font-weight:500">Mở báo cáo doanh thu sạp')
DASH = rp(DASH, '<a href="#" style="margin-top:auto;padding:12px 20px', '<a href="ThongBao.dc.html" style="margin-top:auto;padding:12px 20px')
DASH = rp(DASH, '<a href="#" style="font-weight:600;white-space:nowrap">38,5 triệu', '<a href="CongNoNCC.dc.html" style="font-weight:600;white-space:nowrap">38,5 triệu')
DASH = rp(DASH, '<a href="#" style="display:flex;align-items:center;gap:12px;padding:11px 20px', '<a href="Ca.dc.html" style="display:flex;align-items:center;gap:12px;padding:11px 20px')
PHIEU = ('Phiếu nhập hàng', 'PhieuNhap-DanhSach.dc.html')
DASH, _n = re.subn(r'<a href="PhieuNhap-ChiTiet\.dc\.html"( style="[^"]*">(?:(?!</a>).)*?Nhận thiếu, chờ xác nhận)', r'<a href="PhieuNhap-ChiTiet-NhanThieu.dc.html"\1', DASH, flags=re.S)
assert _n == 1
lst = rp(lst, '<div style="position:absolute;top:66px;left:0;width:280px;z-index:5;', '<div data-pop="1" style="position:absolute;top:66px;left:0;width:280px;z-index:5;')
lst = rp(lst, '<a href="PhieuNhap-ChiTiet.dc.html" style="font-weight:500">PN-081226-02</a>', '<a href="PhieuNhap-ChiTiet-ChoNhan.dc.html" style="font-weight:500">PN-081226-02</a>')
lst = rp(lst, '<a href="PhieuNhap-ChiTiet.dc.html" style="font-weight:500">PN-061226-01</a>', '<a href="PhieuNhap-ChiTiet-HoanTat.dc.html" style="font-weight:500">PN-061226-01</a>')
det, _n = re.subn(r'<td class="r">([\d.]+)đ</td>(<td class="r"><label style="display:inline-flex;align-items:center;gap:4px"><input type="text" aria-label="Giá vốn ([^"]+)")', r'<td class="r"><label style="display:inline-flex;align-items:center;gap:4px"><input type="text" aria-label="Giá báo \3" value="\1" style="width:96px;height:32px;box-sizing:border-box;text-align:right;border:1px solid #CBD6D0;border-radius:8px;padding:0 8px">đ</label></td>\2', det)
assert _n == 6, _n
det, _n = re.subn(r'<td class="r">([\d.]+)đ</td>(<td class="r">[\d.]+đ</td><td class="r"><label style="display:inline-flex;align-items:center;gap:4px"><input type="text" aria-label="Giá báo ([^"]+)")', r'<td class="r"><label style="display:inline-flex;align-items:center;gap:4px"><input type="text" aria-label="Giá bán mặc định \3" value="\1" style="width:96px;height:32px;box-sizing:border-box;text-align:right;border:1px solid #CBD6D0;border-radius:8px;padding:0 8px">đ</label></td>\2', det)
assert _n == 6, _n
det = rp(det, '<div style="font-size:13px;color:#55635C">Hạn 09/12/2026</div>', '<div style="font-size:13px;color:#55635C">Sạp đã nhập. Admin sửa được, sạp sẽ nhận thông báo</div>')
lst = rp(lst, '<a href="PhieuNhap-ChiTiet.dc.html" style="font-weight:500">PN-071226-04</a>', '<a href="PhieuNhap-ChiTiet-NhanThieu.dc.html" style="font-weight:500">PN-071226-04</a>')
mk('Main.dc.html', 'Tổng quan', 'home', crumb('Tổng quan'), DASH, 1520, logic, '12px', '10px')
MH = OUT['Main.dc.html'][1]
mk('Main-TimKiem.dc.html', 'Tổng quan, mở ô tìm kiếm', 'home', crumb('Tổng quan'), DASH, MH, logic, '12px', '10px', pop='search')
mk('Main-ThongBao.dc.html', 'Tổng quan, mở bảng thông báo', 'home', crumb('Tổng quan'), DASH, MH, logic, '12px', '10px', pop='noti')
mk('Main-TaoMoi.dc.html', 'Tổng quan, mở menu Tạo mới', 'home', crumb('Tổng quan'), DASH, MH, logic, '12px', '10px', pop='create')
mk('PhieuNhap-DanhSach.dc.html', 'Danh sách phiếu nhập hàng', 'phieu', crumb('Nhập hàng', 'Phiếu nhập hàng'), lst, 1160, toggle % 'true', '14px', '13px')
mk('PhieuNhap-Tao.dc.html', 'Tạo phiếu nhập hàng', 'phieu', crumb('Nhập hàng', PHIEU, 'Tạo phiếu'), CREATE, 1160, toggle % 'false', '12px', '10px')
mk('PhieuNhap-ChiTiet.dc.html', 'Chi tiết phiếu nhập hàng', 'phieu', crumb('Nhập hàng', PHIEU, 'PN-071226-03'), det, 1220, EMPTY, '10px', '10px')
SEC = 'Hủy'
def foot(ok, kind='pri'):
    return btn(SEC, 'sec') + btn(ok, kind)

# ================= T01 Dang nhap
ICON.update({
 'phone': '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2Z"/>',
 'eye': '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
 'tablet': '<rect width="16" height="20" x="4" y="2" rx="2"/><path d="M12 18h.01"/>',
})
def spath(vals, w, h, top=10, bot=44):
    mn, mx = min(vals), max(vals)
    sp = (mx - mn) or 1
    P = [(i / (len(vals) - 1.0) * w, top + (1 - (v - mn) / sp) * (h - top - bot)) for i, v in enumerate(vals)]
    d = 'M%.1f %.1f' % P[0]
    for i in range(len(P) - 1):
        p0 = P[i - 1] if i > 0 else P[i]
        p1, p2 = P[i], P[i + 1]
        p3 = P[i + 2] if i + 2 < len(P) else p2
        d += ' C%.1f %.1f %.1f %.1f %.1f %.1f' % (p1[0] + (p2[0] - p0[0]) / 6, p1[1] + (p2[1] - p0[1]) / 6, p2[0] - (p3[0] - p1[0]) / 6, p2[1] - (p3[1] - p1[1]) / 6, p2[0], p2[1])
    return d
r14 = [sum(rev(s, d) for s in range(4)) for d in range(46, 60)]
h7 = [sum(hubp(s, d) for s in range(4)) for d in DAYS7]
LINE = spath(r14, 460, 150)
SPK = spath(h7, 80, 30, 3, 3)
def lfield(fid, label, icon, inner, focus=False):
    bd = 'border:1px solid #0D8558;box-shadow:0 0 0 3px #D5EFE2' if focus else 'border:1px solid #CBD6D0'
    return '<div style="display:flex;flex-direction:column;gap:6px"><label for="%s" style="font-size:13.5px;font-weight:500;color:#3A4741">%s</label><div data-field="1" style="display:flex;align-items:center;gap:10px;height:46px;box-sizing:border-box;border-radius:10px;padding:0 6px 0 12px;background:#fff;color:#6B7872;%s">%s%s</div></div>' % (fid, label, bd, ic(icon, 18), inner)
LIN = 'flex:1;min-width:0;height:40px;border:0;outline:none;background:transparent;font-size:15px;color:#14201A'
CARD = 'position:absolute;box-sizing:border-box;border-radius:16px;background:#fff;color:#14201A;box-shadow:0 20px 50px rgba(4,36,24,.30)'
def pv(icon, tint, ink, text, n):
    return '<div style="display:flex;align-items:center;gap:10px;padding:7px 0;border-top:1px solid #EDF1EF"><span style="width:28px;height:28px;border-radius:8px;background:%s;color:%s;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="flex:1;font-size:13px">%s</span><span style="font-size:14px;font-weight:600">%s</span></div>' % (tint, ink, ic(icon, 14), text, n)
ICON['shield'] = '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>'
AUTH_IMG = '/_blob/eab138b0699dc2623e10fdbf66ac52bc'
LOGIN = ('<div class="enter" style="min-height:100vh;box-sizing:border-box;padding:14px;display:flex;flex-wrap:wrap;gap:14px;background:#fff">'
 '<div style="flex:1 1 440px;min-width:0;min-height:520px;box-sizing:border-box;position:relative;overflow:hidden;border-radius:22px;background:#0B3B29;color:#fff;display:flex;flex-direction:column;justify-content:space-between;gap:32px;padding:38px clamp(22px,5vw,44px) 34px">'
 '<img data-auth="1" src="' + AUTH_IMG + '" alt="Lối đi giữa các sạp rau củ trong chợ" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover">'
 '<span aria-hidden="true" style="position:absolute;inset:0;background:linear-gradient(180deg,rgba(6,26,18,.64) 0%,rgba(6,26,18,.14) 26%,rgba(6,26,18,.2) 50%,rgba(6,26,18,.88) 100%)"></span>'
 '<div style="position:relative;display:flex;align-items:center;gap:12px"><span style="width:44px;height:44px;border-radius:13px;background:#fff;color:#0B6B47;display:flex;align-items:center;justify-content:center">@@i:leaf:22@@</span><span style="line-height:1.25"><span style="display:block;font-size:17px;font-weight:600">Đầu mối rau củ</span><span style="display:block;font-size:13px;color:#E3F4EB">Hệ thống quản trị</span></span></div>'
 '<div data-in="2" style="position:relative;max-width:520px"><div style="font-size:clamp(26px,3.2vw,36px);font-weight:600;letter-spacing:-.02em;line-height:1.2">Nắm tình hình đầu mối và các sạp ngay khi mở máy</div><div style="font-size:15.5px;line-height:1.6;margin-top:14px;color:#E9F5EF">Phiếu nhập hàng, tồn kho theo lô, công nợ và lợi nhuận, cập nhật theo từng ca bán của sạp.</div>'
 '<div style="display:flex;align-items:center;gap:10px;margin-top:26px;padding-top:18px;border-top:1px solid rgba(255,255,255,.3);font-size:13.5px;color:#E9F5EF">@@i:shield:20@@<span>Mỗi thao tác được ghi theo tài khoản đã đăng nhập.</span></div></div>'
 '</div>'
 '<div style="flex:1.15 1 460px;min-width:0;box-sizing:border-box;display:flex;flex-direction:column;gap:28px;padding:26px clamp(14px,4vw,40px) 22px">'
 '<div data-in="1" style="width:100%;max-width:400px;margin:auto;display:flex;flex-direction:column;gap:20px">'
 '<div><h1 style="margin:0;font-size:32px;font-weight:600;letter-spacing:-.02em;line-height:1.2">Đăng nhập</h1><div style="font-size:15px;color:#55635C;margin-top:6px">Trang quản trị dành cho chủ đầu mối</div></div>'
 + lfield('sdt', 'Số điện thoại', 'phone', '<input id="sdt" type="tel" value="0903 555 001" style="%s">' % LIN, True)
 + lfield('mk', 'Mật khẩu', 'lock', '<input id="mk" type="password" value="matkhau2026" style="%s"><button aria-label="Hiện mật khẩu" style="width:36px;height:36px;border:0;border-radius:8px;background:transparent;color:#55635C;display:flex;align-items:center;justify-content:center;flex:none">%s</button>' % (LIN, ic('eye', 18)))
 + '<label style="display:flex;align-items:center;gap:8px;font-size:14px;color:#3A4741"><input type="checkbox" checked="checked">Ghi nhớ đăng nhập trên máy này</label>'
 '<button style="height:50px;border:0;border-radius:10px;background:#0D8558;color:#fff;font-size:15.5px;font-weight:600;box-shadow:0 8px 20px rgba(13,133,88,.28)">Đăng nhập</button>'
 '<div style="display:flex;gap:10px;padding:12px 14px;border-radius:10px;background:#F1F8F4;color:#2F4A3D;font-size:13px;line-height:1.45"><span style="display:flex;padding-top:1px;color:#0D8558">@@i:tablet:18@@</span><span>Nhân viên sạp đăng nhập trên ứng dụng iPad hoặc điện thoại, không dùng trang này.</span></div>'
 '</div>'
 '<div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;font-size:12.5px;color:#55635C"><span>Quên mật khẩu thì liên hệ đơn vị cài đặt hệ thống.</span><span>Phiên bản 1.0</span></div>'
 '</div></div>')
mk('DangNhap.dc.html', 'Đăng nhập', '', '', LOGIN, 900, bare=True)

# ================= T06 Ton kho, N01
LOT = 'N01-ChiTietLo.dc.html'
def prow(name, n, code, oldest, kg, flag=''):
    return ['<span style="display:flex;align-items:center;gap:8px"><span style="color:#55635C;display:flex">%s</span><span style="font-weight:600">%s</span><span style="font-size:12px;color:#55635C">%s lô</span>%s</span>' % (ic('right', 14), name, n, flag), st(code), '', mu('Cũ nhất ' + oldest), '', '<span style="font-weight:600">%s kg</span>' % kg, '', '', '', '']
def lrow(code, ncc, date, con, kg, gv, gb, gmd, old=False):
    return (['<span style="display:block;padding-left:22px">%s</span>' % lk(code, LOT), '', ncc, date + ((' ' + bdg('Quá 2 ngày', 'red')) if old else ''), con, kg + ' kg', gv, gb, gmd, btn('Điều chỉnh', 'sec', small=True, href='H05-TaoDieuChinhTon.dc.html')], 'background:#F7F9F8')
p0 = prow('Cà tím', 2, 'A1', '05/12', '260')
p0[0] = p0[0].replace(ICON['right'], ICON['down'])
T06 = page('Tồn kho', 'Số trên sổ của các sạp, cập nhật lúc 13:39', btn('Điều chỉnh tồn', 'sec', 'sliders', 'H05-TaoDieuChinhTon.dc.html'),
 kstrip([('Lô còn hàng', '70 lô', 'ở 4 sạp'), ('Lô tồn quá 2 ngày', '7 lô', 'nhiều nhất ở Sạp B5, 4 lô'), ('Tổng tồn quy đổi', '6.480 kg', '14 sản phẩm còn hàng'), ('Giá trị theo giá vốn', '96,4 triệu', '2 lô chưa có giá vốn')]),
 panel(tabsbar([('Tồn hiện tại', '', True), ('Tồn đã chốt theo ngày', '', False)]),
  filt(fsearch('Tìm sản phẩm', 'Tên sản phẩm'), fsel('Sạp', 'Tất cả sạp'), fsel('Nhà cung cấp', 'Tất cả'), fcheck('Chỉ lô tồn quá 2 ngày')),
  table(['Sản phẩm và lô', 'Sạp', 'Nhà cung cấp', 'Ngày nhận', '>Còn lại', '>Quy đổi', '>Giá vốn', '>Giá báo', '>Giá bán mặc định', ''], [
   p0,
   lrow('L071226-03-02', 'Vườn rau Lạc Dương', '07/12/2026', '9 thùng 20 kg', '180', '270.000đ', '300.000đ', '340.000đ'),
   lrow('L051226-01-03', 'HTX Đơn Dương', '05/12/2026', '4 thùng 20 kg', '80', '265.000đ', '295.000đ', '330.000đ', True),
   prow('Su su', 1, 'A1', '07/12', '120'),
   prow('Bắp cải', 2, 'A1', '06/12', '310'),
   prow('Cà rốt', 1, 'A2', '07/12', '150'),
   prow('Xà lách', 3, 'B5', '04/12', '195', ' ' + bdg('2 lô quá 2 ngày', 'red')),
   prow('Bắp cải', 2, 'B5', '05/12', '180', ' ' + bdg('1 lô quá 2 ngày', 'red')),
   prow('Cà chua', 2, 'C3', '06/12', '225'),
  ]), pager('Hiện 1–7 trong 31 dòng sản phẩm', 5)))
mk('TonKho.dc.html', 'Tồn kho', 'tonkho', crumb('Kho', 'Tồn kho'), T06, padx='12px', pady='10px')
N01 = drawer('Lô L071226-03-02', 'Cà tím, Thùng 20 kg, Sạp A1, nhận 07/12/2026 từ Vườn rau Lạc Dương',
 kstrip([('Thực nhận', '30 thùng', '600 kg'), ('Đã bán', '21 thùng', 'trả về 1 thùng'), ('Còn lại', '9 thùng', '180 kg')])
 + kv([('Giá vốn', '270.000đ một thùng'), ('Giá báo', '300.000đ một thùng'), ('Giá bán mặc định', '340.000đ một thùng, ' + lk('đổi giá thay sạp', 'PhieuNhap-ChiTiet.dc.html')), ('Giá bán bình quân thực tế', '331.000đ một thùng'), ('Phiếu nhập', lk('PN-071226-03', 'PhieuNhap-ChiTiet.dc.html'))])
 + h3('Lịch sử biến động')
 + table(['Thời gian', 'Loại', '>Số lượng', '>Tồn sau', 'Chứng từ'], [
   ['08/12 10:05', bdg('Điều chỉnh', 'violet'), neg('−1'), '9', 'Sạp báo đếm nhầm lúc nhận'],
   ['08/12 09:40', bdg('Bán', 'blue'), neg('−3'), '10', lk('DB-A1-081226-003')],
   ['08/12 06:12', bdg('Chốt ca', 'gray'), '0', '13', 'Ca 07/12, không hao hụt'],
   ['07/12 23:10', bdg('Khách trả', 'teal'), pos('+1'), '13', lk('DB-A1-071226-012')],
   ['07/12 22:40', bdg('Bán', 'blue'), neg('−18'), '12', '6 đơn trong ca 07/12'],
   ['07/12 21:40', bdg('Nhận hàng', 'green'), pos('+30'), '30', lk('PN-071226-03')],
  ]), btn('Mở phiếu nhập', 'sec', href='PhieuNhap-ChiTiet.dc.html') + btn('Điều chỉnh tồn', 'pri', 'sliders', 'H05-TaoDieuChinhTon.dc.html'), 620)
mk('N01-ChiTietLo.dc.html', 'Chi tiết lô', 'tonkho', crumb('Kho', 'Tồn kho'), T06, padx='12px', pady='10px', overlay=N01)

# ================= T07, H05
T07 = page('Điều chỉnh tồn', 'Chỉ Admin điều chỉnh. Mỗi lần đều ghi lại và ảnh hưởng tới lợi nhuận đầu mối.', btn('Tạo điều chỉnh', 'pri', 'plus', 'H05-TaoDieuChinhTon.dc.html'),
 panel(filt(fsearch('Tìm lô', 'Mã lô hoặc sản phẩm'), fsel('Sạp', 'Tất cả sạp'), fdate()),
  table(['Thời gian', 'Sạp', 'Lô', 'Sản phẩm', '>Trước', '>Chênh', '>Sau', 'Ghi chú', 'Người làm'], [
   ['08/12/2026 10:05', st('A1'), lk('L071226-03-02', LOT), two('Cà tím', 'Thùng 20 kg'), '10', neg('−1'), '9', 'Sạp báo đếm nhầm lúc nhận, thiếu 1 thùng', 'Admin'],
   ['07/12/2026 22:10', st('C3'), lk('L071226-04-01', LOT), two('Bắp cải', 'Ký'), '250', neg('−12'), '238', 'Nhà cung cấp giao thiếu, đã trừ tiền', 'Admin'],
   ['06/12/2026 09:30', st('B5'), lk('L061226-02-04', LOT), two('Xà lách', 'Thùng 15 kg'), '18', pos('+2'), '20', 'Nhận bù 2 thùng đi cùng xe', 'Admin'],
   ['05/12/2026 08:45', st('A2'), lk('L051226-03-01', LOT), two('Su su', 'Bịch 10 kg'), '40', neg('−3'), '37', 'Đếm lại sau khi nhận, thiếu 3 bịch', 'Admin'],
   ['04/12/2026 21:15', st('A1'), lk('L041226-02-02', LOT), two('Cà rốt', 'Bịch 10 kg'), '35', pos('+1'), '36', 'Sạp nhập thiếu 1 bịch khi nhận hàng', 'Admin'],
   ['03/12/2026 07:50', st('C3'), lk('L031226-01-05', LOT), two('Cà chua', 'Thùng 25 kg'), '22', neg('−2'), '20', 'Xe giao nhầm sang sạp khác', 'Admin'],
  ]), pager('Hiện 1–6 trong 14 lần điều chỉnh', 3)))
mk('DieuChinhTon.dc.html', 'Điều chỉnh tồn', 'dieuchinh', crumb('Kho', 'Điều chỉnh tồn'), T07)
H05 = modal('Tạo điều chỉnh tồn', frow(fld('Sạp', sel('Sạp', 'Sạp A1'), req=True, basis='160px'), fld('Lô', sel('Lô', 'L071226-03-01, Su su, Bịch 10 kg'), 'Gõ mã lô hoặc tên sản phẩm để tìm', True, '260px'))
 + kv([('Tồn trên sổ', '12 bịch'), ('Thuộc phiếu', 'PN-071226-03, chưa hoàn tất')])
 + frow(fld('Hướng điều chỉnh', '<div role="radiogroup" aria-label="Hướng điều chỉnh" style="display:flex;gap:16px">' + rad('huong', 'Giảm', True) + rad('huong', 'Tăng') + '</div>', basis='170px'), fld('Số lượng chênh', tin('Số lượng chênh', '2', right=True), req=True, basis='120px'), fld('Tồn sau điều chỉnh', '<div style="height:34px;display:flex;align-items:center;font-size:16px;font-weight:600;color:#14201A">10 bịch</div>', basis='120px'))
 + fld('Ghi chú', tarea('Ghi chú', 'Đếm lại lúc nhận thấy thiếu 2 bịch so với phiếu'), req=True)
 + note('Điều chỉnh làm thay đổi số lượng tính lợi nhuận đầu mối. Không điều chỉnh được lô của phiếu đã hoàn tất hoặc khoản đã trả nhà cung cấp.', 'warn'),
 foot('Lưu điều chỉnh'), 560)
mk('H05-TaoDieuChinhTon.dc.html', 'Tạo điều chỉnh tồn', 'dieuchinh', crumb('Kho', 'Điều chỉnh tồn'), T07, overlay=H05)

# ================= T08, N02, T09
DON = 'N02-ChiTietDon.dc.html'
PAY = {'du': bdg('Trả đủ', 'green'), 'phan': bdg('Trả một phần', 'amber'), 'no': bdg('Ghi nợ', 'orange')}
def drow(code, when, s, kh, n, tong, tra, no, pay, extra='', hl=False):
    r = [lk(code, DON), when, st(s), kh, n, '<span style="font-weight:600">%s</span>' % tong, tra, no, PAY[pay] + extra]
    return (r, 'background:#F1F8F4') if hl else r
T08 = page('Đơn bán', 'Admin chỉ xem. Đơn không hủy; sai sót xử lý bằng sửa trong ca hoặc trả hàng.', '',
 kstrip([('Số đơn, 02/12 – 08/12', '1.216 đơn', '61 đơn trong hôm nay'), ('Doanh thu', '718,1 triệu', 'gồm cả phần ghi nợ'), ('Khách đã trả lúc mua', '641,9 triệu', 'chưa tính các lần thu nợ'), ('Ghi nợ mới', '76,2 triệu', '118 đơn có ghi nợ')]),
 panel(tabsbar([('Tất cả', '1.216', True), ('Trả đủ', '1.098', False), ('Trả một phần', '47', False), ('Ghi nợ', '71', False), ('Có trả hàng', '9', False)]),
  filt(fsearch('Tìm đơn', 'Mã đơn'), fsel('Sạp', 'Tất cả sạp'), fsel('Khách', 'Tất cả khách'), fdate('Khoảng ngày', '02/12 – 08/12/2026')),
  table(['Mã đơn', 'Thời gian', 'Sạp', 'Khách', '>Số dòng', '>Tổng tiền', '>Khách đưa', '>Ghi nợ', 'Thanh toán'], [
   drow('DB-A1-081226-014', '08/12 12:48', 'A1', mu('Khách lẻ'), '2', '430.000đ', '430.000đ', mu('–'), 'du'),
   drow('DB-C3-081226-009', '08/12 11:20', 'C3', 'Bếp ăn Thiện Tâm', '4', '3.250.000đ', '1.000.000đ', '2.250.000đ', 'phan'),
   drow('DB-A2-081226-011', '08/12 10:02', 'A2', 'Chị Lan', '3', '1.840.000đ', mu('–'), '1.840.000đ', 'no'),
   drow('DB-B5-081226-006', '08/12 09:15', 'B5', mu('Khách lẻ'), '1', '190.000đ', '190.000đ', mu('–'), 'du'),
   drow('DB-A1-071226-018', '07/12 20:35', 'A1', 'Quán cơm Út Mười', '3', '6.100.000đ', '1.500.000đ', '4.600.000đ', 'phan', hl=True),
   drow('DB-A1-071226-012', '07/12 16:10', 'A1', mu('Khách lẻ'), '2', '680.000đ', '680.000đ', mu('–'), 'du', ' ' + bdg('Có trả hàng', 'teal')),
   drow('DB-B5-071226-021', '07/12 15:42', 'B5', 'Anh Tâm', '5', '4.150.000đ', two('5.000.000đ', 'trừ nợ cũ 850.000đ', False), mu('–'), 'du'),
   drow('DB-C3-071226-015', '07/12 14:05', 'C3', mu('Khách lẻ'), '1', '285.000đ', '285.000đ', mu('–'), 'du'),
  ]), pager('Hiện 1–8 trong 1.216 đơn', 5)))
mk('DonBan.dc.html', 'Đơn bán', 'donban', crumb('Hoạt động của sạp', 'Đơn bán'), T08, padx='12px')
N02 = drawer('Đơn DB-A1-071226-018', 'Sạp A1, 07/12/2026 20:35, ca ngày 07/12',
 '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px">' + av('ÚM', 'Quán cơm Út Mười', 'Khách sỉ của Sạp A1, 0908 555 214') + PAY['phan'] + '</div>'
 + table(['Sản phẩm và lô', '>Số lượng', '>Giá bán', '>Thành tiền'], [
   [two('Cà tím, Thùng 20 kg', 'Lô L071226-03-02'), '10', '340.000đ', '3.400.000đ'],
   [two('Su su, Bịch 10 kg', 'Lô L071226-03-01'), '20', '95.000đ', '1.900.000đ'],
   [two('Cà rốt, Bịch 10 kg', 'Lô L071226-03-04'), '5', '160.000đ', '800.000đ'],
  ])
 + kv([('Tổng tiền', '<span style="font-size:16px;font-weight:600">6.100.000đ</span>'), ('Khách đưa lúc mua', '1.500.000đ'), ('Ghi nợ từ đơn này', '4.600.000đ'), ('Nợ của khách sau đơn', '20.900.000đ'), ('Người bán', 'Trần Thị Mai')])
 + h3('Lịch sử')
 + tl([('07/12 20:50, Trần Thị Mai', 'Sửa số lượng Su su từ 18 lên 20 bịch', 'Tăng 190.000đ, ghi thêm vào nợ'), ('07/12 20:35, Trần Thị Mai', 'Tạo đơn, khách đưa 1.500.000đ', '')])
 + note('Admin chỉ xem. Đơn này chưa có lần trả hàng nào.'), btn('Mở sổ nợ của khách', 'sec', href='SoNoKhach.dc.html'), 620)
mk('N02-ChiTietDon.dc.html', 'Chi tiết đơn bán', 'donban', crumb('Hoạt động của sạp', 'Đơn bán'), T08, padx='12px', overlay=N02)
T09 = page('Khách trả hàng', 'Hàng trả nhập lại đúng lô cũ và ghi vào ca đang mở. Tiền xử lý theo cách thanh toán của đơn gốc.', '',
 panel(filt(fsearch('Tìm', 'Mã đơn gốc hoặc khách'), fsel('Sạp', 'Tất cả sạp'), fdate('Khoảng ngày', '02/12 – 08/12/2026')),
  table(['Thời gian', 'Sạp', 'Đơn gốc', 'Khách', 'Hàng trả', '>Giá trị trả', '>Cấn nợ', '>Trả lại tiền', 'Ca ghi nhận'], [
   ['08/12 09:40', st('A1'), two(lk('DB-A1-071226-012', DON), 'Trả đủ', False), mu('Khách lẻ'), 'Cà rốt, 1 bịch 10 kg', '160.000đ', mu('–'), '160.000đ', '08/12'],
   ['07/12 18:05', st('C3'), two(lk('DB-C3-071226-004', DON), 'Ghi nợ', False), 'Bếp ăn Thiện Tâm', 'Xà lách, 1 thùng 15 kg', '280.000đ', '280.000đ', mu('–'), '07/12'],
   ['06/12 10:30', st('B5'), two(lk('DB-B5-061226-008', DON), 'Trả đủ', False), mu('Khách lẻ'), 'Su su, 1 bịch 10 kg', '95.000đ', mu('–'), '95.000đ', '06/12'],
   ['05/12 17:20', st('A1'), two(lk('DB-A1-041226-007', DON), 'Trả một phần', False), 'Quán cơm Út Mười', 'Bắp cải 30 kg, Su su 3 bịch', '650.000đ', '650.000đ', mu('–'), '05/12'],
   ['04/12 15:10', st('A2'), two(lk('DB-A2-041226-002', DON), 'Trả một phần', False), 'Chị Lan', 'Trả cả đơn, 3 dòng', '1.200.000đ', '900.000đ', two('300.000đ', 'khách đã hết nợ', False), '04/12'],
  ]), pager('Hiện 1–5 trong 9 lần trả', 2)))
mk('TraHang.dc.html', 'Khách trả hàng', 'trahang', crumb('Hoạt động của sạp', 'Khách trả hàng'), T09, padx='12px')

# ================= T10, T11, H11
CA = 'Ca-ChiTiet.dc.html'
OPEN, DONE, LATE = bdg('Đang mở', 'blue', True), bdg('Đã chốt', 'green', True), bdg('Chưa chốt', 'orange', True)
def carow(day, s, stt, mo, chot, ai, don, dt, hh, act='', hl=False):
    r = [lk('Ca ' + day, CA), st(s), stt, mo, chot, ai, don, dt, hh, act]
    return (r, 'background:#FFF9F2') if hl else r
T10 = page('Ca và chốt ca', 'Ca tự mở sau khi chốt ca trước. Sạp chốt vào buổi sáng; từ 09:00 CRM báo sạp chưa chốt.', '',
 kstrip([('Ca đang mở', '4 ca', '3 ca ngày 08/12, 1 ca ngày 07/12'), ('Chưa chốt ca 07/12', '1 sạp', 'Sạp B5, đã nhắc lúc 07:00'), ('Đã chốt sáng nay', '3 sạp', 'sớm nhất 05:58, muộn nhất 06:40'), ('Hao hụt ca 07/12', '13 kg', 'ở 3 sạp đã chốt')]),
 panel(filt(fsel('Sạp', 'Tất cả sạp'), fsel('Trạng thái', 'Tất cả'), fdate('Khoảng ngày', '06/12 – 08/12/2026')),
  table(['Ca ngày', 'Sạp', 'Trạng thái', 'Mở lúc', 'Chốt lúc', 'Người chốt', '>Số đơn', '>Doanh thu', '>Hao hụt', ''], [
   carow('08/12', 'A1', OPEN, '08/12 06:12', mu('–'), mu('–'), '24', '9.870.000đ', mu('–')),
   carow('08/12', 'A2', OPEN, '08/12 06:40', mu('–'), mu('–'), '19', '8.120.000đ', mu('–')),
   carow('08/12', 'C3', OPEN, '08/12 05:58', mu('–'), mu('–'), '18', '7.640.000đ', mu('–')),
   carow('07/12', 'B5', LATE, '07/12 06:31', mu('–'), mu('–'), str(ordn(2, 59)), k1000(rev(2, 59)), mu('–'), btn('Chốt thay', 'sec', small=True, href='H11-ChotCaThay.dc.html'), True),
   carow('07/12', 'A1', DONE, '07/12 06:05', '08/12 06:12', 'Nguyễn Văn Hùng', str(ordn(0, 59)), k1000(rev(0, 59)), '4 kg'),
   carow('07/12', 'A2', DONE, '07/12 06:22', '08/12 06:40', 'Phạm Thị Hoa', str(ordn(1, 59)), k1000(rev(1, 59)), '6 kg'),
   carow('07/12', 'C3', DONE, '07/12 06:10', '08/12 05:58', 'Bùi Thanh Sơn', str(ordn(3, 59)), k1000(rev(3, 59)), '3 kg'),
   carow('06/12', 'B5', DONE, '06/12 06:48', '07/12 06:31', 'Đặng Văn Phúc', str(ordn(2, 58)), k1000(rev(2, 58)), '5 kg'),
  ]), pager('Hiện 1–8 trong 11 ca', 2)))
mk('Ca.dc.html', 'Ca và chốt ca', 'ca', crumb('Hoạt động của sạp', 'Ca và chốt ca'), T10, padx='12px')
r1 = rev(1, 59)
T11 = page('Ca ngày 07/12 của Sạp A2', 'Mở 07/12/2026 06:22, chốt 08/12/2026 06:40 bởi Phạm Thị Hoa', btn('Xem đơn của ca', 'sec', href='DonBan.dc.html'),
 kstrip([('Số đơn', '%d đơn' % ordn(1, 59), '2 đơn có ghi nợ'), ('Doanh thu', k1000(r1), 'gồm cả phần ghi nợ'), ('Tiền đã thu', k1000(cashv(1, 59)), 'tiền bán, cộng thu nợ, trừ tiền trả lại'), ('Lợi nhuận của sạp', k1000(r1 * 0.124), 'doanh thu trừ giá báo của hàng đã bán')]),
 panel(phead('Tồn chốt theo lô', sub='đơn vị kg, hao hụt 6 kg ở 2 lô'),
  table(['Lô', 'Sản phẩm', '>Đầu ca', '>Nhận', '>Bán', '>Khách trả', '>Tồn trên sổ', '>Tồn chốt', '>Hao hụt', 'Ghi chú hao hụt'], [
   [lk('L071226-02-01', LOT), 'Cà rốt', '0', '400', '250', '0', '150', '150', mu('0'), ''],
   ([lk('L061226-01-03', LOT), 'Xà lách', '124', '0', '60', '0', '64', '60', neg('4'), 'Dập lá, bỏ'], 'background:#FFF9F2'),
   [lk('L061226-01-02', LOT), 'Su su', '210', '0', '130', '10', '90', '90', mu('0'), ''],
   ([lk('L051226-03-04', LOT), 'Cà chua', '137', '0', '50', '0', '87', '85', neg('2'), 'Chín hư'], 'background:#FFF9F2'),
   [lk('L071226-02-03', LOT), 'Bắp cải', '0', '300', '180', '0', '120', '120', mu('0'), ''],
  ]), css=';overflow:hidden'), badge=DONE)
mk('Ca-ChiTiet.dc.html', 'Chi tiết ca', 'ca', crumb('Hoạt động của sạp', ('Ca và chốt ca', 'Ca.dc.html'), 'Sạp A2, ca 07/12'), T11, padx='12px')
def cl(code, sp, so, chot, gc=''):
    hh = int(so) - int(chot)
    r = [lk(code, LOT), sp, so + ' kg', '<span style="display:inline-flex;align-items:center;gap:4px"><input type="text" aria-label="Tồn chốt %s" value="%s" style="width:76px;height:32px;box-sizing:border-box;text-align:right;border:1px solid %s;border-radius:8px;padding:0 8px">kg</span>' % (sp, chot, '#C2410C' if hh else '#CBD6D0'),
         neg('%d kg' % hh) if hh else mu('0'), '<input type="text" aria-label="Ghi chú %s"%s placeholder="%s" style="%s;width:170px">' % (sp, (' value="%s"' % gc) if gc else '', 'Chỉ cần khi có hao hụt', INP)]
    return (r, 'background:#FFF9F2') if hh else r
H11 = drawer('Chốt ca thay Sạp B5', 'Ca ngày 07/12, mở lúc 07/12/2026 06:31, %d đơn, 21 lô còn hàng' % ordn(2, 59),
 '<div role="radiogroup" aria-label="Cách chốt" style="display:flex;flex-direction:column;gap:2px">' + rad('cachchot', 'Lấy tồn trên sổ làm tồn chốt, không ghi hao hụt') + rad('cachchot', 'Nhập tồn đếm thực tế của từng lô để ghi hao hụt', True) + '</div>'
 + table(['Lô', 'Sản phẩm', '>Tồn trên sổ', '>Tồn chốt', '>Hao hụt', 'Ghi chú hao hụt'], [
   cl('L041226-01-02', 'Xà lách', '51', '46', 'Hàng tồn 3 ngày, úng'), cl('L061226-02-04', 'Xà lách', '150', '150'), cl('L051226-02-01', 'Bắp cải', '180', '177', 'Bóc lá ngoài'),
   cl('L071226-05-02', 'Su su', '240', '240'), cl('L071226-05-03', 'Cà rốt', '130', '130')])
 + '<div style="font-size:12.5px;color:#55635C">Hiện 5 trên 21 lô. Lô không sửa thì tồn chốt bằng tồn trên sổ. Tổng hao hụt đang nhập: 8 kg ở 2 lô.</div>'
 + note('Hao hụt không vượt quá tồn trên sổ và lô có hao hụt phải có ghi chú. Sau khi chốt, sạp không sửa được đơn và lần thu nợ của ca này; ca ngày 08/12 tự mở.', 'warn'),
 foot('Chốt ca'), 800)
mk('H11-ChotCaThay.dc.html', 'Chốt ca thay', 'ca', crumb('Hoạt động của sạp', 'Ca và chốt ca'), T10, padx='12px', overlay=H11)

# ================= T12, T13, T14, H09, H10
SO = 'SoNoKhach.dc.html'
def nrow(ini, name, s, phone, no, don, thu):
    return [av(ini, name), st(s), phone, '<span style="font-weight:600">%s</span>' % no, don, thu, '<span style="display:inline-flex;align-items:center;gap:10px">' + lk('Sổ nợ', SO) + btn('Sửa', 'sec', 'edit', 'H18-KhachSi-Sua.dc.html', True) + '</span>']
T12 = page('Khách sỉ và công nợ của sạp', 'Tổng 187,4 triệu, 41 khách sỉ đang nợ. Admin tạo và sửa khách sỉ thay sạp được; công nợ và thu nợ chỉ xem.', btn('Thêm khách sỉ', 'pri', 'plus', 'H18-KhachSi.dc.html'),
 kstrip([('Sạp A1', '52,3 triệu', '12 khách đang nợ'), ('Sạp A2', '44,8 triệu', '9 khách đang nợ'), ('Sạp B5', '49,6 triệu', '11 khách đang nợ'), ('Sạp C3', '40,7 triệu', '9 khách đang nợ')]),
 panel(filt(fsearch('Tìm khách', 'Tên hoặc số điện thoại'), fsel('Sạp', 'Tất cả sạp'), fsel('Sắp xếp', 'Nợ nhiều nhất'), fcheck('Hiện cả khách đã hết nợ')),
  table(['Khách', 'Sạp', 'Điện thoại', '>Nợ hiện tại', 'Đơn ghi nợ gần nhất', 'Lần thu gần nhất', ''], [
   nrow('ÚM', 'Quán cơm Út Mười', 'A1', '0908 555 214', '18.400.000đ', '07/12, 4.600.000đ', '08/12, 2.500.000đ'),
   nrow('TT', 'Bếp ăn Thiện Tâm', 'C3', '0913 555 870', '15.250.000đ', '08/12, 2.250.000đ', '06/12, 3.000.000đ'),
   nrow('CL', 'Chị Lan', 'A2', '0937 555 406', '12.900.000đ', '08/12, 1.840.000đ', '05/12, 2.000.000đ'),
   nrow('AT', 'Anh Tâm', 'B5', '0989 555 133', '11.600.000đ', '06/12, 3.300.000đ', '07/12, 850.000đ'),
   nrow('PH', 'Quán phở Hồng', 'A1', '0902 555 761', '9.750.000đ', '06/12, 1.950.000đ', '04/12, 1.500.000đ'),
   nrow('LL', 'Căn tin Trường Lê Lợi', 'B5', '0918 555 092', '8.300.000đ', '07/12, 2.100.000đ', '03/12, 4.000.000đ'),
   nrow('CS', 'Cô Sáu', 'A2', '0976 555 348', '7.450.000đ', '05/12, 900.000đ', '07/12, 1.000.000đ'),
   nrow('NS', 'Nhà hàng Sen', 'C3', '0905 555 627', '6.800.000đ', '07/12, 3.400.000đ', '02/12, 5.000.000đ'),
  ]), pager('Hiện 1–8 trong 41 khách', 5)))
mk('CongNoKhach.dc.html', 'Khách sỉ và công nợ của sạp', 'nokhach', crumb('Công nợ', 'Khách của sạp'), T12)
H18 = modal('Thêm khách sỉ thay sạp', frow(fld('Sạp', sel('Sạp', 'Sạp A1'), 'Khách chỉ thuộc một sạp', True, '160px'), fld('Tên khách', tin('Tên khách', 'Quán bún Cô Ba'), req=True, basis='240px'))
 + frow(fld('Điện thoại', tin('Điện thoại', '0907 555 318'), basis='180px'), fld('Ghi chú', tin('Ghi chú', '', 'Địa chỉ, người nhận hàng'), basis='220px'))
 + note('Khách hiện ngay trên ứng dụng của sạp và bắt đầu với nợ bằng 0. Bán hàng, ghi nợ và thu nợ vẫn do sạp làm trên ứng dụng. Khách đã có giao dịch thì chỉ ngừng, không xóa.'), foot('Thêm khách sỉ'), 520)
mk('H18-KhachSi.dc.html', 'Thêm và sửa khách sỉ', 'nokhach', crumb('Công nợ', 'Khách của sạp'), T12, overlay=H18)
def srow(when, loai, tone, ct, ps, sau, hl=False):
    r = [when, bdg(loai, tone), ct, ps, '<span style="font-weight:600">%s</span>' % sau]
    return r
T13 = page('Quán cơm Út Mười', 'Khách sỉ của Sạp A1, 0908 555 214. Nợ cộng dồn theo khách, không theo từng đơn.', '',
 kstrip([('Nợ hiện tại', '18.400.000đ', 'sau lần thu sáng 08/12'), ('Ghi nợ từ 01/12', '10.900.000đ', '3 đơn có ghi nợ'), ('Đã thu từ 01/12', '7.500.000đ', '2 lần thu, đã trừ 1 lần đảo'), ('Trả hàng cấn nợ', '650.000đ', '1 lần, ngày 05/12')]),
 panel(phead('Sổ nợ', sub='từ 01/12/2026, mới nhất ở trên'),
  table(['Thời gian', 'Loại', 'Chứng từ', '>Phát sinh', '>Nợ sau'], [
   srow('08/12 08:20', 'Thu nợ', 'green', 'Nguyễn Văn Hùng thu tiền mặt', pos('−2.500.000đ'), '18.400.000đ'),
   srow('07/12 20:35', 'Đơn ghi nợ', 'orange', lk('DB-A1-071226-018', DON) + mu(', trả một phần'), neg('+4.600.000đ'), '20.900.000đ'),
   srow('06/12 16:40', 'Đảo thu nợ', 'violet', 'Ghi nhầm khách, đảo lần thu lúc 11:05', neg('+2.000.000đ'), '16.300.000đ'),
   srow('06/12 11:05', 'Thu nợ', 'green', 'Trần Thị Mai thu tiền mặt', pos('−2.000.000đ'), '14.300.000đ'),
   srow('05/12 17:20', 'Trả hàng', 'teal', lk('DB-A1-041226-007', DON) + mu(', cấn nợ'), pos('−650.000đ'), '16.300.000đ'),
   srow('04/12 19:15', 'Đơn ghi nợ', 'orange', lk('DB-A1-041226-007', DON) + mu(', trả một phần'), neg('+3.100.000đ'), '16.950.000đ'),
   srow('03/12 09:30', 'Thu nợ', 'green', 'Nguyễn Văn Hùng thu tiền mặt', pos('−5.000.000đ'), '13.850.000đ'),
   srow('02/12 20:10', 'Đơn ghi nợ', 'orange', lk('DB-A1-021226-011', DON) + mu(', ghi nợ cả đơn'), neg('+3.200.000đ'), '18.850.000đ'),
   [mu('01/12'), mu('Đầu kỳ xem'), '', '', '<span style="font-weight:600">15.650.000đ</span>'],
  ]), css=';overflow:hidden'))
mk('SoNoKhach.dc.html', 'Sổ nợ một khách', 'nokhach', crumb('Công nợ', ('Khách của sạp', 'CongNoKhach.dc.html'), 'Quán cơm Út Mười'), T13)
UNPAID, WAIT = bdg('Chưa trả', 'orange'), bdg('Thiếu giá', 'amber')
def crow(on, pn, ngay, s, ncc, dong, tien, stt, dis=False, hl=False):
    c = '<input type="checkbox" aria-label="Chọn khoản %s" disabled="disabled" style="width:16px;height:16px;margin:0;vertical-align:middle">' % pn if dis else chk('Chọn khoản ' + pn, on)
    r = [c, lk(pn, 'PhieuNhap-ChiTiet.dc.html'), ngay, st(s), ncc, dong, tien, stt, '' if dis else btn('Đánh dấu đã trả', 'sec', small=True, href='H09-DanhDauDaTra.dc.html')]
    return (r, 'background:#F1F8F4') if on else r
T14 = page('Công nợ nhà cung cấp', 'Mỗi khoản là toàn bộ dòng của một nhà cung cấp trên một phiếu. Chỉ đánh dấu trả đủ cả khoản.', '',
 kstrip([('Chưa trả', '38.500.000đ', '6 khoản, 3 nhà cung cấp'), ('Chờ đủ giá vốn', '2 khoản', 'chưa tính được số tiền'), ('Đã trả từ 01/12', '112.300.000đ', '18 khoản'), ('Khoản chưa trả lâu nhất', '5 ngày', 'PN-031226-04, Vựa Hai Lúa')]),
 panel(tabsbar([('Chưa trả', '8', True), ('Đã trả', '18', False), ('Tất cả', '26', False)]),
  filt(fsearch('Tìm phiếu', 'Mã phiếu'), fsel('Nhà cung cấp', 'Tất cả'), fsel('Sạp', 'Tất cả sạp'), fdate('Ngày nhận', '01/12 – 08/12/2026')),
  '<div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:10px 20px;background:#F1F8F4;border-top:1px solid #DFE6E2;font-size:13.5px"><span style="font-weight:600">Đã chọn 2 khoản, tổng 19.850.000đ</span>' + btn('Đánh dấu đã trả', 'pri', 'check', 'H09-DanhDauDaTra.dc.html', True) + btn('Bỏ chọn', 'ghost', small=True) + '</div>',
  table(['', 'Phiếu', 'Ngày nhận', 'Sạp', 'Nhà cung cấp', '>Số dòng', '>Số tiền', 'Trạng thái', ''], [
   crow(True, 'PN-071226-03', '07/12/2026', 'A1', 'Vườn rau Lạc Dương', '2', '<span style="font-weight:600">11.600.000đ</span>', UNPAID),
   crow(True, 'PN-051226-03', '05/12/2026', 'C3', 'HTX Đơn Dương', '3', '<span style="font-weight:600">8.250.000đ</span>', UNPAID),
   crow(False, 'PN-051226-03', '05/12/2026', 'C3', 'Vựa Hai Lúa', '2', '<span style="font-weight:600">6.900.000đ</span>', UNPAID),
   crow(False, 'PN-041226-02', '04/12/2026', 'A2', 'Vườn rau Lạc Dương', '4', '<span style="font-weight:600">5.400.000đ</span>', UNPAID),
   crow(False, 'PN-041226-01', '04/12/2026', 'B5', 'HTX Đơn Dương', '2', '<span style="font-weight:600">3.850.000đ</span>', UNPAID),
   crow(False, 'PN-031226-04', '03/12/2026', 'A1', 'Vựa Hai Lúa', '1', '<span style="font-weight:600">2.500.000đ</span>', UNPAID),
   crow(False, 'PN-071226-03', '07/12/2026', 'A1', 'HTX Đơn Dương', '2', WAIT, mu('Chờ đủ giá vốn'), True),
   crow(False, 'PN-071226-03', '07/12/2026', 'A1', 'Vựa Hai Lúa', '2', WAIT, mu('Chờ đủ giá vốn'), True),
  ]), css=';overflow:hidden'))
mk('CongNoNCC.dc.html', 'Công nợ nhà cung cấp', 'noncc', crumb('Công nợ', 'Nhà cung cấp'), T14, padx='12px')
H09 = modal('Đánh dấu đã trả 2 khoản', kv([('PN-071226-03, Vườn rau Lạc Dương', '11.600.000đ'), ('PN-051226-03, HTX Đơn Dương', '8.250.000đ'), ('Tổng đã trả', '<span style="font-size:16px;font-weight:600">19.850.000đ</span>')])
 + frow(fld('Ngày trả', sel('Ngày trả', '08/12/2026'), req=True, basis='160px'), fld('Ghi chú', tin('Ghi chú', '', 'Không bắt buộc'), basis='240px'))
 + note('Sau khi đánh dấu, giá vốn của các dòng này bị khóa và không điều chỉnh tồn được các lô liên quan.', 'warn'), foot('Đánh dấu đã trả'), 520)
mk('H09-DanhDauDaTra.dc.html', 'Đánh dấu đã trả nhà cung cấp', 'noncc', crumb('Công nợ', 'Nhà cung cấp'), T14, padx='12px', overlay=H09)
H10 = modal('Bỏ đánh dấu đã trả', kv([('Khoản', 'PN-061226-01, Vườn rau Lạc Dương'), ('Số tiền', '7.300.000đ'), ('Đã đánh dấu', '07/12/2026 bởi Admin')])
 + fld('Lý do', tarea('Lý do', '', 'Ví dụ: đánh dấu nhầm phiếu, chưa chuyển tiền'), 'Bắt buộc nhập để lưu vào nhật ký', True)
 + note('Khoản này quay về trạng thái chưa trả. Giá vốn và tồn của các lô liên quan được mở khóa.'), foot('Bỏ đánh dấu', 'danger'), 500)
mk('H10-BoDanhDauDaTra.dc.html', 'Bỏ đánh dấu đã trả', 'noncc', crumb('Công nợ', 'Nhà cung cấp'), T14, padx='12px', overlay=H10)

# ================= Bao cao T15..T18
def bars(vals, labels, fmt, h=190):
    mx = max(vals)
    cols = ''
    for i, (v, l) in enumerate(zip(vals, labels)):
        show = v == mx or i == len(vals) - 1
        cols += '<div title="%s: %s" style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;gap:4px;height:100%%"><span style="font-size:12px;font-weight:600;%s">%s</span><div data-grow="y" style="width:60%%;max-width:40px;border-radius:4px 4px 0 0;background:#0D8558;height:%.1f%%"></div></div>' % (l, fmt(v), '' if show else 'visibility:hidden', fmt(v), v / mx * 82)
    return '<div style="padding:4px 20px 16px"><div style="display:flex;align-items:flex-end;height:%dpx;border-bottom:1px solid #CBD6D0">%s</div><div style="display:flex;margin-top:6px;font-size:12px;color:#55635C">%s</div></div>\n' % (h, cols, ''.join('<span style="flex:1;text-align:center">%s</span>' % l[:5] for l in labels))
B = lambda t: '<span style="font-weight:600">%s</span>' % t
hub7 = [sum(hubp(s, d) for s in range(4)) for d in DAYS7]
rev7 = [sum(rev(s, d) for s in range(4)) for d in DAYS7]
cash7 = [sum(cashv(s, d) for s in range(4)) for d in DAYS7]
ord7 = [sum(ordn(s, d) for s in range(4)) for d in DAYS7]
sp7 = [sum(rev(s, d) * SB[s][1] for s in range(4)) for d in DAYS7]
lab7 = [dlabel(d) for d in DAYS7]
PH7, DG7 = [3, 4, 3, 3, 4, 3, 3], [16, 21, 17, 15, 22, 18, 17]
rows15 = [[lab7[i], str(PH7[i]), str(DG7[i]), k1000(hub7[i] * 8.5), k1000(hub7[i] * 7.5), B(k1000(hub7[i])), (bdg('2 dòng thiếu giá', 'amber') if i == 6 else mu('Đủ giá'))] for i in range(7)]
rows15.append(([B('Cộng'), B(str(sum(PH7))), B(str(sum(DG7))), B(k1000(sum(hub7) * 8.5)), B(k1000(sum(hub7) * 7.5)), B(k1000(sum(hub7))), ''], 'background:#F7F9F8'))
REPF = lambda *x: filt(fdate('Khoảng ngày', '01/12 – 07/12/2026'), fsel('Sạp', 'Tất cả sạp'), *x)
hs7 = [sum(hubp(s, d) for d in DAYS7) for s in range(4)]
def mini(title, cols, rows):
    return panel(phead(title), table(cols, rows), css=';overflow:hidden;flex:1 1 320px;min-width:0')
X15 = '<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">' + mini('Theo sạp', ['Sạp', '>Lợi nhuận đầu mối', '>Tỷ trọng'], [[st('A1 A2 B5 C3'.split()[s]), B(k1000(hs7[s])), '%d%%' % round(hs7[s] / sum(hs7) * 100)] for s in range(4)]) \
 + mini('Theo nhà cung cấp', ['Nhà cung cấp', '>Số dòng', '>Lợi nhuận đầu mối'], [[n, str(d), B(k1000(sum(hub7) * p))] for n, d, p in [('Vườn rau Lạc Dương', 52, 0.41), ('HTX Đơn Dương', 46, 0.36), ('Vựa Hai Lúa', 28, 0.23)]]) \
 + mini('Theo sản phẩm', ['Sản phẩm', '>Lợi nhuận đầu mối'], [[n, B(k1000(sum(hub7) * p))] for n, p in [('Cà tím', 0.24), ('Su su', 0.19), ('Bắp cải', 0.17), ('Cà rốt', 0.14), ('Sản phẩm khác', 0.26)]]) + '</div>\n'
T15 = page('Lợi nhuận đầu mối', 'Giá báo trừ giá vốn, nhân số lượng thực nhận sau điều chỉnh. Tính theo ngày nhận hàng.', '',
 kstrip([('Lợi nhuận đầu mối', trieu(sum(hub7)), 'chưa gồm 2 dòng thiếu giá'), ('Giá trị theo giá báo', trieu(sum(hub7) * 8.5), '%d dòng hàng' % sum(DG7)), ('Giá trị theo giá vốn', trieu(sum(hub7) * 7.5), '%d phiếu' % sum(PH7)), ('Dòng thiếu giá', '2 dòng', 'PN-071226-03, chờ giá vốn')]),
 panel(phead('Lợi nhuận theo ngày nhận hàng', sub='triệu đồng'),
  REPF(fsel('Nhà cung cấp', 'Tất cả'), fsel('Sản phẩm', 'Tất cả')),
  bars(hub7, lab7, lambda v: ('%.1f' % v).replace('.', ',')),
  table(['Ngày nhận hàng', '>Số phiếu', '>Số dòng', '>Theo giá báo', '>Theo giá vốn', '>Lợi nhuận đầu mối', 'Giá'], rows15), css=';overflow:hidden'), X15)
mk('BC-LoiNhuanDauMoi.dc.html', 'Báo cáo lợi nhuận đầu mối', 'bc1', crumb('Báo cáo', 'Lợi nhuận đầu mối'), T15, 1400)
rows16 = [['Ca ' + lab7[i], str(ord7[i]), k1000(rev7[i]), k1000(cash7[i]), k1000(rev7[i] - cash7[i]), B(k1000(sp7[i])), ('%.1f' % (sp7[i] / rev7[i] * 100)).replace('.', ',') + '%'] for i in range(7)]
rows16.append(([B('Cộng'), B('{:,}'.format(sum(ord7)).replace(',', '.')), B(k1000(sum(rev7))), B(k1000(sum(cash7))), B(k1000(sum(rev7) - sum(cash7))), B(k1000(sum(sp7))), B(('%.1f' % (sum(sp7) / sum(rev7) * 100)).replace('.', ',') + '%')], 'background:#F7F9F8'))
def srow16(s):
    r = sum(rev(s, d) for d in DAYS7); c_ = sum(cashv(s, d) for d in DAYS7); o = sum(ordn(s, d) for d in DAYS7)
    return [st('A1 A2 B5 C3'.split()[s]), str(o), k1000(r), k1000(c_), k1000(r - c_), B(k1000(r * SB[s][1])), ('%.1f' % (SB[s][1] * 100)).replace('.', ',') + '%']
X16 = panel(phead('Theo sạp', sub='cùng kỳ 01/12 – 07/12/2026'), table(['Sạp', '>Số đơn', '>Doanh thu', '>Tiền đã thu', '>Chưa thu', '>Lợi nhuận sạp', '>Biên'], [srow16(s) for s in range(4)]), css=';overflow:hidden') \
 + '<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">' + mini('Theo sản phẩm', ['Sản phẩm', '>Doanh thu', '>Lợi nhuận sạp'], [[n, k1000(sum(rev7) * p), B(k1000(sum(sp7) * q))] for n, p, q in [('Cà tím', 0.24, 0.26), ('Su su', 0.19, 0.17), ('Bắp cải', 0.17, 0.15), ('Cà rốt', 0.14, 0.15), ('Sản phẩm khác', 0.26, 0.27)]]) \
 + mini('Theo khách', ['Khách', 'Sạp', '>Doanh thu'], [[mu('Khách lẻ, cả 4 sạp'), '', B(k1000(sum(rev7) * 0.58))], ['Quán cơm Út Mười', st('A1'), B('31.400.000đ')], ['Bếp ăn Thiện Tâm', st('C3'), B('27.900.000đ')], ['Anh Tâm', st('B5'), B('22.650.000đ')], ['Chị Lan', st('A2'), B('19.800.000đ')]]) + '</div>\n'
T16 = page('Doanh thu và lợi nhuận sạp', 'Lợi nhuận sạp bằng doanh thu trừ giá báo của phần hàng đã bán. Tính theo ca.', '',
 kstrip([('Số đơn', '{:,} đơn'.format(sum(ord7)).replace(',', '.'), 'của 4 sạp'), ('Doanh thu', trieu(sum(rev7)), 'gồm cả phần ghi nợ'), ('Tiền đã thu', trieu(sum(cash7)), '%d%% doanh thu' % round(sum(cash7) / sum(rev7) * 100)), ('Lợi nhuận các sạp', trieu(sum(sp7)), 'biên ' + ('%.1f' % (sum(sp7) / sum(rev7) * 100)).replace('.', ',') + '%')]),
 panel(phead('Doanh thu theo ca', sub='triệu đồng'),
  REPF(),
  bars(rev7, lab7, lambda v: ('%.1f' % v).replace('.', ',')),
  table(['Ca ngày', '>Số đơn', '>Doanh thu', '>Tiền đã thu', '>Chưa thu', '>Lợi nhuận sạp', '>Biên'], rows16), css=';overflow:hidden'), X16)
mk('BC-DoanhThuSap.dc.html', 'Báo cáo doanh thu và lợi nhuận sạp', 'bc2', crumb('Báo cáo', 'Doanh thu sạp'), T16, 1720)
def lo(code, sp, s, ncc, nhan, ban, con, hh, lns, lndm):
    return [lk(code, LOT), sp, st(s), ncc, nhan, ban, con, hh, lns, B(lndm)]
T17 = page('Lợi nhuận theo lô', 'Mỗi lô là một dòng phiếu đã nhận. Lợi nhuận sạp tính trên phần đã bán, lợi nhuận đầu mối tính trên số thực nhận.', '',
 panel(filt(fsearch('Tìm lô', 'Mã lô hoặc sản phẩm'), fdate('Ngày nhận', '01/12 – 07/12/2026'), fsel('Sạp', 'Tất cả sạp'), fsel('Nhà cung cấp', 'Tất cả'), fcheck('Chỉ lô còn hàng')),
  table(['Lô', 'Sản phẩm', 'Sạp', 'Nhà cung cấp', '>Thực nhận', '>Đã bán', '>Còn lại', '>Hao hụt', '>Lợi nhuận sạp', '>Lợi nhuận đầu mối'], [
   lo('L071226-03-01', two('Su su', 'Bịch 10 kg'), 'A1', 'Vườn rau Lạc Dương', '50', '38', '12', mu('0'), '471.000đ', '500.000đ'),
   lo('L071226-03-02', two('Cà tím', 'Thùng 20 kg'), 'A1', 'Vườn rau Lạc Dương', '29', '20', '9', mu('0'), '620.000đ', '870.000đ'),
   lo('L071226-03-03', two('Bắp cải', 'Ký'), 'A1', 'HTX Đơn Dương', '380', '260', '120', mu('0'), '468.000đ', '494.000đ'),
   lo('L071226-03-04', two('Cà rốt', 'Bịch 10 kg'), 'A1', 'HTX Đơn Dương', '40', '26', '14', mu('0'), '442.000đ', WAIT),
   lo('L061226-01-03', two('Xà lách', 'Thùng 15 kg'), 'A2', 'Vựa Hai Lúa', '24', '19,7', '4', neg('0,3'), '433.000đ', '720.000đ'),
   lo('L051226-03-04', two('Cà chua', 'Thùng 25 kg'), 'A2', 'HTX Đơn Dương', '18', '14,5', '3,4', neg('0,1'), '507.000đ', '630.000đ'),
   lo('L051226-01-03', two('Cà tím', 'Thùng 20 kg'), 'A1', 'HTX Đơn Dương', '25', '21', '4', mu('0'), '735.000đ', '750.000đ'),
   lo('L041226-02-02', two('Cà rốt', 'Bịch 10 kg'), 'A1', 'Vườn rau Lạc Dương', '36', '36', mu('0'), mu('0'), '828.000đ', '540.000đ'),
  ]), pager('Hiện 1–8 trong 126 lô', 5), css=';overflow:hidden'))
mk('BC-LoiNhuanLo.dc.html', 'Báo cáo lợi nhuận theo lô', 'bc3', crumb('Báo cáo', 'Lợi nhuận theo lô'), T17, padx='12px')
def hh(ca, s, code, sp, so, chot, mat, gc, ai):
    return [ca, st(s), lk(code, LOT), sp, so, chot, neg(mat), gc, ai]
T18 = page('Hao hụt', 'Hao hụt chỉ ghi khi sạp chốt ca: chênh giữa tồn trên sổ và tồn đếm thực tế, kèm ghi chú.', '',
 kstrip([('Tổng hao hụt, 01/12 – 07/12', '89 kg', '31 lô có hao hụt'), ('Sạp A1', '22 kg', '7 ca'), ('Sạp A2', '18 kg', '7 ca'), ('Sạp B5', '29 kg', '6 ca, ca 07/12 chưa chốt'), ('Sạp C3', '20 kg', '7 ca')]),
 panel(filt(fdate('Khoảng ngày', '01/12 – 07/12/2026'), fsel('Sạp', 'Tất cả sạp'), fsel('Sản phẩm', 'Tất cả')),
  table(['Ca ngày', 'Sạp', 'Lô', 'Sản phẩm', '>Tồn trên sổ', '>Tồn chốt', '>Hao hụt', 'Ghi chú', 'Người chốt'], [
   hh('07/12', 'A2', 'L061226-01-03', 'Xà lách', '64 kg', '60 kg', '4 kg', 'Dập lá, bỏ', 'Phạm Thị Hoa'),
   hh('07/12', 'A2', 'L051226-03-04', 'Cà chua', '87 kg', '85 kg', '2 kg', 'Chín hư', 'Phạm Thị Hoa'),
   hh('07/12', 'A1', 'L061226-03-02', 'Bắp cải', '142 kg', '138 kg', '4 kg', 'Bóc lá ngoài', 'Nguyễn Văn Hùng'),
   hh('07/12', 'C3', 'L051226-03-01', 'Su su', '73 kg', '70 kg', '3 kg', 'Hư, bỏ', 'Bùi Thanh Sơn'),
   hh('06/12', 'B5', 'L041226-01-02', 'Xà lách', '51 kg', '46 kg', '5 kg', 'Hàng tồn 2 ngày, úng', 'Đặng Văn Phúc'),
   hh('06/12', 'A1', 'L051226-01-03', 'Cà tím', '124 kg', '122 kg', '2 kg', 'Héo', 'Nguyễn Văn Hùng'),
   hh('06/12', 'C3', 'L041226-03-03', 'Cà chua', '96 kg', '93 kg', '3 kg', 'Dập khi bốc xếp', 'Bùi Thanh Sơn'),
  ]), pager('Hiện 1–7 trong 31 dòng', 4), css=';overflow:hidden'))
mk('BC-HaoHut.dc.html', 'Báo cáo hao hụt', 'bc4', crumb('Báo cáo', 'Hao hụt'), T18, padx='12px')

# ================= Danh muc T19..T22, H01..H04, N03
ACT, OFF = bdg('Đang hoạt động', 'green', True), bdg('Đã ngừng', 'gray', True)
def acts(*a):
    return '<span style="display:inline-flex;gap:4px">%s</span>' % ''.join(a)
T19 = page('Sạp', '4 sạp đang hoạt động. Mỗi sạp là một đại lý riêng, không chuyển hàng qua lại.', btn('Thêm sạp', 'pri', 'plus', 'H01-ThemSap.dc.html'),
 panel(table(['Sạp', 'Trạng thái', '>Nhân viên', 'Ca hiện tại', '>Lô còn hàng', '>Khách nợ', 'Ngày tạo', ''], [
   [st('A1', 30), ACT, '3', 'Ca 08/12, đang mở', '18', '52,3 triệu', '01/12/2026', acts(btn('Sửa', 'sec', 'edit', 'H01-ThemSap.dc.html', True), btn('Ngừng', 'dout', small=True))],
   [st('A2', 30), ACT, '2', 'Ca 08/12, đang mở', '15', '44,8 triệu', '01/12/2026', acts(btn('Sửa', 'sec', 'edit', small=True), btn('Ngừng', 'dout', small=True))],
   [st('B5', 30), ACT, '2', 'Ca 07/12, chưa chốt', '21', '49,6 triệu', '01/12/2026', acts(btn('Sửa', 'sec', 'edit', small=True), btn('Ngừng', 'dout', small=True))],
   [st('C3', 30), ACT, '1', 'Ca 08/12, đang mở', '16', '40,7 triệu', '01/12/2026', acts(btn('Sửa', 'sec', 'edit', small=True), btn('Ngừng', 'dout', small=True))],
   [st('D2', 30), OFF, '0', mu('Không có ca'), '0', mu('0đ'), '01/12/2026', acts(btn('Mở lại', 'sec', small=True))],
  ]), css=';overflow:hidden'),
 note('Sạp còn tồn hoặc còn khách nợ vẫn ngừng được; phần còn lại do sạp tự xử lý ngoài hệ thống.'))
mk('DM-Sap.dc.html', 'Danh mục sạp', 'sap', crumb('Danh mục', 'Sạp'), T19)
H01 = modal('Thêm sạp', frow(fld('Mã sạp', tin('Mã sạp', 'D4'), 'Hiện trên ô mã, tối đa 3 ký tự', True, '120px'), fld('Tên sạp', tin('Tên sạp', 'Sạp D4'), req=True, basis='240px'))
 + fld('Ghi chú', tarea('Ghi chú', '', 'Vị trí trong chợ, người liên hệ', 60))
 + note('Ca đầu tiên của sạp tự mở ngay khi tạo. Tồn kho và công nợ bắt đầu từ 0.'), foot('Thêm sạp'), 500)
mk('H01-ThemSap.dc.html', 'Thêm và sửa sạp', 'sap', crumb('Danh mục', 'Sạp'), T19, overlay=H01)
NVOK, NVLOCK = bdg('Hoạt động', 'green', True), bdg('Đã khóa', 'red', True)
def nv(ini, name, phone, s, stt, last):
    return [av(ini, name), phone, st(s), stt, last, acts(btn('Sửa', 'sec', 'edit', 'H02-ThemNhanVien.dc.html', True), btn('Đặt lại mật khẩu', 'sec', 'lock', 'H03-DatLaiMatKhau.dc.html', True), btn('Mở khóa' if stt == NVLOCK else 'Khóa', 'dout', small=True))]
T20 = page('Nhân viên sạp', '8 nhân viên ở 4 sạp, dùng ứng dụng. Nhân viên cùng sạp có cùng chức năng và đăng nhập bằng số điện thoại.', btn('Thêm nhân viên', 'pri', 'plus', 'H02-ThemNhanVien.dc.html'),
 panel(filt(fsearch('Tìm nhân viên', 'Tên hoặc số điện thoại'), fsel('Sạp', 'Tất cả sạp'), fsel('Trạng thái', 'Tất cả')),
  table(['Họ tên', 'Số điện thoại đăng nhập', 'Sạp', 'Trạng thái', 'Đăng nhập gần nhất', ''], [
   nv('NH', 'Nguyễn Văn Hùng', '0903 555 012', 'A1', NVOK, 'Hôm nay 05:48, iPad'),
   nv('TM', 'Trần Thị Mai', '0935 555 447', 'A1', NVOK, 'Hôm nay 12:10, điện thoại'),
   nv('LT', 'Lê Văn Tài', '0977 555 630', 'A1', NVLOCK, '28/11/2026'),
   nv('PH', 'Phạm Thị Hoa', '0912 555 208', 'A2', NVOK, 'Hôm nay 06:31, iPad'),
   nv('VĐ', 'Võ Minh Đức', '0961 555 794', 'A2', NVOK, 'Hôm qua 21:05, điện thoại'),
   nv('ĐP', 'Đặng Văn Phúc', '0986 555 315', 'B5', NVOK, 'Hôm nay 07:12, iPad'),
   nv('HN', 'Huỳnh Thị Ngọc', '0909 555 561', 'B5', NVOK, 'Hôm qua 18:40, điện thoại'),
   nv('BS', 'Bùi Thanh Sơn', '0938 555 876', 'C3', NVOK, 'Hôm nay 05:50, iPad'),
  ]), css=';overflow:hidden'))
mk('DM-NhanVien.dc.html', 'Danh mục nhân viên', 'nhanvien', crumb('Danh mục', 'Nhân viên sạp'), T20)
H02 = modal('Thêm nhân viên', frow(fld('Họ tên', tin('Họ tên', 'Ngô Thị Thu'), req=True, basis='220px'), fld('Số điện thoại', tin('Số điện thoại', '0945 555 182'), 'Dùng để đăng nhập ứng dụng', True, '180px'))
 + frow(fld('Sạp', sel('Sạp', 'Sạp C3'), req=True, basis='180px'), fld('Mật khẩu ban đầu', tin('Mật khẩu ban đầu', 'Thu@4512'), 'Ít nhất 8 ký tự', True, '180px'))
 + note('Mỗi nhân viên thuộc một sạp và không chuyển sạp. Khi đổi sạp, khóa tài khoản này rồi tạo tài khoản mới.'), foot('Thêm nhân viên'), 520)
mk('H02-ThemNhanVien.dc.html', 'Thêm và sửa nhân viên', 'nhanvien', crumb('Danh mục', 'Nhân viên sạp'), T20, overlay=H02)
H03 = modal('Đặt lại mật khẩu', kv([('Nhân viên', 'Trần Thị Mai, Sạp A1'), ('Số điện thoại', '0935 555 447')])
 + fld('Mật khẩu mới', tin('Mật khẩu mới', '', 'Ít nhất 8 ký tự', typ='password'), req=True) + fld('Nhập lại mật khẩu mới', tin('Nhập lại mật khẩu mới', '', '', typ='password'), req=True)
 + note('Các thiết bị đang đăng nhập bằng tài khoản này sẽ phải đăng nhập lại.'), foot('Đặt lại mật khẩu'), 460)
mk('H03-DatLaiMatKhau.dc.html', 'Đặt lại mật khẩu nhân viên', 'nhanvien', crumb('Danh mục', 'Nhân viên sạp'), T20, overlay=H03)
def chips(*c):
    return '<span style="display:inline-flex;flex-wrap:wrap;gap:6px">%s</span>' % ''.join(bdg(x) for x in c)
def sprow(name, goc, qc, lo, stt=None):
    return [B(name), goc, chips(*qc), lo, stt or bdg('Đang dùng', 'green', True), acts(btn('Sửa', 'sec', 'edit', 'N03-SuaSanPham.dc.html', True), btn('Ngừng', 'dout', small=True))]
T21 = page('Sản phẩm', 'Mỗi sản phẩm có một đơn vị gốc và các quy cách kèm hệ số mặc định. Hệ số sửa được trên từng dòng phiếu.', btn('Thêm sản phẩm', 'pri', 'plus', 'N03-SuaSanPham.dc.html'),
 panel(filt(fsearch('Tìm sản phẩm', 'Tên sản phẩm'), fsel('Trạng thái', 'Đang dùng')),
  table(['Sản phẩm', 'Đơn vị gốc', 'Quy cách và hệ số mặc định', '>Lô còn hàng', 'Trạng thái', ''], [
   sprow('Cà tím', 'kg', ['Thùng 20 kg', 'Bịch 10 kg', 'Ký'], '6'),
   sprow('Su su', 'kg', ['Bịch 10 kg', 'Ký'], '5'),
   sprow('Bắp cải', 'kg', ['Ký', 'Bao 30 kg'], '7'),
   sprow('Cà rốt', 'kg', ['Bịch 10 kg', 'Ký'], '4'),
   sprow('Xà lách', 'kg', ['Thùng 15 kg', 'Ký'], '6'),
   sprow('Cà chua', 'kg', ['Thùng 25 kg', 'Ký'], '5'),
   sprow('Hành lá', 'bó', ['Bó', 'Thiên 10 bó'], '4'),
   sprow('Khổ qua', 'kg', ['Bịch 10 kg'], '0', bdg('Đã ngừng', 'gray', True)),
  ]), pager('Hiện 1–8 trong 22 sản phẩm', 3), css=';overflow:hidden'))
mk('DM-SanPham.dc.html', 'Danh mục sản phẩm', 'sanpham', crumb('Danh mục', 'Sản phẩm'), T21)
def qc(i, name, hs):
    return '<div style="display:grid;grid-template-columns:1fr 130px 32px;gap:8px;align-items:center">%s%s%s</div>' % (tin('Tên quy cách %d' % i, name), tin('Hệ số quy cách %d' % i, hs, right=True), ibtn('trash', 'Xóa quy cách %d' % i))
N03 = drawer('Sửa sản phẩm', 'Cà tím, đang có 6 lô còn hàng',
 frow(fld('Tên sản phẩm', tin('Tên sản phẩm', 'Cà tím'), req=True, basis='260px'), fld('Đơn vị gốc', sel('Đơn vị gốc', 'kg'), 'Không đổi được khi đã có lô', True, '140px'))
 + h3('Quy cách')
 + '<div style="display:grid;grid-template-columns:1fr 130px 32px;gap:8px;font-size:12px;font-weight:500;color:#55635C"><span>Tên quy cách</span><span style="text-align:right">Hệ số mặc định, kg</span><span></span></div>'
 + qc(1, 'Thùng 20 kg', '20') + qc(2, 'Bịch 10 kg', '10') + qc(3, 'Ký', '1')
 + '<div>' + btn('Thêm quy cách', 'sec', 'plus', small=True) + '</div>'
 + note('Hệ số ở đây là giá trị điền sẵn. Khi nhập phiếu, hệ số sửa được trên từng dòng và gắn với lô đó, ví dụ thùng lần này chỉ nặng 19,5 kg.')
 + fld('Ghi chú', tarea('Ghi chú', '', 'Không bắt buộc', 60)), foot('Lưu thay đổi'), 560)
mk('N03-SuaSanPham.dc.html', 'Thêm và sửa sản phẩm', 'sanpham', crumb('Danh mục', 'Sản phẩm'), T21, overlay=N03)
def nc(name, code, phone, addr, no, gc):
    return [B(name), mu(code), phone, addr, no, gc, btn('Sửa', 'sec', 'edit', 'H04-ThemNhaCungCap.dc.html', True)]
T22 = page('Nhà cung cấp', '7 nhà cung cấp. Hàng của nhà cung cấp giao thẳng về sạp theo phiếu nhập.', btn('Thêm nhà cung cấp', 'pri', 'plus', 'H04-ThemNhaCungCap.dc.html'),
 panel(filt(fsearch('Tìm nhà cung cấp', 'Tên, mã hoặc số điện thoại')),
  table(['Tên', 'Mã', 'Điện thoại', 'Địa chỉ', '>Chưa trả', 'Ghi chú', ''], [
   nc('Vườn rau Lạc Dương', 'NCC-001', '0263 555 0141', 'Lạc Dương, Lâm Đồng', '17.000.000đ', 'Giao hàng lúc 20 đến 21 giờ'),
   nc('HTX Đơn Dương', 'NCC-002', '0263 555 0178', 'Đơn Dương, Lâm Đồng', '12.100.000đ', 'Thanh toán theo từng phiếu'),
   nc('Vựa Hai Lúa', 'NCC-003', '0918 555 233', 'Đức Trọng, Lâm Đồng', '9.400.000đ', ''),
   nc('Vườn Đơn Dương 2', 'NCC-007', '0972 555 690', 'Đơn Dương, Lâm Đồng', mu('0đ'), 'Hàng theo mùa'),
   nc('Nhà vườn Cô Tư', 'NCC-004', '0907 555 318', 'Đà Lạt, Lâm Đồng', mu('0đ'), ''),
  ]), css=';overflow:hidden'))
mk('DM-NhaCungCap.dc.html', 'Danh mục nhà cung cấp', 'ncc', crumb('Danh mục', 'Nhà cung cấp'), T22)
H04 = modal('Thêm nhà cung cấp', frow(fld('Tên nhà cung cấp', tin('Tên nhà cung cấp', 'Vườn rau Tà Nung'), req=True, basis='260px'), fld('Điện thoại', tin('Điện thoại', '0933 555 402'), basis='160px'))
 + fld('Địa chỉ', tin('Địa chỉ', 'Tà Nung, Đà Lạt, Lâm Đồng')) + fld('Ghi chú', tarea('Ghi chú', '', 'Giờ giao hàng, cách thanh toán', 60)), foot('Thêm nhà cung cấp'), 520, 'Mã NCC-008 được cấp tự động')
mk('H04-ThemNhaCungCap.dc.html', 'Thêm và sửa nhà cung cấp', 'ncc', crumb('Danh mục', 'Nhà cung cấp'), T22, overlay=H04)

# ================= He thong T23..T25, H12
def tb(icon, tone, title, desc, when, unread=False, link='#'):
    bg, fg = TONE[tone]
    dot = '<span style="width:8px;height:8px;border-radius:4px;background:#C2410C;flex:none"></span>' if unread else '<span style="width:8px;flex:none"></span>'
    return '<a href="%s" style="display:flex;align-items:center;gap:12px;padding:12px 20px;border-top:1px solid #EDF1EF;color:#14201A;%s">%s<span style="width:34px;height:34px;border-radius:9px;background:%s;color:%s;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="flex:1;min-width:0;line-height:1.4"><span style="display:block;font-weight:%d">%s</span><span style="display:block;font-size:13px;color:#55635C">%s</span></span><span style="font-size:12px;color:#55635C;white-space:nowrap">%s</span></a>\n' % (link, 'background:#FBFDFC;' if unread else '', dot, bg, fg, ic(icon, 16), 600 if unread else 500, title, desc, when)
T23 = page('Thông báo', '3 thông báo chưa đọc', btn('Đánh dấu đã đọc hết', 'sec') + btn('Soạn thông báo chung', 'pri', 'send', 'H12-SoanThongBao.dc.html'),
 panel(tabsbar([('Gửi tới Admin', '3', True), ('Thông báo chung đã gửi', '5', False)]).replace('border-bottom:1px solid #EDF1EF', 'border-bottom:0'),
  tb('store', 'orange', 'Sạp B5 chưa chốt ca ngày 07/12', 'Đã nhắc sạp lúc 07:00. Có thể chốt thay trên CRM.', 'Hôm nay 09:00', True, 'Ca.dc.html'),
  tb('clock', 'red', 'PN-051226-02 quá hạn giá báo', 'Sạp B5 nhận hàng ngày 05/12, còn 3 dòng chưa có giá báo.', 'Hôm nay 07:00', True, 'PhieuNhap-DanhSach.dc.html'),
  tb('alert', 'orange', 'Sạp C3 nhận thiếu hàng, PN-071226-04', 'Thiếu 2 dòng so với phiếu. Cần xác nhận để phiếu chuyển sang Đã nhận hàng.', 'Hôm qua 22:30', True, 'PhieuNhap-ChiTiet-NhanThieu.dc.html'),
  tb('alert', 'gray', 'Sạp A1 nhận thiếu hàng, PN-071226-03', 'Bắp cải thiếu 20 kg. Đã xác nhận lúc 22:05.', 'Hôm qua 21:40'),
  tb('clock', 'gray', 'PN-031226-01 quá hạn giá báo', 'Sạp A2 đã nhập đủ giá báo lúc 08:15 ngày 06/12.', '06/12 07:00'),
  tb('store', 'gray', 'Sạp C3 chưa chốt ca ngày 04/12', 'Sạp đã tự chốt lúc 09:20.', '05/12 09:00'),
  pager('Hiện 1–6 trong 38 thông báo', 4), css=';overflow:hidden'))
mk('ThongBao.dc.html', 'Thông báo', 'thongbao', crumb('Hệ thống', 'Thông báo'), T23)
H12 = modal('Soạn thông báo chung', fld('Gửi tới', '<div role="radiogroup" aria-label="Gửi tới" style="display:flex;gap:20px">' + rad('guitoi', 'Tất cả sạp') + rad('guitoi', 'Chọn sạp', True) + '</div><div style="display:flex;flex-wrap:wrap;gap:8px">' + ''.join('<label style="display:flex;align-items:center;gap:6px;height:32px;padding:0 10px;border:1px solid %s;border-radius:8px;font-weight:400;%s">%s%s</label>' % (('#0D8558', 'background:#F1F8F4', chk(n, True), n) if on else ('#CBD6D0', '', chk(n), n)) for n, on in [('Sạp A1', False), ('Sạp A2', False), ('Sạp B5', True), ('Sạp C3', True)]) + '</div>', 'Mọi nhân viên của sạp được chọn đều nhận trên ứng dụng', True)
 + fld('Tiêu đề', tin('Tiêu đề', 'Nghỉ nhập hàng ngày 01/01'), req=True)
 + fld('Nội dung', tarea('Nội dung', 'Ngày 01/01/2027 đầu mối không nhập hàng. Các sạp cần hàng cho ngày 02/01 báo số lượng trước 18 giờ ngày 30/12.', '', 96), req=True),
 foot('Gửi thông báo'), 560)
mk('H12-SoanThongBao.dc.html', 'Soạn thông báo chung', 'thongbao', crumb('Hệ thống', 'Thông báo'), T23, overlay=H12)
def nk(when, ai, s, tt, dt, truoc, sau):
    return [when, ai, st(s), bdg(tt), dt, mu(truoc), sau]
T24 = page('Nhật ký thao tác', 'Ghi lại ai làm gì, lúc nào, giá trị trước và sau. Chỉ xem, không sửa và không xóa.', '',
 panel(filt(fsearch('Tìm', 'Mã phiếu, mã đơn, mã lô'), fsel('Sạp', 'Tất cả sạp'), fsel('Người làm', 'Tất cả'), fsel('Loại thao tác', 'Tất cả'), fdate('Khoảng ngày', '07/12 – 08/12/2026')),
  table(['Thời gian', 'Người làm', 'Sạp', 'Thao tác', 'Đối tượng', 'Trước', 'Sau'], [
   nk('08/12 13:05', 'Admin', 'A1', 'Gửi phiếu', lk('PN-081226-03', 'PhieuNhap-ChiTiet.dc.html'), 'Lưu nháp', 'Chờ sạp nhận hàng'),
   nk('08/12 10:05', 'Admin', 'A1', 'Điều chỉnh tồn', lk('L071226-03-02', LOT), '10 thùng', '9 thùng'),
   nk('08/12 09:15', 'Admin', 'A1', 'Nhập giá vốn', 'PN-071226-03, Su su', '–', '70.000đ'),
   nk('08/12 08:20', 'Nguyễn Văn Hùng', 'A1', 'Thu nợ', 'Quán cơm Út Mười', '20.900.000đ', '18.400.000đ'),
   nk('08/12 06:40', 'Phạm Thị Hoa', 'A2', 'Chốt ca', lk('Ca 07/12', CA), 'Đang mở', 'Đã chốt, hao hụt 6 kg'),
   nk('08/12 06:20', 'Nguyễn Văn Hùng', 'A1', 'Nhập giá báo', 'PN-071226-03, 6 dòng', '–', 'Đủ 6 dòng'),
   nk('07/12 22:05', 'Admin', 'A1', 'Xác nhận thiếu hàng', 'PN-071226-03', 'Nhận thiếu hàng', 'Đã nhận hàng'),
   nk('07/12 20:50', 'Trần Thị Mai', 'A1', 'Sửa đơn', lk('DB-A1-071226-018', DON) + ', Su su', '18 bịch', '20 bịch'),
   nk('07/12 16:10', 'Admin', 'A2', 'Sửa giá báo', 'PN-061226-01, Cà rốt', '130.000đ', '135.000đ'),
  ]), pager('Hiện 1–9 trong 412 dòng', 5), css=';overflow:hidden'))
mk('NhatKy.dc.html', 'Nhật ký thao tác', 'nhatky', crumb('Hệ thống', 'Nhật ký'), T24, padx='12px')
def setrow(label, desc, ctrl, first=False):
    return '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:14px 20px;%s"><span style="flex:1 1 320px;line-height:1.4"><span style="display:block;font-weight:500">%s</span><span style="display:block;font-size:13px;color:#55635C">%s</span></span><span style="flex:0 0 200px">%s</span></div>\n' % ('' if first else 'border-top:1px solid #EDF1EF', label, desc, ctrl)
def unit(v, u):
    return '<span style="display:flex;align-items:center;gap:8px">%s<span style="font-size:13px;color:#55635C;white-space:nowrap">%s</span></span>' % (tin(u, v, right=True), u)
T25 = page('Cài đặt', 'Áp dụng cho toàn bộ đầu mối và các sạp', btn('Hoàn lại', 'sec') + btn('Lưu cài đặt', 'pri'),
 panel(phead('Ca và ngày'), setrow('Giờ chuyển ngày', 'Ca không có giao dịch lấy ngày của giao dịch đầu tiên; giao dịch trước giờ này tính cho ngày hôm trước.', sel('Giờ chuyển ngày', '06:00')), setrow('Giờ nhắc sạp chốt ca', 'Gửi thông báo tới ứng dụng của sạp chưa chốt.', sel('Giờ nhắc sạp chốt ca', '07:00')), setrow('Giờ báo Admin sạp chưa chốt', 'Từ giờ này sạp chưa chốt hiện trong Việc cần xử lý.', sel('Giờ báo Admin', '09:00'))),
 panel(phead('Giá báo'), setrow('Hạn nhập giá báo', 'Tính từ lúc sạp nhận hàng. Quá hạn, CRM cảnh báo trên danh sách phiếu.', unit('2', 'ngày')), setrow('Giờ nhắc sạp nhập giá báo', 'Nhắc vào ngày thứ hai sau khi nhận hàng.', sel('Giờ nhắc giá báo', '07:00'))),
 panel(phead('Ảnh và video nhận hàng'), setrow('Thời hạn lưu', 'Sau thời hạn, ảnh và video của phiếu bị xóa; số liệu phiếu vẫn giữ.', unit('2', 'tháng')), setrow('Dung lượng video tối đa', 'Mỗi dòng hàng được đính nhiều ảnh và một video.', unit('200', 'MB'))),
 panel(phead('Tài khoản Admin'), setrow('Số điện thoại đăng nhập', 'Hệ thống hiện có một tài khoản Admin với toàn quyền.', tin('Số điện thoại đăng nhập', '0903 555 001')), setrow('Mật khẩu', 'Đổi lần gần nhất ngày 01/12/2026.', btn('Đổi mật khẩu', 'sec', 'lock'))))
mk('CaiDat.dc.html', 'Cài đặt', 'caidat', crumb('Hệ thống', 'Cài đặt'), T25)

# ================= Phu len phieu nhap: N04, H06, H07, H08, H13
DCR = crumb('Nhập hàng', PHIEU, 'PN-071226-03')
def chg(a, b):
    return '%s <span style="color:#6B7872">thành</span> <span style="font-weight:600">%s</span>' % (mu(a), b)
N04 = drawer('Lịch sử thay đổi', 'PN-071226-03, Sạp A1',
 '<div style="display:flex;flex-wrap:wrap;gap:8px">' + segc(['Tất cả', 'Giá báo', 'Giá vốn', 'Số lượng', 'Trạng thái']) + '</div>'
 + tl([('08/12 09:15, Admin', 'Nhập giá vốn Bắp cải', chg('chưa có', '8.200đ')), ('08/12 09:14, Admin', 'Nhập giá vốn Cà tím', chg('chưa có', '270.000đ')), ('08/12 09:14, Admin', 'Nhập giá vốn Su su', chg('chưa có', '70.000đ')),
       ('08/12 08:02, Admin', 'Sửa giá báo Bắp cải, đã báo cho sạp', chg('9.000đ', '9.500đ')), ('08/12 06:20, Nguyễn Văn Hùng', 'Nhập giá báo 6 dòng', ''), ('07/12 22:05, Admin', 'Xác nhận phiếu thiếu hàng', chg('Nhận thiếu hàng', 'Đã nhận hàng')),
       ('07/12 21:40, Nguyễn Văn Hùng', 'Nhận hàng, Bắp cải thực nhận 380 trên 400 kg', chg('Chờ sạp nhận hàng', 'Nhận thiếu hàng')), ('07/12 14:10, Admin', 'Gửi phiếu cho sạp', chg('Lưu nháp', 'Chờ sạp nhận hàng')), ('07/12 13:52, Admin', 'Tạo phiếu, 6 dòng hàng', '')]), '', 540)
mk('N04-LichSuThayDoi.dc.html', 'Lịch sử thay đổi', 'phieu', DCR, det, 1220, padx='10px', pady='10px', overlay=N04)
NT = 'PhieuNhap-ChiTiet-NhanThieu.dc.html'
def pin(label, val=''):
    return '<label style="display:inline-flex;align-items:center;gap:4px"><input type="text" aria-label="%s"%s style="width:92px;height:32px;box-sizing:border-box;text-align:right;border:1px solid #CBD6D0;border-radius:8px;padding:0 8px">đ</label>' % (label, (' value="%s"' % val) if val else ' placeholder="Nhập giá"')
def stepper(steps, cur, tone='#C2410C'):
    o = []
    for i, n in enumerate(steps):
        if i:
            o.append('<span style="flex:1 1 24px;height:2px;background:%s"></span>' % ('#0D8558' if i <= cur else '#DFE6E2'))
        if i < cur:
            dot = '<span style="width:22px;height:22px;border-radius:11px;background:#0D8558;color:#fff;display:flex;align-items:center;justify-content:center">%s</span>' % ic('check', 12)
            css = 'color:#0B6B47;font-weight:500'
        elif i == cur:
            dot = '<span style="width:22px;height:22px;box-sizing:border-box;border-radius:11px;border:2px solid %s;color:%s;font-size:12px;font-weight:600;display:flex;align-items:center;justify-content:center">%d</span>' % (tone, tone, i + 1)
            css = 'color:#14201A;font-weight:600'
        else:
            dot = '<span style="width:22px;height:22px;border-radius:11px;background:#EEF2F0;color:#55635C;font-size:12px;display:flex;align-items:center;justify-content:center">%d</span>' % (i + 1)
            css = 'color:#55635C'
        o.append('<span style="display:flex;align-items:center;gap:8px;%s">%s%s</span>' % (css, dot, n))
    return '<div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;%s;padding:14px 20px">%s</div>\n' % (PANEL, ''.join(o))
OKL, SHORT = bdg('Đủ', 'green'), 'background:#FFF9F2'
def tl_(sp, qc, ncc, nhap, nhan, kq, gc, dk, act='', hl=False):
    r = [two(sp, qc), ncc, nhap, B(nhan), kq, (mu('–') if nhan == '0' else pin('Giá báo ' + sp)), (mu('–') if nhan == '0' else pin('Giá vốn ' + sp)), gc, dk, act]
    return (r, SHORT) if hl else r
T05B = page('PN-071226-04', 'Sạp C3, gửi 07/12/2026 15:20, sạp nhận 07/12/2026 22:30 bởi Bùi Thanh Sơn', btn('Lịch sử thay đổi', 'sec', 'history', 'N04-LichSuThayDoi.dc.html') + btn('Xác nhận phiếu thiếu hàng', 'pri', 'check', 'H06-XacNhanThieuHang.dc.html'),
 '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;border-radius:12px;background:#FFF4E0;color:#7A4A00"><span style="display:flex;gap:10px;flex:1 1 480px;line-height:1.45"><span style="display:flex;padding-top:2px">' + ic('alert', 18) + '</span><span><span style="font-weight:600">Sạp báo nhận thiếu 2 trên 7 dòng, đang chờ Admin xác nhận.</span> Kiểm tra số thực nhận bên dưới rồi bấm xác nhận để phiếu chuyển sang Đã nhận hàng. Tồn kho của sạp đã tăng theo số thực nhận từ lúc sạp nhận.</span></span>' + btn('Xác nhận phiếu thiếu hàng', 'pri', 'check', 'H06-XacNhanThieuHang.dc.html') + '</div>\n',
 stepper(['Lưu nháp', 'Chờ sạp nhận hàng', 'Nhận thiếu hàng', 'Đã nhận hàng', 'Hoàn tất'], 2),
 kstrip([('Dòng đủ hàng', '5 trên 7 dòng', 'sạp đã tích Đủ'), ('Dòng thiếu', '2 dòng', 'Bắp cải thiếu 50 kg, Xà lách không về'), ('Giá báo', '0 trên 7 dòng', 'hạn nhập 09/12/2026'), ('Giá vốn', '0 trên 7 dòng', 'nhập được sau khi xác nhận hoặc ngay bây giờ')]),
 panel(phead('Hàng trong phiếu', sub='dòng thiếu được tô nền'),
  table(['Sản phẩm', 'Nhà cung cấp', '>SL nhập', '>Thực nhận', 'Kết quả', '>Giá báo', '>Giá vốn', 'Ghi chú của sạp', 'Đính kèm', ''], [
   tl_('Bắp cải', 'Ký', 'HTX Đơn Dương', '300', '250', bdg('Thiếu 50', 'orange'), 'Cân lại chỉ được 250 kg', lk('2 ảnh', 'H13-XemAnhVideo.dc.html'), '', True),
   tl_('Su su', 'Bịch 10 kg', 'HTX Đơn Dương', '40', '40', OKL, '', mu('–')),
   tl_('Cà rốt', 'Bịch 10 kg', 'HTX Đơn Dương', '30', '30', OKL, '', mu('–')),
   tl_('Cà chua', 'Thùng 25 kg', 'HTX Đơn Dương', '20', '20', OKL, '', lk('1 ảnh', 'H13-XemAnhVideo.dc.html')),
   tl_('Xà lách', 'Thùng 15 kg', 'Vựa Hai Lúa', '15', '0', bdg('Không về hàng', 'red'), 'Xe không giao xà lách', mu('–'), btn('Xóa dòng', 'dout', small=True), True),
   tl_('Hành lá', 'Bó', 'Vựa Hai Lúa', '200', '200', OKL, '', mu('–')),
   tl_('Cà tím', 'Thùng 20 kg', 'Vựa Hai Lúa', '12', '12', OKL, '', lk('1 video', 'H13-XemAnhVideo.dc.html')),
  ]), css=';overflow:hidden'),
 note('Hàng giao bù sau phải tạo phiếu mới. Nếu sạp đếm sai, sửa bằng Điều chỉnh tồn trước khi hoàn tất phiếu. Dòng không về hàng có thể xóa khỏi phiếu.'),
 badge=bdg('Nhận thiếu hàng', 'orange', True))
NCR = crumb('Nhập hàng', PHIEU, 'PN-071226-04')
mk(NT, 'Chi tiết phiếu khi sạp nhận thiếu hàng', 'phieu', NCR, T05B, padx='10px')
H06 = modal('Xác nhận phiếu thiếu hàng', table(['Sản phẩm', '>SL nhập', '>Thực nhận', '>Thiếu'], [[two('Bắp cải', 'Ký, HTX Đơn Dương'), '300', '250', neg('50')], [two('Xà lách', 'Thùng 15 kg, Vựa Hai Lúa'), '15', '0', neg('15')]])
 + '<label style="display:flex;align-items:center;gap:8px;font-size:13.5px">' + chk('Xóa dòng Xà lách', True) + 'Xóa dòng Xà lách không về hàng khỏi phiếu</label>'
 + note('Tồn kho và lợi nhuận đầu mối tính theo số thực nhận. Hàng giao bù sau phải tạo phiếu mới.', 'warn'),
 foot('Xác nhận, chuyển sang Đã nhận hàng'), 580, 'PN-071226-04, Sạp C3 nhận lúc 07/12/2026 22:30')
mk('H06-XacNhanThieuHang.dc.html', 'Xác nhận phiếu thiếu hàng', 'phieu', NCR, T05B, padx='10px', overlay=H06)
def okrow(t, v):
    return '<div style="display:flex;align-items:center;gap:10px;padding:9px 12px;border-top:1px solid #EDF1EF"><span style="width:20px;height:20px;border-radius:10px;background:#E6F4EC;color:#0B6B47;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="flex:1">%s</span><span style="font-weight:500">%s</span></div>' % (ic('check', 12), t, v)
H07 = modal('Hoàn tất phiếu PN-061226-01', '<div style="border:1px solid #EDF1EF;border-radius:10px;font-size:13.5px"><div style="padding:9px 12px;font-weight:600">Điều kiện hoàn tất</div>' + okrow('Giá báo', 'Đủ 5 trên 5 dòng') + okrow('Giá vốn', 'Đủ 5 trên 5 dòng') + '</div>'
 + kv([('Lợi nhuận đầu mối của phiếu', '<span style="font-size:16px;font-weight:600">1.240.000đ</span>'), ('Khoản phải trả nhà cung cấp', '7.300.000đ, đã trả')])
 + note('Hoàn tất là bước cuối. Sau đó không sửa giá báo, giá vốn và không điều chỉnh tồn các lô của phiếu này.', 'warn'), foot('Hoàn tất phiếu'), 520, 'Sạp A2, nhận hàng ngày 06/12/2026')
mk('H07-HoanTatPhieu.dc.html', 'Hoàn tất phiếu', 'phieu', crumb('Nhập hàng', 'Phiếu nhập hàng'), lst, 1160, toggle % 'false', '14px', '13px', overlay=H07)
H08 = modal('Hủy phiếu PN-081226-01?', kv([('Sạp nhận', 'Sạp A2'), ('Trạng thái', 'Lưu nháp'), ('Số dòng hàng', '4 dòng')])
 + fld('Lý do hủy', tarea('Lý do hủy', '', 'Không bắt buộc', 60))
 + note('Chỉ hủy được phiếu Lưu nháp hoặc Chờ sạp nhận hàng. Phiếu đã hủy vẫn nằm trong danh sách và không khôi phục được.', 'red'), btn('Giữ phiếu', 'sec') + btn('Hủy phiếu', 'danger'), 480)
mk('H08-HuyPhieu.dc.html', 'Hủy phiếu', 'phieu', crumb('Nhập hàng', 'Phiếu nhập hàng'), lst, 1160, toggle % 'false', '14px', '13px', overlay=H08)
def thumb(on=False, video=False):
    return '<span style="width:72px;height:54px;border-radius:8px;background:#2A4035;color:#C3D3CB;display:flex;align-items:center;justify-content:center;%s">%s</span>' % ('box-shadow:0 0 0 2px #fff' if on else 'opacity:.7', ic('play' if video else 'image', 18))
H13 = ('<div data-kind="backdrop" style="position:absolute;inset:0;z-index:60;background:rgba(10,24,18,.86);display:flex;flex-direction:column;align-items:center;gap:16px;padding:32px 24px;color:#fff">'
 '<div style="width:100%;max-width:980px;display:flex;align-items:center;justify-content:space-between;gap:12px"><div style="line-height:1.4"><div style="font-size:16px;font-weight:600">Su su, Bịch 10 kg</div><div style="font-size:13px;color:#C3D3CB">PN-071226-03, Sạp A1 chụp lúc nhận hàng 07/12/2026 21:38</div></div>'
 '<div style="display:flex;align-items:center;gap:8px"><span style="font-size:13px;color:#C3D3CB">Ảnh 1 trên 2</span><button aria-label="Đóng" style="width:36px;height:36px;border:0;border-radius:8px;background:rgba(255,255,255,.14);color:#fff;display:flex;align-items:center;justify-content:center">@@i:x:18@@</button></div></div>'
 '<div style="width:100%;max-width:980px;display:flex;align-items:center;gap:12px"><button aria-label="Ảnh trước" style="width:40px;height:40px;border:0;border-radius:20px;background:rgba(255,255,255,.14);color:#fff;display:flex;align-items:center;justify-content:center;flex:none">@@i:left:18@@</button>'
 '<div style="flex:1;height:560px;border-radius:12px;background:#1B2F26;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;color:#9DB3A8">@@i:image:40@@<span style="font-size:13px">Vị trí hiển thị ảnh sạp chụp khi nhận hàng</span></div>'
 '<button aria-label="Ảnh sau" style="width:40px;height:40px;border:0;border-radius:20px;background:rgba(255,255,255,.14);color:#fff;display:flex;align-items:center;justify-content:center;flex:none">@@i:right:18@@</button></div>'
 '<div style="display:flex;gap:10px">' + thumb(True) + thumb() + thumb(video=True) + '</div>'
 '<div style="font-size:12px;color:#C3D3CB">Ảnh và video lưu 2 tháng kể từ ngày nhận hàng, video tối đa 200 MB</div></div>\n')
mk('H13-XemAnhVideo.dc.html', 'Xem ảnh và video', 'phieu', DCR, det, 1220, padx='10px', pady='10px', overlay=H13)

# ================= Bo sung sau khi ra soat plan
def pin(label, val=''):
    return '<label style="display:inline-flex;align-items:center;gap:4px"><input type="text" aria-label="%s"%s style="width:92px;height:32px;box-sizing:border-box;text-align:right;border:1px solid #CBD6D0;border-radius:8px;padding:0 8px">đ</label>' % (label, (' value="%s"' % val) if val else ' placeholder="Nhập giá"')
def banner(icon, bg, fg, strong, text, action=''):
    return '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;border-radius:12px;background:%s;color:%s"><span style="display:flex;gap:10px;flex:1 1 480px;line-height:1.45"><span style="display:flex;padding-top:2px">%s</span><span><span style="font-weight:600">%s</span> %s</span></span>%s</div>\n' % (bg, fg, ic(icon, 18), strong, text, action)
STEPS = ['Lưu nháp', 'Chờ sạp nhận hàng', 'Nhận thiếu hàng', 'Đã nhận hàng', 'Hoàn tất']
# --- T05 khi cho sap nhan hang + H14 nhan hang thay
CN = 'PhieuNhap-ChiTiet-ChoNhan.dc.html'
T05C = page('PN-081226-02', 'Sạp B5, gửi 08/12/2026 05:10, 4 dòng hàng của HTX Đơn Dương', btn('Hủy phiếu', 'dout', href='H08-HuyPhieu.dc.html') + btn('Sửa phiếu', 'sec', 'edit', 'PhieuNhap-Sua.dc.html') + btn('Nhận hàng thay', 'pri', 'check', 'H14-NhanHangThay.dc.html'),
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
mk('H16-KhoaNhanVien.dc.html', 'Khóa nhân viên', 'nhanvien', crumb('Danh mục', 'Nhân viên sạp'), T20, overlay=H16)
H17 = modal('Đổi mật khẩu Admin', fld('Mật khẩu hiện tại', tin('Mật khẩu hiện tại', '', '', typ='password'), req=True) + fld('Mật khẩu mới', tin('Mật khẩu mới', '', 'Ít nhất 8 ký tự', typ='password'), req=True) + fld('Nhập lại mật khẩu mới', tin('Nhập lại mật khẩu mới', '', '', typ='password'), req=True)
 + note('Sau khi đổi, các máy khác đang đăng nhập tài khoản Admin phải đăng nhập lại.'), foot('Đổi mật khẩu'), 460)
mk('H17-DoiMatKhauAdmin.dc.html', 'Đổi mật khẩu Admin', 'caidat', crumb('Hệ thống', 'Cài đặt'), T25, overlay=H17)

exec(io.open('_states12.py', encoding='utf-8').read())
exec(io.open('_nvdm13.py', encoding='utf-8').read())
exec(io.open('_confirm11.py', encoding='utf-8').read())
# ================= ghi tep va canvas
VOID = set(['meta', 'link', 'input', 'br', 'path', 'rect', 'circle', 'polyline', 'polygon'])
for fn, (v, h, title) in OUT.items():
    io.open('project/' + fn, 'w', encoding='utf-8').write(v)
    bad = []
    for tag in sorted(set(re.findall(r'<([a-zA-Z][\w-]*)', v))):
        if tag in VOID: continue
        o = len(re.findall(r'<%s[\s>]' % tag, v)); c = v.count('</%s>' % tag)
        if o != c: bad.append((tag, o, c))
    if bad or '·' in v or re.search(r'href="[^"#]+\.dc\.html"', v) is None and fn != 'DangNhap.dc.html':
        print('CHECK', fn, bad, 'middot' if '·' in v else '')
links = set(re.findall(r'href="([^"#]+\.dc\.html)"', ''.join(v for v, h, t in OUT.values())))
print('missing links:', sorted(l for l in links if l not in OUT))
ROWS = [
 ('Tổng quan và nhập hàng', [('Main.dc.html', 'T02 Tổng quan'), ('PhieuNhap-DanhSach.dc.html', 'T03 Danh sách phiếu nhập hàng'), ('PhieuNhap-Tao.dc.html', 'T04 Tạo phiếu nhập hàng'), ('PhieuNhap-ChiTiet.dc.html', 'T05 Chi tiết phiếu nhập hàng'), ('PhieuNhap-ChiTiet-NhanThieu.dc.html', 'T05 Chi tiết phiếu, khi sạp nhận thiếu hàng'),
   ('N04-LichSuThayDoi.dc.html', 'N04 Lịch sử thay đổi'), ('H06-XacNhanThieuHang.dc.html', 'H06 Xác nhận phiếu thiếu hàng'), ('H07-HoanTatPhieu.dc.html', 'H07 Hoàn tất phiếu'), ('H08-HuyPhieu.dc.html', 'H08 Hủy phiếu'), ('H13-XemAnhVideo.dc.html', 'H13 Xem ảnh và video'), ('PhieuNhap-ChiTiet-ChoNhan.dc.html', 'T05 Chi tiết phiếu, khi chờ sạp nhận hàng'), ('H14-NhanHangThay.dc.html', 'H14 Nhận hàng thay sạp'), ('PhieuNhap-ChiTiet-HoanTat.dc.html', 'T05 Chi tiết phiếu, khi đã hoàn tất'), ('TonKho-DaChot.dc.html', 'T06 Tồn kho, thẻ Tồn đã chốt theo ngày'), ('CongNoNCC-DaTra.dc.html', 'T14 Công nợ nhà cung cấp, thẻ Đã trả'), ('ThongBao-DaGui.dc.html', 'T23 Thông báo, thẻ Thông báo chung đã gửi'), ('H15-NgungSap.dc.html', 'H15 Ngừng sạp'), ('H16-KhoaNhanVien.dc.html', 'H16 Khóa nhân viên'), ('H17-DoiMatKhauAdmin.dc.html', 'H17 Đổi mật khẩu Admin'), ('Main-TimKiem.dc.html', 'Thanh trên: ô tìm kiếm chức năng'), ('Main-ThongBao.dc.html', 'Thanh trên: bảng thông báo'), ('Main-TaoMoi.dc.html', 'Thanh trên: menu Tạo mới'), ('XacNhan-DanhSach.dc.html', 'Danh sách hộp thoại xác nhận'), ('H18-KhachSi.dc.html', 'H18 Thêm khách sỉ'), ('PhieuNhap-Sua.dc.html', 'T04 Sửa phiếu nhập hàng'), ('PhieuNhap-ChiTiet-Huy.dc.html', 'T05 Chi tiết phiếu, khi đã hủy'), ('H18-KhachSi-Sua.dc.html', 'H18 Sửa và ngừng khách sỉ'), ('TT-KhongCoKetQua.dc.html', 'Danh sách không có kết quả'), ('TT-ChuaCoDuLieu.dc.html', 'Chưa có dữ liệu'), ('TT-DangTai.dc.html', 'Đang tải'), ('TT-LoiTaiDuLieu.dc.html', 'Mất mạng, lỗi tải dữ liệu'), ('TT-LoiNhapLieu.dc.html', 'Lỗi nhập liệu trên form'), ('TT-LoiHopThoai.dc.html', 'Lỗi nhập liệu trong hộp thoại')]),
 ('Kho', [('TonKho.dc.html', 'T06 Tồn kho'), ('N01-ChiTietLo.dc.html', 'N01 Chi tiết lô'), ('DieuChinhTon.dc.html', 'T07 Điều chỉnh tồn'), ('H05-TaoDieuChinhTon.dc.html', 'H05 Tạo điều chỉnh tồn')]),
 ('Hoạt động của sạp', [('DonBan.dc.html', 'T08 Đơn bán'), ('N02-ChiTietDon.dc.html', 'N02 Chi tiết đơn bán'), ('TraHang.dc.html', 'T09 Khách trả hàng'), ('Ca.dc.html', 'T10 Ca và chốt ca'), ('Ca-ChiTiet.dc.html', 'T11 Chi tiết ca'), ('H11-ChotCaThay.dc.html', 'H11 Chốt ca thay')]),
 ('Công nợ', [('CongNoKhach.dc.html', 'T12 Công nợ khách của sạp'), ('SoNoKhach.dc.html', 'T13 Sổ nợ một khách'), ('CongNoNCC.dc.html', 'T14 Công nợ nhà cung cấp'), ('H09-DanhDauDaTra.dc.html', 'H09 Đánh dấu đã trả nhà cung cấp'), ('H10-BoDanhDauDaTra.dc.html', 'H10 Bỏ đánh dấu đã trả')]),
 ('Báo cáo', [('BC-LoiNhuanDauMoi.dc.html', 'T15 Lợi nhuận đầu mối'), ('BC-DoanhThuSap.dc.html', 'T16 Doanh thu và lợi nhuận sạp'), ('BC-LoiNhuanLo.dc.html', 'T17 Lợi nhuận theo lô'), ('BC-HaoHut.dc.html', 'T18 Hao hụt')]),
 ('Danh mục', [('DM-Sap.dc.html', 'T19 Sạp'), ('H01-ThemSap.dc.html', 'H01 Thêm và sửa sạp'), ('DM-NhanVien.dc.html', 'T20 Nhân viên sạp'), ('H02-ThemNhanVien.dc.html', 'H02 Thêm và sửa nhân viên'), ('H03-DatLaiMatKhau.dc.html', 'H03 Đặt lại mật khẩu nhân viên'),
   ('DM-SanPham.dc.html', 'T21 Sản phẩm'), ('N03-SuaSanPham.dc.html', 'N03 Thêm và sửa sản phẩm'), ('DM-NhaCungCap.dc.html', 'T22 Nhà cung cấp'), ('H04-ThemNhaCungCap.dc.html', 'H04 Thêm và sửa nhà cung cấp')]),
 ('Hệ thống và đăng nhập', [('ThongBao.dc.html', 'T23 Thông báo'), ('H12-SoanThongBao.dc.html', 'H12 Soạn thông báo chung'), ('NhatKy.dc.html', 'T24 Nhật ký thao tác'), ('CaiDat.dc.html', 'T25 Cài đặt'), ('DangNhap.dc.html', 'T01 Đăng nhập'), ('NV-DauMoi.dc.html', 'T26 Nhân viên đầu mối'), ('H19-ThemNVDauMoi.dc.html', 'H19 Thêm nhân viên đầu mối'), ('H20-DatLaiMatKhauNVDauMoi.dc.html', 'H20 Đặt lại mật khẩu nhân viên đầu mối'), ('H21-KhoaNVDauMoi.dc.html', 'H21 Khóa nhân viên đầu mối'), ('NV-PhanQuyen.dc.html', 'T27 Phân quyền nhân viên đầu mối'), ('NV-GocNhin.dc.html', 'T28 Phiếu nhập hàng khi nhân viên bị giới hạn quyền'), ('TT-KhongCoQuyen.dc.html', 'Trạng thái: không có quyền xem')]),
]
c = json.load(io.open('project/canvas.json', encoding='utf-8'))
boards, order, notes, y = {}, [], {}, 0
for i, (name, items) in enumerate(ROWS):
    x, mh = 0, 0
    for fn, title in items:
        h = OUT[fn][1]
        boards[fn] = {'x': x, 'y': y, 'w': 1440, 'h': h, 'title': title, 'expand': 'fill', 'is_interactive': True}
        order.append(fn); x += 1520; mh = max(mh, h)
    notes['nhom-%d' % i] = {'x': 0, 'y': y - 300, 'text': name, 'kind': 'title1', 'maxW': 6000}
    y += mh + 520
notes['ghi-chu'] = {'x': 3040, 'y': -330, 'w': 560, 'text': 'Đủ 42 màn hình: 25 trang (T), 4 ngăn kéo (N), 13 hộp thoại (H). Số liệu, tên sạp, tên người và tên nhà cung cấp là dữ liệu minh họa. Ngăn kéo và hộp thoại được vẽ phủ lên trang mà chúng mở ra.'}
assert set(boards) == set(OUT), set(OUT) ^ set(boards)
c.update(boards=boards, order=order, notes=notes)
json.dump(c, io.open('project/canvas.json', 'w', encoding='utf-8'), ensure_ascii=False)
print(len(OUT), 'boards', sum(len(v) for v, h, t in OUT.values()), 'chars; canvas rows y:', sorted(set(b['y'] for b in boards.values())))
print('sums', trieu(sum(hub7)), trieu(sum(rev7)), sum(ord7), trieu(sum(sp7)), trieu(sum(cash7)))
