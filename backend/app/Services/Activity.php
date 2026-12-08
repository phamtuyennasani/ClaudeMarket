<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Nhật ký thao tác: ai làm gì trên chứng từ nào, kèm số liệu trước và sau.
 */
final class Activity
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public static function log(
        ?int $stallId,
        ?User $user,
        string $action,
        ?Model $subject = null,
        array $properties = [],
        ?string $target = null,
        ?string $before = null,
        ?string $after = null,
    ): void {
        ActivityLog::create([
            'stall_id' => $stallId,
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subject?->getTable(),
            'subject_id' => $subject?->getKey(),
            'target' => $target === null ? null : mb_substr($target, 0, 250),
            'before_text' => $before === null ? null : mb_substr($before, 0, 250),
            'after_text' => $after === null ? null : mb_substr($after, 0, 250),
            'properties' => $properties === [] ? null : $properties,
        ]);
    }
}
