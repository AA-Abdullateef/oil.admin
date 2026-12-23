<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The live chat value is no longer limited to a short URL: administrators
     * may store a chat provider's embed script or any other integration entry
     * point, which easily exceeds the 2048-character URL column.
     */
    public function up(): void
    {
        Schema::table('contact_settings', function (Blueprint $table) {
            $table->text('livechat_url')->nullable()->change();
        });
    }

    public function down(): void
    {
        // A value longer than the old column can't be kept (and a truncated
        // script would be broken code), so clear those instead of cutting them.
        DB::table('contact_settings')
            ->whereRaw('CHAR_LENGTH(livechat_url) > 2048')
            ->update(['livechat_url' => null]);

        Schema::table('contact_settings', function (Blueprint $table) {
            $table->string('livechat_url', 2048)->nullable()->change();
        });
    }
};
