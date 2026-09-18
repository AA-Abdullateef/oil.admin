<?php

namespace App\Services;

use App\Exceptions\InsufficientBalanceException;
use App\Models\Asset;
use App\Models\Stake;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StakeService
{
    public function __construct(
        private readonly BalanceService $balanceService,
        private readonly LedgerService $ledgerService,
    ) {}

    /**
     * Request a new stake. Goes straight to STATUS_PENDING and immediately
     * locks the requested quantity — BalanceService::runningStakes() counts
     * pending stakes, not just processing ones, so the user cannot request
     * more than they actually have from the moment they submit the form.
     */
    public function request(User $user, array $data): Stake
    {
        $asset = Asset::findOrFail($data['asset_id']);
        $quantity = (string) $data['amount'];

        // Balance has no dedicated row to lockForUpdate() — it's derived —
        // so two concurrent stake requests could both read the same
        // available() figure and both pass. An atomic named lock closes
        // that window without needing an existing row to lock onto.
        $lock = Cache::lock("stake-request:{$user->id}:{$asset->id}", 10);

        return $lock->block(5, function () use ($user, $asset, $quantity) {
            return DB::transaction(function () use ($user, $asset, $quantity) {
                $available = $this->balanceService->available($user, $asset);

                if (bccomp($available, $quantity, 8) < 0) {
                    throw new InsufficientBalanceException(
                        "Insufficient {$asset->symbol} balance to stake. Available: {$available}."
                    );
                }

                $rate = (string) ($asset->current_price ?: 1);

                $stake = Stake::create([
                    'user_id' => $user->id,
                    'asset_id' => $asset->id,
                    'type' => Transaction::TYPE_STAKE,
                    'direction' => Transaction::DIRECTION_NEUTRAL,
                    'quantity' => $quantity,
                    'amount' => bcmul($quantity, $rate, 8),
                    'rate' => $rate,
                    'reference' => "Stake {$asset->symbol}",
                    'status' => Transaction::STATUS_PENDING,
                ]);

                return $stake->load('asset');
            });
        });
    }

    /**
     * Admin-only: move a pending stake into processing. From this point
     * the stake starts earning on the schedules that cover its asset.
     */
    public function activate(Stake $stake, User $admin): Stake
    {
        if ($stake->status !== Transaction::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'status' => 'Only pending stakes can be activated.',
            ]);
        }

        $stake->update([
            'status' => Transaction::STATUS_PROCESSING,
            'activated_at' => now(),
            'updated_by' => $admin->id,
        ]);

        return $stake->fresh(['asset', 'user']);
    }

    /**
     * Complete a running stake — callable by the stake's owner or an
     * admin, no approval step either way. Completion never writes a
     * ledger row: the displayed balance already included these units,
     * so nothing needs crediting back. It simply stops being deducted
     * from available() and stops earning.
     */
    public function complete(Stake $stake, User $actor): Stake
    {
        if (! in_array($stake->status, [Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING], true)) {
            throw ValidationException::withMessages([
                'status' => 'Only pending or processing stakes can be completed.',
            ]);
        }

        $stake->update([
            'status' => Transaction::STATUS_COMPLETED,
            'completed_at' => now(),
            'completed_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        return $stake->fresh(['asset', 'user']);
    }
}
