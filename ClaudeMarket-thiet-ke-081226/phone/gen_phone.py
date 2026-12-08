# -*- coding: utf-8 -*-
# App sap tren dien thoai, man doc 390 x 844. Dung chung ham ve voi ban tablet.
import io, re, json, os
_t = io.open('/home/claude/tablet/gen_tablet.py', encoding='utf-8').read()
exec(_t[:_t.index('# ============ A. Dang nhap')])
W, H = 390, 844
OUT.clear(); del ORDER[:]
ICON['menu'] = '<path d="M4 6h16M4 12h16M4 18h16"/>'
CSS += '''
.ps{scrollbar-width:none}.ps::-webkit-scrollbar{display:none}
main.ps>*{flex-shrink:0}
[data-kind=sheet]{animation:ps-up .3s cubic-bezier(.2,.8,.2,1) backwards}
@keyframes ps-up{from{transform:translateY(48px);opacity:0}}
'''
def fld(label, ctrl, hint=''):
    return '<div style="display:flex;flex-direction:column;gap:6px;min-width:0"><span style="font-size:13.5px;font-weight:500;color:#3A4741">%s</span>%s%s</div>' % (label, ctrl, ('<span style="font-size:12.5px;color:#55635C">%s</span>' % hint) if hint else '')
def kvw(rows, big=None):
    return '<div style="background:#fff;border-radius:12px">' + kv(rows, big) + '</div>'
CH = '<span style="color:#6B7872;display:flex;flex:none">' + ic('right', 18) + '</span>'
def av(ini, s=38, tone='gray'):
    bg, fg = TONE[tone]
    return '<span style="width:%dpx;height:%dpx;border-radius:%dpx;background:%s;color:%s;font-size:12px;font-weight:600;display:flex;align-items:center;justify-content:center;flex:none">%s</span>' % (s, s, s // 2, bg, fg, ini)
def tile(icon, tone='green', s=44):
    bg, fg = TONE[tone]
    return '<span style="width:%dpx;height:%dpx;border-radius:12px;background:%s;color:%s;display:flex;align-items:center;justify-content:center;flex:none">%s</span>' % (s, s, bg, fg, ic(icon, 22))
def mini(label, ctrl, flex='1'):
    return '<label style="display:flex;flex-direction:column;gap:4px;flex:%s;min-width:0"><span style="font-size:12px;color:#55635C;white-space:nowrap">%s</span>%s</label>' % (flex, label, ctrl)
def srch(label, ph, q=''):
    return '<label style="display:flex;align-items:center;gap:10px;height:48px;box-sizing:border-box;padding:0 14px;border:1px solid #CBD6D0;border-radius:12px;background:#fff;color:#55635C">' + ic('search', 20) + '<input type="text" aria-label="%s" placeholder="%s"%s style="flex:1;min-width:0;border:0;outline:none;background:transparent;font-size:16px"></label>' % (label, ph, (' value="%s"' % q) if q else '')
def pk(cells, cols=2, big=19):
    return '<div style="display:grid;grid-template-columns:repeat(%d,1fr);gap:1px;background:#E6ECE8;border:1px solid #DFE6E2;border-radius:14px;overflow:hidden">%s</div>' % (cols, ''.join(
        '<div style="min-width:0;background:#fff;padding:11px 14px"><div style="font-size:12.5px;color:#55635C">%s</div><div style="font-size:%dpx;font-weight:600;line-height:1.35;white-space:nowrap">%s</div>%s</div>' % (a, big, b, ('<div style="font-size:12px;color:#55635C">%s</div>' % c) if c else '') for a, b, c in cells))
def pair(a, b):
    return '<div style="display:flex;gap:10px">' + a + b + '</div>'
def lr(a, b, bold=True):
    return '<div style="display:flex;justify-content:space-between;gap:12px"><span style="color:#55635C">%s</span><span style="%s;text-align:right">%s</span></div>' % (a, 'font-weight:600' if bold else '', b)
def ib(icon, label, href, badge=''):
    b = ('<span style="position:absolute;top:-5px;right:-5px;min-width:18px;height:18px;border-radius:9px;background:#C2410C;color:#fff;font-size:11px;font-weight:700;line-height:18px;text-align:center">%s</span>' % badge) if badge else ''
    return '<a href="%s" aria-label="%s" style="position:relative;flex:none;width:42px;height:42px;border:1px solid #DFE6E2;border-radius:12px;color:#14201A;display:flex;align-items:center;justify-content:center">%s%s</a>' % (L(href), label, ic(icon, 20), b)
BELL = ib('bell', 'Thông báo, 2 chưa đọc', 'M-ThongBao', '2')
def sbar(dark=False):
    return ('<div aria-hidden="true" style="flex:none;height:44px;box-sizing:border-box;display:flex;align-items:flex-end;justify-content:space-between;padding:0 28px 9px;font-size:15px;font-weight:600;color:%s"><span>13:42</span><span style="display:flex;align-items:center;gap:7px">'
            '<svg width="18" height="12" viewBox="0 0 18 12" fill="currentColor"><rect x="0" y="8" width="3" height="4" rx="1"/><rect x="5" y="5" width="3" height="7" rx="1"/><rect x="10" y="2.5" width="3" height="9.5" rx="1"/><rect x="15" y="0" width="3" height="12" rx="1"/></svg>'
            '<svg width="26" height="12" viewBox="0 0 26 12" fill="currentColor"><rect x=".5" y=".5" width="22" height="11" rx="3.5" fill="none" stroke="currentColor" opacity=".45"/><rect x="2" y="2" width="15" height="8" rx="2"/><rect x="24" y="4" width="2" height="4" rx="1" opacity=".45"/></svg></span></div>') % ('#fff' if dark else '#14201A')
def home(bg='#fff'):
    return '<div aria-hidden="true" style="flex:none;height:22px;display:flex;align-items:center;justify-content:center;background:%s"><span style="width:134px;height:5px;border-radius:3px;background:#14201A"></span></div>' % bg
TABS = [('ban', 'Bán hàng', 'receipt', 'M-BanHang'), ('nhan', 'Nhận hàng', 'truck', 'M-NhanHang'), ('ton', 'Tồn kho', 'package', 'M-TonKho'), ('no', 'Khách nợ', 'users', 'M-KhachNo'), ('them', 'Thêm', 'menu', 'M-Them')]
def tabbar(active):
    dot = '<span style="position:absolute;top:2px;left:50%%;margin-left:8px;min-width:17px;height:17px;border-radius:9px;background:#C2410C;color:#fff;font-size:10.5px;font-weight:700;line-height:17px;text-align:center">%s</span>'
    out = ''
    for k, l, i, h in TABS:
        on = k == active
        badge = (dot % ('1' if k == 'nhan' else '2')) if k in ('nhan', 'them') else ''
        out += '<a href="%s"%s style="position:relative;flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;height:58px;font-size:11.5px;font-weight:%s;color:%s"><span style="width:52px;height:28px;border-radius:14px;display:flex;align-items:center;justify-content:center;%s">%s</span><span>%s</span>%s</a>' % (
            L(h), ' aria-current="page"' if on else '', '600' if on else '500', '#0B6B47' if on else '#3A4741', 'background:#E6F4EC' if on else '', ic(i, 22), l, badge)
    return '<nav aria-label="Điều hướng chính" style="flex:none;display:flex;background:#fff;border-top:1px solid #DFE6E2;padding:4px 4px 0">%s</nav>' % out
def ps(tab, title, sub, body, back=None, right='', foot='', overlay='', pad='14px 16px 20px', offline=False, tabs=True, gap=12):
    bk = ('<a href="%s" aria-label="Quay lại" style="flex:none;width:44px;height:44px;margin-left:-10px;border-radius:12px;color:#14201A;display:flex;align-items:center;justify-content:center">%s</a>' % (L(back), ic('back', 22))) if back else ''
    head = ('<header style="flex:none;box-sizing:border-box;min-height:58px;display:flex;align-items:center;gap:8px;padding:4px 14px 8px 16px;background:#fff;border-bottom:1px solid #DFE6E2">%s<div style="flex:1;min-width:0"><h1 style="margin:0;font-size:19px;font-weight:600;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">%s</h1>%s</div>%s</header>') % (
        bk, title, ('<div style="font-size:12.5px;color:#55635C;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">%s</div>' % sub) if sub else '', right)
    off = ('<div style="flex:none;display:flex;align-items:center;gap:10px;padding:10px 16px;background:#8F1D14;color:#fff;font-size:13.5px;line-height:1.35">%s<span style="flex:1">Mất kết nối mạng. Chưa lưu được đơn cho tới khi có mạng lại.</span><button style="flex:none;height:36px;padding:0 12px;border:1px solid rgba(255,255,255,.6);border-radius:9px;background:transparent;color:#fff;font-size:13.5px;font-weight:600">Thử lại</button></div>' % ic('wifi', 18)) if offline else ''
    ft = ('<div style="flex:none;background:#fff;border-top:1px solid #DFE6E2;padding:12px 16px %s;display:flex;flex-direction:column;gap:10px">%s</div>' % ('12px' if tabs else '6px', foot)) if foot else ''
    return ('<div class="enter" style="position:relative;width:%dpx;height:%dpx;overflow:hidden;display:flex;flex-direction:column;background:#F3F6F4;color:#14201A"><div style="flex:none;background:#fff">%s</div>%s%s<main class="ps" style="flex:1;min-height:0;box-sizing:border-box;padding:%s;display:flex;flex-direction:column;gap:%dpx;overflow-y:auto">%s</main>%s%s%s%s</div>') % (
        W, H, sbar(), head, off, pad, gap, body, ft, tabbar(tab) if tabs else '', home(), overlay)
def bsheet(title, sub, body, foot, back):
    return ('<div data-kind="backdrop" style="position:absolute;inset:0;z-index:60;background:rgba(16,41,31,.5);display:flex;align-items:flex-end;overflow:hidden"><div role="dialog" data-kind="sheet" aria-label="%s" style="width:100%%;max-height:%dpx;box-sizing:border-box;background:#fff;border-radius:22px 22px 0 0;display:flex;flex-direction:column">'
            '<span aria-hidden="true" style="flex:none;align-self:center;width:40px;height:5px;border-radius:3px;background:#CBD6D0;margin-top:8px"></span>'
            '<div style="flex:none;display:flex;align-items:flex-start;justify-content:space-between;gap:10px;padding:8px 8px 0 16px"><div style="min-width:0;padding-top:4px"><h2 style="margin:0;font-size:18.5px;font-weight:600">%s</h2><div style="font-size:13px;color:#55635C;margin-top:2px">%s</div></div>%s</div>'
            '<div class="ps" style="min-height:0;padding:12px 16px 16px;display:flex;flex-direction:column;gap:12px;overflow-y:auto">%s</div>%s</div></div>') % (
        title, H - 60, title, sub, XB(back), body, ('<div style="flex:none;display:flex;gap:10px;padding:12px 16px 30px;border-top:1px solid #EDF1EF">%s</div>' % foot) if foot else '<div style="flex:none;height:22px"></div>')
def pcfm(icon, tone, title, body, rows, okt, okhref, backhref, extra='', kind='pri', cancel='Hủy'):
    bg, fg = TONE[tone]
    return ('<div data-kind="backdrop" style="position:absolute;inset:0;z-index:60;background:rgba(16,41,31,.5);display:flex;justify-content:center;align-items:center"><div role="alertdialog" data-kind="modal" aria-label="%s" style="width:346px;box-sizing:border-box;background:#fff;border-radius:20px;box-shadow:0 24px 64px rgba(16,41,31,.32);padding:20px 18px 18px;display:flex;flex-direction:column;gap:14px">'
            '<span style="width:48px;height:48px;border-radius:24px;background:%s;color:%s;display:flex;align-items:center;justify-content:center">%s</span><div><h2 style="margin:0;font-size:18.5px;font-weight:600;line-height:1.3">%s</h2><div style="color:#3A4741;line-height:1.5;margin-top:6px">%s</div></div>%s%s'
            '<div style="display:flex;gap:10px">%s%s</div></div></div>') % (title, bg, fg, ic(icon, 22), title, body, kv(rows) if rows else '', extra, btn(cancel, 'sec', href=L(backhref), grow=True), btn(okt, kind, href=L(okhref), grow=True))
def quick(t, on=False):
    return '<button style="height:44px;padding:0 13px;border-radius:10px;font-size:14.5px;font-weight:500;white-space:nowrap;%s">%s</button>' % ('border:1px solid #0D8558;background:#F1F8F4;color:#0B6B47' if on else 'border:1px solid #CBD6D0;background:#fff;color:#14201A', t)
BIG = lambda s: s.replace('font-size:16px', 'font-size:24px;font-weight:600;border-color:#0D8558;box-shadow:0 0 0 3px #D5EFE2')
def box(rows, bg='#F1F8F4'):
    return '<div style="border-radius:12px;background:%s;padding:12px 14px;display:flex;flex-direction:column;gap:6px">%s</div>' % (bg, ''.join(rows))

# ============ A. Dang nhap
def login(err=False, overlay=''):
    pw = tin('Mật khẩu', '' if err else 'matkhau2026', 'Nhập mật khẩu' if err else '', h=52, typ='password')
    if err: pw = pw.replace('border:1px solid #CBD6D0', 'border:1px solid #0D8558;box-shadow:0 0 0 3px #D5EFE2')
    orl = '<span style="flex:1;height:1px;background:#DFE6E2"></span>'
    return ('<div class="enter" style="position:relative;width:%dpx;height:%dpx;overflow:hidden;display:flex;flex-direction:column;background:#fff;color:#14201A">'
     '<div style="flex:none;position:relative;overflow:hidden;background:#0B3B29;color:#fff;padding-bottom:46px"><img data-auth="1" src="/_blob/48d301b39779a9bc7446b333d7686693" alt="Lối đi giữa các sạp rau củ trong chợ" style="position:absolute;inset:0;width:100%%;height:100%%;object-fit:cover;object-position:50%% 58%%"><span aria-hidden="true" style="position:absolute;inset:0;background:linear-gradient(180deg,rgba(6,26,18,.66) 0%%,rgba(6,26,18,.42) 45%%,rgba(6,26,18,.74) 100%%)"></span><div style="position:relative">%s</div>'
     '<div data-in="1" style="position:relative;padding:18px 24px 0;display:flex;flex-direction:column;gap:22px"><div style="display:flex;align-items:center;gap:12px"><span style="width:46px;height:46px;border-radius:13px;background:#fff;color:#0B6B47;display:flex;align-items:center;justify-content:center">@@i:leaf:24@@</span><span style="line-height:1.25"><span style="display:block;font-size:17px;font-weight:600">Đầu mối rau củ</span><span style="display:block;font-size:13px;color:#D7EFE3">Ứng dụng của sạp</span></span></div>'
     '<div style="font-size:19px;font-weight:600;line-height:1.35">Bán hàng, nhận hàng và chốt ca ngay tại sạp</div></div></div>'
     '<main data-in="2" style="flex:1;margin-top:-22px;position:relative;background:#fff;border-radius:24px 24px 0 0;padding:22px 24px 0;display:flex;flex-direction:column;gap:13px">'
     '<h1 style="margin:0;font-size:25px;font-weight:600;letter-spacing:-.02em">Đăng nhập</h1>' % (W, H, sbar(True))
     + (note('Không xác nhận được vân tay hoặc khuôn mặt. Nhập mật khẩu để đăng nhập.', 'red') if err else '')
     + fld('Số điện thoại', tin('Số điện thoại', '0935 555 447', h=52)) + fld('Mật khẩu', pw)
     + '<label style="display:flex;align-items:center;gap:10px;font-size:15px">' + chk('Ghi nhớ', True, 24) + 'Ghi nhớ đăng nhập trên máy này</label>'
     + btn('Đăng nhập', 'pri', href=L('M-BanHang'), h=54)
     + '<div style="display:flex;align-items:center;gap:12px;font-size:13px;color:#6B7872">' + orl + 'hoặc' + orl + '</div>'
     + btn('Thử lại vân tay hoặc khuôn mặt' if err else 'Dùng vân tay hoặc khuôn mặt', 'sec', 'finger', L('DN-SinhTracHoc'), 54)
     + '<div style="font-size:13px;color:#55635C;line-height:1.5">Quên mật khẩu thì báo chủ đầu mối để đặt lại.</div></main>' + home() + overlay + '</div>')
BIO = ('<div data-kind="backdrop" style="position:absolute;inset:0;z-index:60;background:rgba(16,41,31,.5);display:flex;justify-content:center;align-items:center"><div role="dialog" data-kind="modal" aria-label="Xác nhận để đăng nhập" style="width:334px;box-sizing:border-box;background:#fff;border-radius:22px;box-shadow:0 24px 64px rgba(16,41,31,.32);padding:32px 20px 20px;display:flex;flex-direction:column;align-items:center;gap:16px">'
 '<a href="M-BanHang.dc.html" class="bio" aria-label="Đã khớp, vào Bán hàng" style="position:relative;width:92px;height:92px;border-radius:46px;background:#E6F4EC;color:#0B6B47;display:flex;align-items:center;justify-content:center">@@i:finger:44@@</a>'
 '<div style="text-align:center"><h2 style="margin:6px 0 0;font-size:20px;font-weight:600">Xác nhận để đăng nhập</h2><div style="color:#3A4741;margin-top:4px">Chạm vào cảm biến vân tay hoặc nhìn vào máy.</div></div>'
 '<div style="align-self:stretch">' + kv([('Tài khoản', 'Trần Thị Mai'), ('Số điện thoại', '0935 555 447'), ('Sạp', 'Sạp A1')]) + '</div>'
 '<div style="align-self:stretch;display:flex">' + btn('Dùng mật khẩu', 'sec', href=L('Main'), grow=True) + '</div></div></div>')
G = 'Đăng nhập'
mk('Main', 'A01 Đăng nhập', login(), G)
mk('DN-SinhTracHoc', 'A01 Đăng nhập, xác nhận vân tay hoặc khuôn mặt', login(overlay=BIO), G, 'Main')
mk('DN-SinhTracHoc-Loi', 'A01 Đăng nhập, sinh trắc học không khớp', login(err=True), G, 'Main')

# ============ B. Ban hang
PROD = [('Cà tím', '13 thùng', '2 lô', '340.000đ', 'thùng', 1), ('Su su', '12 bịch', '1 lô', '95.000đ', 'bịch', 1), ('Bắp cải', '310 kg', '2 lô', '12.000đ', 'kg', 1), ('Cà rốt', '14 bịch', '1 lô', '160.000đ', 'bịch', 0),
        ('Xà lách', '20 thùng', '1 lô', '280.000đ', 'thùng', 0), ('Hành lá', '300 bó', '1 lô', '6.000đ', 'bó', 0), ('Cà chua', '9 thùng', '2 lô', '410.000đ', 'thùng', 0), ('Khổ qua', '6 bịch', '1 lô', '150.000đ', 'bịch', 0), ('Bí đỏ', '85 kg', '1 lô', '14.000đ', 'kg', 0)]
def pcard(name, ton, lo, gia, dv, incart):
    return ('<a href="%s" style="position:relative;display:flex;flex-direction:column;gap:4px;padding:12px 14px;%s;color:#14201A;min-height:98px;box-sizing:border-box">%s<span style="font-size:16px;font-weight:600">%s</span><span style="font-size:12.5px;color:#55635C">Còn %s, %s</span>'
            '<span style="margin-top:auto;display:flex;align-items:baseline;gap:4px"><span style="font-size:16px;font-weight:600;color:#0B6B47">%s</span><span style="font-size:12px;color:#55635C">một %s</span></span></a>') % (L('M-ChonLo'), CARD + (';border-color:#0D8558;box-shadow:0 0 0 2px #D5EFE2' if incart else ''), '<span style="position:absolute;top:10px;right:10px;font-size:11.5px;font-weight:600;border-radius:7px;padding:2px 7px;background:#E6F4EC;color:#0B6B47">Trong đơn</span>' if incart else '', name, ton, lo, gia, dv)
CART = [('Cà tím', 'Lô nhận 05/12', '2 thùng', '340.000đ', 680000), ('Su su', 'Lô nhận 07/12', '5 bịch', '95.000đ', 475000), ('Bắp cải', 'Lô nhận 06/12', '30 kg', '12.000đ', 360000)]
TOTAL = sum(c[4] for c in CART)
def pos_body(empty=False):
    return (srch('Tìm sản phẩm', 'Tìm sản phẩm, gõ không dấu')
            + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">%s</div>' % ''.join(pcard(*(p[:5] + (0 if empty else p[5],))) for p in PROD)
            + '<div style="font-size:12.5px;color:#55635C">Chỉ hiện sản phẩm còn hàng. Bấm một sản phẩm để chọn lô và số lượng.</div>')
def cartbar(empty=False):
    if empty: return '<div style="height:56px;border-radius:14px;background:#E6ECE8;color:#55635C;display:flex;align-items:center;justify-content:center;font-size:14.5px">Đơn đang trống, bấm sản phẩm để thêm</div>'
    return ('<a href="%s" style="display:flex;align-items:center;gap:12px;height:56px;box-sizing:border-box;padding:0 14px 0 16px;border-radius:14px;background:#0D8558;color:#fff"><span style="min-width:26px;height:26px;border-radius:13px;background:#fff;color:#0B6B47;font-size:13px;font-weight:700;display:flex;align-items:center;justify-content:center">3</span>'
            '<span style="flex:1;min-width:0;line-height:1.25"><span style="display:block;font-weight:600">Xem đơn</span><span style="display:block;font-size:12.5px;color:#D7EFE3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">Quán cơm Út Mười</span></span><span style="font-size:17px;font-weight:600">%s</span>%s</a>') % (L('M-Don'), vnd(TOTAL), ic('right', 18))
POSR = ib('history', 'Đơn trong ca', 'M-DonTrongCa') + BELL
def sell(empty=False, overlay='', offline=False, sub='Sạp A1, đơn thứ 15 của ca'):
    return ps('ban', 'Bán hàng', sub, pos_body(empty), right=POSR, foot=cartbar(empty), overlay=overlay, offline=offline)
G = 'Bán hàng'
mk('M-BanHang', 'A02 Bán hàng', sell(), G)
mk('M-BanHang-Trong', 'A02 Bán hàng, đơn trống', sell(True), G)
mk('DN-BatSinhTracHoc', 'A01 Đăng nhập, mời bật vân tay hoặc khuôn mặt', sell(True, sub='Sạp A1, đơn thứ 1 của ca',
   overlay=pcfm('finger', 'green', 'Lần sau đăng nhập bằng vân tay hoặc khuôn mặt?', 'Bật rồi thì trên máy này không cần gõ mật khẩu nữa. Vân tay và khuôn mặt do máy giữ, ứng dụng không lưu.', [('Tài khoản', 'Trần Thị Mai'), ('Máy', 'Điện thoại này'), ('Muốn tắt', 'Vào mục Tài khoản')], 'Bật', 'M-BanHang-Trong', 'M-BanHang-Trong', cancel='Để sau')), 'Đăng nhập', 'Main', after='DN-SinhTracHoc-Loi')
def lotrow(on, title, sub, con, kg, tag=''):
    return ('<label style="display:flex;align-items:center;gap:12px;padding:12px;border-radius:12px;border:1px solid %s;%s">%s<span style="flex:1;min-width:0;line-height:1.3"><span style="display:block;font-weight:600">%s</span><span style="display:block;font-size:12.5px;color:#55635C">%s</span>%s</span>'
            '<span style="text-align:right;line-height:1.3;white-space:nowrap"><span style="display:block;font-weight:600">%s</span><span style="display:block;font-size:12.5px;color:#55635C">%s</span></span></label>') % ('#0D8558' if on else '#DFE6E2', 'background:#F1F8F4' if on else '', rad('lo', on), title, sub, ('<span style="display:block;margin-top:5px">%s</span>' % tag) if tag else '', con, kg)
CHONLO = bsheet('Cà tím', 'Chọn lô, quy cách và số lượng',
 '<div style="display:flex;flex-direction:column;gap:8px">' + lotrow(True, 'Lô nhận 05/12', 'PN-051226-01, đã tồn 3 ngày', 'Còn 4 thùng', '80 kg', bdg('Cũ nhất, nên bán trước', 'amber')) + lotrow(False, 'Lô nhận 07/12', 'PN-071226-03', 'Còn 9 thùng', '180 kg') + '</div>'
 + fld('Quy cách bán', seg(['Thùng 20 kg', 'Bịch 10 kg', 'Ký']).replace('padding:0 14px', 'padding:0 6px'))
 + fld('Số lượng', stepper('2', 'thùng, tối đa 4').replace('width:110px', 'width:92px'))
 + fld('Giá bán một thùng', tin('Giá bán', '340.000', right=True, h=52), 'Nạp sẵn giá mặc định của lô, sửa được')
 + '<div style="display:flex;justify-content:space-between;align-items:baseline;padding:12px 14px;border-radius:12px;background:#F7F9F8"><span style="color:#55635C">2 thùng × 340.000đ</span><span style="font-size:21px;font-weight:600">680.000đ</span></div>',
 btn('Hủy', 'sec', href=L('M-BanHang'), grow=True) + btn('Thêm vào đơn', 'pri', href=L('M-BanHang'), grow=True), 'M-BanHang')
mk('M-ChonLo', 'A03 Chọn lô và số lượng', sell(overlay=CHONLO), G, 'M-BanHang')
def cline(n, lo, sl, gia, tt):
    return '<div style="display:flex;align-items:center;gap:8px;padding:12px 4px 12px 14px;border-top:1px solid #EDF1EF"><span style="flex:1;min-width:0;line-height:1.3"><span style="display:block;font-weight:600">%s</span><span style="display:block;font-size:12.5px;color:#55635C">%s, %s × %s</span></span><span style="font-weight:600;white-space:nowrap">%s</span><button aria-label="Xóa dòng %s" style="width:42px;height:42px;border:0;border-radius:10px;background:transparent;color:#6B7872;display:flex;align-items:center;justify-content:center;flex:none">%s</button></div>' % (n, lo, sl, gia, vnd(tt), n, ic('trash', 18))
KHSEL = '<a href="%s" style="display:flex;align-items:center;gap:12px;padding:12px 14px;%s;color:#14201A">%s<span style="flex:1;min-width:0">%s</span>%s</a>' % (L('M-ChonKhach'), CARD, av('ÚM'), two('Quán cơm Út Mười', 'Khách sỉ, đang nợ 18.400.000đ'), CH)
DON_B = (KHSEL + card(chead('Đơn đang tạo', '<span style="font-size:13px;color:#55635C">3 dòng</span>').replace('padding:14px 20px', 'padding:12px 14px') + ''.join(cline(*c) for c in CART), 'overflow:hidden')
         + btn('Thêm sản phẩm', 'soft', 'plus', L('M-BanHang')))
DON_F = '<div style="display:flex;justify-content:space-between;align-items:baseline"><span style="color:#55635C">Tổng tiền</span><span style="font-size:23px;font-weight:600">%s</span></div>' % vnd(TOTAL) + btn('Thanh toán', 'pri', href=L('M-ThanhToan'), h=54)
def don(overlay=''):
    return ps('ban', 'Đơn đang tạo', 'Sạp A1, đơn thứ 15 của ca', DON_B, back='M-BanHang', foot=DON_F, overlay=overlay, tabs=False)
mk('M-Don', 'A02 Đơn đang tạo', don(), G, 'M-BanHang')
def krow(ini, name, sub, no, on=False):
    return '<a href="%s" style="display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:12px;color:#14201A;border:1px solid %s;%s">%s<span style="flex:1;min-width:0">%s</span><span style="font-weight:600;white-space:nowrap;font-size:14px">%s</span></a>' % (L('M-Don'), '#0D8558' if on else '#DFE6E2', 'background:#F1F8F4' if on else '', av(ini), two(name, sub), no)
CHONKHACH = bsheet('Chọn khách', 'Khách lẻ phải trả đủ. Khách sỉ được ghi nợ.',
 srch('Tìm khách sỉ', 'Tìm tên hoặc số điện thoại')
 + '<div style="display:flex;flex-direction:column;gap:8px">' + krow('KL', 'Khách lẻ', 'Không ghi tên, trả đủ khi mua', mu('Không nợ')) + krow('ÚM', 'Quán cơm Út Mười', '0908 555 214', '18.400.000đ', True) + krow('PH', 'Quán phở Hồng', '0902 555 761', '9.750.000đ') + krow('BT', 'Bếp cơm Bảy Thu', '0914 555 038', '6.200.000đ') + krow('CH', 'Chị Hạnh', '0939 555 472', mu('Không nợ')) + '</div>'
 + btn('Thêm khách sỉ', 'sec', 'plus', L('M-ThemKhach')), '', 'M-Don')
mk('M-ChonKhach', 'A04 Chọn khách', don(CHONKHACH), G, 'M-Don')
PAY = ps('ban', 'Thanh toán', 'Quán cơm Út Mười, 3 dòng, chỉ nhận tiền mặt',
 kvw([('Tổng tiền đơn', vnd(TOTAL)), ('Nợ cũ của khách', '18.400.000đ')], 0)
 + fld('Tiền khách đưa', BIG(tin('Tiền khách đưa', '1.000.000', right=True, h=58)))
 + '<div style="display:flex;flex-wrap:wrap;gap:8px">' + quick('Đủ ' + vnd(TOTAL)) + quick('1.000.000đ', True) + quick('500.000đ') + quick('Ghi nợ cả đơn') + '</div>'
 + box(['<div style="display:flex;justify-content:space-between;align-items:center"><span style="font-weight:600">Kết quả</span>' + bdg('Trả một phần', 'amber') + '</div>', lr('Ghi nợ từ đơn này', '515.000đ'), lr('Nợ của khách sau đơn', '18.915.000đ')], '#FFF8E6')
 + '<div style="font-size:13px;color:#55635C;line-height:1.5">Tiền khách đưa trả cho đơn này trước. Phần dư mới trừ vào nợ cũ, còn dư nữa thì trả lại khách.</div>',
 back='M-Don', foot=btn('Lưu đơn', 'pri', 'check', L('M-Xong'), 54), tabs=False)
mk('M-ThanhToan', 'A05 Thanh toán', PAY, G, 'M-Don')
DONE = bsheet('Đã lưu đơn', 'DB-A1-081226-015, lúc 13:42',
 '<div style="display:flex;flex-direction:column;align-items:center;gap:8px;padding:4px 0 2px"><span style="width:60px;height:60px;border-radius:30px;background:#E6F4EC;color:#0B6B47;display:flex;align-items:center;justify-content:center">' + ic('check', 30) + '</span><span style="font-size:25px;font-weight:600">' + vnd(TOTAL) + '</span>' + bdg('Trả một phần', 'amber') + '</div>'
 + kv([('Khách', 'Quán cơm Út Mười'), ('Khách đưa', '1.000.000đ'), ('Ghi nợ từ đơn này', '515.000đ'), ('Nợ của khách sau đơn', '18.915.000đ')])
 + note('Đơn đã lưu thì không hủy. Bán nhầm thì sửa đơn trong ca, hoặc ghi khách trả hàng.'),
 btn('Xem đơn', 'sec', href=L('M-DonChiTiet'), grow=True) + btn('Đơn mới', 'pri', 'plus', L('M-BanHang-Trong'), grow=True), 'M-BanHang-Trong')
mk('M-Xong', 'A06 Đã lưu đơn', sell(True, overlay=DONE), G, 'M-BanHang-Trong')
mk('M-MatMang', 'A07 Mất kết nối mạng', sell(offline=True), G)

# ============ C. Don trong ca, tra hang
PAYB = {'du': bdg('Trả đủ', 'green'), 'phan': bdg('Trả một phần', 'amber'), 'no': bdg('Ghi nợ', 'orange')}
def ocard(code, gio, kh, dong, tong, sub, pay, extra='', hl=False):
    return ('<a href="%s" style="display:flex;flex-direction:column;gap:5px;padding:12px 14px;%s;color:#14201A"><span style="display:flex;justify-content:space-between;align-items:center;gap:8px"><span style="font-weight:600;color:#0B6B47">%s</span><span style="display:flex;gap:6px">%s%s</span></span>'
            '<span style="display:flex;justify-content:space-between;align-items:baseline;gap:8px"><span style="min-width:0;font-size:13.5px;color:#3A4741">%s, %s, %s dòng</span><span style="font-weight:600;white-space:nowrap">%s</span></span><span style="font-size:12.5px;color:#55635C">%s</span></a>') % (L('M-DonChiTiet'), CARD + (';border-color:#0D8558;background:#F7FBF9' if hl else ''), code, extra, PAYB[pay], gio, kh, dong, tong, sub)
DONS = ps('ban', 'Đơn trong ca', 'Ca 08/12, 15 đơn',
 pk([('Số đơn', '15 đơn', '3 đơn có ghi nợ'), ('Doanh thu', '10.640.000đ', 'gồm cả phần ghi nợ'), ('Tiền đã thu', '9.830.000đ', 'tiền bán cộng thu nợ'), ('Ghi nợ mới', '2.810.000đ', 'của 3 khách sỉ')])
 + ocard('DB-A1-081226-015', '13:42', 'Quán cơm Út Mười', '3', vnd(TOTAL), 'Khách đưa 1.000.000đ, ghi nợ 515.000đ', 'phan', hl=True)
 + ocard('DB-A1-081226-014', '12:48', 'Khách lẻ', '2', '430.000đ', 'Khách đưa 430.000đ', 'du')
 + ocard('DB-A1-081226-013', '11:55', 'Quán phở Hồng', '4', '2.295.000đ', 'Ghi nợ 2.295.000đ', 'no')
 + ocard('DB-A1-081226-012', '11:20', 'Khách lẻ', '1', '190.000đ', 'Khách đưa 190.000đ', 'du', bdg('Có trả hàng', 'teal'))
 + ocard('DB-A1-081226-011', '10:36', 'Khách lẻ', '3', '865.000đ', 'Khách đưa 865.000đ', 'du')
 + ocard('DB-A1-081226-010', '10:02', 'Bếp cơm Bảy Thu', '2', '1.240.000đ', 'Khách đưa 1.240.000đ', 'du'), back='M-BanHang')
G = 'Đơn và trả hàng'
mk('M-DonTrongCa', 'B01 Đơn trong ca', DONS, G)
def dline(n, lo, sl, gia, tt, first=False):
    return '<div style="display:flex;align-items:center;gap:10px;padding:12px 14px;%s"><span style="flex:1;min-width:0">%s</span><span style="text-align:right;line-height:1.3;white-space:nowrap"><span style="display:block;font-weight:600">%s</span><span style="display:block;font-size:12.5px;color:#55635C">%s × %s</span></span></div>' % ('' if first else 'border-top:1px solid #EDF1EF', two(n, lo), vnd(tt), sl, gia)
DCT = ps('ban', 'Đơn DB-A1-081226-015', '08/12/2026 13:42, Trần Thị Mai bán',
 card('<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:12px 14px">' + two('Quán cơm Út Mười', 'Khách sỉ, 0908 555 214') + PAYB['phan'] + '</div>')
 + card(''.join(dline(*c, first=(i == 0)) for i, c in enumerate(CART)), 'overflow:hidden')
 + kvw([('Tổng tiền', vnd(TOTAL)), ('Khách đưa', '1.000.000đ'), ('Ghi nợ từ đơn này', '515.000đ')], 0)
 + note('Sửa được khi ca còn mở và đơn chưa có trả hàng. Không đổi khách, không xóa hết dòng.'),
 back='M-DonTrongCa', foot=pair(btn('Khách trả hàng', 'sec', href=L('M-TraHang'), grow=True), btn('Sửa đơn', 'pri', href=L('M-SuaDon'), grow=True)), tabs=False)
mk('M-DonChiTiet', 'B02 Chi tiết đơn', DCT, G, 'M-DonTrongCa')
def eline(n, lo, sl, dv, gia, tt, changed=False):
    return card('<div style="padding:12px 14px;display:flex;flex-direction:column;gap:10px"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px">%s%s</div><div style="display:flex;gap:10px;align-items:flex-end">%s%s<span style="flex:none;width:86px;text-align:right;font-weight:600;line-height:44px">%s</span></div></div>' % (
        two(n, lo), bdg('Đã sửa', 'blue') if changed else '', mini('Số lượng, ' + dv, tin('Số lượng ' + n, sl, right=True, h=44)), mini('Giá bán', tin('Giá ' + n, gia, right=True, h=44), '1.3'), tt), 'border-color:#93B4F5' if changed else '')
SUA = ps('ban', 'Sửa đơn DB-A1-081226-015', 'Quán cơm Út Mười, sửa trên đúng lô đã bán',
 note('Tổng đơn tăng 190.000đ. Với khách sỉ, phần tăng được ghi thêm vào nợ, trừ khi nhập thêm tiền khách đưa.', 'blue')
 + eline('Cà tím', 'Lô nhận 05/12, còn 2 thùng', '2', 'thùng', '340.000', '680.000đ') + eline('Su su', 'Lô nhận 07/12, còn 5 bịch', '7', 'bịch', '95.000', '665.000đ', True) + eline('Bắp cải', 'Lô nhận 06/12, còn 90 kg', '30', 'kg', '12.000', '360.000đ')
 + card('<div style="padding:12px 14px">' + fld('Tiền khách đưa thêm', tin('Tiền khách đưa thêm', '', '0', right=True), 'Để trống thì phần tăng ghi vào nợ') + '</div>'),
 back='M-DonChiTiet', foot='<div style="display:flex;flex-direction:column;gap:4px">' + lr('Tổng cũ', vnd(TOTAL), False) + '<div style="display:flex;justify-content:space-between;align-items:baseline"><span style="color:#55635C">Tổng mới</span><span style="font-size:21px;font-weight:600">1.705.000đ</span></div>' + lr('Ghi nợ thêm', '190.000đ') + '</div>'
 + pair(btn('Bỏ thay đổi', 'sec', href=L('M-DonChiTiet'), grow=True), btn('Lưu thay đổi', 'pri', href=L('M-DonTrongCa'), grow=True)), tabs=False)
mk('M-SuaDon', 'B03 Sửa đơn trong ca', SUA, G, 'M-DonChiTiet')
def rline(n, lo, mua, tra, dv, tt, on=True, first=False):
    return '<div style="display:flex;align-items:center;gap:12px;padding:12px 14px;%s">%s<span style="flex:1;min-width:0">%s</span><span style="flex:none;display:flex;flex-direction:column;align-items:flex-end;gap:4px"><span style="display:flex;align-items:center;gap:8px">%s%s</span><span style="font-size:12.5px;%s">%s</span></span></div>' % (
        '' if first else 'border-top:1px solid #EDF1EF', chk('Trả ' + n, on), two(n, lo + '<br>Đã mua ' + mua), tin('Số trả ' + n, tra, right=True, w=72, h=44), mu(dv), 'font-weight:600' if on else 'color:#55635C', ('Trả ' + tt) if on else 'Không trả')
TRA = ps('ban', 'Khách trả hàng', 'Đơn DB-A1-081226-015, Quán cơm Út Mười',
 card(rline('Cà tím', 'Lô nhận 05/12', '2 thùng', '1', 'thùng', '340.000đ', first=True) + rline('Su su', 'Lô nhận 07/12', '5 bịch', '0', 'bịch', '', False) + rline('Bắp cải', 'Lô nhận 06/12', '30 kg', '0', 'kg', '', False), 'overflow:hidden')
 + box(['<div style="display:flex;justify-content:space-between"><span style="font-weight:600">Xử lý tiền</span><span style="font-weight:600">340.000đ</span></div>', lr('Trừ vào nợ của khách', '340.000đ'), lr('Trả lại tiền mặt', '0đ'), lr('Nợ của khách sau khi trả', '18.575.000đ')])
 + note('Hàng trả nhập lại đúng lô cũ và ghi vào ca đang mở. Đơn trả một phần hoặc ghi nợ thì trừ vào nợ trước; đơn đã trả đủ bằng tiền thì trả lại tiền, nợ để nguyên.'),
 back='M-DonChiTiet', foot=btn('Ghi nhận trả hàng', 'pri', 'check', L('M-DonTrongCa'), 54), tabs=False)
mk('M-TraHang', 'B04 Khách trả hàng', TRA, G, 'M-DonChiTiet')

# ============ D. Nhan hang, gia bao
def phieu(code, tone, stt, l1, l2, action='', href=None):
    inner = ('<span style="display:flex;align-items:center;gap:12px">%s<span style="flex:1;min-width:0;line-height:1.35"><span style="display:block;font-size:16px;font-weight:600">%s</span>%s</span>%s</span><span style="display:block;color:#3A4741;font-size:14px">%s</span><span style="display:block;font-size:12.5px;color:#55635C">%s</span>') % (tile('truck', tone), code, bdg(stt, tone, True), CH if href else '', l1, l2)
    if href: return '<a href="%s" style="%s;padding:14px;display:flex;flex-direction:column;gap:8px;color:#14201A">%s</a>' % (L(href), CARD, inner)
    return '<div style="%s;padding:14px;display:flex;flex-direction:column;gap:8px">%s%s</div>' % (CARD, inner, action)
NHAN = ps('nhan', 'Nhận hàng', 'Phiếu đầu mối gửi cho Sạp A1',
 seg(['Cần làm, 2', 'Đã xong, 14'])
 + phieu('PN-081226-03', 'blue', 'Chờ nhận hàng', '6 dòng hàng, gửi lúc 13:05 hôm nay', 'Ghi chú của đầu mối: hàng về khoảng 21 giờ', btn('Nhận hàng', 'pri', 'check', L('M-NhanHang-Kiem')))
 + phieu('PN-071226-03', 'orange', 'Cần nhập giá báo', 'Đã nhận 07/12 21:40, còn 2 trên 6 dòng chưa có giá báo', 'Hạn nhập giá báo: hết ngày 09/12', btn('Nhập giá báo', 'sec', 'edit', L('M-GiaBao')))
 + '<div style="font-size:13.5px;font-weight:600;color:#55635C;padding:4px 2px 0">Đã xong gần đây</div>'
 + phieu('PN-061226-04', 'green', 'Hoàn tất', '5 dòng hàng, nhận 06/12 20:50', 'Đủ giá báo, đầu mối đã hoàn tất', href='M-GiaBao')
 + phieu('PN-051226-01', 'green', 'Hoàn tất', '4 dòng hàng, nhận 05/12 21:15', 'Đủ giá báo, đầu mối đã hoàn tất', href='M-GiaBao'), right=BELL)
G = 'Nhận hàng và giá báo'
mk('M-NhanHang', 'C01 Phiếu nhập hàng của sạp', NHAN, G)
def kl(sp, qc, sl, du, nhan, gia, anh, hl=False, todo=False):
    cam = '<button aria-label="Ảnh và video %s" style="flex:none;height:46px;padding:0 10px;display:inline-flex;align-items:center;gap:6px;border:1px solid #CBD6D0;border-radius:12px;background:#fff;color:#14201A;font-size:13.5px;white-space:nowrap">%s%s</button>' % (sp, ic('camera', 19), anh)
    return card('<div style="padding:12px 14px;display:flex;flex-direction:column;gap:10px"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px">%s<label style="display:flex;align-items:center;gap:8px;font-size:14.5px;font-weight:500">%sĐủ</label></div><div style="display:flex;gap:8px;align-items:flex-end">%s%s%s</div>%s</div>' % (
        two(sp, qc + ', trên phiếu ' + sl), chk('Đủ ' + sp, du, 28), mini('Thực nhận', tin('Thực nhận ' + sp, nhan, 'Nhập số', right=True, h=46).replace('#CBD6D0', '#C2410C' if hl else '#CBD6D0'), '.8'), mini('Giá bán mặc định', tin('Giá bán mặc định ' + sp, gia, right=True, h=46), '1.1'), cam,
        '<span style="font-size:12.5px;font-weight:600;color:#9A3412">Thiếu 20 kg so với phiếu</span>' if hl else ''), ('border-color:#F0B48A;background:#FFFBF7' if hl else ('border-style:dashed;border-color:#B8C5BE' if todo else '')))
KIEM_B = (kl('Su su', 'Bịch 10 kg', '50', True, '50', '95.000', '2 ảnh') + kl('Cà tím', 'Thùng 20 kg', '30', True, '30', '340.000', '1 video') + kl('Bắp cải', 'Ký', '400', False, '380', '12.000', '3 ảnh', True)
 + kl('Cà rốt', 'Bịch 10 kg', '40', True, '40', '160.000', 'Thêm') + kl('Xà lách', 'Thùng 15 kg', '20', True, '20', '280.000', '1 ảnh') + kl('Hành lá', 'Bó', '300', False, '', '6.000', 'Thêm', todo=True)
 + note('Tích Đủ khi nhận đúng số trên phiếu. Dòng thiếu thì nhập số thực nhận, hàng không về thì nhập 0. Nhận nhiều hơn phiếu vẫn tính bằng số trên phiếu. Ảnh và video không bắt buộc, video tối đa 200 MB.'))
KIEM_F = '<span style="font-size:14px"><span style="font-weight:600">Đã kiểm 5 trên 6 dòng.</span> <span style="color:#55635C">4 đủ, 1 thiếu, còn Hành lá.</span></span>' + btn('Cập nhật đã nhận hàng', 'pri', 'check', L('M-NhanHang-XacNhan'), 54)
def kiem(overlay=''):
    return ps('nhan', 'Nhận hàng PN-081226-03', 'Kiểm từng dòng rồi cập nhật một lần', KIEM_B, back='M-NhanHang', foot=KIEM_F, overlay=overlay, tabs=False, gap=10)
mk('M-NhanHang-Kiem', 'C02 Kiểm và nhận hàng', kiem(), G, 'M-NhanHang')
mk('M-NhanHang-XacNhan', 'C03 Xác nhận đã nhận hàng', kiem(pcfm('alert', 'amber', 'Cập nhật đã nhận hàng?', 'Tồn kho của sạp tăng ngay theo số thực nhận. Sau khi cập nhật, sạp không sửa lại số nhận trên phiếu được.', [('Dòng đủ', '5 dòng'), ('Dòng thiếu', 'Bắp cải, 380 trên 400 kg'), ('Sau khi cập nhật', 'Chờ đầu mối xác nhận phần thiếu')], 'Cập nhật', 'M-NhanHang', 'M-NhanHang-Kiem')), G, 'M-NhanHang-Kiem')
def gb(sp, qc, nhan, ban, bq, gmd, gia, lock=False, miss=False):
    right = ('<span style="flex:none;text-align:right;line-height:1.3"><span style="display:block;font-size:12px;color:#55635C">Giá báo</span><span style="display:block;font-size:17px;font-weight:600">%sđ</span></span>' % gia) if lock else '<span style="flex:none;width:130px;display:flex">' + mini('Giá báo', tin('Giá báo ' + sp, gia, 'Nhập giá', right=True, h=46).replace('#CBD6D0', '#C2410C' if miss else '#CBD6D0')) + '</span>'
    tag = ('<span style="display:inline-flex;align-items:center;gap:5px;color:#55635C;font-size:12.5px;white-space:nowrap">%sĐầu mối đã chốt</span>' % ic('lock', 14)) if lock else (bdg('Chưa có giá báo', 'orange') if miss else '')
    return card('<div style="padding:12px 14px;display:flex;flex-direction:column;gap:8px"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px">%s%s</div><div style="display:flex;gap:10px;align-items:flex-end"><span style="flex:1;min-width:0;font-size:12.5px;color:#55635C;line-height:1.5">Thực nhận %s, đã bán %s<br>Bán bình quân %s<br>Giá bán mặc định %s</span>%s</div></div>' % (two(sp, qc), tag, nhan, ban, bq, gmd, right), 'border-color:#F0B48A;background:#FFFBF7' if miss else '')
GIABAO = ps('nhan', 'Giá báo PN-071226-03', 'Giá sạp báo về đầu mối, theo quy cách nhập',
 note('Còn 2 dòng chưa có giá báo. Hạn nhập là hết ngày 09/12/2026, tức 2 ngày từ lúc nhận hàng.', 'warn')
 + gb('Xà lách', 'Thùng 15 kg', '20', '8', '262.000đ', '280.000đ', '', miss=True) + gb('Hành lá', 'Bó', '300', '120', '5.700đ', '6.000đ', '', miss=True)
 + gb('Bắp cải', 'Ký', '380', '260', '11.300đ', '12.000đ', '9.500') + gb('Cà rốt', 'Bịch 10 kg', '40', '26', '152.000đ', '160.000đ', '135.000')
 + gb('Su su', 'Bịch 10 kg', '50', '38', '92.400đ', '95.000đ', '80.000', True) + gb('Cà tím', 'Thùng 20 kg', '30', '21', '331.000đ', '340.000đ', '300.000', True)
 + '<div style="font-size:12.5px;color:#55635C;line-height:1.5">Dòng đầu mối đã nhập giá vốn thì giá báo bị khóa, chỉ đầu mối sửa. Khi đầu mối sửa giá báo, sạp nhận thông báo.</div>',
 back='M-NhanHang', foot=btn('Lưu giá báo', 'pri', 'check', L('M-NhanHang'), 54), tabs=False, gap=10)
mk('M-GiaBao', 'C04 Nhập giá báo', GIABAO, G, 'M-NhanHang')

# ============ E. Ton kho
def tp(name, n, kg, lots=''):
    return card('<div style="display:flex;align-items:center;gap:8px;padding:13px 14px"><span style="color:#55635C;display:flex">%s</span><span style="font-size:16px;font-weight:600">%s</span><span style="font-size:12.5px;color:#55635C">%s lô</span><span style="flex:1"></span><span style="font-weight:600;font-size:14px;white-space:nowrap">%s</span></div>%s' % (ic('down' if lots else 'right', 18), name, n, kg, lots), 'overflow:hidden')
def tl(code, con, gmd, gbv, old=False):
    return '<a href="%s" style="display:flex;align-items:center;gap:8px;padding:11px 12px 11px 40px;border-top:1px solid #EDF1EF;background:#F7F9F8;color:#14201A"><span style="flex:1;min-width:0;line-height:1.4"><span style="display:flex;align-items:center;gap:8px"><span style="font-weight:600">%s</span>%s</span><span style="display:block;font-size:12.5px;color:#55635C">Giá bán mặc định %s<br>Giá báo %s</span></span><span style="font-weight:600;white-space:nowrap">%s</span>%s</a>' % (L('M-TonKho-Lo'), code, bdg('Tồn 3 ngày', 'amber') if old else '', gmd, gbv, con, CH)
TON = ps('ton', 'Tồn kho', 'Số trên sổ của Sạp A1, cập nhật sau mỗi đơn',
 pk([('Lô còn hàng', '18 lô', '11 sản phẩm'), ('Tồn quá 2 ngày', '1 lô', 'Cà tím 05/12'), ('Chưa có giá bán', '0 lô', '')], 3, 17).replace('padding:11px 14px', 'padding:10px 11px')
 + tp('Cà tím', 2, '13 thùng, 260 kg', tl('Lô nhận 05/12', '4 thùng', '340.000đ', '295.000đ', True) + tl('Lô nhận 07/12', '9 thùng', '340.000đ', '300.000đ'))
 + tp('Su su', 1, '12 bịch, 120 kg') + tp('Bắp cải', 2, '310 kg') + tp('Cà rốt', 1, '14 bịch, 140 kg') + tp('Xà lách', 1, '20 thùng, 300 kg') + tp('Hành lá', 1, '300 bó') + tp('Cà chua', 2, '9 thùng, 180 kg'), right=BELL, gap=10)
G = 'Tồn kho'
mk('M-TonKho', 'D01 Tồn kho của sạp', TON, G)
LO = ps('ton', 'Cà tím, lô nhận 05/12', 'PN-051226-01, thùng 20 kg',
 pk([('Thực nhận', '25 thùng', ''), ('Đã bán', '21 thùng', ''), ('Còn lại', '4 thùng', '')], 3, 17).replace('padding:11px 14px', 'padding:10px 11px')
 + kvw([('Giá báo', '295.000đ một thùng'), ('Giá bán bình quân', '330.500đ một thùng'), ('Lợi nhuận của sạp trên lô', '745.500đ')])
 + card('<div style="padding:14px">' + fld('Giá bán mặc định một thùng', BIG(tin('Giá bán mặc định', '330.000', right=True, h=56)), 'Đang là 340.000đ. Giá mới chỉ áp dụng cho đơn tạo sau.') + '</div>')
 + note('Đổi được bất cứ lúc nào khi lô còn hàng. Bán thấp hơn giá báo thì sạp lỗ trên phần đó.', 'warn'),
 back='M-TonKho', foot=pair(btn('Hủy', 'sec', href=L('M-TonKho'), grow=True), btn('Lưu giá mới', 'pri', href=L('M-TonKho'), grow=True)), tabs=False)
mk('M-TonKho-Lo', 'D02 Chi tiết lô và đổi giá bán mặc định', LO, G, 'M-TonKho')

# ============ F. Khach no
def kn(ini, name, no, thu, first=False):
    return '<a href="%s" style="display:flex;align-items:center;gap:12px;padding:12px 10px 12px 14px;%s;color:#14201A">%s<span style="flex:1;min-width:0">%s</span><span style="font-weight:600;white-space:nowrap">%s</span>%s</a>' % (L('M-SoNo'), '' if first else 'border-top:1px solid #EDF1EF', av(ini), two(name, 'Thu gần nhất ' + thu), no, CH)
KHACH_B = (srch('Tìm khách', 'Tìm tên hoặc số điện thoại') + seg(['Đang nợ, 12', 'Tất cả, 19'])
 + card(kn('ÚM', 'Quán cơm Út Mười', '18.915.000đ', 'hôm nay', True) + kn('PH', 'Quán phở Hồng', '12.045.000đ', '04/12') + kn('BT', 'Bếp cơm Bảy Thu', '6.200.000đ', '07/12') + kn('CN', 'Căn tin Nguyễn Du', '4.900.000đ', '03/12') + kn('AS', 'Anh Sáu', '3.150.000đ', '06/12') + kn('CL', 'Cô Lan bún bò', '2.400.000đ', '05/12') + kn('QT', 'Quán Tư Lùn', '1.980.000đ', '02/12'), 'overflow:hidden'))
def khach(overlay=''):
    return ps('no', 'Khách sỉ và công nợ', '12 khách đang nợ, tổng 52.300.000đ', KHACH_B, right=ib('plus', 'Thêm khách sỉ', 'M-ThemKhach') + BELL, overlay=overlay)
G = 'Khách sỉ và công nợ'
mk('M-KhachNo', 'E01 Khách sỉ và công nợ', khach(), G)
def sr(when, loai, tone, ct, ps_, sau, act='', first=False):
    return '<div style="display:flex;flex-direction:column;gap:4px;padding:12px 14px;%s"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px">%s%s</div><div style="display:flex;justify-content:space-between;align-items:flex-end;gap:10px"><span style="min-width:0;font-size:12.5px;color:#55635C;line-height:1.45">%s<br>%s, nợ sau %s</span>%s</div></div>' % ('' if first else 'border-top:1px solid #EDF1EF', bdg(loai, tone), ps_, ct, when, sau, act)
SONO_B = (card('<div style="padding:14px 16px"><div style="font-size:13px;color:#55635C">Nợ hiện tại</div><div style="font-size:28px;font-weight:600;line-height:1.3">18.915.000đ</div><div style="font-size:12.5px;color:#55635C">Sau đơn lúc 13:42. Nợ cộng dồn theo khách, không theo từng đơn.</div></div>')
 + pk([('Ghi nợ trong ca này', '515.000đ', '1 đơn'), ('Đã thu trong ca này', '2.500.000đ', '1 lần thu')], 2, 17)
 + card(sr('Hôm nay 13:42', 'Đơn ghi nợ', 'orange', 'DB-A1-081226-015, trả một phần', neg('+515.000đ'), '18.915.000đ', first=True)
   + sr('Hôm nay 08:20', 'Thu nợ', 'green', 'Nguyễn Văn Hùng thu tiền mặt', pos('−2.500.000đ'), '18.400.000đ', btn('Sửa', 'sec', href=L('M-ThuNo'), h=38))
   + sr('07/12 20:35', 'Đơn ghi nợ', 'orange', 'DB-A1-071226-018, trả một phần', neg('+4.600.000đ'), '20.900.000đ')
   + sr('06/12 16:40', 'Đảo thu nợ', 'violet', 'Đảo lần thu lúc 11:05, ghi nhầm khách', neg('+2.000.000đ'), '16.300.000đ')
   + sr('06/12 11:05', 'Thu nợ', 'green', 'Trần Thị Mai thu tiền mặt', pos('−2.000.000đ'), '14.300.000đ', mu('Đã đảo'))
   + sr('03/12 09:30', 'Thu nợ', 'green', 'Nguyễn Văn Hùng thu tiền mặt', pos('−5.000.000đ'), '13.850.000đ', btn('Đảo', 'dout', href=L('M-DaoThuNo'), h=38)), 'overflow:hidden'))
def sono(overlay=''):
    return ps('no', 'Quán cơm Út Mười', 'Khách sỉ, 0908 555 214', SONO_B, back='M-KhachNo', foot=btn('Thu nợ', 'pri', 'coins', L('M-ThuNo'), 54), overlay=overlay, tabs=False)
mk('M-SoNo', 'E02 Sổ nợ một khách', sono(), G, 'M-KhachNo')
THU = bsheet('Thu nợ', 'Quán cơm Út Mười, chỉ nhận tiền mặt',
 kv([('Nợ hiện tại', '18.915.000đ')], 0)
 + fld('Số tiền thu', BIG(tin('Số tiền thu', '3.000.000', right=True, h=58)), 'Không thu quá số nợ hiện tại')
 + '<div style="display:flex;flex-wrap:wrap;gap:8px">' + quick('Thu hết 18.915.000đ') + quick('5.000.000đ') + quick('3.000.000đ', True) + quick('1.000.000đ') + '</div>'
 + kv([('Nợ còn lại sau khi thu', '15.915.000đ')], 0)
 + '<div style="font-size:13px;color:#55635C;line-height:1.5">Lần thu ghi vào ca đang mở. Trong ca thì sửa được; sau khi chốt ca, muốn bỏ phải đảo thu nợ.</div>',
 btn('Hủy', 'sec', href=L('M-SoNo'), grow=True) + btn('Lưu lần thu', 'pri', href=L('M-SoNo'), grow=True), 'M-SoNo')
mk('M-ThuNo', 'E03 Thu nợ', sono(THU), G, 'M-SoNo')
mk('M-DaoThuNo', 'E04 Đảo thu nợ', sono(pcfm('undo', 'amber', 'Đảo lần thu nợ ngày 03/12?', 'Lần thu này thuộc ca đã chốt nên không sửa được, chỉ đảo. Bút toán đảo ghi vào ca đang mở và có lưu lịch sử.', [('Số tiền đã thu', '5.000.000đ'), ('Nợ sau khi đảo', '23.915.000đ')], 'Đảo thu nợ', 'M-SoNo', 'M-SoNo',
  extra=fld('Lý do', tin('Lý do đảo', '', 'Ví dụ: ghi nhầm khách')))), G, 'M-SoNo')
THEM = bsheet('Thêm khách sỉ', 'Khách của Sạp A1, được mua nợ', fld('Tên khách', tin('Tên khách', 'Quán bún Cô Ba')) + fld('Điện thoại', tin('Điện thoại', '0907 555 318')) + fld('Ghi chú', tin('Ghi chú', '', 'Địa chỉ, người nhận hàng'))
 + note('Khách mới bắt đầu với nợ bằng 0. Khách đã có giao dịch thì chỉ ngừng, không xóa.'), btn('Hủy', 'sec', href=L('M-KhachNo'), grow=True) + btn('Thêm khách', 'pri', href=L('M-KhachNo'), grow=True), 'M-KhachNo')
mk('M-ThemKhach', 'E05 Thêm khách sỉ', khach(THEM), G, 'M-KhachNo')

# ============ G. Ca
def ca(day, chot, ai, don, dt, hh, first=False):
    return '<div style="display:flex;flex-direction:column;gap:4px;padding:12px 14px;%s"><div style="display:flex;justify-content:space-between;align-items:center"><span style="font-weight:600">Ca %s</span>%s</div><div style="display:flex;justify-content:space-between;gap:10px;font-size:13.5px"><span style="color:#3A4741">%s đơn, hao hụt %s</span><span style="font-weight:600">%s</span></div><div style="font-size:12.5px;color:#55635C">Chốt %s, %s</div></div>' % ('' if first else 'border-top:1px solid #EDF1EF', day, bdg('Đã chốt', 'green', True), don, hh, dt, chot, ai)
CA = ps('them', 'Ca làm việc', 'Ca tự mở sau khi chốt ca trước',
 card('<div style="padding:14px;display:flex;flex-direction:column;gap:12px"><div style="display:flex;align-items:center;gap:12px">' + tile('clock') + '<span style="flex:1;min-width:0;line-height:1.35"><span style="display:block;font-size:17px;font-weight:600">Ca ngày 08/12</span><span style="display:block;font-size:12.5px;color:#55635C">Mở lúc 06:12 hôm nay</span></span>' + bdg('Đang mở', 'blue', True) + '</div><div style="font-size:13.5px;color:#3A4741">Ca mở ngay sau khi chốt ca 07/12. Chốt ca này vào sáng mai, trước 7 giờ.</div>' + btn('Chốt ca', 'pri', 'check', L('M-ChotCa')) + '</div>')
 + pk([('Số đơn', '15 đơn', 'trong ca này'), ('Doanh thu', '10.640.000đ', 'gồm cả ghi nợ'), ('Tiền đã thu', '9.830.000đ', 'gồm 2.500.000đ thu nợ'), ('Lợi nhuận của sạp', '1.310.000đ', 'doanh thu trừ giá báo')])
 + card(chead('Các ca trước').replace('padding:14px 20px', 'padding:12px 14px 4px') + ca('07/12', '08/12 06:12', 'Nguyễn Văn Hùng', '42', '24.870.000đ', '4 kg', True) + ca('06/12', '07/12 06:05', 'Nguyễn Văn Hùng', '44', '25.930.000đ', '2 kg') + ca('05/12', '06/12 06:20', 'Trần Thị Mai', '45', '26.480.000đ', '0 kg'), 'overflow:hidden'), back='M-Them')
G = 'Ca và chốt ca'
mk('M-Ca', 'F01 Ca làm việc', CA, G, 'M-Them')
def cc(lo, sp, so, dem, gc=''):
    hh = int(so) - int(dem)
    return card('<div style="padding:12px 14px;display:flex;flex-direction:column;gap:10px"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px">%s%s</div><div style="display:flex;gap:8px;align-items:flex-end">%s%s</div></div>' % (
        two(sp, lo + ', trên sổ ' + so + ' kg'), ('<span style="font-size:13.5px;font-weight:600;color:#B42318;white-space:nowrap">Hao hụt %d kg</span>' % hh) if hh else '<span style="font-size:13px;color:#55635C">Khớp sổ</span>',
        '<span style="flex:none;width:118px;display:flex">' + mini('Tồn đếm được, kg', tin('Tồn đếm ' + sp, dem, right=True, h=46).replace('#CBD6D0', '#C2410C' if hh else '#CBD6D0')) + '</span>', mini('Ghi chú hao hụt', tin('Ghi chú ' + sp, gc, h=46)) if hh else ''), 'border-color:#F0B48A;background:#FFFBF7' if hh else '')
CHOT_B = (note('Vẫn bán hàng được trong lúc đếm. Nếu số trên sổ thay đổi vì có đơn mới, app sẽ báo để đếm lại lô đó.', 'blue')
 + cc('Lô nhận 05/12', 'Cà tím', '80', '80') + cc('Lô nhận 07/12', 'Cà tím', '180', '180') + cc('Lô nhận 06/12', 'Bắp cải', '142', '138', 'Bóc lá ngoài') + cc('Lô nhận 07/12', 'Su su', '120', '120') + cc('Lô nhận 06/12', 'Xà lách', '64', '62', 'Dập, bỏ') + cc('Lô nhận 07/12', 'Cà rốt', '140', '140'))
CHOT_F = '<span style="font-size:14px"><span style="font-weight:600">18 lô, đang hao hụt 6 kg ở 2 lô.</span> <span style="color:#55635C">Hao hụt không vượt quá tồn trên sổ.</span></span>' + btn('Chốt ca', 'pri', 'check', L('M-ChotCa-XacNhan'), 54)
def chot(overlay=''):
    return ps('them', 'Chốt ca ngày 07/12', 'App điền sẵn số trên sổ, chỉ sửa lô khác', CHOT_B, back='M-Ca', foot=CHOT_F, overlay=overlay, tabs=False, gap=10)
mk('M-ChotCa', 'F02 Chốt ca, đếm tồn', chot(), G, 'M-Ca')
mk('M-ChotCa-XacNhan', 'F03 Xác nhận chốt ca', chot(pcfm('clock', 'amber', 'Chốt ca ngày 07/12?', 'Sau khi chốt không sửa được đơn và lần thu nợ của ca này. Ca ngày 08/12 tự mở ngay.', [('Số đơn trong ca', '42 đơn'), ('Doanh thu', '24.870.000đ'), ('Hao hụt', '6 kg ở 2 lô')], 'Chốt ca', 'M-Ca', 'M-ChotCa')), G, 'M-ChotCa')

# ============ H. Them, bao cao, thong bao, tai khoan
def mrow(icon, tone, title, sub, href, right='', first=False):
    return '<a href="%s" style="display:flex;align-items:center;gap:12px;padding:13px 10px 13px 14px;%s;color:#14201A">%s<span style="flex:1;min-width:0">%s</span>%s%s</a>' % (L(href), '' if first else 'border-top:1px solid #EDF1EF', tile(icon, tone, 42), two(title, sub), right, CH)
MORE = ps('them', 'Thêm', 'Trần Thị Mai, nhân viên Sạp A1',
 '<a href="%s" style="%s;padding:14px;display:flex;align-items:center;gap:12px;color:#14201A">%s<span style="flex:1;min-width:0;line-height:1.35"><span style="display:flex;align-items:center;gap:8px"><span style="font-size:16.5px;font-weight:600">Ca ngày 08/12</span>%s</span><span style="display:block;font-size:12.5px;color:#55635C">15 đơn, doanh thu 10.640.000đ. Bấm để chốt ca và xem ca trước.</span></span>%s</a>' % (L('M-Ca'), CARD, tile('clock'), bdg('Đang mở', 'blue', True), CH)
 + card(mrow('chart', 'gray', 'Báo cáo của sạp', 'Doanh thu và lợi nhuận của sạp', 'M-BaoCao', first=True)
   + mrow('bell', 'gray', 'Thông báo', 'Phiếu mới, nhắc việc', 'M-ThongBao', bdg('2 chưa đọc', 'orange')) + mrow('user', 'gray', 'Tài khoản', 'Mật khẩu, vân tay hoặc khuôn mặt', 'M-TaiKhoan'), 'overflow:hidden')
 + btn('Đăng xuất khỏi máy này', 'dout', 'logout', L('Main')))
G = 'Thêm, báo cáo, thông báo, tài khoản'
mk('M-Them', 'G00 Thêm', MORE, G)
DAYS = [('02/12', 24.1), ('03/12', 25.4), ('04/12', 26.0), ('05/12', 26.5), ('06/12', 25.9), ('07/12', 24.9), ('08/12', 10.6)]
MX = max(v for d, v in DAYS)
BARS = '<div style="padding:0 12px 14px"><div style="display:flex;align-items:flex-end;height:140px;border-bottom:1px solid #CBD6D0">%s</div><div style="display:flex;margin-top:6px;font-size:11.5px;color:#55635C">%s</div></div>' % (
 ''.join('<div style="flex:1;height:100%%;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;gap:4px"><span style="font-size:11.5px;font-weight:600">%s</span><div data-grow="y" style="width:58%%;border-radius:5px 5px 0 0;background:%s;height:%.1f%%"></div></div>' % (('%.1f' % v).replace('.', ','), '#8FCDB1' if i == 6 else '#0D8558', v / MX * 78) for i, (d, v) in enumerate(DAYS)),
 ''.join('<span style="flex:1;text-align:center">%s</span>' % d for d, v in DAYS))
def lrow(n, lo, sl, ln, first=False):
    return '<div style="display:flex;align-items:center;gap:10px;padding:11px 14px;%s"><span style="flex:1;min-width:0">%s</span><span style="text-align:right;line-height:1.3;white-space:nowrap"><span style="display:block;font-weight:600">%s</span><span style="display:block;font-size:12.5px;color:#55635C">đã bán %s</span></span></div>' % ('border-top:1px solid #EDF1EF', two(n, lo), ln, sl)
BC = ps('them', 'Báo cáo của sạp', 'Sạp chỉ thấy số liệu của mình',
 seg(['Ca này', '7 ngày', '30 ngày'], 1) + '<div style="font-size:13px;color:#55635C">02/12 đến 08/12/2026. Lợi nhuận bằng doanh thu trừ giá báo của phần hàng đã bán.</div>'
 + pk([('Số đơn', '300 đơn', '7 ca'), ('Doanh thu', '163.400.000đ', 'gồm cả ghi nợ'), ('Tiền đã thu', '155.200.000đ', '95% doanh thu'), ('Lợi nhuận của sạp', '20.900.000đ', 'biên 12,8%')])
 + card(chead('Doanh thu theo ca', sub='triệu đồng').replace('padding:14px 20px', 'padding:12px 14px') + BARS + '<div style="padding:0 14px 12px;font-size:12.5px;color:#55635C">Ca 08/12 đang mở nên cột còn thấp.</div>')
 + card(chead('Lợi nhuận theo lô', sub='cao nhất').replace('padding:14px 20px', 'padding:12px 14px 8px') + lrow('Cà rốt', 'Lô nhận 04/12', '36 bịch', '828.000đ') + lrow('Cà tím', 'Lô nhận 05/12', '21 thùng', '745.500đ') + lrow('Su su', 'Lô nhận 07/12', '38 bịch', '471.000đ'), 'overflow:hidden'), back='M-Them')
mk('M-BaoCao', 'G01 Báo cáo của sạp', BC, G, 'M-Them')
def tb(icon, tone, title, desc, when, unread=False, href='M-NhanHang', first=False):
    return '<a href="%s" style="display:flex;align-items:flex-start;gap:12px;padding:13px 14px;%s;color:#14201A;%s">%s<span style="flex:1;min-width:0;line-height:1.4"><span style="display:block;font-weight:%s">%s</span><span style="display:block;font-size:13px;color:#55635C">%s</span><span style="display:block;font-size:12px;color:#6B7872;margin-top:2px">%s</span></span><span aria-hidden="true" style="flex:none;width:9px;height:9px;border-radius:5px;margin-top:6px;background:%s"></span></a>' % (L(href), '' if first else 'border-top:1px solid #EDF1EF', 'background:#F7FBF9' if unread else '', tile(icon, tone, 40), '600' if unread else '500', title, desc, when, '#C2410C' if unread else 'transparent')
TBAO = ps('them', 'Thông báo', '2 thông báo chưa đọc', card(
 tb('truck', 'blue', 'Phiếu nhập hàng mới', 'PN-081226-03, 6 dòng hàng, hàng về khoảng 21 giờ. Bấm để nhận hàng.', 'Hôm nay 13:05', True, first=True)
 + tb('edit', 'orange', 'Đầu mối sửa giá báo Bắp cải', 'PN-071226-03: 9.000đ thành 9.500đ một ký.', 'Hôm nay 08:02', True, 'M-GiaBao')
 + tb('clock', 'gray', 'Nhắc chốt ca ngày 07/12', 'Sạp đã chốt lúc 06:12.', 'Hôm nay 07:00', href='M-Ca')
 + tb('tag', 'gray', 'Đổi giá bán mặc định Cà tím', 'Đầu mối đổi lô nhận 07/12: 350.000đ thành 340.000đ một thùng.', 'Hôm qua 16:20', href='M-TonKho')
 + tb('alert', 'gray', 'Nhắc nhập giá báo', 'PN-061226-04: sạp đã nhập đủ giá báo lúc 08:15.', 'Hôm qua 07:00', href='M-GiaBao')
 + tb('bell', 'gray', 'Đổi giờ giao hàng từ ngày 10/12', 'Thông báo chung: từ 10/12 hàng về sớm hơn một tiếng, khoảng 20 giờ.', '06/12 15:20', href='M-ThongBao'), 'overflow:hidden'),
 back='M-Them', right='<button style="flex:none;height:40px;padding:0 6px;border:0;background:transparent;color:#0B6B47;font-size:14px;font-weight:600">Đọc hết</button>')
mk('M-ThongBao', 'G02 Thông báo', TBAO, G, 'M-Them')
TK = ps('them', 'Tài khoản', 'Trần Thị Mai, nhân viên Sạp A1',
 card('<div style="padding:14px;display:flex;flex-direction:column;gap:12px"><div style="display:flex;align-items:center;gap:12px">' + av('TM', 52, 'green') + two('Trần Thị Mai', 'Đăng nhập bằng số 0935 555 447') + '</div>' + kv([('Sạp', 'Sạp A1'), ('Máy này', 'Điện thoại, từ 05:48 hôm nay'), ('Máy khác đang đăng nhập', '1 iPad')]) + '</div>')
 + card('<div style="display:flex;align-items:center;gap:12px;padding:14px">' + tile('finger') + '<span style="flex:1;min-width:0">' + two('Đăng nhập bằng vân tay hoặc khuôn mặt', 'Đang bật trên điện thoại này. Đổi mật khẩu thì phải bật lại.') + '</span><button role="switch" aria-checked="true" aria-label="Đăng nhập bằng vân tay hoặc khuôn mặt" style="position:relative;flex:none;width:54px;height:32px;border:0;border-radius:16px;background:#0D8558"><span style="position:absolute;top:3px;left:25px;width:26px;height:26px;border-radius:13px;background:#fff;box-shadow:0 1px 2px rgba(16,41,31,.3)"></span></button></div>')
 + card('<div style="padding:14px;display:flex;flex-direction:column;gap:12px"><h2 style="margin:0;font-size:16px;font-weight:600">Đổi mật khẩu</h2>' + fld('Mật khẩu hiện tại', tin('Mật khẩu hiện tại', '', typ='password')) + fld('Mật khẩu mới', tin('Mật khẩu mới', '', 'Ít nhất 8 ký tự', typ='password')) + fld('Nhập lại mật khẩu mới', tin('Nhập lại mật khẩu mới', '', typ='password')) + btn('Đổi mật khẩu', 'pri') + '<span style="font-size:12.5px;color:#55635C">Quên mật khẩu thì báo chủ đầu mối để đặt lại.</span></div>')
 + btn('Đăng xuất khỏi máy này', 'dout', 'logout', L('Main')), back='M-Them')
mk('M-TaiKhoan', 'G03 Tài khoản', TK, G, 'M-Them')

# ============ I, K. Trang thai dang tai va trong
SPIN = '<svg class="spin" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.2-8.56"/></svg>'
def sk(w, h, r=6, extra=''):
    return '<span class="sk" style="display:block;width:%s;height:%dpx;border-radius:%dpx;%s"></span>' % (w, h, r, extra)
def empty(icon, title, text, action=''):
    return ('<div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;text-align:center;padding:28px 20px"><span style="width:68px;height:68px;border-radius:34px;background:#EEF2F0;color:#55635C;display:flex;align-items:center;justify-content:center">%s</span>'
            '<h2 style="margin:8px 0 0;font-size:18px;font-weight:600;line-height:1.3">%s</h2><div style="max-width:290px;color:#55635C;line-height:1.5;font-size:14.5px">%s</div>%s</div>') % (ic(icon, 30), title, text, ('<div style="margin-top:10px;display:flex">%s</div>' % action) if action else '')
def ecard(*a):
    return card(empty(*a), 'flex:1;display:flex')
SP = 'Tìm sản phẩm, gõ không dấu'
G = 'Trạng thái đang tải'
SKCARD = '<div style="%s;padding:12px 14px;min-height:98px;box-sizing:border-box;display:flex;flex-direction:column;gap:9px">%s%s%s</div>' % (CARD, sk('64%', 16), sk('50%', 11), sk('44%', 16, extra='margin-top:auto'))
mk('TT-DangTai-BanHang', 'H01 Bán hàng, đang tải', ps('ban', 'Bán hàng', 'Sạp A1', srch('Tìm sản phẩm', SP) + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">%s</div><div role="status" style="font-size:12.5px;color:#55635C">Đang tải sản phẩm còn hàng của sạp.</div>' % (SKCARD * 8), right=POSR, foot=sk('100%', 56, 14)), G)
SKORD = '<div style="%s;padding:12px 14px;display:flex;flex-direction:column;gap:10px"><div style="display:flex;justify-content:space-between">%s%s</div><div style="display:flex;justify-content:space-between">%s%s</div>%s</div>'
mk('TT-DangTai-DanhSach', 'H02 Danh sách, đang tải', ps('ban', 'Đơn trong ca', 'Ca 08/12',
 pk([(l, sk('104px', 18, extra='margin:6px 0 5px'), sk('84px', 9, extra='margin-bottom:4px')) for l in ('Số đơn', 'Doanh thu', 'Tiền đã thu', 'Ghi nợ mới')])
 + ''.join(SKORD % (CARD, sk('150px', 14), sk('84px', 22, 7), sk('%dpx' % w, 12), sk('78px', 14), sk('%dpx' % (w - 30), 10)) for w in (190, 150, 170, 140))
 + '<div role="status" style="font-size:12.5px;color:#55635C">Đang tải đơn của ca. Các danh sách khác trong app cũng hiện khung chờ như thế này.</div>', back='M-BanHang'), G)
_b = btn('Lưu đơn', 'pri', 'check', L('M-Xong'), 54)
assert _b in PAY
mk('TT-DangLuu', 'H03 Thanh toán, đang lưu đơn', PAY.replace(_b, '<button disabled="disabled" aria-busy="true" style="height:54px;box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:0 18px;border-radius:12px;font-size:15.5px;border:0;background:#0D8558;color:#fff;font-weight:600;white-space:nowrap;cursor:default">' + SPIN + 'Đang lưu đơn</button>'), G, 'M-ThanhToan')
G = 'Trạng thái trống'
mk('TT-Trong-BanHang', 'I01 Bán hàng, chưa có hàng', ps('ban', 'Bán hàng', 'Sạp A1, đơn thứ 1 của ca', srch('Tìm sản phẩm', SP) + ecard('package', 'Sạp chưa có hàng để bán', 'Màn hình này chỉ hiện sản phẩm còn hàng. Khi đầu mối gửi phiếu và sạp nhận hàng xong, sản phẩm sẽ hiện ở đây.', btn('Xem phiếu nhập hàng', 'pri', 'truck', L('M-NhanHang'))), right=POSR, foot=cartbar(True).replace('Đơn đang trống, bấm sản phẩm để thêm', 'Đơn đang trống')), G)
mk('TT-KhongKetQua', 'I02 Tìm sản phẩm, không có kết quả', ps('ban', 'Bán hàng', 'Sạp A1, đơn thứ 15 của ca', srch('Tìm sản phẩm', SP, 'dua leo') + ecard('search', 'Không thấy sản phẩm nào khớp “dua leo”', 'Sạp không còn lô nào của sản phẩm này, hoặc tên gõ chưa đúng. Thử gõ ngắn hơn, không dấu cũng được.', btn('Xóa tìm kiếm', 'sec', href=L('M-BanHang'))), right=POSR, foot=cartbar()), G)
mk('TT-Trong-Don', 'I03 Đơn trong ca, chưa có đơn', ps('ban', 'Đơn trong ca', 'Ca 08/12, chưa có đơn',
 pk([('Số đơn', '0 đơn', 'trong ca này'), ('Doanh thu', '0đ', 'gồm cả phần ghi nợ'), ('Tiền đã thu', '0đ', 'tiền bán cộng thu nợ'), ('Ghi nợ mới', '0đ', 'chưa có')])
 + ecard('receipt', 'Ca này chưa có đơn nào', 'Đơn bán trong ca 08/12 hiện ở đây ngay sau khi lưu.', btn('Bán hàng', 'pri', 'plus', L('M-BanHang-Trong'))), back='M-BanHang'), G)
mk('TT-Trong-NhanHang', 'I04 Nhận hàng, không có phiếu cần làm', ps('nhan', 'Nhận hàng', 'Phiếu đầu mối gửi cho Sạp A1', seg(['Cần làm, 0', 'Đã xong, 14'])
 + ecard('check', 'Không có phiếu nào cần làm', 'Sạp đã nhận hết hàng và nhập đủ giá báo. Phiếu mới của đầu mối sẽ hiện ở đây, kèm thông báo.'), right=BELL), G)
mk('TT-Trong-TonKho', 'I05 Tồn kho, chưa có lô còn hàng', ps('ton', 'Tồn kho', 'Số trên sổ của Sạp A1, cập nhật sau mỗi đơn',
 pk([('Lô còn hàng', '0 lô', '0 sản phẩm'), ('Tồn quá 2 ngày', '0 lô', 'không có'), ('Chưa có giá bán', '0 lô', 'không có')], 3, 17).replace('padding:11px 14px', 'padding:10px 11px')
 + ecard('package', 'Sạp chưa có lô nào còn hàng', 'Tồn kho tăng khi sạp nhận hàng theo phiếu của đầu mối, và giảm theo từng đơn bán.', btn('Xem phiếu nhập hàng', 'sec', 'truck', L('M-NhanHang'))), right=BELL), G)
mk('TT-Trong-KhachNo', 'I06 Khách sỉ, chưa có khách', ps('no', 'Khách sỉ và công nợ', 'Chưa có khách sỉ', srch('Tìm khách', 'Tìm tên hoặc số điện thoại') + seg(['Đang nợ, 0', 'Tất cả, 0'])
 + ecard('users', 'Sạp chưa có khách sỉ', 'Khách sỉ là khách được mua nợ. Thêm khách ở đây, hoặc thêm ngay lúc chọn khách khi bán hàng.', btn('Thêm khách sỉ', 'pri', 'plus', L('M-ThemKhach'))), right=ib('plus', 'Thêm khách sỉ', 'M-ThemKhach') + BELL), G)
mk('TT-Trong-ThongBao', 'I07 Thông báo, chưa có thông báo', ps('them', 'Thông báo', 'Không có thông báo chưa đọc', ecard('bell', 'Chưa có thông báo', 'Phiếu nhập hàng mới, nhắc chốt ca, nhắc nhập giá báo và các lần đầu mối đổi giá sẽ hiện ở đây.'), back='M-Them'), G)
mk('TT-Trong-BaoCao', 'I08 Báo cáo, chưa có số liệu', ps('them', 'Báo cáo của sạp', 'Sạp chỉ thấy số liệu của mình',
 seg(['Ca này', '7 ngày', '30 ngày'], 1) + '<div style="font-size:13px;color:#55635C">02/12 đến 08/12/2026.</div>'
 + pk([('Số đơn', '0 đơn', '0 ca'), ('Doanh thu', '0đ', 'gồm cả ghi nợ'), ('Tiền đã thu', '0đ', 'chưa có'), ('Lợi nhuận của sạp', '0đ', 'chưa có')])
 + ecard('chart', 'Chưa có số liệu trong 7 ngày này', 'Báo cáo có số khi sạp có đơn bán. Thử chọn khoảng thời gian khác.'), back='M-Them'), G)

for _s, _n in (('TT-Trong-NhanHang', '1'), ('TT-Trong-ThongBao', '2')):
    _h, _k = re.subn(r'<span style="position:absolute;top:2px;left:50%%;[^"]*">%s</span>' % _n, '', OUT[_s]['html'])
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
os.chdir('/home/claude/phone')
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
    if bad or '%s' in v: print('CHECK', stem, bad)
links = set(re.findall(r'href="([^"#]+)\.dc\.html"', ''.join(o['html'] for o in OUT.values())))
print('missing links:', sorted(l for l in links if l not in OUT))
print('unreachable:', sorted(s for s in OUT if s not in links))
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
    notes['nhom-%d' % gi] = {'x': 0, 'y': y - 300, 'text': g, 'kind': 'title1', 'maxW': max(len(stems), 3) * (W + 80) - 80}
    y += H + 480
notes['ghi-chu'] = {'x': 9 * (W + 80), 'y': 0, 'w': 520, 'size': 'l', 'text': 'App của nhân viên sạp trên điện thoại màn dọc, khung 390 × 844. Cùng tông màu và cùng quy tắc với bản tablet. Phần giữa màn hình cuộn được, thanh nút dưới cùng luôn hiện. Số liệu và tên trong mẫu là dữ liệu minh họa.'}
canvas = {'v': 3, 'createdOnFiles': {'v': 1, 'at': '2026-12-08T09:10:00Z'}, 'title': 'Mẫu giao diện app sạp trên điện thoại', 'launch': {'view': 'canvas'}, 'pages': [], 'boards': boards, 'order': order, 'notes': notes, 'designSystems': []}
json.dump(canvas, io.open('project/canvas.json', 'w', encoding='utf-8'), ensure_ascii=False)
json.dump(dict(order=ORDER, groups=[(g, s) for g, s in groups], screens=dict((k, dict(title=v['title'], html=v['html'], parent=v['parent'])) for k, v in OUT.items()), css=CSS), io.open('_data.json', 'w', encoding='utf-8'), ensure_ascii=False)
print(len(ORDER), 'screens', [(g, len(s)) for g, s in groups])
