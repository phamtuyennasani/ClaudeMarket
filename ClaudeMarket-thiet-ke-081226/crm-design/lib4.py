import math
ICON.update({
 'x': '<path d="M18 6 6 18M6 6l12 12"/>',
 'edit': '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
 'image': '<rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/>',
 'send': '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
 'lock': '<rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
 'left': '<path d="m15 18-6-6 6-6"/>',
 'play': '<path d="m6 3 14 9-14 9Z"/>',
})
ICON['shield'] = '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>'
NAV[:] = [
 (None, [('Tổng quan', 'dashboard', 'Main.dc.html', 'home', None)]),
 ('Nhập hàng', [('Phiếu nhập hàng', 'truck', 'PhieuNhap-DanhSach.dc.html', 'phieu', '4')]),
 ('Kho', [('Tồn kho', 'package', 'TonKho.dc.html', 'tonkho', None), ('Điều chỉnh tồn', 'sliders', 'DieuChinhTon.dc.html', 'dieuchinh', None)]),
 ('Hoạt động của sạp', [('Đơn bán', 'receipt', 'DonBan.dc.html', 'donban', None), ('Khách trả hàng', 'undo', 'TraHang.dc.html', 'trahang', None), ('Ca và chốt ca', 'clock', 'Ca.dc.html', 'ca', '1')]),
 ('Công nợ', [('Khách của sạp', 'users', 'CongNoKhach.dc.html', 'nokhach', None), ('Nhà cung cấp', 'wallet', 'CongNoNCC.dc.html', 'noncc', None)]),
 ('Báo cáo', [('Lợi nhuận đầu mối', 'trending', 'BC-LoiNhuanDauMoi.dc.html', 'bc1', None), ('Doanh thu sạp', 'chart', 'BC-DoanhThuSap.dc.html', 'bc2', None), ('Lợi nhuận theo lô', 'layers', 'BC-LoiNhuanLo.dc.html', 'bc3', None), ('Hao hụt', 'alert', 'BC-HaoHut.dc.html', 'bc4', None)]),
 ('Danh mục', [('Sạp', 'store', 'DM-Sap.dc.html', 'sap', None), ('Nhân viên sạp', 'user', 'DM-NhanVien.dc.html', 'nhanvien', None), ('Sản phẩm', 'tag', 'DM-SanPham.dc.html', 'sanpham', None), ('Nhà cung cấp', 'building', 'DM-NhaCungCap.dc.html', 'ncc', None)]),
 ('Hệ thống', [('Thông báo', 'bell', 'ThongBao.dc.html', 'thongbao', None), ('Nhật ký', 'history', 'NhatKy.dc.html', 'nhatky', None), ('Nhân viên đầu mối', 'shield', 'NV-DauMoi.dc.html', 'nvdm', None), ('Cài đặt', 'cog', 'CaiDat.dc.html', 'caidat', None)]),
]
SHELL = SHELL.replace('</style>', io.open('_anim_css.txt', encoding='utf-8').read() + '</style>')
exec(io.open('_topbar10.py', encoding='utf-8').read())
ROOT0 = '<div style="display:flex;flex-wrap:wrap;min-height:100vh">'
assert SHELL.count(ROOT0) == 1 and SHELL.count('</div>\n</div>\n</x-dc>') == 1
SHELL2 = SHELL.replace(ROOT0, '<div style="position:relative;display:flex;flex-wrap:wrap;min-height:100vh">').replace('</div>\n</div>\n</x-dc>', '</div>\n@@OVERLAY@@</div>\n</x-dc>')
HEAD0 = SHELL[:SHELL.index(ROOT0)]
TAIL0 = SHELL[SHELL.index('</x-dc>'):]
EMPTY = "renderVals() {\nreturn {};\n}"
OUT = {}
SRC = {}
import os
HEIGHTS = json.load(io.open('heights.json', encoding='utf-8')) if os.path.exists('heights.json') else {}
def mk(fn, title, active, crumbs, main, h=1160, logic=None, padx='14px', pady='11px', overlay='', bare=False, pop=''):
    h = HEIGHTS.get(fn, h)
    if not bare: h = max(h, 1180)  # thanh ben co 21 muc va khoi nguoi dung cao 1176
    t = THEME['light']
    o = (HEAD0 + main.strip() + '\n' + TAIL0) if bare else SHELL2.replace('@@NAV@@', nav(t, active, 'Main.dc.html')).replace('@@OVERLAY@@', overlay).replace('@@CRUMBS@@', crumbs).replace('@@MAIN@@', main.strip())
    if not bare and (logic or EMPTY).strip() == EMPTY.strip():
        o = o.replace('<div style="position:relative;display:flex;flex-wrap:wrap;min-height:100vh">', '<div class="enter" style="position:relative;display:flex;flex-wrap:wrap;min-height:100vh">')
    if pop:
        assert o.count('data-menu="%s" style="display:none;' % pop) == 1
        o = o.replace('data-menu="%s" style="display:none;' % pop, 'data-menu="%s" style="display:block;' % pop)
        if pop == 'search':
            o = o.replace('data-q="1" aria-label="Tìm chức năng"', 'data-q="1" value="tồn" aria-label="Tìm chức năng"')
    o = o.replace('<title>@@TITLE@@</title>', '<title>%s</title>' % title)
    for k, v in t.items():
        o = o.replace('@@%s@@' % k, v)
    o = o.replace('@@H@@', str(h)).replace('@@LOGIC@@', (logic or EMPTY).strip()).replace('@@PADX@@', padx).replace('@@PADY@@', pady)
    o = icons(o)
    assert '@@' not in o, (fn, re.findall(r'@@[^@]*@@', o)[:5])
    OUT[fn] = (o, h, title)
    SRC[fn] = dict(title=title, active=active, crumbs=crumbs, main=main, logic=(logic or EMPTY), padx=padx, pady=pady, overlay=overlay, bare=bare, pop=pop)

SEPC = '<span style="color:#A9B4AE">/</span>'
def crumb(*parts):
    o = []
    for i, p in enumerate(parts):
        if i == len(parts) - 1:
            o.append('<span style="font-weight:600;color:#14201A">%s</span>' % p)
        elif isinstance(p, tuple):
            o.append('<a href="%s">%s</a>' % (p[1], p[0]))
        else:
            o.append('<span>%s</span>' % p)
    return SEPC.join(o)

TONE = {'gray': ('#EEF2F0', '#3A4741'), 'blue': ('#E7EFFE', '#1D4ED8'), 'orange': ('#FFEFE2', '#9A3412'), 'teal': ('#DDF4F1', '#0F766E'),
        'green': ('#E6F4EC', '#0B6B47'), 'red': ('#FDECEC', '#B42318'), 'amber': ('#FEF3C7', '#92400E'), 'violet': ('#EFEAFD', '#5B34B8')}
def bdg(text, tone='gray', dot=False):
    bg, fg = TONE[tone]
    d = '<span style="width:6px;height:6px;border-radius:3px;background:currentColor"></span>' if dot else ''
    return '<span style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;border-radius:6px;padding:2px 8px;white-space:nowrap;background:%s;color:%s">%s%s</span>' % (bg, fg, d, text)
def st(code, size=26):
    return '<span style="display:flex;align-items:center;gap:8px"><span style="width:%dpx;height:%dpx;border-radius:7px;background:#E6F4EC;color:#0B6B47;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;flex:none">%s</span>Sạp %s</span>' % (size, size, code, code)
def av(ini, name, sub=''):
    s = ('<span style="display:block;font-size:12px;color:#55635C">%s</span>' % sub) if sub else ''
    return '<span style="display:flex;align-items:center;gap:10px"><span style="width:30px;height:30px;border-radius:15px;background:#EEF2F0;color:#3A4741;font-size:11px;font-weight:600;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="line-height:1.3"><span style="display:block;font-weight:500">%s</span>%s</span></span>' % (ini, name, s)
def two(a, b, bold=True):
    return '<span style="line-height:1.3"><span style="display:block%s">%s</span><span style="display:block;font-size:12px;color:#55635C">%s</span></span>' % (';font-weight:500' if bold else '', a, b)
def mu(t):
    return '<span style="color:#55635C">%s</span>' % t
def lk(text, href='#'):
    return '<a href="%s" style="font-weight:500">%s</a>' % (href, text)
def pos(t):
    return '<span style="color:#0B6B47;font-weight:500">%s</span>' % t
def neg(t):
    return '<span style="color:#B42318;font-weight:500">%s</span>' % t
def btn(text, kind='sec', icon=None, href=None, small=False):
    h = 32 if small else 36
    base = 'height:%dpx;box-sizing:border-box;display:inline-flex;align-items:center;gap:6px;padding:0 %dpx;border-radius:8px;font-size:13.5px;white-space:nowrap;' % (h, 10 if small else 14)
    css = {'sec': 'border:1px solid #CBD6D0;background:#fff;color:#14201A;font-weight:500', 'pri': 'border:0;background:#0D8558;color:#fff;font-weight:600',
           'ghost': 'border:0;background:transparent;color:#0B6B47;font-weight:500', 'danger': 'border:0;background:#B42318;color:#fff;font-weight:600',
           'dout': 'border:1px solid #E8B4AE;background:#fff;color:#B42318;font-weight:500'}[kind]
    i = ic(icon, 16) if icon else ''
    if href:
        return '<a href="%s" style="%s%s">%s%s</a>' % (href, base, css, i, text)
    return '<button style="%s%s">%s%s</button>' % (base, css, i, text)
def ibtn(icon, label):
    return '<button aria-label="%s" style="width:30px;height:30px;border:0;border-radius:7px;background:transparent;color:#55635C;display:inline-flex;align-items:center;justify-content:center">%s</button>' % (label, ic(icon, 16))
def chk(label, on=False):
    return '<input type="checkbox" aria-label="%s"%s>' % (label, ' checked="checked"' if on else '')
def rad(group, text, on=False):
    return '<label style="display:flex;align-items:center;gap:8px;height:34px;font-size:13.5px;font-weight:400;color:#14201A"><input type="radio" name="%s"%s>%s</label>' % (group, ' checked="checked"' if on else '', text)
def table(cols, rows):
    th = ''.join('<th%s>%s</th>' % (' class="r"' if c.startswith('>') else '', c.lstrip('>')) for c in cols)
    trs = []
    for r in rows:
        style = ''
        if isinstance(r, tuple):
            r, style = r
        tds = ''.join('<td%s>%s</td>' % (' class="r"' if cols[i].startswith('>') else '', x) for i, x in enumerate(r))
        trs.append('<tr%s>%s</tr>' % ((' style="%s"' % style) if style else '', tds))
    return '<div style="overflow-x:auto"><table><thead><tr>%s</tr></thead><tbody>\n%s\n</tbody></table></div>\n' % (th, '\n'.join(trs))
def panel(*parts, **kw):
    return '<section style="%s%s">\n%s</section>\n' % (PANEL, kw.get('css', ''), ''.join(parts))
def phead(title, right='', sub=''):
    s = ('<span style="font-size:12px;color:#55635C">%s</span>' % sub) if sub else ''
    return '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:14px 20px"><div style="display:flex;align-items:baseline;gap:10px"><h2 style="%s">%s</h2>%s</div>%s</div>\n' % (H2, title, s, right)
def tabsbar(items):
    o = []
    for name, count, on in items:
        c = 'font-weight:600;color:#0B6B47;box-shadow:inset 0 -2px 0 #0D8558' if on else 'font-weight:500;color:#55635C'
        k = 'background:#E6F4EC;color:#0B6B47' if on else 'background:#EEF2F0;color:#3A4741'
        n = ('<span style="font-size:11px;font-weight:600;border-radius:9px;padding:1px 7px;%s">%s</span>' % (k, count)) if count != '' else ''
        o.append('<button style="height:44px;padding:0 10px;border:0;background:transparent;display:flex;align-items:center;gap:8px;font-size:13.5px;%s">%s%s</button>' % (c, name, n))
    return '<div style="display:flex;flex-wrap:wrap;gap:4px;padding:0 10px;border-bottom:1px solid #EDF1EF">%s</div>\n' % ''.join(o)
FL = 'display:flex;flex-direction:column;gap:4px;font-size:13px;font-weight:500;color:#3A4741;min-width:0'
def fsearch(label, ph, w=240):
    return '<label style="%s;flex:1 1 200px;max-width:%dpx">%s<input type="text" placeholder="%s" style="%s;font-weight:400"></label>' % (FL, w, label, ph, INP)
def fsel(label, value, w=200, icon='down'):
    return '<div style="%s;flex:1 1 160px;max-width:%dpx">%s<button aria-label="%s" style="%s;font-weight:400"><span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">%s</span><span style="color:#55635C;display:flex">%s</span></button></div>' % (FL, w, label, label, SELB, value, ic(icon, 14))
def fdate(label='Khoảng ngày', value='01/12 – 07/12/2026', w=220):
    return fsel(label, value, w, 'calendar')
def fcheck(text):
    return '<label style="display:flex;align-items:center;gap:8px;height:34px;font-size:13.5px">%s%s</label>' % (chk(text), text)
def filt(*c):
    return '<div style="display:flex;flex-wrap:wrap;align-items:flex-end;gap:14px;padding:14px 20px">%s</div>\n' % ''.join(c)
def segc(items, on=0):
    return '<div style="%s">%s</div>' % (SEG, ''.join('<button style="%s;%s">%s</button>' % (SEGB, ('background:#fff;color:#14201A;box-shadow:0 1px 2px rgba(16,41,31,.16)' if i == on else 'background:transparent;color:#55635C'), t) for i, t in enumerate(items)))
def pager(text, pages=3):
    b = 'width:32px;height:32px;border:1px solid #CBD6D0;border-radius:8px;background:#fff;color:#3A4741;display:inline-flex;align-items:center;justify-content:center'
    nums = ''.join('<button style="%s">%d</button>' % ((b.replace('#CBD6D0', '#0D8558').replace('background:#fff', 'background:#E6F4EC').replace('color:#3A4741', 'color:#0B6B47;font-weight:600') if i == 1 else b), i) for i in range(1, pages + 1))
    return '<div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;padding:12px 20px;border-top:1px solid #EDF1EF;color:#55635C;font-size:13px"><span>%s</span><div style="display:flex;gap:6px"><button aria-label="Trang trước" style="%s">%s</button>%s<button aria-label="Trang sau" style="%s">%s</button></div></div>\n' % (text, b, ic('left', 14), nums, b, ic('right', 14))
def kstrip(cells):
    return '<div style="display:flex;flex-wrap:wrap;gap:1px;background:#E6ECE8;border:1px solid #DFE6E2;border-radius:12px;overflow:hidden">\n%s</div>\n' % ''.join(scell(*c) for c in cells)
def page(title, sub, actions, *body, **kw):
    b = kw.get('badge', '')
    return ('<main style="padding:20px 24px 28px;display:flex;flex-direction:column;gap:16px">\n<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px">'
            '<div><div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px"><h1 style="margin:0;font-size:20px;font-weight:600;line-height:1.3;color:#14201A">%s</h1>%s</div><div style="font-size:13px;color:#55635C">%s</div></div>'
            '<div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">%s</div></div>\n%s</main>') % (title, b, sub, actions, ''.join(body))
# ---- form pieces
def fld(label, ctrl, hint='', req=False, basis='100%'):
    r = ' <span style="color:#B42318">*</span>' if req else ''
    h = ('<span style="font-size:12px;font-weight:400;color:#55635C">%s</span>' % hint) if hint else ''
    return '<div style="%s;flex:1 1 %s"><span>%s%s</span>%s%s</div>' % (FL, basis, label, r, ctrl, h)
def tin(label, value='', ph='', right=False, typ='text'):
    return '<input type="%s" aria-label="%s"%s%s style="%s;font-weight:400%s">' % (typ, label, (' value="%s"' % value) if value else '', (' placeholder="%s"' % ph) if ph else '', INP, ';text-align:right' if right else '')
def tarea(label, value='', ph='', h=76):
    return '<div role="textbox" aria-label="%s" style="min-height:%dpx;box-sizing:border-box;border:1px solid #CBD6D0;border-radius:8px;padding:8px 10px;background:#fff;font-weight:400;font-size:14px;color:%s">%s</div>' % (label, h, '#14201A' if value else '#6B7872', value or ph)
def frow(*f):
    return '<div style="display:flex;flex-wrap:wrap;gap:14px">%s</div>' % ''.join(f)
def note(text, tone='info'):
    bg, fg, icn = {'info': ('#F1F8F4', '#2F4A3D', 'info'), 'warn': ('#FFF4E0', '#7A4A00', 'alert'), 'red': ('#FDECEC', '#8F1D14', 'alert')}[tone]
    return '<div style="display:flex;gap:8px;padding:10px 12px;border-radius:8px;background:%s;color:%s;font-size:13px;line-height:1.45"><span style="display:flex;padding-top:2px">%s</span><span>%s</span></div>' % (bg, fg, ic(icn, 14), text)
def kv(rows):
    return '<div style="display:flex;flex-direction:column;border:1px solid #EDF1EF;border-radius:10px">%s</div>' % ''.join('<div style="display:flex;justify-content:space-between;gap:12px;padding:9px 12px;%sfont-size:13.5px"><span style="color:#55635C">%s</span><span style="font-weight:500;text-align:right">%s</span></div>' % ('' if i == 0 else 'border-top:1px solid #EDF1EF;', a, b) for i, (a, b) in enumerate(rows))
XBTN = '<button aria-label="Đóng" style="width:30px;height:30px;border:0;border-radius:7px;background:transparent;color:#55635C;display:flex;align-items:center;justify-content:center;flex:none">@@i:x:16@@</button>'
def modal(title, body, foot, w=520, sub='', top=150):
    s = ('<div style="font-size:13px;color:#55635C;margin-top:2px">%s</div>' % sub) if sub else ''
    m = ('<div role="dialog" data-kind="modal" aria-label="%s" style="width:%dpx;max-width:calc(100%% - 48px);background:#fff;border-radius:14px;box-shadow:0 24px 64px rgba(16,41,31,.32);display:flex;flex-direction:column">'
         '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:18px 20px 0"><div><h2 style="margin:0;font-size:17px;font-weight:600;color:#14201A">%s</h2>%s</div>%s</div>'
         '<div style="padding:16px 20px;display:flex;flex-direction:column;gap:14px">%s</div>'
         '<div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;padding:14px 20px;border-top:1px solid #EDF1EF">%s</div></div>') % (title, w, title, s, XBTN, body, foot)
    return '<div data-kind="backdrop" style="position:absolute;inset:0;z-index:60;background:rgba(16,41,31,.5);display:flex;justify-content:center;align-items:flex-start;padding-top:%dpx">%s</div>\n' % (top, m)
def drawer(title, sub, body, foot='', w=580):
    f = ('<div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;padding:14px 20px;border-top:1px solid #EDF1EF">%s</div>' % foot) if foot else ''
    d = ('<div role="dialog" data-kind="drawer" aria-label="%s" style="width:%dpx;max-width:100%%;background:#fff;display:flex;flex-direction:column;box-shadow:-16px 0 48px rgba(16,41,31,.24)">'
         '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:16px 20px;border-bottom:1px solid #EDF1EF"><div><h2 style="margin:0;font-size:17px;font-weight:600;color:#14201A">%s</h2><div style="font-size:13px;color:#55635C;margin-top:2px">%s</div></div>%s</div>'
         '<div style="flex:1;padding:16px 20px;display:flex;flex-direction:column;gap:16px">%s</div>%s</div>') % (title, w, title, sub, XBTN, body, f)
    return '<div data-kind="backdrop" style="position:absolute;inset:0;z-index:60;background:rgba(16,41,31,.5);display:flex;justify-content:flex-end;overflow:hidden">%s</div>\n' % d
def h3(t):
    return '<div style="font-size:13px;font-weight:600;color:#14201A">%s</div>' % t
def tl(items):
    o = []
    for i, (when, text, extra) in enumerate(items):
        line = '' if i == len(items) - 1 else '<span style="flex:1;width:1px;background:#DFE6E2;margin-top:4px"></span>'
        e = ('<span style="display:block;font-size:12px;color:#55635C">%s</span>' % extra) if extra else ''
        o.append('<div style="display:flex;gap:10px"><span style="display:flex;flex-direction:column;align-items:center;flex:none;width:8px;padding-top:6px"><span style="width:8px;height:8px;border-radius:4px;background:#0D8558;flex:none"></span>%s</span><span style="flex:1;min-width:0;padding-bottom:12px;line-height:1.4"><span style="display:block">%s</span>%s<span style="display:block;font-size:12px;color:#6B7872">%s</span></span></div>' % (line, text, e, when))
    return '<div style="font-size:13.5px">%s</div>' % ''.join(o)
# ---- sample numbers shared with the dashboard
SB = [(24.6, 0.128), (21.3, 0.124), (19.8, 0.119), (20.7, 0.121)]
def rev(s, d):
    return SB[s][0] * (1 + 0.14 * math.sin(d * 0.9 + s * 1.7) + 0.09 * math.cos(d * 0.41 + s) + 0.004 * (d - 30))
def hubp(s, d):
    return rev(s, d) * 0.056 * (1 + 0.18 * math.sin(d * 0.7 + s))
def cashv(s, d):
    return rev(s, d) * (0.95 + 0.012 * math.sin(d * 0.5 + s))
def ordn(s, d):
    return int(math.floor(rev(s, d) / 0.59 + 0.5))
def vnd(n):
    return ('{:,}'.format(int(round(n)))).replace(',', '.') + 'đ'
def trieu(v):
    return ('%.1f' % v).replace('.', ',') + ' triệu'
def k1000(v):
    return vnd(round(v * 1000) * 1000)
DAYS7 = list(range(53, 60))
def dlabel(d):
    return '%02d/12/2026' % (d - 52)
