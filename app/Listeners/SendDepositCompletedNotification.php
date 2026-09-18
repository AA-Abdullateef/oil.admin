<?php

namespace App\Listeners;

use App\Events\DepositCompleted;
use App\Notifications\DepositCompletedNotification;

class SendDepositCompletedNotification
{
    public function handle(DepositCompleted $event): void
    {
        $event->deposit->user->notify(
            new DepositCompletedNotification($event->deposit)
        );
    }
}
