<?php

namespace App\Listeners;

use App\Events\AccountSuspended;
use App\Notifications\AccountSuspendedNotification;

class SendAccountSuspendedNotification
{
    public function handle(AccountSuspended $event): void
    {
        $event->user->notify(new AccountSuspendedNotification());
    }
}