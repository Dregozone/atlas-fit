<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Friendlier exercise details. `equipment` stays as it is: it is the key that joins
     * logged workouts, training maxes and achievements.
     */
    public function up(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            $table->string('display_name')->nullable()->after('equipment');
            $table->boolean('is_benchmark')->default(false)->after('display_name');
            $table->text('description')->nullable()->after('is_benchmark');
            $table->string('video_url')->nullable()->after('description');
            $table->boolean('is_alternative')->default(false)->after('video_url');
        });
    }

    public function down(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            $table->dropColumn(['display_name', 'is_benchmark', 'description', 'video_url', 'is_alternative']);
        });
    }
};
