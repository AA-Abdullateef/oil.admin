<?php

namespace App\Listeners;

use App\Events\WithdrawalProcessing;
use App\Notifications\WithdrawalProcessingNotification;

class SendWithdrawalProcessingNotification
{
    public function handle(WithdrawalProcessing $event): void
    {
        $event->withdrawal->user->notify(
            new WithdrawalProcessingNotification($event->withdrawal)
        );
    }
}
