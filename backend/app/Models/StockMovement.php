<?php

namespace App\Models;

use App\Casts\QtyCast;
use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'qty' => QtyCast::class,
            'balance_after' => QtyCast::class,
        ];
    }
}
