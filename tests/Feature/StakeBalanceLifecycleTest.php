<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientBalanceException;
use App\Models\Asset;
use App\Models\Stake;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\StakeService;
use App\Services\TradeService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StakeBalanceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_staking_does_not_change_the_displayed_balance(): void
    {
        $user = User::factory()->create();
        $asset = $this->createShareAsset();
        $balanceService = app(BalanceService::class);

        $this->creditAsset($user, $asset, '20');

        $this->assertSame('20.00000000', $balanceService->for($user, $asset));

        app(StakeService::class)->request($user, ['asset_id' => $asset->id, 'amount' => '15']);

        // Balance still shows the full 20 — staking never moves the ledger.
        $this->assertSame('20.00000000', $balanceService->for($user, $asset));
    }

    public function test_pending_and_processing_stakes_both_reduce_available_balance(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $asset = $this->createShareAsset();
        $balanceService = app(BalanceService::class);

        $this->creditAsset($user, $asset, '20');

        $stake = app(StakeService::class)->request($user, ['asset_id' => $asset->id, 'amount' => '15']);

        // Still pending — already locked.
        $this->assertSame('5.00000000', $balanceService->available($user, $asset));

        app(StakeService::class)->activate($stake, $admin);

        // Now processing — still locked, same amount.
        $this->assertSame('5.00000000', $balanceService->available($user, $asset));
        $this->assertSame('20.00000000', $balanceService->for($user, $asset));
    }

    public function test_sell_is_blocked_when_it_would_exceed_available_balance(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $shares = $this->createShareAsset();
        $usd = $this->createUsdAsset();

        $this->creditAsset($user, $shares, '20');
        $stake = app(StakeService::class)->request($user, ['asset_id' => $shares->id, 'amount' => '15']);
        app(StakeService::class)->activate($stake, $admin);

        $this->expectException(InsufficientBalanceException::class);

        app(TradeService::class)->sell($user, [
            'from_asset_id' => $shares->id,
            'to_asset_id' => $usd->id,
            'amount' => '20', // only 5 is actually available
        ]);
    }

    public function test_sell_succeeds_up_to_the_available_amount(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $shares = $this->createShareAsset();
        $usd = $this->createUsdAsset();

        $this->creditAsset($user, $shares, '20');
        $stake = app(StakeService::class)->request($user, ['asset_id' => $shares->id, 'amount' => '15']);
        app(StakeService::class)->activate($stake, $admin);

        app(TradeService::class)->sell($user, [
            'from_asset_id' => $shares->id,
            'to_asset_id' => $usd->id,
            'amount' => '5', // exactly what's available
        ]);

        $this->assertSame('15.00000000', app(BalanceService::class)->for($user, $shares));
    }

    public function test_user_can_complete_their_own_stake_without_admin_approval(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $shares = $this->createShareAsset();
        $usd = $this->createUsdAsset();

        $this->creditAsset($user, $shares, '20');
        $stake = app(StakeService::class)->request($user, ['asset_id' => $shares->id, 'amount' => '15']);
        app(StakeService::class)->activate($stake, $admin);

        $this->assertSame('5.00000000', app(BalanceService::class)->available($user, $shares));

        // The user completes it themselves — no request/approve step.
        app(StakeService::class)->complete($stake, $user);

        $this->assertSame(Transaction::STATUS_COMPLETED, $stake->fresh()->status);
        $this->assertSame('20.00000000', app(BalanceService::class)->available($user, $shares));

        // Full amount is sellable again.
        app(TradeService::class)->sell($user, [
            'from_asset_id' => $shares->id,
            'to_asset_id' => $usd->id,
            'amount' => '20',
        ]);

        $this->assertSame('0.00000000', app(BalanceService::class)->for($user, $shares));
    }

    public function test_admin_can_complete_a_running_stake_directly(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $shares = $this->createShareAsset();

        $this->creditAsset($user, $shares, '20');
        $stake = app(StakeService::class)->request($user, ['asset_id' => $shares->id, 'amount' => '15']);
        app(StakeService::class)->activate($stake, $admin);

        app(StakeService::class)->complete($stake, $admin);

        $fresh = $stake->fresh();
        $this->assertSame(Transaction::STATUS_COMPLETED, $fresh->status);
        $this->assertSame($admin->id, $fresh->completed_by);
        $this->assertSame('20.00000000', app(BalanceService::class)->available($user, $shares));
    }

    public function test_completed_stakes_are_ignored_by_running_balance_and_availability(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $shares = $this->createShareAsset();

        $this->creditAsset($user, $shares, '20');
        $stake = app(StakeService::class)->request($user, ['asset_id' => $shares->id, 'amount' => '15']);
        app(StakeService::class)->activate($stake, $admin);
        app(StakeService::class)->complete($stake, $user);

        $balanceService = app(BalanceService::class);
        $this->assertSame('0.00000000', $balanceService->runningStakes($user, $shares));
        $this->assertSame('20.00000000', $balanceService->available($user, $shares));
    }

    public function test_cannot_request_a_stake_larger_than_available_balance(): void
    {
        $user = User::factory()->create();
        $shares = $this->createShareAsset();

        $this->creditAsset($user, $shares, '20');

        $this->expectException(InsufficientBalanceException::class);

        app(StakeService::class)->request($user, ['asset_id' => $shares->id, 'amount' => '25']);
    }

    public function test_withdrawal_is_blocked_by_a_running_stake_on_the_same_asset(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $admin = User::factory()->create();
        $usd = $this->createUsdAsset();
        $method = \App\Models\Method::create(['name' => 'Bank Transfer']);
        $subMethod = \App\Models\SubMethod::create([
            'method_id' => $method->id,
            'name' => 'Test Bank',
            'account_name' => 'Oil Admin',
            'account_number' => '0123456789',
            'bank_name' => 'Test Bank',
            'is_active' => true,
        ]);

        $this->creditAsset($user, $usd, '100');
        $stake = app(StakeService::class)->request($user, ['asset_id' => $usd->id, 'amount' => '80']);
        app(StakeService::class)->activate($stake, $admin);

        $this->expectException(InsufficientBalanceException::class);

        app(WithdrawalService::class)->request($user, [
            'asset_id' => $usd->id,
            'sub_method_id' => $subMethod->id,
            'amount' => '30', // only 20 is available — 80 is staked
            'destination_type' => 'bank',
            'account_name' => 'Ada Okafor',
            'account_number' => '0123456789',
            'bank_name' => 'Test Bank',
        ]);
    }

    // ── Fixtures ─────────────────────────────────────────────────────────

    private function createShareAsset(): Asset
    {
        return Asset::create([
            'symbol' => 'DANGOTE',
            'name' => 'Dangote Shares',
            'type' => Asset::TYPE_SHARE,
            'current_price' => '50.00000000',
            'status' => Asset::STATUS_ACTIVE,
        ]);
    }

    private function createUsdAsset(): Asset
    {
        return Asset::create([
            'symbol' => 'USD',
            'name' => 'US Dollar',
            'type' => Asset::TYPE_CURRENCY,
            'current_price' => '1.00000000',
            'status' => Asset::STATUS_ACTIVE,
        ]);
    }

    /**
     * Credit a user's balance directly via a completed deposit-type row,
     * with quantity set explicitly — matching how LedgerService actually
     * writes rows in production (quantity is the source of truth column;
     * it is never derived from amount).
     */
    private function creditAsset(User $user, Asset $asset, string $quantity): void
    {
        Transaction::create([
            'user_id' => $user->id,
            'asset_id' => $asset->id,
            'type' => Transaction::TYPE_DEPOSIT,
            'direction' => Transaction::DIRECTION_CREDIT,
            'quantity' => $quantity,
            'amount' => bcmul($quantity, (string) $asset->current_price, 8),
            'rate' => (string) $asset->current_price,
            'reference' => 'Test seed balance',
            'status' => Transaction::STATUS_COMPLETED,
        ]);
    }
}
