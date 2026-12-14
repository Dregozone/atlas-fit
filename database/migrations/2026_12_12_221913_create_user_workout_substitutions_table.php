<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Exercises a user has swapped for another from the same muscle group.
     */
    public function up(): void
    {
        Schema::create('user_workout_substitutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workout_id')->constrained()->cascadeOnDelete();
            $table->foreignId('substitute_workout_id')->constrained('workouts')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'workout_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_workout_substitutions');
    }
};
