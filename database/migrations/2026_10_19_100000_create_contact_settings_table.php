<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Enforces "one logical company contact record" at the database
            // level: every row is written with the same constant key, and
            // the unique index makes a second row impossible. The model
            // sets this value itself; it is not mass-assignable.
            $table->string('singleton_key', 20)->default('company')->unique();

            // All contact fields are optional — an admin may publish only
            // the channels the company actually uses.
            $table->string('whatsapp_url', 2048)->nullable();
            $table->string('livechat_url', 2048)->nullable();
            $table->string('facebook_url', 2048)->nullable();
            $table->string('instagram_url', 2048)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('google_maps_url', 2048)->nullable();

            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_settings');
    }
};
