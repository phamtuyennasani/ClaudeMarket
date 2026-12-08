import io, json
# Chay sau screens4.py: chia bang thiet ke thanh cac trang theo nhom chuc nang,
# hang tren la trang, ngan keo va hop thoai dat ngay duoi trang mo ra chung.
c = json.load(io.open('project/canvas.json', encoding='utf-8'))
old = c['boards']
PAGES = [
 ('tong-quan', 'Tổng quan và đăng nhập', [('DangNhap.dc.html', 'T01', []), ('Main.dc.html', 'T02', ['Main-TimKiem.dc.html', 'Main-ThongBao.dc.html', 'Main-TaoMoi.dc.html'])]),
 ('nhap-hang', 'Nhập hàng', [('PhieuNhap-DanhSach.dc.html', 'T03', ['H07-HoanTatPhieu.dc.html', 'H08-HuyPhieu.dc.html']), ('PhieuNhap-Tao.dc.html', 'T04', []), ('PhieuNhap-Sua.dc.html', 'T04', []),
   ('PhieuNhap-ChiTiet-ChoNhan.dc.html', 'T05 khi chờ sạp nhận', ['H14-NhanHangThay.dc.html']), ('PhieuNhap-ChiTiet-NhanThieu.dc.html', 'T05 khi sạp nhận thiếu', ['H06-XacNhanThieuHang.dc.html']),
   ('PhieuNhap-ChiTiet.dc.html', 'T05', ['N04-LichSuThayDoi.dc.html', 'H13-XemAnhVideo.dc.html']), ('PhieuNhap-ChiTiet-HoanTat.dc.html', 'T05 khi đã hoàn tất', []), ('PhieuNhap-ChiTiet-Huy.dc.html', 'T05 khi đã hủy', [])]),
 ('kho', 'Kho', [('TonKho.dc.html', 'T06', ['N01-ChiTietLo.dc.html']), ('TonKho-DaChot.dc.html', 'T06', []), ('DieuChinhTon.dc.html', 'T07', ['H05-TaoDieuChinhTon.dc.html'])]),
 ('hoat-dong-sap', 'Hoạt động của sạp', [('DonBan.dc.html', 'T08', ['N02-ChiTietDon.dc.html']), ('TraHang.dc.html', 'T09', []), ('Ca.dc.html', 'T10', ['H11-ChotCaThay.dc.html']), ('Ca-ChiTiet.dc.html', 'T11', [])]),
 ('cong-no', 'Công nợ', [('CongNoKhach.dc.html', 'T12', ['H18-KhachSi.dc.html', 'H18-KhachSi-Sua.dc.html']), ('SoNoKhach.dc.html', 'T13', []), ('CongNoNCC.dc.html', 'T14', ['H09-DanhDauDaTra.dc.html']), ('CongNoNCC-DaTra.dc.html', 'T14, thẻ Đã trả', ['H10-BoDanhDauDaTra.dc.html'])]),
 ('bao-cao', 'Báo cáo', [('BC-LoiNhuanDauMoi.dc.html', 'T15', []), ('BC-DoanhThuSap.dc.html', 'T16', []), ('BC-LoiNhuanLo.dc.html', 'T17', []), ('BC-HaoHut.dc.html', 'T18', [])]),
 ('danh-muc', 'Danh mục', [('DM-Sap.dc.html', 'T19', ['H01-ThemSap.dc.html', 'H15-NgungSap.dc.html']), ('DM-NhanVien.dc.html', 'T20', ['H02-ThemNhanVien.dc.html', 'H03-DatLaiMatKhau.dc.html', 'H16-KhoaNhanVien.dc.html']),
                           ('DM-SanPham.dc.html', 'T21', ['N03-SuaSanPham.dc.html']), ('DM-NhaCungCap.dc.html', 'T22', ['H04-ThemNhaCungCap.dc.html'])]),
 ('he-thong', 'Hệ thống', [('ThongBao.dc.html', 'T23', ['H12-SoanThongBao.dc.html']), ('ThongBao-DaGui.dc.html', 'T23', []), ('NhatKy.dc.html', 'T24', []), ('CaiDat.dc.html', 'T25', ['H17-DoiMatKhauAdmin.dc.html', 'XacNhan-DanhSach.dc.html']),
   ('NV-DauMoi.dc.html', 'T26', ['H19-ThemNVDauMoi.dc.html', 'H20-DatLaiMatKhauNVDauMoi.dc.html', 'H21-KhoaNVDauMoi.dc.html']), ('NV-PhanQuyen.dc.html', 'T27', []), ('NV-GocNhin.dc.html', 'T28', [])]),
 ('trang-thai', 'Trạng thái chung của mọi trang', [('TT-KhongCoKetQua.dc.html', '', []), ('TT-ChuaCoDuLieu.dc.html', '', []), ('TT-DangTai.dc.html', '', []), ('TT-LoiTaiDuLieu.dc.html', '', []), ('TT-LoiNhapLieu.dc.html', '', []), ('TT-LoiHopThoai.dc.html', '', []), ('TT-KhongCoQuyen.dc.html', '', [])]),
]
boards, order, notes = {}, [], {}
# Mot mat phang duy nhat: hai cot nhom, moi nhom la mot dai gom hang trang va hang ngan keo, hop thoai.
WA = max(max(len(cols), sum(len(k) for f, cd, k in cols)) for pid, pname, cols in PAGES[:4]) * 1520 - 80
COLS = [(0, PAGES[:4]), (WA + 900, PAGES[4:])]
for x0, groups in COLS:
    y = 0
    for pid, pname, cols in groups:
        kids = [(k, code) for fn, code, ks in cols for k in ks]
        notes['t-' + pid] = {'x': x0, 'y': y - 300, 'text': pname, 'kind': 'title1', 'maxW': max(len(cols), len(kids)) * 1520 - 80}
        for i, (fn, code, ks) in enumerate(cols):
            b = dict(old[fn]); b.pop('page', None); b.update(x=x0 + i * 1520, y=y)
            boards[fn] = b; order.append(fn)
        bottom = y + max(old[fn]['h'] for fn, code, ks in cols)
        if kids:
            y2 = bottom + 440
            if len(kids) >= 2:
                notes['k-' + pid] = {'x': x0, 'y': y2 - 290, 'text': 'Ngăn kéo và hộp thoại của nhóm ' + pname, 'kind': 'title1', 'size': 'l', 'color': 'gray', 'maxW': len(kids) * 1520 - 80}
            for i, (k, code) in enumerate(kids):
                kb = dict(old[k]); kb.pop('page', None); t = kb['title'].split(', mở từ')[0]
                kb.update(x=x0 + i * 1520, y=y2, title=(t if t.startswith('Danh sách') else '%s, mở từ %s' % (t, code)))
                boards[k] = kb; order.append(k)
            bottom = y2 + max(old[k]['h'] for k, code in kids)
        y = bottom + 800
notes['ghi-chu'] = {'x': 3040, 'y': 0, 'w': 560, 'size': 'l',
 'text': 'Mỗi nhóm chức năng là một dải: hàng trên là các trang của CRM (mã T), hàng dưới là ngăn kéo (mã N) và hộp thoại (mã H) của nhóm đó, tên có ghi mở từ trang nào. Cột trái: Tổng quan và đăng nhập, Nhập hàng, Kho, Hoạt động của sạp. Cột phải: Công nợ, Báo cáo, Danh mục, Hệ thống. Số liệu và tên trong mẫu là dữ liệu minh họa.'}
assert set(boards) == set(old), set(old) ^ set(boards)
c.update(pages=[], boards=boards, order=order, notes=notes, launch={'view': 'canvas'})
json.dump(c, io.open('project/canvas.json', 'w', encoding='utf-8'), ensure_ascii=False)
for v in boards.values(): v['page'] = ''
# kiem tra khong khung nao de len khung khac trong cung trang
bs = list(boards.items())
for i in range(len(bs)):
    for j in range(i + 1, len(bs)):
        a, b = bs[i][1], bs[j][1]
        if a['page'] == b['page'] and a['x'] < b['x'] + b['w'] and b['x'] < a['x'] + a['w'] and a['y'] < b['y'] + b['h'] and b['y'] < a['y'] + a['h']:
            print('OVERLAP', bs[i][0], bs[j][0])
print('size', max(v['x']+v['w'] for v in boards.values()), max(v['y']+v['h'] for v in boards.values()))
print({k: (v['x'], v['y']) for k, v in notes.items()})
