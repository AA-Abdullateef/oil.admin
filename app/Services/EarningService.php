<?php

namespace App\Services;

use App\Events\EarningsCredited;
use App\Models\Earning;
use App\Models\EarningSchedule;
use App\Models\Stake;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EarningService
{
    /**
     * Process every schedule that is due. Called from the admin
     * "run earnings" action — see Admin\EarningScheduleController::runDue().
     *
     * Fires one EarningsCredited notification per user for the WHOLE run,
     * not one per schedule or per stake — a user with stakes across three
     * schedules gets a single email, not three.
     *
     * Returns a per-schedule summary so the admin sees exactly what ran.
     */
    public function processDueSchedules(): array
    {
        $summary = [];
        $allCreated = collect();

        EarningSchedule::due()
            ->orderBy('next_run_at')
            ->each(function (EarningSchedule $schedule) use (&$summary, &$allCreated) {
                $created = $this->processSchedule($schedule);
                $allCreated = $allCreated->concat($created);

                $summary[] = [
                    'schedule_id' => $schedule->id,
                    'asset' => $schedule->asset?->symbol,
                    'earnings_created' => $created->count(),
                ];
            });

        $allCreated
            ->groupBy('user_id')
            ->each(function (Collection $earnings) {
                event(new EarningsCredited($earnings->first()->user, $earnings));
            });

        return $summary;
    }

    /**
     * Pay out one schedule. Returns the Earning rows created.
     *
     * Earnings are now paid on STAKES, not on raw balance. Only stakes in
     * STATUS_PROCESSING earn — a pending stake has locked funds but is not
     * yet in the pool, and a completed stake has been pulled out.
     *
     * Rewritten from the old per-user loop (which paid a percentage of
     * every user's whole balance, staked or not) to an indexed query over
     * running stakes for this asset — this is both correct under the new
     * staking design and considerably cheaper: one query over stakes
     * instead of a balance calculation for every user in the system.
     */
    public function processSchedule(EarningSchedule $schedule): Collection
    {
        return DB::transaction(function () use ($schedule) {
            $lockedSchedule = EarningSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();

            if ($lockedSchedule->status !== EarningSchedule::STATUS_ACTIVE || $lockedSchedule->next_run_at->isFuture()) {
                return collect();
            }

            $today = now()->toDateString();
            $created = collect();

            Stake::query()
                ->where('asset_id', $lockedSchedule->asset_id)
                ->earning() // status = processing
                ->orderBy('id')
                ->chunkById(200, function ($stakes) use ($lockedSchedule, $today, &$created) {
                    foreach ($stakes as $stake) {
                        // Guards against a double-run for this exact
                        // stake/schedule/day even if the schedule-level
                        // next_run_at check above were somehow bypassed —
                        // the unique index on earnings does too, but this
                        // avoids relying on a caught exception per row.
                        $alreadyPaid = Earning::query()
                            ->where('stake_id', $stake->id)
                            ->where('schedule_id', $lockedSchedule->id)
                            ->where('earned_on', $today)
                            ->exists();

                        if ($alreadyPaid) {
                            continue;
                        }

                        $amount = bcdiv(bcmul($stake->quantity, (string) $lockedSchedule->percentage, 8), '100', 8);

                        if (bccomp($amount, '0', 8) <= 0) {
                            continue;
                        }

                        $earning = Earning::create([
                            'user_id' => $stake->user_id,
                            'asset_id' => $lockedSchedule->asset_id,
                            'schedule_id' => $lockedSchedule->id,
                            'stake_id' => $stake->id,
                            'earned_on' => $today,
                            'type' => $lockedSchedule->frequency,
                            'amount' => $amount,
                            'status' => Earning::STATUS_PROCESSED,
                        ]);

                        $created->push($earning);
                    }
                });

            $lockedSchedule->update([
                'last_run_at' => now(),
                'next_run_at' => $lockedSchedule->nextRunAfterCurrentRun(),
            ]);

            return $created;
        });
    }
}
