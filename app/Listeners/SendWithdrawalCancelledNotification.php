<?php

namespace App\Listeners;

use App\Events\WithdrawalCancelled;
use App\Notifications\WithdrawalCancelledNotification;

class SendWithdrawalCancelledNotification
{
    public function handle(WithdrawalCancelled $event): void
    {
        $event->withdrawal->user->notify(
            new WithdrawalCancelledNotification($event->withdrawal)
        );
    }
}
