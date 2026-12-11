<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReceiptStatus;
use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\ReceiptLineMedia;
use App\Services\AppContext;
use App\Services\LotStats;
use App\Services\ReceiptService;
use App\Support\MarketSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceiptController extends ApiController
{
    public function __construct(
        private readonly ReceiptService $receipts,
        private readonly LotStats $lotStats,
    ) {}

    /** Thẻ "Cần làm" (tab=todo) và "Đã xong" (tab=done) của màn Nhận hàng. */
    public function index(Request $request): JsonResponse
    {
        $stall = $this->stall($request);
        $todoIds = AppContext::todoReceipts($stall)->pluck('id');
        // Sạp không thấy phiếu nháp và phiếu đã hủy.
        $base = Receipt::query()
            ->where('stall_id', $stall->id)
            ->whereNotIn('status', [ReceiptStatus::Draft, ReceiptStatus::Cancelled]);
        $doneCount = (clone $base)->whereNotIn('id', $todoIds)->count();

        $query = $request->string('tab')->toString() === 'done'
            ? $base->whereNotIn('id', $todoIds)->orderByDesc('received_at')->orderByDesc('id')
            : $base->whereIn('id', $todoIds)->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ReceiptStatus::Waiting->value])->orderByDesc('id');

        $page = $query->with(['lines', 'lots'])->paginate($this->perPage($request));

        return response()->json([
            'counts' => ['todo' => $todoIds->count(), 'done' => $doneCount],
            'data' => collect($page->items())->map(fn (Receipt $r): array => Present::receipt($r))->all(),
            'meta' => Present::meta($page),
        ]);
    }

    public function show(Request $request, int $receipt): JsonResponse
    {
        $model = $this->find($request, $receipt);

        return response()->json(['data' => self::withSuggestedPrices($model, Present::receipt($model, detail: true))]);
    }

    /**
     * Phiếu chờ nhận: gợi ý giá bán mặc định của từng dòng từ lô gần nhất của cùng sản phẩm,
     * cùng quy cách tại sạp (`suggested_default_sale_price`). Dùng cho chi tiết phiếu và bản
     * chụp lúc mất mạng.
     *
     * @param  array<string, mixed>  $data  Kết quả `Present::receipt($model, detail: true)`.
     * @return array<string, mixed>
     */
    public static function withSuggestedPrices(Receipt $model, array $data): array
    {
        if ($model->status !== ReceiptStatus::Waiting) {
            return $data;
        }

        $latest = Lot::query()
            ->where('stall_id', $model->stall_id)
            ->whereIn('product_id', $model->lines->pluck('product_id'))
            ->whereNotNull('default_sale_price')
            ->orderByDesc('received_at')
            ->get()
            ->unique('product_id')
            ->keyBy('product_id');

        foreach ($data['lines'] as $i => $line) {
            $lot = $latest->get($line['product_id']);
            $data['lines'][$i]['suggested_default_sale_price'] = $line['default_sale_price']
                ?? ($lot !== null && $lot->packaging_id === $line['packaging']['id'] ? $lot->default_sale_price : null);
        }

        return $data;
    }

    public function receive(Request $request, int $receipt): JsonResponse
    {
        /** @var array{lines: array<int, array{line_id: int, received_qty: int|float|string, default_sale_price?: int|null, note?: string|null}>, revision?: int|string|null} $data */
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.received_qty' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'lines.*.default_sale_price' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
            'revision' => ['nullable', 'integer', 'min:0'],
        ]);

        $this->receipts->receive(
            $this->stall($request),
            $this->user($request),
            $receipt,
            $data['lines'],
            isset($data['revision']) ? (int) $data['revision'] : null,
        );

        return response()->json(['data' => Present::receipt($this->find($request, $receipt), detail: true)]);
    }

    /** Màn Nhập giá báo: mỗi dòng kèm thực nhận, đã bán và giá bán bình quân để sạp cân nhắc. */
    public function baoPrices(Request $request, int $receipt): JsonResponse
    {
        $model = $this->find($request, $receipt);
        $data = Present::receipt($model, detail: true);
        $lots = $model->lots->keyBy('id');
        $stats = $this->lotStats->forLots($lots->keys()->all());

        foreach ($data['lines'] as $i => $line) {
            $lot = $line['lot_id'] === null ? null : $lots->get($line['lot_id']);
            $data['lines'][$i]['stats'] = $lot === null ? null : $this->lotStats->summarize($lot, $stats[$lot->id]);
        }

        $data['can_edit'] = in_array($model->status, [ReceiptStatus::Short, ReceiptStatus::Received], true);

        return response()->json(['data' => $data]);
    }

    public function saveBaoPrices(Request $request, int $receipt): JsonResponse
    {
        /** @var array{lines: array<int, array{line_id: int, bao_price: int}>} $data */
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.bao_price' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ]);

        $this->receipts->saveBaoPrices($this->stall($request), $this->user($request), $receipt, $data['lines']);

        return $this->baoPrices($request, $receipt);
    }

    /**
     * Ảnh hoặc video kèm một dòng khi kiểm hàng, không bắt buộc. Mỗi dòng nhiều ảnh và tối đa một video;
     * dung lượng video theo ô "Dung lượng video tối đa" ở trang Cài đặt của CRM.
     */
    public function storeMedia(Request $request, int $receipt, int $line): JsonResponse
    {
        $model = $this->find($request, $receipt);

        /** @var ReceiptLine|null $lineModel */
        $lineModel = $model->lines->firstWhere('id', $line);

        if ($lineModel === null) {
            throw new DomainException('Không tìm thấy dòng này trên phiếu.', 'RECEIPT_LINE_NOT_FOUND', 404);
        }

        if (in_array($model->status, [ReceiptStatus::Completed, ReceiptStatus::Cancelled], true)) {
            throw DomainException::conflict('Phiếu đã đóng nên không thêm ảnh hoặc video được.', 'RECEIPT_CLOSED');
        }

        $request->validate([
            'file' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,image/heic,video/mp4,video/quicktime,video/webm'],
        ]);

        $file = $request->file('file');
        $isVideo = str_starts_with((string) $file->getMimeType(), 'video/');
        $maxMb = $isVideo
            ? MarketSettings::int('video_max_mb')
            : intdiv((int) config('market.media.image_max_kb'), 1024);

        if ($file->getSize() > $maxMb * 1024 * 1024) {
            throw DomainException::invalid(
                sprintf($isVideo ? 'Video tối đa %d MB.' : 'Ảnh tối đa %d MB.', $maxMb),
                'MEDIA_TOO_LARGE',
                ['max_mb' => $maxMb],
            );
        }

        $disk = (string) config('market.media.disk', 'local');
        $uploader = $this->user($request);

        // Khóa dòng để hai lần tải cùng lúc không cùng lọt qua bước kiểm "đã có video".
        $media = DB::transaction(function () use ($model, $lineModel, $file, $isVideo, $disk, $uploader): ReceiptLineMedia {
            ReceiptLine::query()->whereKey($lineModel->id)->lockForUpdate()->first();

            if ($isVideo && ReceiptLineMedia::query()->where('receipt_line_id', $lineModel->id)->where('type', 'video')->exists()) {
                throw DomainException::conflict(
                    'Dòng này đã có một video. Xóa video cũ rồi mới tải video khác.',
                    'MEDIA_VIDEO_LIMIT',
                );
            }

            $maxImages = max(1, (int) config('market.media.max_images_per_line', 30));
            if (! $isVideo && ReceiptLineMedia::query()->where('receipt_line_id', $lineModel->id)->where('type', 'image')->count() >= $maxImages) {
                throw DomainException::conflict(
                    sprintf('Dòng này đã đủ %d ảnh. Xóa bớt ảnh cũ rồi mới thêm ảnh khác.', $maxImages),
                    'MEDIA_IMAGE_LIMIT',
                    ['max_images' => $maxImages],
                );
            }

            return ReceiptLineMedia::create([
                'receipt_line_id' => $lineModel->id,
                'type' => $isVideo ? 'video' : 'image',
                'disk' => $disk,
                'path' => $file->store('receipts/'.$model->id.'/'.$lineModel->id, $disk),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'original_name' => $file->getClientOriginalName(),
                'uploaded_by' => $uploader->id,
            ]);
        });

        return response()->json(['data' => Present::media($media)], 201);
    }

    public function showMedia(Request $request, int $media): StreamedResponse
    {
        $model = $this->findMedia($request, $media);

        return Storage::disk($model->disk)->response($model->path, $model->original_name);
    }

    public function destroyMedia(Request $request, int $media): JsonResponse
    {
        $model = $this->findMedia($request, $media);

        if (in_array($model->line->receipt->status, [ReceiptStatus::Completed, ReceiptStatus::Cancelled], true)) {
            throw DomainException::conflict('Phiếu đã đóng nên không xóa ảnh hoặc video được.', 'RECEIPT_CLOSED');
        }

        Storage::disk($model->disk)->delete($model->path);
        $model->delete();

        return response()->json(['message' => 'Đã xóa.']);
    }

    private function find(Request $request, int $id): Receipt
    {
        $receipt = Receipt::query()
            ->where('stall_id', $this->stall($request)->id)
            ->where('status', '!=', ReceiptStatus::Draft)
            ->with(['lines.product', 'lines.media', 'lots.product'])
            ->find($id);

        if ($receipt === null) {
            throw new DomainException('Không tìm thấy phiếu nhập này.', 'RECEIPT_NOT_FOUND', 404);
        }

        if ($receipt->status === ReceiptStatus::Cancelled) {
            throw new DomainException('Đầu mối đã hủy phiếu này.', 'RECEIPT_CANCELLED', 410);
        }

        return $receipt;
    }

    private function findMedia(Request $request, int $id): ReceiptLineMedia
    {
        $media = ReceiptLineMedia::query()
            ->whereHas('line.receipt', fn ($q) => $q->where('stall_id', $this->stall($request)->id))
            ->with('line.receipt')
            ->find($id);

        if ($media === null) {
            throw new DomainException('Không tìm thấy ảnh hoặc video này.', 'MEDIA_NOT_FOUND', 404);
        }

        return $media;
    }
}
