<?php

namespace App\Models;

use App\Services\BankTransferService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một giao dịch ngân hàng SePay báo về qua webhook, xem {@see BankTransferService}.
 */
class BankTransfer extends Model
{
    public const MATCHED = 'matched';

    public const UNMATCHED = 'unmatched';

    public const OUTGOING = 'outgoing';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'provider_id' => 'integer',
            'amount' => 'integer',
            'transacted_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    /** @return BelongsTo<Stall, $this> */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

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
}
