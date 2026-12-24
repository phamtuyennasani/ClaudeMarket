<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\DebtCollection;
use App\Models\PaymentProof;
use App\Models\Sale;
use App\Models\Stall;
use App\Models\User;
use App\Support\MarketTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Ảnh chứng minh thanh toán của đơn bán và lần thu nợ. Vựa thêm ở app sau khi lưu, lúc nào cũng thêm được kể cả
 * khi ca đã chốt; ảnh không đổi tiền, nợ hay ca. Ảnh chỉ xóa được trong ca đã thêm ảnh, sau đó giữ để đối chiếu.
 */
class PaymentProofService
{
    /** Số ảnh tối đa của một đơn hoặc một lần thu. */
    public const MAX_IMAGES = 5;

    /** Cạnh dài của ảnh sau khi thu nhỏ: đủ để đọc số tiền, mã giao dịch trên màn hình chuyển khoản. */
    public const IMAGE_SIDE = 1600;

    /** Quan hệ cần nạp sẵn để trình bày ảnh mà không truy vấn từng ảnh. */
    public const WITH = ['proofs.uploader', 'proofs.shift'];

    public function __construct(private readonly ShiftService $shifts) {}

    public function add(Stall $stall, User $user, Sale|DebtCollection $document, UploadedFile $file): PaymentProof
    {
        if ($document instanceof DebtCollection) {
            self::assertCollection($document);
        }

        // Đọc và thu nhỏ trước khi mở giao dịch: ảnh hỏng bị báo lỗi mà chưa ghi gì.
        $image = ProductImage::prepare($file, self::IMAGE_SIDE);
        $shift = $this->shifts->current($stall);
        $disk = (string) config('market.media.disk', 'local');
        $path = sprintf('payment-proofs/%s/%d/%s.%s', $document->getTable(), $document->id, Str::random(24), $image['ext']);

        try {
            return DB::transaction(function () use ($stall, $user, $document, $image, $shift, $disk, $path): PaymentProof {
                // Khóa chứng từ để hai máy thêm cùng lúc không vượt số ảnh tối đa.
                $document->newQuery()->whereKey($document->id)->lockForUpdate()->first();
                if ($document->proofs()->count() >= self::MAX_IMAGES) {
                    throw DomainException::conflict(
                        sprintf('Đã đủ %d ảnh. Xóa bớt ảnh cũ rồi mới thêm ảnh khác.', self::MAX_IMAGES),
                        'PROOF_LIMIT',
                        ['max_images' => self::MAX_IMAGES],
                    );
                }

                if (! Storage::disk($disk)->put($path, $image['bytes'])) {
                    throw new RuntimeException('Không ghi được tệp ảnh chứng minh thanh toán.');
                }

                $proof = $document->proofs()->create([
                    'stall_id' => $stall->id,
                    'shift_id' => $shift->id,
                    'uploaded_by' => $user->id,
                    'disk' => $disk,
                    'path' => $path,
                    'size' => strlen($image['bytes']),
                    'width' => $image['width'],
                    'height' => $image['height'],
                ]);
                self::log($user, $document, 'added', null, 'Thêm 1 ảnh');

                return $proof;
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }
    }

    public function remove(User $user, PaymentProof $proof): void
    {
        if (! $proof->canDelete()) {
            throw DomainException::conflict(
                'Ca đã thêm ảnh này đã chốt nên ảnh được giữ lại để đối chiếu, không xóa được.',
                'PROOF_LOCKED',
            );
        }

        DB::transaction(function () use ($user, $proof): void {
            $document = $proof->sale_id !== null ? $proof->sale()->firstOrFail() : $proof->collection()->firstOrFail();
            self::log($user, $document, 'removed', 'Ảnh thêm lúc '.MarketTime::local($proof->created_at)->format('H:i d/m/Y'), 'Đã xóa');
            $proof->delete();
        });

        // Tệp chỉ xóa sau khi giao dịch xong, để lỗi giữa chừng không làm mất ảnh.
        Storage::disk($proof->disk)->delete($proof->path);
    }

    public static function response(PaymentProof $proof): StreamedResponse
    {
        if (! Storage::disk($proof->disk)->exists($proof->path)) {
            throw new DomainException('Không tìm thấy ảnh này.', 'PROOF_NOT_FOUND', 404);
        }

        // Mỗi ảnh một đường dẫn riêng, không bao giờ đổi nội dung, nên giữ trong bộ nhớ đệm lâu được.
        return Storage::disk($proof->disk)->response($proof->path, null, ['Cache-Control' => 'private, max-age=31536000, immutable']);
    }

    /** Lần thu nào vựa thêm ảnh được: của vựa, chưa đảo, và không phải phần tiền dư của một đơn. */
    private static function assertCollection(DebtCollection $collection): void
    {
        if ($collection->isReversed()) {
            throw DomainException::conflict('Lần thu này đã đảo nên không thêm ảnh được.', 'COLLECTION_REVERSED');
        }
        if ($collection->isByWholesaler()) {
            throw DomainException::conflict('Lần thu này do thương lái ghi trên CRM nên vựa không thêm ảnh được.', 'COLLECTION_BY_WHOLESALER');
        }
        if ($collection->sale_id !== null) {
            throw DomainException::conflict('Lần thu này là tiền dư của một đơn. Thêm ảnh ở đơn đó.', 'COLLECTION_FROM_SALE');
        }
    }

    private static function log(User $user, Sale|DebtCollection $document, string $what, ?string $before, string $after): void
    {
        $action = ($document instanceof Sale ? 'sale' : 'debt').'.proof_'.$what;
        Activity::log($document->stall_id, $user, $action, $document, [], $document->code, $before, $after);
    }
}
