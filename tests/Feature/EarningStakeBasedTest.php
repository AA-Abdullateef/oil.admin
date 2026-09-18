<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\EarningSchedule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\EarningService;
use App\Services\StakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EarningStakeBasedTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_processing_stakes_earn(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $pendingUser = User::factory()->create();
        $processingUser = User::factory()->create();
        $asset = $this->createShareAsset();

        $this->creditAsset($pendingUser, $asset, '10');
        $this->creditAsset($processingUser, $asset, '10');

        // Left pending — never activated.
        app(StakeService::class)->request($pendingUser, ['asset_id' => $asset->id, 'amount' => '10']);

        // Activated — should earn.
        $stake = app(StakeService::class)->request($processingUser, ['asset_id' => $asset->id, 'amount' => '10']);
        app(StakeService::class)->activate($stake, $admin);

        $schedule = $this->createDueSchedule($asset, percentage: '5'); // 5%

        app(EarningService::class)->processSchedule($schedule);

        $this->assertDatabaseHas('earnings', [
            'user_id' => $processingUser->id,
            'stake_id' => $stake->id,
            'amount' => '0.50000000', // 10 * 5%
        ]);
        $this->assertDatabaseMissing('earnings', ['user_id' => $pendingUser->id]);
    }

    public function test_completed_stakes_do_not_earn(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $user = User::factory()->create();
        $asset = $this->createShareAsset();

        $this->creditAsset($user, $asset, '10');
        $stake = app(StakeService::class)->request($user, ['asset_id' => $asset->id, 'amount' => '10']);
        app(StakeService::class)->activate($stake, $admin);
        app(StakeService::class)->complete($stake, $user);

        $schedule = $this->createDueSchedule($asset, percentage: '5');

        app(EarningService::class)->processSchedule($schedule);

        $this->assertDatabaseMissing('earnings', ['stake_id' => $stake->id]);
    }

    public function test_running_the_schedule_twice_in_one_day_does_not_double_pay(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $user = User::factory()->create();
        $asset = $this->createShareAsset();

        $this->creditAsset($user, $asset, '10');
        $stake = app(StakeService::class)->request($user, ['asset_id' => $asset->id, 'amount' => '10']);
        app(StakeService::class)->activate($stake, $admin);

        $schedule = $this->createDueSchedule($asset, percentage: '5');

        app(EarningService::class)->processSchedule($schedule);
        // next_run_at has now moved to tomorrow — the schedule is no longer
        // due, exactly like clicking "run earnings" twice in the admin panel.
        $secondRunCreated = app(EarningService::class)->processSchedule($schedule->fresh());

        $this->assertCount(0, $secondRunCreated);
        $this->assertSame(1, \App\Models\Earning::where('stake_id', $stake->id)->count());
    }

    public function test_a_stake_completed_before_todays_earnings_run_keeps_the_earning_it_already_received(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $user = User::factory()->create();
        $asset = $this->createShareAsset();

        $this->creditAsset($user, $asset, '10');
        $stake = app(StakeService::class)->request($user, ['asset_id' => $asset->id, 'amount' => '10']);
        app(StakeService::class)->activate($stake, $admin);

        $schedule = $this->createDueSchedule($asset, percentage: '5');
        app(EarningService::class)->processSchedule($schedule);

        // User (or admin) completes the stake later the same day — completion
        // never touches the ledger or the earnings table, so today's payout stands.
        app(StakeService::class)->complete($stake, $user);

        $this->assertSame(1, \App\Models\Earning::where('stake_id', $stake->id)->count());
        $this->assertDatabaseHas('earnings', [
            'stake_id' => $stake->id,
            'amount' => '0.50000000',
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

    private function createDueSchedule(Asset $asset, string $percentage): EarningSchedule
    {
        return EarningSchedule::create([
            'asset_id' => $asset->id,
            'percentage' => $percentage,
            'frequency' => EarningSchedule::FREQUENCY_DAILY,
            'start_date' => now()->subDay(),
            'next_run_at' => now()->subMinute(),
            'status' => EarningSchedule::STATUS_ACTIVE,
        ]);
    }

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
