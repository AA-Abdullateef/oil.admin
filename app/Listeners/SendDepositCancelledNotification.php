<?php

namespace App\Listeners;

use App\Events\DepositCancelled;
use App\Notifications\DepositCancelledNotification;

class SendDepositCancelledNotification
{
    public function handle(DepositCancelled $event): void
    {
        $event->deposit->user->notify(
            new DepositCancelledNotification($event->deposit)
        );
    }
}
