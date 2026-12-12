{{-- Gửi quá nhiều lệnh trong thời gian ngắn (giới hạn tần suất ở AppServiceProvider và GuestFloodGuard). --}}
@php
    $wait = isset($exception) && method_exists($exception, 'getHeaders') ? (int) ($exception->getHeaders()['Retry-After'] ?? 0) : 0;
@endphp
@include('errors.layout', [
    'code' => '429',
    'tone' => 'caution',
    'eyebrow' => 'Quá nhiều yêu cầu',
    'title' => 'Bạn đang thao tác hơi nhanh',
    'description' => 'Hệ thống tạm dừng nhận lệnh từ tài khoản hoặc máy này một lúc để chống quá tải. Chờ một chút rồi thử lại.',
    'retry' => $wait > 0 ? $wait : 30,
    'actions' => [
        ['label' => 'Thử lại ngay', 'do' => 'reload', 'primary' => true],
        ['label' => 'Về Tổng quan', 'href' => '/'],
    ],
])
