{{-- Không tìm thấy: đường dẫn sai, chứng từ đã xóa, hoặc thuộc vựa ngoài phạm vi (CrmAccess::assertStall trả 404). --}}
@include('errors.layout', [
    'code' => '404',
    'tone' => 'brand',
    'eyebrow' => 'Không tìm thấy',
    'title' => 'Không tìm thấy trang này',
    'description' => 'Đường dẫn có thể bị gõ sai, hoặc chứng từ đã bị xóa hay thuộc vựa nằm ngoài phạm vi của bạn.',
    'actions' => [
        ['label' => 'Về Tổng quan', 'href' => '/', 'primary' => true],
        ['label' => 'Quay lại', 'do' => 'back'],
    ],
])
