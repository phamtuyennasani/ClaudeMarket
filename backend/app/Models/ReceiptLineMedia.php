<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptLineMedia extends Model
{
    protected $table = 'receipt_line_media';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    /** @return BelongsTo<ReceiptLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(ReceiptLine::class, 'receipt_line_id');
    }
}
