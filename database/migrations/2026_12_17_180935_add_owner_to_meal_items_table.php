<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Foods with no owner are shared with everyone, so every existing food
     * (seeded or added by a user before foods had owners) stays shared.
     */
    public function up(): void
    {
        Schema::table('meal_items', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('meal_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
