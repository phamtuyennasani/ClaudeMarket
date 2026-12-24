<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use App\Models\DebtCollection;
use App\Models\PaymentProof;
use App\Models\Sale;
use App\Services\PaymentProofService;
use App\Services\ProductImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Ảnh chứng minh thanh toán của đơn bán và lần thu nợ: vựa thêm, xem, xóa ảnh chọn nhầm trong ca. */
class PaymentProofController extends ApiController
{
    public function __construct(private readonly PaymentProofService $proofs) {}

    public function storeForSale(Request $request, int $sale): JsonResponse
    {
        $model = Sale::query()->where('stall_id', $this->stall($request)->id)->find($sale);
        if ($model === null) {
            throw new DomainException('Không tìm thấy đơn này.', 'SALE_NOT_FOUND', 404);
        }

        return $this->store($request, $model);
    }

    public function storeForCollection(Request $request, int $collection): JsonResponse
    {
        $model = DebtCollection::query()->where('stall_id', $this->stall($request)->id)->find($collection);
        if ($model === null) {
            throw new DomainException('Không tìm thấy lần thu nợ này.', 'COLLECTION_NOT_FOUND', 404);
        }

        return $this->store($request, $model);
    }

    public function show(Request $request, int $proof): StreamedResponse
    {
        return PaymentProofService::response($this->find($request, $proof));
    }

    public function destroy(Request $request, int $proof): JsonResponse
    {
        $this->proofs->remove($this->user($request), $this->find($request, $proof));

        return response()->json(['message' => 'Đã xóa.']);
    }

    /** Một ảnh mỗi lần gửi (multipart, ô `image`). Ảnh được thu nhỏ trước khi lưu. */
    private function store(Request $request, Sale|DebtCollection $document): JsonResponse
    {
        $maxKb = (int) config('market.media.payment_proof_max_kb');
        $request->validate(
            ['image' => ['required', 'file', 'mimetypes:'.ProductImage::MIMES, 'max:'.$maxKb]],
            [
                'image.max' => 'Ảnh tối đa '.intdiv($maxKb, 1024).' MB.',
                'image.mimetypes' => 'Ảnh phải là JPG, PNG hoặc WebP.',
            ],
            ['image' => 'ảnh'],
        );
        /** @var UploadedFile $file */
        $file = $request->file('image');

        $proof = $this->proofs->add($this->stall($request), $this->user($request), $document, $file);

        return response()->json(['data' => Present::paymentProof($proof->load(['uploader', 'shift']))], 201);
    }

    private function find(Request $request, int $id): PaymentProof
    {
        $proof = PaymentProof::query()->where('stall_id', $this->stall($request)->id)->with('shift')->find($id);

        if ($proof === null) {
            throw new DomainException('Không tìm thấy ảnh này.', 'PROOF_NOT_FOUND', 404);
        }

        return $proof;
    }
}
