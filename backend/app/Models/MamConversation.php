<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $user_id
 * @property string $access_hash
 * @property array<string,mixed> $payload
 */
final class MamConversation extends Model
{
    use HasUuids;

    protected $hidden = ['payload', 'access_hash'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array'];
    }
}
