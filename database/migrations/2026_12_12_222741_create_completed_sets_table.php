<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Individual sets of a logged workout, when the user logs them one by one. A logged workout
     * with no rows here is `sets` identical sets of `reps × weight`.
     */
    public function up(): void
    {
        Schema::create('completed_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('completed_workout_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('set_no');
            $table->unsignedTinyInteger('reps');
            $table->float('weight');
            $table->timestamps();
            $table->unique(['completed_workout_id', 'set_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('completed_sets');
    }
};
