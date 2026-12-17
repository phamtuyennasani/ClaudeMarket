<?php

namespace App\Services\Crm;

use App\Models\Announcement;
use App\Models\Stall;
use App\Models\User;
use App\Services\Activity;
use App\Services\Notifier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class AnnouncementService
{
    /**
     * @param  Collection<int,Stall>  $stalls
     * @param  array{title:string,body:string}  $data
     */
    public static function send(User $user, Collection $stalls, array $data, bool $all = false): Announcement
    {
        return DB::transaction(function () use ($data, $stalls, $all, $user): Announcement {
            // "Tất cả" của người bị giới hạn vựa là mọi vựa trong phạm vi, nên vẫn ghi rõ từng vựa.
            $everyStall = $all && CrmAccess::stallIds($user) === null;

            $announcement = Announcement::create([
                'title' => trim($data['title']),
                'body' => trim($data['body']),
                'all_stalls' => $everyStall,
                'stall_ids' => $everyStall ? null : $stalls->modelKeys(),
                'sent_by' => $user->id,
            ]);

            $recipients = 0;
            foreach ($stalls as $stall) {
                $recipients += Notifier::stall($stall->id, 'announcement', $announcement->title, $announcement->body, ['announcement_id' => $announcement->id]);
            }
            $announcement->forceFill(['recipients_count' => $recipients])->save();

            Activity::log($stalls->count() === 1 ? $stalls->first()->id : null, $user, 'announcement.sent', $announcement, [
                'stall_ids' => $stalls->modelKeys(), 'recipients' => $recipients,
            ], $announcement->title, null, $everyStall ? 'Tất cả vựa' : $stalls->pluck('name')->implode(', '));

            return $announcement;
        });

    }
}
