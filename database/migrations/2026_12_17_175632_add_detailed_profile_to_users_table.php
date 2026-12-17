<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('sex', 6)->nullable()->after('fitness_goal');
            $table->unsignedSmallInteger('height_cm')->nullable()->after('sex');
            $table->date('birth_date')->nullable()->after('height_cm');
            $table->string('activity_level', 10)->nullable()->after('birth_date');
            $table->boolean('rest_day_targets')->default(true)->after('activity_level');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['sex', 'height_cm', 'birth_date', 'activity_level', 'rest_day_targets']);
        });
    }
};
