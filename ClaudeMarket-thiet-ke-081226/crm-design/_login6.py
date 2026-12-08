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
    return '<div style="display:flex;flex-direction:column;gap:6px"><label for="%s" style="font-size:13.5px;font-weight:500;color:#3A4741">%s</label><div style="display:flex;align-items:center;gap:10px;height:46px;box-sizing:border-box;border-radius:10px;padding:0 6px 0 12px;background:#fff;color:#6B7872;%s">%s%s</div></div>' % (fid, label, bd, ic(icon, 18), inner)
LIN = 'flex:1;min-width:0;height:40px;border:0;outline:none;background:transparent;font-size:15px;color:#14201A'
CARD = 'position:absolute;box-sizing:border-box;border-radius:16px;background:#fff;color:#14201A;box-shadow:0 20px 50px rgba(4,36,24,.30)'
def pv(icon, tint, ink, text, n):
    return '<div style="display:flex;align-items:center;gap:10px;padding:7px 0;border-top:1px solid #EDF1EF"><span style="width:28px;height:28px;border-radius:8px;background:%s;color:%s;display:flex;align-items:center;justify-content:center;flex:none">%s</span><span style="flex:1;font-size:13px">%s</span><span style="font-size:14px;font-weight:600">%s</span></div>' % (tint, ink, ic(icon, 14), text, n)
LOGIN = ('<div style="min-height:100vh;display:flex;flex-wrap:wrap;background:#fff">'
 '<div style="flex:1 1 480px;min-height:100vh;box-sizing:border-box;display:flex;flex-direction:column;justify-content:space-between;gap:32px;padding:36px 56px">'
 '<div style="display:flex;align-items:center;gap:10px"><span style="width:38px;height:38px;border-radius:11px;background:#0D8558;color:#fff;display:flex;align-items:center;justify-content:center">@@i:leaf:20@@</span><span style="line-height:1.25"><span style="display:block;font-size:16px;font-weight:600">Đầu mối rau củ</span><span style="display:block;font-size:12.5px;color:#55635C">Hệ thống quản trị</span></span></div>'
 '<div style="width:100%;max-width:400px;align-self:center;display:flex;flex-direction:column;gap:20px">'
 '<div><h1 style="margin:0;font-size:32px;font-weight:600;letter-spacing:-.02em;line-height:1.2">Đăng nhập</h1><div style="font-size:15px;color:#55635C;margin-top:6px">Trang quản trị dành cho chủ đầu mối</div></div>'
 + lfield('sdt', 'Số điện thoại', 'phone', '<input id="sdt" type="tel" value="0903 555 001" style="%s">' % LIN, True)
 + lfield('mk', 'Mật khẩu', 'lock', '<input id="mk" type="password" value="matkhau2026" style="%s"><button aria-label="Hiện mật khẩu" style="width:36px;height:36px;border:0;border-radius:8px;background:transparent;color:#55635C;display:flex;align-items:center;justify-content:center;flex:none">%s</button>' % (LIN, ic('eye', 18)))
 + '<label style="display:flex;align-items:center;gap:8px;font-size:14px;color:#3A4741"><input type="checkbox" checked="checked" style="width:16px;height:16px;accent-color:#0D8558;margin:0">Ghi nhớ đăng nhập trên máy này</label>'
 '<button style="height:48px;border:0;border-radius:10px;background:#0D8558;color:#fff;font-size:15.5px;font-weight:600;box-shadow:0 8px 20px rgba(13,133,88,.28)">Đăng nhập</button>'
 '<div style="display:flex;gap:10px;padding:12px 14px;border-radius:10px;background:#F1F8F4;color:#2F4A3D;font-size:13px;line-height:1.45"><span style="display:flex;padding-top:1px;color:#0D8558">@@i:tablet:18@@</span><span>Nhân viên sạp đăng nhập trên ứng dụng iPad hoặc điện thoại, không dùng trang này.</span></div>'
 '</div>'
 '<div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;font-size:12.5px;color:#55635C"><span>Quên mật khẩu thì liên hệ đơn vị cài đặt hệ thống.</span><span>Phiên bản 1.0</span></div>'
 '</div>'
 '<div style="flex:1.2 1 560px;min-height:100vh;box-sizing:border-box;position:relative;overflow:hidden;background:#0B6B47;color:#fff;display:flex;flex-direction:column;justify-content:center;gap:36px;padding:56px 64px">'
 '<span aria-hidden="true" style="position:absolute;width:560px;height:560px;border-radius:280px;background:#0D8558;right:-190px;top:-220px"></span>'
 '<span aria-hidden="true" style="position:absolute;width:440px;height:440px;border-radius:220px;background:#095C3C;left:-170px;bottom:-230px"></span>'
 '<div style="position:relative;max-width:520px"><div style="font-size:30px;font-weight:600;letter-spacing:-.02em;line-height:1.25">Nắm tình hình đầu mối và các sạp ngay khi mở máy</div><div style="font-size:15px;line-height:1.55;margin-top:12px;color:#E3F4EB">Phiếu nhập hàng, tồn kho theo lô, công nợ và lợi nhuận được cập nhật theo từng ca bán của sạp.</div></div>'
 '<div aria-hidden="true" style="position:relative;width:560px;max-width:100%;height:480px">'
 '<div style="' + CARD + ';left:0;top:70px;width:500px;padding:20px 20px 0"><div style="font-size:13px;color:#55635C">Doanh thu các sạp, 14 ngày</div><div style="display:flex;align-items:center;gap:10px;margin-top:4px"><span style="font-size:26px;font-weight:600;letter-spacing:-.01em">1,32 tỷ</span><span style="font-size:12px;font-weight:600;border-radius:6px;padding:1px 6px;background:#E6F4EC;color:#0B6B47">▲ 5,2%</span></div>'
 '<svg viewBox="0 0 460 150" preserveAspectRatio="none" style="display:block;width:100%;height:150px;margin-top:10px"><path d="' + LINE + ' L460 150 L0 150 Z" fill="#0D8558" fill-opacity=".10"/><path d="' + LINE + '" fill="none" stroke="#0D8558" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round"/></svg></div>'
 '<div style="' + CARD + ';left:350px;top:0;width:210px;padding:14px 16px"><div style="font-size:12px;color:#55635C">Lợi nhuận đầu mối</div><div style="display:flex;align-items:flex-end;justify-content:space-between;gap:8px;margin-top:2px"><span style="font-size:20px;font-weight:600">38,4 triệu</span><svg width="80" height="30" viewBox="0 0 80 30"><path d="' + SPK + '" fill="none" stroke="#6D3FD6" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg></div><div style="font-size:12px;color:#55635C;margin-top:4px">7 ngày qua</div></div>'
 '<div style="' + CARD + ';left:250px;top:300px;width:310px;padding:14px 16px 8px"><div style="display:flex;justify-content:space-between;align-items:center;padding-bottom:8px"><span style="font-size:13.5px;font-weight:600">Việc cần xử lý</span><span style="font-size:12px;font-weight:600;border-radius:6px;padding:1px 8px;background:#FFEFE2;color:#9A3412">8 việc</span></div>'
 + pv('truck', '#E7EFFE', '#1D4ED8', 'Phiếu chờ sạp nhận hàng', 3) + pv('tag', '#E6F4EC', '#0B6B47', 'Phiếu chờ nhập giá vốn', 2) + pv('store', '#FFEFE2', '#C2410C', 'Sạp chưa chốt ca', 1)
 + '</div></div>'
 '<div style="position:relative;font-size:12.5px;color:#E3F4EB">Hình trên là số liệu minh họa.</div>'
 '</div></div>')
mk('DangNhap.dc.html', 'Đăng nhập', '', '', LOGIN, 900, bare=True)

