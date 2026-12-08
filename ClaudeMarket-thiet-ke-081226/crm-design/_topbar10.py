# ---- thanh tren: tim kiem chuc nang, thong bao, tao moi
DESC = {'NV-DauMoi.dc.html': 'Tài khoản CRM của đầu mối và phân quyền', 'Main.dc.html': 'Việc cần xử lý, doanh thu, lợi nhuận', 'PhieuNhap-DanhSach.dc.html': 'Tạo phiếu, theo dõi nhận hàng, nhập giá', 'TonKho.dc.html': 'Tồn theo sạp và theo lô', 'DieuChinhTon.dc.html': 'Sửa số tồn trên sổ',
 'DonBan.dc.html': 'Đơn bán của các sạp', 'TraHang.dc.html': 'Các lần khách trả hàng', 'Ca.dc.html': 'Ca đang mở, chốt ca thay', 'CongNoKhach.dc.html': 'Khách sỉ nợ từng sạp', 'CongNoNCC.dc.html': 'Khoản phải trả theo phiếu',
 'BC-LoiNhuanDauMoi.dc.html': 'Giá báo trừ giá vốn', 'BC-DoanhThuSap.dc.html': 'Số đơn, doanh thu, lợi nhuận từng sạp', 'BC-LoiNhuanLo.dc.html': 'Đã bán, còn lại, lợi nhuận từng lô', 'BC-HaoHut.dc.html': 'Hao hụt khi chốt ca',
 'DM-Sap.dc.html': 'Thêm, sửa, ngừng sạp', 'DM-NhanVien.dc.html': 'Tài khoản nhân viên sạp', 'DM-SanPham.dc.html': 'Sản phẩm và quy cách', 'DM-NhaCungCap.dc.html': 'Danh sách nhà cung cấp',
 'ThongBao.dc.html': 'Thông báo tới Admin, thông báo chung', 'NhatKy.dc.html': 'Ai làm gì, lúc nào', 'CaiDat.dc.html': 'Giờ chuyển ngày, hạn giá báo, mật khẩu'}
POPBOX = 'display:none;position:absolute;top:46px;right:0;z-index:80;box-sizing:border-box;max-width:calc(100vw - 32px);background:#fff;border:1px solid #DFE6E2;border-radius:14px;box-shadow:0 18px 44px rgba(16,41,31,.20);overflow:hidden;text-align:left'
CAPS = 'font-size:11.5px;font-weight:700;letter-spacing:.06em;color:#3A4741'
SELCSS = 'background:#E9F0EC;box-shadow:inset 3px 0 0 #0D8558'
def sitem(href, icon, title, group, sel=False):
    right = '<span style="font-size:12px;font-weight:600;border-radius:12px;padding:3px 10px;background:#DDF3E6;color:#0B6B47;white-space:nowrap">Đang chọn</span>' if sel else '<span style="color:#55635C;display:flex">@@i:arrow:16@@</span>'
    return ('<a href="%s" style="display:flex;align-items:center;gap:12px;padding:9px 12px;border-radius:10px;color:#14201A;%s"><span style="width:38px;height:38px;border-radius:10px;background:%s;color:#0B6B47;display:flex;align-items:center;justify-content:center;flex:none">@@i:%s:18@@</span>'
            '<span style="flex:1;min-width:0;line-height:1.35"><span style="display:block;font-size:14.5px;font-weight:600">%s</span><span style="display:block;font-size:12.5px;color:#55635C">%s · %s</span></span>%s</a>') % (href, SELCSS if sel else '', '#D5E5DC' if sel else '#EEF2F0', icon, title, group, DESC[href], right)
ICON['arrow'] = '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>'
SEARCH_MENU = ('<div data-menu="search" style="' + POPBOX + ';width:460px">'
 '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 16px;background:#F3F6F4;border-bottom:1px solid #DFE6E2"><span style="' + CAPS + '">CHỨC NĂNG</span><span style="font-size:12px;color:#55635C">Gõ không dấu vẫn tìm được</span></div>'
 '<div data-list="1" style="padding:8px;display:flex;flex-direction:column;gap:2px">' + sitem('TonKho.dc.html', 'package', 'Tồn kho', 'Kho', True) + sitem('DieuChinhTon.dc.html', 'sliders', 'Điều chỉnh tồn', 'Kho') + '</div>'
 '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:9px 16px;background:#F7F9F8;border-top:1px solid #DFE6E2;font-size:12px;color:#55635C"><span>↑↓ Chọn · ↵ Mở trang · Esc Đóng</span><span data-count="1">2 kết quả</span></div></div>')
def nitem(href, icon, tone, title, desc, meta):
    bg, fg = {'orange': ('#FFEFE2', '#9A3412'), 'red': ('#FDECEC', '#B42318'), 'amber': ('#FEF3C7', '#92400E')}[tone]
    return ('<a href="%s" style="display:flex;align-items:flex-start;gap:12px;padding:12px 16px;border-top:1px solid #EDF1EF;color:#14201A"><span style="width:36px;height:36px;border-radius:10px;background:%s;color:%s;display:flex;align-items:center;justify-content:center;flex:none">@@i:%s:16@@</span>'
            '<span style="flex:1;min-width:0;line-height:1.4"><span style="display:block;font-size:14px;font-weight:600">%s</span><span style="display:block;font-size:13px;color:#3A4741">%s</span><span style="display:block;font-size:12px;color:#6B7872;margin-top:2px">%s</span></span>'
            '<span aria-label="Chưa đọc" style="width:9px;height:9px;border-radius:5px;background:#0B6B47;flex:none;margin-top:6px"></span></a>') % (href, bg, fg, icon, title, desc, meta)
NOTI_MENU = ('<div data-menu="noti" style="' + POPBOX + ';width:420px">'
 '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 16px;background:#F3F6F4"><span style="display:flex;align-items:center;gap:10px"><span style="font-size:15px;font-weight:600;color:#14201A">Thông báo</span><span style="font-size:12px;font-weight:600;border-radius:12px;padding:2px 10px;background:#FDE3E0;color:#B42318">3 chưa đọc</span></span><button style="border:0;background:transparent;font-size:12.5px;font-weight:500;color:#0B6B47;padding:4px 0">Đánh dấu đã đọc hết</button></div>'
 + nitem('Ca.dc.html', 'store', 'orange', 'Sạp B5 chưa chốt ca ngày 07/12', 'Đã nhắc sạp lúc 07:00, có thể chốt thay', 'Hôm nay 09:00 · Ca và chốt ca')
 + nitem('PhieuNhap-DanhSach.dc.html', 'clock', 'red', 'PN-051226-02 quá hạn giá báo', 'Sạp B5 còn 3 dòng chưa có giá báo', 'Hôm nay 07:00 · Nhập hàng')
 + nitem('PhieuNhap-ChiTiet-NhanThieu.dc.html', 'alert', 'amber', 'Sạp C3 nhận thiếu hàng', 'PN-071226-04 thiếu 2 dòng, chờ xác nhận', 'Hôm qua 22:30 · Nhập hàng')
 + '<div style="display:flex;justify-content:flex-end;padding:10px 16px;background:#F7F9F8;border-top:1px solid #DFE6E2"><a href="ThongBao.dc.html" style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600">Xem tất cả@@i:arrow:14@@</a></div></div>')
def citem(href, icon, title, sub, sel=False):
    return '<a href="%s" style="display:flex;align-items:center;gap:12px;padding:9px 12px;border-radius:10px;color:#14201A;%s"><span style="color:#0B6B47;display:flex;flex:none">@@i:%s:18@@</span><span style="line-height:1.35"><span style="display:block;font-size:14.5px;font-weight:600">%s</span><span style="display:block;font-size:12.5px;color:#55635C">%s</span></span></a>' % (href, SELCSS if sel else '', icon, title, sub)
CREATE_MENU = ('<div data-menu="create" style="' + POPBOX + ';width:300px">'
 '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 16px;background:#F3F6F4;border-bottom:1px solid #DFE6E2"><span style="' + CAPS + '">TẠO MỚI</span><span style="font-size:12px;color:#55635C">8 loại</span></div>'
 '<div style="padding:8px;display:flex;flex-direction:column;gap:2px">'
 + citem('PhieuNhap-Tao.dc.html', 'truck', 'Phiếu nhập hàng', 'Chọn sạp trong biểu mẫu', True) + citem('H05-TaoDieuChinhTon.dc.html', 'sliders', 'Điều chỉnh tồn', 'Sửa số tồn của một lô')
 + citem('N03-SuaSanPham.dc.html', 'tag', 'Sản phẩm', 'Danh mục hàng hóa và quy cách') + citem('H04-ThemNhaCungCap.dc.html', 'building', 'Nhà cung cấp', 'Nơi giao hàng cho các sạp')
 + citem('H18-KhachSi.dc.html', 'users', 'Khách sỉ', 'Tạo thay sạp, hiện trên ứng dụng') + citem('H01-ThemSap.dc.html', 'store', 'Sạp', 'Đại lý nhận hàng về bán') + citem('H02-ThemNhanVien.dc.html', 'user', 'Nhân viên sạp', 'Tài khoản đăng nhập ứng dụng') + citem('H12-SoanThongBao.dc.html', 'send', 'Thông báo chung', 'Gửi tới các sạp')
 + '</div></div>')
def _sw(s, old, new):
    assert s.count(old) == 1, (old[:70], s.count(old))
    return s.replace(old, new)
SHELL = _sw(SHELL, '<label style="margin-left:auto;display:flex;align-items:center;gap:8px;flex:0 1 320px;height:36px;', '<div style="margin-left:auto;position:relative;flex:0 1 340px;min-width:0"><label style="display:flex;align-items:center;gap:8px;height:36px;')
SHELL = _sw(SHELL, 'white-space:nowrap">Ctrl K</span></label>', 'white-space:nowrap">Ctrl K</span></label>' + SEARCH_MENU + '</div>')
SHELL = _sw(SHELL, '<input type="text" aria-label="Tìm kiếm" placeholder="Tìm phiếu, đơn bán, khách, sản phẩm"', '<input type="text" data-q="1" aria-label="Tìm chức năng" placeholder="Tìm chức năng, ví dụ: tồn kho"')
SHELL = _sw(SHELL, '<a href="PhieuNhap-Tao.dc.html" style="height:36px;box-sizing:border-box;display:flex;align-items:center;gap:6px;padding:0 14px 0 10px;border-radius:8px;background:#0D8558;color:#fff;font-size:13.5px;font-weight:600">@@i:plus:16@@Tạo phiếu nhập</a>',
 '<div style="position:relative"><button data-trigger="create" aria-label="Tạo mới" style="height:36px;box-sizing:border-box;display:flex;align-items:center;gap:6px;padding:0 10px;border:0;border-radius:8px;background:#0D8558;color:#fff;font-size:13.5px;font-weight:600">@@i:plus:16@@Tạo mới@@i:down:14@@</button>' + CREATE_MENU + '</div>')
SHELL = _sw(SHELL, '<button aria-label="Thông báo, 3 chưa đọc" style="position:relative;', '<div style="position:relative"><button data-trigger="noti" aria-label="Thông báo, 3 chưa đọc" style="position:relative;')
SHELL = _sw(SHELL, 'text-align:center">3</span></button>', 'text-align:center">3</span></button>' + NOTI_MENU + '</div>')
