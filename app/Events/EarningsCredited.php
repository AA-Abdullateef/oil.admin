<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class EarningsCredited
{
    use Dispatchable, SerializesModels;

    /**
     * @param Collection<int, \App\Models\Earning> $earnings all earnings credited to this
     *                                                        user in this run
     */
    public function __construct(
        public readonly User $user,
        public readonly Collection $earnings,
    ) {}
}
