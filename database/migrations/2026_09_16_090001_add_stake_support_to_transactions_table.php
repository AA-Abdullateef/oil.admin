<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            // Set when an admin moves a pending stake to processing.
            // Earnings only accrue for stakes that have been activated.
            $table->timestamp('activated_at')->nullable()->after('status');

            // Set when a stake is completed — by the owning user or an admin.
            // Completion never writes a ledger row; these columns are the
            // only record of when/by-whom a stake was closed.
            $table->timestamp('completed_at')->nullable()->after('activated_at');
            $table->foreignUuid('completed_by')->nullable()
                ->after('completed_at')
                ->constrained('users')
                ->nullOnDelete();

            // The running-stakes lookup (BalanceService::runningStakes) fires
            // on every sell, buy, and withdrawal request, so it needs its
            // own composite index rather than relying on the existing ones.
            $table->index(['user_id', 'asset_id', 'type', 'status'], 'transactions_user_asset_type_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_user_asset_type_status_index');
            $table->dropConstrainedForeignId('completed_by');
            $table->dropColumn(['activated_at', 'completed_at']);
        });
    }
};
