
# ---------------- T04 Tao phieu nhap hang
INP = 'height:34px;box-sizing:border-box;width:100%;min-width:0;border:1px solid #CBD6D0;border-radius:8px;padding:0 10px;background:#fff'
SELB = 'height:34px;width:100%;min-width:0;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;gap:6px;border:1px solid #CBD6D0;border-radius:8px;padding:0 8px 0 10px;background:#fff;color:#14201A;text-align:left'
GRID = 'display:grid;grid-template-columns:28px minmax(130px,1.4fr) minmax(140px,1.6fr) minmax(100px,1fr) 80px 80px 112px 112px minmax(90px,1.1fr) 32px;gap:8px;align-items:center;padding:8px 20px'
LBL = 'display:flex;flex-direction:column;gap:5px;font-size:13px;font-weight:500;color:#3A4741;min-width:0'
def sel(label, text, muted=False):
    return '<button aria-label="%s" style="%s"><span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap%s">%s</span><span style="color:#55635C;display:flex">%s</span></button>' % (label, SELB, ';color:#6B7872' if muted else '', text, ic('down', 14))
def num(label, val, ph=''):
    v = (' value="%s"' % val) if val else ''
    p = (' placeholder="%s"' % ph) if ph else ''
    return '<input type="text" aria-label="%s"%s%s style="%s;text-align:right">' % (label, v, p, INP)
def line(i, sp, ncc, qc, hs, sl, gmd, gv, note):
    return ('<div style="%s;border-top:1px solid #EDF1EF">' % GRID
     + '<span style="font-size:13px;color:#55635C;text-align:center">%d</span>' % i
     + sel('Sản phẩm dòng %d' % i, sp) + sel('Nhà cung cấp dòng %d' % i, ncc) + sel('Quy cách dòng %d' % i, qc)
     + num('Hệ số dòng %d' % i, hs) + num('Số lượng nhập dòng %d' % i, sl) + num('Giá bán mặc định dòng %d' % i, gmd) + num('Giá vốn dòng %d' % i, gv, 'Nhập sau')
     + '<input type="text" aria-label="Ghi chú dòng %d"%s style="%s">' % (i, (' value="%s"' % note) if note else '', INP)
     + '<button aria-label="Xóa dòng %d" style="width:32px;height:32px;border:0;border-radius:8px;background:transparent;color:#6B7872;display:flex;align-items:center;justify-content:center">%s</button>' % (i, ic('trash', 16))
     + '</div>\n')
ICON['trash'] = '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>'
ICON['info'] = '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>'
def opt(name, sub, on=False):
    return '<div style="display:flex;justify-content:space-between;gap:10px;padding:7px 10px;border-radius:7px;%s"><span>%s</span><span style="font-size:12px;color:#55635C">%s</span></div>' % ('background:#E6F4EC' if on else '', name, sub)
def scell(label, value, sub):
    return '<div style="flex:1 1 200px;min-width:0;background:#fff;padding:14px 20px"><div style="font-size:13px;color:#55635C">%s</div><div style="font-size:18px;font-weight:600;line-height:1.4">%s</div><div style="font-size:12px;color:#55635C">%s</div></div>\n' % (label, value, sub)
HEAD = ''.join('<span style="%s">%s</span>' % (('text-align:right' if r else ''), t) for t, r in [('', 0), ('Sản phẩm', 0), ('Nhà cung cấp', 0), ('Quy cách', 0), ('Hệ số, kg', 1), ('SL nhập', 1), ('Giá bán mặc định, đ', 1), ('Giá vốn, đ', 1), ('Ghi chú', 0), ('', 0)])
BTN2 = 'height:36px;padding:0 14px;border:1px solid #CBD6D0;border-radius:8px;background:#fff;color:#14201A;font-size:13.5px;font-weight:500'
CREATE = '''<main style="padding:20px 24px 28px;display:flex;flex-direction:column;gap:16px">
<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px">
<div><div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px"><h1 style="margin:0;font-size:20px;font-weight:600;line-height:1.3;color:#14201A">Tạo phiếu nhập hàng</h1><span style="font-size:12px;font-weight:600;border-radius:6px;padding:2px 8px;background:#EEF2F0;color:#3A4741">Lưu nháp</span></div><div style="font-size:13px;color:#55635C">PN-081226-04, tự lưu lúc 13:52</div></div>
<div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
<a href="PhieuNhap-DanhSach.dc.html" style="height:36px;display:flex;align-items:center;padding:0 12px;font-size:13.5px;font-weight:500;color:#3A4741">Hủy phiếu</a>
<button style="''' + BTN2 + '''">Lưu nháp</button>
<button style="height:36px;padding:0 16px;border:0;border-radius:8px;background:#0D8558;color:#fff;font-size:13.5px;font-weight:600">Gửi cho sạp</button>
</div>
</div>
<section style="''' + PANEL + ''';padding:16px 20px;display:flex;flex-wrap:wrap;gap:16px">
<div style="''' + LBL + ''';flex:1 1 220px;max-width:300px"><span>Sạp nhận <span style="color:#B42318">*</span></span><button aria-label="Chọn sạp nhận" style="''' + SELB + ''';padding-left:6px"><span style="display:flex;align-items:center;gap:8px"><span style="width:22px;height:22px;border-radius:6px;background:#E6F4EC;color:#0B6B47;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center">C3</span>Sạp C3</span><span style="color:#55635C;display:flex">@@i:down:14@@</span></button></div>
<div style="''' + LBL + ''';flex:1 1 180px;max-width:220px"><span>Ngày nhập <span style="color:#B42318">*</span></span><button aria-label="Chọn ngày nhập" style="''' + SELB + '''"><span>08/12/2026</span><span style="color:#55635C;display:flex">@@i:calendar:14@@</span></button></div>
<label style="''' + LBL + ''';flex:2 1 320px">Ghi chú cho sạp<input type="text" value="Hàng về khoảng 21 giờ, xe anh Sáu" style="''' + INP + ''';font-weight:400"></label>
</section>
<section style="''' + PANEL + '''">
<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:14px 20px"><div style="display:flex;align-items:baseline;gap:10px"><h2 style="''' + H2 + '''">Hàng trong phiếu</h2><span style="font-size:12px;color:#55635C">4 dòng đã nhập, 1 dòng đang nhập</span></div><span style="font-size:12px;color:#55635C">Tab sang ô kế, Enter thêm dòng mới</span></div>
<div style="''' + GRID + ''';padding-top:9px;padding-bottom:9px;background:#F7F9F8;border-top:1px solid #EDF1EF;font-size:12px;font-weight:500;color:#55635C">''' + HEAD + '''</div>
''' + line(1, 'Su su', 'Vườn rau Lạc Dương', 'Bịch 10 kg', '10', '60', '95.000', '70.000', '') + line(2, 'Cà tím', 'Vườn rau Lạc Dương', 'Thùng 20 kg', '19,5', '25', '340.000', '270.000', 'Thùng nhẹ hơn mọi lần') + line(3, 'Bắp cải', 'HTX Đơn Dương', 'Ký', '1', '350', '12.000', '', 'Hàng loại 1') + line(4, 'Cà rốt', 'HTX Đơn Dương', 'Bịch 10 kg', '10', '40', '160.000', '', '') + '''<div style="''' + GRID + ''';border-top:1px solid #EDF1EF;background:#F1F8F4">
<span style="font-size:13px;color:#55635C;text-align:center">5</span>
<div style="position:relative;min-width:0">
<button onClick="{{toggle}}" aria-label="Sản phẩm dòng 5" style="''' + SELB + ''';border-color:#0D8558;box-shadow:0 0 0 3px #D5EFE2"><span style="color:#6B7872">Chọn sản phẩm</span><span style="color:#55635C;display:flex">@@i:down:14@@</span></button>
<sc-if value="{{open}}" hint-placeholder-val="{{false}}">
<div style="position:absolute;top:40px;left:0;width:300px;z-index:20;background:#fff;border:1px solid #DFE6E2;border-radius:12px;box-shadow:0 16px 40px rgba(16,41,31,.18);padding:8px;display:flex;flex-direction:column;gap:2px">
<input type="text" aria-label="Tìm sản phẩm" value="ca" style="''' + INP + ''';margin-bottom:4px">
''' + opt('Cà tím', 'Thùng 20 kg, Ký', True) + opt('Cà rốt', 'Bịch 10 kg') + opt('Cà chua', 'Thùng 25 kg') + '''<div style="padding:6px 10px 2px;font-size:12px;color:#55635C">Gõ không dấu vẫn tìm được</div>
</div>
</sc-if>
</div>
''' + sel('Nhà cung cấp dòng 5', 'Chọn nhà cung cấp', True) + sel('Quy cách dòng 5', 'Chọn quy cách', True) + num('Hệ số dòng 5', '') + num('Số lượng nhập dòng 5', '') + num('Giá bán mặc định dòng 5', '') + num('Giá vốn dòng 5', '', 'Nhập sau') + '''<input type="text" aria-label="Ghi chú dòng 5" style="''' + INP + '''">
<span></span>
</div>
<div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:12px 20px;border-top:1px solid #EDF1EF">
<button style="''' + BTN2 + ''';height:34px;display:flex;align-items:center;gap:6px;padding:0 12px 0 8px">@@i:plus:16@@Thêm dòng</button>
<span style="display:flex;align-items:center;gap:6px;font-size:12px;color:#55635C">@@i:info:14@@Mỗi cặp sản phẩm và nhà cung cấp chỉ nhập một dòng. Giá báo do sạp nhập sau khi bán, giá vốn có thể bổ sung sau.</span>
</div>
</section>
<div style="display:flex;flex-wrap:wrap;gap:1px;background:#E6ECE8;border:1px solid #DFE6E2;border-radius:12px;overflow:hidden">
''' + scell('Số dòng hàng', '4 dòng', '4 sản phẩm khác nhau') + scell('Nhà cung cấp', '2', 'Vườn rau Lạc Dương, HTX Đơn Dương') + scell('Tổng quy đổi', '1.837,5 kg', 'theo hệ số của từng dòng') + scell('Giá vốn tạm tính', '10.950.000đ', '2 trên 4 dòng đã có giá vốn') + '''</div>
</main>'''

SHELL = SHELL.replace('<a href="#" style="height:36px;box-sizing:border-box;display:flex;align-items:center;gap:6px;padding:0 14px 0 10px;border-radius:8px;background:#0D8558', '<a href="PhieuNhap-Tao.dc.html" style="height:36px;box-sizing:border-box;display:flex;align-items:center;gap:6px;padding:0 14px 0 10px;border-radius:8px;background:#0D8558')
assert 'href="PhieuNhap-Tao.dc.html"' in SHELL

SEP = '<span style="color:#A9B4AE">/</span>'
B = 'font-weight:600;color:#14201A'
CR = '<span>Nhập hàng</span>%s<a href="PhieuNhap-DanhSach.dc.html">Phiếu nhập hàng</a>%s<span style="%s">%s</span>'
logic = io.open('_dash2_logic.js', encoding='utf-8').read()
toggle = "renderVals() {\nconst st = this.state || {};\nconst open = st.open === undefined ? %s : st.open;\nreturn { open: open, toggle: () => this.setState({ open: !open }) };\n}"
empty = "renderVals() {\nreturn {};\n}"
lst = io.open('_list2_main.html', encoding='utf-8').read()
det = io.open('_detail2_main.html', encoding='utf-8').read()
HD = 1520
files = {
 'Main.dc.html': build('light', 'Tổng quan', 'home', '<span style="%s">Tổng quan</span>' % B, DASH, HD, logic, '12px', '10px'),
 'PhieuNhap-DanhSach.dc.html': build('light', 'Danh sách phiếu nhập hàng', 'phieu', '<span>Nhập hàng</span>%s<span style="%s">Phiếu nhập hàng</span>' % (SEP, B), lst, 1160, toggle % 'true', '14px', '13px'),
 'PhieuNhap-Tao.dc.html': build('light', 'Tạo phiếu nhập hàng', 'phieu', CR % (SEP, SEP, B, 'Tạo phiếu'), CREATE, 1160, toggle % 'false', '12px', '10px'),
 'PhieuNhap-ChiTiet.dc.html': build('light', 'Chi tiết phiếu nhập hàng', 'phieu', CR % (SEP, SEP, B, 'PN-071226-03'), det, 1220, empty, '10px', '10px'),
}
VOID = set(['meta', 'link', 'input', 'br', 'path', 'rect', 'circle', 'polyline', 'polygon'])
for k, v in files.items():
    io.open('project/' + k, 'w', encoding='utf-8').write(v)
    bad = []
    for tag in sorted(set(re.findall(r'<([a-zA-Z][\w-]*)', v))):
        if tag in VOID: continue
        o = len(re.findall(r'<%s[\s>]' % tag, v)); c = v.count('</%s>' % tag)
        if o != c: bad.append((tag, o, c))
    print(k, len(v), 'UNBALANCED %s' % bad if bad else 'balanced', 'middot' if '·' in v else '')
c = json.load(io.open('project/canvas.json', encoding='utf-8'))
old = c['boards']
def board(x, h, title):
    return {'x': x, 'y': 0, 'w': 1440, 'h': h, 'title': title, 'expand': 'fill', 'is_interactive': True}
c['boards'] = {
 'Main.dc.html': board(0, HD, 'T02 Tổng quan'),
 'PhieuNhap-DanhSach.dc.html': board(1520, 1160, 'T03 Danh sách phiếu nhập hàng'),
 'PhieuNhap-Tao.dc.html': board(3040, 1160, 'T04 Tạo phiếu nhập hàng'),
 'PhieuNhap-ChiTiet.dc.html': board(4560, 1220, 'T05 Chi tiết phiếu nhập hàng'),
}
c['order'] = list(c['boards'].keys())
c['notes']['tieu-de'].update(text='Mẫu giao diện CRM: phong cách đã duyệt, thanh bên sáng', maxW=6000)
c['notes']['ghi-chu'].update(x=1520, y=1420, w=440)
json.dump(c, io.open('project/canvas.json', 'w', encoding='utf-8'), ensure_ascii=False)
print(json.dumps(c['boards'], ensure_ascii=False))
