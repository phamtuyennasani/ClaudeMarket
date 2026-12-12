{{-- Lỗi máy chủ chưa có trang riêng (501, 504...). --}}
@include('errors.layout', [
    'code' => isset($exception) && method_exists($exception, 'getStatusCode') ? (string) $exception->getStatusCode() : '500',
    'tone' => 'danger',
    'eyebrow' => 'Lỗi máy chủ',
    'title' => 'Hệ thống gặp lỗi khi mở trang này',
    'description' => 'Lỗi đã được ghi lại để kiểm tra. Thử tải lại trang sau ít phút.',
    'note' => 'Vẫn lỗi thì báo đơn vị cài đặt hệ thống, kèm mã lỗi và thời điểm ở cuối trang.',
    'actions' => [
        ['label' => 'Tải lại trang', 'do' => 'reload', 'primary' => true],
        ['label' => 'Về Tổng quan', 'href' => '/'],
    ],
])
