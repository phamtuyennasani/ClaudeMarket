<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\BankTransferService;
use App\Support\SepayWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * `POST /api/webhooks/sepay`: SePay báo một giao dịch ngân hàng (https://developer.sepay.vn,
 * mục Webhooks). Xác thực bằng khóa tạo ở CRM, trang Chuyển khoản ({@see SepayWebhook}).
 *
 * SePay chỉ coi là đã nhận khi trả 200 kèm đúng `{"success": true}`; mọi câu trả lời khác thì
 * SePay gửi lại theo lịch. Giao dịch đã ghi mà gửi lại vẫn trả thành công, không ghi lần hai.
 *
 * Nút gửi thử và chế độ thử của SePay gửi `id` bằng 0: vẫn nhận và ghi là giao dịch thử, để thương
 * lái biết webhook đã thông ({@see BankTransferService::record()}).
 */
class SepayWebhookController extends Controller
{
    public function __invoke(Request $request, BankTransferService $transfers): JsonResponse
    {
        if (! SepayWebhook::verify($request)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $payload = $request->all();
        $validator = Validator::make($payload, [
            'id' => ['required', 'integer'],
            'transferAmount' => ['required', 'integer', 'min:0'],
            'transferType' => ['nullable', 'string', 'in:in,out'],
            'content' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'code' => ['nullable', 'string', 'max:255'],
            'gateway' => ['nullable', 'string', 'max:255'],
            'accountNumber' => ['nullable', 'string', 'max:255'],
            'subAccount' => ['nullable', 'string', 'max:255'],
            'referenceCode' => ['nullable', 'string', 'max:255'],
            'transactionDate' => ['nullable', 'string', 'max:40'],
        ]);

        if ($validator->fails()) {
            // Chỉ ghi trường nào sai, không ghi nội dung giao dịch.
            Log::warning('Webhook SePay bị từ chối', ['errors' => $validator->errors()->toArray()]);

            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $test = (int) $payload['id'] < 1 || str_starts_with((string) $request->userAgent(), 'SePay-Testmode');
        $transfers->record($payload, $test);

        return response()->json(['success' => true]);
    }
}
