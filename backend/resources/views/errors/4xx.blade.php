{{-- Lỗi phía yêu cầu chưa có trang riêng (400, 405, 410, 413...). --}}
@include('errors.layout', [
    'code' => isset($exception) && method_exists($exception, 'getStatusCode') ? (string) $exception->getStatusCode() : '400',
    'tone' => 'brand',
    'eyebrow' => 'Không mở được trang',
    'title' => 'Không mở được trang này',
    'description' => 'Yêu cầu không hợp lệ hoặc đường dẫn không đúng. Quay lại trang trước rồi thử lại.',
    'actions' => [
        ['label' => 'Về Tổng quan', 'href' => '/', 'primary' => true],
        ['label' => 'Quay lại', 'do' => 'back'],
    ],
])
