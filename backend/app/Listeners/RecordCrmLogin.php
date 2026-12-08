<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

class RecordCrmLogin
{
    public function handle(Login $event): void
    {
        if ($event->guard !== 'web' || ! $event->user instanceof User || ! $event->user->usesCrm()) {
            return;
        }

        $event->user->forceFill([
            'last_login_at' => now(),
            'last_login_device' => 'web',
        ])->save();
    }
}
