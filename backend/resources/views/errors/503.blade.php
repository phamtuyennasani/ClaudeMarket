{{-- Đang bảo trì: lúc triển khai bản mới (`php artisan down --retry=15` trong deploy/vps/app-clawfree-deploy). --}}
@php
    $wait = isset($exception) && method_exists($exception, 'getHeaders') ? (int) ($exception->getHeaders()['Retry-After'] ?? 0) : 0;
@endphp
@include('errors.layout', [
    'code' => '503',
    'tone' => 'info',
    'eyebrow' => 'Đang cập nhật',
    'title' => 'Hệ thống đang cài bản mới',
    'description' => 'Việc cập nhật thường xong trong khoảng một phút. Dữ liệu vẫn giữ nguyên, trang sẽ tự tải lại.',
    'retry' => $wait > 0 ? $wait : 15,
    'actions' => [
        ['label' => 'Tải lại ngay', 'do' => 'reload', 'primary' => true],
    ],
])
