import re, json, io

ICON = {
 'dashboard': '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
 'truck': '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>',
 'package': '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
 'sliders': '<path d="M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4"/>',
 'receipt': '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
 'undo': '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"/>',
 'clock': '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
 'users': '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
 'wallet': '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
 'trending': '<path d="M22 7 13.5 15.5l-5-5L2 17"/><path d="M16 7h6v6"/>',
 'chart': '<path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
 'layers': '<path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5"/><path d="m3 17 9 5 9-5"/>',
 'alert': '<path d="m21.7 18-8-14a2 2 0 0 0-3.5 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.7-3Z"/><path d="M12 9v4M12 17h.01"/>',
 'store': '<path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4"/><path d="M2 7h20"/>',
 'user': '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
 'tag': '<path d="M12.6 2.6A2 2 0 0 0 11.2 2H4a2 2 0 0 0-2 2v7.2a2 2 0 0 0 .6 1.4l8.7 8.7a2.4 2.4 0 0 0 3.4 0l6.6-6.6a2.4 2.4 0 0 0 0-3.4Z"/><path d="M7.5 7.5h.01"/>',
 'building': '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>',
 'bell': '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
 'history': '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
 'cog': '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9 7 7M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1 7 17M17 7l2.1-2.1"/>',
 'search': '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
 'plus': '<path d="M5 12h14M12 5v14"/>',
 'calendar': '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
 'down': '<path d="m6 9 6 6 6-6"/>',
 'right': '<path d="m9 18 6-6-6-6"/>',
 'updown': '<path d="m7 15 5 5 5-5"/><path d="m7 9 5-5 5 5"/>',
 'help': '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
 'panel': '<rect width="18" height="18" x="3" y="3" rx="2"/><path d="M9 3v18"/>',
 'refresh': '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
 'logout': '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
 'banknote': '<rect width="20" height="12" x="2" y="6" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
 'coins': '<circle cx="8" cy="8" r="6"/><path d="M18.09 10.37A6 6 0 1 1 10.34 18"/><path d="M7 6h1v4"/>',
 'leaf': '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>',
 'check': '<path d="M20 6 9 17l-5-5"/>',
}
def ic(name, size=16, sw=1.8):
    return '<svg aria-hidden="true" width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="%s" stroke-linecap="round" stroke-linejoin="round" style="flex:none">%s</svg>' % (size, size, sw, ICON[name])
def icons(s):
    return re.sub(r'@@i:(\w+)(?::(\d+))?@@', lambda m: ic(m.group(1), int(m.group(2) or 16)), s)

THEME = {
 'dark': dict(BG='#10291F', BORDER='#10291F', TEXT='#C3D3CB', LABEL='#8FA89C', HOVER='#1A3A2D', TITLE='#FFFFFF', SUB='#9DB3A8',
              ACTIVE='background:#1F4A38;color:#FFFFFF;font-weight:600', BADGE='background:#F2B84B;color:#2B1D00', CARD='#183628', LOGO='#19A06C'),
 'light': dict(BG='#FFFFFF', BORDER='#DFE6E2', TEXT='#3A4741', LABEL='#6B7872', HOVER='#F1F5F3', TITLE='#14201A', SUB='#6B7872',
               ACTIVE='background:#E6F4EC;color:#0B6B47;font-weight:600', BADGE='background:#FFE8D4;color:#9A3412', CARD='#F3F6F4', LOGO='#0D8558'),
}
NAV = [
 (None, [('Tổng quan', 'dashboard', 'Main.dc.html', 'home', None)]),
 ('Nhập hàng', [('Phiếu nhập hàng', 'truck', 'PhieuNhap-DanhSach.dc.html', 'phieu', '4')]),
 ('Kho', [('Tồn kho', 'package', '#', '', None), ('Điều chỉnh tồn', 'sliders', '#', '', None)]),
 ('Hoạt động của sạp', [('Đơn bán', 'receipt', '#', '', None), ('Khách trả hàng', 'undo', '#', '', None), ('Ca và chốt ca', 'clock', '#', '', '1')]),
 ('Công nợ', [('Khách của sạp', 'users', '#', '', None), ('Nhà cung cấp', 'wallet', '#', '', None)]),
 ('Báo cáo', [('Lợi nhuận đầu mối', 'trending', '#', '', None), ('Doanh thu sạp', 'chart', '#', '', None), ('Lợi nhuận theo lô', 'layers', '#', '', None), ('Hao hụt', 'alert', '#', '', None)]),
 ('Danh mục', [('Sạp', 'store', '#', '', None), ('Nhân viên', 'user', '#', '', None), ('Sản phẩm', 'tag', '#', '', None), ('Nhà cung cấp', 'building', '#', '', None)]),
 ('Hệ thống', [('Thông báo', 'bell', '#', '', None), ('Nhật ký', 'history', '#', '', None), ('Cài đặt', 'cog', '#', '', None)]),
]
def nav(t, active, home):
    o = []
    for label, items in NAV:
        if label:
            o.append('<div style="padding:14px 10px 5px;font-size:12px;font-weight:500;color:%s">%s</div>' % (t['LABEL'], label))
        for name, icon, href, key, badge in items:
            if key == 'home':
                href = home
            st = (' style="%s"' % t['ACTIVE']) if key and key == active else ''
            cur = ' aria-current="page"' if st else ''
            b = ('<span style="margin-left:auto;font-size:11px;font-weight:600;border-radius:9px;padding:1px 7px;%s">%s</span>' % (t['BADGE'], badge)) if badge else ''
            o.append('<a href="%s"%s%s>%s<span>%s</span>%s</a>' % (href, cur, st, ic(icon, 16), name, b))
    return '\n'.join(o)

SHELL = '''<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>@@TITLE@@</title>
<script src="./support.js"></script>
</head>
<body>
<x-dc>
<helmet>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<style>
body{margin:0;font-family:Inter,system-ui,sans-serif;font-size:14px;line-height:1.5;color:#14201A;background:#F3F6F4;font-variant-numeric:tabular-nums}
a{color:#0B6B47;text-decoration:none}a:hover{color:#084F35}
nav a{display:flex;align-items:center;gap:10px;height:34px;box-sizing:border-box;padding:0 10px;border-radius:8px;font-size:13.5px;color:@@TEXT@@}
nav a:hover{background:@@HOVER@@;color:@@TITLE@@}
table{width:100%;border-collapse:collapse}
th{font-size:12px;font-weight:500;color:#55635C;text-align:left;padding:9px @@PADX@@;background:#F7F9F8;border-top:1px solid #EDF1EF;border-bottom:1px solid #EDF1EF;white-space:nowrap}
td{padding:@@PADY@@ @@PADX@@;border-bottom:1px solid #EDF1EF;white-space:nowrap}
th:first-child,td:first-child{padding-left:20px}
th:last-child,td:last-child{padding-right:20px}
tbody tr:last-child td{border-bottom:0}
.r{text-align:right}
button{font:inherit;cursor:pointer}
input{font:inherit;color:#14201A}
button:focus-visible,a:focus-visible,input:focus-visible{outline:2px solid #0D8558;outline-offset:2px}
</style>
</helmet>
<div style="display:flex;flex-wrap:wrap;min-height:100vh">
<nav aria-label="Điều hướng chính" style="flex:1 0 240px;max-width:240px;box-sizing:border-box;background:@@BG@@;border-right:1px solid @@BORDER@@;padding:12px;display:flex;flex-direction:column;gap:2px">
<button aria-label="Đổi nơi làm việc" style="display:flex;align-items:center;gap:10px;width:100%;padding:8px;margin-bottom:8px;border:0;border-radius:10px;background:@@CARD@@;color:@@SUB@@;text-align:left">
<span style="width:32px;height:32px;border-radius:9px;background:@@LOGO@@;color:#fff;display:flex;align-items:center;justify-content:center;flex:none">@@i:leaf:18@@</span>
<span style="flex:1;min-width:0;line-height:1.3"><span style="display:block;font-size:14px;font-weight:600;color:@@TITLE@@">Đầu mối rau củ</span><span style="display:block;font-size:12px">4 sạp đang hoạt động</span></span>
@@i:updown:14@@
</button>
@@NAV@@
<div style="margin-top:auto;padding-top:14px">
<div style="display:flex;align-items:center;gap:10px;padding:8px;border-radius:10px;background:@@CARD@@">
<span style="width:32px;height:32px;border-radius:16px;background:@@LOGO@@;color:#fff;font-size:12px;font-weight:600;display:flex;align-items:center;justify-content:center;flex:none">AD</span>
<span style="flex:1;min-width:0;line-height:1.3"><span style="display:block;font-size:13.5px;font-weight:600;color:@@TITLE@@">Admin</span><span style="display:block;font-size:12px;color:@@SUB@@">Chủ đầu mối</span></span>
<button aria-label="Đăng xuất" style="width:30px;height:30px;border:0;border-radius:8px;background:transparent;color:@@SUB@@;display:flex;align-items:center;justify-content:center">@@i:logout:16@@</button>
</div>
</div>
</nav>
<div style="flex:999 1 560px;min-width:0;display:flex;flex-direction:column">
<header style="min-height:56px;box-sizing:border-box;display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:8px 24px;background:#fff;border-bottom:1px solid #DFE6E2">
<button aria-label="Thu gọn thanh bên" style="width:32px;height:32px;border:0;border-radius:8px;background:transparent;color:#55635C;display:flex;align-items:center;justify-content:center">@@i:panel:18@@</button>
<div style="display:flex;align-items:center;gap:8px;font-size:13.5px;color:#55635C">@@CRUMBS@@</div>
<label style="margin-left:auto;display:flex;align-items:center;gap:8px;flex:0 1 320px;height:36px;box-sizing:border-box;padding:0 8px 0 12px;border:1px solid #DFE6E2;border-radius:8px;background:#F7F9F8;color:#55635C">@@i:search:16@@<input type="text" aria-label="Tìm kiếm" placeholder="Tìm phiếu, đơn bán, khách, sản phẩm" style="flex:1;min-width:0;border:0;background:transparent;outline:none;font-size:13.5px"><span style="font-size:11px;font-weight:500;border:1px solid #DFE6E2;border-radius:5px;background:#fff;padding:1px 6px;white-space:nowrap">Ctrl K</span></label>
<a href="#" style="height:36px;box-sizing:border-box;display:flex;align-items:center;gap:6px;padding:0 14px 0 10px;border-radius:8px;background:#0D8558;color:#fff;font-size:13.5px;font-weight:600">@@i:plus:16@@Tạo phiếu nhập</a>
<button aria-label="Thông báo, 3 chưa đọc" style="position:relative;width:36px;height:36px;border:1px solid #DFE6E2;border-radius:8px;background:#fff;color:#3A4741;display:flex;align-items:center;justify-content:center">@@i:bell:16@@<span style="position:absolute;top:-5px;right:-5px;min-width:16px;height:16px;border-radius:8px;background:#C2410C;color:#fff;font-size:10px;font-weight:700;line-height:16px;text-align:center">3</span></button>
<button aria-label="Trợ giúp" style="width:36px;height:36px;border:1px solid #DFE6E2;border-radius:8px;background:#fff;color:#3A4741;display:flex;align-items:center;justify-content:center">@@i:help:16@@</button>
</header>
@@MAIN@@
</div>
</div>
</x-dc>
<script type="text/x-dc" data-dc-script data-props='{"$preview":{"width":1440,"height":@@H@@}}'>
class Component extends DCLogic {
@@LOGIC@@
}
</script>
</body>
</html>
'''

PANEL = 'background:#fff;border:1px solid #DFE6E2;border-radius:12px'
H2 = 'margin:0;font-size:15px;font-weight:600;color:#14201A'
SEG = 'display:flex;flex-wrap:wrap;padding:3px;border-radius:9px;background:#E6ECE8;gap:2px'
SEGB = 'height:30px;padding:0 12px;border:0;border-radius:7px;font-size:13px;font-weight:500;white-space:nowrap'

def kcell(key, label, icon, tint, ink):
    return (('<div style="flex:1 1 200px;min-width:0;box-sizing:border-box;background:#fff;padding:16px;display:flex;flex-direction:column;gap:10px">'
     '<div style="display:flex;align-items:center;gap:10px"><span style="width:30px;height:30px;border-radius:8px;background:%s;color:%s;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="font-size:13px;font-weight:500;color:#55635C">%s</span></div>'
     '<div style="display:flex;align-items:flex-end;justify-content:space-between;gap:8px"><span style="font-size:24px;font-weight:600;letter-spacing:-.01em;line-height:1.2;color:#14201A;white-space:nowrap">{{K.value}}</span><svg aria-hidden="true" width="44" height="24" viewBox="0 0 44 24" style="flex:none"><polyline points="{{K.spark}}" fill="none" stroke="%s" stroke-width="1.75" stroke-linejoin="round" stroke-linecap="round"/></svg></div>'
     '<div style="display:flex;align-items:center;gap:8px;font-size:12px;color:#55635C"><span style="font-weight:600;border-radius:6px;padding:1px 6px;white-space:nowrap;{{K.chip}}">{{K.delta}}</span><span style="white-space:nowrap">{{K.sub}}</span></div>'
     '</div>\n') % (tint, ink, ic(icon, 16), label, ink)).replace('K.', key + '.')

def todo(icon, tint, ink, title, sub, count, href):
    return ('<a href="%s" style="display:flex;align-items:center;gap:12px;padding:11px 20px;border-top:1px solid #EDF1EF;color:#14201A">'
     '<span style="width:34px;height:34px;border-radius:9px;background:%s;color:%s;display:flex;align-items:center;justify-content:center;flex:none">%s</span>'
     '<span style="flex:1;min-width:0;line-height:1.35"><span style="display:block;font-weight:500">%s</span><span style="display:block;font-size:12px;color:#55635C">%s</span></span>'
     '<span style="font-size:16px;font-weight:600">%s</span><span style="color:#6B7872;display:flex">%s</span></a>\n') % (href, tint, ink, ic(icon, 16), title, sub, count, ic('right', 16))

def trow(i):
    s = ('<tr style="{{T.rowCss}}">'
     '<td><span style="display:flex;align-items:center;gap:10px"><span style="width:32px;height:32px;border-radius:8px;background:#E6F4EC;color:#0B6B47;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex:none">{{T.code}}</span><span style="line-height:1.3"><span style="display:block;font-weight:600">{{T.name}}</span><span style="display:block;font-size:12px;color:#55635C">{{T.staff}}</span></span></span></td>'
     '<td class="r" style="font-weight:600">{{T.rev}}</td>'
     '<td><span style="display:flex;align-items:center;gap:8px"><span style="flex:none;width:96px;height:6px;border-radius:3px;background:#E6ECE8"><span data-grow="x" style="display:block;height:6px;border-radius:3px;background:#0D8558;width:{{T.w}}"></span></span><span style="font-size:12px;color:#55635C">{{T.share}}</span></span></td>'
     '<td class="r">{{T.orders}}</td>'
     '<td class="r">{{T.profit}}</td>'
     '<td class="r">{{T.cash}}</td>'
     '<td class="r">{{T.debt}}</td>'
     '<td><span style="line-height:1.3"><span style="display:block">{{T.lots}}</span><span style="display:block;font-size:12px;{{T.oldCss}}">{{T.old}}</span></span></td>'
     '<td class="r">{{T.waste}}</td>'
     '<td><span style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;border-radius:6px;padding:2px 8px;{{T.shiftCss}}"><span style="width:6px;height:6px;border-radius:3px;background:currentColor"></span>{{T.shift}}</span></td>'
     '</tr>\n')
    return s.replace('T.', 't%d.' % i)

def legend(color, name, pct, hole):
    return '<div style="display:flex;align-items:center;gap:8px"><span style="width:10px;height:10px;border-radius:3px;background:%s;flex:none"></span><span style="flex:1;min-width:0">%s</span><span style="color:#55635C">{{%s}}</span><span style="font-weight:600;width:34px;text-align:right">%s</span></div>\n' % (color, name, hole, pct)

def stage(color, name, count, w):
    return '<div style="display:flex;align-items:center;gap:10px"><span style="width:8px;height:8px;border-radius:4px;background:%s;flex:none"></span><span style="flex:0 0 118px">%s</span><span style="flex:1;height:6px;border-radius:3px;background:#EEF2F0"><span data-grow="x" style="display:block;height:6px;border-radius:3px;background:%s;width:%s"></span></span><span style="font-weight:600;width:20px;text-align:right">%s</span></div>\n' % (color, name, color, w, count)

def debtor(ini, name, stall, amt):
    return '<div style="display:flex;align-items:center;gap:10px;padding:9px 0;border-top:1px solid #EDF1EF"><span style="width:30px;height:30px;border-radius:15px;background:#EEF2F0;color:#3A4741;font-size:11px;font-weight:600;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="flex:1;min-width:0;line-height:1.3"><span style="display:block;font-weight:500">%s</span><span style="display:block;font-size:12px;color:#55635C">%s</span></span><span style="font-weight:600">%s</span></div>\n' % (ini, name, stall, amt)

def act(color, text, when, last=False):
    line = '' if last else '<span style="flex:1;width:1px;background:#DFE6E2;margin-top:4px"></span>'
    return '<div style="display:flex;gap:10px"><span style="display:flex;flex-direction:column;align-items:center;flex:none;width:8px;padding-top:6px"><span style="width:8px;height:8px;border-radius:4px;background:%s;flex:none"></span>%s</span><span style="flex:1;min-width:0;padding-bottom:12px;line-height:1.4"><span style="display:block">%s</span><span style="display:block;font-size:12px;color:#55635C">%s</span></span></div>\n' % (color, line, text, when)

WEEK = ''.join('<span style="width:32px;text-align:center">%s</span>' % d for d in ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'])
def month(title, lst):
    return ('<div><div style="font-size:13px;font-weight:600;text-align:center;margin-bottom:8px">%s</div>'
     '<div style="display:flex;gap:2px;font-size:11px;color:#55635C;margin-bottom:4px">%s</div>'
     '<div style="display:grid;grid-template-columns:repeat(7,32px);gap:2px"><sc-for list="{{%s}}" as="c" hint-placeholder-count="30"><button onClick="{{c.pick}}" style="width:32px;height:30px;padding:0;border:0;border-radius:6px;font-size:13px;{{c.css}}">{{c.label}}</button></sc-for></div></div>\n') % (title, WEEK, lst)

DASH = '''<main style="padding:20px 24px 28px;display:flex;flex-direction:column;gap:16px">
<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px">
<div><h1 style="margin:0;font-size:20px;font-weight:600;line-height:1.3;color:#14201A">Tổng quan</h1><div style="font-size:13px;color:#55635C">Kỳ {{periodText}}, so với {{compareText}}</div></div>
<div style="display:flex;align-items:center;gap:8px;font-size:13px;color:#55635C"><span style="width:8px;height:8px;border-radius:4px;background:#19A06C"></span>Cập nhật lúc 13:39<button aria-label="Tải lại số liệu" style="width:32px;height:32px;border:1px solid #DFE6E2;border-radius:8px;background:#fff;color:#3A4741;display:flex;align-items:center;justify-content:center">@@i:refresh:14@@</button></div>
</div>
<div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px">
<div style="''' + SEG + '''"><sc-for list="{{presets}}" as="r" hint-placeholder-count="4"><button onClick="{{r.pick}}" style="''' + SEGB + ''';{{r.css}}">{{r.label}}</button></sc-for></div>
<div style="position:relative">
<button onClick="{{calToggle}}" aria-label="Chọn khoảng ngày" style="height:36px;padding:0 10px 0 12px;display:flex;align-items:center;gap:8px;border:1px solid #CBD6D0;border-radius:9px;background:#fff;color:#14201A;font-size:13px;font-weight:500">@@i:calendar:16@@{{periodText}}<span style="color:#55635C;font-weight:400">{{dayCount}}</span>@@i:down:14@@</button>
<sc-if value="{{open}}" hint-placeholder-val="{{false}}">
<div data-pop="1" style="position:absolute;top:42px;left:0;z-index:30;display:flex;background:#fff;border:1px solid #DFE6E2;border-radius:12px;box-shadow:0 16px 40px rgba(16,41,31,.18)">
<div style="flex:none;width:204px;padding:8px;border-right:1px solid #EDF1EF;display:flex;flex-direction:column;gap:2px">
<sc-for list="{{presetAll}}" as="q" hint-placeholder-count="6"><button onClick="{{q.pick}}" style="display:flex;align-items:center;justify-content:space-between;gap:8px;height:34px;padding:0 10px;border:0;border-radius:7px;font-size:13px;text-align:left;{{q.css}}"><span>{{q.label}}</span><span style="font-size:11px;font-weight:400;color:#55635C">{{q.range}}</span></button></sc-for>
</div>
<div style="padding:14px 16px 12px;display:flex;flex-direction:column;gap:12px">
<div style="display:flex;gap:20px">
''' + month('Tháng 11, 2026', 'calA') + month('Tháng 12, 2026', 'calB') + '''</div>
<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;border-top:1px solid #EDF1EF;padding-top:10px"><span style="font-size:12px;color:#55635C">{{calHint}}</span><button onClick="{{calDone}}" style="height:32px;padding:0 14px;border:0;border-radius:8px;background:#0D8558;color:#fff;font-size:13px;font-weight:600">Xong</button></div>
</div>
</div>
</sc-if>
</div>
<span style="width:1px;height:22px;background:#CBD6D0"></span>
<div style="''' + SEG + '''"><sc-for list="{{stalls}}" as="c" hint-placeholder-count="5"><button onClick="{{c.pick}}" style="''' + SEGB + ''';{{c.css}}">{{c.label}}</button></sc-for></div>
</div>
<div style="display:flex;flex-wrap:wrap;gap:1px;background:#E6ECE8;border:1px solid #DFE6E2;border-radius:12px;overflow:hidden">
''' + kcell('rev', 'Doanh thu các sạp', 'banknote', '#E6F4EC', '#0D8558') + kcell('hub', 'Lợi nhuận đầu mối', 'trending', '#EFEAFD', '#6D3FD6') + kcell('sp', 'Lợi nhuận các sạp', 'store', '#E7EFFE', '#2563EB') + kcell('cash', 'Tiền các sạp đã thu', 'coins', '#DDF4F1', '#0F766E') + kcell('debt', 'Khách nợ các sạp', 'users', '#FFEFE2', '#C2410C') + '''</div>
<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:stretch">
<section style="flex:2 1 620px;min-width:0;''' + PANEL + '''">
<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:14px 20px 0">
<h2 style="''' + H2 + '''">Diễn biến theo ngày</h2>
<div style="''' + SEG + '''"><sc-for list="{{metrics}}" as="m" hint-placeholder-count="4"><button onClick="{{m.pick}}" style="''' + SEGB + ''';{{m.css}}">{{m.label}}</button></sc-for></div>
</div>
<div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;padding:10px 20px 0">
<span style="font-size:22px;font-weight:600;letter-spacing:-.01em;line-height:1.2">{{chartTotal}}</span><span style="font-size:12px;font-weight:600;border-radius:6px;padding:1px 6px;{{chartChip}}">{{chartDelta}}</span>
<span style="margin-left:auto;display:flex;flex-wrap:wrap;gap:6px 16px;font-size:12px;color:#55635C"><span style="display:flex;align-items:center;gap:6px"><span style="width:16px;height:0;border-top:2px solid #0D8558"></span>Kỳ này, {{curRange}}</span><span style="display:flex;align-items:center;gap:6px"><span style="width:16px;height:0;border-top:2px dashed #8B9892"></span>Kỳ trước, {{prevRange}}</span></span>
</div>
<div style="display:flex;gap:10px;padding:18px 20px 16px">
<div style="display:flex;flex-direction:column;justify-content:space-between;height:252px;margin-top:-6px;font-size:12px;line-height:12px;color:#55635C;text-align:right"><sc-for list="{{yTicks}}" as="y" hint-placeholder-count="5"><span>{{y}}</span></sc-for></div>
<div style="flex:1;min-width:0">
<div style="position:relative;height:240px">
<div style="position:absolute;left:0;right:0;top:0;height:1px;background:#EDF1EF"></div><div style="position:absolute;left:0;right:0;top:25%;height:1px;background:#EDF1EF"></div><div style="position:absolute;left:0;right:0;top:50%;height:1px;background:#EDF1EF"></div><div style="position:absolute;left:0;right:0;top:75%;height:1px;background:#EDF1EF"></div><div style="position:absolute;left:0;right:0;bottom:0;height:1px;background:#CBD6D0"></div>
<svg class="rv-reveal" role="img" aria-label="Biểu đồ đường so sánh kỳ này với kỳ trước" viewBox="0 0 1000 240" preserveAspectRatio="none" style="position:absolute;inset:0;width:100%;height:100%;overflow:visible"><path d="{{curArea}}" fill="#0D8558" fill-opacity=".08"/><path d="{{prevD}}" fill="none" stroke="#8B9892" stroke-width="1.5" stroke-dasharray="5 5" vector-effect="non-scaling-stroke" stroke-linecap="round"/><path d="{{curD}}" fill="none" stroke="#0D8558" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round"/></svg>
<div style="position:absolute;top:0;bottom:0;width:1px;background:#8B9892;{{mk.x}}"></div>
<div style="position:absolute;width:10px;height:10px;margin:-7px 0 0 -7px;border-radius:7px;background:#0D8558;border:2px solid #fff;{{mk.dot}}"></div>
<div style="position:absolute;inset:0;display:flex"><sc-for list="{{days}}" as="d" hint-placeholder-count="7"><div onMouseEnter="{{d.hover}}" style="flex:1"></div></sc-for></div>
<div style="position:absolute;z-index:5;pointer-events:none;min-width:168px;padding:10px 12px;border-radius:10px;background:#fff;border:1px solid #DFE6E2;box-shadow:0 8px 24px rgba(16,41,31,.14);font-size:12px;white-space:nowrap;{{mk.tip}}">
<div style="color:#55635C;margin-bottom:6px">{{mk.date}}</div>
<div style="display:flex;align-items:center;gap:8px"><span style="width:12px;height:0;border-top:2px solid #0D8558"></span><span style="font-size:14px;font-weight:600;color:#14201A">{{mk.cur}}</span><span style="margin-left:auto;color:#55635C">kỳ này</span></div>
<div style="display:flex;align-items:center;gap:8px;margin-top:3px"><span style="width:12px;height:0;border-top:2px dashed #8B9892"></span><span style="font-weight:600;color:#14201A">{{mk.prev}}</span><span style="margin-left:auto;padding-left:10px;color:#55635C">ngày {{mk.prevDate}}</span></div>
</div>
</div>
<div style="display:flex;margin-top:8px;font-size:12px;color:#55635C"><sc-for list="{{days}}" as="d" hint-placeholder-count="7"><span style="flex:1 1 0;width:0;text-align:center;white-space:nowrap;display:flex;justify-content:center">{{d.label}}</span></sc-for></div>
<div style="margin-top:6px;font-size:12px;color:#6B7872">Đơn vị: {{unit}}. Rê chuột lên biểu đồ để xem từng ngày.</div>
</div>
</div>
</section>
<section style="flex:1 1 330px;min-width:0;''' + PANEL + ''';display:flex;flex-direction:column">
<div style="display:flex;align-items:center;justify-content:space-between;padding:14px 20px"><h2 style="''' + H2 + '''">Việc cần xử lý</h2><span style="font-size:12px;font-weight:600;border-radius:6px;padding:1px 8px;background:#FFEFE2;color:#9A3412">8 việc</span></div>
''' + todo('truck', '#E7EFFE', '#1D4ED8', 'Chờ sạp nhận hàng', '3 phiếu, gửi sớm nhất lúc 05:10', 3, 'PhieuNhap-DanhSach.dc.html') + todo('alert', '#FFEFE2', '#C2410C', 'Nhận thiếu, chờ xác nhận', 'PN-071226-04 của Sạp C3, thiếu 2 dòng', 1, 'PhieuNhap-ChiTiet.dc.html') + todo('clock', '#FDECEC', '#B42318', 'Quá 2 ngày chưa có giá báo', 'PN-051226-02 của Sạp B5', 1, 'PhieuNhap-DanhSach.dc.html') + todo('tag', '#E6F4EC', '#0B6B47', 'Có giá báo, chờ nhập giá vốn', '2 phiếu, 7 dòng hàng', 2, 'PhieuNhap-ChiTiet.dc.html') + todo('store', '#FFEFE2', '#C2410C', 'Sạp B5 chưa chốt ca 07/12', 'Có thể chốt thay trên CRM', 1, '#') + '''<a href="#" style="margin-top:auto;padding:12px 20px;border-top:1px solid #EDF1EF;font-size:13px;font-weight:500">Mở trung tâm thông báo</a>
</section>
</div>
<section style="''' + PANEL + ''';overflow:hidden">
<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:14px 20px"><div style="display:flex;align-items:baseline;gap:10px"><h2 style="''' + H2 + '''">Hiệu quả theo sạp</h2><span style="font-size:12px;color:#55635C">{{periodText}}</span></div><a href="#" style="font-size:13px;font-weight:500">Mở báo cáo doanh thu sạp</a></div>
<div style="overflow-x:auto">
<table>
<thead><tr><th>Sạp</th><th class="r">Doanh thu</th><th>Tỷ trọng</th><th class="r">Số đơn</th><th class="r">Lợi nhuận sạp</th><th class="r">Đã thu</th><th class="r">Khách nợ</th><th>Tồn kho</th><th class="r">Hao hụt</th><th>Ca 07/12</th></tr></thead>
<tbody>
''' + trow(0) + trow(1) + trow(2) + trow(3) + '''</tbody>
</table>
</div>
</section>
<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:stretch">
<section style="flex:1 1 250px;min-width:0;box-sizing:border-box;''' + PANEL + ''';padding:14px 16px 16px;display:flex;flex-direction:column;gap:14px">
<h2 style="''' + H2 + '''">Doanh thu theo sản phẩm</h2>
<div style="position:relative;width:132px;height:132px;align-self:center">
<svg role="img" aria-label="Tỷ trọng doanh thu theo sản phẩm" viewBox="0 0 140 140" style="width:132px;height:132px;transform:rotate(-90deg)"><circle cx="70" cy="70" r="54" fill="none" stroke="#0D8558" stroke-width="16" stroke-dasharray="79.4 259.9" stroke-dashoffset="0"/><circle cx="70" cy="70" r="54" fill="none" stroke="#2563EB" stroke-width="16" stroke-dasharray="62.5 276.8" stroke-dashoffset="-81.4"/><circle cx="70" cy="70" r="54" fill="none" stroke="#D97706" stroke-width="16" stroke-dasharray="55.7 283.6" stroke-dashoffset="-145.9"/><circle cx="70" cy="70" r="54" fill="none" stroke="#7C3AED" stroke-width="16" stroke-dasharray="45.5 293.8" stroke-dashoffset="-203.6"/><circle cx="70" cy="70" r="54" fill="none" stroke="#B8C4BE" stroke-width="16" stroke-dasharray="86.2 253.1" stroke-dashoffset="-251.1"/></svg>
<div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;line-height:1.3"><span style="font-size:11px;color:#55635C">Tổng</span><span style="font-size:13px;font-weight:600">{{prodTotal}}</span></div>
</div>
<div style="display:flex;flex-direction:column;gap:7px;font-size:13px">
''' + legend('#0D8558', 'Cà tím', '24%', 'p0') + legend('#2563EB', 'Su su', '19%', 'p1') + legend('#D97706', 'Bắp cải', '17%', 'p2') + legend('#7C3AED', 'Cà rốt', '14%', 'p3') + legend('#B8C4BE', 'Khác', '26%', 'p4') + '''</div>
</section>
<section style="flex:1 1 250px;min-width:0;box-sizing:border-box;''' + PANEL + ''';padding:14px 16px 16px;display:flex;flex-direction:column;gap:14px">
<div style="display:flex;align-items:center;justify-content:space-between"><h2 style="''' + H2 + '''">Phiếu nhập hàng</h2><span style="font-size:12px;color:#55635C">Hiện tại</span></div>
<div><span style="font-size:22px;font-weight:600;line-height:1.2">23 phiếu</span><div style="font-size:12px;color:#55635C">đang theo dõi, không tính 1 phiếu đã hủy</div></div>
<div style="display:flex;flex-direction:column;gap:11px;font-size:13px">
''' + stage('#8B9892', 'Lưu nháp', 2, '18%') + stage('#2563EB', 'Chờ sạp nhận', 3, '27%') + stage('#D9590C', 'Nhận thiếu hàng', 1, '9%') + stage('#0F9488', 'Đã nhận hàng', 6, '55%') + stage('#0D8558', 'Hoàn tất', 11, '100%') + '''</div>
<a href="PhieuNhap-DanhSach.dc.html" style="margin-top:auto;font-size:13px;font-weight:500">Mở danh sách phiếu</a>
</section>
<section style="flex:1 1 250px;min-width:0;box-sizing:border-box;''' + PANEL + ''';padding:14px 16px 12px;display:flex;flex-direction:column">
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px"><h2 style="''' + H2 + '''">Khách nợ nhiều nhất</h2><span style="font-size:12px;color:#55635C">Hiện tại</span></div>
''' + debtor('ÚM', 'Quán cơm Út Mười', 'Sạp A1', '18,4 triệu') + debtor('TT', 'Bếp ăn Thiện Tâm', 'Sạp C3', '15,3 triệu') + debtor('CL', 'Chị Lan', 'Sạp A2', '12,9 triệu') + debtor('AT', 'Anh Tâm', 'Sạp B5', '11,6 triệu') + '''<div style="margin-top:auto;display:flex;justify-content:space-between;gap:8px;padding-top:10px;border-top:1px solid #EDF1EF;font-size:13px"><span style="color:#55635C">Nợ nhà cung cấp, 6 khoản</span><a href="#" style="font-weight:600;white-space:nowrap">38,5 triệu</a></div>
</section>
<section style="flex:1 1 250px;min-width:0;box-sizing:border-box;''' + PANEL + ''';padding:14px 16px 4px;display:flex;flex-direction:column;font-size:13px">
<h2 style="''' + H2 + ''';margin-bottom:12px">Hoạt động gần đây</h2>
''' + act('#0D8558', 'Admin gửi PN-081226-03 cho Sạp A1', 'Hôm nay 13:05') + act('#2563EB', 'Admin nhập giá vốn 3 dòng, PN-071226-03', 'Hôm nay 09:15') + act('#0D8558', 'Sạp A2 chốt ca 07/12, hao hụt 6 kg', 'Hôm nay 06:40') + act('#D9590C', 'Sạp C3 nhận thiếu 2 dòng, PN-071226-04', 'Hôm qua 22:30', True) + '''</section>
</div>
</main>'''

def build(theme, title, active, crumbs, main, h, logic, padx, pady, home='Main.dc.html'):
    t = THEME[theme]
    o = SHELL.replace('@@NAV@@', nav(t, active, home))
    for k, v in t.items():
        o = o.replace('@@%s@@' % k, v)
    o = o.replace('@@TITLE@@', title).replace('@@CRUMBS@@', crumbs).replace('@@MAIN@@', main.strip()).replace('@@H@@', str(h)).replace('@@LOGIC@@', logic.strip()).replace('@@PADX@@', padx).replace('@@PADY@@', pady)
    o = icons(o)
    assert '@@' not in o, re.findall(r'@@[^@]*@@', o)[:5]
    return o


# ---------------- T04 Tao phieu nhap hang
INP = 'height:34px;box-sizing:border-box;width:100%;min-width:0;border:1px solid #CBD6D0;border-radius:8px;padding:0 10px;background:#fff'
SELB = 'height:34px;width:100%;min-width:0;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;gap:6px;border:1px solid #CBD6D0;border-radius:8px;padding:0 8px 0 10px;background:#fff;color:#14201A;text-align:left'
GRID = 'display:grid;grid-template-columns:28px minmax(130px,1.3fr) minmax(140px,1.5fr) minmax(124px,1.2fr) 72px 76px 104px 104px 104px minmax(90px,1fr) 32px;gap:8px;align-items:center;padding:8px 20px'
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
     + num('Hệ số dòng %d' % i, hs) + num('Số lượng nhập dòng %d' % i, sl) + num('Giá bán mặc định dòng %d' % i, gmd) + num('Giá báo dòng %d' % i, '', 'Sạp nhập') + num('Giá vốn dòng %d' % i, gv, 'Nhập sau')
     + '<input type="text" aria-label="Ghi chú dòng %d"%s style="%s">' % (i, (' value="%s"' % note) if note else '', INP)
     + '<button aria-label="Xóa dòng %d" style="width:32px;height:32px;border:0;border-radius:8px;background:transparent;color:#6B7872;display:flex;align-items:center;justify-content:center">%s</button>' % (i, ic('trash', 16))
     + '</div>\n')
ICON['trash'] = '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>'
ICON['info'] = '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>'
def opt(name, sub, on=False):
    return '<div style="display:flex;justify-content:space-between;gap:10px;padding:7px 10px;border-radius:7px;%s"><span>%s</span><span style="font-size:12px;color:#55635C">%s</span></div>' % ('background:#E6F4EC' if on else '', name, sub)
def scell(label, value, sub):
    return '<div style="flex:1 1 200px;min-width:0;box-sizing:border-box;background:#fff;padding:14px 20px"><div style="font-size:13px;color:#55635C">%s</div><div style="font-size:18px;font-weight:600;line-height:1.4">%s</div><div style="font-size:12px;color:#55635C">%s</div></div>\n' % (label, value, sub)
HEAD = ''.join('<span style="%s">%s</span>' % (('text-align:right' if r else ''), t) for t, r in [('', 0), ('Sản phẩm', 0), ('Nhà cung cấp', 0), ('Quy cách', 0), ('Hệ số, kg', 1), ('SL nhập', 1), ('Giá mặc định, đ', 1), ('Giá báo, đ', 1), ('Giá vốn, đ', 1), ('Ghi chú', 0), ('', 0)])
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
<div data-pop="1" style="position:absolute;top:40px;left:0;width:300px;z-index:20;background:#fff;border:1px solid #DFE6E2;border-radius:12px;box-shadow:0 16px 40px rgba(16,41,31,.18);padding:8px;display:flex;flex-direction:column;gap:2px">
<input type="text" aria-label="Tìm sản phẩm" value="ca" style="''' + INP + ''';margin-bottom:4px">
''' + opt('Cà tím', 'Thùng 20 kg, Ký', True) + opt('Cà rốt', 'Bịch 10 kg') + opt('Cà chua', 'Thùng 25 kg') + '''<div style="padding:6px 10px 2px;font-size:12px;color:#55635C">Gõ không dấu vẫn tìm được</div>
</div>
</sc-if>
</div>
''' + sel('Nhà cung cấp dòng 5', 'Chọn nhà cung cấp', True) + sel('Quy cách dòng 5', 'Chọn quy cách', True) + num('Hệ số dòng 5', '') + num('Số lượng nhập dòng 5', '') + num('Giá bán mặc định dòng 5', '') + num('Giá báo dòng 5', '', 'Sạp nhập') + num('Giá vốn dòng 5', '', 'Nhập sau') + '''<input type="text" aria-label="Ghi chú dòng 5" style="''' + INP + '''">
<span></span>
</div>
<div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:12px 20px;border-top:1px solid #EDF1EF">
<button style="''' + BTN2 + ''';height:34px;display:flex;align-items:center;gap:6px;padding:0 12px 0 8px">@@i:plus:16@@Thêm dòng</button>
<span style="display:flex;align-items:center;gap:6px;font-size:12px;color:#55635C">@@i:info:14@@Mỗi cặp sản phẩm và nhà cung cấp chỉ nhập một dòng. Giá báo thường do sạp nhập sau khi bán, Admin nhập thay được ngay tại đây; giá vốn có thể bổ sung sau.</span>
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
json.dump(c, io.open('project/canvas.json', 'w', encoding='utf-8'), ensure_ascii=False)
print(json.dumps(c['boards'], ensure_ascii=False))
