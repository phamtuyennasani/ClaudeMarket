<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $kind
 * @property int $revision
 * @property array<string,mixed> $payload
 */
final class BusinessMemory extends Model
{
    protected $table = 'assistant_business_memories';

    protected $guarded = [];

    protected $hidden = ['payload', 'fingerprint'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'revision' => 'integer'];
    }
}
