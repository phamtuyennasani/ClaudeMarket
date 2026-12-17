<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int $version
 * @property string $fingerprint
 * @property bool $enabled
 * @property string|null $last_period
 * @property CarbonInterface|null $last_run
 * @property array<string,mixed> $options
 * @property array<string,mixed>|null $latest
 */
final class MamSchedule extends Model
{
    protected $hidden = ['options', 'latest', 'fingerprint'];

    protected function casts(): array
    {
        return ['options' => 'encrypted:array', 'latest' => 'encrypted:array', 'enabled' => 'boolean',
            'version' => 'integer', 'user_id' => 'integer', 'last_run' => 'immutable_datetime'];
    }
}
