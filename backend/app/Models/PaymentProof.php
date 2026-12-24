<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một ảnh chứng minh thanh toán của đơn bán hoặc lần thu nợ, nằm ở ổ riêng tư như ảnh phiếu nhập.
 *
 * @property int $id
 * @property int $stall_id
 * @property int|null $sale_id
 * @property int|null $debt_collection_id
 * @property int|null $shift_id
 * @property int|null $uploaded_by
 * @property string $disk
 * @property string $path
 * @property int|null $size
 * @property int|null $width
 * @property int|null $height
 */
class PaymentProof extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<DebtCollection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(DebtCollection::class, 'debt_collection_id');
    }

    /**
     * Ca đang mở của vựa lúc thêm ảnh.
     *
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Vựa còn xóa được: ảnh thêm trong ca đang mở. Ca đó chốt rồi thì ảnh là chứng từ, giữ lại. */
    public function canDelete(): bool
    {
        return $this->shift?->isOpen() === true;
    }
}
