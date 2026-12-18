<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Một loại chi thương lái đã thêm cho phiếu chi, ví dụ "Tiền điện".
 *
 * @property int $id
 * @property string $name
 */
class ExpenseKind extends Model
{
    protected $guarded = [];
}
