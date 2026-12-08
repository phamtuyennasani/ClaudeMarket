import io, re

def cut(path):
    v = io.open(path, encoding='utf-8').read()
    return v[v.index('<main'):v.index('</main>') + 7]

COLORS = [('#D1D5DB', '#CBD6D0'), ('#374151', '#3A4741'), ('#111827', '#14201A'), ('#E9F7F0', '#E6F4EC'), ('#E5E7EB', '#DFE6E2'),
          ('#F3F4F6', '#EEF2F0'), ('#4B5563', '#3A4741'), ('rgba(17,24,39,.12)', 'rgba(16,41,31,.16)'), ('#F6FBF8', '#F1F8F4'),
          ('border-radius:10px;padding:2px 10px', 'border-radius:6px;padding:2px 8px'), ('border-radius:10px;padding:2px 8px', 'border-radius:6px;padding:2px 8px'),
          ('border-radius:10px;padding:1px 8px', 'border-radius:6px;padding:1px 8px'), ('width:36px;height:36px', 'width:32px;height:32px')]
def common(m):
    for a, b in COLORS:
        m = m.replace(a, b)
    return m
def once(m, old, new):
    assert m.count(old) == 1, (old[:70], m.count(old))
    return m.replace(old, new)

# ---------- danh sach
m = cut('project/PhieuNhap-DanhSach.dc.html')
m, n = re.subn(r'<button style="height:36px;padding:0 16px;display:flex;align-items:center;gap:8px;border:0;border-radius:8px;background:#0D8558;color:#fff;font-weight:500"><svg.*?</svg>Tạo phiếu</button>\n', '', m, flags=re.S)
assert n == 1
a = m.index('<div style="display:flex;flex-wrap:wrap;gap:8px">\n<button style="height:36px;padding:0 14px;border:1px solid #0D8558;border-radius:18px')
b = m.index('</div>', a) + len('</div>\n')
m = m[:a] + m[b:]
def tab(name, count, on=False):
    c = 'font-weight:600;color:#0B6B47;box-shadow:inset 0 -2px 0 #0D8558' if on else 'font-weight:500;color:#55635C'
    k = 'background:#E6F4EC;color:#0B6B47' if on else 'background:#EEF2F0;color:#3A4741'
    return '<button style="height:44px;padding:0 10px;border:0;background:transparent;display:flex;align-items:center;gap:8px;font-size:13.5px;%s">%s<span style="font-size:11px;font-weight:600;border-radius:9px;padding:1px 7px;%s">%d</span></button>' % (c, name, k, count)
tabs = '<div style="display:flex;flex-wrap:wrap;gap:4px;padding:0 10px;border-bottom:1px solid #EDF1EF">\n' + '\n'.join([tab('Tất cả', 24, True), tab('Lưu nháp', 2), tab('Chờ sạp nhận hàng', 3), tab('Nhận thiếu hàng', 1), tab('Đã nhận hàng', 6), tab('Hoàn tất', 11), tab('Hủy', 1)]) + '\n</div>\n'
sec = '<section style="background:#fff;border:1px solid #DFE6E2;border-radius:12px">\n'
m = once(m, sec, sec + tabs)
m, n = re.subn(r'<td>Sạp (\w\d)</td>', lambda x: '<td><span style="display:flex;align-items:center;gap:8px"><span style="width:26px;height:26px;border-radius:7px;background:#E6F4EC;color:#0B6B47;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;flex:none">%s</span>Sạp %s</span></td>' % (x.group(1), x.group(1)), m)
assert n == 8, n
m = once(m, '<div style="color:#55635C;margin-top:4px">24 phiếu từ 02/12 đến 08/12/2026</div>', '<div style="font-size:13px;color:#55635C">24 phiếu từ 02/12 đến 08/12/2026</div>')
io.open('_list2_main.html', 'w', encoding='utf-8').write(common(m))

# ---------- chi tiet
d = cut('project/PhieuNhap-ChiTiet.dc.html')
d = once(d, '<div style="font-size:13px;color:#55635C"><a href="PhieuNhap-DanhSach.dc.html">Phiếu nhập hàng</a> / PN-071226-03</div>\n', '')
d = once(d, 'Ca ngày 07/12 · thiếu 1 dòng, đã xác nhận', 'Ca ngày 07/12, thiếu 1 dòng đã xác nhận')
d = once(d, '<div style="display:flex;flex-wrap:wrap;gap:16px">\n<div style="flex:1 1 200px;background:#fff;border:1px solid #DFE6E2;border-radius:12px;padding:14px 20px">',
         '<div style="display:flex;flex-wrap:wrap;gap:1px;background:#E6ECE8;border:1px solid #DFE6E2;border-radius:12px;overflow:hidden">\n<div style="flex:1 1 200px;background:#fff;border:1px solid #DFE6E2;border-radius:12px;padding:14px 20px">')
assert d.count('flex:1 1 200px;background:#fff;border:1px solid #DFE6E2;border-radius:12px;padding:14px 20px') == 4
d = d.replace('flex:1 1 200px;background:#fff;border:1px solid #DFE6E2;border-radius:12px;padding:14px 20px', 'flex:1 1 200px;background:#fff;padding:14px 20px')
d = once(d, 'background:#F0FDFA;border:1px solid #99E6DA;border-radius:10px;padding:2px 10px">Đã nhận hàng', 'background:#F0FDFA;border-radius:10px;padding:2px 10px">Đã nhận hàng')
io.open('_detail2_main.html', 'w', encoding='utf-8').write(common(d))
print('ok', len(m), len(d), '·' in common(m), '·' in common(d))
