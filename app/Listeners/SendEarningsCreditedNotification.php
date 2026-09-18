<?php

namespace App\Listeners;

use App\Events\EarningsCredited;
use App\Notifications\EarningsCreditedNotification;

class SendEarningsCreditedNotification
{
    public function handle(EarningsCredited $event): void
    {
        $event->user->notify(
            new EarningsCreditedNotification($event->earnings)
        );
    }
}
