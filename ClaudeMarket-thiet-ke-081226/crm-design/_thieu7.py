NT = 'PhieuNhap-ChiTiet-NhanThieu.dc.html'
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
    r = [two(sp, qc), ncc, nhap, B(nhan), kq, gc, dk, act]
    return (r, SHORT) if hl else r
T05B = page('PN-071226-04', 'Sạp C3, gửi 07/12/2026 15:20, sạp nhận 07/12/2026 22:30 bởi Bùi Thanh Sơn', btn('Lịch sử thay đổi', 'sec', 'history', 'N04-LichSuThayDoi.dc.html') + btn('Xác nhận phiếu thiếu hàng', 'pri', 'check', 'H06-XacNhanThieuHang.dc.html'),
 '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;border-radius:12px;background:#FFF4E0;color:#7A4A00"><span style="display:flex;gap:10px;flex:1 1 480px;line-height:1.45"><span style="display:flex;padding-top:2px">' + ic('alert', 18) + '</span><span><span style="font-weight:600">Sạp báo nhận thiếu 2 trên 7 dòng, đang chờ Admin xác nhận.</span> Kiểm tra số thực nhận bên dưới rồi bấm xác nhận để phiếu chuyển sang Đã nhận hàng. Tồn kho của sạp đã tăng theo số thực nhận từ lúc sạp nhận.</span></span>' + btn('Xác nhận phiếu thiếu hàng', 'pri', 'check', 'H06-XacNhanThieuHang.dc.html') + '</div>\n',
 stepper(['Lưu nháp', 'Chờ sạp nhận hàng', 'Nhận thiếu hàng', 'Đã nhận hàng', 'Hoàn tất'], 2),
 kstrip([('Dòng đủ hàng', '5 trên 7 dòng', 'sạp đã tích Đủ'), ('Dòng thiếu', '2 dòng', 'Bắp cải thiếu 50 kg, Xà lách không về'), ('Giá báo', '0 trên 7 dòng', 'hạn nhập 09/12/2026'), ('Giá vốn', '0 trên 7 dòng', 'nhập được sau khi xác nhận hoặc ngay bây giờ')]),
 panel(phead('Hàng trong phiếu', sub='dòng thiếu được tô nền'),
  table(['Sản phẩm', 'Nhà cung cấp', '>SL nhập', '>Thực nhận', 'Kết quả', 'Ghi chú của sạp', 'Đính kèm', ''], [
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
mk(NT, 'Chi tiết phiếu khi sạp nhận thiếu hàng', 'phieu', NCR, T05B, padx='12px')
H06 = modal('Xác nhận phiếu thiếu hàng', table(['Sản phẩm', '>SL nhập', '>Thực nhận', '>Thiếu'], [[two('Bắp cải', 'Ký, HTX Đơn Dương'), '300', '250', neg('50')], [two('Xà lách', 'Thùng 15 kg, Vựa Hai Lúa'), '15', '0', neg('15')]])
 + '<label style="display:flex;align-items:center;gap:8px;font-size:13.5px">' + chk('Xóa dòng Xà lách', True) + 'Xóa dòng Xà lách không về hàng khỏi phiếu</label>'
 + note('Tồn kho và lợi nhuận đầu mối tính theo số thực nhận. Hàng giao bù sau phải tạo phiếu mới.', 'warn'),
 foot('Xác nhận, chuyển sang Đã nhận hàng'), 580, 'PN-071226-04, Sạp C3 nhận lúc 07/12/2026 22:30')
mk('H06-XacNhanThieuHang.dc.html', 'Xác nhận phiếu thiếu hàng', 'phieu', NCR, T05B, padx='12px', overlay=H06)
