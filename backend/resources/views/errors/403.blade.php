{{-- Không có quyền. EnsureCrmAccess gửi kèm lý do theo từng mục (thiếu quyền, chỉ được xem, cần quyền giá vốn). --}}
@php
    $message = isset($exception) ? trim((string) $exception->getMessage()) : '';
    if (in_array($message, ['', 'Forbidden', 'This action is unauthorized.'], true)) {
        $message = 'Tài khoản của bạn chưa được cấp quyền ở mục này. Nếu cần dùng, báo chủ đầu mối cấp thêm quyền.';
    }
@endphp
@include('errors.layout', [
    'code' => '403',
    'tone' => 'caution',
    'eyebrow' => 'Không có quyền truy cập',
    'title' => 'Bạn chưa được cấp quyền vào trang này',
    'description' => $message,
    'note' => 'Quyền của từng tài khoản do chủ đầu mối đặt ở trang Đội ngũ.',
    'actions' => [
        ['label' => 'Về Tổng quan', 'href' => '/', 'primary' => true],
        ['label' => 'Quay lại', 'do' => 'back'],
    ],
])
