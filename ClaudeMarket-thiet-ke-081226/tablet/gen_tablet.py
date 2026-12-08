# -*- coding: utf-8 -*-
import io, re, json, os
_src = io.open('/home/claude/crm-design/build3.py', encoding='utf-8').read()
exec(_src[:_src.index('THEME = {')])
ICON.update({
 'x': '<path d="M18 6 6 18M6 6l12 12"/>', 'edit': '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
 'lock': '<rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>', 'minus': '<path d="M5 12h14"/>',
 'camera': '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3Z"/><circle cx="12" cy="13" r="3"/>',
 'back': '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>', 'wifi': '<path d="M12 20h.01"/><path d="M8.5 16.4a5 5 0 0 1 7 0"/><path d="M5 12.9a10 10 0 0 1 5.2-2.7"/><path d="M19 12.9a10 10 0 0 0-2-1.5"/><path d="m2 2 20 20"/>',
 'phone': '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2Z"/>',
 'finger': '<path d="M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4"/><path d="M14 13.12c0 2.38 0 6.38-1 8.88"/><path d="M17.29 21.02c.12-.6.43-2.3.5-3.02"/><path d="M2 12a10 10 0 0 1 18-6"/><path d="M2 16h.01"/><path d="M21.8 16c.2-2 .131-5.354 0-6"/><path d="M5 19.5C5.5 18 6 15 6 12a6 6 0 0 1 .34-2"/><path d="M8.65 22c.21-.66.45-1.32.57-2"/><path d="M9 6.8a6 6 0 0 1 9 5.2v2"/>',
 'face': '<path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><path d="M9 9h.01"/><path d="M15 9h.01"/>',
 'del': '<path d="M21 4H8l-7 8 7 8h13a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Z"/><path d="m18 9-6 6M12 9l6 6"/>', 'trash': '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
})
W, H = 1180, 820
ANIM = io.open('/home/claude/crm-design/_anim_css.txt', encoding='utf-8').read()
CSS = '''body{margin:0;font-family:Inter,system-ui,sans-serif;font-size:15px;line-height:1.45;color:#14201A;background:#DDE5E0;font-variant-numeric:tabular-nums}
a{color:#0B6B47;text-decoration:none}
table{width:100%;border-collapse:collapse}
th{font-size:12.5px;font-weight:500;color:#55635C;text-align:left;padding:10px 12px;background:#F7F9F8;border-bottom:1px solid #EDF1EF;white-space:nowrap}
td{padding:13px 12px;border-bottom:1px solid #EDF1EF}
th:first-child,td:first-child{padding-left:20px}th:last-child,td:last-child{padding-right:20px}
tbody tr:last-child td{border-bottom:0}
.r{text-align:right}
button{font:inherit;cursor:pointer}
input{font:inherit;color:#14201A}
button:focus-visible,a:focus-visible,input:focus-visible{outline:2px solid #0D8558;outline-offset:2px}
''' + ANIM + '''
.bio::before{content:"";position:absolute;inset:-10px;border-radius:50%;border:2px solid #0D8558;opacity:0;animation:bio-ring 1.8s ease-out infinite}
@keyframes bio-ring{0%{transform:scale(.86);opacity:.6}100%{transform:scale(1.18);opacity:0}}
.spin{animation:sp-rot .8s linear infinite}
@keyframes sp-rot{to{transform:rotate(360deg)}}
'''
B = lambda t: '<span style="font-weight:600">%s</span>' % t
mu = lambda t: '<span style="color:#55635C">%s</span>' % t
pos = lambda t: '<span style="color:#0B6B47;font-weight:600">%s</span>' % t
neg = lambda t: '<span style="color:#B42318;font-weight:600">%s</span>' % t
TONE = {'gray': ('#EEF2F0', '#3A4741'), 'blue': ('#E7EFFE', '#1D4ED8'), 'orange': ('#FFEFE2', '#9A3412'), 'teal': ('#DDF4F1', '#0F766E'), 'green': ('#E6F4EC', '#0B6B47'), 'red': ('#FDECEC', '#B42318'), 'amber': ('#FEF3C7', '#92400E'), 'violet': ('#EFEAFD', '#5B34B8')}
def bdg(t, tone='gray', dot=False):
    bg, fg = TONE[tone]
    d = '<span style="width:7px;height:7px;border-radius:4px;background:currentColor"></span>' if dot else ''
    return '<span style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;border-radius:7px;padding:3px 10px;white-space:nowrap;background:%s;color:%s">%s%s</span>' % (bg, fg, d, t)
KCSS = {'pri': 'border:0;background:#0D8558;color:#fff;font-weight:600', 'sec': 'border:1px solid #CBD6D0;background:#fff;color:#14201A;font-weight:500', 'ghost': 'border:0;background:transparent;color:#0B6B47;font-weight:600',
        'danger': 'border:0;background:#B42318;color:#fff;font-weight:600', 'dout': 'border:1px solid #E8B4AE;background:#fff;color:#B42318;font-weight:500', 'soft': 'border:0;background:#E6F4EC;color:#0B6B47;font-weight:600'}
def btn(text, kind='sec', icon=None, href=None, h=48, grow=False):
    st = 'height:%dpx;box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:0 %dpx;border-radius:%dpx;font-size:%spx;white-space:nowrap;%s%s' % (h, 18 if h >= 48 else 14, 12 if h >= 48 else 10, '15.5' if h >= 48 else '14', KCSS[kind], ';flex:1' if grow else '')
    i = ic(icon, 20 if h >= 48 else 18) if icon else ''
    return ('<a href="%s" style="%s">%s%s</a>' % (href, st, i, text)) if href else ('<button style="%s">%s%s</button>' % (st, i, text))
CARD = 'background:#fff;border:1px solid #DFE6E2;border-radius:14px'
def card(html, css=''):
    return '<section style="%s;%s">%s</section>\n' % (CARD, css, html)
def chead(title, right='', sub=''):
    s = ('<span style="font-size:13px;color:#55635C">%s</span>' % sub) if sub else ''
    return '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 20px"><div style="display:flex;align-items:baseline;gap:10px"><h2 style="margin:0;font-size:16.5px;font-weight:600">%s</h2>%s</div>%s</div>' % (title, s, right)
def table(cols, rows):
    th = ''.join('<th%s>%s</th>' % (' class="r"' if c.startswith('>') else '', c.lstrip('>')) for c in cols)
    trs = []
    for r in rows:
        style = ''
        if isinstance(r, tuple): r, style = r
        trs.append('<tr%s>%s</tr>' % ((' style="%s"' % style) if style else '', ''.join('<td%s>%s</td>' % (' class="r"' if cols[i].startswith('>') else '', x) for i, x in enumerate(r))))
    return '<table><thead><tr>%s</tr></thead><tbody>\n%s\n</tbody></table>\n' % (th, '\n'.join(trs))
def two(a, b):
    return '<span style="line-height:1.3"><span style="display:block;font-weight:600">%s</span><span style="display:block;font-size:12.5px;color:#55635C">%s</span></span>' % (a, b)
def kpis(cells):
    return '<div style="display:flex;gap:1px;background:#E6ECE8;border:1px solid #DFE6E2;border-radius:14px;overflow:hidden">%s</div>\n' % ''.join('<div style="flex:1;min-width:0;box-sizing:border-box;background:#fff;padding:14px 18px"><div style="font-size:13px;color:#55635C">%s</div><div style="font-size:22px;font-weight:600;line-height:1.35;white-space:nowrap">%s</div><div style="font-size:12.5px;color:#55635C">%s</div></div>' % c for c in cells)
INP = 'height:48px;box-sizing:border-box;width:100%;min-width:0;border:1px solid #CBD6D0;border-radius:12px;padding:0 14px;background:#fff;font-size:16px'
def tin(label, val='', ph='', right=False, w=None, h=48, typ='text'):
    st = INP.replace('height:48px', 'height:%dpx' % h) + (';text-align:right' if right else '') + ((';width:%dpx' % w) if w else '')
    return '<input type="%s" aria-label="%s"%s%s style="%s">' % (typ, label, (' value="%s"' % val) if val else '', (' placeholder="%s"' % ph) if ph else '', st)
def fld(label, ctrl, hint=''):
    return '<div style="display:flex;flex-direction:column;gap:6px;flex:1;min-width:0"><span style="font-size:13.5px;font-weight:500;color:#3A4741">%s</span>%s%s</div>' % (label, ctrl, ('<span style="font-size:12.5px;color:#55635C">%s</span>' % hint) if hint else '')
def note(text, tone='info'):
    bg, fg, icn = {'info': ('#F1F8F4', '#2F4A3D', 'info'), 'warn': ('#FFF4E0', '#7A4A00', 'alert'), 'red': ('#FDECEC', '#8F1D14', 'alert'), 'blue': ('#E7EFFE', '#1E3A8A', 'info')}[tone]
    return '<div style="display:flex;gap:10px;padding:12px 14px;border-radius:12px;background:%s;color:%s;font-size:14px;line-height:1.45"><span style="display:flex;padding-top:2px">%s</span><span>%s</span></div>' % (bg, fg, ic(icn, 18), text)
ICON['info'] = '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>'
def kv(rows, big=None):
    return '<div style="display:flex;flex-direction:column;border:1px solid #EDF1EF;border-radius:12px">%s</div>' % ''.join('<div style="display:flex;justify-content:space-between;gap:12px;padding:11px 14px;%s"><span style="color:#55635C">%s</span><span style="font-weight:600;text-align:right%s">%s</span></div>' % ('' if i == 0 else 'border-top:1px solid #EDF1EF', a, ';font-size:19px' if big == i else '', b) for i, (a, b) in enumerate(rows))
def seg(items, on=0):
    return '<div style="display:flex;padding:4px;border-radius:12px;background:#E6ECE8;gap:3px">%s</div>' % ''.join('<button style="flex:1;height:40px;padding:0 14px;border:0;border-radius:9px;font-size:14.5px;font-weight:500;white-space:nowrap;%s">%s</button>' % ('background:#fff;color:#14201A;box-shadow:0 1px 2px rgba(16,41,31,.16)' if i == on else 'background:transparent;color:#55635C', t) for i, t in enumerate(items))
def stepper(val, unit):
    b = 'width:52px;height:52px;border:1px solid #CBD6D0;border-radius:12px;background:#fff;color:#14201A;display:flex;align-items:center;justify-content:center'
    return '<div style="display:flex;align-items:center;gap:10px"><button aria-label="Giảm" style="%s">%s</button><input type="text" aria-label="Số lượng" value="%s" style="width:110px;height:52px;box-sizing:border-box;text-align:center;border:1px solid #0D8558;box-shadow:0 0 0 3px #D5EFE2;border-radius:12px;font-size:22px;font-weight:600"><button aria-label="Tăng" style="%s">%s</button><span style="font-size:15px;color:#55635C">%s</span></div>' % (b, ic('minus', 20), val, b, ic('plus', 20), unit)
def numpad():
    keys = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '000', '0', 'del']
    return '<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px">%s</div>' % ''.join('<button%s style="height:54px;border:1px solid #DFE6E2;border-radius:12px;background:#fff;font-size:20px;font-weight:600;color:#14201A;display:flex;align-items:center;justify-content:center">%s</button>' % ((' aria-label="Xóa số"', ic('del', 22)) if k == 'del' else ('', k)) for k in keys)
def chk(label, on=False, size=26):
    return '<input type="checkbox" aria-label="%s"%s style="width:%dpx;height:%dpx;border-radius:8px">' % (label, ' checked="checked"' if on else '', size, size)
def rad(group, on=False):
    return '<input type="radio" name="%s"%s style="width:24px;height:24px">' % (group, ' checked="checked"' if on else '')
RAIL = [('ban', 'Bán hàng', 'receipt', 'T-BanHang'), ('nhan', 'Nhận hàng', 'truck', 'T-NhanHang'), ('ton', 'Tồn kho', 'package', 'T-TonKho'), ('no', 'Khách nợ', 'users', 'T-KhachNo'), ('ca', 'Ca', 'clock', 'T-Ca'), ('bc', 'Báo cáo', 'chart', 'T-BaoCao')]
RAIL2 = [('tb', 'Thông báo', 'bell', 'T-ThongBao'), ('tk', 'Tài khoản', 'user', 'T-TaiKhoan')]
def rail(active):
    def it(k, label, icon, href, badge=''):
        on = k == active
        return '<a href="%s.dc.html"%s style="position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;height:68px;border-radius:14px;font-size:12px;font-weight:%s;%s">%s<span>%s</span>%s</a>' % (href, ' aria-current="page"' if on else '', '600' if on else '500', 'background:#E6F4EC;color:#0B6B47' if on else 'color:#3A4741', ic(icon, 24), label, badge)
    dot = '<span style="position:absolute;top:8px;right:18px;min-width:18px;height:18px;border-radius:9px;background:#C2410C;color:#fff;font-size:11px;font-weight:700;line-height:18px;text-align:center">%s</span>'
    top = ''.join(it(k, l, i, h, (dot % '1') if k == 'nhan' else '') for k, l, i, h in RAIL)
    bot = ''.join(it(k, l, i, h, (dot % '2') if k == 'tb' else '') for k, l, i, h in RAIL2)
    return ('<nav aria-label="Điều hướng chính" style="flex:none;width:92px;box-sizing:border-box;background:#fff;border-right:1px solid #DFE6E2;padding:12px 8px;display:flex;flex-direction:column;gap:4px">'
            '<div style="display:flex;justify-content:center;padding:2px 0 10px"><span style="width:44px;height:44px;border-radius:13px;background:#0D8558;color:#fff;display:flex;align-items:center;justify-content:center">%s</span></div>%s<div style="margin-top:auto;display:flex;flex-direction:column;gap:4px">%s</div></nav>') % (ic('leaf', 22), top, bot)
def screen(active, title, sub, body, actions='', overlay='', pad='16px 20px 20px', offline=False):
    off = ('<div style="display:flex;align-items:center;gap:10px;padding:10px 20px;background:#8F1D14;color:#fff;font-size:14px;font-weight:500">%s<span style="flex:1">Mất kết nối mạng. Chưa lưu được đơn và các thao tác khác cho tới khi có mạng lại.</span><button style="height:34px;padding:0 14px;border:1px solid rgba(255,255,255,.6);border-radius:9px;background:transparent;color:#fff;font-size:13.5px;font-weight:600">Thử lại</button></div>' % ic('wifi', 18)) if offline else ''
    head = ('<header style="flex:none;height:64px;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:0 20px;background:#fff;border-bottom:1px solid #DFE6E2">'
            '<div style="min-width:0"><h1 style="margin:0;font-size:20px;font-weight:600;line-height:1.25">%s</h1><div style="font-size:13px;color:#55635C;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">%s</div></div>'
            '<div style="display:flex;align-items:center;gap:10px;flex:none">%s<span style="display:flex;align-items:center;gap:8px;height:40px;padding:0 12px;border-radius:10px;background:#F1F8F4;font-size:13.5px;font-weight:500;color:#0B6B47"><span style="width:8px;height:8px;border-radius:4px;background:#19A06C"></span>Ca 08/12 đang mở</span>'
            '<span style="display:flex;align-items:center;gap:8px;height:40px;padding:0 12px 0 6px;border:1px solid #DFE6E2;border-radius:10px;font-size:13.5px"><span style="width:28px;height:28px;border-radius:8px;background:#E6F4EC;color:#0B6B47;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center">A1</span>Trần Thị Mai</span></div></header>') % (title, sub, actions)
    return ('<div class="enter" style="position:relative;width:%dpx;height:%dpx;overflow:hidden;display:flex;background:#F3F6F4;color:#14201A">%s<div style="flex:1;min-width:0;display:flex;flex-direction:column">%s%s<main style="flex:1;min-height:0;box-sizing:border-box;padding:%s;display:flex;flex-direction:column;gap:14px;overflow:hidden">%s</main></div>%s</div>') % (W, H, rail(active), off, head, pad, body, overlay)
XB = lambda href: '<a href="%s.dc.html" aria-label="Đóng" style="width:44px;height:44px;border-radius:12px;color:#55635C;display:flex;align-items:center;justify-content:center;flex:none">%s</a>' % (href, ic('x', 22))
def sheet(title, sub, body, foot, back, w=640, top=70):
    return ('<div data-kind="backdrop" style="position:absolute;inset:0;z-index:60;background:rgba(16,41,31,.5);display:flex;justify-content:center;align-items:flex-start;padding-top:%dpx"><div role="dialog" data-kind="modal" aria-label="%s" style="width:%dpx;max-height:%dpx;background:#fff;border-radius:18px;box-shadow:0 24px 64px rgba(16,41,31,.32);display:flex;flex-direction:column">'
            '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:18px 16px 0 22px"><div><h2 style="margin:0;font-size:19px;font-weight:600">%s</h2><div style="font-size:13.5px;color:#55635C;margin-top:2px">%s</div></div>%s</div>'
            '<div style="padding:14px 22px 18px;display:flex;flex-direction:column;gap:14px;min-height:0">%s</div><div style="display:flex;justify-content:flex-end;gap:10px;padding:14px 22px;border-top:1px solid #EDF1EF">%s</div></div></div>') % (top, title, w, H - top - 20, title, sub, XB(back), body, foot)
def side(title, sub, body, foot, back, w=480):
    return ('<div data-kind="backdrop" style="position:absolute;inset:0;z-index:60;background:rgba(16,41,31,.5);display:flex;justify-content:flex-end;overflow:hidden"><div role="dialog" data-kind="drawer" aria-label="%s" style="width:%dpx;background:#fff;display:flex;flex-direction:column;box-shadow:-16px 0 48px rgba(16,41,31,.24)">'
            '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:18px 14px 14px 22px;border-bottom:1px solid #EDF1EF"><div><h2 style="margin:0;font-size:19px;font-weight:600">%s</h2><div style="font-size:13.5px;color:#55635C;margin-top:2px">%s</div></div>%s</div>'
            '<div style="flex:1;min-height:0;padding:16px 22px;display:flex;flex-direction:column;gap:14px;overflow:hidden">%s</div><div style="display:flex;gap:10px;padding:14px 22px;border-top:1px solid #EDF1EF">%s</div></div></div>') % (title, w, title, sub, XB(back), body, foot)
OUT, ORDER = {}, []
def mk(stem, title, html, group, parent='', after=None):
    OUT[stem] = dict(title=title, html=icons(html), group=group, parent=parent)
    if after: ORDER.insert(ORDER.index(after) + 1, stem)
    else: ORDER.append(stem)
L = lambda s: s + '.dc.html'
vnd = lambda n: ('{:,}'.format(int(n))).replace(',', '.') + 'đ'

# ============ A. Dang nhap
ICON['shield'] = '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>'
AUTH_IMG = '/_blob/627591d1093ec1e6f43efa54f682ca10'
def login(err=False, overlay=''):
    pw = tin('Mật khẩu', '' if err else 'matkhau2026', 'Nhập mật khẩu' if err else '', h=54, typ='password')
    if err: pw = pw.replace('border:1px solid #CBD6D0', 'border:1px solid #0D8558;box-shadow:0 0 0 3px #D5EFE2')
    orl = '<span style="flex:1;height:1px;background:#DFE6E2"></span>'
    photo = ('<div style="flex:none;width:500px;box-sizing:border-box;position:relative;overflow:hidden;border-radius:22px;background:#0B3B29;color:#fff;display:flex;flex-direction:column;justify-content:space-between;padding:30px 34px 28px">'
     '<img data-auth="1" src="' + AUTH_IMG + '" alt="Lối đi giữa các sạp rau củ trong chợ" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover">'
     '<span aria-hidden="true" style="position:absolute;inset:0;background:linear-gradient(180deg,rgba(6,26,18,.64) 0%,rgba(6,26,18,.14) 26%,rgba(6,26,18,.2) 50%,rgba(6,26,18,.88) 100%)"></span>'
     '<div style="position:relative;display:flex;align-items:center;gap:12px"><span style="width:46px;height:46px;border-radius:13px;background:#fff;color:#0B6B47;display:flex;align-items:center;justify-content:center">@@i:leaf:24@@</span><span style="line-height:1.25"><span style="display:block;font-size:18px;font-weight:600">Đầu mối rau củ</span><span style="display:block;font-size:13.5px;color:#E3F4EB">Ứng dụng của sạp</span></span></div>'
     '<div data-in="2" style="position:relative"><div style="font-size:30px;font-weight:600;letter-spacing:-.02em;line-height:1.22">Bán hàng, nhận hàng và chốt ca ngay tại sạp</div><div style="font-size:15px;line-height:1.6;margin-top:12px;color:#E9F5EF">Mọi thao tác cần có mạng. Số liệu của sạp được gửi về đầu mối sau mỗi lần lưu.</div>'
     '<div style="display:flex;align-items:center;gap:10px;margin-top:22px;padding-top:16px;border-top:1px solid rgba(255,255,255,.3);font-size:13.5px;color:#E9F5EF">@@i:shield:20@@<span>Mỗi thao tác ghi theo tài khoản đang đăng nhập trên máy.</span></div></div></div>')
    return ('<div class="enter" style="position:relative;width:%dpx;height:%dpx;box-sizing:border-box;padding:14px;display:flex;gap:14px;background:#fff;overflow:hidden">' % (W, H) + photo
     + '<main style="flex:1;display:flex;align-items:center;justify-content:center"><div data-in="1" style="width:400px;display:flex;flex-direction:column;gap:16px">'
     '<div><h1 style="margin:0;font-size:32px;font-weight:600;letter-spacing:-.02em;line-height:1.2">Đăng nhập</h1><div style="font-size:15px;color:#55635C;margin-top:6px">Dành cho nhân viên sạp</div></div>'
     + (note('Không xác nhận được vân tay hoặc khuôn mặt. Nhập mật khẩu để đăng nhập.', 'red') if err else '')
     + fld('Số điện thoại', tin('Số điện thoại', '0935 555 447', h=54)) + fld('Mật khẩu', pw)
     + '<label style="display:flex;align-items:center;gap:10px;font-size:15px">' + chk('Ghi nhớ', True, 24) + 'Ghi nhớ đăng nhập trên máy này</label>'
     + btn('Đăng nhập', 'pri', href=L('T-BanHang'), h=56)
     + '<div style="display:flex;align-items:center;gap:12px;font-size:13px;color:#6B7872">' + orl + 'hoặc' + orl + '</div>'
     + btn('Thử lại bằng vân tay hoặc khuôn mặt' if err else 'Đăng nhập bằng vân tay hoặc khuôn mặt', 'sec', 'finger', L('DN-SinhTracHoc'), 56)
     + '<div style="font-size:13.5px;color:#55635C;line-height:1.5">Quên mật khẩu thì báo chủ đầu mối để đặt lại. Một tài khoản đăng nhập được trên nhiều máy.</div></div></main>' + overlay + '</div>')
BIO = ('<div data-kind="backdrop" style="position:absolute;inset:0;z-index:60;background:rgba(16,41,31,.5);display:flex;justify-content:center;align-items:center"><div role="dialog" data-kind="modal" aria-label="Xác nhận để đăng nhập" style="width:420px;box-sizing:border-box;background:#fff;border-radius:22px;box-shadow:0 24px 64px rgba(16,41,31,.32);padding:34px 26px 24px;display:flex;flex-direction:column;align-items:center;gap:16px">'
 '<a href="T-BanHang.dc.html" class="bio" aria-label="Đã khớp, vào Bán hàng" style="position:relative;width:96px;height:96px;border-radius:48px;background:#E6F4EC;color:#0B6B47;display:flex;align-items:center;justify-content:center">@@i:finger:46@@</a>'
 '<div style="text-align:center"><h2 style="margin:6px 0 0;font-size:21px;font-weight:600">Xác nhận để đăng nhập</h2><div style="color:#3A4741;margin-top:4px">Chạm vào cảm biến vân tay hoặc nhìn vào máy.</div></div>'
 '<div style="align-self:stretch">' + kv([('Tài khoản', 'Trần Thị Mai'), ('Số điện thoại', '0935 555 447'), ('Sạp', 'Sạp A1')]) + '</div>'
 '<div style="align-self:stretch;display:flex">' + btn('Dùng mật khẩu', 'sec', href=L('Main'), grow=True) + '</div></div></div>')
mk('Main', 'A01 Đăng nhập', login(), 'Đăng nhập')
mk('DN-SinhTracHoc', 'A01 Đăng nhập, xác nhận vân tay hoặc khuôn mặt', login(overlay=BIO), 'Đăng nhập', 'Main')
mk('DN-SinhTracHoc-Loi', 'A01 Đăng nhập, sinh trắc học không khớp', login(err=True), 'Đăng nhập', 'Main')

# ============ B. Ban hang
PROD = [('Cà tím', '13 thùng', '2 lô', '340.000đ', 'thùng', 1), ('Su su', '12 bịch', '1 lô', '95.000đ', 'bịch', 1), ('Bắp cải', '310 kg', '2 lô', '12.000đ', 'kg', 1), ('Cà rốt', '14 bịch', '1 lô', '160.000đ', 'bịch', 0),
        ('Xà lách', '20 thùng', '1 lô', '280.000đ', 'thùng', 0), ('Hành lá', '300 bó', '1 lô', '6.000đ', 'bó', 0), ('Cà chua', '9 thùng', '2 lô', '410.000đ', 'thùng', 0), ('Khổ qua', '6 bịch', '1 lô', '150.000đ', 'bịch', 0), ('Bí đỏ', '85 kg', '1 lô', '14.000đ', 'kg', 0)]
def pcard(name, ton, lo, gia, dv, incart):
    return ('<a href="%s" style="position:relative;display:flex;flex-direction:column;gap:6px;padding:14px 16px;%s;color:#14201A;min-height:104px;box-sizing:border-box">%s<span style="font-size:17px;font-weight:600">%s</span><span style="font-size:13px;color:#55635C">Còn %s, %s</span>'
            '<span style="margin-top:auto;display:flex;align-items:baseline;gap:4px"><span style="font-size:17px;font-weight:600;color:#0B6B47">%s</span><span style="font-size:12.5px;color:#55635C">một %s</span></span></a>') % (L('T-BanHang-ChonLo'), CARD + (';border-color:#0D8558;box-shadow:0 0 0 2px #D5EFE2' if incart else ''), '<span style="position:absolute;top:12px;right:12px;font-size:12px;font-weight:600;border-radius:7px;padding:2px 8px;background:#E6F4EC;color:#0B6B47">Trong đơn</span>' if incart else '', name, ton, lo, gia, dv)
CART = [('Cà tím', 'Lô nhận 05/12', '2 thùng', '340.000đ', 680000), ('Su su', 'Lô nhận 07/12', '5 bịch', '95.000đ', 475000), ('Bắp cải', 'Lô nhận 06/12', '30 kg', '12.000đ', 360000)]
TOTAL = sum(c[4] for c in CART)
def cline(n, lo, sl, gia, tt):
    return '<div style="display:flex;align-items:center;gap:10px;padding:12px 16px;border-top:1px solid #EDF1EF"><span style="flex:1;min-width:0;line-height:1.3"><span style="display:block;font-weight:600">%s</span><span style="display:block;font-size:12.5px;color:#55635C">%s, %s × %s</span></span><span style="font-weight:600;white-space:nowrap">%s</span><button aria-label="Xóa dòng %s" style="width:40px;height:40px;border:0;border-radius:10px;background:transparent;color:#6B7872;display:flex;align-items:center;justify-content:center">%s</button></div>' % (n, lo, sl, gia, vnd(tt), n, ic('trash', 18))
def pos_body(empty=False):
    grid = '<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px">%s</div>' % ''.join(pcard(*p) if not empty else pcard(*(p[:5] + (0,))) for p in PROD)
    left = ('<div style="flex:1;min-width:0;display:flex;flex-direction:column;gap:12px"><div style="display:flex;gap:10px"><label style="flex:1;display:flex;align-items:center;gap:10px;height:48px;box-sizing:border-box;padding:0 14px;border:1px solid #CBD6D0;border-radius:12px;background:#fff;color:#55635C">%s<input type="text" aria-label="Tìm sản phẩm" placeholder="Tìm sản phẩm, gõ không dấu cũng được" style="flex:1;min-width:0;border:0;outline:none;background:transparent;font-size:16px"></label>%s</div>%s'
            '<div style="font-size:13px;color:#55635C">Chỉ hiện sản phẩm còn hàng. Bấm một sản phẩm để chọn lô và số lượng.</div></div>') % (ic('search', 20), btn('Đơn trong ca', 'sec', 'receipt', L('T-DonTrongCa')), grid)
    if empty:
        lines = '<div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;text-align:center;padding:0 24px;color:#55635C"><span style="width:56px;height:56px;border-radius:28px;background:#EEF2F0;display:flex;align-items:center;justify-content:center">%s</span><span style="font-weight:600;color:#14201A">Đơn đang trống</span><span style="font-size:13.5px">Bấm sản phẩm bên trái để thêm vào đơn.</span></div>' % ic('receipt', 24)
        tot, pay = '0đ', '<span style="height:56px;display:flex;align-items:center;justify-content:center;border-radius:14px;background:#E6ECE8;color:#6B7872;font-size:16.5px;font-weight:600">Thanh toán</span>'
    else:
        lines = '<div style="flex:1;min-height:0">%s</div>' % ''.join(cline(*c) for c in CART)
        tot, pay = vnd(TOTAL), btn('Thanh toán ' + vnd(TOTAL), 'pri', href=L('T-BanHang-ThanhToan'), h=56)
    right = ('<aside style="flex:none;width:372px;%s;display:flex;flex-direction:column;overflow:hidden"><div style="padding:14px 16px 12px;display:flex;flex-direction:column;gap:10px"><div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0;font-size:16.5px;font-weight:600">Đơn đang tạo</h2><span style="font-size:13px;color:#55635C">%s</span></div>'
             '<a href="%s" style="display:flex;align-items:center;gap:10px;height:52px;box-sizing:border-box;padding:0 12px;border:1px solid #CBD6D0;border-radius:12px;color:#14201A"><span style="width:32px;height:32px;border-radius:16px;background:#EEF2F0;color:#3A4741;font-size:11px;font-weight:600;display:flex;align-items:center;justify-content:center">%s</span><span style="flex:1;line-height:1.25"><span style="display:block;font-weight:600">%s</span><span style="display:block;font-size:12.5px;color:#55635C">%s</span></span>%s</a></div>%s'
             '<div style="padding:14px 16px 16px;border-top:1px solid #DFE6E2;display:flex;flex-direction:column;gap:12px"><div style="display:flex;justify-content:space-between;align-items:baseline"><span style="color:#55635C">Tổng tiền</span><span style="font-size:24px;font-weight:600">%s</span></div>%s</div></aside>') % (CARD, '0 dòng' if empty else '3 dòng', L('T-BanHang-ChonKhach'), 'KL' if empty else 'ÚM', 'Khách lẻ' if empty else 'Quán cơm Út Mười', 'Bấm để chọn khách sỉ' if empty else 'Khách sỉ, đang nợ 18.400.000đ', ic('right', 18), lines, tot, pay)
    return '<div style="flex:1;min-height:0;display:flex;gap:14px">%s%s</div>' % (left, right)
POS = screen('ban', 'Bán hàng', 'Sạp A1, đơn thứ 15 của ca', pos_body())
mk('T-BanHang', 'A02 Bán hàng', POS, 'Bán hàng')
mk('T-BanHang-Trong', 'A02 Bán hàng, đơn trống', screen('ban', 'Bán hàng', 'Sạp A1, đơn thứ 15 của ca', pos_body(True)), 'Bán hàng')
def lotrow(on, title, sub, con, gia, tag=''):
    return '<label style="display:flex;align-items:center;gap:14px;padding:12px 14px;border-radius:12px;border:1px solid %s;%s">%s<span style="flex:1;line-height:1.3"><span style="display:flex;align-items:center;gap:8px;font-weight:600">%s%s</span><span style="display:block;font-size:13px;color:#55635C">%s</span></span><span style="text-align:right;line-height:1.3"><span style="display:block;font-weight:600">%s</span><span style="display:block;font-size:13px;color:#55635C">%s</span></span></label>' % ('#0D8558' if on else '#DFE6E2', 'background:#F1F8F4' if on else '', rad('lo', on), title, tag, sub, con, gia)
CHONLO = sheet('Cà tím', 'Chọn lô, quy cách và số lượng',
 '<div style="display:flex;flex-direction:column;gap:8px">' + lotrow(True, 'Lô nhận 05/12', 'PN-051226-01, đã tồn 3 ngày', 'Còn 4 thùng', '80 kg', ' ' + bdg('Cũ nhất, nên bán trước', 'amber')) + lotrow(False, 'Lô nhận 07/12', 'PN-071226-03', 'Còn 9 thùng', '180 kg') + '</div>'
 + '<div style="display:flex;gap:16px;align-items:flex-end">' + fld('Quy cách bán', seg(['Thùng 20 kg', 'Bịch 10 kg', 'Ký'])) + '</div>'
 + '<div style="display:flex;gap:16px;align-items:flex-end">' + fld('Số lượng', stepper('2', 'thùng, tối đa 4')) + '<div style="flex:none;width:230px">' + fld('Giá bán một thùng', tin('Giá bán', '340.000', right=True, h=52), 'Nạp sẵn giá mặc định của lô, sửa được') + '</div></div>'
 + '<div style="display:flex;justify-content:space-between;align-items:baseline;padding:12px 14px;border-radius:12px;background:#F7F9F8"><span style="color:#55635C">Thành tiền, 2 thùng × 340.000đ</span><span style="font-size:22px;font-weight:600">680.000đ</span></div>',
 btn('Hủy', 'sec', href=L('T-BanHang')) + btn('Thêm vào đơn', 'pri', href=L('T-BanHang')), 'T-BanHang', 660, 40)
mk('T-BanHang-ChonLo', 'A03 Chọn lô và số lượng', screen('ban', 'Bán hàng', 'Sạp A1, đơn thứ 15 của ca', pos_body(), overlay=CHONLO), 'Bán hàng', 'T-BanHang')
def krow(ini, name, sub, no, on=False):
    return '<a href="%s" style="display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:12px;color:#14201A;border:1px solid %s;%s"><span style="width:38px;height:38px;border-radius:19px;background:#EEF2F0;color:#3A4741;font-size:12px;font-weight:600;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="flex:1;line-height:1.3"><span style="display:block;font-weight:600">%s</span><span style="display:block;font-size:13px;color:#55635C">%s</span></span><span style="font-weight:600;white-space:nowrap">%s</span></a>' % (L('T-BanHang'), '#0D8558' if on else '#DFE6E2', 'background:#F1F8F4' if on else '', ini, name, sub, no)
CHONKHACH = sheet('Chọn khách', 'Khách lẻ phải trả đủ. Khách sỉ được ghi nợ.',
 '<div style="display:flex;gap:10px"><label style="flex:1;display:flex;align-items:center;gap:10px;height:48px;box-sizing:border-box;padding:0 14px;border:1px solid #CBD6D0;border-radius:12px;color:#55635C">' + ic('search', 20) + '<input type="text" aria-label="Tìm khách sỉ" placeholder="Tìm tên hoặc số điện thoại" style="flex:1;min-width:0;border:0;outline:none;background:transparent;font-size:16px"></label>' + btn('Thêm khách sỉ', 'sec', 'plus', L('T-ThemKhach')) + '</div>'
 + '<div style="display:flex;flex-direction:column;gap:8px">' + krow('KL', 'Khách lẻ', 'Không ghi tên, trả đủ khi mua', mu('Không nợ')) + krow('ÚM', 'Quán cơm Út Mười', '0908 555 214', 'Nợ 18.400.000đ', True) + krow('PH', 'Quán phở Hồng', '0902 555 761', 'Nợ 9.750.000đ') + krow('BT', 'Bếp cơm Bảy Thu', '0914 555 038', 'Nợ 6.200.000đ') + krow('CH', 'Chị Hạnh', '0939 555 472', mu('Không nợ')) + '</div>',
 btn('Đóng', 'sec', href=L('T-BanHang')), 'T-BanHang', 620, 60)
mk('T-BanHang-ChonKhach', 'A04 Chọn khách', screen('ban', 'Bán hàng', 'Sạp A1, đơn thứ 15 của ca', pos_body(), overlay=CHONKHACH), 'Bán hàng', 'T-BanHang')
def quick(t, on=False):
    return '<button style="height:44px;padding:0 14px;border-radius:10px;font-size:14.5px;font-weight:500;white-space:nowrap;%s">%s</button>' % ('border:1px solid #0D8558;background:#F1F8F4;color:#0B6B47' if on else 'border:1px solid #CBD6D0;background:#fff;color:#14201A', t)
PAY = sheet('Thanh toán', 'Đơn của Quán cơm Út Mười, 3 dòng, chỉ nhận tiền mặt',
 '<div style="display:flex;gap:20px"><div style="flex:1;display:flex;flex-direction:column;gap:12px">'
 + kv([('Tổng tiền đơn', vnd(TOTAL)), ('Nợ cũ của khách', '18.400.000đ')], 0)
 + fld('Tiền khách đưa', tin('Tiền khách đưa', '1.000.000', right=True, h=60).replace('font-size:16px', 'font-size:26px;font-weight:600;border-color:#0D8558;box-shadow:0 0 0 3px #D5EFE2'))
 + '<div style="display:flex;flex-wrap:wrap;gap:8px">' + quick('Đủ ' + vnd(TOTAL)) + quick('1.000.000đ', True) + quick('500.000đ') + quick('Ghi nợ cả đơn') + '</div>'
 + '<div style="border-radius:12px;background:#FFF8E6;padding:12px 14px;display:flex;flex-direction:column;gap:6px"><div style="display:flex;justify-content:space-between;align-items:center"><span style="font-weight:600">Kết quả</span>' + bdg('Trả một phần', 'amber') + '</div><div style="display:flex;justify-content:space-between"><span style="color:#55635C">Ghi nợ từ đơn này</span><span style="font-weight:600">515.000đ</span></div><div style="display:flex;justify-content:space-between"><span style="color:#55635C">Nợ của khách sau đơn</span><span style="font-weight:600">18.915.000đ</span></div></div>'
 + '</div><div style="flex:none;width:250px">' + numpad() + '</div></div>'
 + '<div style="font-size:13px;color:#55635C">Tiền khách đưa trả cho đơn này trước. Phần dư mới trừ vào nợ cũ, còn dư nữa thì trả lại khách.</div>',
 btn('Quay lại', 'sec', href=L('T-BanHang')) + btn('Lưu đơn', 'pri', 'check', L('T-BanHang-Xong')), 'T-BanHang', 760, 28)
mk('T-BanHang-ThanhToan', 'A05 Thanh toán', screen('ban', 'Bán hàng', 'Sạp A1, đơn thứ 15 của ca', pos_body(), overlay=PAY), 'Bán hàng', 'T-BanHang')
DONE = sheet('Đã lưu đơn', 'DB-A1-081226-015, lúc 13:42',
 '<div style="display:flex;flex-direction:column;align-items:center;gap:10px;padding:8px 0 2px"><span style="width:64px;height:64px;border-radius:32px;background:#E6F4EC;color:#0B6B47;display:flex;align-items:center;justify-content:center">' + ic('check', 32) + '</span><span style="font-size:26px;font-weight:600">' + vnd(TOTAL) + '</span>' + bdg('Trả một phần', 'amber') + '</div>'
 + kv([('Khách', 'Quán cơm Út Mười'), ('Khách đưa', '1.000.000đ'), ('Ghi nợ từ đơn này', '515.000đ'), ('Nợ của khách sau đơn', '18.915.000đ')])
 + note('Đơn đã lưu thì không hủy. Bán nhầm thì sửa đơn trong ca, hoặc ghi khách trả hàng.'),
 btn('Xem đơn', 'sec', href=L('T-DonChiTiet')) + btn('Đơn mới', 'pri', 'plus', L('T-BanHang-Trong')), 'T-BanHang-Trong', 520, 70)
mk('T-BanHang-Xong', 'A06 Đã lưu đơn', screen('ban', 'Bán hàng', 'Sạp A1, đơn thứ 15 của ca', pos_body(True), overlay=DONE), 'Bán hàng', 'T-BanHang-Trong')
mk('T-MatMang', 'A07 Mất kết nối mạng', screen('ban', 'Bán hàng', 'Sạp A1, đơn thứ 15 của ca', pos_body(), offline=True), 'Bán hàng')

# ============ C. Don trong ca, tra hang
PAYB = {'du': bdg('Trả đủ', 'green'), 'phan': bdg('Trả một phần', 'amber'), 'no': bdg('Ghi nợ', 'orange')}
def orow(code, gio, kh, dong, tong, dua, no, pay, hl=False, extra=''):
    r = ['<a href="%s" style="font-weight:600">%s</a>' % (L('T-DonChiTiet'), code), gio, kh, dong, B(tong), dua, no, PAYB[pay] + extra]
    return (r, 'background:#F1F8F4') if hl else r
DONS = screen('ban', 'Đơn trong ca', 'Ca 08/12, 15 đơn, doanh thu 10.640.000đ',
 kpis([('Số đơn', '15 đơn', '3 đơn có ghi nợ'), ('Doanh thu', '10.640.000đ', 'gồm cả phần ghi nợ'), ('Tiền đã thu', '9.830.000đ', 'tiền bán cộng thu nợ'), ('Ghi nợ mới', '2.810.000đ', 'của 3 khách sỉ')])
 + card(table(['Mã đơn', 'Giờ', 'Khách', '>Dòng', '>Tổng tiền', '>Khách đưa', '>Ghi nợ', 'Thanh toán'], [
   orow('DB-A1-081226-015', '13:42', 'Quán cơm Út Mười', '3', vnd(TOTAL), '1.000.000đ', '515.000đ', 'phan', True),
   orow('DB-A1-081226-014', '12:48', mu('Khách lẻ'), '2', '430.000đ', '430.000đ', mu('–'), 'du'),
   orow('DB-A1-081226-013', '11:55', 'Quán phở Hồng', '4', '2.295.000đ', mu('–'), '2.295.000đ', 'no'),
   orow('DB-A1-081226-012', '11:20', mu('Khách lẻ'), '1', '190.000đ', '190.000đ', mu('–'), 'du', extra=' ' + bdg('Có trả hàng', 'teal')),
   orow('DB-A1-081226-011', '10:36', mu('Khách lẻ'), '3', '865.000đ', '865.000đ', mu('–'), 'du'),
   orow('DB-A1-081226-010', '10:02', 'Bếp cơm Bảy Thu', '2', '1.240.000đ', '1.240.000đ', mu('–'), 'du'),
  ]), 'overflow:hidden'), btn('Bán hàng', 'pri', 'plus', L('T-BanHang-Trong'), 44))
mk('T-DonTrongCa', 'B01 Đơn trong ca', DONS, 'Đơn và trả hàng')
DLINES = table(['Sản phẩm và lô', '>Số lượng', '>Giá', '>Thành tiền'], [[two(c[0], c[1]), c[2], c[3], B(vnd(c[4]))] for c in CART])
DCT = side('Đơn DB-A1-081226-015', '08/12/2026 13:42, Trần Thị Mai bán',
 '<div style="display:flex;justify-content:space-between;align-items:center">' + two('Quán cơm Út Mười', 'Khách sỉ, 0908 555 214') + PAYB['phan'] + '</div><div style="border:1px solid #EDF1EF;border-radius:12px;overflow:hidden">' + DLINES + '</div>'
 + kv([('Tổng tiền', vnd(TOTAL)), ('Khách đưa', '1.000.000đ'), ('Ghi nợ từ đơn này', '515.000đ')], 0)
 + note('Sửa được khi ca còn mở và đơn chưa có trả hàng. Không đổi khách, không xóa hết dòng.'),
 btn('Khách trả hàng', 'sec', 'undo', L('T-TraHang'), grow=True) + btn('Sửa đơn', 'pri', 'edit', L('T-SuaDon'), grow=True), 'T-DonTrongCa', 520)
mk('T-DonChiTiet', 'B02 Chi tiết đơn', screen('ban', 'Đơn trong ca', 'Ca 08/12, 15 đơn, doanh thu 10.640.000đ', DONS[DONS.index('<main'):DONS.index('</main>')].split('>', 1)[1], overlay=DCT), 'Đơn và trả hàng', 'T-DonTrongCa')
def eline(n, lo, sl, dv, gia, tt, changed=False):
    return ['%s%s' % (two(n, lo), (' ' + bdg('Đã sửa', 'blue')) if changed else ''), '<span style="display:inline-flex;align-items:center;gap:8px">' + tin('Số lượng ' + n, sl, right=True, w=90, h=44) + mu(dv) + '</span>', tin('Giá ' + n, gia, right=True, w=130, h=44), B(tt)]
SUA = screen('ban', 'Sửa đơn DB-A1-081226-015', 'Quán cơm Út Mười, khách sỉ. Sửa từng dòng trên đúng lô đã bán.',
 note('Tổng đơn tăng 190.000đ. Với khách sỉ, phần tăng được ghi thêm vào nợ, trừ khi nhập thêm tiền khách đưa.', 'blue')
 + card(table(['Sản phẩm và lô', 'Số lượng', 'Giá bán', '>Thành tiền'], [eline('Cà tím', 'Lô nhận 05/12, còn 2 thùng', '2', 'thùng', '340.000', '680.000đ'), eline('Su su', 'Lô nhận 07/12, còn 5 bịch', '7', 'bịch', '95.000', '665.000đ', True), eline('Bắp cải', 'Lô nhận 06/12, còn 90 kg', '30', 'kg', '12.000', '360.000đ')]), 'overflow:hidden')
 + '<div style="display:flex;gap:14px;align-items:stretch">' + card('<div style="padding:14px 18px;display:flex;flex-direction:column;gap:8px">' + fld('Tiền khách đưa thêm', tin('Tiền khách đưa thêm', '', '0', right=True), 'Để trống thì phần tăng ghi vào nợ') + '</div>', 'flex:1')
 + card('<div style="padding:14px 18px;display:flex;flex-direction:column;gap:6px"><div style="display:flex;justify-content:space-between"><span style="color:#55635C">Tổng cũ</span><span>' + vnd(TOTAL) + '</span></div><div style="display:flex;justify-content:space-between"><span style="color:#55635C">Tổng mới</span><span style="font-size:20px;font-weight:600">1.705.000đ</span></div><div style="display:flex;justify-content:space-between"><span style="color:#55635C">Ghi nợ thêm</span><span style="font-weight:600">190.000đ</span></div></div>', 'flex:1') + '</div>'
 + '<div style="margin-top:auto;display:flex;justify-content:flex-end;gap:10px">' + btn('Bỏ thay đổi', 'sec', href=L('T-DonTrongCa')) + btn('Lưu thay đổi', 'pri', 'check', L('T-DonTrongCa')) + '</div>',
 btn('Quay lại', 'sec', 'back', L('T-DonTrongCa'), 44))
mk('T-SuaDon', 'B03 Sửa đơn trong ca', SUA, 'Đơn và trả hàng')
def rline(n, lo, mua, tra, dv, tt, on=True):
    return [chk('Trả ' + n, on), two(n, lo), mua, '<span style="display:inline-flex;align-items:center;gap:8px">' + tin('Số trả ' + n, tra, right=True, w=90, h=44) + mu(dv) + '</span>', B(tt)]
TRA = sheet('Khách trả hàng', 'Đơn DB-A1-081226-015 của Quán cơm Út Mười, trả một phần',
 '<div style="border:1px solid #EDF1EF;border-radius:12px;overflow:hidden">' + table(['', 'Sản phẩm và lô', 'Đã mua', 'Số trả lại', '>Giá trị trả'], [rline('Cà tím', 'Lô nhận 05/12', '2 thùng', '1', 'thùng', '340.000đ'), rline('Su su', 'Lô nhận 07/12', '5 bịch', '0', 'bịch', mu('0đ'), False), rline('Bắp cải', 'Lô nhận 06/12', '30 kg', '0', 'kg', mu('0đ'), False)]) + '</div>'
 + '<div style="border-radius:12px;background:#F1F8F4;padding:12px 14px;display:flex;flex-direction:column;gap:6px"><div style="display:flex;justify-content:space-between"><span style="font-weight:600">Xử lý tiền</span><span style="font-weight:600">340.000đ</span></div><div style="display:flex;justify-content:space-between"><span style="color:#55635C">Trừ vào nợ của khách</span><span style="font-weight:600">340.000đ</span></div><div style="display:flex;justify-content:space-between"><span style="color:#55635C">Trả lại tiền mặt</span><span style="font-weight:600">0đ</span></div><div style="display:flex;justify-content:space-between"><span style="color:#55635C">Nợ của khách sau khi trả</span><span style="font-weight:600">18.575.000đ</span></div></div>'
 + note('Hàng trả nhập lại đúng lô cũ và ghi vào ca đang mở. Đơn trả một phần hoặc ghi nợ thì trừ vào nợ trước; đơn đã trả đủ bằng tiền thì trả lại tiền, nợ để nguyên.'),
 btn('Hủy', 'sec', href=L('T-DonChiTiet')) + btn('Ghi nhận trả hàng', 'pri', 'check', L('T-DonTrongCa')), 'T-DonChiTiet', 720, 36)
mk('T-TraHang', 'B04 Khách trả hàng', screen('ban', 'Đơn trong ca', 'Ca 08/12, 15 đơn, doanh thu 10.640.000đ', DONS[DONS.index('<main'):DONS.index('</main>')].split('>', 1)[1], overlay=TRA), 'Đơn và trả hàng', 'T-DonChiTiet')

# ============ D. Nhan hang, gia bao
def phieu(code, tone, stt, l1, l2, action):
    return '<div style="%s;padding:16px 18px;display:flex;align-items:center;gap:16px"><span style="width:48px;height:48px;border-radius:13px;background:%s;color:%s;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="flex:1;min-width:0;line-height:1.35"><span style="display:flex;align-items:center;gap:10px"><span style="font-size:16.5px;font-weight:600">%s</span>%s</span><span style="display:block;color:#3A4741">%s</span><span style="display:block;font-size:13px;color:#55635C">%s</span></span>%s</div>' % (CARD, TONE[tone][0], TONE[tone][1], ic('truck', 24), code, bdg(stt, tone, True), l1, l2, action)
NHAN = screen('nhan', 'Nhận hàng', 'Phiếu nhập hàng đầu mối gửi cho Sạp A1',
 '<div style="display:flex;gap:10px;align-items:center">' + seg(['Cần làm, 2', 'Đã xong, 14']).replace('display:flex;padding:4px', 'display:inline-flex;padding:4px') + '</div>'
 + phieu('PN-081226-03', 'blue', 'Chờ nhận hàng', '6 dòng hàng, gửi lúc 13:05 hôm nay', 'Ghi chú của đầu mối: hàng về khoảng 21 giờ', btn('Nhận hàng', 'pri', 'check', L('T-NhanHang-Kiem')))
 + phieu('PN-071226-03', 'orange', 'Cần nhập giá báo', 'Đã nhận 07/12 21:40, còn 2 trên 6 dòng chưa có giá báo', 'Hạn nhập giá báo: hết ngày 09/12', btn('Nhập giá báo', 'sec', 'edit', L('T-GiaBao')))
 + '<div style="font-size:13.5px;font-weight:600;color:#55635C;padding:4px 2px 0">Đã xong gần đây</div>'
 + phieu('PN-061226-04', 'green', 'Hoàn tất', '5 dòng hàng, nhận 06/12 20:50', 'Đủ giá báo, đầu mối đã hoàn tất', btn('Xem', 'sec', href=L('T-GiaBao')))
 + phieu('PN-051226-01', 'green', 'Hoàn tất', '4 dòng hàng, nhận 05/12 21:15', 'Đủ giá báo, đầu mối đã hoàn tất', btn('Xem', 'sec', href=L('T-GiaBao'))))
mk('T-NhanHang', 'C01 Phiếu nhập hàng của sạp', NHAN, 'Nhận hàng và giá báo')
def kl(sp, qc, sl, du, nhan, gia, anh, hl=False, todo=False):
    bd = '#C2410C' if hl else '#CBD6D0'
    r = [two(sp, qc), B(sl), chk('Đủ ' + sp, du, 30), tin('Thực nhận ' + sp, nhan, 'Nhập số', right=True, w=100, h=46).replace('#CBD6D0', bd), tin('Giá bán mặc định ' + sp, gia, right=True, w=130, h=46),
         '<button aria-label="Ảnh và video %s" style="height:46px;padding:0 12px;display:inline-flex;align-items:center;gap:8px;border:1px solid #CBD6D0;border-radius:12px;background:#fff;color:#14201A;font-size:14px">%s%s</button>' % (sp, ic('camera', 20), anh)]
    return (r, 'background:#FFF9F2') if hl else ((r, 'background:#F7F9F8') if todo else r)
KIEM = screen('nhan', 'Nhận hàng PN-081226-03', 'Kiểm từng dòng rồi cập nhật một lần. Tồn kho tăng ngay khi cập nhật.',
 card(table(['Sản phẩm', '>Trên phiếu', 'Đủ', 'Thực nhận', 'Giá bán mặc định', 'Ảnh, video'], [
   kl('Su su', 'Bịch 10 kg', '50', True, '50', '95.000', '2 ảnh'), kl('Cà tím', 'Thùng 20 kg', '30', True, '30', '340.000', '1 video'), kl('Bắp cải', 'Ký', '400', False, '380', '12.000', '3 ảnh', True),
   kl('Cà rốt', 'Bịch 10 kg', '40', True, '40', '160.000', 'Thêm'), kl('Xà lách', 'Thùng 15 kg', '20', True, '20', '280.000', '1 ảnh'), kl('Hành lá', 'Bó', '300', False, '', '6.000', 'Thêm', todo=True)]), 'overflow:hidden')
 + note('Tích Đủ khi nhận đúng số trên phiếu. Dòng thiếu thì nhập số thực nhận, hàng không về thì nhập 0. Nhận nhiều hơn phiếu vẫn tính bằng số trên phiếu. Ảnh và video không bắt buộc, video tối đa 200 MB.')
 + '<div style="margin-top:auto;display:flex;align-items:center;justify-content:space-between;gap:12px"><span style="font-size:15px"><span style="font-weight:600">Đã kiểm 5 trên 6 dòng.</span> <span style="color:#55635C">4 dòng đủ, 1 dòng thiếu, còn Hành lá.</span></span>' + btn('Cập nhật đã nhận hàng', 'pri', 'check', L('T-NhanHang-XacNhan'), 52) + '</div>',
 btn('Quay lại', 'sec', 'back', L('T-NhanHang'), 44), pad='14px 20px 16px')
mk('T-NhanHang-Kiem', 'C02 Kiểm và nhận hàng', KIEM, 'Nhận hàng và giá báo')
def cfm(icon, tone, title, body, rows, okt, okhref, backhref, extra='', kind='pri', cancel='Hủy'):
    bg, fg = TONE[tone]
    return ('<div data-kind="backdrop" style="position:absolute;inset:0;z-index:60;background:rgba(16,41,31,.5);display:flex;justify-content:center;align-items:flex-start;padding-top:150px"><div role="alertdialog" data-kind="modal" aria-label="%s" style="width:500px;box-sizing:border-box;background:#fff;border-radius:18px;box-shadow:0 24px 64px rgba(16,41,31,.32);padding:22px;display:flex;flex-direction:column;gap:16px">'
            '<div style="display:flex;gap:14px"><span style="width:48px;height:48px;border-radius:24px;background:%s;color:%s;display:flex;align-items:center;justify-content:center;flex:none">%s</span><div><h2 style="margin:0;font-size:19px;font-weight:600;line-height:1.3">%s</h2><div style="color:#3A4741;line-height:1.5;margin-top:4px">%s</div></div></div>%s%s'
            '<div style="display:flex;gap:10px">%s%s</div></div></div>') % (title, bg, fg, ic(icon, 22), title, body, kv(rows) if rows else '', extra, btn(cancel, 'sec', href=L(backhref), grow=True), btn(okt, kind, href=L(okhref), grow=True))
mk('T-NhanHang-XacNhan', 'C03 Xác nhận đã nhận hàng', screen('nhan', 'Nhận hàng PN-081226-03', 'Kiểm từng dòng rồi cập nhật một lần. Tồn kho tăng ngay khi cập nhật.', KIEM[KIEM.index('<main'):KIEM.index('</main>')].split('>', 1)[1], pad='14px 20px 16px',
  overlay=cfm('alert', 'amber', 'Cập nhật đã nhận hàng?', 'Tồn kho của sạp tăng ngay theo số thực nhận. Sau khi cập nhật, sạp không sửa lại số nhận trên phiếu được.', [('Dòng đủ', '5 dòng'), ('Dòng thiếu', 'Bắp cải, nhận 380 trên 400 kg'), ('Sau khi cập nhật', 'Phiếu chờ đầu mối xác nhận phần thiếu')], 'Cập nhật', 'T-NhanHang', 'T-NhanHang-Kiem')), 'Nhận hàng và giá báo', 'T-NhanHang-Kiem')
mk('DN-BatSinhTracHoc', 'A01 Đăng nhập, mời bật vân tay hoặc khuôn mặt', screen('ban', 'Bán hàng', 'Sạp A1, đơn thứ 1 của ca', pos_body(True),
  overlay=cfm('finger', 'green', 'Lần sau đăng nhập bằng vân tay hoặc khuôn mặt?', 'Bật rồi thì trên máy này không cần gõ mật khẩu nữa. Vân tay và khuôn mặt do máy giữ, ứng dụng không lưu.', [('Tài khoản', 'Trần Thị Mai, 0935 555 447'), ('Máy', 'iPad này'), ('Muốn tắt', 'Vào mục Tài khoản')], 'Bật', 'T-BanHang-Trong', 'T-BanHang-Trong', cancel='Để sau')), 'Đăng nhập', 'Main', after='DN-SinhTracHoc-Loi')
LOCK = '<span style="display:inline-flex;align-items:center;gap:6px;color:#55635C;font-size:13px">%s</span>'
def gb(sp, qc, nhan, ban, bq, gmd, gia, lock=False, miss=False):
    cell = (B(gia + 'đ') + ' ' + (LOCK % (ic('lock', 14) + 'Đầu mối đã chốt'))) if lock else tin('Giá báo ' + sp, gia, 'Nhập giá', right=True, w=140, h=46).replace('#CBD6D0', '#C2410C' if miss else '#CBD6D0')
    r = [two(sp, qc), nhan, ban, bq, gmd, cell]
    return (r, 'background:#FFF9F2') if miss else r
GIABAO = screen('nhan', 'Giá báo PN-071226-03', 'Giá sạp báo về cho đầu mối sau khi bán. Tính theo quy cách nhập.',
 note('Còn 2 dòng chưa có giá báo. Hạn nhập là hết ngày 09/12/2026, tức 2 ngày từ lúc nhận hàng.', 'warn')
 + card(table(['Sản phẩm', '>Thực nhận', '>Đã bán', '>Giá bán bình quân', '>Giá bán mặc định', 'Giá báo'], [
   gb('Su su', 'Bịch 10 kg', '50', '38', '92.400đ', '95.000đ', '80.000', True), gb('Cà tím', 'Thùng 20 kg', '30', '21', '331.000đ', '340.000đ', '300.000', True), gb('Bắp cải', 'Ký', '380', '260', '11.300đ', '12.000đ', '9.500'),
   gb('Cà rốt', 'Bịch 10 kg', '40', '26', '152.000đ', '160.000đ', '135.000'), gb('Xà lách', 'Thùng 15 kg', '20', '8', '262.000đ', '280.000đ', '', miss=True), gb('Hành lá', 'Bó', '300', '120', '5.700đ', '6.000đ', '', miss=True)]), 'overflow:hidden')
 + '<div style="margin-top:auto;display:flex;align-items:center;justify-content:space-between;gap:12px"><span style="font-size:13.5px;color:#55635C;max-width:640px">Dòng đầu mối đã nhập giá vốn thì giá báo bị khóa, chỉ đầu mối sửa. Khi đầu mối sửa giá báo, sạp nhận thông báo.</span>' + btn('Lưu giá báo', 'pri', 'check', L('T-NhanHang'), 52) + '</div>',
 btn('Quay lại', 'sec', 'back', L('T-NhanHang'), 44), pad='14px 20px 16px')
mk('T-GiaBao', 'C04 Nhập giá báo', GIABAO, 'Nhận hàng và giá báo')

# ============ E. Ton kho
def tp(name, n, kg, open_=False):
    return (['<span style="display:flex;align-items:center;gap:8px"><span style="color:#55635C;display:flex">%s</span><span style="font-size:16px;font-weight:600">%s</span><span style="font-size:13px;color:#55635C">%s lô</span></span>' % (ic('down' if open_ else 'right', 18), name, n), '', B(kg), '', '', ''], '')
def tl(code, date, con, gmd, gbv, old=False):
    return (['<span style="display:block;padding-left:26px"><a href="%s" style="font-weight:600">%s</a></span>' % (L('T-TonKho-Lo'), code), date + ((' ' + bdg('Tồn 3 ngày', 'amber')) if old else ''), con, gmd, gbv, btn('Đổi giá', 'sec', href=L('T-TonKho-Lo'), h=40)], 'background:#F7F9F8')
TON = screen('ton', 'Tồn kho', 'Số trên sổ của Sạp A1, cập nhật sau mỗi đơn',
 kpis([('Lô còn hàng', '18 lô', '11 sản phẩm'), ('Lô tồn quá 2 ngày', '1 lô', 'Cà tím nhận 05/12'), ('Lô chưa có giá bán mặc định', '0 lô', 'phải nhập giá tay khi bán')])
 + card(table(['Sản phẩm và lô', 'Ngày nhận', 'Còn lại', 'Giá bán mặc định', 'Giá báo', ''], [
   tp('Cà tím', 2, '13 thùng, 260 kg', True), tl('Lô nhận 05/12', '05/12/2026', '4 thùng', '340.000đ', '295.000đ', True), tl('Lô nhận 07/12', '07/12/2026', '9 thùng', '340.000đ', '300.000đ'),
   tp('Su su', 1, '12 bịch, 120 kg'), tp('Bắp cải', 2, '310 kg'), tp('Cà rốt', 1, '14 bịch, 140 kg'), tp('Xà lách', 1, '20 thùng, 300 kg')]), 'overflow:hidden'))
mk('T-TonKho', 'D01 Tồn kho của sạp', TON, 'Tồn kho')
LO = side('Cà tím, lô nhận 05/12', 'PN-051226-01, thùng 20 kg',
 kpis([('Thực nhận', '25 thùng', ''), ('Đã bán', '21 thùng', ''), ('Còn lại', '4 thùng', '')]).replace('font-size:22px', 'font-size:18px').replace('padding:14px 18px', 'padding:10px 12px')
 + kv([('Giá báo', '295.000đ một thùng'), ('Giá bán bình quân', '330.500đ một thùng'), ('Lợi nhuận của sạp trên lô', '745.500đ')])
 + fld('Giá bán mặc định một thùng', tin('Giá bán mặc định', '330.000', right=True, h=54).replace('font-size:16px', 'font-size:22px;font-weight:600;border-color:#0D8558;box-shadow:0 0 0 3px #D5EFE2'), 'Đang là 340.000đ. Giá mới chỉ áp dụng cho đơn tạo sau.')
 + note('Đổi được bất cứ lúc nào khi lô còn hàng. Bán thấp hơn giá báo thì sạp lỗ trên phần đó.', 'warn'),
 btn('Hủy', 'sec', href=L('T-TonKho'), grow=True) + btn('Lưu giá mới', 'pri', 'check', L('T-TonKho'), grow=True), 'T-TonKho', 480)
mk('T-TonKho-Lo', 'D02 Chi tiết lô và đổi giá bán mặc định', screen('ton', 'Tồn kho', 'Số trên sổ của Sạp A1, cập nhật sau mỗi đơn', TON[TON.index('<main'):TON.index('</main>')].split('>', 1)[1], overlay=LO), 'Tồn kho', 'T-TonKho')

# ============ F. Khach no
def kn(ini, name, phone, no, don, thu):
    return ['<span style="display:flex;align-items:center;gap:12px"><span style="width:38px;height:38px;border-radius:19px;background:#EEF2F0;color:#3A4741;font-size:12px;font-weight:600;display:flex;align-items:center;justify-content:center;flex:none">%s</span>%s</span>' % (ini, two(name, phone)), B(no), don, thu,
            '<span style="display:inline-flex;gap:8px">' + btn('Sổ nợ', 'sec', href=L('T-SoNo'), h=40) + btn('Thu nợ', 'soft', href=L('T-ThuNo'), h=40) + '</span>']
KHACH = screen('no', 'Khách sỉ và công nợ', '12 khách đang nợ, tổng 52.300.000đ',
 '<div style="display:flex;gap:10px"><label style="flex:1;display:flex;align-items:center;gap:10px;height:48px;box-sizing:border-box;padding:0 14px;border:1px solid #CBD6D0;border-radius:12px;background:#fff;color:#55635C">' + ic('search', 20) + '<input type="text" aria-label="Tìm khách" placeholder="Tìm tên hoặc số điện thoại" style="flex:1;min-width:0;border:0;outline:none;background:transparent;font-size:16px"></label>' + seg(['Đang nợ, 12', 'Tất cả, 19']).replace('display:flex;padding:4px', 'display:inline-flex;flex:none;padding:4px') + '</div>'
 + card(table(['Khách', '>Nợ hiện tại', 'Đơn ghi nợ gần nhất', 'Lần thu gần nhất', ''], [
   kn('ÚM', 'Quán cơm Út Mười', '0908 555 214', '18.915.000đ', 'Hôm nay, 515.000đ', 'Hôm nay, 2.500.000đ'), kn('PH', 'Quán phở Hồng', '0902 555 761', '12.045.000đ', 'Hôm nay, 2.295.000đ', '04/12, 1.500.000đ'),
   kn('BT', 'Bếp cơm Bảy Thu', '0914 555 038', '6.200.000đ', '06/12, 1.800.000đ', '07/12, 1.000.000đ'), kn('CN', 'Căn tin Nguyễn Du', '0977 555 316', '4.900.000đ', '05/12, 2.400.000đ', '03/12, 3.000.000đ'), kn('AS', 'Anh Sáu', '0983 555 905', '3.150.000đ', '07/12, 950.000đ', '06/12, 500.000đ')]), 'overflow:hidden'),
 btn('Thêm khách sỉ', 'pri', 'plus', L('T-ThemKhach'), 44))
mk('T-KhachNo', 'E01 Khách sỉ và công nợ', KHACH, 'Khách sỉ và công nợ')
def sr(when, loai, tone, ct, ps, sau, act=''):
    return [when, bdg(loai, tone), ct, ps, B(sau), act]
SONO = screen('no', 'Quán cơm Út Mười', 'Khách sỉ, 0908 555 214. Nợ cộng dồn theo khách, không theo từng đơn.',
 kpis([('Nợ hiện tại', '18.915.000đ', 'sau đơn lúc 13:42'), ('Ghi nợ trong ca này', '515.000đ', '1 đơn'), ('Đã thu trong ca này', '2.500.000đ', '1 lần thu')])
 + card(table(['Thời gian', 'Loại', 'Chứng từ', '>Phát sinh', '>Nợ sau', ''], [
   sr('Hôm nay 13:42', 'Đơn ghi nợ', 'orange', 'DB-A1-081226-015, trả một phần', neg('+515.000đ'), '18.915.000đ'),
   sr('Hôm nay 08:20', 'Thu nợ', 'green', 'Nguyễn Văn Hùng thu tiền mặt', pos('−2.500.000đ'), '18.400.000đ', btn('Sửa', 'sec', href=L('T-ThuNo'), h=38)),
   sr('07/12 20:35', 'Đơn ghi nợ', 'orange', 'DB-A1-071226-018, trả một phần', neg('+4.600.000đ'), '20.900.000đ'),
   sr('06/12 16:40', 'Đảo thu nợ', 'violet', 'Đảo lần thu lúc 11:05, ghi nhầm khách', neg('+2.000.000đ'), '16.300.000đ'),
   sr('06/12 11:05', 'Thu nợ', 'green', 'Trần Thị Mai thu tiền mặt', pos('−2.000.000đ'), '14.300.000đ', mu('Đã đảo')),
   sr('05/12 17:20', 'Trả hàng', 'teal', 'DB-A1-041226-007, cấn nợ', pos('−650.000đ'), '16.300.000đ'),
   sr('03/12 09:30', 'Thu nợ', 'green', 'Nguyễn Văn Hùng thu tiền mặt', pos('−5.000.000đ'), '13.850.000đ', btn('Đảo', 'dout', href=L('T-DaoThuNo'), h=38))]), 'overflow:hidden'),
 btn('Quay lại', 'sec', 'back', L('T-KhachNo'), 44) + btn('Thu nợ', 'pri', 'coins', L('T-ThuNo'), 44))
mk('T-SoNo', 'E02 Sổ nợ một khách', SONO, 'Khách sỉ và công nợ')
THU = sheet('Thu nợ', 'Quán cơm Út Mười, chỉ nhận tiền mặt',
 '<div style="display:flex;gap:20px"><div style="flex:1;display:flex;flex-direction:column;gap:12px">' + kv([('Nợ hiện tại', '18.915.000đ')], 0)
 + fld('Số tiền thu', tin('Số tiền thu', '3.000.000', right=True, h=60).replace('font-size:16px', 'font-size:26px;font-weight:600;border-color:#0D8558;box-shadow:0 0 0 3px #D5EFE2'), 'Không thu quá số nợ hiện tại')
 + '<div style="display:flex;flex-wrap:wrap;gap:8px">' + quick('Thu hết 18.915.000đ') + quick('5.000.000đ') + quick('3.000.000đ', True) + quick('1.000.000đ') + '</div>'
 + kv([('Nợ còn lại sau khi thu', '15.915.000đ')], 0) + '</div><div style="flex:none;width:250px">' + numpad() + '</div></div>'
 + '<div style="font-size:13px;color:#55635C">Lần thu ghi vào ca đang mở. Trong ca thì sửa được; sau khi chốt ca, muốn bỏ phải đảo thu nợ.</div>',
 btn('Hủy', 'sec', href=L('T-SoNo')) + btn('Lưu lần thu', 'pri', 'check', L('T-SoNo')), 'T-SoNo', 760, 60)
mk('T-ThuNo', 'E03 Thu nợ', screen('no', 'Quán cơm Út Mười', 'Khách sỉ, 0908 555 214. Nợ cộng dồn theo khách, không theo từng đơn.', SONO[SONO.index('<main'):SONO.index('</main>')].split('>', 1)[1], overlay=THU), 'Khách sỉ và công nợ', 'T-SoNo')
mk('T-DaoThuNo', 'E04 Đảo thu nợ', screen('no', 'Quán cơm Út Mười', 'Khách sỉ, 0908 555 214. Nợ cộng dồn theo khách, không theo từng đơn.', SONO[SONO.index('<main'):SONO.index('</main>')].split('>', 1)[1],
  overlay=cfm('undo', 'amber', 'Đảo lần thu nợ ngày 03/12?', 'Lần thu này thuộc ca đã chốt nên không sửa được, chỉ đảo. Bút toán đảo ghi vào ca đang mở và có lưu lịch sử.', [('Số tiền đã thu', '5.000.000đ'), ('Nợ của khách sau khi đảo', '23.915.000đ')], 'Đảo thu nợ', 'T-SoNo', 'T-SoNo',
  extra=fld('Lý do', tin('Lý do đảo', '', 'Ví dụ: ghi nhầm khách, nhập sai số tiền')))), 'Khách sỉ và công nợ', 'T-SoNo')
THEM = sheet('Thêm khách sỉ', 'Khách của Sạp A1, được mua nợ', '<div style="display:flex;gap:14px">' + fld('Tên khách', tin('Tên khách', 'Quán bún Cô Ba')) + fld('Điện thoại', tin('Điện thoại', '0907 555 318')) + '</div>' + fld('Ghi chú', tin('Ghi chú', '', 'Địa chỉ, người nhận hàng'))
 + note('Khách mới bắt đầu với nợ bằng 0. Khách đã có giao dịch thì chỉ ngừng, không xóa.'), btn('Hủy', 'sec', href=L('T-KhachNo')) + btn('Thêm khách', 'pri', 'check', L('T-KhachNo')), 'T-KhachNo', 600, 150)
mk('T-ThemKhach', 'E05 Thêm khách sỉ', screen('no', 'Khách sỉ và công nợ', '12 khách đang nợ, tổng 52.300.000đ', KHACH[KHACH.index('<main'):KHACH.index('</main>')].split('>', 1)[1], overlay=THEM), 'Khách sỉ và công nợ', 'T-KhachNo')

# ============ G. Ca
def ca(day, stt, mo, chot, ai, don, dt, hh):
    return [B('Ca ' + day), stt, mo, chot, ai, don, dt, hh]
CA = screen('ca', 'Ca làm việc', 'Ca tự mở sau khi chốt ca trước. Sạp chốt ca vào buổi sáng.',
 '<div style="%s;padding:18px 20px;display:flex;align-items:center;gap:18px"><span style="width:52px;height:52px;border-radius:14px;background:#E6F4EC;color:#0B6B47;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="flex:1;line-height:1.35"><span style="display:flex;align-items:center;gap:10px"><span style="font-size:18px;font-weight:600">Ca ngày 08/12</span>%s</span><span style="display:block;color:#55635C">Mở lúc 06:12 sau khi chốt ca 07/12. Chốt ca này vào sáng mai, trước 7 giờ.</span></span>%s</div>' % (CARD, ic('clock', 26), bdg('Đang mở', 'blue', True), btn('Chốt ca', 'pri', 'check', L('T-ChotCa'), 52))
 + kpis([('Số đơn', '15 đơn', 'trong ca này'), ('Doanh thu', '10.640.000đ', 'gồm cả ghi nợ'), ('Tiền đã thu', '9.830.000đ', 'cộng 2.500.000đ thu nợ'), ('Lợi nhuận của sạp', '1.310.000đ', 'doanh thu trừ giá báo')])
 + card(chead('Các ca trước') + table(['Ca', 'Trạng thái', 'Mở lúc', 'Chốt lúc', 'Người chốt', '>Số đơn', '>Doanh thu', '>Hao hụt'], [
   ca('07/12', bdg('Đã chốt', 'green', True), '07/12 06:05', '08/12 06:12', 'Nguyễn Văn Hùng', '42', '24.870.000đ', '4 kg'), ca('06/12', bdg('Đã chốt', 'green', True), '06/12 06:20', '07/12 06:05', 'Nguyễn Văn Hùng', '44', '25.930.000đ', '2 kg'),
   ca('05/12', bdg('Đã chốt', 'green', True), '05/12 06:11', '06/12 06:20', 'Trần Thị Mai', '45', '26.480.000đ', '0 kg')]), 'overflow:hidden'))
mk('T-Ca', 'F01 Ca làm việc', CA, 'Ca và chốt ca')
def cc(lo, sp, so, dem, gc=''):
    hh = int(so) - int(dem)
    r = [two(sp, lo), so + ' kg', '<span style="display:inline-flex;align-items:center;gap:8px">' + tin('Tồn đếm ' + sp, dem, right=True, w=100, h=46).replace('#CBD6D0', '#C2410C' if hh else '#CBD6D0') + mu('kg') + '</span>', neg('%d kg' % hh) if hh else mu('0'), tin('Ghi chú ' + sp, gc, 'Chỉ cần khi có hao hụt', w=250, h=46)]
    return (r, 'background:#FFF9F2') if hh else r
CHOT = screen('ca', 'Chốt ca ngày 07/12', 'App điền sẵn số trên sổ. Chỉ sửa những lô đếm thấy khác.',
 note('Vẫn bán hàng được trong lúc đếm. Nếu số trên sổ thay đổi vì có đơn mới, app sẽ báo để đếm lại lô đó.', 'blue')
 + card(table(['Sản phẩm và lô', '>Tồn trên sổ', 'Tồn đếm được', '>Hao hụt', 'Ghi chú hao hụt'], [
   cc('Lô nhận 05/12', 'Cà tím', '80', '80'), cc('Lô nhận 07/12', 'Cà tím', '180', '180'), cc('Lô nhận 06/12', 'Bắp cải', '142', '138', 'Bóc lá ngoài'), cc('Lô nhận 07/12', 'Su su', '120', '120'), cc('Lô nhận 06/12', 'Xà lách', '64', '62', 'Dập, bỏ'), cc('Lô nhận 07/12', 'Cà rốt', '140', '140')]), 'overflow:hidden')
 + '<div style="margin-top:auto;display:flex;align-items:center;justify-content:space-between;gap:12px"><span style="font-size:15px"><span style="font-weight:600">Hiện 6 trên 18 lô.</span> <span style="color:#55635C">Hao hụt đang nhập: 6 kg ở 2 lô. Hao hụt không vượt quá tồn trên sổ.</span></span>' + btn('Chốt ca', 'pri', 'check', L('T-ChotCa-XacNhan'), 52) + '</div>',
 btn('Quay lại', 'sec', 'back', L('T-Ca'), 44), pad='14px 20px 16px')
mk('T-ChotCa', 'F02 Chốt ca, đếm tồn', CHOT, 'Ca và chốt ca')
mk('T-ChotCa-XacNhan', 'F03 Xác nhận chốt ca', screen('ca', 'Chốt ca ngày 07/12', 'App điền sẵn số trên sổ. Chỉ sửa những lô đếm thấy khác.', CHOT[CHOT.index('<main'):CHOT.index('</main>')].split('>', 1)[1], pad='14px 20px 16px',
  overlay=cfm('clock', 'amber', 'Chốt ca ngày 07/12?', 'Sau khi chốt không sửa được đơn và lần thu nợ của ca này. Ca ngày 08/12 tự mở ngay.', [('Số đơn trong ca', '42 đơn'), ('Doanh thu', '24.870.000đ'), ('Hao hụt', '6 kg ở 2 lô')], 'Chốt ca', 'T-Ca', 'T-ChotCa')), 'Ca và chốt ca', 'T-ChotCa')

# ============ H. Bao cao, thong bao, tai khoan
DAYS = [('02/12', 24.1), ('03/12', 25.4), ('04/12', 26.0), ('05/12', 26.5), ('06/12', 25.9), ('07/12', 24.9), ('08/12', 10.6)]
MX = max(v for d, v in DAYS)
BARS = '<div style="padding:0 20px 14px"><div style="display:flex;align-items:flex-end;height:150px;border-bottom:1px solid #CBD6D0">%s</div><div style="display:flex;margin-top:6px;font-size:12.5px;color:#55635C">%s</div></div>' % (
 ''.join('<div style="flex:1;height:100%%;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;gap:4px"><span style="font-size:12.5px;font-weight:600">%s</span><div data-grow="y" style="width:52%%;max-width:48px;border-radius:5px 5px 0 0;background:%s;height:%.1f%%"></div></div>' % (('%.1f' % v).replace('.', ','), '#8FCDB1' if i == 6 else '#0D8558', v / MX * 78) for i, (d, v) in enumerate(DAYS)),
 ''.join('<span style="flex:1;text-align:center">%s</span>' % d for d, v in DAYS))
BC = screen('bc', 'Báo cáo của sạp', 'Sạp chỉ thấy số liệu của mình. Lợi nhuận bằng doanh thu trừ giá báo của phần hàng đã bán.',
 '<div style="display:flex;gap:10px;align-items:center">' + seg(['Ca này', '7 ngày', '30 ngày'], 1).replace('display:flex;padding:4px', 'display:inline-flex;padding:4px') + '<span style="font-size:13.5px;color:#55635C">02/12 – 08/12/2026</span></div>'
 + kpis([('Số đơn', '300 đơn', '7 ca'), ('Doanh thu', '163.400.000đ', 'gồm cả ghi nợ'), ('Tiền đã thu', '155.200.000đ', '95% doanh thu'), ('Lợi nhuận của sạp', '20.900.000đ', 'biên 12,8%')])
 + '<div style="flex:1;min-height:0;display:flex;gap:14px">' + card(chead('Doanh thu theo ca', sub='triệu đồng, ca 08/12 đang mở') + BARS, 'flex:1.3;min-width:0')
 + card(chead('Lợi nhuận theo lô', sub='cao nhất') + table(['Lô', '>Đã bán', '>Lợi nhuận'], [[two('Cà tím', 'Lô nhận 05/12'), '21 thùng', B('745.500đ')], [two('Cà rốt', 'Lô nhận 04/12'), '36 bịch', B('828.000đ')], [two('Su su', 'Lô nhận 07/12'), '38 bịch', B('471.000đ')]]), 'flex:1;min-width:0;overflow:hidden') + '</div>')
mk('T-BaoCao', 'G01 Báo cáo của sạp', BC, 'Báo cáo, thông báo, tài khoản')
def tb(icon, tone, title, desc, when, unread=False, href='T-NhanHang'):
    bg, fg = TONE[tone]
    return '<a href="%s" style="display:flex;align-items:center;gap:14px;padding:14px 20px;border-top:1px solid #EDF1EF;color:#14201A;%s"><span style="width:10px;height:10px;border-radius:5px;background:%s;flex:none"></span><span style="width:44px;height:44px;border-radius:12px;background:%s;color:%s;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="flex:1;min-width:0;line-height:1.4"><span style="display:block;font-weight:%s">%s</span><span style="display:block;font-size:13.5px;color:#55635C">%s</span></span><span style="font-size:13px;color:#55635C;white-space:nowrap">%s</span></a>' % (L(href), 'background:#FBFDFC' if unread else '', '#C2410C' if unread else 'transparent', bg, fg, ic(icon, 20), '600' if unread else '500', title, desc, when)
TBAO = screen('tb', 'Thông báo', '2 thông báo chưa đọc', card(
 tb('truck', 'blue', 'Phiếu nhập hàng mới PN-081226-03', '6 dòng hàng, hàng về khoảng 21 giờ. Bấm để nhận hàng.', 'Hôm nay 13:05', True).replace('border-top:1px solid #EDF1EF;', '')
 + tb('edit', 'orange', 'Đầu mối sửa giá báo Bắp cải', 'PN-071226-03: 9.000đ thành 9.500đ một ký.', 'Hôm nay 08:02', True, 'T-GiaBao')
 + tb('clock', 'gray', 'Nhắc chốt ca ngày 07/12', 'Sạp đã chốt lúc 06:12.', 'Hôm nay 07:00', href='T-Ca')
 + tb('tag', 'gray', 'Đầu mối đổi giá bán mặc định Cà tím', 'Lô nhận 07/12: 350.000đ thành 340.000đ một thùng.', 'Hôm qua 16:20', href='T-TonKho')
 + tb('alert', 'gray', 'Nhắc nhập giá báo PN-061226-04', 'Sạp đã nhập đủ giá báo lúc 08:15.', 'Hôm qua 07:00', href='T-GiaBao')
 + tb('bell', 'gray', 'Thông báo chung: Đổi giờ giao hàng từ ngày 10/12', 'Từ 10/12 hàng về sớm hơn một tiếng, khoảng 20 giờ.', '06/12 15:20', href='T-ThongBao'), 'overflow:hidden'), btn('Đánh dấu đã đọc hết', 'sec', h=44))
mk('T-ThongBao', 'G02 Thông báo', TBAO, 'Báo cáo, thông báo, tài khoản')
TK = screen('tk', 'Tài khoản', 'Trần Thị Mai, nhân viên Sạp A1',
 '<div style="display:flex;gap:14px;align-items:flex-start">' + card('<div style="padding:18px 20px;display:flex;flex-direction:column;gap:14px"><div style="display:flex;align-items:center;gap:14px"><span style="width:56px;height:56px;border-radius:28px;background:#E6F4EC;color:#0B6B47;font-size:18px;font-weight:600;display:flex;align-items:center;justify-content:center">TM</span>' + two('Trần Thị Mai', 'Đăng nhập bằng số 0935 555 447') + '</div>' + kv([('Sạp', 'Sạp A1'), ('Máy này', 'iPad, đăng nhập từ 05:48 hôm nay'), ('Máy khác đang đăng nhập', '1 điện thoại')]) + '<div style="display:flex;align-items:center;gap:14px;padding:14px;border:1px solid #EDF1EF;border-radius:12px"><span style="width:44px;height:44px;border-radius:12px;background:#E6F4EC;color:#0B6B47;display:flex;align-items:center;justify-content:center;flex:none">' + ic('finger', 22) + '</span><span style="flex:1;min-width:0">' + two('Đăng nhập bằng vân tay hoặc khuôn mặt', 'Đang bật trên iPad này. Đổi mật khẩu thì phải bật lại.') + '</span><button role="switch" aria-checked="true" aria-label="Đăng nhập bằng vân tay hoặc khuôn mặt" style="position:relative;flex:none;width:54px;height:32px;border:0;border-radius:16px;background:#0D8558"><span style="position:absolute;top:3px;left:25px;width:26px;height:26px;border-radius:13px;background:#fff;box-shadow:0 1px 2px rgba(16,41,31,.3)"></span></button></div>' + btn('Đăng xuất khỏi máy này', 'dout', 'logout', L('Main')) + '</div>', 'flex:1')
 + card('<div style="padding:18px 20px;display:flex;flex-direction:column;gap:14px"><h2 style="margin:0;font-size:16.5px;font-weight:600">Đổi mật khẩu</h2>' + fld('Mật khẩu hiện tại', tin('Mật khẩu hiện tại', '', typ='password')) + fld('Mật khẩu mới', tin('Mật khẩu mới', '', 'Ít nhất 8 ký tự', typ='password')) + fld('Nhập lại mật khẩu mới', tin('Nhập lại mật khẩu mới', '', typ='password')) + btn('Đổi mật khẩu', 'pri') + '<span style="font-size:13px;color:#55635C">Quên mật khẩu thì báo chủ đầu mối để đặt lại.</span></div>', 'flex:1') + '</div>')
mk('T-TaiKhoan', 'G03 Tài khoản', TK, 'Báo cáo, thông báo, tài khoản')

# ============ H, I. Trang thai dang tai va trong
SPIN = '<svg class="spin" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.2-8.56"/></svg>'
def sk(w, h, r=6, extra=''):
    return '<span class="sk" style="display:block;width:%s;height:%dpx;border-radius:%dpx;%s"></span>' % (w, h, r, extra)
def empty(icon, title, text, action=''):
    return ('<div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;text-align:center;padding:32px 24px"><span style="width:72px;height:72px;border-radius:36px;background:#EEF2F0;color:#55635C;display:flex;align-items:center;justify-content:center">%s</span>'
            '<h2 style="margin:8px 0 0;font-size:19px;font-weight:600">%s</h2><div style="max-width:440px;color:#55635C;line-height:1.5">%s</div>%s</div>') % (ic(icon, 32), title, text, ('<div style="margin-top:10px;display:flex">%s</div>' % action) if action else '')
def ecard(*a):
    return card(empty(*a), 'flex:1;min-height:0;display:flex')
def aside_of(html):
    return html[html.index('<aside'):html.rindex('</aside>') + 8]
def pos_left(inner, q=''):
    s = '<label style="flex:1;display:flex;align-items:center;gap:10px;height:48px;box-sizing:border-box;padding:0 14px;border:1px solid #CBD6D0;border-radius:12px;background:#fff;color:#55635C">%s<input type="text" aria-label="Tìm sản phẩm" placeholder="Tìm sản phẩm, gõ không dấu cũng được"%s style="flex:1;min-width:0;border:0;outline:none;background:transparent;font-size:16px"></label>' % (ic('search', 20), (' value="%s"' % q) if q else '')
    return '<div style="flex:1;min-width:0;display:flex;flex-direction:column;gap:12px"><div style="display:flex;gap:10px">%s%s</div>%s</div>' % (s, btn('Đơn trong ca', 'sec', 'receipt', L('T-DonTrongCa')), inner)
def pos_wrap(left, aside):
    return '<div style="flex:1;min-height:0;display:flex;gap:14px">%s%s</div>' % (left, aside)
SUBP = 'Sạp A1, đơn thứ 15 của ca'
G = 'Trạng thái đang tải'
SKCARD = '<div style="%s;padding:14px 16px;min-height:104px;box-sizing:border-box;display:flex;flex-direction:column;gap:10px">%s%s%s</div>' % (CARD, sk('62%', 18), sk('48%', 12), sk('40%', 18, extra='margin-top:auto'))
SKASIDE = ('<aside style="flex:none;width:372px;%s;display:flex;flex-direction:column;overflow:hidden"><div style="padding:14px 16px 12px;display:flex;flex-direction:column;gap:12px"><h2 style="margin:0;font-size:16.5px;font-weight:600">Đơn đang tạo</h2>%s</div><div style="flex:1;padding:8px 16px;display:flex;flex-direction:column;gap:20px">%s</div>'
           '<div style="padding:14px 16px 16px;border-top:1px solid #DFE6E2;display:flex;flex-direction:column;gap:12px">%s<span style="height:56px;display:flex;align-items:center;justify-content:center;border-radius:14px;background:#E6ECE8;color:#55635C;font-size:16.5px;font-weight:600">Thanh toán</span></div></aside>') % (
    CARD, sk('100%', 52, 12), ''.join('<div style="display:flex;flex-direction:column;gap:8px">%s%s</div>' % (sk('%d%%' % w, 14), sk('%d%%' % (w - 22), 11)) for w in (68, 54, 61)), sk('100%', 26))
mk('TT-DangTai-BanHang', 'H01 Bán hàng, đang tải', screen('ban', 'Bán hàng', 'Sạp A1', pos_wrap(pos_left('<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px">%s</div><div role="status" style="font-size:13px;color:#55635C">Đang tải sản phẩm còn hàng của sạp.</div>' % (SKCARD * 9)), SKASIDE)), G)
RA = 'margin-left:auto'
mk('TT-DangTai-DanhSach', 'H02 Danh sách, đang tải', screen('ban', 'Đơn trong ca', 'Ca 08/12',
 kpis([(l, sk('120px', 20, extra='margin:7px 0 6px'), sk('96px', 10, extra='margin-bottom:4px')) for l in ('Số đơn', 'Doanh thu', 'Tiền đã thu', 'Ghi nợ mới')])
 + card(table(['Mã đơn', 'Giờ', 'Khách', '>Dòng', '>Tổng tiền', '>Khách đưa', '>Ghi nợ', 'Thanh toán'], [[sk('140px', 14), sk('40px', 14), sk('%dpx' % w, 14), sk('16px', 14, extra=RA), sk('84px', 14, extra=RA), sk('84px', 14, extra=RA), sk('70px', 14, extra=RA), sk('92px', 24, 7)] for w in (130, 70, 110, 70, 70, 120, 90)]), 'overflow:hidden')
 + '<div role="status" style="font-size:13px;color:#55635C">Đang tải đơn của ca. Các danh sách khác trong app cũng hiện khung chờ như thế này.</div>', btn('Bán hàng', 'pri', 'plus', L('T-BanHang-Trong'), 44)), G)
_a, _b = btn('Quay lại', 'sec', href=L('T-BanHang')), btn('Lưu đơn', 'pri', 'check', L('T-BanHang-Xong'))
assert _a + _b in PAY
PAYSAVE = PAY.replace(_a + _b, '<span style="height:48px;box-sizing:border-box;display:inline-flex;align-items:center;padding:0 18px;border-radius:12px;font-size:15.5px;border:1px solid #DFE6E2;background:#F7F9F8;color:#6B7872;white-space:nowrap">Quay lại</span><button disabled="disabled" aria-busy="true" style="height:48px;box-sizing:border-box;display:inline-flex;align-items:center;gap:8px;padding:0 18px;border-radius:12px;font-size:15.5px;border:0;background:#0D8558;color:#fff;font-weight:600;white-space:nowrap;cursor:default">' + SPIN + 'Đang lưu đơn</button>')
mk('TT-DangLuu', 'H03 Thanh toán, đang lưu đơn', screen('ban', 'Bán hàng', SUBP, pos_body(), overlay=PAYSAVE), G, 'T-BanHang-ThanhToan')
G = 'Trạng thái trống'
mk('TT-Trong-BanHang', 'I01 Bán hàng, chưa có hàng', screen('ban', 'Bán hàng', 'Sạp A1, đơn thứ 1 của ca', pos_wrap(pos_left(ecard('package', 'Sạp chưa có hàng để bán', 'Màn hình này chỉ hiện sản phẩm còn hàng. Khi đầu mối gửi phiếu và sạp nhận hàng xong, sản phẩm sẽ hiện ở đây.', btn('Xem phiếu nhập hàng', 'pri', 'truck', L('T-NhanHang')))), aside_of(pos_body(True)))), G)
mk('TT-KhongKetQua', 'I02 Tìm sản phẩm, không có kết quả', screen('ban', 'Bán hàng', SUBP, pos_wrap(pos_left(ecard('search', 'Không thấy sản phẩm nào khớp “dua leo”', 'Sạp không còn lô nào của sản phẩm này, hoặc tên gõ chưa đúng. Thử gõ ngắn hơn, không dấu cũng được.', btn('Xóa tìm kiếm', 'sec', href=L('T-BanHang'))), 'dua leo'), aside_of(pos_body()))), G)
mk('TT-Trong-Don', 'I03 Đơn trong ca, chưa có đơn', screen('ban', 'Đơn trong ca', 'Ca 08/12, chưa có đơn',
 kpis([('Số đơn', '0 đơn', 'trong ca này'), ('Doanh thu', '0đ', 'gồm cả phần ghi nợ'), ('Tiền đã thu', '0đ', 'tiền bán cộng thu nợ'), ('Ghi nợ mới', '0đ', 'chưa có')])
 + ecard('receipt', 'Ca này chưa có đơn nào', 'Đơn bán trong ca 08/12 hiện ở đây ngay sau khi lưu.', btn('Bán hàng', 'pri', 'plus', L('T-BanHang-Trong'))), btn('Bán hàng', 'pri', 'plus', L('T-BanHang-Trong'), 44)), G)
mk('TT-Trong-NhanHang', 'I04 Nhận hàng, không có phiếu cần làm', screen('nhan', 'Nhận hàng', 'Phiếu nhập hàng đầu mối gửi cho Sạp A1',
 '<div style="display:flex;gap:10px;align-items:center">' + seg(['Cần làm, 0', 'Đã xong, 14']).replace('display:flex;padding:4px', 'display:inline-flex;padding:4px') + '</div>'
 + ecard('check', 'Không có phiếu nào cần làm', 'Sạp đã nhận hết hàng và nhập đủ giá báo. Phiếu mới của đầu mối sẽ hiện ở đây, kèm thông báo.')), G)
mk('TT-Trong-TonKho', 'I05 Tồn kho, chưa có lô còn hàng', screen('ton', 'Tồn kho', 'Số trên sổ của Sạp A1, cập nhật sau mỗi đơn',
 kpis([('Lô còn hàng', '0 lô', '0 sản phẩm'), ('Lô tồn quá 2 ngày', '0 lô', 'không có'), ('Lô chưa có giá bán mặc định', '0 lô', 'không có')])
 + ecard('package', 'Sạp chưa có lô nào còn hàng', 'Tồn kho tăng khi sạp nhận hàng theo phiếu của đầu mối, và giảm theo từng đơn bán.', btn('Xem phiếu nhập hàng', 'sec', 'truck', L('T-NhanHang')))), G)
mk('TT-Trong-KhachNo', 'I06 Khách sỉ, chưa có khách', screen('no', 'Khách sỉ và công nợ', 'Chưa có khách sỉ',
 '<div style="display:flex;gap:10px"><label style="flex:1;display:flex;align-items:center;gap:10px;height:48px;box-sizing:border-box;padding:0 14px;border:1px solid #CBD6D0;border-radius:12px;background:#fff;color:#55635C">' + ic('search', 20) + '<input type="text" aria-label="Tìm khách" placeholder="Tìm tên hoặc số điện thoại" style="flex:1;min-width:0;border:0;outline:none;background:transparent;font-size:16px"></label>' + seg(['Đang nợ, 0', 'Tất cả, 0']).replace('display:flex;padding:4px', 'display:inline-flex;flex:none;padding:4px') + '</div>'
 + ecard('users', 'Sạp chưa có khách sỉ', 'Khách sỉ là khách được mua nợ. Thêm khách ở đây, hoặc thêm ngay lúc chọn khách khi bán hàng.', btn('Thêm khách sỉ', 'pri', 'plus', L('T-ThemKhach'))), btn('Thêm khách sỉ', 'pri', 'plus', L('T-ThemKhach'), 44)), G)
mk('TT-Trong-ThongBao', 'I07 Thông báo, chưa có thông báo', screen('tb', 'Thông báo', 'Không có thông báo chưa đọc', ecard('bell', 'Chưa có thông báo', 'Phiếu nhập hàng mới, nhắc chốt ca, nhắc nhập giá báo và các lần đầu mối đổi giá sẽ hiện ở đây.')), G)
mk('TT-Trong-BaoCao', 'I08 Báo cáo, chưa có số liệu', screen('bc', 'Báo cáo của sạp', 'Sạp chỉ thấy số liệu của mình. Lợi nhuận bằng doanh thu trừ giá báo của phần hàng đã bán.',
 '<div style="display:flex;gap:10px;align-items:center">' + seg(['Ca này', '7 ngày', '30 ngày'], 1).replace('display:flex;padding:4px', 'display:inline-flex;padding:4px') + '<span style="font-size:13.5px;color:#55635C">02/12 – 08/12/2026</span></div>'
 + kpis([('Số đơn', '0 đơn', '0 ca'), ('Doanh thu', '0đ', 'gồm cả ghi nợ'), ('Tiền đã thu', '0đ', 'chưa có'), ('Lợi nhuận của sạp', '0đ', 'chưa có')])
 + ecard('chart', 'Chưa có số liệu trong 7 ngày này', 'Báo cáo có số khi sạp có đơn bán. Thử chọn khoảng thời gian khác.')), G)

for _s, _n in (('TT-Trong-NhanHang', '1'), ('TT-Trong-ThongBao', '2')):
    _h, _k = re.subn(r'<span style="position:absolute;top:8px;right:18px;[^"]*">%s</span>' % _n, '', OUT[_s]['html'])
    assert _k == 1, (_s, _k)
    OUT[_s]['html'] = _h

# ============ ghi tep
DC = '''<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>%s</title>
<script src="./support.js"></script>
</head>
<body>
<x-dc>
<helmet>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<style>
%s
</style>
</helmet>
%s
</x-dc>
<script type="text/x-dc" data-dc-script data-props='{"$preview":{"width":%d,"height":%d}}'>
class Component extends DCLogic {
renderVals() {
return {};
}
}
</script>
</body>
</html>
'''
os.makedirs('project', exist_ok=True)
VOID = set(['meta', 'link', 'input', 'br', 'path', 'rect', 'circle', 'polyline', 'polygon'])
for stem in ORDER:
    o = OUT[stem]
    assert '@@' not in o['html'], stem
    v = DC % (o['title'], CSS, o['html'], W, H)
    io.open('project/%s.dc.html' % stem, 'w', encoding='utf-8').write(v)
    bad = []
    for tag in sorted(set(re.findall(r'<([a-zA-Z][\w-]*)', v))):
        if tag in VOID: continue
        a = len(re.findall(r'<%s[\s>]' % tag, v)); b = v.count('</%s>' % tag)
        if a != b: bad.append((tag, a, b))
    for t in re.findall(r'<table>.*?</table>', v, flags=re.S):
        nth = len(re.findall(r'<th[\s>]', t))
        for tr in re.findall(r'<tr[^>]*>(.*?)</tr>', t, flags=re.S)[1:]:
            if len(re.findall(r'<td[\s>]', tr)) != nth: bad.append(('cols', nth, len(re.findall(r'<td[\s>]', tr))))
    if bad or '%s' in v: print('CHECK', stem, bad)
links = set(re.findall(r'href="([^"#]+)\.dc\.html"', ''.join(o['html'] for o in OUT.values())))
print('missing links:', sorted(l for l in links if l not in OUT))
groups = []
for stem in ORDER:
    g = OUT[stem]['group']
    if not groups or groups[-1][0] != g: groups.append((g, []))
    groups[-1][1].append(stem)
boards, order, notes, y = {}, [], {}, 0
for gi, (g, stems) in enumerate(groups):
    for i, s in enumerate(stems):
        boards[s + '.dc.html'] = {'x': i * (W + 80), 'y': y, 'w': W, 'h': H, 'title': OUT[s]['title'], 'is_interactive': True}
        order.append(s + '.dc.html')
    notes['nhom-%d' % gi] = {'x': 0, 'y': y - 300, 'text': g, 'kind': 'title1', 'maxW': len(stems) * (W + 80) - 80}
    y += H + 480
notes['ghi-chu'] = {'x': 8 * (W + 80), 'y': 0, 'w': 520, 'size': 'l', 'text': 'App của nhân viên sạp trên tablet màn ngang, khung 1180 × 820. Cùng tông màu với CRM, chữ và nút to hơn để bấm bằng tay. Số liệu và tên trong mẫu là dữ liệu minh họa.'}
canvas = {'v': 3, 'createdOnFiles': {'v': 1, 'at': '2026-12-08T08:40:00Z'}, 'title': 'Mẫu giao diện app sạp trên tablet', 'launch': {'view': 'canvas'}, 'pages': [], 'boards': boards, 'order': order, 'notes': notes, 'designSystems': []}
json.dump(canvas, io.open('project/canvas.json', 'w', encoding='utf-8'), ensure_ascii=False)
json.dump(dict(order=ORDER, groups=[(g, s) for g, s in groups], screens=dict((k, dict(title=v['title'], html=v['html'], parent=v['parent'])) for k, v in OUT.items()), css=CSS), io.open('_data.json', 'w', encoding='utf-8'), ensure_ascii=False)
print(len(ORDER), 'screens', [(g, len(s)) for g, s in groups])
