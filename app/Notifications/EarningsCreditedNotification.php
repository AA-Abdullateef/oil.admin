<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class EarningsCreditedNotification extends Notification
{
    /**
     * @param Collection<int, \App\Models\Earning> $earnings
     */
    public function __construct(public readonly Collection $earnings) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Your earnings have been added - '.config('app.name'))
            ->greeting("Hello {$notifiable->name},")
            ->line('Your staking earnings for today have been added to your balance.');

        foreach ($this->earnings as $earning) {
            $message->line(
                '**'.$earning->asset->symbol.':** '
                .number_format((float) $earning->amount, 8).' '.$earning->asset->symbol
            );
        }

        return $message
            ->action('View balance', url('/'))
            ->line('Thank you for staking with '.config('app.name').'.');
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'earnings_credited',
            'title' => 'Earnings added',
            'body' => 'You earned '.$this->earnings->count().' payout(s) from your staked assets today.',
            'category' => 'earning',
            'priority' => 'normal',
            'severity' => 'success',
            'action' => 'view_balance',
            'earning_ids' => $this->earnings->pluck('id')->all(),
        ];
    }
}
