<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional notes and effort (RPE, 1–10) for a logged workout.
     */
    public function up(): void
    {
        Schema::table('completed_workouts', function (Blueprint $table) {
            $table->text('notes')->nullable()->after('weight');
            $table->unsignedTinyInteger('rpe')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('completed_workouts', function (Blueprint $table) {
            $table->dropColumn(['notes', 'rpe']);
        });
    }
};
