<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('earnings', function (Blueprint $table) {
            // Which stake produced this earning. Nullable because historical
            // earnings (paid on raw balance, before this feature existed)
            // have no stake to point to.
            $table->foreignUuid('stake_id')->nullable()
                ->after('schedule_id')
                ->constrained('transactions')
                ->nullOnDelete();

            // The calendar day this earning was credited for. Combined with
            // the unique index below, this is the hard guarantee that a
            // schedule can never pay the same stake twice on the same day —
            // even if the "already ran today" application check is bypassed
            // by a double-click or a retried request.
            $table->date('earned_on')->nullable()->after('stake_id');

            $table->unique(['stake_id', 'schedule_id', 'earned_on'], 'earnings_stake_schedule_day_unique');
        });
    }

    public function down(): void
    {
        Schema::table('earnings', function (Blueprint $table) {
            $table->dropUnique('earnings_stake_schedule_day_unique');
            $table->dropConstrainedForeignId('stake_id');
            $table->dropColumn('earned_on');
        });
    }
};
