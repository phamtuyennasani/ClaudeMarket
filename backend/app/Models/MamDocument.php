<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $version
 * @property string $audience
 * @property array{title:string,body:string} $payload
 */
final class MamDocument extends Model
{
    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'payload' => 'encrypted:array'];
    }
}
