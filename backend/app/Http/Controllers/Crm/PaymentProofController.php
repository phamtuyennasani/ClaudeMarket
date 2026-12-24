<?php

namespace App\Http\Controllers\Crm;

use App\Models\PaymentProof;
use App\Services\Crm\CrmAccess;
use App\Services\PaymentProofService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Ảnh chứng minh thanh toán vựa thêm ở app, cho trang Đơn bán và Sổ nợ. CRM chỉ xem. */
class PaymentProofController extends CrmController
{
    public function show(Request $request, PaymentProof $proof): StreamedResponse
    {
        $user = $this->user($request);
        CrmAccess::assertStall($user, $proof->stall_id);
        // Ảnh của đơn theo quyền Đơn bán, ảnh của lần thu nợ theo quyền Khách của vựa.
        abort_unless(CrmAccess::canView($user, $proof->sale_id !== null ? 'sales' : 'customers'), 403);

        return PaymentProofService::response($proof);
    }
}
