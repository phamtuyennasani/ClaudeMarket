{{--
    Máy chủ không trả lời (502, 504). Laravel không tự trả trang này: lệnh `php artisan market:error-pages`
    dựng nó thành public_html/errors/502.html để nginx trả khi PHP-FPM ngừng hay quá tải
    (error_page 502 504 /errors/502.html;). Sửa tệp này thì chạy lại lệnh, test ErrorPagesTest kiểm hai bản khớp nhau.
--}}
@include('errors.layout', [
    'code' => '502',
    'tone' => 'danger',
    'eyebrow' => 'Máy chủ tạm gián đoạn',
    'title' => 'Máy chủ chưa trả lời được',
    'description' => 'Hệ thống đang khởi động lại hoặc quá tải. Thường chỉ mất vài chục giây, trang sẽ tự thử lại.',
    'retry' => 20,
    'actions' => [
        ['label' => 'Thử lại ngay', 'do' => 'reload', 'primary' => true],
    ],
])
